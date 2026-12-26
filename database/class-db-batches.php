<?php
/**
 * Durable, batch-scoped state for bulk operations.
 *
 * Tables: {prefix}lmsgb_batches (one row per batch) and
 * {prefix}lmsgb_batch_items (one row per batch item, UNIQUE batch+post).
 *
 * Item statuses: queued → running → success | failed; enqueue_failed;
 * canceled. rev37 (A4): a "success" item may carry a note in `error`
 * (written, but its History record is incomplete). Batch statuses: queued, running, complete,
 * complete_with_errors, failed, canceled.
 *
 * @since 4.2.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_DB_Batches {

	const OPEN_ITEM_STATUSES = array( 'queued', 'running' );

	/**
	 * @return string
	 */
	public static function batches_table() {
		global $wpdb;
		return $wpdb->prefix . 'lmsgb_batches';
	}

	/**
	 * @return string
	 */
	public static function items_table() {
		global $wpdb;
		return $wpdb->prefix . 'lmsgb_batch_items';
	}

	/**
	 * Create a batch and its items.
	 *
	 * @param string $batch_id  Batch ID (unique).
	 * @param string $post_type Item type.
	 * @param int[]  $post_ids  Post IDs (deduplicated).
	 * @param array  $settings  Settings to apply.
	 * @param int    $user_id   User.
	 * @param string $ip        IP.
	 * @param string $mode      async|sync.
	 * @return true|WP_Error
	 */
	public static function create( $batch_id, $post_type, $post_ids, $settings, $user_id, $ip, $mode ) {
		global $wpdb;
		$now = current_time( 'mysql' );

		$ok = $wpdb->insert(
			self::batches_table(),
			array(
				'batch_id'   => $batch_id,
				'post_type'  => $post_type,
				'mode'       => $mode,
				'status'     => 'queued',
				'total'      => count( $post_ids ),
				'settings'   => wp_json_encode( $settings ),
				'user_id'    => absint( $user_id ),
				'ip_address' => (string) $ip,
				'created_at' => $now,
				'updated_at' => $now,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%s', '%s', '%s' )
		);
		if ( false === $ok ) {
			return new WP_Error( 'lmsgb_batch_create_failed', __( 'Could not record the batch. Nothing was changed.', 'lms-gearbox' ) );
		}

		$table = self::items_table();
		foreach ( array_chunk( $post_ids, 200 ) as $chunk ) {
			$values = array();
			$params = array();
			foreach ( $chunk as $post_id ) {
				$values[] = '(%s, %d, %s, %s)';
				array_push( $params, $batch_id, $post_id, 'queued', $now );
			}
			$sql = "INSERT IGNORE INTO {$table} (batch_id, post_id, status, updated_at) VALUES " . implode( ',', $values ); // Only %s/%d placeholders, built above.
			$res = $wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
			if ( false === $res ) {
				self::delete( $batch_id );
				return new WP_Error( 'lmsgb_batch_create_failed', __( 'Could not record the batch items. Nothing was changed.', 'lms-gearbox' ) );
			}
		}
		return true;
	}

	/**
	 * @param string $batch_id Batch ID.
	 * @return object|null
	 */
	public static function get( $batch_id ) {
		global $wpdb;
		$table = self::batches_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch_id = %s", $batch_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * @param string $batch_id Batch ID.
	 * @param int    $post_id  Post ID.
	 * @return object|null
	 */
	public static function get_item( $batch_id, $post_id ) {
		global $wpdb;
		$table = self::items_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch_id = %s AND post_id = %d", $batch_id, $post_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Items of a batch, optionally filtered by status.
	 *
	 * @param string          $batch_id Batch ID.
	 * @param string[]|string $statuses Status filter.
	 * @return object[]
	 */
	public static function get_items( $batch_id, $statuses = array() ) {
		global $wpdb;
		$table    = self::items_table();
		$statuses = (array) $statuses;
		if ( empty( $statuses ) ) {
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch_id = %s ORDER BY id ASC", $batch_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		$in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE batch_id = %s AND status IN ($in) ORDER BY id ASC", array_merge( array( $batch_id ), $statuses ) ) );
	}

	/**
	 * Status => count for a batch.
	 *
	 * @param string $batch_id Batch ID.
	 * @return int[]
	 */
	public static function counts( $batch_id ) {
		global $wpdb;
		$table  = self::items_table();
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT status, COUNT(*) AS n FROM {$table} WHERE batch_id = %s GROUP BY status", $batch_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$counts = array( 'queued' => 0, 'running' => 0, 'success' => 0, 'failed' => 0, 'enqueue_failed' => 0, 'canceled' => 0 );
		foreach ( (array) $rows as $r ) {
			$counts[ $r->status ] = (int) $r->n;
		}
		return $counts;
	}

	/**
	 * Items that were updated with a note (rev37, A4): written, but a plugin's
	 * record of the change (e.g. History) could not be completed. Their status
	 * is "success" (they count as updated) and the note is in `error`.
	 *
	 * @since 1.1.0 (rev37)
	 *
	 * @param string $batch_id Batch ID.
	 * @param int    $limit    Maximum rows (0: count only).
	 * @return array{count:int,items:object[]}
	 */
	public static function noted_items( $batch_id, $limit = 20 ) {
		global $wpdb;
		$table = self::items_table();
		// Uses the batch_status (batch_id,status) index.
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE batch_id = %s AND status = 'success' AND error IS NOT NULL AND error <> ''", $batch_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$items = array();
		if ( $count && $limit > 0 ) {
			$items = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, status, error FROM {$table} WHERE batch_id = %s AND status = 'success' AND error IS NOT NULL AND error <> '' ORDER BY id ASC LIMIT %d", $batch_id, (int) $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		}
		return array(
			'count' => $count,
			'items' => (array) $items,
		);
	}

	/**
	 * Store the Action Scheduler action ID for an item.
	 *
	 * @param string $batch_id  Batch ID.
	 * @param int    $post_id   Post ID.
	 * @param int    $action_id Action ID.
	 */
	public static function set_action( $batch_id, $post_id, $action_id ) {
		global $wpdb;
		$wpdb->update( self::items_table(), array( 'action_id' => absint( $action_id ), 'updated_at' => current_time( 'mysql' ) ), array( 'batch_id' => $batch_id, 'post_id' => $post_id ), array( '%d', '%s' ), array( '%s', '%d' ) );
	}

	/**
	 * Atomically move an item from one of $from to $to.
	 *
	 * @param string   $batch_id Batch ID.
	 * @param int      $post_id  Post ID.
	 * @param string[] $from     Allowed current statuses.
	 * @param string   $to       New status.
	 * @param string   $error    Error message.
	 * @param bool     $attempt  Increment the attempts counter.
	 * @param int|null $fence    Require this attempts value (fencing token).
	 * @return bool True when this caller performed the transition.
	 */
	public static function transition( $batch_id, $post_id, $from, $to, $error = '', $attempt = false, $fence = null ) {
		global $wpdb;
		$table = self::items_table();
		$from  = (array) $from;
		$in    = implode( ',', array_fill( 0, count( $from ), '%s' ) );
		$inc   = $attempt ? ', attempts = attempts + 1' : '';
		$args  = array_merge( array( $to, $error, current_time( 'mysql' ), $batch_id, $post_id ), $from );
		$fsql  = '';
		if ( null !== $fence ) {
			$fsql   = ' AND attempts = %d';
			$args[] = (int) $fence;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, error = %s, updated_at = %s{$inc} WHERE batch_id = %s AND post_id = %d AND status IN ($in){$fsql}", $args ) );
		return 1 === (int) $n;
	}

	/**
	 * Re-claim an item stuck in "running" (worker died) after $stale seconds.
	 *
	 * @param string $batch_id     Batch ID.
	 * @param int    $post_id      Post ID.
	 * @param int    $stale        Seconds.
	 * @param int    $max_attempts Max attempts.
	 * @return bool
	 */
	public static function reclaim_stale( $batch_id, $post_id, $stale, $max_attempts ) {
		global $wpdb;
		$table  = self::items_table();
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - $stale );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET attempts = attempts + 1, updated_at = %s WHERE batch_id = %s AND post_id = %d AND status = 'running' AND updated_at < %s AND attempts < %d", current_time( 'mysql' ), $batch_id, $post_id, $cutoff, $max_attempts ) );
		return 1 === (int) $n;
	}

	/**
	 * Update the batch status (not completion).
	 *
	 * @param string $batch_id Batch ID.
	 * @param string $status   Status.
	 * @param string $only_if  Only when current status equals this ('' = always).
	 */
	public static function set_status( $batch_id, $status, $only_if = '' ) {
		global $wpdb;
		$table = self::batches_table();
		if ( $only_if ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = %s, updated_at = %s WHERE batch_id = %s AND status = %s", $status, current_time( 'mysql' ), $batch_id, $only_if ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			return;
		}
		$wpdb->update( $table, array( 'status' => $status, 'updated_at' => current_time( 'mysql' ) ), array( 'batch_id' => $batch_id ), array( '%s', '%s' ), array( '%s' ) );
	}

	/**
	 * Claim the one-time completion dispatch. Exactly one caller gets true.
	 *
	 * @param string $batch_id Batch ID.
	 * @param string $status   Final status.
	 * @return bool
	 */
	public static function claim_completion( $batch_id, $status ) {
		global $wpdb;
		$table = self::batches_table();
		$now   = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$n = $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET completion_dispatched = 1, status = %s, finished_at = %s, updated_at = %s WHERE batch_id = %s AND completion_dispatched = 0", $status, $now, $now, $batch_id ) );
		return 1 === (int) $n;
	}

	/**
	 * Open batches (not yet finished).
	 *
	 * @param int $older_than Only those last updated more than N seconds ago (0 = all).
	 * @return object[]
	 */
	public static function open_batches( $older_than = 0 ) {
		global $wpdb;
		$table = self::batches_table();
		if ( $older_than > 0 ) {
			$cutoff = wp_date( 'Y-m-d H:i:s', time() - $older_than );
			return $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE completion_dispatched = 0 AND updated_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}
		return $wpdb->get_results( "SELECT * FROM {$table} WHERE completion_dispatched = 0" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Most recent bulk-editor batches (newest first), for the editor pages'
	 * "Recent background updates" status list.
	 *
	 * Only ordinary bulk-apply batches ("{type}_…" ids) of the given item
	 * types; repair/restore batches are excluded.
	 *
	 * @since 4.2.5
	 *
	 * @param string[] $types   Item types (course|lesson|topic|quiz).
	 * @param int      $user_id Only this user's batches (0 = any user).
	 * @param int      $limit   Maximum rows.
	 * @return object[]
	 */
	public static function recent( $types, $user_id = 0, $limit = 5 ) {
		global $wpdb;
		$table = self::batches_table();
		$where = array();
		$args  = array();
		foreach ( array_values( array_intersect( array( 'course', 'lesson', 'topic', 'quiz' ), (array) $types ) ) as $type ) {
			$where[] = '( post_type = %s AND batch_id LIKE %s )';
			$args[]  = $type;
			$args[]  = $wpdb->esc_like( $type . '_' ) . '%';
		}
		if ( empty( $where ) ) {
			return array();
		}
		$sql = "SELECT * FROM {$table} WHERE ( " . implode( ' OR ', $where ) . ' )';
		if ( $user_id > 0 ) {
			$sql   .= ' AND user_id = %d';
			$args[] = (int) $user_id;
		}
		$sql   .= ' ORDER BY created_at DESC, batch_id DESC LIMIT %d';
		$args[] = max( 1, min( 20, (int) $limit ) );
		return $wpdb->get_results( $wpdb->prepare( $sql, $args ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Mark every open item of a batch canceled.
	 *
	 * @param string $batch_id Batch ID.
	 * @param string $reason   Reason.
	 * @return int Items canceled.
	 */
	public static function cancel_open_items( $batch_id, $reason ) {
		global $wpdb;
		$table = self::items_table();
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (int) $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET status = 'canceled', error = %s, updated_at = %s WHERE batch_id = %s AND status IN ('queued','running')", $reason, current_time( 'mysql' ), $batch_id ) );
	}

	/**
	 * Delete a batch and its items.
	 *
	 * @param string $batch_id Batch ID.
	 */
	public static function delete( $batch_id ) {
		global $wpdb;
		$wpdb->delete( self::items_table(), array( 'batch_id' => $batch_id ), array( '%s' ) );
		$wpdb->delete( self::batches_table(), array( 'batch_id' => $batch_id ), array( '%s' ) );
	}

	/**
	 * Remove finished batch state older than $days.
	 *
	 * @param int $days Days.
	 * @return int Batches removed.
	 */
	public static function purge_finished( $days = 7 ) {
		global $wpdb;
		$batches = self::batches_table();
		$items   = self::items_table();
		$cutoff  = wp_date( 'Y-m-d H:i:s', time() - max( 1, $days ) * DAY_IN_SECONDS );
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$wpdb->query( $wpdb->prepare( "DELETE i FROM {$items} i INNER JOIN {$batches} b ON b.batch_id = i.batch_id WHERE b.completion_dispatched = 1 AND b.finished_at < %s", $cutoff ) );
		$n = $wpdb->query( $wpdb->prepare( "DELETE FROM {$batches} WHERE completion_dispatched = 1 AND finished_at < %s", $cutoff ) );
		// phpcs:enable
		return (int) $n;
	}
}
