<?php
/**
 * Plugin deactivation handler.
 *
 * @since 1.0.0
 * @since 2.0.0 Clears Action Scheduler actions.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_Deactivator {

	/**
	 * Run on plugin deactivation.
	 *
	 * @since 1.0.0
	 * @since 1.1.0 Network deactivation cleans every site (rev37, B8).
	 *
	 * @param bool $network_wide Whether the plugin is being deactivated for the whole network.
	 */
	public static function deactivate( $network_wide = false ) {
		// rev37 (B8): a network deactivation used to clear only the current site's
		// scheduled tasks; the other sites kept their cron event and queued jobs.
		if ( is_multisite() && $network_wide ) {
			// rev37 (F5): a very large network may need more than the default 30 seconds.
			if ( function_exists( 'lmsgb_uninstall_raise_time_limit' ) ) {
				lmsgb_uninstall_raise_time_limit();
			}
			// rev37 (F5): Action Scheduler tables of the whole network, one query.
			$as_tables = function_exists( 'lmsgb_network_as_tables' ) ? lmsgb_network_as_tables() : null;
			$offset    = 0;
			do {
				$site_ids = get_sites(
					array(
						'fields' => 'ids',
						'number' => 100,
						'offset' => $offset,
					)
				);
				foreach ( $site_ids as $site_id ) {
					switch_to_blog( $site_id );
					// Only sites where Core has run have its tables and tasks.
					if ( false !== get_option( 'lmsgb_db_version', false ) ) {
						self::deactivate_site( $as_tables );
					}
					restore_current_blog();
				}
				$offset += 100;
				$got     = count( $site_ids );
			} while ( 100 === $got );
		} else {
			self::deactivate_site();
		}

		// Make sure deleting the plugin can run the opt-in cleanup. Freemius
		// registers its own uninstall hook here (which calls after_uninstall)
		// only for admin-initiated deactivations; otherwise register ours.
		$uninstallable = (array) get_option( 'uninstall_plugins', array() );
		if ( defined( 'LMSGB_PLUGIN_BASENAME' ) && empty( $uninstallable[ LMSGB_PLUGIN_BASENAME ] ) && function_exists( 'lmsgb_uninstall_cleanup' ) ) {
			register_uninstall_hook( LMSGB_PLUGIN_FILE, 'lmsgb_uninstall_cleanup' );
		}
	}

	/**
	 * Deactivation work for the current site: cancel open batches, remove
	 * queued jobs and the daily cleanup event.
	 *
	 * @since 1.1.0
	 *
	 * @param string[]|null $as_tables Action Scheduler table names of the network, or null to check this site.
	 */
	private static function deactivate_site( $as_tables = null ) {
		delete_transient( 'lmsgb_notice' );

		// Record open batches as canceled (with an activity-log entry) before
		// their queued actions are removed, so nothing silently disappears.
		if ( class_exists( 'LMSGB_Background_Processor' ) && class_exists( 'LMSGB_DB_Batches' ) ) {
			LMSGB_Background_Processor::cancel_open_batches( __( 'LMS Gearbox was deactivated before the item ran.', 'lms-gearbox' ) );
		}

		// Clear any pending Action Scheduler jobs.
		// rev37 (F5): only where this site has Action Scheduler's table (on a
		// network, a site that never loaded it has none: "Table … doesn't exist").
		if ( function_exists( 'as_unschedule_all_actions' ) && ( ! function_exists( 'lmsgb_site_has_as_table' ) || lmsgb_site_has_as_table( $as_tables ) ) ) {
			as_unschedule_all_actions( 'lmsgb_process_item' );
		}

		// Clear daily cleanup cron.
		wp_clear_scheduled_hook( 'lmsgb_daily_cleanup' );
	}
}
