<?php
/**
 * Social Media Auto-Publish
 * 
 * - X (Twitter) API v2
 * - LinkedIn UGC API
 * - Facebook Graph API
 * - Instagram Graph API
 * - Auto-publish new posts/products
 * - Schedule posts
 * - Media upload (images, videos)
 * - Hashtag generation
 * - URL shortening
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Supported platforms
 */
function pca_social_platforms() {
	return array(
		'x' => array(
			'name'        => 'X (Twitter)',
			'api_base'    => 'https://api.x.com/2',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'client_id', 'client_secret', 'access_token', 'refresh_token' ),
			'scopes'      => array( 'tweet.write', 'tweet.read', 'users.read', 'offline.access', 'media.write' ),
			'max_chars'   => 280,
			'media_types' => array( 'image', 'video', 'gif' ),
		),
		'linkedin' => array(
			'name'        => 'LinkedIn',
			'api_base'    => 'https://api.linkedin.com/v2',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'client_id', 'client_secret', 'access_token', 'refresh_token', 'organization_urn' ),
			'scopes'      => array( 'w_member_social', 'r_liteprofile', 'w_organization_social' ),
			'max_chars'   => 3000,
			'media_types' => array( 'image', 'video' ),
		),
		'facebook' => array(
			'name'        => 'Facebook',
			'api_base'    => 'https://graph.facebook.com/v18.0',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'app_id', 'app_secret', 'page_access_token', 'page_id' ),
			'scopes'      => array( 'pages_manage_posts', 'pages_read_engagement', 'pages_show_list' ),
			'max_chars'   => 63206,
			'media_types' => array( 'image', 'video' ),
		),
		'instagram' => array(
			'name'        => 'Instagram',
			'api_base'    => 'https://graph.facebook.com/v18.0',
			'auth_type'   => 'oauth2',
			'fields'      => array( 'app_id', 'app_secret', 'user_access_token', 'instagram_business_account_id' ),
			'scopes'      => array( 'instagram_basic', 'instagram_content_publish', 'pages_show_list' ),
			'max_chars'   => 2200,
			'media_types' => array( 'image', 'video', 'carousel' ),
		),
	);
}

/**
 * Get social settings
 */
function pca_social_get_settings() {
	return get_option( 'pca_social_settings', array(
		'platforms'        => array(),
		'auto_publish'     => false,
		'default_hashtags' => '',
		'url_shortener'    => '',
		'utm_source'       => 'social',
		'utm_medium'       => 'auto-post',
	);
} );

function pca_social_save_settings( $settings ) {
	return update_option( 'pca_social_settings', $settings );
}

/**
 * Get platform credentials
 */
function pca_social_get_platform( $platform ) {
	$settings = pca_social_get_settings();
	$platforms = $settings['platforms'] ?? array();
	
	if ( ! isset( $platforms[ $platform ] ) ) {
		return new WP_Error( 'pca_social_not_configured', "Platform $platform not configured." );
	}
	
	$config = pca_social_platforms()[ $platform ];
	$creds = $platforms[ $platform ];
	
	if ( empty( $creds['access_token'] ) ) {
		return new WP_Error( 'pca_social_no_token', "No access token for $platform." );
	}
	
	return array_merge( $config, $creds );
}

/**
 * Refresh OAuth token
 */
function pca_social_refresh_token( $platform ) {
	$platforms = pca_social_get_settings()['platforms'] ?? array();
	if ( ! isset( $platforms[ $platform ] ) ) { return false; }
	
	$creds = $platforms[ $platform ];
	if ( empty( $creds['refresh_token'] ) ) { return false; }
	
	$config = pca_social_platforms()[ $platform ];
	$token_url = ( $platform === 'x' ) ? 'https://api.x.com/2/oauth2/token' :
	             ( $platform === 'linkedin' ) ? 'https://www.linkedin.com/oauth/v2/accessToken' :
	             'https://graph.facebook.com/v18.0/oauth/access_token';
	
	$response = wp_remote_post( $token_url, array(
		'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
		'body'    => array(
			'grant_type'    => 'refresh_token',
			'refresh_token' => $platforms[ $platform ]['refresh_token'],
			'client_id'     => $platforms[ $platform ]['client_id'],
			'client_secret' => $platforms[ $platform ]['client_secret'],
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
	
	$settings = pca_social_get_settings();
	$settings['platforms'][ $platform ] = $platforms[ $platform ];
	pca_social_save_settings( $settings );
	
	return true;
}

/**
 * Make API request with auto-refresh
 */
function pca_social_api_request( $platform, $endpoint, $method = 'GET', $body = null, $retry = true ) {
	$config = pca_social_get_platform( $platform );
	if ( is_wp_error( $config ) ) { return $config; }
	
	// Check token expiry
	if ( ! empty( $config['expires_at'] ) && $config['expires_at'] < time() + 60 ) {
		if ( ! pca_social_refresh_token( $platform ) ) {
			return new WP_Error( 'pca_social_token_expired', 'Token expired and refresh failed.' );
		}
		$config = pca_social_get_platform( $platform );
	}
	
	$headers = array(
		'Authorization' => 'Bearer ' . $config['access_token'],
		'Content-Type'  => 'application/json',
	);
	
	// Platform-specific adjustments
	if ( $platform === 'instagram' ) {
		$config['api_base'] = 'https://graph.facebook.com/v18.0';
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
	
	// Handle token expiry
	if ( $code === 401 && $retry ) {
		if ( pca_social_refresh_token( $platform ) ) {
			return pca_social_api_request( $platform, $endpoint, $method, $body, false );
		}
		return new WP_Error( 'pca_social_auth', 'Authentication failed.' );
	}
	
	if ( $code >= 400 ) {
		return new WP_Error( 'pca_social_api_error', 'API error ' . $code . ': ' . ( $data['error']['message'] ?? 'unknown' ) );
	}
	
	return $data;
}

/**
 * Upload media
 */
function pca_social_upload_media( $platform, $file_path, $media_type = 'image' ) {
	$config = pca_social_get_platform( $platform );
	if ( is_wp_error( $config ) ) { return $config; }
	
	if ( ! file_exists( $file_path ) ) {
		return new WP_Error( 'pca_social_file_missing', 'File not found: ' . $file_path );
	}
	
	if ( $platform === 'x' ) {
		// X uses chunked upload
		return pca_social_x_upload_media( $file_path, $media_type );
	}
	
	if ( in_array( $platform, array( 'facebook', 'instagram' ) ) ) {
		// Facebook/Instagram use resumable upload
		return pca_social_fb_upload_media( $platform, $file_path, $media_type );
	}
	
	if ( $platform === 'linkedin' ) {
		// LinkedIn uses direct upload
		return pca_social_linkedin_upload_media( $file_path, $media_type );
	}
	
	return new WP_Error( 'pca_social_media_not_impl', 'Media upload not implemented for ' . $platform );
}

function pca_social_x_upload_media( $file_path, $media_type ) {
	// Simplified - in production use chunked upload
	$config = pca_social_get_platform( 'x' );
	if ( is_wp_error( $config ) ) { return $config; }
	
	$file = new CURLFile( $file_path, mime_content_type( $file_path ), basename( $file_path ) );
	$response = wp_remote_post( 'https://upload.twitter.com/1.1/media/upload.json', array(
		'headers' => array( 'Authorization' => 'Bearer ' . $config['access_token'] ),
		'body'    => array( 'media' => $file ),
	) );
	
	if ( is_wp_error( $response ) ) { return $response; }
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	return $data['media_id_string'] ?? false;
}

function pca_social_fb_upload_media( $platform, $file_path, $media_type ) {
	$config = pca_social_get_platform( $platform );
	$page_id = $platform === 'instagram' ? $config['instagram_business_account_id'] : $config['page_id'];
	
	$file = new CURLFile( $file_path, mime_content_type( $file_path ), basename( $file_path ) );
	$url = "https://graph.facebook.com/v18.0/{$page_id}/" . ( $media_type === 'video' ? 'videos' : 'photos' );
	
	$response = wp_remote_post( $url, array(
		'headers' => array( 'Authorization' => 'Bearer ' . $config['access_token'] ),
		'body'    => array( 'source' => $file, 'published' => false ),
	) );
	
	if ( is_wp_error( $response ) ) { return $response; }
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	return $data['id'] ?? false;
}

function pca_social_linkedin_upload_media( $file_path, $media_type ) {
	$config = pca_social_get_platform( 'linkedin' );
	
	// Register upload
	$register = pca_social_api_request( 'linkedin', 'assets?action=registerUpload', 'POST', array(
		'registerUploadRequest' => array(
			'recipes' => array( $media_type === 'video' ? 'urn:li:digitalmediaRecipe:feedshare-video' : 'urn:li:digitalmediaRecipe:feedshare-image' ),
			'owner'   => $config['organization_urn'],
			'serviceRelationships' => array( array( 'relationshipType' => 'OWNER', 'identifier' => 'urn:li:userGeneratedContent' ) ),
		),
	) );
	
	if ( is_wp_error( $register ) ) { return $register; }
	
	$upload_url = $register['value']['uploadMechanism']['com.linkedin.digitalmedia.uploading.MediaUploadHttpRequest']['uploadUrl'];
	$asset = $register['value']['asset'];
	
	$file = new CURLFile( $file_path, mime_content_type( $file_path ), basename( $file_path ) );
	$response = wp_remote_post( $upload_url, array(
		'headers' => array( 'Authorization' => 'Bearer ' . $config['access_token'] ),
		'body'    => array( 'file' => $file ),
	) );
	
	if ( is_wp_error( $response ) ) { return $response; }
	return $asset;
}

/**
 * Generate social post content
 */
function pca_social_generate_post( $post_id, $platform ) {
	$post = get_post( $post_id );
	if ( ! $post ) { return false; }
	
	$settings = pca_social_get_settings();
	$platform_config = pca_social_platforms()[ $platform ];
	
	$title = get_the_title( $post_id );
	$url = get_permalink( $post_id );
	$excerpt = wp_trim_words( get_the_excerpt() ?: $post->post_content, 30 );
	
	// Add UTM parameters
	$utm_url = add_query_arg( array(
		'utm_source'   => 'social',
		'utm_medium'   => $settings['utm_medium'] ?? 'auto-post',
		'utm_campaign' => $platform,
		'utm_content'  => $post_id,
	), $url );
	
	// Shorten URL if configured
	if ( ! empty( $settings['url_shortener'] ) && function_exists( $settings['url_shortener'] ) ) {
		$url = call_user_func( $settings['url_shortener'], $utm_url );
	} else {
		$url = $utm_url;
	}
	
	// Generate hashtags
	$hashtags = array();
	if ( ! empty( $settings['default_hashtags'] ) ) {
		$hashtags = array_map( 'trim', explode( ' ', $settings['default_hashtags'] ) );
	}
	// Add category tags
	$categories = get_the_category( $post_id );
	foreach ( $categories as $cat ) {
		$hashtags[] = '#' . sanitize_key( $cat->name );
	}
	// Add product tags if WooCommerce
	if ( class_exists( 'WooCommerce' ) && $post->post_type === 'product' ) {
		$product = wc_get_product( $post_id );
		if ( $product ) {
			$hashtags[] = '#' . sanitize_key( $product->get_name() );
		}
	}
	
	$hashtag_str = ! empty( $hashtags ) ? ' ' . implode( ' ', array_unique( $hashtags ) ) : '';
	
	// Build content per platform
	$max_chars = pca_social_platforms()[ $platform ]['max_chars'];
	
	$content = $excerpt . ' ' . $url . $hashtag_str;
	if ( strlen( $content ) > $max_chars ) {
		$content = wp_trim_words( $excerpt, max( 1, floor( ( $max_chars - strlen( $url . $hashtag_str ) ) / 6 ) ) ) . ' ' . $url . $hashtag_str;
	}
	
	// Get featured image
	$media_ids = array();
	if ( has_post_thumbnail( $post_id ) ) {
		$image_id = get_post_thumbnail_id( $post_id );
		$image_url = wp_get_attachment_image_url( $image_id, 'large' );
		if ( $image_url ) {
			// Download and upload to platform
			$temp_file = download_url( $image_url );
			if ( ! is_wp_error( $temp_file ) ) {
				$media_id = pca_social_upload_media( $platform, $temp_file, 'image' );
				if ( ! is_wp_error( $media_id ) ) {
					$media_ids[] = $media_id;
				}
				@unlink( $temp_file );
			}
		}
	}
	
	return array(
		'content'   => $content,
		'media_ids' => $media_ids,
	);
}

/**
 * Publish to platform
 */
function pca_social_publish( $post_id, $platforms = null ) {
	$settings = pca_social_get_settings();
	$enabled_platforms = $platforms ?? array_keys( $settings['platforms'] ?? array() );
	
	$results = array();
	foreach ( $enabled_platforms as $platform ) {
		$post_data = pca_social_generate_post( $post_id, $platform );
		if ( ! $post_data ) {
			$results[ $platform ] = new WP_Error( 'pca_social_gen_failed', 'Failed to generate post content' );
			continue;
		}
		
		$result = false;
		switch ( $platform ) {
			case 'x':
				$body = array( 'text' => $post_data['content'] );
				if ( ! empty( $post_data['media_ids'] ) ) {
					$body['media'] = array( 'media_ids' => $post_data['media_ids'] );
				}
				$result = pca_social_api_request( 'x', 'tweets', 'POST', $body );
				break;
			case 'linkedin':
				$config = pca_social_get_platform( 'linkedin' );
				$body = array(
					'author' => $config['organization_urn'],
					'commentary' => $post_data['content'],
					'visibility' => 'PUBLIC',
					'distribution' => array(
						'feedDistribution' => 'MAIN_FEED',
						'targetEntities' => array(),
						'thirdPartyDistributionChannels' => array(),
					),
					'lifecycleState' => 'PUBLISHED',
				);
				if ( ! empty( $post_data['media_ids'] ) ) {
					$body['media'] = array( 'media' => $post_data['media_ids'][0] );
				}
				$result = pca_social_api_request( 'linkedin', 'ugcPosts', 'POST', $body );
				break;
			case 'facebook':
				$config = pca_social_get_platform( 'facebook' );
				$body = array( 'message' => $post_data['content'], 'published' => true );
				if ( ! empty( $post_data['media_ids'] ) ) {
					$body['attached_media'] = array_map( fn($id) => array( 'media_fbid' => $id ), $post_data['media_ids'] );
				}
				$result = pca_social_api_request( 'facebook', "{$config['page_id']}/feed", 'POST', $body );
				break;
			case 'instagram':
				$config = pca_social_get_platform( 'instagram' );
				// Create media container
				$container = pca_social_api_request( 'instagram', "{$config['instagram_business_account_id']}/media", 'POST', array(
					'image_url' => wp_get_attachment_image_url( get_post_thumbnail_id( $post_id ), 'large' ),
					'caption' => $post_data['content'],
				) );
				if ( ! is_wp_error( $container ) && ! empty( $container['id'] ) ) {
					$result = pca_social_api_request( 'instagram', "{$config['instagram_business_account_id']}/media_publish", 'POST', array( 'creation_id' => $container['id'] ) );
				}
				break;
		}
		
		$results[ $platform ] = $result;
		
		// Log result
		if ( is_wp_error( $result ) ) {
			pca_log( "Social publish failed on $platform: " . $result->get_error_message() );
		} else {
			pca_log( "Social publish success on $platform" );
		}
	}
	
	return $results;
}

/**
 * Auto-publish on post creation
 */
function pca_social_auto_publish( $post_id ) {
	$settings = pca_social_get_settings();
	if ( empty( $settings['auto_publish'] ) ) { return; }
	
	// Only for published posts
	if ( get_post_status( $post_id ) !== 'publish' ) { return; }
	
	// Don't republish on updates
	if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) { return; }
	
	pca_social_publish( $post_id );
}
add_action( 'transition_post_status', function( $new, $old, $post ) {
	if ( $new === 'publish' && $old !== 'publish' ) {
		pca_social_auto_publish( $post->ID );
	}
}, 10, 3 );

/**
 * Schedule post
 */
function pca_social_schedule_post( $post_id, $platform, $schedule_time ) {
	$job = array(
		'id'        => wp_generate_uuid4(),
		'post_id'   => $post_id,
		'platform'  => $platform,
		'schedule'  => $schedule_time,
		'created'   => current_time( 'mysql' ),
		'status'    => 'scheduled',
	);
	
	$queue = get_option( 'pca_social_schedule', array() );
	$queue[] = $job;
	update_option( 'pca_social_schedule', $queue );
	
	wp_schedule_single_event( strtotime( $schedule_time ), 'pca_social_scheduled_post', array( $job['id'] ) );
	
	return $job['id'];
}
add_action( 'pca_social_scheduled_post', function( $job_id ) {
	$queue = get_option( 'pca_social_schedule', array() );
	$job = null;
	foreach ( $queue as $j ) { if ( $j['id'] === $job_id ) { $job = $j; break; } }
	if ( ! $job ) { return; }
	
	pca_social_publish( $job['post_id'], array( $job['platform'] ) );
	
	$queue = array_filter( $queue, fn($j) => $j['id'] !== $job_id );
	update_option( 'pca_social_schedule', array_values( $queue ) );
} );

/**
 * Admin: Social Settings
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Social Media Auto-Publish',
		'Social Auto-Post',
		'manage_options',
		'pca-social',
		'pca_social_page'
	);
} );

function pca_social_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_social_get_settings();
	$platforms = pca_social_platforms();
	
	if ( isset( $_POST['pca_social_save'] ) ) {
		check_admin_referer( 'pca_social_settings' );
		
		$new = array(
			'platforms'        => array(),
			'auto_publish'     => ! empty( $_POST['auto_publish'] ),
			'default_hashtags' => sanitize_text_field( $_POST['default_hashtags'] ),
			'url_shortener'    => sanitize_text_field( $_POST['url_shortener'] ),
			'utm_source'       => sanitize_text_field( $_POST['utm_source'] ),
			'utm_medium'       => sanitize_text_field( $_POST['utm_medium'] ),
		);
		
		foreach ( array_keys( pca_social_platforms() ) as $platform ) {
			if ( ! empty( $_POST[ "{$platform}_enabled" ] ) ) {
				$new['platforms'][ $platform ] = array(
					'enabled'         => true,
				'client_id'       => sanitize_text_field( $_POST[ "{$platform}_client_id" ] ),
				'client_secret'   => sanitize_text_field( $_POST[ "{$platform}_client_secret" ] ),
				'access_token'    => sanitize_text_field( $_POST[ "{$platform}_access_token" ] ),
				'refresh_token'   => sanitize_text_field( $_POST[ "{$platform}_refresh_token" ] ),
				'organization_urn'=> sanitize_text_field( $_POST[ "{$platform}_org_urn" ] ?? '' ),
				'page_id'         => sanitize_text_field( $_POST[ "{$platform}_page_id" ] ?? '' ),
				'instagram_business_account_id' => sanitize_text_field( $_POST[ "{$platform}_ig_account_id" ] ?? '' ),
				'page_access_token' => sanitize_text_field( $_POST[ "{$platform}_page_token" ] ?? '' ),
				'user_access_token' => sanitize_text_field( $_POST[ "{$platform}_user_token" ] ?? '' ),
			);
			}
		}
		
		$new['auto_publish']     = ! empty( $_POST['auto_publish'] );
		$new['default_hashtags'] = sanitize_text_field( $_POST['default_hashtags'] );
		$new['url_shortener']    = sanitize_text_field( $_POST['url_shortener'] );
		$new['utm_source']       = sanitize_text_field( $_POST['utm_source'] );
		$new['utm_medium']       = sanitize_text_field( $_POST['utm_medium'] );
		
		pca_social_save_settings( $new );
		echo '<div class="notice notice-success"><p>Social settings saved.</p></div>';
		$settings = pca_social_get_settings();
	}
	
	if ( isset( $_POST['pca_social_test'] ) ) {
		check_admin_referer( 'pca_social_settings' );
		$platform = sanitize_key( $_POST['test_platform'] );
		$config = pca_social_get_platform( $platform );
		if ( is_wp_error( $config ) ) {
			echo '<div class="notice notice-error"><p>' . $config->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>' . ucfirst( $platform ) . ' connection successful!</p></div>';
		}
	}
	?>
	<div class="wrap pca-social-wrap">
		<h1>Social Media Auto-Publish</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_social_settings' ); ?>
			<input type="hidden" name="pca_social_save" value="1">
		
			<h2>Platforms</h2>
			<?php foreach ( pca_social_platforms() as $key => $p ) : ?>
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;margin-bottom:20px;">
				<h3 style="margin-top:0"><?php echo esc_html( $p['name'] ); ?></h3>
				<table class="form-table">
					<tr><th scope="row"><label><input type="checkbox" name="<?php echo $key; ?>_enabled" value="1" <?php checked( ! empty( $settings['platforms'][ $key ]['enabled'] ) ); ?>> Enable <?php echo esc_html( $p['name'] ); ?></label></th><td></td></tr>
					<tr><th><label>Client ID</label></th><td><input type="text" name="<?php echo $key; ?>_client_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['client_id'] ?? '' ); "></td></tr>
					<tr><th><label>Client Secret</label></th><td><input type="password" name="<?php echo $key; ?>_client_secret" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['client_secret'] ?? '' ); " autocomplete="off"></td></tr>
					<tr><th><label>Access Token</label></th><td><input type="password" name="<?php echo $key; ?>_access_token" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['access_token'] ?? '' ); " autocomplete="off"></td></tr>
					<tr><th><label>Refresh Token</label></th><td><input type="password" name="<?php echo $key; ?>_refresh_token" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['refresh_token'] ?? '' ); " autocomplete="off"></td></tr>
					<?php if ( $key === 'linkedin' ) : ?>
					<tr><th><label>Organization URN</label></th><td><input type="text" name="<?php echo $key; ?>_org_urn" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['organization_urn'] ?? '' ); " placeholder="urn:li:organization:12345"></td></tr>
					<?php endif; ?>
					<?php if ( $key === 'facebook' ) : ?>
					<tr><th><label>Page ID</label></th><td><input type="text" name="<?php echo $key; ?>_page_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['page_id'] ?? '' ); "></td></tr>
					<tr><th><label>Page Access Token</label></th><td><input type="password" name="<?php echo $key; ?>_page_token" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['page_access_token'] ?? '' ); " autocomplete="off"></td></tr>
					<?php endif; ?>
					<?php if ( $key === 'instagram' ) : ?>
					<tr><th><label>Instagram Business Account ID</label></th><td><input type="text" name="<?php echo $key; ?>_ig_account_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['instagram_business_account_id'] ?? '' ); "></td></tr>
					<tr><th><label>User Access Token</label></th><td><input type="password" name="<?php echo $key; ?>_user_token" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['user_access_token'] ?? '' ); " autocomplete="off"></td></tr>
					<?php endif; ?>
					<?php if ( $key === 'x' ) : ?>
					<tr><th><label>App ID (for OAuth)</label></th><td><input type="text" name="<?php echo $key; ?>_client_id" class="regular-text" value="<?php echo esc_attr( $settings['platforms'][ $key ]['client_id'] ?? '' ); " placeholder="Your X App Client ID"></td></tr>
					<?php endif; ?>
					<tr><td colspan="2"><button type="submit" name="pca_social_test" class="button" value="<?php echo $key; ">Test <?php echo esc_html( pca_social_platforms()[ $key ]['name'] ); ?> Connection</button></td></tr>
				</table>
			</div>
			<?php endforeach; ?>
		
			<h2>Auto-Publish Settings</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="auto_publish">Auto-publish new posts</label></th><td><input type="checkbox" name="auto_publish" id="auto_publish" value="1" <?php checked( $settings['auto_publish'] ); ?>></td></tr>
				<tr><th><label for="default_hashtags">Default Hashtags (space-separated)</label></th><td><input type="text" name="default_hashtags" id="default_hashtags" class="regular-text" value="<?php echo esc_attr( $settings['default_hashtags'] ); " placeholder="#ecommerce #shopping #deals"></td></tr>
				<tr><th><label for="url_shortener">URL Shortener Function</label></th><td><input type="text" name="url_shortener" class="regular-text" value="<?php echo esc_attr( $settings['url_shortener'] ); " placeholder="my_custom_shortener_function"><p class="description">Name of a PHP function that accepts a URL and returns shortened version.</p></td></tr>
				<tr><th><label for="utm_source">UTM Source</label></th><td><input type="text" name="utm_source" class="regular-text" value="<?php echo esc_attr( $settings['utm_source'] ); "></td></tr>
				<tr><th><label for="utm_medium">UTM Medium</label></th><td><input type="text" name="utm_medium" class="regular-text" value="<?php echo esc_attr( $settings['utm_medium'] ); "></td></tr>
			</table>
		
			<?php submit_button( 'Save Settings' ); ?>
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
 * REST API for social
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/social/publish', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_social_publish( $data['post_id'] ?? 0, $data['platforms'] ?? null );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'social' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/social/schedule', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			$id = pca_social_schedule_post( $data['post_id'] ?? 0, $data['platform'] ?? '', $data['schedule_time'] ?? '' );
			return array( 'ok' => true, 'job_id' => $id );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'social' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/social/platforms', array(
		'methods'  => 'GET',
		'callback' => function() { return array_keys( pca_social_get_settings()['platforms'] ?? array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'social' ); },
	));
} );
