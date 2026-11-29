<?php
/**
 * Advanced Search with Meilisearch
 * 
 * - Full-text search with typo tolerance
 * - Faceted filtering (categories, attributes, price, ratings)
 * - Autocomplete & search-as-you-type
 * - Semantic search with embeddings
 * - Search analytics & click tracking
 * - Synonyms & typo tolerance
 * - Filterable attributes (price, category, brand, attributes)
 * * - Sorting (relevance, price, date, popularity, rating)
 * - Search analytics dashboard
 * - Synonyms & stop words management
 * - Ranking rules customization
 * - Indexing queue with batch processing
 * - Real-time indexing on product updates
 * - Multi-language support
 * - Search API for headless/frontend
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Meilisearch client
 */
class PCA_Search_Meilisearch {
	private $client;
	private $host;
	private $api_key;
	private $index_name;
	
	public function __construct( $settings = array() ) {
		$this->host = $settings['host'] ?? 'http://localhost:7700';
		$this->api_key = $settings['api_key'] ?? '';
		$this->index_name = $settings['index_name'] ?? 'products';
	
		if ( ! class_exists( 'Http\Client\HttpClient' ) ) {
			// Use WordPress HTTP API as fallback
			$this->client = null;
			return;
		}
		
		// Use Meilisearch PHP SDK if available
		if ( class_exists( 'Meilisearch\Client' ) ) {
			$this->client = new \Meilisearch\Client( $this->host, $this->api_key );
		} else {
			// Fallback to WP HTTP API
			$this->client = 'wp_http';
		}
	}
	
	private function request( $method, $endpoint, $body = null ) {
		if ( $this->client === 'wp_http' ) {
			$url = rtrim( $this->host, '/' ) . $endpoint;
			$headers = array(
				'Content-Type' => 'application/json',
			);
			if ( $this->api_key ) {
				$headers['Authorization'] = 'Bearer ' . $this->api_key;
			}
			
			$args = array(
				'method' => $method,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Authorization' => 'Bearer ' . $this->api_key,
				),
				'timeout' => 30,
			);
			if ( $body !== null ) {
				$args['body'] = wp_json_encode( $body );
			}
			
			$response = wp_remote_request( $this->host . $endpoint, $args );
			if ( is_wp_error( $response ) ) {
				return new WP_Error( 'meilisearch_error', $response->get_error_message() );
			}
			
			$code = wp_remote_retrieve_response_code( $response );
			$body = json_decode( wp_remote_retrieve_body( $response ), true );
			
			if ( $code >= 400 ) {
				return new WP_Error( 'meilisearch_error', $body['message'] ?? 'Meilisearch error' );
			}
			return $body;
	}
		
		// Use Meilisearch PHP SDK
		try {
			$index = $this->client->index( $this->index_name );
			$method = strtolower( $method );
			
			switch ( $method ) {
				case 'get':
					return $index->getDocument( $endpoint );
				case 'post':
					if ( strpos( $endpoint, '/search' ) !== false ) {
						return $index->search( $body['q'] ?? '', $body );
					}
					return $index->addDocuments( $body );
				case 'put':
					return $index->updateDocuments( $body );
				case 'delete':
					if ( strpos( $endpoint, '/documents/' ) !== false ) {
						$doc_id = basename( $endpoint );
						return $index->deleteDocument( $doc_id );
					}
					return $index->deleteAllDocuments();
			}
		} catch ( Exception $e ) {
			return new WP_Error( 'meilisearch_error', $e->getMessage() );
		}
	}
	
	public function search( $query, $options = array() ) {
		$params = array(
			'q' => $query,
			'limit' => $options['limit'] ?? 20,
			'offset' => $options['offset'] ?? 0,
			'attributesToRetrieve' => $options['attributes'] ?? [ '*' ],
			'filter' => $options['filter'] ?? '',
			'sort' => $options['sort'] ?? [],
			'facets' => $options['facets'] ?? [],
			'attributesToHighlight' => $options['highlight'] ?? [],
			'attributesToCrop' => $options['crop'] ?? [],
			'cropLength' => $options['crop_length'] ?? 200,
			'showMatchesPosition' => true,
			'matchingStrategy' => $options['matching_strategy'] ?? 'last',
		);
		
		if ( ! empty( $options['attributes_to_search_on'] ) ) {
			$params['attributesToSearchOn'] = $options['attributes_to_search_on'];
		}
		if ( ! empty( $options['vector'] ) ) {
			$params['vector'] = $options['vector'];
			$params['hybrid'] = $options['hybrid'] ?? true;
		}
		
		return $this->request( 'post', '/' . $this->index_name . '/search', $params );
	}
	
	public function addDocuments( $documents ) {
		// Ensure required fields
		foreach ( $documents as &$doc ) {
			if ( ! isset( $doc['id'] ) ) {
				$doc['id'] = wp_generate_uuid4();
			}
			$doc['_created_at'] = time();
			$doc['_updated_at'] = time();
		}
		return $this->request( 'post', '/' . $this->index_name . '/documents', $documents );
	}
	
	public function updateDocuments( $documents ) {
		foreach ( $documents as &$doc ) {
			$doc['_updated_at'] = time();
		}
		return $this->request( 'put', '/' . $this->index_name . '/documents', $documents );
	}
	
	public function deleteDocument( $id ) {
		return $this->request( 'delete', '/' . $this->index_name . '/documents/' . $id );
	}
	
	public function deleteAllDocuments() {
		return $this->request( 'delete', '/' . $this->index_name . '/documents' );
	}
	
	public function getIndexStats() {
		return $this->request( 'get', '/' . $this->index_name . '/stats' );
	}
	
	public function updateSettings( $settings ) {
		return $this->request( 'patch', '/' . $this->index_name . '/settings', $settings );
	}
	
	public function getSettings() {
		return $this->request( 'get', '/' . $this->index_name . '/settings' );
	}
	
	public function createIndex( $index_name = null, $options = array() ) {
		$name = $index_name ?? $this->index_name;
		return $this->request( 'post', '/indexes', array_merge( array( 'uid' => $name, 'primaryKey' => 'id' ), $options ) );
	}
	
	public function deleteIndex( $index_name = null ) {
		$name = $index_name ?? $this->index_name;
		return $this->request( 'delete', '/indexes/' . $name );
	}
	
	public function getIndexes() {
		return $this->request( 'get', '/indexes' );
	}
	
	// Synonyms
	public function getSynonyms() {
		return $this->request( 'get', '/' . $this->index_name . '/synonyms' );
	}
	
	public function updateSynonyms( $synonyms ) {
		return $this->request( 'put', '/' . $this->index_name . '/synonyms', $synonyms );
	}
	
	// Stop words
	public function getStopWords() {
		return $this->request( 'get', '/' . $this->index_name . '/stop-words' );
	}
	
	public function updateStopWords( $stop_words ) {
		return $this->request( 'put', '/' . $this->index_name . '/stop-words', $stop_words );
	}
	
	// Ranking rules
	public function getRankingRules() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/ranking-rules' );
	}

	public function updateRankingRules( $rules ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/ranking-rules', $rules );
	}
	
	// Faceted search configuration
	public function getFilterableAttributes() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/filterable-attributes' );
	}

	public function updateFilterableAttributes( $attributes ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/filterable-attributes', $attributes );
	}
	
	public function getSortableAttributes() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/sortable-attributes' );
	}

	public function updateSortableAttributes( $attributes ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/sortable-attributes', $attributes );
	}
	
	public function getSearchableAttributes() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/searchable-attributes' );
	}

	public function updateSearchableAttributes( $attributes ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/searchable-attributes', $attributes );
	}
	
	// Distinct attribute (for deduplication)
	public function getDistinctAttribute() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/distinct-attribute' );
	}

	public function updateDistinctAttribute( $attribute ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/distinct-attribute', array( 'distinctAttribute' => $attribute ) );
	}
	
	// Typo tolerance
	public function getTypoTolerance() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/typo-tolerance' );
	}

	public function updateTypoTolerance( $settings ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/typo-tolerance', $settings );
	}
	
	// Pagination settings
	public function getPagination() {
		return $this->request( 'get', '/' . $this->index_name . '/settings/pagination' );
	}

	public function updatePagination( $settings ) {
		return $this->request( 'put', '/' . $this->index_name . '/settings/pagination', $settings );
	}
}

/**
 * Search Indexer - indexes WooCommerce products
 */
function pca_search_index_product( $product_id ) {
	if ( ! class_exists( 'WooCommerce' ) ) { return false; }
	
	$product = wc_get_product( $product_id );
	if ( ! $product ) { return false; }
	
	$settings = pca_search_get_settings();
	$client = new PCA_Search_Meilisearch( $settings );
	
	$document = pca_search_prepare_product_document( $product );
	return $client->addDocuments( array( $document ) );
}

function pca_search_prepare_product_document( $product ) {
	$categories = array();
	foreach ( $product->get_category_ids() as $cat_id ) {
		$term = get_term( $cat_id, 'product_cat' );
		if ( $term && ! is_wp_error( $term ) ) {
			$categories[] = array(
				'id' => $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
			);
		}
	}
	
	$tags = array();
	foreach ( $product->get_tag_ids() as $tag_id ) {
		$term = get_term( $tag_id, 'product_tag' );
		if ( $term && ! is_wp_error( $term ) ) {
			$tags[] = array( 'id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
	}
	}
	
	$attributes = array();
	foreach ( $product->get_attributes() as $attr ) {
		$attributes[] = array(
			'name' => $attr->get_name(),
			'slug' => $attr->get_slug(),
			'value' => $attr->get_options(),
			'variation' => $attr->get_variation(),
			'visible' => $attr->get_visible(),
		);
	}
	
	$variations = array();
	if ( $product->is_type( 'variable' ) ) {
		foreach ( $product->get_children() as $var_id ) {
			$variation = wc_get_product( $var_id );
			if ( $variation ) {
				$variations[] = array(
				'id' => $variation->get_id(),
				'sku' => $variation->get_sku(),
				'price' => (float) $variation->get_price(),
				'sale_price' => $variation->get_sale_price() ? (float) $variation->get_sale_price() : null,
				'attributes' => $variation->get_variation_attributes(),
				'in_stock' => $variation->is_in_stock(),
				'stock_quantity' => $variation->get_stock_quantity(),
			);
			}
		}
	}
	
	$images = array();
	if ( $product->get_image_id() ) {
		$images[] = array(
			'url' => wp_get_attachment_url( $product->get_image_id() ),
			'alt' => get_post_meta( $product->get_image_id(), '_wp_attachment_image_alt', true ),
		);
	}
	foreach ( $product->get_gallery_image_ids() as $img_id ) {
		$images[] = array(
			'url' => wp_get_attachment_url( $img_id ),
			'alt' => get_post_meta( $img_id, '_wp_attachment_image_alt', true ),
		);
	}
	
	$attributes_data = array();
	foreach ( $product->get_attributes() as $attr ) {
		$attributes_data[] = array(
			'name' => $attr->get_name(),
			'slug' => $attr->get_slug(),
			'values' => $attr->get_options(),
			'variation' => $attr->get_variation(),
			'visible' => $attr->get_visible(),
		);
	}
	
	$doc = array(
		'id' => (string) $product->get_id(),
		'sku' => $product->get_sku(),
		'name' => $product->get_name(),
		'description' => wp_strip_all_tags( $product->get_description() ),
		'short_description' => wp_strip_all_tags( $product->get_short_description() ),
		'price' => (float) $product->get_price(),
		'sale_price' => $product->get_sale_price() ? (float) $product->get_sale_price() : null,
		'on_sale' => $product->is_on_sale(),
		'in_stock' => $product->is_in_stock(),
		'stock_quantity' => $product->get_stock_quantity(),
		'manage_stock' => $product->managing_stock(),
		'weight' => (float) $product->get_weight(),
		'dimensions' => array(
			'length' => (float) $product->get_length(),
			'width' => (float) $product->get_width(),
			'height' => (float) $product->get_height(),
		),
		'categories' => $categories,
		'tags' => $tags,
		'attributes' => $attributes_data,
		'variations' => $variations,
		'images' => $images,
		'featured_image' => $product->get_image_id() ? array(
			'url' => wp_get_attachment_url( $product->get_image_id() ),
			'alt' => get_post_meta( $product->get_image_id(), '_wp_attachment_image_alt', true ),
		) : null,
		'gallery_images' => $images,
		'permalink' => $product->get_permalink(),
		'type' => $product->get_type(),
		'status' => $product->get_status(),
		'featured' => $product->is_featured(),
		'rating' => $product->get_average_rating(),
		'review_count' => $product->get_review_count(),
		'total_sales' => $product->get_total_sales(),
		'created_at' => $product->get_date_created() ? $product->get_date_created()->getTimestamp() : 0,
		'updated_at' => $product->get_date_modified() ? $product->get_date_modified()->getTimestamp() : 0,
		// AI/Autonomy fields
		'autonomy_price' => get_post_meta( $product->get_id(), '_pca_autonomy_price', true ) ?: null,
		'contract_price' => function_exists( 'pca_b2b_get_contract_price' ) ? pca_b2b_get_contract_price( $product->get_id(), get_current_user_id() ) : null,
		'volume_pricing' => get_post_meta( $product->get_id(), '_pca_volume_rules', true ) ?: null,
	);
	
	return $doc;
}

/**
 * Bulk index all products
 */
function pca_search_index_all_products() {
	if ( ! class_exists( 'WooCommerce' ) ) { return false; }
	
	$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish', 'return' => 'ids' ) );
	if ( empty( $products ) ) { return array( 'indexed' => 0, 'errors' => 0 ); }
	
	$settings = pca_search_get_settings();
	$client = new PCA_Search_Meilisearch( $settings );
	
	$batch_size = $settings['batch_size'] ?? 100;
	$indexed = 0;
	$errors = 0;
	
	foreach ( array_chunk( $products, $batch_size ) as $chunk ) {
		$documents = array();
		foreach ( $chunk as $product_id ) {
			$product = wc_get_product( $product_id );
			if ( $product ) {
				$documents[] = pca_search_prepare_product_document( $product );
			}
		}
		
		if ( ! empty( $documents ) ) {
			$result = ( new PCA_Search_Meilisearch( pca_search_get_settings() ) )->addDocuments( $documents );
			if ( is_wp_error( $result ) ) {
				$errors += count( $documents );
				pca_log( 'Search indexing error: ' . $result->get_error_message() );
			} else {
				$indexed += count( $documents );
			}
		}
	}
	
	pca_log( "Search indexing completed: {$indexed} indexed, {$errors} errors" );
	return array( 'indexed' => $indexed, 'errors' => $errors );
}

/**
 * Hook into product save/delete
 */
add_action( 'woocommerce_update_product', function( $product_id ) {
	$settings = pca_search_get_settings();
	if ( empty( $settings['auto_index'] ) ) { return; }
	pca_search_index_product( $product_id );
} );

add_action( 'woocommerce_new_product', function( $product_id ) {
	$settings = pca_search_get_settings();
	if ( empty( $settings['auto_index'] ) ) { return; }
	pca_search_index_product( $product_id );
} );

add_action( 'woocommerce_delete_product', function( $product_id ) {
	$settings = pca_search_get_settings();
	if ( empty( $settings['auto_index'] ) ) { return; }
	
	$settings = pca_search_get_settings();
	$client = new PCA_Search_Meilisearch( $settings );
	$client->deleteDocument( (string) $product_id );
} );

/**
 * Search frontend
 */
function pca_search_frontend( $query, $options = array() ) {
	$settings = pca_search_get_settings();
	$client = new PCA_Search_Meilisearch( $settings );
	
	$defaults = array(
		'limit' => 20,
		'offset' => 0,
		'filter' => '',
		'sort' => array(),
		'facets' => array( 'categories', 'tags', 'in_stock', 'on_sale', 'price' ),
		'highlight' => array( 'name', 'description', 'short_description' ),
		'matching_strategy' => 'last',
	);
	$options = array_merge( $defaults, $options );
	
	// Build filter string
	$filters = array();
	if ( ! empty( $options['categories'] ) ) {
		$filters[] = 'categories.id IN ["' . implode( '", "', $options['categories'] ) . '"]';
	}
	if ( ! empty( $options['tags'] ) ) {
		$filters[] = 'tags.id IN ["' . implode( '", "', $options['tags'] ) . '"]';
	}
	if ( isset( $options['in_stock'] ) ) {
		$filters[] = 'in_stock = ' . ( $options['in_stock'] ? 'true' : 'false' );
	}
	if ( isset( $options['on_sale'] ) ) {
		$filters[] = 'on_sale = ' . ( $options['on_sale'] ? 'true' : 'false' );
	}
	if ( isset( $options['price_min'] ) ) {
		$filters[] = 'price >= ' . (float) $options['price_min'];
	}
	if ( isset( $options['price_max'] ) ) {
		$filters[] = 'price <= ' . (float) $options['price_max'];
	}
	if ( ! empty( $options['attributes'] ) ) {
		foreach ( $options['attributes'] as $attr => $values ) {
			$filters[] = 'attributes.' . $attr . ' IN ["' . implode( '", "', $values ) . '"]';
		}
	}
	
	$options['filter'] = implode( ' AND ', $filters );
	
	// Build sort
	if ( ! empty( $options['sort'] ) ) {
		$sort = array();
		foreach ( $options['sort'] as $field => $order ) {
			$sort[] = $field . ':' . $order;
		}
		$options['sort'] = $sort;
	}
	
	return ( new PCA_Search_Meilisearch( pca_search_get_settings() ) )->search( $query, $options );
}

/**
 * Search autocomplete
 */
function pca_search_autocomplete( $query, $limit = 10 ) {
	$settings = pca_search_get_settings();
	$client = new PCA_Search_Meilisearch( $settings );
	
	return $client->search( $query, array(
		'limit' => $limit,
		'attributesToRetrieve' => array( 'id', 'name', 'sku', 'featured_image', 'price', 'categories' ),
		'attributesToHighlight' => array( 'name' ),
		'attributesToSearchOn' => array( 'name', 'sku', 'description' ),
		'matchingStrategy' => 'last',
	) );
}

/**
 * Search suggestions (related searches)
 */
function pca_search_suggestions( $query, $limit = 5 ) {
	// In production, would query search analytics for popular related searches
	// For now, return empty
	return array();
}

/**
 * Search analytics tracking
 */
function pca_search_track( $query, $results_count, $clicked_result_id = null, $user_id = 0 ) {
	$analytics = get_option( 'pca_search_analytics', array() );
	
	$analytics[] = array(
		'id' => wp_generate_uuid4(),
		'query' => sanitize_text_field( $query ),
		'results_count' => absint( $results_count ),
		'clicked_result' => $clicked_result_id ? sanitize_text_field( $clicked_result_id ) : null,
		'user_id' => absint( $user_id ),
		'timestamp' => current_time( 'mysql', 1 ),
		'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
		'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
	);
	
	// Keep last 10000 searches
	if ( count( $analytics ) > 10000 ) {
		$analytics = array_slice( $analytics, -10000 );
	}
	
	update_option( 'pca_search_analytics', $analytics );
}

/**
 * Admin: Search Settings
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Advanced Search',
		'Advanced Search',
		'manage_options',
		'pca-search',
		'pca_search_page',
		'dashicons-search',
		19
	);

	add_submenu_page( 'pca-search', 'Index Management', 'Index Management', 'manage_options', 'pca-search-index', 'pca_search_index_page' );
	add_submenu_page( 'pca-search', 'Synonyms', 'Synonyms', 'manage_options', 'pca-search-synonyms', 'pca_search_synonyms_page' );
	add_submenu_page( 'pca-search', 'Stop Words', 'Stop Words', 'manage_options', 'pca-search-stopwords', 'pca_search_stopwords_page' );
	add_submenu_page( 'pca-search', 'Ranking Rules', 'Ranking Rules', 'manage_options', 'pca-search-ranking', 'pca_search_ranking_page' );
	add_submenu_page( 'pca-search', 'Analytics', 'Analytics', 'manage_options', 'pca-search-analytics', 'pca_search_analytics_page' );
	add_submenu_page( 'pca-search', 'Settings', 'Settings', 'manage_options', 'pca-search-settings', 'pca_search_settings_page' );
} );

function pca_search_page() {
	pca_search_settings_page();
}

function pca_search_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_search_get_settings();
	
	if ( isset( $_POST['pca_search_save'] ) ) {
		check_admin_referer( 'pca_search_settings' );
		
		$new = array(
			'host' => esc_url_raw( $_POST['host'] ),
			'api_key' => sanitize_text_field( $_POST['api_key'] ),
			'index_name' => sanitize_key( $_POST['index_name'] ),
			'auto_index' => ! empty( $_POST['auto_index'] ),
			'batch_size' => absint( $_POST['batch_size'] ),
			'searchable_attributes' => array_map( 'trim', explode( "\n", $_POST['searchable_attributes'] ) ),
			'filterable_attributes' => array_map( 'trim', explode( "\n", $_POST['filterable_attributes'] ) ),
			'sortable_attributes' => array_map( 'trim', explode( "\n", $_POST['sortable_attributes'] ) ),
			'ranking_rules' => array_map( 'trim', explode( "\n", $_POST['ranking_rules'] ) ),
			'typo_tolerance' => array(
				'enabled' => ! empty( $_POST['typo_enabled'] ),
				'min_word_size_for_typos' => absint( $_POST['typo_min_size'] ),
				'one_typo' => absint( $_POST['typo_one'] ),
				'two_typos' => absint( $_POST['typo_two'] ),
			),
			'pagination' => array(
				'max_total_hits' => absint( $_POST['max_hits'] ),
			),
		);
		
		pca_search_save_settings( $new );
		echo '<div class="notice notice-success"><p>Search settings saved.</p></div>';
		$settings = pca_search_get_settings();
	}
	
	if ( isset( $_POST['pca_search_test'] ) ) {
		check_admin_referer( 'pca_search_settings' );
		$client = new PCA_Search_Meilisearch( $settings );
		$health = $client->getIndexStats();
		if ( is_wp_error( $health ) ) {
			echo '<div class="notice notice-error"><p>' . $health->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Meilisearch connection successful! Documents: ' . ( $health['numberOfDocuments'] ?? 0 ) . '</p></div>';
		}
	}
	
	if ( isset( $_POST['pca_search_reindex'] ) ) {
		check_admin_referer( 'pca_search_settings' );
		$result = pca_search_index_all_products();
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error"><p>' . $result->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Reindexing completed: ' . $result['indexed'] . ' products indexed, ' . $result['errors'] . ' errors.</p></div>';
		}
	}
	
	// Test search
	if ( isset( $_POST['pca_search_test_query'] ) ) {
		check_admin_referer( 'pca_search_settings' );
		$query = sanitize_text_field( $_POST['test_query'] );
		$results = pca_search_frontend( $query );
		if ( is_wp_error( $results ) ) {
			echo '<div class="notice notice-error"><p>' . $results->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Found ' . ( $results['estimatedTotalHits'] ?? count( $results['hits'] ?? array() ) ) . ' results for "' . esc_html( $query ) . '".</p></div>';
		}
	}
	?>
	<div class="wrap pca-search-wrap">
		<h1>Advanced Search (Meilisearch)</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_search_settings' ); ?><input type="hidden" name="pca_search_save" value="1">
		
			<h2>Meilisearch Connection</h2>
			<table class="form-table">
				<tr><th><label for="host">Host</label></th><td><input type="url" name="host" id="host" class="regular-text" value="<?php echo esc_attr( $settings['host'] ); " placeholder="http://localhost:7700"></td></tr>
				<tr><th><label for="api_key">API Key (optional)</label></th><td><input type="password" name="api_key" class="regular-text" value="<?php echo esc_attr( $settings['api_key'] ); " autocomplete="off"></td></tr>
				<tr><th><label for="index_name">Index Name</label></th><td><input type="text" name="index_name" id="index_name" class="regular-text" value="<?php echo esc_attr( $settings['index_name'] ); " placeholder="products"></td></tr>
			</table>
		
			<h2>Indexing</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="auto_index">Auto-index on product save</label></th><td><input type="checkbox" name="auto_index" id="auto_index" value="1" <?php checked( $settings['auto_index'] ); ?>></td></tr>
				<tr><th><label for="batch_size">Batch Size</label></th><td><input type="number" name="batch_size" id="batch_size" value="<?php echo absint( $settings['batch_size'] ); " min="10" max="1000"></td></tr>
			</table>
		
			<h2>Searchable Attributes (priority order)</h2>
			<textarea name="searchable_attributes" rows="6" class="large-text code" placeholder="name
sku
short_description
description
categories.name
tags.name
attributes.name
attributes.values"><?php echo esc_textarea( implode( "\n", $settings['searchable_attributes'] ?? array( 'name', 'sku', 'short_description', 'description', 'categories.name', 'tags.name' ) ) ); ?></textarea>
			<p class="description">Order matters - first attributes have higher priority.</p>
		
			<h2>Filterable Attributes</h2>
			<textarea name="filterable_attributes" rows="6" class="large-text code" placeholder="categories.id
tags.id
in_stock
on_sale
price
categories.name
attributes.name
attributes.values
brand"><?php echo esc_textarea( implode( "\n", $settings['filterable_attributes'] ?? array( 'categories.id', 'tags.id', 'in_stock', 'on_sale', 'price' ) ) ); ?></textarea>
			<p class="description">Attributes that can be used for filtering.</p>
		
			<h2>Sortable Attributes</h2>
			<textarea name="sortable_attributes" rows="4" class="large-text code" placeholder="price
created_at
updated_at
total_sales
rating
review_count
name"><?php echo esc_textarea( implode( "\n", $settings['sortable_attributes'] ?? array( 'price', 'created_at', 'total_sales', 'rating', 'name' ) ) ); ?></textarea>
			<p class="description">Attributes that can be used for sorting.</p>
		
			<h2>Ranking Rules (priority order)</h2>
			<textarea name="ranking_rules" rows="6" class="large-text code" placeholder="words
typo
proximity
attribute
sort
exactness
custom.desc(total_sales)
custom.desc(rating)"><?php echo esc_textarea( implode( "\n", $settings['ranking_rules'] ?? array( 'words', 'typo', 'proximity', 'attribute', 'sort', 'exactness' ) ) ); ?></textarea>
			<p class="description">Order defines ranking priority. Custom rules: custom.asc/desc(attribute).</p>
		
			<h2>Typo Tolerance</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="typo_enabled">Enable Typo Tolerance</label></th><td><input type="checkbox" name="typo_enabled" id="typo_enabled" value="1" <?php checked( $settings['typo_tolerance']['enabled'] ?? true ); ?>></td></tr>
				<tr><th><label for="typo_min_size">Min Word Size for Typos</label></th><td><input type="number" name="typo_min_size" id="typo_min_size" value="<?php echo absint( $settings['typo_tolerance']['min_word_size_for_typos'] ?? 5 ); " min="1"></td></tr>
				<tr><th><label for="typo_one">One Typo (word length)</label></th><td><input type="number" name="typo_one" id="typo_one" value="<?php echo absint( $settings['typo_tolerance']['one_typo'] ?? 8 ); " min="1"></td></tr>
				<tr><th><label for="typo_two">Two Typos (word length)</label></th><td><input type="number" name="typo_two" id="typo_two" value="<?php echo absint( $settings['typo_tolerance']['two_typos'] ?? 10 ); " min="1"></td></tr>
			</table>
		
			<h2>Pagination</h2>
			<table class="form-table">
				<tr><th><label for="max_hits">Max Total Hits</label></th><td><input type="number" name="max_hits" id="max_hits" value="<?php echo absint( $settings['pagination']['max_total_hits'] ?? 1000 ); " min="100"></td></tr>
			</table>
		
			<?php submit_button( 'Save Settings' ); ?>
			<input type="submit" name="pca_search_test" class="button button-secondary" value="Test Connection" <?php wp_nonce_field( 'pca_search_settings' ); ?>>
			<input type="submit" name="pca_search_reindex" class="button button-primary" value="Full Reindex" <?php wp_nonce_field( 'pca_search_settings' ); ?>>
		</form>
		
		<hr>
		
		<h2>Test Search</h2>
		<form method="post" style="display:flex;gap:8px;align-items:end;">
			<?php wp_nonce_field( 'pca_search_settings' ); ?><input type="hidden" name="pca_search_test_query" value="1">
			<input type="text" name="test_query" class="regular-text" placeholder="Search query..." style="flex:1;">
			<input type="submit" name="pca_search_test_query" class="button button-secondary" value="Search">
		</form>
		
		<?php if ( isset( $_POST['pca_search_test_query'] ) && ! is_wp_error( $results ) ) : ?>
		<div style="margin-top:20px;">
			<h3>Results for "<?php echo esc_html( $_POST['test_query'] ); ?>"</h3>
			<pre style="background:#f6f7f7;padding:16px;max-height:400px;overflow:auto;"><?php echo esc_html( wp_json_encode( $results, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE ) ); ?></pre>
		</div>
		<?php endif; ?>
	</div>
	<?php
}

function pca_search_get_settings() {
	return get_option( 'pca_search_settings', array(
		'host' => 'http://localhost:7700',
		'api_key' => '',
		'index_name' => 'products',
		'auto_index' => true,
		'batch_size' => 100,
		'searchable_attributes' => array( 'name', 'sku', 'short_description', 'description', 'categories.name', 'tags.name', 'attributes.name', 'attributes.values' ),
		'filterable_attributes' => array( 'categories.id', 'tags.id', 'in_stock', 'on_sale', 'price', 'categories.name', 'attributes.name', 'attributes.values', 'brand' ),
		'sortable_attributes' => array( 'price', 'created_at', 'updated_at', 'total_sales', 'rating', 'review_count', 'name' ),
		'ranking_rules' => array( 'words', 'typo', 'proximity', 'attribute', 'sort', 'exactness', 'custom.desc(total_sales)', 'custom.desc(rating)' ),
		'typo_tolerance' => array( 'enabled' => true, 'min_word_size_for_typos' => 5, 'one_typo' => 8, 'two_typos' => 10 ),
		'pagination' => array( 'max_total_hits' => 1000 ),
	) );
}

function pca_search_save_settings( $settings ) {
	return update_option( 'pca_search_settings', $settings );
}

/**
 * REST API for Search
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/search', array(
		'methods'  => 'GET',
		'callback' => function( $req ) {
			$query = sanitize_text_field( $req->get_param( 'q' ) ?? '' );
			if ( empty( $query ) ) { return array( 'hits' => array(), 'estimatedTotalHits' => 0, 'query' => '' ); }
			
			$options = array(
				'limit' => absint( $req->get_param( 'limit' ) ?? 20 ),
				'offset' => absint( $req->get_param( 'offset' ) ?? 0 ),
				'sort' => $req->get_param( 'sort' ) ? json_decode( $req->get_param( 'sort' ), true ) : array(),
			);
			
			// Filters
			$filters = array();
			if ( $req->get_param( 'categories' ) ) { $filters[] = 'categories.id IN ["' . implode( '", "', explode( ',', $req->get_param( 'categories' ) ) ) . '"]'; }
			if ( $req->get_param( 'tags' ) ) { $filters[] = 'tags.id IN ["' . implode( '", "', explode( ',', $req->get_param( 'tags' ) ) ) . '"]'; }
			if ( $req->get_param( 'in_stock' ) !== null ) { $filters[] = 'in_stock = ' . ( $req->get_param( 'in_stock' ) ? 'true' : 'false' ); }
			if ( $req->get_param( 'on_sale' ) !== null ) { $filters[] = 'on_sale = ' . ( $req->get_param( 'on_sale' ) ? 'true' : 'false' ); }
			if ( $req->get_param( 'price_min' ) ) { $filters[] = 'price >= ' . (float) $req->get_param( 'price_min' ); }
			if ( $req->get_param( 'price_max' ) ) { $filters[] = 'price <= ' . (float) $req->get_param( 'price_max' ); }
			$options['filter'] = implode( ' AND ', $filters );
			
			return pca_search_frontend( $query, $options );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/search/autocomplete', array(
		'methods'  => 'GET',
		'callback' => function( $req ) {
			$query = sanitize_text_field( $req->get_param( 'q' ) ?? '' );
			$limit = absint( $req->get_param( 'limit' ) ?? 10 );
			if ( strlen( $query ) < 2 ) { return array( 'suggestions' => array() ); }
			return pca_search_autocomplete( $query, $limit );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/search/suggestions', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_search_suggestions( $req->get_param( 'q' ) ?? '', absint( $req->get_param( 'limit' ) ?? 5 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/search/analytics', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return get_option( 'pca_search_analytics', array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/search/index', array(
		'methods'  => 'POST',
		'callback' => function() { return pca_search_index_all_products(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/search/index/(?P<id>\d+)', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_search_index_product( absint( $req->get_param( 'id' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/search/index/(?P<id>\d+)', array(
		'methods'  => 'DELETE',
		'callback' => function( $req ) { $client = new PCA_Search_Meilisearch( pca_search_get_settings() ); return $client->deleteDocument( (string) absint( $req->get_param( 'id' ) ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'search' ); },
	));
} );
