<?php
/**
 * Course apply engine + field definitions — FREE (Core).
 *
 * The Courses bulk editor is part of the free tier, so its engine lives in
 * Core (moved out of the Bulk add-on's bulk-engine.php). Two field sections —
 * Navigation (Course Progression) and Access — are tagged as Pro and lock
 * unless the Bulk Settings add-on is active.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'lmsgb_course_requirement' ) ) :

/**
 * LearnDash's enrollment requirement of a course (rev35, H-2): '' (none),
 * 'course_prerequisite_enabled' or 'course_points_enabled'.
 *
 * LearnDash 4.20+ stores ONE choice in requirements_for_enrollment and reads it
 * first (learndash_get_course_prerequisite_enabled() / _points_enabled());
 * when it is unset, LearnDash derives it from the older switches,
 * prerequisites first (its Course Access Settings load).
 *
 * @since 1.0.1 (rev35)
 *
 * @param array $meta The course's _sfwd-courses array.
 * @return string
 */
function lmsgb_course_requirement( $meta ) {
	$meta = is_array( $meta ) ? $meta : array();
	$req  = isset( $meta['sfwd-courses_requirements_for_enrollment'] ) && is_scalar( $meta['sfwd-courses_requirements_for_enrollment'] ) ? (string) $meta['sfwd-courses_requirements_for_enrollment'] : '';
	if ( in_array( $req, array( 'course_prerequisite_enabled', 'course_points_enabled' ), true ) ) {
		return $req;
	}
	if ( ! empty( $meta['sfwd-courses_course_prerequisite_enabled'] ) ) {
		return 'course_prerequisite_enabled';
	}
	if ( ! empty( $meta['sfwd-courses_course_points_enabled'] ) ) {
		return 'course_points_enabled';
	}
	return '';
}

/**
 * The enrollment requirement a request leaves on a course, or a WP_Error
 * when the request does not say clearly which one (rev35, H-2).
 *
 * LearnDash allows prerequisites OR points (never both). Turning one on while
 * the course uses the other must also turn that one off in the same request;
 * Gearbox never switches the other requirement off on its own.
 *
 * @since 1.0.1 (rev35)
 *
 * @param array $meta     Current _sfwd-courses array.
 * @param array $settings Request settings (editor semantics).
 * @return string|WP_Error|null New requirement, an error, or null when the request does not touch it.
 */
function lmsgb_course_requirement_after( $meta, $settings ) {
	$has_pre = array_key_exists( 'course_prerequisite_enabled', $settings );
	$has_pts = array_key_exists( 'course_points_enabled', $settings );
	if ( ! $has_pre && ! $has_pts ) {
		return null;
	}
	$pre = $has_pre ? 'on' === $settings['course_prerequisite_enabled'] : null;
	$pts = $has_pts ? 'on' === $settings['course_points_enabled'] : null;
	if ( true === $pre && true === $pts ) {
		return new WP_Error( 'lmsgb_requirement_both', __( 'LearnDash allows one enrollment requirement per course: Prerequisites or Points-based Access, not both. Turn on only one of them. Nothing was changed.', 'lms-gearbox' ) );
	}
	$cur = lmsgb_course_requirement( $meta );
	if ( true === $pre ) {
		if ( 'course_points_enabled' === $cur && false !== $pts ) {
			return new WP_Error( 'lmsgb_requirement_switch', 'points' );
		}
		return 'course_prerequisite_enabled';
	}
	if ( true === $pts ) {
		if ( 'course_prerequisite_enabled' === $cur && false !== $pre ) {
			return new WP_Error( 'lmsgb_requirement_switch', 'prerequisites' );
		}
		return 'course_points_enabled';
	}
	// Only "off" values: clear the requirement that was turned off.
	if ( ( false === $pre && 'course_prerequisite_enabled' === $cur ) || ( false === $pts && 'course_points_enabled' === $cur ) ) {
		return '';
	}
	return $cur;
}

/**
 * Courses a request cannot update because of LearnDash's one-requirement rule
 * (rev35, H-2). Same check in Preview, Apply and the background writer.
 *
 * @since 1.0.1 (rev35)
 *
 * @param string $post_type  Item type ('course' only).
 * @param int[]  $ids        Course IDs.
 * @param array  $settings   Request settings.
 * @param bool   $check_caps Skip items the user cannot edit.
 * @return string Error message or ''.
 */
function lmsgb_enrollment_requirement_conflicts( $post_type, $ids, $settings, $check_caps = true ) {
	if ( 'course' !== $post_type || ! is_array( $settings ) || ( ! array_key_exists( 'course_prerequisite_enabled', $settings ) && ! array_key_exists( 'course_points_enabled', $settings ) ) ) {
		return '';
	}
	$hit = array( 'points' => array(), 'prerequisites' => array() );
	foreach ( array_unique( array_map( 'absint', (array) $ids ) ) as $id ) {
		if ( ! $id || 'sfwd-courses' !== get_post_type( $id ) || ( $check_caps && ! current_user_can( 'edit_post', $id ) ) ) {
			continue;
		}
		$r = lmsgb_course_requirement_after( get_post_meta( $id, '_sfwd-courses', true ), $settings );
		if ( is_wp_error( $r ) ) {
			if ( 'lmsgb_requirement_both' === $r->get_error_code() ) {
				return $r->get_error_message();
			}
			$hit[ $r->get_error_message() ][] = $id;
		}
	}
	$msgs = array();
	foreach ( array( 'points' => __( 'Points-based Access', 'lms-gearbox' ), 'prerequisites' => __( 'Prerequisites', 'lms-gearbox' ) ) as $k => $label ) {
		if ( empty( $hit[ $k ] ) ) {
			continue;
		}
		$names = array();
		foreach ( array_slice( $hit[ $k ], 0, 5 ) as $id ) {
			$t       = function_exists( 'lmsgb_plain_title' ) ? lmsgb_plain_title( $id ) : get_the_title( $id );
			$names[] = sprintf( '%s (ID %d)', '' !== $t ? $t : '#' . $id, $id );
		}
		$more   = count( $hit[ $k ] ) > 5 ? ' ' . sprintf( /* translators: %d: number */ __( '(+%d more)', 'lms-gearbox' ), count( $hit[ $k ] ) - 5 ) : '';
		$msgs[] = sprintf(
			/* translators: 1: number of courses, 2: course list, 3: requirement name */
			_n( '%1$d course uses %3$s in LearnDash: %2$s.', '%1$d courses use %3$s in LearnDash: %2$s.', count( $hit[ $k ] ), 'lms-gearbox' ),
			count( $hit[ $k ] ),
			implode( ', ', $names ) . $more,
			$label
		);
	}
	if ( ! $msgs ) {
		return '';
	}
	return implode( ' ', $msgs ) . ' ' . __( 'LearnDash allows one enrollment requirement per course, so turning the other one on would switch this one off. To do that, include this one set to Off in the same change. Nothing was changed.', 'lms-gearbox' );
}

endif;

if ( ! function_exists( 'lmsgb_course_price_fields' ) ) :

/**
 * The Courses-editor price fields and the price type each belongs to.
 * LearnDash keeps ONE price (course_price) for all three (rev37, A1).
 *
 * @since 1.1.0 (rev37)
 *
 * @return array editor field key => price type.
 */
function lmsgb_course_price_fields() {
	return array(
		'course_price_type_paynow_price'    => 'paynow',
		'course_price_type_subscribe_price' => 'subscribe',
		'course_price_type_closed_price'    => 'closed',
	);
}

/**
 * A course's price type after a request: the request's value, else as stored
 * (rev37, A1).
 *
 * @since 1.1.0 (rev37)
 *
 * @param array $meta     The course's _sfwd-courses array.
 * @param array $settings Request settings.
 * @return string
 */
function lmsgb_course_price_type_after( $meta, $settings ) {
	if ( is_array( $settings ) && array_key_exists( 'course_price_type', $settings ) && is_scalar( $settings['course_price_type'] ) ) {
		return (string) $settings['course_price_type'];
	}
	$meta = is_array( $meta ) ? $meta : array();
	return isset( $meta['sfwd-courses_course_price_type'] ) && is_scalar( $meta['sfwd-courses_course_price_type'] ) ? (string) $meta['sfwd-courses_course_price_type'] : '';
}

/**
 * The LearnDash billing values a Billing Cycle choice writes (rev37, A2).
 *
 * As LearnDash's own Course settings save: the period letter (empty for
 * "Select…") and the interval count validated for that period — at least 1
 * and at most LearnDash's limit (90 days, 52 weeks, 24 months, 5 years);
 * 0 without a period. The current interval is kept when it is valid.
 *
 * @since 1.1.0 (rev37)
 *
 * @param string $cycle Editor value: days|weeks|months|years|''.
 * @param array  $meta  The course's _sfwd-courses array.
 * @return array LearnDash setting key => value (course_price_billing_t3, course_price_billing_p3).
 */
function lmsgb_course_billing_writes( $cycle, $meta ) {
	$letters = array(
		'days'   => 'D',
		'weeks'  => 'W',
		'months' => 'M',
		'years'  => 'Y',
	);
	// LearnDash 3.5+ limits (learndash_billing_cycle_field_frequency_max()).
	$max = array(
		'D' => 90,
		'W' => 52,
		'M' => 24,
		'Y' => 5,
	);
	$t3   = is_scalar( $cycle ) && isset( $letters[ (string) $cycle ] ) ? $letters[ (string) $cycle ] : '';
	$meta = is_array( $meta ) ? $meta : array();
	$p3   = isset( $meta['sfwd-courses_course_price_billing_p3'] ) && is_numeric( $meta['sfwd-courses_course_price_billing_p3'] ) ? absint( $meta['sfwd-courses_course_price_billing_p3'] ) : 0;
	if ( function_exists( 'learndash_billing_cycle_field_interval_validate' ) ) {
		$p3 = (int) learndash_billing_cycle_field_interval_validate( $p3, $t3 );
	} elseif ( '' === $t3 ) {
		$p3 = 0;
	} else {
		$p3 = min( max( 1, $p3 ), $max[ $t3 ] );
	}
	return array(
		'course_price_billing_t3' => $t3,
		'course_price_billing_p3' => $p3,
	);
}

endif;

if ( ! function_exists( 'lmsgb_apply_settings_to_course' ) ) :

/**
 * Apply settings to a single course.
 *
 * Every setting is written through LearnDash's canonical
 * learndash_update_setting() so LearnDash's mirrored side-meta stays in step
 * (course_price_type → _ld_price_type, course_points → course_points,
 * billing → course_price_billing_t3/p3, …). The serialized _sfwd-courses
 * array is then written authoritatively LAST (learndash_update_setting()
 * re-saves the whole array unslashed), and BOTH layers are verified.
 *
 * @since 1.1.0
 * @since 1.2.0 Fixed to use direct meta update pattern.
 * @since 4.2.1 Canonical mirroring of every setting + side-meta verification.
 *
 * @param int   $course_id Course post ID.
 * @param array $settings  Key => value pairs.
 * @return true|WP_Error True on success.
 */
function lmsgb_apply_settings_to_course( $course_id, $settings ) {
	$course_id = absint( $course_id );

	if ( 'sfwd-courses' !== get_post_type( $course_id ) ) {
		return new WP_Error( 'lmsgb_not_course', __( 'Item is not a LearnDash course.', 'lms-gearbox' ) );
	}

	// Settings plus the canonical keys LearnDash derives from them.
	$writes = (array) $settings;

	// rev35r: "Enable Custom Pagination" on is stored as LearnDash's version expects.
	if ( isset( $writes['course_lesson_per_page'] ) && 'on' === $writes['course_lesson_per_page'] && function_exists( 'lmsgb_ld_custom_pagination_on_value' ) ) {
		$writes['course_lesson_per_page'] = lmsgb_ld_custom_pagination_on_value();
	}

	// Price amount: LearnDash reads the generic course_price key, not only the
	// type-specific form keys. Only one price type is active at a time.
	// rev37 (A1): a price field reaches course_price only on a course whose price
	// type (after this request, else as stored) is that field's type; otherwise
	// clearing "Closed — Display Price" wiped a Buy Now course's price.
	$price_type = lmsgb_course_price_type_after( get_post_meta( $course_id, '_sfwd-courses', true ), (array) $settings );
	foreach ( lmsgb_course_price_fields() as $pk => $ptype ) {
		if ( ! array_key_exists( $pk, $settings ) ) {
			continue;
		}
		if ( $ptype !== $price_type ) {
			/* translators: %s: price setting label */
			$why = __( 'Left unchanged: %s applies only to courses with that price type, and this course now uses another one in LearnDash (changed after this batch was queued).', 'lms-gearbox' );
			return new WP_Error( 'lmsgb_price_type_mismatch', sprintf( $why, '“' . lmsgb_setting_label( 'course', $pk ) . '”' ) );
		}
		$writes['course_price'] = $settings[ $pk ];
	}

	// Subscribe billing: canonical keys are course_price_billing_t3 (period
	// letter) + course_price_billing_p3 (interval count) + course_no_of_cycles.
	// rev37 (A2): the same values the preview shows — "Select…" clears the
	// period as LearnDash's form does, and the interval is kept within
	// LearnDash's limit for the new period.
	if ( array_key_exists( 'course_price_type_subscribe_billing_cycle', $settings ) ) {
		$writes = array_merge( $writes, lmsgb_course_billing_writes( $settings['course_price_type_subscribe_billing_cycle'], get_post_meta( $course_id, '_sfwd-courses', true ) ) );
	}
	if ( array_key_exists( 'course_price_type_subscribe_billing_recurring_times', $settings ) ) {
		$writes['course_no_of_cycles'] = absint( $settings['course_price_type_subscribe_billing_recurring_times'] );
	}
	// rev24: LearnDash's Course settings form reads the Closed custom button
	// URL from custom_button_url (its form key is only an alias). Writing only
	// the alias left LearnDash's field empty.
	if ( array_key_exists( 'course_price_type_closed_custom_button_url', $settings ) ) {
		$writes['custom_button_url'] = trim( (string) $settings['course_price_type_closed_custom_button_url'] );
	}

	// rev35 (H-2): LearnDash's one enrollment requirement. Checked again here,
	// right before writing (a LearnDash edit may have landed since queueing),
	// and written with the older switches LearnDash keeps in step with it.
	$req = lmsgb_course_requirement_after( get_post_meta( $course_id, '_sfwd-courses', true ), (array) $settings );
	if ( is_wp_error( $req ) ) {
		if ( 'lmsgb_requirement_both' === $req->get_error_code() ) {
			return $req;
		}
		return new WP_Error( 'lmsgb_requirement_switch', sprintf(
			/* translators: %s: requirement name */
			__( 'Left unchanged: this course now uses %s in LearnDash (changed after this batch was queued), and LearnDash allows one enrollment requirement per course. Include it set to Off in the same change, then apply again.', 'lms-gearbox' ),
			'points' === $req->get_error_message() ? __( 'Points-based Access', 'lms-gearbox' ) : __( 'Prerequisites', 'lms-gearbox' )
		) );
	}
	if ( null !== $req ) {
		$writes['requirements_for_enrollment'] = $req;
		$writes['course_prerequisite_enabled'] = 'course_prerequisite_enabled' === $req ? 'on' : '';
		$writes['course_points_enabled']       = 'course_points_enabled' === $req ? 'on' : '';
	}

	do_action( 'lmsgb_before_apply_settings', $course_id, $settings, 'course' );

	// rev35p: the settings as stored before LearnDash's per-key writes, which
	// strip a level of backslashes from every other setting on each call.
	wp_cache_delete( $course_id, 'post_meta' );
	$pre_write = get_post_meta( $course_id, '_sfwd-courses', true );
	$ld_calls  = 0;

	// 1. Canonical per-key writes (LearnDash side-meta). Values here are
	//    unslashed; update_post_meta() inside LearnDash unslashes.
	if ( function_exists( 'learndash_update_setting' ) ) {
		$structural = array( 'course', 'lesson', 'quiz', 'quiz_pro', 'course_access_list', 'exam_challenge' );
		foreach ( $writes as $key => $value ) {
			if ( ! in_array( $key, $structural, true ) ) {
				learndash_update_setting( $course_id, $key, wp_slash( $value ) );
				++$ld_calls;
			}
		}
	}

	// 2. Authoritative serialized write LAST, from a fresh read.
	wp_cache_delete( $course_id, 'post_meta' );
	$meta_key = '_sfwd-courses';
	$existing = get_post_meta( $course_id, $meta_key, true );
	$existing = is_array( $existing ) ? $existing : array();
	if ( $ld_calls && function_exists( 'lmsgb_unslash_repair' ) ) {
		$written_keys = array();
		foreach ( array_keys( $writes ) as $key ) {
			$written_keys[] = 'sfwd-courses_' . $key;
		}
		$existing = lmsgb_unslash_repair( $pre_write, $existing, $written_keys, $ld_calls );
	}
	foreach ( $writes as $key => $value ) {
		$existing[ 'sfwd-courses_' . $key ] = $value;
	}
	update_post_meta( $course_id, $meta_key, wp_slash( $existing ) );

	// 3. Verify the serialized array AND the mirrored side-meta.
	$verified = lmsgb_verify_settings_saved( $course_id, 'sfwd-courses', $writes );
	if ( ! is_wp_error( $verified ) ) {
		$verified = lmsgb_verify_ld_mirrors( $course_id, $writes );
	}
	if ( is_wp_error( $verified ) ) {
		return $verified;
	}

	do_action( 'lmsgb_after_apply_settings', $course_id, $settings, 'course' );

	return true;
}

endif;

if ( ! function_exists( 'lmsgb_course_native_keys' ) ) :

/**
 * Courses-editor fields that are only ALIASES in LearnDash's Course settings
 * form: LearnDash stores and reads their value under another key.
 * (LearnDash 5.x LearnDash_Settings_Metabox_Course_Enrollment field map.)
 *
 * @since 1.0.1 (rev24)
 *
 * @return array editor field key => LearnDash setting key.
 */
function lmsgb_course_native_keys() {
	return array(
		'course_price_type_paynow_price'                      => 'course_price',
		'course_price_type_subscribe_price'                   => 'course_price',
		'course_price_type_closed_price'                      => 'course_price',
		'course_price_type_subscribe_billing_cycle'           => 'course_price_billing_t3',
		'course_price_type_subscribe_billing_recurring_times' => 'course_no_of_cycles',
		'course_price_type_closed_custom_button_url'          => 'custom_button_url',
	);
}

/**
 * The value of a Courses-editor field as LearnDash's own Course settings
 * form shows it, read from a serialized _sfwd-courses array.
 *
 * For an alias field the LearnDash key is read (the billing period letter
 * D/W/M/Y is shown as the editor's days/weeks/months/years); other fields
 * are read as stored. The price amount is one LearnDash value shared by Buy
 * Now, Recurring and Closed, so each of those fields shows it.
 *
 * @since 1.0.1 (rev24)
 *
 * @param string $field_key Editor field key.
 * @param array  $meta      Serialized course settings (sfwd-courses_ prefixed).
 * @return mixed
 */
function lmsgb_course_native_value( $field_key, $meta ) {
	$meta = is_array( $meta ) ? $meta : array();
	$map  = lmsgb_course_native_keys();
	$key  = 'sfwd-courses_' . ( isset( $map[ $field_key ] ) ? $map[ $field_key ] : $field_key );
	$val  = isset( $meta[ $key ] ) ? $meta[ $key ] : '';
	if ( in_array( $field_key, array( 'course_prerequisite_enabled', 'course_points_enabled' ), true ) ) {
		// rev35 (H-2): LearnDash 4.20+ reads ONE requirement from
		// requirements_for_enrollment (legacy switches only when it is unset).
		return lmsgb_course_requirement( $meta ) === $field_key ? 'on' : '';
	}
	if ( 'course_price_type_subscribe_billing_cycle' === $field_key ) {
		$names = array( 'D' => 'days', 'W' => 'weeks', 'M' => 'months', 'Y' => 'years' );
		$val   = is_scalar( $val ) && isset( $names[ strtoupper( (string) $val ) ] ) ? $names[ strtoupper( (string) $val ) ] : '';
	}
	return $val;
}

endif;

if ( ! function_exists( 'lmsgb_get_course_settings_fields' ) ) :

/**
 * Course settings field definitions.
 *
 * @since 1.1.0
 * @since 1.2.0 Fixed course progression key to course_disable_lesson_progression.
 *
 * @return array[]
 */
function lmsgb_get_course_settings_fields() {

	$fields = array(

		/* ── Enrollment Settings ───────────────────────────── */
		'enrollment' => array(
			'label'  => __( 'Enrollment Settings', 'lms-gearbox' ),
			'icon'   => 'dashicons-money-alt',
			'fields' => array(
				'course_price_type' => array(
					'label'   => __( 'Course Price Type', 'lms-gearbox' ),
					'type'    => 'select',
					'default' => 'open',
					'options' => array(
						'open'      => __( 'Open', 'lms-gearbox' ),
						'free'      => __( 'Free', 'lms-gearbox' ),
						'paynow'    => __( 'Buy Now', 'lms-gearbox' ),
						'subscribe' => __( 'Recurring', 'lms-gearbox' ),
						'closed'    => __( 'Closed', 'lms-gearbox' ),
					),
				),
				'course_price_type_paynow_price' => array(
					'label'   => __( 'Buy Now Price', 'lms-gearbox' ),
					'type'    => 'text',
					'default' => '',
					'depends' => 'course_price_type:paynow',
				),
				'course_price_type_paynow_enrollment_url' => array(
					'label'   => __( 'Buy Now Enrollment URL', 'lms-gearbox' ),
					'type'    => 'text',
					'default' => '',
					'format'  => 'url', // rev32 (F-07): a web address, cleaned like LearnDash's own form.
					'depends' => 'course_price_type:paynow',
				),
				'course_price_type_subscribe_price' => array(
					'label'   => __( 'Subscription Price', 'lms-gearbox' ),
					'type'    => 'text',
					'default' => '',
					'depends' => 'course_price_type:subscribe',
				),
				'course_price_type_subscribe_billing_cycle' => array(
					'label'   => __( 'Billing Cycle', 'lms-gearbox' ),
					'type'    => 'select',
					'default' => '',
					'options' => array(
						''       => __( 'Select…', 'lms-gearbox' ),
						'days'   => __( 'Day(s)', 'lms-gearbox' ),
						'weeks'  => __( 'Week(s)', 'lms-gearbox' ),
						'months' => __( 'Month(s)', 'lms-gearbox' ),
						'years'  => __( 'Year(s)', 'lms-gearbox' ),
					),
					'depends' => 'course_price_type:subscribe',
				),
				'course_price_type_subscribe_billing_recurring_times' => array(
					'label'   => __( 'Billing Recurring Times', 'lms-gearbox' ),
					'type'    => 'number',
					'default' => 0,
					'min'     => 0,
					'desc'    => __( '0 = unlimited.', 'lms-gearbox' ),
					'depends' => 'course_price_type:subscribe',
				),
				'course_price_type_subscribe_enrollment_url' => array(
					'label'   => __( 'Subscription Enrollment URL', 'lms-gearbox' ),
					'type'    => 'text',
					'default' => '',
					'format'  => 'url', // rev32 (F-07): a web address, cleaned like LearnDash's own form.
					'depends' => 'course_price_type:subscribe',
				),
				'course_trial_price' => array(
					'label'   => __( 'Trial Price', 'lms-gearbox' ),
					'type'    => 'number',
					'default' => 0,
					'min'     => 0,
					'step'    => 'any', // rev24: a price; LearnDash accepts decimals (e.g. 1.25).
					'depends' => 'course_price_type:subscribe',
				),
				'course_price_type_closed_price' => array(
					'label'   => __( 'Closed — Display Price', 'lms-gearbox' ),
					'type'    => 'text',
					'default' => '',
					'depends' => 'course_price_type:closed',
				),
				'course_price_type_closed_custom_button_url' => array(
					'label'   => __( 'Closed — Custom Button URL', 'lms-gearbox' ),
					'type'    => 'text',
					'default' => '',
					'format'  => 'url', // rev32 (F-07): a web address, cleaned like LearnDash's own form.
					'depends' => 'course_price_type:closed',
				),
			),
		),

		/* ── Display & Content ─────────────────────────────── */
		'display_content' => array(
			'label'  => __( 'Display & Content Options', 'lms-gearbox' ),
			'icon'   => 'dashicons-visibility',
			'fields' => array(
				'course_materials_enabled' => array(
					'label' => __( 'Enable Course Materials', 'lms-gearbox' ),
					'type'  => 'checkbox',
				),
				'course_materials' => array(
					'label'   => __( 'Course Materials', 'lms-gearbox' ),
					'type'    => 'textarea',
					'default' => '',
					'depends' => 'course_materials_enabled:on',
				),
				'course_disable_content_table' => array(
					'label'   => __( 'Content Table Visibility', 'lms-gearbox' ),
					'type'    => 'select',
					'default' => '',
					'options' => array(
						''   => __( 'Always visible', 'lms-gearbox' ),
						'on' => __( 'Enrollees only', 'lms-gearbox' ),
					),
				),
				'course_lesson_per_page' => array(
					'label' => __( 'Enable Custom Pagination', 'lms-gearbox' ),
					'type'  => 'checkbox',
				),
				'course_lesson_per_page_custom' => array(
					'label'   => __( 'Lessons Per Page', 'lms-gearbox' ),
					'type'    => 'number',
					'default' => 0,
					'min'     => 0,
					'depends' => 'course_lesson_per_page:on',
				),
				'course_topic_per_page_custom' => array(
					'label'   => __( 'Topics Per Page', 'lms-gearbox' ),
					'type'    => 'number',
					'default' => 0,
					'min'     => 0,
					'depends' => 'course_lesson_per_page:on',
				),
				'course_lesson_order_enabled' => array(
					'label' => __( 'Enable Custom Lesson Ordering', 'lms-gearbox' ),
					'type'  => 'checkbox',
				),
				'course_lesson_orderby' => array(
					'label'   => __( 'Lesson Order By', 'lms-gearbox' ),
					'type'    => 'select',
					'default' => '',
					'options' => array(
						''           => __( 'Default', 'lms-gearbox' ),
						'title'      => __( 'Title', 'lms-gearbox' ),
						'date'       => __( 'Date', 'lms-gearbox' ),
						'menu_order' => __( 'Menu Order', 'lms-gearbox' ),
					),
					'depends' => 'course_lesson_order_enabled:on',
				),
				'course_lesson_order' => array(
					'label'   => __( 'Lesson Order Direction', 'lms-gearbox' ),
					'type'    => 'select',
					'default' => '',
					'options' => array(
						''     => __( 'Default', 'lms-gearbox' ),
						'ASC'  => __( 'Ascending', 'lms-gearbox' ),
						'DESC' => __( 'Descending', 'lms-gearbox' ),
					),
					'depends' => 'course_lesson_order_enabled:on',
				),
			),
		),

		/* ── Completion Awards ─────────────────────────────── */
		'completion' => array(
			'label'  => __( 'Completion Awards', 'lms-gearbox' ),
			'icon'   => 'dashicons-awards',
			'fields' => array(
				'course_points' => array(
					'label'   => __( 'Points Awarded on Completion', 'lms-gearbox' ),
					'type'    => 'number',
					'default' => 0,
					'min'     => 0,
					'step'    => 'any', // LearnDash allows up to 2 decimals.
				),
			),
		),
	);

	// rev29: honour LearnDash. With its Course Builder on, LearnDash orders a
	// course's lessons by the Builder's steps and removes these three
	// settings from its Course settings screen
	// (LearnDash_Settings_Metabox_Course_Display_Content). The editor shows
	// them as unavailable and validation refuses them; nothing is reordered.
	if ( function_exists( 'learndash_is_course_builder_enabled' ) && learndash_is_course_builder_enabled() ) {
		foreach ( $fields as $section_key => $section ) {
			foreach ( array( 'course_lesson_order_enabled', 'course_lesson_orderby', 'course_lesson_order' ) as $k ) {
				if ( isset( $fields[ $section_key ]['fields'][ $k ] ) ) {
					$fields[ $section_key ]['fields'][ $k ]['unavailable'] = __( "LearnDash's Course Builder is on, so each course's lessons follow the order set in its Builder. LearnDash hides this setting on the course screen; to use it, turn the Course Builder off in LearnDash's settings.", 'lms-gearbox' );
				}
			}
		}
	}

	return apply_filters( 'lmsgb_course_settings_fields', $fields );
}

endif;

/*--------------------------------------------------------------
 * REGISTRATION — apply dispatch + the free "Bulk Settings" page
 *--------------------------------------------------------------*/

/**
 * Apply 'course' settings through Core's background processor filter.
 *
 * This lets Core's processor (and History restore) apply course settings
 * without the Bulk add-on present. Bulk keeps quiz/lesson/topic.
 *
 * @since 4.1.0
 *
 * @param mixed  $result    Null until handled.
 * @param string $post_type Item type.
 * @param int    $post_id   Post ID.
 * @param array  $settings  Settings to apply.
 * @return mixed Bool when handled, otherwise the unchanged $result.
 */
add_filter( 'lmsgb_apply_item_settings', function ( $result, $post_type, $post_id, $settings ) {
	if ( 'course' === $post_type && function_exists( 'lmsgb_apply_settings_to_course' ) ) {
		return lmsgb_apply_settings_to_course( $post_id, $settings );
	}
	return $result;
}, 10, 4 );

/**
 * Register the visible "Bulk Settings" submenu (Courses editor).
 *
 * Registered via the filter — NOT Core's default $pages — because the in-page
 * tab nav and the permissions matrix both read this filter. A default-array
 * registration would show the page but no Courses tab and no matrix row.
 *
 * @since 4.1.0
 *
 * @param array $pages Registered visible subpages.
 * @return array
 */
add_filter( 'lmsgb_register_subpages', function ( $pages ) {
	$pages['bulk-settings'] = array(
		'slug'  => 'lmsgb-bulk-editor',
		'title' => __( 'Bulk Settings', 'lms-gearbox' ),
	);
	return $pages;
} );

/*
 * Since 4.2.5 the tool strip shows ONE "Bulk Settings" entry and the editors
 * (Courses | Lessons | Topics | Quizzes) as a second tab row on the editor
 * pages; see admin/partials/tab-navigation.php. The Courses label is set there.
 */
