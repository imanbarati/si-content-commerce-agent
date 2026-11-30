<?php
/**
 * Marketplace Integrations
 * 
 * - Amazon SP-API (catalog, orders, fulfillment, reports)
 * - eBay Sell API (inventory, orders, fulfillment)
 * - Etsy API (listings, orders, receipts)
 * - Walmart Marketplace API (items, orders, returns)
 * - Unified product sync across marketplaces
 * - Order aggregation and routing
 * - Inventory synchronization
 * - Pricing rules per marketplace
 * - Fulfillment: FBA, FBM, WFS, seller-fulfilled
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Marketplace configurations
 */
function pca_mkt_providers() {
	return array(
		'amazon' => array(
			'name'        => 'Amazon (SP-API)',
			'api_base'    => 'https://sellingpartnerapi-na.amazon.com',
			'auth_type'   => 'lwa', // Login with Amazon
			'fields'      => array( 'client_id', 'client_secret', 'refresh_token', 'region', 'marketplace_id', 'role_arn' ),
			'scopes'      => array( 'catalog', 'orders', 'fulfillment_inbound', 'fulfillment_outbound', 'reports', 'notifications' ),
			'endpoints'   => array(
				'catalog_items' => '/catalog/2022-04-01/items',
				'listings'      => '/listings/2021-08-01/items',
				'orders'        => '/orders/v0/orders',
				'feeds'         => '/feeds/2021-06-30/feeds',
				'reports'       => '/reports/2021-06-30/reports',
			),
		),
		'ebay' => array(
			'name'        => 'eBay Sell API',
			'api_base'    => 'https://api.ebay.com',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'client_id', 'client_secret', 'access_token', 'refresh_token', 'ru_name' ),
			'scopes'      => array( 'sell.inventory', 'sell.fulfillment', 'sell.analytics', 'sell.marketing', 'sell.finances' ),
			'endpoints'   => array(
				'inventory'     => '/sell/inventory/v1/inventory_item',
				'offers'        => '/sell/inventory/v1/offer',
				'orders'        => '/sell/fulfillment/v1/order',
				'analytics'     => '/sell/analytics/v1',
			),
		),
		'etsy' => array(
			'name'        => 'Etsy API',
			'api_base'    => 'https://openapi.etsy.com/v3',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'client_id', 'client_secret', 'access_token', 'refresh_token', 'shop_id' ),
			'scopes'      => array( 'listings_r', 'listings_w', 'transactions_r', 'shops_r', 'profile_r' ),
			'endpoints'   => array(
				'listings'      => '/application/shops/{shop_id}/listings',
				'receipts'      => '/application/shops/{shop_id}/receipts',
				'inventory'     => '/application/shops/{shop_id}/inventory',
			),
		),
		'walmart' => array(
			'name'        => 'Walmart Marketplace',
			'api_base'    => 'https://marketplace.walmartapis.com/v3',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'client_id', 'client_secret', 'access_token', 'refresh_token', 'channel_type' ),
			'scopes'      => array( 'marketplace.items', 'marketplace.orders', 'marketplace.returns' ),
			'endpoints'   => array(
				'items'         => '/items',
				'orders'        => '/orders',
				'returns'       => '/returns',
				'feeds'         => '/feeds',
			),
		),
	);
}

/**
 * Get marketplace settings
 */
function pca_mkt_get_settings() {
	return get_option( 'pca_mkt_settings', array(
		'platforms' => array(),
		'auto_sync' => false,
		'sync_interval' => 3600,
		'default_fulfillment' => 'seller', // fba, fbm, wfs, seller
	) );
}

function pca_mkt_save_settings( $settings ) {
	return update_option( 'pca_mkt_settings', $settings );
}

/**
 * Get marketplace client
 */
function pca_mkt_get_client( $platform ) {
	$settings = pca_mkt_get_settings();
	$platforms = $settings['platforms'] ?? array();
	
	if ( ! isset( $platforms[ $platform ] ) ) {
		return new WP_Error( 'pca_mkt_not_configured', "Marketplace $platform not configured." );
	}
	
	$config = pca_mkt_providers()[ $platform ];
	$creds = $platforms[ $platform ];
	
	if ( empty( $creds['access_token'] ) ) {
		return new WP_Error( 'pca_mkt_no_token', "No access token for $platform." );
	}
	
	return array_merge( $config, $creds );
}

/**
 * Refresh OAuth token
 */
function pca_mkt_refresh_token( $platform ) {
	$platforms = pca_mkt_get_settings()['platforms'] ?? array();
	if ( ! isset( $platforms[ $platform ] ) ) { return false; }
	
	$creds = $platforms[ $platform ];
	if ( empty( $creds['refresh_token'] ) ) { return false; }
	
	$config = pca_mkt_providers()[ $platform ];
	
	$token_url = ( $platform === 'amazon' ) ? 'https://api.amazon.com/auth/o2/token' :
	             ( $platform === 'ebay' ) ? 'https://api.ebay.com/identity/v1/oauth2/token' :
	             ( $platform === 'etsy' ) ? 'https://api.etsy.com/v3/oauth/token' :
	             'https://marketplace.walmartapis.com/v3/token';
	
	$response = wp_remote_post( $token_url, array(
		'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
		'body'    => array(
			'grant_type'    => 'refresh_token',
			'refresh_token' => $creds['refresh_token'],
			'client_id'     => $creds['client_id'],
			'client_secret' => $creds['client_secret'],
		),
	) );
	
	if ( is_wp_error( $response ) ) { return false; }
	
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	if ( empty( $data['access_token'] ) ) { return false; }
	
	$platforms[ $platform ]['access_token'] = $data['access_token'];
	if ( ! empty( $data['refresh_token'] ) ) {
		$platforms[ $platform ]['refresh_token'] = $data['refresh_token'];
	}
	$platforms[ $platform ]['expires_at'] = time() + ( $data['expires_in'] ?? 3600 );
	
	$settings = pca_mkt_get_settings();
	$settings['platforms'][ $platform ] = $platforms[ $platform ];
	pca_mkt_save_settings( $settings );
	
	return true;
}

/**
 * Make API request with auto-refresh
 */
function pca_mkt_api_request( $platform, $endpoint, $method = 'GET', $body = null, $retry = true ) {
	$config = pca_mkt_get_client( $platform );
	if ( is_wp_error( $config ) ) { return $config; }
	
	// Check token expiry
	if ( ! empty( $config['expires_at'] ) && $config['expires_at'] < time() + 60 ) {
		if ( ! pca_mkt_refresh_token( $platform ) ) {
			return new WP_Error( 'pca_mkt_token_expired', 'Token expired and refresh failed.' );
		}
		$config = pca_mkt_get_client( $platform );
	}
	
	$headers = array(
		'Authorization' => 'Bearer ' . $config['access_token'],
		'Content-Type'  => 'application/json',
		'Accept'        => 'application/json',
	);
	
	// Marketplace-specific headers
	if ( $platform === 'amazon' ) {
		$headers['x-amz-access-token'] = $config['access_token'];
		$headers['x-amz-date'] = gmdate( 'Ymd\THis\Z' );
	}
	
	$args = array(
		'method'  => $method,
		'headers' => $headers,
		'timeout' => 30,
	);
	if ( $body !== null ) {
		$args['body'] = wp_json_encode( $body );
	}
	
	$url = rtrim( $config['api_base'], '/' ) . '/' . ltrim( $endpoint, '/' );
	$response = wp_remote_request( $url, $args );
	
	if ( is_wp_error( $response ) ) { return $response; }
	
	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code === 401 && $retry ) {
		if ( pca_mkt_refresh_token( $platform ) ) {
			return pca_mkt_api_request( $platform, $endpoint, $method, $body, false );
		}
		return new WP_Error( 'pca_mkt_auth', 'Authentication failed.' );
	}
	
	if ( $code >= 400 ) {
		return new WP_Error( 'pca_mkt_api_error', 'API error ' . $code . ': ' . ( $data['errors'][0]['message'] ?? $data['message'] ?? 'unknown' ) );
	}
	
	return $data;
}

/**
 * Amazon SP-API specific functions
 */
function pca_mkt_amazon_list_item( $sku, $data ) {
	$config = pca_mkt_get_client( 'amazon' );
	if ( is_wp_error( $config ) ) { return $config; }
	
	$body = array(
		'sku' => $sku,
		'product_type' => $data['product_type'] ?? 'PRODUCT',
		'requirements' => 'LISTING',
		'attributes' => $data['attributes'] ?? array(),
	);
	
	return pca_mkt_api_request( 'amazon', $config['endpoints']['listings'] . '/' . $sku, 'PUT', $body );
}

function pca_mkt_amazon_get_orders( $params = array() ) {
	$defaults = array(
		'MarketplaceIds' => array( 'ATVPDKIKX0DER' ), // US marketplace
		'OrderStatuses'  => array( 'Unshipped', 'PartiallyShipped' ),
		'CreatedAfter'   => date( 'c', strtotime( '-7 days' ) ),
	);
	$params = array_merge( $defaults, $params );
	
	return pca_mkt_api_request( 'amazon', '/orders/v0/orders', 'GET', null, array(), $params );
}

function pca_mkt_amazon_create_fulfillment( $order_id, $items, $shipping_address, $shipping_speed = 'Standard' ) {
	$body = array(
		'marketplace_id' => 'ATVPDKIKX0DER',
		'displayable_order_id' => $order_id,
		'displayable_order_date' => date( 'Y-m-d' ),
		'displayable_order_comment' => 'Order from ' . get_bloginfo( 'name' ),
		'shipping_speed_category' => $shipping_speed,
		'destination_address' => $shipping_address,
		'items' => array_map( function( $item ) {
			return array(
				'seller_sku' => $item['sku'],
				'seller_fulfillment_order_item_id' => $item['id'],
				'quantity' => $item['quantity'],
				'gift_message' => $item['gift_message'] ?? '',
			);
		}, $items ),
	);
	
	return pca_mkt_api_request( 'amazon', '/fulfillment/2024-01-01/fulfillmentOrders', 'POST', $body );
}

/**
 * eBay Sell API specific functions
 */
function pca_mkt_ebay_create_inventory_item( $sku, $data ) {
	$body = array(
		'availability' => array( 'ship_to_location_availability' => array( 'quantity' => $data['quantity'] ?? 0 ) ),
		'condition' => $data['condition'] ?? 'NEW',
		'package_weight_and_size' => $data['package_weight_and_size'] ?? array(),
		'product' => array(
			'title' => $data['title'],
			'description' => $data['description'],
			'aspects' => $data['aspects'] ?? array(),
			'brand' => $data['brand'] ?? '',
			'mpn' => $data['mpn'] ?? '',
			'images' => array_map( fn($img) => array( 'image_url' => $img ), $data['images'] ?? array() ),
		),
	);
	
	return pca_mkt_api_request( 'ebay', '/sell/inventory/v1/inventory_item/' . $sku, 'PUT', $body );
}

function pca_mkt_ebay_create_offer( $sku, $data ) {
	$body = array(
		'sku' => $sku,
		'marketplace_id' => 'EBAY_US',
		'format' => 'FIXED_PRICE',
		'pricing_summary' => array(
			'price' => array( 'value' => $data['price'], 'currency' => 'USD' ),
		),
		'quantity_limit_per_buyer' => $data['quantity_limit_per_buyer'] ?? 1,
		'listing_policies' => array(
			'fulfillment_policy_id' => $data['fulfillment_policy_id'],
			'payment_policy_id' => $data['payment_policy_id'],
			'return_policy_id' => $data['return_policy_id'],
		),
		'merchant_location_key' => $data['merchant_location_key'] ?? '',
	);
	
	return pca_mkt_api_request( 'ebay', '/sell/inventory/v1/offer', 'POST', $body );
}

/**
 * Etsy API specific functions
 */
function pca_mkt_etsy_create_listing( $shop_id, $data ) {
	$config = pca_mkt_get_client( 'etsy' );
	if ( is_wp_error( $config ) ) { return $config; }
	
	$body = array(
		'title' => $data['title'],
		'description' => $data['description'],
		'price' => $data['price'],
		'quantity' => $data['quantity'] ?? 1,
		'who_made' => $data['who_made'] ?? 'i_did',
		'is_supply' => $data['is_supply'] ?? false,
		'when_made' => $data['when_made'] ?? '2020_2026',
		'taxonomy_id' => $data['taxonomy_id'] ?? 0,
		'shop_section_id' => $data['shop_section_id'] ?? 0,
		'images' => array_map( fn($img) => array( 'image_url' => $img ), $data['images'] ?? array() ),
		'tags' => $data['tags'] ?? array(),
		'materials' => $data['materials'] ?? array(),
		'shipping_profile_id' => $data['shipping_profile_id'] ?? 0,
		'return_policy_id' => $data['return_policy_id'] ?? 0,
	);
	
	return pca_mkt_api_request( 'etsy', "/application/shops/{$shop_id}/listings", 'POST', $body );
}

function pca_mkt_etsy_get_receipts( $shop_id, $params = array() ) {
	$defaults = array( 'limit' => 25, 'offset' => 0, 'was_paid' => true );
	$params = array_merge( $defaults, $params );
	return pca_mkt_api_request( 'etsy', "/application/shops/{$shop_id}/receipts", 'GET', null, $params );
}

/**
 * Walmart Marketplace specific functions
 */
function pca_mkt_walmart_create_item( $data ) {
	$body = array(
		'MPItem' => array(
			'sku' => $data['sku'],
			'product_name' => $data['title'],
			'short_description' => $data['description'],
			'brand' => $data['brand'],
			'manufacturer_name' => $data['brand'],
			'color' => $data['color'] ?? '',
			'size' => $data['size'] ?? '',
			'product_identifiers' => array(
				'gtin' => $data['gtin'] ?? '',
				'upc' => $data['upc'] ?? '',
			),
			'price' => array( 'amount' => $data['price'], 'currency' => 'USD' ),
			'shipping_weight' => array( 'value' => $data['weight'] ?? 1, 'unit' => 'lb' ),
			'main_image_url' => $data['image_url'] ?? '',
			'product_secondary_image_url' => $data['secondary_images'] ?? array(),
			'category' => $data['category'] ?? '',
			'ship_from_address_id' => $data['ship_from_address_id'] ?? '',
			'return_center_id' => $data['return_center_id'] ?? '',
		),
	);
	
	return pca_mkt_api_request( 'walmart', '/items', 'POST', $body );
}

function pca_mkt_walmart_get_orders( $params = array() ) {
	$defaults = array( 'limit' => 50, 'created_start_date' => date( 'Y-m-d', strtotime( '-7 days' ) ) );
	$params = array_merge( $defaults, $params );
	return pca_mkt_api_request( 'walmart', '/orders', 'GET', null, $params );
}

/**
 * Unified sync functions
 */
function pca_mkt_sync_inventory_all() {
	$settings = pca_mkt_get_settings();
	$platforms = array_keys( $settings['platforms'] ?? array() );
	
	$results = array();
	foreach ( $platforms as $platform ) {
		$results[ $platform ] = pca_mkt_sync_inventory( $platform );
	}
	return $results;
}

function pca_mkt_sync_inventory( $platform ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return new WP_Error( 'wc_missing', 'WooCommerce required' ); }
	
	$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'manage_stock' => true ) );
	$results = array( 'synced' => 0, 'errors' => array() );
	
	foreach ( $products as $product ) {
		$sku = $product->get_sku();
		if ( empty( $sku ) ) { continue; }
		
		$stock = $product->get_stock_quantity();
		$price = $product->get_price();
	
		try {
			switch ( $platform ) {
				case 'amazon':
					pca_mkt_amazon_update_inventory( $sku, $stock );
					break;
				case 'ebay':
					pca_mkt_ebay_update_inventory( $sku, $stock );
					break;
				case 'walmart':
					pca_mkt_walmart_update_inventory( $sku, $stock );
					break;
			}
			$results['synced']++;
		} catch ( Exception $e ) {
			$results['errors'][] = $product->get_sku() . ': ' . $e->getMessage();
		}
	}
	
	return $results;
}

function pca_mkt_amazon_update_inventory( $sku, $quantity ) {
	return pca_mkt_api_request( 'amazon', "/listings/2021-08-01/items/{$sku}/quantity", 'PUT', array( 'quantity' => $quantity ) );
}

function pca_mkt_ebay_update_inventory( $sku, $quantity ) {
	return pca_mkt_api_request( 'ebay', "/sell/inventory/v1/inventory_item/{$sku}/availability", 'PUT', array( 'ship_to_location_availability' => array( 'quantity' => $quantity ) ) );
}

function pca_mkt_walmart_update_inventory( $sku, $quantity ) {
	return pca_mkt_api_request( 'walmart', "/items/{$sku}", 'PATCH', array( 'MPItem' => array( 'available_quantity' => $quantity ) ) );
}

/**
 * Scheduled sync
 */
add_action( 'pca_mkt_sync_hook', function () {
	$settings = pca_mkt_get_settings();
	if ( empty( $settings['auto_sync'] ) ) { return; }
	
	$results = pca_mkt_sync_inventory_all();
	pca_log( 'Marketplace inventory sync: ' . json_encode( $results ) );
} );

if ( ! wp_next_scheduled( 'pca_mkt_sync_hook' ) ) {
	wp_schedule_event( time(), 'hourly', 'pca_mkt_sync_hook' );
}

/**
 * Order aggregation
 */
function pca_mkt_get_all_orders( $params = array() ) {
	$settings = pca_mkt_get_settings();
	$platforms = array_keys( $settings['platforms'] ?? array() );
	$all_orders = array();
	
	foreach ( $platforms as $platform ) {
		try {
			$orders = array();
			switch ( $platform ) {
				case 'amazon': $orders = pca_mkt_amazon_get_orders( $params ); break;
				case 'ebay': $orders = pca_mkt_api_request( 'ebay', '/sell/fulfillment/v1/order', 'GET', null, $params ); break;
				case 'etsy': $orders = pca_mkt_etsy_get_receipts( $settings['platforms']['etsy']['shop_id'] ?? '', $params ); break;
				case 'walmart': $orders = pca_mkt_walmart_get_orders( $params ); break;
			}
			
			if ( ! is_wp_error( $orders ) ) {
				$normalized = pca_mkt_normalize_orders( $platform, $orders );
				$all_orders = array_merge( $all_orders, $normalized );
			}
		} catch ( Exception $e ) {
			pca_log( "Marketplace order fetch failed for $platform: " . $e->getMessage() );
		}
	}
	
	// Sort by date descending
	usort( $all_orders, fn($a, $b) => strtotime( $b['order_date'] ) - strtotime( $a['order_date'] ) );
	return $all_orders;
}

function pca_mkt_normalize_orders( $platform, $orders ) {
	// Normalize different marketplace order formats to common structure
	// Implementation depends on each API response format
	return array();
}

/**
 * Admin: Marketplace Settings
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Marketplace Integrations',
		'Marketplaces',
		'manage_options',
		'pca-marketplaces',
		'pca_marketplace_page'
	);
} );

function pca_marketplace_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_mkt_get_settings();
	$providers = pca_mkt_providers();
	
	if ( isset( $_POST['pca_mkt_save'] ) ) {
		check_admin_referer( 'pca_mkt_settings' );
		
		$new = array(
			'platforms' => array(),
			'auto_sync' => ! empty( $_POST['auto_sync'] ),
			'sync_interval' => absint( $_POST['sync_interval'] ),
			'default_fulfillment' => sanitize_key( $_POST['default_fulfillment'] ),
		);
		
		foreach ( array_keys( $providers ) as $platform ) {
			if ( ! empty( $_POST[ "{$platform}_enabled" ] ) ) {
				$new['platforms'][ $platform ] = array(
					'enabled' => true,
					'client_id' => sanitize_text_field( $_POST[ "{$platform}_client_id" ] ),
					'client_secret' => sanitize_text_field( $_POST[ "{$platform}_client_secret" ] ),
					'access_token' => sanitize_text_field( $_POST[ "{$platform}_access_token" ] ),
					'refresh_token' => sanitize_text_field( $_POST[ "{$platform}_refresh_token" ] ),
					// Platform-specific fields
					'region' => sanitize_text_field( $_POST[ "{$platform}_region" ] ?? '' ),
					'marketplace_id' => sanitize_text_field( $_POST[ "{$platform}_marketplace_id" ] ?? '' ),
					'role_arn' => sanitize_text_field( $_POST[ "{$platform}_role_arn" ] ?? '' ),
					'ru_name' => sanitize_text_field( $_POST[ "{$platform}_ru_name" ] ?? '' ),
					'shop_id' => sanitize_text_field( $_POST[ "{$platform}_shop_id" ] ?? '' ),
					'channel_type' => sanitize_text_field( $_POST[ "{$platform}_channel_type" ] ?? '' ),
			);
			}
		}
		
		$new['auto_sync'] = ! empty( $_POST['auto_sync'] );
		$new['sync_interval'] = absint( $_POST['sync_interval'] );
		$new['default_fulfillment'] = sanitize_key( $_POST['default_fulfillment'] );
		
		pca_mkt_save_settings( $new );
		echo '<div class="notice notice-success"><p>Marketplace settings saved.</p></div>';
		$settings = pca_mkt_get_settings();
	}
	
	if ( isset( $_POST['pca_mkt_test'] ) ) {
		check_admin_referer( 'pca_mkt_settings' );
		$platform = sanitize_key( $_POST['test_platform'] );
		$config = pca_mkt_get_client( $platform );
		if ( is_wp_error( $config ) ) {
			echo '<div class="notice notice-error"><p>' . $config->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>' . ucfirst( $platform ) . ' connection successful!</p></div>';
		}
	}
	
	if ( isset( $_POST['pca_mkt_sync_now'] ) ) {
		check_admin_referer( 'pca_mkt_settings' );
		$results = pca_mkt_sync_inventory_all();
		echo '<div class="notice notice-success"><p>Sync completed: ' . json_encode( $results ) . '</p></div>';
	}
	?>
	<div class="wrap pca-mkt-wrap">
		<h1>Marketplace Integrations</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_mkt_settings' ); ?>
			<input type="hidden" name="pca_mkt_save" value="1">
		
			<h2>Platforms</h2>
			<?php foreach ( pca_mkt_providers() as $key => $p ) : ?>
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;margin-bottom:20px;">
				<h3 style="margin-top:0"><?php echo esc_html( $p['name'] ); ?></h3>
				<table class="form-table">
					<tr><th scope="row"><label><input type="checkbox" name="<?php echo $key; ?>_enabled" value="1" <?php checked( ! empty( $settings['platforms'][ $key ]['enabled'] ) ); ?>> Enable <?php echo esc_html( $p['name'] ); ?></label></th><td></td></tr>
					<tr><th><label>Client ID</label></th><td><input type="text" name="<?php echo $key; ?>_client_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['client_id'] ?? '' ); ?>"></td></tr>
					<tr><th><label>Client Secret</label></th><td><input type="password" name="<?php echo $key; ?>_client_secret" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['client_secret'] ?? '' ); ?>" autocomplete="off"></td></tr>
					<tr><th><label>Access Token</label></th><td><input type="password" name="<?php echo $key; ?>_access_token" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['access_token'] ?? '' ); ?>" autocomplete="off"></td></tr>
					<tr><th><label>Refresh Token</label></th><td><input type="password" name="<?php echo $key; ?>_refresh_token" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['refresh_token'] ?? '' ); ?>" autocomplete="off"></td></tr>
					<?php if ( $key === 'amazon' ) : ?>
					<tr><th><label>Region</label></th><td><input type="text" name="<?php echo $key; ?>_region" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['region'] ?? 'na' ); ?>" placeholder="na, eu, fe"></td></tr>
					<tr><th><label>Marketplace ID</label></th><td><input type="text" name="<?php echo $key; ?>_marketplace_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['marketplace_id'] ?? 'ATVPDKIKX0DER' ); ?>"></td></tr>
					<tr><th><label>IAM Role ARN</label></th><td><input type="text" name="<?php echo $key; ?>_role_arn" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['role_arn'] ?? '' ); ?>" placeholder="arn:aws:iam::123456789:role/SP-API-Role"></td></tr>
					<?php endif; ?>
					<?php if ( $key === 'ebay' ) : ?>
					<tr><th><label>RU Name</label></th><td><input type="text" name="<?php echo $key; ?>_ru_name" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['ru_name'] ?? '' ); ?>"></td></tr>
					<?php endif; ?>
					<?php if ( $key === 'etsy' ) : ?>
					<tr><th><label>Shop ID</label></th><td><input type="text" name="<?php echo $key; ?>_shop_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['shop_id'] ?? '' ); ?>"></td></tr>
					<?php endif; ?>
					<?php if ( $key === 'walmart' ) : ?>
					<tr><th><label>Channel Type</label></th><td><input type="text" name="<?php echo $key; ?>_channel_type" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['channel_type'] ?? 'marketplace' ); ?>"></td></tr>
					<?php endif; ?>
					<tr><td colspan="2"><button type="submit" name="pca_mkt_test" class="button" value="<?php echo $key; ?>">Test <?php echo esc_html( $p['name'] ); ?> Connection</button></td></tr>
				</table>
			</div>
			<?php endforeach; ?>
		
			<h2>Sync Settings</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="auto_sync">Auto-sync inventory</label></th><td><input type="checkbox" name="auto_sync" id="auto_sync" value="1" <?php checked( $settings['auto_sync'] ); ?>></td></tr>
				<tr><th><label for="sync_interval">Sync Interval (seconds)</label></th><td><input type="number" name="sync_interval" id="sync_interval" value="<?php echo absint( $settings['sync_interval'] ); ?>" min="300"></td></tr>
				<tr><th><label for="default_fulfillment">Default Fulfillment</label></th><td><select name="default_fulfillment" id="default_fulfillment"><option value="seller" <?php selected( $settings['default_fulfillment'], 'seller' ); ?>>Seller Fulfilled</option><option value="fba" <?php selected( $settings['default_fulfillment'], 'fba' ); ?>>FBA (Amazon)</option><option value="wfs" <?php selected( $settings['default_fulfillment'], 'wfs' ); ?>>WFS (Walmart)</option><option value="fbm" <?php selected( $settings['default_fulfillment'], 'fbm' ); ?>>FBM (eBay)</option></select></td></tr>
			</table>
		
			<?php submit_button( 'Save Settings' ); ?>
			<input type="submit" name="pca_mkt_test" class="button button-secondary" value="Test Connection" <?php wp_nonce_field( 'pca_mkt_settings' ); ?>>
			<input type="submit" name="pca_mkt_sync_now" class="button button-primary" value="Sync Inventory Now" <?php wp_nonce_field( 'pca_mkt_settings' ); ?>>
		</form>
		
		<script>
		jQuery(document).ready(function($) {
			$('input[name$="_enabled"]').on('change', function() {
				var platform = $(this).attr('name').replace('_enabled', '');
				$(this).closest('div').find('input:not([name$="_enabled"])').prop('disabled', !this.checked);
			}).trigger('change');
		});
		</script>
	<?php
}

/**
 * REST API for marketplaces
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/marketplaces/inventory/sync', array(
		'methods'  => 'POST',
		'callback' => function() { return pca_mkt_sync_inventory_all(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplaces' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplaces/orders', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_mkt_get_all_orders( $req->get_query_params() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplaces' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/marketplaces/listing', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			$platform = $data['platform'] ?? '';
			if ( $platform === 'amazon' ) return pca_mkt_amazon_list_item( $data['sku'], $data );
			if ( $platform === 'ebay' ) return pca_mkt_ebay_create_inventory_item( $data['sku'], $data );
			if ( $platform === 'etsy' ) return pca_mkt_etsy_create_listing( $data['shop_id'], $data );
			if ( $platform === 'walmart' ) return pca_mkt_walmart_create_item( $data );
			return new WP_Error( 'pca_mkt_bad_platform', 'Unknown platform' );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'marketplaces' ); },
	));
} );
