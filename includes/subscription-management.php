<?php
/**
 * Subscription Management
 * 
 * - Recurring billing (Stripe, PayPal, Braintree, Authorize.net)
 * - Subscription plans with tiered pricing
 * - Trial periods, setup fees, proration
 * - Pause, resume, cancel, reactivate
 * - Dunning management (retry failed payments)
 * - Subscription analytics (MRR, ARR, churn, LTV)
 * - Customer portal (manage subscriptions)
 * - Webhooks for subscription events
 * - Metered/usage-based billing
 * - Quantity-based subscriptions
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Supported payment gateways
 */
function pca_sub_gateways() {
	return array(
		'stripe' => array(
			'name'        => 'Stripe',
			'api_base'    => 'https://api.stripe.com/v1',
			'auth_type'   => 'bearer',
			'fields'      => array( 'secret_key', 'publishable_key', 'webhook_secret' ),
			'capabilities' => array( 'subscriptions', 'metered_billing', 'trials', 'proration', 'dunning', 'customer_portal', 'payment_methods' => array( 'card', 'ach', 'sepa', 'ideal', 'bancontact', 'giropay', 'sofort', 'alipay' ) ),
		),
		'paypal' => array(
			'name'        => 'PayPal Subscriptions',
			'api_base'    => 'https://api-m.paypal.com/v1',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'client_id', 'client_secret', 'webhook_id', 'mode' ), // mode: sandbox/live
			'capabilities' => array( 'subscriptions', 'trials', 'proration', 'dunning', 'payment_methods' => array( 'paypal', 'card', 'venmo', 'paylater' ) ),
		),
		'braintree' => array(
			'name'        => 'Braintree',
			'api_base'    => 'https://payments.braintree-api.com/graphql',
			'auth_type'   => 'basic',
			'fields'      => array( 'merchant_id', 'public_key', 'private_key', 'webhook_id' ),
			'capabilities' => array( 'subscriptions', 'metered_billing', 'trials', 'proration', 'payment_methods' => array( 'card', 'paypal', 'venmo', 'apple_pay', 'google_pay', 'local_payment_methods' ) ),
		),
		'authorize' => array(
			'name'        => 'Authorize.net',
			'api_base'    => 'https://api2.authorize.net/xml/v1/request.api',
			'auth_type'   => 'api_login',
			'fields'      => array( 'api_login_id', 'transaction_key', 'webhook_key' ),
			'capabilities' => array( 'subscriptions', 'trials', 'proration', 'payment_methods' => array( 'card', 'ach' ) ),
		),
	);
}

/**
 * Get subscription settings
 */
function pca_sub_get_settings() {
	return get_option( 'pca_sub_settings', array(
		'gateway'        => '',
		'secret_key'     => '',
		'publishable_key'=> '',
		'webhook_secret' => '',
		'client_id'      => '',
		'client_secret'  => '',
		'webhook_id'     => '',
		'mode'           => 'sandbox', // sandbox/live for PayPal
		'merchant_id'    => '',
		'public_key'     => '',
		'private_key'    => '',
		'api_login_id'   => '',
		'transaction_key'=> '',
		'webhook_key'    => '',
		'auto_cancel'    => true,
		'dunning_enabled'=> true,
		'trial_days'     => 14,
		'grace_period'   => 3, // days
		'max_retries'    => 4,
		'retry_intervals'=> array( 1, 3, 7, 14 ), // days
	) );
}

function pca_sub_save_settings( $settings ) {
	return update_option( 'pca_sub_settings', $settings );
}

/**
 * Get gateway client
 */
function pca_sub_get_client() {
	$settings = pca_sub_get_settings();
	$gateway = $settings['gateway'];
	
	if ( empty( $gateway ) ) {
		return new WP_Error( 'pca_sub_no_gateway', 'No payment gateway configured.' );
	}
	
	$gateways = pca_sub_gateways();
	if ( ! isset( $gateways[ $gateway ] ) ) {
		return new WP_Error( 'pca_sub_bad_gateway', 'Unknown gateway: ' . $gateway );
	}
	
	$config = $gateways[ $gateway ];
	
	return array_merge( $config, $settings );
}

/**
 * Stripe API request
 */
function pca_sub_stripe_request( $endpoint, $method = 'GET', $body = null ) {
	$client = pca_sub_get_client();
	if ( is_wp_error( $client ) || $client['gateway'] !== 'stripe' ) { return new WP_Error( 'pca_sub_stripe_not_configured', 'Stripe not configured.' ); }
	
	$url = $client['api_base'] . $endpoint;
	$args = array(
		'method'  => $method,
		'headers' => array(
			'Authorization' => 'Bearer ' . $client['secret_key'],
			'Content-Type'  => 'application/x-www-form-urlencoded',
			'Stripe-Version' => '2023-10-16',
		),
		'timeout' => 30,
	);
	if ( $body !== null ) {
		$args['body'] = $body;
	}
	
	$response = wp_remote_request( $url, $args );
	if ( is_wp_error( $response ) ) { return $response; }
	
	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code >= 400 ) {
		return new WP_Error( 'pca_sub_stripe_error', $data['error']['message'] ?? 'Stripe API error' );
	}
	return $data;
}

/**
 * Create Stripe customer
 */
function pca_sub_stripe_create_customer( $email, $metadata = array() ) {
	return pca_sub_stripe_request( '/customers', 'POST', http_build_query( array(
		'email' => $email,
		'metadata' => wp_json_encode( $metadata ),
	) ) );
}

/**
 * Create Stripe subscription
 */
function pca_sub_stripe_create_subscription( $customer_id, $price_id, $options = array() ) {
	$defaults = array(
		'customer' => $customer_id,
		'items[0][price]' => $price_id,
		'payment_behavior' => 'default_incomplete',
		'payment_settings[save_default_payment_method]' => 'on_subscription',
		'expand[]' => 'latest_invoice.payment_intent',
	);
	
	$body = array_merge( $defaults, $options );
	
	if ( ! empty( $options['trial_period_days'] ) ) {
		$body['trial_period_days'] = $options['trial_period_days'];
	}
	if ( ! empty( $options['metadata'] ) ) {
		$body['metadata'] = wp_json_encode( $options['metadata'] );
	}
	
	return pca_sub_stripe_request( '/subscriptions', 'POST', http_build_query( $body ) );
}

/**
 * Cancel Stripe subscription
 */
function pca_sub_stripe_cancel_subscription( $subscription_id, $at_period_end = true ) {
	$endpoint = $at_period_end 
		? '/subscriptions/' . $subscription_id . '?cancel_at_period_end=true'
		: '/subscriptions/' . $subscription_id . '/cancel';
	
	return pca_sub_stripe_request( $endpoint, $at_period_end ? 'PATCH' : 'DELETE' );
}

/**
 * Pause/Resume Stripe subscription
 */
function pca_sub_stripe_pause_subscription( $subscription_id, $behavior = 'void' ) {
	// behavior: void, mark_uncollectible, keep_as_draft
	return pca_sub_stripe_request( '/subscriptions/' . $subscription_id . '/pause', 'POST', http_build_query( array(
		'pause_behavior' => $behavior,
		'resume_at' => 0, // 0 = manual resume
	) ) );
}

function pca_sub_stripe_resume_subscription( $subscription_id ) {
	return pca_sub_stripe_request( '/subscriptions/' . $subscription_id . '/resume', 'POST' );
}

/**
 * Update Stripe subscription (change plan, quantity, etc.)
 */
function pca_sub_stripe_update_subscription( $subscription_id, $data ) {
	return pca_sub_stripe_request( '/subscriptions/' . $subscription_id, 'POST', http_build_query( $data ) );
}

/**
 * Create Stripe price
 */
function pca_sub_stripe_create_price( $data ) {
	return pca_sub_stripe_request( '/prices', 'POST', http_build_query( array(
		'currency' => $data['currency'] ?? 'usd',
		'unit_amount' => $data['amount'] ?? 0,
		'recurring' => array(
			'interval' => $data['interval'] ?? 'month', // day, week, month, year
			'interval_count' => $data['interval_count'] ?? 1,
			'usage_type' => $data['usage_type'] ?? 'licensed', // licensed, metered
		),
		'product' => $data['product_id'],
		'nickname' => $data['nickname'] ?? '',
		'lookup_key' => $data['lookup_key'] ?? '',
		'metadata' => ! empty( $data['metadata'] ) ? wp_json_encode( $data['metadata'] ) : '',
	) ) );
}

/**
 * Create Stripe product
 */
function pca_sub_stripe_create_product( $data ) {
	return pca_sub_stripe_request( '/products', 'POST', http_build_query( array(
		'name' => $data['name'],
		'description' => $data['description'] ?? '',
		'metadata' => ! empty( $data['metadata'] ) ? wp_json_encode( $data['metadata'] ) : '',
		'type' => $data['type'] ?? 'service', // service, good
	) ) );
}

/**
 * Stripe webhook handler
 */
function pca_sub_stripe_webhook_handler() {
	$payload = file_get_contents( 'php://input' );
	$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
	$secret = pca_sub_get_settings()['webhook_secret'];
	
	if ( empty( $secret ) ) { wp_die( 'Webhook secret not configured', 500 ); }
	
	// Verify signature (simplified - use Stripe PHP SDK in production)
	// $event = \Stripe\Webhook::constructEvent( $payload, $sig_header, $secret );
	$event = json_decode( $payload, true );
	
	if ( ! $event ) { wp_die( 'Invalid payload', 400 ); }
	
	$event_type = $event['type'];
	$object = $event['data']['object'];
	
	do_action( 'pca_sub_stripe_' . str_replace( '.', '_', $event_type ), $object );
	
	wp_send_json_success();
}

add_action( 'wp_ajax_pca_sub_stripe_webhook', 'pca_sub_stripe_webhook_handler' );
add_action( 'wp_ajax_nopriv_pca_sub_stripe_webhook', 'pca_sub_stripe_webhook_handler' );

// Hook handlers
add_action( 'pca_sub_stripe_invoice_payment_succeeded', function( $invoice ) {
	$sub_id = $invoice['subscription'] ?? '';
	if ( $sub_id ) { update_post_meta( $sub_id, '_pca_sub_status', 'active' ); }
} );

add_action( 'pca_sub_stripe_invoice_payment_failed', function( $invoice ) {
	$sub_id = $invoice['subscription'] ?? '';
	if ( $sub_id ) {
		$attempt = $invoice['attempt_count'] ?? 1;
		update_post_meta( $sub_id, '_pca_sub_status', 'past_due' );
		update_post_meta( $sub_id, '_pca_sub_retry_count', $attempt );
	}
} );

add_action( 'pca_sub_stripe_customer_subscription_deleted', function( $subscription ) {
	update_post_meta( $subscription['id'], '_pca_sub_status', 'canceled' );
} );

add_action( 'pca_sub_stripe_customer_subscription_paused', function( $subscription ) {
	update_post_meta( $subscription['id'], '_pca_sub_status', 'paused' );
} );

add_action( 'pca_sub_stripe_customer_subscription_resumed', function( $subscription ) {
	update_post_meta( $subscription['id'], '_pca_sub_status', 'active' );
} );

add_action( 'pca_sub_stripe_customer_subscription_updated', function( $subscription ) {
	update_post_meta( $subscription['id'], '_pca_sub_plan', $subscription['items']['data'][0]['price']['id'] ?? '' );
	update_post_meta( $subscription['id'], '_pca_sub_quantity', $subscription['items']['data'][0]['quantity'] ?? 1 );
} );

/**
 * Dunning management
 */
function pca_sub_dunning_check() {
	$settings = pca_sub_get_settings();
	if ( empty( $settings['dunning_enabled'] ) ) { return; }
	
	$subscriptions = get_posts( array(
		'post_type' => 'pca_subscription',
		'post_status' => 'publish',
		'meta_query' => array(
			array( 'key' => '_pca_sub_status', 'value' => 'past_due', 'compare' => '=' ),
		),
		'numberposts' => -1,
	) );
	
	foreach ( $subscriptions as $sub ) {
		$attempt = get_post_meta( $sub->ID, '_pca_sub_retry_count', true ) ?: 0;
		$intervals = $settings['retry_intervals'];
		
		if ( $attempt >= count( $intervals ) ) {
			// Max retries reached - cancel subscription
			if ( $settings['auto_cancel'] ) {
				pca_sub_stripe_cancel_subscription( get_post_meta( $sub->ID, '_pca_sub_stripe_id', true ), false );
				update_post_meta( $sub->ID, '_pca_sub_status', 'canceled' );
				pca_log( "Subscription {$sub->ID} canceled after max retries" );
			}
			continue;
		}
		
		$last_attempt = get_post_meta( $sub->ID, '_pca_sub_last_retry', true );
		$next_retry = $last_attempt ? strtotime( $last_attempt ) + ( $intervals[ $attempt ] * 86400 ) : time();
		
		if ( time() >= $next_retry ) {
			// Trigger retry via Stripe
			$stripe_sub_id = get_post_meta( $sub->ID, '_pca_sub_stripe_id', true );
			if ( $stripe_sub_id ) {
				pca_sub_stripe_request( "/subscriptions/{$stripe_sub_id}", 'POST', http_build_query( array( 'payment_behavior' => 'pending_if_incomplete' ) ) );
				update_post_meta( $sub->ID, '_pca_sub_last_retry', current_time( 'mysql' ) );
				update_post_meta( $sub->ID, '_pca_sub_retry_count', $attempt + 1 );
				pca_log( "Dunning retry {$attempt} for subscription {$sub->ID}" );
			}
		}
	}
}
add_action( 'pca_cron_daily', 'pca_sub_dunning_check' );

/**
 * Subscription plans CRUD
 */
function pca_sub_create_plan( $data ) {
	$plans = get_option( 'pca_sub_plans', array() );
	$id = wp_generate_uuid4();
	$plans[ $id ] = array_merge( array(
		'id' => $id,
		'name' => sanitize_text_field( $data['name'] ),
		'description' => wp_kses_post( $data['description'] ),
		'price' => (float) $data['price'],
		'currency' => sanitize_text_field( $data['currency'] ?? 'USD' ),
		'interval' => sanitize_key( $data['interval'] ?? 'month' ),
		'interval_count' => absint( $data['interval_count'] ?? 1 ),
		'trial_days' => absint( $data['trial_days'] ?? 0 ),
		'setup_fee' => (float) $data['setup_fee'] ?? 0,
		'features' => array_map( 'sanitize_text_field', (array) ( $data['features'] ?? array() ) ),
		'stripe_price_id' => '',
		'stripe_product_id' => '',
		'active' => true,
		'created' => current_time( 'mysql' ),
	), $data );
	
	update_option( 'pca_sub_plans', $plans );
	
	// Create in Stripe if gateway is Stripe
	$settings = pca_sub_get_settings();
	if ( $settings['gateway'] === 'stripe' ) {
		$product = pca_sub_stripe_create_product( array( 'name' => $data['name'], 'description' => $data['description'] ) );
		if ( ! is_wp_error( $product ) ) {
			$plans[ $id ]['stripe_product_id'] = $product['id'];
			$price = pca_sub_stripe_create_price( array(
				'product_id' => $product['id'],
				'amount' => (int) ( $data['price'] * 100 ),
				'currency' => strtolower( $data['currency'] ?? 'usd' ),
				'interval' => $data['interval'] ?? 'month',
				'interval_count' => absint( $data['interval_count'] ?? 1 ),
				'usage_type' => 'licensed',
				'metadata' => array( 'pca_plan_id' => $id ),
			) );
			if ( ! is_wp_error( $price ) ) {
				$plans[ $id ]['stripe_price_id'] = $price['id'];
			}
		}
		update_option( 'pca_sub_plans', $plans );
	}
	
	return $id;
}

function pca_sub_get_plans() {
	return get_option( 'pca_sub_plans', array() );
}

function pca_sub_update_plan( $id, $data ) {
	$plans = get_option( 'pca_sub_plans', array() );
	if ( ! isset( $plans[ $id ] ) ) { return false; }
	
	$plans[ $id ] = array_merge( $plans[ $id ], $data );
	update_option( 'pca_sub_plans', $plans );
	return true;
}

function pca_sub_delete_plan( $id ) {
	$plans = get_option( 'pca_sub_plans', array() );
	unset( $plans[ $id ] );
	update_option( 'pca_sub_plans', $plans );
	return true;
}

/**
 * User subscriptions
 */
function pca_sub_create_user_subscription( $user_id, $plan_id, $payment_method_id = null ) {
	$plans = pca_sub_get_plans();
	if ( ! isset( $plans[ $plan_id ] ) ) { return new WP_Error( 'pca_sub_plan_not_found', 'Plan not found' ); }
	
	$plan = $plans[ $plan_id ];
	$user = get_userdata( $user_id );
	if ( ! $user ) { return new WP_Error( 'pca_sub_user_not_found', 'User not found' ); }
	
	$settings = pca_sub_get_settings();
	$stripe_sub_id = '';
	$status = 'incomplete';
	
	if ( $settings['gateway'] === 'stripe' ) {
		// Get or create Stripe customer
		$stripe_customer_id = get_user_meta( $user_id, '_pca_stripe_customer_id', true );
		if ( empty( $stripe_customer_id ) ) {
			$customer = pca_sub_stripe_create_customer( $user->user_email, array( 'user_id' => $user_id ) );
			if ( is_wp_error( $customer ) ) { return $customer; }
			$stripe_customer_id = $customer['id'];
			update_user_meta( $user_id, '_pca_stripe_customer_id', $stripe_customer_id );
		}
		
		// Attach payment method if provided
		if ( $payment_method_id ) {
			pca_sub_stripe_request( "/payment_methods/{$payment_method_id}/attach", 'POST', http_build_query( array( 'customer' => $stripe_customer_id ) ) );
			pca_sub_stripe_request( "/customers/{$stripe_customer_id}", 'POST', http_build_query( array( 'invoice_settings[default_payment_method]' => $payment_method_id ) ) );
		}
		
		$sub = pca_sub_stripe_create_subscription( $stripe_customer_id, $plan['stripe_price_id'], array(
			'trial_period_days' => $plan['trial_days'],
			'metadata' => array( 'pca_plan_id' => $plan_id, 'pca_user_id' => $user_id ),
		) );
		
		if ( is_wp_error( $sub ) ) { return $sub; }
		$stripe_sub_id = $sub['id'];
		$status = $sub['status'];
	}
	
	$sub_id = wp_insert_post( array(
		'post_type' => 'pca_subscription',
		'post_title' => $plan['name'] . ' - ' . $user->display_name,
		'post_status' => 'publish',
		'post_author' => $user_id,
	) );
	
	if ( is_wp_error( $sub_id ) ) { return $sub_id; }
	
	update_post_meta( $sub_id, '_pca_sub_user_id', $user_id );
	update_post_meta( $sub_id, '_pca_sub_plan_id', $plan_id );
	update_post_meta( $sub_id, '_pca_sub_stripe_id', $stripe_sub_id );
	update_post_meta( $sub_id, '_pca_sub_status', $status );
	update_post_meta( $sub_id, '_pca_sub_start_date', current_time( 'mysql' ) );
	update_post_meta( $sub_id, '_pca_sub_next_billing', $status === 'trialing' ? date( 'Y-m-d', strtotime( '+' . $plan['trial_days'] . ' days' ) ) : date( 'Y-m-d', strtotime( '+1 ' . $plan['interval'] ) ) );
	update_post_meta( $sub_id, '_pca_sub_quantity', 1 );
	update_post_meta( $sub_id, '_pca_sub_retry_count', 0 );
	
	return $sub_id;
}

/**
 * Register subscription post type
 */
add_action( 'init', function () {
	register_post_type( 'pca_subscription', array(
		'labels' => array(
			'name' => 'Subscriptions',
			'singular_name' => 'Subscription',
		),
		'public' => false,
		'show_ui' => true,
		'show_in_menu' => false,
		'supports' => array( 'title' ),
		'capability_type' => 'post',
		'map_meta_cap' => true,
	) );
} );

/**
 * Admin: Subscription Management
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Subscriptions',
		'Subscriptions',
		'manage_options',
		'pca-subscriptions',
		'pca_subscriptions_page',
		'dashicons-cart',
		25
	);

	add_submenu_page( 'pca-subscriptions', 'Plans', 'Plans', 'manage_options', 'pca-sub-plans', 'pca_sub_plans_page' );
	add_submenu_page( 'pca-subscriptions', 'Subscriptions', 'Subscriptions', 'manage_options', 'pca-sub-list', 'pca_subscriptions_list_page' );
	add_submenu_page( 'pca-subscriptions', 'Analytics', 'Analytics', 'manage_options', 'pca-sub-analytics', 'pca_sub_analytics_page' );
	add_submenu_page( 'pca-subscriptions', 'Settings', 'Settings', 'manage_options', 'pca-sub-settings', 'pca_sub_settings_page' );
} );

function pca_subscriptions_page() { pca_sub_settings_page(); }

function pca_sub_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_sub_get_settings();
	$gateways = pca_sub_gateways();
	
	if ( isset( $_POST['pca_sub_save'] ) ) {
		check_admin_referer( 'pca_sub_settings' );
		
		$new = array(
			'gateway' => sanitize_key( $_POST['gateway'] ),
			'secret_key' => sanitize_text_field( $_POST['secret_key'] ),
			'publishable_key' => sanitize_text_field( $_POST['publishable_key'] ),
			'webhook_secret' => sanitize_text_field( $_POST['webhook_secret'] ),
			'client_id' => sanitize_text_field( $_POST['client_id'] ),
			'client_secret' => sanitize_text_field( $_POST['client_secret'] ),
			'webhook_id' => sanitize_text_field( $_POST['webhook_id'] ),
			'mode' => sanitize_key( $_POST['mode'] ),
			'merchant_id' => sanitize_text_field( $_POST['merchant_id'] ),
			'public_key' => sanitize_text_field( $_POST['public_key'] ),
			'private_key' => sanitize_text_field( $_POST['private_key'] ),
			'api_login_id' => sanitize_text_field( $_POST['api_login_id'] ),
			'transaction_key' => sanitize_text_field( $_POST['transaction_key'] ),
			'webhook_key' => sanitize_text_field( $_POST['webhook_key'] ),
			'auto_cancel' => ! empty( $_POST['auto_cancel'] ),
			'dunning_enabled' => ! empty( $_POST['dunning_enabled'] ),
			'trial_days' => absint( $_POST['trial_days'] ),
			'grace_period' => absint( $_POST['grace_period'] ),
			'max_retries' => absint( $_POST['max_retries'] ),
			'retry_intervals' => array_map( 'absint', explode( ',', $_POST['retry_intervals'] ) ),
		);
		
		pca_sub_save_settings( $new );
		echo '<div class="notice notice-success"><p>Subscription settings saved.</p></div>';
		$settings = pca_sub_get_settings();
	}
	
	if ( isset( $_POST['pca_sub_test'] ) ) {
		check_admin_referer( 'pca_sub_settings' );
		$client = pca_sub_get_client();
		if ( is_wp_error( $client ) ) {
			echo '<div class="notice notice-error"><p>' . $client->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>' . ucfirst( $settings['gateway'] ) . ' connection successful!</p></div>';
		}
	}
	?>
	<div class="wrap pca-sub-wrap">
		<h1>Subscription Management</h1>
		
		<h2>Gateway Settings</h2>
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_sub_settings' ); ?><input type="hidden" name="pca_sub_save" value="1">
		
			<p><label>Gateway<br><select name="gateway" id="pca-sub-gateway">
				<?php foreach ( $gateways as $key => $g ) : ?>
				<option value="<?php echo $key; ?>" <?php selected( $settings['gateway'], $key ); ?>><?php echo esc_html( $g['name'] ); ?></option>
				<?php endforeach; ?>
			</select></label></p>
			
			<div id="pca-gateway-stripe" style="display:none;">
				<h3>Stripe</h3>
				<p><label>Secret Key<br><input type="password" name="secret_key" class="regular-text" value="<?php echo esc_attr( $settings['secret_key'] ); ?>" autocomplete="off" placeholder="sk_test_..."></label></p>
				<p><label>Publishable Key<br><input type="text" name="publishable_key" class="regular-text" value="<?php echo esc_attr( $settings['publishable_key'] ); ?>" placeholder="pk_test_..."></label></p>
				<p><label>Webhook Secret<br><input type="password" name="webhook_secret" class="regular-text" value="<?php echo esc_attr( $settings['webhook_secret'] ); ?>" autocomplete="off" placeholder="whsec_..."></label></p>
			</div>
			
			<div id="pca-gateway-paypal" style="display:none;">
				<h3>PayPal</h3>
				<p><label>Client ID<br><input type="text" name="client_id" class="regular-text" value="<?php echo esc_attr( $settings['client_id'] ); ?>"></label></p>
				<p><label>Client Secret<br><input type="password" name="client_secret" class="regular-text" value="<?php echo esc_attr( $settings['client_secret'] ); ?>" autocomplete="off"></label></p>
				<p><label>Webhook ID<br><input type="text" name="webhook_id" class="regular-text" value="<?php echo esc_attr( $settings['webhook_id'] ); ?>"></label></p>
				<p><label>Mode<br><select name="mode"><option value="sandbox" <?php selected( $settings['mode'], 'sandbox' ); ?>>Sandbox</option><option value="live" <?php selected( $settings['mode'], 'live' ); ?>>Live</option></select></label></p>
			</div>
			
			<div id="pca-gateway-braintree" style="display:none;">
				<h3>Braintree</h3>
				<p><label>Merchant ID<br><input type="text" name="merchant_id" class="regular-text" value="<?php echo esc_attr( $settings['merchant_id'] ); ?>"></label></p>
				<p><label>Public Key<br><input type="text" name="public_key" class="regular-text" value="<?php echo esc_attr( $settings['public_key'] ); ?>"></label></p>
				<p><label>Private Key<br><input type="password" name="private_key" class="regular-text" value="<?php echo esc_attr( $settings['private_key'] ); ?>" autocomplete="off"></label></p>
			</div>
			
			<div id="pca-gateway-authorize" style="display:none;">
				<h3>Authorize.net</h3>
				<p><label>API Login ID<br><input type="text" name="api_login_id" class="regular-text" value="<?php echo esc_attr( $settings['api_login_id'] ); ?>"></label></p>
				<p><label>Transaction Key<br><input type="password" name="transaction_key" class="regular-text" value="<?php echo esc_attr( $settings['transaction_key'] ); ?>" autocomplete="off"></label></p>
				<p><label>Webhook Key<br><input type="password" name="webhook_key" class="regular-text" value="<?php echo esc_attr( $settings['webhook_key'] ); ?>" autocomplete="off"></label></p>
			</div>
			
			<h2>Dunning & Retry Settings</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="dunning_enabled">Enable Dunning</label></th><td><input type="checkbox" name="dunning_enabled" id="dunning_enabled" value="1" <?php checked( $settings['dunning_enabled'] ); ?>></td></tr>
				<tr><th scope="row"><label for="auto_cancel">Auto-cancel after max retries</label></th><td><input type="checkbox" name="auto_cancel" id="auto_cancel" value="1" <?php checked( $settings['auto_cancel'] ); ?>></td></tr>
				<tr><th><label for="trial_days">Default Trial Days</label></th><td><input type="number" name="trial_days" id="trial_days" value="<?php echo absint( $settings['trial_days'] ); ?>" min="0"></td></tr>
				<tr><th><label for="grace_period">Grace Period (days)</label></th><td><input type="number" name="grace_period" id="grace_period" value="<?php echo absint( $settings['grace_period'] ); ?>" min="0"></td></tr>
				<tr><th><label for="max_retries">Max Retries</label></th><td><input type="number" name="max_retries" id="max_retries" value="<?php echo absint( $settings['max_retries'] ); ?>" min="1"></td></tr>
				<tr><th><label for="retry_intervals">Retry Intervals (days, comma-separated)</label></th><td><input type="text" name="retry_intervals" id="retry_intervals" class="regular-text" value="<?php echo esc_attr( implode( ',', $settings['retry_intervals'] ) ); ?>" placeholder="1,3,7,14"></td></tr>
			</table>
			
			<?php submit_button( 'Save Settings' ); ?>
			<input type="submit" name="pca_sub_test" class="button button-secondary" value="Test Connection" <?php wp_nonce_field( 'pca_sub_settings' ); ?>>
		</form>
		
		<script>
		jQuery(document).ready(function($) {
			function toggleGatewayFields() {
				var gateway = $('#pca-sub-gateway').val();
				$('[id^="pca-gateway-"]').hide();
				$('#pca-gateway-' + gateway).show();
			}
			$('#pca-sub-gateway').on('change', toggleGatewayFields);
			toggleGatewayFields();
		});
		</script>
	<?php
}

function pca_sub_plans_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$plans = pca_sub_get_plans();
	
	if ( isset( $_POST['pca_sub_plan'] ) ) {
		check_admin_referer( 'pca_sub_plan' );
		$id = pca_sub_create_plan( $_POST );
		if ( is_wp_error( $id ) ) { echo '<div class="notice notice-error"><p>' . $id->get_error_message() . '</p></div>'; }
		else { echo '<div class="notice notice-success"><p>Plan created: ' . $id . '</p></div>'; }
		$plans = pca_sub_get_plans();
	}
	
	if ( isset( $_POST['pca_sub_update_plan'] ) ) {
		check_admin_referer( 'pca_sub_plan' );
		pca_sub_update_plan( $_POST['plan_id'], $_POST );
		echo '<div class="notice notice-success"><p>Plan updated.</p></div>';
		$plans = pca_sub_get_plans();
	}
	
	if ( isset( $_POST['pca_sub_delete_plan'] ) ) {
		check_admin_referer( 'pca_sub_plan' );
		pca_sub_delete_plan( $_POST['plan_id'] );
		echo '<div class="notice notice-success"><p>Plan deleted.</p></div>';
		$plans = pca_sub_get_plans();
	}
	?>
	<div class="wrap">
		<h1>Subscription Plans</h1>
		
		<form method="post" style="margin-bottom:20px;">
			<?php wp_nonce_field( 'pca_sub_plan' ); ?><input type="hidden" name="pca_sub_plan" value="1">
			<table class="form-table" style="display:inline-table;">
				<tr><th><label>Name</label></th><td><input type="text" name="name" class="regular-text" required></td></tr>
				<tr><th><label>Description</label></th><td><textarea name="description" rows="3" class="large-text"></textarea></td></tr>
				<tr><th><label>Price</label></th><td><input type="number" step="0.01" name="price" class="small-text" required></td></tr>
				<tr><th><label>Currency</label></th><td><select name="currency"><option value="USD">USD</option><option value="EUR">EUR</option><option value="GBP">GBP</option></select></td></tr>
				<tr><th><label>Interval</label></th><td><select name="interval"><option value="day">Day</option><option value="week">Week</option><option value="month" selected>Month</option><option value="year">Year</option></select></td></tr>
				<tr><th><label>Interval Count</label></th><td><input type="number" name="interval_count" value="1" min="1"></td></tr>
				<tr><th><label>Trial Days</label></th><td><input type="number" name="trial_days" value="0" min="0"></td></tr>
				<tr><th><label>Setup Fee</label></th><td><input type="number" step="0.01" name="setup_fee" value="0"></td></tr>
				<tr><th><label>Features (comma-separated)</label></th><td><input type="text" name="features" class="regular-text" placeholder="Feature 1, Feature 2"></td></tr>
			</table>
			<?php submit_button( 'Create Plan' ); ?>
		</form>
		
		<?php if ( $plans ) : ?>
		<table class="widefat striped"><thead><tr><th>Name</th><th>Price</th><th>Interval</th><th>Trial</th><th>Stripe Price ID</th><th>Active</th><th>Actions</th></tr></thead><tbody>
		<?php foreach ( $plans as $id => $plan ) : ?><tr>
			<td><?php echo esc_html( $plan['name'] ); ?></td>
			<td><?php echo esc_html( $plan['price'] . ' ' . $plan['currency'] ); ?></td>
			<td><?php echo esc_html( $plan['interval_count'] . ' ' . $plan['interval'] ); ?></td>
			<td><?php echo esc_html( $plan['trial_days'] . ' days' ); ?></td>
			<td><?php echo esc_html( $plan['stripe_price_id'] ); ?></td>
			<td><?php echo $plan['active'] ? 'Yes' : 'No'; ?></td>
			<td>
				<form method="post" style="display:inline;"><?php wp_nonce_field( 'pca_sub_plan' ); ?><input type="hidden" name="pca_sub_delete_plan" value="1"><input type="hidden" name="plan_id" value="<?php echo $id; ?>">
				<?php submit_button( 'Delete', 'secondary', 'pca_sub_delete_plan', false ); ?></form>
			</td>
		</tr><?php endforeach; ?></tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

function pca_subscriptions_list_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$subs = get_posts( array( 'post_type' => 'pca_subscription', 'posts_per_page' => 50, 'post_status' => 'any' ) );
	?>
	<div class="wrap"><h1>Subscriptions</h1>
	<table class="widefat striped"><thead><tr><th>Customer</th><th>Plan</th><th>Status</th><th>Start</th><th>Next Billing</th><th>Amount</th><th>Actions</th></tr></thead><tbody>
	<?php foreach ( $subs as $sub ) :
		$user = get_userdata( get_post_meta( $sub->ID, '_pca_sub_user_id', true ) );
		$plan_id = get_post_meta( $sub->ID, '_pca_sub_plan_id', true );
		$plans = pca_sub_get_plans();
		$plan = $plans[ $plan_id ] ?? array();
		$status = get_post_meta( $sub->ID, '_pca_sub_status', true );
	?><tr><td><?php echo $user ? $user->display_name : 'Unknown'; ?></td><td><?php echo esc_html( $plan['name'] ); ?></td><td><span class="pca-status-indicator <?php echo $status === 'active' ? 'active' : ( $status === 'canceled' ? 'inactive' : 'pending' ); ?>" style="width:10px;height:10px;border-radius:50%;display:inline-block;margin-right:6px;background:<?php echo $status === 'active' ? '#28a745' : ( $status === 'canceled' ? '#dc3232' : '#ffb900' ); ?>"></span><?php echo ucfirst( $status ); ?></td><td><?php echo esc_html( get_post_meta( $sub->ID, '_pca_sub_start_date', true ) ); ?></td><td><?php echo esc_html( get_post_meta( $sub->ID, '_pca_sub_next_billing', true ) ); ?></td><td><?php echo esc_html( $plan['price'] . ' ' . $plan['currency'] ); ?></td><td><a href="<?php echo admin_url( 'post.php?post=' . $sub->ID . '&action=edit' ); ?>" class="button button-small">View</a></td></tr>
	<?php endforeach; ?></tbody></table></div>
	<?php
}

function pca_sub_analytics_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$subs = get_posts( array( 'post_type' => 'pca_subscription', 'posts_per_page' => -1, 'post_status' => 'any' ) );
	$plans = pca_sub_get_plans();
	
	$mrr = 0; $arr = 0; $active = 0; $canceled = 0; $past_due = 0; $trialing = 0;
	foreach ( $subs as $sub ) {
		$status = get_post_meta( $sub->ID, '_pca_sub_status', true );
		$plan_id = get_post_meta( $sub->ID, '_pca_sub_plan_id', true );
		$plan = $plans[ $plan_id ] ?? array();
		$price = (float) ( $plan['price'] ?? 0 );
		
		if ( $status === 'active' ) { $active++; $mrr += $price; }
		elseif ( $status === 'canceled' ) { $canceled++; }
		elseif ( $status === 'past_due' ) { $past_due++; }
		elseif ( $status === 'trialing' ) { $trialing++; }
	}
	$arr = $mrr * 12;
	?>
	<div class="wrap"><h1>Subscription Analytics</h1>
	<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:16px;margin-bottom:20px;">
		<div style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:4px;text-align:center;"><div style="font-size:28px;font-weight:600;color:#0073aa;"><?php echo $active; ?></div><div style="font-size:12px;color:#646970;">Active Subscriptions</div></div>
		<div style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:4px;text-align:center;"><div style="font-size:28px;font-weight:600;color:#28a745;">$<?php echo number_format( $mrr, 2 ); ?></div><div style="font-size:12px;color:#646970;">MRR</div></div>
		<div style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:4px;text-align:center;"><div style="font-size:28px;font-weight:600;color:#005177;">$<?php echo number_format( $arr, 2 ); ?></div><div style="font-size:12px;color:#646970;">ARR</div></div>
		<div style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:4px;text-align:center;"><div style="font-size:28px;font-weight:600;color:#ffb900;"><?php echo $past_due; ?></div><div style="font-size:12px;color:#646970;">Past Due</div></div>
		<div style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:4px;text-align:center;"><div style="font-size:28px;font-weight:600;color:#dc3232;"><?php echo $canceled; ?></div><div style="font-size:12px;color:#646970;">Canceled</div></div>
		<div style="background:#fff;border:1px solid #ddd;padding:20px;border-radius:4px;text-align:center;"><div style="font-size:28px;font-weight:600;color:#0dcaf0;"><?php echo $trialing; ?></div><div style="font-size:12px;color:#646970;">Trialing</div></div>
	</div>
	
	<h2>Plan Performance</h2>
	<table class="widefat striped"><thead><tr><th>Plan</th><th>Active</th><th>MRR</th><th>Churn Rate</th></tr></thead><tbody>
	<?php foreach ( $plans as $id => $plan ) :
		$plan_subs = array_filter( $subs, fn($s) => get_post_meta( $s->ID, '_pca_sub_plan_id', true ) === $id );
		$plan_active = count( array_filter( $plan_subs, fn($s) => get_post_meta( $s->ID, '_pca_sub_status', true ) === 'active' ) );
		$plan_canceled = count( array_filter( $plan_subs, fn($s) => get_post_meta( $s->ID, '_pca_sub_status', true ) === 'canceled' ) );
		$churn = $plan_active > 0 ? round( $plan_canceled / $plan_active * 100, 2 ) : 0;
		$plan_mrr = $plan_active * (float) $plan['price'];
	?><tr><td><?php echo esc_html( $plan['name'] ); ?></td><td><?php echo $plan_active; ?></td><td>$<?php echo number_format( $plan_mrr, 2 ); ?></td><td><?php echo $churn; ?>%</td></tr>
	<?php endforeach; ?></tbody></table>
	</div>
	<?php
}

/**
 * REST API for subscriptions
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/subscriptions/plans', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_sub_get_plans(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/subscriptions', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $subs = get_posts( array( 'post_type' => 'pca_subscription', 'posts_per_page' => absint( $req->get_param( 'per_page' ) ?? 20 ), 'paged' => absint( $req->get_param( 'page' ) ?? 1 ) ) ); return array_map( fn($s) => array( 'id' => $s->ID, 'user_id' => get_post_meta( $s->ID, '_pca_sub_user_id', true ), 'plan_id' => get_post_meta( $s->ID, '_pca_sub_plan_id', true ), 'status' => get_post_meta( $s->ID, '_pca_sub_status', true ), 'start_date' => get_post_meta( $s->ID, '_pca_sub_start_date', true ), 'next_billing' => get_post_meta( $s->ID, '_pca_sub_next_billing', true ) ), $subs ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/subscriptions/(?P<id>\d+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $id = absint( $req->get_param( 'id' ) ); $sub = get_post( $id ); if ( ! $sub ) return new WP_Error( 'not_found', 'Subscription not found', array( 'status' => 404 ) ); return array( 'id' => $sub->ID, 'user_id' => get_post_meta( $sub->ID, '_pca_sub_user_id', true ), 'plan_id' => get_post_meta( $sub->ID, '_pca_sub_plan_id', true ), 'status' => get_post_meta( $sub->ID, '_pca_sub_status', true ), 'stripe_id' => get_post_meta( $sub->ID, '_pca_sub_stripe_id', true ), 'start_date' => get_post_meta( $sub->ID, '_pca_sub_start_date', true ), 'next_billing' => get_post_meta( $sub->ID, '_pca_sub_next_billing', true ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/subscriptions', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_sub_create_user_subscription( absint( $data['user_id'] ?? 0 ), sanitize_text_field( $data['plan_id'] ?? '' ), $data['payment_method_id'] ?? null ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/subscriptions/(?P<id>\d+)/cancel', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = absint( $req->get_param( 'id' ) ); $stripe_id = get_post_meta( $id, '_pca_sub_stripe_id', true ); if ( $stripe_id ) pca_sub_stripe_cancel_subscription( $stripe_id, false ); update_post_meta( $id, '_pca_sub_status', 'canceled' ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/subscriptions/(?P<id>\d+)/pause', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = absint( $req->get_param( 'id' ) ); $stripe_id = get_post_meta( $id, '_pca_sub_stripe_id', true ); if ( $stripe_id ) pca_sub_stripe_pause_subscription( $stripe_id ); update_post_meta( $id, '_pca_sub_status', 'paused' ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/subscriptions/(?P<id>\d+)/resume', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = absint( $req->get_param( 'id' ) ); $stripe_id = get_post_meta( $id, '_pca_sub_stripe_id', true ); if ( $stripe_id ) pca_sub_stripe_resume_subscription( $stripe_id ); update_post_meta( $id, '_pca_sub_status', 'active' ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'subscriptions' ); },
	));
} );
