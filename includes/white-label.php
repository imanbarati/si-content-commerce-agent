<?php
/**
 * White-Label / Rebranding System
 * 
 * - Complete rebrand via settings or config file
 * - Plugin name, slug, menu, text domain
 * - Admin UI strings, emails, notifications
 * - Extension manifest generation
 * - One-click brand switch
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Default brand config
 */
function pca_brand_defaults() {
	return array(
		// Plugin identity
		'plugin_name'       => 'Content & Commerce Agent',
		'plugin_slug'       => 'content-commerce-agent',
		'menu_title'        => 'Content Agent',
		'menu_slug'         => 'content-agent',
		'text_domain'       => 'content-commerce-agent',
		
		// Visual branding
		'logo_url'          => '',
		'logo_dark_url'     => '',
		'favicon_url'       => '',
		'primary_color'     => '#0073aa',
		'secondary_color'   => '#005177',
		'accent_color'      => '#28a745',
		
		// Company info
		'company_name'      => '',
		'company_url'       => '',
		'support_email'     => '',
		'support_url'       => '',
		'documentation_url' => '',
		
		// Admin strings
		'admin_title'       => 'Content & Commerce Agent',
		'admin_lede'        => 'RSS/X import, AI enrichment, merchant research, MCP pricing & Yoast SEO. All endpoints configured by you.',
		'dashboard_title'   => 'Content Agent',
		
		// Email templates
		'email_from_name'   => 'Content Agent',
		'email_from_email'  => '',
		
		// Feature flags
		'hide_pro_branding' => true,
		'show_powered_by'   => false,
		'custom_css'        => '',
		custom_js           => '',
	);
}

/**
 * Get brand config (settings > config file > defaults)
 */
function pca_brand_config() {
	static $config = null;
	
	if ( $config !== null ) { return $config; }
	
	$defaults = pca_brand_defaults();
	
	// 1. Config file (highest priority for developers)
	$config_file = PCA_DIR . 'brand-config.php';
	if ( file_exists( $config_file ) ) {
		$file_config = include $config_file;
		if ( is_array( $file_config ) ) {
			$defaults = array_merge( $defaults, $file_config );
		}
	}
	
	// 2. Database settings (site owner control)
	$settings = get_option( 'pca_brand_settings', array() );
	$config = array_merge( $defaults, $settings );
	
	// Sanitize
	$config['plugin_slug'] = sanitize_key( $config['plugin_slug'] );
	$config['menu_slug']   = sanitize_key( $config['menu_slug'] );
	$config['text_domain'] = sanitize_key( $config['text_domain'] );
	$config['primary_color']   = sanitize_hex_color( $config['primary_color'] );
	$config['secondary_color'] = sanitize_hex_color( $config['secondary_color'] );
	$config['accent_color']    = sanitize_hex_color( $config['accent_color'] );
	
	return $config;
}

/**
 * Get single brand value
 */
function pca_brand( $key, $default = '' ) {
	$config = pca_brand_config();
	return $config[ $key ] ?? $default;
}

/**
 * Admin: Brand Settings Page
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'White-Label Branding',
		'Branding',
		'manage_options',
		'pca-branding',
		'pca_branding_page'
	);
} );

function pca_branding_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$config = pca_brand_config();
	
	if ( isset( $_POST['pca_brand_save'] ) ) {
		check_admin_referer( 'pca_brand_settings' );
		
		$new = array(
			'plugin_name'       => sanitize_text_field( $_POST['plugin_name'] ),
			'plugin_slug'       => sanitize_key( $_POST['plugin_slug'] ),
			'menu_title'        => sanitize_text_field( $_POST['menu_title'] ),
			'menu_slug'         => sanitize_key( $_POST['menu_slug'] ),
			'text_domain'       => sanitize_key( $_POST['text_domain'] ),
			'logo_url'          => esc_url_raw( $_POST['logo_url'] ),
			'logo_dark_url'     => esc_url_raw( $_POST['logo_dark_url'] ),
			'favicon_url'       => esc_url_raw( $_POST['favicon_url'] ),
			'primary_color'     => sanitize_hex_color( $_POST['primary_color'] ),
			'secondary_color'   => sanitize_hex_color( $_POST['secondary_color'] ),
			'accent_color'      => sanitize_hex_color( $_POST['accent_color'] ),
			'company_name'      => sanitize_text_field( $_POST['company_name'] ),
			'company_url'       => esc_url_raw( $_POST['company_url'] ),
			'support_email'     => sanitize_email( $_POST['support_email'] ),
			'support_url'       => esc_url_raw( $_POST['support_url'] ),
			'documentation_url' => esc_url_raw( $_POST['documentation_url'] ),
			'admin_title'       => sanitize_text_field( $_POST['admin_title'] ),
			'admin_lede'        => sanitize_textarea_field( $_POST['admin_lede'] ),
			'dashboard_title'   => sanitize_text_field( $_POST['dashboard_title'] ),
			'email_from_name'   => sanitize_text_field( $_POST['email_from_name'] ),
			'email_from_email'  => sanitize_email( $_POST['email_from_email'] ),
			'hide_pro_branding' => ! empty( $_POST['hide_pro_branding'] ),
			'show_powered_by'   => ! empty( $_POST['show_powered_by'] ),
			'custom_css'        => sanitize_textarea_field( $_POST['custom_css'] ),
			'custom_js'         => sanitize_textarea_field( $_POST['custom_js'] ),
		);
		
		update_option( 'pca_brand_settings', $new );
		echo '<div class="notice notice-success"><p>Brand settings saved. <strong>Note:</strong> Menu slug/text domain changes require plugin reactivation.</p></div>';
		$config = pca_brand_config();
	}
	?>
	<div class="wrap pca-branding-wrap">
		<h1>White-Label Branding</h1>
		<p class="description">Completely rebrand the plugin. Changes apply instantly (except slug/text domain).</p>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_brand_settings' ); ?>
			<input type="hidden" name="pca_brand_save" value="1">
		
			<h2>Plugin Identity</h2>
			<table class="form-table">
				<tr><th><label for="plugin_name">Plugin Name</label></th><td><input type="text" name="plugin_name" id="plugin_name" class="regular-text" value="<?php echo esc_attr( $config['plugin_name'] ); ?>" required></td></tr>
				<tr><th><label for="plugin_slug">Plugin Slug (folder name)</label></th><td><input type="text" name="plugin_slug" id="plugin_slug" class="regular-text" value="<?php echo esc_attr( $config['plugin_slug'] ); ?>" required><p class="description">Folder name in wp-content/plugins/. Changing requires reinstall.</p></td></tr>
				<tr><th><label for="text_domain">Text Domain</label></th><td><input type="text" name="text_domain" id="text_domain" class="regular-text" value="<?php echo esc_attr( $config['text_domain'] ); ?>" required><p class="description">For translations. Changing requires plugin reactivation.</p></td></tr>
				<tr><th><label for="menu_title">Admin Menu Title</label></th><td><input type="text" name="menu_title" id="menu_title" class="regular-text" value="<?php echo esc_attr( $config['menu_title'] ); ?>"></td></tr>
				<tr><th><label for="menu_slug">Menu Slug</label></th><td><input type="text" name="menu_slug" id="menu_slug" class="regular-text" value="<?php echo esc_attr( $config['menu_slug'] ); ?>"><p class="description">URL slug for admin page. Changing requires plugin reactivation.</p></td></tr>
			</table>
		
			<h2>Visual Branding</h2>
			<table class="form-table">
				<tr><th><label for="logo_url">Logo (Light)</label></th><td><input type="url" name="logo_url" id="logo_url" class="regular-text" value="<?php echo esc_attr( $config['logo_url'] ); ?>"><p class="description">Shown in admin header. SVG/PNG, max 32px height.</p></td></tr>
				<tr><th><label for="logo_dark_url">Logo (Dark Mode)</label></th><td><input type="url" name="logo_dark_url" id="logo_dark_url" class="regular-text" value="<?php echo esc_attr( $config['logo_dark_url'] ); ?>"></td></tr>
				<tr><th><label for="favicon_url">Favicon</label></th><td><input type="url" name="favicon_url" id="favicon_url" class="regular-text" value="<?php echo esc_attr( $config['favicon_url'] ); ?>"><p class="description">16x16, 32x32, or SVG.</p></td></tr>
				<tr><th><label for="primary_color">Primary Color</label></th><td><input type="color" name="primary_color" id="primary_color" value="<?php echo esc_attr( $config['primary_color'] ); ?>" style="width:80px;height:40px;"></td></tr>
				<tr><th><label for="secondary_color">Secondary Color</label></th><td><input type="color" name="secondary_color" id="secondary_color" value="<?php echo esc_attr( $config['secondary_color'] ); ?>" style="width:80px;height:40px;"></td></tr>
				<tr><th><label for="accent_color">Accent Color</label></th><td><input type="color" name="accent_color" id="accent_color" value="<?php echo esc_attr( $config['accent_color'] ); ?>" style="width:80px;height:40px;"></td></tr>
			</table>
		
			<h2>Company Info</h2>
			<table class="form-table">
				<tr><th><label for="company_name">Company Name</label></th><td><input type="text" name="company_name" id="company_name" class="regular-text" value="<?php echo esc_attr( $config['company_name'] ); ?>"></td></tr>
				<tr><th><label for="company_url">Company Website</label></th><td><input type="url" name="company_url" id="company_url" class="regular-text" value="<?php echo esc_attr( $config['company_url'] ); ?>"></td></tr>
				<tr><th><label for="support_email">Support Email</label></th><td><input type="email" name="support_email" id="support_email" class="regular-text" value="<?php echo esc_attr( $config['support_email'] ); ?>"></td></tr>
				<tr><th><label for="support_url">Support URL</label></th><td><input type="url" name="support_url" id="support_url" class="regular-text" value="<?php echo esc_attr( $config['support_url'] ); ?>"></td></tr>
				<tr><th><label for="documentation_url">Documentation URL</label></th><td><input type="url" name="documentation_url" id="documentation_url" class="regular-text" value="<?php echo esc_attr( $config['documentation_url'] ); ?>"></td></tr>
			</table>
		
			<h2>Admin Strings</h2>
			<table class="form-table">
				<tr><th><label for="admin_title">Admin Page Title</label></th><td><input type="text" name="admin_title" id="admin_title" class="regular-text" value="<?php echo esc_attr( $config['admin_title'] ); ?>"></td></tr>
				<tr><th><label for="admin_lede">Admin Page Subtitle</label></th><td><textarea name="admin_lede" id="admin_lede" rows="3" class="large-text"><?php echo esc_textarea( $config['admin_lede'] ); ?></textarea></td></tr>
				<tr><th><label for="dashboard_title">Dashboard Widget Title</label></th><td><input type="text" name="dashboard_title" id="dashboard_title" class="regular-text" value="<?php echo esc_attr( $config['dashboard_title'] ); ?>"></td></tr>
			</table>
		
			<h2>Email Branding</h2>
			<table class="form-table">
				<tr><th><label for="email_from_name">From Name</label></th><td><input type="text" name="email_from_name" id="email_from_name" class="regular-text" value="<?php echo esc_attr( $config['email_from_name'] ); ?>"></td></tr>
				<tr><th><label for="email_from_email">From Email</label></th><td><input type="email" name="email_from_email" id="email_from_email" class="regular-text" value="<?php echo esc_attr( $config['email_from_email'] ); ?>"></td></tr>
			</table>
		
			<h2>Options</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="hide_pro_branding">Hide "Pro" / Developer branding</label></th><td><input type="checkbox" name="hide_pro_branding" id="hide_pro_branding" value="1" <?php checked( $config['hide_pro_branding'] ); ?>></td></tr>
				<tr><th scope="row"><label for="show_powered_by">Show "Powered by" in footer</label></th><td><input type="checkbox" name="show_powered_by" id="show_powered_by" value="1" <?php checked( $config['show_powered_by'] ); ?>></td></tr>
			</table>
		
			<h2>Custom Code</h2>
			<table class="form-table">
				<tr><th><label for="custom_css">Custom CSS</label></th><td><textarea name="custom_css" id="custom_css" rows="8" class="large-text code" placeholder=".pca-wrap { --primary: #your-color; }"><?php echo esc_textarea( $config['custom_css'] ); ?></textarea></td></tr>
				<tr><th><label for="custom_js">Custom JavaScript</label></th><td><textarea name="custom_js" id="custom_js" rows="8" class="large-text code" placeholder="console.log('Custom JS loaded');"><?php echo esc_textarea( $config['custom_js'] ); ?></textarea></td></tr>
			</table>
		
			<?php submit_button( 'Save Branding' ); ?>
		</form>
		
		<hr style="margin: 32px 0;">
		
		<h2>Config File (for Developers)</h2>
		<p>Create <code>brand-config.php</code> in plugin root for version-controlled branding:</p>
		<pre style="background:#f6f7f7;padding:16px;border-radius:4px;overflow:auto;"><code><?php
return array(
    'plugin_name'       => 'My Brand Agent',
    'plugin_slug'       => 'my-brand-agent',
    'menu_title'        => 'My Brand Agent',
    'menu_slug'         => 'my-brand-agent',
    'text_domain'       => 'my-brand-agent',
    'primary_color'     => '#1a73e8',
    'secondary_color'   => '#1557b0',
    'accent_color'      => '#34a853',
    'company_name'      => 'My Company',
    'company_url'       => 'https://mycompany.com',
    'support_email'     => 'support@mycompany.com',
    'logo_url'          => 'https://mycompany.com/logo.svg',
    'hide_pro_branding' => true,
);
?></code></pre>
		
		<hr style="margin: 32px 0;">
		
		<h2>Extension Manifest Generator</h2>
		<p>Generate a rebranded <code>manifest.json</code> for the Chrome extension:</p>
		<form method="post" action="" id="pca-ext-manifest-form">
			<?php wp_nonce_field( 'pca_ext_manifest' ); ?>
			<input type="hidden" name="pca_ext_manifest" value="1">
			<table class="form-table">
				<tr><th><label for="ext_name">Extension Name</label></th><td><input type="text" name="ext_name" id="ext_name" class="regular-text" value="<?php echo esc_attr( $config['plugin_name'] ); ?>" maxlength="75"></td></tr>
				<tr><th><label for="ext_short_name">Short Name (12 chars max)</label></th><td><input type="text" name="ext_short_name" id="ext_short_name" class="regular-text" value="<?php echo esc_attr( substr( $config['plugin_name'], 0, 12 ) ); ?>" maxlength="12"></td></tr>
				<tr><th><label for="ext_description">Description</label></th><td><textarea name="ext_description" id="ext_description" rows="3" class="large-text"><?php echo esc_textarea( 'Content, pricing & commerce agent for ' . $config['company_name'] ); ?></textarea></td></tr>
			</table>
			<button type="submit" class="button button-primary">Generate manifest.json</button>
		</form>
		
		<?php
		if ( isset( $_POST['pca_ext_manifest'] ) ) {
			check_admin_referer( 'pca_ext_manifest' );
			$manifest = array(
				'manifest_version' => 3,
				'name'             => sanitize_text_field( $_POST['ext_name'] ),
				'short_name'       => sanitize_text_field( $_POST['ext_short_name'] ),
				'version'          => PCA_VERSION,
				'description'      => sanitize_textarea_field( $_POST['ext_description'] ),
				'icons'            => array(
					'16'  => 'icons/icon16.png',
					'32'  => 'icons/icon32.png',
					'48'  => 'icons/icon48.png',
					'128' => 'icons/icon128.png',
				),
				'background'       => array( 'service_worker' => 'background.js', 'type' => 'module' ),
				'action'           => array( 'default_popup' => 'popup.html', 'default_title' => sanitize_text_field( $_POST['ext_name'] ) ),
				'options_page'     => 'options.html',
				'permissions'      => array( 'storage', 'alarms', 'activeTab', 'scripting' ),
				'optional_host_permissions' => array( '<all_urls>' ),
				'content_security_policy' => array( 'extension_pages' => "script-src 'self'; object-src 'self'" ),
			);
			
			header( 'Content-Type: application/json' );
			header( 'Content-Disposition: attachment; filename="manifest.json"' );
			echo wp_json_encode( $manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			exit;
		}
		?>
	</div>
	<?php
}

/**
 * Apply branding to admin
 */
add_action( 'admin_head', function () {
	$config = pca_brand_config();
	if ( empty( $config['custom_css'] ) && empty( $config['custom_js'] ) ) { return; }
	?>
	<style id="pca-brand-custom-css"><?php echo $config['custom_css']; ?></style>
	<script id="pca-brand-custom-js"><?php echo $config['custom_js']; ?></script>
	<?php
} );

add_action( 'login_head', function () {
	$config = pca_brand_config();
	if ( ! empty( $config['logo_url'] ) ) {
		?>
		<style>#login h1 a { background-image: url(<?php echo esc_url( $config['logo_url'] ); ?>); background-size: contain; width: 320px; height: auto; }</style>
		<?php
	}
} );

/**
 * Override admin menu
 */
add_action( 'admin_menu', function () {
	$config = pca_brand_config();
	
	// Remove old menu
	remove_menu_page( 'tools.php' ); // We'll re-add our branded page
	
	// The main plugin page is added in bootstrap.php - we modify it there via filter
}, 99 );

/**
 * Filter the main plugin page title
 */
add_filter( 'pca_admin_page_title', function() {
	return pca_brand( 'admin_title', 'Content & Commerce Agent' );
} );

add_filter( 'pca_admin_page_lede', function() {
	return pca_brand( 'admin_lede', 'RSS/X import, AI enrichment, merchant research, MCP pricing & Yoast SEO.' );
} );

add_filter( 'pca_dashboard_widget_title', function() {
	return pca_brand( 'dashboard_title', 'Content Agent' );
} );

/**
 * Email from address
 */
add_filter( 'wp_mail_from_name', function( $name ) {
	return pca_brand( 'email_from_name', $name );
} );

add_filter( 'wp_mail_from', function( $email ) {
	$custom = pca_brand( 'email_from_email', '' );
	return $custom ?: $email;
} );

/**
 * Generate extension manifest via REST API
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/brand/manifest', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			$config = pca_brand_config();
			
			$manifest = array(
				'manifest_version' => 3,
				'name'             => sanitize_text_field( $data['name'] ?? $config['plugin_name'] ),
				'short_name'       => sanitize_text_field( $data['short_name'] ?? substr( $config['plugin_name'], 0, 12 ) ),
				'version'          => PCA_VERSION,
				'description'      => sanitize_textarea_field( $data['description'] ?? 'Content, pricing & commerce agent' ),
				'icons'            => array( '16' => 'icons/icon16.png', '32' => 'icons/icon32.png', '48' => 'icons/icon48.png', '128' => 'icons/icon128.png' ),
				'background'       => array( 'service_worker' => 'background.js', 'type' => 'module' ),
				'action'           => array( 'default_popup' => 'popup.html', 'default_title' => sanitize_text_field( $data['name'] ?? $config['plugin_name'] ) ),
				'options_page'     => 'options.html',
				'permissions'      => array( 'storage', 'alarms', 'activeTab', 'scripting' ),
				'optional_host_permissions' => array( '<all_urls>' ),
				'content_security_policy' => array( 'extension_pages' => "script-src 'self'; object-src 'self'" ),
			);
			return $manifest;
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'brand' ); },
	));
} );
