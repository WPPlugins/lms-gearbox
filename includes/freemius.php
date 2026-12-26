<?php
/**
 * Freemius integration — LMS Gearbox (free parent).
 *
 * Design points (do not "simplify" away):
 * 1. Inits at load time (required from the main file right after constants) —
 *    NOT on plugins_loaded, because WordPress runs activation hooks before it,
 *    which breaks licence handling on activation.
 * 2. Fail-open, never fatal: no-ops if the SDK folder is missing or the
 *    credentials are placeholders — a missing SDK can never white-screen a
 *    site, and dev builds are never locked out.
 * 3. Fires `lmsgb_fs_loaded` on successful init so the paid add-ons (which
 *    load ALPHABETICALLY BEFORE Core) can defer their own init to it.
 *
 * @since 4.1.2
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LMSGB_FS_ID', '30671' );
define( 'LMSGB_FS_PUBLIC_KEY', 'pk_70a8dc6dab4b01efb92fa09b11fe7' );
define( 'LMSGB_FS_SLUG', 'lms-gearbox' );

if ( ! function_exists( 'lmsgb_fs' ) ) {
	/**
	 * Init (once) and return the parent Freemius instance, or null when the
	 * SDK is unavailable / credentials unset.
	 *
	 * @since 4.1.2
	 *
	 * @return Freemius|null
	 */
	function lmsgb_fs() {
		global $lmsgb_fs;

		if ( isset( $lmsgb_fs ) ) {
			return $lmsgb_fs;
		}

		// Placeholder credentials — behave exactly as an un-integrated build.
		if ( 0 === strpos( LMSGB_FS_PUBLIC_KEY, 'REPLACE_' ) || '' === LMSGB_FS_PUBLIC_KEY ) {
			$lmsgb_fs = null;
			return $lmsgb_fs;
		}

		// Locate the SDK (Freemius' installer uses vendor/freemius/).
		if ( ! class_exists( 'Freemius' ) ) {
			$candidates = array(
				LMSGB_PLUGIN_DIR . 'vendor/freemius/start.php',
				LMSGB_PLUGIN_DIR . 'freemius/start.php',
			);
			$sdk = '';
			foreach ( $candidates as $c ) {
				if ( file_exists( $c ) ) {
					$sdk = $c;
					break;
				}
			}
			if ( '' === $sdk ) {
				$lmsgb_fs = null; // SDK not bundled yet — no-op, never fatal.
				return $lmsgb_fs;
			}
			require_once $sdk;
		}

		if ( ! function_exists( 'fs_dynamic_init' ) ) {
			$lmsgb_fs = null;
			return $lmsgb_fs;
		}

		$lmsgb_fs = fs_dynamic_init( array(
			'id'               => LMSGB_FS_ID,
			'slug'             => LMSGB_FS_SLUG,
			'type'             => 'plugin',
			'public_key'       => LMSGB_FS_PUBLIC_KEY,
			'is_premium'       => false,
			// 1.1.0 (WP.org guidelines 7/9): no Freemius add-ons catalogue. It
			// fetched the add-on list from the Freemius API even without
			// opt-in. LMS Gearbox → Add-ons is a static local page instead.
			'has_addons'       => false,
			'has_paid_plans'   => false,
			'is_org_compliant' => true, // WP.org: opt-in must stay skippable.
			'menu'             => array(
				'slug'    => 'lms-gearbox',
				'account' => true,
				'addons'  => false,
				'pricing' => false,
				'contact' => false,
				'support' => false,
			),
		) );

		return $lmsgb_fs;
	}
}

if ( ! function_exists( 'lmsgb_fs_ready' ) ) {
	/**
	 * Whether the parent Freemius instance initialised.
	 *
	 * @since 4.1.2
	 *
	 * @return bool
	 */
	function lmsgb_fs_ready() {
		return null !== lmsgb_fs();
	}
}

if ( ! function_exists( 'lmsgb_fs_paid_flow_allowed' ) ) {
	/**
	 * Whether the SDK's hidden pricing / checkout and contact screens may run
	 * for this request (rev37, WPORG-12).
	 *
	 * Core has no paid plans. Those screens are only needed by the paid
	 * add-ons, whose purchase and renewal links go through Core's pricing page.
	 * They are allowed when at least one add-on is active (its main file is
	 * loaded, licence active or not, so an expired licence can be renewed) and
	 * the user can manage options. No licence is checked here.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	function lmsgb_fs_paid_flow_allowed() {
		return current_user_can( 'manage_options' ) && lmsgb_fs_addon_loaded();
	}
}

if ( ! function_exists( 'lmsgb_fs_addon_loaded' ) ) {
	/**
	 * Whether a paid LMS Gearbox add-on's code is loaded in this request
	 * (its main file ran, licence active or not). No user check, so it also
	 * answers in cron and uninstall requests (rev37, F2).
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	function lmsgb_fs_addon_loaded() {
		if ( ! function_exists( 'lmsgb_addon_installed' ) ) {
			return false;
		}
		foreach ( array( 'bulk', 'audit', 'history' ) as $addon ) {
			if ( lmsgb_addon_installed( $addon ) ) {
				return true;
			}
		}
		return false;
	}
}

if ( ! function_exists( 'lmsgb_fs_guard_hidden_pages' ) ) {
	/**
	 * Stop the SDK's hidden pricing and contact pages when no paid add-on
	 * needs them (rev37, WPORG-12).
	 *
	 * Opened by URL after Skip, the pricing page made the browser ask the SDK
	 * (admin-ajax) to fetch pricing.json from api.freemius.com, and the contact
	 * page sent the browser to wp.freemius.com with the site address. Runs on
	 * admin_init before the SDK's own redirect and before anything renders.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_guard_hidden_pages() {
		// Same reading as the SDK (fs_request_get: GET or POST, text-sanitised, lower case).
		$requested = array();
		foreach ( array( $_GET, $_REQUEST ) as $source ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing check, nothing is changed.
			if ( isset( $source['page'] ) && is_string( $source['page'] ) ) {
				$requested[] = strtolower( sanitize_text_field( wp_unslash( $source['page'] ) ) );
			}
		}
		// rev37 (F2): the Account page loads payments from api.freemius.com. After an
		// opt-out, and with no paid add-on whose licence it shows, it is not opened.
		if ( ! wp_doing_ajax() && in_array( LMSGB_FS_SLUG . '-account', $requested, true ) && ! lmsgb_fs_opted_in() && ! lmsgb_fs_addon_loaded() ) {
			wp_safe_redirect( admin_url( 'admin.php?page=' . LMSGB_FS_SLUG ) );
			exit;
		}
		$guarded = array( LMSGB_FS_SLUG . '-pricing', LMSGB_FS_SLUG . '-contact' );
		if ( ! array_intersect( $requested, $guarded ) ) {
			return;
		}
		if ( lmsgb_fs_paid_flow_allowed() ) {
			// The hidden page has no menu entry, so WordPress finds no title for it
			// (strip_tags( null ) deprecation in admin-header.php). Core's name is used.
			if ( empty( $GLOBALS['title'] ) ) {
				$GLOBALS['title'] = __( 'LMS Gearbox', 'lms-gearbox' ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- admin page title, read by admin-header.php.
			}
			return;
		}
		if ( wp_doing_ajax() ) {
			wp_die( -1, 403 );
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . LMSGB_FS_SLUG ) );
		exit;
	}
}

if ( ! function_exists( 'lmsgb_fs_guard_pricing_ajax' ) ) {
	/**
	 * Refuse the SDK's pricing AJAX action (it fetches pricing.json from
	 * api.freemius.com) when no paid add-on needs it (rev37, WPORG-12).
	 * Runs before the SDK's handler.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_guard_pricing_ajax() {
		if ( ! lmsgb_fs_paid_flow_allowed() ) {
			wp_die( -1, 403 );
		}
	}
}

if ( ! function_exists( 'lmsgb_fs_opted_in' ) ) {
	/**
	 * Whether this site is opted in to Freemius for Core right now (rev37,
	 * FS-AJAX): the admin chose Allow and has not opted out since. Never
	 * decided, Skip and opted out all return false.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	function lmsgb_fs_opted_in() {
		$fs = lmsgb_fs();
		return null !== $fs && $fs->is_registered() && $fs->is_tracking_allowed();
	}
}

if ( ! function_exists( 'lmsgb_fs_guard_core_ajax' ) ) {
	/**
	 * Refuse the SDK's AJAX actions for Core's product ID unless the site is
	 * opted in, a paid add-on needs them, or the action is on the short list
	 * the opt-in choice itself needs (rev37, FS-AJAX; WordPress.org guideline 7).
	 *
	 * Called by hand with a valid nonce after Skip, several of these actions
	 * contacted Freemius (start trial, cancel subscription, marketing flag,
	 * a stored uninstall reason sent at delete) or crashed inside the SDK.
	 * Allowed before opt-in:
	 * - network_activate: the opt-in screen's Allow / Skip on a network-activated multisite;
	 * - toggle_permission_tracking: the Plugins screen's Opt Out / Opt In switch
	 *   (the SDK answers "User never opted-in" without a request when not opted in).
	 * Any other action, including one a future SDK adds, is refused by default.
	 * Add-on instances use their own product IDs and are not affected.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_guard_core_ajax() {
		$tag = substr( current_action(), strlen( 'wp_ajax_fs_' ), -strlen( '_' . LMSGB_FS_ID ) );
		// rev37 (F1): the two always-allowed actions also need the capability of their screen.
		$allowed = array(
			'network_activate'           => 'manage_network_plugins',
			'toggle_permission_tracking' => 'activate_plugins',
		);
		if ( isset( $allowed[ $tag ] ) ) {
			if ( ! current_user_can( $allowed[ $tag ] ) ) {
				wp_die( -1, 403 );
			}
			// rev37 (G2): only now, and only until the SDK's own handler for this action
			// (priority WP_FS__DEFAULT_PRIORITY) has run, may Core's instance reach Freemius.
			lmsgb_fs_opt_in_window( true );
			add_action( current_action(), 'lmsgb_fs_close_opt_in_window', ( defined( 'WP_FS__DEFAULT_PRIORITY' ) ? (int) WP_FS__DEFAULT_PRIORITY : 10 ) + 1 );
			if ( 'toggle_permission_tracking' === $tag ) {
				// rev37 (F2): after an Opt Out, the daily data sync event goes too.
				add_action( 'shutdown', 'lmsgb_fs_clear_core_sync_cron' );
			}
			return;
		}
		if ( lmsgb_fs_opted_in() || lmsgb_fs_paid_flow_allowed() ) {
			return;
		}
		wp_die( -1, 403 );
	}
}

if ( ! function_exists( 'lmsgb_fs_drop_unsent_uninstall_reason' ) ) {
	/**
	 * Forget a stored deactivation reason before the SDK's uninstall handler
	 * runs, when the site never opted in (rev37, FS-AJAX).
	 *
	 * For a site that is not registered, the SDK sends the uninstall event to
	 * Freemius only when a reason is stored (Freemius::_uninstall_plugin_event).
	 * A reason can still be stored from an older version's feedback form.
	 * Runs on uninstall_{basename} at priority 1; the SDK's handler runs at 10.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_drop_unsent_uninstall_reason() {
		$fs = lmsgb_fs();
		if ( null === $fs || $fs->is_registered() ) {
			return;
		}
		$storage = $fs->get_storage();
		if ( isset( $storage->uninstall_reason ) ) {
			$storage->remove( 'uninstall_reason' );
		}
	}
}

if ( ! function_exists( 'lmsgb_fs_opt_in_nonce_ok' ) ) {
	/**
	 * Whether this request carries a valid WordPress nonce for one of the SDK's
	 * opt-in return actions of Core (rev37, F1/F2). The SDK builds the Allow
	 * return link with fs_nonce_url( $url, '<affix>_activate_new' ) (parameter
	 * _wpnonce), and the "Opt in with current user" form posts
	 * '<affix>_activate_existing' with the same parameter.
	 *
	 * @since 1.1.0
	 *
	 * @param string $suffix 'activate_new' or 'activate_existing'.
	 * @return bool
	 */
	function lmsgb_fs_opt_in_nonce_ok( $suffix ) {
		$fs = lmsgb_fs();
		if ( null === $fs || ! function_exists( 'fs_request_is_action' ) ) {
			return false;
		}
		$action = $fs->get_unique_affix() . '_' . $suffix;
		if ( ! fs_request_is_action( $action ) ) {
			return false;
		}
		$nonce = isset( $_REQUEST['_wpnonce'] ) && is_string( $_REQUEST['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['_wpnonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
		return '' !== $nonce && false !== wp_verify_nonce( $nonce, $action );
	}
}

if ( ! function_exists( 'lmsgb_fs_guard_activate_new' ) ) {
	/**
	 * Refuse the SDK's opt-in return link for Core unless it comes from the
	 * admin's own opt-in (rev37, F1; WordPress.org guideline 7).
	 *
	 * The SDK registers the site with the keys given in the link
	 * (Freemius::_install_with_new_user(), reached from add_menu_action() on
	 * admin_menu, before admin_init); its nonce check is commented out. A
	 * crafted link opened by an administrator after Skip, or before any
	 * choice, contacted Freemius and registered the site. The genuine link
	 * (the browser returning from wp.freemius.com after Allow) carries the
	 * nonce the SDK added to it. Runs before the SDK's handler, which is
	 * hooked at WP_FS__LOWEST_PRIORITY.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_guard_activate_new() {
		$fs = lmsgb_fs();
		if ( null === $fs || $fs->is_registered() || ! function_exists( 'fs_request_is_action' ) ) {
			return;
		}
		// Read exactly as the SDK does (fs_get_action(): "action", then "fs_action", GET or POST, case-insensitive).
		if ( ! fs_request_is_action( $fs->get_unique_affix() . '_activate_new' ) ) {
			return;
		}
		// The SDK's own test for who may opt in (activate_plugins, or super admin when network active).
		if ( $fs->is_user_admin() && lmsgb_fs_opt_in_nonce_ok( 'activate_new' ) ) {
			lmsgb_fs_opt_in_window( true ); // rev37 (G2): from here on this request is the admin's opt-in.
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method ) {
			wp_die( esc_html__( 'The link you followed has expired.', 'lms-gearbox' ), '', array( 'response' => 403 ) );
		}
		wp_safe_redirect(
			remove_query_arg(
				array( 'action', 'fs_action', '_wpnonce', 'user_id', 'user_public_key', 'user_secret_key', 'install_id', 'install_public_key', 'install_secret_key', 'pending_activation', 'user_email', 'is_suspicious_email', 'has_upgrade_context', 'support_email_address', 'is_marketing_allowed', 'is_extensions_tracking_allowed', 'is_diagnostic_tracking_allowed', 'auto_install' )
			)
		);
		exit;
	}
}

if ( ! function_exists( 'lmsgb_fs_sign_reset_url' ) ) {
	/**
	 * Add Core's nonce to an SDK link that resets Skip or a pending activation
	 * for Core (rev37, G4). Hooked to the SDK's connect_url filter, through
	 * which get_reconnect_url() and the pending-activation "Click here" link
	 * are built; lmsgb_fs_guard_reset_actions() requires it.
	 *
	 * @since 1.1.0
	 *
	 * @param string $url Link built by the SDK.
	 * @return string
	 */
	function lmsgb_fs_sign_reset_url( $url ) {
		$fs = lmsgb_fs();
		if ( null === $fs || ! is_string( $url ) ) {
			return $url;
		}
		$query = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$action = isset( $query['fs_action'] ) && is_string( $query['fs_action'] ) ? strtolower( $query['fs_action'] ) : '';
		if ( ! in_array( $action, array( 'reset_anonymous_mode', 'reset_pending_activation_mode' ), true ) || ! isset( $query['fs_unique_affix'] ) || $fs->get_unique_affix() !== $query['fs_unique_affix'] ) {
			return $url;
		}
		return add_query_arg( 'lmsgb_fs_reset_nonce', wp_create_nonce( 'lmsgb_fs_reset_' . $fs->get_unique_affix() ), $url );
	}
}

if ( ! function_exists( 'lmsgb_fs_guard_reset_actions' ) ) {
	/**
	 * Refuse the SDK's "reset Skip" / "reset pending activation" request for
	 * Core unless it comes from a user who may opt in, through a link Core
	 * signed (rev37, G4). The SDK runs Freemius::connect_again() on admin_init
	 * for any logged-in (or even logged-out admin-ajax) request naming
	 * reset_anonymous_mode or reset_pending_activation_mode with Core's affix:
	 * it undid the admin's Skip and brought the opt-in screen back, also when
	 * a subscriber opened the link or an admin was sent to it from another
	 * site. The Plugins screen's "Opt In" after Skip uses the SDK's own
	 * nonce'd "<affix>_reconnect" action and is not affected.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_guard_reset_actions() {
		$fs = lmsgb_fs();
		if ( null === $fs || ! function_exists( 'fs_request_is_action' ) || ! function_exists( 'fs_request_get_raw' ) ) {
			return;
		}
		// Read exactly as the SDK does (Freemius::__construct()).
		$names = array( 'reset_anonymous_mode', 'reset_pending_activation_mode' );
		if ( ( ! fs_request_is_action( $names[0] ) && ! fs_request_is_action( $names[1] ) ) || $fs->get_unique_affix() !== fs_request_get_raw( 'fs_unique_affix' ) ) {
			return;
		}
		$nonce = isset( $_REQUEST['lmsgb_fs_reset_nonce'] ) && is_string( $_REQUEST['lmsgb_fs_reset_nonce'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['lmsgb_fs_reset_nonce'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- this is the nonce check.
		if ( $fs->is_user_admin() && '' !== $nonce && false !== wp_verify_nonce( $nonce, 'lmsgb_fs_reset_' . $fs->get_unique_affix() ) ) {
			return;
		}
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';
		if ( 'GET' !== $method || wp_doing_ajax() ) {
			wp_die( -1, 403 );
		}
		$strip = array( 'fs_action', 'fs_unique_affix', 'require_license', 'lmsgb_fs_reset_nonce' );
		if ( in_array( fs_get_action( 'action' ), $names, true ) && isset( $_GET['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only removed from the address.
			$strip[] = 'action';
		}
		wp_safe_redirect( remove_query_arg( $strip ) );
		exit;
	}
}

if ( ! function_exists( 'lmsgb_fs_opt_in_window' ) ) {
	/**
	 * Open / read the "admin's own opt-in is running" state of this request
	 * (rev37, G2). Opened only by lmsgb_fs_guard_core_ajax() after its
	 * capability check (closed again after the SDK's handler) and by
	 * lmsgb_fs_guard_activate_new() once it accepted the Allow return link.
	 *
	 * @since 1.1.0
	 *
	 * @param bool|null $open True / false to set; null to read.
	 * @return bool
	 */
	function lmsgb_fs_opt_in_window( $open = null ) {
		static $state = false;
		if ( null !== $open ) {
			$state = (bool) $open;
		}
		return $state;
	}
}

if ( ! function_exists( 'lmsgb_fs_close_opt_in_window' ) ) {
	/**
	 * Close the opt-in window after the SDK's AJAX handler ran (rev37, G2).
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_close_opt_in_window() {
		lmsgb_fs_opt_in_window( false );
	}
}

if ( ! function_exists( 'lmsgb_fs_is_opt_in_request' ) ) {
	/**
	 * Whether this request is the admin's own opt-in to Freemius for Core
	 * (rev37, F2): the Allow return link once lmsgb_fs_guard_activate_new()
	 * accepted it, the "opt in" form (valid nonce, user who may opt in), or
	 * the network opt-in screen's Allow / the Plugins screen's Opt In while
	 * the SDK's own handler runs after lmsgb_fs_guard_core_ajax()'s
	 * capability check (the SDK checks their nonce before it sends anything).
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	function lmsgb_fs_is_opt_in_request() {
		// rev37 (G2): decided by the guards, not by the action name of the request.
		if ( lmsgb_fs_opt_in_window() ) {
			return true;
		}
		if ( wp_doing_ajax() ) {
			return false;
		}
		$fs = lmsgb_fs();
		return null !== $fs && $fs->is_user_admin() && lmsgb_fs_opt_in_nonce_ok( 'activate_existing' );
	}
}

if ( ! function_exists( 'lmsgb_fs_block_core_request' ) ) {
	/**
	 * Refuse a request of Core's Freemius instance (pre_http_request) while
	 * the site is not opted in (rev37, F2; WordPress.org guideline 7).
	 *
	 * After an opt-out the SDK still sent the deactivation and uninstall
	 * events (with the site address), loaded payments on the Account page and
	 * ran its daily data sync. Only requests to the SDK's production hosts
	 * whose path names Core's product (/plugins/30671) or Core's own install
	 * (/installs/<Core install ID>), a wp.freemius.com post for Core's
	 * product ID, or (rev37, G3) a request lmsgb_fs_request_is_core() finds
	 * to be Core's, are refused. Another vendor's Freemius product on the same
	 * site always has a different product ID, install ID and SDK API object,
	 * so its requests pass. Hooked only when no paid add-on is loaded (their
	 * licensing uses the same hosts) and never stops the admin's own opt-in.
	 *
	 * @since 1.1.0
	 *
	 * @param false|array|WP_Error $pre  Short-circuit value.
	 * @param array                $args Request arguments.
	 * @param string               $url  Request URL.
	 * @return false|array|WP_Error
	 */
	function lmsgb_fs_block_core_request( $pre, $args, $url ) {
		// rev37 (G3): hooked first (PHP_INT_MIN), so an answer given by an earlier filter is not
		// passed through any more: an "answer" can come from a filter that sent the request itself.
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( 'api.freemius.com' !== $host && 'wp.freemius.com' !== $host ) {
			return $pre;
		}
		$args = is_array( $args ) ? $args : array();
		if ( 'api.freemius.com' === $host ) {
			$ids  = '(?:plugins/' . LMSGB_FS_ID;
			$fs   = lmsgb_fs();
			$site = null !== $fs ? $fs->get_site() : null;
			if ( is_object( $site ) && ! empty( $site->id ) && is_numeric( $site->id ) ) {
				$ids .= '|installs/' . (int) $site->id;
			}
			$ids .= ')';
			$core = 1 === preg_match( '#/' . $ids . '(?:[/.?]|$)#', (string) wp_parse_url( $url, PHP_URL_PATH ) );
		} else {
			$core = isset( $args['body'] ) && is_array( $args['body'] ) && isset( $args['body']['plugin_id'] ) && LMSGB_FS_ID === (string) $args['body']['plugin_id'];
		}
		// rev37 (G3): also Core's product ID in the query string or body (plugin_id,
		// plugin_ids[]), and any request issued by Core's own SDK API object (user scope,
		// an install Core has not stored, …), see lmsgb_fs_request_is_core().
		$core = $core || lmsgb_fs_request_is_core( $args, $url );
		if ( ! $core || lmsgb_fs_opted_in() || lmsgb_fs_is_opt_in_request() ) {
			return $pre;
		}
		// Fixed English text on purpose: the SDK reads an error message containing "ssl" as an
		// SSL failure and then switches every Freemius product on the site to plain HTTP
		// (FS_Api::is_ssl_error_response()); a translation could contain those letters.
		return new WP_Error( 'lmsgb_fs_not_opted_in', 'LMS Gearbox Core: not sent, this site has not opted in to Freemius.' );
	}
}

if ( ! function_exists( 'lmsgb_fs_request_is_core' ) ) {
	/**
	 * Whether a request to a Freemius host belongs to Core (rev37, G3), beyond
	 * the path check of lmsgb_fs_block_core_request(): Core's product ID as
	 * plugin_id or in plugin_ids (query string or body). A request that names
	 * no product (user scope, an install ID Core has not stored) is not
	 * attributed here; the request guards above stop the flows that send those.
	 * Only called for requests to the two Freemius hosts.
	 *
	 * @since 1.1.0
	 *
	 * @param array  $args Request arguments.
	 * @param string $url  Request URL.
	 * @return bool
	 */
	function lmsgb_fs_request_is_core( $args, $url ) {
		$query = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$body = isset( $args['body'] ) ? $args['body'] : array();
		if ( is_string( $body ) ) {
			$json = json_decode( $body, true );
			if ( is_array( $json ) ) {
				$body = $json;
			} else {
				$parsed = array();
				wp_parse_str( $body, $parsed );
				$body = $parsed;
			}
		}
		foreach ( array( $query, is_array( $body ) ? $body : array() ) as $params ) {
			if ( isset( $params['plugin_id'] ) && is_scalar( $params['plugin_id'] ) && LMSGB_FS_ID === (string) $params['plugin_id'] ) {
				return true;
			}
			if ( isset( $params['plugin_ids'] ) ) {
				$list = is_array( $params['plugin_ids'] ) ? $params['plugin_ids'] : explode( ',', (string) $params['plugin_ids'] );
				foreach ( $list as $id ) {
					if ( is_scalar( $id ) && LMSGB_FS_ID === trim( (string) $id ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}
}

if ( ! function_exists( 'lmsgb_fs_block_core_requests' ) ) {
	/**
	 * Install lmsgb_fs_block_core_request() unless a paid add-on is loaded
	 * (rev37, F2). Runs once all plugins are loaded, or, when Core's file is
	 * loaded later (activation, uninstall), on Core's activate / uninstall
	 * hook before the SDK's own handler.
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_block_core_requests() {
		if ( lmsgb_fs_addon_loaded() || has_filter( 'pre_http_request', 'lmsgb_fs_block_core_request' ) ) {
			return;
		}
		add_filter( 'pre_http_request', 'lmsgb_fs_block_core_request', PHP_INT_MIN, 3 ); // rev37 (G3): before any other filter.
	}
}

if ( ! function_exists( 'lmsgb_fs_clear_core_sync_cron' ) ) {
	/**
	 * Remove Core's Freemius data sync events while the site is not opted in
	 * and no paid add-on is loaded (rev37, F2). The SDK schedules them again
	 * when the admin opts in.
	 *
	 * Runs after the Plugins screen's Opt Out / Opt In (shutdown) and when one
	 * of these events fires (then the SDK's handler is skipped for that run).
	 *
	 * @since 1.1.0
	 */
	function lmsgb_fs_clear_core_sync_cron() {
		$fs = lmsgb_fs();
		if ( null === $fs || lmsgb_fs_opted_in() || lmsgb_fs_addon_loaded() ) {
			return;
		}
		$handlers = array(
			'data_sync'    => '_sync_cron',
			'install_sync' => '_run_sync_install',
		);
		foreach ( $handlers as $tag => $method ) {
			$hook = $fs->get_action_tag( $tag );
			wp_clear_scheduled_hook( $hook );
			if ( current_action() === $hook ) {
				remove_action( $hook, array( $fs, $method ) );
			}
		}
	}
}

// Init now (load time), then signal the add-ons waiting on us.
lmsgb_fs();
if ( lmsgb_fs_ready() ) {
	// rev37 (WPORG-12): no Freemius request from the hidden pricing / contact pages without a paid add-on.
	add_action( 'admin_init', 'lmsgb_fs_guard_hidden_pages', 1 );
	add_action( 'wp_ajax_' . lmsgb_fs()->get_ajax_action( 'pricing_ajax_action' ), 'lmsgb_fs_guard_pricing_ajax', 1 );
	// rev37 (FS-AJAX): every SDK AJAX action of Core's product ID passes the allowlist guard first.
	// admin-ajax.php fires "wp_ajax_{$_REQUEST['action']}" with the raw value, so the guard is
	// hooked to that exact name when it has the form fs_<tag>_<Core product ID>.
	if ( wp_doing_ajax() && isset( $_REQUEST['action'] ) && is_string( $_REQUEST['action'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only; the guard refuses, it never acts.
		$lmsgb_fs_action = wp_unslash( $_REQUEST['action'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized,WordPress.Security.NonceVerification.Recommended -- matched against a strict pattern below; must stay byte-identical to the hook admin-ajax.php fires.
		if ( 1 === preg_match( '/^fs_[a-z0-9_]+_' . LMSGB_FS_ID . '$/', $lmsgb_fs_action ) ) {
			add_action( 'wp_ajax_' . $lmsgb_fs_action, 'lmsgb_fs_guard_core_ajax', 1 );
		}
		unset( $lmsgb_fs_action );
	}
	// rev37 (FS-AJAX): no uninstall event to Freemius from a site that never opted in.
	add_action( 'uninstall_' . LMSGB_PLUGIN_BASENAME, 'lmsgb_fs_drop_unsent_uninstall_reason', 1 );
	// rev37 (F1): the SDK's opt-in return link needs its nonce; checked before the SDK's
	// admin_menu / network_admin_menu handler (WP_FS__LOWEST_PRIORITY).
	add_action( 'admin_menu', 'lmsgb_fs_guard_activate_new', PHP_INT_MIN );
	add_action( 'network_admin_menu', 'lmsgb_fs_guard_activate_new', PHP_INT_MIN );
	// rev37 (G4): the SDK's reset Skip / pending activation links need a user who may opt in and
	// Core's nonce; checked before the SDK's connect_again() (admin_init, priority 10).
	add_action( 'admin_init', 'lmsgb_fs_guard_reset_actions', PHP_INT_MIN );
	lmsgb_fs()->add_filter( 'connect_url', 'lmsgb_fs_sign_reset_url' );
	// rev37 (F2): nothing from Core's Freemius instance while not opted in (no paid add-on loaded).
	if ( did_action( 'plugins_loaded' ) ) {
		// Core's file loaded late: activation or uninstall. Before the SDK's handlers (priority 10).
		add_action( 'activate_' . LMSGB_PLUGIN_BASENAME, 'lmsgb_fs_block_core_requests', 0 );
		add_action( 'uninstall_' . LMSGB_PLUGIN_BASENAME, 'lmsgb_fs_block_core_requests', 0 );
	} else {
		add_action( 'plugins_loaded', 'lmsgb_fs_block_core_requests', 1 );
	}
	add_action( lmsgb_fs()->get_action_tag( 'data_sync' ), 'lmsgb_fs_clear_core_sync_cron', 1 );
	add_action( lmsgb_fs()->get_action_tag( 'install_sync' ), 'lmsgb_fs_clear_core_sync_cron', 1 );
	// rev37 (WPORG-5): no deactivation feedback form. After a skipped opt-in,
	// a reason given there makes the SDK send the admin's details when the
	// plugin is later deleted; without the form nothing is sent after Skip.
	lmsgb_fs()->add_filter( 'show_deactivation_feedback_form', '__return_false' );
	do_action( 'lmsgb_fs_loaded' );
}
