<?php
/**
 * Plugin constants for LMS Gearbox Core.
 *
 * Path-dependent constants (LMSGB_PLUGIN_DIR, LMSGB_PLUGIN_URL,
 * LMSGB_PLUGIN_BASENAME) are defined in the main plugin file because
 * they depend on __FILE__.
 *
 * @since 4.0.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Public foundation version add-ons check against (LMSGB_*_MIN_CORE).
define( 'LMSGB_CORE_VERSION', '1.1.0' );

// Extension contract add-ons check for (1.1: add-ons own their settings
// cards, licence screens and change history; Core provides hooks only).
define( 'LMSGB_ADDON_API', '1.1' );

// Back-compat alias: existing shared code still references LMSGB_VERSION
// for asset cache-busting. Keep it equal to the Core version.
if ( ! defined( 'LMSGB_VERSION' ) ) {
	define( 'LMSGB_VERSION', LMSGB_CORE_VERSION );
}

// Database schema version of Core's own tables (activity log, batches).
define( 'LMSGB_DB_VERSION', '3.0.0' );
