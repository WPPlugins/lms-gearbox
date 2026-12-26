<?php
/**
 * Core admin bootstrap — top-level menu, shared assets, page dispatcher.
 *
 * Core owns the "LMS Gearbox" top-level menu and the Dashboard + Settings
 * pages. Add-ons register their own pages through the four Core filters:
 * lmsgb_register_subpages, lmsgb_register_hidden_pages, lmsgb_register_pages,
 * and lmsgb_apply_item_settings.
 *
 * @since 1.0.0
 * @since 4.0.0 Top-level menu; add-on-driven page registration.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LMSGB_Admin {

	/**
	 * Tab-only pages to drop from the rendered admin menu.
	 *
	 * @var string[]
	 */
	private $hidden_slugs = array();

	/**
	 * Hook suffixes for conditional asset loading.
	 *
	 * @var string[]
	 */
	private $hook_suffixes = array();

	/**
	 * Slug of the page that carries the single "Bulk Settings" menu entry
	 * for the current user ('' when they may use no bulk editor).
	 *
	 * @var string
	 */
	private $bulk_entry = '';

	/**
	 * rev35c: first LMS Gearbox page this user may open, when they may not open
	 * the Dashboard (administrators only). '' for administrators.
	 *
	 * @var string
	 */
	private $menu_first = '';

	/**
	 * Constructor.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menus' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_notices', array( $this, 'display_notices' ) );
		// WordPress refuses unknown admin pages while building the menu (before
		// admin_init); these hooks run just before that refusal. WordPress 7.2
		// answers a page that is not registered at all with its own 404 and
		// fires wp_admin_page_not_found instead of admin_page_access_denied
		// (rev35t), so both are hooked. Only one of them fires per request.
		// rev37 (WPORG-7): the redirect of the Lessons/Topics/Quizzes editor
		// addresses to the Courses editor with an "is part of the add-on" notice
		// is removed; without the add-on those addresses get WordPress's normal
		// refusal (Core has no screen that only points at a missing paid feature).
		foreach ( array( 'admin_page_access_denied', 'wp_admin_page_not_found' ) as $lmsgb_refusal_hook ) {
			add_action( $lmsgb_refusal_hook, array( $this, 'route_dashboard_url' ) );
		}

		add_filter( 'plugin_action_links_' . LMSGB_PLUGIN_BASENAME, array( $this, 'add_action_links' ) );

		// Core-owned AJAX handlers only. Each guarded by file_exists so the
		// same loader pattern silently skips files that live in add-ons.
		$ajax_files = array(
			'admin/settings/settings-ajax.php',
			// Free Courses editor apply handler — loaded ONLY by Core. The Bulk
			// add-on must NOT also load this file or PHP fatals on redeclare
			// of lmsgb_handle_apply_course_settings() (trap 7a).
			'admin/course-settings/course-settings-ajax.php',
			// Shared apply infrastructure (preview + background progress poll).
			// Loaded ONLY by Core so the handlers are declared exactly once;
			// Bulk's L/T/Q editors reuse them since Core is always present.
			'admin/course-settings/preview-ajax.php',
			'admin/course-settings/progress-ajax.php',
			// Free view-tool AJAX (unique handler names, never collide with S&A).
			'admin/free/free-tools-ajax.php',
		);

		foreach ( $ajax_files as $file ) {
			$path = LMSGB_PLUGIN_DIR . $file;
			if ( file_exists( $path ) ) {
				require_once $path;
			}
		}
	}

	/**
	 * Add action links on the Plugins page.
	 *
	 * @since 2.2.0
	 *
	 * @param string[] $links Existing action links.
	 * @return string[] Modified links.
	 */
	public function add_action_links( $links ) {
		$custom = array(
			'dashboard' => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=lms-gearbox' ) ),
				esc_html__( 'Dashboard', 'lms-gearbox' )
			),
			'settings'  => sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=lmsgb-settings' ) ),
				esc_html__( 'Settings', 'lms-gearbox' )
			),
		);

		// rev37 (WPORG-6): until the opt-in choice (Allow or Skip) is made, Freemius
		// shows only its opt-in screen and the Settings page is not reachable.
		if ( function_exists( 'lmsgb_fs' ) && lmsgb_fs() && lmsgb_fs()->is_activation_mode() ) {
			unset( $custom['settings'] );
		}

		return array_merge( $custom, $links );
	}

	/**
	 * Register the top-level menu and all submenus.
	 *
	 * Final order: Dashboard → (add-on subpages) → Settings (always last).
	 * Hidden pages are URL-reachable but not menu items (used for in-page tabs).
	 *
	 * @since 4.0.0
	 */
	public function register_menus() {

		// Top-level item.
		add_menu_page(
			__( 'LMS Gearbox', 'lms-gearbox' ),
			__( 'LMS Gearbox', 'lms-gearbox' ),
			'lmsgb_access', // Admins, or users granted at least one tool.
			'lms-gearbox',
			array( $this, 'render_page' ),
			'dashicons-admin-generic',
			58
		);

		// Rename the auto-created first sub-item to "Dashboard".
		$this->hook_suffixes['dashboard'] = add_submenu_page(
			'lms-gearbox',
			__( 'LMS Gearbox Dashboard', 'lms-gearbox' ),
			__( 'Dashboard', 'lms-gearbox' ),
			'manage_options',
			'lms-gearbox',
			array( $this, 'render_page' )
		);

		/**
		 * Visible submenu items. Add-ons populate this.
		 *
		 * @since 3.0.0
		 *
		 * @param array $pages key => array( 'slug' => ..., 'title' => ... ).
		 */
		$pages = apply_filters( 'lmsgb_register_subpages', array() );

		// Sort into a deterministic order regardless of plugin activation
		// order, so the menu always reads the same:
		// Bulk Settings → History → Activity Logs → Structure & Audit →
		// Orphan Detector → Curriculum Search → (anything else) → Settings.
		$pages = $this->sort_subpages( $pages );

		/**
		 * Hidden pages: URL-reachable, not shown as menu items.
		 *
		 * Used for grouped in-page tab navigation (e.g. the Bulk add-on's
		 * Lessons/Topics/Quizzes tabs under a single "Bulk Settings" item).
		 *
		 * @since 4.0.0
		 *
		 * @param array $hidden key => array( 'slug' => ..., 'title' => ... ).
		 */
		$hidden = apply_filters( 'lmsgb_register_hidden_pages', array() );

		// The four bulk editors form ONE "Bulk Settings" tool. Users who may
		// open the Courses editor reach Lessons/Topics/Quizzes through its
		// tabs; a user granted only some of the other editors gets ONE
		// "Bulk Settings" entry pointing at the first editor they may use.
		$bulk_group     = lmsgb_bulk_editor_slugs();
		$this->bulk_entry = current_user_can( 'lmsgb_tool_lmsgb-bulk-editor' ) ? 'lmsgb-bulk-editor' : '';
		$group_hidden   = array();
		foreach ( $hidden as $key => $page ) {
			if ( ! empty( $page['slug'] ) && in_array( $page['slug'], $bulk_group, true ) ) {
				$group_hidden[ $key ] = $page;
				unset( $hidden[ $key ] );
			}
		}
		uasort( $group_hidden, function ( $a, $b ) use ( $bulk_group ) {
			return array_search( $a['slug'], $bulk_group, true ) <=> array_search( $b['slug'], $bulk_group, true );
		} );
		if ( '' === $this->bulk_entry ) {
			foreach ( $group_hidden as $page ) {
				if ( current_user_can( 'lmsgb_tool_' . $page['slug'] ) ) {
					$this->bulk_entry = $page['slug'];
					break;
				}
			}
		}

		$group_done = false;
		foreach ( $pages as $key => $page ) {
			$this->hook_suffixes[ $key ] = add_submenu_page(
				'lms-gearbox',
				/* translators: %s: page title */
				sprintf( __( 'LMS Gearbox — %s', 'lms-gearbox' ), $page['title'] ),
				$page['title'],
				'lmsgb_tool_' . $page['slug'], // Central policy: lmsgb_user_can_access().
				$page['slug'],
				array( $this, 'render_page' )
			);
			if ( 'lmsgb-bulk-editor' === $page['slug'] ) {
				$this->register_bulk_group_pages( $group_hidden );
				$group_done = true;
			}
		}
		if ( ! $group_done ) {
			$this->register_bulk_group_pages( $group_hidden );
		}

		foreach ( $hidden as $key => $page ) {
			// Registered under the real parent (so WordPress knows the page
			// title and parent), then removed from the rendered menu in
			// admin_head unless this user needs it as a visible entry.
			if ( current_user_can( 'lmsgb_tool_lmsgb-bulk-editor' ) || ! current_user_can( 'lmsgb_tool_' . $page['slug'] ) ) {
				$this->hidden_slugs[] = $page['slug'];
			}
			$this->hook_suffixes[ $key ] = add_submenu_page(
				'lms-gearbox',
				/* translators: %s: page title */
				sprintf( __( 'LMS Gearbox — %s', 'lms-gearbox' ), $page['title'] ),
				$page['title'],
				'lmsgb_tool_' . $page['slug'],
				$page['slug'],
				array( $this, 'render_page' )
			);
		}

		add_action( 'admin_head', array( $this, 'hide_tab_pages' ) );
		add_filter( 'submenu_file', array( $this, 'highlight_parent_tab' ) );

		// 1.1.0: Add-ons (static information page: local text and links only).
		$this->hook_suffixes['addons'] = add_submenu_page(
			'lms-gearbox',
			__( 'LMS Gearbox — Add-ons', 'lms-gearbox' ),
			__( 'Add-ons', 'lms-gearbox' ),
			'manage_options',
			'lmsgb-addons',
			array( $this, 'render_page' )
		);

		/**
		 * Administrator-only pages other plugins add, right before Settings
		 * (map each slug to its file through `lmsgb_register_pages`).
		 *
		 * @since 1.1.0
		 *
		 * @param array $pages key => array( 'slug' => ..., 'title' => ... ).
		 */
		foreach ( (array) apply_filters( 'lmsgb_register_admin_pages', array() ) as $key => $page ) {
			if ( empty( $page['slug'] ) || isset( $this->hook_suffixes[ $key ] ) || 0 !== strpos( (string) $page['slug'], 'lmsgb-' ) ) {
				continue;
			}
			$title = isset( $page['title'] ) ? (string) $page['title'] : (string) $page['slug'];
			$this->hook_suffixes[ $key ] = add_submenu_page(
				'lms-gearbox',
				/* translators: %s: page title */
				sprintf( __( 'LMS Gearbox — %s', 'lms-gearbox' ), $title ),
				$title,
				'manage_options',
				(string) $page['slug'],
				array( $this, 'render_page' )
			);
		}

		// Settings is ALWAYS the last submenu item (administrators only).
		$this->hook_suffixes['settings'] = add_submenu_page(
			'lms-gearbox',
			__( 'LMS Gearbox — Settings', 'lms-gearbox' ),
			__( 'Settings', 'lms-gearbox' ),
			'manage_options',
			'lmsgb-settings',
			array( $this, 'render_page' )
		);

		$this->point_menu_at_first_tool();
	}

	/**
	 * rev35c: users who may not open the Dashboard (administrators only).
	 * WordPress adds a second "LMS Gearbox" entry that links to the Dashboard,
	 * and the top-level link goes there too — both refused. Drop that entry so
	 * the top-level link opens the first tool the user may use (WordPress makes
	 * the first remaining entry the menu's link).
	 *
	 * @since 1.0.1
	 */
	private function point_menu_at_first_tool() {
		global $submenu;
		if ( current_user_can( 'manage_options' ) || empty( $submenu['lms-gearbox'] ) ) {
			return;
		}
		foreach ( $submenu['lms-gearbox'] as $i => $entry ) {
			if ( isset( $entry[2] ) && 'lms-gearbox' === $entry[2] ) {
				unset( $submenu['lms-gearbox'][ $i ] );
			}
		}
		foreach ( $submenu['lms-gearbox'] as $entry ) {
			if ( isset( $entry[2] ) && ! in_array( $entry[2], $this->hidden_slugs, true ) ) {
				$this->menu_first = (string) $entry[2];
				break;
			}
		}
		if ( '' === $this->menu_first ) {
			// No page left that this user may open: no LMS Gearbox menu at all.
			unset( $submenu['lms-gearbox'] );
			remove_menu_page( 'lms-gearbox' );
			return;
		}
		// Visible entries first, so the top-level link is one the user sees.
		$visible = array();
		$tabs    = array();
		foreach ( $submenu['lms-gearbox'] as $entry ) {
			if ( isset( $entry[2] ) && in_array( $entry[2], $this->hidden_slugs, true ) ) {
				$tabs[] = $entry;
			} else {
				$visible[] = $entry;
			}
		}
		$submenu['lms-gearbox'] = array_merge( $visible, $tabs ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	/**
	 * rev35c: the Dashboard address (bookmarks, the plugin list) for a user who
	 * may not open it: go to the first LMS Gearbox page they may use.
	 *
	 * @since 1.0.1
	 */
	public function route_dashboard_url() {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( 'lms-gearbox' !== $page || '' === $this->menu_first || wp_doing_ajax() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=' . $this->menu_first ) );
		exit;
	}

	/**
	 * Remove tab-only pages from the rendered menu (after the page title has
	 * been resolved, before the menu is printed).
	 *
	 * @since 4.2.0
	 */
	public function hide_tab_pages() {
		foreach ( $this->hidden_slugs as $slug ) {
			remove_submenu_page( 'lms-gearbox', $slug );
			if ( '' !== $this->menu_first ) {
				// rev35c: WordPress files the menu under its first entry then.
				remove_submenu_page( $this->menu_first, $slug );
			}
		}
	}

	/**
	 * Highlight "Bulk Settings" in the menu while on one of its tab pages.
	 *
	 * @since 4.2.0
	 *
	 * @param string|null $submenu_file Current submenu file.
	 * @return string|null
	 */
	public function highlight_parent_tab( $submenu_file ) {
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( '' !== $this->bulk_entry && in_array( $page, lmsgb_bulk_editor_slugs(), true ) ) {
			return $this->bulk_entry;
		}
		return $submenu_file;
	}

	/**
	 * Register the Lessons/Topics/Quizzes editor pages right after the
	 * Courses editor, so the one visible "Bulk Settings" entry (whichever
	 * editor carries it for this user) keeps the same menu position. Every
	 * other editor page stays URL-reachable but out of the rendered menu.
	 *
	 * @since 4.2.5
	 *
	 * @param array $group_hidden key => array( 'slug' => ..., 'title' => ... ).
	 */
	private function register_bulk_group_pages( $group_hidden ) {
		foreach ( $group_hidden as $key => $page ) {
			$is_entry = ( $page['slug'] === $this->bulk_entry );
			if ( ! $is_entry ) {
				$this->hidden_slugs[] = $page['slug'];
			}
			$this->hook_suffixes[ $key ] = add_submenu_page(
				'lms-gearbox',
				/* translators: %s: page title */
				sprintf( __( 'LMS Gearbox — %s', 'lms-gearbox' ), $page['title'] ),
				$is_entry ? __( 'Bulk Settings', 'lms-gearbox' ) : $page['title'],
				'lmsgb_tool_' . $page['slug'],
				$page['slug'],
				array( $this, 'render_page' )
			);
		}
	}

	/**
	 * Sort registered subpages into a canonical, activation-order-independent
	 * sequence by their slug. Unknown slugs keep their relative order and are
	 * placed after the known ones (but always before Settings, which Core
	 * appends separately).
	 *
	 * @since 4.0.0
	 *
	 * @param array $pages key => array( 'slug' => ..., 'title' => ... ).
	 * @return array Sorted pages.
	 */
	private function sort_subpages( $pages ) {
		$canonical = array(
			'lmsgb-bulk-editor'       => 10,
			'lmsgb-history'           => 20,
			'lmsgb-activity-logs'     => 30,
			'lmsgb-structure-audit'   => 40,
			'lmsgb-orphan-detector'   => 50,
			'lmsgb-curriculum-search' => 60,
		);

		$i        = 0;
		$weighted = array();
		foreach ( $pages as $key => $page ) {
			$slug   = isset( $page['slug'] ) ? $page['slug'] : '';
			$weight = isset( $canonical[ $slug ] ) ? $canonical[ $slug ] : 900;
			// Tie-break with insertion index to keep stable order for unknowns.
			$weighted[ $key ] = array( 'page' => $page, 'w' => $weight, 'i' => $i++ );
		}

		uasort( $weighted, function ( $a, $b ) {
			if ( $a['w'] === $b['w'] ) {
				return $a['i'] <=> $b['i'];
			}
			return $a['w'] <=> $b['w'];
		} );

		$sorted = array();
		foreach ( $weighted as $key => $data ) {
			$sorted[ $key ] = $data['page'];
		}
		return $sorted;
	}

	/**
	 * Single render dispatcher based on page slug.
	 *
	 * Maps slug => file, then requires it. Handles absolute add-on paths on
	 * Windows/LocalWP (backslash paths) via path_is_absolute(), NOT a
	 * strpos($file,'/')===0 check (which fails on C:\... paths).
	 *
	 * @since 3.0.0
	 * @since 4.0.0 Windows-safe absolute-path dispatch.
	 */
	public function render_page() {
		$slug = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : 'lms-gearbox'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only admin page routing; access is checked below.

		// One policy for every page (admin-only pages included).
		if ( ! lmsgb_user_can_access( $slug ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'lms-gearbox' ), 403 );
		}

		// Core's own page map. Add-ons append their absolute paths.
		$page_map = array(
			'lms-gearbox'      => 'admin/welcome-page.php',
			'lmsgb-settings'   => 'admin/settings/settings-page.php',
			'lmsgb-addons'     => 'admin/addons-page.php',
			'lmsgb-bulk-editor' => 'admin/course-settings/course-settings-page.php',
		);

		/**
		 * Filter the page map. Add-ons map their slugs to absolute file paths.
		 *
		 * @since 3.0.0
		 *
		 * @param array $page_map slug => file path (relative to Core, or absolute).
		 */
		$page_map = apply_filters( 'lmsgb_register_pages', $page_map );

		$file = isset( $page_map[ $slug ] ) ? $page_map[ $slug ] : 'admin/welcome-page.php';

		if ( path_is_absolute( $file ) || file_exists( $file ) ) {
			require_once $file;            // Absolute add-on path.
		} else {
			require_once LMSGB_PLUGIN_DIR . $file; // Core-relative path.
		}
	}

	/**
	 * Enqueue shared admin assets, then let add-ons self-enqueue.
	 *
	 * @since 1.0.0
	 * @since 4.0.0 Add-ons self-enqueue via the lmsgb_enqueue_assets action.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( $hook ) {
		$is_our_page = in_array( $hook, $this->hook_suffixes, true );
		if ( ! $is_our_page ) {
			return;
		}

		// Shared CSS + JS on every LMS Gearbox page.
		wp_enqueue_style(
			'lmsgb-admin-css',
			LMSGB_PLUGIN_URL . 'admin/css/admin-style.css',
			array(),
			LMSGB_VERSION
		);

		// Dashboard-only layout (loaded on the Dashboard page and nowhere else).
		if ( isset( $this->hook_suffixes['dashboard'] ) && $hook === $this->hook_suffixes['dashboard'] ) {
			wp_enqueue_style(
				'lmsgb-dashboard-css',
				LMSGB_PLUGIN_URL . 'admin/css/dashboard.css',
				array( 'lmsgb-admin-css' ),
				LMSGB_VERSION
			);
		}

		wp_enqueue_script(
			'lmsgb-admin-js',
			LMSGB_PLUGIN_URL . 'admin/js/admin-script.js',
			array( 'jquery' ),
			LMSGB_VERSION,
			true
		);

		$plugin_settings = wp_parse_args( get_option( 'lmsgb_settings', array() ), array(
			'confirm_before_apply' => 'on',
		) );

		wp_localize_script( 'lmsgb-admin-js', 'lmsgb_ajax', array(
			'ajax_url'             => admin_url( 'admin-ajax.php' ),
			'admin_edit_url'       => admin_url( 'post.php?action=edit&post=' ),
			/**
			 * URL of a change-history page that plugins provide ('' = none);
			 * the Activity Log links bulk updates to it.
			 *
			 * @since 1.1.0
			 *
			 * @param string $url ''.
			 */
			'history_url'          => (string) apply_filters( 'lmsgb_history_url', '' ),
			'nonce'                => wp_create_nonce( 'lmsgb_ajax_nonce' ),
			'has_action_scheduler' => LMSGB_Background_Processor::has_action_scheduler(),
			'confirm_before_apply' => isset( $plugin_settings['confirm_before_apply'] ) && 'on' === $plugin_settings['confirm_before_apply'],
			'i18n'                 => array(
				'confirm'         => __( 'Are you sure you want to apply these settings to the selected items?', 'lms-gearbox' ),
				'processing'      => __( 'Processing…', 'lms-gearbox' ),
				'success'         => __( 'Settings applied successfully!', 'lms-gearbox' ),
				'error'           => __( 'An error occurred. Please try again.', 'lms-gearbox' ),
				'no_course'       => __( 'Please select at least one course.', 'lms-gearbox' ),
				'no_setting'      => __( 'Please enable at least one setting to apply.', 'lms-gearbox' ),
				'async_started'   => __( 'Queued — starting background processing. Safe to leave this page.', 'lms-gearbox' ),
				/* translators: 1: items done 2: total items */
				'async_progress'  => __( 'Processing: %1$d of %2$d completed…', 'lms-gearbox' ),
				/* translators: %d: number of items */
				'async_done'      => __( 'All %d items processed successfully!', 'lms-gearbox' ),
				// rev30: one item ("All 1 items" read wrongly).
				'async_done_one'  => __( '1 item processed successfully!', 'lms-gearbox' ),
				/* translators: 1: items updated 2: total items 3: items failed */
				'async_partial'   => __( '%1$d of %2$d items updated; %3$d failed.', 'lms-gearbox' ),
				/* translators: 1: items processed 2: total items */
				'async_stalled'   => __( 'Not finished yet: %1$d of %2$d items processed. The rest continue in the background when your site runs its scheduled tasks (WP-Cron / Action Scheduler). Use “Check status” before applying these settings again.', 'lms-gearbox' ),
				/* translators: 1: items processed 2: total items */
				'async_stalled_short' => __( 'Not finished: %1$d of %2$d processed so far', 'lms-gearbox' ),
				'async_unknown'   => __( 'The latest status could not be confirmed (the connection or login session may have dropped). Some items may already be updated. Use “Check status” before applying these settings again.', 'lms-gearbox' ),
				/* translators: 1: items processed 2: total items */
				'async_unknown_short' => __( 'Status not confirmed — last confirmed: %1$d of %2$d processed', 'lms-gearbox' ),
				/* translators: %d: number of items */
				'async_failed_all' => __( 'None of the %d items were updated.', 'lms-gearbox' ),
				'async_failed_one' => __( 'The item was not updated.', 'lms-gearbox' ), // rev30
				'lost_response'   => __( 'The site did not confirm whether this update started — its response was lost. Some items may already be changing. Check “Recent background updates” below before applying again.', 'lms-gearbox' ),
				'check_status'    => __( 'Check status', 'lms-gearbox' ),
				'checking'        => __( 'Checking…', 'lms-gearbox' ),
				'check_failed'    => __( 'Could not reach the site to check. Try “Check status” again in a moment.', 'lms-gearbox' ),
				'recent_title'    => __( 'Recent background updates', 'lms-gearbox' ),
				'recent_empty'    => __( 'No recent bulk updates.', 'lms-gearbox' ),
				'recent_failed'   => __( 'Could not load recent updates.', 'lms-gearbox' ),
				// rev37 (A4): items written whose History record is incomplete are never called "not updated".
				'item_noted'      => __( 'Updated (History record incomplete)', 'lms-gearbox' ),
				'show_details'    => __( 'Show details', 'lms-gearbox' ),
				'show_not_updated' => __( 'Show items not updated', 'lms-gearbox' ),
				/* translators: 1: failed items listed 2: failed items in total */
				'first_of_failed' => __( '(first %1$d of %2$d)', 'lms-gearbox' ),
				/* translators: 1: failed items listed 2: failed items in total */
				'showing_failed'  => __( 'Showing %1$d of the %2$d items not updated.', 'lms-gearbox' ),
				// rev37 (B3 follow-up): the preview request failed or got no answer.
				'preview_failed'  => __( 'The preview could not be loaded. Nothing was changed. Close this dialog and try again.', 'lms-gearbox' ),
				/* translators: %d: number of courses */
				'scope_carried_one'  => __( '%d course chosen on another editor is pre-selected here. Review it before applying.', 'lms-gearbox' ),
				/* translators: %d: number of courses */
				'scope_carried_many' => __( '%d courses chosen on another editor are pre-selected here. Review them before applying.', 'lms-gearbox' ),
				'clear_selection' => __( 'Clear selection', 'lms-gearbox' ),
				'leave_title'     => __( 'Unapplied changes', 'lms-gearbox' ),
				'leave_msg'       => __( 'You have chosen settings on this editor that have not been applied. Leave without applying them? Switching editors never saves or applies anything.', 'lms-gearbox' ),
				'leave_yes'       => __( 'Leave without applying', 'lms-gearbox' ),
				'leave_no'        => __( 'Stay on this editor', 'lms-gearbox' ),
				'saved'           => __( 'Settings saved.', 'lms-gearbox' ),
				'addon_enabled'   => __( 'Add-on enabled.', 'lms-gearbox' ),
				'addon_disabled'  => __( 'Add-on disabled.', 'lms-gearbox' ),
				'scanning'        => __( 'Scanning for orphans…', 'lms-gearbox' ),
				'deleting'        => __( 'Deleting…', 'lms-gearbox' ),
				'deleted'         => __( 'Deleted successfully.', 'lms-gearbox' ),
				'searching'       => __( 'Searching…', 'lms-gearbox' ),
				'delete_confirm'  => __( 'Are you sure you want to permanently delete these orphan posts? This cannot be undone.', 'lms-gearbox' ),
			),
		) );

		/**
		 * Let add-ons enqueue their own page-specific assets.
		 *
		 * Add-ons compare $hook against their own registered hook suffixes;
		 * Core also passes its suffix map for reference.
		 *
		 * @since 3.0.0
		 *
		 * @param string   $hook          Current admin page hook suffix.
		 * @param string[] $hook_suffixes Core's page key => hook suffix map.
		 */
		do_action( 'lmsgb_enqueue_assets', $hook, $this->hook_suffixes );
	}

	/**
	 * Display transient admin notices.
	 *
	 * @since 1.0.0
	 */
	public function display_notices() {
		$notice = get_transient( 'lmsgb_notice' );
		if ( $notice ) {
			$type    = isset( $notice['type'] ) ? sanitize_html_class( $notice['type'] ) : 'info';
			$message = isset( $notice['message'] ) ? $notice['message'] : '';

			if ( $message ) {
				printf(
					'<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
					esc_attr( $type ),
					esc_html( $message )
				);
			}
			delete_transient( 'lmsgb_notice' );
		}
	}
}
