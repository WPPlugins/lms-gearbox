<?php
/**
 * FREE Orphan Detector page.
 *
 * Scan, totals by type and a read-only, paged list of the items (rev37).
 * Move-to-Trash with restore and the empty-quiz review live in the
 * Curriculum Inspector add-on.
 *
 * Trap-7b note: inline script binds on DOMContentLoaded and reads lmsgb_ajax
 * inside the click handler.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$active_tab = 'orphan-detector';
?>
<div class="wrap lmsgb-wrap">

	<h1 class="lmsgb-page-title">
		<span class="dashicons dashicons-warning"></span>
		<?php esc_html_e( 'LMS Gearbox', 'lms-gearbox' ); ?>
	</h1>

	<?php include LMSGB_PLUGIN_DIR . 'admin/partials/tab-navigation.php'; ?>

	<div class="lmsgb-layout-main" style="margin-top:20px;">

		<div class="lmsgb-settings-header">
			<h2><?php esc_html_e( 'Orphan Detector', 'lms-gearbox' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Find lessons, topics, quizzes and questions that no longer belong to a live course. The scan lists each item with a link to edit it; it changes nothing.', 'lms-gearbox' ); // rev37 (WPORG-G5): the free tool lists the items. ?>
			</p>
		</div>

		<?php // rev18: a working free tool gets no "This is part of … Pro" lock banner — only a note on what the add-on adds. ?>
		<p class="description lmsgb-free-upsell">
			<?php
			printf(
				/* translators: %s: add-on name, "LMS Gearbox – Curriculum Inspector" */
				esc_html__( '%s adds moving items to Trash (with restore) and an empty-quiz review.', 'lms-gearbox' ), // rev37 (WPORG-G5): the list itself is free.
				'<strong>' . esc_html( lmsgb_addon_name( 'audit' ) ) . '</strong>'
			);
			echo ' <a href="' . esc_url( lmsgb_addon_url( 'audit' ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Learn more', 'lms-gearbox' ) . '<span class="screen-reader-text"> ' . esc_html__( '(opens in a new tab)', 'lms-gearbox' ) . '</span></a>';
			?>
		</p>

		<p>
			<button type="button" id="lmsgb-free-orphan-btn" class="button button-primary">
				<span class="dashicons dashicons-search" style="margin-top:4px;"></span>
				<?php esc_html_e( 'Scan for Orphans', 'lms-gearbox' ); ?>
			</button>
			<span id="lmsgb-free-orphan-spinner" class="spinner" style="float:none;"></span>
		</p>

		<div id="lmsgb-free-orphan-result"></div>

		<?php // rev37 (WPORG-G5): read-only list of the orphaned items, paged on the server. ?>
		<div id="lmsgb-free-orphan-list" class="lmsgb-free-list" hidden>
			<p>
				<label for="lmsgb-free-orphan-type"><?php esc_html_e( 'Show', 'lms-gearbox' ); ?></label>
				<select id="lmsgb-free-orphan-type">
					<option value="all"><?php esc_html_e( 'All types', 'lms-gearbox' ); ?></option>
					<option value="lessons"><?php esc_html_e( 'Lessons', 'lms-gearbox' ); ?></option>
					<option value="topics"><?php esc_html_e( 'Topics', 'lms-gearbox' ); ?></option>
					<option value="quizzes"><?php esc_html_e( 'Quizzes', 'lms-gearbox' ); ?></option>
					<option value="questions"><?php esc_html_e( 'Questions', 'lms-gearbox' ); ?></option>
				</select>
			</p>
			<table class="widefat striped lmsgb-free-list-table">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Title', 'lms-gearbox' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Type', 'lms-gearbox' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'lms-gearbox' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Last modified', 'lms-gearbox' ); ?></th>
						<th scope="col"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'lms-gearbox' ); ?></span></th>
					</tr>
				</thead>
				<tbody id="lmsgb-free-orphan-rows"></tbody>
			</table>
			<div class="lmsgb-free-pager">
				<button type="button" class="button" id="lmsgb-free-orphan-prev"><?php esc_html_e( 'Previous page', 'lms-gearbox' ); ?></button>
				<span id="lmsgb-free-orphan-range" class="lmsgb-free-range" role="status" tabindex="-1"></span>
				<button type="button" class="button" id="lmsgb-free-orphan-next"><?php esc_html_e( 'Next page', 'lms-gearbox' ); ?></button>
			</div>
		</div>

	</div>
</div>

<?php
// rev35 (L-2): the page script is an enqueued file (printed in the footer), not an inline block.
// rev37 (WPORG-4): prefixed script handle.
wp_enqueue_script( 'lmsgb-free-orphan-counts', LMSGB_PLUGIN_URL . 'admin/free/js/free-orphan-counts.js', array( 'lmsgb-admin-js' ), LMSGB_VERSION, true );
// rev37 (WPORG-G5): translatable strings for the orphan list.
wp_localize_script(
	'lmsgb-free-orphan-counts',
	'lmsgbFreeOrphans',
	array(
		'action'   => 'lmsgb_free_orphan_list',
		'types'    => array(
			'lessons'   => __( 'Lessons', 'lms-gearbox' ),
			'topics'    => __( 'Topics', 'lms-gearbox' ),
			'quizzes'   => __( 'Quizzes', 'lms-gearbox' ),
			'questions' => __( 'Questions', 'lms-gearbox' ),
		),
		'type'     => __( 'Type', 'lms-gearbox' ),
		'orphans'  => __( 'Orphans', 'lms-gearbox' ),
		'total'    => __( 'Total', 'lms-gearbox' ),
		'hint'     => __( 'Orphaned content can confuse reporting and clutter your library.', 'lms-gearbox' ),
		'none'     => __( 'No orphans found. Nice and tidy!', 'lms-gearbox' ),
		'noneType' => __( 'No orphans of this type.', 'lms-gearbox' ),
		'edit'     => __( 'Edit', 'lms-gearbox' ),
		/* translators: %s: item title */
		'editItem' => __( 'Edit “%s”', 'lms-gearbox' ),
		/* translators: 1: first item number, 2: last item number, 3: total number of items */
		'range'    => __( 'Showing %1$s–%2$s of %3$s', 'lms-gearbox' ),
		'error'    => __( 'Error.', 'lms-gearbox' ),
		'failed'   => __( 'Request failed.', 'lms-gearbox' ),
	)
);
?>
