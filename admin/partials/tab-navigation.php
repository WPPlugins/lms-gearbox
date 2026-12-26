<?php
/**
 * Reusable partial: Tab navigation bar (Core).
 *
 * Builds the tab list dynamically from the pages add-ons register, so tabs
 * appear only for active add-ons and the bar degrades cleanly when an add-on
 * is missing. Expects $active_tab to be set before inclusion.
 *
 * Order: Dashboard -> visible subpages -> hidden (tab-only) pages -> Settings.
 *
 * @since 2.0.0
 * @since 4.0.0 Rewritten to build from lmsgb_register_subpages / _hidden_pages.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// rev37 (WPORG-10): own variables carry the lmsgb_ prefix (Plugin Check). $active_tab keeps its name: add-on pages set it before including this file.

if ( ! isset( $active_tab ) ) {
	$active_tab = '';
}

/*
 * Pages may set $active_tab to a short key ('settings', 'course') or to the
 * full slug ('lmsgb-settings', 'lmsgb-bulk-editor'). Normalise short keys for
 * Core's own pages so the right tab highlights either way.
 */
$lmsgb_active_aliases = array(
	'dashboard'         => 'lms-gearbox',
	'settings'          => 'lmsgb-settings',
	'licenses'          => 'lmsgb-licenses',
	'course'            => 'lmsgb-bulk-editor',
	'lesson'            => 'lmsgb-lesson-settings',
	'topic'             => 'lmsgb-topic-settings',
	'quiz'              => 'lmsgb-quiz-settings',
	'structure-audit'   => 'lmsgb-structure-audit',
	'orphan-detector'   => 'lmsgb-orphan-detector',
	'curriculum-search' => 'lmsgb-curriculum-search',
	'history'           => 'lmsgb-history',
	'activity-logs'     => 'lmsgb-activity-logs',
);
if ( isset( $lmsgb_active_aliases[ $active_tab ] ) ) {
	$active_tab = $lmsgb_active_aliases[ $active_tab ];
}

/*
 * Known slug => icon map. Anything not listed falls back to a generic icon.
 */
$lmsgb_tab_icons = array(
	'lms-gearbox'             => 'dashicons-dashboard',
	'lmsgb-bulk-editor'       => 'dashicons-book',
	'lmsgb-lesson-settings'   => 'dashicons-media-text',
	'lmsgb-topic-settings'    => 'dashicons-editor-ol',
	'lmsgb-quiz-settings'     => 'dashicons-welcome-learn-more',
	'lmsgb-structure-audit'   => 'dashicons-visibility',
	'lmsgb-orphan-detector'   => 'dashicons-warning',
	'lmsgb-curriculum-search' => 'dashicons-search',
	'lmsgb-history'           => 'dashicons-backup',
	'lmsgb-activity-logs'     => 'dashicons-clipboard',
	'lmsgb-settings'          => 'dashicons-admin-generic',
	'lmsgb-licenses'          => 'dashicons-admin-network',
);

$lmsgb_tabs = array();

// 1. Dashboard (Core, always first).
$lmsgb_tabs['lms-gearbox'] = array(
	'url'   => admin_url( 'admin.php?page=lms-gearbox' ),
	'label' => __( 'Dashboard', 'lms-gearbox' ),
	'icon'  => $lmsgb_tab_icons['lms-gearbox'],
);

// 2. Visible add-on subpages.
$lmsgb_visible = apply_filters( 'lmsgb_register_subpages', array() );
foreach ( $lmsgb_visible as $page ) {
	if ( empty( $page['slug'] ) ) {
		continue;
	}
	$lmsgb_slug                = $page['slug'];
	$lmsgb_tabs[ $lmsgb_slug ] = array(
		'url'   => admin_url( 'admin.php?page=' . $lmsgb_slug ),
		'label' => isset( $page['title'] ) ? $page['title'] : $lmsgb_slug,
		'icon'  => isset( $lmsgb_tab_icons[ $lmsgb_slug ] ) ? $lmsgb_tab_icons[ $lmsgb_slug ] : 'dashicons-admin-generic',
	);
}

// 3. Hidden (tab-only) add-on pages.
$lmsgb_hidden = apply_filters( 'lmsgb_register_hidden_pages', array() );
foreach ( $lmsgb_hidden as $page ) {
	if ( empty( $page['slug'] ) ) {
		continue;
	}
	$lmsgb_slug = $page['slug'];
	if ( isset( $lmsgb_tabs[ $lmsgb_slug ] ) ) {
		continue;
	}
	$lmsgb_tabs[ $lmsgb_slug ] = array(
		'url'   => admin_url( 'admin.php?page=' . $lmsgb_slug ),
		'label' => isset( $page['title'] ) ? $page['title'] : $lmsgb_slug,
		'icon'  => isset( $lmsgb_tab_icons[ $lmsgb_slug ] ) ? $lmsgb_tab_icons[ $lmsgb_slug ] : 'dashicons-admin-generic',
	);
}

// 4. Administrator-only pages other plugins add (1.1.0; e.g. Licenses).
foreach ( (array) apply_filters( 'lmsgb_register_admin_pages', array() ) as $page ) {
	if ( empty( $page['slug'] ) || isset( $lmsgb_tabs[ $page['slug'] ] ) ) {
		continue;
	}
	$lmsgb_slug                = (string) $page['slug'];
	$lmsgb_tabs[ $lmsgb_slug ] = array(
		'url'   => admin_url( 'admin.php?page=' . $lmsgb_slug ),
		'label' => isset( $page['title'] ) ? $page['title'] : $lmsgb_slug,
		'icon'  => isset( $lmsgb_tab_icons[ $lmsgb_slug ] ) ? $lmsgb_tab_icons[ $lmsgb_slug ] : 'dashicons-admin-generic',
	);
}

// 5. Settings (Core, always last).
$lmsgb_tabs['lmsgb-settings'] = array(
	'url'   => admin_url( 'admin.php?page=lmsgb-settings' ),
	'label' => __( 'Settings', 'lms-gearbox' ),
	'icon'  => $lmsgb_tab_icons['lmsgb-settings'],
);

/**
 * Filter the assembled tab list. Add-ons can reorder or inject tabs.
 *
 * @since 3.0.0
 *
 * @param array $lmsgb_tabs slug => array( url, label, icon ).
 */
$lmsgb_tabs = apply_filters( 'lmsgb_register_tabs', $lmsgb_tabs );

// Only show tabs this user may open (central access policy).
foreach ( $lmsgb_tabs as $lmsgb_tab_slug => $lmsgb_tab ) {
	if ( 'separator' !== $lmsgb_tab && ! lmsgb_user_can_access( $lmsgb_tab_slug ) ) {
		unset( $lmsgb_tabs[ $lmsgb_tab_slug ] );
	}
}

// rev35c: the bulk editors sit right after the Dashboard, as "Bulk Settings"
// does in the admin menu (the Lessons/Topics/Quizzes editors are tab-only
// pages and were listed after the other tools for users without Courses).
if ( function_exists( 'lmsgb_bulk_editor_slugs' ) ) {
	$lmsgb_bulk_tabs = array();
	foreach ( lmsgb_bulk_editor_slugs() as $lmsgb_bslug ) {
		if ( isset( $lmsgb_tabs[ $lmsgb_bslug ] ) ) {
			$lmsgb_bulk_tabs[ $lmsgb_bslug ] = $lmsgb_tabs[ $lmsgb_bslug ];
			unset( $lmsgb_tabs[ $lmsgb_bslug ] );
		}
	}
	if ( $lmsgb_bulk_tabs ) {
		$lmsgb_head = isset( $lmsgb_tabs['lms-gearbox'] ) ? array( 'lms-gearbox' => $lmsgb_tabs['lms-gearbox'] ) : array();
		unset( $lmsgb_tabs['lms-gearbox'] );
		$lmsgb_tabs = $lmsgb_head + $lmsgb_bulk_tabs + $lmsgb_tabs;
	}
}

/*
 * One "Bulk Settings" tool (since 4.2.5). The four bulk editors are collapsed
 * into a single tool tab (placed where the first editor sat) that opens the
 * first editor this user may use; on an editor page a second row shows the
 * editors themselves in the fixed order Courses | Lessons | Topics | Quizzes.
 * Only registered (active) and permitted editors appear, so with Core alone
 * the row holds just the free Courses editor. These are ordinary links to
 * separate pages: switching editors never saves or applies anything.
 */
$lmsgb_editor_labels = array(
	'lmsgb-bulk-editor'     => __( 'Courses', 'lms-gearbox' ),
	'lmsgb-lesson-settings' => __( 'Lessons', 'lms-gearbox' ),
	'lmsgb-topic-settings'  => __( 'Topics', 'lms-gearbox' ),
	'lmsgb-quiz-settings'   => __( 'Quizzes', 'lms-gearbox' ),
);
$lmsgb_editor_tabs = array();
foreach ( lmsgb_bulk_editor_slugs() as $lmsgb_editor_slug ) {
	if ( isset( $lmsgb_tabs[ $lmsgb_editor_slug ] ) && 'separator' !== $lmsgb_tabs[ $lmsgb_editor_slug ] ) {
		$lmsgb_editor_tabs[ $lmsgb_editor_slug ] = array(
			'url'   => $lmsgb_tabs[ $lmsgb_editor_slug ]['url'],
			'label' => $lmsgb_editor_labels[ $lmsgb_editor_slug ],
			'icon'  => $lmsgb_tabs[ $lmsgb_editor_slug ]['icon'],
		);
	}
}
$lmsgb_on_editor = in_array( $active_tab, lmsgb_bulk_editor_slugs(), true );
$lmsgb_collapsed = array();
foreach ( $lmsgb_tabs as $lmsgb_tab_slug => $lmsgb_tab ) {
	if ( in_array( $lmsgb_tab_slug, lmsgb_bulk_editor_slugs(), true ) ) {
		if ( ! isset( $lmsgb_collapsed['lmsgb-bulk-settings'] ) && $lmsgb_editor_tabs ) {
			$lmsgb_first_editor                    = reset( $lmsgb_editor_tabs );
			$lmsgb_collapsed['lmsgb-bulk-settings'] = array(
				'url'   => $lmsgb_first_editor['url'],
				'label' => __( 'Bulk Settings', 'lms-gearbox' ),
				'icon'  => 'dashicons-book',
			);
		}
		continue;
	}
	$lmsgb_collapsed[ $lmsgb_tab_slug ] = $lmsgb_tab;
}
$lmsgb_tabs = $lmsgb_collapsed;
$lmsgb_active_tool = $lmsgb_on_editor ? 'lmsgb-bulk-settings' : $active_tab;
?>
<nav class="lmsgb-tabs" aria-label="<?php esc_attr_e( 'LMS Gearbox tools', 'lms-gearbox' ); ?>">
	<?php foreach ( $lmsgb_tabs as $lmsgb_tab_key => $tab ) : ?>
		<?php if ( 'separator' === $tab ) : ?>
			<span class="lmsgb-tab-sep"></span>
		<?php else : ?>
			<a href="<?php echo esc_url( $tab['url'] ); ?>"
			   class="lmsgb-tab <?php echo ( $lmsgb_active_tool === $lmsgb_tab_key ) ? 'lmsgb-tab-active' : ''; ?>"<?php echo ( $lmsgb_active_tool === $lmsgb_tab_key ) ? ' aria-current="' . ( $lmsgb_on_editor ? 'true' : 'page' ) . '"' : ''; ?>>
				<span class="dashicons <?php echo esc_attr( $tab['icon'] ); ?>" aria-hidden="true"></span>
				<?php echo esc_html( $tab['label'] ); ?>
			</a>
		<?php endif; ?>
	<?php endforeach; ?>
</nav>
<?php if ( $lmsgb_on_editor && $lmsgb_editor_tabs ) : ?>
<nav class="lmsgb-subtabs" aria-label="<?php esc_attr_e( 'Bulk Settings editors', 'lms-gearbox' ); ?>">
	<?php foreach ( $lmsgb_editor_tabs as $lmsgb_sub_key => $lmsgb_sub ) : ?>
		<a href="<?php echo esc_url( $lmsgb_sub['url'] ); ?>"
		   class="lmsgb-subtab <?php echo ( $active_tab === $lmsgb_sub_key ) ? 'lmsgb-subtab-active' : ''; ?>"<?php echo ( $active_tab === $lmsgb_sub_key ) ? ' aria-current="page"' : ''; ?>>
			<span class="dashicons <?php echo esc_attr( $lmsgb_sub['icon'] ); ?>" aria-hidden="true"></span>
			<?php echo esc_html( $lmsgb_sub['label'] ); ?>
		</a>
	<?php endforeach; ?>
</nav>
<?php endif; ?>
