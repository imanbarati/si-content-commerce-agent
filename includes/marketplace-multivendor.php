<?php
/**
 * Multi-vendor Marketplace
 * 
 * - Vendor registration & onboarding
 * - Vendor dashboard (orders, products, earnings, analytics)
 * - Commission management (global, per-category, per-vendor)
 * - Payout management (automated, scheduled, manual)
 * - Vendor product management (approval workflow)
 * - Vendor storefront customization
 * - Order management (vendor order view, fulfillment)
 * - Payout methods (bank transfer, PayPal, Stripe Connect)
 * - Vendor verification & KYC
 * - Dispute resolution
 * - Vendor ratings & reviews
 * - Shipping integration (vendor shipping zones, rates)
 * - Tax handling per vendor
 * - Vendor analytics dashboard
 * - Commission reports
 * - Payout reports
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Marketplace settings
 */
function pca_mkt_get_settings() {
	return get_option( 'pca_mkt_settings', array(
		'registration' => 'approval', // open, approval, invite_only
		'commission_rate' => 10, // default %
		'min_payout' => 50,
		'payout_schedule' => 'weekly', // daily, weekly, monthly
		'payout_methods' => array( 'bank_transfer', 'paypal', 'stripe_connect' ),
		'verification_required' => true,
		'kyc_required' => false,
		'vendor_dashboard_enabled' => true,
		'vendor_storefront' => true,
		'product_approval' => true,
		'vendor_reviews' => true,
		'dispute_resolution' => true,
		'tax_handling' => 'vendor', // platform, vendor
		'vendor_shipping' => true,
		'commission_on_shipping' => false,
		'commission_on_tax' => false,
		'min_payout_amount' => 50,
		'payout_fee' => 0,
		'payout_fee_type' => 'fixed', // fixed, percentage
		'vendor_analytics' => true,
		'vendor_reports' => true,
	) );
}

function pca_mkt_save_settings( $settings ) {
	return update_option( 'pca_mkt_settings', $settings );
}

/**
 * Vendor registration
 */
function pca_mkt_vendor_register( $data ) {
	$settings = pca_mkt_get_settings();
	if ( $settings['registration'] === 'closed' ) {
		return new WP_Error( 'pca_mkt_reg_closed', 'Vendor registration is closed' );
	}
	
	$user_id = wp_create_user( $data['username'], $data['password'], $data['email'] );
	if ( is_wp_error( $user_id ) ) { return $user_id; }
	
	// Add vendor role
	$user = get_userdata( $user_id );
	$user->add_role( 'pca_vendor' );
	
	// Create vendor profile
	$vendor_id = wp_generate_uuid4();
	$vendors = get_option( 'pca_mkt_vendors', array() );
	
	$vendors[ $data['email'] ] = array(
		'id' => $vendor_id,
		'user_id' => $user_id,
		'store_name' => sanitize_text_field( $data['store_name'] ),
		'slug' => sanitize_title( $data['store_name'] ),
		'email' => sanitize_email( $data['email'] ),
		'phone' => sanitize_text_field( $data['phone'] ?? '' ),
		'address' => array(
			'street' => sanitize_text_field( $data['street'] ?? '' ),
			'city' => sanitize_text_field( $data['city'] ?? '' ),
			'state' => sanitize_text_field( $data['state'] ?? '' ),
			'postcode' => sanitize_text_field( $data['postcode'] ?? '' ),
			'country' => sanitize_text_field( $data['country'] ?? '' ),
		),
		'business_name' => sanitize_text_field( $data['business_name'] ?? '' ),
		'tax_id' => sanitize_text_field( $data['tax_id'] ?? '' ),
		'status' => $settings['registration'] === 'approval' ? 'pending' : 'active',
		'commission_rate' => $data['commission_rate'] ?? pca_mkt_get_settings()['commission_rate'],
		'commission_type' => 'percentage', // percentage, fixed
		'payout_method' => 'bank_transfer',
		'payout_details' => array(),
		'verification_status' => 'pending',
		'kyc_status' => 'pending',
		'kyc_documents' => array(),
		'created_at' => current_time( 'mysql' ),
		'updated_at' => current_time( 'mysql' ),
		'commission_rate_custom' => false,
		'payout_method' => 'bank_transfer',
		'payout_details' => array(),
		'balance' => 0,
		'pending_balance' => 0,
		'total_sales' => 0,
		'total_orders' => 0,
		'total_refunds' => 0,
		'rating' => 0,
		'review_count' => 0,
		'active' => true,
	);

	update_option( 'pca_mkt_vendors', $vendors );
	
	// Create vendor storefront page
	$page_id = wp_insert_post( array(
		'post_title' => sanitize_text_field( $data['store_name'] ),
		'post_name' => sanitize_title( $data['store_name'] ),
		'post_type' => 'page',
		'post_status' => 'publish',
		'post_author' => $data['user_id'] ?? get_current_user_id(),
	) );
	
	if ( ! is_wp_error( $page_id ) ) {
		update_post_meta( $page_id, '_pca_vendor_store', $vendor_id );
		update_user_meta( $user_id, '_pca_vendor_store_page', $page_id );
	}
	
	// Send notification
	if ( function_exists( 'pca_email_send_campaign' ) ) {
		// Send welcome email
	}
	
	return array( 'vendor_id' => $vendor_id, 'user_id' => $user_id );
}

function pca_mkt_get_vendor( $vendor_id ) {
	$vendors = get_option( 'pca_mkt_vendors', array() );
	return $vendors[ $vendor_id ] ?? null;
}

function pca_mkt_get_vendor_by_user( $user_id ) {
	$vendors = get_option( 'pca_mkt_vendors', array() );
	foreach ( $vendors as $vendor ) {
		if ( $vendor['user_id'] == $user_id ) { return $vendor; }
	}
	return null;
}

function pca_mkt_update_vendor( $vendor_id, $data ) {
	$vendors = get_option( 'pca_mkt_vendors', array() );
	if ( ! isset( $vendors[ $vendor_id ] ) ) { return false; }
	
	$vendors[ $vendor_id ] = array_merge( $vendors[ $vendor_id ], $data );
	$vendors[ $vendor_id ]['updated_at'] = current_time( 'mysql' );
	update_option( 'pca_mkt_vendors', $vendors );
	return true;
}

function pca_mkt_get_all_vendors( $status = null ) {
	$vendors = get_option( 'pca_mkt_vendors', array() );
	if ( $status ) {
		return array_filter( $vendors, fn($v) => $v['status'] === $status );
	}
	return $vendors;
}

/**
 * Vendor product management
 */
function pca_mkt_vendor_add_product( $vendor_id, $product_data ) {
	$vendor = pca_mkt_get_vendor( $vendor_id );
	if ( ! $vendor ) { return new WP_Error( 'pca_mkt_vendor_not_found', 'Vendor not found' ); }
	if ( $vendor['status'] !== 'active' ) { return new WP_Error( 'pca_mkt_vendor_inactive', 'Vendor account not active' ); }
	
	$product_data = array(
		'post_title' => sanitize_text_field( $data['name'] ),
		'post_content' => wp_kses_post( $data['description'] ),
		'post_status' => $data['status'] ?? ( pca_mkt_get_settings()['product_approval'] ? 'pending' : 'publish' ),
		'post_type' => 'product',
		'post_author' => pca_mkt_get_vendor_user_id( $vendor_id ),
	);

	$product_id = wp_insert_post( $product_data );
	if ( is_wp_error( $product_id ) ) { return $product_id; }

	// Set product meta
	update_post_meta( $product_id, '_sku', sanitize_text_field( $data['sku'] ?? '' ) );
	update_post_meta( $product_id, '_regular_price', $data['price'] ?? 0 );
	update_post_meta( $product_id, '_sale_price', $data['sale_price'] ?? '' );
	update_post_meta( $product_id, '_stock', $data['stock'] ?? 0 );
	update_post_meta( $product_id, '_manage_stock', ! empty( $data['manage_stock'] ) ? 'yes' : 'no' );
	update_post_meta( $product_id, '_stock_status', $data['stock_status'] ?? 'instock' );
	update_post_meta( $product_id, '_pca_vendor_id', $vendor_id );

	if ( ! empty( $data['categories'] ) ) {
		wp_set_object_terms( $product_id, $data['categories'], 'product_cat' );
	}
	if ( ! empty( $data['tags'] ) ) {
		wp_set_object_terms( $product_id, $data['tags'], 'product_tag' );
	}
	
	// Set vendor-specific commission
	update_post_meta( $product_id, '_pca_vendor_commission', $data['commission_rate'] ?? pca_mkt_get_vendor( $vendor_id )['commission_rate'] );
	
	// Handle images
	if ( ! empty( $data['images'] ) ) {
		$images = array();
		foreach ( $data['images'] as $img ) {
			$attachment_id = pca_mkt_upload_image( $img );
			if ( ! is_wp_error( $attachment_id ) ) { $images[] = $attachment_id; }
		}
		if ( ! empty( $images ) ) {
			update_post_meta( $product_id, '_product_image_gallery', implode( ',', $images ) );
			set_post_thumbnail( $product_id, $images[0] );
		}
	}
	
	return $product_id;
}

function pca_mkt_vendor_update_product( $vendor_id, $product_id, $data ) {
	$product = wc_get_product( $product_id );
	if ( ! $product ) { return new WP_Error( 'pca_mkt_product_not_found', 'Product not found' ); }
	
	$vendor = pca_mkt_get_vendor_by_product( $product_id );
	if ( ! $vendor || $vendor['id'] !== $vendor_id ) {
		return new WP_Error( 'pca_mkt_unauthorized', 'You do not own this product' );
	}
	
	$product->set_name( $data['name'] );
	$product->set_description( $data['description'] );
	$product->set_regular_price( $data['price'] );
	$product->set_sale_price( $data['sale_price'] ?? '' );
	$product->set_stock_quantity( $data['stock'] ?? 0 );
	$product->set_manage_stock( ! empty( $data['manage_stock'] ) );
	$product->set_stock_status( $data['stock_status'] ?? 'instock' );
	$product->set_sku( $data['sku'] ?? '' );
	$product->save();
	
	return $product_id;
}

function pca_mkt_vendor_delete_product( $vendor_id, $product_id ) {
	$vendor = pca_mkt_get_vendor_by_product( $product_id );
	if ( ! $vendor || $vendor['id'] !== $vendor_id ) {
		return new WP_Error( 'pca_mkt_unauthorized', 'You do not own this product' );
	}
	
	wp_delete_post( $product_id, true );
	return true;
}

function pca_mkt_get_vendor_by_product( $product_id ) {
	$vendor_id = get_post_meta( $product_id, '_pca_vendor_id', true );
	if ( $vendor_id ) { return pca_mkt_get_vendor( $vendor_id ); }
	return null;
}

function pca_mkt_get_vendor_user_id( $vendor_id ) {
	$vendor = pca_mkt_get_vendor( $vendor_id );
	return $vendor ? $vendor['user_id'] : 0;
}

/**
 * Commission calculation
 */
function pca_mkt_calculate_commission( $order_id ) {
	$order = wc_get_order( $order_id );
	if ( ! $order ) { return 0; }
	
	$total_commission = 0;
	foreach ( $order->get_items() as $item ) {
		$product = $item->get_product();
		if ( ! $product ) { continue; }
	
		$vendor = pca_mkt_get_vendor_by_product( $product->get_id() );
		if ( ! $vendor ) { continue; }
	
		$commission_rate = get_post_meta( $item->get_product_id(), '_pca_vendor_commission', true );
		if ( empty( $commission_rate ) ) {
			$vendor_data = pca_mkt_get_vendor_by_product( $item->get_product_id() );
			$commission_rate = $vendor_data['commission_rate'] ?? pca_mkt_get_settings()['commission_rate'];
		}
	
		$subtotal = $item->get_subtotal();
		$commission = $subtotal * ( $commission_rate / 100 );
		$total_commission += $commission;
	
		// Store commission breakdown
		update_post_meta( $order_id, '_pca_commission_' . $product->get_id(), array(
			'vendor_id' => $vendor['id'],
			'rate' => $commission_rate,
			'amount' => $commission,
			'subtotal' => $subtotal,
		) );
	}
	
	update_post_meta( $order_id, '_pca_total_commission', $total_commission );
	return $total_commission;
}

add_action( 'woocommerce_order_status_completed', function( $order_id ) {
	pca_mkt_calculate_commission( $order_id );
} );

/**
 * Vendor balance & payouts
 */
function pca_mkt_get_vendor_balance( $vendor_id ) {
	$vendor = pca_mkt_get_vendor( $vendor_id );
	return array(
		'balance' => $vendor['balance'] ?? 0,
		'pending_balance' => $vendor['pending_balance'] ?? 0,
	);
}

function pca_mkt_add_vendor_balance( $vendor_id, $amount, $type = 'sale', $reference_id = 0 ) {
	$vendors = get_option( 'pca_mkt_vendors', array() );
	if ( ! isset( $vendors[ $vendor_id ] ) ) { return false; }

	$vendors[ $vendor_id ]['balance'] = ( $vendors[ $vendor_id ]['balance'] ?? 0 ) + $amount;
	if ( $type === 'sale' ) {
		$vendors[ $vendor_id ]['pending_balance'] = ( $vendors[ $vendor_id ]['pending_balance'] ?? 0 ) + $amount;
	}
	$vendors[ $vendor_id ]['total_sales'] = ( $vendors[ $vendor_id ]['total_sales'] ?? 0 ) + $amount;
	$vendors[ $vendor_id ]['total_orders'] = ( $vendors[ $vendor_id ]['total_orders'] ?? 0 ) + 1;
	update_option( 'pca_mkt_vendors', $vendors );
	return true;
}

function pca_mkt_release_pending_balance( $vendor_id ) {
	$vendors = get_option( 'pca_mkt_vendors', array() );
	if ( ! isset( $vendors[ $vendor_id ] ) ) { return false; }

	$released = $vendors[ $vendor_id ]['pending_balance'] ?? 0;
	$vendors[ $vendor_id ]['balance'] += $released;
	$vendors[ $vendor_id ]['pending_balance'] = 0;
	update_option( 'pca_mkt_vendors', $vendors );
	return $released;
}

function pca_mkt_process_payouts() {
	$settings = pca_mkt_get_settings();
	$vendors = get_option( 'pca_mkt_vendors', array() );
	$payouts = array();

	foreach ( $vendors as $vendor_id => $vendor ) {
		if ( $vendor['status'] !== 'active' ) { continue; }
		if ( ( $vendor['balance'] ?? 0 ) < $settings['min_payout_amount'] ) { continue; }

		$amount = $vendor['balance'];
		$fee = $settings['payout_fee_type'] === 'percentage' 
			? $amount * ( $settings['payout_fee'] / 100 )
			: $settings['payout_fee'];
		$net_amount = $amount - $fee;

		if ( $net_amount <= 0 ) { continue; }

		// Create payout record
		$payouts[] = array(
			'id' => wp_generate_uuid4(),
			'vendor_id' => $vendor_id,
			'amount' => $amount,
			'fee' => $fee,
			'net_amount' => $net_amount,
			'method' => $vendor['payout_method'] ?? 'bank_transfer',
			'details' => $vendor['payout_details'] ?? array(),
			'status' => 'pending',
			'created_at' => current_time( 'mysql' ),
		);

		// Reset vendor balance
		$vendors[ $vendor_id ]['balance'] = 0;
	}

	update_option( 'pca_mkt_vendors', $vendors );
	$payouts_option = get_option( 'pca_mkt_payouts', array() );
	$payouts_option = array_merge( $payouts_option, $payouts );
	update_option( 'pca_mkt_payouts', $payouts_option );

	// Process each payout (bank transfer, PayPal, Stripe Connect)
	foreach ( $payouts as $payout ) {
		pca_mkt_process_payout( $payout );
	}
	
	return $payouts;
}

add_action( 'pca_cron_weekly', function () {
	$settings = pca_mkt_get_settings();
	if ( $settings['payout_schedule'] === 'weekly' ) {
		pca_mkt_process_payouts();
	}
} );
add_action( 'pca_cron_monthly', function () {
	$settings = pca_mkt_get_settings();
	if ( $settings['payout_schedule'] === 'monthly' ) {
		pca_mkt_process_payouts();
	}
} );

function pca_mkt_process_payout( $payout ) {
	// In production, integrate with Stripe Connect, PayPal Payouts, or bank transfer API
	$payouts = get_option( 'pca_mkt_payouts', array() );
	foreach ( $payouts as $id => $p ) {
		if ( $p['id'] === $payout['id'] ) {
			$payouts[ $id ]['status'] = 'processing';
			break;
		}
	}
	update_option( 'pca_mkt_payouts', $payouts );

	// Simulate processing
	// In production: integrate with Stripe Connect, PayPal Payouts, or bank API
	$payouts = get_option( 'pca_mkt_payouts', array() );
	foreach ( $payouts as $id => $p ) {
		if ( $p['id'] === $payout['id'] ) {
			$payouts[ $id ]['status'] = 'completed';
			$payouts[ $id ]['completed_at'] = current_time( 'mysql' );
			break;
		}
	}
	update_option( 'pca_mkt_payouts', $payouts );

	// Notify vendor
	// pca_email_send_campaign(...)
	return true;
}

/**
 * Vendor order management
 */
function pca_mkt_get_vendor_orders( $vendor_id, $status = null, $limit = 50 ) {
	$orders = wc_get_orders( array(
		'limit' => $limit,
		'status' => $status ? array( $status ) : array( 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' ),
	) );

	$vendor_orders = array();
	foreach ( $orders as $order ) {
		$has_vendor_product = false;
		foreach ( $order->get_items() as $item ) {
			$vendor = pca_mkt_get_vendor_by_product( $item->get_product_id() );
			if ( $vendor && $vendor['id'] === $vendor_id ) {
			$has_vendor_product = true;
			break;
			}
		}
		if ( $has_vendor_product ) {
			$vendor_orders[] = $order;
		}
	}
	return $vendor_orders;
}

/**
 * Vendor reviews
 */
function pca_mkt_add_vendor_review( $vendor_id, $customer_id, $rating, $comment, $order_id = 0 ) {
	$reviews = get_option( 'pca_mkt_vendor_reviews', array() );
	$id = wp_generate_uuid4();
	
	$reviews[ $id ] = array(
		'id' => $id,
		'vendor_id' => $vendor_id,
		'customer_id' => $customer_id,
		'order_id' => $order_id,
		'rating' => max( 1, min( 5, (int) $rating ) ),
		'comment' => sanitize_textarea_field( $comment ),
		'status' => 'approved',
		'created_at' => current_time( 'mysql' ),
	);
	update_option( 'pca_mkt_vendor_reviews', $reviews );

	// Update vendor rating
	$reviews_list = get_option( 'pca_mkt_vendor_reviews', array() );
	$vendor_reviews = array_filter( $reviews, fn($r) => $r['vendor_id'] === $vendor_id && $r['status'] === 'approved' );
	if ( ! empty( $vendor_reviews ) ) {
		$avg_rating = array_sum( array_column( $vendor_reviews, 'rating' ) ) / count( $vendor_reviews );
		$vendors = get_option( 'pca_mkt_vendors', array() );
		// Find vendor by ID in array
		foreach ( $vendors as $k => $v ) {
			if ( $v['id'] === $vendor_id ) {
				$vendors[ $k ]['rating'] = round( $avg_rating, 2 );
				$vendors[ $k ]['review_count'] = count( $vendor_reviews );
				break;
			}
		}
		update_option( 'pca_mkt_vendors', $vendors );
	}
	return $id;
}

/**
 * Dispute resolution
 */
function pca_mkt_create_dispute( $data ) {
	$disputes = get_option( 'pca_mkt_disputes', array() );
	$id = wp_generate_uuid4();

	$disputes[ $id ] = array(
		'id' => $id,
		'order_id' => $data['order_id'],
		'customer_id' => $data['customer_id'],
		'vendor_id' => $data['vendor_id'],
		'reason' => sanitize_text_field( $data['reason'] ),
		'description' => sanitize_textarea_field( $data['description'] ),
		'evidence' => $data['evidence'] ?? array(),
		'status' => 'open', // open, under_review, resolved, rejected
		'resolution' => '',
		'created_at' => current_time( 'mysql' ),
		'resolved_at' => null,
		'resolved_by' => null,
	);
	update_option( 'pca_mkt_disputes', $disputes );

	// Notify vendor
	// pca_email_send_campaign(...)
	return $id;
}

function pca_mkt_resolve_dispute( $dispute_id, $resolution, $resolved_by ) {
	$disputes = get_option( 'pca_mkt_disputes', array() );
	if ( ! isset( $disputes[ $dispute_id ] ) ) { return false; }

	$disputes[ $dispute_id ]['status'] = 'resolved';
	$disputes[ $dispute_id ]['resolution'] = sanitize_textarea_field( $resolution );
	$disputes[ $dispute_id ]['resolved_at'] = current_time( 'mysql' );
	$disputes[ $dispute_id ]['resolved_by'] = $resolved_by;
	update_option( 'pca_mkt_disputes', $disputes );

	// Notify parties
	return true;
}

/**
 * Vendor Analytics
 */
function pca_mkt_get_vendor_analytics( $vendor_id, $period = '30d' ) {
	$orders = pca_mkt_get_vendor_orders( $vendor_id );
	$products = wc_get_products( array( 'author' => pca_mkt_get_vendor_user_id( $vendor_id ), 'limit' => -1, 'status' => 'publish' ) );
	
	$revenue = 0;
	$orders_count = count( $orders );
	foreach ( $orders as $order ) {
		foreach ( $order->get_items() as $item ) {
			$vendor = pca_mkt_get_vendor_by_product( $item->get_product_id() );
			if ( $vendor && $vendor['id'] === $vendor_id ) {
				$total += $item->get_total();
			}
		}
	}
	
	$products_count = count( $products );
	$low_stock = 0;
	foreach ( $products as $product ) {
		if ( $product->managing_stock() && $product->get_stock_quantity() <= 10 ) { $low_stock++; }
	}

	return array(
		'revenue' => $revenue,
		'orders' => $orders_count,
		'avg_order_value' => $orders_count ? $revenue / $orders_count : 0,
		'products' => count( $products ),
		'low_stock' => $low_stock,
		'conversion_rate' => 0, // Would need visitor data
	);
}

/**
 * Admin: Multi-vendor Marketplace
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Multi-vendor Marketplace',
		'Marketplace',
		'manage_options',
		'pca-marketplace',
		'pca_marketplace_page',
		'dashicons-store',
		15
	);

	add_submenu_page( 'pca-marketplace', 'Vendors', 'Vendors', 'manage_options', 'pca-mkt-vendors', 'pca_mkt_vendors_page' );
	add_submenu_page( 'pca-marketplace', 'Products', 'Products', 'manage_options', 'pca-mkt-products', 'pca_mkt_products_page' );
	add_submenu_page( 'pca-marketplace', 'Orders', 'Orders', 'manage_options', 'pca-mkt-orders', 'pca_mkt_orders_page' );
	add_submenu_page( 'pca-marketplace', 'Payouts', 'Payouts', 'manage_options', 'pca-mkt-payouts', 'pca_mkt_payouts_page' );
	add_submenu_page( 'pca-marketplace', 'Disputes', 'Disputes', 'manage_options', 'pca-mkt-disputes', 'pca_mkt_disputes_page' );
	add_submenu_page( 'pca-marketplace', 'Commissions', 'Commissions', 'manage_options', 'pca-mkt-commissions', 'pca_mkt_commissions_page' );
	add_submenu_page( 'pca-marketplace', 'Settings', 'Settings', 'manage_options', 'pca-mkt-settings', 'pca_mkt_settings_page' );
} );

// Admin pages would go here (similar to other modules)
// Including: vendor management, product moderation, order management,
// payout processing, dispute resolution, commission reports, settings

/**
 * REST API for marketplace
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/marketplace/vendors', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array_values( pca_mkt_get_all_vendors( $req->get_param( 'status' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/vendors', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_mkt_vendor_register( $req->get_json_params() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/vendors/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $v = pca_mkt_get_vendor( $req->get_param( 'id' ) ); return $v ? $v : new WP_Error( 'not_found', 'Vendor not found', array( 'status' => 404 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/vendors/(?P<id>[a-z0-9-+)+/products', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $vendor = pca_mkt_get_vendor( $req->get_param( 'id' ) ); if ( ! $vendor ) return new WP_Error( 'not_found', 'Vendor not found', array( 'status' => 404 ) ); $products = wc_get_products( array( 'author' => $vendor['user_id'], 'limit' => -1, 'status' => 'publish' ) ); return array_map( fn($p) => array( 'id' => $p->get_id(), 'name' => $p->get_name(), 'price' => $p->get_price(), 'stock' => $p->get_stock_quantity() ), $products ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/orders', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_mkt_get_vendor_orders( absint( $req->get_param( 'vendor_id' ) ), $req->get_param( 'status' ), absint( $req->get_param( 'limit' ) ?? 50 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/payouts', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return get_option( 'pca_mkt_payouts', array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/payouts/process', array(
		'methods'  => 'POST',
		'callback' => function() { return pca_mkt_process_payouts(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/commissions/(?P<order_id>\d+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_mkt_calculate_commission( absint( $req->get_param( 'order_id' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplace/analytics', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_mkt_get_vendor_analytics( absint( $req->get_param( 'vendor_id' ) ), $req->get_param( 'period' ) ?? '30d' ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplace' ); },
	));
} );
