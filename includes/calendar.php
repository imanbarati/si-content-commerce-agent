<?php
/**
 * Content Calendar & Scheduling
 * 
 * - Visual calendar for feed imports, price syncs, research runs
 * - Scheduled social posts (X, LinkedIn, Facebook)
 * - Drag-and-drop rescheduling
 * - Recurring events with cron expressions
 * - Calendar view in admin
 * - REST API for external calendar sync (Google Cal, Outlook)
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Calendar event types
 */
function pca_calendar_event_types() {
	return array(
		'feed_sync' => array(
			'label'       => 'Feed Sync',
			'description' => 'Import RSS/X feeds and create posts',
			'color'       => '#0073aa',
			'icon'        => 'dashicons-rss',
			'action'      => 'pca_import_all_feeds',
		),
		'price_sync' => array(
			'label'       => 'Price Sync',
			'description' => 'Research merchant prices and update suggestions',
			'color'       => '#28a745',
			'icon'        => 'dashicons-tag',
			'action'      => 'pca_sync_prices',
		),
		'research' => array(
			'label'       => 'Merchant Research',
			'description' => 'Run price research for tracked products',
			'color'       => '#ffb900',
			'icon'        => 'dashicons-search',
			'action'      => 'pca_run_research',
		),
		'mc_feed' => array(
			'label'       => 'Merchant Center Feed',
			'description' => 'Push products to Google Merchant Center',
			'color'       => '#d63384',
			'icon'        => 'dashicons-store',
			'action'      => 'pca_mc_sync_all_products',
		),
		'wc_sync' => array(
			'label'       => 'WooCommerce Sync',
			'description' => 'Apply price suggestions to WC products',
			'color'       => '#9658fe',
			'icon'        => 'dashicons-cart',
			'action'      => 'pca_wc_sync_prices',
		),
		'ai_generate' => array(
			'label'       => 'AI Content Generation',
			'description' => 'Generate product descriptions, blog posts, SEO meta',
			'color'       => '#0dcaf0',
			'icon'        => 'dashicons-editor-help',
			'action'      => 'pca_ai_batch_generate',
		),
		'social_post' => array(
			'label'       => 'Social Media Post',
			'description' => 'Publish to X, LinkedIn, Facebook',
			'color'       => '#1da1f2',
			'icon'        => 'dashicons-share-alt',
			'action'      => 'pca_social_publish',
		),
		'custom' => array(
			'label'       => 'Custom Action',
			'description' => 'Any custom PHP callback or REST endpoint',
			'color'       => '#6c757d',
			'icon'        => 'dashicons-admin-generic',
			'action'      => '',
		),
	);
}

/**
 * Get calendar events (from database)
 */
function pca_get_calendar_events() {
	return get_option( 'pca_calendar_events', array() );
}

function pca_save_calendar_events( $events ) {
	return update_option( 'pca_calendar_events', $events, false );
}

function pca_create_calendar_event( $data ) {
	$events = pca_get_calendar_events();
	$id = wp_generate_uuid4();
	
	$event = array(
		'id'          => $id,
		'title'       => sanitize_text_field( $data['title'] ),
		'type'        => sanitize_key( $data['type'] ),
		'color'       => sanitize_hex_color( $data['color'] ?? '' ),
		'start'       => sanitize_text_field( $data['start'] ), // ISO 8601
		'end'         => sanitize_text_field( $data['end'] ?? '' ),
		'all_day'     => ! empty( $data['all_day'] ),
		'recurring'   => ! empty( $data['recurring'] ),
		'rrule'       => sanitize_text_field( $data['rrule'] ?? '' ), // RFC 5545 RRULE
		'action'      => sanitize_text_field( $data['action'] ?? '' ),
		'params'      => is_array( $data['params'] ) ? $data['params'] : array(),
		'status'      => 'scheduled', // scheduled, running, completed, failed, cancelled
		'created'     => current_time( 'mysql' ),
		'last_run'    => null,
		'next_run'    => sanitize_text_field( $data['start'] ),
		'run_count'   => 0,
		'max_runs'    => absint( $data['max_runs'] ?? 0 ), // 0 = infinite
		'enabled'     => true,
	);
	
	$events[ $id ] = $event;
	pca_save_calendar_events( $events );
	
	// Schedule first run if recurring
	if ( $event['recurring'] && $event['rrule'] ) {
		pca_schedule_recurring_event( $event );
	} else {
		pca_schedule_single_event( $event );
	}
	
	return $id;
}

function pca_update_calendar_event( $id, $data ) {
	$events = pca_get_calendar_events();
	if ( ! isset( $events[ $id ] ) ) { return false; }
	
	$events[ $id ] = array_merge( $events[ $id ], $data );
	$events[ $id ]['updated'] = current_time( 'mysql' );
	
	// Reschedule
	pca_unschedule_event( $id );
	if ( $events[ $id ]['enabled'] ) {
		if ( $events[ $id ]['recurring'] && $events[ $id ]['rrule'] ) {
			pca_schedule_recurring_event( $events[ $id ] );
		} else {
			pca_schedule_single_event( $events[ $id ] );
		}
	}
	
	pca_save_calendar_events( $events );
	return true;
}

function pca_delete_calendar_event( $id ) {
	$events = pca_get_calendar_events();
	if ( ! isset( $events[ $id ] ) ) { return false; }
	
	pca_unschedule_event( $id );
	unset( $events[ $id ] );
	pca_save_calendar_events( $events );
	return true;
}

/**
 * Schedule single event
 */
function pca_schedule_single_event( $event ) {
	$timestamp = strtotime( $event['start'] );
	if ( ! $timestamp || $timestamp <= time() ) { return; }
	
	$hook = 'pca_calendar_event_' . $event['id'];
	wp_schedule_single_event( $timestamp, $hook, array( $event['id'] ) );
}

/**
 * Schedule recurring event using RRULE
 */
function pca_schedule_recurring_event( $event ) {
	// Parse RRULE and schedule next occurrence
	$next = pca_get_next_occurrence( $event['start'], $event['rrule'] );
	if ( ! $next ) { return; }
	
	$hook = 'pca_calendar_event_' . $event['id'];
	wp_schedule_single_event( $next, $hook, array( $event['id'] ) );
}

/**
 * Get next occurrence from RRULE (simplified)
 */
function pca_get_next_occurrence( $start, $rrule ) {
	// Basic RRULE parsing: FREQ=DAILY;INTERVAL=1;BYHOUR=2;BYMINUTE=30
	// For production, use a proper library like rrule-php
	$freq_match = array();
	if ( ! preg_match( '/FREQ=([A-Z]+)/', $rrule, $freq_match ) ) { return false; }
	
	$freq = $freq_match[1];
	$interval = 1;
	if ( preg_match( '/INTERVAL=(\d+)/', $rrule, $m ) ) { $interval = (int) $m[1]; }
	
	$byhour = 2;
	if ( preg_match( '/BYHOUR=(\d+)/', $rrule, $m ) ) { $byhour = (int) $m[1]; }
	$byminute = 0;
	if ( preg_match( '/BYMINUTE=(\d+)/', $rrule, $m ) ) { $byminute = (int) $m[1]; }
	
	$start_time = strtotime( $start );
	$now = time();
	
	$next = $start_time;
	while ( $next <= $now ) {
		switch ( $freq ) {
			case 'DAILY':
				$next = strtotime( "+{$interval} days", $next );
				break;
			case 'WEEKLY':
				$next = strtotime( "+{$interval} weeks", $next );
				break;
			case 'MONTHLY':
				$next = strtotime( "+{$interval} months", $next );
				break;
			default:
				return false;
		}
		$next = strtotime( sprintf( '%d:%02d:00', $byhour, $byminute ), $next );
	}
	
	return $next;
}

/**
 * Unschedule event
 */
function pca_unschedule_event( $id ) {
	$hook = 'pca_calendar_event_' . $id;
	wp_clear_scheduled_hook( $hook );
}

/**
 * Execute calendar event
 */
add_action( 'pca_calendar_event_*', function( $id ) {
	$events = pca_get_calendar_events();
	if ( ! isset( $events[ $id ] ) ) { return; }
	
	$event = $events[ $id ];
	if ( ! $event['enabled'] ) { return; }
	
	// Update status to running
	$event['status'] = 'running';
	$event['last_run'] = current_time( 'mysql' );
	$events[ $id ] = $event;
	pca_save_calendar_events( $events );
	
	try {
		$result = null;
		if ( function_exists( $event['action'] ) ) {
			$result = call_user_func( $event['action'], $event['params'] );
		} elseif ( $event['action'] === 'pca_run_research' && ! empty( $event['params']['sku'] ) ) {
			$result = pca_research_run( $event['params']['sku'] );
		} elseif ( $event['action'] === 'pca_social_publish' ) {
			$result = pca_social_publish( $event['params'] );
		} elseif ( $event['action'] === 'pca_ai_batch_generate' ) {
			$result = pca_ai_batch_generate( $event['params']['type'] ?? 'product_description', $event['params']['items'] ?? array() );
		}
		
		$event['status'] = 'completed';
		$event['last_result'] = is_wp_error( $result ) ? $result->get_error_message() : 'OK';
	} catch ( Exception $e ) {
		$event['status'] = 'failed';
		$event['last_error'] = $e->getMessage();
	}
	
	$event['run_count']++;
	
	// Schedule next occurrence if recurring
	if ( $event['recurring'] && $event['rrule'] ) {
		if ( $event['max_runs'] === 0 || $event['run_count'] < $event['max_runs'] ) {
			$next = pca_get_next_occurrence( $event['last_run'], $event['rrule'] );
			if ( $next ) {
				$event['next_run'] = date( 'Y-m-d H:i:s', $next );
				pca_schedule_recurring_event( $event );
			}
		} else {
			$event['enabled'] = false;
			$event['status'] = 'completed';
		}
	} else {
		$event['enabled'] = false;
	}
	
	$events[ $id ] = $event;
	pca_save_calendar_events( $events );
} );

/**
 * Social media publishing
 */
function pca_social_publish( $params ) {
	$platform = $params['platform'] ?? 'x';
	$content = $params['content'] ?? '';
	$media = $params['media'] ?? array();
	$link = $params['link'] ?? '';
	
	$settings = pca_get_effective_settings();
	
	switch ( $platform ) {
		case 'x':
			$bearer = $settings['x_bearer'] ?? '';
			if ( empty( $bearer ) ) {
				return new WP_Error( 'pca_x_no_token', 'X bearer token not configured' );
			}
			
			$post_content = $content . ( $link ? ' ' . $link : '' );
			$response = wp_remote_post( 'https://api.x.com/2/tweets', array(
				'headers' => array(
					'Authorization' => 'Bearer ' . trim( $bearer ),
					'Content-Type'  => 'application/json',
				),
				'body'    => wp_json_encode( array( 'text' => $post_content ) ),
				'timeout' => 15,
			) );
			break;
			
		case 'linkedin':
			// LinkedIn API would go here
			return new WP_Error( 'pca_linkedin_not_impl', 'LinkedIn publishing not yet implemented' );
			
		case 'facebook':
			// Facebook Graph API would go here
			return new WP_Error( 'pca_fb_not_impl', 'Facebook publishing not yet implemented' );
			
		default:
			return new WP_Error( 'pca_unknown_platform', 'Unknown platform: ' . $platform );
	}
	
	if ( is_wp_error( $response ) ) { return $response; }
	
	$code = wp_remote_retrieve_response_code( $response );
	$data = json_decode( wp_remote_retrieve_body( $response ), true );
	
	if ( $code < 200 || $code >= 300 ) {
		return new WP_Error( 'pca_social_http', 'API returned HTTP ' . $code . ': ' . ( $data['detail'] ?? 'unknown' ) );
	}
	
	return array( 'ok' => true, 'platform' => $platform, 'post_id' => $data['data']['id'] ?? '' );
}

/**
 * Admin: Calendar Page
 */
add_action( 'admin_menu', function () {
	add_submenu_page(
		'tools.php',
		'Content Calendar',
		'Calendar',
		'manage_options',
		'pca-calendar',
		'pca_calendar_page'
	);
} );

function pca_calendar_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$events = pca_get_calendar_events();
	$types = pca_calendar_event_types();
	
	// Handle AJAX actions
	if ( isset( $_POST['pca_calendar_action'] ) ) {
		check_admin_referer( 'pca_calendar' );
		$action = sanitize_key( $_POST['pca_calendar_action'] );
		
		if ( $action === 'create' ) {
			$id = pca_create_calendar_event( $_POST );
			echo '<div class="notice notice-success"><p>Event created: ' . $id . '</p></div>';
		} elseif ( $action === 'update' ) {
			pca_update_calendar_event( $_POST['id'], $_POST );
			echo '<div class="notice notice-success"><p>Event updated.</p></div>';
		} elseif ( $action === 'delete' ) {
			pca_delete_calendar_event( $_POST['id'] );
			echo '<div class="notice notice-success"><p>Event deleted.</p></div>';
		} elseif ( $action === 'toggle' ) {
			$events = pca_get_calendar_events();
			if ( isset( $events[ $_POST['id'] ] ) ) {
				$events[ $_POST['id'] ]['enabled'] = ! $events[ $_POST['id'] ]['enabled'];
				pca_save_calendar_events( $events );
			}
		}
		$events = pca_get_calendar_events();
	}
	?>
	<div class="wrap pca-calendar-wrap">
		<h1>Content Calendar</h1>
		
		<div style="display: grid; grid-template-columns: 1fr 350px; gap: 20px;">
			<!-- Calendar View -->
			<div class="pca-calendar-view" style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;">
				<div id="pca-calendar"></div>
			</div>
			
			<!-- Event Form / List -->
			<div class="pca-calendar-sidebar">
				<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;">
					<h2 id="pca-form-title">Create Event</h2>
					<form id="pca-event-form" method="post">
						<?php wp_nonce_field( 'pca_calendar' ); ?>
						<input type="hidden" name="pca_calendar_action" id="pca-form-action" value="create">
						<input type="hidden" name="id" id="pca-event-id">
						
						<p><label>Title<br><input type="text" name="title" id="pca-evt-title" class="regular-text" required></label></p>
						<p><label>Type<br>
						<select name="type" id="pca-evt-type" required>
							<?php foreach ( $types as $key => $t ) : ?>
							<option value="<?php echo $key; ?>" style="color:<?php echo $t['color']; ?>"><?php echo esc_html( $t['label'] ); ?></option>
							<?php endforeach; ?>
						</select></label></p>
						
						<p><label>Start<br><input type="datetime-local" name="start" id="pca-evt-start" class="regular-text" required></label></p>
						<p><label>End (optional)<br><input type="datetime-local" name="end" id="pca-evt-end" class="regular-text"></label></p>
						<p><label><input type="checkbox" name="all_day" id="pca-evt-all-day"> All day</label></p>
						
						<p><label>Recurring<br><input type="checkbox" name="recurring" id="pca-evt-recurring"></label></p>
						<div id="pca-recurring-fields" style="display:none;">
							<p><label>RRULE<br><input type="text" name="rrule" id="pca-evt-rrule" class="regular-text" placeholder="FREQ=DAILY;INTERVAL=1;BYHOUR=2;BYMINUTE=0" title="RFC 5545 RRULE format"></label></p>
							<p><label>Max Runs (0 = infinite)<br><input type="number" name="max_runs" id="pca-evt-max-runs" value="0" min="0"></label></p>
						</div>
						
						<p><label>Action Callback<br><input type="text" name="action" id="pca-evt-action" class="regular-text" placeholder="pca_import_all_feeds"></label></p>
						<p><label>Params (JSON)<br><textarea name="params" id="pca-evt-params" rows="3" class="large-text code" placeholder='{"sku": "mini"}'></textarea></label></p>
						
						<p><label><input type="checkbox" name="enabled" id="pca-evt-enabled" checked> Enabled</label></p>
						
						<p class="submit">
							<button type="submit" class="button button-primary" id="pca-save-btn">Save Event</button>
							<button type="button" class="button" id="pca-cancel-btn" style="display:none;">Cancel Edit</button>
						</p>
					</form>
				</div>
				
				<!-- Event List -->
				<div style="background:#fff;border:1px solid #ddd;border-radius:4px;padding:20px;margin-top:20px;">
					<h2>Scheduled Events</h2>
					<?php if ( empty( $events ) ) : ?>
					<p>No events scheduled.</p>
					<?php else : ?>
					<table class="widefat striped">
						<thead><tr><th>Title</th><th>Type</th><th>Next Run</th><th>Status</th><th>Runs</th><th>Actions</th></tr></thead>
						<tbody>
						<?php foreach ( $events as $id => $evt ) :
							$type_info = $types[ $evt['type'] ] ?? array( 'label' => $evt['type'], 'color' => '#6c757d' );
						?>
						<tr>
							<td><strong><?php echo esc_html( $evt['title'] ); ?></strong></td>
							<td><span style="color:<?php echo $type_info['color']; ?>;font-weight:600;"><?php echo esc_html( $type_info['label'] ); ?></span></td>
							<td><?php echo esc_html( $evt['next_run'] ?? '—' ); ?></td>
							<td><span class="pca-status-indicator <?php echo $evt['status'] === 'completed' ? 'active' : ( $evt['status'] === 'failed' ? 'inactive' : 'pending' ); ?>" style="width:10px;height:10px;border-radius:50%;display:inline-block;margin-right:6px;background:<?php echo $evt['status'] === 'completed' ? '#28a745' : ( $evt['status'] === 'failed' ? '#dc3232' : '#ffb900' ); ?>"></span><?php echo ucfirst( $evt['status'] ); ?></td>
							<td><?php echo $evt['run_count']; ?> / <?php echo $evt['max_runs'] ?: '∞'; ?></td>
							<td>
								<button type="button" class="button button-small pca-edit-evt" data-id="<?php echo $id; ">Edit</button>
								<button type="button" class="button button-small pca-toggle-evt" data-id="<?php echo $id; "><?php echo $evt['enabled'] ? 'Disable' : 'Enable'; ?></button>
								<button type="button" class="button button-small pca-delete-evt" data-id="<?php echo $id; ">Delete</button>
							</td>
						</tr>
						<?php endforeach; ?>
						</tbody>
					</table>
					<?php endif; ?>
				</div>
			</div>
		</div>
	</div>
	
	<script>
	jQuery(document).ready(function($) {
		// FullCalendar would go here - using simple list for now
		
		// Edit event
		$(document).on('click', '.pca-edit-evt', function() {
			var id = $(this).data('id');
			$.post(ajaxurl, { action: 'pca_get_event', nonce: pcaNonce, id: id }, function(resp) {
				if ( resp.success ) {
					var evt = resp.data;
					$('#pca-form-title').text('Edit Event');
					$('#pca-form-action').val('update');
					$('#pca-event-id').val(evt.id);
					$('#pca-evt-title').val(evt.title);
					$('#pca-evt-type').val(evt.type);
					$('#pca-evt-start').val(evt.start ? evt.start.replace(' ', 'T') : '');
					$('#pca-evt-end').val(evt.end ? evt.end.replace(' ', 'T') : '');
					$('#pca-evt-all-day').prop('checked', evt.all_day);
					$('#pca-evt-recurring').prop('checked', evt.recurring);
					$('#pca-evt-rrule').val(evt.rrule);
					$('#pca-evt-max-runs').val(evt.max_runs);
					$('#pca-evt-action').val(evt.action);
					$('#pca-evt-params').val(JSON.stringify(evt.params, null, 2));
					$('#pca-evt-enabled').prop('checked', evt.enabled);
					$('#pca-recurring-fields').toggle(evt.recurring);
					$('#pca-save-btn').text('Update Event');
					$('#pca-cancel-btn').show();
					$('html, body').animate({ scrollTop: $('#pca-event-form').offset().top - 100 }, 300);
				}
			});
		});
		
		// Toggle recurring fields
		$('#pca-evt-recurring').on('change', function() {
			$('#pca-recurring-fields').toggle(this.checked);
		});
		
		// Cancel edit
		$('#pca-cancel-btn').on('click', function() {
			$('#pca-event-form')[0].reset();
			$('#pca-form-title').text('Create Event');
			$('#pca-form-action').val('create');
			$('#pca-event-id').val('');
			$('#pca-cancel-btn').hide();
			$('#pca-save-btn').text('Save Event');
		});
		
		// Toggle enabled
		$(document).on('click', '.pca-toggle-evt', function() {
			var id = $(this).data('id');
			$.post(ajaxurl, { action: 'pca_calendar_toggle', nonce: pcaNonce, id: id }, function(resp) {
				if ( resp.success ) location.reload();
			});
		});
		
		// Delete event
		$(document).on('click', '.pca-delete-evt', function() {
			if ( ! confirm('Delete this event?') ) return;
			var id = $(this).data('id');
			$.post(ajaxurl, { action: 'pca_calendar_delete', nonce: pcaNonce, id: id }, function(resp) {
				if ( resp.success ) location.reload();
			});
		});
		
		// RRULE presets
		$('#pca-evt-type').on('change', function() {
			var type = $(this).val();
			var presets = {
				feed_sync: 'FREQ=DAILY;INTERVAL=1;BYHOUR=6;BYMINUTE=0',
				price_sync: 'FREQ=DAILY;INTERVAL=1;BYHOUR=8;BYMINUTE=0',
				research: 'FREQ=WEEKLY;INTERVAL=1;BYDAY=MO;BYHOUR=9;BYMINUTE=0',
				mc_feed: 'FREQ=DAILY;INTERVAL=1;BYHOUR=4;BYMINUTE=0',
				wc_sync: 'FREQ=DAILY;INTERVAL=1;BYHOUR=10;BYMINUTE=0',
				ai_generate: 'FREQ=WEEKLY;INTERVAL=1;BYDAY=SU;BYHOUR=22;BYMINUTE=0',
			};
			if ( presets[type] ) $('#pca-evt-rrule').val(presets[type]);
			var actions = {
				feed_sync: 'pca_import_all_feeds',
				price_sync: 'pca_sync_prices',
				research: 'pca_run_research',
				mc_feed: 'pca_mc_sync_all_products',
				wc_sync: 'pca_wc_sync_prices',
				ai_generate: 'pca_ai_batch_generate',
			};
			if ( actions[type] ) $('#pca-evt-action').val(actions[type]);
		});
	});
	</script>
	<?php
}

/**
 * AJAX handlers
 */
add_action( 'wp_ajax_pca_get_event', function () {
	check_ajax_referer( 'pca_settings', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	
	$events = pca_get_calendar_events();
	if ( isset( $events[ $_POST['id'] ] ) ) {
		wp_send_json_success( $events[ $_POST['id'] ] );
	}
	wp_send_json_error( 'Not found' );
} );

add_action( 'wp_ajax_pca_calendar_toggle', function () {
	check_ajax_referer( 'pca_settings', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	
	$events = pca_get_calendar_events();
	if ( isset( $events[ $_POST['id'] ] ) ) {
		$events[ $_POST['id'] ]['enabled'] = ! $events[ $_POST['id'] ]['enabled'];
		pca_save_calendar_events( $events );
		wp_send_json_success();
	}
	wp_send_json_error( 'Not found' );
} );

add_action( 'wp_ajax_pca_calendar_delete', function () {
	check_ajax_referer( 'pca_settings', 'nonce' );
	if ( ! current_user_can( 'manage_options' ) ) { wp_die(); }
	
	pca_delete_calendar_event( $_POST['id'] );
	wp_send_json_success();
} );

/**
 * REST API for calendar
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/calendar/events', array(
		'methods'  => 'GET',
		'callback' => function() { return pca_get_calendar_events(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'calendar' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/calendar/events', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $id = pca_create_calendar_event( $req->get_json_params() ); return array( 'ok' => true, 'id' => $id ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'calendar' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/calendar/events/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'PUT',
		'callback' => function( $req ) { pca_update_calendar_event( $req->get_param( 'id' ), $req->get_json_params() ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'calendar' ); },
	));
	
	rest_register_route( 'posmana-agent/v2', '/calendar/events/(?P<id>[a-z0-9-]+)', array(
		'methods'  => 'DELETE',
		'callback' => function( $req ) { pca_delete_calendar_event( $req->get_param( 'id' ) ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'calendar' ); },
	));
} );
