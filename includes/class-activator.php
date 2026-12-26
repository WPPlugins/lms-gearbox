<?php
/**
 * Plugin activation handler.
 *
 * @since 1.0.0
 * @since 2.0.0 Added history table creation.
 * @since 3.0.0 Added activity_log table creation.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_Activator {

	/**
	 * Run on plugin activation.
	 *
	 * @since 1.0.0
	 * @since 3.0.0 Creates activity_log table.
	 */
	public static function activate() {
		if ( ! class_exists( 'SFWD_LMS' ) ) {
			deactivate_plugins( LMSGB_PLUGIN_BASENAME );
			wp_die(
				esc_html__( 'LMS Gearbox requires LearnDash LMS to be installed and active.', 'lms-gearbox' ),
				esc_html__( 'Plugin Activation Error', 'lms-gearbox' ),
				array( 'back_link' => true )
			);
		}

		self::create_tables();

		// Without the Freemius SDK nothing else registers an uninstall
		// callback, so register the opt-in cleanup directly. (With the SDK,
		// Freemius owns the uninstall hook and calls after_uninstall.)
		if ( ! function_exists( 'lmsgb_fs_ready' ) || ! lmsgb_fs_ready() ) {
			register_uninstall_hook( LMSGB_PLUGIN_FILE, 'lmsgb_uninstall_cleanup' );
		}

		update_option( 'lmsgb_version', LMSGB_VERSION );
		update_option( 'lmsgb_db_version', LMSGB_DB_VERSION );

		// Set sensible defaults if no settings exist yet.
		if ( false === get_option( 'lmsgb_settings' ) ) {
			update_option( 'lmsgb_settings', array(
				'confirm_before_apply' => 'on',
				'activity_log'         => 'on',
				'history_retention'    => 30,
			) );
		}

		// Schedule the daily cleanup (activity log retention, batch housekeeping).
		if ( ! wp_next_scheduled( 'lmsgb_daily_cleanup' ) ) {
			wp_schedule_event( time(), 'daily', 'lmsgb_daily_cleanup' );
		}
	}

	/**
	 * Create or upgrade every LMS Gearbox table (idempotent, dbDelta).
	 *
	 * @since 4.2.0
	 */
	public static function create_tables() {
		// 1.1.0: Core creates only the tables of its own features (bulk-update
		// batches and the activity log). Add-ons create their own tables.
		self::create_batch_tables();
		if ( ! class_exists( 'LMSGB_DB_Activity_Log' ) ) {
			require_once LMSGB_PLUGIN_DIR . 'database/class-db-activity-log.php';
		}
		LMSGB_DB_Activity_Log::create_table();
	}


	/**
	 * Durable, batch-scoped state for bulk operations.
	 *
	 * @since 4.2.0
	 */
	public static function create_batch_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$batches         = $wpdb->prefix . 'lmsgb_batches';
		$items           = $wpdb->prefix . 'lmsgb_batch_items';

		$sql_batches = "CREATE TABLE {$batches} (
			batch_id VARCHAR(64) NOT NULL,
			post_type VARCHAR(32) NOT NULL,
			mode VARCHAR(10) NOT NULL DEFAULT 'async',
			status VARCHAR(20) NOT NULL DEFAULT 'queued',
			total INT(10) UNSIGNED NOT NULL DEFAULT 0,
			settings LONGTEXT NOT NULL,
			user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			completion_dispatched TINYINT(1) NOT NULL DEFAULT 0,
			created_at DATETIME NOT NULL,
			updated_at DATETIME NOT NULL,
			finished_at DATETIME NULL,
			PRIMARY KEY  (batch_id),
			KEY status (status),
			KEY created_at (created_at)
		) {$charset_collate};";

		$sql_items = "CREATE TABLE {$items} (
			id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
			batch_id VARCHAR(64) NOT NULL,
			post_id BIGINT(20) UNSIGNED NOT NULL,
			status VARCHAR(20) NOT NULL DEFAULT 'queued',
			action_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
			attempts SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
			error TEXT NULL,
			updated_at DATETIME NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY batch_post (batch_id,post_id),
			KEY batch_status (batch_id,status)
		) {$charset_collate};";

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		dbDelta( $sql_batches );
		dbDelta( $sql_items );
	}

}
