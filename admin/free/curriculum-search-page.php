<?php
/**
 * FREE Curriculum Search page.
 *
 * Course-level search (title + content of courses). Deep search across
 * lessons/topics/quizzes/questions, regex, and find & replace live in
 * LMS Gearbox – Curriculum Inspector.
 *
 * Trap-7b note: inline script binds on DOMContentLoaded and reads lmsgb_ajax
 * inside the handler.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active_tab = 'curriculum-search';
?>
<div class="wrap lmsgb-wrap">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-search"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<div class="lmsgb-layout-main" style="margin-top:20px;">

		<div class="lmsgb-settings-header">
			<h2><?php esc_html_e( 'Curriculum Search', 'lms-gearbox' ); ?></h2>
			<p class="description">
				<?php
				// rev37 (WPORG-8): the add-on is named in the one style used everywhere (no "Pro").
				printf(
					/* translators: %s: add-on name, "LMS Gearbox – Curriculum Inspector" */
					esc_html__( 'Search across your courses by title and content. The free version searches courses; %s searches every lesson, topic, quiz and question.', 'lms-gearbox' ),
					esc_html( lmsgb_addon_name( 'audit' ) )
				);
				?>
			</p>
		</div>

		<?php // rev18: a working free tool gets no "This is part of … Pro" lock banner — only a note on what the add-on adds. ?>
		<p class="description lmsgb-free-upsell">
			<?php
			printf(
				/* translators: %s: add-on name, "LMS Gearbox – Curriculum Inspector" */
				esc_html__( 'Deep search across all curriculum types, regex matching and find & replace are part of %s.', 'lms-gearbox' ),
				'<strong>' . esc_html( lmsgb_addon_name( 'audit' ) ) . '</strong>'
			);
			echo ' <a href="' . esc_url( lmsgb_addon_url( 'audit' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn more', 'lms-gearbox' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'lms-gearbox' ) . '</span></a>';
			?>
		</p>

		<p>
			<input type="text" id="lmsgb-free-search-term" class="regular-text" placeholder="<?php esc_attr_e( 'Search courses…', 'lms-gearbox' ); ?>" aria-label="<?php esc_attr_e( 'Search courses', 'lms-gearbox' ); ?>" />
			<button type="button" id="lmsgb-free-search-btn" class="button button-primary">
				<span class="dashicons dashicons-search" style="margin-top:4px;"></span>
				<?php esc_html_e( 'Search', 'lms-gearbox' ); ?>
			</button>
			<span id="lmsgb-free-search-spinner" class="spinner" style="float:none;"></span>
		</p>

		<div id="lmsgb-free-search-result"></div>

		<?php // rev37 (B6, WPORG-G5): server-side paging instead of a 50-result cap. ?>
		<div id="lmsgb-free-search-pager" class="lmsgb-free-pager" hidden>
			<button type="button" class="button" id="lmsgb-free-search-prev"><?php esc_html_e( 'Previous page', 'lms-gearbox' ); ?></button>
			<span id="lmsgb-free-search-range" class="lmsgb-free-range" role="status" tabindex="-1"></span>
			<button type="button" class="button" id="lmsgb-free-search-next"><?php esc_html_e( 'Next page', 'lms-gearbox' ); ?></button>
		</div>

	</div>
</div>

<?php
// rev35 (L-2): the page script is an enqueued file (printed in the footer), not an inline block.
// rev37 (WPORG-4): prefixed script handle.
wp_enqueue_script( 'lmsgb-free-curriculum-search', LMSGB_PLUGIN_URL . 'admin/free/js/free-curriculum-search.js', array( 'lmsgb-admin-js' ), LMSGB_VERSION, true );
// rev37 (B6, WPORG-G5): translatable strings for the paged results.
wp_localize_script(
	'lmsgb-free-curriculum-search',
	'lmsgbFreeSearch',
	array(
		'enterTerm' => __( 'Enter a search term.', 'lms-gearbox' ),
		'course'    => __( 'Course', 'lms-gearbox' ),
		/* translators: %s: search term */
		'noMatch'   => __( 'No matching courses for “%s”.', 'lms-gearbox' ),
		/* translators: 1: first result number, 2: last result number, 3: total number of matching courses */
		'range'     => __( 'Showing %1$s–%2$s of %3$s matching courses', 'lms-gearbox' ),
		'error'     => __( 'Error.', 'lms-gearbox' ),
		'failed'    => __( 'Request failed.', 'lms-gearbox' ),
	)
);
?>
