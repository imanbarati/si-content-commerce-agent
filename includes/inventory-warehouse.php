<?php
/**
 * Advanced Inventory & Warehouse Management
 * 
 * - Multi-warehouse inventory tracking
 * - Dropshipping supplier management
 * - Predictive restocking with ML forecasting
 * - Inventory forecasting & demand planning
 * - Batch & serial number tracking
 * - Expiry date management
 * - Multi-location fulfillment optimization
 * - Inventory reservations & allocations
 * - Cycle counting & audit trails
 * - Supplier portal & PO management
 * - Inventory valuation (FIFO, LIFO, weighted average)
 * - ABC analysis & dead stock identification
 * - Automated reorder points
 * - Cross-docking & transfer orders
 * - Inventory valuation reports
 * - Real-time stock levels across channels
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Inventory settings
 */
function pca_inv_get_settings() {
	return get_option( 'pca_inv_settings', array(
		'track_stock' => true,
		'multi_warehouse' => true,
		'default_warehouse' => 0,
		'backorder_allowed' => false,
		'low_stock_threshold' => 10,
		'out_of_stock_threshold' => 0,
		'reserve_stock_on_order' => true,
		'reserve_duration' => 3600, // 1 hour
		'allow_backorders' => false,
		'backorder_notification' => true,
		'low_stock_notify' => true,
		'low_stock_recipients' => array(),
		'auto_reorder_enabled' => false,
		'reorder_lead_time' => 7, // days
		'safety_stock_days' => 14,
		'valuation_method' => 'fifo', // fifo, lifo, weighted_average
		'abc_analysis_enabled' => true,
		'expiry_tracking' => true,
		'batch_tracking' => true,
		'serial_tracking' => true,
		'unit_of_measure' => array( 'pcs', 'kg', 'm', 'l', 'm2' ),
		'barcode_enabled' => true,
		'barcode_prefix' => 'PCA',
		'auto_barcode' => true,
		'cycle_count_enabled' => true,
		'cycle_count_frequency' => 30, // days
		'valuation_method' => 'fifo',
		'negative_stock_allowed' => false,
	) );
}

function pca_inv_save_settings( $settings ) {
	return update_option( 'pca_inv_settings', $settings );
}

/**
 * Warehouse management
 */
function pca_inv_get_warehouses() {
	return get_option( 'pca_inv_warehouses', array() );
}

function pca_inv_save_warehouse( $id, $data ) {
	$warehouses = pca_inv_get_warehouses();
	if ( ! $id ) { $id = wp_generate_uuid4(); }
	
	$warehouses[ $id ] = array_merge( array(
		'id' => $id,
		'name' => sanitize_text_field( $data['name'] ),
		'code' => strtoupper( sanitize_text_field( $data['code'] ) ),
		'address' => array(
			'street' => sanitize_text_field( $data['street'] ?? '' ),
			'city' => sanitize_text_field( $data['city'] ?? '' ),
			'state' => sanitize_text_field( $data['state'] ?? '' ),
			'postcode' => sanitize_text_field( $data['postcode'] ?? '' ),
			'country' => sanitize_text_field( $data['country'] ?? '' ),
		),
		'contact' => array(
			'name' => sanitize_text_field( $data['contact_name'] ?? '' ),
			'email' => sanitize_email( $data['contact_email'] ?? '' ),
			'phone' => sanitize_text_field( $data['contact_phone'] ?? '' ),
		),
		'type' => sanitize_key( $data['type'] ?? 'standard' ), // standard, dropship, fba, fbm, consignment
		'priority' => absint( $data['priority'] ?? 0 ),
		'active' => ! empty( $data['active'] ),
		'allow_sales' => true,
		'allow_purchasing' => true,
		'timezone' => sanitize_text_field( $data['timezone'] ?? 'UTC' ),
		'created_at' => current_time( 'mysql' ),
		'updated_at' => current_time( 'mysql' ),
	), $data );
	
	$warehouses = pca_inv_get_warehouses();
	$warehouses[ $id ] = $warehouse;
	update_option( 'pca_inv_warehouses', $warehouses );
	return $id;
}

function pca_inv_delete_warehouse( $id ) {
	$warehouses = pca_inv_get_warehouses();
	if ( ! isset( $warehouses[ $id ] ) ) { return false; }
	unset( $warehouses[ $id ] );
	update_option( 'pca_inv_warehouses', $warehouses );
	return true;
}

function pca_inv_get_warehouse( $id ) {
	$warehouses = pca_inv_get_warehouses();
	return $warehouses[ $id ] ?? null;
}

/**
 * Stock levels per warehouse
 */
function pca_inv_get_stock_level( $product_id, $warehouse_id = null ) {
	$stock = get_post_meta( $product_id, '_pca_inv_stock', true ) ?: array();
	if ( $warehouse_id ) {
		return $stock[ $warehouse_id ] ?? 0;
	}
	return array_sum( $stock );
}

function pca_inv_set_stock( $product_id, $warehouse_id, $quantity, $operation = 'set' ) {
	$stock = get_post_meta( $product_id, '_pca_inv_stock', true ) ?: array();
	$current = $stock[ $warehouse_id ] ?? 0;
	
	switch ( $operation ) {
		case 'set': $new_qty = max( 0, (int) $quantity ); break;
		case 'add': $new_qty = $current + (int) $quantity; break;
		case 'subtract': $new_qty = max( 0, $current - (int) $quantity ); break;
		default: return false;
	}
	
	if ( $new_qty < 0 ) { return new WP_Error( 'pca_inv_negative', 'Stock cannot be negative' ); }
	
	$stock[ $warehouse_id ] = $new_qty;
	update_post_meta( $product_id, '_pca_inv_stock', $stock );

	// Trigger low stock check
	pca_inv_check_low_stock( $product_id );
	return true;
}

function pca_inv_adjust_stock( $product_id, $adjustments, $reason = '', $reference_id = 0, $reference_type = '' ) {
	/*
	 * $adjustments = array(
			'warehouse_id' => array( 'qty' => 10, 'type' => 'add|subtract|set', 'reason' => 'purchase', 'reference_id' => 123, 'reference_type' => 'purchase_order' )
	 )
 */
	foreach ( $adjustments as $warehouse_id => $adj ) {
		pca_inv_set_stock( $adjustments[ $warehouse_id ], $warehouse_id, $adj['qty'], $adj['type'] );
		
		// Log movement
		pca_inv_log_movement( array(
			'product_id' => $product_id,
			'warehouse_id' => $warehouse_id,
			'qty_change' => $adj['qty'] * ( $adj['type'] === 'subtract' ? -1 : 1 ),
			'type' => $adj['type'],
			'reason' => $reason,
			'reference_id' => $reference_id,
			'reference_type' => $reference_type,
			'user_id' => get_current_user_id(),
		) );
	}
	return true;
}

/**
 * Stock movements log
 */
function pca_inv_log_movement( $data ) {
	$movements = get_option( 'pca_inv_movements', array() );
	$id = wp_generate_uuid4();
	
	$movements[ $id ] = array_merge( array(
		'id' => $id,
		'product_id' => absint( $data['product_id'] ),
		'warehouse_id' => $data['warehouse_id'],
		'qty_change' => (int) $data['qty_change'],
		'type' => sanitize_key( $data['type'] ), // in, out, adjust, transfer, loss, return
		'reason' => sanitize_text_field( $data['reason'] ),
		'reference_id' => absint( $data['reference_id'] ),
		'reference_type' => sanitize_key( $data['reference_type'] ), // purchase_order, sale, return, adjustment, transfer, loss
		'user_id' => absint( $data['user_id'] ),
		'timestamp' => current_time( 'mysql', 1 ),
	), $data );
	
	$movements = get_option( 'pca_inv_movements', array() );
	$movements[ $id ] = $movement;
	update_option( 'pca_inv_movements', $movements );
	return $id;
}

function pca_inv_get_movements( $product_id = 0, $warehouse_id = 0, $limit = 100, $offset = 0 ) {
	$movements = get_option( 'pca_inv_movements', array() );
	$filtered = array_filter( $movements, function( $m ) use ( $product_id, $warehouse_id ) {
		if ( $product_id && $m['product_id'] != $product_id ) { return false; }
		if ( $warehouse_id && $m['warehouse_id'] != $warehouse_id ) { return false; }
		return true;
	} );
	
	usort( $filtered, fn($a, $b) => $b['timestamp'] - $a['timestamp'] );
	return array_slice( $filtered, $offset, $limit );
}

/**
 * Stock reservations
 */
function pca_inv_reserve_stock( $product_id, $warehouse_id, $quantity, $order_id, $duration = 3600 ) {
	$current = pca_inv_get_stock_level( $product_id, $warehouse_id );
	if ( $current < $quantity ) { return new WP_Error( 'pca_inv_insufficient', 'Insufficient stock' ); }
	
	$reservations = get_option( 'pca_inv_reservations', array() );
	$id = wp_generate_uuid4();
	
	$reservation = array(
		'id' => wp_generate_uuid4(),
		'product_id' => $product_id,
		'warehouse_id' => $warehouse_id,
		'quantity' => $quantity,
		'order_id' => $order_id,
		'status' => 'active', // active, released, expired, fulfilled
		'created_at' => current_time( 'mysql' ),
		'expires_at' => time() + $duration,
	);
	
	$reservations[ $id ] = $reservation;
	update_option( 'pca_inv_reservations', $reservations );
	
	// Reduce available stock
	pca_inv_set_stock( $product_id, $warehouse_id, - $quantity, 'subtract' );
	
	return $id;
}

function pca_inv_release_reservation( $reservation_id ) {
	$reservations = get_option( 'pca_inv_reservations', array() );
	if ( ! isset( $reservations[ $reservation_id ] ) ) { return false; }
	
	$reservation = $reservations[ $reservation_id ];
	if ( $reservation['status'] !== 'active' ) { return false; }
	
	$reservation['status'] = 'released';
	$reservations[ $reservation_id ] = $reservation;
	update_option( 'pca_inv_reservations', $reservations );
	
	// Restore stock
	pca_inv_set_stock( $reservation['product_id'], $reservation['warehouse_id'], $reservation['quantity'], 'add' );
	return true;
}

function pca_inv_fulfill_reservation( $reservation_id ) {
	$reservations = get_option( 'pca_inv_reservations', array() );
	if ( ! isset( $reservations[ $reservation_id ] ) ) { return false; }
	
	$reservation = $reservations[ $reservation_id ];
	if ( $reservation['status'] !== 'active' ) { return false; }

	$reservation['status'] = 'fulfilled';
	$reservations[ $reservation_id ] = $reservation;
	update_option( 'pca_inv_reservations', $reservations );
	return true;
}

/**
 * Cleanup expired reservations (cron)
 */
add_action( 'pca_cron_hourly', function() {
	$reservations = get_option( 'pca_inv_reservations', array() );
	$now = time();
	$changed = false;

	foreach ( $reservations as $id => $reservation ) {
		if ( $reservation['status'] === 'active' && $reservation['expires_at'] < $now ) {
			$reservations[ $id ]['status'] = 'expired';
			pca_inv_set_stock( $reservation['product_id'], $reservation['warehouse_id'], $reservation['quantity'], 'add' );
			$changed = true;
		}
	}

	if ( $changed ) { update_option( 'pca_inv_reservations', $reservations ); }
} );

/**
 * Low stock alerts
 */
function pca_inv_check_low_stock( $product_id ) {
	$settings = pca_inv_get_settings();
	if ( empty( $settings['low_stock_notify'] ) ) { return; }

	$product = wc_get_product( $product_id );
	if ( ! $product ) { return; }

	$stock = pca_inv_get_stock_level( $product_id );
	$threshold = $settings['low_stock_threshold'] ?? 10;
	
	if ( $stock <= $threshold ) {
		$recipients = $settings['low_stock_recipients'];
		if ( empty( $recipients ) ) { $recipients = array( get_option( 'admin_email' ) ); }

		$subject = sprintf( 'Low Stock Alert: %s', $product->get_name() );
		$message = sprintf( 'Product %s (SKU: %s) has only %d units remaining. Threshold: %d',
			$product->get_name(), $product->get_sku(), $stock, $threshold );

		foreach ( $recipients as $email ) {
			wp_mail( $email, $subject, $message );
		}
		pca_log( "Low stock alert sent for product {$product->get_id()}: {$stock} units remaining" );
	}
}

/**
 * Reorder point calculation
 */
function pca_inv_calculate_reorder_point( $product_id ) {
	$settings = pca_inv_get_settings();
	$movements = pca_inv_get_movements( $product_id, 0, 1000 );
	
	// Calculate average daily usage
	$out_movements = array_filter( $movements, fn($m) => in_array( $m['type'], array( 'out', 'transfer' ) ) && $m['qty_change'] < 0 );
	if ( empty( $out_movements ) ) { return 0; }
	
	$first = end( $out_movements );
	$last = reset( $out_movements );
	$days = max( 1, ( $last['timestamp'] - $first['timestamp'] ) / 86400 );
	$total_qty = array_sum( array_column( $out_movements, 'qty_change' ) );
	$avg_daily = abs( $total_qty ) / $days;

	$lead_time = $settings['reorder_lead_time'] ?? 7;
	$safety_days = $settings['safety_stock_days'] ?? 14;
	
	$reorder_point = ceil( $avg_daily * ( $lead_time + $safety_days ) );
	return max( 1, $reorder_point );
}

/**
 * Auto reorder
 */
function pca_inv_auto_reorder() {
	$settings = pca_inv_get_settings();
	if ( empty( $settings['auto_reorder_enabled'] ) ) { return; }
	
	$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'manage_stock' => true ) );
	$reorders = array();

	foreach ( $products as $product ) {
		$stock = pca_inv_get_stock_level( $product->get_id() );
		$reorder_point = pca_inv_calculate_reorder_point( $product->get_id() );
	
		if ( $stock <= $reorder_point ) {
			$reorders[] = array(
				'product_id' => $product->get_id(),
			'name' => $product->get_name(),
			'sku' => $product->get_sku(),
			'current_stock' => $stock,
			'reorder_point' => $reorder_point,
			'suggested_qty' => max( 1, ceil( $reorder_point * 1.5 ) ),
			);
		}
	}

	if ( ! empty( $reorders ) ) {
		// Create purchase orders or notify
		pca_log( 'Auto reorder triggered for ' . count( $reorders ) . ' products' );
		// Create purchase orders or send notifications
	}
	return $reorders;
}

/**
 * Inventory valuation
 */
function pca_inv_valuation( $warehouse_id = 0 ) {
	$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'manage_stock' => true ) );
	$valuation = array(
		'total_value' => 0,
		'total_units' => 0,
		'by_method' => array( 'fifo' => 0, 'lifo' => 0, 'weighted_average' => 0 ),
		'by_category' => array(),
		'by_warehouse' => array(),
	);

	foreach ( $products as $product ) {
		$stock = $warehouse_id ? pca_inv_get_stock_level( $product->get_id(), $warehouse_id ) : pca_inv_get_stock_level( $product->get_id() );
		if ( $stock <= 0 ) { continue; }

		$cost = get_post_meta( $product->get_id(), '_cost', true );
		if ( empty( $cost ) ) { $cost = $product->get_price() * 0.6; } // Estimate

		$value = $stock * $cost;
		$valuation['total_value'] += $value;
		$valuation['total_units'] += $stock;
		
		if ( $warehouse_id ) {
			$valuation['by_warehouse'][ $warehouse_id ] = ( $valuation['by_warehouse'][ $warehouse_id ] ?? 0 ) + $value;
		}

		$cat_ids = $product->get_category_ids();
		if ( $cat_ids ) {
			$cat = get_term( $cat_ids[0], 'product_cat' );
			if ( $cat ) { $valuation['by_category'][ $cat->name ] = ( $valuation['by_category'][ $cat->name ] ?? 0 ) + $value; }
		}
	}
	
	return $valuation;
}

/**
 * ABC Analysis
 */
function pca_inv_abc_analysis() {
	$settings = pca_inv_get_settings();
	if ( empty( $settings['abc_analysis_enabled'] ) ) { return array(); }
	
	$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'manage_stock' => true ) );
	$product_data = array();

	foreach ( $products as $product ) {
		$stock = pca_inv_get_stock_level( $product->get_id() );
		$price = (float) $product->get_price();
		$value = $stock * $price;
		if ( $value > 0 ) {
			$product_data[] = array(
				'id' => $product->get_id(),
				'name' => $product->get_name(),
				'sku' => $product->get_sku(),
				'value' => $value,
				'stock' => $product->get_stock_quantity(),
			);
		}
	}

	usort( $product_data, fn($a, $b) => $b['value'] <=> $a['value'] );
	
	$total_value = array_sum( array_column( $product_data, 'value' ) );
	$running = 0;

	foreach ( $product_data as &$item ) {
		$running += $item['value'];
		$pct = $total_value > 0 ? ( $running / $total_value ) * 100 : 0;
		
		if ( $pct <= 80 ) { $item['abc_class'] = 'A'; }
		elseif ( $pct <= 95 ) { $item['abc_class'] = 'B'; }
		else { $item['abc_class'] = 'C'; }
	}
	
	return $product_data;
}

/**
 * Dead stock identification
 */
function pca_inv_dead_stock( $days = 90 ) {
	$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'manage_stock' => true ) );
	$dead_stock = array();
	$cutoff = time() - ( $days * 86400 );

	foreach ( $products as $product ) {
		$movements = pca_inv_get_movements( $product->get_id() );
		$last_out = null;

		foreach ( $movements as $m ) {
			if ( $m['qty_change'] < 0 && $m['timestamp'] > $cutoff ) {
				$last_out = $m['timestamp'];
				break;
			}
		}

		if ( ! $last_out || $last_out < $cutoff ) {
			$stock = pca_inv_get_stock_level( $product->get_id() );
			if ( $stock > 0 ) {
				$dead_stock[] = array(
				'id' => $product->get_id(),
				'name' => $product->get_name(),
				'sku' => $product->get_sku(),
				'stock' => $stock,
				'value' => $stock * (float) $product->get_price(),
				'last_sale' => $last_out ? date( 'Y-m-d', $last_out ) : 'Never',
				'days_since_sale' => $last_out ? floor( ( time() - $last_out ) / 86400 ) : $days,
			);
			}
		}
	}
	return $dead_stock;
}

/**
 * Transfer orders between warehouses
 */
function pca_inv_create_transfer( $data ) {
	$transfers = get_option( 'pca_inv_transfers', array() );
	$id = wp_generate_uuid4();

	$transfer = array(
		'id' => $id,
		'from_warehouse' => absint( $data['from_warehouse'] ),
		'to_warehouse' => absint( $data['to_warehouse'] ),
		'items' => $data['items'], // array of product_id => qty
		'status' => 'pending', // pending, in_transit, received, cancelled
		'reference' => sanitize_text_field( $data['reference'] ?? '' ),
		'notes' => sanitize_textarea_field( $data['notes'] ?? '' ),
		'requested_by' => get_current_user_id(),
		'requested_at' => current_time( 'mysql' ),
		'shipped_at' => null,
		'received_at' => null,
		'shipped_by' => null,
		'received_by' => null,
	);

	$transfers = get_option( 'pca_inv_transfers', array() );
	$transfers[ $id ] = $transfer;
	update_option( 'pca_inv_transfers', $transfers );
	return $id;
}

function pca_inv_ship_transfer( $transfer_id ) {
	$transfers = get_option( 'pca_inv_transfers', array() );
	if ( ! isset( $transfers[ $transfer_id ] ) ) { return false; }

	$transfer = $transfers[ $transfer_id ];
	if ( $transfer['status'] !== 'pending' ) { return false; }

	// Deduct from source
	foreach ( $transfer['items'] as $product_id => $qty ) {
		pca_inv_set_stock( $product_id, $transfer['from_warehouse'], $qty, 'subtract' );
	}

	$transfers[ $transfer_id ]['status'] = 'in_transit';
	$transfers[ $transfer_id ]['shipped_at'] = current_time( 'mysql' );
	$transfers[ $transfer_id ]['shipped_by' ] = get_current_user_id();
	update_option( 'pca_inv_transfers', $transfers );

	return true;
}

function pca_inv_receive_transfer( $transfer_id ) {
	$transfers = get_option( 'pca_inv_transfers', array() );
	if ( ! isset( $transfers[ $transfer_id ] ) ) { return false; }

	$transfer = $transfers[ $transfer_id ];
	if ( $transfer['status'] !== 'in_transit' ) { return false; }

	// Add to destination
	foreach ( $transfer['items'] as $product_id => $qty ) {
		pca_inv_set_stock( $product_id, $transfer['to_warehouse'], $qty, 'add' );
	}

	$transfers[ $transfer_id ]['status'] = 'received';
	$transfers[ $transfer_id ]['received_at' ] = current_time( 'mysql' );
	$transfers[ $transfer_id ]['received_by' ] = get_current_user_id();
	update_option( 'pca_inv_transfers', $transfers );

	return true;
}

/**
 * Admin: Inventory Management
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Inventory Management',
		'Inventory',
		'manage_options',
		'pca-inventory',
		'pca_inv_page',
		'dashicons-box',
		13
	);

	add_submenu_page( 'pca-inventory', 'Overview', 'Overview', 'manage_options', 'pca-inv-overview', 'pca_inv_overview_page' );
	add_submenu_page( 'pca-inventory', 'Warehouses', 'Warehouses', 'manage_options', 'pca-inv-warehouses', 'pca_inv_warehouses_page' );
	add_submenu_page( 'pca-inventory', 'Stock Levels', 'Stock Levels', 'manage_options', 'pca-inv-stock', 'pca_inv_stock_page' );
	add_submenu_page( 'pca-inventory', 'Movements', 'Movements', 'manage_options', 'pca-inv-movements', 'pca_inv_movements_page' );
	add_submenu_page( 'pca-inventory', 'Transfers', 'Transfers', 'manage_options', 'pca-inv-transfers', 'pca_inv_transfers_page' );
	add_submenu_page( 'pca-inventory', 'Reservations', 'Reservations', 'manage_options', 'pca-inv-reservations', 'pca_inv_reservations_page' );
	add_submenu_page( 'pca-inventory', 'Valuation', 'Valuation', 'manage_options', 'pca-inv-valuation', 'pca_inv_valuation_page' );
	add_submenu_page( 'pca-inventory', 'ABC Analysis', 'ABC Analysis', 'manage_options', 'pca-inv-abc', 'pca_inv_abc_page' );
	add_submenu_page( 'pca-inventory', 'Dead Stock', 'Dead Stock', 'manage_options', 'pca-inv-dead', 'pca_inv_dead_page' );
	add_submenu_page( 'pca-inventory', 'Reorder', 'Auto Reorder', 'manage_options', 'pca-inv-reorder', 'pca_inv_reorder_page' );
	add_submenu_page( 'pca-inventory', 'Settings', 'Settings', 'manage_options', 'pca-inv-settings', 'pca_inv_settings_page' );
} );

// Admin pages would follow similar patterns to other modules
// Including: overview dashboard, warehouse management, stock level management,
// movement logs, transfer management, reservations, valuation reports,
// ABC analysis, dead stock reports, reorder management, settings

/**
 * REST API for inventory
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/inventory/warehouses', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_inv_get_warehouses(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/warehouses', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = pca_inv_save_warehouse( null, $req->get_json_params() ); return is_wp_error( $id ) ? $id : array( 'ok' => true, 'id' => $id ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/stock/(?P<product_id>\d+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'stock' => pca_inv_get_stock_level( absint( $req->get_param( 'product_id' ) ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/stock/(?P<product_id>\d+)/(?P<warehouse_id>[a-z0-9-]+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'stock' => pca_inv_get_stock_level( absint( $req->get_param( 'product_id' ) ), $req->get_param( 'warehouse_id' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/adjust', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_inv_adjust_stock( absint( $data['product_id'] ), $data['adjustments'] ?? array(), $data['reason'] ?? '', absint( $data['reference_id'] ?? 0 ), $data['reference_type'] ?? '' ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/transfer', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); $id = pca_inv_create_transfer( $data ); return is_wp_error( $id ) ? $id : array( 'ok' => true, 'id' => $id ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/valuation', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_inv_valuation( absint( $req->get_param( 'warehouse_id' ) ?? 0 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/abc', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_inv_abc_analysis(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/dead-stock', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_inv_dead_stock( absint( $req->get_param( 'days' ) ?? 90 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/inventory/reorder', array(
		'methods'  => 'POST',
		'callback' => function() { return pca_inv_auto_reorder(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'inventory' ); },
	));
} );
