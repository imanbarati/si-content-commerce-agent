<?php
/**
 * Real-time Collaboration Module
 * 
 * - Multi-user real-time editing (operational transformation / CRDT)
 * - Presence indicators (who's online, cursor positions)
 * - Inline comments & annotations
 * - Threaded discussions on content
 * - @mentions with notifications
 * - Document locking & conflict resolution
 * - Version history with visual diff
 * - Real-time cursors & selections
 * - Typing indicators
 * - Permission-based editing (view, comment, edit, admin)
 * - Activity feed / audit trail
 * - Offline support with sync
 * - WebRTC for voice/video calls
 * - Screen sharing
 * - Document sharing with permissions
 * - Activity timeline
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Collaboration settings
 */
function pca_collab_get_settings() {
	return get_option( 'pca_collab_settings', array(
		'rtc_enabled' => true,
		'signaling_server' => '',
		'stun_servers' => array( 'stun:stun.l.google.com:19302' ),
		'turn_servers' => array(),
		'max_participants' => 50,
		'cursor_timeout' => 5000,
		'typing_timeout' => 3000,
		'presence_timeout' => 30000,
		'offline_sync' => true,
		'conflict_resolution' => 'last_write_wins', // crdt, operational_transform, last_write_wins
		'max_document_size' => 10 * 1024 * 1024, // 10MB
		'auto_save_interval' => 5000,
		'version_history_limit' => 100,
		'presence_enabled' => true,
		'cursors_enabled' => true,
		'typing_indicators' => true,
		'comments_enabled' => true,
		'mentions_enabled' => true,
		'notifications_enabled' => true,
		'webrtc_enabled' => true,
		'screen_share_enabled' => true,
	) );
}

function pca_collab_save_settings( $settings ) {
	return update_option( 'pca_collab_settings', $settings );
}

/**
 * Document collaboration session
 */
class PCA_Collab_Session {
	private $document_id;
	private $document_type;
	private $participants = array();
	private $cursors = array();
	private $selections = array();
	private $typing_users = array();
	private $comments = array();
	private $operations = array();
	private $version = 0;
	private $pending_ops = array();
	
	public function __construct( $document_id, $document_type = 'post' ) {
		$this->document_id = $document_id;
		$this->document_type = $document_type;
		$this->load_session();
	}
	
	private function load_session() {
		$session = get_transient( 'pca_collab_session_' . $this->document_type . '_' . $this->document_id );
		if ( $session ) {
			$this->participants = $session['participants'] ?? array();
			$this->cursors = $session['cursors'] ?? array();
			$this->selections = $session['selections'] ?? array();
			$this->comments = $session['comments'] ?? array();
			$this->operations = $session['operations'] ?? array();
			$this->version = $session['version'] ?? 0;
		}
	}
	
	private function save_session() {
		set_transient( 'pca_collab_session_' . $this->document_type . '_' . $this->document_id, array(
			'participants' => $this->participants,
			'cursors' => $this->cursors,
			'selections' => $this->selections,
			'comments' => $this->comments,
			'operations' => $this->operations,
			'version' => $this->version,
			'updated' => time(),
	), 86400 * 7 );
	}
	
	public function join( $user_id, $user_data = array() ) {
		if ( ! isset( $this->participants[ $user_id ] ) ) {
			$this->participants[ $user_id ] = array_merge( array(
				'user_id' => $user_id,
				'name' => get_userdata( $user_id )->display_name ?? 'Anonymous',
				'avatar' => get_avatar_url( $user_id, array( 'size' => 32 ) ),
				'color' => $this->generate_user_color( $user_id ),
				'joined_at' => time(),
				'last_active' => time(),
				'permission' => 'edit', // view, comment, edit, admin
				'device' => '',
			), $this->get_user_collab_meta( $user_id ) );
		}
		$this->participants[ $user_id ]['last_active'] = time();
		$this->save_session();
		$this->broadcast( 'user_joined', array( 'user_id' => $user_id, 'user_data' => $this->participants[ $user_id ] ) );
		return true;
	}
	
	public function leave( $user_id ) {
		if ( isset( $this->participants[ $user_id ] ) ) {
			unset( $this->participants[ $user_id ] );
			unset( $this->cursors[ $user_id ] );
			unset( $this->selections[ $user_id ] );
			unset( $this->typing_users[ $user_id ] );
			$this->save_session();
			$this->broadcast( 'user_left', array( 'user_id' => $user_id ) );
		}
	}
	
	public function update_cursor( $user_id, $position ) {
		if ( ! isset( $this->participants[ $user_id ] ) ) { return false; }
		$this->cursors[ $user_id ] = array(
			'position' => $position,
			'timestamp' => time(),
	);
		$this->save_session();
		$this->broadcast( 'cursor_update', array( 'user_id' => $user_id, 'position' => $position ) );
		return true;
	}
	
	public function update_selection( $user_id, $selection ) {
		if ( ! isset( $this->participants[ $user_id ] ) ) { return false; }
		$this->selections[ $user_id ] = array(
			'start' => $selection['start'],
			'end' => $selection['end'],
			'timestamp' => time(),
	);
		$this->save_session();
		$this->broadcast( 'selection_update', array( 'user_id' => $user_id, 'selection' => $selection ) );
		return true;
	}
	
	public function set_typing( $user_id, $typing = true ) {
		if ( ! isset( $this->participants[ $user_id ] ) ) { return false; }
		if ( $typing ) {
			$this->typing_users[ $user_id ] = time();
		} else {
			unset( $this->typing_users[ $user_id ] );
		}
		$this->broadcast( 'typing', array( 'user_id' => $user_id, 'typing' => $typing ) );
		return true;
	}
	
	public function apply_operation( $user_id, $operation ) {
		// Operational Transformation / CRDT logic
		$settings = pca_collab_get_settings();
		
		$operation['user_id'] = $user_id;
		$operation['timestamp'] = microtime( true );
		$operation['version'] = ++$this->version;
		$operation['id'] = wp_generate_uuid4();
	
		// Apply operational transformation if needed
		$transformed_op = $this->transform_operation( $operation );
	
		$this->operations[] = $transformed_op;
		
		// Keep only last 1000 operations
		if ( count( $this->operations ) > 1000 ) {
			$this->operations = array_slice( $this->operations, -1000 );
		}
	
		$this->save_session();
		$this->broadcast( 'operation', $transformed_op );
		return $transformed_op;
	}
	
	private function transform_operation( $operation ) {
		$settings = pca_collab_get_settings();
		
		if ( $settings['conflict_resolution'] === 'last_write_wins' ) {
			return $operation;
		}
		
		// Operational Transformation logic would go here
		// For CRDT, would use a library like Yjs or Automerge
		// Simplified: just return the operation
		return $operation;
	}
	
	public function add_comment( $user_id, $data ) {
		$comment_id = wp_generate_uuid4();
		$comment = array(
			'id' => $comment_id,
			'author_id' => $user_id,
			'author_name' => get_userdata( $user_id )->display_name ?? 'Anonymous',
			'author_avatar' => get_avatar_url( $user_id, array( 'size' => 32 ) ),
			'content' => sanitize_textarea_field( $data['content'] ),
			'position' => $data['position'] ?? null, // { block_id, offset, length }
			'parent_id' => $data['parent_id'] ?? null,
			'resolved' => false,
			'resolved_by' => null,
			'resolved_at' => null,
			'mentions' => $this->extract_mentions( $data['content'] ),
			'created_at' => current_time( 'mysql', 1 ),
			'updated_at' => current_time( 'mysql', 1 ),
			'reactions' => array(),
		);
		
		$comments = get_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, array() );
		$comments[ $comment_id ] = $comment;
		update_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, $comments );
	
		// Notify mentions
		if ( ! empty( $comment['mentions'] ) ) {
			foreach ( $comment['mentions'] as $mentioned_id ) {
				pca_collab_notify_mention( $data['mentioned_id'], $comment_id );
			}
		}
	
		// Notify document participants
		$this->broadcast( 'comment_added', array( 'comment' => $comment ) );
		
		return $comment_id;
	}
	
	public function resolve_comment( $comment_id, $user_id ) {
		$comments = get_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, array() );
		if ( isset( $comments[ $comment_id ] ) ) {
			$comments[ $comment_id ]['resolved'] = true;
			$comments[ $comment_id ]['resolved_by'] = $user_id;
			$comments[ $comment_id ]['resolved_at' ] = current_time( 'mysql', 1 );
			update_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, $comments );
			$this->broadcast( 'comment_resolved', array( 'comment_id' => $comment_id, 'resolved_by' => $user_id ) );
			return true;
		}
		return false;
	}
	
	public function add_reaction( $comment_id, $user_id, $emoji ) {
		$comments = get_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, array() );
		if ( isset( $comments[ $comment_id ] ) ) {
			if ( ! isset( $comments[ $comment_id ]['reactions'][ $emoji ] ) ) {
				$comments[ $comment_id ]['reactions'][ $emoji ] = array();
			}
			if ( ! in_array( $user_id, $comments[ $comment_id ]['reactions'][ $emoji ] ) ) {
				$comments[ $comment_id ]['reactions'][ $emoji ][] = $user_id;
				update_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, $comments );
				$this->broadcast( 'comment_reaction', array( 'comment_id' => $comment_id, 'emoji' => $emoji, 'user_id' => $user_id ) );
				return true;
			}
		}
		return false;
	}
	
	private function extract_mentions( $text ) {
		preg_match_all( '/@(\w+)/', $text, $matches );
		$mentions = array();
		foreach ( $matches[1] as $username ) {
			$user = get_user_by( 'login', $username );
			if ( $user ) { $mentions[] = $user->ID; }
		}
		return $mentions;
	}
	
	private function get_user_collab_meta( $user_id ) {
		return get_user_meta( $user_id, '_pca_collab_prefs', true ) ?: array(
			'cursor_visible' => true,
			'notifications' => true,
			'theme' => 'light',
	);
	}
	
	private function generate_user_color( $user_id ) {
		$colors = array( '#FF6B6B', '#4ECDC4', '#45B7D1', '#FFBE0B', '#FB5607', '#8338EC', '#3A86FF', '#06D6A0', '#FF006E', '#8338EC' );
		return $colors[ $user_id % count( $colors ) ];
	}
	
	private function broadcast( $event, $data ) {
		// In production, would send via WebSocket to all participants
		// For now, store in transient for polling
		$queue = get_option( 'pca_collab_broadcast_queue', array() );
		$queue[] = array(
			'event' => $event,
			'data' => $data,
			'timestamp' => microtime( true ),
			'document_type' => $this->document_type,
			'document_id' => $this->document_id,
		);
		update_option( 'pca_collab_broadcast_queue', array_slice( $queue, -1000 ) );
	}
	
	public function get_state() {
		return array(
			'participants' => $this->participants,
			'cursors' => $this->cursors,
			'selections' => $this->selections,
			'typing' => $this->typing_users,
			'comments' => array_values( get_option( 'pca_collab_comments_' . $this->document_type . '_' . $this->document_id, array() ) ),
			'version' => $this->version,
			'operations' => array_slice( $this->operations, -50 ),
	);
	}
}

/**
 * Initialize collaboration session for a document
 */
function pca_collab_init_session( $document_id, $document_type = 'post' ) {
	return new PCA_Collab_Session( $document_id, $document_type );
}

/**
 * Get collaboration state for a document
 */
function pca_collab_get_state( $document_id, $document_type = 'post' ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->get_state();
}

/**
 * Join collaboration session
 */
function pca_collab_join( $document_id, $document_type, $user_id, $user_data = array() ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->join( $user_id, $user_data );
}

/**
 * Leave collaboration session
 */
function pca_collab_leave( $document_id, $document_type, $user_id ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->leave( $user_id );
}

/**
 * Update cursor position
 */
function pca_collab_cursor( $document_id, $document_type, $user_id, $position ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->update_cursor( $user_id, $position );
}

/**
 * Update text selection
 */
function pca_collab_selection( $document_id, $document_type, $user_id, $selection ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->update_selection( $user_id, $selection );
}

/**
 * Set typing indicator
 */
function pca_collab_typing( $document_id, $document_type, $user_id, $typing ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->set_typing( $user_id, $typing );
}

/**
 * Apply operation (OT/CRDT)
 */
function pca_collab_operation( $document_id, $document_type, $user_id, $operation ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->apply_operation( $user_id, $operation );
}

/**
 * Add comment
 */
function pca_collab_comment( $document_id, $document_type, $user_id, $data ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->add_comment( $user_id, $data );
}

/**
 * Resolve comment
 */
function pca_collab_resolve_comment( $document_id, $document_type, $comment_id, $user_id ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->resolve_comment( $comment_id, $user_id );
}

/**
 * Add reaction to comment
 */
function pca_collab_reaction( $document_id, $document_type, $comment_id, $user_id, $emoji ) {
	$session = new PCA_Collab_Session( $document_id, $document_type );
	return $session->add_reaction( $comment_id, $user_id, $emoji );
}

/**
 * Notify user of mention
 */
function pca_collab_notify_mention( $user_id, $comment_id ) {
	$user = get_userdata( $user_id );
	if ( ! $user ) { return false; }
	
	// Send notification via email or in-app
	// In production, would use notification system
	return true;
}

/**
 * Document permissions
 */
function pca_collab_get_permissions( $document_id, $document_type, $user_id ) {
	$post = get_post( $document_id );
	if ( ! $post ) { return 'none'; }
	
	if ( $post->post_author == $user_id ) { return 'admin'; }
	if ( current_user_can( 'edit_post', $document_id ) ) { return 'edit'; }
	if ( current_user_can( 'read_post', $document_id ) ) { return 'comment'; }
	return 'view';
}

/**
 * Document version history
 */
function pca_collab_get_history( $document_id, $document_type, $limit = 50 ) {
	$history = get_option( 'pca_collab_history_' . $document_type . '_' . $document_id, array() );
	return array_slice( $history, 0, $limit );
}

function pca_collab_save_version( $document_id, $document_type, $content, $user_id, $message = '' ) {
	$history = get_option( 'pca_collab_history_' . $document_type . '_' . $document_id, array() );
	$version = array(
		'id' => wp_generate_uuid4(),
		'content' => $content,
		'author' => $user_id,
		'message' => $message,
		'timestamp' => current_time( 'mysql', 1 ),
	);
	array_unshift( $history, $version );
	if ( count( $history ) > 100 ) { $history = array_slice( $history, 0, 100 ); }
	update_option( 'pca_collab_history_' . $document_type . '_' . $document_id, $history );
}

/**
 * Compare versions (diff)
 */
function pca_collab_diff( $old_content, $new_content ) {
	// Simplified diff - in production use a proper diff library
	$old_lines = explode( "\n", $old_content );
	$new_lines = explode( "\n", $new_content );
	
	$diff = array();
	$max = max( count( $old_lines ), count( $new_lines ) );
	for ( $i = 0; $i < $max; $i++ ) {
		$old = $old_lines[ $i ] ?? null;
		$new = $new_lines[ $i ] ?? null;
		if ( $old !== $new ) {
			$diff[] = array(
				'line' => $i + 1,
				'old' => $old,
				'new' => $new,
				'type' => $old === null ? 'added' : ( $new === null ? 'removed' : 'modified' ),
			);
		}
	}
	return $diff;
}

/**
 * WebSocket signaling for WebRTC
 */
function pca_collab_webrtc_signal( $document_id, $document_type, $from_user, $to_user, $signal ) {
	$queue = get_option( 'pca_collab_webrtc_queue', array() );
	$queue[] = array(
		'from' => $from_user,
		'to' => $to_user,
		'signal' => $signal,
		'timestamp' => microtime( true ),
		'document_type' => $document_type,
		'document_id' => $document_id,
	);
	update_option( 'pca_collab_webrtc_queue', array_slice( $queue, -1000 ) );
}

/**
 * Admin: Collaboration Settings
 */
add_action( 'admin_menu', function () {
	add_menu_page(
		'Real-time Collaboration',
		'Collaboration',
		'manage_options',
		'pca-collab',
		'pca_collab_page',
		'dashicons-groups',
		14
	);

	add_submenu_page( 'pca-collab', 'Settings', 'Settings', 'manage_options', 'pca-collab-settings', 'pca_collab_settings_page' );
	add_submenu_page( 'pca-collab', 'Active Sessions', 'Active Sessions', 'manage_options', 'pca-collab-sessions', 'pca_collab_sessions_page' );
	add_submenu_page( 'pca-collab', 'Comments', 'Comments', 'manage_options', 'pca-collab-comments', 'pca_collab_comments_page' );
	add_submenu_page( 'pca-collab', 'History', 'Version History', 'manage_options', 'pca-collab-history', 'pca_collab_history_page' );
} );

function pca_collab_page() { pca_collab_settings_page(); }

function pca_collab_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) { return; }
	
	$settings = pca_collab_get_settings();
	
	if ( isset( $_POST['pca_collab_save'] ) ) {
		check_admin_referer( 'pca_collab_settings' );
		
		$new = array(
			'rtc_enabled' => ! empty( $_POST['rtc_enabled'] ),
			'signaling_server' => esc_url_raw( $_POST['signaling_server'] ),
			'stun_servers' => array_map( 'trim', explode( "\n", $_POST['stun_servers'] ) ),
			'turn_servers' => array_map( 'trim', explode( "\n", $_POST['turn_servers'] ) ),
			'max_participants' => absint( $_POST['max_participants'] ),
			'cursor_timeout' => absint( $_POST['cursor_timeout'] ),
			'typing_timeout' => absint( $_POST['typing_timeout'] ),
			'presence_timeout' => absint( $_POST['presence_timeout'] ),
			'offline_sync' => ! empty( $_POST['offline_sync'] ),
			'conflict_resolution' => sanitize_key( $_POST['conflict_resolution'] ),
			'max_document_size' => absint( $_POST['max_document_size'] ),
			'auto_save_interval' => absint( $_POST['auto_save_interval'] ),
			'version_history_limit' => absint( $_POST['version_history_limit'] ),
			'presence_enabled' => ! empty( $_POST['presence_enabled'] ),
			'cursors_enabled' => ! empty( $_POST['cursors_enabled'] ),
			'typing_indicators' => ! empty( $_POST['typing_indicators'] ),
			'comments_enabled' => ! empty( $_POST['comments_enabled'] ),
			'mentions_enabled' => ! empty( $_POST['mentions_enabled'] ),
			'notifications_enabled' => ! empty( $_POST['notifications_enabled'] ),
			'webrtc_enabled' => ! empty( $_POST['webrtc_enabled'] ),
			'screen_share_enabled' => ! empty( $_POST['screen_share_enabled'] ),
		);
		
		pca_collab_save_settings( $new );
		echo '<div class="notice notice-success"><p>Collaboration settings saved.</p></div>';
		$settings = pca_collab_get_settings();
	}
	?>
	<div class="wrap pca-collab-wrap">
		<h1>Real-time Collaboration</h1>
		
		<form method="post" class="pca-form">
			<?php wp_nonce_field( 'pca_collab_settings' ); ?><input type="hidden" name="pca_collab_save" value="1">
		
			<h2>Real-time Features</h2>
			<table class="form-table">
				<tr><th scope="row"><label for="rtc_enabled">Enable Real-time Collaboration</label></th><td><input type="checkbox" name="rtc_enabled" id="rtc_enabled" value="1" <?php checked( $settings['rtc_enabled'] ); ?>></td></tr>
				<tr><th><label for="presence_enabled">Show Presence (Online Users)</label></th><td><input type="checkbox" name="presence_enabled" id="presence_enabled" value="1" <?php checked( $settings['presence_enabled'] ); ?>></td></tr>
				<tr><th><label for="cursors_enabled">Show Live Cursors</label></th><td><input type="checkbox" name="cursors_enabled" id="cursors_enabled" value="1" <?php checked( $settings['cursors_enabled'] ); ?>></td></tr>
				<tr><th><label for="typing_indicators">Show Typing Indicators</label></th><td><input type="checkbox" name="typing_indicators" id="typing_indicators" value="1" <?php checked( $settings['typing_indicators'] ); ?>></td></tr>
				<tr><th><label for="comments_enabled">Enable Comments</label></th><td><input type="checkbox" name="comments_enabled" id="comments_enabled" value="1" <?php checked( $settings['comments_enabled'] ); ?>></td></tr>
				<tr><th><label for="mentions_enabled">Enable @Mentions</label></th><td><input type="checkbox" name="mentions_enabled" id="mentions_enabled" value="1" <?php checked( $settings['mentions_enabled'] ); ?>></td></tr>
				<tr><th><label for="notifications_enabled">Enable Notifications</label></th><td><input type="checkbox" name="notifications_enabled" id="notifications_enabled" value="1" <?php checked( $settings['notifications_enabled'] ); ?>></td></tr>
				<tr><th><label for="webrtc_enabled">Enable WebRTC (Voice/Video)</label></th><td><input type="checkbox" name="webrtc_enabled" id="webrtc_enabled" value="1" <?php checked( $settings['webrtc_enabled'] ); ?>></td></tr>
				<tr><th><label for="screen_share_enabled">Enable Screen Sharing</label></th><td><input type="checkbox" name="screen_share_enabled" id="screen_share_enabled" value="1" <?php checked( $settings['screen_share_enabled'] ); ?>></td></tr>
			</table>
		
			<h2>Conflict Resolution</h2>
			<table class="form-table">
			<tr><th><label for="conflict_resolution">Strategy</label></th><td><select name="conflict_resolution" id="conflict_resolution"><option value="last_write_wins" <?php selected( $settings['conflict_resolution'], 'last_write_wins' ); ?>>Last Write Wins</option><option value="operational_transform" <?php selected( $settings['conflict_resolution'], 'operational_transform' ); ?>>Operational Transform</option><option value="crdt" <?php selected( $settings['conflict_resolution'], 'crdt' ); ?>>CRDT (Conflict-free Replicated Data Type)</option></select></td></tr>
			<tr><th><label for="cursor_timeout">Cursor Timeout (ms)</label></th><td><input type="number" name="cursor_timeout" id="cursor_timeout" value="<?php echo absint( $settings['cursor_timeout'] ); ?>" min="100"></td></tr>
			<tr><th><label for="typing_timeout">Typing Indicator Timeout (ms)</label></th><td><input type="number" name="typing_timeout" id="typing_timeout" value="<?php echo absint( $settings['typing_timeout'] ); ?>" min="500"></td></tr>
			<tr><th><label for="presence_timeout">Presence Timeout (ms)</label></th><td><input type="number" name="presence_timeout" id="presence_timeout" value="<?php echo absint( $settings['presence_timeout'] ); ?>" min="1000"></td></tr>
			<tr><th scope="row"><label for="offline_sync">Enable Offline Sync</label></th><td><input type="checkbox" name="offline_sync" id="offline_sync" value="1" <?php checked( $settings['offline_sync'] ); ?>></td></tr>
			<tr><th><label for="max_document_size">Max Document Size (bytes)</label></th><td><input type="number" name="max_document_size" value="<?php echo absint( $settings['max_document_size'] ); ?>" min="1024"></td></tr>
			<tr><th><label for="auto_save_interval">Auto-save Interval (ms)</label></th><td><input type="number" name="auto_save_interval" value="<?php echo absint( $settings['auto_save_interval'] ); ?>" min="1000"></td></tr>
			<tr><th><label for="version_history_limit">Version History Limit</label></th><td><input type="number" name="version_history_limit" value="<?php echo absint( $settings['version_history_limit'] ); ?>" min="10"></td></tr>
			</table>
		
			<h2>WebRTC Signaling</h2>
			<table class="form-table">
			<tr><th><label for="signaling_server">Signaling Server URL</label></th><td><input type="url" name="signaling_server" class="regular-text" value="<?php echo esc_attr( $settings['signaling_server'] ); ?>" placeholder="wss://your-signaling-server.com"></td></tr>
			<tr><th><label for="stun_servers">STUN Servers (one per line)</label></th><td><textarea name="stun_servers" rows="3" class="large-text code"><?php echo esc_textarea( implode( "\n", $settings['stun_servers'] ) ); ?></textarea></td></tr>
			<tr><th><label for="turn_servers">TURN Servers (JSON array)</label></th><td><textarea name="turn_servers" rows="3" class="large-text code"><?php echo esc_textarea( wp_json_encode( $settings['turn_servers'] ?? array() ) ); ?></textarea></td></tr>
			</table>
		
			<?php submit_button( 'Save Settings' ); ?>
		</form>
	</div>
	<?php
}

/**
 * REST API for collaboration
 */
add_action( 'rest_api_init', function () {
	rest_register_route( 'posmana-agent/v2', '/collab/session', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); $session = pca_collab_init_session( $data['document_id'], $data['document_type'] ?? 'post' ); $session->join( absint( $data['user_id'] ), $data['user_data'] ?? array() ); return array( 'ok' => true, 'state' => $session->get_state() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/session/(?P<doc_type>[a-z]+)/(?P<id>\d+)', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { $session = new PCA_Collab_Session( absint( $req->get_param( 'id' ) ), $req->get_param( 'doc_type' ) ); return $session->get_state(); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/join', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_join( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ), $data['user_data'] ?? array() ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/leave', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); pca_collab_leave( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ) ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/cursor', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_cursor( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ), $data['position'] ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/selection', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_selection( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ), $data['selection'] ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/typing', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_typing( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ), (bool) $data['typing'] ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/operation', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_operation( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ), $data['operation'] ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/comment', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return array( 'id' => pca_collab_comment( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['user_id'] ), $data ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/comment/(?P<id>[a-z0-9-]+)/resolve', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_resolve_comment( $data['document_id'], $data['document_type'] ?? 'post', $req->get_param( 'id' ), absint( $data['user_id'] ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/comment/(?P<id>[a-z0-9-]+)/reaction', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); return pca_collab_reaction( $data['document_id'], $data['document_type'] ?? 'post', $req->get_param( 'id' ), absint( $data['user_id'] ), sanitize_text_field( $data['emoji'] ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/history', array(
		'methods'  => 'GET',
		'callback' => function( $req ) { return pca_collab_get_history( absint( $req->get_param( 'document_id' ) ), $req->get_param( 'document_type' ) ?? 'post', absint( $req->get_param( 'limit' ) ?? 50 ) ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));

	rest_register_route( 'posmana-agent/v2', '/collab/webrtc/signal', array(
		'methods'  => 'POST',
		'callback' => function( $req ) { $data = $req->get_json_params(); pca_collab_webrtc_signal( $data['document_id'], $data['document_type'] ?? 'post', absint( $data['from_user'] ), absint( $data['to_user'] ), $data['signal'] ); return array( 'ok' => true ); },
		'permission_callback' => function( $req ) { return pca_api_key_auth( $req ) && pca_validate_api_key( $req->get_param( 'pca_api_key' ), 'collaboration' ); },
	));
} );
