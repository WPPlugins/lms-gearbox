<?php
/**
 * AJAX handler — save plugin settings.
 *
 * Core saves its own settings; plugins that add cards save their own keys
 * through the lmsgb_settings_save / lmsgb_settings_saved filters. Keys no one
 * submits keep their stored values.
 *
 * @since 2.2.0
 * @since 1.1.0 Core stores only its own keys.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_lmsgb_save_settings', 'lmsgb_handle_save_settings' );

/**
 * Save plugin settings.
 *
 * @since 2.2.0
 */
function lmsgb_handle_save_settings() {

	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( array(
			'message' => __( 'You do not have permission to perform this action.', 'lms-gearbox' ),
		), 403 );
	}

	// Start from the stored settings so keys this form does not render
	// (other plugins' settings, future versions) are never wiped. Core saves
	// only its own keys here; other plugins save theirs through the filter.
	$stored   = get_option( 'lmsgb_settings', array() );
	$stored   = is_array( $stored ) ? $stored : array();
	$settings = $stored;

	$settings['uninstall_cleanup']    = ( isset( $_POST['uninstall_cleanup'] ) && 'on' === sanitize_text_field( wp_unslash( $_POST['uninstall_cleanup'] ) ) ) ? 'on' : '';
	$settings['confirm_before_apply'] = ( isset( $_POST['confirm_before_apply'] ) && 'on' === sanitize_text_field( wp_unslash( $_POST['confirm_before_apply'] ) ) ) ? 'on' : '';
	if ( isset( $_POST['activity_log'] ) ) {
		$settings['activity_log'] = ( 'on' === sanitize_text_field( wp_unslash( $_POST['activity_log'] ) ) ) ? 'on' : 'off';
	}
	if ( isset( $_POST['history_retention'] ) && is_scalar( $_POST['history_retention'] ) ) {
		$settings['history_retention'] = absint( wp_unslash( $_POST['history_retention'] ) );
	}
	$settings['history_retention'] = max( 1, min( 365, (int) ( isset( $settings['history_retention'] ) ? $settings['history_retention'] : 30 ) ) );

	/**
	 * Let a plugin that added a card through `lmsgb_settings_cards` validate
	 * and add its own keys (read from the submitted form) before the save.
	 * The request's nonce and the manage_options check have already passed.
	 *
	 * @since 1.1.0
	 *
	 * @param array $settings Settings about to be stored.
	 * @param array $stored   Settings stored before this save.
	 */
	$filtered = apply_filters( 'lmsgb_settings_save', $settings, $stored );
	if ( is_array( $filtered ) ) {
		// Core's own keys stay as Core validated them.
		foreach ( array( 'uninstall_cleanup', 'confirm_before_apply', 'activity_log', 'history_retention' ) as $own ) {
			if ( array_key_exists( $own, $settings ) ) {
				$filtered[ $own ] = $settings[ $own ];
			}
		}
		$settings = $filtered;
	}

	// R10: every write is verified by reading the stored row back; nothing
	// else (crons, the response) is based on a value that did not persist.
	$failed = array();
	if ( ! lmsgb_settings_write_verified( 'lmsgb_settings', $settings ) ) {
		$failed['lmsgb_settings'] = __( 'general settings', 'lms-gearbox' );
	}

	// Save capability/permissions map.
	// Only known tools and existing (non-administrator) roles are stored.
	$caps        = array();
	$known_tools = function_exists( 'lmsgb_available_tools' ) ? lmsgb_available_tools() : array();
	$known_roles = array_map( 'strval', array_keys( wp_roles()->get_names() ) ); // A numeric role slug is an integer array key.
	// rev37 (WPORG-9): sanitised where it is read, by a strict whitelist: for
	// each registered tool, only registered role slugs (never administrator)
	// that were posted for it are taken, compared exactly as posted after
	// wp_unslash() (rev37 B5: no sanitize_key(), which lowercased "LMS_Teacher"
	// and dropped the grant). Nothing else from $_POST['lmsgb_caps'] is used.
	foreach ( array_keys( $known_tools ) as $tab ) {
		if ( ! isset( $_POST['lmsgb_caps'][ $tab ] ) || ! is_array( $_POST['lmsgb_caps'][ $tab ] ) ) {
			continue;
		}
		$roles = array();
		foreach ( $known_roles as $role ) {
			if ( 'administrator' !== $role && in_array( $role, wp_unslash( $_POST['lmsgb_caps'][ $tab ] ), true ) ) {
				$roles[] = $role;
			}
		}
		if ( $roles ) {
			$caps[ $tab ] = $roles;
		}
	}
	// rev35: grants for tools that are not registered right now (their add-on is
	// inactive, so the form had no row for them) are kept, not dropped — the
	// same way settings of inactive plugins keep their stored values.
	$stored_caps = get_option( 'lmsgb_capabilities', array() );
	if ( is_array( $stored_caps ) ) {
		foreach ( $stored_caps as $tab => $roles ) {
			$tab = sanitize_key( $tab );
			if ( '' !== $tab && ! isset( $known_tools[ $tab ] ) && is_array( $roles ) && ! isset( $caps[ $tab ] ) ) {
				$roles = lmsgb_settings_filter_roles( $roles, $known_roles ); // rev37 (B5): kept grants keep capitalised role slugs too.
				if ( $roles ) {
					$caps[ $tab ] = $roles;
				}
			}
		}
	}
	if ( ! lmsgb_settings_write_verified( 'lmsgb_capabilities', $caps ) ) {
		$failed['lmsgb_capabilities'] = __( 'tool access permissions (role grants and revocations)', 'lms-gearbox' );
	}

	$persisted = lmsgb_settings_read_stored( 'lmsgb_settings' );

	/**
	 * After the save: a plugin stores its other options (each write verified
	 * with lmsgb_settings_write_verified()) or reschedules its events from the
	 * persisted settings, and reports what did not save.
	 *
	 * @since 1.1.0
	 *
	 * @param array $failed    option name => description of settings not saved.
	 * @param array $persisted lmsgb_settings as read back from the database.
	 */
	$more = apply_filters( 'lmsgb_settings_saved', array(), is_array( $persisted ) ? $persisted : array() );
	if ( is_array( $more ) ) {
		$failed = array_merge( $failed, $more );
	}

	if ( $failed ) {
		$message = sprintf(
			/* translators: %s: list of setting groups that were not saved */
			__( 'Not everything was saved. The database did not store: %s. Those settings are unchanged — in particular, tool access stays as it was until a save succeeds. Reload this page to review the settings actually in effect, then try again.', 'lms-gearbox' ),
			implode( '; ', $failed )
		);
		wp_send_json_error( array(
			'message' => esc_html( $message ),
			'failed'  => array_keys( $failed ),
		) );
	}

	wp_send_json_success( array(
		'message' => __( 'Settings saved.', 'lms-gearbox' ),
	) );
}

/**
 * Keep only existing, non-administrator role slugs, compared exactly as given.
 *
 * Role slugs may contain capital letters (e.g. "LMS_Teacher"), so they are not
 * passed through sanitize_key(); a strict match against the registered roles
 * is the validation.
 *
 * @since 1.1.0
 *
 * @param array    $roles       Submitted or stored role slugs.
 * @param string[] $known_roles Registered role slugs.
 * @return string[]
 */
function lmsgb_settings_filter_roles( $roles, $known_roles ) {
	$out         = array();
	$known_roles = array_map( 'strval', (array) $known_roles ); // A numeric role slug is an integer array key.
	foreach ( (array) $roles as $role ) {
		if ( ! is_string( $role ) || 'administrator' === $role || ! in_array( $role, $known_roles, true ) || in_array( $role, $out, true ) ) {
			continue;
		}
		$out[] = $role;
	}
	return $out;
}

/**
 * Read an option's stored value straight from the database (no object cache).
 *
 * @since 4.2.3
 *
 * @param string $name Option name.
 * @return mixed|null Unserialized value, or null when the row does not exist.
 */
function lmsgb_settings_read_stored( $name ) {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- read-back verification must bypass every cache.
	$row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s LIMIT 1", $name ) );
	return null === $row ? null : maybe_unserialize( $row );
}

/**
 * Write an option and verify it durably (R10).
 *
 * update_option() returns false both for "unchanged" and for a rejected
 * write, so the result is decided by reading the row back: the save is good
 * only when the stored value equals the requested value. An unchanged value
 * is therefore a valid no-op, and a rejected or partial write is reported.
 *
 * @since 4.2.3
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 * @return bool
 */
function lmsgb_settings_write_verified( $name, $value ) {
	update_option( $name, $value );
	wp_cache_delete( $name, 'options' );
	wp_cache_delete( 'alloptions', 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	$stored = lmsgb_settings_read_stored( $name );
	return null !== $stored && maybe_serialize( $stored ) === maybe_serialize( $value );
}
