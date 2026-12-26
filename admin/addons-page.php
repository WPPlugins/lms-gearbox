<?php
/**
 * Add-ons page: what the optional add-ons add, and whether each one is
 * installed here. Static and local: no remote request is made to render it.
 * The add-ons are separate plugins sold on lmsgearbox.com.
 *
 * @since 1.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once LMSGB_PLUGIN_DIR . 'admin/dashboard-data.php';

$active_tab = 'lmsgb-addons'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- read by the tab partial.

$lmsgb_states = array(
	'active'   => __( 'Active on this site', 'lms-gearbox' ),
	'blocked'  => __( 'Active, not running', 'lms-gearbox' ),
	'inactive' => __( 'Installed, inactive', 'lms-gearbox' ),
	'missing'  => __( 'Not installed', 'lms-gearbox' ),
);
?>
<div class="wrap lmsgb-wrap lmsgb-addons">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-admin-plugins" aria-hidden="true"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<div class="lmsgb-card" style="margin-top:16px;">
		<div class="lmsgb-card-header">
			<h2><?php esc_html_e( 'Included in LMS Gearbox (free)', 'lms-gearbox' ); ?></h2>
		</div>
		<div class="lmsgb-card-body">
			<ul style="list-style:disc;margin-left:18px;">
				<li><?php esc_html_e( 'Bulk Settings for Courses: apply course settings to many courses at once.', 'lms-gearbox' ); ?></li>
				<li><?php esc_html_e( 'Structure Viewer, Orphan counts and Curriculum Search.', 'lms-gearbox' ); ?></li>
				<li><?php esc_html_e( 'Activity Log: who changed which LearnDash item, when, and what changed.', 'lms-gearbox' ); ?></li>
			</ul>
		</div>
	</div>

	<div class="lmsgb-card">
		<div class="lmsgb-card-header">
			<h2><?php esc_html_e( 'Optional add-ons', 'lms-gearbox' ); ?></h2>
		</div>
		<div class="lmsgb-card-body">
			<p class="description"><?php esc_html_e( 'Each add-on is a separate plugin, sold on lmsgearbox.com. Once installed and activated, it adds its own tools and settings.', 'lms-gearbox' ); ?></p>
			<div class="lmsgb-addon-info-grid">
				<?php foreach ( lmsgb_dash_addons() as $lmsgb_key => $lmsgb_def ) : ?>
					<?php
					$lmsgb_install = lmsgb_dash_install_state( $lmsgb_key, $lmsgb_def );
					$lmsgb_f       = lmsgb_addon_features( $lmsgb_key );
					?>
					<div class="lmsgb-addon-info-item" data-addon="<?php echo esc_attr( $lmsgb_key ); ?>" data-state="<?php echo esc_attr( $lmsgb_install['state'] ); ?>">
						<h3><?php echo esc_html( $lmsgb_def['name'] ); ?></h3>
						<p><strong><?php echo esc_html( $lmsgb_states[ $lmsgb_install['state'] ] ); ?></strong><?php echo '' !== $lmsgb_install['version'] ? esc_html( ' · v' . $lmsgb_install['version'] ) : ''; ?></p>
						<ul>
							<?php foreach ( array_merge( $lmsgb_f['tools'], $lmsgb_f['settings'] ) as $lmsgb_line ) : ?>
								<li><?php echo esc_html( $lmsgb_line ); ?></li>
							<?php endforeach; ?>
						</ul>
						<a class="button" href="<?php echo esc_url( lmsgb_addon_url( $lmsgb_key ) ); ?>" target="_blank" rel="noopener noreferrer"><?php
							/* translators: %s: add-on name */
							echo esc_html( sprintf( __( 'Learn about %s', 'lms-gearbox' ), $lmsgb_def['name'] ) );
						?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'lms-gearbox' ); ?></span></a>
					</div>
				<?php endforeach; ?>
			</div>
		</div>
	</div>

</div>
