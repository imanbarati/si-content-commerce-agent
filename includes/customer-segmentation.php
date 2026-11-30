<?php
/**
 * Customer Segmentation + Personalization
 * 
 * - RFM (Recency, Frequency, Monetary) segmentation
 * - LTV (Lifetime Value) prediction
 * - Personalized price rules
 * - Dynamic content blocks
 * - Behavioral triggers
 * - Cohort analysis
 * - Churn prediction
 * - Product recommendations
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Calculate RFM scores for all customers
 */
function pca_cust_calculate_rfm() {
	if ( ! class_exists( 'WooCommerce' ) ) { return false; }
	
	global $wpdb;
	
	$orders = $wpdb->get_results( $wpdb->prepare(
		"SELECT 
			u.ID as user_id,
			u.user_email,
			MAX(o.post_date) as last_order,
			COUNT(o.ID) as frequency,
			SUM(o.total_sales) as monetary
		FROM {$wpdb->posts} o
		JOIN {$wpdb->users} u ON u.ID = o.post_author
		WHERE o.post_type = 'shop_order'
		  AND o.post_status IN ('wc-completed','wc-processing','wc-on-hold')
		GROUP BY u.ID, u.user_email",
		0
	), ARRAY_A );
	
	if ( empty( $orders ) ) { return array(); }
	
	// Calculate RFM percentiles
	$recencies = array_column( $orders, 'last_order' );
	$frequencies = array_column( $orders, 'frequency' );
	$monetaries = array_column( $orders, 'monetary' );
	
	$r_percentiles = pca_cust_percentiles( $recencies );
	$f_percentiles = pca_cust_percentiles( $frequencies );
	$m_percentiles = pca_cust_percentiles( $monetaries );
	
	$segments = array();
	foreach ( $orders as $order ) {
		$user_id = $order['user_id'];
		
		// Recency: lower days = higher score
		$days_since = ( time() - strtotime( $order['last_order'] ) ) / 86400;
		$r_score = pca_cust_score_from_percentile( $days_since, $r_percentiles, true );
		
		// Frequency & Monetary: higher = higher score
		$f_score = pca_cust_score_from_percentile( $order['frequency'], $f_percentiles );
		$m_score = pca_cust_score_from_percentile( $order['monetary'], $m_percentiles );
		
		$rfm = $r_score * 100 + $f_score * 10 + $m_score;
		
		$segment = pca_cust_rfm_segment( $r_score, $f_score, $m_score );
		
		$segments[ $user_id ] = array(
			'user_id'     => $user_id,
			'email'       => $order['user_email'],
			'r_score'     => $r_score,
			'f_score'     => $f_score,
			'm_score'     => $m_score,
			'rfm_score'   => $rfm,
			'segment'     => $segment,
			'last_order'  => $order['last_order'],
			'frequency'   => (int) $order['frequency'],
			'monetary'    => (float) $order['monetary'],
			'updated'     => current_time( 'mysql' ),
		);
	}
	
	update_option( 'pca_cust_rfm_segments', $segments );
	pca_log( 'RFM segmentation completed for ' . count( $segments ) . ' customers' );
	
	return $segments;
}

function pca_cust_percentiles( $values ) {
	sort( $values );
	$count = count( $values );
	$percentiles = array();
	for ( $i = 1; $i <= 4; $i++ ) {
		$index = floor( $count * $i / 5 );
		$percentiles[] = $values[ max( 0, min( $index, $count - 1 ) ) ];
	}
	return $percentiles;
}

function pca_cust_score_from_percentile( $value, $percentiles, $reverse = false ) {
	if ( empty( $percentiles ) ) { return 3; }
	
	$score = 1;
	foreach ( $percentiles as $p ) {
		if ( $reverse ) {
			if ( $value <= $p ) { break; }
		} else {
			if ( $value >= $p ) { break; }
		}
		$score++;
	}
	return min( 5, max( 1, $score ) );
}

function pca_cust_rfm_segment( $r, $f, $m ) {
	if ( $r >= 4 && $f >= 4 && $m >= 4 ) return 'Champions';
	if ( $r >= 3 && $f >= 4 && $m >= 4 ) return 'Loyal Customers';
	if ( $r >= 4 && $f >= 3 && $m >= 3 ) return 'Potential Loyalists';
	if ( $r >= 3 && $f >= 3 && $m >= 3 ) return 'Promising';
	if ( $r >= 4 && $f <= 2 && $m >= 4 ) return 'New Customers';
	if ( $r >= 3 && $f <= 2 && $m <= 2 ) return 'Need Attention';
	if ( $r <= 2 && $f >= 4 && $m >= 4 ) return 'At Risk';
	if ( $r <= 2 && $f <= 2 && $m <= 2 ) return 'Lost';
	return 'Others';
}

/**
 * LTV Prediction (simplified)
 */
function pca_cust_predict_ltv( $user_id ) {
	$segments = get_option( 'pca_cust_rfm_segments', array() );
	if ( ! isset( $segments[ $user_id ] ) ) { return 0; }
	
	$customer = $segments[ $user_id ];
	
	// Simplified LTV = (Average Order Value) x (Purchase Frequency per year) x (Customer Lifespan in years)
	$avg_order = $customer['monetary'] / max( 1, $customer['frequency'] );
	$first_order = get_user_meta( $user_id, '_pca_first_order_date', true );
	$lifespan_years = $first_order ? ( ( time() - strtotime( $first_order ) ) / 31536000 ) : 1;
	$ltv = $avg_order * $customer['frequency'] * max( 1, $lifespan_years );
	
	update_user_meta( $user_id, '_pca_ltv', $ltv );
	return $ltv;
}

/**
 * Churn Prediction
 */
function pca_cust_churn_risk( $user_id ) {
	$segments = get_option( 'pca_cust_rfm_segments', array() );
	if ( ! isset( $segments[ $user_id ] ) ) { return 'unknown'; }
	
	$customer = $segments[ $user_id ];
	$days_since = ( time() - strtotime( $customer['last_order'] ) ) / 86400;
	
	$avg_cycle = 365 / max( 1, $customer['frequency'] );
	$ratio = $days_since / max( 1, $avg_cycle );
	
	if ( $ratio > 3 ) return 'high';
	if ( $ratio > 2 ) return 'medium';
	if ( $ratio > 1 ) return 'low';
	return 'none';
}

/**
 * Product Recommendations (collaborative filtering simplified)
 */
function pca_cust_recommend_products( $user_id, $limit = 5 ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return array(); }
	
	global $wpdb;
	
	// Get user's purchase history
	$user_products = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT pm.meta_value FROM {$wpdb->postmeta} pm
		JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		JOIN {$wpdb->posts} o ON o.ID = p.post_parent
		WHERE pm.meta_key = '_sku'
		  AND o.post_author = %d
		  AND o.post_type = 'shop_order'
		  AND o.post_status IN ('wc-completed','wc-processing')",
		$user_id
	) );
	
	if ( empty( $user_products ) ) {
		// Return best sellers
		return pca_cust_best_sellers( $limit );
	}
	
	// Find customers who bought similar products
	$similar_customers = $wpdb->get_col( $wpdb->prepare(
		"SELECT DISTINCT o.post_author FROM {$wpdb->posts} p
		JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_sku'
		JOIN {$wpdb->posts} o ON o.ID = p.post_parent
		WHERE pm.meta_value IN (" . implode( ',', array_fill( 0, count( $user_products ), '%s' ) ) . ")
		  AND o.post_author != %d
		  AND o.post_type = 'shop_order'
		  AND o.post_status IN ('wc-completed','wc-processing')",
		array_merge( $user_products, array( $user_id ) )
	) );
	
	if ( empty( $similar_customers ) ) {
		return pca_cust_best_sellers( $limit );
	}
	
	// Get products bought by similar customers but not by this user
	$placeholders = implode( ',', array_fill( 0, count( $similar_customers ), '%d' ) );
	$recommended = $wpdb->get_results( $wpdb->prepare(
		"SELECT pm.meta_value as sku, COUNT(DISTINCT o.post_author) as buyer_count
		FROM {$wpdb->postmeta} pm
		JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		JOIN {$wpdb->posts} o ON o.ID = p.post_parent
		WHERE pm.meta_key = '_sku'
		  AND o.post_author IN ( $placeholders )
		  AND o.post_type = 'shop_order'
		  AND o.post_status IN ('wc-completed','wc-processing')
		  AND pm.meta_value NOT IN (" . implode( ',', array_fill( 0, count( $user_products ), '%s' ) ) . ")
		GROUP BY pm.meta_value
		ORDER BY buyer_count DESC
		LIMIT %d",
		array_merge( $similar_customers, $user_products, array( $limit ) )
	), ARRAY_A );
	
	$skus = array_column( $recommended, 'sku' );
	$products = array();
	foreach ( $skus as $sku ) {
		$product_id = wc_get_product_id_by_sku( $sku );
		if ( $product_id ) { $products[] = wc_get_product( $product_id ); }
	}
	
	return $products;
}

function pca_cust_best_sellers( $limit = 5 ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return array(); }
	
	global $wpdb;
	$skus = $wpdb->get_col( $wpdb->prepare(
		"SELECT pm.meta_value FROM {$wpdb->postmeta} pm
		JOIN {$wpdb->posts} p ON p.ID = pm.post_id
		JOIN {$wpdb->posts} o ON o.ID = p.post_parent
		WHERE pm.meta_key = '_sku'
		  AND o.post_type = 'shop_order'
		  AND o.post_status IN ('wc-completed','wc-processing')
		GROUP BY pm.meta_value
		ORDER BY COUNT(*) DESC
		LIMIT %d",
		$limit
	) );
	
	$products = array();
	foreach ( $skus as $sku ) {
		$product_id = wc_get_product_id_by_sku( $sku );
		if ( $product_id ) { $products[] = wc_get_product( $product_id ); }
	}
	return $products;
}

/**
 * Dynamic Pricing Rules
 */
function pca_cust_dynamic_price( $product_id, $user_id = 0 ) {
	$product = wc_get_product( $product_id );
	if ( ! $product ) { return false; }
	
	$base_price = $product->get_price();
	$rules = get_option( 'pca_cust_pricing_rules', array() );
	
	if ( empty( $rules ) ) { return $base_price; }
	
	$adjusted = $base_price;
	foreach ( $rules as $rule ) {
		if ( ! $rule['enabled'] ) { continue; }
		
		$match = true;
		
		// Segment match
		if ( ! empty( $rule['segment'] ) && $user_id ) {
			$segments = get_option( 'pca_cust_rfm_segments', array() );
			$user_segment = $segments[ $user_id ]['segment'] ?? 'Others';
			if ( ! in_array( $user_segment, $rule['segment'] ) ) { $match = false; }
		}
		
		// Churn risk match
		if ( ! empty( $rule['churn_risk'] ) && $user_id ) {
			$churn = pca_cust_churn_risk( $user_id );
			if ( ! in_array( $churn, $rule['churn_risk'] ) ) { $match = false; }
		}
		
		// LTV tier match
		if ( ! empty( $rule['ltv_tier'] ) && $user_id ) {
			$ltv = get_user_meta( $user_id, '_pca_ltv', true );
			$tier = pca_cust_ltv_tier( $ltv );
			if ( ! in_array( $tier, $rule['ltv_tier'] ) ) { $match = false; }
		}
		
		if ( $match ) {
			if ( $rule['type'] === 'discount' ) {
				$adjusted = $adjusted * ( 1 - $rule['value'] / 100 );
			} elseif ( $rule['type'] === 'fixed' ) {
				$adjusted = $rule['value'];
			} elseif ( $rule['type'] === 'markup' ) {
				$adjusted = $adjusted * ( 1 + $rule['value'] / 100 );
			}
		}
	}
	
	return max( 0, round( $adjusted, 2 ) );
}
add_filter( 'woocommerce_product_get_price', function( $price, $product ) {
	if ( is_admin() ) { return $price; }
	$user_id = get_current_user_id();
	$dynamic = pca_cust_dynamic_price( $product->get_id(), $user_id );
	return $dynamic !== false ? $dynamic : $price;
}, 10, 2 );

function pca_cust_ltv_tier( $ltv ) {
	if ( $ltv >= 10000000 ) return 'platinum';
	if ( $ltv >= 5000000 ) return 'gold';
	if ( $ltv >= 1000000 ) return 'silver';
	return 'bronze';
}

/**
 * Dynamic Content Blocks
 */
function pca_cust_dynamic_content( $block_id, $user_id = 0 ) {
	$blocks = get_option( 'pca_cust_content_blocks', array() );
	if ( ! isset( $blocks[ $block_id ] ) ) { return ''; }
	
	$block = $blocks[ $block_id ];
	if ( ! $block['enabled'] ) { return ''; }
	
	// Check conditions
	if ( ! empty( $block['conditions'] ) ) {
		foreach ( $block['conditions'] as $condition ) {
			$match = pca_cust_check_condition( $condition, $user_id );
			if ( ! $match ) { return ''; }
		}
	}
	
	return $block['content'];
}
function pca_cust_check_condition( $condition, $user_id ) {
	$type = $condition['type'] ?? '';
	$operator = $condition['operator'] ?? 'equals';
	$value = $condition['value'] ?? '';
	
	if ( $type === 'segment' && $user_id ) {
		$segments = get_option( 'pca_cust_rfm_segments', array() );
		$user_segment = $segments[ $user_id ]['segment'] ?? 'Others';
		return $operator === 'equals' ? $user_segment === $value : $user_segment !== $value;
	}
	if ( $type === 'churn' && $user_id ) {
		$churn = pca_cust_churn_risk( $user_id );
		return $operator === 'equals' ? $churn === $value : $churn !== $value;
	}
	if ( $type === 'ltv_tier' && $user_id ) {
		$ltv = get_user_meta( $user_id, '_pca_ltv', true );
		$tier = pca_cust_ltv_tier( $ltv );
		return $operator === 'equals' ? $tier === $value : $tier !== $value;
	}
	if ( $type === 'logged_in' ) {
		return $operator === 'equals' ? is_user_logged_in() : ! is_user_logged_in();
	}
	if ( $type === 'cart_value' && $user_id ) {
		// Would need cart API
		return true;
	}
	return true;
}

/**
 * Shortcode for dynamic content
 */
add_shortcode( 'pca_dynamic_content', function( $atts ) {
	$atts = shortcode_atts( array( 'block' => '' ), $atts, 'pca_dynamic_content' );
	if ( empty( $atts['block'] ) ) { return ''; }
	return pca_cust_dynamic_content( $atts['block'], get_current_user_id() );
} );

/**
 * Behavioral Triggers
 */
function pca_cust_behavioral_trigger( $event, $user_id, $data = array() ) {
	$triggers = get_option( 'pca_cust_triggers', array() );
	
	foreach ( $triggers as $trigger ) {
		if ( ! $trigger['enabled'] ) { continue; }
		if ( $trigger['event'] !== $event ) { continue; }
		
		// Check conditions
		$match = true;
		foreach ( $trigger['conditions'] as $condition ) {
			if ( ! pca_cust_check_condition( $condition, $user_id ) ) {
				$match = false; break;
			}
		}
		if ( ! $match ) { continue; }
		
		// Execute actions
		foreach ( $trigger['actions'] as $action ) {
			pca_cust_execute_action( $action, $user_id, $data );
		}
	}
}
function pca_cust_execute_action( $action, $user_id, $data ) {
	switch ( $action['type'] ) {
		case 'email':
			if ( function_exists( 'pca_email_send_campaign' ) ) {
				pca_email_send_campaign( $action['subject'], $action['html'], '', array( 'email' => get_userdata( $user_id )->user_email ) );
			}
			break;
		case 'coupon':
			if ( class_exists( 'WooCommerce' ) ) {
				$coupon = new WC_Coupon();
				$coupon->set_code( 'AUTO-' . wp_generate_password( 8, false ) );
				$coupon->set_amount( $action['value'] );
				$coupon->set_discount_type( $action['discount_type'] ?? 'percent' );
				$coupon->set_usage_limit( 1 );
				$coupon->set_email_restrictions( array( get_userdata( $user_id )->user_email ) );
				$coupon->save();
			}
			break;
		case 'tag':
			update_user_meta( $user_id, '_pca_tags', array_merge( get_user_meta( $user_id, '_pca_tags', true ) ?: array(), array( $action['value'] ) ) );
			break;
		case 'webhook':
			if ( function_exists( 'pca_trigger_webhook' ) ) {
				pca_trigger_webhook( 'behavioral_trigger', array( 'user_id' => $user_id, 'action' => $action, 'data' => $data ) );
			}
			break;
	}
}

// Hook triggers
add_action( 'woocommerce_order_status_completed', function( $order_id ) {
	$order = wc_get_order( $order_id );
	pca_cust_behavioral_trigger( 'purchase', $order->get_customer_id(), array( 'order_id' => $order_id ) );
} );
add_action( 'woocommerce_cart_abandoned', function( $order_id ) {
	$order = wc_get_order( $order_id );
	pca_cust_behavioral_trigger( 'cart_abandon', $order->get_customer_id(), array( 'order_id' => $order_id ) );
} );

/**
 * Admin: Customer Segmentation
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Customer Segmentation',
		'Segmentation',
		'manage_options',
		'pca-segmentation',
		'pca_segmentation_page'
	);
} );

function pca_segmentation_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	if ( isset( $_POST['pca_cust_calculate_rfm'] ) ) {
		check_admin_referer( 'pca_cust_rfm' );
		pca_cust_calculate_rfm();
		echo '<div class="notice notice-success"><p>RFM segmentation completed.</p></div>';
	}
	
	// Handle pricing rule
	if ( isset( $_POST['pca_cust_pricing_rule'] ) ) {
		check_admin_referer( 'pca_cust_pricing' );
		$rules = get_option( 'pca_cust_pricing_rules', array() );
		$rules[] = array(
			'id'          => wp_generate_uuid4(),
			'enabled'     => true,
			'type'        => sanitize_key( $_POST['rule_type'] ),
			'value'       => (float) $_POST['rule_value'],
			'segment'     => array_map( 'trim', explode( ',', $_POST['rule_segment'] ) ),
			'churn_risk'  => array_map( 'trim', explode( ',', $_POST['rule_churn'] ) ),
			'ltv_tier'    => array_map( 'trim', explode( ',', $_POST['rule_ltv'] ) ),
		);
		update_option( 'pca_cust_pricing_rules', $rules );
		echo '<div class="notice notice-success"><p>Pricing rule added.</p></div>';
	}
	
	// Handle content block
	if ( isset( $_POST['pca_cust_content_block'] ) ) {
		check_admin_referer( 'pca_cust_content' );
		$blocks = get_option( 'pca_cust_content_blocks', array() );
		$blocks[ sanitize_key( $_POST['block_id'] ) ] = array(
			'enabled'     => true,
			'content'     => wp_kses_post( $_POST['block_content'] ),
			'conditions'  => json_decode( stripslashes( $_POST['block_conditions'] ), true ),
		);
		update_option( 'pca_cust_content_blocks', $blocks );
		echo '<div class="notice notice-success"><p>Content block added.</p></div>';
	}
	
	// Handle trigger
	if ( isset( $_POST['pca_cust_trigger'] ) ) {
		check_admin_referer( 'pca_cust_trigger' );
		$triggers = get_option( 'pca_cust_triggers', array() );
		$triggers[] = array(
			'id'         => wp_generate_uuid4(),
			'enabled'    => true,
			'event'      => sanitize_key( $_POST['trigger_event'] ),
			'conditions' => json_decode( stripslashes( $_POST['trigger_conditions'] ), true ),
			'actions'    => json_decode( stripslashes( $_POST['trigger_actions'] ), true ),
		);
		update_option( 'pca_cust_triggers', $triggers );
		echo '<div class="notice notice-success"><p>Trigger added.</p></div>';
	}
	
	$segments = get_option( 'pca_cust_rfm_segments', array() );
	$rules = get_option( 'pca_cust_pricing_rules', array() );
	$blocks = get_option( 'pca_cust_content_blocks', array() );
	$triggers = get_option( 'pca_cust_triggers', array() );
	?>
	<div class="wrap pca-segmentation-wrap">
		<h1>Customer Segmentation & Personalization</h1>
		
		<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:20px;">
			<button type="button" class="button button-primary" onclick="if(confirm('Recalculate RFM for all customers?')){document.getElementById('pca-rfm-form').submit()}">Recalculate RFM</button>
			<form id="pca-rfm-form" method="post" style="display:inline;"><?php wp_nonce_field( 'pca_cust_rfm' ); ?><input type="hidden" name="pca_cust_calculate_rfm" value="1"></form>
		</div>
		
		<h2>RFM Segments (<?php echo count( $segments ); ?> customers)</h2>
		<?php if ( empty( $segments ) ) : ?>
		<p>No segments calculated yet. Click "Recalculate RFM" above.</p>
		<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th>Segment</th><th>Count</th><th>Avg Frequency</th><th>Avg Monetary</th><th>Avg Recency (days)</th></tr></thead>
			<tbody>
			<?php
			$summary = array();
			foreach ( $segments as $s ) { $summary[ $s['segment'] ][] = $s; }
			foreach ( $summary as $name => $custs ) :
				$avg_f = array_sum( array_column( $custs, 'frequency' ) ) / count( $custs );
				$avg_m = array_sum( array_column( $custs, 'monetary' ) ) / count( $custs );
				$avg_r = array_sum( array_map( fn($c) => (time()-strtotime($c['last_order']))/86400, $custs ) ) / count( $custs );
			?>
			<tr><td><strong><?php echo esc_html( $name ); ?></strong></td><td><?php echo count( $custs ); ?></td><td><?php echo round( $avg_f, 1 ); ?></td><td><?php echo number_format( $avg_m, 0, '.', ',' ); ?></td><td><?php echo round( $avg_r, 1 ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php endif; ?>
		
		<hr>
		
		<h2>Dynamic Pricing Rules</h2>
		<form method="post" style="margin-bottom:20px;">
			<?php wp_nonce_field( 'pca_cust_pricing' ); ?>
			<input type="hidden" name="pca_cust_pricing_rule" value="1">
			<table class="form-table" style="display:inline-table;">
				<tr><th><label>Type</label></th><td><select name="rule_type"><option value="discount">Discount %</option><option value="markup">Markup %</option><option value="fixed">Fixed Price</option></select></td></tr>
				<tr><th><label>Value</label></th><td><input type="number" step="0.01" name="rule_value" class="small-text" placeholder="10" required></td></tr>
				<tr><th><label>Segments (comma-separated)</label></th><td><input type="text" name="rule_segment" class="regular-text" placeholder="Champions,Loyal Customers"></td></tr>
				<tr><th><label>Churn Risk (comma-separated)</label></th><td><input type="text" name="rule_churn" class="regular-text" placeholder="high,medium"></td></tr>
				<tr><th><label>LTV Tiers (comma-separated)</label></th><td><input type="text" name="rule_ltv" class="regular-text" placeholder="gold,platinum"></td></tr>
			</table>
			<?php submit_button( 'Add Pricing Rule', 'secondary' ); ?>
		</form>
		
		<?php if ( $rules ) : ?>
		<table class="widefat striped"><thead><tr><th>Type</th><th>Value</th><th>Segments</th><th>Churn</th><th>LTV</th><th>Actions</th></tr></thead><tbody>
		<?php foreach ( $rules as $i => $r ) : ?><tr><td><?php echo esc_html( $r['type'] ); ?></td><td><?php echo esc_html( $r['value'] ); ?></td><td><?php echo esc_html( implode( ',', $r['segment'] ) ); ?></td><td><?php echo esc_html( implode( ',', $r['churn_risk'] ) ); ?></td><td><?php echo esc_html( implode( ',', $r['ltv_tier'] ) ); ?></td><td><form method="post" style="display:inline;"><?php wp_nonce_field( 'pca_cust_pricing' ); ?><input type="hidden" name="pca_cust_delete_rule" value="1"><input type="hidden" name="rule_index" value="<?php echo $i; ?>">
		<?php submit_button( 'Delete', 'secondary', 'pca_cust_delete_rule', false ); ?></form></td></tr>
		<?php endforeach; ?></tbody></table>
		<?php endif; ?>
		
		<hr>
		
		<h2>Dynamic Content Blocks</h2>
		<form method="post" style="margin-bottom:20px;">
			<?php wp_nonce_field( 'pca_cust_content' ); ?><input type="hidden" name="pca_cust_content_block" value="1">
			<table class="form-table" style="display:inline-table;">
				<tr><th><label>Block ID</label></th><td><input type="text" name="block_id" class="regular-text" placeholder="hero-banner" required></td></tr>
				<tr><th><label>Content (HTML)</label></th><td><textarea name="block_content" rows="4" class="large-text"></textarea></td></tr>
				<tr><th><label>Conditions (JSON)</label></th><td><textarea name="block_conditions" rows="3" class="large-text code" placeholder='[{"type":"segment","operator":"equals","value":"Champions"}]'></textarea></td></tr>
			</table>
			<?php submit_button( 'Add Content Block', 'secondary' ); ?>
		</form>
		<?php if ( $blocks ) : ?><table class="widefat striped"><thead><tr><th>ID</th><th>Enabled</th><th>Conditions</th><th>Actions</th></tr></thead><tbody><?php foreach ( $blocks as $id => $b ) : ?><tr><td><?php echo esc_html( $id ); ?></td><td><?php echo $b['enabled'] ? 'Yes' : 'No'; ?></td><td><?php echo esc_html( wp_json_encode( $b['conditions'] ) ); ?></td><td><form method="post"><input type="hidden" name="pca_cust_delete_block" value="1"><input type="hidden" name="block_id" value="<?php echo esc_attr( $id ); ?>"><?php submit_button( 'Delete', 'secondary', 'pca_cust_delete_block', false ); ?></form></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
		
		<hr>
		
		<h2>Behavioral Triggers</h2>
		<form method="post" style="margin-bottom:20px;">
			<?php wp_nonce_field( 'pca_cust_trigger' ); ?><input type="hidden" name="pca_cust_trigger" value="1">
			<table class="form-table" style="display:inline-table;">
				<tr><th><label>Event</label></th><td><select name="trigger_event"><option value="purchase">Purchase</option><option value="cart_abandon">Cart Abandon</option><option value="signup">Signup</option><option value="login">Login</option></select></td></tr>
				<tr><th><label>Conditions (JSON)</label></th><td><textarea name="trigger_conditions" rows="3" class="large-text code" placeholder='[{"type":"churn","operator":"equals","value":"high"}]'></textarea></td></tr>
				<tr><th><label>Actions (JSON)</label></th><td><textarea name="trigger_actions" rows="3" class="large-text code" placeholder='[{"type":"email","subject":"We miss you!","html":"..."},{"type":"coupon","value":10,"discount_type":"percent"}]'></textarea></td></tr>
			</table>
			<?php submit_button( 'Add Trigger', 'secondary' ); ?>
		</form>
		<?php if ( $triggers ) : ?><table class="widefat striped"><thead><tr><th>Event</th><th>Conditions</th><th>Actions</th><th>Enabled</th></tr></thead><tbody><?php foreach ( $triggers as $i => $t ) : ?><tr><td><?php echo esc_html( $t['event'] ); ?></td><td><?php echo esc_html( wp_json_encode( $t['conditions'] ) ); ?></td><td><?php echo esc_html( wp_json_encode( $t['actions'] ) ); ?></td><td><?php echo $t['enabled'] ? 'Yes' : 'No'; ?></td></tr><?php endforeach; ?></tbody></table><?php endif; ?>
	</div>
	<?php
}

/**
 * REST API for segmentation
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/segmentation/rfm', array(
		'methods'  => 'GET',
		'callback' => function() { return get_option( 'pca_cust_rfm_segments', array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'segmentation' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/segmentation/ltv', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'ltv' => pca_cust_predict_ltv( absint( $req->get_param( 'user_id' ) ?? 0 ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'segmentation' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/segmentation/recommend', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $products = pca_cust_recommend_products( absint( $req->get_param( 'user_id' ) ?? 0 ), absint( $req->get_param( 'limit' ) ?? 5 ) ); return array_values( array_map( fn($p) => $p ? array( 'id' => $p->get_id(), 'name' => $p->get_name(), 'price' => $p->get_price(), 'image' => $p->get_image_id() ? wp_get_attachment_url( $p->get_image_id() ) : '' ) : null, $products ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'segmentation' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/segmentation/dynamic-price', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return array( 'price' => pca_cust_dynamic_price( absint( $data['product_id'] ?? 0 ), absint( $data['user_id'] ?? 0 ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'segmentation' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/segmentation/content', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'content' => pca_cust_dynamic_content( sanitize_key( $req->get_param( 'block_id' ) ), absint( $req->get_param( 'user_id' ) ?? 0 ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'segmentation' ); },
	));
} );
