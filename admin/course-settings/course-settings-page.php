<?php
/**
 * Course Settings bulk-editor page.
 *
 * @since 1.1.0
 * @since 3.0.8 Fixed layout, cleaned includes.
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// rev37 (WPORG-10): template variables carry the lmsgb_ prefix (Plugin Check); course-checklist.php and settings-fields.php read them. $active_tab keeps its name (tab-navigation.php, add-ons).

$lmsgb_courses      = lmsgb_get_all_courses();
$lmsgb_settings_map = lmsgb_get_course_settings_fields();
$active_tab         = 'course';
?>

<div class="wrap lmsgb-wrap">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-book"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<?php
	/**
	 * Before the Courses editor form (plugins add their own controls here).
	 *
	 * @since 1.1.0
	 *
	 * @param string $post_type 'course'.
	 */
	do_action( 'lmsgb_bulk_editor_before_form', 'course' );
	?>

	<?php if ( function_exists( 'lmsgb_addon_active' ) && ! lmsgb_addon_active( 'bulk' ) ) : ?>
		<div class="lmsgb-addon-note lmsgb-addon-note-wide">
			<span class="dashicons dashicons-info-outline" aria-hidden="true"></span>
			<?php
			printf(
				/* translators: %s: Curriculum Controls add-on name */
				esc_html__( 'The optional add-on %s adds bulk editing of Lessons, Topics and Quizzes, and more course settings (Progression, Access Expiration, Seats Limit, Prerequisites, Points-based Access).', 'lms-gearbox' ),
				'<strong>' . esc_html( lmsgb_addon_name( 'bulk' ) ) . '</strong>'
			);
			?>
			<a href="<?php echo esc_url( lmsgb_addon_url( 'bulk' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Learn more', 'lms-gearbox' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'lms-gearbox' ); ?></span></a>
		</div>
	<?php endif; ?>

	<div id="lmsgb-response" class="lmsgb-response" style="display:none;"></div>

	<div id="lmsgb-progress-wrap" class="lmsgb-progress-wrap">
		<div class="lmsgb-progress-bar-outer">
			<div id="lmsgb-progress-bar" class="lmsgb-progress-bar-inner"></div>
		</div>
		<p id="lmsgb-progress-text" class="lmsgb-progress-text"></p>
	</div>

	<form id="lmsgb-bulk-form" method="post" novalidate><?php /* rev35h: the server checks every value and shows a message; browser checks on collapsed fields blocked Apply silently */ ?>
		<input type="hidden" name="lmsgb_post_type" value="course" />

		<div class="lmsgb-layout">
			<div class="lmsgb-layout-sidebar">
				<?php include LMSGB_PLUGIN_DIR . 'admin/partials/course-checklist.php'; ?>
			</div>

			<div class="lmsgb-layout-main">
				<div class="lmsgb-settings-header">
					<h2><?php esc_html_e( 'Course Settings', 'lms-gearbox' ); ?></h2>
					<p class="description"><?php esc_html_e( 'Check the box on the left to include a setting. Only enabled settings will be applied.', 'lms-gearbox' ); ?></p>
				</div>

				<?php
				require_once LMSGB_PLUGIN_DIR . 'admin/partials/field-renderer.php';
				foreach ( $lmsgb_settings_map as $lmsgb_section_key => $lmsgb_section ) {
					include LMSGB_PLUGIN_DIR . 'admin/partials/settings-fields.php';
				}

				?>

				<div class="lmsgb-submit-bar">
					<button type="submit" id="lmsgb-submit-btn" class="button button-primary button-hero">
						<span class="dashicons dashicons-update"></span>
						<?php esc_html_e( 'Apply Settings', 'lms-gearbox' ); ?>
					</button>
					<span id="lmsgb-spinner" class="spinner" style="float:none;"></span>
				</div>
			</div>
		</div>

	</form>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/preview-modal.php'; ?>

</div>
