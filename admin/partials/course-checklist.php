<?php
/**
 * Reusable partial: Course checklist sidebar.
 *
 * Expects $lmsgb_courses (WP_Post[]) to be defined before inclusion.
 *
 * @since 1.0.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
// rev37 (WPORG-10): template variables carry the lmsgb_ prefix (Plugin Check). Expects $lmsgb_courses.

// rev35d: never list (or count) a course WordPress does not show this user —
// another user's private or draft course.
$lmsgb_courses = array_values( array_filter( (array) $lmsgb_courses, function ( $lmsgb_c ) {
	return current_user_can( 'read_post', $lmsgb_c->ID );
} ) );
?>
<div class="lmsgb-course-panel">
	<div class="lmsgb-course-panel-header">
		<h3><?php esc_html_e( 'Select Courses', 'lms-gearbox' ); ?></h3>
	</div>

	<!-- Search -->
	<div class="lmsgb-course-search-wrap">
		<input
			type="text"
			id="lmsgb-course-search"
			class="lmsgb-course-search"
			placeholder="<?php esc_attr_e( 'Search courses…', 'lms-gearbox' ); ?>"
			autocomplete="off"
			aria-label="<?php esc_attr_e( 'Search courses', 'lms-gearbox' ); ?>"
		/>
	</div>

	<!-- Category / Group filter (#6) -->
	<?php
	$lmsgb_ld_cats = get_terms( array( 'taxonomy' => 'ld_course_category', 'hide_empty' => false, 'orderby' => 'name' ) );
	if ( is_wp_error( $lmsgb_ld_cats ) ) {
		$lmsgb_ld_cats = array();
	}

	// Auto-detect title prefixes for grouping (e.g., AD101 → "AD").
	$lmsgb_prefixes = array();
	foreach ( $lmsgb_courses as $lmsgb_c ) {
		if ( preg_match( '/^([A-Z]{2,4})\d/i', $lmsgb_c->post_title, $m ) ) {
			$lmsgb_prefix = strtoupper( $m[1] );
			if ( ! isset( $lmsgb_prefixes[ $lmsgb_prefix ] ) ) {
				$lmsgb_prefixes[ $lmsgb_prefix ] = 0;
			}
			$lmsgb_prefixes[ $lmsgb_prefix ]++;
		}
	}
	// Only show prefixes with 2+ courses.
	$lmsgb_prefixes = array_filter( $lmsgb_prefixes, function ( $lmsgb_cnt ) { return $lmsgb_cnt >= 2; } );
	ksort( $lmsgb_prefixes );
	?>
	<?php if ( ! empty( $lmsgb_ld_cats ) || ! empty( $lmsgb_prefixes ) ) : ?>
	<div class="lmsgb-course-cat-filter">
		<select id="lmsgb-course-cat-filter" aria-label="<?php esc_attr_e( 'Filter courses by category', 'lms-gearbox' ); ?>">
			<option value=""><?php esc_html_e( 'All Courses', 'lms-gearbox' ); ?></option>
			<?php if ( ! empty( $lmsgb_ld_cats ) ) : ?>
				<optgroup label="<?php esc_attr_e( 'Categories', 'lms-gearbox' ); ?>">
				<?php foreach ( $lmsgb_ld_cats as $cat ) : ?>
					<option value="cat:<?php echo esc_attr( $cat->slug ); ?>"><?php echo esc_html( $cat->name ); ?> (<?php echo esc_html( $cat->count ); ?>)</option>
				<?php endforeach; ?>
				</optgroup>
			<?php endif; ?>
			<?php if ( ! empty( $lmsgb_prefixes ) ) : ?>
				<optgroup label="<?php esc_attr_e( 'Title Prefix', 'lms-gearbox' ); ?>">
				<?php foreach ( $lmsgb_prefixes as $lmsgb_pfx => $lmsgb_cnt ) : ?>
					<option value="pfx:<?php echo esc_attr( $lmsgb_pfx ); ?>"><?php echo esc_html( $lmsgb_pfx ); ?> (<?php echo esc_html( $lmsgb_cnt ); ?>)</option>
				<?php endforeach; ?>
				</optgroup>
			<?php endif; ?>
		</select>
	</div>
	<?php endif; ?>

	<!-- Select All / Unselect All -->
	<div class="lmsgb-course-actions">
		<label class="lmsgb-select-all-label">
			<input type="checkbox" id="lmsgb-select-all-courses" />
			<strong><?php esc_html_e( 'Select All', 'lms-gearbox' ); ?></strong>
		</label>
		<button type="button" id="lmsgb-show-selected" class="button button-small lmsgb-show-sel-btn"><?php esc_html_e( 'Show Selected', 'lms-gearbox' ); ?></button>
		<span class="lmsgb-course-count">
			<?php
			printf(
				/* translators: %d: number of courses */
				esc_html__( '%d courses', 'lms-gearbox' ),
				count( $lmsgb_courses )
			);
			?>
		</span>
	</div>

	<!-- Course list -->
	<ul class="lmsgb-course-list" id="lmsgb-course-list">
		<?php if ( empty( $lmsgb_courses ) ) : ?>
			<li class="lmsgb-no-courses"><?php esc_html_e( 'No courses found.', 'lms-gearbox' ); ?></li>
		<?php else : ?>
			<?php foreach ( $lmsgb_courses as $lmsgb_course ) :
				$lmsgb_cat_slugs = wp_get_post_terms( $lmsgb_course->ID, 'ld_course_category', array( 'fields' => 'slugs' ) );
				$lmsgb_cat_str   = is_array( $lmsgb_cat_slugs ) ? implode( ',', $lmsgb_cat_slugs ) : '';
				$lmsgb_title_pfx = '';
				if ( preg_match( '/^([A-Z]{2,4})\d/i', $lmsgb_course->post_title, $m ) ) {
					$lmsgb_title_pfx = strtoupper( $m[1] );
				}
				// rev37 (B7): lowercase accented capitals too (strtolower is ASCII-only), so a lowercase search matches "École".
				$lmsgb_title_lc = function_exists( 'mb_strtolower' ) ? mb_strtolower( $lmsgb_course->post_title, 'UTF-8' ) : strtolower( $lmsgb_course->post_title );
			?>
				<li class="lmsgb-course-item" data-title="<?php echo esc_attr( $lmsgb_title_lc ); ?>" data-cats="<?php echo esc_attr( $lmsgb_cat_str ); ?>" data-prefix="<?php echo esc_attr( $lmsgb_title_pfx ); ?>">
					<label>
						<input
							type="checkbox"
							name="course_ids[]"
							value="<?php echo esc_attr( $lmsgb_course->ID ); ?>"
							class="lmsgb-course-checkbox"
						/>
						<span class="lmsgb-course-title"><?php echo esc_html( '' !== trim( $lmsgb_course->post_title ) ? $lmsgb_course->post_title : __( '(no title)', 'lms-gearbox' ) ); /* rev35h */ ?></span>
						<?php if ( 'publish' !== $lmsgb_course->post_status ) : // rev35d ?>
							<span class="lmsgb-course-status">— <?php $lmsgb_so = get_post_status_object( $lmsgb_course->post_status ); echo esc_html( $lmsgb_so ? (string) $lmsgb_so->label : (string) $lmsgb_course->post_status ); ?></span>
						<?php endif; ?>
						<span class="lmsgb-course-id">(ID: <?php echo esc_html( $lmsgb_course->ID ); ?>)</span>
					</label>
				</li>
			<?php endforeach; ?>
		<?php endif; ?>
	</ul>

	<!-- Selected count -->
	<div class="lmsgb-course-panel-footer">
		<span id="lmsgb-selected-count">0</span>
		<?php esc_html_e( 'selected', 'lms-gearbox' ); ?>
	</div>
</div>
