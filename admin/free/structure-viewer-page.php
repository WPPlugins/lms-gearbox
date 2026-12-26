<?php
/**
 * FREE Structure Viewer page.
 *
 * Course-level read-only list with audit flags. The full hierarchy expansion,
 * Q&A, audit flags, export and duplicate detection live in LMS Gearbox – Curriculum Inspector.
 *
 * Trap-7b note: the inline script binds on DOMContentLoaded and reads the
 * footer-localized lmsgb_ajax object INSIDE the click handler (defined by click
 * time), never gating the bind on it being present at parse time.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active_tab = 'structure-audit';
?>
<div class="wrap lmsgb-wrap">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-visibility"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<div class="lmsgb-layout-main" style="margin-top:20px;">

		<div class="lmsgb-settings-header">
			<h2><?php esc_html_e( 'Structure Viewer', 'lms-gearbox' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'A read-only, course-level overview with audit flags. See every course at a glance and spot the ones that need attention.', 'lms-gearbox' ); ?>
			</p>
		</div>

		<?php // rev18: a working free tool gets no "This is part of … Pro" lock banner — only a note on what the add-on adds. ?>
		<p class="description lmsgb-free-upsell">
			<?php
			printf(
				/* translators: %s: add-on name, "LMS Gearbox – Curriculum Inspector" */
				esc_html__( 'Full lesson/topic/quiz expansion, audit flags, exports and duplicate detection are part of %s.', 'lms-gearbox' ),
				'<strong>' . esc_html( lmsgb_addon_name( 'audit' ) ) . '</strong>'
			);
			echo ' <a href="' . esc_url( lmsgb_addon_url( 'audit' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn more', 'lms-gearbox' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'lms-gearbox' ) . '</span></a>';
			?>
		</p>

		<p>
			<button type="button" id="lmsgb-free-structure-btn" class="button button-primary">
				<span class="dashicons dashicons-update" style="margin-top:4px;"></span>
				<?php esc_html_e( 'Load Course Structure', 'lms-gearbox' ); ?>
			</button>
			<span id="lmsgb-free-structure-spinner" class="spinner" style="float:none;"></span>
		</p>

		<div id="lmsgb-free-structure-result"></div>

	</div>
</div>

<?php
// rev35 (L-2): the page script is an enqueued file (printed in the footer), not an inline block.
// rev37 (WPORG-4): prefixed script handle.
wp_enqueue_script( 'lmsgb-free-structure-viewer', LMSGB_PLUGIN_URL . 'admin/free/js/free-structure-viewer.js', array( 'lmsgb-admin-js' ), LMSGB_VERSION, true );
?>
