<?php
/**
 * Free view-tool AJAX handlers.
 *
 * UNIQUE handler names (lmsgb_free_*) so they can never collide with the
 * Structure & Audit add-on's handlers — both may be registered in the same
 * request lifecycle depending on load order, and a name clash would fatal.
 *
 * Loaded only by Core.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'wp_ajax_lmsgb_free_orphan_counts', 'lmsgb_free_orphan_counts' );
add_action( 'wp_ajax_lmsgb_free_structure', 'lmsgb_free_structure' );
add_action( 'wp_ajax_lmsgb_free_curriculum_search', 'lmsgb_free_curriculum_search' );
add_action( 'wp_ajax_lmsgb_free_orphan_list', 'lmsgb_free_orphan_list' ); // rev37 (WPORG-G5): read-only orphan list.

/**
 * Return orphan totals by type.
 *
 * @since 4.1.0
 */
function lmsgb_free_orphan_counts() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );
	if ( ! lmsgb_user_can_access( 'lmsgb-orphan-detector' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	// rev37 (F1): a fresh scan, kept for the list's pages so both show the same scan.
	wp_send_json_success( lmsgb_free_orphan_counts_of( lmsgb_free_orphan_scan( true ) ) );
}

/**
 * Return one page of the orphaned items the user may edit, read-only (rev37).
 *
 * The totals by type come from the same scan as the list, so they always
 * agree. Only items the user may edit are counted or listed.
 *
 * rev37 (F1): the site is scanned once per "Scan" click (POST scan=1); other
 * pages and type changes read the IDs kept by lmsgb_free_orphan_scan(), and
 * each shown row is checked again so nothing stale is shown.
 *
 * @since 1.1.0
 */
function lmsgb_free_orphan_list() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );
	if ( ! lmsgb_user_can_access( 'lmsgb-orphan-detector' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	$types = array( 'all', 'lessons', 'topics', 'quizzes', 'questions' );
	$type  = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'all';
	if ( ! in_array( $type, $types, true ) ) {
		wp_send_json_error( array( 'message' => __( 'Unknown content type.', 'lms-gearbox' ) ), 400 );
	}
	$page     = isset( $_POST['paged'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_POST['paged'] ) ) ) : 1; // Negative or non-numeric: page 1.
	$per_page = 25;
	$rescan   = isset( $_POST['scan'] ) && '1' === sanitize_key( wp_unslash( $_POST['scan'] ) ); // rev37 (F1): only the Scan button rescans.

	// rev37 (WPORG-G5): the free tool lists the items it finds (read-only), not only totals.
	$ids    = lmsgb_free_orphan_scan( $rescan ); // Already by type, then title.
	$counts = lmsgb_free_orphan_counts_of( $ids );

	$groups = 'all' === $type ? array( 'lessons', 'topics', 'quizzes', 'questions' ) : array( $type );
	$total  = 0;
	foreach ( $groups as $key ) {
		$total += count( $ids[ $key ] );
	}
	$pages = max( 1, (int) ceil( $total / $per_page ) );
	$page  = min( $page, $pages );

	// The rows of this page: (ID, type key) pairs, in list order.
	$slice  = array();
	$offset = ( $page - 1 ) * $per_page;
	foreach ( $groups as $key ) {
		$n = count( $ids[ $key ] );
		if ( $offset >= $n ) {
			$offset -= $n;
			continue;
		}
		foreach ( array_slice( $ids[ $key ], $offset, $per_page - count( $slice ) ) as $id ) {
			$slice[] = array( (int) $id, $key );
		}
		$offset = 0;
		if ( count( $slice ) >= $per_page ) {
			break;
		}
	}

	// rev37 (F1): the IDs may be up to 10 minutes old. Show a row only if the post
	// still exists, is still of its type and status range, and the user may still edit it.
	$post_types = array(
		'lessons'   => 'sfwd-lessons',
		'topics'    => 'sfwd-topic',
		'quizzes'   => 'sfwd-quiz',
		'questions' => 'sfwd-question',
	);
	$statuses   = array( 'publish', 'future', 'draft', 'pending', 'private' );
	_prime_post_caches( array_column( $slice, 0 ), false, true );
	$items = array();
	foreach ( $slice as $row ) {
		$id   = $row[0];
		$key  = $row[1];
		$post = get_post( $id );
		if ( ! $post || $post_types[ $key ] !== $post->post_type || ! in_array( $post->post_status, $statuses, true ) || ! current_user_can( 'edit_post', $id ) ) {
			continue;
		}
		$pto     = get_post_type_object( $post->post_type );
		$items[] = array(
			'id'       => (int) $id,
			'title'    => lmsgb_plain_title( $id ), // Plain text; the page escapes it.
			'type'     => $pto ? (string) $pto->labels->singular_name : (string) $post->post_type,
			'status'   => lmsgb_status_label( $post->post_status ),
			'modified' => (string) wp_date( (string) get_option( 'date_format' ), (int) get_post_modified_time( 'U', true, $post ) ),
			'edit'     => (string) get_edit_post_link( $id, '' ),
		);
	}

	wp_send_json_success( array(
		'counts'   => $counts,
		'items'    => $items,
		'type'     => $type,
		'total'    => $total,
		'page'     => $page,
		'pages'    => $pages,
		'per_page' => $per_page,
	) );
}

/**
 * Totals by type for an orphan scan (rev37, F1).
 *
 * @since 1.1.0
 *
 * @param array $ids Result of lmsgb_free_orphan_scan().
 * @return array{lessons:int,topics:int,quizzes:int,questions:int,total:int}
 */
function lmsgb_free_orphan_counts_of( $ids ) {
	$counts = array();
	foreach ( array( 'lessons', 'topics', 'quizzes', 'questions' ) as $key ) {
		$counts[ $key ] = count( $ids[ $key ] );
	}
	$counts['total'] = $counts['lessons'] + $counts['topics'] + $counts['quizzes'] + $counts['questions'];
	return $counts;
}

/**
 * The current user's orphan scan, by type and then title (rev37, F1).
 *
 * A scan of a large site is slow, so its result is kept for 10 minutes in a
 * transient for this user only (lmsgb_free_orphans_{user ID}; not autoloaded;
 * removed by the opt-in uninstall clean-up with the other lmsgb_ transients).
 * Paging and type changes read it; a missing or expired copy is rebuilt once.
 * Results with more than 20,000 items (about 140 KB) are not kept: then
 * every page scans again, as before rev37.
 *
 * @since 1.1.0
 *
 * @param bool $rescan Scan now even if a kept result exists.
 * @return array{lessons:int[],topics:int[],quizzes:int[],questions:int[]}
 */
function lmsgb_free_orphan_scan( $rescan ) {
	$uid  = get_current_user_id();
	$key  = 'lmsgb_free_orphans_' . $uid;
	$keys = array( 'lessons', 'topics', 'quizzes', 'questions' );
	if ( ! $rescan && $uid ) {
		$kept = get_transient( $key );
		if ( is_array( $kept ) && isset( $kept['user'], $kept['ids'] ) && (int) $kept['user'] === $uid && is_array( $kept['ids'] ) ) {
			$ids = array();
			foreach ( $keys as $k ) {
				$list      = isset( $kept['ids'][ $k ] ) ? (string) $kept['ids'][ $k ] : '';
				$ids[ $k ] = '' === $list ? array() : array_map( 'intval', explode( ',', $list ) );
			}
			return $ids;
		}
	}

	$ids    = lmsgb_free_orphan_ids();
	$packed = array();
	$total  = 0;
	foreach ( $keys as $k ) {
		$ids[ $k ]    = lmsgb_free_sort_by_title( $ids[ $k ] );
		$packed[ $k ] = implode( ',', $ids[ $k ] ); // About 7 bytes per item.
		$total       += count( $ids[ $k ] );
	}
	if ( $uid && $total <= 20000 ) {
		$kept = array(
			'user' => $uid,
			'ids'  => $packed,
		);
		set_transient( $key, $kept, 10 * MINUTE_IN_SECONDS );
	} else {
		delete_transient( $key );
	}
	return $ids;
}

/**
 * Sort post IDs by title (natural, case-insensitive), then ID (rev37, F1).
 *
 * Reads only ID and title, 1,000 posts per query, instead of loading every post.
 *
 * @since 1.1.0
 *
 * @param int[] $ids Post IDs.
 * @return int[]
 */
function lmsgb_free_sort_by_title( $ids ) {
	global $wpdb;
	$titles = array();
	foreach ( array_chunk( $ids, 1000 ) as $chunk ) {
		$in = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE ID IN ( {$in} )", $chunk ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is placeholders only.
			$titles[ (int) $r->ID ] = (string) $r->post_title;
		}
	}
	$by_title = function ( $a, $b ) use ( $titles ) {
		$c = strnatcasecmp( isset( $titles[ $a ] ) ? $titles[ $a ] : '', isset( $titles[ $b ] ) ? $titles[ $b ] : '' );
		return 0 !== $c ? $c : $a - $b;
	};
	usort( $ids, $by_title );
	return $ids;
}

/**
 * Return the course-level structure list with audit flags.
 *
 * @since 4.1.0
 */
function lmsgb_free_structure() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );
	if ( ! lmsgb_user_can_access( 'lmsgb-structure-audit' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	$courses = get_posts( array(
		'post_type'      => 'sfwd-courses',
		'posts_per_page' => -1,
		'post_status'    => array( 'publish', 'future', 'draft', 'pending', 'private' ) /* rev35d: scheduled items too */,
		'orderby'        => 'title',
		'order'          => 'ASC',
	) );

	$rows = array();
	foreach ( $courses as $course ) {
		if ( ! current_user_can( 'edit_post', $course->ID ) ) {
			continue; // R9: object-level authorization before anything is listed or counted.
		}
		$step_count = 0;
		if ( function_exists( 'learndash_course_get_steps_by_type' ) ) {
			foreach ( array( 'sfwd-lessons', 'sfwd-topic', 'sfwd-quiz' ) as $step_type ) {
				$step_count += count( (array) learndash_course_get_steps_by_type( $course->ID, $step_type ) );
			}
		}

		$rows[] = array(
			'id'        => $course->ID,
			'title'     => lmsgb_plain_title( $course->ID ), // rev35g: plain text; the page escapes it once.
			'edit'      => get_edit_post_link( $course->ID, '' ),
			'status'    => lmsgb_status_label( get_post_status( $course->ID ) ), // rev35d: "Published", "Draft"…
			'steps'     => $step_count,
			'flags'     => lmsgb_get_course_flags( $course->ID ),
		);
	}

	wp_send_json_success( array(
		'courses' => $rows,
		'total'   => count( $rows ),
	) );
}

/**
 * Course-level curriculum search (title + content of courses only).
 *
 * @since 4.1.0
 * @since 1.1.0 Paged on the server; only courses the user may edit are counted.
 */
function lmsgb_free_curriculum_search() {
	check_ajax_referer( 'lmsgb_ajax_nonce', 'nonce' );
	if ( ! lmsgb_user_can_access( 'lmsgb-curriculum-search' ) ) {
		wp_send_json_error( array( 'message' => __( 'Unauthorized.', 'lms-gearbox' ) ), 403 );
	}

	$term = isset( $_POST['term'] ) ? sanitize_text_field( wp_unslash( $_POST['term'] ) ) : '';
	if ( '' === $term ) {
		wp_send_json_error( array( 'message' => __( 'Enter a search term.', 'lms-gearbox' ) ) );
	}
	$page     = isset( $_POST['paged'] ) ? max( 1, (int) sanitize_text_field( wp_unslash( $_POST['paged'] ) ) ) : 1; // Negative or non-numeric: page 1.
	$per_page = 25;

	// rev37 (B6, WPORG-G5): real paging, no result cap; the "may edit" rule is part of
	// the query (lmsgb_free_search_where), so totals and pages are right for non-admins.
	$args = array(
		'post_type'              => 'sfwd-courses',
		'post_status'            => array( 'publish', 'future', 'draft', 'pending', 'private' ) /* rev35d: scheduled items too */,
		's'                      => $term,
		'posts_per_page'         => $per_page,
		'paged'                  => $page,
		'fields'                 => 'ids',
		'ignore_sticky_posts'    => true,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
		'lmsgb_free_editable'    => true,
	);
	add_filter( 'posts_where', 'lmsgb_free_search_where', 10, 2 );
	add_filter( 'posts_orderby', 'lmsgb_free_search_orderby', 10, 2 );
	$query = new WP_Query( $args );
	if ( ! $query->posts && $page > 1 ) {
		// Past the end (the results changed since the last page was shown): show the last page.
		$args['paged'] = 1;
		$query         = new WP_Query( $args );
		$page          = max( 1, (int) $query->max_num_pages );
		if ( $page > 1 ) {
			$args['paged'] = $page;
			$query         = new WP_Query( $args );
		}
	}
	$total = (int) $query->found_posts;
	$pages = max( 1, (int) $query->max_num_pages );
	remove_filter( 'posts_where', 'lmsgb_free_search_where', 10 );
	remove_filter( 'posts_orderby', 'lmsgb_free_search_orderby', 10 );

	$ids = array_map( 'intval', (array) $query->posts );
	_prime_post_caches( $ids, false, false );

	$rows = array();
	foreach ( $ids as $id ) {
		if ( ! current_user_can( 'edit_post', $id ) ) {
			continue; // R9: defence in depth; the query already left these out.
		}
		$rows[] = array(
			'id'    => $id,
			'title' => lmsgb_plain_title( $id ), // rev35g: plain text; the page escapes it once.
			'edit'  => get_edit_post_link( $id, '' ),
		);
	}

	wp_send_json_success( array(
		'results'  => $rows,
		'count'    => count( $rows ),
		'matched'  => $total,
		'term'     => $term,
		'page'     => $page,
		'pages'    => $pages,
		'per_page' => $per_page,
	) );
}

/**
 * SQL condition: courses the current user may edit, by WordPress's own
 * edit_post rule for a post type with mapped capabilities (rev37, B6).
 *
 * Own posts: draft/pending/private need edit_posts, published/scheduled need
 * edit_published_posts. Other users' posts need edit_others_posts, plus
 * edit_published_posts when published/scheduled, or edit_private_posts when private.
 *
 * @since 1.1.0
 *
 * @param string $post_type Post type.
 * @return string " AND ( … )" clause.
 */
function lmsgb_free_editable_where( $post_type ) {
	global $wpdb;
	$pto = get_post_type_object( $post_type );
	$uid = get_current_user_id();
	if ( ! $pto || ! $uid ) {
		return ' AND 1 = 0';
	}
	$cap       = $pto->cap;
	$published = current_user_can( $cap->edit_published_posts );
	$own       = current_user_can( $cap->edit_posts ) ? array( 'draft', 'pending', 'private' ) : array();
	$others    = array();
	if ( $published ) {
		$own[] = 'publish';
		$own[] = 'future';
	}
	if ( current_user_can( $cap->edit_others_posts ) ) {
		$others = array( 'draft', 'pending' );
		if ( $published ) {
			$others[] = 'publish';
			$others[] = 'future';
		}
		if ( current_user_can( $cap->edit_private_posts ) ) {
			$others[] = 'private';
		}
	}

	$parts = array();
	if ( $own ) {
		$in      = implode( ', ', array_fill( 0, count( $own ), '%s' ) );
		$parts[] = $wpdb->prepare( "( {$wpdb->posts}.post_author = %d AND {$wpdb->posts}.post_status IN ( {$in} ) )", array_merge( array( $uid ), $own ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is placeholders only.
	}
	if ( $others ) {
		$in      = implode( ', ', array_fill( 0, count( $others ), '%s' ) );
		$parts[] = $wpdb->prepare( "{$wpdb->posts}.post_status IN ( {$in} )", $others ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is placeholders only.
	}
	return $parts ? ' AND ( ' . implode( ' OR ', $parts ) . ' )' : ' AND 1 = 0';
}

/**
 * posts_where: limit the free course search to courses the user may edit (rev37, B6).
 *
 * @since 1.1.0
 *
 * @param string   $where SQL WHERE.
 * @param WP_Query $query Query.
 * @return string
 */
function lmsgb_free_search_where( $where, $query ) {
	if ( true !== $query->get( 'lmsgb_free_editable' ) ) {
		return $where;
	}
	return $where . lmsgb_free_editable_where( 'sfwd-courses' );
}

/**
 * posts_orderby: add the post ID as a final tie-break, so pages never repeat
 * or skip courses with the same date (rev37, B6).
 *
 * @since 1.1.0
 *
 * @param string   $orderby SQL ORDER BY.
 * @param WP_Query $query   Query.
 * @return string
 */
function lmsgb_free_search_orderby( $orderby, $query ) {
	global $wpdb;
	if ( true !== $query->get( 'lmsgb_free_editable' ) ) {
		return $orderby;
	}
	return ( '' === trim( (string) $orderby ) ? '' : $orderby . ', ' ) . "{$wpdb->posts}.ID DESC";
}
