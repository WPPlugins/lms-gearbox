<?php
/**
 * AJAX handler for Preview/Dry-Run.
 *
 * Returns the items Apply would update and their current values for the
 * selected settings, so the user can see what will change before applying.
 * rev18: targets are resolved like Apply (lessons/topics/quizzes of the chosen
 * courses or the specific items picked), not the chosen courses.
 * rev19: counts cover the whole selection (or state what was not checked);
 * only the detail list is capped.
 *
 * @since 3.0.4
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'lmsgb_handle_preview_changes' ) ) {
add_action( 'wp_ajax_lmsgb_preview_changes', 'lmsgb_handle_preview_changes' );

/**
 * Preview what will change before applying bulk settings.
 *
 * @since 3.0.4
 */
function lmsgb_handle_preview_changes() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );



	$post_type = isset( $_POST['post_type'] ) ? sanitize_key( wp_unslash( $_POST['post_type'] ) ) : '';
	// rev37 (WPORG-9): $_POST['settings'] is no longer copied raw here; it is
	// read and sanitised in one step below, once the field definitions are known.
	$has_settings = isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) && ! empty( $_POST['settings'] );

	if ( ! lmsgb_user_can_access( lmsgb_bulk_page_for_type( $post_type ) ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	if ( ! $has_settings ) {
		wp_send_json_error( array( 'message' => __( 'No settings selected to apply.', 'lms-gearbox' ) ) );
	}

	$meta_map = array(
		'course' => array( 'key' => '_sfwd-courses', 'prefix' => 'sfwd-courses_' ),
		'lesson' => array( 'key' => '_sfwd-lessons', 'prefix' => 'sfwd-lessons_' ),
		'topic'  => array( 'key' => '_sfwd-topic',   'prefix' => 'sfwd-topic_' ),
		'quiz'   => array( 'key' => '_sfwd-quiz',    'prefix' => 'sfwd-quiz_' ),
	);

	if ( ! isset( $meta_map[ $post_type ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Invalid post type.', 'lms-gearbox' ) ) );
	}

	// rev35: a type whose editor is not active (Lessons / Topics / Quizzes need
	// Curriculum Controls) has no field definitions; nothing to preview.
	if ( ! lmsgb_settings_field_defs( $post_type ) ) {
		wp_send_json_error( array( 'message' => __( 'This editor is not available on this site.', 'lms-gearbox' ) ) );
	}

	$info = $meta_map[ $post_type ];

	// Get field labels for display.
	$field_labels = array();
	$field_func   = 'lmsgb_get_' . $post_type . '_settings_fields';
	if ( function_exists( $field_func ) ) {
		$sections = $field_func();
		foreach ( $sections as $section ) {
			if ( isset( $section['fields'] ) ) {
				foreach ( $section['fields'] as $fk => $fd ) {
					$field_labels[ $fk ] = isset( $fd['label'] ) ? $fd['label'] : $fk;
				}
			}
		}
	}

	// Same validation as apply: the preview never shows a value apply would refuse.
	// rev37 (WPORG-9): the posted values are read and sanitised in one
	// expression: lmsgb_validate_settings_values() is the per-field sanitiser
	// (only declared fields; type, range, allowed choices, HTML filtering).
	// The definitions are never empty here (checked above), so the former
	// fallback for a type without definitions is gone.
	$defs    = lmsgb_settings_field_defs( $post_type );
	$checked = lmsgb_validate_settings_values( wp_unslash( $_POST['settings'] ), $defs ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by lmsgb_validate_settings_values() in this expression; is_array() checked above.
	if ( ! empty( $checked['errors'] ) ) {
		wp_send_json_error( array(
			'message' => lmsgb_settings_errors_message( $checked['errors'] ),
			'invalid' => array_keys( $checked['errors'] ),
		) );
	}
	$new_values = array();
	foreach ( $checked['settings'] as $key => $value ) {
		$new_values[ $key ] = (string) $value;
	}

	// Resolve EXACTLY the items Apply would update (same request fields, same
	// rules as the Courses/Lessons/Topics/Quizzes apply handlers and
	// lmsgb_dispatch_bulk_apply()): lessons/topics/quizzes of the chosen
	// courses, or the specific items picked — never the course itself.
	$targets = lmsgb_preview_resolve_targets( $post_type );
	if ( is_wp_error( $targets ) ) {
		wp_send_json_error( array( 'message' => $targets->get_error_message() ) );
	}
	$post_ids = $targets['ids'];
	$denied   = $targets['denied'];
	if ( empty( $post_ids ) ) {
		wp_send_json_error( array(
			'message' => $denied
				? __( 'You are not allowed to edit any of the selected items.', 'lms-gearbox' )
				: __( 'No matching items were found.', 'lms-gearbox' ),
		) );
	}

	// rev26: Video / Assignment / Timer — same per-item rule as Apply.
	if ( $defs && function_exists( 'lmsgb_content_mode_conflicts' ) ) {
		$conflict = lmsgb_content_mode_conflicts( $post_type, $post_ids, $new_values, $defs );
		if ( '' !== $conflict ) {
			wp_send_json_error( array(
				'message' => $conflict,
				'invalid' => array( '__content_mode' ),
			) );
		}
	}

	// rev35 (H-2): same one-requirement rule as Apply.
	if ( function_exists( 'lmsgb_enrollment_requirement_conflicts' ) ) {
		$req_msg = lmsgb_enrollment_requirement_conflicts( $post_type, $post_ids, $new_values );
		if ( '' !== $req_msg ) {
			wp_send_json_error( array(
				'message' => $req_msg,
				'invalid' => array( 'course_prerequisite_enabled', 'course_points_enabled' ),
			) );
		}
	}

	// rev34 (R33-01): same release-schedule rule as Apply (lmsgb_dispatch_bulk_apply()).
	if ( function_exists( 'lmsgb_schedule_shadow_conflicts' ) ) {
		$shadow = lmsgb_schedule_shadow_conflicts( $post_type, $post_ids, $new_values );
		if ( '' !== $shadow ) {
			wp_send_json_error( array(
				'message' => $shadow,
				'invalid' => array( 'visible_after_specific_date' ),
			) );
		}
	}

	// rev32 (F-05): same pairing rule as Apply (lmsgb_dispatch_bulk_apply()):
	// a switch turned off also clears its companion, shown as its own row.
	if ( function_exists( 'lmsgb_ld_pair_expand' ) ) {
		$new_values = lmsgb_ld_pair_expand( $post_type, $new_values );
	}
	if ( $defs && function_exists( 'lmsgb_ld_pair_conflicts' ) ) {
		$pair = lmsgb_ld_pair_conflicts( $post_type, $post_ids, $new_values, $defs );
		if ( '' !== $pair ) {
			wp_send_json_error( array(
				'message' => $pair,
				'invalid' => array( '__pairs' ),
			) );
		}
	}

	// rev19: every count covers the whole selection, or says how much was not
	// checked. Up to $eval_limit targets are compared (meta primed in chunks);
	// only the detail table is capped. Before, only the first 100 targets were
	// compared, so a change after the 100th was missed and the summary could
	// claim the whole selection was already set.
	$eval_limit  = 2000;
	$detail_cap  = 100;
	$total       = count( $post_ids );
	$evaluated   = 0;
	$will_change = 0;
	$changes_n   = 0;
	$changed     = array(); // Detail rows of items that change (max $detail_cap).
	if ( 'quiz' === $post_type && ! function_exists( 'lmsgb_sync_quiz_pro_ready' ) && function_exists( 'lmsgb_require_shared_module' ) ) {
		lmsgb_require_shared_module( 'sync' );
	}
	$blocked     = array(); // rev35d: items Apply will leave unchanged, with why.
	$blocked_n   = 0;
	$unchanged   = array(); // Items already set (listed only while there is room).
	$to_check    = array_slice( $post_ids, 0, $eval_limit );
	foreach ( array_chunk( $to_check, 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
		foreach ( $chunk as $pid ) {
			// rev37 (A6): Apply leaves an item in the Trash unchanged (checked when
			// it is written), so the preview lists it as left unchanged too.
			if ( 'trash' === get_post_status( $pid ) ) {
				++$evaluated;
				if ( count( $blocked ) < $detail_cap ) {
					$blocked[] = array( 'id' => $pid, 'title' => get_post_field( 'post_title', $pid ), 'message' => __( 'it is in the Trash (restore it first)', 'lms-gearbox' ) );
				}
				++$blocked_n;
				continue;
			}
			// rev35d: a quiz Apply will leave unchanged (quiz engine record missing,
			// or never saved in LearnDash while engine settings are included) is
			// listed as such, not as "will change".
			if ( 'quiz' === $post_type ) {
				$why = '';
				if ( function_exists( 'lmsgb_sync_quiz_pro_ready' ) && is_wp_error( lmsgb_sync_quiz_pro_ready( $pid ) ) ) {
					$why = __( 'its LearnDash quiz engine record is missing (re-save the quiz in LearnDash)', 'lms-gearbox' );
				} elseif ( function_exists( 'lmsgb_sync_quiz_pro_id' ) && function_exists( 'lmsgb_sync_quiz_engine_written_keys' ) && ! lmsgb_sync_quiz_pro_id( $pid ) && array_intersect_key( $new_values, lmsgb_sync_quiz_engine_written_keys() ) ) {
					$why = __( 'it has no LearnDash quiz engine record yet (open it in LearnDash and click Update once)', 'lms-gearbox' );
				}
				// rev35n: Back button / feedback timing on a quiz in Multiple mode.
				$skip_keys = function_exists( 'lmsgb_quiz_single_only_keys_unused' ) ? array_flip( lmsgb_quiz_single_only_keys_unused( $pid, $new_values ) ) : array();
				if ( '' === $why && $skip_keys && ! array_diff_key( $new_values, $skip_keys ) ) {
					$why = __( 'Show Back Button and Feedback Timing apply only in Single display mode, and this quiz uses Multiple', 'lms-gearbox' );
				}
				if ( '' !== $why ) {
					++$evaluated;
					if ( count( $blocked ) < $detail_cap ) {
						$blocked[] = array( 'id' => $pid, 'title' => get_post_field( 'post_title', $pid ), 'message' => $why );
					}
					++$blocked_n;
					continue;
				}
			}
			$meta    = get_post_meta( $pid, $info['key'], true );
			$meta    = is_array( $meta ) ? $meta : array();
			$changes = array();
			// rev35 (M-1): quiz values as LearnDash shows them, engine-held ones included.
			$quiz_ui = ( 'quiz' === $post_type && function_exists( 'lmsgb_quiz_ui_values' ) ) ? lmsgb_quiz_ui_values( $pid, array_keys( $new_values ), $meta ) : null;
			foreach ( $new_values as $field_key => $new_val ) {
				if ( 'lesson_video_hide_complete_button' === $field_key ) {
					continue; // rev35d: written with "Show Mark Complete Button" (its row says it).
				}
				if ( ! empty( $skip_keys ) && isset( $skip_keys[ $field_key ] ) ) {
					continue; // rev35n: not used by LearnDash in Multiple mode (not written).
				}
				$ld_key  = $info['prefix'] . $field_key;
				// rev25: a timer duration is typed as HH:MM:SS but stored by
				// LearnDash in seconds. Compare what would be STORED; show
				// both sides as HH:MM:SS (text LearnDash cannot read is shown
				// as such, so re-applying the same time repairs it).
				if ( isset( $defs[ $field_key ]['format'] ) && 'hms' === $defs[ $field_key ]['format'] && function_exists( 'lmsgb_timer_to_seconds' ) ) {
					$stored = isset( $meta[ $ld_key ] ) && is_scalar( $meta[ $ld_key ] ) ? trim( (string) $meta[ $ld_key ] ) : '';
					$secs   = lmsgb_timer_to_seconds( $new_val );
					if ( '' === trim( (string) $new_val ) && ( '' === $stored || '0' === $stored ) ) {
						continue; // rev35c: empty and empty — nothing changes.
					}
					if ( null === $secs || $stored !== (string) $secs ) {
						$changes[] = array(
							'field'  => isset( $field_labels[ $field_key ] ) ? $field_labels[ $field_key ] : $field_key,
							'key'    => $field_key,
							'before' => lmsgb_timer_to_hms( isset( $meta[ $ld_key ] ) ? $meta[ $ld_key ] : '' ),
							'after'  => $new_val,
							'before_display' => lmsgb_timer_to_hms( isset( $meta[ $ld_key ] ) ? $meta[ $ld_key ] : '' ),
							'after_display'  => $new_val,
						);
					}
					continue;
				}
				// Quiz "Hide …" toggles are stored inverted by LearnDash; show UI semantics.
				if ( 'quiz' === $post_type ) {
					$old_val = is_array( $quiz_ui ) ? $quiz_ui[ $field_key ] : lmsgb_quiz_ld_to_ui( $field_key, $meta );
				} elseif ( 'course' === $post_type && function_exists( 'lmsgb_course_native_value' ) ) {
					// rev24: what LearnDash's Course settings form shows (alias
					// fields are stored by LearnDash under another key).
					$old_val = lmsgb_ld_canon_value( 'course', $field_key, lmsgb_course_native_value( $field_key, $meta ) ); // rev35b: booleans as On/Off.
				} else {
					// rev35b: LearnDash's own Save stores booleans, lists and plain text.
					$old_val = isset( $meta[ $ld_key ] ) ? lmsgb_ld_canon_value( $post_type, $field_key, $meta[ $ld_key ] ) : '';
					if ( 'lesson_video_show_complete_button' === $field_key ) {
						// rev35d: what LearnDash shows — derived from its hide key.
						$hide    = isset( $meta[ $info['prefix'] . 'lesson_video_hide_complete_button' ] ) ? lmsgb_ld_canon_value( $post_type, 'lesson_video_hide_complete_button', $meta[ $info['prefix'] . 'lesson_video_hide_complete_button' ] ) : '';
						$old_val = 'on' === $hide ? '' : 'on';
						// rev35k: with Video Progression off LearnDash's screen shows it
						// unticked (as History's View Diff does).
						$vid = isset( $meta[ $info['prefix'] . 'lesson_video_enabled' ] ) ? lmsgb_ld_canon_value( $post_type, 'lesson_video_enabled', $meta[ $info['prefix'] . 'lesson_video_enabled' ] ) : '';
						if ( 'on' !== $vid ) {
							$old_val = '';
						}
					}
				}
				$old_val = is_array( $old_val ) ? wp_json_encode( $old_val ) : (string) $old_val;
				$new_cmp = is_scalar( $new_val ) ? lmsgb_ld_canon_value( $post_type, $field_key, (string) $new_val ) : $new_val;
				$same    = $old_val === $new_val || ( is_scalar( $new_cmp ) && $old_val === (string) $new_cmp );
				if ( ! $same && 'visible_after_specific_date' === $field_key && function_exists( 'lmsgb_ld_date_moment' ) ) {
					// rev35 (M-3): the same release moment, stored as a timestamp by
					// LearnDash's own Save or as a date by Gearbox, is unchanged.
					$same = null !== lmsgb_ld_date_moment( $old_val ) && lmsgb_ld_date_moment( $old_val ) === lmsgb_ld_date_moment( $new_val );
				}
				if ( ! $same ) {
					// rev30: rich text (Materials) is compared as stored but SHOWN as
					// readable text ("&", not "&amp;"); rev35 (L-6): switches as On/Off,
					// choices as their option label, dates as dates. The modal escapes it.
					$fdef      = isset( $defs[ $field_key ] ) ? $defs[ $field_key ] : array();
					$changes[] = array(
						'field'  => isset( $field_labels[ $field_key ] ) ? $field_labels[ $field_key ] : $field_key,
						'key'    => $field_key,
						'before' => $old_val,
						'after'  => $new_val,
						'before_display' => function_exists( 'lmsgb_setting_display' ) ? lmsgb_setting_display( $field_key, $old_val, $fdef ) : $old_val,
						'after_display'  => function_exists( 'lmsgb_setting_display' ) ? lmsgb_setting_display( $field_key, $new_val, $fdef ) : $new_val,
					);
				}
			}
			// rev35b: a Topic's release choice (Immediately / Enrollment-based /
			// Specific date) follows its release values — show when it changes, as
			// Apply does (days first, then a date, else immediately).
			if ( 'topic' === $post_type && ( array_key_exists( 'visible_after', $new_values ) || array_key_exists( 'visible_after_specific_date', $new_values ) ) ) {
				$days  = array_key_exists( 'visible_after', $new_values ) ? absint( $new_values['visible_after'] ) : ( isset( $meta['sfwd-topic_visible_after'] ) ? absint( $meta['sfwd-topic_visible_after'] ) : 0 );
				$date  = array_key_exists( 'visible_after_specific_date', $new_values ) ? trim( (string) $new_values['visible_after_specific_date'] ) : ( isset( $meta['sfwd-topic_visible_after_specific_date'] ) && is_scalar( $meta['sfwd-topic_visible_after_specific_date'] ) ? trim( (string) $meta['sfwd-topic_visible_after_specific_date'] ) : '' );
				$sch   = $days > 0 ? 'visible_after' : ( '' !== $date && '0' !== $date ? 'visible_after_specific_date' : '' );
				$cur   = isset( $meta['sfwd-topic_lesson_schedule'] ) && is_scalar( $meta['sfwd-topic_lesson_schedule'] ) ? (string) $meta['sfwd-topic_lesson_schedule'] : '';
				$names = array(
					''                            => __( 'Immediately', 'lms-gearbox' ),
					'visible_after'               => __( 'Enrollment-based', 'lms-gearbox' ),
					'visible_after_specific_date' => __( 'Specific date', 'lms-gearbox' ),
				);
				if ( $sch !== $cur ) {
					$changes[] = array(
						'field'          => __( 'Release Schedule', 'lms-gearbox' ),
						'key'            => 'lesson_schedule',
						'before'         => $cur,
						'after'          => $sch,
						'before_display' => isset( $names[ $cur ] ) ? $names[ $cur ] : $cur,
						'after_display'  => $names[ $sch ],
					);
				}
			}
			// rev37 (A2): the billing interval Apply writes with a Billing Cycle
			// (kept within LearnDash's limit for the period, 0 without one).
			if ( 'course' === $post_type && array_key_exists( 'course_price_type_subscribe_billing_cycle', $new_values ) && function_exists( 'lmsgb_course_billing_writes' ) ) {
				$bw     = lmsgb_course_billing_writes( $new_values['course_price_type_subscribe_billing_cycle'], $meta );
				$old_p3 = isset( $meta['sfwd-courses_course_price_billing_p3'] ) && is_numeric( $meta['sfwd-courses_course_price_billing_p3'] ) ? absint( $meta['sfwd-courses_course_price_billing_p3'] ) : 0;
				if ( $old_p3 !== (int) $bw['course_price_billing_p3'] ) {
					$changes[] = array(
						'field'          => __( 'Billing Interval', 'lms-gearbox' ),
						'key'            => 'course_price_billing_p3',
						'before'         => (string) $old_p3,
						'after'          => (string) $bw['course_price_billing_p3'],
						'before_display' => (string) $old_p3,
						'after_display'  => (string) $bw['course_price_billing_p3'],
					);
				}
			}
			// rev35d: values Apply fills in when a mode is switched on (as
			// LearnDash's own save does) — shown as their own rows.
			if ( in_array( $post_type, array( 'lesson', 'topic' ), true ) ) {
				$fills = array();
				if ( isset( $new_values['lesson_video_enabled'] ) && 'on' === $new_values['lesson_video_enabled'] && ! array_key_exists( 'lesson_video_shown', $new_values ) && '' === trim( (string) ( isset( $meta[ $info['prefix'] . 'lesson_video_shown' ] ) && is_scalar( $meta[ $info['prefix'] . 'lesson_video_shown' ] ) ? $meta[ $info['prefix'] . 'lesson_video_shown' ] : '' ) ) ) {
					$fills['lesson_video_shown'] = 'topic' === $post_type ? 'AFTER' : 'BEFORE'; // rev35h: LearnDash's default per type
				}
				if ( isset( $new_values['lesson_assignment_upload'] ) && 'on' === $new_values['lesson_assignment_upload'] && ! array_key_exists( 'assignment_upload_limit_count', $new_values ) && in_array( trim( (string) ( isset( $meta[ $info['prefix'] . 'assignment_upload_limit_count' ] ) && is_scalar( $meta[ $info['prefix'] . 'assignment_upload_limit_count' ] ) ? $meta[ $info['prefix'] . 'assignment_upload_limit_count' ] : '' ) ), array( '', '0' ), true ) ) {
					$fills['assignment_upload_limit_count'] = '1';
				}
				if ( isset( $new_values['lesson_video_enabled'] ) && 'on' === $new_values['lesson_video_enabled'] && ! array_key_exists( 'lesson_video_show_complete_button', $new_values ) && ! array_key_exists( 'lesson_video_hide_complete_button', $new_values ) && ! ( isset( $meta[ $info['prefix'] . 'lesson_video_enabled' ] ) && in_array( $meta[ $info['prefix'] . 'lesson_video_enabled' ], array( 'on', true, 1, '1' ), true ) ) ) {
					$fills['lesson_video_show_complete_button'] = ''; // rev35h: as LearnDash's own save (shown as Off)
				}
				foreach ( $fills as $fk => $fv ) {
					$fdef      = isset( $defs[ $fk ] ) ? $defs[ $fk ] : array();
					$changes[] = array(
						'field'          => isset( $field_labels[ $fk ] ) ? $field_labels[ $fk ] : $fk,
						'key'            => $fk,
						'before'         => '',
						'after'          => $fv,
						'before_display' => '',
						'after_display'  => function_exists( 'lmsgb_setting_display' ) ? lmsgb_setting_display( $fk, $fv, $fdef ) : $fv,
					);
				}
			}
			++$evaluated;
			if ( $changes ) {
				++$will_change;
				$changes_n += count( $changes );
				if ( count( $changed ) < $detail_cap ) {
					$changed[] = array( 'id' => $pid, 'changes' => $changes );
				}
			} elseif ( count( $unchanged ) < $detail_cap ) {
				$unchanged[] = $pid;
			}
			if ( $total > $detail_cap ) {
				wp_cache_delete( $pid, 'post_meta' ); // Keep memory flat on large selections.
			}
		}
	}

	// Changed items first; already-set items fill the rest of the list (so a
	// selection of up to 100 still lists every target, as before).
	$preview = array();
	foreach ( $changed as $row ) {
		$preview[] = array(
			'id'        => $row['id'],
			'title'     => get_post_field( 'post_title', $row['id'] ),
			'changes'   => $row['changes'],
			'no_change' => false,
		);
	}
	foreach ( array_slice( $unchanged, 0, max( 0, $detail_cap - count( $preview ) ) ) as $pid ) {
		$preview[] = array(
			'id'        => $pid,
			'title'     => get_post_field( 'post_title', $pid ),
			'changes'   => array(),
			'no_change' => true,
		);
	}

	wp_send_json_success( array(
		'preview'       => $preview,
		'post_type'     => $post_type,
		'total_posts'   => $total,            // Items Apply will process.
		'evaluated'     => $evaluated,        // Items compared (all, unless over $eval_limit).
		'not_evaluated' => $total - $evaluated,
		'will_change'   => $will_change,      // Of the compared items.
		'unchanged'     => $evaluated - $will_change - $blocked_n,
		'blocked'       => $blocked,          // rev35d
		'blocked_count' => $blocked_n,
		'total_changes' => $changes_n,        // Field changes in the compared items.
		'shown_changed' => count( $changed ), // Changed items listed (max $detail_cap).
		'previewed'     => count( $preview ),
		'skipped'       => $denied,
	) );
}
}

if ( ! function_exists( 'lmsgb_preview_resolve_targets' ) ) {
/**
 * The items an Apply request with the same fields would update.
 *
 * Mirrors the apply handlers exactly:
 * - course: the ticked courses, or every course when "select all";
 * - lesson/topic/quiz, "specific" mode with picked items: those item IDs;
 * - lesson/topic/quiz otherwise: every lesson/topic/quiz of the ticked courses
 *   (all courses when "select all").
 * Then, as lmsgb_dispatch_bulk_apply(): IDs of another post type are dropped
 * and IDs the user cannot edit are counted as skipped.
 *
 * @since 1.0.0 (rev18: preview previously listed the courses for every editor)
 *
 * @param string $type course|lesson|topic|quiz.
 * @return array{ids:int[],denied:int}|WP_Error
 */
function lmsgb_preview_resolve_targets( $type ) {
	// phpcs:disable WordPress.Security.NonceVerification.Missing -- nonce checked by the caller.
	$select_all = isset( $_POST['select_all'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['select_all'] ) );
	$course_ids = array();
	if ( ! $select_all && ! empty( $_POST['course_ids'] ) && is_array( $_POST['course_ids'] ) ) {
		$course_ids = array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['course_ids'] ) ) ) );
	}
	$select_mode = isset( $_POST['select_mode'] ) ? sanitize_text_field( wp_unslash( $_POST['select_mode'] ) ) : 'all';
	$picked      = ( ! empty( $_POST['post_ids'] ) && is_array( $_POST['post_ids'] ) )
		? array_values( array_filter( array_map( 'absint', wp_unslash( $_POST['post_ids'] ) ) ) )
		: array();
	// phpcs:enable

	if ( ! $select_all && empty( $course_ids ) ) {
		if ( empty( $picked ) ) {
			return new WP_Error( 'lmsgb_no_courses', __( 'No courses selected.', 'lms-gearbox' ) );
		}
		// Older callers sent only post_ids (the items to preview). Still accepted, but
		// filtered by type below, so course IDs can never be previewed in the
		// Lessons/Topics/Quizzes editors again.
		$select_mode = 'specific';
	}

	$slugs = array(
		'course' => 'sfwd-courses',
		'lesson' => 'sfwd-lessons',
		'topic'  => 'sfwd-topic',
		'quiz'   => 'sfwd-quiz',
	);
	if ( ! isset( $slugs[ $type ] ) ) {
		return new WP_Error( 'lmsgb_bad_type', __( 'Invalid post type.', 'lms-gearbox' ) );
	}

	if ( 'course' === $type ) {
		$candidates = $select_all ? wp_list_pluck( lmsgb_get_visible_courses(), 'ID' ) : ( $course_ids ? $course_ids : $picked );
	} elseif ( 'specific' === $select_mode && ! empty( $picked ) ) {
		$candidates = $picked;
	} elseif ( 'lesson' === $type ) {
		$candidates = lmsgb_get_lesson_ids_for_courses( $course_ids );
	} elseif ( 'topic' === $type ) {
		$candidates = lmsgb_get_topic_ids_for_courses( $course_ids );
	} else {
		$candidates = lmsgb_get_quiz_ids_for_courses( $course_ids );
	}

	$ids    = array();
	$denied = 0;
	foreach ( array_unique( array_filter( array_map( 'absint', (array) $candidates ) ) ) as $id ) {
		if ( get_post_type( $id ) !== $slugs[ $type ] ) {
			continue;
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			++$denied;
			continue;
		}
		$ids[] = $id;
	}
	return array( 'ids' => array_values( $ids ), 'denied' => $denied );
}
}
