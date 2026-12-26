<?php
/**
 * Background processor for bulk operations.
 *
 * Every batch is recorded durably (LMSGB_DB_Batches): one batch row plus one
 * row per item. Action Scheduler (bundled with LearnDash) runs the items when
 * available; otherwise items run synchronously through the same code path.
 *
 * Guarantees:
 *   - Progress and completion are scoped to the batch (never a global queue).
 *   - Each item is claimed atomically (queued → running), so a duplicate or
 *     retried action never applies the same item twice.
 *   - Plugins may record each item through lmsgb_before_item_write / lmsgb_after_item_write.
 *   - Write failures are recorded as failed items, never as successes.
 *   - Exactly one caller dispatches completion (atomic UPDATE claim), and the
 *     completion hook receives the IDs that actually succeeded.
 *   - Items whose worker died are reconciled from Action Scheduler status.
 *
 * @since 2.0.0
 * @since 4.2.0 Batch-scoped durable state, idempotency and reconciliation.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_Background_Processor {

	const HOOK  = 'lmsgb_process_item';
	const GROUP = 'lmsgb_bulk_group';

	/** Seconds after which a "running" item is considered abandoned. */
	const STALE_RUNNING = 600;

	/** Max attempts per item (initial run + stale re-claims). */
	const MAX_ATTEMPTS = 3;

	/**
	 * Check if Action Scheduler is available.
	 *
	 * @since 2.0.0
	 *
	 * @return bool
	 */
	public static function has_action_scheduler() {
		$available = function_exists( 'as_enqueue_async_action' ) && class_exists( 'ActionScheduler' );

		/**
		 * Filter whether bulk batches run through Action Scheduler.
		 *
		 * @since 4.2.0
		 *
		 * @param bool $available Whether Action Scheduler is usable.
		 */
		return (bool) apply_filters( 'lmsgb_use_action_scheduler', $available );
	}

	/**
	 * Schedule a batch of items.
	 *
	 * @since 2.0.0
	 * @since 4.2.0 Durable batch state; returns an 'error' key on failure.
	 *
	 * @param string $batch_id  Unique batch identifier.
	 * @param int[]  $post_ids  Post IDs to update.
	 * @param string $post_type quiz|course|lesson|topic.
	 * @param array  $settings  Settings key => value pairs.
	 * @param int    $user_id   User performing the action.
	 * @param string $ip        Client IP.
	 * @return array Result with 'mode' ('async'|'sync') and counts, or 'error'.
	 */
	public static function schedule_batch( $batch_id, $post_ids, $post_type, $settings, $user_id, $ip = '' ) {
		$post_ids = array_values( array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) ) );
		$batch_id = sanitize_text_field( $batch_id );
		$async    = self::has_action_scheduler();
		$mode     = $async ? 'async' : 'sync';

		if ( empty( $post_ids ) || '' === $batch_id ) {
			return array( 'mode' => $mode, 'batch_id' => $batch_id, 'error' => __( 'Nothing to process.', 'lms-gearbox' ), 'total' => 0 );
		}

		$created = LMSGB_DB_Batches::create( $batch_id, $post_type, $post_ids, $settings, $user_id, $ip, $mode );
		if ( is_wp_error( $created ) ) {
			return array( 'mode' => $mode, 'batch_id' => $batch_id, 'error' => $created->get_error_message(), 'total' => count( $post_ids ) );
		}

		return $async
			? self::schedule_async( $batch_id, $post_ids )
			: self::process_sync( $batch_id, $post_ids );
	}

	/**
	 * Enqueue one Action Scheduler action per item (args: batch + post only).
	 *
	 * @param string $batch_id Batch ID.
	 * @param int[]  $post_ids Post IDs.
	 * @return array
	 */
	private static function schedule_async( $batch_id, $post_ids ) {
		$scheduled = 0;
		$failed    = 0;

		LMSGB_DB_Batches::set_status( $batch_id, 'running' );

		foreach ( $post_ids as $post_id ) {
			try {
				$action_id = (int) as_enqueue_async_action( self::HOOK, array( array( 'batch_id' => $batch_id, 'post_id' => $post_id ) ), self::GROUP );
			} catch ( \Throwable $e ) {
				$action_id = 0;
			}

			if ( $action_id > 0 ) {
				LMSGB_DB_Batches::set_action( $batch_id, $post_id, $action_id );
				++$scheduled;
			} else {
				LMSGB_DB_Batches::transition( $batch_id, $post_id, array( 'queued' ), 'enqueue_failed', __( 'Could not be queued.', 'lms-gearbox' ) );
				++$failed;
			}
		}

		// All enqueues failed → the batch is finished right away.
		self::maybe_finalize( $batch_id );

		// Action Scheduler dispatches its own async runner on admin shutdown
		// (at most once a minute) and progress polling keeps nudging it.
		// WP-Cron is an extra fallback where loopback requests are blocked.
		if ( $scheduled && function_exists( 'spawn_cron' ) && ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) ) {
			spawn_cron();
		}

		return array(
			'mode'           => 'async',
			'batch_id'       => $batch_id,
			'scheduled'      => $scheduled,
			'enqueue_failed' => $failed,
			'total'          => count( $post_ids ),
		);
	}

	/**
	 * Process items synchronously (no Action Scheduler).
	 *
	 * @param string $batch_id Batch ID.
	 * @param int[]  $post_ids Post IDs.
	 * @return array
	 */
	private static function process_sync( $batch_id, $post_ids ) {
		LMSGB_DB_Batches::set_status( $batch_id, 'running' );

		foreach ( $post_ids as $post_id ) {
			self::run_item( $batch_id, $post_id, false );
		}

		self::maybe_finalize( $batch_id );
		$counts = LMSGB_DB_Batches::counts( $batch_id );

		return array(
			'mode'     => 'sync',
			'batch_id' => $batch_id,
			'updated'  => $counts['success'],
			'failed'   => $counts['failed'] + $counts['enqueue_failed'] + $counts['canceled'],
			'total'    => count( $post_ids ),
		);
	}

	/**
	 * Action Scheduler callback — processes one item.
	 *
	 * @since 2.0.0
	 * @since 4.2.0 Args carry only batch_id + post_id; legacy payloads still run.
	 *
	 * @param array $args { batch_id, post_id } (legacy: + post_type, settings, user_id, ip).
	 * @throws \Throwable Re-thrown so Action Scheduler marks the action failed.
	 */
	public static function process_item( $args ) {
		if ( ! is_array( $args ) || empty( $args['post_id'] ) ) {
			return;
		}

		$batch_id = isset( $args['batch_id'] ) ? (string) $args['batch_id'] : '';
		$post_id  = absint( $args['post_id'] );
		$batch    = '' !== $batch_id ? LMSGB_DB_Batches::get( $batch_id ) : null;

		if ( ! $batch ) {
			// Pre-4.2.0 action still in the queue: its payload carries everything.
			if ( isset( $args['settings'], $args['post_type'] ) && is_array( $args['settings'] ) ) {
				$result = self::execute_single_item( $batch_id, $post_id, sanitize_key( $args['post_type'] ), $args['settings'], isset( $args['user_id'] ) ? absint( $args['user_id'] ) : 0, isset( $args['ip'] ) ? (string) $args['ip'] : '' );
				if ( is_wp_error( $result ) && ! self::is_written_note( $result ) ) {
					throw new \RuntimeException( esc_html( $result->get_error_message() ) ); // Visible as a failed action.
				}
			}
			return;
		}

		self::run_item( $batch_id, $post_id, true );
		self::maybe_finalize( $batch_id );
	}

	/**
	 * Claim, execute and record one batch item.
	 *
	 * @param string $batch_id Batch ID.
	 * @param int    $post_id  Post ID.
	 * @param bool   $rethrow  Re-throw unexpected errors (Action Scheduler context).
	 * @throws \Throwable When $rethrow.
	 */
	private static function run_item( $batch_id, $post_id, $rethrow ) {
		$batch = LMSGB_DB_Batches::get( $batch_id );
		if ( ! $batch || 'canceled' === $batch->status ) {
			return;
		}

		// Atomic claim. A duplicate / concurrent run gets false and stops.
		$claimed = LMSGB_DB_Batches::transition( $batch_id, $post_id, array( 'queued' ), 'running', '', true );
		if ( ! $claimed ) {
			// Worker died mid-item earlier? Allow a bounded, stale re-claim.
			$claimed = LMSGB_DB_Batches::reclaim_stale( $batch_id, $post_id, self::STALE_RUNNING, self::MAX_ATTEMPTS );
		}
		if ( ! $claimed ) {
			return;
		}

		// Fencing token: a stale re-claim bumps attempts, so a late old worker's
		// final status write (which requires the attempts it claimed) fails.
		$claimed_item = LMSGB_DB_Batches::get_item( $batch_id, $post_id );
		$fence        = $claimed_item ? (int) $claimed_item->attempts : 0;

		$settings = json_decode( $batch->settings, true );
		$settings = is_array( $settings ) ? $settings : array();

		try {
			$result = self::execute_single_item( $batch_id, $post_id, $batch->post_type, $settings, (int) $batch->user_id, $batch->ip_address );
		} catch ( \Throwable $e ) {
			// rev35 (L-3): users see a plain reason; the technical detail (which
			// may hold server paths) goes to the PHP error log only.
			if ( defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
				error_log( sprintf( 'LMS Gearbox: item %d of batch %s failed: %s', (int) $post_id, sanitize_key( $batch_id ), $e->getMessage() ) ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
			LMSGB_DB_Batches::transition( $batch_id, $post_id, array( 'running' ), 'failed', __( 'An unexpected error stopped this item before it finished. Check the item before running it again. The technical detail is in the site\'s PHP error log when debug logging is on.', 'lms-gearbox' ), false, $fence );
			if ( $rethrow ) {
				self::maybe_finalize( $batch_id );
				throw $e;
			}
			return;
		}

		if ( self::is_written_note( $result ) ) {
			// rev37 (A4): written, but its change record is incomplete: counted as
			// updated, with the note kept on the item.
			LMSGB_DB_Batches::transition( $batch_id, $post_id, array( 'running' ), 'success', $result->get_error_message(), false, $fence );
		} elseif ( is_wp_error( $result ) ) {
			LMSGB_DB_Batches::transition( $batch_id, $post_id, array( 'running' ), 'failed', $result->get_error_message(), false, $fence );
		} else {
			LMSGB_DB_Batches::transition( $batch_id, $post_id, array( 'running' ), 'success', '', false, $fence );
		}
	}

	/**
	 * Execute a single item update: before-write hook + apply + after-write hook.
	 *
	 * @since 2.0.0
	 * @since 4.2.0 Returns true|WP_Error.
	 * @since 1.1.0 Recording for undo moved to plugins (write hooks).
	 *
	 * @param string $batch_id  Batch ID.
	 * @param int    $post_id   Post ID.
	 * @param string $post_type quiz|course|lesson|topic.
	 * @param array  $settings  Settings to apply.
	 * @param int    $user_id   User ID.
	 * @param string $ip        IP.
	 * @return true|WP_Error
	 */
	private static function execute_single_item( $batch_id, $post_id, $post_type, $settings, $user_id, $ip = '' ) {
		$meta_key_map = array(
			'quiz'   => '_sfwd-quiz',
			'course' => '_sfwd-courses',
			'lesson' => '_sfwd-lessons',
			'topic'  => '_sfwd-topic',
		);
		if ( ! isset( $meta_key_map[ $post_type ] ) ) {
			return new WP_Error( 'lmsgb_bad_type', __( 'Unsupported item type.', 'lms-gearbox' ) );
		}
		$meta_key = $meta_key_map[ $post_type ];

		// rev37 (A6): an item trashed or deleted after the change was queued is
		// not written, and says why (a deleted one used to fail with "may no
		// longer edit this item"). Drafts, scheduled and private items are written as before.
		$item_status = get_post_status( $post_id );
		if ( false === $item_status ) {
			return new WP_Error( 'lmsgb_item_deleted', __( 'This item no longer exists (it was deleted after the change was queued); nothing was written.', 'lms-gearbox' ) );
		}
		if ( 'trash' === $item_status ) {
			return new WP_Error( 'lmsgb_item_trashed', __( 'This item is in the Trash, so it was left unchanged. Restore it first to change its settings.', 'lms-gearbox' ) );
		}

		// rev35g: the user who started the batch must still be allowed to make
		// this change when the queued item runs (rights can be removed meanwhile).
		if ( $user_id > 0 ) {
			$page = function_exists( 'lmsgb_bulk_page_for_type' ) ? lmsgb_bulk_page_for_type( $post_type ) : '';
			if ( ! user_can( $user_id, 'edit_post', $post_id ) || ( '' !== $page && function_exists( 'lmsgb_user_can_access' ) && ! lmsgb_user_can_access( $page, $user_id ) ) ) {
				return new WP_Error( 'lmsgb_not_allowed', __( 'The user who started this change may no longer edit this item; it was left unchanged.', 'lms-gearbox' ) );
			}
		}

		$record_id = 0;
		$context   = array(
			'batch_id'  => (string) $batch_id,
			'post_id'   => (int) $post_id,
			'post_type' => (string) $post_type,
			'meta_key'  => $meta_key,
			'settings'  => is_array( $settings ) ? $settings : array(),
			'user_id'   => (int) $user_id,
			'ip'        => (string) $ip,
		);

		// Post-scoped coordination: one LMS Gearbox read-modify-write per post.
		$post_lock  = lmsgb_post_lock_name( $post_id );
		$post_token = lmsgb_acquire_lock_wait( $post_lock, 120, 30 );
		if ( ! $post_token ) {
			return new WP_Error( 'lmsgb_post_busy', __( 'Another LMS Gearbox operation kept this item busy; it was left unchanged. Run the batch again for this item.', 'lms-gearbox' ) );
		}

		// rev35d: like WordPress's own Bulk Edit, skip a post someone else has
		// open in the editor (their Update would undo this change).
		$locker = function_exists( 'lmsgb_post_edit_lock_user' ) ? lmsgb_post_edit_lock_user( $post_id, $user_id ) : 0;
		if ( $locker ) {
			lmsgb_release_lock( $post_lock, $post_token );
			return new WP_Error( 'lmsgb_post_edited', lmsgb_post_edit_lock_message( $locker, false ) );
		}

		if ( '' !== $batch_id ) {
			/**
			 * Runs under the item's lock, before anything is written.
			 *
			 * A plugin that keeps its own record of bulk changes (for example to
			 * undo them) records the item's current state here and returns the
			 * record ID; returning a WP_Error leaves the item unchanged. Core
			 * keeps no such record itself.
			 *
			 * @since 1.1.0
			 *
			 * @param int|WP_Error $record_id 0.
			 * @param array        $context   batch_id, post_id, post_type, meta_key, settings, user_id, ip.
			 */
			$record_id = self::apply_before_item_write( $context );
			if ( is_wp_error( $record_id ) ) {
				lmsgb_release_lock( $post_lock, $post_token );
				return $record_id;
			}
		}

		if ( ! lmsgb_owns_lock( $post_lock, $post_token ) ) {
			$lost = new WP_Error( 'lmsgb_post_busy', __( 'Lost the item lock before writing; item left unchanged.', 'lms-gearbox' ) );
			if ( $record_id ) {
				// rev37 (A3): close the record started above (nothing was written).
				apply_filters( 'lmsgb_after_item_write', true, $record_id, $context, $lost );
			}
			return $lost;
		}
		$after_done = false;

		/**
		 * Apply bulk settings to a single item.
		 *
		 * Core handles 'course'; Bulk Settings handles quiz/lesson/topic.
		 * Return true on success, WP_Error/false on failure; null means "not
		 * handled".
		 *
		 * @since 4.0.0
		 * @since 4.2.0 WP_Error return values are recorded as failures.
		 *
		 * @param mixed  $result    Null until an applier handles the item.
		 * @param string $post_type 'quiz' | 'course' | 'lesson' | 'topic'.
		 * @param int    $post_id   Post ID being updated.
		 * @param array  $settings  Settings key => value pairs.
		 */
		try {
			$applied = apply_filters( 'lmsgb_apply_item_settings', null, $post_type, $post_id, $settings );

			if ( null === $applied ) {
				$applied = new WP_Error( 'lmsgb_no_applier', __( 'No active LMS Gearbox add-on can apply settings to this item type.', 'lms-gearbox' ) );
			} elseif ( false === $applied ) {
				$applied = new WP_Error( 'lmsgb_apply_failed', __( 'The settings could not be applied.', 'lms-gearbox' ) );
			} elseif ( ! is_wp_error( $applied ) ) {
				$applied = true;
			}

			if ( $record_id ) {
				/**
				 * Runs under the item's lock, right after the write, for a record
				 * started by `lmsgb_before_item_write`. Return a WP_Error to report
				 * that the record could not be completed (the change itself stays).
				 *
				 * @since 1.1.0
				 *
				 * @param true|WP_Error $ok        True.
				 * @param int           $record_id Record ID from lmsgb_before_item_write.
				 * @param array         $context   As for lmsgb_before_item_write.
				 * @param true|WP_Error $applied   Outcome of the write.
				 */
				$after_done = true;
				$ok         = apply_filters( 'lmsgb_after_item_write', true, $record_id, $context, $applied );
				if ( is_wp_error( $ok ) && ! is_wp_error( $applied ) ) {
					// rev37 (A4): the data WAS written; only its record is incomplete.
					$applied = new WP_Error(
						'lmsgb_written_with_note',
						/* translators: %s: why the change record could not be completed */
						sprintf( __( 'Updated, but its History record is incomplete: %s', 'lms-gearbox' ), $ok->get_error_message() ),
						array( 'written' => true )
					);
				}
			}
		} catch ( \Throwable $e ) {
			if ( $record_id && ! $after_done ) {
				// rev37 (A3): the record started before the write is closed as failed.
				apply_filters( 'lmsgb_after_item_write', true, $record_id, $context, new WP_Error( 'lmsgb_apply_exception', __( 'An unexpected error stopped this item before it finished.', 'lms-gearbox' ) ) );
			}
			throw $e;
		} finally {
			lmsgb_release_lock( $post_lock, $post_token );
		}
		return $applied;
	}

	/**
	 * Run `lmsgb_before_item_write` so that a later listener returning nothing
	 * (null, 0, garbage) cannot erase the record ID an earlier listener
	 * returned, nor a WP_Error that stops the write (rev37, A3).
	 *
	 * The contract is unchanged (one int|WP_Error value passed along the
	 * filter); a guard added after each priority's listeners keeps the last
	 * valid value. A later listener may still replace it with another ID.
	 *
	 * @since 1.1.0 (rev37)
	 *
	 * @param array $context As passed to the filter.
	 * @return int|WP_Error Record ID (0: none) or WP_Error.
	 */
	private static function apply_before_item_write( $context ) {
		global $wp_filter;
		$kept   = 0;
		$guards = array();
		if ( isset( $wp_filter['lmsgb_before_item_write'] ) && $wp_filter['lmsgb_before_item_write'] instanceof WP_Hook ) {
			$guard = function ( $value ) use ( &$kept ) {
				if ( is_wp_error( $kept ) ) {
					return $kept; // A refusal stands.
				}
				if ( is_wp_error( $value ) || ( is_numeric( $value ) && (int) $value > 0 ) ) {
					$kept = is_wp_error( $value ) ? $value : (int) $value;
				}
				return $kept;
			};
			foreach ( array_keys( $wp_filter['lmsgb_before_item_write']->callbacks ) as $priority ) {
				add_filter( 'lmsgb_before_item_write', $guard, $priority, 1 );
				$guards[] = $priority;
			}
		}
		$value = apply_filters( 'lmsgb_before_item_write', 0, $context );
		foreach ( $guards as $priority ) {
			remove_filter( 'lmsgb_before_item_write', $guard, $priority );
		}
		if ( $guards ) {
			$value = $kept;
		}
		return is_wp_error( $value ) ? $value : max( 0, (int) $value );
	}

	/**
	 * Is this item outcome "written, with a note" (rev37, A4)?
	 *
	 * @since 1.1.0 (rev37)
	 *
	 * @param mixed $result Outcome of execute_single_item().
	 * @return bool
	 */
	private static function is_written_note( $result ) {
		return is_wp_error( $result ) && 'lmsgb_written_with_note' === $result->get_error_code();
	}

	/**
	 * Finish a batch once no item is open: exactly-once completion dispatch.
	 *
	 * @since 4.2.0
	 *
	 * @param string $batch_id Batch ID.
	 * @return bool True when this call dispatched completion.
	 */
	public static function maybe_finalize( $batch_id ) {
		$counts = LMSGB_DB_Batches::counts( $batch_id );
		if ( $counts['queued'] + $counts['running'] > 0 ) {
			return false;
		}

		$errors = $counts['failed'] + $counts['enqueue_failed'];
		if ( 0 === $errors && 0 === $counts['canceled'] ) {
			$status = 'complete';
		} elseif ( $counts['success'] > 0 ) {
			$status = 'complete_with_errors';
		} elseif ( 0 === $errors ) {
			$status = 'canceled';
		} else {
			$status = 'failed';
		}

		if ( ! LMSGB_DB_Batches::claim_completion( $batch_id, $status ) ) {
			return false; // Already dispatched by another worker.
		}

		$batch     = LMSGB_DB_Batches::get( $batch_id );
		$succeeded = array_map( 'intval', wp_list_pluck( LMSGB_DB_Batches::get_items( $batch_id, 'success' ), 'post_id' ) );

		/**
		 * Fires once per batch when every item has finished.
		 *
		 * @since 2.0.0
		 * @since 4.2.0 Fired exactly once; $post_ids are the items that succeeded.
		 *
		 * @param string $batch_id  Batch ID.
		 * @param int[]  $post_ids  Post IDs updated successfully.
		 * @param string $post_type Item type.
		 * @param int    $user_id   User who started the batch.
		 */
		do_action( 'lmsgb_bulk_update_completed', $batch_id, $succeeded, $batch->post_type, (int) $batch->user_id );

		/**
		 * Fires once per batch with the full outcome summary.
		 *
		 * @since 4.2.0
		 *
		 * @param string $batch_id Batch ID.
		 * @param array  $summary  status, post_type, user_id, total, mode and per-status counts.
		 */
		do_action( 'lmsgb_batch_finished', $batch_id, array_merge( $counts, array(
			'status'    => $status,
			'post_type' => $batch->post_type,
			'user_id'   => (int) $batch->user_id,
			'total'     => (int) $batch->total,
			'mode'      => $batch->mode,
		) ) );

		return true;
	}

	/**
	 * Is a DATETIME (site-local) older than $seconds?
	 *
	 * @param string $datetime Site-local MySQL datetime.
	 * @param int    $seconds  Age.
	 * @return bool
	 */
	private static function older_than( $datetime, $seconds ) {
		return $datetime < wp_date( 'Y-m-d H:i:s', time() - $seconds );
	}

	/**
	 * Reconcile open items with Action Scheduler (dead workers, lost actions).
	 *
	 * @since 4.2.0
	 *
	 * @param string $batch_id Batch ID.
	 */
	public static function reconcile( $batch_id ) {
		$batch = LMSGB_DB_Batches::get( $batch_id );
		if ( ! $batch || (int) $batch->completion_dispatched ) {
			return;
		}

		$store = ( class_exists( 'ActionScheduler' ) && method_exists( 'ActionScheduler', 'store' ) ) ? ActionScheduler::store() : null;

		foreach ( LMSGB_DB_Batches::get_items( $batch_id, array( 'queued', 'running' ) ) as $item ) {
			$pid = (int) $item->post_id;

			if ( 'sync' === $batch->mode || ! $store || ! (int) $item->action_id ) {
				// No queue to ask: only a long-stale item is declared lost.
				if ( self::older_than( $item->updated_at, self::STALE_RUNNING ) ) {
					LMSGB_DB_Batches::transition( $batch_id, $pid, array( 'queued', 'running' ), 'failed', __( 'Interrupted before completion — check this item before retrying.', 'lms-gearbox' ) );
				}
				continue;
			}

			try {
				$as_status = $store->get_status( (int) $item->action_id );
			} catch ( \Throwable $e ) {
				$as_status = 'missing';
			}

			if ( in_array( $as_status, array( 'failed', 'canceled', 'missing' ), true ) ) {
				LMSGB_DB_Batches::transition(
					$batch_id,
					$pid,
					array( 'queued', 'running' ),
					'failed',
					/* translators: %s: Action Scheduler status */
					sprintf( __( 'Background task ended without finishing (%s) — check this item before retrying.', 'lms-gearbox' ), $as_status )
				);
			} elseif ( 'complete' === $as_status ) {
				// The action returned but the item was never marked (lost write).
				LMSGB_DB_Batches::transition( $batch_id, $pid, array( 'queued', 'running' ), 'failed', __( 'Outcome unknown — check this item before retrying.', 'lms-gearbox' ) );
			}
		}

		self::maybe_finalize( $batch_id );
	}

	/**
	 * Cancel every open batch (Core deactivation).
	 *
	 * @since 4.2.0
	 *
	 * @param string $reason Reason stored on canceled items.
	 * @return int Number of batches that had items canceled.
	 */
	public static function cancel_open_batches( $reason ) {
		$n = 0;
		foreach ( LMSGB_DB_Batches::open_batches() as $batch ) {
			$canceled = LMSGB_DB_Batches::cancel_open_items( $batch->batch_id, $reason );
			LMSGB_DB_Batches::set_status( $batch->batch_id, 'canceled' );
			self::maybe_finalize( $batch->batch_id );
			if ( $canceled ) {
				++$n;
				if ( class_exists( 'LMSGB_DB_Activity_Log' ) ) {
					LMSGB_DB_Activity_Log::log(
						'cancel',
						$batch->post_type,
						0,
						/* translators: %d: number of items */
						sprintf( __( '%d queued item(s) canceled', 'lms-gearbox' ), $canceled ),
						sprintf( 'Batch %s canceled: %s', $batch->batch_id, $reason )
					);
				}
			}
		}
		return $n;
	}

	/**
	 * Get progress for a batch (used by polling AJAX).
	 *
	 * @since 2.0.0
	 * @since 4.2.0 Batch-scoped counts; adds succeeded, failed, status, errors.
	 *
	 * @param string $batch_id Batch ID.
	 * @return array Progress data.
	 */
	public static function get_batch_progress( $batch_id ) {
		$batch = LMSGB_DB_Batches::get( $batch_id );
		if ( ! $batch ) {
			return array(
				'total'     => 0,
				'pending'   => 0,
				'completed' => 0,
				'succeeded' => 0,
				'failed'    => 0,
				'done'      => true,
				'status'    => 'unknown',
				'errors'    => array(),
			);
		}

		// Reconcile at most every 30 seconds per batch.
		$throttle = 'lmsgb_reconcile_' . md5( $batch_id );
		if ( ! (int) $batch->completion_dispatched && false === get_transient( $throttle ) ) {
			set_transient( $throttle, 1, 30 );
			self::reconcile( $batch_id );
			$batch = LMSGB_DB_Batches::get( $batch_id );
		}

		$counts  = LMSGB_DB_Batches::counts( $batch_id );
		$pending = $counts['queued'] + $counts['running'];
		$failed  = $counts['failed'] + $counts['enqueue_failed'] + $counts['canceled'];

		$errors = array();
		if ( $failed ) {
			foreach ( array_slice( LMSGB_DB_Batches::get_items( $batch_id, array( 'failed', 'enqueue_failed', 'canceled' ) ), 0, 20 ) as $item ) {
				$errors[] = array(
					'post_id' => (int) $item->post_id,
					'title'   => function_exists( 'lmsgb_plain_title' ) ? lmsgb_plain_title( (int) $item->post_id ) : get_the_title( (int) $item->post_id ), // rev32 (F-09)
					'error'   => (string) $item->error,
					'status'  => (string) $item->status, // rev20: failed | enqueue_failed | canceled.
				);
			}
		}

		// rev37 (A4): items updated with a note (History record incomplete) are
		// listed after the items not updated, with status "success".
		$noted = LMSGB_DB_Batches::noted_items( $batch_id, max( 0, 20 - count( $errors ) ) );
		foreach ( $noted['items'] as $item ) {
			$errors[] = array(
				'post_id' => (int) $item->post_id,
				'title'   => function_exists( 'lmsgb_plain_title' ) ? lmsgb_plain_title( (int) $item->post_id ) : get_the_title( (int) $item->post_id ),
				'error'   => (string) $item->error,
				'status'  => 'success',
			);
		}

		return array(
			'noted'     => (int) $noted['count'], // rev37 (A4): updated, History record incomplete (included in succeeded).
			'total'     => (int) $batch->total,
			'pending'   => $pending,
			'completed' => $counts['success'] + $failed,
			'succeeded' => $counts['success'],
			'failed'    => $failed,
			'done'      => ( 0 === $pending ),
			'status'    => $batch->status,
			'errors'    => $errors,
			// rev20: the same item counts, split by state (read from the item rows).
			'queued'      => (int) $counts['queued'],
			'running'     => (int) $counts['running'],
			'item_failed' => (int) $counts['failed'],
			'not_queued'  => (int) $counts['enqueue_failed'],
			'canceled'    => (int) $counts['canceled'],
		);
	}

	/**
	 * Daily housekeeping: reconcile abandoned batches, purge old state.
	 *
	 * @since 4.2.0
	 */
	public static function daily_maintenance() {
		foreach ( LMSGB_DB_Batches::open_batches( HOUR_IN_SECONDS ) as $batch ) {
			self::reconcile( $batch->batch_id );
		}
		LMSGB_DB_Batches::purge_finished( 7 );
	}
}
