<?php
/**
 * Multi-language / i18n Support
 * 
 * - WPML / Polylang integration
 * - Translate feeds, products, content
 * - Localized feeds per language
 * - Currency conversion per language
 * - Language-specific SEO
 * - Hreflang tags
 * - RTL support
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Detect active multilingual plugin
 */
function pca_i18n_active_plugin() {
	if ( defined( 'WPML_VERSION' ) || function_exists( 'icl_get_languages' ) ) {
		return 'wpml';
	}
	if ( function_exists( 'pll_the_languages' ) || function_exists( 'polylang_get' ) ) {
		return 'polylang';
	}
	return false;
}

/**
 * Get available languages
 */
function pca_i18n_get_languages() {
	$plugin = pca_i18n_active_plugin();
	$languages = array();
	
	if ( $plugin === 'wpml' ) {
		$langs = apply_filters( 'wpml_active_languages', null, 'orderby=id&order=asc' );
		if ( is_array( $langs ) ) {
			foreach ( $langs as $code => $lang ) {
				$languages[ $code ] = array(
					'code'      => $code,
				'name'      => $lang['native_name'] ?? $lang['translated_name'] ?? $code,
				'locale'    => $lang['locale'] ?? $code,
				'flag'      => $lang['flag_url'] ?? '',
				'default'   => $lang['default'] ?? false,
				'rtl'       => in_array( $code, array( 'he', 'ar', 'fa', 'ur' ) ),
			);
			}
		}
	} elseif ( $plugin === 'polylang' ) {
		$langs = pll_the_languages( array( 'raw' => 1 ) );
		if ( is_array( $langs ) ) {
			foreach ( $langs as $lang ) {
				$languages[ $lang['slug'] ] = array(
					'code'      => $lang['slug'],
				'name'      => $lang['name'],
				'locale'    => $lang['locale'] ?? $lang['slug'],
				'flag'      => $lang['flag'] ?? '',
				'default'   => $lang['is_default'] ?? false,
				'rtl'       => in_array( $lang['slug'], array( 'he', 'ar', 'fa', 'ur' ) ),
			);
			}
		}
	}
	
	// Fallback: single language
	if ( empty( $languages ) ) {
		$locale = get_locale();
		$languages[ $locale ] = array(
			'code'   => $locale,
			'name'   => $locale,
			'locale' => $locale,
			'default'=> true,
			'rtl'    => is_rtl(),
		);
	}
	
	return $languages;
}

/**
 * Get current language
 */
function pca_i18n_current_language() {
	$plugin = pca_i18n_active_plugin();
	if ( $plugin === 'wpml' ) {
		return apply_filters( 'wpml_current_language', null );
	} elseif ( $plugin === 'polylang' ) {
		return pll_current_language( 'slug' );
	}
	return get_locale();
}

/**
 * Get language for post
 */
function pca_i18n_post_language( $post_id ) {
	$plugin = pca_i18n_active_plugin();
	if ( $plugin === 'wpml' ) {
		return apply_filters( 'wpml_post_language_details', null, $post_id )['language_code'] ?? get_locale();
	} elseif ( $plugin === 'polylang' ) {
		return pll_get_post_language( $post_id, 'slug' );
	}
	return get_locale();
}

/**
 * Translate text using WPML/Polylang or fallback
 */
function pca_i18n_translate( $text, $target_lang, $source_lang = null, $context = '' ) {
	$plugin = pca_i18n_active_plugin();
	
	if ( $plugin === 'wpml' ) {
		return apply_filters( 'wpml_translate_single_string', $text, array(
			'string'      => $text,
			'context'     => $context ?: 'pca-content',
			'language'    => $target_lang,
			'source_lang' => $source_lang,
		) );
	} elseif ( $plugin === 'polylang' ) {
		// Polylang uses translation tables
		$translation = pll_translate_string( $text, $target_lang, $source_lang );
		return $translation ?: $text;
	}
	
	// Fallback: AI translation if configured
	$settings = pca_get_effective_settings();
	if ( ! empty( $settings['ai_enabled'] ) && ! empty( $settings['ai_endpoint'] ) ) {
		return pca_ai_translate_text( $text, $target_lang, $source_lang );
	}
	
	return $text;
}

/**
 * AI-powered translation
 */
function pca_ai_translate_text( $text, $target_lang, $source_lang = null ) {
	$settings = pca_get_effective_settings();
	if ( empty( $settings['ai_endpoint'] ) || empty( $settings['ai_key'] ) ) {
		return $text;
	}
	
	$lang_names = array(
		'en' => 'English', 'fa' => 'Persian', 'ar' => 'Arabic',
		'de' => 'German', 'fr' => 'French', 'es' => 'Spanish',
		'it' => 'Italian', 'pt' => 'Portuguese', 'ru' => 'Russian',
		'tr' => 'Turkish', 'zh' => 'Chinese', 'ja' => 'Japanese',
	);
	
	$target_name = $lang_names[ $target_lang ] ?? $target_lang;
	$source_name = $source_lang ? ( $lang_names[ $source_lang ] ?? $source_lang ) : 'auto-detect';
	
	$system = "You are a professional translator. Translate to $target_name. Keep formatting, HTML, placeholders. Return only the translation.";
	$user = "Source ($source_name): $text";
	
	$result = pca_ai_call( $system, $user, 1000 );
	return is_wp_error( $result ) ? $text : $result;
}

/**
 * Translate feed item to target languages
 */
function pca_i18n_translate_feed_item( $item, $target_langs ) {
	$translations = array();
	$source_lang = pca_i18n_current_language();
	
	foreach ( $target_langs as $lang_code ) {
		if ( $lang_code === $source_lang ) {
			$translations[ $lang_code ] = $item;
			continue;
		}
		
		$translations[ $lang_code ] = array(
			'title'       => pca_i18n_translate( $item['title'] ?? '', $lang_code, $source_lang, 'feed_title' ),
			'description' => pca_i18n_translate( $item['description'] ?? '', $lang_code, $source_lang, 'feed_description' ),
			'url'         => $item['url'] ?? '',
			'guid'        => ( $item['guid'] ?? '' ) . '-' . $lang_code,
			'date'        => $item['date'] ?? '',
			'lang'        => $lang_code,
		);
	}
	return $translations;
}

/**
 * Create posts for all languages
 */
function pca_i18n_create_multilingual_posts( $item, $target_langs ) {
	$plugin = pca_i18n_active_plugin();
	if ( ! $plugin ) { return pca_create_post_from_item( $item, 'rss' ); }
	
	$source_lang = pca_i18n_current_language();
	$translations = pca_i18n_translate_feed_item( $item, $target_langs );
	$post_ids = array();
	$source_post_id = null;
	
	foreach ( $translations as $lang_code => $translated_item ) {
		$post_id = pca_create_post_from_item( $translated_item, 'rss' );
		if ( is_wp_error( $post_id ) ) { continue; }
		
		if ( $plugin === 'wpml' ) {
			// Set language for WPML
			do_action( 'wpml_set_post_language', $post_id, $lang_code );
			if ( $lang_code !== $source_lang && $source_post_id ) {
				do_action( 'wpml_set_element_language_details', $post_id, 'post_post', $lang_code, array( 'trid' => get_post_meta( $source_post_id, '_icl_trid', true ) ) );
			}
		} elseif ( $plugin === 'polylang' ) {
			pll_set_post_language( $post_id, $lang_code );
			if ( $lang_code !== $source_lang && $source_post_id ) {
				pll_set_post_translations( array( $source_post_id, $post_id ) );
			}
		}
		
		$post_ids[ $lang_code ] = $post_id;
		if ( $lang_code === $source_lang ) { $source_post_id = $post_id; }
	}
	
	return $post_ids;
}

/**
 * Currency conversion per language
 */
function pca_i18n_currency_rates() {
	return get_option( 'pca_i18n_currency_rates', array(
		'USD' => 1,
		'EUR' => 0.92,
		'GBP' => 0.79,
		'IRR' => 42000,
		'TRY' => 32,
		'AED' => 3.67,
	) );
}

function pca_i18n_save_currency_rates( $rates ) {
	return update_option( 'pca_i18n_currency_rates', $rates );
}

function pca_i18n_convert_price( $price, $from_currency, $to_currency ) {
	$rates = pca_i18n_currency_rates();
	$from_rate = $rates[ $from_currency ] ?? 1;
	$to_rate = $rates[ $to_currency ] ?? 1;
	return round( $price * ( $to_rate / $from_rate ), 2 );
}

/**
 * Language-specific currency mapping
 */
function pca_i18n_language_currency() {
	return get_option( 'pca_i18n_language_currency', array(
		'en' => 'USD',
		'fa' => 'IRR',
		'ar' => 'AED',
		'de' => 'EUR',
		'fr' => 'EUR',
		'es' => 'EUR',
		'it' => 'EUR',
		'pt' => 'EUR',
		'ru' => 'RUB',
		'tr' => 'TRY',
		'zh' => 'CNY',
		'ja' => 'JPY',
	) );
}

function pca_i18n_get_currency_for_lang( $lang ) {
	$map = pca_i18n_language_currency();
	return $map[ $lang ] ?? 'USD';
}

/**
 * Localized feed URLs per language
 */
function pca_i18n_feed_urls() {
	return get_option( 'pca_i18n_feed_urls', array() );
}

function pca_i18n_save_feed_urls( $urls ) {
	return update_option( 'pca_i18n_feed_urls', $urls );
}

/**
 * Hreflang tags for SEO
 */
add_action( 'wp_head', function () {
	if ( ! is_singular() ) { return; }
	$plugin = pca_i18n_active_plugin();
	if ( ! $plugin ) { return; }
	
	global $post;
	$languages = pca_i18n_get_languages();
	$current_lang = pca_i18n_post_language( $post->ID );
	
	foreach ( $languages as $code => $lang ) {
		$url = ( $plugin === 'wpml' )
			? apply_filters( 'wpml_permalink', get_permalink( $post->ID ), $code )
			: ( function_exists( 'pll_get_post_permalink' ) ? pll_get_post_permalink( $post->ID, $code ) : get_permalink( $post->ID ) );
		
		if ( $url ) {
			echo '<link rel="alternate" hreflang="' . esc_attr( $code ) . '" href="' . esc_url( $url ) . '" />' . "\n";
		}
	}
	
	// x-default
	$default_url = ( $plugin === 'wpml' )
		? apply_filters( 'wpml_permalink', get_permalink( $post->ID ), array_keys( $languages )[0] )
		: get_permalink( $post->ID );
	echo '<link rel="alternate" hreflang="x-default" href="' . esc_url( $default_url ) . '" />' . "\n";
} );

/**
 * RTL support for admin
 */
add_action( 'admin_head', function () {
	$lang = pca_i18n_current_language();
	$rtl_langs = array( 'he', 'ar', 'fa', 'ur' );
	if ( in_array( $lang, $rtl_langs ) ) {
		?>
		<style>body, .wp-core-ui { direction: rtl; }</style>
		<?php
	}
} );

/**
 * Admin: i18n Settings
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Multi-language / i18n',
		'i18n',
		'manage_options',
		'pca-i18n',
		'pca_i18n_page'
	);
} );

function pca_i18n_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$plugin = pca_i18n_active_plugin();
	$languages = pca_i18n_get_languages();
	$currency_rates = pca_i18n_currency_rates();
	$lang_currency = pca_i18n_language_currency();
	$feed_urls = pca_i18n_feed_urls();
	
	if ( isset( $_POST['pca_i18n_save'] ) ) {
		check_admin_referer( 'pca_i18n_settings' );
		
		// Currency rates
		$rates = array();
		foreach ( array( 'USD', 'EUR', 'GBP', 'IRR', 'TRY', 'AED', 'RUB', 'CNY', 'JPY' ) as $curr ) {
			if ( isset( $_POST[ 'rate_' . $curr ] ) ) {
				$rates[ $curr ] = (float) $_POST[ 'rate_' . $curr ];
			}
		}
		pca_i18n_save_currency_rates( $rates );
		
		// Language -> Currency mapping
		$lang_currency = array();
		foreach ( $languages as $code => $lang ) {
			if ( isset( $_POST[ 'currency_' . $code ] ) ) {
				$lang_currency[ $code ] = sanitize_text_field( $_POST[ 'currency_' . $code ] );
			}
		}
		update_option( 'pca_i18n_language_currency', $lang_currency );
		
		// Feed URLs per language
		$feed_urls = array();
		foreach ( $languages as $code => $lang ) {
			if ( isset( $_POST[ 'feed_' . $code ] ) ) {
				$feed_urls[ $code ] = array_map( 'esc_url_raw', array_filter( explode( "\n", $_POST[ 'feed_' . $code ] ) ) );
			}
		}
		pca_i18n_save_feed_urls( $feed_urls );
		
		echo '<div class="notice notice-success"><p>i18n settings saved.</p></div>';
		$currency_rates = pca_i18n_currency_rates();
		$lang_currency = pca_i18n_language_currency();
		$feed_urls = pca_i18n_feed_urls();
	}
	?>
	<div class="wrap pca-i18n-wrap">
		<h1>Multi-language / i18n</h1>
		
		<?php if ( ! $plugin ) : ?>
		<div class="notice notice-warning"><p>No multilingual plugin detected. <strong>Install WPML or Polylang</strong> for full i18n support. Basic AI translation fallback available.</p></div>
		<?php else : ?>
		<div class="notice notice-success"><p>Detected: <strong><?php echo ucfirst( $plugin ); ?></strong> with <?php echo count( $languages ); ?> languages.</p></div>
		<?php endif; ?>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_i18n_settings' ); ?>
			<input type="hidden" name="pca_i18n_save" value="1">
		
			<h2>Languages</h2>
			<table class="widefat striped">
				<thead><tr><th>Code</th><th>Name</th><th>Default</th><th>RTL</th><th>Currency</th></tr></thead>
				<tbody>
				<?php foreach ( $languages as $code => $lang ) : ?>
				<tr>
					<td><?php echo esc_html( $code ); ?></td>
					<td><?php echo esc_html( $lang['name'] ); ?></td>
					<td><?php echo $lang['default'] ? 'Yes' : 'No'; ?></td>
					<td><?php echo $lang['rtl'] ? 'Yes' : 'No'; ?></td>
					<td>
					<select name="currency_<?php echo $code; ?>">
						<?php foreach ( array( 'USD', 'EUR', 'GBP', 'IRR', 'TRY', 'AED', 'RUB', 'CNY', 'JPY' ) as $curr ) : ?>
						<option value="<?php echo $curr; ?>" <?php selected( $lang_currency[ $code ] ?? 'USD', $curr ); ?>><?php echo $curr; ?></option>
						<?php endforeach; ?>
					</select>
					</td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		
			<h2>Currency Exchange Rates (Base: USD)</h2>
			<table class="widefat striped">
				<thead><tr><th>Currency</th><th>Rate (1 USD = X)</th></tr></thead>
				<tbody>
				<?php foreach ( array( 'USD', 'EUR', 'GBP', 'IRR', 'TRY', 'AED', 'RUB', 'CNY', 'JPY' ) as $curr ) : ?>
				<tr>
					<td><?php echo $curr; ?></td>
					<td><input type="number" step="0.0001" name="rate_<?php echo $curr; ?>" class="small-text" value="<?php echo esc_attr( $currency_rates[ $curr ] ?? 1 ); ?>"></td>
				</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		
			<h2>Feed URLs Per Language</h2>
			<p class="description">One RSS feed URL per line. Each language gets its own feed import.</p>
			<?php foreach ( $languages as $code => $lang ) : ?>
			<p><label><?php echo esc_html( $lang['name'] ); ?> (<?php echo $code; ?>)<br><textarea name="feed_<?php echo $code; ?>" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $feed_urls[ $code ] ?? array() ) ); ?></textarea></label></p>
			<?php endforeach; ?>
		
			<h2>AI Translation Fallback</h2>
			<p>If no multilingual plugin, or for automatic translation of feed content:</p>
			<p><label><input type="checkbox" name="ai_translate_enabled" value="1" <?php checked( get_option( 'pca_ai_translate_enabled' ) ); ?>> Enable AI translation for feeds</label></p>
			<p><label>Target languages for AI translation (comma-separated codes)<br><input type="text" name="ai_translate_targets" class="regular-text" value="<?php echo esc_attr( get_option( 'pca_ai_translate_targets', 'en,fa,ar' ) ); ?>"></label></p>
			
			<?php submit_button( 'Save i18n Settings' ); ?>
		</form>
	</div>
	<?php
}

/**
 * Override feed import for multilingual
 */
add_filter( 'pca_import_feed_item', function( $item, $source ) {
	$plugin = pca_i18n_active_plugin();
	if ( ! $plugin ) { return $item; }
	
	$enabled = get_option( 'pca_ai_translate_enabled', false );
	if ( ! $enabled ) { return $item; }
	
	$targets = array_map( 'trim', explode( ',', get_option( 'pca_ai_translate_targets', 'en,fa,ar' ) ) );
	$current = pca_i18n_current_language();
	$targets = array_filter( $targets, fn($l) => $l !== $current );
	
	if ( empty( $targets ) ) { return $item; }
	
	// Create translated versions
	$post_ids = pca_i18n_create_multilingual_posts( $item, $targets );
	
	// Store translation group
	if ( ! empty( $post_ids ) ) {
		update_post_meta( $post_ids[ array_keys( $post_ids )[0] ], '_pca_translations', $post_ids );
	}
	
	return $item;
}, 10, 2 );

/**
 * REST API for i18n
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/i18n/languages', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_i18n_get_languages(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'i18n' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/i18n/translate', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_i18n_translate( $data['text'] ?? '', $data['target_lang'] ?? '', $data['source_lang'] ?? null, $data['context'] ?? '' );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'i18n' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/i18n/currency/convert', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return array(
				'converted' => pca_i18n_convert_price( $data['amount'] ?? 0, $data['from'] ?? 'USD', $data['to'] ?? 'USD' ),
				'from'      => $data['from'] ?? 'USD',
				'to'        => $data['to'] ?? 'USD',
			);
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'i18n' ); },
	));
} );
