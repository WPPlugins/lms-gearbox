<?php
/**
 * Shared AJAX: background-batch progress polling.
 *
 * Used by the free Courses editor and (when active) the Bulk add-on's
 * Lessons/Topics/Quizzes editors. Lives in Core because Core owns the
 * background processor and is always present. Loaded ONLY by Core so the
 * handler is never declared twice.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'lmsgb_handle_poll_progress' ) ) {
	add_action( 'wp_ajax_lmsgb_poll_progress', 'lmsgb_handle_poll_progress' );

	/**
	 * AJAX handler for polling batch progress.
	 *
	 * @since 4.1.0
	 */
	function lmsgb_handle_poll_progress() {
		check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );

		$batch_id = isset( $_POST['batch_id'] ) ? sanitize_text_field( wp_unslash( $_POST['batch_id'] ) ) : '';
		if ( empty( $batch_id ) ) {
			wp_send_json_error();
		}

		// The user who started the batch, or an administrator.
		$batch = class_exists( 'LMSGB_DB_Batches' ) ? LMSGB_DB_Batches::get( $batch_id ) : null;
		if ( ! current_user_can( 'manage_options' ) && ( ! $batch || (int) $batch->user_id !== get_current_user_id() ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
		}

		$progress = LMSGB_Background_Processor::get_batch_progress( $batch_id );
		wp_send_json_success( $progress );
	}
}

if ( ! function_exists( 'lmsgb_handle_recent_batches' ) ) {
	add_action( 'wp_ajax_lmsgb_recent_batches', 'lmsgb_handle_recent_batches' );

	/**
	 * Plain-language outcome of a batch progress record.
	 *
	 * rev20: states come from the item rows themselves — queued (nothing
	 * started), running (some processed or in progress), finished, partial
	 * (some updated, some not), canceled (stopped, e.g. Core deactivated) and
	 * failed — and the label names each kind of non-update separately.
	 *
	 * @since 4.2.5
	 * @since 1.0.1 (rev20) queued / canceled states and a breakdown of failures.
	 *
	 * @param array $p Result of LMSGB_Background_Processor::get_batch_progress().
	 * @return array { state: queued|running|finished|partial|canceled|failed|unknown, label: string, badge: string }
	 */
	function lmsgb_batch_outcome( $p ) {
		$total = (int) $p['total'];
		if ( 'unknown' === $p['status'] || $total < 1 ) {
			return array( 'state' => 'unknown', 'badge' => __( 'Status unavailable', 'lms-gearbox' ), 'label' => __( 'Status unavailable — this record is no longer stored.', 'lms-gearbox' ) );
		}
		$running = isset( $p['running'] ) ? (int) $p['running'] : 0;
		if ( empty( $p['done'] ) ) {
			if ( 0 === (int) $p['completed'] && 0 === $running ) {
				return array(
					'state' => 'queued',
					'badge' => __( 'Queued', 'lms-gearbox' ),
					/* translators: %d: number of items */
					'label' => sprintf( _n( 'Not finished: queued, not started yet (%d item waiting).', 'Not finished: queued, not started yet (%d items waiting).', (int) $p['pending'], 'lms-gearbox' ), (int) $p['pending'] ),
				);
			}
			return array(
				'state' => 'running',
				'badge' => __( 'Running', 'lms-gearbox' ),
				/* translators: 1: items processed 2: total items 3: items still waiting */
				'label' => sprintf( __( 'Not finished: %1$d of %2$d processed so far (%3$d waiting).', 'lms-gearbox' ), (int) $p['completed'], $total, (int) $p['pending'] ),
			);
		}
		// rev37 (A4): items updated whose History record is incomplete.
		$noted_note = ! empty( $p['noted'] )
			/* translators: %d: number of items */
			? ' ' . sprintf( _n( '%d updated item has an incomplete History record.', '%d updated items have an incomplete History record.', (int) $p['noted'], 'lms-gearbox' ), (int) $p['noted'] )
			: '';
		if ( (int) $p['failed'] < 1 ) {
			/* translators: %d: number of items */
			return array( 'state' => 'finished', 'badge' => __( 'Completed', 'lms-gearbox' ), 'label' => sprintf( _n( 'Finished: %d item updated.', 'Finished: all %d items updated.', $total, 'lms-gearbox' ), $total ) . $noted_note );
		}

		// What was not updated, by kind (only the kinds that occurred).
		$parts = array();
		if ( ! empty( $p['item_failed'] ) ) {
			/* translators: %d: number of items */
			$parts[] = sprintf( _n( '%d failed', '%d failed', (int) $p['item_failed'], 'lms-gearbox' ), (int) $p['item_failed'] );
		}
		if ( ! empty( $p['not_queued'] ) ) {
			/* translators: %d: number of items */
			$parts[] = sprintf( _n( '%d could not be queued', '%d could not be queued', (int) $p['not_queued'], 'lms-gearbox' ), (int) $p['not_queued'] );
		}
		if ( ! empty( $p['canceled'] ) ) {
			/* translators: %d: number of items */
			$parts[] = sprintf( _n( '%d canceled', '%d canceled', (int) $p['canceled'], 'lms-gearbox' ), (int) $p['canceled'] );
		}
		if ( empty( $parts ) ) {
			// Older progress records without the breakdown.
			/* translators: %d: number of items */
			$parts[] = sprintf( _n( '%d failed', '%d failed', (int) $p['failed'], 'lms-gearbox' ), (int) $p['failed'] );
		}
		$only_canceled = ! empty( $p['canceled'] ) && (int) $p['canceled'] === (int) $p['failed'];

		if ( $only_canceled ) {
			return array(
				'state' => 'canceled',
				'badge' => __( 'Canceled', 'lms-gearbox' ),
				/* translators: 1: items updated 2: total items 3: items canceled */
				'label' => sprintf( __( 'Canceled before it finished: %1$d of %2$d updated, %3$d not updated.', 'lms-gearbox' ), (int) $p['succeeded'], $total, (int) $p['canceled'] ) . $noted_note,
			);
		}
		if ( (int) $p['succeeded'] > 0 ) {
			return array(
				'state' => 'partial',
				'badge' => __( 'Completed with problems', 'lms-gearbox' ),
				/* translators: 1: items updated 2: total items 3: what was not updated, e.g. "1 failed, 1 canceled" */
				'label' => sprintf( __( 'Finished with problems: %1$d of %2$d updated; %3$s.', 'lms-gearbox' ), (int) $p['succeeded'], $total, implode( ', ', $parts ) ) . $noted_note,
			);
		}
		return array(
			'state' => 'failed',
			'badge' => __( 'Failed', 'lms-gearbox' ),
			// rev30: singular wording; rev32: one string per case, so every plural form keeps its placeholder (Plugin Check).
			'label' => 1 === (int) $total
				/* translators: %s: what was not updated, e.g. "1 failed" */
				? sprintf( __( 'Failed: the item was not updated (%s).', 'lms-gearbox' ), implode( ', ', $parts ) )
				/* translators: 1: total items 2: what was not updated, e.g. "2 failed" */
				: sprintf( _n( 'Failed: none of the %1$d item was updated (%2$s).', 'Failed: none of the %1$d items were updated (%2$s).', $total, 'lms-gearbox' ), $total, implode( ', ', $parts ) ),
		);
	}

	/**
	 * AJAX: the current user's most recent bulk-editor batches with their
	 * durable status, so an update can be checked after a reload, after
	 * navigating between editors, or after a lost response — with or without
	 * the History & Activity add-on. Read-only apart from the throttled
	 * reconciliation that progress polling already performs.
	 *
	 * Administrators see every user's batches; other users see their own,
	 * only for editors they may use.
	 *
	 * @since 4.2.5
	 */
	function lmsgb_handle_recent_batches() {
		check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );

		$labels = array(
			'course' => __( 'Courses', 'lms-gearbox' ),
			'lesson' => __( 'Lessons', 'lms-gearbox' ),
			'topic'  => __( 'Topics', 'lms-gearbox' ),
			'quiz'   => __( 'Quizzes', 'lms-gearbox' ),
		);
		$is_admin = current_user_can( 'manage_options' );
		$types    = array();
		foreach ( array_keys( $labels ) as $type ) {
			if ( $is_admin || lmsgb_user_can_access( lmsgb_bulk_page_for_type( $type ) ) ) {
				$types[] = $type;
			}
		}
		if ( empty( $types ) ) {
			wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
		}

		$rows   = array();
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		foreach ( LMSGB_DB_Batches::recent( $types, $is_admin ? 0 : get_current_user_id(), 5 ) as $batch ) {
			$p   = LMSGB_Background_Processor::get_batch_progress( $batch->batch_id );
			$out = lmsgb_batch_outcome( $p );
			$errors = array();
			foreach ( (array) $p['errors'] as $e ) {
				$pid      = (int) $e['post_id'];
				$errors[] = array(
					'title'  => ( $is_admin || current_user_can( 'edit_post', $pid ) ) ? (string) $e['title'] : '#' . $pid,
					'error'  => (string) $e['error'],
					'status' => isset( $e['status'] ) ? (string) $e['status'] : '',
				);
			}
			$rows[] = array(
				'batch_id'  => (string) $batch->batch_id,
				'type'      => (string) $batch->post_type,
				'type_label' => isset( $labels[ $batch->post_type ] ) ? $labels[ $batch->post_type ] : (string) $batch->post_type,
				'created'   => mysql2date( $format, $batch->created_at ),
				'total'     => (int) $p['total'],
				'completed' => (int) $p['completed'],
				'succeeded' => (int) $p['succeeded'],
				'failed'    => (int) $p['failed'],
				'pending'   => (int) $p['pending'],
				'done'      => (bool) $p['done'],
				'state'     => $out['state'],
				'badge'     => $out['badge'],
				'label'     => $out['label'],
				'queued'    => isset( $p['queued'] ) ? (int) $p['queued'] : 0,
				'running'   => isset( $p['running'] ) ? (int) $p['running'] : 0,
				'noted'     => isset( $p['noted'] ) ? (int) $p['noted'] : 0, // rev37 (A4).
				'errors'    => $errors,
				'mine'      => (int) $batch->user_id === get_current_user_id(),
			);
		}

		wp_send_json_success( array(
			'rows'        => $rows,
		) );
	}
}
