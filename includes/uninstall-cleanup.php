<?php
/**
 * Opt-in data removal for LMS Gearbox (runs when the plugin is DELETED).
 *
 * Only runs when Settings → "Delete data on uninstall" is on. Removes Core's
 * own data (activity log, bulk-update records, settings, scheduled tasks and
 * queued jobs) and whatever the add-ons left behind in this site (their
 * tables, lmsgb_* options and user data), so nothing stays after Core, the
 * last LMS Gearbox plugin, is deleted. rev37 (WPORG-11): the Settings text
 * says exactly this; an add-on may also remove its own data when it is
 * deleted (Activity & Recovery 1.1.0 drops its history table).
 *
 * Wiring (no uninstall.php — Freemius requires that, see SDK docs):
 *   - Freemius SDK active: lmsgb_fs()->add_action( 'after_uninstall', … ).
 *   - SDK unavailable: register_uninstall_hook() set on activation.
 *
 * Multisite: every site is cleaned by its own setting (rev37, B8). LearnDash
 * content itself is never touched.
 *
 * @since 4.2.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! function_exists( 'lmsgb_uninstall_cleanup' ) ) {

	/**
	 * Remove all LMS Gearbox data if the administrator opted in.
	 *
	 * @since 4.2.0
	 * @since 1.1.0 Multisite: every site by its own setting (rev37, B8).
	 */
	function lmsgb_uninstall_cleanup() {
		if ( ! is_multisite() ) {
			if ( lmsgb_uninstall_cleanup_site() ) {
				lmsgb_uninstall_cleanup_users();
				wp_cache_flush(); // Options were deleted with SQL.
			}
			return;
		}

		// rev37 (F5): one site's cleanup is cheap; a very large network may still
		// need more than the default 30 seconds. Raised only where PHP allows it.
		lmsgb_uninstall_raise_time_limit();

		// rev37 (B8): on multisite only the current site used to be cleaned.
		// Each site follows its own "Delete data on uninstall" setting.
		$keep_users = false;
		$cleaned    = false;
		$as_tables  = lmsgb_network_as_tables(); // rev37 (F5): one query for the whole network.
		$offset     = 0;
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
				if ( lmsgb_uninstall_cleanup_site( $as_tables ) ) {
					$cleaned = true;
				} elseif ( false !== get_option( 'lmsgb_db_version', false ) || false !== get_option( 'lmsgb_settings', false ) ) {
					// rev37 (F4): a site where Core ran (lmsgb_db_version) keeps its data
					// unless its cleanup setting is on, even if it never saved settings.
					$keep_users = true;
				}
				restore_current_blog();
			}
			$offset += 100;
			$got     = count( $site_ids );
		} while ( 100 === $got );

		// Users are shared by the whole network: their LMS Gearbox data goes
		// only when no site that used LMS Gearbox chose to keep its data.
		if ( ! $keep_users ) {
			lmsgb_uninstall_cleanup_users();
		}
		// rev37 (F5): options were deleted with SQL; one cache flush for the
		// whole network instead of one per cleaned site.
		if ( $cleaned ) {
			wp_cache_flush();
		}
	}
}

if ( ! function_exists( 'lmsgb_network_as_tables' ) ) {
	/**
	 * Names of the Action Scheduler actions tables in the database, one query
	 * for a whole network (rev37, F5: a SHOW TABLES per site cost about 7 ms
	 * each on a 300-site network).
	 *
	 * @since 1.1.0
	 *
	 * @return string[]
	 */
	function lmsgb_network_as_tables() {
		global $wpdb;
		return (array) $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', '%' . $wpdb->esc_like( 'actionscheduler_actions' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check, once per network operation.
	}
}

if ( ! function_exists( 'lmsgb_site_has_as_table' ) ) {
	/**
	 * Whether the current site has Action Scheduler's actions table (rev37,
	 * F5). On a network, a site that never loaded Action Scheduler has none,
	 * and as_unschedule_all_actions() there logs "Table … doesn't exist".
	 *
	 * @since 1.1.0
	 *
	 * @param string[]|null $as_tables From lmsgb_network_as_tables(), or null to ask the database.
	 * @return bool
	 */
	function lmsgb_site_has_as_table( $as_tables = null ) {
		global $wpdb;
		$table = $wpdb->prefix . 'actionscheduler_actions';
		if ( is_array( $as_tables ) ) {
			return in_array( $table, $as_tables, true );
		}
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table; // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- schema check.
	}
}

if ( ! function_exists( 'lmsgb_uninstall_raise_time_limit' ) ) {
	/**
	 * Allow a long network-wide cleanup to finish (rev37, F5): raise the PHP
	 * time limit to 5 minutes, only when set_time_limit() is available and the
	 * current limit is lower (0 means no limit).
	 *
	 * @since 1.1.0
	 */
	function lmsgb_uninstall_raise_time_limit() {
		$limit = (int) ini_get( 'max_execution_time' );
		if ( 0 === $limit || 300 <= $limit || ! function_exists( 'set_time_limit' ) ) {
			return;
		}
		$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
		if ( in_array( 'set_time_limit', $disabled, true ) ) {
			return;
		}
		set_time_limit( 300 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- long network-wide cleanup, guarded above.
	}
}

if ( ! function_exists( 'lmsgb_uninstall_cleanup_users' ) ) {
	/**
	 * Remove LMS Gearbox user data (user meta is shared by all sites of a network).
	 *
	 * @since 1.1.0
	 */
	function lmsgb_uninstall_cleanup_users() {
		delete_metadata( 'user', 0, 'lmsgb_saved_searches', '', true );
		delete_metadata( 'user', 0, 'lmsgb_license_notice_dismissed', '', true ); // Paid add-on licence notice dismissals.
	}
}

if ( ! function_exists( 'lmsgb_uninstall_cleanup_site' ) ) {
	/**
	 * Remove the current site's LMS Gearbox data if its administrator opted in.
	 *
	 * @since 1.1.0 Split out of lmsgb_uninstall_cleanup() (rev37, B8).
	 *
	 * @since 1.1.0 $as_tables (rev37, F5).
	 *
	 * @param string[]|null $as_tables Action Scheduler table names of the network
	 *                                 (lmsgb_network_as_tables()), or null to check this site.
	 * @return bool Whether the site's data was removed.
	 */
	function lmsgb_uninstall_cleanup_site( $as_tables = null ) {
		$settings = get_option( 'lmsgb_settings', array() );
		if ( ! is_array( $settings ) || empty( $settings['uninstall_cleanup'] ) || 'on' !== $settings['uninstall_cleanup'] ) {
			return false; // Default: keep everything.
		}

		global $wpdb;

		// 1. Background queue: cancel/delete our Action Scheduler actions.
		// rev37 (F5): only where this site has Action Scheduler's table (on a
		// network, a site that never loaded it has none: "Table … doesn't exist").
		$as_actions = $wpdb->prefix . 'actionscheduler_actions';
		if ( lmsgb_site_has_as_table( $as_tables ) ) {
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( 'lmsgb_process_item' );
			}
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$as_actions} WHERE hook = %s AND status IN ('pending','canceled','complete','failed')", 'lmsgb_process_item' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		// 2. Cron events.
		foreach ( array( 'lmsgb_daily_cleanup', 'lmsgb_weekly_orphan_scan', 'lmsgb_weekly_audit_scan' ) as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}

		// 3. Tables.
		foreach ( array( 'lmsgb_history', 'lmsgb_activity_log', 'lmsgb_batches', 'lmsgb_batch_items', 'lmsgb_replace_ops', 'lmsgb_replace_changes' ) as $t ) {
			$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$t}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange
		}

		// 4. Options and transients (lmsgb_settings, lmsgb_capabilities,
		//    lmsgb_audit_rules, lmsgb_templates, lmsgb_addons, versions,
		//    legacy lmsgb_last_replace_undo, locks, batch/reconcile transients).
		$like = $wpdb->esc_like( 'lmsgb_' ) . '%';
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $like, $wpdb->esc_like( '_transient_lmsgb_' ) . '%', $wpdb->esc_like( '_transient_timeout_lmsgb_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		// rev37 (F5): the object cache is flushed once by lmsgb_uninstall_cleanup().

		// 5. Per-user data: lmsgb_uninstall_cleanup_users(), called by lmsgb_uninstall_cleanup().
		return true;
	}
}

// ---------------------------------------------------------------------------
// Privacy tools (rev35d: loaded always — the records exist whether or not
// LearnDash or the add-ons are active).
// ---------------------------------------------------------------------------
if ( ! function_exists( 'lmsgb_privacy_export_records' ) ) {

/**
 * Privacy (rev35c): setting templates store the name and account of the person
 * who saved them. Export lists them; erase removes the person and keeps the
 * template's settings. Registered by Core because templates exist with or
 * without the Activity & Recovery add-on.
 */
add_filter( 'wp_privacy_personal_data_exporters', function ( $exporters ) {
	// rev35d: activity log, change history, bulk-update and Search & Replace records.
	$exporters['lms-gearbox-activity'] = array(
		'exporter_friendly_name' => __( 'LMS Gearbox activity records', 'lms-gearbox' ),
		'callback'               => 'lmsgb_privacy_export_records',
	);
	$exporters['lms-gearbox-templates'] = array(
		'exporter_friendly_name' => __( 'LMS Gearbox setting templates', 'lms-gearbox' ),
		'callback'               => 'lmsgb_privacy_export_templates',
	);
	return $exporters;
} );
add_filter( 'wp_privacy_personal_data_erasers', function ( $erasers ) {
	$erasers['lms-gearbox-activity'] = array(
		'eraser_friendly_name' => __( 'LMS Gearbox activity records', 'lms-gearbox' ),
		'callback'             => 'lmsgb_privacy_erase_records',
	);
	$erasers['lms-gearbox-templates'] = array(
		'eraser_friendly_name' => __( 'LMS Gearbox setting templates', 'lms-gearbox' ),
		'callback'             => 'lmsgb_privacy_erase_templates',
	);
	return $erasers;
} );

/**
 * Was this template saved by $user? Templates saved before 1.0.1 record only
 * the saver's name (rev35d).
 *
 * @param mixed   $tpl  Template.
 * @param WP_User $user User.
 * @return bool
 */
function lmsgb_privacy_template_is_users( $tpl, $user ) {
	if ( ! is_array( $tpl ) ) {
		return false;
	}
	if ( ! empty( $tpl['user_id'] ) ) {
		return (int) $tpl['user_id'] === (int) $user->ID;
	}
	$name = isset( $tpl['user'] ) ? (string) $tpl['user'] : '';
	return '' !== $name && in_array( $name, array( (string) $user->display_name, (string) $user->user_login ), true );
}

/**
 * Export the setting templates a person saved.
 *
 * @param string $email Email address.
 * @return array
 */
function lmsgb_privacy_export_templates( $email ) {
	$user = get_user_by( 'email', $email );
	$out  = array();
	if ( $user ) {
		foreach ( (array) get_option( 'lmsgb_templates', array() ) as $slug => $tpl ) {
			if ( lmsgb_privacy_template_is_users( $tpl, $user ) ) {
				$out[] = array(
					'group_id'    => 'lms-gearbox-templates',
					'group_label' => __( 'LMS Gearbox setting templates', 'lms-gearbox' ),
					'item_id'     => 'lmsgb-template-' . sanitize_key( (string) $slug ),
					'data'        => array(
						array( 'name' => __( 'Template', 'lms-gearbox' ), 'value' => isset( $tpl['name'] ) ? (string) $tpl['name'] : (string) $slug ),
						array( 'name' => __( 'Saved by', 'lms-gearbox' ), 'value' => isset( $tpl['user'] ) ? (string) $tpl['user'] : '' ),
					),
				);
			}
		}
	}
	if ( $user ) {
		// rev35d: the person's saved Curriculum Searches.
		foreach ( (array) get_user_meta( $user->ID, 'lmsgb_saved_searches', true ) as $i => $ss ) {
			if ( is_array( $ss ) ) {
				$out[] = array(
					'group_id'    => 'lms-gearbox-saved-searches',
					'group_label' => __( 'LMS Gearbox saved searches', 'lms-gearbox' ),
					'item_id'     => 'lmsgb-saved-search-' . (int) $i,
					'data'        => array(
						array( 'name' => __( 'Name', 'lms-gearbox' ), 'value' => isset( $ss['name'] ) ? (string) $ss['name'] : '' ),
						array( 'name' => __( 'Search', 'lms-gearbox' ), 'value' => isset( $ss['query'] ) ? (string) $ss['query'] : ( isset( $ss['term'] ) ? (string) $ss['term'] : '' ) ),
					),
				);
			}
		}
	}
	return array( 'data' => $out, 'done' => true );
}

/**
 * Remove a person from the setting templates they saved (the settings stay).
 *
 * @param string $email Email address.
 * @return array
 */
function lmsgb_privacy_erase_templates( $email ) {
	$user  = get_user_by( 'email', $email );
	$count = 0;
	$tpls  = get_option( 'lmsgb_templates', array() );
	if ( $user && is_array( $tpls ) ) {
		foreach ( $tpls as $slug => $tpl ) {
			if ( lmsgb_privacy_template_is_users( $tpl, $user ) ) {
				$tpls[ $slug ]['user_id'] = 0;
				$tpls[ $slug ]['user']    = '';
				++$count;
			}
		}
		if ( $count ) {
			update_option( 'lmsgb_templates', $tpls );
		}
	}
	if ( $user && get_user_meta( $user->ID, 'lmsgb_saved_searches', true ) ) {
		delete_user_meta( $user->ID, 'lmsgb_saved_searches' ); // rev35d: saved searches are the person's own.
		++$count;
	}
	return array( 'items_removed' => $count > 0, 'items_retained' => false, 'messages' => array(), 'done' => true );
}

/**
 * Export a person's LMS Gearbox records (rev35d: registered by Core, which owns
 * the tables, so they stay reachable whichever add-ons are active).
 *
 * @param string $email Email address.
 * @param int    $page  Page (1-based).
 * @return array
 */
function lmsgb_privacy_export_records( $email, $page = 1 ) {
	global $wpdb;
	$user = get_user_by( 'email', $email );
	$out  = array();
	if ( ! $user ) {
		return array( 'data' => $out, 'done' => true );
	}
	$per    = 200;
	$page   = max( 1, (int) $page );
	$offset = ( $page - 1 ) * $per;
	$logs   = $wpdb->prefix . 'lmsgb_activity_log';
	$hist   = $wpdb->prefix . 'lmsgb_history';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin tables, prepared values.
	$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, action_type, object_type, object_id, object_title, ip_address, user_agent, created_at FROM {$logs} WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", $user->ID, $per, $offset ) );
	foreach ( $rows as $r ) {
		$out[] = array(
			'group_id'    => 'lms-gearbox-activity',
			'group_label' => __( 'LMS Gearbox activity log', 'lms-gearbox' ),
			'item_id'     => 'lmsgb-activity-' . (int) $r->id,
			'data'        => array(
				array( 'name' => __( 'Date', 'lms-gearbox' ), 'value' => $r->created_at ),
				array( 'name' => __( 'Action', 'lms-gearbox' ), 'value' => $r->action_type . ' (' . $r->object_type . ' #' . (int) $r->object_id . ')' ),
				array( 'name' => __( 'Item', 'lms-gearbox' ), 'value' => $r->object_title ),
				array( 'name' => __( 'IP address', 'lms-gearbox' ), 'value' => $r->ip_address ),
				array( 'name' => __( 'Browser', 'lms-gearbox' ), 'value' => $r->user_agent ),
			),
		);
	}
	$hrows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, batch_id, post_type, post_id, ip_address, created_at FROM {$hist} WHERE user_id = %d ORDER BY id LIMIT %d OFFSET %d", $user->ID, $per, $offset ) );
	// phpcs:enable
	foreach ( $hrows as $r ) {
		$out[] = array(
			'group_id'    => 'lms-gearbox-history',
			'group_label' => __( 'LMS Gearbox change history', 'lms-gearbox' ),
			'item_id'     => 'lmsgb-history-' . (int) $r->id,
			'data'        => array(
				array( 'name' => __( 'Date', 'lms-gearbox' ), 'value' => $r->created_at ),
				array( 'name' => __( 'Change', 'lms-gearbox' ), 'value' => $r->batch_id . ' (' . $r->post_type . ' #' . (int) $r->post_id . ')' ),
				array( 'name' => __( 'IP address', 'lms-gearbox' ), 'value' => $r->ip_address ),
			),
		);
	}
	// rev35c: bulk-update batches (with the IP they were started from) and Search &
	// Replace operations.
	$btab  = $wpdb->prefix . 'lmsgb_batches';
	$otab  = $wpdb->prefix . 'lmsgb_replace_ops';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin tables, prepared values.
	$brows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT batch_id, post_type, ip_address, created_at FROM {$btab} WHERE user_id = %d ORDER BY created_at, batch_id LIMIT %d OFFSET %d", $user->ID, $per, $offset ) );
	$orows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT op_id, search_text, replace_text, items_changed, created_at FROM {$otab} WHERE user_id = %d ORDER BY created_at, op_id LIMIT %d OFFSET %d", $user->ID, $per, $offset ) );
	// phpcs:enable
	foreach ( $brows as $r ) {
		$out[] = array(
			'group_id'    => 'lms-gearbox-batches',
			'group_label' => __( 'LMS Gearbox bulk updates', 'lms-gearbox' ),
			'item_id'     => 'lmsgb-batch-' . sanitize_key( $r->batch_id ),
			'data'        => array(
				array( 'name' => __( 'Date', 'lms-gearbox' ), 'value' => $r->created_at ),
				array( 'name' => __( 'Bulk update', 'lms-gearbox' ), 'value' => $r->batch_id . ' (' . $r->post_type . ')' ),
				array( 'name' => __( 'IP address', 'lms-gearbox' ), 'value' => $r->ip_address ),
			),
		);
	}
	foreach ( $orows as $r ) {
		$out[] = array(
			'group_id'    => 'lms-gearbox-replace',
			'group_label' => __( 'LMS Gearbox Search & Replace', 'lms-gearbox' ),
			'item_id'     => 'lmsgb-replace-' . sanitize_key( (string) $r->op_id ),
			'data'        => array(
				array( 'name' => __( 'Date', 'lms-gearbox' ), 'value' => $r->created_at ),
				array( 'name' => __( 'Search & Replace', 'lms-gearbox' ), 'value' => '"' . $r->search_text . '" → "' . $r->replace_text . '" (' . (int) $r->items_changed . ')' ),
			),
		);
	}
	// rev35d: quiz-settings repair runs (Curriculum Controls) started by the person.
	if ( 1 === $page ) {
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'lmsgb_qfx_' ) . '%' ) ) as $on ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$run = get_option( $on );
			if ( is_array( $run ) && isset( $run['user_id'] ) && (int) $run['user_id'] === (int) $user->ID ) {
				$out[] = array(
					'group_id'    => 'lms-gearbox-quiz-repairs',
					'group_label' => __( 'LMS Gearbox quiz settings repairs', 'lms-gearbox' ),
					'item_id'     => 'lmsgb-qfx-' . sanitize_key( $on ),
					'data'        => array( array( 'name' => __( 'Date', 'lms-gearbox' ), 'value' => isset( $run['created'] ) ? (string) $run['created'] : '' ) ),
				);
			}
		}
	}
	// Setting templates: Core's own exporter/eraser (they exist without this add-on).
	return array( 'data' => $out, 'done' => count( $rows ) < $per && count( $hrows ) < $per && count( $brows ) < $per && count( $orows ) < $per );
}

/**
 * Erase a user's personal data from LMS Gearbox records (rev35b): the records
 * of WHAT changed are kept (they describe course content), but the user,
 * name, IP address and browser are removed from them.
 *
 * @param string $email Email address.
 * @param int    $page  Page (unused: one pass).
 * @return array
 */
function lmsgb_privacy_erase_records( $email, $page = 1 ) {
	global $wpdb;
	$user = get_user_by( 'email', $email );
	if ( ! $user ) {
		return array( 'items_removed' => false, 'items_retained' => false, 'messages' => array(), 'done' => true );
	}
	$logs = $wpdb->prefix . 'lmsgb_activity_log';
	$hist = $wpdb->prefix . 'lmsgb_history';
	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- plugin tables, prepared values.
	// rev35c: entries written before 1.0.1 named the person in their text
	// ("User NAME bulk updated …"); that name is removed too.
	foreach ( array_unique( array_filter( array( (string) $user->display_name, (string) $user->user_login ) ) ) as $nm ) {
		$wpdb->query( $wpdb->prepare( "UPDATE {$logs} SET details = REPLACE( details, %s, %s ) WHERE user_id = %d", 'User ' . $nm . ' bulk updated', 'Bulk updated', $user->ID ) );
	}
	$a = $wpdb->query( $wpdb->prepare( "UPDATE {$logs} SET user_id = 0, user_name = '', ip_address = '', user_agent = '' WHERE user_id = %d", $user->ID ) );
	$h = $wpdb->query( $wpdb->prepare( "UPDATE {$hist} SET user_id = 0, ip_address = '' WHERE user_id = %d", $user->ID ) );
	$b = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}lmsgb_batches SET user_id = 0, ip_address = '' WHERE user_id = %d", $user->ID ) );
	$o = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}lmsgb_replace_ops SET user_id = 0 WHERE user_id = %d", $user->ID ) );
	// rev35d: quiz-settings repair runs keep no person.
	$q = 0;
	foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 500", $wpdb->esc_like( 'lmsgb_qfx_' ) . '%' ) ) as $on ) {
		$run = get_option( $on );
		if ( is_array( $run ) && isset( $run['user_id'] ) && (int) $run['user_id'] === (int) $user->ID ) {
			$run['user_id'] = 0;
			update_option( $on, $run, false );
			++$q;
		}
	}
	// phpcs:enable
	return array(
		'items_removed'  => ( (int) $a + (int) $h + (int) $b + (int) $o + $q ) > 0,
		'items_retained' => false,
		'messages'       => array(),
		'done'           => true,
	);
}

}
