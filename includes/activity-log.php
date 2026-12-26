<?php
/**
 * Activity Log — free Core feature.
 *
 * Core records who changed which LearnDash item, when, and what changed
 * (LMSGB_DB_Activity_Log), and shows that record on LMS Gearbox → Activity Log.
 * Administrators see every entry; users granted the page by role see only
 * their own. Core records no IP address or browser.
 *
 * Plugins can extend the page through:
 * - `lmsgb_activity_log_toolbar` (action): extra buttons in the page toolbar;
 * - `lmsgb_activity_log_row_client` (filter): a short client note per entry;
 * - `lmsgb_activity_action_labels` (filter): names for their own actions.
 *
 * @since 1.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Logged actions and their names (also the Activity Log filter).
 *
 * @since 1.1.0
 *
 * @return array action type => label
 */
function lmsgb_activity_action_labels() {
	$labels = array(
		'bulk_update'             => __( 'Bulk update', 'lms-gearbox' ),
		'cancel'                  => __( 'Bulk update canceled', 'lms-gearbox' ),
		'restore'                 => __( 'Restore', 'lms-gearbox' ),
		'course_edit'             => __( 'Course edit', 'lms-gearbox' ),
		'lesson_edit'             => __( 'Lesson edit', 'lms-gearbox' ),
		'topic_edit'              => __( 'Topic edit', 'lms-gearbox' ),
		'quiz_edit'               => __( 'Quiz edit', 'lms-gearbox' ),
		'question_edit'           => __( 'Question edit', 'lms-gearbox' ),
		'quiz_consistency_repair' => __( 'Quiz settings repair', 'lms-gearbox' ),
		'structure_scan'          => __( 'Inspector scan', 'lms-gearbox' ),
		'audit_scan'              => __( 'Scheduled Inspector scan', 'lms-gearbox' ),
		'orphan_scan'             => __( 'Orphan scan', 'lms-gearbox' ),
		'orphan_delete'           => __( 'Orphan cleanup', 'lms-gearbox' ),
		'orphan_restore'          => __( 'Orphans restored from Trash', 'lms-gearbox' ),
		'search_replace'          => __( 'Search & Replace', 'lms-gearbox' ),
		'search_replace_undo'     => __( 'Search & Replace undone', 'lms-gearbox' ),
	);

	/**
	 * Filter the action names shown in the Activity Log.
	 *
	 * @since 1.1.0
	 *
	 * @param array $labels action type => label.
	 */
	$labels = apply_filters( 'lmsgb_activity_action_labels', $labels );
	return is_array( $labels ) ? $labels : array();
}

/**
 * A logged action as words.
 *
 * @since 1.1.0
 *
 * @param string $action      Stored action type.
 * @param string $object_type Stored object type.
 * @return string
 */
function lmsgb_activity_action_label( $action, $object_type ) {
	if ( 'lesson_edit' === $action && 'topic' === $object_type ) {
		$action = 'topic_edit'; // Logged as lesson_edit before 1.0.1.
	}
	$labels = lmsgb_activity_action_labels();
	return isset( $labels[ $action ] ) ? $labels[ $action ] : ucfirst( str_replace( '_', ' ', (string) $action ) );
}

/**
 * A setting's name as its editor shows it (from the registered settings
 * fields), or the key in words.
 *
 * @since 1.1.0
 *
 * @param string $object_type course|lesson|topic|quiz.
 * @param string $key         Unprefixed LearnDash setting key.
 * @return string
 */
function lmsgb_activity_field_label( $object_type, $key ) {
	static $cache = array();
	$object_type = sanitize_key( $object_type );
	if ( ! isset( $cache[ $object_type ] ) ) {
		$cache[ $object_type ] = array();
		$func                  = 'lmsgb_get_' . $object_type . '_settings_fields';
		if ( function_exists( $func ) ) {
			foreach ( (array) call_user_func( $func ) as $section ) {
				if ( isset( $section['fields'] ) && is_array( $section['fields'] ) ) {
					foreach ( $section['fields'] as $fk => $fd ) {
						if ( is_array( $fd ) && ! empty( $fd['label'] ) ) {
							$cache[ $object_type ][ $fk ] = wp_strip_all_tags( (string) $fd['label'] );
						}
					}
				}
			}
		}
	}
	$key = (string) $key;
	if ( isset( $cache[ $object_type ][ $key ] ) ) {
		return $cache[ $object_type ][ $key ];
	}
	$words = trim( preg_replace( '/\s+/', ' ', str_replace( array( '_', '-' ), ' ', preg_replace( '/([a-z])([A-Z])/', '$1 $2', $key ) ) ) );
	return '' === $words ? $key : ucwords( $words );
}

/**
 * Is an Activity & Recovery add-on older than 1.1.0 running? It ships its own
 * Activity Logs page, so Core leaves that page to it (same slug, same grants).
 *
 * @since 1.1.0
 *
 * @return bool
 */
function lmsgb_activity_log_page_owned_elsewhere() {
	return defined( 'LMSGB_HA_BOOTED' ) && defined( 'LMSGB_HA_VERSION' ) && version_compare( LMSGB_HA_VERSION, '1.1.0', '<' );
}

add_action( 'plugins_loaded', function () {
	if ( ! did_action( 'lmsgb_core_loaded' ) || lmsgb_activity_log_page_owned_elsewhere() ) {
		return;
	}

	add_filter( 'lmsgb_register_subpages', function ( $pages ) {
		$pages['activity-logs'] = array( 'slug' => 'lmsgb-activity-logs', 'title' => __( 'Activity Log', 'lms-gearbox' ) );
		return $pages;
	} );

	add_filter( 'lmsgb_register_pages', function ( $map ) {
		$map['lmsgb-activity-logs'] = LMSGB_PLUGIN_DIR . 'admin/activity-log/activity-log-page.php';
		return $map;
	} );

	add_action( 'lmsgb_enqueue_assets', function ( $hook, $hook_suffixes ) {
		if ( isset( $hook_suffixes['activity-logs'] ) && $hook === $hook_suffixes['activity-logs'] ) {
			wp_enqueue_script(
				'lmsgb-activity-log-js',
				LMSGB_PLUGIN_URL . 'admin/js/activity-log.js',
				array( 'jquery', 'lmsgb-admin-js' ),
				LMSGB_VERSION,
				true
			);
			// rev37 (B9): texts for a failed list request.
			wp_localize_script(
				'lmsgb-activity-log-js',
				'lmsgb_activity_log_i18n',
				array(
					'failed'  => __( 'The activity log could not be loaded.', 'lms-gearbox' ),
					'retry'   => __( 'Try again', 'lms-gearbox' ),
					'loading' => __( 'Loading logs…', 'lms-gearbox' ),
				)
			);
		}
	}, 10, 2 );

	add_action( 'wp_ajax_lmsgb_activity_log_list', 'lmsgb_activity_log_ajax_list' );
	add_action( 'wp_ajax_lmsgb_activity_log_clear', 'lmsgb_activity_log_ajax_clear' );
}, 25 ); // After add-ons boot at plugins_loaded priority 20.

/**
 * AJAX: one page of Activity Log entries.
 *
 * @since 1.1.0
 */
function lmsgb_activity_log_ajax_list() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );

	if ( ! lmsgb_user_can_access( 'lmsgb-activity-logs' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	$filter_type = isset( $_POST['filter_type'] ) && is_scalar( $_POST['filter_type'] ) ? sanitize_key( wp_unslash( $_POST['filter_type'] ) ) : '';
	$filter_user = isset( $_POST['filter_user'] ) && is_scalar( $_POST['filter_user'] ) ? absint( wp_unslash( $_POST['filter_user'] ) ) : 0;
	$date_from   = isset( $_POST['date_from'] ) && is_scalar( $_POST['date_from'] ) ? sanitize_text_field( wp_unslash( $_POST['date_from'] ) ) : '';
	$date_to     = isset( $_POST['date_to'] ) && is_scalar( $_POST['date_to'] ) ? sanitize_text_field( wp_unslash( $_POST['date_to'] ) ) : '';
	$date_from   = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_from ) ? $date_from : '';
	$date_to     = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date_to ) ? $date_to : '';
	$page        = ( isset( $_POST['page'] ) && is_scalar( $_POST['page'] ) ) ? min( 100000, max( 1, absint( wp_unslash( $_POST['page'] ) ) ) ) : 1;
	$per_page    = ( isset( $_POST['per_page'] ) && is_scalar( $_POST['per_page'] ) ) ? absint( wp_unslash( $_POST['per_page'] ) ) : 50;
	$per_page    = ( $per_page < 1 ) ? 50 : min( 2000, $per_page );

	// Users granted the page by role see only their own entries (filtered in
	// SQL before pagination and counts).
	$is_admin = current_user_can( 'manage_options' );
	if ( ! $is_admin ) {
		$filter_user = get_current_user_id();
	}

	$rows  = LMSGB_DB_Activity_Log::get_logs( $per_page, $page, $filter_type, $date_from, $date_to, $filter_user );
	$total = LMSGB_DB_Activity_Log::get_total( $filter_type, $date_from, $date_to, $filter_user );

	$logs = array();
	foreach ( (array) $rows as $row ) {
		if ( ! is_object( $row ) ) {
			continue;
		}
		$diff = array();
		if ( ! empty( $row->diff_data ) ) {
			$dd = json_decode( (string) $row->diff_data, true );
			if ( is_array( $dd ) ) {
				foreach ( $dd as $d ) {
					if ( is_array( $d ) && isset( $d['field'] ) ) {
						$diff[] = array(
							'label'  => in_array( $row->object_type, array( 'course', 'lesson', 'topic', 'quiz' ), true ) ? lmsgb_activity_field_label( $row->object_type, $d['field'] ) : (string) $d['field'],
							'before' => isset( $d['before'] ) ? (string) $d['before'] : '',
							'after'  => isset( $d['after'] ) ? (string) $d['after'] : '',
						);
					}
				}
			}
		}

		/**
		 * A short note about the client of an entry (for example where it was
		 * made from), shown under the user's name. Empty by default: Core
		 * records no client details.
		 *
		 * @since 1.1.0
		 *
		 * @param string $note     ''.
		 * @param object $row      Stored entry.
		 * @param bool   $is_admin Whether the viewer is an administrator.
		 */
		$client = apply_filters( 'lmsgb_activity_log_row_client', '', $row, $is_admin );

		$logs[] = array(
			'id'           => (int) $row->id,
			'created_at'   => (string) $row->created_at,
			'user_id'      => (int) $row->user_id,
			'user_name'    => (string) $row->user_name,
			'action_type'  => (string) $row->action_type,
			'action_label' => lmsgb_activity_action_label( (string) $row->action_type, (string) $row->object_type ),
			'object_type'  => (string) $row->object_type,
			'object_id'    => (int) $row->object_id,
			'object_title' => (string) $row->object_title,
			'details'      => (string) $row->details,
			'diff'         => $diff,
			'client'       => is_string( $client ) ? $client : '',
		);
	}

	wp_send_json_success( array(
		'logs'        => $logs,
		'total'       => $total,
		'total_pages' => max( 1, (int) ceil( $total / $per_page ) ),
		'page'        => $page,
	) );
}

/**
 * AJAX: clear the whole Activity Log (administrators only).
 *
 * @since 1.1.0
 */
function lmsgb_activity_log_ajax_clear() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	LMSGB_DB_Activity_Log::clear_all();

	wp_send_json_success( array(
		'message' => __( 'All activity logs cleared.', 'lms-gearbox' ),
	) );
}
