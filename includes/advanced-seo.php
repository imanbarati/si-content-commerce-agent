<?php
/**
 * Advanced SEO Module
 * 
 * - Internal linking automation
 * - FAQ schema generation
 * - Breadcrumb schema
 * - Sitemap ping (Google, Bing, Yandex)
 * - Indexation monitoring
 * - Content optimization suggestions
 * - Redirect management
 * - Meta tag optimization
 * - Image SEO (alt, title, WebP)
 * - Core Web Vitals monitoring
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Internal Linking
 */
function pca_seo_internal_links( $content, $post_id ) {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['seo_auto_internal_links'] ) ) { return $content; }
	
	$keywords = get_option( 'pca_seo_keywords', array() );
	if ( empty( $keywords ) ) { return $content; }
	
	$linked = array();
	$dom = new DOMDocument();
	libxml_use_internal_errors( true );
	$dom->loadHTML( '<?xml encoding="UTF-8">' . $content, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD );
	libxml_clear_errors();
	
	$xpath = new DOMXPath( $dom );
	$text_nodes = $xpath->query( '//text()[not(ancestor::a)]' );
	
	foreach ( $text_nodes as $text_node ) {
		$text = $text_node->nodeValue;
		foreach ( $keywords as $keyword => $target_url ) {
			if ( stripos( $text, $keyword ) !== false && ! isset( $linked[ $keyword ] ) ) {
				// Replace first occurrence
				$new_text = preg_replace( '/" . preg_quote( $keyword, '/' ) . "/i', '<a href="' . esc_url( $target_url ) . '">' . $keyword . '</a>', $text, 1 );
				if ( $new_text !== $text ) {
					$text_node->nodeValue = '';
					$fragment = $dom->createDocumentFragment();
					$fragment->appendXML( $new_text );
					$text_node->parentNode->replaceChild( $fragment, $text_node );
					$linked[ $keyword ] = true;
					break;
				}
			}
		}
	}
	
	$new_content = '';
	foreach ( $dom->getElementsByTagName( 'body' )->item( 0 )->childNodes as $node ) {
		$new_content .= $dom->saveHTML( $node );
	}
	
	return $new_content;
}
add_filter( 'the_content', 'pca_seo_internal_links', 20, 2 );

/**
 * FAQ Schema Generator
 */
function pca_seo_faq_schema( $post_id ) {
	$faqs = get_post_meta( $post_id, '_pca_faq', true );
	if ( empty( $faqs ) ) { return ''; }
	
	$schema = array(
		'@context' => 'https://schema.org',
		'@type'    => 'FAQPage',
		'mainEntity' => array(),
	);
	
	foreach ( (array) $faqs as $faq ) {
		if ( empty( $faq['question'] ) || empty( $faq['answer'] ) ) { continue; }
		$schema['mainEntity'][] = array(
			'@type' => 'Question',
			'name'  => wp_strip_all_tags( $faq['question'] ),
			'acceptedAnswer' => array(
				'@type' => 'Answer',
				'text'  => wp_strip_all_tags( $faq['answer'] ),
			),
		);
	}
	
	if ( empty( $schema['mainEntity'] ) ) { return ''; }
	
	return '<script type="application/ld+json">' . wp_json_encode( $schema ) . '</script>';
}
add_action( 'wp_head', function() {
	if ( is_singular() ) {
		echo pca_seo_faq_schema( get_the_ID() );
	}
} );

/**
 * Breadcrumb Schema
 */
function pca_seo_breadcrumb_schema() {
	if ( ! is_singular() && ! is_category() && ! is_tag() ) { return; }
	
	$breadcrumbs = array();
	$breadcrumbs[] = array(
		'@type' => 'ListItem',
		'position' => 1,
		'item' => array( '@id' => home_url(), 'name' => get_bloginfo( 'name' ) ),
	);
	
	$position = 2;
	if ( is_category() ) {
		$cat = get_queried_object();
		$breadcrumbs[] = array(
			'@type' => 'ListItem',
			'position' => $position++,
			'item' => array( '@id' => get_category_link( $cat->term_id ), 'name' => $cat->name ),
		);
	} elseif ( is_singular() ) {
		$cats = get_the_category();
		if ( $cats ) {
			$breadcrumbs[] = array(
				'@type' => 'ListItem',
				'position' => $position++,
				'item' => array( '@id' => get_category_link( $cats[0]->term_id ), 'name' => $cats[0]->name ),
			);
		}
		$breadcrumbs[] = array(
			'@type' => 'ListItem',
			'position' => $position++,
			'item' => array( '@id' => get_permalink(), 'name' => get_the_title() ),
		);
	}
	
	$schema = array(
		'@context' => 'https://schema.org',
		'@type' => 'BreadcrumbList',
		'itemListElement' => $breadcrumbs,
	);
	
	echo '<script type="application/ld+json">' . wp_json_encode( $schema ) . '</script>';
}
add_action( 'wp_head', 'pca_seo_breadcrumb_schema' );

/**
 * Sitemap Ping
 */
function pca_seo_ping_sitemaps() {
	$sitemap_url = get_option( 'pca_seo_sitemap_url', home_url( '/sitemap.xml' ) );
	if ( ! $sitemap_url ) { return; }
	
	$engines = array(
		'Google'    => 'https://www.google.com/ping?sitemap=' . urlencode( $sitemap_url ),
		'Bing'      => 'https://www.bing.com/ping?sitemap=' . urlencode( $sitemap_url ),
		'Yandex'    => 'https://webmaster.yandex.com/ping?sitemap=' . urlencode( $sitemap_url ),
	);
	
	foreach ( $engines as $name => $url ) {
		$response = wp_remote_get( $url, array( 'timeout' => 10 ) );
		if ( is_wp_error( $response ) ) {
			pca_log( "Sitemap ping failed for $name: " . $response->get_error_message() );
		} else {
			pca_log( "Sitemap ping sent to $name" );
		}
	}
}
add_action( 'pca_feed_sync_hook', 'pca_seo_ping_sitemaps' );
add_action( 'pca_price_sync_hook', 'pca_seo_ping_sitemaps' );

/**
 * Indexation Check (Google Search Console API)
 */
function pca_seo_check_indexation( $urls ) {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['gsc_api_key'] ) || empty( $settings['gsc_site_url'] ) ) {
		return new WP_Error( 'pca_seo_gsc_not_configured', 'Google Search Console not configured.' );
	}
	
	// This would use Google Indexing API or Search Console API
	// Simplified placeholder
	$results = array();
	foreach ( (array) $urls as $url ) {
		$results[ $url ] = array(
			'indexed' => false,
			'last_crawled' => null,
			'errors' => array(),
		);
	}
	return $results;
}

/**
 * Content Optimization Suggestions
 */
function pca_seo_analyze_content( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) { return false; }
	
	$content = $post->post_content;
	$title = $post->post_title;
	$suggestions = array();
	
	// Title length
	if ( strlen( $title ) < 30 ) {
		$suggestions[] = array( 'type' => 'warning', 'message' => 'Title is too short (under 30 chars). Aim for 50-60 chars.' );
	} elseif ( strlen( $title ) > 60 ) {
		$suggestions[] = array( 'type' => 'warning', 'message' => 'Title is too long (over 60 chars). May be truncated in SERPs.' );
	}
	
	// Content length
	$word_count = str_word_count( strip_tags( $content ) );
	if ( $word_count < 300 ) {
		$suggestions[] = array( 'type' => 'info', 'message' => 'Content is thin (' . $word_count . ' words). Aim for 1000+ words for competitive topics.' );
	}
	
	// Headings
	$h2_count = substr_count( $content, '<h2' );
	$h3_count = substr_count( $content, '<h3' );
	if ( $h2_count === 0 && $word_count > 500 ) {
		$suggestions[] = array( 'type' => 'warning', 'message' => 'No H2 headings found. Add H2/H3 structure for better readability and SEO.' );
	}
	
	// Images without alt
	$img_tags = array();
	preg_match_all( '/<img[^>]+>/i', $content, $img_tags );
	$missing_alt = 0;
	foreach ( $img_tags[0] as $img ) {
		if ( stripos( $img, 'alt=' ) === false ) { $missing_alt++; }
	}
	if ( $missing_alt > 0 ) {
		$suggestions[] = array( 'type' => 'error', 'message' => "$missing_alt image(s) missing alt attribute." );
	}
	
	// Meta description
	$meta_desc = get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
	if ( empty( $meta_desc ) ) {
		$meta_desc = get_post_meta( $post_id, '_pca_seo_metadesc', true );
	}
	if ( empty( $meta_desc ) ) {
		$suggestions[] = array( 'type' => 'warning', 'message' => 'No meta description set. Add one for better CTR in SERPs.' );
	} elseif ( strlen( $meta_desc ) > 160 ) {
		$suggestions[] = array( 'type' => 'warning', 'message' => 'Meta description too long (over 160 chars). May be truncated.' );
	}
	
	// Focus keyword
	$focus_kw = get_post_meta( $post_id, '_yoast_wpseo_focuskw', true );
	if ( empty( $focus_kw ) ) {
		$focus_kw = get_post_meta( $post_id, '_pca_seo_focuskw', true );
	}
	if ( empty( $focus_kw ) ) {
		$suggestions[] = array( 'type' => 'info', 'message' => 'No focus keyword set. Consider setting one for better optimization.' );
	} else {
		$kw_count = substr_count( strtolower( $content ), strtolower( $focus_kw ) );
		if ( $kw_count === 0 ) {
			$suggestions[] = array( 'type' => 'error', 'message' => "Focus keyword '$focus_kw' not found in content." );
		} elseif ( $kw_count > 20 ) {
			$suggestions[] = array( 'type' => 'warning', 'message' => "Focus keyword appears $kw_count times. May be keyword stuffing." );
		}
	}
	
	// Internal links
	$internal_links = substr_count( $content, home_url() );
	if ( $internal_links === 0 && $word_count > 500 ) {
		$suggestions[] = array( 'type' => 'info', 'message' => 'No internal links found. Add relevant internal links.' );
	}
	
	// External links
	$external_links = substr_count( $content, 'href="http' ) - $internal_links;
	if ( $external_links === 0 && $word_count > 1000 ) {
		$suggestions[] = array( 'type' => 'info', 'message' => 'No external links. Consider linking to authoritative sources.' );
	}
	
	return array(
		'score' => max( 0, 100 - count( array_filter( $suggestions, fn($s) => $s['type'] === 'error' ) ) * 15 - count( array_filter( $suggestions, fn($s) => $s['type'] === 'warning' ) ) * 5 ),
		'suggestions' => $suggestions,
		'word_count' => $word_count,
		'reading_time' => ceil( $word_count / 200 ),
	);
}

/**
 * Redirect Management
 */
function pca_seo_add_redirect( $source, $target, $type = 301 ) {
	$redirects = get_option( 'pca_seo_redirects', array() );
	$source = untrailingslashit( sanitize_text_field( $source ) );
	$target = untrailingslashit( esc_url_raw( $target ) );
	
	if ( empty( $source ) || empty( $target ) ) {
		return new WP_Error( 'pca_seo_bad_redirect', 'Source and target URLs required.' );
	}
	
	$redirects[ $source ] = array(
		'target' => $target,
		'type'   => absint( $type ),
		'created'=> current_time( 'mysql' ),
	);
	
	update_option( 'pca_seo_redirects', $redirects );
	pca_log( "Redirect added: $source -> $target ($type)" );
	return true;
}

function pca_seo_handle_redirects() {
	if ( is_admin() ) { return; }
	
	$current = untrailingslashit( home_url( add_query_arg( array() ) ) );
	$redirects = get_option( 'pca_seo_redirects', array() );
	
	if ( isset( $redirects[ $current ] ) ) {
		$redirect = $redirects[ $current ];
		wp_redirect( $redirect['target'], $redirect['type'] );
		exit;
	}
}
add_action( 'template_redirect', 'pca_seo_handle_redirects', 1 );

/**
 * Image SEO
 */
add_filter( 'wp_get_attachment_image_attributes', function( $attr, $attachment ) {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['seo_image_optimization'] ) ) { return $attr; }
	
	// Add alt from filename if missing
	if ( empty( $attr['alt'] ) ) {
		$filename = get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true );
		if ( empty( $filename ) ) {
			$filename = pathinfo( get_attached_file( $attachment->ID ), PATHINFO_FILENAME );
			$filename = str_replace( array( '-', '_' ), ' ', $filename );
			$attr['alt'] = ucwords( $filename );
		}
	}
	
	// Add loading=lazy
	if ( empty( $attr['loading'] ) ) {
		$attr['loading'] = 'lazy';
	}
	
	// Add width/height if missing
	if ( empty( $attr['width'] ) || empty( $attr['height'] ) ) {
		$meta = wp_get_attachment_metadata( $attachment->ID );
		if ( ! empty( $meta['width'] ) && ! empty( $meta['height'] ) ) {
			$attr['width'] = $meta['width'];
			$attr['height'] = $meta['height'];
		}
	}
	
	return $attr;
}, 10, 2 );

/**
 * WebP conversion
 */
add_filter( 'wp_generate_attachment_metadata', function( $metadata, $attachment_id ) {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['seo_webp_conversion'] ) ) { return $metadata; }
	
	// This would require a WebP conversion library
	// Placeholder for future implementation
	return $metadata;
}, 10, 2 );

/**
 * Core Web Vitals monitoring (via REST API)
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/seo/vitals', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			// Store vitals data for reporting
			$vitals = get_option( 'pca_seo_vitals', array() );
			$vitals[] = array_merge( $data, array( 'timestamp' => current_time( 'mysql' ) ) );
			$vitals = array_slice( $vitals, -1000 );
			update_option( 'pca_seo_vitals', $vitals );
			return array( 'ok' => true );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'seo' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/seo/analyze', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_seo_analyze_content( absint( $data['post_id'] ?? 0 ) );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'seo' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/seo/redirect', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_seo_add_redirect( $data['source'] ?? '', $data['target'] ?? '', $data['type'] ?? 301 );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'seo' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/seo/faq', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			$post_id = absint( $data['post_id'] ?? 0 );
			$faqs = $data['faqs'] ?? array();
			update_post_meta( $post_id, '_pca_faq', $faqs );
			return array( 'ok' => true );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'seo' ); },
	));
} );

/**
 * Admin: Advanced SEO Settings
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Advanced SEO',
		'Advanced SEO',
		'manage_options',
		'pca-advanced-seo',
		'pca_advanced_seo_page'
	);
} );

function pca_advanced_seo_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_get_effective_settings();
	
	if ( isset( $_POST['pca_seo_save'] ) ) {
		check_admin_referer( 'pca_seo_settings' );
		
		$new = array(
			'seo_auto_internal_links'   => ! empty( $_POST['seo_auto_internal_links'] ),
			'seo_image_optimization'    => ! empty( $_POST['seo_image_optimization'] ),
			'seo_webp_conversion'       => ! empty( $_POST['seo_webp_conversion'] ),
			'seo_sitemap_url'           => esc_url_raw( $_POST['seo_sitemap_url'] ),
			'gsc_api_key'               => sanitize_text_field( $_POST['gsc_api_key'] ),
			'gsc_site_url'              => esc_url_raw( $_POST['gsc_site_url'] ),
		);
		
		pca_update_settings( array_merge( $settings, $new ) );
		echo '<div class="notice notice-success"><p>Advanced SEO settings saved.</p></div>';
		$settings = pca_get_effective_settings();
	}
	
	// Handle redirect add
	if ( isset( $_POST['pca_seo_add_redirect'] ) ) {
		check_admin_referer( 'pca_seo_redirect' );
		$result = pca_seo_add_redirect( $_POST['redirect_source'], $_POST['redirect_target'], $_POST['redirect_type'] );
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error"><p>' . $result->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Redirect added.</p></div>';
		}
	}
	
	// Handle keyword add
	if ( isset( $_POST['pca_seo_add_keyword'] ) ) {
		check_admin_referer( 'pca_seo_keyword' );
		$keywords = get_option( 'pca_seo_keywords', array() );
		$keywords[ sanitize_text_field( $_POST['keyword'] ) ] = esc_url_raw( $_POST['keyword_url'] );
		update_option( 'pca_seo_keywords', $keywords );
		echo '<div class="notice notice-success"><p>Keyword link added.</p></div>';
	}
	
	// Handle redirect delete
	if ( isset( $_POST['pca_seo_delete_redirect'] ) ) {
		check_admin_referer( 'pca_seo_redirect_delete' );
		$redirects = get_option( 'pca_seo_redirects', array() );
		unset( $redirects[ $_POST['redirect_source'] ] );
		update_option( 'pca_seo_redirects', $redirects );
		echo '<div class="notice notice-success"><p>Redirect deleted.</p></div>';
	}
	
	$redirects = get_option( 'pca_seo_redirects', array() );
	$keywords = get_option( 'pca_seo_keywords', array() );
	$vitals = get_option( 'pca_seo_vitals', array() );
	?>
	<div class="wrap pca-seo-wrap">
		<h1>Advanced SEO</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_seo_settings' ); ?>
			<input type="hidden" name="pca_seo_save" value="1">
		
			<h2>Automation</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="seo_auto_internal_links">Auto Internal Links</label></th><td><input type="checkbox" name="seo_auto_internal_links" id="seo_auto_internal_links" value="1" <?php checked( $settings['seo_auto_internal_links'] ); ?>><p class="description">Automatically link keywords to target URLs in content.</p></td></tr>
				<tr><th scope="row"><label for="seo_image_optimization">Image Optimization</label></th><td><input type="checkbox" name="seo_image_optimization" id="seo_image_optimization" value="1" <?php checked( $settings['seo_image_optimization'] ); ?>><p class="description">Auto-add alt, lazy loading, width/height.</p></td></tr>
				<tr><th scope="row"><label for="seo_webp_conversion">WebP Conversion</label></th><td><input type="checkbox" name="seo_webp_conversion" id="seo_webp_conversion" value="1" <?php checked( $settings['seo_webp_conversion'] ); ?>><p class="description">Convert uploaded images to WebP (requires library).</p></td></tr>
			</table>
		
			<h2>Sitemap & Indexation</h2>
			<table class="form-table">
				<tr><th><label for="seo_sitemap_url">Sitemap URL</label></th><td><input type="url" name="seo_sitemap_url" id="seo_sitemap_url" class="regular-text" value="<?php echo esc_attr( $settings['seo_sitemap_url'] ); ?>" placeholder="https://example.com/sitemap.xml"></td></tr>
				<tr><th><label for="gsc_api_key">GSC API Key</label></th><td><input type="password" name="gsc_api_key" class="regular-text" value="<?php echo esc_attr( $settings['gsc_api_key'] ); ?>" autocomplete="off" placeholder="Google Search Console API key"></td></tr>
				<tr><th><label for="gsc_site_url">GSC Site URL</label></th><td><input type="url" name="gsc_site_url" class="regular-text" value="<?php echo esc_attr( $settings['gsc_site_url'] ); ?>" placeholder="https://example.com/"></td></tr>
			</table>
			<p><button type="button" class="button" id="pca-seo-ping-sitemaps">Ping Sitemaps Now</button></p>
		
			<h2>Internal Link Keywords</h2>
			<form method="post" style="display:inline;">
				<?php wp_nonce_field( 'pca_seo_keyword' ); ?>
				<input type="hidden" name="pca_seo_add_keyword" value="1">
				<table class="form-table" style="display:inline-table;">
					<tr><th><label>Keyword</label></th><td><input type="text" name="keyword" class="regular-text" placeholder="example keyword"></td></tr>
					<tr><th><label>Target URL</label></th><td><input type="url" name="keyword_url" class="regular-text" placeholder="https://example.com/target"></td></tr>
				</table>
				<?php submit_button( 'Add Keyword Link', 'secondary', 'pca_seo_add_keyword', false ); ?>
			</form>
			
			<?php if ( $keywords ) : ?>
			<table class="widefat striped">
				<thead><tr><th>Keyword</th><th>Target URL</th><th>Actions</th></tr></thead>
				<tbody>
				<?php foreach ( $keywords as $kw => $url ) : ?>
				<tr><td><?php echo esc_html( $kw ); ?></td><td><?php echo esc_url( $url ); ?></td><td><a href="#" class="pca-delete-keyword" data-keyword="<?php echo esc_attr( $kw ); ?>">Delete</a></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		
			<h2>Redirect Manager</h2>
			<form method="post" style="margin-bottom:20px;">
				<?php wp_nonce_field( 'pca_seo_redirect' ); ?>
				<input type="hidden" name="pca_seo_add_redirect" value="1">
				<table class="form-table" style="display:inline-table;">
					<tr><th><label>Source URL (relative)</label></th><td><input type="text" name="redirect_source" class="regular-text" placeholder="/old-page"></td></tr>
					<tr><th><label>Target URL</label></th><td><input type="url" name="redirect_target" class="regular-text" placeholder="https://example.com/new-page"></td></tr>
					<tr><th><label>Type</label></th><td><select name="redirect_type"><option value="301">301 Permanent</option><option value="302">302 Temporary</option><option value="307">307 Temporary</option><option value="308">308 Permanent</option></select></td></tr>
				</table>
				<?php submit_button( 'Add Redirect', 'secondary', 'pca_seo_add_redirect', false ); ?>
			</form>
			
			<?php if ( $redirects ) : ?>
			<table class="widefat striped">
				<thead><tr><th>Source</th><th>Target</th><th>Type</th><th>Created</th><th>Actions</th></tr></thead>
				<tbody>
				<?php foreach ( $redirects as $source => $r ) : ?>
				<tr><td><?php echo esc_html( $source ); ?></td><td><?php echo esc_url( $r['target'] ); ?></td><td><?php echo $r['type']; ?></td><td><?php echo esc_html( $r['created'] ); ?></td><td><form method="post" style="display:inline;"><?php wp_nonce_field( 'pca_seo_redirect_delete' ); ?><input type="hidden" name="pca_seo_delete_redirect" value="1"><input type="hidden" name="redirect_source" value="<?php echo esc_attr( $source ); ?>">
				<?php submit_button( 'Delete', 'secondary', 'pca_seo_delete_redirect', false ); ?></form></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php endif; ?>
		
			<h2>Core Web Vitals (Last 20)</h2>
			<?php if ( $vitals ) : ?>
			<table class="widefat striped">
				<thead><tr><th>URL</th><th>LCP (ms)</th><th>FID (ms)</th><th>CLS</th><th>Timestamp</th></tr></thead>
				<tbody>
				<?php foreach ( array_slice( array_reverse( $vitals ), 0, 20 ) as $v ) : ?>
				<tr><td><?php echo esc_html( $v['url'] ?? '' ); ?></td><td><?php echo $v['lcp'] ?? '—'; ?></td><td><?php echo $v['fid'] ?? '—'; ?></td><td><?php echo $v['cls'] ?? '—'; ?></td><td><?php echo esc_html( $v['timestamp'] ?? '' ); ?></td></tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<?php else : ?>
			<p>No vitals data received yet. Add the JavaScript snippet to your theme.</p>
			<?php endif; ?>
			
			<script>
			jQuery(document).ready(function($) {
				$('#pca-seo-ping-sitemaps').on('click', function() {
					var btn = $(this); btn.prop('disabled', true).text('Pinging...');
					$.post(ajaxurl, { action: 'pca_seo_ping_sitemaps', nonce: pcaNonce }, function(resp) {
						btn.prop('disabled', false).text('Ping Sitemaps Now');
						alert( resp.success ? 'Sitemaps pinged!' : 'Failed: ' + resp.data );
					});
				});
				
				$(document).on('click', '.pca-delete-keyword', function(e) {
					e.preventDefault();
					if ( ! confirm('Delete this keyword?') ) return;
					var kw = $(this).data('keyword');
					$.post(ajaxurl, { action: 'pca_seo_delete_keyword', nonce: pcaNonce, keyword: kw }, function() { location.reload(); });
				});
				
				$(document).on('click', '.pca-delete-redirect', function(e) {
					e.preventDefault();
					if ( ! confirm('Delete this redirect?') ) return;
					var source = $(this).data('source');
					$.post(ajaxurl, { action: 'pca_seo_delete_redirect', nonce: pcaNonce, redirect_source: source }, function() { location.reload(); });
				});
			});
			</script>
	<?php
}

add_action( 'wp_ajax_pca_seo_ping_sitemaps', function () {
	check_ajax_referer( 'pca_seo_settings', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	pca_seo_ping_sitemaps();
	wp_send_json_success();
} );

add_action( 'wp_ajax_pca_seo_delete_keyword', function () {
	check_ajax_referer( 'pca_seo_keyword', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	$keywords = get_option( 'pca_seo_keywords', array() );
	unset( $keywords[ $_POST['keyword'] ] );
	update_option( 'pca_seo_keywords', $keywords );
	wp_send_json_success();
} );
