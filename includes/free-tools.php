<?php
/**
 * Free view tools — Structure Viewer, Orphan counts, Curriculum search.
 *
 * These are the free "see it" teasers. They register their pages ONLY when the
 * Structure & Audit add-on is inactive; when S&A is active it owns the same
 * three slugs and routes them to its full renderers, so Core stands down.
 *
 * This file also holds the shared free logic (orphan counts + course audit
 * flags) used by the renderers and their AJAX handlers.
 *
 * @since 4.1.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*--------------------------------------------------------------
 * REGISTRATION (only when Structure & Audit is NOT active)
 *--------------------------------------------------------------*/

add_action( 'plugins_loaded', function () {
	// If the Structure & Audit add-on is active, it owns these three pages.
	if ( function_exists( 'lmsgb_addon_active' ) && lmsgb_addon_active( 'audit' ) ) {
		return;
	}

	// Register the three visible subpages — SAME keys/slugs the add-on uses.
	add_filter( 'lmsgb_register_subpages', function ( $pages ) {
		$pages['structure-audit']   = array( 'slug' => 'lmsgb-structure-audit',   'title' => __( 'Structure Viewer', 'lms-gearbox' ) );
		$pages['orphan-detector']   = array( 'slug' => 'lmsgb-orphan-detector',   'title' => __( 'Orphan Detector', 'lms-gearbox' ) );
		$pages['curriculum-search'] = array( 'slug' => 'lmsgb-curriculum-search', 'title' => __( 'Curriculum Search', 'lms-gearbox' ) );
		return $pages;
	} );

	// Route the three slugs to Core's free renderer pages.
	add_filter( 'lmsgb_register_pages', function ( $map ) {
		$map['lmsgb-structure-audit']   = LMSGB_PLUGIN_DIR . 'admin/free/structure-viewer-page.php';
		$map['lmsgb-orphan-detector']   = LMSGB_PLUGIN_DIR . 'admin/free/orphan-counts-page.php';
		$map['lmsgb-curriculum-search'] = LMSGB_PLUGIN_DIR . 'admin/free/curriculum-search-page.php';
		return $map;
	} );
}, 25 ); // After add-ons boot at plugins_loaded priority 20.

/*--------------------------------------------------------------
 * FREE LOGIC — shared by renderers and AJAX
 *--------------------------------------------------------------*/

if ( ! function_exists( 'lmsgb_count_orphans' ) ) :
	/**
	 * Count orphaned items by type: lessons/topics/quizzes not in any course,
	 * and questions whose parent quiz is gone.
	 *
	 * @since 4.1.0
	 * @since 1.1.0 Counts the list lmsgb_free_orphan_ids() returns, so the free
	 *              totals and the free item list always agree.
	 *
	 * @return array{lessons:int,topics:int,quizzes:int,questions:int,total:int}
	 */
	function lmsgb_count_orphans() {
		// rev37 (WPORG-G5): one scan feeds both the totals and the item list.
		$ids    = lmsgb_free_orphan_ids();
		$counts = array();
		foreach ( $ids as $key => $list ) {
			$counts[ $key ] = count( $list );
		}
		$counts['total'] = $counts['lessons'] + $counts['topics'] + $counts['quizzes'] + $counts['questions'];
		return $counts;
	}
endif;

/**
 * IDs of one post type in the given statuses, read in bounded chunks (rev37).
 *
 * @since 1.1.0
 *
 * @param string   $post_type Post type.
 * @param string[] $statuses  Post statuses.
 * @return int[] Post IDs, ascending.
 */
function lmsgb_free_ids_by_type( $post_type, $statuses ) {
	global $wpdb;
	$ids   = array();
	$last  = 0;
	$chunk = 1000;
	$in    = implode( ', ', array_fill( 0, count( $statuses ), '%s' ) );
	do {
		// rev37 (WPORG-G5): a paged loop instead of one unbounded posts_per_page => -1 query.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ( {$in} ) AND ID > %d ORDER BY ID ASC LIMIT %d", array_merge( array( $post_type ), array_values( $statuses ), array( $last, $chunk ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in is placeholders only.
		foreach ( $rows as $id ) {
			$ids[] = (int) $id;
		}
		$last = $rows ? (int) end( $rows ) : $last;
	} while ( count( $rows ) === $chunk );
	return $ids;
}

/**
 * Orphaned items the current user may edit, by type (rev37).
 *
 * The definition is the one the free counts have always used:
 * - a lesson, topic or quiz is an orphan when it is in no course's builder
 *   steps (any course status, Trash included), has no shared-steps link
 *   (ld_course_{ID} meta) to an existing course, and its legacy course_id is
 *   0 or points to a post that no longer exists;
 * - a question is an orphan when no existing quiz uses it
 *   (lmsgb_question_is_orphan()).
 * Items the user cannot edit are neither listed nor counted.
 *
 * rev37 (F1): the links are read with a few chunked SQL queries instead of
 * loading every course's steps through LearnDash (about 20,000 queries and
 * 300 MB at 5,000 courses). LearnDash is still asked, item for item as
 * before, about the few courses whose stored steps or course_id meta name an
 * item that would otherwise be an orphan; for every other course LearnDash's
 * answer cannot change the result (see lmsgb_free_member_courses()).
 *
 * @since 1.1.0
 *
 * @return array{lessons:int[],topics:int[],quizzes:int[],questions:int[]}
 */
function lmsgb_free_orphan_ids() {
	global $wpdb;
	$statuses = array( 'publish', 'future', 'draft', 'pending', 'private' ); // rev35d: scheduled items too.
	$out      = array(
		'lessons'   => array(),
		'topics'    => array(),
		'quizzes'   => array(),
		'questions' => array(),
	);
	$type_map = array(
		'lessons' => 'sfwd-lessons',
		'topics'  => 'sfwd-topic',
		'quizzes' => 'sfwd-quiz',
	);

	// rev37 (F1): pass 1, one meta query per 1,000 items. An item linked to an
	// existing course (ld_course_{ID} meta to a course, or a legacy course_id to
	// an existing post) is never an orphan, whatever the builder says.
	$rest     = array(); // pid => type key: not linked, so an orphan unless a course's steps hold it.
	$cid_refs = array(); // pid => every course_id value (LearnDash's legacy steps match any of them).
	$types    = array(); // post ID => post type, for every ID referenced by the meta read here.
	foreach ( $type_map as $key => $pt ) {
		foreach ( array_chunk( lmsgb_free_ids_by_type( $pt, $statuses ), 1000 ) as $chunk ) {
			$in     = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ( {$in} ) AND ( meta_key = %s OR meta_key LIKE %s ) ORDER BY meta_id ASC", array_merge( $chunk, array( 'course_id', $wpdb->esc_like( 'ld_course_' ) . '%' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is placeholders only.
			$links  = array(); // pid => ld_course_{ID} IDs.
			$legacy = array(); // pid => first course_id, as get_post_meta( $pid, 'course_id', true ) reads it.
			foreach ( $rows as $r ) {
				$pid = (int) $r->post_id;
				$mk  = (string) $r->meta_key;
				if ( 'course_id' === $mk ) {
					$val = (int) maybe_unserialize( $r->meta_value );
					if ( ! isset( $legacy[ $pid ] ) ) {
						$legacy[ $pid ] = $val;
					}
					if ( $val ) {
						$cid_refs[ $pid ][] = $val;
						if ( ! isset( $types[ $val ] ) ) {
							$types[ $val ] = '';
						}
					}
				} elseif ( 0 === strpos( $mk, 'ld_course_' ) ) {
					// Same rule as lmsgb_step_has_course_link(): ld_course_{ID} meta.
					$lcid = (int) substr( $mk, strlen( 'ld_course_' ) );
					if ( $lcid ) {
						$links[ $pid ][] = $lcid;
						if ( ! isset( $types[ $lcid ] ) ) {
							$types[ $lcid ] = '';
						}
					}
				}
			}
			unset( $rows );
			lmsgb_free_post_types( $types );
			foreach ( $chunk as $pid ) {
				foreach ( isset( $links[ $pid ] ) ? $links[ $pid ] : array() as $lcid ) {
					if ( 'sfwd-courses' === $types[ $lcid ] ) {
						unset( $cid_refs[ $pid ] );
						continue 2; // rev35d: a shared course step of an existing course.
					}
				}
				$cid = isset( $legacy[ $pid ] ) ? $legacy[ $pid ] : 0;
				if ( 0 === $cid || false === $types[ $cid ] ) {
					$rest[ $pid ] = $key; // Legacy course_id is 0 or points to a post that no longer exists.
				} else {
					unset( $cid_refs[ $pid ] );
				}
			}
		}
	}

	// rev37 (F1): pass 2, ask LearnDash only about the courses that could hold
	// one of the remaining items. A scheduled course, or one in Trash (it can be
	// restored), still owns its steps (rev35d).
	if ( $rest && function_exists( 'learndash_course_get_steps_by_type' ) ) {
		foreach ( lmsgb_free_member_courses( $rest, $cid_refs, array_merge( $statuses, array( 'trash' ) ) ) as $cid ) {
			foreach ( array( 'sfwd-lessons', 'sfwd-topic', 'sfwd-quiz' ) as $step_type ) {
				foreach ( (array) learndash_course_get_steps_by_type( $cid, $step_type ) as $sid ) {
					unset( $rest[ (int) $sid ] ); // In a course's builder steps: not an orphan.
				}
			}
		}
	}

	// Pass 3: list and count only items this user may edit (R9).
	foreach ( array_chunk( array_keys( $rest ), 200, false ) as $chunk ) {
		_prime_post_caches( $chunk, false, true );
		foreach ( $chunk as $pid ) {
			if ( current_user_can( 'edit_post', $pid ) ) {
				$out[ $rest[ $pid ] ][] = (int) $pid;
			}
		}
	}

	// Questions: orphan if no existing quiz uses it (rev35, H-1).
	$candidates = array();
	foreach ( lmsgb_free_ids_by_type( 'sfwd-question', $statuses ) as $qid ) {
		if ( lmsgb_question_is_orphan( $qid ) ) {
			$candidates[] = $qid;
		}
	}
	foreach ( array_chunk( $candidates, 200 ) as $chunk ) {
		_prime_post_caches( $chunk, false, false );
		foreach ( $chunk as $qid ) {
			if ( current_user_can( 'edit_post', $qid ) ) {
				$out['questions'][] = $qid; // R9.
			}
		}
	}

	return $out;
}

/**
 * Fill a post ID => post type map with one query per 1,000 unknown IDs (rev37, F1).
 *
 * Entries already known are kept; IDs with no post become false.
 *
 * @since 1.1.0
 *
 * @param array $types Post ID => post type ('' = not looked up yet). Passed by reference.
 */
function lmsgb_free_post_types( &$types ) {
	global $wpdb;
	$todo = array();
	foreach ( $types as $id => $t ) {
		if ( '' === $t ) {
			$todo[]       = (int) $id;
			$types[ $id ] = false;
		}
	}
	foreach ( array_chunk( $todo, 1000 ) as $chunk ) {
		$in = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_type FROM {$wpdb->posts} WHERE ID IN ( {$in} )", $chunk ) ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is placeholders only.
			$types[ (int) $r->ID ] = (string) $r->post_type;
		}
	}
}

/**
 * Courses whose LearnDash steps could hold one of the given items (rev37, F1).
 *
 * LearnDash builds a course's steps from its stored ld_course_steps meta and
 * only removes entries from it, or, when that is empty, turned off or stale,
 * from the steps' course_id meta. So a course can hold an item only when its
 * stored steps name the item's ID, or the item's course_id meta names the
 * course. Every other course is skipped; the caller asks LearnDash about the
 * courses returned here, so the result is the one LearnDash gives.
 * The stored steps are read 200 courses per query and dropped after use.
 *
 * @since 1.1.0
 *
 * @param array    $items    Item ID => anything.
 * @param array    $cid_refs Item ID => course_id meta values.
 * @param string[] $statuses Course statuses to consider.
 * @return int[] Course IDs, ascending.
 */
function lmsgb_free_member_courses( $items, $cid_refs, $statuses ) {
	global $wpdb;
	$courses = lmsgb_free_ids_by_type( 'sfwd-courses', $statuses );
	$found   = array();
	$is      = array_flip( $courses );
	foreach ( $cid_refs as $pid => $refs ) {
		if ( isset( $items[ $pid ] ) ) {
			foreach ( $refs as $cid ) {
				if ( isset( $is[ $cid ] ) ) {
					$found[ $cid ] = true;
				}
			}
		}
	}
	foreach ( array_chunk( $courses, 200 ) as $chunk ) {
		$in   = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND post_id IN ( {$in} )", array_merge( array( 'ld_course_steps' ), $chunk ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is placeholders only.
		foreach ( $rows as $r ) {
			$cid = (int) $r->post_id;
			if ( ! isset( $found[ $cid ] ) && lmsgb_free_steps_name_any( maybe_unserialize( $r->meta_value ), $items ) ) {
				$found[ $cid ] = true;
			}
		}
		unset( $rows );
	}
	$found = array_map( 'intval', array_keys( $found ) );
	sort( $found );
	return $found;
}

/**
 * Does a stored course steps value name any of the given IDs, as a key or a value, at any depth? (rev37, F1)
 *
 * @since 1.1.0
 *
 * @param mixed $node  Stored steps (or part of them).
 * @param array $items Item ID => anything.
 * @return bool
 */
function lmsgb_free_steps_name_any( $node, $items ) {
	if ( ! is_array( $node ) ) {
		return is_numeric( $node ) && isset( $items[ (int) $node ] );
	}
	foreach ( $node as $k => $v ) {
		if ( ( is_int( $k ) && isset( $items[ $k ] ) ) || lmsgb_free_steps_name_any( $v, $items ) ) {
			return true;
		}
	}
	return false;
}

if ( ! function_exists( 'lmsgb_get_course_flags' ) ) :
	/**
	 * Compute read-only audit flags for a single course.
	 *
	 * @since 4.1.0
	 *
	 * @param int $course_id Course post ID.
	 * @return array List of flag arrays: array( 'label' => ..., 'type' => 'warn'|'info' ).
	 */
	function lmsgb_get_course_flags( $course_id ) {
		$flags = array();

		// No featured image.
		if ( ! has_post_thumbnail( $course_id ) ) {
			$flags[] = array( 'label' => __( 'No Image', 'lms-gearbox' ), 'type' => 'info' );
		}

		// Count steps (lessons/topics/quizzes) in this course.
		$step_count = 0;
		if ( function_exists( 'learndash_course_get_steps_by_type' ) ) {
			foreach ( array( 'sfwd-lessons', 'sfwd-topic', 'sfwd-quiz' ) as $step_type ) {
				$step_count += count( (array) learndash_course_get_steps_by_type( $course_id, $step_type ) );
			}
		}
		if ( 0 === $step_count ) {
			$flags[] = array( 'label' => __( 'Empty', 'lms-gearbox' ), 'type' => 'warn' );
		}

		// No content in the course post itself.
		$post = get_post( $course_id );
		if ( $post && '' === trim( wp_strip_all_tags( (string) $post->post_content ) ) ) {
			$flags[] = array( 'label' => __( 'No Content', 'lms-gearbox' ), 'type' => 'info' );
		}

		// No certificate assigned.
		$cert = function_exists( 'learndash_get_setting' ) ? learndash_get_setting( $course_id, 'certificate' ) : get_post_meta( $course_id, 'certificate', true );
		if ( empty( $cert ) ) {
			$flags[] = array( 'label' => __( 'No Certificate', 'lms-gearbox' ), 'type' => 'info' );
		}

		return $flags;
	}
endif;
