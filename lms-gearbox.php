<?php
/**
 * Plugin Name:       LMS Gearbox Core
 * Description:       Free LearnDash admin toolkit: bulk-edit course settings, an activity log, a course structure viewer, orphan counts and course-level curriculum search.
 * Version:           1.1.0
 * Author:            LMS Gearbox
 * Author URI:        https://lmsgearbox.com
 * License:           GPL-2.0+
 * License URI:       http://www.gnu.org/licenses/gpl-2.0.txt
 * Text Domain:       lms-gearbox
 * Domain Path:       /languages
 * Requires at least: 6.7
 * Requires PHP:      7.4
 *
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Path-dependent constants (depend on __FILE__).
define( 'LMSGB_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LMSGB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LMSGB_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
define( 'LMSGB_PLUGIN_FILE', __FILE__ );

// Version constants.
require_once LMSGB_PLUGIN_DIR . 'includes/constants.php';

// Freemius (free parent) — inits at load time; fires lmsgb_fs_loaded.
require_once LMSGB_PLUGIN_DIR . 'includes/freemius.php';

// Opt-in data removal on delete (wired to Freemius after_uninstall, or to a
// plain uninstall hook when the SDK is unavailable).
require_once LMSGB_PLUGIN_DIR . 'includes/uninstall-cleanup.php';
if ( function_exists( 'lmsgb_fs_ready' ) && lmsgb_fs_ready() ) {
	lmsgb_fs()->add_action( 'after_uninstall', 'lmsgb_uninstall_cleanup' );
}

// Gating layer (add-on detection + lock UI helpers) — needed early so every
// later file can call lmsgb_addon_active() and the add-on information helpers.
require_once LMSGB_PLUGIN_DIR . 'includes/gating.php';

// Activation & Deactivation.
require_once LMSGB_PLUGIN_DIR . 'includes/class-activator.php';
require_once LMSGB_PLUGIN_DIR . 'includes/class-deactivator.php';
register_activation_hook( __FILE__, array( 'LMSGB_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'LMSGB_Deactivator', 'deactivate' ) );

// Load the main plugin class.
require_once LMSGB_PLUGIN_DIR . 'includes/class-lms-gearbox.php';

/**
 * Boot LMS Gearbox Core once all plugins are loaded.
 *
 * LearnDash loads AFTER this plugin (alphabetical order), so the dependency
 * can only be checked at plugins_loaded. Without LearnDash, Core shows a
 * notice and boots nothing (no menus, AJAX or queue handlers), and the paid
 * add-ons — which wait for `lmsgb_core_loaded` — stay off too.
 *
 * Fires `lmsgb_core_loaded` so add-ons know the foundation is ready.
 *
 * @since 4.0.0
 * @since 4.2.0 Runs at plugins_loaded:5 behind a LearnDash check.
 */
function lmsgb_core_run() {
	if ( ! defined( 'LEARNDASH_VERSION' ) && ! class_exists( 'SFWD_LMS' ) ) {
		add_action( 'admin_notices', function () {
			if ( ! current_user_can( 'activate_plugins' ) ) {
				return;
			}
			echo '<div class="notice notice-error"><p><strong>'
				. esc_html__( 'LMS Gearbox Core', 'lms-gearbox' )
				. '</strong> '
				. esc_html__( 'needs LearnDash LMS to be installed and active. LMS Gearbox tools are turned off until LearnDash is active.', 'lms-gearbox' )
				. '</p></div>';
		} );
		return;
	}

	$plugin = new LMSGB_Plugin();
	$plugin->run();

	/**
	 * Fires once Core has fully booted (LearnDash present).
	 *
	 * Add-ons boot at plugins_loaded priority 20 and require this action.
	 *
	 * @since 4.0.0
	 */
	do_action( 'lmsgb_core_loaded' );
}
add_action( 'plugins_loaded', 'lmsgb_core_run', 5 );
