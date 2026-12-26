<?php
/**
 * Main plugin class — Core loader and bootstrapper.
 *
 * Loads only the shared foundation: helpers (6 getters), history + activity
 * DB classes, background processor, audit trail, notifications, and the admin
 * menu shell. Paid feature logic lives in the add-ons.
 *
 * @since 1.0.0
 * @since 4.0.0 Split into free Core; paid apply engine moved to Bulk add-on.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_Plugin {

	/**
	 * Boot the plugin.
	 *
	 * @since 1.0.0
	 */
	public function run() {
		// Translations: WordPress loads them for the 'lms-gearbox' text domain on its own (4.6+), so no load_plugin_textdomain() call.

		// Shared foundation files (Core only).
		require_once LMSGB_PLUGIN_DIR . 'includes/helpers.php';

		// Free Courses bulk editor engine (course apply + fields + registration).
		require_once LMSGB_PLUGIN_DIR . 'includes/course-engine.php';

		// Free view tools (Structure / Orphan / Curriculum teasers) — register
		// only when the Structure & Audit add-on is NOT active.
		require_once LMSGB_PLUGIN_DIR . 'includes/free-tools.php';
		require_once LMSGB_PLUGIN_DIR . 'includes/activity-log.php';
		require_once LMSGB_PLUGIN_DIR . 'includes/compat.php';
		require_once LMSGB_PLUGIN_DIR . 'database/class-db-activity-log.php';
		require_once LMSGB_PLUGIN_DIR . 'database/class-db-batches.php';
		require_once LMSGB_PLUGIN_DIR . 'includes/class-background-processor.php';
		require_once LMSGB_PLUGIN_DIR . 'includes/class-audit-trail.php';

		// DB schema upgrade check — runs on admin load when version changes.
		$this->maybe_upgrade_db();

		// Register the Action Scheduler callback (runs on both admin and cron).
		add_action( 'lmsgb_process_item', array( 'LMSGB_Background_Processor', 'process_item' ), 10, 1 );

		// Daily cleanup cron: activity log retention + batch-state housekeeping.
		add_action( 'lmsgb_daily_cleanup', array( $this, 'cleanup_old_history' ) );
		add_action( 'lmsgb_daily_cleanup_tasks', array( 'LMSGB_Background_Processor', 'daily_maintenance' ) );

		// Self-heal the daily cron if it was lost (e.g. cron option reset).
		add_action( 'init', array( $this, 'ensure_daily_cron' ) );


		// Add 'weekly' interval if not registered.
		add_filter( 'cron_schedules', array( $this, 'add_weekly_schedule' ) );

		// Initialize audit trail (hooks into lmsgb_bulk_update_completed).
		new LMSGB_Audit_Trail();

		// Email notifications moved to the Bulk Settings add-on (it is a
		// Bulk-gated feature; free Core must not ship its code — WP.org g5).

		if ( is_admin() ) {
			require_once LMSGB_PLUGIN_DIR . 'admin/class-admin.php';
			new LMSGB_Admin();
		}
	}

	/**
	 * Check if DB schema needs upgrading and run dbDelta if so.
	 *
	 * @since 3.0.9
	 */
	private function maybe_upgrade_db() {
		$stored = get_option( 'lmsgb_db_version', '0' );

		if ( version_compare( $stored, LMSGB_DB_VERSION, '<' ) ) {
			require_once LMSGB_PLUGIN_DIR . 'includes/class-activator.php';
			LMSGB_Activator::create_tables();
			update_option( 'lmsgb_db_version', LMSGB_DB_VERSION );
		}
	}

	/**
	 * Make sure the daily cleanup event exists (idempotent).
	 *
	 * @since 4.2.0
	 */
	public function ensure_daily_cron() {
		if ( ! wp_next_scheduled( 'lmsgb_daily_cleanup' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'lmsgb_daily_cleanup' );
		}
	}


	/**
	 * Daily cleanup: delete activity log entries older than the retention
	 * period set in Settings, then run the other daily tasks.
	 *
	 * Fired daily via wp_cron (lmsgb_daily_cleanup).
	 *
	 * @since 3.0.0
	 * @since 1.1.0 Core prunes only its own activity log; plugins prune their
	 *              own records on lmsgb_daily_cleanup_tasks.
	 */
	public function cleanup_old_history() {
		$settings  = get_option( 'lmsgb_settings', array() );
		$retention = isset( $settings['history_retention'] ) ? absint( $settings['history_retention'] ) : 30;

		if ( $retention < 1 ) {
			$retention = 30;
		}

		// Rows store site-local time (current_time( 'mysql' )), so compare
		// against a site-local cutoff rather than the DB server's NOW().
		$cutoff = wp_date( 'Y-m-d H:i:s', time() - $retention * DAY_IN_SECONDS );
		LMSGB_DB_Activity_Log::prune( $cutoff );

		// rev37 (E3): change-history rows (they hold IP addresses) are pruned by
		// the same retention even while Activity & Recovery is inactive or
		// deleted; the table stays until "delete data on uninstall".
		global $wpdb;
		$history = $wpdb->prefix . 'lmsgb_history';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $history ) ) ) === $history ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$history} WHERE created_at < %s", $cutoff ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is internal; uses the created_at index.
		}

		/**
		 * Fires during the daily LMS Gearbox cleanup (batch state, other
		 * plugins' records, … hook here).
		 *
		 * @since 4.2.0
		 *
		 * @param int $retention Retention in days (LMS Gearbox → Settings).
		 */
		do_action( 'lmsgb_daily_cleanup_tasks', $retention );
	}

	/**
	 * Add 'weekly' cron schedule if not already registered.
	 *
	 * @since 3.3.0
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_weekly_schedule( $schedules ) {
		if ( ! isset( $schedules['weekly'] ) ) {
			$schedules['weekly'] = array(
				'interval' => WEEK_IN_SECONDS,
				'display'  => __( 'Once Weekly', 'lms-gearbox' ),
			);
		}
		return $schedules;
	}

	/**
	 * Deprecated stub — the weekly orphan-scan worker moved to the Structure &
	 * Audit add-on (admin/orphan-detector/scheduled-orphan-scan.php), mirroring
	 * the scheduled-audit-scan pattern. Core keeps only the setting that
	 * schedules/clears the lmsgb_weekly_orphan_scan event.
	 *
	 * @since 3.3.0
	 * @deprecated 4.1.2 Moved to LMS Gearbox – Structure & Audit.
	 */
	public function run_scheduled_orphan_scan() {}
}
