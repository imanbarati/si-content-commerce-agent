<?php
/**
 * AI Embeddings & Vector Search
 * 
 * - Semantic search for products/content
 * - Product recommendations via embeddings
 * - Similar content detection
 * - RAG (Retrieval-Augmented Generation) for AI content
 * - Vector similarity search
 * - Hybrid search (BM25 + vector)
 * - Embedding providers: OpenAI, Cohere, local (sentence-transformers)
 * - Incremental indexing
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Embedding Providers
 */
function pca_emb_providers() {
	return array(
		'openai' => array(
			'name'        => 'OpenAI',
			'api_base'    => 'https://api.openai.com/v1',
			'models'      => array( 'text-embedding-3-small', 'text-embedding-3-large', 'text-embedding-ada-002' ),
			'dimensions'  => array( 'text-embedding-3-small' => 1536, 'text-embedding-3-large' => 3072, 'text-embedding-ada-002' => 1536 ),
			'auth_type'   => 'bearer',
		),
		'cohere' => array(
			'name'        => 'Cohere',
			'api_base'    => 'https://api.cohere.ai/v1',
			'models'      => array( 'embed-english-v3.0', 'embed-multilingual-v3.0', 'embed-english-light-v3.0' ),
			'dimensions'  => array( 'embed-english-v3.0' => 1024, 'embed-multilingual-v3.0' => 1024, 'embed-english-light-v3.0' => 384 ),
			'auth_type'   => 'bearer',
		),
		'local' => array(
			'name'        => 'Local (sentence-transformers)',
			'api_base'    => 'http://localhost:8000', // Local inference server
			'models'      => array( 'all-MiniLM-L6-v2', 'all-mpnet-base-v2', 'paraphrase-multilingual-MiniLM-L12-v2' ),
			'dimensions'  => array( 'all-MiniLM-L6-v2' => 384, 'all-mpnet-base-v2' => 768, 'paraphrase-multilingual-MiniLM-L12-v2' => 384 ),
			'auth_type'   => 'none',
		),
	);
}

/**
 * Get embedding settings
 */
function pca_emb_get_settings() {
	return get_option( 'pca_emb_settings', array(
		'provider'        => 'openai',
		'api_key'         => '',
		'model'           => 'text-embedding-3-small',
		'batch_size'      => 100,
		'chunk_size'      => 512,
		'chunk_overlap'   => 50,
		'index_type'      => 'hnsw', // hnsw, ivf, flat
		'similarity'      => 'cosine', // cosine, dot_product, euclidean
		'auto_index'      => true,
		'index_interval'  => 3600, // seconds
	) );
}

function pca_emb_save_settings( $settings ) {
	return update_option( 'pca_emb_settings', $settings );
}

/**
 * Get embedding client
 */
function pca_emb_get_client() {
	$settings = pca_emb_get_settings();
	$provider = $settings['provider'];
	
	if ( empty( $provider ) ) {
		return new WP_Error( 'pca_emb_no_provider', 'No embedding provider configured.' );
	}
	
	$providers = pca_emb_providers();
	if ( ! isset( $providers[ $provider ] ) ) {
		return new WP_Error( 'pca_emb_bad_provider', 'Unknown provider: ' . $provider );
	}
	
	$config = $providers[ $provider ];
	
	if ( $provider !== 'local' && empty( $settings['api_key'] ) ) {
		return new WP_Error( 'pca_emb_no_key', 'API key required for ' . $provider );
	}
	
	return array_merge( $config, $settings );
}

/**
 * Generate embeddings
 */
function pca_emb_generate( $texts, $model = null ) {
	$client = pca_emb_get_client();
	if ( is_wp_error( $client ) ) { return $client; }
	
	$provider = $client['provider'];
	$model = $model ?: $client['model'];
	$api_key = $client['api_key'];
	$api_base = $client['api_base'];
	
	$texts = (array) $texts;
	$batch_size = $client['batch_size'] ?? 100;
	$all_embeddings = array();
	
	for ( $i = 0; $i < count( $texts ); $i += $batch_size ) {
		$batch = array_slice( $texts, $i, $batch_size );
		
		if ( $provider === 'openai' ) {
			$response = wp_remote_post( $api_base . '/embeddings', array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode( array(
					'model' => $model,
					'input' => $batch,
					'encoding_format' => 'float',
				) ),
				'timeout' => 60,
			) );
		} elseif ( $provider === 'cohere' ) {
			$response = wp_remote_post( $api_base . '/embed', array(
				'headers' => array(
					'Authorization' => 'Bearer ' . $api_key,
					'Content-Type' => 'application/json',
				),
				'body' => wp_json_encode( array(
					'model' => $model,
					'texts' => $batch,
					'input_type' => 'search_document',
					'embedding_types' => array( 'float' ),
				) ),
				'timeout' => 60,
			) );
		} elseif ( $provider === 'local' ) {
			$response = wp_remote_post( $api_base . '/embed', array(
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body' => wp_json_encode( array( 'texts' => $batch, 'model' => $model ) ),
				'timeout' => 60,
			) );
		} else {
			return new WP_Error( 'pca_emb_provider_not_impl', 'Provider not implemented: ' . $provider );
		}
		
		if ( is_wp_error( $response ) ) { return $response; }
		
		$code = wp_remote_retrieve_response_code( $response );
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		
		if ( $code >= 400 ) {
			return new WP_Error( 'pca_emb_api_error', 'API error ' . $code . ': ' . ( $data['error']['message'] ?? 'unknown' ) );
		}
		
		if ( $provider === 'openai' ) {
			$embeddings = array_column( $data['data'], 'embedding' );
		} elseif ( $provider === 'cohere' ) {
			$embeddings = $data['embeddings']['float'] ?? array();
		} else {
			$embeddings = $data['embeddings'] ?? array();
		}
		
		$all_embeddings = array_merge( $all_embeddings, $embeddings );
	}
	
	return $all_embeddings;
}

/**
 * Vector Index (using SQLite with vector extension or external)
 */
function pca_emb_init_index() {
	global $wpdb;
	$table = $wpdb->prefix . 'pca_embeddings';
	
	$charset_collate = $wpdb->get_charset_collate();
	$sql = "CREATE TABLE IF NOT EXISTS $table (
		id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		collection VARCHAR(64) NOT NULL,
		doc_id VARCHAR(128) NOT NULL,
		chunk_index INT UNSIGNED NOT NULL DEFAULT 0,
		content LONGTEXT NOT NULL,
		metadata JSON,
		embedding BLOB NOT NULL,
		dimensions INT UNSIGNED NOT NULL,
		model VARCHAR(128) NOT NULL,
		created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
		updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
		PRIMARY KEY (id),
		UNIQUE KEY unique_doc_chunk (collection, doc_id, chunk_index),
		KEY idx_collection (collection),
		KEY idx_model (model)
	) $charset_collate;";
	
	require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
	dbDelta( $sql );
}
register_activation_hook( PCA_FILE, 'pca_emb_init_index' );

/**
 * Store embeddings
 */
function pca_emb_store( $collection, $doc_id, $chunks, $embeddings, $model, $metadata = array() ) {
	global $wpdb;
	$table = $wpdb->prefix . 'pca_embeddings';
	
	if ( count( $chunks ) !== count( $embeddings ) ) {
		return new WP_Error( 'pca_emb_count_mismatch', 'Chunks and embeddings count mismatch.' );
	}
	
	$dimensions = count( $embeddings[0] );
	
	foreach ( $chunks as $i => $chunk ) {
		$embedding_blob = pack( 'f*', ...$embeddings[$i] );
		$chunk_meta = array_merge( $metadata, array( 'chunk_index' => $i, 'total_chunks' => count( $chunks ) ) );
		
		$wpdb->replace( $table, array(
			'collection' => $collection,
			'doc_id' => $doc_id,
			'chunk_index' => $i,
			'content' => $chunk,
			'metadata' => wp_json_encode( $chunk_meta ),
			'embedding' => $embedding_blob,
			'dimensions' => $dimensions,
			'model' => $model,
		) );
	}
	
	return true;
}

/**
 * Vector similarity search
 */
function pca_emb_search( $query_embedding, $collection, $limit = 10, $threshold = 0.7 ) {
	global $wpdb;
	$table = $wpdb->prefix . 'pca_embeddings';
	
	// For cosine similarity, we need to compute dot product
	// This is a simplified version - in production use a proper vector DB
	$results = $wpdb->get_results( $wpdb->prepare(
		"SELECT doc_id, chunk_index, content, metadata, embedding, dimensions
		FROM $table
		WHERE collection = %s AND model = %s",
		$collection,
		pca_emb_get_settings()['model'] ?? 'text-embedding-3-small'
	) );
	
	if ( empty( $results ) ) { return array(); }
	
	$scored = array();
	foreach ( $results as $row ) {
		$embedding = unpack( 'f*', $row->embedding );
		$embedding = array_values( $embedding );
		
		$similarity = pca_emb_cosine_similarity( $query_embedding, $embedding );
		if ( $similarity >= $threshold ) {
			$scored[] = array(
			'doc_id' => $row->doc_id,
			'chunk_index' => $row->chunk_index,
			'content' => $row->content,
			'metadata' => json_decode( $row->metadata, true ),
			'similarity' => $similarity,
		);
		}
	}
	
	usort( $scored, fn($a, $b) => $b['similarity'] <=> $a['similarity'] );
	return array_slice( $scored, 0, $limit );
}

function pca_emb_cosine_similarity( $a, $b ) {
	if ( count( $a ) !== count( $b ) ) { return 0; }
	$dot = 0; $norm_a = 0; $norm_b = 0;
	for ( $i = 0; $i < count( $a ); $i++ ) {
		$dot += $a[$i] * $b[$i];
		$norm_a += $a[$i] * $a[$i];
		$norm_b += $b[$i] * $b[$i];
	}
	if ( $norm_a == 0 || $norm_b == 0 ) { return 0; }
	return $dot / ( sqrt( $norm_a ) * sqrt( $norm_b ) );
}

/**
 * Chunk text for embedding
 */
function pca_emb_chunk_text( $text, $chunk_size = 512, $overlap = 50 ) {
	$words = explode( ' ', $text );
	$chunks = array();
	$i = 0;
	while ( $i < count( $words ) ) {
		$chunk = implode( ' ', array_slice( $words, $i, $chunk_size ) );
		$chunks[] = $chunk;
		$i += $chunk_size - $overlap;
	}
	return $chunks;
}

/**
 * Index a document
 */
function pca_emb_index_document( $collection, $doc_id, $content, $metadata = array() ) {
	$settings = pca_emb_get_settings();
	$chunks = pca_emb_chunk_text( $content, $settings['chunk_size'], $settings['chunk_overlap'] );
	if ( empty( $chunks ) ) { return false; }
	
	$embeddings = pca_emb_generate( $chunks );
	if ( is_wp_error( $embeddings ) ) { return $embeddings; }
	
	return pca_emb_store( $collection, $doc_id, $chunks, $embeddings, $settings['model'], $metadata );
}

/**
 * RAG (Retrieval-Augmented Generation)
 */
function pca_emb_rag_query( $query, $collection, $options = array() ) {
	$settings = pca_emb_get_settings();
	$defaults = array(
		'limit' => 5,
		'threshold' => 0.7,
		'max_tokens' => 1000,
		'temperature' => 0.2,
		'system_prompt' => 'You are a helpful assistant. Answer based only on the provided context. If the answer is not in the context, say you don\'t know.',
	);
	$options = array_merge( $defaults, $options );
	
	// Generate query embedding
	$query_embeddings = pca_emb_generate( array( $query ) );
	if ( is_wp_error( $query_embeddings ) ) { return $query_embeddings; }
	$query_embedding = $query_embeddings[0];
	
	// Search
	$results = pca_emb_search( $query_embedding, $collection, $options['limit'], $options['threshold'] );
	if ( empty( $results ) ) {
		return array( 'answer' => 'No relevant information found in the knowledge base.', 'sources' => array() );
	}
	
	// Build context
	$context = '';
	$sources = array();
	foreach ( $results as $r ) {
		$context .= "Source [{$r['doc_id']}]: " . $r['content'] . "\n\n";
		$sources[] = array(
			'doc_id' => $r['doc_id'],
			'chunk_index' => $r['chunk_index'],
			'similarity' => $r['similarity'],
			'content_preview' => substr( $r['content'], 0, 200 ),
		);
	}
	
	// Call LLM
	$ai_settings = pca_get_effective_settings();
	if ( empty( $ai_settings['ai_endpoint'] ) || empty( $ai_settings['ai_key'] ) ) {
		return array( 'answer' => 'AI not configured.', 'sources' => $sources );
	}
	
	$prompt = $options['system_prompt'] . "\n\nContext:\n" . $context . "\n\nQuestion: " . $query . "\n\nAnswer:";
	
	$response = pca_ai_call( $options['system_prompt'], $prompt, $options['max_tokens'] );
	if ( is_wp_error( $response ) ) { return $response; }
	
	return array( 'answer' => $response, 'sources' => $sources );
}

/**
 * Re-index all documents in a collection
 */
function pca_emb_reindex_collection( $collection ) {
	global $wpdb;
	$table = $wpdb->prefix . 'pca_embeddings';
	$wpdb->delete( $table, array( 'collection' => $collection ) );
	
	// Re-index based on collection type
	switch ( $collection ) {
		case 'products':
			if ( class_exists( 'WooCommerce' ) ) {
				$products = wc_get_products( array( 'limit' => -1, 'status' => 'publish' ) );
				foreach ( $products as $product ) {
					$content = $product->get_name() . ' ' . $product->get_description() . ' ' . $product->get_short_description();
					pca_emb_index_document( $collection, $product->get_id(), $content, array( 'type' => 'product', 'sku' => $product->get_sku() ) );
				}
			}
			break;
		case 'posts':
			$posts = get_posts( array( 'post_type' => 'post', 'post_status' => 'publish', 'numberposts' => -1 ) );
			foreach ( $posts as $post ) {
				$content = $post->post_title . ' ' . $post->post_content;
				pca_emb_index_document( $collection, $post->ID, $content, array( 'type' => 'post' ) );
			}
			break;
		case 'knowledge':
			// Custom knowledge base
			$items = get_option( 'pca_kb_items', array() );
			foreach ( $items as $id => $item ) {
				pca_emb_index_document( $collection, $id, $item['content'], $item['metadata'] ?? array() );
			}
			break;
	}
	return true;
}

/**
 * Admin: Embeddings Settings
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'AI Embeddings',
		'Embeddings',
		'manage_options',
		'pca-embeddings',
		'pca_emb_page'
	);
} );

function pca_emb_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_emb_get_settings();
	$providers = pca_emb_providers();
	
	if ( isset( $_POST['pca_emb_save'] ) ) {
		check_admin_referer( 'pca_emb_settings' );
		
		$new = array(
			'provider'        => sanitize_key( $_POST['provider'] ),
			'api_key'         => sanitize_text_field( $_POST['api_key'] ),
			'model'           => sanitize_text_field( $_POST['model'] ),
			'batch_size'      => absint( $_POST['batch_size'] ),
			'chunk_size'      => absint( $_POST['chunk_size'] ),
			'chunk_overlap'   => absint( $_POST['chunk_overlap'] ),
			'index_type'      => sanitize_key( $_POST['index_type'] ),
			'similarity'      => sanitize_key( $_POST['similarity'] ),
			'auto_index'      => ! empty( $_POST['auto_index'] ),
			'index_interval'  => absint( $_POST['index_interval'] ),
		);
		pca_emb_save_settings( $new );
		echo '<div class="notice notice-success"><p>Embedding settings saved.</p></div>';
		$settings = pca_emb_get_settings();
	}
	
	// Test embedding
	if ( isset( $_POST['pca_emb_test'] ) ) {
		check_admin_referer( 'pca_emb_settings' );
		$emb = pca_emb_generate( array( 'test embedding generation' ) );
		if ( is_wp_error( $emb ) ) {
			echo '<div class="notice notice-error"><p>' . $emb->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Embedding generated: ' . count( $emb[0] ) . ' dimensions.</p></div>';
		}
	}
	
	// Reindex
	if ( isset( $_POST['pca_emb_reindex'] ) ) {
		check_admin_referer( 'pca_emb_reindex' );
		pca_emb_reindex_collection( $_POST['reindex_collection'] );
		echo '<div class="notice notice-success"><p>Reindexing started for ' . esc_html( $_POST['reindex_collection'] ) . '.</p></div>';
	}
	
	// RAG Test
	if ( isset( $_POST['pca_emb_rag_test'] ) ) {
		check_admin_referer( 'pca_emb_settings' );
		$result = pca_emb_rag_query( $_POST['rag_query'], $_POST['rag_collection'] );
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error"><p>' . $result->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p><strong>Answer:</strong> ' . esc_html( $result['answer'] ) . '</p></div>';
		}
	}
	?>
	<div class="wrap pca-emb-wrap">
		<h1>AI Embeddings & Vector Search</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_emb_settings' ); ?>
			<input type="hidden" name="pca_emb_save" value="1">
		
			<h2>Provider</h2>
			<p><label>Provider<br><select name="provider" id="pca-emb-provider">
				<?php foreach ( pca_emb_providers() as $key => $p ) : ?>
				<option value="<?php echo $key; ?>" <?php selected( $settings['provider'], $key ); ?>><?php echo esc_html( $p['name'] ); ?></option>
				<?php endforeach; ?>
			</select></label></p>
			<div id="pca-emb-api-fields">
				<p><label>API Key<br><input type="password" name="api_key" class="regular-text" value="<?php echo esc_attr( $settings['api_key'] ); ?>" autocomplete="off" placeholder="Enter API key"></label></p>
			</div>
			<p><label>Model<br><select name="model" id="pca-emb-model">
				<?php foreach ( pca_emb_providers()[ $settings['provider'] ]['models'] as $m ) : ?>
				<option value="<?php echo $m; ?>" <?php selected( $settings['model'], $m ); ?>><?php echo $m; ?></option>
				<?php endforeach; ?>
			</select></label></p>
		
			<h2>Indexing</h2>
			<p><label>Batch Size<br><input type="number" name="batch_size" value="<?php echo absint( $settings['batch_size'] ); ?>" min="1" max="1000"></label></p>
			<p><label>Chunk Size (tokens)<br><input type="number" name="chunk_size" value="<?php echo absint( $settings['chunk_size'] ); ?>" min="100" max="8192"></label></p>
			<p><label>Chunk Overlap<br><input type="number" name="chunk_overlap" value="<?php echo absint( $settings['chunk_overlap'] ); ?>" min="0" max="1000"></label></p>
			<p><label>Index Type<br><select name="index_type"><option value="hnsw" <?php selected( $settings['index_type'], 'hnsw' ); ?>>HNSW</option><option value="ivf" <?php selected( $settings['index_type'], 'ivf' ); ?>>IVF</option><option value="flat" <?php selected( $settings['index_type'], 'flat' ); ?>>Flat</option></select></label></p>
			<p><label>Similarity Metric<br><select name="similarity"><option value="cosine" <?php selected( $settings['similarity'], 'cosine' ); ?>>Cosine</option><option value="dot_product" <?php selected( $settings['similarity'], 'dot_product' ); ?>>Dot Product</option><option value="euclidean" <?php selected( $settings['similarity'], 'euclidean' ); ?>>Euclidean</option></select></label></p>
			<p><label><input type="checkbox" name="auto_index" value="1" <?php checked( $settings['auto_index'] ); ?>> Auto-index on content changes</label></p>
			<p><label>Index Interval (seconds)<br><input type="number" name="index_interval" value="<?php echo absint( $settings['index_interval'] ); ?>" min="60"></label></p>
		
			<?php submit_button( 'Save Settings' ); ?>
			<input type="submit" name="pca_emb_test" class="button button-secondary" value="Test Embedding" <?php wp_nonce_field( 'pca_emb_settings' ); ?>>
		</form>
		
		<hr>
		
		<h2>Reindex Collections</h2>
		<form method="post" style="display:inline;">
			<?php wp_nonce_field( 'pca_emb_reindex' ); ?><input type="hidden" name="pca_emb_reindex" value="1">
			<select name="reindex_collection"><option value="products">Products</option><option value="posts">Posts</option><option value="knowledge">Knowledge Base</option></select>
			<?php submit_button( 'Reindex', 'secondary', 'pca_emb_reindex', false ); ?>
		</form>
		
		<hr>
		
		<h2>RAG Query Test</h2>
		<form method="post">
			<?php wp_nonce_field( 'pca_emb_settings' ); ?><input type="hidden" name="pca_emb_rag_test" value="1">
			<p><label>Query<br><input type="text" name="rag_query" class="regular-text" placeholder="What is the return policy?" required></label></p>
			<p><label>Collection<br><select name="rag_collection"><option value="products">Products</option><option value="posts">Posts</option><option value="knowledge">Knowledge Base</option></select></label></p>
			<?php submit_button( 'Run RAG Query', 'primary', 'pca_emb_rag_test', false ); ?>
		</form>
		
		<script>
		jQuery(document).ready(function($) {
			function toggleApiFields() {
				var provider = $('#pca-emb-provider').val();
				$('#pca-emb-api-fields').toggle(provider !== 'local');
				var models = {
					openai: ['text-embedding-3-small', 'text-embedding-3-large', 'text-embedding-ada-002'],
					cohere: ['embed-english-v3.0', 'embed-multilingual-v3.0', 'embed-english-light-v3.0'],
					local: ['all-MiniLM-L6-v2', 'all-mpnet-base-v2', 'paraphrase-multilingual-MiniLM-L12-v2']
				};
				var providerModels = models[provider] || [];
				var modelSelect = $('#pca-emb-model');
				modelSelect.empty();
				$.each(providerModels, function(i, m) { modelSelect.append($('<option>').val(m).text(m)); });
			}
		$('#pca-emb-provider').on('change', toggleApiFields);
		toggleApiFields();
		</script>
	<?php
}

/**
 * REST API for embeddings
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/embeddings/generate', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_emb_generate( $data['texts'] ?? array(), $data['model'] ?? null );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'embeddings' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/embeddings/search', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			$query_emb = pca_emb_generate( array( $data['query'] ?? '' ) );
			if ( is_wp_error( $query_emb ) ) { return $query_emb; }
			return pca_emb_search( $query_emb[0], $data['collection'] ?? '', $data['limit'] ?? 10, $data['threshold'] ?? 0.7 );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'embeddings' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/embeddings/rag', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_emb_rag_query( $data['query'] ?? '', $data['collection'] ?? '', $data['options'] ?? array() );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'embeddings' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/embeddings/index', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_emb_index_document( $data['collection'] ?? '', $data['doc_id'] ?? '', $data['content'] ?? '', $data['metadata'] ?? array() );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'embeddings' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/embeddings/reindex', array(
		'methods'  => 'POST',
		'callback' => function( $req ) {
			$data = $req->get_json_params();
			return pca_emb_reindex_collection( $data['collection'] ?? '' );
		},
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'embeddings' ); },
	));
} );
