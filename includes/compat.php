<?php
/**
 * Compatibility notice for add-ons older than this Core.
 *
 * From Core 1.1.0 each add-on adds its own settings, licence screen and
 * change history. An add-on released before 1.1.0 expects Core to do those
 * things, so it is named here with a request to update it.
 *
 * @since 1.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add-ons running here that were released before Core 1.1.0.
 *
 * @since 1.1.0
 *
 * @return string[] Add-on names.
 */
function lmsgb_outdated_addons() {
	$out = array();
	$map = array(
		'LMSGB_BULK_VERSION' => __( 'LMS Gearbox – Curriculum Controls', 'lms-gearbox' ),
		'LMSGB_SA_VERSION'   => __( 'LMS Gearbox – Curriculum Inspector', 'lms-gearbox' ),
		'LMSGB_HA_VERSION'   => __( 'LMS Gearbox – Activity & Recovery', 'lms-gearbox' ),
	);
	foreach ( $map as $const => $name ) {
		if ( defined( $const ) && version_compare( (string) constant( $const ), '1.1.0', '<' ) ) {
			$out[] = $name . ' ' . (string) constant( $const );
		}
	}
	return $out;
}

/**
 * Is an Activity & Recovery add-on older than 1.1.0 installed (rev37, E2)?
 *
 * Those versions use Core's change-history class, which Core 1.1.0 no longer
 * has (the add-on keeps it from 1.1.0), so their History and Restore cannot
 * run on this Core.
 *
 * @since 1.1.0 (rev37)
 *
 * @return bool
 */
function lmsgb_history_addon_paused() {
	return defined( 'LMSGB_HA_VERSION' ) && version_compare( (string) LMSGB_HA_VERSION, '1.1.0', '<' );
}

/**
 * Keep an Activity & Recovery add-on older than 1.1.0 from starting (rev37, E2).
 *
 * It starts from a callback in its main file at plugins_loaded priority 20,
 * whatever the licence module says; once started, its History screen and
 * its Restore / View Diff / Compare requests stopped with a fatal error on
 * this Core. That callback is removed here, before it runs, so the add-on
 * does nothing until it is updated. Its saved history table is not touched.
 *
 * @since 1.1.0 (rev37)
 */
function lmsgb_pause_outdated_history_addon() {
	global $wp_filter;
	if ( ! lmsgb_history_addon_paused() || ! defined( 'LMSGB_HA_DIR' ) || ! isset( $wp_filter['plugins_loaded'] ) || empty( $wp_filter['plugins_loaded']->callbacks[20] ) ) {
		return;
	}
	$main = realpath( LMSGB_HA_DIR . 'lms-gearbox-history-activity.php' );
	if ( ! $main ) {
		return;
	}
	foreach ( $wp_filter['plugins_loaded']->callbacks[20] as $cb ) {
		if ( ! ( $cb['function'] instanceof Closure ) ) {
			continue;
		}
		$ref = new ReflectionFunction( $cb['function'] );
		if ( realpath( (string) $ref->getFileName() ) === $main ) {
			remove_action( 'plugins_loaded', $cb['function'], 20 );
		}
	}
}
// rev37 (E2): after the add-ons' shared modules (5), before add-ons start (20).
add_action( 'plugins_loaded', 'lmsgb_pause_outdated_history_addon', 19 );

add_action( 'admin_notices', function () {
	if ( ! current_user_can( 'update_plugins' ) ) {
		return;
	}
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	$ours   = $screen && ( 'plugins' === $screen->id || false !== strpos( (string) $screen->id, 'lms-gearbox' ) );
	if ( ! $ours ) {
		return;
	}
	$old = lmsgb_outdated_addons();
	if ( ! $old ) {
		return;
	}
	echo '<div class="notice notice-warning"><p>'
		. esc_html(
			sprintf(
				/* translators: %s: add-on names and versions */
				__( 'Please update: %s. This version of LMS Gearbox needs add-on version 1.1.0 or newer for their settings, license screen and undo history to work fully.', 'lms-gearbox' ),
				implode( ', ', $old )
			)
		)
		// rev37 (E4): add-ons before 1.1.0 used Core 1.0.1's Licenses page, which now ships with the 1.1.0 add-ons (said only while no add-on adds it).
		. ( '' === menu_page_url( 'lmsgb-licenses', false ) ? ' ' . esc_html__( 'The Licenses page returns after the update.', 'lms-gearbox' ) : '' )
		// rev37 (E2): say plainly that History and Restore are off until then.
		. ( lmsgb_history_addon_paused()
			? ' <strong>' . esc_html__( 'History and Restore are paused until LMS Gearbox – Activity & Recovery is updated to 1.1.0 or newer. Its saved history is kept and will be available again after the update.', 'lms-gearbox' ) . '</strong>'
			: '' )
		// rev37 (E4): updates (and Freemius' "Activate License" link) are on the Plugins screen.
		. ' <a href="' . esc_url( network_admin_url( 'plugins.php' ) ) . '">' . esc_html__( 'Update the add-ons on the Plugins screen', 'lms-gearbox' ) . '</a>'
		. '</p></div>';
} );
