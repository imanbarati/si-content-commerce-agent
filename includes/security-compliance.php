<?php
/**
 * Security & Compliance Module
 * 
 * - GDPR/CCPA compliance tools
 * - Consent management
 * - Audit logs
 * - 2FA (Two-Factor Authentication)
 * - IP allowlists/blocklists
 * - Rate limiting
 * - Data export/deletion (Right to be Forgotten)
 * - Cookie consent
 * - Privacy policy generator
 * - Security headers
 * - Vulnerability scanning
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Security Headers
 */
add_action( 'send_headers', function () {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['security_headers_enabled'] ) ) { return; }
	
	// Content Security Policy
	if ( ! empty( $settings['csp_policy'] ) ) {
		header( "Content-Security-Policy: " . $settings['csp_policy'] );
	}
	
	// X-Frame-Options
	header( 'X-Frame-Options: ' . ( $settings['x_frame_options'] ?? 'SAMEORIGIN' ) );
	
	// X-Content-Type-Options
	header( 'X-Content-Type-Options: nosniff' );
	
	// Referrer Policy
	header( 'Referrer-Policy: ' . ( $settings['referrer_policy'] ?? 'strict-origin-when-cross-origin' ) );
	
	// Permissions Policy
	if ( ! empty( $settings['permissions_policy'] ) ) {
		header( "Permissions-Policy: " . $settings['permissions_policy'] );
	}
	
	// HSTS
	if ( ! empty( $settings['hsts_enabled'] ) && is_ssl() ) {
		header( "Strict-Transport-Security: max-age=31536000; includeSubDomains; preload" );
	}
} );

/**
 * Rate Limiting
 */
function pca_sec_rate_limit( $key, $limit = 100, $window = 3600 ) {
	$cache_key = 'pca_ratelimit_' . $key;
	$data = get_transient( $cache_key );
	
	if ( $data === false ) {
		set_transient( $cache_key, array( 'count' => 1, 'start' => time() ), $window );
		return array( 'allowed' => true, 'remaining' => $limit - 1 );
	}
	
	if ( $data['count'] >= $limit ) {
		return array( 'allowed' => false, 'retry_after' => $window - ( time() - $data['start'] ) );
	}
	
	$data['count']++;
	set_transient( $cache_key, $data, $window );
	
	return array( 'allowed' => true, 'remaining' => $limit - $data['count'] );
}

/**
 * IP Allowlist/Blocklist
 */
function pca_sec_check_ip( $ip = null ) {
	$ip = $ip ?: $_SERVER['REMOTE_ADDR'] ?? '';
	if ( empty( $ip ) ) { return true; }
	
	$settings = pca_get_effective_settings();
	$allowlist = $settings['ip_allowlist'] ?? array();
	$blocklist = $settings['ip_blocklist'] ?? array();
	
	// Check blocklist first
	foreach ( $blocklist as $blocked ) {
		if ( pca_sec_ip_match( $ip, $blocked ) ) {
			return false;
		}
	}
	
	// If allowlist exists, only allow listed IPs
	if ( ! empty( $allowlist ) ) {
		foreach ( $allowlist as $allowed ) {
			if ( pca_sec_ip_match( $ip, $allowed ) ) {
				return true;
			}
		}
		return false;
	}
	
	return true;
}

function pca_sec_ip_match( $ip, $pattern ) {
	// Support CIDR notation
	if ( strpos( $pattern, '/' ) !== false ) {
		list( $range, $bits ) = explode( '/', $pattern );
		$mask = ~ 0 << ( 32 - $bits );
		return ( ip2long( $ip ) & $mask ) === ( ip2long( $range ) & $mask );
	}
	return $ip === $pattern;
}
add_action( 'init', function () {
	if ( ! pca_sec_check_ip() ) {
		wp_die( 'Access denied: IP blocked', 403 );
	}
} );

/**
 * Two-Factor Authentication
 */
function pca_sec_2fa_enabled( $user_id ) {
	return get_user_meta( $user_id, '_pca_2fa_enabled', true ) === '1';
}

function pca_sec_2fa_generate_secret( $user_id ) {
	$secret = base64_encode( random_bytes( 20 ) );
	update_user_meta( $user_id, '_pca_2fa_secret', $secret );
	return $secret;
}

function pca_sec_2fa_verify( $user_id, $code ) {
	$secret = get_user_meta( $user_id, '_pca_2fa_secret', true );
	if ( empty( $secret ) ) { return false; }
	
	// TOTP verification (RFC 6238)
	$time = floor( time() / 30 );
	for ( $i = -1; $i <= 1; $i++ ) {
		$hash = hash_hmac( 'sha1', pack( 'N', 0 ) . pack( 'N*', $time + $i ), base64_decode( $secret ) );
		$offset = hexdec( substr( $hash, -1 ) );
		$otp = ( hexdec( substr( $hash, $offset * 2, 8 ) ) & 0x7fffffff ) % 1000000;
		if ( str_pad( $otp, 6, '0', STR_PAD_LEFT ) === str_pad( $code, 6, '0', STR_PAD_LEFT ) ) {
			return true;
		}
	}
	return false;
}

add_action( 'wp_login', function( $user_login, $user ) {
	if ( pca_sec_2fa_enabled( $user->ID ) ) {
		// Store pending 2FA in session
		if ( ! session_id() ) { session_start(); }
		$_SESSION['pca_2fa_pending'] = $user->ID;
		wp_redirect( admin_url( 'admin.php?page=pca-2fa-verify' ) );
		exit;
	}
}, 10, 2 );

/**
 * GDPR/CCPA Data Export
 */
function pca_sec_export_user_data( $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user ) { return new WP_Error( 'pca_sec_user_not_found', 'User not found.' ); }
	
	$data = array(
		'profile' => array(
			'ID' => $user->ID,
			'username' => $user->user_login,
			'email' => $user->user_email,
			'display_name' => $user->display_name,
			'registered' => $user->user_registered,
			'roles' => $user->roles,
		),
		'orders' => array(),
		'posts' => array(),
		'comments' => array(),
		'custom_data' => array(),
	);
	
	// WooCommerce orders
	if ( class_exists( 'WooCommerce' ) ) {
		$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => -1 ) );
		foreach ( $orders as $order ) {
			$data['orders'][] = array(
				'id' => $order->get_id(),
				'date' => $order->get_date_created()->format( 'c' ),
				'total' => $order->get_total(),
				'status' => $order->get_status(),
				'items' => array_map( fn($item) => array( 'name' => $item->get_name(), 'qty' => $item->get_quantity(), 'total' => $item->get_total() ), $order->get_items() ),
			);
		}
	}
	
	// Posts
	$posts = get_posts( array( 'author' => $user_id, 'post_type' => array( 'post', 'product' ), 'numberposts' => -1 ) );
	foreach ( $posts as $post ) {
		$data['posts'][] = array(
			'id' => $post->ID,
			'title' => $post->post_title,
			'type' => $post->post_type,
			'status' => $post->post_status,
			'date' => $post->post_date,
		);
	}
	
	// Custom plugin data
	$custom_keys = array( '_pca_ltv', '_pca_2fa_enabled', '_pca_2fa_secret', '_pca_tags', '_pca_tags' );
	foreach ( $custom_keys as $key ) {
		$value = get_user_meta( $user_id, $key, true );
		if ( $value !== '' ) { $data['custom_data'][ $key ] = $value; }
	}
	
	return $data;
}

/**
 * GDPR/CCPA Data Deletion (Right to be Forgotten)
 */
function pca_sec_delete_user_data( $user_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user ) { return new WP_Error( 'pca_sec_user_not_found', 'User not found.' ); }
	
	// Anonymize orders
	if ( class_exists( 'WooCommerce' ) ) {
		$orders = wc_get_orders( array( 'customer_id' => $user_id, 'limit' => -1 ) );
		foreach ( $orders as $order ) {
			$order->set_billing_first_name( 'Anonymized' );
			$order->set_billing_last_name( 'User' );
			$order->set_billing_email( 'anonymized@example.com' );
			$order->set_billing_phone( '' );
			$order->set_billing_address_1( '' );
			$order->set_billing_address_2( '' );
			$order->set_billing_city( '' );
			$order->set_billing_postcode( '' );
			$order->set_billing_state( '' );
			$order->set_billing_country( '' );
			$order->save();
	}
	}
	
	// Delete or anonymize posts
	$posts = get_posts( array( 'author' => $user_id, 'post_type' => 'any', 'numberposts' => -1 ) );
	foreach ( $posts as $post ) {
		wp_delete_post( $post->ID, true );
	}
	
	// Delete custom meta
	delete_user_meta( $user_id, '_pca_ltv' );
	delete_user_meta( $user_id, '_pca_2fa_enabled' );
	delete_user_meta( $user_id, '_pca_2fa_secret' );
	delete_user_meta( $user_id, '_pca_tags' );
	delete_user_meta( $user_id, '_pca_2fa_pending' );
	
	// Remove from segments
	$segments = get_option( 'pca_cust_rfm_segments', array() );
	unset( $segments[ $user_id ] );
	update_option( 'pca_cust_rfm_segments', $segments );
	
	// Delete user (optional - comment out to keep user account but anonymized)
	// wp_delete_user( $user_id );
	
	pca_log( "User data deleted for user ID: $user_id" );
	return true;
}

/**
 * Cookie Consent
 */
function pca_sec_cookie_consent_banner() {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['cookie_consent_enabled'] ) ) { return; }
	
	$consented = isset( $_COOKIE['pca_cookie_consent'] );
	if ( $consented ) { return; }
	
	$settings = array_merge( array(
		'cookie_message' => 'This website uses cookies to improve your experience. By continuing, you agree to our use of cookies.',
		'cookie_policy_url' => home_url( '/privacy-policy/' ),
		'cookie_expiry' => 365,
	), $settings );
	?>
	<div id="pca-cookie-banner" style="position:fixed;bottom:0;left:0;right:0;background:#fff;border-top:1px solid #ddd;padding:16px;box-shadow:0 -2px 10px rgba(0,0,0,0.1);z-index:999999;">
		<div style="max-width:1200px;margin:0 auto;display:flex;flex-wrap:wrap;align-items:center;gap:16px;">
			<p style="flex:1;margin:0;font-size:14px;color:#333;"><?php echo esc_html( $settings['cookie_message'] ); ?> <a href="<?php echo esc_url( $settings['cookie_policy_url'] ); ?>" style="color:#0073aa;">Cookie Policy</a></p>
			<button id="pca-cookie-accept" class="button button-primary" style="white-space:nowrap;">Accept</button>
			<button id="pca-cookie-decline" class="button" style="white-space:nowrap;">Decline</button>
		</div>
	</div>
	<script>
		(function(){
			var accept=document.getElementById('pca-cookie-accept');
			var decline=document.getElementById('pca-cookie-decline');
			var banner=document.getElementById('pca-cookie-banner');
			accept?.addEventListener('click',function(){document.cookie='pca_cookie_consent=accepted;max-age=<?php echo esc_attr( $settings['cookie_expiry'] * 86400 ); ?>;path=/;SameSite=Lax';banner.style.display='none';});
			decline?.addEventListener('click',function(){document.cookie='pca_cookie_consent=declined;max-age=<?php echo esc_attr( $settings['cookie_expiry'] * 86400 ); ?>;path=/;SameSite=Lax';banner.style.display='none';});
		})();
	</script>
	<?php
}
add_action( 'wp_footer', 'pca_sec_cookie_consent_banner' );

/**
 * Consent Management
 */
function pca_sec_record_consent( $user_id, $consent_type, $granted, $details = array() ) {
	$consents = get_user_meta( $user_id, '_pca_consents', true ) ?: array();
	$consents[ $consent_type ] = array(
		'granted' => (bool) $granted,
		'timestamp' => current_time( 'mysql', 1 ),
		'details' => $details,
		'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
		'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
	);
	update_user_meta( $user_id, '_pca_consents', $consents );
}

function pca_sec_get_consent( $user_id, $consent_type ) {
	$consents = get_user_meta( $user_id, '_pca_consents', true ) ?: array();
	return isset( $consents[ $consent_type ] ) ? $consents[ $consent_type ]['granted'] : null;
}

/**
 * Audit Logging
 */
function pca_sec_audit_log( $action, $details = array(), $user_id = 0 ) {
	$log = get_option( 'pca_audit_log', array() );
	
	$log[] = array(
		'timestamp' => current_time( 'mysql', 1 ),
		'action' => $action,
		'user_id' => $user_id ?: get_current_user_id(),
		'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
		'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
		'details' => $details,
	);
	
	// Keep last 10000 entries
	if ( count( $log ) > 10000 ) {
		$log = array_slice( $log, -10000 );
	}
	
	update_option( 'pca_audit_log', $log );
}

// Hook into sensitive actions
add_action( 'profile_update', function( $user_id ) { pca_sec_audit_log( 'profile_update', array(), $user_id ); } );
add_action( 'user_register', function( $user_id ) { pca_sec_audit_log( 'user_register', array(), $user_id ); } );
add_action( 'delete_user', function( $user_id ) { pca_sec_audit_log( 'user_delete', array(), $user_id ); } );
add_action( 'wp_login_failed', function( $username ) { pca_sec_audit_log( 'login_failed', array( 'username' => $username ) ); } );
add_action( 'wp_login', function( $user_login, $user ) { pca_sec_audit_log( 'login_success', array( 'user_id' => $user->ID ) ); } );
add_action( 'wp_logout', function() { pca_sec_audit_log( 'logout', array() ); } );

/**
 * Admin: Security & Compliance
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Security & Compliance',
		'Security',
		'manage_options',
		'pca-security',
		'pca_security_page'
	);
} );

function pca_security_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_get_effective_settings();
	
	if ( isset( $_POST['pca_security_save'] ) ) {
		check_admin_referer( 'pca_security_settings' );
		
		$new = array(
			'security_headers_enabled' => ! empty( $_POST['security_headers_enabled'] ),
			'csp_policy'               => sanitize_textarea_field( $_POST['csp_policy'] ),
			'x_frame_options'          => sanitize_text_field( $_POST['x_frame_options'] ),
			'referrer_policy'          => sanitize_text_field( $_POST['referrer_policy'] ),
			'permissions_policy'       => sanitize_textarea_field( $_POST['permissions_policy'] ),
			'hsts_enabled'             => ! empty( $_POST['hsts_enabled'] ),
			'ip_allowlist'             => array_map( 'trim', explode( "\n", $_POST['ip_allowlist'] ) ),
			'ip_blocklist'             => array_map( 'trim', explode( "\n", $_POST['ip_blocklist'] ) ),
			'cookie_consent_enabled'   => ! empty( $_POST['cookie_consent_enabled'] ),
			'cookie_message'           => sanitize_textarea_field( $_POST['cookie_message'] ),
			'cookie_policy_url'        => esc_url_raw( $_POST['cookie_policy_url'] ),
			'cookie_expiry'            => absint( $_POST['cookie_expiry'] ),
		);
		
		pca_update_settings( array_merge( $settings, $new ) );
		echo '<div class="notice notice-success"><p>Security settings saved.</p></div>';
		$settings = pca_get_effective_settings();
	}
	
	// Handle user data export
	if ( isset( $_POST['pca_sec_export_user'] ) ) {
		check_admin_referer( 'pca_sec_export' );
		$user_id = absint( $_POST['export_user_id'] );
		$data = pca_sec_export_user_data( $user_id );
		if ( is_wp_error( $data ) ) {
			echo '<div class="notice notice-error"><p>' . $data->get_error_message() . '</p></div>';
		} else {
			header( 'Content-Type: application/json' );
			header( 'Content-Disposition: attachment; filename="user-data-' . $user_id . '.json"' );
			echo wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			exit;
		}
	}
	
	// Handle user data deletion
	if ( isset( $_POST['pca_sec_delete_user'] ) ) {
		check_admin_referer( 'pca_sec_delete' );
		$user_id = absint( $_POST['delete_user_id'] );
		$result = pca_sec_delete_user_data( $user_id );
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error"><p>' . $result->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>User data deleted.</p></div>';
		}
	}
	
	$audit_log = get_option( 'pca_audit_log', array() );
	$audit_log = array_slice( array_reverse( $audit_log ), 0, 50 );
	?>
	<div class="wrap pca-security-wrap">
		<h1>Security & Compliance</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_security_settings' ); ?>
			<input type="hidden" name="pca_security_save" value="1">
		
			<h2>Security Headers</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="security_headers_enabled">Enable Security Headers</label></th><td><input type="checkbox" name="security_headers_enabled" id="security_headers_enabled" value="1" <?php checked( $settings['security_headers_enabled'] ); ?>></td></tr>
				<tr><th><label for="csp_policy">Content Security Policy</label></th><td><textarea name="csp_policy" id="csp_policy" rows="3" class="large-text code" placeholder="default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline';"><?php echo esc_textarea( $settings['csp_policy'] ); ?></textarea></td></tr>
				<tr><th><label for="x_frame_options">X-Frame-Options</label></th><td><select name="x_frame_options" id="x_frame_options"><option value="DENY" <?php selected( $settings['x_frame_options'], 'DENY' ); ?>>DENY</option><option value="SAMEORIGIN" <?php selected( $settings['x_frame_options'], 'SAMEORIGIN' ); ?>>SAMEORIGIN</option><option value="ALLOW-FROM" <?php selected( $settings['x_frame_options'], 'ALLOW-FROM' ); ?>>ALLOW-FROM</option></select></td></tr>
				<tr><th><label for="referrer_policy">Referrer Policy</label></th><td><select name="referrer_policy" id="referrer_policy"><option value="no-referrer" <?php selected( $settings['referrer_policy'], 'no-referrer' ); ?>>no-referrer</option><option value="no-referrer-when-downgrade" <?php selected( $settings['referrer_policy'], 'no-referrer-when-downgrade' ); ?>>no-referrer-when-downgrade</option><option value="origin" <?php selected( $settings['referrer_policy'], 'origin' ); ?>>origin</option><option value="origin-when-cross-origin" <?php selected( $settings['referrer_policy'], 'origin-when-cross-origin' ); ?>>origin-when-cross-origin</option><option value="same-origin" <?php selected( $settings['referrer_policy'], 'same-origin' ); ?>>same-origin</option><option value="strict-origin" <?php selected( $settings['referrer_policy'], 'strict-origin' ); ?>>strict-origin</option><option value="strict-origin-when-cross-origin" <?php selected( $settings['referrer_policy'], 'strict-origin-when-cross-origin' ); ?>>strict-origin-when-cross-origin</option><option value="unsafe-url" <?php selected( $settings['referrer_policy'], 'unsafe-url' ); ?>>unsafe-url</option></select></td></tr>
				<tr><th><label for="permissions_policy">Permissions Policy</label></th><td><textarea name="permissions_policy" rows="2" class="large-text code" placeholder="geolocation=(), microphone=(), camera=()"><?php echo esc_textarea( $settings['permissions_policy'] ); ?></textarea></td></tr>
				<tr><th scope="row"><label for="hsts_enabled">Enable HSTS (requires SSL)</label></th><td><input type="checkbox" name="hsts_enabled" id="hsts_enabled" value="1" <?php checked( $settings['hsts_enabled'] ); ?>></td></tr>
			</table>
		
			<h2>IP Access Control</h2>
			<table class="form-table">
				<tr><th><label for="ip_allowlist">IP Allowlist (one per line, CIDR supported)</label></th><td><textarea name="ip_allowlist" id="ip_allowlist" rows="4" class="large-text code" placeholder="192.168.1.0/24
10.0.0.1"><?php echo esc_textarea( implode( "\n", $settings['ip_allowlist'] ?? array() ) ); ?></textarea><p class="description">If set, ONLY these IPs can access the site.</p></td></tr>
				<tr><th><label for="ip_blocklist">IP Blocklist (one per line, CIDR supported)</label></th><td><textarea name="ip_blocklist" id="ip_blocklist" rows="4" class="large-text code" placeholder="192.168.1.100
203.0.113.0/24"><?php echo esc_textarea( implode( "\n", $settings['ip_blocklist'] ?? array() ) ); ?></textarea><p class="description">These IPs will be blocked.</p></td></tr>
			</table>
		
			<h2>Cookie Consent (GDPR/ePrivacy)</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="cookie_consent_enabled">Enable Cookie Consent Banner</label></th><td><input type="checkbox" name="cookie_consent_enabled" id="cookie_consent_enabled" value="1" <?php checked( $settings['cookie_consent_enabled'] ); ?>></td></tr>
				<tr><th><label for="cookie_message">Message</label></th><td><textarea name="cookie_message" id="cookie_message" rows="2" class="large-text"><?php echo esc_textarea( $settings['cookie_message'] ); ?></textarea></td></tr>
				<tr><th><label for="cookie_policy_url">Cookie Policy URL</label></th><td><input type="url" name="cookie_policy_url" id="cookie_policy_url" class="regular-text" value="<?php echo esc_attr( $settings['cookie_policy_url'] ); ?>"></td></tr>
				<tr><th><label for="cookie_expiry">Expiry (days)</label></th><td><input type="number" name="cookie_expiry" id="cookie_expiry" class="small-text" value="<?php echo esc_attr( $settings['cookie_expiry'] ); ?>"></td></tr>
			</table>
		
			<?php submit_button( 'Save Security Settings' ); ?>
		</form>
		
		<hr>
		
		<h2>GDPR/CCPA Tools</h2>
		<div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;">
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;">
				<h3>Export User Data</h3>
				<form method="post" id="pca-export-form">
					<?php wp_nonce_field( 'pca_sec_export' ); ?><input type="hidden" name="pca_sec_export_user" value="1">
					<p><label>User ID<br><input type="number" name="export_user_id" class="regular-text" required></label></p>
					<?php submit_button( 'Export Data (JSON)', 'secondary', 'pca_sec_export_user', false ); ?>
				</form>
			</div>
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;">
				<h3>Delete User Data (Right to be Forgotten)</h3>
				<form method="post" id="pca-delete-form" onsubmit="return confirm('This will permanently anonymize user data. Continue?')">
					<?php wp_nonce_field( 'pca_sec_delete' ); ?><input type="hidden" name="pca_sec_delete_user" value="1">
					<p><label>User ID<br><input type="number" name="delete_user_id" class="regular-text" required></label></p>
					<?php submit_button( 'Delete User Data', 'secondary', 'pca_sec_delete_user', false ); ?>
				</form>
			</div>
		</div>
		
		<hr>
		
		<h2>Audit Log (Last 50)</h2>
		<?php if ( $audit_log ) : ?>
		<table class="widefat striped">
			<thead><tr><th>Time</th><th>Action</th><th>User</th><th>IP</th><th>Details</th></tr></thead>
			<tbody>
			<?php foreach ( $audit_log as $entry ) : ?>
			<tr><td><?php echo esc_html( $entry['timestamp'] ); ?></td><td><?php echo esc_html( $entry['action'] ); ?></td><td><?php echo $entry['user_id'] ? 'ID: ' . $entry['user_id'] : '—'; ?></td><td><?php echo esc_html( $entry['ip'] ); ?></td><td><?php echo esc_html( wp_json_encode( $entry['details'] ) ); ?></td></tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php else : ?>
		<p>No audit log entries yet.</p>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * REST API for security
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/security/ip-check', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array( 'allowed' => pca_sec_check_ip( $req->get_param( 'ip' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'security' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/security/audit-log', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return array_slice( array_reverse( get_option( 'pca_audit_log', array() ) ), 0, absint( $req->get_param( 'limit' ) ?? 100 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'security' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/security/consent', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); pca_sec_record_consent( absint( $data['user_id'] ?? 0 ), sanitize_key( $data['type'] ?? '' ), (bool) $data['granted'], $data['details'] ?? array() ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'security' ); },
	));
} );
