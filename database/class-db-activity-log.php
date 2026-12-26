<?php
/**
 * Database operations for the lmsgb_activity_log table.
 *
 * @since 3.0.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_DB_Activity_Log {

	/**
	 * Get the table name.
	 *
	 * @since 3.0.0
	 *
	 * @return string Full table name with prefix.
	 */
	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . 'lmsgb_activity_log';
	}

	/**
	 * Create the table.
	 *
	 * @since 3.0.0
	 */
	public static function create_table() {
		global $wpdb;
		$table   = self::table_name();
		$charset = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			user_id bigint(20) unsigned NOT NULL DEFAULT 0,
			user_name varchar(100) NOT NULL DEFAULT '',
			action_type varchar(50) NOT NULL DEFAULT '',
			object_type varchar(50) NOT NULL DEFAULT '',
			object_id bigint(20) unsigned NOT NULL DEFAULT 0,
			object_title varchar(255) NOT NULL DEFAULT '',
			details text NOT NULL,
			diff_data longtext,
			ip_address varchar(45) NOT NULL DEFAULT '',
			user_agent varchar(512) NOT NULL DEFAULT '',
			created_at datetime NOT NULL DEFAULT '0000-00-00 00:00:00',
			PRIMARY KEY  (id),
			KEY action_type (action_type),
			KEY created_at (created_at)
		) {$charset};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql );
	}

	/**
	 * Log an activity.
	 *
	 * @since 3.0.0
	 * @since 3.0.4 Added IP, user agent, diff_data.
	 *
	 * @param string $action_type  e.g. 'bulk_update', 'course_edit', 'quiz_edit', 'restore'.
	 * @param string $object_type  e.g. 'course', 'lesson', 'quiz'.
	 * @param int    $object_id    Post ID.
	 * @param string $object_title Post title.
	 * @param string $details      Human-readable description.
	 * @param array  $diff         Optional before/after diff array.
	 * @param int    $override_user_id User the entry is for (background work).
	 * @param array|null $client  rev35c: 'ip' / 'user_agent' recorded for the user
	 *                            this entry is for (background work runs in
	 *                            another request, e.g. a visitor's WP-Cron hit).
	 * @return int|false Insert ID or false.
	 */
	public static function log( $action_type, $object_type, $object_id, $object_title, $details, $diff = array(), $override_user_id = 0, $client = null ) {
		global $wpdb;

		// The free activity log (LMS Gearbox → Activity Log); off only when an
		// administrator turned it off in Settings.
		if ( function_exists( 'lmsgb_records_activity' ) && ! lmsgb_records_activity() ) {
			return false;
		}

		// Use override user_id for async context (Action Scheduler workers).
		$uid  = $override_user_id > 0 ? $override_user_id : get_current_user_id();
		$user = get_userdata( $uid );

		$user_name = '';
		if ( $user ) {
			$user_name = $user->display_name ? $user->display_name : $user->user_login;
		}

		// Core records no IP address or browser. A plugin may supply them
		// through the lmsgb_client_ip / lmsgb_client_user_agent filters (1.1.0).
		$ip = function_exists( 'lmsgb_get_client_ip' ) ? lmsgb_get_client_ip() : '';
		$ua = function_exists( 'lmsgb_get_client_user_agent' ) ? lmsgb_get_client_user_agent() : '';

		// rev35c: an entry for another user (background work) never takes this
		// request's client details — only what the caller recorded for that user.
		if ( is_array( $client ) || 0 === get_current_user_id() || ( $override_user_id > 0 && (int) $override_user_id !== get_current_user_id() ) ) { // Also: no signed-in user (scheduled scans run on any visitor's WP-Cron request).
			$ip = ( is_array( $client ) && isset( $client['ip'] ) && filter_var( (string) $client['ip'], FILTER_VALIDATE_IP ) ) ? (string) $client['ip'] : '';
			$ua = ( is_array( $client ) && isset( $client['user_agent'] ) ) ? (string) $client['user_agent'] : '';
		}

		$result = $wpdb->insert(
			self::table_name(),
			array(
				'user_id'      => $uid,
				'user_name'    => sanitize_text_field( $user_name ),
				'action_type'  => sanitize_text_field( $action_type ),
				'object_type'  => sanitize_text_field( $object_type ),
				'object_id'    => absint( $object_id ),
				'object_title' => sanitize_text_field( $object_title ),
				'details'      => sanitize_textarea_field( $details ),
				'diff_data'    => ! empty( $diff ) ? wp_json_encode( $diff ) : '',
				'ip_address'   => sanitize_text_field( $ip ),
				'user_agent'   => mb_substr( sanitize_text_field( $ua ), 0, 512 ),
				'created_at'   => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		return false !== $result ? $wpdb->insert_id : false;
	}

	/**
	 * Get logs with pagination and optional filter.
	 *
	 * @since 3.0.0
	 *
	 * @param int    $per_page    Results per page.
	 * @param int    $page        Current page.
	 * @param string $filter_type Action type filter (empty = all).
	 * @return array Array of log row objects.
	 */
	public static function get_logs( $per_page = 50, $page = 1, $filter_type = '', $date_from = '', $date_to = '', $filter_user = 0 ) {
		global $wpdb;
		$table  = self::table_name();
		$offset = ( $page - 1 ) * $per_page;
		$where  = array();
		$params = array();

		if ( ! empty( $filter_type ) ) {
			self::action_filter( $filter_type, $where, $params );
		}
		if ( ! empty( $date_from ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = sanitize_text_field( $date_from ) . ' 00:00:00';
		}
		if ( ! empty( $date_to ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = sanitize_text_field( $date_to ) . ' 23:59:59';
		}
		if ( $filter_user > 0 ) {
			$where[]  = 'user_id = %d';
			$params[] = $filter_user;
		}

		$where_sql = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';
		$params[]  = $per_page;
		$params[]  = $offset;

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM {$table} {$where_sql} ORDER BY created_at DESC, id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL -- rev35g: id breaks ties so pages never overlap
				$params
			)
		);
	}

	/**
	 * Join an edit to this user's entry for the same item made moments ago
	 * (rev35c): one block-editor Update saves the post and then LearnDash's
	 * settings boxes, two requests for one edit. The joined entry keeps the
	 * first "before" and the latest "after" of each setting.
	 *
	 * @since 1.0.1
	 *
	 * @param string $action_type Action.
	 * @param int    $object_id   Post ID.
	 * @param string $details     New description.
	 * @param array  $diff        Changes of this save.
	 * @param int    $window      Seconds.
	 * @return bool True when joined (nothing else to write).
	 */
	public static function merge_recent( $action_type, $object_id, $details, $diff, $window = 30 ) {
		global $wpdb;
		if ( ( function_exists( 'lmsgb_records_activity' ) && ! lmsgb_records_activity() ) || ! get_current_user_id() ) {
			return false;
		}
		$table = self::table_name();
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$row = $wpdb->get_row( $wpdb->prepare(
			"SELECT id, diff_data FROM {$table} WHERE user_id = %d AND action_type = %s AND object_id = %d AND created_at >= %s ORDER BY id DESC LIMIT 1",
			get_current_user_id(),
			$action_type,
			absint( $object_id ),
			gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - (int) $window ) // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- created_at is stored in site time.
		) );
		$prev = $row ? json_decode( (string) $row->diff_data, true ) : null;
		// Only the two saves of ONE Update are joined: one of them changed no
		// LearnDash setting (the post save). Two edits with changes stay two entries.
		if ( ! $row || ( ! empty( $prev ) && ! empty( $diff ) ) ) {
			// phpcs:enable
			return false;
		}
		$merged = array();
		foreach ( array_merge( is_array( $prev ) ? $prev : array(), (array) $diff ) as $d ) {
			if ( ! is_array( $d ) || ! isset( $d['field'] ) ) {
				continue;
			}
			$f = (string) $d['field'];
			if ( isset( $merged[ $f ] ) ) {
				$merged[ $f ]['after'] = isset( $d['after'] ) ? $d['after'] : '';
			} else {
				$merged[ $f ] = $d;
			}
		}
		$merged = array_values( array_filter( $merged, function ( $d ) {
			return ( isset( $d['before'] ) ? (string) $d['before'] : '' ) !== ( isset( $d['after'] ) ? (string) $d['after'] : '' );
		} ) );
		$text = preg_replace( '/ \d+ field\(s\) changed\.$/', '', (string) $details );
		if ( $merged ) {
			$text .= sprintf( ' %d field(s) changed.', count( $merged ) );
		}
		$wpdb->update(
			$table,
			array( 'details' => sanitize_textarea_field( $text ), 'diff_data' => $merged ? wp_json_encode( $merged ) : '' ),
			array( 'id' => (int) $row->id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
		// phpcs:enable
		return true;
	}

	/**
	 * Action filter. rev35c: topic edits are logged as "topic_edit"; earlier
	 * versions logged them as "lesson_edit" (object type "topic"), so both
	 * filters read those entries by their object type (nothing is rewritten).
	 *
	 * @since 1.0.1
	 *
	 * @param string $filter_type Action type.
	 * @param array  $where       SQL conditions (by reference).
	 * @param array  $params      Query values (by reference).
	 */
	private static function action_filter( $filter_type, &$where, &$params ) {
		if ( 'lesson_edit' === $filter_type ) {
			$where[] = "action_type = 'lesson_edit' AND object_type <> 'topic'";
		} elseif ( 'topic_edit' === $filter_type ) {
			$where[] = "( action_type = 'topic_edit' OR ( action_type = 'lesson_edit' AND object_type = 'topic' ) )";
		} else {
			$where[]  = 'action_type = %s';
			$params[] = $filter_type;
		}
	}

	/**
	 * Get total log count with optional filters.
	 *
	 * @since 3.0.0
	 * @since 3.1.2 Added date range support.
	 *
	 * @param string $filter_type Action type filter.
	 * @param string $date_from   Date from (Y-m-d).
	 * @param string $date_to     Date to (Y-m-d).
	 * @return int Total count.
	 */
	public static function get_total( $filter_type = '', $date_from = '', $date_to = '', $filter_user = 0 ) {
		global $wpdb;
		$table  = self::table_name();
		$where  = array();
		$params = array();

		if ( ! empty( $filter_type ) ) {
			self::action_filter( $filter_type, $where, $params );
		}
		if ( ! empty( $date_from ) ) {
			$where[]  = 'created_at >= %s';
			$params[] = sanitize_text_field( $date_from ) . ' 00:00:00';
		}
		if ( ! empty( $date_to ) ) {
			$where[]  = 'created_at <= %s';
			$params[] = sanitize_text_field( $date_to ) . ' 23:59:59';
		}
		if ( $filter_user > 0 ) {
			$where[]  = 'user_id = %d';
			$params[] = $filter_user;
		}

		$where_sql = ! empty( $where ) ? 'WHERE ' . implode( ' AND ', $where ) : '';

		if ( ! empty( $params ) ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM {$table} {$where_sql}", // phpcs:ignore WordPress.DB.PreparedSQL
					$params
				)
			);
		}

		// rev35p: a filter without parameters (e.g. Lesson edit) still narrows the count.
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where_sql}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- $where_sql holds only fixed SQL here (no values).
	}

	/**
	 * Clear all logs.
	 *
	 * @since 3.0.0
	 */
	public static function clear_all() {
		global $wpdb;
		$table = self::table_name();
		$wpdb->query( "TRUNCATE TABLE {$table}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
	}

	/**
	 * Delete entries older than a site-local cutoff (daily retention).
	 *
	 * @since 1.1.0
	 *
	 * @param string $cutoff Site-local MySQL datetime.
	 * @return int Rows deleted.
	 */
	public static function prune( $cutoff ) {
		global $wpdb;
		$table = self::table_name();
		return (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal.
	}

	/**
	 * Get distinct users from the activity log.
	 *
	 * @since 3.2.0
	 * @return array
	 */
	public static function get_distinct_users() {
		global $wpdb;
		$table = self::table_name();

		return $wpdb->get_results(
			"SELECT DISTINCT user_id, user_name FROM {$table} WHERE user_name != '' ORDER BY user_name ASC" // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		);
	}

}
