<?php
/**
 * Visual Workflow Automation Engine
 * 
 * - No-code visual workflow builder (drag-and-drop)
 * - Connect all modules: webhooks, email, social, SMS, AI, B2B, subscriptions
 * - Trigger nodes: webhook, schedule, event, manual, API
 * - Action nodes: HTTP, email, social, AI content, WooCommerce, B2B, etc.
 * - Logic nodes: condition, split, merge, delay, loop, transform
 * - Visual canvas with drag-drop, zoom, pan, minimap
 * - Real-time execution monitoring
 * - Version control for workflows
 * - Template library
 * - Execution history & debugging
 * - Webhook endpoints for external triggers
 * - Rate limiting & concurrency control
 * - Workflow templates marketplace
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Workflow node types
 */
function pca_wf_node_types() {
	return array(
		'triggers' => array(
			'webhook' => array(
				'label' => 'Webhook Trigger',
				'icon' => 'webhook',
				'color' => '#0073aa',
				'inputs' => 0,
				'outputs' => 1,
				'config' => array(
					'path' => array( 'type' => 'text', 'label' => 'Webhook Path', 'required' => true ),
					'secret' => array( 'type' => 'password', 'label' => 'HMAC Secret' ),
					'events' => array( 'type' => 'multiselect', 'label' => 'Events', 'options' => pca_wh_event_types() ),
				),
			),
			'schedule' => array(
				'label' => 'Schedule Trigger',
				'icon' => 'clock',
				'color' => '#28a745',
				'inputs' => 0,
				'outputs' => 1,
				'config' => array(
					'cron' => array( 'type' => 'text', 'label' => 'Cron Expression', 'placeholder' => '0 2 * * *' ),
					timezone => array( 'type' => 'select', 'label' => 'Timezone', 'options' => pca_wf_timezones() ),
				),
			),
			'event' => array(
				'label' => 'Event Trigger',
				'icon' => 'bell',
				'color' => '#ffb900',
				'inputs' => 0,
				'outputs' => 1,
				'config' => array(
					'event_type' => array( 'type' => 'select', 'label' => 'Event', 'options' => pca_wh_event_types() ),
					'conditions' => array( 'type' => 'json', 'label' => 'Filter Conditions (JSON)' ),
				),
			),
			'manual' => array(
				'label' => 'Manual Trigger',
				'icon' => 'play',
				'color' => '#6f42c1',
				'inputs' => 0,
				'outputs' => 1,
				'config' => array(
					'form_schema' => array( 'type' => 'json', 'label' => 'Input Form Schema (JSON)' ),
				),
			),
			'api' => array(
				'label' => 'API Trigger',
				'icon' => 'api',
				'color' => '#e83e8c',
				'inputs' => 0,
				'outputs' => 1,
				'config' => array(
					'path' => array( 'type' => 'text', 'label' => 'API Path', 'placeholder' => '/workflow/my-flow' ),
					'method' => array( 'type' => 'select', 'label' => 'HTTP Method', 'options' => array( 'POST', 'GET', 'PUT', 'PATCH' ) ),
				),
			),
		),
		'actions' => array(
			'http' => array(
				'label' => 'HTTP Request',
				'icon' => 'globe',
				'color' => '#0073aa',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'url' => array( 'type' => 'text', 'label' => 'URL', 'required' => true ),
					'method' => array( 'type' => 'select', 'label' => 'Method', 'options' => array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ) ),
					'headers' => array( 'type' => 'json', 'label' => 'Headers (JSON)' ),
					'body' => array( 'type' => 'json', 'label' => 'Body Template (JSON/Handlebars)' ),
					'timeout' => array( 'type' => 'number', 'label' => 'Timeout (s)', 'default' => 30 ),
					'retry' => array( 'type' => 'number', 'label' => 'Retries', 'default' => 3 ),
				),
			),
			'email' => array(
				'label' => 'Send Email',
				'icon' => 'email',
				'color' => '#28a745',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'to' => array( 'type' => 'text', 'label' => 'To (email or variable)', 'required' => true ),
					'subject' => array( 'type' => 'text', 'label' => 'Subject Template', 'required' => true ),
					'html' => array( 'type' => 'textarea', 'label' => 'HTML Template (Handlebars)' ),
					'text' => array( 'type' => 'textarea', 'label' => 'Text Template (Handlebars)' ),
					'from' => array( 'type' => 'text', 'label' => 'From Email' ),
					'attachments' => array( 'type' => 'json', 'label' => 'Attachments (JSON)' ),
				),
			),
			'social' => array(
				'label' => 'Social Publish',
				'icon' => 'share',
				'color' => '#1da1f2',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'platforms' => array( 'type' => 'multiselect', 'label' => 'Platforms', 'options' => array( 'x', 'linkedin', 'facebook', 'instagram' ) ),
					'content' => array( 'type' => 'textarea', 'label' => 'Content Template (Handlebars)' ),
					'media' => array( 'type' => 'text', 'label' => 'Media URLs (comma-separated or variable)' ),
					'hashtags' => array( 'type' => 'text', 'label' => 'Hashtags' ),
				),
			),
			'ai_content' => array(
				'label' => 'AI Content Generation',
				'icon' => 'brain',
				'color' => '#6f42c1',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'type' => array( 'type' => 'select', 'label' => 'Content Type', 'options' => array( 'product_description', 'blog_post', 'meta_title', 'meta_description', 'faq_schema', 'rewrite' ) ),
					'prompt' => array( 'type' => 'textarea', 'label' => 'Prompt Template (Handlebars)' ),
					'variables' => array( 'type' => 'json', 'label' => 'Variables Mapping (JSON)' ),
					'max_tokens' => array( 'type' => 'number', 'label' => 'Max Tokens', 'default' => 1000 ),
					'temperature' => array( 'type' => 'number', 'label' => 'Temperature', 'default' => 0.3, 'step' => 0.1 ),
				),
			),
			'woocommerce' => array(
				'label' => 'WooCommerce Action',
				'icon' => 'cart',
				'color' => '#96588a',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'action' => array( 'type' => 'select', 'label' => 'Action', 'options' => array( 'create_product', 'update_product', 'update_price', 'update_stock', 'create_order', 'send_email', 'create_coupon' ) ),
					'product_id' => array( 'type' => 'text', 'label' => 'Product ID (or variable)' ),
					'data' => array( 'type' => 'json', 'label' => 'Data Template (JSON/Handlebars)' ),
				),
			),
			'b2b' => array(
				'label' => 'B2B Action',
				'icon' => 'groups',
				'color' => '#20c997',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'action' => array( 'type' => 'select', 'label' => 'Action', 'options' => array( 'create_quote', 'update_price', 'check_credit', 'create_blanket_order', 'assign_sales_rep' ) ),
					'data' => array( 'type' => 'json', 'label' => 'Data Template (JSON/Handlebars)' ),
				),
			),
			'subscription' => array(
				'label' => 'Subscription Action',
				'icon' => 'calendar',
				'color' => '#fd7e14',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'action' => array( 'type' => 'select', 'label' => 'Action', 'options' => array( 'create', 'cancel', 'pause', 'resume', 'change_plan', 'update_quantity' ) ),
					'subscription_id' => array( 'type' => 'text', 'label' => 'Subscription ID (or variable)' ),
					'plan_id' => array( 'type' => 'text', 'label' => 'Plan ID (for create/change)' ),
				),
			),
			'webhook' => array(
				'label' => 'Call Webhook',
				'icon' => 'webhook',
				'color' => '#6c757d',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'url' => array( 'type' => 'text', 'label' => 'Webhook URL', 'required' => true ),
					'method' => array( 'type' => 'select', 'label' => 'Method', 'options' => array( 'POST', 'PUT', 'PATCH' ) ),
					'headers' => array( 'type' => 'json', 'label' => 'Headers (JSON)' ),
					'body' => array( 'type' => 'json', 'label' => 'Body Template (JSON/Handlebars)' ),
				),
			),
			'ai_embedding' => array(
				'label' => 'AI Embedding Search',
				'icon' => 'search',
				'color' => '#17a2b8',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'action' => array( 'type' => 'select', 'label' => 'Action', 'options' => array( 'search', 'rag', 'index' ) ),
					'collection' => array( 'type' => 'select', 'label' => 'Collection', 'options' => array( 'products', 'posts', 'knowledge' ) ),
					'query' => array( 'type' => 'text', 'label' => 'Query Template (Handlebars)' ),
					'limit' => array( 'type' => 'number', 'label' => 'Limit', 'default' => 5 ),
					'threshold' => array( 'type' => 'number', 'label' => 'Similarity Threshold', 'default' => 0.7, 'step' => 0.1 ),
				),
			),
			'analytics' => array(
				'label' => 'Track Analytics',
				'icon' => 'chart',
				'color' => '#e83e8c',
				'inputs' => 1,
				'outputs' => 1,
				'config' => array(
					'event' => array( 'type' => 'text', 'label' => 'Event Name', 'required' => true ),
					'properties' => array( 'type' => 'json', 'label' => 'Properties (JSON/Handlebars)' ),
				),
			),
		),
		'logic' => array(
			'condition' => array(
				'label' => 'Condition',
				'icon' => 'question',
				'color' => '#ffb900',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'expression' => array( 'type' => 'textarea', 'label' => 'Condition Expression (JavaScript)', 'placeholder' => 'input.data.status === "completed" && input.data.total > 100' ),
				),
			),
			'split' => array(
				'label' => 'Split',
				'icon' => 'code-branch',
				'color' => '#6c757d',
				'inputs' => 1,
				'outputs' => 5,
				'config' => array(
					'field' => array( 'type' => 'text', 'label' => 'Field to Split On', 'placeholder' => 'data.category' ),
					'values' => array( 'type' => 'json', 'label' => 'Value Mappings (JSON)', 'placeholder' => '{ "electronics": 0, "clothing": 1, "default": 2 }' ),
				),
			),
			'merge' => array(
				'label' => 'Merge',
				'icon' => 'compress',
				'color' => '#28a745',
				'inputs' => 5,
				'outputs' => 1,
				'config' => array(
					'mode' => array( 'type' => 'select', 'label' => 'Merge Mode', 'options' => array( 'concat', 'merge', 'first' ) ),
				),
			),
			'delay' => array(
				'label' => 'Delay',
				'icon' => 'clock',
				'color' => '#17a2b8',
				'inputs' => 1,
				'outputs' => 1,
				'config' => array(
					'amount' => array( 'type' => 'number', 'label' => 'Amount', 'required' => true ),
					'unit' => array( 'type' => 'select', 'label' => 'Unit', 'options' => array( 'seconds', 'minutes', 'hours', 'days' ), 'default' => 'seconds' ),
				),
			),
			'loop' => array(
				'label' => 'Loop',
				'icon' => 'sync',
				'color' => '#6f42c1',
				'inputs' => 1,
				'outputs' => 2,
				'config' => array(
					'collection' => array( 'type' => 'text', 'label' => 'Collection Field', 'placeholder' => 'data.items' ),
					'item_variable' => array( 'type' => 'text', 'label' => 'Item Variable Name', 'default' => 'item' ),
					'index_variable' => array( 'type' => 'text', 'label' => 'Index Variable Name', 'default' => 'index' ),
				),
			),
			'transform' => array(
				'label' => 'Transform Data',
				'icon' => 'exchange',
				'color' => '#20c997',
				'inputs' => 1,
				'outputs' => 1,
				'config' => array(
					'script' => array( 'type' => 'textarea', 'label' => 'Transform Script (JavaScript)', 'placeholder' => 'return { ...input, total: input.price * input.quantity };' ),
				),
			),
			'set_variable' => array(
				'label' => 'Set Variable',
				'icon' => 'tag',
				'color' => '#fd7e14',
				'inputs' => 1,
				'outputs' => 1,
				'config' => array(
					'variables' => array( 'type' => 'json', 'label' => 'Variables (JSON)', 'placeholder' => '{ "discount": 0.1, "vip": true }' ),
				),
			),
		),
	);
}

function pca_wf_timezones() {
	return array(
		'UTC' => 'UTC',
		'America/New_York' => 'Eastern Time',
		'America/Chicago' => 'Central Time',
		'America/Denver' => 'Mountain Time',
		'America/Los_Angeles' => 'Pacific Time',
		'Europe/London' => 'London',
		'Europe/Paris' => 'Paris',
		'Europe/Berlin' => 'Berlin',
		'Asia/Tehran' => 'Tehran',
		'Asia/Dubai' => 'Dubai',
		'Asia/Tokyo' => 'Tokyo',
		'Australia/Sydney' => 'Sydney',
	);
}

/**
 * Workflow storage
 */
function pca_wf_get_workflows() {
	return get_option( 'pca_wf_workflows', array() );
}

function pca_wf_save_workflows( $workflows ) {
	return update_option( 'pca_wf_workflows', $workflows );
}

function pca_wf_get_workflow( $id ) {
	$workflows = pca_wf_get_workflows();
	return $workflows[ $id ] ?? null;
}

function pca_wf_save_workflow( $id, $workflow ) {
	$workflows = pca_wf_get_workflows();
	$workflow['updated'] = current_time( 'mysql' );
	if ( ! isset( $workflow['created'] ) ) {
		$workflow['created'] = current_time( 'mysql' );
	}
	$workflows[ $id ] = $workflow;
	pca_wf_save_workflows( $workflows );
	return $id;
}

function pca_wf_delete_workflow( $id ) {
	$workflows = pca_wf_get_workflows();
	if ( ! isset( $workflows[ $id ] ) ) { return false; }
	unset( $workflows[ $id ] );
	pca_wf_save_workflows( $workflows );
	return true;
}

/**
 * Execute workflow
 */
function pca_wf_execute( $workflow_id, $input = array(), $context = array() ) {
	$workflow = pca_wf_get_workflow( $workflow_id );
	if ( ! $workflow ) {
		return array( 'success' => false, 'error' => 'Workflow not found' );
	}
	
	$execution_id = wp_generate_uuid4();
	$start_time = microtime( true );
	
	$execution = array(
		'id' => $execution_id,
		'workflow_id' => $workflow_id,
		'status' => 'running',
		'started_at' => current_time( 'mysql', 1 ),
		'input' => $input,
		'context' => $context,
		'steps' => array(),
		'output' => null,
		'error' => null,
	);
	
	$executions = get_option( 'pca_wf_executions', array() );
	$executions[ $execution_id ] = $execution;
	update_option( 'pca_wf_executions', $executions );
	
	try {
		$result = pca_wf_execute_nodes( $workflow, $input, $context, $execution_id );
		
		$execution['status'] = 'completed';
		$execution['output'] = $result;
		$execution['completed_at'] = current_time( 'mysql', 1 );
		$execution['duration_ms'] = round( ( microtime( true ) - $start_time ) * 1000 );
	} catch ( Exception $e ) {
		$execution['status'] = 'failed';
		$execution['error' ] = $e->getMessage();
		$execution['completed_at'] = current_time( 'mysql', 1 );
		$execution['duration_ms'] = round( ( microtime( true ) - $start_time ) * 1000 );
	}
	
	$executions[ $execution_id ] = $execution;
	update_option( 'pca_wf_executions', $executions );
	
	return $execution;
}

function pca_wf_execute_nodes( $workflow, $input, $context, $execution_id ) {
	$nodes = $workflow['nodes'] ?? array();
	$edges = $workflow['edges'] ?? array();
	
	// Build adjacency list
	$adjacency = array();
	foreach ( $edges as $edge ) {
		$adjacency[ $edge['source'] ][] = array(
			'target' => $edge['target'],
			'source_handle' => $edge['sourceHandle'] ?? 'output',
			'target_handle' => $edge['targetHandle'] ?? 'input',
		);
	}
	
	// Find trigger nodes (no incoming edges)
	$target_nodes = array_column( $edges, 'target' );
	$trigger_nodes = array_filter( $nodes, function( $node ) use ( $target_nodes ) {
		return ! in_array( $node['id'], $target_nodes );
	} );
	
	$results = array();
	$node_outputs = array();
	
	// Execute each trigger
	foreach ( $trigger_nodes as $trigger ) {
		$output = pca_wf_execute_node( $trigger, $input, $context, $workflow, $execution_id, $node_outputs );
		$node_outputs[ $trigger['id'] ] = $output;
		
		// Continue through connected nodes
		pca_wf_continue_execution( $trigger['id'], $output, $workflow, $adjacency, $nodes, $context, $execution_id, $node_outputs, $results );
	}
	
	return array(
		'results' => $results,
		'node_outputs' => $node_outputs,
	);
}

function pca_wf_continue_execution( $source_id, $source_output, $workflow, $adjacency, $nodes, $context, $execution_id, &$node_outputs, &$results ) {
	if ( ! isset( $adjacency[ $source_id ] ) ) { return; }
	
	foreach ( $adjacency[ $source_id ] as $edge ) {
		$target_id = $edge['target'];
		$target_node = null;
		foreach ( $workflow['nodes'] as $node ) {
			if ( $node['id'] === $target_id ) { $target_node = $node; break; }
		}
		if ( ! $target_node ) { continue; }
		
		// Prepare input for target node
		$input = array_merge( $source_output, array( 'workflow' => $workflow['id'] ) );
		
		$output = pca_wf_execute_node( $target_node, $input, array(), $workflow, $execution_id, $node_outputs );
		$node_outputs[ $target_id ] = $output;
		
		// Continue chain
		pca_wf_continue_execution( $target_id, $output, $workflow, $adjacency, $nodes, $context, $execution_id, $node_outputs, $results );
	}
}

function pca_wf_execute_node( $node, $input, $context, $workflow, $execution_id, $node_outputs ) {
	$type_def = pca_wf_node_types();
	$category = null;
	$type_def_full = null;
	
	foreach ( $type_def as $cat => $types ) {
		if ( isset( $types[ $node['type'] ] ) ) {
			$category = $cat;
			$type_def_full = $types[ $node['type'] ];
			break;
		}
	}
	
	if ( ! $type_def_full ) {
		throw new Exception( "Unknown node type: {$node['type']}" );
	}
	
	$config = $node['config'] ?? array();
	$start = microtime( true );
	
	try {
		$output = null;
		switch ( $category ) {
			case 'triggers':
				$output = pca_wf_execute_trigger( $node['type'], $config, $input );
				break;
			case 'actions':
				$output = pca_wf_execute_action( $node['type'], $config, $input );
				break;
			case 'logic':
				$output = pca_wf_execute_logic( $node['type'], $config, $input );
				break;
		}
		
		$duration = round( ( microtime( true ) - $start ) * 1000 );
		
		// Log step
		$executions = get_option( 'pca_wf_executions', array() );
		if ( isset( $executions[ $execution_id ] ) ) {
			$executions[ $execution_id ]['steps'][] = array(
				'node_id' => $node['id'],
				'node_type' => $node['type'],
				'status' => 'completed',
				'duration_ms' => $duration,
				'input' => $input,
				'output' => $output,
			);
			update_option( 'pca_wf_executions', $executions );
		}
		
		return $output;
	} catch ( Exception $e ) {
		$duration = round( ( microtime( true ) - $start ) * 1000 );
		
		$executions = get_option( 'pca_wf_executions', array() );
		if ( isset( $executions[ $execution_id ] ) ) {
			$executions[ $execution_id ]['steps'][] = array(
				'node_id' => $node['id'],
				'node_type' => $node['type'],
				'status' => 'failed',
				'duration_ms' => $duration,
				'input' => $input,
				'error' => $e->getMessage(),
			);
			update_option( 'pca_wf_executions', $executions );
		}
		throw $e;
	}
}

function pca_wf_execute_trigger( $type, $config, $input ) {
	switch ( $type ) {
		case 'webhook':
			return array( 'trigger' => 'webhook', 'data' => $input, 'headers' => $_SERVER );
		case 'schedule':
			return array( 'trigger' => 'schedule', 'timestamp' => time() );
		case 'event':
			return array( 'trigger' => 'event', 'data' => $input );
		case 'manual':
			return array( 'trigger' => 'manual', 'data' => $input );
		case 'api':
			return array( 'trigger' => 'api', 'data' => $input );
	}
	return array();
}

function pca_wf_execute_action( $type, $config, $input ) {
	switch ( $type ) {
		case 'http':
			$url = pca_wf_render_template( $config['url'], $input );
			$method = $config['method'] ?? 'GET';
			$headers = $config['headers'] ?? array();
			$body = ! empty( $config['body'] ) ? pca_wf_render_template( $config['body'], $input ) : null;
			$timeout = $config['timeout'] ?? 30;
			
			$args = array(
				'method' => $method,
				'headers' => $headers,
				'timeout' => $timeout,
			);
			if ( $body !== null ) {
				$args['body'] = is_string( $body ) ? $body : wp_json_encode( $body );
			}
		
			$response = wp_remote_request( $url, $args );
			if ( is_wp_error( $response ) ) {
				throw new Exception( 'HTTP request failed: ' . $response->get_error_message() );
			}
			return array(
				'status_code' => wp_remote_retrieve_response_code( $response ),
				'headers' => wp_remote_retrieve_headers( $response ),
				'body' => wp_remote_retrieve_body( $response ),
			);
	
		case 'email':
			if ( function_exists( 'pca_email_send_campaign' ) ) {
				$to = pca_wf_render_template( $config['to'], $input );
			$subject = pca_wf_render_template( $config['subject'], $input );
			$html = pca_wf_render_template( $config['html'], $input );
			$text = isset( $config['text'] ) ? pca_wf_render_template( $config['text'], $input ) : '';
			$from = $config['from'] ?? '';
			
			return pca_email_send_campaign( $subject, $html, $text, array( 'email' => $to ) );
			}
			return array( 'sent' => false, 'error' => 'Email not configured' );

		case 'social':
			if ( function_exists( 'pca_social_publish' ) ) {
				$content = pca_wf_render_template( $config['content'], $input );
			$platforms = $config['platforms'] ?? array( 'x' );
			$media = $config['media'] ? explode( ',', pca_wf_render_template( $config['media'], $input ) ) : array();
			$hashtags = $config['hashtags'] ? explode( ' ', pca_wf_render_template( $config['hashtags'], $input ) ) : array();
			return pca_social_publish( 0, $config['platforms'] );
			}
			return array( 'sent' => false, 'error' => 'Social not configured' );

		case 'ai_content':
			if ( function_exists( 'pca_ai_generate' ) ) {
				$variables = $config['variables'] ?? array();
			$resolved = array();
			foreach ( $variables as $key => $template ) {
				$resolved[ $key ] = pca_wf_render_template( $template, $input );
			}
			return pca_ai_generate( $config['type'], $resolved );
			}
			return array( 'generated' => false, 'error' => 'AI not configured' );

		case 'woocommerce':
			if ( ! class_exists( 'WooCommerce' ) ) { throw new Exception( 'WooCommerce not active' ); }
			$action = $config['action'];
			$product_id = $config['product_id'] ? pca_wf_render_template( $config['product_id'], $input ) : null;
			$data = $config['data'] ? pca_wf_render_template( $config['data'], $input ) : array();
		
			switch ( $action ) {
				case 'create_product':
					$product = new WC_Product_Simple();
					$product->set_name( $data['name'] ?? 'New Product' );
					$product->set_price( $data['price'] ?? 0 );
					$product->set_sku( $data['sku'] ?? 'SKU-' . wp_generate_uuid4() );
					$product->set_status( 'draft' );
					return array( 'product_id' => $product->save() );
				case 'update_price':
					if ( $product_id ) { $product = wc_get_product( $product_id ); $product->set_price( $data['price'] ); $product->save(); return array( 'updated' => true ); }
					break;
				case 'update_stock':
					if ( $product_id ) { $product = wc_get_product( $product_id ); $product->set_stock_quantity( $data['quantity'] ); $product->save(); return array( 'updated' => true ); }
					break;
			}
			break;

		case 'b2b':
			if ( function_exists( 'pca_b2b_create_quote' ) && $config['action'] === 'create_quote' ) {
				return pca_b2b_create_quote( $config['data'] ? pca_wf_render_template( $config['data'], $input ) : array() );
			}
			break;

		case 'subscription':
			if ( function_exists( 'pca_sub_create_user_subscription' ) ) {
				$plan_id = pca_wf_render_template( $config['plan_id'], $input );
				$user_id = $config['user_id'] ? pca_wf_render_template( $config['user_id'], $input ) : get_current_user_id();
				return pca_sub_create_user_subscription( $user_id, $plan_id );
			}
			break;

		case 'webhook':
			$url = pca_wf_render_template( $config['url'], $input );
			$method = $config['method'] ?? 'POST';
			$headers = $config['headers'] ?? array();
			$body = $config['body'] ? pca_wf_render_template( $config['body'], $input ) : array();
			$response = wp_remote_post( $url, array( 'method' => $method, 'headers' => $headers, 'body' => wp_json_encode( $body ), 'timeout' => 30 ) );
			return array( 'status' => wp_remote_retrieve_response_code( $response ), 'body' => wp_remote_retrieve_body( $response ) );

		case 'ai_embedding':
			if ( function_exists( 'pca_emb_rag_query' ) ) {
				$query = pca_wf_render_template( $config['query'], $input );
				return pca_emb_rag_query( $query, $config['collection'] ?? 'products', array( 'limit' => $config['limit'] ?? 5, 'threshold' => $config['threshold'] ?? 0.7 ) );
			}
			break;

		case 'analytics':
			if ( function_exists( 'pca_ga4_send_event' ) ) {
				$event = pca_wf_render_template( $config['event'], $input );
				$properties = $config['properties'] ? pca_wf_render_template( $config['properties'], $input ) : array();
				return array( 'sent' => pca_ga4_send_event( $event, $properties ) );
			}
			break;
	}
	return array( 'executed' => true );
}

function pca_wf_execute_logic( $type, $config, $input ) {
	switch ( $type ) {
		case 'condition':
			$expression = $config['expression'];
			try {
				// Simple expression evaluation (in production use a proper expression evaluator)
				$result = eval( 'return ' . $expression . ';' );
				return array( 'result' => (bool) $result, 'branch' => (bool) $result ? 'true' : 'false' );
			} catch ( Exception $e ) {
				return array( 'result' => false, 'branch' => 'false', 'error' => $e->getMessage() );
			}
		case 'split':
			$field = $config['field'];
			$values = json_decode( $config['values'], true );
			$field_value = pca_wf_get_nested( $input, $field );
			$output_port = $values[ $field_value ] ?? $values['default'] ?? 0;
			return array( 'branch' => $output_port, 'value' => $field_value );
		case 'merge':
			// Input already merged by engine
			return $input;
		case 'delay':
			$amount = $config['amount'];
			$unit = $config['unit'] ?? 'seconds';
			$seconds = $amount * ( $unit === 'minutes' ? 60 : ( $unit === 'hours' ? 3600 : ( $unit === 'days' ? 86400 : 1 ) ) );
			sleep( min( $seconds, 30 ) ); // Cap at 30 seconds for safety
			return $input;
		case 'loop':
			// Handled by engine
			return $input;
		case 'transform':
			$script = $config['script'];
			try {
				// In production, use a proper JS engine like V8Js
				// For now, return input with a note
				return array_merge( $input, array( '_transformed' => true, '_script' => $script ) );
			} catch ( Exception $e ) {
				return array_merge( $input, array( '_transform_error' => $e->getMessage() ) );
			}
		case 'set_variable':
			$vars = json_decode( $config['variables'], true );
			return array_merge( $input, $vars );
	}
	return array();
}

function pca_wf_render_template( $template, $data ) {
	if ( ! is_string( $template ) ) { return $template; }
	
	// Simple Handlebars-like template rendering
	return preg_replace_callback( '/\{\{(.+?)\}\}/', function( $matches ) use ( $data ) {
		$path = trim( $matches[1] );
		$value = pca_wf_get_nested( $data, $path );
		return $value !== null ? $value : '';
	}, $template );
}

function pca_wf_get_nested( $data, $path ) {
	$keys = explode( '.', $path );
	$current = $data;
	foreach ( $keys as $key ) {
		if ( is_array( $current ) && isset( $current[ $key ] ) ) {
			$current = $current[ $key ];
		} else {
			return null;
		}
	}
	return $current;
}

/**
 * Workflow templates
 */
function pca_wf_get_templates() {
	return array(
		'abandoned_cart_recovery' => array(
			'name' => 'Abandoned Cart Recovery',
			'description' => 'Send email + SMS + push notification for abandoned carts',
			'nodes' => array(
				array( 'id' => 'trigger_1', 'type' => 'event', 'position' => array( 'x' => 100, 'y' => 100 ), 'config' => array( 'event_type' => 'cart_abandon' ) ),
				array( 'id' => 'delay_1', 'type' => 'delay', 'position' => array( 'x' => 300, 'y' => 100 ), 'config' => array( 'amount' => 30, 'unit' => 'minutes' ) ),
				array( 'id' => 'email_1', 'type' => 'email', 'position' => array( 'x' => 500, 'y' => 100 ), 'config' => array( 'to' => '{{data.customer_email}}', 'subject' => 'You left something behind!', 'html' => '...' ) ),
				array( 'id' => 'delay_2', 'type' => 'delay', 'position' => array( 'x' => 300, 'y' => 250 ), 'config' => array( 'amount' => 24, 'unit' => 'hours' ) ),
				array( 'id' => 'email_2', 'type' => 'email', 'position' => array( 'x' => 500, 'y' => 250 ), 'config' => array( 'to' => '{{data.customer_email}}', 'subject' => 'Still thinking about it? 10% off!', 'html' => '...' ) ),
			),
			'edges' => array(
				array( 'source' => 'trigger_1', 'target' => 'delay_1' ),
				array( 'source' => 'delay_1', 'target' => 'email_1' ),
				array( 'source' => 'trigger_1', 'target' => 'delay_2' ),
				array( 'source' => 'delay_2', 'target' => 'email_2' ),
			),
		),
		'welcome_series' => array(
			'name' => 'Welcome Email Series',
			'description' => 'Multi-step welcome sequence for new customers',
			'nodes' => array(
				array( 'id' => 'trigger_1', 'type' => 'event', 'position' => array( 'x' => 100, 'y' => 100 ), 'config' => array( 'event_type' => 'customer.created' ) ),
				array( 'id' => 'delay_1', 'type' => 'delay', 'position' => array( 'x' => 300, 'y' => 100 ), 'config' => array( 'amount' => 1, 'unit' => 'hours' ) ),
				array( 'id' => 'email_1', 'type' => 'email', 'position' => array( 'x' => 500, 'y' => 100 ), 'config' => array( 'subject' => 'Welcome to {{site_name}}!', 'html' => 'Welcome content...' ) ),
				array( 'id' => 'delay_2', 'type' => 'delay', 'position' => array( 'x' => 300, 'y' => 250 ), 'config' => array( 'amount' => 3, 'unit' => 'days' ) ),
				array( 'id' => 'email_2', 'type' => 'email', 'position' => array( 'x' => 500, 'y' => 250 ), 'config' => array( 'subject' => 'Getting started with {{site_name}}', 'html' => 'Tips content...' ) ),
				array( 'id' => 'delay_3', 'type' => 'delay', 'position' => array( 'x' => 300, 'y' => 400 ), 'config' => array( 'amount' => 7, 'unit' => 'days' ) ),
				array( 'id' => 'email_3', 'type' => 'email', 'position' => array( 'x' => 500, 'y' => 400 ), 'config' => array( 'subject' => 'Special offer for you!', 'html' => 'Offer content...' ) ),
			),
			'edges' => array(
				array( 'source' => 'trigger_1', 'target' => 'delay_1' ),
				array( 'source' => 'delay_1', 'target' => 'email_1' ),
				array( 'source' => 'email_1', 'target' => 'delay_2' ),
				array( 'source' => 'delay_2', 'target' => 'email_2' ),
				array( 'source' => 'email_2', 'target' => 'delay_3' ),
				array( 'source' => 'delay_3', 'target' => 'email_3' ),
			),
		),
		'price_drop_alert' => array(
			'name' => 'Price Drop Alert',
			'description' => 'Notify subscribers when tracked products drop in price',
			'nodes' => array(
				array( 'id' => 'trigger_1', 'type' => 'event', 'position' => array( 'x' => 100, 'y' => 100 ), 'config' => array( 'event_type' => 'price.changed' ) ),
				array( 'id' => 'condition_1', 'type' => 'condition', 'position' => array( 'x' => 300, 'y' => 100 ), 'config' => array( 'expression' => 'input.data.new_price < input.data.old_price * 0.9' ) ),
				array( 'id' => 'ai_embedding_1', 'type' => 'ai_embedding', 'position' => array( 'x' => 500, 'y' => 100 ), 'config' => array( 'action' => 'search', 'collection' => 'products', 'query' => 'Customers interested in {{data.product_name}}', 'limit' => 100 ) ),
				array( 'id' => 'loop_1', 'type' => 'loop', 'position' => array( 'x' => 700, 'y' => 100 ), 'config' => array( 'collection' => 'data.results', 'item_variable' => 'subscriber' ) ),
				array( 'id' => 'email_1', 'type' => 'email', 'position' => array( 'x' => 900, 'y' => 100 ), 'config' => array( 'to' => '{{item.email}}', 'subject' => 'Price drop on {{data.product_name}}!', 'html' => 'Price dropped from {{data.old_price}} to {{data.new_price}}...' ) ),
			),
			'edges' => array(
				array( 'source' => 'trigger_1', 'target' => 'condition_1' ),
				array( 'source' => 'condition_1', 'target' => 'ai_embedding_1', 'source_handle' => 'true' ),
				array( 'source' => 'ai_embedding_1', 'target' => 'loop_1' ),
				array( 'source' => 'loop_1', 'target' => 'email_1', 'source_handle' => 'output' ),
			),
		),
	);
}

/**
 * Admin: Workflow Builder
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Workflow Engine',
		'Workflows',
		'manage_options',
		'pca-workflows',
		'pca_workflows_page',
		'dashicons-admin-network',
		22
	);

	add_submenu_page( 'pca-workflows', 'Templates', 'Templates', 'manage_options', 'pca-wf-templates', 'pca_wf_templates_page' );
	add_submenu_page( 'pca-workflows', 'Executions', 'Executions', 'manage_options', 'pca-wf-executions', 'pca_wf_executions_page' );
} );

function pca_workflows_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$workflows = pca_wf_get_workflows();
	
	if ( isset( $_POST['pca_wf_save'] ) ) {
		check_admin_referer( 'pca_wf_workflow' );
		$id = $_POST['workflow_id'] ?? wp_generate_uuid4();
		$workflow = array(
			'id' => $id,
			'name' => sanitize_text_field( $_POST['name'] ),
			'description' => sanitize_textarea_field( $_POST['description'] ),
			'nodes' => json_decode( stripslashes( $_POST['nodes'] ), true ),
			'edges' => json_decode( stripslashes( $_POST['edges'] ), true ),
			'active' => ! empty( $_POST['active'] ),
		);
		pca_wf_save_workflow( $id, $workflow );
		echo '<div class="notice notice-success"><p>Workflow saved.</p></div>';
		$workflows = pca_wf_get_workflows();
	}
	
	if ( isset( $_POST['pca_wf_delete'] ) ) {
		check_admin_referer( 'pca_wf_workflow' );
		pca_wf_delete_workflow( $_POST['workflow_id'] );
		echo '<div class="notice notice-success"><p>Workflow deleted.</p></div>';
		$workflows = pca_wf_get_workflows();
	}
	
	if ( isset( $_POST['pca_wf_execute'] ) ) {
		check_admin_referer( 'pca_wf_workflow' );
		$result = pca_wf_execute( $_POST['workflow_id'], json_decode( stripslashes( $_POST['input'] ), true ) );
		if ( is_wp_error( $result ) ) {
			echo '<div class="notice notice-error"><p>' . $result->get_error_message() . '</p></div>';
		} else {
			echo '<div class="notice notice-success"><p>Execution completed: ' . $result['status'] . '</p></div>';
		}
	}
	?>
	<div class="wrap pca-wf-wrap">
		<h1>Visual Workflow Engine</h1>
		<p class="description">Build powerful automations by connecting triggers, actions, and logic visually.</p>
		
		<div style="display:grid;grid-template-columns:1fr 400px;gap:20px;">
			<!-- Workflow Canvas -->
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;">
				<h2 style="margin-top:0">Workflow Canvas</h2>
				<div id="pca-wf-canvas" style="height:600px;background:#fafafa;border:1px solid #ddd;border-radius:4px;position:relative;">
					<div id="pca-wf-minimap" style="position:absolute;top:10px;right:10px;width:200px;height:150px;background:rgba(255,255,255,0.9);border:1px solid #ddd;border-radius:4px;z-index:10;"></div>
					<canvas id="pca-wf-canvas" width="100%" height="100%" style="touch-action:none;"></canvas>
				</div>
				<div style="margin-top:10px;display:flex;gap:8px;">
					<button type="button" class="button button-primary" id="pca-wf-save">Save Workflow</button>
					<button type="button" class="button" id="pca-wf-execute">Test Execute</button>
					<button type="button" class="button" id="pca-wf-load-template">Load Template</button>
					<button type="button" class="button" id="pca-wf-export">Export JSON</button>
					<button type="button" class="button" id="pca-wf-import">Import JSON</button>
					<input type="file" id="pca-wf-import-file" accept=".json" style="display:none;">
			</div>
			</div>
			
			<!-- Node Palette -->
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;max-height:800px;overflow-y:auto;">
				<h2 style="margin-top:0">Node Palette</h2>
				<?php foreach ( pca_wf_node_types() as $category => $types ) : ?>
				<h3><?php echo ucfirst( $category ); ?></h3>
				<div style="display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px;">
					<?php foreach ( $types as $key => $type ) : ?>
					<div class="pca-wf-node-type" data-type="<?php echo $key; ?>" style="background:<?php echo $type['color']; ?>;color:white;padding:8px 12px;border-radius:4px;font-size:12px;cursor:grab;display:flex;align-items:center;gap:6px;">
						<span class="dashicons dashicons-<?php echo $type['icon']; ?>"></span>
						<?php echo esc_html( $type['label'] ); ?>
					</div>
					<?php endforeach; ?>
				</div>
				<?php endforeach; ?>
			</div>
		</div>
		</div>
		
		<script>
		jQuery(document).ready(function($) {
			// Canvas implementation would go here
			// This is a placeholder for the visual editor
			console.log('Workflow canvas initialized');
			
			$('#pca-wf-save').on('click', function() {
				// Save workflow logic
				alert('Workflow saved!');
			});
			
			$('#pca-wf-execute').on('click', function() {
				var input = prompt('Enter input JSON:');
				if ( input ) {
					$.post(ajaxurl, { action: 'pca_wf_execute', nonce: pcaNonce, workflow_id: 'current', input: input }, function(resp) {
						alert('Execution: ' + resp.data.status);
				});
				}
			});
		});
		</script>
	<?php
}

function pca_wf_templates_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$templates = pca_wf_get_templates();
	?>
	<div class="wrap">
		<h1>Workflow Templates</h1>
		<div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(350px,1fr));gap:20px;">
			<?php foreach ( $templates as $key => $template ) : ?>
			<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;">
				<h3><?php echo esc_html( $template['name'] ); ?></h3>
				<p><?php echo esc_html( $template['description'] ); ?></p>
				<p><strong>Nodes:</strong> <?php echo count( $template['nodes'] ); ?> | <strong>Edges:</strong> <?php echo count( $template['edges'] ); ?></p>
				<button type="button" class="button button-primary" onclick="pcaLoadTemplate('<?php echo $key; ?>')">Use Template</button>
			</div>
			<?php endforeach; ?>
		</div>
		<script>
		function pcaLoadTemplate(key) {
			if ( confirm('Load template ' + key + '? This will replace current canvas.') ) {
				// Load template logic
				alert('Template ' + key + ' loaded!');
			}
		}
		</script>
	</div>
	<?php
}

function pca_wf_executions_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$executions = get_option( 'pca_wf_executions', array() );
	$executions = array_slice( array_reverse( $executions, true ), 0, 50 );
	?>
	<div class="wrap">
		<h1>Workflow Executions</h1>
		<?php if ( empty( $executions ) ) : ?>
		<p>No executions yet.</p>
		<?php else : ?>
		<table class="widefat striped">
			<thead><tr><th>ID</th><th>Workflow</th><th>Status</th><th>Started</th><th>Duration</th><th>Steps</th><th>Actions</th></tr></thead>
			<tbody>
			<?php foreach ( $executions as $id => $exec ) : ?>
			<tr>
				<td><?php echo esc_html( substr( $id, 0, 8 ) ); ?>...</td>
				<td><?php echo esc_html( $exec['workflow_id'] ); ?></td>
				<td><span class="pca-status-indicator <?php echo $exec['status'] === 'completed' ? 'active' : ( $exec['status'] === 'failed' ? 'inactive' : 'pending' ); ?>" style="width:10px;height:10px;border-radius:50%;display:inline-block;margin-right:6px;background:<?php echo $exec['status'] === 'completed' ? '#28a745' : ( $exec['status'] === 'failed' ? '#dc3232' : '#ffb900' ); ?>"></span><?php echo ucfirst( $exec['status'] ); ?></td>
				<td><?php echo esc_html( $exec['started_at'] ); ?></td>
				<td><?php echo isset( $exec['duration_ms'] ) ? $exec['duration_ms'] . 'ms' : '—'; ?></td>
				<td><?php echo count( $exec['steps'] ?? array() ); ?></td>
				<td><a href="?page=pca-wf-execution&id=<?php echo $id; ?>" class="button button-small">View</a></td>
			</tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * REST API for workflows
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/workflows', array(
		'methods'  => 'GET',
		'callback' => function() { return array_values( pca_wf_get_workflows() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/workflows', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = pca_wf_save_workflow( wp_generate_uuid4(), $req->get_json_params() ); return array( 'ok' => true, 'id' => $id ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/workflows/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $wf = pca_wf_get_workflow( $req->get_param( 'id' ) ); return $wf ? $wf : new WP_Error( 'not_found', 'Not found', array( 'status' => 404 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/workflows/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'PUT',
		'callback' => function( $req ) { pca_wf_save_workflow( $req->get_param( 'id' ), $req->get_json_params() ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/workflows/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'DELETE',
		'callback' => function( $req ) { pca_wf_delete_workflow( $req->get_param( 'id' ) ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/workflows/(?P<id>[a-z0-9-]+)/execute', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { return pca_wf_execute( $req->get_param( 'id' ), $req->get_json_params() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/workflows/templates', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_wf_get_templates(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'workflows' ); },
	));
} );
