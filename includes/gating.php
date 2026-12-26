<?php
/**
 * Add-on information: which optional add-ons are active (installed and
 * started) and what they add, for Core's information cards and Dashboard.
 *
 * Core contains no licence checks and no locked features: each add-on is a
 * separate plugin that registers its own pages, settings and features.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Map of add-on key => active (bool).
 *
 * "Active" means the add-on actually started (its own checks passed and it
 * registered its features) — not merely that its main file was loaded. Each
 * add-on defines its *_BOOTED constant at the end of a successful start
 * (plugins_loaded:20). Used for information only (Dashboard, info cards).
 *
 * @since 4.1.0
 * @since 4.2.0 Based on successful boot, not on the version constant.
 *
 * @return array{bulk:bool,audit:bool,history:bool}
 */
function lmsgb_active_addons() {
	return array(
		'bulk'    => defined( 'LMSGB_BULK_BOOTED' ),
		'audit'   => defined( 'LMSGB_SA_BOOTED' ),
		'history' => defined( 'LMSGB_HA_BOOTED' ),
	);
}

/**
 * Is an add-on's code present (main file loaded), booted or not?
 *
 * @since 4.2.0
 *
 * @param string $addon 'bulk' | 'audit' | 'history'.
 * @return bool
 */
function lmsgb_addon_installed( $addon ) {
	$map = array( 'bulk' => 'LMSGB_BULK_VERSION', 'audit' => 'LMSGB_SA_VERSION', 'history' => 'LMSGB_HA_VERSION' );
	return isset( $map[ $addon ] ) && defined( $map[ $addon ] );
}

/**
 * Is a given add-on active?
 *
 * @since 4.1.0
 *
 * @param string $addon 'bulk' | 'audit' | 'history'.
 * @return bool
 */
function lmsgb_addon_active( $addon ) {
	$a = lmsgb_active_addons();
	return ! empty( $a[ $addon ] );
}

/**
 * Human-readable product name for an add-on key.
 *
 * @since 4.1.0
 *
 * @param string $addon 'bulk' | 'audit' | 'history'.
 * @return string
 */
function lmsgb_addon_name( $addon ) {
	// rev37 (WPORG-8): one naming style everywhere ("LMS Gearbox – …", no "Pro").
	$names = array(
		'bulk'    => __( 'LMS Gearbox – Curriculum Controls', 'lms-gearbox' ),
		'audit'   => __( 'LMS Gearbox – Curriculum Inspector', 'lms-gearbox' ),
		'history' => __( 'LMS Gearbox – Activity & Recovery', 'lms-gearbox' ),
	);
	return isset( $names[ $addon ] ) ? $names[ $addon ] : __( 'LMS Gearbox add-on', 'lms-gearbox' );
}

/**
 * Upgrade / learn-more URL for an add-on (filterable).
 *
 * @since 4.1.0
 *
 * @param string $addon Optional add-on key for a deep link.
 * @return string
 */
function lmsgb_addon_url( $addon = '' ) {
	$base = 'https://lmsgearbox.com/pricing/';
	if ( $addon ) {
		$base = add_query_arg( 'addon', sanitize_key( $addon ), $base );
	}

	/**
	 * Filter the LMS Gearbox upgrade URL.
	 *
	 * @since 4.1.0
	 *
	 * @param string $base  The upgrade URL.
	 * @param string $addon The add-on key (may be empty).
	 */
	return apply_filters( 'lmsgb_upgrade_url', $base, $addon );
}

/**
 * Tools available right now (drives the permissions matrix). Derived from the
 * registered pages, so it only ever lists tools that actually exist.
 *
 * @since 4.1.0
 *
 * @return array slug => title.
 */
function lmsgb_available_tools() {
	$tools = array();

	$sets = array(
		apply_filters( 'lmsgb_register_subpages', array() ),
		apply_filters( 'lmsgb_register_hidden_pages', array() ),
	);

	foreach ( $sets as $set ) {
		foreach ( (array) $set as $p ) {
			if ( ! empty( $p['slug'] ) && 'lmsgb-settings' !== $p['slug'] ) {
				$tools[ $p['slug'] ] = isset( $p['title'] ) ? $p['title'] : $p['slug'];
			}
		}
	}

	return $tools;
}

/**
 * What each optional add-on adds, for the information card shown while it is
 * not active (plain information and a link).
 *
 * @since 1.0.1 (rev35c)
 *
 * @param string $addon 'bulk' | 'audit' | 'history'.
 * @return array{tools:string[],settings:string[]}
 */
function lmsgb_addon_features( $addon ) {
	$features = array(
		'bulk'    => array(
			'tools'    => array(
				__( 'Bulk-edit Lessons, Topics and Quizzes across many courses at once', 'lms-gearbox' ),
				__( 'Quiz settings kept in step with LearnDash\'s quiz engine, with a consistency check', 'lms-gearbox' ),
				__( 'Reusable setting templates', 'lms-gearbox' ),
			),
			'settings' => array( __( 'Email notifications when a bulk update finishes or fails', 'lms-gearbox' ) ),
		),
		'audit'   => array(
			'tools'    => array(
				__( 'Curriculum Inspector: flags empty, unpublished, misconfigured or duplicate content, with exports', 'lms-gearbox' ),
				__( 'Orphan Detector: find and clean up LearnDash content no course uses', 'lms-gearbox' ),
				__( 'Curriculum Search & Replace with preview and undo', 'lms-gearbox' ),
			),
			'settings' => array(
				__( 'Audit Rules (what the Inspector flags)', 'lms-gearbox' ),
				__( 'Scheduled weekly orphan scan and audit scan, with email summaries', 'lms-gearbox' ),
			),
		),
		'history' => array(
			'tools'    => array(
				__( 'Batch History: View Diff, Compare and one-click Restore of any bulk change', 'lms-gearbox' ),
				__( 'Activity Log extras: CSV export, and the IP address and browser of each change', 'lms-gearbox' ),
			),
			'settings' => array( __( 'History & Undo: record bulk changes so they can be undone', 'lms-gearbox' ) ),
		),
	);
	return isset( $features[ $addon ] ) ? $features[ $addon ] : array( 'tools' => array(), 'settings' => array() );
}

