<?php
/**
 * Audit Trail logging.
 *
 * Logs to: internal activity_log table, Simple History, custom hooks.
 * Tracks: bulk updates, LearnDash course/lesson/topic/quiz edits, restores.
 *
 * @since 2.0.0
 * @since 3.0.0 Added internal activity_log table, LearnDash post save tracking.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_Audit_Trail {

	/**
	 * Constructor — register hooks.
	 *
	 * @since 2.0.0
	 * @since 3.0.0 Added LearnDash save_post hooks.
	 */
	public function __construct() {
		// Our own bulk update hook.
		add_action( 'lmsgb_bulk_update_completed', array( $this, 'log_batch_complete' ), 10, 4 );

		// Capture meta BEFORE save for diff comparison.
		add_action( 'pre_post_update', array( $this, 'snapshot_before_save' ), 10, 2 );

		// Track LearnDash post type edits.
		// rev35c: after LearnDash has written its settings (it saves them on
		// save_post at priority 50), so the entry lists what changed.
		add_action( 'save_post', array( $this, 'log_ld_edit' ), 99, 3 );
	}

	/**
	 * Snapshot meta before save for diff comparison.
	 *
	 * @since 3.0.4
	 *
	 * @param int   $post_id Post ID.
	 * @param array $data    Post data array.
	 */
	public function snapshot_before_save( $post_id, $data ) {
		if ( function_exists( 'lmsgb_records_activity' ) && ! lmsgb_records_activity() ) {
			return; // 1.1.0: the activity log is turned off in Settings.
		}
		$pt = get_post_type( $post_id );
		$meta_map = array(
			'sfwd-courses'  => '_sfwd-courses',
			'sfwd-lessons'  => '_sfwd-lessons',
			'sfwd-topic'    => '_sfwd-topic',
			'sfwd-quiz'     => '_sfwd-quiz',
			'sfwd-question' => '_sfwd-question',
		);

		if ( ! isset( $meta_map[ $pt ] ) ) {
			return;
		}

		$meta = get_post_meta( $post_id, $meta_map[ $pt ], true );
		if ( is_array( $meta ) ) {
			$this->pre_save_snapshots[ $post_id ] = $meta;
		}
	}

	/**
	 * Stored pre-save snapshots for diff building.
	 *
	 * @var array
	 */
	private $pre_save_snapshots = array();

	/**
	 * Log a completed batch update.
	 *
	 * @since 2.0.0
	 *
	 * @param string $batch_id  Batch identifier.
	 * @param int[]  $post_ids  Updated post IDs.
	 * @param string $post_type Post type.
	 * @param int    $user_id   User who triggered it.
	 */
	public function log_batch_complete( $batch_id, $post_ids, $post_type, $user_id ) {
		// rev35c: the count is the items actually updated ($post_ids: the items
		// that succeeded); items left unchanged are named as such. The user is
		// recorded in the entry's user fields only (not in the text), so erasing
		// a person's data also removes them from the entry.
		$count = count( (array) $post_ids );
		$total = $count;
		// rev35d: the batch's own total (items refused before any change — e.g.
		// open in the editor — count too). 1.1.0: read from Core's batch record only.
		if ( class_exists( 'LMSGB_DB_Batches' ) ) {
			$brow = LMSGB_DB_Batches::get( $batch_id );
			if ( $brow && isset( $brow->total ) ) {
				$total = max( $total, (int) $brow->total );
			}
		}
		$type  = ucfirst( $post_type );

		if ( $total > $count ) {
			$message = sprintf(
				/* translators: 1: updated count 2: total count 3: post type 4: batch ID */
				_n( 'Bulk update: %1$d of %2$d LearnDash %3$s item updated, the rest left unchanged (Batch: %4$s)', 'Bulk update: %1$d of %2$d LearnDash %3$s items updated, the rest left unchanged (Batch: %4$s)', $total, 'lms-gearbox' ),
				$count,
				$total,
				$type,
				$batch_id
			);
		} else {
			$message = sprintf(
				/* translators: 1: count 2: post type 3: batch ID */
				_n( 'Bulk updated %1$d LearnDash %2$s item (Batch: %3$s)', 'Bulk updated %1$d LearnDash %2$s items (Batch: %3$s)', $count, 'lms-gearbox' ),
				$count,
				$type,
				$batch_id
			);
		}

		// rev37 (A4): updated items whose History record could not be completed.
		if ( class_exists( 'LMSGB_DB_Batches' ) && method_exists( 'LMSGB_DB_Batches', 'noted_items' ) ) {
			$noted = LMSGB_DB_Batches::noted_items( $batch_id, 0 );
			if ( $noted['count'] > 0 ) {
				/* translators: %d: number of items */
				$message .= ' ' . sprintf( _n( '%d updated item has an incomplete History record.', '%d updated items have an incomplete History record.', $noted['count'], 'lms-gearbox' ), $noted['count'] );
			}
		}

		// Client details recorded with the batch when it started (empty unless a
		// plugin supplies them); this runs in the background queue (rev35c).
		global $wpdb;
		$batch_ip = (string) $wpdb->get_var( $wpdb->prepare( "SELECT ip_address FROM {$wpdb->prefix}lmsgb_batches WHERE batch_id = %s", $batch_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Log to internal table — pass user_id for async context.
		LMSGB_DB_Activity_Log::log(
			'bulk_update',
			$post_type,
			0,
			/* translators: 1: count 2: post type */
			sprintf( _n( '%1$d %2$s item', '%1$d %2$s items', $count, 'lms-gearbox' ), $count, $type ),
			$message,
			array(),
			$user_id,
			array( 'ip' => $batch_ip, 'user_agent' => '' )
		);

		// Simple History.
		if ( function_exists( 'SimpleLogger' ) ) {
			SimpleLogger()->info( $message, array(
				'batch_id'  => $batch_id,
				'post_type' => $post_type,
				'count'     => $count,
			) );
		}

		do_action( 'lmsgb_audit_log', $message, array(
			'batch_id'  => $batch_id,
			'post_type' => $post_type,
			'count'     => $count,
			'user_id'   => $user_id,
		) );
	}

	/**
	 * Log a LearnDash post edit with diff data.
	 *
	 * Unified handler for courses, lessons, topics, and quizzes.
	 *
	 * @since 3.0.4
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 * @param bool    $update  Whether this is an update.
	 */
	public function log_ld_edit( $post_id, $post, $update ) {
		if ( function_exists( 'lmsgb_records_activity' ) && ! lmsgb_records_activity() ) {
			return; // 1.1.0: the activity log is turned off in Settings.
		}
		if ( ! $update || wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}
		// rev35d: not a LearnDash edit — LMS Gearbox's own write (logged by that
		// tool), or a move to / out of Trash (not a settings edit).
		if ( ( function_exists( 'lmsgb_internal_write' ) && lmsgb_internal_write() ) || 'trash' === $post->post_status || doing_action( 'wp_trash_post' ) || doing_action( 'untrash_post' ) || doing_action( 'untrashed_post' ) ) {
			return;
		}

		$type_map = array(
			'sfwd-courses'  => array( 'type' => 'course',   'action' => 'course_edit',   'meta' => '_sfwd-courses' ),
			'sfwd-lessons'  => array( 'type' => 'lesson',   'action' => 'lesson_edit',   'meta' => '_sfwd-lessons' ),
			'sfwd-topic'    => array( 'type' => 'topic',    'action' => 'topic_edit',    'meta' => '_sfwd-topic' ), // rev35c: was lesson_edit.
			'sfwd-quiz'     => array( 'type' => 'quiz',     'action' => 'quiz_edit',     'meta' => '_sfwd-quiz' ),
			'sfwd-question' => array( 'type' => 'question', 'action' => 'question_edit', 'meta' => '_sfwd-question' ),
		);

		$pt = $post->post_type;
		if ( ! isset( $type_map[ $pt ] ) ) {
			return;
		}

		$info = $type_map[ $pt ];
		$diff = array();

		// Build diff from pre-save snapshot.
		if ( isset( $this->pre_save_snapshots[ $post_id ] ) ) {
			$before = $this->pre_save_snapshots[ $post_id ];
			$after  = get_post_meta( $post_id, $info['meta'], true );
			if ( is_array( $after ) ) {
				$all_keys = array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) );
				foreach ( $all_keys as $k ) {
					$old = isset( $before[ $k ] ) ? $before[ $k ] : '';
					$new = isset( $after[ $k ] ) ? $after[ $k ] : '';
					// Strip the prefix for cleaner display.
					$clean_key = preg_replace( '/^sfwd-(courses|lessons|topic|quiz|question)_/', '', $k );
					// rev35c: LearnDash re-saves unchanged values in its own forms
					// (true/false, numbers, lists); only real changes are listed.
					if ( function_exists( 'lmsgb_ld_canon_value' ) ) {
						$old = lmsgb_ld_canon_value( $info['type'], $clean_key, $old );
						$new = lmsgb_ld_canon_value( $info['type'], $clean_key, $new );
					}
					$old_s = is_array( $old ) ? wp_json_encode( $old ) : (string) $old;
					$new_s = is_array( $new ) ? wp_json_encode( $new ) : (string) $new;
					if ( $old_s !== $new_s ) {
						$diff[] = array(
							'field'  => $clean_key,
							'before' => $old_s,
							'after'  => $new_s,
						);
					}
				}
			}
			unset( $this->pre_save_snapshots[ $post_id ] );
		}

		$label = ucfirst( $info['type'] );
		$msg   = sprintf( '%s "%s" (ID: %d) was updated.', $label, $post->post_title, $post_id );
		if ( ! empty( $diff ) ) {
			$msg .= sprintf( ' %d field(s) changed.', count( $diff ) );
		}

		// rev35c: one Update in the block editor saves twice (the post, then
		// LearnDash's settings boxes): the second save joins the first entry.
		if ( LMSGB_DB_Activity_Log::merge_recent( $info['action'], $post_id, $msg, $diff ) ) {
			return;
		}

		LMSGB_DB_Activity_Log::log(
			$info['action'],
			$info['type'],
			$post_id,
			$post->post_title,
			$msg,
			$diff
		);
	}
}
