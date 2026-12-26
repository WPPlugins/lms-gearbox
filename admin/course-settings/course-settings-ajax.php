<?php
/**
 * AJAX handler — bulk-apply course settings via background processor.
 *
 * @since 1.1.0
 * @since 2.0.0 Uses LMSGB_Background_Processor.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_lmsgb_apply_course_settings', 'lmsgb_handle_apply_course_settings' );

/**
 * Process the course bulk-settings request.
 *
 * @since 1.1.0
 */
function lmsgb_handle_apply_course_settings() {

	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );

	if ( ! lmsgb_user_can_access( 'lmsgb-bulk-editor' ) ) {
		wp_send_json_error( array(
			'message' => __( 'You do not have permission to perform this action.', 'lms-gearbox' ),
		), 403 );
	}

	$select_all = isset( $_POST['select_all'] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST['select_all'] ) );
	$course_ids = array();

	if ( $select_all ) {
		$all_courses = lmsgb_get_visible_courses(); // rev35d
		$course_ids  = wp_list_pluck( $all_courses, 'ID' );
	} else {
		if ( ! empty( $_POST['course_ids'] ) && is_array( $_POST['course_ids'] ) ) {
			$course_ids = array_map( 'absint', wp_unslash( $_POST['course_ids'] ) );
			$course_ids = array_filter( $course_ids );
		}
	}

	if ( empty( $course_ids ) ) {
		wp_send_json_error( array(
			'message' => __( 'No courses selected.', 'lms-gearbox' ),
		) );
	}

	$enabled_fields = isset( $_POST['enabled_fields'] ) && is_array( $_POST['enabled_fields'] )
		? array_map( 'sanitize_text_field', wp_unslash( $_POST['enabled_fields'] ) )
		: array();

	if ( empty( $enabled_fields ) ) {
		wp_send_json_error( array(
			'message' => __( 'No settings selected to apply.', 'lms-gearbox' ),
		) );
	}

	// Server-side allow-list: only fields in the settings map are writable.
	// A plugin's sections enter the map only through its own fields filter,
	// so nothing else can be written from this form.
	$all_valid_keys = array();
	foreach ( lmsgb_get_course_settings_fields() as $section ) {
		foreach ( (array) $section['fields'] as $key => $meta ) {
			$all_valid_keys[ $key ] = $meta;
		}
	}

	// Declared constraints (min/max, whole numbers, select choices): any invalid
	// value rejects the whole request before anything is written (4.2.3).
	$checked = lmsgb_validate_settings_input( $enabled_fields, $all_valid_keys );
	if ( ! empty( $checked['errors'] ) ) {
		wp_send_json_error( array(
			'message' => lmsgb_settings_errors_message( $checked['errors'] ),
			'invalid' => array_keys( $checked['errors'] ),
		) );
	}
	$settings_to_apply = $checked['settings'];

	if ( empty( $settings_to_apply ) ) {
		wp_send_json_error( array(
			'message' => __( 'No valid settings to apply.', 'lms-gearbox' ),
		) );
	}

	lmsgb_dispatch_bulk_apply( 'course', $course_ids, $settings_to_apply );
}
