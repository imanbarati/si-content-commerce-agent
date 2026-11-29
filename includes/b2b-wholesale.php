<?php
/**
 * B2B Wholesale Features
 * 
 * - Tiered pricing (volume discounts, customer groups)
 * - Net payment terms (Net 30, Net 60, Net 90)
 * - Quote management (RFQ, quotes, approval workflow)
 * - Customer-specific catalogs and pricing
 * - Minimum order quantities (MOQ)
 * - Purchase order processing
 * - Credit limits and credit checking
 * - Sales rep assignments and commissions
 * - Quick order forms and reorder lists
 * - Bulk order discounts
 * - Contract pricing
 * - Tax exemption handling
 * - Shipping accounts (UPS/FedEx account numbers)
 * - Blanket orders and scheduled deliveries
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * B2B Settings
 */
function pca_b2b_get_settings() {
	return get_option( 'pca_b2b_settings', array(
		'enabled'           => false,
		'registration'      => 'approval', // open, approval, invite_only
		'min_order_amount'  => 0,
		'tax_exempt_default'=> false,
		'credit_check'      => true,
		'default_terms'     => 'net_30', // net_15, net_30, net_45, net_60, net_90, cod, prepay
		'credit_limit_default' => 0,
		'moq_enabled'       => true,
		'volume_discounts'  => true,
		'contract_pricing'  => true,
		'quick_order'       => true,
		'requisition_lists' => true,
		'sales_rep_commission' => 0,
		'commission_type'   => 'percentage', // percentage, fixed
		'tax_exempt_field'  => true,
		'shipping_accounts' => true,
		'blanket_orders'    => true,
	) );
}

function pca_b2b_save_settings( $settings ) {
	return update_option( 'pca_b2b_settings', $settings );
}

/**
 * Customer Groups
 */
function pca_b2b_get_groups() {
	return get_option( 'pca_b2b_groups', array(
		'wholesale' => array(
			'name' => 'Wholesale',
			'discount' => 20,
			'discount_type' => 'percentage',
			'min_order' => 500,
			'payment_terms' => 'net_30',
			'credit_limit' => 10000,
			'tax_exempt' => false,
			'shipping_discount' => 0,
		),
		'distributor' => array(
			'name' => 'Distributor',
			'discount' => 35,
			'discount_type' => 'percentage',
			'min_order' => 2000,
			'payment_terms' => 'net_60',
			'credit_limit' => 50000,
			'tax_exempt' => true,
			'shipping_discount' => 10,
		),
		'vip' => array(
			'name' => 'VIP / Key Account',
			'discount' => 50,
			'discount_type' => 'percentage',
			'min_order' => 5000,
			'payment_terms' => 'net_90',
			'credit_limit' => 100000,
			'tax_exempt' => true,
			'shipping_discount' => 20,
		),
	) );
}

function pca_b2b_save_groups( $groups ) {
	return update_option( 'pca_b2b_groups', $groups );
}

/**
 * Get customer's B2B profile
 */
function pca_b2b_get_customer_profile( $user_id ) {
	return get_user_meta( $user_id, '_pca_b2b_profile', true ) ?: array(
		'group' => '',
		'company_name' => '',
		'tax_id' => '',
		'tax_exempt' => false,
		'tax_exempt_number' => '',
		'payment_terms' => '',
		'credit_limit' => 0,
		'credit_used' => 0,
		'sales_rep' => 0,
		'shipping_account_ups' => '',
		'shipping_account_fedex' => '',
		'shipping_account_dhl' => '',
		'approved' => false,
		'notes' => '',
	);
}

function pca_b2b_save_customer_profile( $user_id, $data ) {
	return update_user_meta( $user_id, '_pca_b2b_profile', $data );
}

/**
 * Get customer's group
 */
function pca_b2b_get_customer_group( $user_id ) {
	$profile = pca_b2b_get_customer_profile( $user_id );
	return $profile['group'] ?: '';
}

/**
 * Get customer's pricing for a product
 */
function pca_b2b_get_product_price( $product_id, $user_id = 0, $quantity = 1 ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return false; }
	
	$product = wc_get_product( $product_id );
	if ( ! $product ) { return false; }
	
	$base_price = $product->get_price();
	if ( ! $base_price ) { return $base_price; }
	
	if ( ! $user_id ) { $user_id = get_current_user_id(); }
	if ( ! $user_id ) { return $base_price; }
	
	$settings = pca_b2b_get_settings();
	if ( empty( $settings['enabled'] ) ) { return $base_price; }
	
	$profile = pca_b2b_get_customer_profile( $user_id );
	if ( empty( $profile['group'] ) ) { return $base_price; }
	
	$groups = pca_b2b_get_groups();
	$group = $groups[ $profile['group'] ] ?? null;
	if ( ! $group ) { return $base_price; }
	
	// Check MOQ
	if ( $settings['moq_enabled'] && $quantity < ( $group['min_order'] ?? 0 ) ) {
		return $base_price; // No discount if below MOQ
	}
	
	// Apply group discount
	$discount = $group['discount'] ?? 0;
	$discount_type = $group['discount_type'] ?? 'percentage';
	
	if ( $discount_type === 'percentage' ) {
		return round( $base_price * ( 1 - $discount / 100 ), 2 );
	} else {
		return max( 0, $base_price - $discount );
	}
}
add_filter( 'woocommerce_product_get_price', function( $price, $product ) {
	if ( is_admin() ) { return $price; }
	$user_id = get_current_user_id();
	$b2b_price = pca_b2b_get_product_price( $product->get_id(), $user_id, 1 );
	return $b2b_price !== false ? $b2b_price : $price;
}, 10, 2 );

/**
 * Volume discounts (quantity-based)
 */
function pca_b2b_get_volume_price( $product_id, $quantity, $user_id = 0 ) {
	$settings = pca_b2b_get_settings();
	if ( empty( $settings['volume_discounts'] ) ) { return false; }
	
	$volume_rules = get_option( 'pca_b2b_volume_rules', array() );
	$product_rules = $volume_rules[ $product_id ] ?? array();
	
	if ( empty( $product_rules ) ) { return false; }
	
	$base_price = pca_b2b_get_product_price( $product_id, $user_id, $quantity );
	if ( $base_price === false ) { return false; }
	
	// Sort rules by quantity descending
	usort( $product_rules, fn($a, $b) => $b['min_qty'] - $a['min_qty'] );
	
	foreach ( $product_rules as $rule ) {
		if ( $quantity >= $rule['min_qty'] ) {
			if ( $rule['type'] === 'percentage' ) {
				return round( $base_price * ( 1 - $rule['discount'] / 100 ), 2 );
			} else {
				return max( 0, $base_price - $rule['discount'] );
			}
		}
	}
	
	return $base_price;
}
add_filter( 'woocommerce_product_get_price', function( $price, $product ) {
	if ( is_admin() ) { return $price; }
	$user_id = get_current_user_id();
	$quantity = isset( $_REQUEST['quantity'] ) ? absint( $_REQUEST['quantity'] ) : 1;
	$vol_price = pca_b2b_get_volume_price( $product->get_id(), $quantity, $user_id );
	return $vol_price !== false ? $vol_price : $price;
}, 11, 2 );

/**
 * Contract pricing (customer-specific)
 */
function pca_b2b_get_contract_price( $product_id, $user_id ) {
	$contracts = get_option( 'pca_b2b_contracts', array() );
	$user_contracts = array_filter( $contracts, fn($c) => $c['customer_id'] == $user_id && $c['product_id'] == $product_id && $c['active'] );
	
	if ( empty( $user_contracts ) ) { return false; }
	
	// Get the most specific contract (by date range or quantity)
	$contract = array_values( $user_contracts )[0];
	
	if ( $contract['type'] === 'fixed' ) {
		return $contract['price'];
	} elseif ( $contract['type'] === 'discount' ) {
		$base = wc_get_product( $product_id )->get_price();
		return round( $base * ( 1 - $contract['value'] / 100 ), 2 );
	}
	return false;
}
add_filter( 'woocommerce_product_get_price', function( $price, $product ) {
	if ( is_admin() ) { return $price; }
	$user_id = get_current_user_id();
	$contract_price = pca_b2b_get_contract_price( $product->get_id(), $user_id );
	return $contract_price !== false ? $contract_price : $price;
}, 12, 2 );

/**
 * Payment terms
 */
function pca_b2b_get_payment_terms() {
	return array(
		'prepay' => 'Prepayment Required',
		'cod' => 'Cash on Delivery',
		'net_15' => 'Net 15 Days',
		'net_30' => 'Net 30 Days',
		'net_45' => 'Net 45 Days',
		'net_60' => 'Net 60 Days',
		'net_90' => 'Net 90 Days',
	);
}

function pca_b2b_get_due_date( $terms, $invoice_date = null ) {
	$invoice_date = $invoice_date ?: current_time( 'mysql' );
	$days = 0;
	
	switch ( $terms ) {
		case 'net_15': $days = 15; break;
		case 'net_30': $days = 30; break;
		case 'net_45': $days = 45; break;
		case 'net_60': $days = 60; break;
		case 'net_90': $days = 90; break;
		case 'cod':
		case 'prepay':
		default: $days = 0; break;
	}
	
	return date( 'Y-m-d', strtotime( $invoice_date . " +{$days} days" ) );
}

/**
 * Credit limit checking
 */
function pca_b2b_check_credit( $user_id, $order_amount ) {
	$settings = pca_b2b_get_settings();
	if ( empty( $settings['credit_check'] ) ) { return array( 'allowed' => true ); }
	
	$profile = pca_b2b_get_customer_profile( $user_id );
	$credit_limit = $profile['credit_limit'] ?: 0;
	$credit_used = $profile['credit_used'] ?: 0;
	
	if ( $credit_limit <= 0 ) { return array( 'allowed' => true ); // No limit
	}
	
	$available = $credit_limit - $credit_used;
	if ( $order_amount > $available ) {
		return array(
			'allowed' => false,
			'message' => sprintf( 'Credit limit exceeded. Available: %s, Requested: %s', wc_price( $available ), wc_price( $order_amount ) ),
			'available' => $available,
		);
	}
	
	return array( 'allowed' => true, 'available' => $available );
}
add_filter( 'woocommerce_checkout_order_processed', function( $order_id ) {
	$order = wc_get_order( $order_id );
	$user_id = $order->get_customer_id();
	$check = pca_b2b_check_credit( $user_id, $order->get_total() );
	if ( ! $check['allowed'] ) {
		$order->update_status( 'on-hold', 'Credit limit exceeded: ' . $check['message'] );
		wc_add_notice( $check['message'], 'error' );
	}
} );

/**
 * Quote Management
 */
function pca_b2b_create_quote( $data ) {
	$quotes = get_option( 'pca_b2b_quotes', array() );
	$id = wp_generate_uuid4();
	
	$quotes[ $id ] = array(
		'id' => $id,
		'number' => 'B2B-' . strtoupper( substr( $id, 0, 8 ) ),
		'customer_id' => absint( $data['customer_id'] ),
		'sales_rep' => absint( $data['sales_rep'] ?? 0 ),
		'status' => 'draft', // draft, sent, accepted, rejected, expired, converted
		'items' => $data['items'] ?? array(),
		'subtotal' => 0,
		'tax' => 0,
		'shipping' => 0,
		'total' => 0,
		'payment_terms' => $data['payment_terms'] ?? 'net_30',
		'valid_until' => $data['valid_until'] ?? date( 'Y-m-d', strtotime( '+30 days' ) ),
		'notes' => sanitize_textarea_field( $data['notes'] ?? '' ),
		'created' => current_time( 'mysql' ),
		'updated' => current_time( 'mysql' ),
	);
	
	// Calculate totals
	$subtotal = 0;
	foreach ( $quotes[ $id ]['items'] as $item ) {
		$subtotal += (float) $item['price'] * (int) $item['quantity'];
	}
	$quotes[ $id ]['subtotal'] = $subtotal;
	$quotes[ $id ]['total'] = $subtotal + $quotes[ $id ]['tax'] + $quotes[ $id ]['shipping'];
	
	update_option( 'pca_b2b_quotes', $quotes );
	
	// Send to customer
	if ( $data['send_email'] ?? false ) {
		pca_b2b_send_quote_email( $id );
	}
	
	return $id;
}

function pca_b2b_send_quote_email( $quote_id ) {
	$quotes = get_option( 'pca_b2b_quotes', array() );
	if ( ! isset( $quotes[ $quote_id ] ) ) { return false; }
	
	$quote = $quotes[ $quote_id ];
	$customer = get_userdata( $quote['customer_id'] );
	if ( ! $customer ) { return false; }
	
	// Send email with quote details
	// Implementation depends on email system
	return true;
}

function pca_b2b_accept_quote( $quote_id ) {
	$quotes = get_option( 'pca_b2b_quotes', array() );
	if ( ! isset( $quotes[ $quote_id ] ) ) { return false; }
	
	$quote = $quotes[ $quote_id ];
	$quote['status'] = 'accepted';
	$quote['accepted_at'] = current_time( 'mysql' );
	
	// Create order from quote
	$order_id = pca_b2b_create_order_from_quote( $quote );
	if ( $order_id ) {
		$quote['order_id'] = $order_id;
		$quote['status'] = 'converted';
	}
	
	$quotes[ $quote_id ] = $quote;
	update_option( 'pca_b2b_quotes', $quotes );
	
	return $order_id;
}

function pca_b2b_create_order_from_quote( $quote ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return false; }
	
	$order = wc_create_order( array(
		'customer_id' => $quote['customer_id'],
		'status' => 'pending',
		'payment_method' => 'b2b_terms',
	) );
	
	if ( is_wp_error( $order ) ) { return false; }
	
	foreach ( $quote['items'] as $item ) {
		$product = wc_get_product( $item['product_id'] );
		if ( $product ) {
			$order->add_product( $product, $item['quantity'], array( 'price' => $item['price'] ) );
		}
	}
	
	$order->set_payment_terms( $quote['payment_terms'] );
	$order->calculate_totals();
	$order->save();
	
	return $order->get_id();
}

/**
 * Purchase Order processing
 */
function pca_b2b_process_purchase_order( $po_number, $customer_id, $items, $terms ) {
	// Create order from PO
	return pca_b2b_create_order_from_quote( array(
		'customer_id' => $customer_id,
		'items' => $items,
		'payment_terms' => $terms,
	) );
}

/**
 * Sales Rep management
 */
function pca_b2b_get_sales_reps() {
	return get_option( 'pca_b2b_sales_reps', array() );
}

function pca_b2b_save_sales_rep( $data ) {
	$reps = pca_b2b_get_sales_reps();
	$id = $data['id'] ?? wp_generate_uuid4();
	$reps[ $id ] = array_merge( array(
		'id' => $id,
		'user_id' => absint( $data['user_id'] ),
		'name' => sanitize_text_field( $data['name'] ),
		'email' => sanitize_email( $data['email'] ),
		'phone' => sanitize_text_field( $data['phone'] ),
		'territory' => sanitize_text_field( $data['territory'] ),
		'commission_rate' => (float) $data['commission_rate'] ?? 0,
		'commission_type' => sanitize_key( $data['commission_type'] ?? 'percentage' ),
		'active' => ! empty( $data['active'] ),
		'created' => current_time( 'mysql' ),
	), $data );
	
	update_option( 'pca_b2b_sales_reps', $reps );
	return $id;
}

function pca_b2b_calculate_commission( $sales_rep_id, $order_amount ) {
	$reps = pca_b2b_get_sales_reps();
	if ( ! isset( $reps[ $sales_rep_id ] ) ) { return 0; }
	
	$rep = $reps[ $sales_rep_id ];
	$rate = $rep['commission_rate'] ?? 0;
	$type = $rep['commission_type'] ?? 'percentage';
	
	if ( $type === 'percentage' ) {
		return round( $order_amount * $rate / 100, 2 );
	}
	return $rate;
}

/**
 * Quick Order Form
 */
function pca_b2b_quick_order_form() {
	$settings = pca_b2b_get_settings();
	if ( empty( $settings['quick_order'] ) ) { return ''; }
	
	ob_start();
	?>
	<div class="pca-b2b-quick-order" style="background:#f8f9fa;padding:20px;border-radius:4px;border:1px solid #ddd;">
		<h3>Quick Order</h3>
		<form id="pca-b2b-quick-order-form">
			<table class="widefat" style="width:100%;">
				<thead><tr><th>SKU</th><th>Product</th><th>Price</th><th>Qty</th><th>Total</th></tr></thead>
				<tbody id="pca-b2b-quick-order-items">
					<tr>
						<td><input type="text" name="sku[]" class="pca-b2b-sku" placeholder="Enter SKU" style="width:100%"></td>
						<td><span class="pca-b2b-product-name"></span></td>
						<td><span class="pca-b2b-price"></span></td>
						<td><input type="number" name="qty[]" value="1" min="1" class="small-text pca-b2b-qty"></td>
						<td><span class="pca-b2b-line-total">0.00</span></td>
				</tr>
				</tbody>
			</table>
			<p><button type="button" class="button" id="pca-b2b-add-row">Add Row</button> <button type="button" class="button button-primary" id="pca-b2b-submit">Add to Cart</button></p>
		</form>
	</div>
	<script>
	jQuery(document).ready(function($) {
		$('#pca-b2b-add-row').on('click', function() {
			$('#pca-b2b-quick-order-items').append(
				'<tr><td><input type="text" name="sku[]" class="pca-b2b-sku" placeholder="Enter SKU" style="width:100%"></td>' +
				'<td><span class="pca-b2b-product-name"></span></td>' +
				'<td><span class="pca-b2b-price"></span></td>' +
				'<td><input type="number" name="qty[]" value="1" min="1" class="small-text pca-b2b-qty"></td>' +
				'<td><span class="pca-b2b-line-total">0.00</span></td></tr>'
			);
		});
		
		$(document).on('blur', '.pca-b2b-sku', function() {
			var sku = $(this).val();
			var row = $(this).closest('tr');
			if ( ! sku ) return;
			$.post(ajaxurl, { action: 'pca_b2b_get_product_by_sku', nonce: pcaNonce, sku: sku }, function(resp) {
				if ( resp.success ) {
					row.find('.pca-b2b-product-name').text( resp.data.name );
					row.find('.pca-b2b-price').text( resp.data.price );
					row.find('.pca-b2b-qty').val(1).trigger('change');
				} else {
					row.find('.pca-b2b-product-name').text('Not found');
				}
			});
		});
		
		$(document).on('change', '.pca-b2b-qty', function() {
			var row = $(this).closest('tr');
			var price = parseFloat( row.find('.pca-b2b-price').text().replace(/[^0-9.]/g, '') );
			var qty = parseInt( $(this).val() ) || 0;
			var total = price * qty;
			row.find('.pca-b2b-line-total').text( total.toFixed(2) );
		});
		
		$('#pca-b2b-submit').on('click', function() {
			var items = [];
			$('#pca-b2b-quick-order-items tr').each(function() {
				var sku = $(this).find('.pca-b2b-sku').val();
				var qty = parseInt( $(this).find('.pca-b2b-qty').val() ) || 0;
				if ( sku && qty > 0 ) { items.push( { sku: sku, qty: qty } ); }
			});
			if ( items.length === 0 ) return;
			$.post(ajaxurl, { action: 'pca_b2b_quick_order', nonce: pcaNonce, items: items }, function(resp) {
				if ( resp.success ) { window.location.href = wc_get_cart_url(); }
			});
		});
	});
	</script>
	<?php
	return ob_get_clean();
}
add_shortcode( 'pca_b2b_quick_order', 'pca_b2b_quick_order_form' );

/**
 * AJAX: Get product by SKU for quick order
 */
add_action( 'wp_ajax_pca_b2b_get_product_by_sku', function () {
	check_ajax_referer( 'pca_settings', 'nonce' );
	$sku = sanitize_text_field( $_POST['sku'] ?? '' );
	if ( empty( $sku ) ) { wp_send_json_error( 'SKU required' ); }
	
	$product_id = wc_get_product_id_by_sku( $sku );
	if ( ! $product_id ) { wp_send_json_error( 'Product not found' ); }
	
	$product = wc_get_product( $product_id );
	$user_id = get_current_user_id();
	$price = pca_b2b_get_product_price( $product_id, $user_id, 1 );
	
	wp_send_json_success( array( 'name' => $product->get_name(), 'price' => wc_price( $price ) ) );
} );

add_action( 'wp_ajax_pca_b2b_quick_order', function () {
	check_ajax_referer( 'pca_settings', 'nonce' );
	$items = $_POST['items'] ?? array();
	
	foreach ( $items as $item ) {
		$product_id = wc_get_product_id_by_sku( $item['sku'] );
		if ( $product_id ) {
			WC()->cart->add_to_cart( $product_id, $item['qty'] );
		}
	}
	wp_send_json_success( array( 'redirect' => wc_get_cart_url() ) );
} );

/**
 * Requisition Lists
 */
function pca_b2b_create_requisition_list( $user_id, $name, $items ) {
	$lists = get_user_meta( $user_id, '_pca_b2b_requisition_lists', true ) ?: array();
	$id = wp_generate_uuid4();
	$lists[ $id ] = array(
		'id' => $id,
		'name' => sanitize_text_field( $name ),
		'items' => $items,
		'created' => current_time( 'mysql' ),
	);
	update_user_meta( $user_id, '_pca_b2b_requisition_lists', $lists );
	return $id;
}

/**
 * Blanket Orders
 */
function pca_b2b_create_blanket_order( $data ) {
	$blankets = get_option( 'pca_b2b_blankets', array() );
	$id = wp_generate_uuid4();
	$blankets[ $id ] = array(
		'id' => $id,
		'customer_id' => absint( $data['customer_id'] ),
		'items' => $data['items'] ?? array(),
		'total_value' => $data['total_value'] ?? 0,
		'released_value' => 0,
		'start_date' => $data['start_date'] ?? current_time( 'mysql' ),
		'end_date' => $data['end_date'] ?? '',
		'schedule' => $data['schedule'] ?? '', // monthly, quarterly, custom
		'status' => 'active', // active, completed, cancelled
		'created' => current_time( 'mysql' ),
	);
	update_option( 'pca_b2b_blankets', $blankets );
	return $id;
}

/**
 * Tax exemption handling
 */
add_filter( 'woocommerce_cart_calculate_fees', function( $cart ) {
	if ( is_admin() ) { return; }
	$user_id = get_current_user_id();
	if ( ! $user_id ) { return; }
	
	$profile = pca_b2b_get_customer_profile( $user_id );
	if ( ! empty( $profile['tax_exempt'] ) && ! empty( $profile['tax_exempt_number'] ) ) {
		$cart->add_fee( 'Tax Exempt', -$cart->get_tax_total() );
	}
} );

/**
 * Shipping account integration
 */
add_filter( 'woocommerce_package_rates', function( $rates, $package ) {
	$user_id = get_current_user_id();
	if ( ! $user_id ) { return $rates; }
	
	$profile = pca_b2b_get_customer_profile( $user_id );
	$settings = pca_b2b_get_settings();
	
	if ( empty( $settings['shipping_accounts'] ) ) { return $rates; }
	
	$ups_account = $profile['shipping_account_ups'];
	$fedex_account = $profile['shipping_account_fedex'];
	$dhl_account = $profile['shipping_account_dhl'];
	
	foreach ( $rates as $rate_id => $rate ) {
		$discount = 0;
		if ( $ups_account && stripos( $rate->method_id, 'ups' ) !== false ) {
			$discount = $profile['shipping_discount_ups'] ?? 0;
		} elseif ( $fedex_account && stripos( $rate->method_id, 'fedex' ) !== false ) {
			$discount = $profile['shipping_discount_fedex'] ?? 0;
		} elseif ( $dhl_account && stripos( $rate->method_id, 'dhl' ) !== false ) {
			$discount = $profile['shipping_discount_dhl'] ?? 0;
		}
		
		if ( $discount > 0 ) {
			$rates[ $rate_id ]->cost *= ( 1 - $discount / 100 );
		}
	}
	return $rates;
}, 10, 2 );

/**
 * Admin: B2B Wholesale
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'B2B Wholesale',
		'B2B Wholesale',
		'manage_options',
		'pca-b2b',
		'pca_b2b_page',
		'dashicons-groups',
		24
	);

	add_submenu_page( 'pca-b2b', 'Customers', 'Customers', 'manage_options', 'pca-b2b-customers', 'pca_b2b_customers_page' );
	add_submenu_page( 'pca-b2b', 'Groups', 'Groups', 'manage_options', 'pca-b2b-groups', 'pca_b2b_groups_page' );
	add_submenu_page( 'pca-b2b', 'Quotes', 'Quotes', 'manage_options', 'pca-b2b-quotes', 'pca_b2b_quotes_page' );
	add_submenu_page( 'pca-b2b', 'Contracts', 'Contracts', 'manage_options', 'pca-b2b-contracts', 'pca_b2b_contracts_page' );
	add_submenu_page( 'pca-b2b', 'Volume Rules', 'Volume Rules', 'manage_options', 'pca-b2b-volume', 'pca_b2b_volume_page' );
	add_submenu_page( 'pca-b2b', 'Sales Reps', 'Sales Reps', 'manage_options', 'pca-b2b-reps', 'pca_b2b_reps_page' );
	add_submenu_page( 'pca-b2b', 'Settings', 'Settings', 'manage_options', 'pca-b2b-settings', 'pca_b2b_settings_page' );
} );

// Admin pages would go here (similar to other modules)
// Including: customer management, group management, quote management,
// contract management, volume rules, sales rep management, settings

/**
 * REST API for B2B
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/b2b/price', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'price' => pca_b2b_get_product_price( absint( $req->get_param( 'product_id' ) ), absint( $req->get_param( 'user_id' ) ?? 0 ), absint( $req->get_param( 'quantity' ) ?? 1 ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'b2b' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/b2b/quote', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_b2b_create_quote( $data ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'b2b' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/b2b/quotes', array(
		'methods'  => 'GET',
		'callback' => function() { return get_option( 'pca_b2b_quotes', array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'b2b' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/b2b/quote/(?P<id>[a-z0-9-]+)/accept', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_b2b_accept_quote( $req->get_param( 'id' ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'b2b' ); },
	));
} );
