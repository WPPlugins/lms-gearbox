<?php
/**
 * Data for the Core Dashboard page (admin/welcome-page.php).
 *
 * Read-only. Everything here comes from data this site already holds:
 *   - add-on installation: WordPress plugin metadata (get_plugins(),
 *     is_plugin_active()) plus each add-on's own boot constant;
 *   - recent changes: Core's batch-state tables (bounded query, read-only;
 *     no reconciliation is triggered from the Dashboard).
 *
 * Every reader returns an explicit "unavailable"/"unknown" state instead of
 * guessing: missing data never becomes zero, "Active" or a date.
 *
 * Administrators only (manage_options): lmsgb_dash_collect() returns null for
 * anyone else, before any data is read.
 *
 * @since 1.0.0 (Core public numbering; dashboard redesign, rev17 candidate)
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Optional add-ons as Core knows them (folder slug, runtime constants, pages).
 *
 * @return array<string,array>
 */
function lmsgb_dash_addons() {
	return array(
		'bulk'    => array(
			'name'      => lmsgb_addon_name( 'bulk' ), // rev37 (WPORG-8): one naming style everywhere.
			'desc'      => __( 'Lessons, Topics and Quizzes editors, extra Courses settings, templates and notifications.', 'lms-gearbox' ),
			'slug'      => 'lms-gearbox-bulk-settings',
			'ver_const' => 'LMSGB_BULK_VERSION',
			'min_const' => 'LMSGB_BULK_MIN_CORE',
			'pages'     => array( 'lmsgb-lesson-settings', 'lmsgb-topic-settings', 'lmsgb-quiz-settings' ),
			'open'      => __( 'Open editors', 'lms-gearbox' ),
		),
		'audit'   => array(
			'name'      => lmsgb_addon_name( 'audit' ),
			'desc'      => __( 'Full course-structure audit, Orphan Detector and Curriculum Search.', 'lms-gearbox' ),
			'slug'      => 'lms-gearbox-structure-audit',
			'ver_const' => 'LMSGB_SA_VERSION',
			'min_const' => 'LMSGB_SA_MIN_CORE',
			'pages'     => array( 'lmsgb-structure-audit' ),
			'open'      => __( 'Open', 'lms-gearbox' ),
		),
		'history' => array(
			'name'      => lmsgb_addon_name( 'history' ),
			'desc'      => __( 'Batch History with review and restore, plus CSV export and client details for the Activity Log.', 'lms-gearbox' ),
			'slug'      => 'lms-gearbox-history-activity',
			'ver_const' => 'LMSGB_HA_VERSION',
			'min_const' => 'LMSGB_HA_MIN_CORE',
			'pages'     => array( 'lmsgb-history' ),
			'open'      => __( 'Open History', 'lms-gearbox' ),
		),
	);
}

/**
 * Admin URL of the first page in $slugs that is registered and that the
 * current user may open, or ''.
 *
 * @param string[] $slugs Page slugs, in preference order.
 * @return string
 */
function lmsgb_dash_page_url( $slugs ) {
	$registered = function_exists( 'lmsgb_available_tools' ) ? lmsgb_available_tools() : array();
	foreach ( (array) $slugs as $slug ) {
		// The free Courses editor is Core's own page (always registered with Core).
		$exists = ( 'lmsgb-bulk-editor' === $slug ) || isset( $registered[ $slug ] );
		if ( $exists && lmsgb_user_can_access( $slug ) ) {
			return admin_url( 'admin.php?page=' . $slug );
		}
	}
	return '';
}

/**
 * Installation state of one add-on from WordPress plugin metadata.
 *
 * missing   — no copy installed (no plugin file in <slug>/ or <slug>-premium/);
 * inactive  — installed, not active (no runtime constant exists then);
 * blocked   — active, but did not start (its own dependency / version checks);
 * active    — booted (its *_BOOTED constant is defined).
 *
 *
 * @param string $key Add-on key (bulk|audit|history).
 * @param array  $def Entry of lmsgb_dash_addons().
 * @return array { state, version, reason }
 */
function lmsgb_dash_install_state( $key, $def ) {
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$all   = get_plugins();
	$files = array();
	foreach ( array( $def['slug'], $def['slug'] . '-premium' ) as $folder ) {
		$file = $folder . '/' . $def['slug'] . '.php';
		if ( isset( $all[ $file ] ) ) {
			$files[] = $file;
		}
	}
	if ( empty( $files ) ) {
		return array( 'state' => 'missing', 'version' => '', 'reason' => '' );
	}

	$active_file = '';
	foreach ( $files as $file ) {
		if ( is_plugin_active( $file ) ) {
			$active_file = $file;
			break;
		}
	}
	if ( '' === $active_file ) {
		$ver = isset( $all[ $files[0] ]['Version'] ) ? (string) $all[ $files[0] ]['Version'] : '';
		return array( 'state' => 'inactive', 'version' => $ver, 'reason' => '' );
	}

	$ver = defined( $def['ver_const'] ) ? (string) constant( $def['ver_const'] ) : ( isset( $all[ $active_file ]['Version'] ) ? (string) $all[ $active_file ]['Version'] : '' );
	if ( lmsgb_addon_active( $key ) ) {
		return array( 'state' => 'active', 'version' => $ver, 'reason' => '' );
	}

	// Active but not started: report the guard that applies, without guessing.
	if ( ! defined( $def['ver_const'] ) ) {
		$reason = __( 'Its files did not load. Reinstall it from your account.', 'lms-gearbox' );
	} elseif ( defined( $def['min_const'] ) && version_compare( LMSGB_CORE_VERSION, constant( $def['min_const'] ), '<' ) ) {
		/* translators: %s: required LMS Gearbox Core version */
		$reason = sprintf( __( 'Needs LMS Gearbox Core %s or newer.', 'lms-gearbox' ), constant( $def['min_const'] ) );
	} else {
		$reason = __( 'It did not start. See the notice it shows on this screen.', 'lms-gearbox' );
	}
	return array( 'state' => 'blocked', 'version' => $ver, 'reason' => $reason );
}

/**
 * Is the free parent (Core) connected to its Freemius account, so the SDK
 * registers Core's Account page? Read from the already-initialised instance.
 *
 * @return bool
 */
function lmsgb_dash_core_registered() {
	if ( ! function_exists( 'lmsgb_fs' ) ) {
		return false;
	}
	try {
		$fs = lmsgb_fs();
		return ( $fs instanceof Freemius ) && $fs->is_registered() && ! $fs->is_activation_mode();
	} catch ( \Throwable $e ) {
		return false;
	}
}

/**
 * Core's Freemius Account page URL (customer account: licences, billing,
 * downloads), only when the SDK registers that page; else ''.
 *
 * @return string
 */
function lmsgb_dash_account_url() {
	if ( ! lmsgb_dash_core_registered() ) {
		return '';
	}
	try {
		return (string) lmsgb_fs()->get_account_url();
	} catch ( \Throwable $e ) {
		return '';
	}
}

/**
 * Most recent bulk changes from Core's batch-state tables (bounded,
 * read-only — the throttled reconciliation that progress polling performs is
 * NOT triggered from the Dashboard).
 *
 * @param int $limit Rows (max 20, as LMSGB_DB_Batches::recent() caps it).
 * @return array { available: bool, rows: array[] }
 */
function lmsgb_dash_recent_changes( $limit = 6 ) {
	global $wpdb;
	$out = array( 'available' => false, 'rows' => array() );
	if ( ! class_exists( 'LMSGB_DB_Batches' ) ) {
		return $out;
	}
	foreach ( array( LMSGB_DB_Batches::batches_table(), LMSGB_DB_Batches::items_table() ) as $table ) {
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return $out;
		}
	}

	$labels = array(
		'course' => __( 'Courses', 'lms-gearbox' ),
		'lesson' => __( 'Lessons', 'lms-gearbox' ),
		'topic'  => __( 'Topics', 'lms-gearbox' ),
		'quiz'   => __( 'Quizzes', 'lms-gearbox' ),
	);

	$suppress = $wpdb->suppress_errors( true );
	$wpdb->last_error = '';
	$batches = LMSGB_DB_Batches::recent( array_keys( $labels ), 0, $limit );
	$failed  = '' !== $wpdb->last_error || ! is_array( $batches );
	$rows    = array();
	if ( ! $failed ) {
		foreach ( $batches as $b ) {
			$counts = LMSGB_DB_Batches::counts( $b->batch_id );
			if ( '' !== $wpdb->last_error ) {
				$failed = true;
				break;
			}
			$total    = (int) $b->total;
			$updated  = (int) $counts['success'];
			$notdone  = (int) $counts['failed'] + (int) $counts['enqueue_failed'] + (int) $counts['canceled'];
			$waiting  = (int) $counts['queued'] + (int) $counts['running'];
			$recorded = $updated + $notdone + $waiting;

			if ( 0 === $recorded ) {
				$state = 'norecord';
			} elseif ( $recorded !== $total ) {
				$state = 'incomplete';
			} elseif ( $waiting > 0 ) {
				$state = 'running';
			} elseif ( 0 === $notdone ) {
				$state = 'finished';
			} elseif ( $updated > 0 ) {
				$state = 'partial';
			} else {
				$state = 'failed';
			}

			$rows[] = array(
				'ref'      => substr( (string) $b->batch_id, 0, 12 ),
				'type'     => isset( $labels[ $b->post_type ] ) ? $labels[ $b->post_type ] : (string) $b->post_type,
				'mode'     => 'sync' === $b->mode ? 'sync' : 'async',
				'created'  => (string) $b->created_at,
				'total'    => $total,
				'updated'  => $updated,
				'failed'   => $notdone,
				'waiting'  => $waiting,
				'recorded' => $recorded,
				'state'    => $state,
			);
		}
	}
	$wpdb->suppress_errors( $suppress );
	if ( $failed ) {
		return $out;
	}
	$out['available'] = true;
	$out['rows']      = $rows;
	return $out;
}

/**
 * Everything the Dashboard shows, or null when the current user may not see
 * it (checked before any data is read).
 *
 * @return array|null
 */
function lmsgb_dash_collect() {
	if ( ! current_user_can( 'manage_options' ) || ! lmsgb_user_can_access( 'lms-gearbox' ) ) {
		return null;
	}
	$data = array(
		'addons' => array(),
		'counts' => array( 'active' => 0, 'blocked' => 0, 'inactive' => 0, 'missing' => 0 ),
	);
	foreach ( lmsgb_dash_addons() as $key => $def ) {
		$install = lmsgb_dash_install_state( $key, $def );
		++$data['counts'][ $install['state'] ];
		$data['addons'][ $key ] = array_merge(
			$def,
			array(
				'key'      => $key,
				'install'  => $install,
				'open_url' => 'active' === $install['state'] ? lmsgb_dash_page_url( $def['pages'] ) : '',
			)
		);
	}

	$data['account_url']   = lmsgb_dash_account_url();
	$data['background']    = LMSGB_Background_Processor::has_action_scheduler();
	$data['ld_version']    = defined( 'LEARNDASH_VERSION' ) ? (string) LEARNDASH_VERSION : '';
	$data['ld_active']     = defined( 'LEARNDASH_VERSION' ) || class_exists( 'SFWD_LMS' );
	$data['editor_url']    = lmsgb_dash_page_url( lmsgb_bulk_editor_slugs() );
	$data['recent']        = lmsgb_dash_recent_changes( 6 );
	/** This filter is documented in admin/class-admin.php */
	$data['history_url']   = (string) apply_filters( 'lmsgb_history_url', '' );
	$data['log_url']       = lmsgb_dash_page_url( array( 'lmsgb-activity-logs' ) );
	$data['settings']      = wp_parse_args( get_option( 'lmsgb_settings', array() ), array(
		'confirm_before_apply' => 'on',
		'activity_log'         => 'on',
		'history_retention'    => 30,
	) );
	$data['free_tools']    = array();
	if ( ! lmsgb_addon_active( 'audit' ) ) {
		foreach ( array( 'lmsgb-structure-audit', 'lmsgb-orphan-detector', 'lmsgb-curriculum-search' ) as $slug ) {
			$url = lmsgb_dash_page_url( array( $slug ) );
			if ( '' !== $url ) {
				$tools = lmsgb_available_tools();
				$data['free_tools'][] = array( 'title' => isset( $tools[ $slug ] ) ? $tools[ $slug ] : $slug, 'url' => $url );
			}
		}
	}
	return $data;
}

/**
 * Site-local date (and optionally time) for a UTC timestamp.
 *
 * @param int  $ts       Timestamp.
 * @param bool $with_time Include the time.
 * @return string
 */
function lmsgb_dash_date( $ts, $with_time = false ) {
	$format = get_option( 'date_format' ) . ( $with_time ? ' ' . get_option( 'time_format' ) : '' );
	return (string) wp_date( $format, (int) $ts );
}

