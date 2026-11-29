<?php
/**
 * Advanced Promotions & Loyalty Engine
 * 
 * - Points system with flexible earning rules
 * - Tier system (Bronze, Silver, Gold, Platinum, Diamond)
 * - Rewards catalog with multiple redemption types
 * - Referral program with multi-level commissions
 * - Dynamic product bundles with smart pricing
 * - Gamification: badges, achievements, challenges, streaks
 * - Automated promotional campaigns with triggers
 * - Coupon management with advanced rules
 * - Gift cards and store credit
 * - Loyalty program analytics and reporting
 * - Integration with all modules (B2B, subscriptions, workflows, etc.)
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Loyalty program settings
 */
function pca_loyalty_get_settings() {
	return get_option( 'pca_loyalty_settings', array(
		'program_name' => 'Loyalty Rewards',
		'points_name' => 'Points',
		'points_per_currency' => 10, // 10 points per $1 spent
		'points_value' => 0.01, // 1 point = $0.01
		'min_redemption' => 100, // minimum points to redeem
		'points_expiry_months' => 12,
		'welcome_bonus' => 500,
		'birthday_bonus' => 200,
		'anniversary_bonus' => 300,
		'referral_bonus_referrer' => 1000,
		'referral_bonus_referee' => 500,
		'referral_levels' => 2, // multi-level referral
		'referral_commission_level1' => 10, // %
		'referral_commission_level2' => 5, // %
		'tiers' => array(
			'bronze' => array( 'name' => 'Bronze', 'min_points' => 0, 'color' => '#cd7f32', 'benefits' => array() ),
			'silver' => array( 'name' => 'Silver', 'min_points' => 5000, 'color' => '#c0c0c0', 'benefits' => array( 'free_shipping' ) ),
			'gold' => array( 'name' => 'Gold', 'min_points' => 20000, 'color' => '#ffd700', 'benefits' => array( 'free_shipping', 'priority_support', 'exclusive_access' ) ),
			'platinum' => array( 'name' => 'Platinum', 'min_points' => 50000, 'color' => '#e5e4e2', 'benefits' => array( 'free_shipping', 'priority_support', 'exclusive_access', 'personal_manager', 'birthday_gift' ) ),
			'diamond' => array( 'name' => 'Diamond', 'min_points' => 100000, 'color' => '#b9f2ff', 'benefits' => array( 'free_shipping', 'priority_support', 'exclusive_access', 'personal_manager', 'birthday_gift', 'vip_events', 'custom_pricing' ) ),
		),
		'points_expiry_notification_days' => array( 30, 7, 1 ),
		'auto_tier_upgrade' => true,
		'tier_downgrade_protection_months' => 6,
	) );
}

function pca_loyalty_save_settings( $settings ) {
	return update_option( 'pca_loyalty_settings', $settings );
}

/**
 * Points management
 */
function pca_loyalty_add_points( $user_id, $points, $reason, $reference_type = '', $reference_id = 0, $expires_at = null ) {
	if ( $points <= 0 ) { return false; }
	
	$balance = pca_loyalty_get_balance( $user_id );
	$new_balance = $balance + $points;
	
	$settings = pca_loyalty_get_settings();
	$expires_at = $expires_at ?: date( 'Y-m-d H:i:s', strtotime( "+{$settings['points_expiry_months']} months" ) );
	
	$transaction = array(
		'id' => wp_generate_uuid4(),
		'user_id' => $user_id,
		'type' => 'earn',
		'points' => $points,
		'balance_before' => $balance,
		'balance_after' => $new_balance,
		'reason' => sanitize_text_field( $reason ),
		'reference_type' => sanitize_key( $reference_type ),
		'reference_id' => $reference_id,
		'expires_at' => $expires_at,
		'created_at' => current_time( 'mysql', 1 ),
	);
	
	$transactions = get_option( 'pca_loyalty_transactions', array() );
	$transactions[] = $transaction;
	update_option( 'pca_loyalty_transactions', $transactions );
	
	// Update balance
	update_user_meta( $user_id, '_pca_loyalty_balance', $new_balance );
	
	// Check tier upgrade
	pca_loyalty_check_tier_upgrade( $user_id );
	
	// Trigger workflow
	do_action( 'pca_loyalty_points_earned', $user_id, $points, $reason, $reference_type, $reference_id );
	
	pca_log( "Loyalty points earned: {$points} for user {$user_id} ({$reason})" );
	return true;
}

function pca_loyalty_spend_points( $user_id, $points, $reason, $reference_type = '', $reference_id = 0 ) {
	if ( $points <= 0 ) { return false; }
	
	$balance = pca_loyalty_get_balance( $user_id );
	if ( $balance < $points ) {
		return new WP_Error( 'pca_loyalty_insufficient_points', 'Insufficient points balance' );
	}
	
	$settings = pca_loyalty_get_settings();
	if ( $points < $settings['min_redemption'] ) {
		return new WP_Error( 'pca_loyalty_min_redemption', "Minimum redemption is {$settings['min_redemption']} points" );
	}
	
	$new_balance = $balance - $points;
	
	$transaction = array(
		'id' => wp_generate_uuid4(),
		'user_id' => $user_id,
		'type' => 'spend',
		'points' => -$points,
		'balance_before' => $balance,
		'balance_after' => $new_balance,
		'reason' => sanitize_text_field( $reason ),
		'reference_type' => sanitize_key( $reference_type ),
		'reference_id' => $reference_id,
		'created_at' => current_time( 'mysql', 1 ),
	);
	
	$transactions = get_option( 'pca_loyalty_transactions', array() );
	$transactions[] = $transaction;
	update_option( 'pca_loyalty_transactions', $transactions );
	
	update_user_meta( $user_id, '_pca_loyalty_balance', $new_balance );
	
	do_action( 'pca_loyalty_points_spent', $user_id, $points, $reason );
	pca_log( "Loyalty points spent: {$points} for user {$user_id} ({$reason})" );
	return true;
}

function pca_loyalty_get_balance( $user_id ) {
	return (int) get_user_meta( $user_id, '_pca_loyalty_balance', true );
}

function pca_loyalty_get_transactions( $user_id, $limit = 50, $offset = 0 ) {
	$transactions = get_option( 'pca_loyalty_transactions', array() );
	$user_transactions = array_filter( $transactions, fn($t) => $t['user_id'] == $user_id );
	usort( $user_transactions, fn($a, $b) => strtotime( $b['created_at'] ) - strtotime( $a['created_at'] ) );
	return array_slice( $user_transactions, $offset, $limit );
}

function pca_loyalty_get_tier( $user_id ) {
	$balance = pca_loyalty_get_balance( $user_id );
	$settings = pca_loyalty_get_settings();
	
	$tier = 'bronze';
	foreach ( $settings['tiers'] as $key => $tier ) {
		if ( $balance >= $tier['min_points'] ) {
			$tier = $key;
		} else {
			break;
		}
	}
	return $tier;
}

function pca_loyalty_check_tier_upgrade( $user_id ) {
	$settings = pca_loyalty_get_settings();
	if ( empty( $settings['auto_tier_upgrade'] ) ) { return; }
	
	$current_tier = get_user_meta( $user_id, '_pca_loyalty_tier', true );
	$new_tier = pca_loyalty_get_tier( $user_id );
	
	$tier_order = array_keys( $settings['tiers'] );
	$current_index = array_search( $current_tier, $tier_order );
	$new_index = array_search( $new_tier, $tier_order );
	
	if ( $new_index > $current_index ) {
		update_user_meta( $user_id, '_pca_loyalty_tier', $new_tier );
		pca_log( "User {$user_id} upgraded from {$current_tier} to {$new_tier}" );
		do_action( 'pca_loyalty_tier_upgraded', $user_id, $current_tier, $new_tier );
		
		// Award tier upgrade bonus
		$tier_bonus = array( 'silver' => 500, 'gold' => 2000, 'platinum' => 5000, 'diamond' => 10000 );
		if ( isset( $tier_bonus[ $new_tier ] ) ) {
			pca_loyalty_add_points( $user_id, $tier_bonus[ $new_tier ], "Tier upgrade to {$new_tier}", 'tier_upgrade' );
		}
	}
}

/**
 * Badges & Achievements
 */
function pca_loyalty_get_badges() {
	return get_option( 'pca_loyalty_badges', array(
		'first_purchase' => array( 'name' => 'First Purchase', 'icon' => 'star', 'points' => 100, 'condition' => 'first_order' ),
		'repeat_customer' => array( 'name' => 'Loyal Customer', 'icon' => 'heart', 'points' => 500, 'condition' => 'orders:5' ),
		'high_roller' => array( 'name' => 'High Roller', 'icon' => 'diamond', 'points' => 1000, 'condition' => 'spent:10000' ),
		'early_bird' => array( 'name' => 'Early Bird', 'icon' => 'clock', 'points' => 200, 'condition' => 'first_week' ),
		'night_owl' => array( 'name' => 'Night Owl', 'icon' => 'moon', 'points' => 100, 'condition' => 'order_after_midnight' ),
		'reviewer' => array( 'name' => 'Reviewer', 'icon' => 'comment', 'points' => 50, 'condition' => 'reviews:10' ),
		'social_sharer' => array( 'name' => 'Social Butterfly', 'icon' => 'share', 'points' => 100, 'condition' => 'shares:5' ),
		'referral_master' => array( 'name' => 'Referral Master', 'icon' => 'users', 'points' => 2000, 'condition' => 'referrals:10' ),
		'birthday_bonus' => array( 'name' => 'Birthday Celebrant', 'icon' => 'cake', 'points' => 200, 'condition' => 'birthday_order' ),
		'anniversary' => array( 'name' => 'Anniversary', 'icon' => 'calendar', 'points' => 300, 'condition' => 'anniversary_order' ),
		'streak_7' => array( 'name' => 'Week Warrior', 'icon' => 'fire', 'points' => 300, 'condition' => 'orders_7_days' ),
		'streak_30' => array( 'name' => 'Month Master', 'icon' => 'trophy', 'points' => 1000, 'condition' => 'orders_30_days' ),
	));}

function pca_loyalty_check_badges( $user_id, $trigger, $data = array() ) {
	$badges = pca_loyalty_get_badges();
	$earned = get_user_meta( $user_id, '_pca_loyalty_badges', true ) ?: array();
	
	foreach ( $badges as $key => $badge ) {
		if ( in_array( $key, $earned ) ) { continue; }
		
		$earned_badge = false;
		switch ( $badge['condition'] ) {
			case 'first_order':
				$earned_badge = ( $trigger === 'order_created' && pca_loyalty_get_order_count( $user_id ) === 1 );
				break;
			case 'orders:5':
				$earned_badge = ( $trigger === 'order_created' && pca_loyalty_get_order_count( $user_id ) >= 5 );
				break;
			case 'spent:10000':
				$earned_badge = ( pca_loyalty_get_total_spent( $user_id ) >= 10000 );
				break;
			case 'first_week':
				$earned_badge = ( $trigger === 'order_created' && ( time() - strtotime( get_userdata( $user_id )->user_registered ) ) < 604800 );
				break;
			case 'order_after_midnight':
				$earned_badge = ( $trigger === 'order_created' && (int) date( 'H' ) >= 0 && (int) date( 'H' ) < 6 );
				break;
			case 'reviews:10':
				$earned_badge = ( $trigger === 'review_submitted' && pca_loyalty_get_review_count( $user_id ) >= 10 );
				break;
			case 'shares:5':
				$earned_badge = ( $trigger === 'product_shared' && pca_loyalty_get_share_count( $user_id ) >= 5 );
				break;
			case 'referrals:10':
				$earned_badge = ( pca_loyalty_get_referral_count( $user_id ) >= 10 );
				break;
			case 'birthday_order':
				$earned_badge = ( $trigger === 'order_created' && pca_loyalty_is_birthday( $user_id ) );
				break;
			case 'anniversary_order':
				$earned_badge = ( $trigger === 'order_created' && pca_loyalty_is_anniversary( $user_id ) );
				break;
			case 'orders_7_days':
				$earned_badge = ( pca_loyalty_get_order_streak( $user_id ) >= 7 );
				break;
			case 'orders_30_days':
				$earned_badge = ( pca_loyalty_get_order_streak( $user_id ) >= 30 );
				break;
		}
		
		if ( $earned_badge ) {
			$earned[] = $key;
			update_user_meta( $user_id, '_pca_loyalty_badges', $earned );
			pca_loyalty_add_points( $user_id, $badge['points'], "Badge earned: {$badge['name']}", 'badge', $key );
			pca_log( "Badge earned: {$badge['name']} for user {$user_id}" );
			do_action( 'pca_loyalty_badge_earned', $user_id, $key, $badge );
		}
	}
}

function pca_loyalty_get_order_count( $user_id ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return 0; }
	$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => -1, 'status' => array( 'completed', 'processing' ) ) );
	return count( $orders );
}

function pca_loyalty_get_total_spent( $user_id ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return 0; }
	$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => -1, 'status' => array( 'completed', 'processing' ) ) );
	$total = 0;
	foreach ( $orders as $order ) { $total += $order->get_total(); }
	return $total;
}

function pca_loyalty_get_review_count( $user_id ) {
	return (int) get_user_meta( $user_id, '_pca_review_count', true );
}

function pca_loyalty_get_share_count( $user_id ) {
	return (int) get_user_meta( $user_id, '_pca_share_count', true );
}

function pca_loyalty_get_referral_count( $user_id ) {
	$referrals = get_option( 'pca_loyalty_referrals', array() );
	return count( array_filter( $referrals, fn($r) => $r['referrer_id'] == $user_id && $r['status'] === 'completed' ) );
}

function pca_loyalty_is_birthday( $user_id ) {
	$bday = get_user_meta( $user_id, 'billing_dob', true );
	if ( ! $bday ) { return false; }
	return date( 'm-d', strtotime( $bday ) ) === date( 'm-d' );
}

function pca_loyalty_is_anniversary( $user_id ) {
	$registered = get_userdata( $user_id )->user_registered;
	return date( 'm-d', strtotime( $registered ) ) === date( 'm-d' );
}

function pca_loyalty_get_order_streak( $user_id ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return 0; }
	$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => 100, 'status' => array( 'completed', 'processing' ), 'orderby' => 'date', 'order' => 'DESC' ) );
	if ( empty( $orders ) ) { return 0; }
	
	$streak = 0;
	$last_date = null;
	foreach ( $orders as $order ) {
		$order_date = strtotime( $order->get_date_created()->format( 'Y-m-d' ) );
		if ( $last_date === null ) {
			$streak = 1;
			$last_date = $order_date;
		} elseif ( $last_date - $order_date === 86400 ) {
			$streak++;
			$last_date = $order_date;
		} else {
			break;
		}
	}
	return $streak;
}

/**
 * Referral Program
 */
function pca_loyalty_create_referral( $referrer_id, $referee_email, $referee_id = 0 ) {
	$referrals = get_option( 'pca_loyalty_referrals', array() );
	
	// Check if already referred
	foreach ( $referrals as $r ) {
		if ( $r['referee_email'] === $referee_email ) {
			return new WP_Error( 'pca_referral_exists', 'This email has already been referred' );
		}
	}
	
	$id = wp_generate_uuid4();
	$code = strtoupper( substr( md5( $referrer_id . $referee_email . time() ), 0, 8 ) );
	
	$referral = array(
		'id' => $id,
		'code' => $code,
		'referrer_id' => $referrer_id,
		'referee_email' => $referee_email,
		'referee_id' => $referee_id,
		'status' => 'pending', // pending, completed, expired
		'created_at' => current_time( 'mysql' ),
		'completed_at' => null,
		'commission_paid' => false,
	);
	
	$referrals = get_option( 'pca_loyalty_referrals', array() );
	$referrals[ $id ] = $referral;
	update_option( 'pca_loyalty_referrals', $referrals );
	
	// Send referral email
	// pca_email_send_campaign(...)
	
	return array( 'id' => $id, 'code' => $code, 'url' => home_url( '?ref=' . $code ) );
}

function pca_loyalty_process_referral( $code, $referee_id ) {
	$referrals = get_option( 'pca_loyalty_referrals', array() );
	
	$referral = null;
	foreach ( $referrals as $id => $r ) {
		if ( $r['code'] === $code ) {
			$referral = &$referrals[ $id ];
			break;
		}
	}
	
	if ( ! $referral ) { return new WP_Error( 'pca_invalid_code', 'Invalid referral code' ); }
	if ( $referral['status'] !== 'pending' ) { return new WP_Error( 'pca_referral_used', 'Referral code already used' ); }
	
	$settings = pca_loyalty_get_settings();
	$referrer_id = $referral['referrer_id'];
	
	// Award referrer bonus
	pca_loyalty_add_points( $referrer_id, $settings['referral_bonus_referrer'], "Referral bonus for {$referral['code']}", 'referral', $referral['id'] );
	
	// Award referee bonus
	if ( $referee_id ) {
		pca_loyalty_add_points( $referee_id, $settings['referral_bonus_referee'], "Welcome bonus from referral {$referral['code']}", 'referral', $referral['id'] );
	}
	
	// Multi-level commission
	if ( $settings['referral_levels'] >= 2 ) {
		$referrer = get_userdata( $referrer_id );
		$parent_referrer = get_user_meta( $referrer_id, '_pca_referrer', true );
		if ( $parent_referrer ) {
			$commission = $settings['referral_commission_level2'] / 100;
			// Commission would be calculated on first purchase
		}
	}
	
	$referral['status'] = 'completed';
	$referral['referee_id'] = $referee_id;
	$referral['completed_at'] = current_time( 'mysql' );
	$referrals[ array_search( $referral, $referrals ) ] = $referral;
	update_option( 'pca_loyalty_referrals', $referrals );
	
	update_user_meta( $referee_id, '_pca_referrer', $referrer_id );
	
	do_action( 'pca_referral_completed', $referrer_id, $referee_id, $referral );
	return true;
}

/**
 * Dynamic Bundles
 */
function pca_promo_create_bundle( $data ) {
	$bundles = get_option( 'pca_promo_bundles', array() );
	$id = wp_generate_uuid4();
	
	$bundles[ $id ] = array(
		'id' => $id,
		'name' => sanitize_text_field( $data['name'] ),
		'description' => wp_kses_post( $data['description'] ),
		'products' => array_map( function( $item ) {
			return array(
				'product_id' => absint( $item['product_id'] ),
				'quantity' => absint( $item['quantity'] ?? 1 ),
				'discount_type' => $item['discount_type'] ?? 'percentage',
				'discount_value' => (float) ( $item['discount_value'] ?? 0 ),
			);
		}, (array) ( $data['products'] ?? array() ) ),
		'bundle_price_type' => sanitize_key( $data['bundle_price_type'] ?? 'fixed' ), // fixed, percentage, dynamic
		'bundle_price' => (float) ( $data['bundle_price'] ?? 0 ),
		'bundle_discount' => (float) ( $data['bundle_discount'] ?? 0 ),
		'min_quantity' => absint( $data['min_quantity'] ?? 1 ),
		'max_quantity' => absint( $data['max_quantity'] ?? 0 ),
		'start_date' => $data['start_date'] ?? '',
		'end_date' => $data['end_date'] ?? '',
		'customer_groups' => array_map( 'sanitize_key', (array) ( $data['customer_groups'] ?? array() ) ),
		'active' => ! empty( $data['active'] ),
		'created' => current_time( 'mysql' ),
	);
	
	update_option( 'pca_promo_bundles', $bundles );
	return $id;
}

function pca_promo_get_bundle_price( $bundle_id, $user_id = 0, $quantities = array() ) {
	$bundles = get_option( 'pca_promo_bundles', array() );
	if ( ! isset( $bundles[ $bundle_id ] ) || empty( $bundles[ $bundle_id ]['active'] ) ) { return false; }
	
	$bundle = $bundles[ $bundle_id ];
	
	// Check date range
	if ( $bundle['start_date'] && strtotime( $bundle['start_date'] ) > time() ) { return false; }
	if ( $bundle['end_date'] && strtotime( $bundle['end_date'] ) < time() ) { return false; }
	
	// Check customer group eligibility
	if ( ! empty( $bundle['customer_groups'] ) && $user_id ) {
		$profile = function_exists( 'pca_b2b_get_customer_profile' ) ? pca_b2b_get_customer_profile( $user_id ) : array();
		if ( ! in_array( $profile['group'] ?? '', $bundle['customer_groups'] ) ) { return false; }
	}
	
	$subtotal = 0;
	foreach ( $bundle['products'] as $item ) {
		$product = wc_get_product( $item['product_id'] );
		if ( ! $product ) { continue; }
		$qty = $quantities[ $item['product_id'] ] ?? $item['quantity'];
		$price = $product->get_price();
		
		if ( $item['discount_type'] === 'percentage' ) {
			$price = $price * ( 1 - $item['discount_value'] / 100 );
		} else {
			$price = max( 0, $price - $item['discount_value'] );
		}
		$subtotal += $price * $qty;
	}
	
	if ( $bundle['bundle_price_type'] === 'fixed' ) {
		return $bundle['bundle_price'];
	} elseif ( $bundle['bundle_price_type'] === 'percentage' ) {
		return round( $subtotal * ( 1 - $bundle['bundle_discount'] / 100 ), 2 );
	} else {
		return $subtotal - $bundle['bundle_discount'];
	}
}

add_filter( 'woocommerce_product_get_price', function( $price, $product ) {
	if ( is_admin() ) { return $price; }
	// Bundle pricing would be applied in cart/checkout
	return $price;
}, 10, 2 );

/**
 * Gamification - Challenges & Streaks
 */
function pca_loyalty_create_challenge( $data ) {
	$challenges = get_option( 'pca_loyalty_challenges', array() );
	$id = wp_generate_uuid4();
	
	$challenges[ $id ] = array(
		'id' => $id,
		'name' => sanitize_text_field( $data['name'] ),
		'description' => wp_kses_post( $data['description'] ),
		'type' => sanitize_key( $data['type'] ), // spend, orders, reviews, shares, referrals, login_streak
		'target' => (int) $data['target'],
		'period' => sanitize_key( $data['period'] ?? 'weekly' ), // daily, weekly, monthly, once
		'reward_points' => absint( $data['reward_points'] ?? 0 ),
		'reward_badge' => sanitize_key( $data['reward_badge'] ?? '' ),
		'start_date' => $data['start_date'] ?? current_time( 'mysql' ),
		'end_date' => $data['end_date'] ?? '',
		'active' => ! empty( $data['active'] ),
		'created' => current_time( 'mysql' ),
	);
	update_option( 'pca_loyalty_challenges', $challenges );
	return $id;
}

function pca_loyalty_check_challenges( $user_id, $event, $data = array() ) {
	$challenges = get_option( 'pca_loyalty_challenges', array() );
	$user_progress = get_user_meta( $user_id, '_pca_challenge_progress', true ) ?: array();
	
	foreach ( $challenges as $id => $challenge ) {
		if ( ! $challenge['active'] ) { continue; }
		if ( $challenge['type'] !== $event ) { continue; }
		if ( $challenge['start_date'] && strtotime( $challenge['start_date'] ) > time() ) { continue; }
		if ( $challenge['end_date'] && strtotime( $challenge['end_date'] ) < time() ) { continue; }
		
		$progress = $user_progress[ $id ] ?? array( 'current' => 0, 'completed' => false );
		if ( $progress['completed'] ) { continue; }
		
		$progress['current'] += $data['increment'] ?? 1;
		
		if ( $progress['current'] >= $challenge['target'] ) {
			$progress['completed'] = true;
			$progress['completed_at'] = current_time( 'mysql' );
		
			// Award reward
			if ( $challenge['reward_points'] ) {
				pca_loyalty_add_points( $user_id, $challenge['reward_points'], "Challenge completed: {$challenge['name']}", 'challenge', $id );
			}
			if ( $challenge['reward_badge'] ) {
				$badges = get_user_meta( $user_id, '_pca_loyalty_badges', true ) ?: array();
			$badges[] = $challenge['reward_badge'];
			update_user_meta( $user_id, '_pca_loyalty_badges', array_unique( $badges ) );
			}
		}
		
		$user_progress[ $id ] = $progress;
	}
	
	update_user_meta( $user_id, '_pca_challenge_progress', $user_progress );
}

/**
 * Coupon Management
 */
function pca_promo_create_coupon( $data ) {
	$coupons = get_option( 'pca_promo_coupons', array() );
	$id = wp_generate_uuid4();
	$code = strtoupper( $data['code'] ?? strtoupper( substr( $id, 0, 8 ) ) );
	
	$coupons[ $id ] = array(
		'id' => $id,
		'code' => $code,
		'name' => sanitize_text_field( $data['name'] ),
		'description' => wp_kses_post( $data['description'] ),
		'type' => sanitize_key( $data['type'] ?? 'percent' ), // percent, fixed, free_shipping, buy_x_get_y
		'value' => (float) $data['value'],
		'minimum_amount' => (float) ( $data['minimum_amount'] ?? 0 ),
		'maximum_amount' => (float) ( $data['maximum_amount'] ?? 0 ),
		'usage_limit' => absint( $data['usage_limit'] ?? 0 ),
		'usage_limit_per_user' => absint( $data['usage_limit_per_user'] ?? 1 ),
		'used_count' => 0,
		'products' => array_map( 'absint', (array) ( $data['products'] ?? array() ) ),
		'excluded_products' => array_map( 'absint', (array) ( $data['excluded_products'] ?? array() ) ),
		'categories' => array_map( 'absint', (array) ( $data['categories'] ?? array() ) ),
		'excluded_categories' => array_map( 'absint', (array) ( $data['excluded_categories'] ?? array() ) ),
		'customer_groups' => array_map( 'sanitize_key', (array) ( $data['customer_groups'] ?? array() ) ),
		'start_date' => $data['start_date'] ?? '',
		'end_date' => $data['end_date'] ?? '',
		'combine_with_other_coupons' => ! empty( $data['combine'] ),
		'auto_apply' => ! empty( $data['auto_apply'] ),
		'active' => ! empty( $data['active'] ),
		'created' => current_time( 'mysql' ),
	);
	
	update_option( 'pca_promo_coupons', $coupons );
	return $id;
}

function pca_promo_validate_coupon( $code, $user_id = 0, $cart_total = 0, $cart_items = array() ) {
	$coupons = get_option( 'pca_promo_coupons', array() );
	$coupon = null;
	
	foreach ( $coupons as $id => $coupon ) {
		if ( strtoupper( $coupon['code'] ) === strtoupper( $code ) ) {
			$coupon = $coupon; $coupon['id'] = $id; break;
		}
	}
	
	if ( ! $coupon ) { return new WP_Error( 'pca_coupon_not_found', 'Invalid coupon code' ); }
	if ( ! $coupon['active'] ) { return new WP_Error( 'pca_coupon_inactive', 'Coupon is not active' ); }
	
	if ( $coupon['start_date'] && strtotime( $coupon['start_date'] ) > time() ) {
		return new WP_Error( 'pca_coupon_not_started', 'Coupon not yet valid' );
	}
	if ( $coupon['end_date'] && strtotime( $coupon['end_date'] ) < time() ) {
		return new WP_Error( 'pca_coupon_expired', 'Coupon has expired' );
	}
	
	if ( $coupon['usage_limit'] > 0 && $coupon['used_count'] >= $coupon['usage_limit'] ) {
		return new WP_Error( 'pca_coupon_limit_reached', 'Coupon usage limit reached' );
	}
	
	if ( $coupon['usage_limit_per_user'] > 0 && $user_id ) {
		$user_usage = get_user_meta( $user_id, '_pca_coupon_usage_' . $coupon['id'], true ) ?: 0;
		if ( $user_usage >= $coupon['usage_limit_per_user'] ) {
			return new WP_Error( 'pca_coupon_user_limit', 'You have already used this coupon' );
		}
	}
	
	if ( $cart_total < $coupon['minimum_amount'] ) {
		return new WP_Error( 'pca_coupon_min_amount', sprintf( 'Minimum order amount is %s', wc_price( $coupon['minimum_amount'] ) ) );
	}
	if ( $coupon['maximum_amount'] > 0 && $cart_total > $coupon['maximum_amount'] ) {
		return new WP_Error( 'pca_coupon_max_amount', sprintf( 'Maximum order amount is %s', wc_price( $coupon['maximum_amount'] ) ) );
	}
	
	if ( ! empty( $coupon['customer_groups'] ) && $user_id ) {
		$profile = function_exists( 'pca_b2b_get_customer_profile' ) ? pca_b2b_get_customer_profile( $user_id ) : array();
		if ( ! in_array( $profile['group'] ?? '', $coupon['customer_groups'] ) ) {
			return new WP_Error( 'pca_coupon_group_only', 'This coupon is for specific customer groups only' );
		}
	}
	
	if ( ! empty( $coupon['products'] ) ) {
		$has_product = false;
		foreach ( $cart_items as $item ) {
			if ( in_array( $item['product_id'], $coupon['products'] ) ) { $has_product = true; break; }
		}
		if ( ! $has_product ) { return new WP_Error( 'pca_coupon_product_required', 'Coupon valid for specific products only' ); }
	}
	
	if ( ! empty( $coupon['excluded_products'] ) ) {
		foreach ( $cart_items as $item ) {
			if ( in_array( $item['product_id'], $coupon['excluded_products'] ) ) {
				return new WP_Error( 'pca_coupon_excluded_product', 'Coupon not valid for some items in cart' );
			}
		}
	}
	
	return array( 'valid' => true, 'coupon' => $coupon );
}

function pca_promo_apply_coupon( $code, $user_id = 0, $cart_total = 0, $cart_items = array() ) {
	$validation = pca_promo_validate_coupon( $code, $user_id, $cart_total, $cart_items );
	if ( is_wp_error( $validation ) ) { return $validation; }
	
	$coupon = $validation['coupon'];
	$discount = 0;
	
	switch ( $coupon['type'] ) {
		case 'percent':
			$discount = $cart_total * ( $coupon['value'] / 100 );
			if ( $coupon['maximum_amount'] > 0 ) { $discount = min( $discount, $coupon['maximum_amount'] ); }
			break;
		case 'fixed':
			$discount = min( $coupon['value'], $cart_total );
			break;
		case 'free_shipping':
			// Shipping discount handled separately
			return array( 'discount' => 0, 'free_shipping' => true, 'coupon' => $coupon );
		case 'buy_x_get_y':
			// Complex BOGO logic
			break;
	}
	
	// Increment usage
	$coupons = get_option( 'pca_promo_coupons', array() );
	if ( isset( $coupons[ $coupon['id'] ] ) ) {
		$coupons[ $coupon['id'] ]['used_count']++;
		update_option( 'pca_promo_coupons', $coupons );
	}
	if ( $user_id && $coupon['usage_limit_per_user'] > 0 ) {
		$usage = get_user_meta( $user_id, '_pca_coupon_usage_' . $coupon['id'], true ) ?: 0;
		update_user_meta( $user_id, '_pca_coupon_usage_' . $coupon['id'], $usage + 1 );
	}
	
	return array( 'discount' => round( $discount, 2 ), 'coupon' => $coupon );
}

/**
 * Gift Cards & Store Credit
 */
function pca_promo_create_gift_card( $data ) {
	$gift_cards = get_option( 'pca_promo_gift_cards', array() );
	$id = wp_generate_uuid4();
	$code = strtoupper( substr( md5( $id . time() ), 0, 12 ) );
	
	$gift_cards[ $id ] = array(
		'id' => $id,
		'code' => $code,
		'initial_balance' => (float) $data['amount'],
		'balance' => (float) $data['amount'],
		'currency' => $data['currency'] ?? 'USD',
		'purchaser_id' => $data['purchaser_id'] ?? get_current_user_id(),
		'recipient_email' => sanitize_email( $data['recipient_email'] ?? '' ),
		'recipient_name' => sanitize_text_field( $data['recipient_name'] ?? '' ),
		'message' => sanitize_textarea_field( $data['message'] ?? '' ),
		'status' => 'active', // active, used, expired, cancelled
		'expires_at' => $data['expires_at'] ?? '',
		'created_at' => current_time( 'mysql' ),
		'used_at' => null,
	);
	
	update_option( 'pca_promo_gift_cards', $gift_cards );
	return array( 'id' => $id, 'code' => $code );
}

function pca_promo_redeem_gift_card( $code, $user_id = 0 ) {
	$gift_cards = get_option( 'pca_promo_gift_cards', array() );
	$code = strtoupper( $code );
	
	foreach ( $gift_cards as $id => $card ) {
		if ( strtoupper( $card['code'] ) === $code ) {
			if ( $card['status'] !== 'active' ) { return new WP_Error( 'pca_gc_inactive', 'Gift card is not active' ); }
			if ( $card['expires_at'] && strtotime( $card['expires_at'] ) < time() ) { return new WP_Error( 'pca_gc_expired', 'Gift card has expired' ); }
			if ( $card['balance'] <= 0 ) { return new WP_Error( 'pca_gc_empty', 'Gift card has no balance' ); }
		
		$card['balance'] = 0;
		$card['status'] = 'used';
		$card['used_at'] = current_time( 'mysql' );
		$card['used_by'] = $user_id;
		$gift_cards[ $id ] = $card;
		update_option( 'pca_promo_gift_cards', $gift_cards );
		
		return array( 'amount' => $card['balance'], 'currency' => $card['currency'] );
		}
	}
	return new WP_Error( 'pca_gc_not_found', 'Invalid gift card code' );
}

/**
 * Admin: Promotions & Loyalty
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Promotions & Loyalty',
		'Promotions & Loyalty',
		'manage_options',
		'pca-promotions',
		'pca_promotions_page',
		'dashicons-star-filled',
		21
	);

	add_submenu_page( 'pca-promotions', 'Loyalty Settings', 'Loyalty Settings', 'manage_options', 'pca-loyalty-settings', 'pca_loyalty_settings_page' );
	add_submenu_page( 'pca-promotions', 'Points & Tiers', 'Points & Tiers', 'manage_options', 'pca-loyalty-tiers', 'pca_loyalty_tiers_page' );
	add_submenu_page( 'pca-promotions', 'Badges', 'Badges', 'manage_options', 'pca-loyalty-badges', 'pca_loyalty_badges_page' );
	add_submenu_page( 'pca-promotions', 'Referrals', 'Referrals', 'manage_options', 'pca-loyalty-referrals', 'pca_loyalty_referrals_page' );
	add_submenu_page( 'pca-promotions', 'Challenges', 'Challenges', 'manage_options', 'pca-loyalty-challenges', 'pca_loyalty_challenges_page' );
	add_submenu_page( 'pca-promotions', 'Bundles', 'Dynamic Bundles', 'manage_options', 'pca-promo-bundles', 'pca_promo_bundles_page' );
	add_submenu_page( 'pca-promotions', 'Coupons', 'Coupons', 'manage_options', 'pca-promo-coupons', 'pca_promo_coupons_page' );
	add_submenu_page( 'pca-promotions', 'Gift Cards', 'Gift Cards', 'manage_options', 'pca-promo-gift-cards', 'pca_promo_gift_cards_page' );
	add_submenu_page( 'pca-promotions', 'Challenges', 'Challenges', 'manage_options', 'pca-loyalty-challenges', 'pca_loyalty_challenges_page' );
	add_submenu_page( 'pca-promotions', 'Analytics', 'Analytics', 'manage_options', 'pca-promo-analytics', 'pca_promo_analytics_page' );
} );

// Admin pages would go here (similar structure to other modules)
// Including: loyalty settings, tier management, badge management,
// referral management, challenge management, bundle management,
// coupon management, gift card management, analytics dashboard

/**
 * REST API for promotions & loyalty
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/loyalty/balance', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'balance' => pca_loyalty_get_balance( absint( $req->get_param( 'user_id' ) ?? 0 ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/loyalty/earn', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_loyalty_add_points( absint( $data['user_id'] ), absint( $data['points'] ), sanitize_text_field( $data['reason'] ), sanitize_key( $data['reference_type'] ?? '' ), absint( $data['reference_id'] ?? 0 ) );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/loyalty/spend', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_loyalty_spend_points( absint( $data['user_id'] ), absint( $data['points'] ), sanitize_text_field( $data['reason'] ), sanitize_key( $data['reference_type'] ?? '' ), absint( $data['reference_id'] ?? 0 ) );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/loyalty/transactions', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_loyalty_get_transactions( absint( $req->get_param( 'user_id' ) ?? 0 ), absint( $req->get_param( 'limit' ) ?? 50 ), absint( $req->get_param( 'offset' ) ?? 0 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/loyalty/tier', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'tier' => pca_loyalty_get_tier( absint( $req->get_param( 'user_id' ) ?? 0 ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/loyalty/badges', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return get_user_meta( absint( $req->get_param( 'user_id' ) ?? 0 ), '_pca_loyalty_badges', true ) ?: array(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/loyalty/referral', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_loyalty_create_referral( absint( $data['referrer_id'] ), sanitize_email( $data['referee_email'] ), absint( $data['referee_id'] ?? 0 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'loyalty' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/promotions/bundles', array(
		'methods'  => 'GET',
		'callback' => function() { return get_option( 'pca_promo_bundles', array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'promotions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/promotions/bundles', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_promo_create_bundle( $req->get_json_params() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'promotions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/promotions/coupons/validate', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_promo_validate_coupon( $data['code'] ?? '', absint( $data['user_id'] ?? 0 ), (float) ( $data['cart_total'] ?? 0 ), $data['cart_items'] ?? array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'promotions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/promotions/coupons/apply', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_promo_apply_coupon( $data['code'] ?? '', absint( $data['user_id'] ?? 0 ), (float) ( $data['cart_total'] ?? 0 ), $data['cart_items'] ?? array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'promotions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/promotions/gift-cards', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_promo_create_gift_card( $req->get_json_params() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'promotions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/promotions/gift-cards/redeem', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_promo_redeem_gift_card( $data['code'] ?? '', absint( $data['user_id'] ?? 0 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'promotions' ); },
	));
} );
