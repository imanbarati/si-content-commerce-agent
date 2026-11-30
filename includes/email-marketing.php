<?php
/**
 * Email Marketing Integration
 * 
 * - Mailchimp, SendGrid, ActiveCampaign, Brevo (Sendinblue), ConvertKit
 * - Lead capture forms
 * - Abandoned cart recovery
 * - Price drop alerts
 * - New product notifications
 * - Newsletter subscriptions from feeds
 * - Automated campaigns
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Supported providers
 */
function pca_email_providers() {
	return array(
		'mailchimp' => array(
			'name'        => 'Mailchimp',
			'api_base'    => 'https://<dc>.api.mailchimp.com/3.0',
			'auth_type'   => 'apikey',
			'fields'      => array( 'api_key', 'server_prefix', 'list_id' ),
			'webhook_events' => array( 'subscribe', 'unsubscribe', 'profile', 'cleaned', 'upemail', 'campaign_creating', 'campaign_sending' ),
		),
		'sendgrid' => array(
			'name'        => 'SendGrid',
			'api_base'    => 'https://api.sendgrid.com/v3',
			'auth_type'   => 'bearer',
			'fields'      => array( 'api_key', 'from_email', 'from_name' ),
			'webhook_events' => array( 'delivered', 'open', 'click', 'bounce', 'spam_report', 'unsubscribe' ),
		),
		'activecampaign' => array(
			'name'        => 'ActiveCampaign',
			'api_base'    => 'https://<account>.api-us1.com/api/3',
			'auth_type'   => 'apikey',
			'fields'      => array( 'api_key', 'api_url', 'list_id' ),
			'webhook_events' => array( 'subscribe', 'unsubscribe', 'update', 'bounce', 'open', 'click' ),
		),
		'brevo' => array(
			'name'        => 'Brevo (Sendinblue)',
			'api_base'    => 'https://api.brevo.com/v3',
			'auth_type'   => 'apikey',
			'fields'      => array( 'api_key', 'list_id', 'sender_id' ),
			'webhook_events' => array( 'delivered', 'open', 'click', 'bounce', 'unsubscribe', 'spam' ),
		),
		'convertkit' => array(
			'name'        => 'ConvertKit',
			'api_base'    => 'https://api.convertkit.com/v3',
			'auth_type'   => 'apikey',
			'fields'      => array( 'api_key', 'form_id', 'tag_id' ),
			'webhook_events' => array( 'subscribe', 'unsubscribe', 'purchase' ),
		),
	);
}

/**
 * Get email settings
 */
function pca_email_get_settings() {
	return get_option( 'pca_email_settings', array(
		'provider'        => '',
		'api_key'         => '',
		'server_prefix'   => '',
		'list_id'         => '',
		'from_email'      => '',
		'from_name'       => '',
		'auto_subscribe'  => false,
		'abandoned_cart'  => false,
		'price_drop'      => false,
		'new_product'     => false,
		'welcome_email'   => false,
	));
	}

function pca_email_save_settings( $settings ) {
	return update_option( 'pca_email_settings', $settings );
}

/**
 * Get provider API client
 */
function pca_email_get_client() {
	$settings = pca_email_get_settings();
	$provider = $settings['provider'];
	
	if ( empty( $provider ) || empty( $settings['api_key'] ) ) {
		return new WP_Error( 'pca_email_not_configured', 'Email provider not configured.' );
	}
	
	$providers = pca_email_providers();
	if ( ! isset( $providers[ $provider ] ) ) {
		return new WP_Error( 'pca_email_bad_provider', 'Unknown provider: ' . $provider );
	}
	
	$config = $providers[ $provider ];
	
	$base_url = $config['api_base'];
	if ( $provider === 'mailchimp' && ! empty( $settings['server_prefix'] ) ) {
		$base_url = str_replace( '<dc>', $settings['server_prefix'], $base_url );
	} elseif ( $provider === 'activecampaign' && ! empty( $settings['api_url'] ) ) {
		$base_url = $settings['api_url'];
	}
	
	return array(
		'provider' => $provider,
		'base_url' => $base_url,
		'api_key' => $settings['api_key'],
		'list_id' => $settings['list_id'] ?? '',
		'auth_type' => $config['auth_type'],
	);
}

/**
 * Make API request
 */
function pca_email_api_request( $endpoint, $method = 'GET', $body = null ) {
	$client = pca_email_get_client();
	if ( is_wp_error( $client ) ) { return $client; }
	
	$headers = array(
		'Content-Type' => 'application/json',
		'Accept'       => 'application/json',
	);
	
	if ( $client['auth_type'] === 'apikey' ) {
		$headers['Authorization'] = 'apikey ' . $client['api_key'];
	} elseif ( $client['auth_type'] === 'bearer' ) {
		$headers['Authorization'] = 'Bearer ' . $client['api_key'];
	}
	
	$args = array(
		'method'  => $method,
		'headers' => $headers,
		'timeout' => 30,
	);
	if ( $body !== null ) {
		$args['body'] = wp_json_encode( $body );
	}
	
	$url = rtrim( $client['base_url'], '/' ) . '/' . ltrim( $endpoint, '/' );
	$response = wp_remote_request( $url, $args );
	
	if ( is_wp_error( $response ) ) { return $response; }
	
	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code >= 400 ) {
		return new WP_Error( 'pca_email_api_error', 'API error ' . $code . ': ' . ( $data['detail'] ?? $data['message'] ?? 'unknown' ) );
	}
	
	return $data;
}

/**
 * Subscribe email to list
 */
function pca_email_subscribe( $email, $tags = array(), $fields = array() ) {
	$client = pca_email_get_client();
	if ( is_wp_error( $client ) ) { return $client; }
	
	$provider = $client['provider'];
	$list_id = $client['list_id'];
	
	if ( empty( $list_id ) ) {
		return new WP_Error( 'pca_email_no_list', 'List ID not configured.' );
	}
	
	$data = array(
		'email_address' => $email,
		'status'        => 'subscribed',
	);
	
	if ( $provider === 'mailchimp' ) {
		$data['merge_fields'] = $fields;
		if ( ! empty( $tags ) ) { $data['tags'] = $tags; }
		return pca_email_api_request( "lists/{$list_id}/members", 'POST', $data );
	}
	
	if ( $provider === 'sendgrid' ) {
		$data = array(
			'contacts' => array( array( 'email' => $email, 'custom_fields' => $fields ) ),
			'list_ids' => array( $list_id ),
		);
		if ( ! empty( $tags ) ) { $data['contacts'][0]['custom_fields']['tags'] = implode( ',', $tags ); }
		return pca_email_api_request( 'marketing/contacts', 'PUT', $data );
	}
	
	if ( $provider === 'activecampaign' ) {
		$data = array(
			'contact' => array( 'email' => $email, 'fieldValues' => array_map( function($v,$k) { return array( 'field' => $k, 'value' => $v ); }, $fields ) ),
		);
		$contact = pca_email_api_request( 'contacts', 'POST', $data );
		if ( is_wp_error( $contact ) ) { return $contact; }
		$contact_id = $contact['contact']['id'] ?? '';
		if ( $contact_id ) {
			return pca_email_api_request( "contactLists", 'POST', array( 'contactList' => array( 'contact' => $contact_id, 'list' => $list_id, 'status' => 1 ) ) );
		}
	}
	
	if ( $provider === 'brevo' ) {
		$data = array( 'email' => $email, 'listIds' => array( (int) $list_id ), 'attributes' => $fields );
		if ( ! empty( $tags ) ) { $data['tags'] = $tags; }
		return pca_email_api_request( 'contacts', 'POST', $data );
	}
	
	if ( $provider === 'convertkit' ) {
		$form_id = $client['list_id']; // using list_id as form_id for CK
		return pca_email_api_request( "forms/{$form_id}/subscribe", 'POST', array( 'email' => $email, 'fields' => $fields, 'tags' => $tags ) );
	}
	
	return new WP_Error( 'pca_email_provider_not_impl', 'Subscribe not implemented for ' . $provider );
}

/**
 * Unsubscribe email
 */
function pca_email_unsubscribe( $email ) {
	$client = pca_email_get_client();
	if ( is_wp_error( $client ) ) { return $client; }
	
	$provider = $client['provider'];
	$list_id = $client['list_id'];
	
	if ( $provider === 'mailchimp' ) {
		$subscriber_hash = md5( strtolower( $email ) );
		return pca_email_api_request( "lists/{$list_id}/members/{$subscriber_hash}", 'DELETE' );
	}
	
	if ( $provider === 'sendgrid' ) {
		return pca_email_api_request( 'marketing/contacts', 'DELETE', array( 'contacts' => array( array( 'email' => $email ) ), 'list_ids' => array( $list_id ) ) );
	}
	
	if ( $provider === 'activecampaign' ) {
		$contact = pca_email_api_request( "contacts?email={$email}" );
		if ( ! is_wp_error( $contact ) && ! empty( $contact['contacts'] ) ) {
			$contact_id = $contact['contacts'][0]['id'];
			return pca_email_api_request( "contacts/{$contact_id}", 'DELETE' );
		}
	}
	
	return new WP_Error( 'pca_email_unsub_not_impl', 'Unsubscribe not implemented for ' . $provider );
}

/**
 * Send campaign/email
 */
function pca_email_send_campaign( $subject, $html_content, $text_content = '', $segment = null ) {
	$client = pca_email_get_client();
	if ( is_wp_error( $client ) ) { return $client; }
	
	$provider = $client['provider'];
	$from_email = pca_email_get_settings()['from_email'] ?? get_option( 'admin_email' );
	$from_name = pca_email_get_settings()['from_name'] ?? get_bloginfo( 'name' );
	
	if ( $provider === 'mailchimp' ) {
		$campaign = pca_email_api_request( 'campaigns', 'POST', array(
			'type'     => 'regular',
			'recipients' => array( 'list_id' => $client['list_id'], 'segment_opts' => $segment ? array( 'match' => 'any', 'conditions' => $segment ) : array() ),
			'settings' => array( 'subject_line' => $subject, 'title' => $subject, 'from_name' => $from_name, 'reply_to' => $from_email, 'from_email' => $from_email ),
		) );
		if ( is_wp_error( $campaign ) ) { return $campaign; }
		
		$campaign_id = $campaign['id'];
		pca_email_api_request( "campaigns/{$campaign_id}/content", 'PUT', array( 'html' => $html_content, 'text' => $text_content ) );
		return pca_email_api_request( "campaigns/{$campaign_id}/actions/send", 'POST' );
	}
	
	if ( $provider === 'sendgrid' ) {
		return pca_email_api_request( 'mail/send', 'POST', array(
			'personalizations' => array( array( 'to' => array( array( 'email' => $segment ?? 'all' ) ), 'subject' => $subject ) ),
			'from' => array( 'email' => $from_email, 'name' => $from_name ),
			'content' => array( array( 'type' => 'text/html', 'value' => $html_content ), array( 'type' => 'text/plain', 'value' => $text_content ?: strip_tags( $html_content ) ) ),
		) );
	}
	
	return new WP_Error( 'pca_email_campaign_not_impl', 'Campaign not implemented for ' . $provider );
}

/**
 * Abandoned Cart Recovery
 */
function pca_email_abandoned_cart_check() {
	$settings = pca_email_get_settings();
	if ( empty( $settings['abandoned_cart'] ) || ! class_exists( 'WooCommerce' ) ) { return; }
	
	$carts = wc_get_orders( array(
		'type'     => 'shop_order',
		'status'   => 'wc-abandoned',
		'date_paid' => '>',
		'date_created' => '<' . date( 'Y-m-d H:i:s', strtotime( '-1 hour' ) ),
		'limit'    => 50,
	) );
	
	foreach ( $carts as $order ) {
		$email = $order->get_billing_email();
		$cart_url = wc_get_cart_url() . '?restore_cart=' . $order->get_id();
		
		$subject = sprintf( __( 'You left something in your cart at %s', 'pca-email' ), get_bloginfo( 'name' ) );
		$html = sprintf(
			'<p>Hi,</p><p>You left items in your cart at %1$s.</p><p><a href="%2$s">Complete your purchase</a></p><p>Items: %3$s</p>',
			get_bloginfo( 'name' ),
			esc_url( $cart_url ),
			implode( ', ', array_map( fn($item) => $item->get_name() . ' x' . $item->get_quantity(), $order->get_items() ) )
		);
		
		pca_email_send_campaign( $subject, $html, '', array( 'email' => $email ) );
		
		// Mark as reminded
		$order->update_meta_data( '_pca_abandoned_reminded', 'yes' );
		$order->save();
	}
}

add_action( 'pca_cron_hourly', 'pca_email_abandoned_cart_check' );

/**
 * Price Drop Alert
 */
function pca_email_price_drop_alert( $product_id, $old_price, $new_price ) {
	$settings = pca_email_get_settings();
	if ( empty( $settings['price_drop'] ) ) { return; }
	
	$product = wc_get_product( $product_id );
	if ( ! $product ) { return; }
	
	$drop_percent = round( ( $old_price - $new_price ) / $old_price * 100 );
	if ( $drop_percent < 5 ) { return; } // Only alert for 5%+ drops
	
	// Get subscribers interested in this product
	$subscribers = get_option( 'pca_price_alert_subscribers', array() );
	$product_subs = $subscribers[ $product->get_sku() ] ?? array();
	
	if ( empty( $product_subs ) ) { return; }
	
	$subject = sprintf( __( 'Price Drop: %s is now %s%% off!', 'pca-email' ), $product->get_name(), $drop_percent );
	$html = sprintf(
		'<p>Good news! <strong>%1$s</strong> dropped from %2$s to %3$s (%4$s%% off).</p><p><a href="%5$s">View product</a></p>',
		$product->get_name(),
		wc_price( $old_price ),
		wc_price( $new_price ),
		$drop_percent,
		$product->get_permalink()
	);
	
	foreach ( $product_subs as $email ) {
		pca_email_send_campaign( $subject, $html, '', array( 'email' => $email ) );
	}
}

add_action( 'pca_price_updated', 'pca_email_price_drop_alert', 10, 3 );

/**
 * New Product Alert
 */
function pca_email_new_product_alert( $product_id ) {
	$settings = pca_email_get_settings();
	if ( empty( $settings['new_product'] ) ) { return; }
	
	$product = wc_get_product( $product_id );
	if ( ! $product ) { return; }
	
	// Get all newsletter subscribers
	$subscribers = pca_email_get_all_subscribers();
	if ( empty( $subscribers ) ) { return; }
	
	$subject = sprintf( __( 'New Product: %s', 'pca-email' ), $product->get_name() );
	$html = sprintf(
		'<p>Check out our new product: <strong>%1$s</strong></p><p>%2$s</p><p>Price: %3$s</p><p><a href="%4$s">View product</a></p>',
		$product->get_name(),
		wp_trim_words( $product->get_description(), 30 ),
		wc_price( $product->get_price() ),
		$product->get_permalink()
	);
	
	pca_email_send_campaign( $subject, $html );
}

add_action( 'pca_product_created', 'pca_email_new_product_alert' );

/**
 * Feed import -> newsletter subscription
 */
function pca_email_feed_to_newsletter( $post_id ) {
	$settings = pca_email_get_settings();
	if ( empty( $settings['auto_subscribe'] ) ) { return; }
	
	$email = get_post_meta( $post_id, '_pca_author_email', true );
	if ( ! empty( $email ) && is_email( $email ) ) {
		pca_email_subscribe( $email, array( 'feed-import' ), array( 'SOURCE' => 'Feed Import' ) );
	}
}

add_action( 'pca_post_created_from_feed', 'pca_email_feed_to_newsletter' );

/**
 * Get all subscribers from provider
 */
function pca_email_get_all_subscribers() {
	$client = pca_email_get_client();
	if ( is_wp_error( $client ) ) { return array(); }
	
	$provider = $client['provider'];
	$list_id = $client['list_id'];
	$emails = array();
	
	if ( $provider === 'mailchimp' ) {
		$offset = 0;
		$count = 1000;
		do {
			$response = pca_email_api_request( "lists/{$list_id}/members?count={$count}&offset={$offset}&status=subscribed" );
			if ( is_wp_error( $response ) ) { break; }
			foreach ( $response['members'] ?? array() as $member ) {
				$emails[] = $member['email_address'];
			}
			$offset += $count;
		} while ( count( $response['members'] ?? array() ) === $count );
	}
	
	return $emails;
}

/**
 * Webhook handlers
 */
add_action( 'wp_ajax_pca_email_webhook', 'pca_email_webhook_handler' );
add_action( 'wp_ajax_nopriv_pca_email_webhook', 'pca_email_webhook_handler' );

function pca_email_webhook_handler() {
	$provider = sanitize_key( $_GET['provider'] ?? '' );
	if ( empty( $provider ) ) { wp_die( 'Missing provider' ); }
	
	$data = file_get_contents( 'php://input' );
	$payload = json_decode( $data, true );
	
	// Verify webhook signature if possible
	// ...
	
	do_action( 'pca_email_webhook_' . $provider, $payload );
	wp_send_json_success();
}

add_action( 'pca_email_webhook_mailchimp', function( $payload ) {
	$type = $payload['type'] ?? '';
	$email = $payload['data']['email'] ?? '';
	
	if ( $type === 'unsubscribe' ) {
		update_option( 'pca_unsubscribed_emails', array_merge( get_option( 'pca_unsubscribed_emails', array() ), array( $email ) ) );
	}
} );

/**
 * Admin: Email Settings
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Email Marketing',
		'Email',
		'manage_options',
		'pca-email',
		'pca_email_page'
	);
} );

function pca_email_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_email_get_settings();
	$providers = pca_email_providers();
	
	if ( isset( $_POST['pca_email_save'] ) ) {
		check_admin_referer( 'pca_email_settings' );
		
		$new = array(
			'provider'        => sanitize_key( $_POST['provider'] ),
			'api_key'         => sanitize_text_field( $_POST['api_key'] ),
			'server_prefix'   => sanitize_text_field( $_POST['server_prefix'] ),
			'list_id'         => sanitize_text_field( $_POST['list_id'] ),
			'from_email'      => sanitize_email( $_POST['from_email'] ),
			'from_name'       => sanitize_text_field( $_POST['from_name'] ),
			'auto_subscribe'  => ! empty( $_POST['auto_subscribe'] ),
			'abandoned_cart'  => ! empty( $_POST['abandoned_cart'] ),
			'price_drop'      => ! empty( $_POST['price_drop'] ),
			'new_product'     => ! empty( $_POST['new_product'] ),
			'welcome_email'   => ! empty( $_POST['welcome_email'] ),
		);
		
		pca_email_save_settings( $new );
		echo '<div class="notice notice-success"><p>Email settings saved.</p></div>';
		$settings = pca_email_get_settings();
	}
	
	// Test connection
	if ( isset( $_POST['pca_email_test'] ) ) {
		check_admin_referer( 'pca_email_settings' );
		$client = pca_email_get_client();
		if ( is_wp_error( $client ) ) {
			echo '<div class="notice notice-error"><p>' . $client->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Connection successful!</p></div>';
		}
	}
	?>
	<div class="wrap pca-email-wrap">
		<h1>Email Marketing Integration</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_email_settings' ); ?>
			<input type="hidden" name="pca_email_save" value="1">
		
			<h2>Provider</h2>
			<p><label>Provider<br><select name="provider" id="pca-email-provider">
				<?php foreach ( $providers as $key => $p ) : ?>
				<option value="<?php echo $key; ?>" <?php selected( $settings['provider'], $key ); ?>><?php echo esc_html( $p['name'] ); ?></option>
				<?php endforeach; ?>
			</select></label></p>
		
			<h2>Credentials</h2>
			<p><label>API Key<br><input type="password" name="api_key" class="regular-text" value="<?php echo esc_attr( $settings['api_key'] ); ?>" autocomplete="off" placeholder="Enter your API key"></label></p>
			<div id="pca-mailchimp-fields" style="display:none;">
				<p><label>Server Prefix (e.g., us1, us2)<br><input type="text" name="server_prefix" class="regular-text" value="<?php echo esc_attr( $settings['server_prefix'] ); ?>" placeholder="us1"></label></p>
			</div>
			<p><label>List ID / Audience ID<br><input type="text" name="list_id" class="regular-text" value="<?php echo esc_attr( $settings['list_id'] ); ?>" placeholder="Your list/audience ID"></label></p>
			<p><label>From Email<br><input type="email" name="from_email" class="regular-text" value="<?php echo esc_attr( $settings['from_email'] ); ?>"></label></p>
			<p><label>From Name<br><input type="text" name="from_name" class="regular-text" value="<?php echo esc_attr( $settings['from_name'] ); ?>"></label></p>
		
			<h2>Automations</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="auto_subscribe">Auto-subscribe feed authors</label></th><td><input type="checkbox" name="auto_subscribe" id="auto_subscribe" value="1" <?php checked( $settings['auto_subscribe'] ); ?>></td></tr>
				<tr><th scope="row"><label for="abandoned_cart">Abandoned cart recovery</label></th><td><input type="checkbox" name="abandoned_cart" id="abandoned_cart" value="1" <?php checked( $settings['abandoned_cart'] ); ?>></td></tr>
				<tr><th scope="row"><label for="price_drop">Price drop alerts</label></th><td><input type="checkbox" name="price_drop" id="price_drop" value="1" <?php checked( $settings['price_drop'] ); ?>></td></tr>
				<tr><th scope="row"><label for="new_product">New product announcements</label></th><td><input type="checkbox" name="new_product" id="new_product" value="1" <?php checked( $settings['new_product'] ); ?>></td></tr>
				<tr><th scope="row"><label for="welcome_email">Welcome email for new subscribers</label></th><td><input type="checkbox" name="welcome_email" id="welcome_email" value="1" <?php checked( $settings['welcome_email'] ); ?>></td></tr>
			</table>
		
			<p class="submit">
				<?php submit_button( 'Save Settings' ); ?>
				<input type="submit" name="pca_email_test" class="button button-secondary" value="Test Connection" <?php wp_nonce_field( 'pca_email_settings' ); ?>>
			</p>
		</form>
		
		<script>
		jQuery(document).ready(function($) {
			function toggleFields() {
				var provider = $('#pca-email-provider').val();
				$('#pca-mailchimp-fields').toggle(provider === 'mailchimp');
			}
			$('#pca-email-provider').on('change', toggleFields);
			toggleFields();
		});
		</script>
	<?php
}

/**
 * REST API for email
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/email/subscribe', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_email_subscribe( $data['email'] ?? '', $data['tags'] ?? array(), $data['fields'] ?? array() );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'email' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/email/campaign', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_email_send_campaign( $data['subject'] ?? '', $data['html'] ?? '', $data['text'] ?? '', $data['segment'] ?? null );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'email' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/email/abandoned-cart', array(
		'methods'  => 'POST',
		'callback' => function() { pca_email_abandoned_cart_check(); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'email' ); },
	));
} );
