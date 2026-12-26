<?php
/**
 * Shared helper / data-getter functions for LMS Gearbox Core.
 *
 * Core ships ONLY the shared data getters used by every add-on. The paid
 * bulk apply engine and field definitions live in the Bulk Settings add-on.
 *
 * @since 4.0.0
 * @package LMSGB
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*--------------------------------------------------------------
 * 1. COURSE & STEP QUERIES
 *--------------------------------------------------------------*/

/**
 * Get all published LearnDash courses.
 *
 * @since 1.0.0
 *
 * @return WP_Post[] Array of course post objects.
 */
function lmsgb_get_all_courses() {
	return get_posts( array(
		'post_type'      => 'sfwd-courses',
		'post_status'    => lmsgb_course_statuses(), // rev35d: courses being built (drafts …) too, as LearnDash's course list.
		'posts_per_page' => -1,
		'orderby'        => 'title',
		'order'          => 'ASC',
	) );
}

/**
 * Courses WordPress shows the current user (rev35d): "All courses" never
 * includes — or counts — another user's private or draft course.
 *
 * @since 1.0.1
 *
 * @return WP_Post[]
 */
function lmsgb_get_visible_courses() {
	return array_values( array_filter( lmsgb_get_all_courses(), function ( $c ) {
		return current_user_can( 'read_post', $c->ID );
	} ) );
}

/**
 * Course statuses the tools list (rev35d): every status LearnDash's course
 * list shows except Trash.
 *
 * @since 1.0.1
 *
 * @return string[]
 */
function lmsgb_course_statuses() {
	return array( 'publish', 'future', 'draft', 'pending', 'private' );
}

/**
 * Get all quiz IDs belonging to one or more courses.
 *
 * @since 1.0.0
 *
 * @param int[] $course_ids Course IDs. Empty = all courses.
 * @return int[] Unique quiz post IDs.
 */
function lmsgb_get_quiz_ids_for_courses( $course_ids = array() ) {
	if ( empty( $course_ids ) ) {
		$courses    = lmsgb_get_all_courses();
		$course_ids = wp_list_pluck( $courses, 'ID' );
	}

	$quiz_ids = array();

	foreach ( $course_ids as $course_id ) {
		$course_id = absint( $course_id );

		// Course-level quizzes.
		$course_quizzes = learndash_get_course_quiz_list( $course_id );
		if ( ! empty( $course_quizzes ) ) {
			foreach ( $course_quizzes as $quiz ) {
				$quiz_ids[] = absint( $quiz['post']->ID );
			}
		}

		// Lessons → quizzes + topics → quizzes.
		$lessons = learndash_get_course_lessons_list( $course_id, null, array( 'num' => 0 ) );
		if ( ! empty( $lessons ) ) {
			foreach ( $lessons as $lesson ) {
				$lesson_id = absint( $lesson['post']->ID );

				$lesson_quizzes = learndash_get_lesson_quiz_list( $lesson_id, null, $course_id );
				if ( ! empty( $lesson_quizzes ) ) {
					foreach ( $lesson_quizzes as $quiz ) {
						$quiz_ids[] = absint( $quiz['post']->ID );
					}
				}

				$topics = learndash_get_topic_list( $lesson_id, $course_id );
				if ( ! empty( $topics ) ) {
					foreach ( $topics as $topic ) {
						$topic_id      = absint( $topic->ID );
						$topic_quizzes = learndash_get_lesson_quiz_list( $topic_id, null, $course_id );
						if ( ! empty( $topic_quizzes ) ) {
							foreach ( $topic_quizzes as $quiz ) {
								$quiz_ids[] = absint( $quiz['post']->ID );
							}
						}
					}
				}
			}
		}
	}

	return array_unique( $quiz_ids );
}

/**
 * Get all lesson IDs belonging to one or more courses.
 *
 * @since 2.1.0
 *
 * @param int[] $course_ids Course IDs. Empty = all courses.
 * @return int[] Unique lesson post IDs.
 */
function lmsgb_get_lesson_ids_for_courses( $course_ids = array() ) {
	if ( empty( $course_ids ) ) {
		$courses    = lmsgb_get_all_courses();
		$course_ids = wp_list_pluck( $courses, 'ID' );
	}

	$lesson_ids = array();

	foreach ( $course_ids as $course_id ) {
		$course_id = absint( $course_id );
		$lessons   = learndash_get_course_lessons_list( $course_id, null, array( 'num' => 0 ) );

		if ( ! empty( $lessons ) ) {
			foreach ( $lessons as $lesson ) {
				$lesson_ids[] = absint( $lesson['post']->ID );
			}
		}
	}

	return array_unique( $lesson_ids );
}

/**
 * Get all topic IDs belonging to one or more courses.
 *
 * @since 2.1.0
 *
 * @param int[] $course_ids Course IDs. Empty = all courses.
 * @return int[] Unique topic post IDs.
 */
function lmsgb_get_topic_ids_for_courses( $course_ids = array() ) {
	if ( empty( $course_ids ) ) {
		$courses    = lmsgb_get_all_courses();
		$course_ids = wp_list_pluck( $courses, 'ID' );
	}

	$topic_ids = array();

	foreach ( $course_ids as $course_id ) {
		$course_id = absint( $course_id );
		$lessons   = learndash_get_course_lessons_list( $course_id, null, array( 'num' => 0 ) );

		if ( ! empty( $lessons ) ) {
			foreach ( $lessons as $lesson ) {
				$lesson_id = absint( $lesson['post']->ID );
				$topics    = learndash_get_topic_list( $lesson_id, $course_id );

				if ( ! empty( $topics ) ) {
					foreach ( $topics as $topic ) {
						$topic_ids[] = absint( $topic->ID );
					}
				}
			}
		}
	}

	return array_unique( $topic_ids );
}

/*--------------------------------------------------------------
 * 2. SHARED INPUT SANITIZER
 *--------------------------------------------------------------*/

if ( ! function_exists( 'lmsgb_plain_url_ok' ) ) {
	/**
	 * Is this a plain link that stays a plain link however often HTML entities
	 * in it are decoded (rev37, F7)? Same rule as the Curriculum Inspector's
	 * lmsgb_replace_video_url_ok(): the value and every entity-decoded form
	 * must have no < > " ' ` [ ], no whitespace, control or invisible
	 * characters, no scheme other than http / https, and must come back
	 * unchanged from esc_url_raw() (apart from an added "http://").
	 *
	 * @since 1.1.0
	 *
	 * @param string $value Value as typed.
	 * @return bool
	 */
	function lmsgb_plain_url_ok( $value ) {
		$value = (string) $value;
		if ( '' === $value ) {
			return true;
		}
		$forms   = array( $value );
		$decoded = $value;
		for ( $i = 0; $i < 10; $i++ ) {
			$next = html_entity_decode( $decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $next === $decoded ) {
				break;
			}
			$decoded = $next;
			$forms[] = $decoded;
		}
		if ( html_entity_decode( $decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) !== $decoded ) {
			return false; // Still decoding after ten rounds.
		}
		foreach ( $forms as $form ) {
			if ( preg_match( '/[\x00-\x20\x7f<>"\'`\[\]]/', $form ) ) {
				return false;
			}
			if ( 0 !== preg_match( '/[\p{Z}\p{Cc}\p{Cf}]/u', $form ) ) {
				return false; // Unicode space / control / invisible character, or invalid UTF-8 (false).
			}
			if ( preg_match( '/^([^\/?#]*):/', $form, $m ) && ! in_array( strtolower( $m[1] ), array( 'http', 'https' ), true ) ) {
				return false;
			}
			$clean = esc_url_raw( $form );
			if ( '' === $clean || ( $clean !== $form && 'http://' . $form !== $clean ) ) {
				return false;
			}
		}
		return true;
	}
}

/**
 * Rich text (Materials) decoded the way LearnDash decodes it before printing
 * (wp_specialchars_decode( …, ENT_QUOTES )), repeated until nothing changes so
 * that double encoding cannot hide markup from wp_kses_post() (rev37, G1).
 * Each round shortens the text; at most 10 rounds (safety does not depend on
 * the count: lmsgb_ld_materials_encode() decides what LearnDash prints).
 *
 * @since 1.1.0
 *
 * @param string $value Value as typed.
 * @return string
 */
function lmsgb_ld_materials_decode( $value ) {
	$value = (string) $value;
	for ( $i = 0; $i < 10; $i++ ) {
		$next = wp_specialchars_decode( $value, ENT_QUOTES );
		if ( $next === $value ) {
			break;
		}
		$value = $next;
	}
	return $value;
}

/**
 * Filtered HTML in the form to store for LearnDash (rev37, G1): every "&" that
 * starts an entity wp_specialchars_decode( …, ENT_QUOTES ) decodes ("&amp;",
 * "&lt;", "&gt;", "&quot;", "&#39;"/"&#039;"…, "&#x27;", "&#34;", "&#x22;",
 * "&#60;", "&#62;", "&#38;", "&#x26;", any number of leading zeros) is
 * written as "&amp;". LearnDash's one decode turns each added "&amp;" back
 * into "&" and touches nothing else, so it prints exactly the given HTML.
 *
 * @since 1.1.0
 *
 * @param string $html Output of wp_kses_post().
 * @return string
 */
function lmsgb_ld_materials_encode( $html ) {
	return (string) preg_replace( '/&(?=(?:amp|lt|gt|quot|#0*(?:39|34|60|62|38)|#x0*(?:27|22|26));)/i', '&amp;', (string) $html );
}

/**
 * Validate and sanitize bulk-apply input against the DECLARED field
 * constraints — the one input boundary shared by apply, preview and templates.
 *
 * - checkbox: 'on' or ''.
 * - number: integers must be whole numbers; "step any" fields accept up to 2
 *   decimals. Empty keeps its long-standing meaning (0). Text, "1e3", "5.5" for
 *   an integer field … are errors, never silently turned into 0. Declared
 *   min/max are enforced (an error, not a silent clamp).
 * - select: the value must be one of the declared option keys ('' only when it
 *   is itself a declared option).
 * - textarea: as LearnDash's editor field — unchanged for users with
 *   unfiltered_html, else wp_kses_post() on the text as LearnDash decodes it,
 *   stored so LearnDash prints that filtered HTML (rev37, G1); other types:
 *   sanitize_text_field().
 * Only the given fields are looked at (partial-field merges stay partial).
 * Callers reject the WHOLE request when anything is invalid, so invalid input
 * never writes — or clears — anything.
 *
 * @since 4.2.3
 *
 * @param array $values     field key => raw (unslashed) value.
 * @param array $valid_keys field key => definition.
 * @return array{settings:array,errors:array} errors: field key => message.
 */
function lmsgb_validate_settings_values( $values, $valid_keys ) {
	$settings = array();
	$errors   = array();
	foreach ( (array) $values as $field_key => $raw ) {
		if ( ! isset( $valid_keys[ $field_key ] ) ) {
			continue;
		}
		$meta  = (array) $valid_keys[ $field_key ];
		$type  = isset( $meta['type'] ) ? $meta['type'] : 'text';
		$label = isset( $meta['label'] ) ? (string) $meta['label'] : (string) $field_key;
		// Every field takes ONE scalar value. Arrays/objects (e.g. settings[x][]=…)
		// are rejected — never treated as an intentional empty value.
		if ( ! is_scalar( $raw ) && null !== $raw ) {
			/* translators: %s: field label */
			$errors[ $field_key ] = sprintf( __( '%s has an unsupported value.', 'lms-gearbox' ), $label );
			continue;
		}
		$raw = null === $raw ? '' : (string) $raw;

		// rev29: a setting LearnDash does not use on this site (e.g. lesson
		// ordering while its Course Builder is on) is refused, not written.
		if ( ! empty( $meta['unavailable'] ) ) {
			/* translators: 1: field label, 2: reason */
			$errors[ $field_key ] = sprintf( __( '%1$s is not available: %2$s', 'lms-gearbox' ), $label, (string) $meta['unavailable'] );
			continue;
		}

		switch ( $type ) {
			case 'checkbox':
				$settings[ $field_key ] = ( 'on' === sanitize_text_field( $raw ) ) ? 'on' : '';
				break;

			case 'number':
				$str     = trim( $raw );
				$str     = '' === $str ? '0' : $str;
				$decimal = isset( $meta['step'] ) && 'any' === $meta['step'];
				if ( $decimal ? ! preg_match( '/^-?(?:\d+(?:\.\d+)?|\.\d+)$/', $str ) : ! preg_match( '/^-?\d+$/', $str ) ) {
					/* translators: %s: field label */
					$errors[ $field_key ] = sprintf( $decimal ? __( '%s must be a number.', 'lms-gearbox' ) : __( '%s must be a whole number.', 'lms-gearbox' ), $label );
					break;
				}
				// Range-check BEFORE any cast: a cast would saturate, wrap or become
				// INF instead of failing (e.g. 400 nines).
				$num = $decimal ? lmsgb_parse_decimal_input( $str ) : lmsgb_parse_int_input( $str );
				if ( null === $num ) {
					/* translators: %s: field label */
					$errors[ $field_key ] = sprintf( __( '%s is outside the range that can be stored.', 'lms-gearbox' ), $label );
					break;
				}
				// rev32: whole-number settings are stored by LearnDash's quiz engine in
				// 32-bit columns, which silently clamp larger values to 2147483647
				// while post meta kept the typed number (the two then disagreed).
				if ( ! $decimal && ( $num > 2147483647 || $num < -2147483648 ) ) {
					// rev35: name the field's own limit when it has one (e.g. 255), and
					// "at least" for a number that is too low.
					if ( $num < 0 ) {
						$lo = ( isset( $meta['min'] ) && '' !== $meta['min'] ) ? $meta['min'] : number_format_i18n( -2147483648 );
						/* translators: 1: field label, 2: minimum */
						$errors[ $field_key ] = sprintf( __( '%1$s must be at least %2$s.', 'lms-gearbox' ), $label, $lo );
					} else {
						$hi = ( isset( $meta['max'] ) && '' !== $meta['max'] ) ? $meta['max'] : number_format_i18n( 2147483647 );
						/* translators: 1: field label, 2: maximum */
						$errors[ $field_key ] = sprintf( __( '%1$s must be at most %2$s.', 'lms-gearbox' ), $label, $hi );
					}
					break;
				}
				if ( isset( $meta['min'] ) && '' !== $meta['min'] && $num < (float) $meta['min'] ) {
					/* translators: 1: field label, 2: minimum */
					$errors[ $field_key ] = sprintf( __( '%1$s must be at least %2$s.', 'lms-gearbox' ), $label, $meta['min'] );
					break;
				}
				if ( isset( $meta['max'] ) && '' !== $meta['max'] && $num > (float) $meta['max'] ) {
					/* translators: 1: field label, 2: maximum */
					$errors[ $field_key ] = sprintf( __( '%1$s must be at most %2$s.', 'lms-gearbox' ), $label, $meta['max'] );
					break;
				}
				$settings[ $field_key ] = $decimal ? lmsgb_format_decimal( $num ) : $num;
				break;

			case 'select':
				$val = sanitize_text_field( $raw );
				if ( isset( $meta['options'] ) && is_array( $meta['options'] ) && ! in_array( $val, array_map( 'strval', array_keys( $meta['options'] ) ), true ) ) {
					/* translators: %s: field label */
					$errors[ $field_key ] = sprintf( __( '%s has a value that is not one of its choices.', 'lms-gearbox' ), $label );
					break;
				}
				$settings[ $field_key ] = $val;
				break;

			case 'textarea':
				// rev35c: a "<" that cannot start a tag is text ("a < b" — the
				// editor LearnDash uses stores it as "&lt;"); without this it was
				// read as a tag and removed with what followed.
				$raw = (string) $raw;
				if ( current_user_can( 'unfiltered_html' ) ) {
					// rev35c: as LearnDash's own editor field (sanitize_post_field
					// 'post_content'): users allowed unfiltered HTML keep embeds
					// such as video iframes; everyone else is filtered below.
					$settings[ $field_key ] = $raw;
					break;
				}
				// rev37 (G1): LearnDash prints Materials after wp_specialchars_decode( …,
				// ENT_QUOTES ), so "&lt;script&gt;" (or "&lt;img" made from a stray
				// "<") became live markup. Filter the text as LearnDash will print it
				// (decoded until stable), then store it so that LearnDash's one decode
				// gives back exactly the filtered HTML.
				$raw = lmsgb_ld_materials_decode( $raw );
				$raw = preg_match( '#<(?:[a-zA-Z][^<>]*|/[a-zA-Z][^<>]*|!--.*?--)>#s', $raw )
					? preg_replace( '#<(?![a-zA-Z/!])#', '&lt;', $raw )
					: str_replace( array( '<', '>' ), array( '&lt;', '&gt;' ), $raw );
				$settings[ $field_key ] = lmsgb_ld_materials_encode( wp_kses_post( $raw ) );
				break;

			default:
				if ( isset( $meta['format'] ) && 'filesize' === $meta['format'] ) {
					// rev32 (F-13): an upload size limit as LearnDash reads it
					// (learndash_return_bytes_from_shorthand): a positive number with an
					// optional K/M/G unit, no larger than this server accepts (LearnDash's
					// own form clears a larger value). "-5" was stored as typed.
					$str = trim( sanitize_text_field( $raw ) );
					if ( '' === $str ) {
						$settings[ $field_key ] = '';
						break;
					}
					$max = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : 0;
					$ok  = (bool) preg_match( '/^(\d+(?:\.\d+)?)\s*([kmg]?b?)$/i', $str, $m ) && (float) $m[1] > 0;
					if ( $ok && $max > 0 ) {
						$mult  = array( 'K' => 1024, 'M' => 1048576, 'G' => 1073741824 );
						$u     = strtoupper( substr( $m[2], 0, 1 ) );
						$bytes = (float) $m[1] * ( isset( $mult[ $u ] ) ? $mult[ $u ] : 1 );
						$ok    = $bytes <= $max;
					}
					if ( ! $ok ) {
						/* translators: 1: field label, 2: largest upload size on this server, e.g. "64 MB" */
						$errors[ $field_key ] = sprintf( __( '%1$s must be a size such as 5M or 500K, no larger than this server accepts (%2$s), or empty.', 'lms-gearbox' ), $label, $max > 0 ? size_format( $max ) : '—' );
						break;
					}
					$settings[ $field_key ] = $str;
					break;
				}
				if ( isset( $meta['format'] ) && 'extensions' === $meta['format'] ) {
					// rev32: allowed upload file types, cleaned the way LearnDash's own
					// form cleans them (learndash_validate_extensions): trimmed,
					// lower-case, no dots, no empty entries. Types LearnDash never
					// allows (php, html, js, …) are refused instead of stored.
					$parts = preg_split( '/[\s,]+/', strtolower( sanitize_text_field( $raw ) ) );
					$clean = array();
					$bad   = array();
					$deny  = function_exists( 'learndash_get_ignored_upload_file_extensions' ) ? (array) learndash_get_ignored_upload_file_extensions() : array( 'html', 'htm', 'php', 'php3', 'php4', 'php5', 'php7', 'phtml', 'pht', 'css', 'js' );
					$deny  = array_map( 'strtolower', array_map( 'strval', $deny ) );
					foreach ( (array) $parts as $ext ) {
						$ext = trim( str_replace( '.', '', $ext ) );
						if ( '' === $ext ) {
							continue;
						}
						if ( ! preg_match( '/^[a-z0-9]+$/', $ext ) || in_array( $ext, $deny, true ) ) {
							$bad[] = $ext;
							continue;
						}
						$clean[ $ext ] = $ext;
					}
					if ( $bad ) {
						/* translators: 1: field label, 2: comma-separated file types that were refused */
						$errors[ $field_key ] = sprintf( __( '%1$s cannot include these file types: %2$s. Use plain file extensions such as pdf, docx.', 'lms-gearbox' ), $label, implode( ', ', array_unique( $bad ) ) );
						break;
					}
					$settings[ $field_key ] = implode( ',', $clean );
					break;
				}
				if ( isset( $meta['format'] ) && 'date' === $meta['format'] ) {
					// rev32: a release date must be a real calendar date. Free text
					// ("tomorrow") or an impossible date ("2026-13-45") was stored
					// as typed: LearnDash then re-read "tomorrow" every day (never
					// released) or ignored the impossible one (released at once).
					$str = trim( sanitize_text_field( $raw ) );
					if ( '' === $str ) {
						$settings[ $field_key ] = '';
						break;
					}
					if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $str, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 1970 ) {
						/* translators: %s: field label */
						$errors[ $field_key ] = sprintf( __( '%s must be a real date written as YYYY-MM-DD (for example 2027-01-15), or empty.', 'lms-gearbox' ), $label );
						break;
					}
					$settings[ $field_key ] = $str;
					break;
				}
				if ( isset( $meta['format'] ) && in_array( $meta['format'], array( 'url', 'video_url' ), true ) ) {
					// rev32 (F-07): links are checked and cleaned the way LearnDash's
					// own form cleans them (esc_url_raw). "javascript:" and other
					// script links, or text that is not a link, were stored as typed.
					$str = trim( (string) $raw );
					if ( '' === $str ) {
						$settings[ $field_key ] = '';
						break;
					}
					if ( 'video_url' === $meta['format'] && '<' === substr( $str, 0, 1 ) ) {
						// LearnDash also accepts video embed code here.
						if ( ! current_user_can( 'unfiltered_html' ) ) {
							/* translators: %s: field label */
							$errors[ $field_key ] = sprintf( __( '%s: only users who may post unfiltered HTML can enter embed code. Enter the video\'s web address instead.', 'lms-gearbox' ), $label );
							break;
						}
						$settings[ $field_key ] = $str;
						break;
					}
					$is_link = (bool) preg_match( '#^(https?:)?//[^\s/$.?\#][^\s]*$#i', $str ) || (bool) preg_match( '#^/[^\s/][^\s]*$#', $str );
					// rev37 (F7): LearnDash decodes HTML entities in the Video URL before it
					// builds its [video] / [embed] shortcode or prints embed code, so an
					// entity-encoded tag, quote or bracket kept by esc_url_raw() became markup.
					// Without unfiltered_html only a plain link is accepted (same rule as the
					// Curriculum Inspector's Replace: lmsgb_plain_url_ok()).
					if ( $is_link && 'video_url' === $meta['format'] && ! current_user_can( 'unfiltered_html' ) && ! lmsgb_plain_url_ok( $str ) ) {
						/* translators: %s: field label */
						$errors[ $field_key ] = sprintf( __( '%s must be a plain web address: no spaces, quotes, angle or square brackets, or HTML entities such as &quot;.', 'lms-gearbox' ), $label );
						break;
					}
					$clean   = $is_link ? esc_url_raw( $str, array( 'http', 'https' ) ) : '';
					if ( '' === $clean ) {
						/* translators: %s: field label */
						$errors[ $field_key ] = sprintf( __( '%s must be a web address starting with https:// or http:// (or a path on this site starting with /), or empty.', 'lms-gearbox' ), $label );
						break;
					}
					$settings[ $field_key ] = $clean;
					break;
				}
				if ( isset( $meta['format'] ) && 'hms' === $meta['format'] ) {
					// rev25: a timer duration typed as HH:MM:SS (LearnDash's own
					// hour/minute/second controls: hours 0-23, minutes and
					// seconds 0-59). Normalised here; the engines store it the
					// way LearnDash does (seconds) — lmsgb_timer_to_seconds().
					$secs = lmsgb_timer_to_seconds( $raw );
					if ( null === $secs ) {
						/* translators: %s: field label */
						$errors[ $field_key ] = sprintf( __( '%s must be a time from 00:00:01 to 23:59:59 (HH:MM:SS).', 'lms-gearbox' ), $label );
						break;
					}
					if ( 0 === $secs ) {
						/* translators: %s: field label */
						$errors[ $field_key ] = sprintf( __( '%s must be longer than 00:00:00. To remove the timer, turn the timer off.', 'lms-gearbox' ), $label );
						break;
					}
					$settings[ $field_key ] = sprintf( '%02d:%02d:%02d', intdiv( $secs, 3600 ), intdiv( $secs % 3600, 60 ), $secs % 60 );
					break;
				}
				$settings[ $field_key ] = sanitize_text_field( $raw );
				break;
		}
	}

	// rev25: fields of one "exclusive" group (Video Progression, Assignment
	// Uploads, Forced Timer) cannot be turned on in the same request —
	// LearnDash keeps only one of them on. The editor already unticks the
	// others; this refuses a request that still asks for more than one.
	$on = array();
	foreach ( $settings as $field_key => $value ) {
		$meta = isset( $valid_keys[ $field_key ] ) ? (array) $valid_keys[ $field_key ] : array();
		if ( ! empty( $meta['exclusive'] ) && 'on' === $value ) {
			$on[ $meta['exclusive'] ][] = isset( $meta['label'] ) ? (string) $meta['label'] : (string) $field_key;
		}
	}
	foreach ( $on as $labels ) {
		if ( count( $labels ) > 1 ) {
			/* translators: %s: list of setting labels */
			$errors['__exclusive'] = sprintf( __( 'Only one of these can be on: %s.', 'lms-gearbox' ), implode( ', ', $labels ) );
		}
	}
	return array( 'settings' => $settings, 'errors' => $errors );
}

/**
 * Whole-number string → int, or null when outside PHP's integer range.
 * Expects a string already matching /^-?\d+$/. Never casts out of range.
 *
 * @since 4.2.3
 *
 * @param string $str Digits with an optional leading minus.
 * @return int|null
 */
function lmsgb_parse_int_input( $str ) {
	$neg    = '-' === substr( $str, 0, 1 );
	$digits = ltrim( $neg ? substr( $str, 1 ) : $str, '0' );
	$digits = '' === $digits ? '0' : $digits;
	$int    = filter_var( ( $neg && '0' !== $digits ? '-' : '' ) . $digits, FILTER_VALIDATE_INT );
	return false === $int ? null : $int;
}

/**
 * Decimal string → float rounded to 2 places, or null when it cannot be
 * stored exactly to the cent. The limit is the runtime's, not a product
 * policy: a PHP float holds 15 significant digits, so the largest magnitude
 * kept exactly with 2 decimals is 9,999,999,999,999.99. Larger values (and
 * anything non-finite) would be silently changed — they are rejected.
 * Expects a string already matching the decimal pattern. Checked BEFORE any
 * cast.
 *
 * @since 4.2.3
 *
 * @param string $str Decimal string.
 * @return float|null
 */
function lmsgb_parse_decimal_input( $str ) {
	$neg   = '-' === substr( $str, 0, 1 );
	$body  = $neg ? substr( $str, 1 ) : $str;
	$parts = explode( '.', $body, 2 );
	$int   = ltrim( $parts[0], '0' );
	if ( strlen( $int ) > 13 ) {
		return null;
	}
	$num = round( (float) $str, 2 );
	if ( ! is_finite( $num ) || abs( $num ) > 9999999999999.99 ) {
		return null;
	}
	return $num;
}

/**
 * Plain decimal text for a stored value (no exponent, at most 2 decimals).
 *
 * @since 4.2.3
 *
 * @param float $num Value.
 * @return string
 */
function lmsgb_format_decimal( $num ) {
	$str = rtrim( rtrim( sprintf( '%.2F', $num ), '0' ), '.' );
	return ( '-0' === $str || '' === $str ) ? '0' : $str;
}

/**
 * Timer duration → seconds, the way LearnDash stores a lesson/topic forced
 * timer (its timer-entry field saves hours*3600 + minutes*60 + seconds).
 *
 * Accepts HH:MM:SS (hours 0-23, minutes/seconds 0-59, one or two digits each)
 * — the range LearnDash's own hour/minute/second controls can show.
 *
 * @since 1.0.1 (rev25)
 *
 * @param mixed $value Duration text.
 * @return int|null Seconds, or null when not a valid HH:MM:SS duration.
 */
function lmsgb_timer_to_seconds( $value ) {
	if ( ! is_scalar( $value ) || ! preg_match( '/^\s*(\d{1,2}):(\d{1,2}):(\d{1,2})\s*$/', (string) $value, $m ) ) {
		return null;
	}
	$h = (int) $m[1];
	$i = (int) $m[2];
	$s = (int) $m[3];
	if ( $h > 23 || $i > 59 || $s > 59 ) {
		return null;
	}
	return $h * 3600 + $i * 60 + $s;
}

/**
 * A stored forced-timer value as HH:MM:SS, for display.
 *
 * LearnDash stores the timer as seconds; those are shown as HH:MM:SS. Empty
 * or zero is '' (no timer). Any other stored text (for example HH:MM:SS
 * text written by LMS Gearbox before rev25, which LearnDash cannot read) is
 * returned as it is, marked "(stored as text)", so it is never mistaken for a
 * working timer.
 *
 * @since 1.0.1 (rev25)
 *
 * @param mixed $value Stored value.
 * @return string
 */
function lmsgb_timer_to_hms( $value ) {
	if ( is_array( $value ) || is_object( $value ) ) {
		return '';
	}
	$str = trim( (string) $value );
	if ( '' === $str || '0' === $str ) {
		return '';
	}
	if ( ! ctype_digit( $str ) ) {
		/* translators: %s: stored value */
		return sprintf( __( '%s (stored as text)', 'lms-gearbox' ), $str );
	}
	$secs = (int) $str;
	return sprintf( '%02d:%02d:%02d', intdiv( $secs, 3600 ), intdiv( $secs % 3600, 60 ), $secs % 60 );
}

/**
 * Video Progression / Assignment Uploads / Forced Timer: per-item check.
 *
 * LearnDash keeps only one of these on for a lesson or topic. When a request
 * turns one ON, every selected item that already has ANOTHER of them on
 * (as stored by LearnDash) must have that other one explicitly included and
 * set to Off in the same request. Gearbox never switches off a setting the
 * user did not include; the request is refused instead, before anything is
 * written. Preview and Apply call this with the same items and values.
 *
 * @since 1.0.1 (rev26)
 *
 * @param string $post_type 'lesson' or 'topic' (others: no check).
 * @param int[]  $ids       Item IDs the request would update.
 * @param array  $settings  Validated settings of the request (key => value).
 * @param array  $defs      Field definitions (key => meta) for $post_type.
 * @param bool   $check_caps rev28: false when the caller already checked
 *                          access (the background writer, which runs with
 *                          no logged-in user).
 * @return string Error message, or '' when there is no conflict.
 */
function lmsgb_content_mode_conflicts( $post_type, $ids, $settings, $defs, $check_caps = true ) {
	$meta_keys = array( 'lesson' => 'sfwd-lessons', 'topic' => 'sfwd-topic' );
	if ( ! isset( $meta_keys[ $post_type ] ) || empty( $ids ) || ! is_array( $settings ) || ! is_array( $defs ) ) {
		return '';
	}
	$pt     = $meta_keys[ $post_type ];
	$group  = array(); // key => editor label ("Enable Forced Timer").
	$short  = array(); // key => name in sentences ("Forced Timer").
	foreach ( $defs as $key => $meta ) {
		if ( is_array( $meta ) && ! empty( $meta['exclusive'] ) ) {
			$group[ $key ] = isset( $meta['label'] ) ? (string) $meta['label'] : (string) $key;
			$short[ $key ] = preg_replace( '/^' . preg_quote( __( 'Enable', 'lms-gearbox' ), '/' ) . '\\s+/u', '', $group[ $key ] );
		}
	}
	$turning_on = array();
	foreach ( $group as $key => $label ) {
		if ( isset( $settings[ $key ] ) && 'on' === $settings[ $key ] ) {
			$turning_on[] = $key;
		}
	}
	if ( 1 !== count( $turning_on ) ) {
		return ''; // None turned on; more than one is refused by validation.
	}
	$others = array();
	foreach ( $group as $key => $label ) {
		if ( $key !== $turning_on[0] && ! array_key_exists( $key, $settings ) ) {
			$others[] = $key; // Not included: Gearbox will not touch it.
		}
	}
	if ( empty( $others ) ) {
		return '';
	}
	// Only items the request would actually write (the same post type and
	// edit_post checks as lmsgb_dispatch_bulk_apply()); others are skipped
	// there and are not named here.
	$ids = array_values( array_filter( array_unique( array_map( 'absint', (array) $ids ) ), function ( $id ) use ( $pt, $check_caps ) {
		return $id && get_post_type( $id ) === $pt && ( ! $check_caps || current_user_can( 'edit_post', $id ) );
	} ) );
	if ( empty( $ids ) ) {
		return '';
	}
	$conflicts = array(); // other key => item IDs that have it on.
	$items     = array();
	foreach ( array_chunk( $ids, 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
		foreach ( $chunk as $id ) {
			$m = get_post_meta( $id, '_' . $pt, true );
			$m = is_array( $m ) ? $m : array();
			foreach ( $others as $key ) {
				if ( isset( $m[ $pt . '_' . $key ] ) && 'on' === lmsgb_ld_canon_value( $post_type, $key, $m[ $pt . '_' . $key ] ) ) { // rev35b: LearnDash booleans.
					$conflicts[ $key ][] = $id;
					$items[ $id ]        = true;
				}
			}
		}
	}
	if ( empty( $conflicts ) ) {
		return '';
	}
	$noun  = 'topic' === $post_type ? _n( 'topic', 'topics', count( $ids ), 'lms-gearbox' ) : _n( 'lesson', 'lessons', count( $ids ), 'lms-gearbox' );
	$parts = array();
	foreach ( $conflicts as $key => $with ) {
		$names = array();
		foreach ( array_slice( $with, 0, 5 ) as $id ) {
			$title   = lmsgb_plain_title( $id ); // rev32 (F-09): plain text; the screens escape it.
			$names[] = ( '' !== $title ? $title : '#' . $id );
		}
		$more = count( $with ) > 5 ? ' ' . sprintf( /* translators: %d: number of further items */ __( '(+%d more)', 'lms-gearbox' ), count( $with ) - 5 ) : '';
		/* translators: 1: setting label, 2: number of items, 3: item names */
		$parts[] = sprintf( _n( '%1$s is on for %2$d: %3$s', '%1$s is on for %2$d: %3$s', count( $with ), 'lms-gearbox' ), $short[ $key ], count( $with ), implode( ', ', $names ) . $more );
	}
	$off = array();
	foreach ( array_keys( $conflicts ) as $key ) {
		$off[] = '“' . $group[ $key ] . '”';
	}
	return sprintf(
		/* translators: 1: setting turned on, 2: items with a conflict, 3: selected items, 4: item noun, 5: conflict details, 6: settings to include as Off */
		__( 'Turning on %1$s would leave another of Video Progression, Assignment Uploads and Forced Timer on for %2$d of the %3$d selected %4$s (LearnDash keeps only one on). %5$s. To switch, also include %6$s set to Off, or leave those items out. Nothing was changed.', 'lms-gearbox' ),
		$short[ $turning_on[0] ],
		count( $items ),
		count( $ids ),
		$noun,
		implode( '; ', $parts ),
		implode( ' and ', $off )
	);
}

/**
 * Settings LearnDash only keeps together with another value (rev32, F-05).
 *
 * LearnDash's own edit screens derive or clear some switches from a companion
 * value: Materials are on only while there is materials text, the forced timer
 * only while there is a duration, video progression only with a video URL,
 * assignment points only with an amount, "Limit displayed questions" only with
 * random question order and a count, "Custom question sorting" is on exactly
 * when random order or category sorting is on, quiz emails are on only when
 * the admin or the user email is on, and quiz prerequisites need a list of
 * quizzes. Gearbox used to save the switch alone: the change "succeeded", but
 * LearnDash showed it off and its next save reverted it.
 *
 * Rules are checked only for switches the request includes. A companion that
 * is not included is read from the item as stored. Like the Video / Assignment
 * / Timer rule, nothing is switched or cleared that the user did not include:
 * the request is refused with the items and what to include.
 *
 * @since 1.0.1 (rev32)
 *
 * @param string $post_type 'course', 'lesson', 'topic' or 'quiz'.
 * @return array[] key => rule. Rule: 'on' => [ [companion, test, text], ... ] all
 *                 must hold when the switch ends ON ('any' => true: one is
 *                 enough); 'off' => [ [companion, test, text] ] must hold when
 *                 the switch ends OFF. test: 'filled' | 'on' | 'off' | 'positive'
 *                 | 'prereq_list'.
 */
function lmsgb_ld_pair_rules( $post_type ) {
	$mat = array(
		'course' => array( 'course_materials_enabled', 'course_materials' ),
		'lesson' => array( 'lesson_materials_enabled', 'lesson_materials' ),
		'topic'  => array( 'topic_materials_enabled', 'topic_materials' ),
		'quiz'   => array( 'quiz_materials_enabled', 'quiz_materials' ),
	);
	$rules = array();
	if ( isset( $mat[ $post_type ] ) ) {
		list( $sw, $txt ) = $mat[ $post_type ];
		$rules[ $sw ] = array( 'on' => array( array( $txt, 'filled' ) ) );
		$rules[ $txt ] = array( 'filled' => array( array( $sw, 'on' ) ) ); // rev35c
		// Switching Materials OFF clears the text: lmsgb_ld_pair_expand().
	}
	if ( 'course' === $post_type ) {
		// rev35b: LearnDash's own save turns these switches off without their value.
		$rules['expire_access']               = array( 'on' => array( array( 'expire_access_days', 'positive' ) ) );
		$rules['course_points_enabled']       = array( 'on' => array( array( 'course_points_access', 'positive' ) ) );
		$rules['course_prerequisite_enabled'] = array( 'on' => array( array( '__course_prerequisite_list', 'prereq_list' ) ) );
		// rev37 (A5): the value alone set to 0 / empty while its switch stays on
		// (LearnDash's own save then turns the switch off).
		$rules['expire_access_days']   = array( 'zero' => array( array( 'expire_access', 'off' ) ) );
		$rules['course_points_access'] = array( 'zero' => array( array( 'course_points_enabled', 'off' ) ) );
	}
	if ( in_array( $post_type, array( 'lesson', 'topic' ), true ) ) {
		$rules['lesson_video_enabled']             = array( 'on' => array( array( 'lesson_video_url', 'filled' ) ) );
		$rules['forced_lesson_time_enabled']       = array( 'on' => array( array( 'forced_lesson_time', 'filled' ) ) ); // OFF clears the duration: lmsgb_ld_pair_expand().
		$rules['forced_lesson_time']               = array( 'filled' => array( array( 'forced_lesson_time_enabled', 'on' ) ) ); // rev35c
		$rules['lesson_assignment_points_enabled'] = array( 'on' => array( array( 'lesson_assignment_points_amount', 'positive' ) ) );
	}
	if ( 'quiz' === $post_type ) {
		$rules['showMaxQuestion'] = array( 'on' => array( array( 'questionRandom', 'on' ), array( 'showMaxQuestionValue', 'positive' ) ) );
		$rules['custom_sorting']  = array(
			'on'     => array( array( 'questionRandom', 'on' ), array( 'sortCategories', 'on' ) ),
			'on_any' => true,
			'off'    => array( array( 'questionRandom', 'off' ), array( 'sortCategories', 'off' ) ),
		);
		// rev35d: LearnDash shows Custom Answer Feedback on while any of its three
		// options is shown; its save with it Off hides all three.
		$rules['custom_answer_feedback'] = array(
			'on'     => array( array( 'hideAnswerMessageBox', 'off' ), array( 'disabledAnswerMark', 'off' ), array( 'btnViewQuestionHidden', 'off' ) ),
			'on_any' => true,
			'off'    => array( array( 'hideAnswerMessageBox', 'on' ), array( 'disabledAnswerMark', 'on' ), array( 'btnViewQuestionHidden', 'on' ) ),
		);
		$rules['email_enabled']   = array( 'on' => array( array( 'email_enabled_admin', 'on' ), array( 'userEmailNotification', 'on' ) ), 'on_any' => true );
		// rev35d: Off only while no prerequisite quizzes are listed — LearnDash
		// keeps them, shows them and its next Update turns prerequisites on again.
		$rules['prerequisite']    = array( 'on' => array( array( '__prerequisite_list', 'prereq_list' ) ), 'off' => array( array( '__prerequisite_list', 'empty' ) ) );
		// rev35 (H-3): LearnDash times learners from the engine's time limit; its
		// own save clears the switch when there is no time. On needs a time.
		$rules['quiz_time_limit_enabled'] = array( 'on' => array( array( 'timeLimit', 'positive' ) ) );
		$rules['formActivated']           = array( 'on' => array( array( '__quiz_forms', 'prereq_list' ) ) ); // rev35b
		$rules['repeats']                 = array( 'filled' => array( array( 'retry_restrictions', 'on' ) ) ); // rev35c: LearnDash limits retakes from the count alone.
		$rules['quizModus_single_back_button'] = array( 'on' => array( array( 'quizModus_single_feedback', 'not_each' ) ) ); // rev35c: LearnDash ignores the back button with feedback after each answer.
		$rules['retry_restrictions']      = isset( $rules['retry_restrictions'] ) ? $rules['retry_restrictions'] : array( 'on' => array( array( 'repeats', 'number' ) ) ); // rev35b: LearnDash needs a retry count.
	}
	return $rules;
}

/**
 * Values LearnDash clears together with a switch turned OFF (rev32, F-05).
 *
 * LearnDash's own save empties the materials text when Materials is off, and
 * the timer duration when the forced timer is off; its edit screen shows the
 * switch ON again while that value is still there. A request that includes the
 * switch set to Off (and not the companion) therefore also clears the
 * companion — shown in the preview as its own row and kept in History, so it
 * can be restored.
 *
 * @since 1.0.1 (rev32)
 *
 * @param string $post_type Item type.
 * @param array  $settings  Validated settings (editor semantics).
 * @return array Settings with the companions added.
 */
function lmsgb_ld_pair_expand( $post_type, $settings ) {
	$pairs = array(
		'course' => array( 'course_materials_enabled' => 'course_materials' ),
		'lesson' => array( 'lesson_materials_enabled' => 'lesson_materials', 'forced_lesson_time_enabled' => 'forced_lesson_time' ),
		'topic'  => array( 'topic_materials_enabled' => 'topic_materials', 'forced_lesson_time_enabled' => 'forced_lesson_time' ),
		'quiz'   => array( 'quiz_materials_enabled' => 'quiz_materials' ),
	);
	if ( ! isset( $pairs[ $post_type ] ) || ! is_array( $settings ) ) {
		return $settings;
	}
	// rev35 (H-3): the quiz time limit is two values LearnDash keeps together
	// (its own save: switch off ⇒ time 0; time 0 ⇒ switch off). Turning the
	// switch Off also sets the time to 0 — otherwise the engine kept timing
	// learners. A time sent without the switch sets the switch to match.
	if ( 'quiz' === $post_type && array_key_exists( 'custom_answer_feedback', $settings ) && 'on' !== $settings['custom_answer_feedback'] ) {
		// rev35d: Off hides its three answer options, as LearnDash's own save does.
		foreach ( array( 'hideAnswerMessageBox', 'disabledAnswerMark', 'btnViewQuestionHidden' ) as $ck ) {
			if ( ! array_key_exists( $ck, $settings ) ) {
				$settings[ $ck ] = 'on';
			}
		}
	}
	if ( 'quiz' === $post_type ) {
		if ( array_key_exists( 'quiz_time_limit_enabled', $settings ) && 'on' !== $settings['quiz_time_limit_enabled'] && ! array_key_exists( 'timeLimit', $settings ) ) {
			$settings['timeLimit'] = 0;
		} elseif ( array_key_exists( 'timeLimit', $settings ) && ! array_key_exists( 'quiz_time_limit_enabled', $settings ) ) {
			$settings['quiz_time_limit_enabled'] = ( is_numeric( $settings['timeLimit'] ) && (float) $settings['timeLimit'] > 0 ) ? 'on' : '';
		}
		if ( array_key_exists( 'quiz_time_limit_enabled', $settings ) && 'on' !== $settings['quiz_time_limit_enabled'] && array_key_exists( 'timeLimit', $settings ) ) {
			$settings['timeLimit'] = 0; // Off always means no limit (as LearnDash's save does).
		}
	}
	// rev35d: LearnDash reads "Show Mark Complete Button" from its hide key
	// (lesson_video_hide_complete_button) — its screen derives "show" from it and
	// learners' pages read only it — so both are written, as its own save does.
	if ( in_array( $post_type, array( 'lesson', 'topic' ), true ) && array_key_exists( 'lesson_video_show_complete_button', $settings ) ) {
		$settings['lesson_video_hide_complete_button'] = 'on' === $settings['lesson_video_show_complete_button'] ? '' : 'on';
	}
	foreach ( $pairs[ $post_type ] as $sw => $companion ) {
		if ( array_key_exists( $sw, $settings ) && 'on' !== $settings[ $sw ] && ! array_key_exists( $companion, $settings ) ) {
			$settings[ $companion ] = '';
		}
	}
	return $settings;
}

/**
 * Check lmsgb_ld_pair_rules() for the items a request would update.
 *
 * @since 1.0.1 (rev32)
 *
 * @param string $post_type  'course', 'lesson', 'topic' or 'quiz'.
 * @param int[]  $ids        Items the request would update.
 * @param array  $settings   Validated settings (editor semantics; key => value).
 * @param array  $defs       Field definitions (labels).
 * @param bool   $check_caps Skip items the current user cannot edit (they are skipped by Apply).
 * @return string Error message, or '' when every item can take the request.
 */
function lmsgb_ld_pair_conflicts( $post_type, $ids, $settings, $defs, $check_caps = true ) {
	$rules = lmsgb_ld_pair_rules( $post_type );
	$pts   = array( 'course' => 'sfwd-courses', 'lesson' => 'sfwd-lessons', 'topic' => 'sfwd-topic', 'quiz' => 'sfwd-quiz' );
	if ( empty( $rules ) || ! isset( $pts[ $post_type ] ) || empty( $ids ) || ! is_array( $settings ) ) {
		return '';
	}
	$pt     = $pts[ $post_type ];
	$active = array();
	foreach ( $rules as $key => $rule ) {
		if ( array_key_exists( $key, $settings ) ) {
			if ( isset( $rule['filled'] ) ) {
				// rev35c: a value that LearnDash only uses (or turns its switch on
				// for) together with its switch.
				if ( is_scalar( $settings[ $key ] ) && '' !== trim( (string) $settings[ $key ] ) ) {
					$active[ $key ] = 'filled';
				}
				continue;
			}
			if ( isset( $rule['zero'] ) ) {
				// rev37 (A5): only a value of 0 / empty is checked here; a positive
				// value is checked by its "depends" rule below.
				if ( ! is_scalar( $settings[ $key ] ) || ! is_numeric( trim( (string) $settings[ $key ] ) ) || (float) $settings[ $key ] <= 0 ) {
					$active[ $key ] = 'zero';
				}
				continue;
			}
			$active[ $key ] = ( 'on' === $settings[ $key ] ) ? 'on' : 'off';
		}
	}
	// rev35d: a value whose field only applies under another setting (the
	// editors' "depends", e.g. Video URL under Enable Video Progression, a
	// price under its Price Type). LearnDash hides it otherwise and its next
	// save clears it, so it is refused unless that setting has that value
	// (in this request, or already on the item).
	foreach ( (array) $settings as $key => $val ) {
		if ( isset( $active[ $key ] ) || empty( $defs[ $key ]['depends'] ) || ! is_string( $defs[ $key ]['depends'] ) || false === strpos( $defs[ $key ]['depends'], ':' ) ) {
			continue;
		}
		// rev37 (A1): except a price. The three price fields share LearnDash's one
		// course_price, so clearing one on a course of another price type would
		// clear that course's price.
		$is_price = 'course' === $post_type && function_exists( 'lmsgb_course_price_fields' ) && array_key_exists( $key, lmsgb_course_price_fields() );
		if ( ! $is_price && ( ! is_scalar( $val ) || '' === trim( (string) $val ) || '0' === trim( (string) $val ) ) ) {
			continue; // Clearing a dependent value is always fine.
		}
		list( $dep_key, $dep_val ) = explode( ':', $defs[ $key ]['depends'], 2 );
		$rules[ $key ]  = array( 'requires' => array( array( $dep_key, 'on' === $dep_val ? 'on' : 'eq:' . $dep_val ) ) );
		$active[ $key ] = 'requires';
	}
	if ( empty( $active ) ) {
		return '';
	}
	$label = function ( $k ) use ( $defs ) {
		if ( '__prerequisite_list' === $k ) {
			return __( 'a list of prerequisite quizzes (set in LearnDash)', 'lms-gearbox' );
		}
		if ( '__course_prerequisite_list' === $k ) {
			return __( 'a list of prerequisite courses (set in LearnDash)', 'lms-gearbox' );
		}
		if ( '__quiz_forms' === $k ) {
			return __( 'custom form fields (added in LearnDash)', 'lms-gearbox' );
		}
		return isset( $defs[ $k ]['label'] ) ? (string) $defs[ $k ]['label'] : (string) $k;
	};
	$ids = array_values( array_filter( array_unique( array_map( 'absint', (array) $ids ) ), function ( $id ) use ( $pt, $check_caps ) {
		return $id && get_post_type( $id ) === $pt && ( ! $check_caps || current_user_can( 'edit_post', $id ) );
	} ) );
	$bad = array(); // rule text => item ids.
	foreach ( array_chunk( $ids, 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
		foreach ( $chunk as $id ) {
			$m = get_post_meta( $id, '_' . $pt, true );
			$m = is_array( $m ) ? $m : array();
			$get = function ( $k ) use ( $settings, $m, $pt, $post_type, $id ) {
				if ( '__course_prerequisite_list' === $k ) {
					// rev35b: LearnDash keeps Prerequisites on only with a list of courses (set in LearnDash).
					$list = isset( $m['sfwd-courses_course_prerequisite'] ) ? array_filter( array_map( 'absint', (array) $m['sfwd-courses_course_prerequisite'] ) ) : array();
					return $list ? 'yes' : '';
				}
				if ( '__quiz_forms' === $k ) {
					// rev35b: the quiz engine turns Custom Form Fields off when the quiz has no form fields.
					$pro = absint( get_post_meta( $id, 'quiz_pro_id', true ) );
					if ( ! $pro || ! class_exists( 'WpProQuiz_Model_FormMapper' ) ) {
						return '';
					}
					$fm = new WpProQuiz_Model_FormMapper();
					return $fm->fetch( $pro ) ? 'yes' : '';
				}
				if ( '__prerequisite_list' === $k ) {
					$pro = absint( get_post_meta( $id, 'quiz_pro_id', true ) );
					if ( ! $pro || ! class_exists( 'WpProQuiz_Model_PrerequisiteMapper' ) ) {
						return '';
					}
					$mapper = new WpProQuiz_Model_PrerequisiteMapper();
					return $mapper->fetchQuizIds( $pro ) ? 'yes' : '';
				}
				if ( array_key_exists( $k, $settings ) ) {
					return is_scalar( $settings[ $k ] ) ? (string) $settings[ $k ] : '';
				}
				if ( 'course' === $post_type && in_array( $k, array( 'course_prerequisite_enabled', 'course_points_enabled' ), true ) && function_exists( 'lmsgb_course_requirement' ) ) {
					return lmsgb_course_requirement( $m ) === $k ? 'on' : ''; // rev37 (A5): as LearnDash 4.20+ reads it.
				}
				if ( 'quiz' === $post_type && function_exists( 'lmsgb_quiz_ui_values' ) ) {
					$uv = lmsgb_quiz_ui_values( $id, array( $k ), $m ); // rev35: engine-held values count.
					$v  = $uv[ $k ];
				} else {
					$v = isset( $m[ $pt . '_' . $k ] ) ? lmsgb_ld_canon_value( $post_type, $k, $m[ $pt . '_' . $k ] ) : ''; // rev35b
				}
				return is_scalar( $v ) ? (string) $v : '';
			};
			$holds = function ( $cond ) use ( $get ) {
				$v = trim( wp_strip_all_tags( $get( $cond[0] ) ) );
				switch ( $cond[1] ) {
					case 'filled':
					case 'prereq_list':
						return '' !== $v && '0' !== $v;
					case 'empty':
						return '' === $v || '0' === $v;
					case 'positive':
						return is_numeric( $v ) && (float) $v > 0;
					case 'number':
						return '' !== $v && is_numeric( $v );
					case 'not_each':
						return 'each' !== $v;
					case 'on':
						return 'on' === $v;
					case 'off':
						return 'on' !== $v;
				}
				if ( 0 === strpos( $cond[1], 'eq:' ) ) {
					return substr( $cond[1], 3 ) === $v; // rev35d
				}
				return true;
			};
			foreach ( $active as $key => $state ) {
				$rule = $rules[ $key ];
				if ( empty( $rule[ $state ] ) ) {
					continue;
				}
				$conds = $rule[ $state ];
				$any   = 'on' === $state && ! empty( $rule['on_any'] );
				$ok    = $any ? false : true;
				$unmet = array();
				foreach ( $conds as $cond ) {
					$h  = $holds( $cond );
					$ok = $any ? ( $ok || $h ) : ( $ok && $h );
					if ( ! $h ) {
						$unmet[] = $cond;
					}
				}
				if ( $ok ) {
					continue;
				}
				// rev32: name only what is missing ("and" rules); an "or" rule names every choice.
				$names = array_map( function ( $c ) use ( $label, $defs ) {
					if ( 0 === strpos( $c[1], 'eq:' ) ) {
						$want = substr( $c[1], 3 );
						$show = isset( $defs[ $c[0] ]['options'][ $want ] ) ? (string) $defs[ $c[0] ]['options'][ $want ] : $want;
						/* translators: 1: setting label, 2: choice */
						return sprintf( __( '%1$s set to %2$s', 'lms-gearbox' ), '“' . $label( $c[0] ) . '”', '“' . $show . '”' ); // rev35d
					}
					if ( 'not_each' === $c[1] ) {
						/* translators: %s: setting label */
						return sprintf( __( '%s set to "At end of quiz"', 'lms-gearbox' ), '“' . $label( $c[0] ) . '”' ); // rev35c
					}
					return '“' . $label( $c[0] ) . '”';
				}, $any ? $conds : $unmet );
				if ( 'requires' === $state ) {
					foreach ( $unmet as $ni => $c ) {
						if ( 'on' === $c[1] ) {
							/* translators: %s: setting label */
							$names[ $ni ] = sprintf( __( '%s turned on', 'lms-gearbox' ), '“' . $label( $c[0] ) . '”' );
						}
					}
					/* translators: 1: setting label, 2: the setting it depends on */
					$text = sprintf( __( '%1$s only applies with %2$s (LearnDash hides it otherwise and clears it on its next save)', 'lms-gearbox' ), '“' . $label( $key ) . '”', implode( __( ' and ', 'lms-gearbox' ), $names ) );
				} elseif ( 'zero' === $state ) {
					$switches = array();
					foreach ( $unmet as $c ) {
						$switches[] = '“' . $label( $c[0] ) . '”';
					}
					/* translators: 1: number setting label, 2: its on/off setting */
					$text = sprintf( __( '%1$s must be above 0 while %2$s is on (LearnDash turns the setting off without it)', 'lms-gearbox' ), '“' . $label( $key ) . '”', implode( __( ' and ', 'lms-gearbox' ), $switches ) );
				} elseif ( 'filled' === $state ) {
					/* translators: 1: value setting label, 2: its on/off setting */
					$text = sprintf( __( '%1$s can only be set together with %2$s turned on (LearnDash would otherwise turn it on by itself, or ignore the value)', 'lms-gearbox' ), '“' . $label( $key ) . '”', implode( __( ' and ', 'lms-gearbox' ), $names ) );
				} elseif ( 'on' === $state ) {
					// rev35d: a condition that needs a setting OFF says so.
					foreach ( array_values( $any ? $conds : $unmet ) as $ni => $c ) {
						if ( 'off' === $c[1] ) {
							/* translators: %s: setting label */
							$names[ $ni ] = sprintf( __( '%s turned off', 'lms-gearbox' ), '“' . $label( $c[0] ) . '”' );
						}
					}
					/* translators: 1: setting label, 2: companion settings ("A" and "B" / "A" or "B") */
					$text = sprintf( __( '%1$s can only be on together with %2$s', 'lms-gearbox' ), '“' . $label( $key ) . '”', implode( $any ? __( ' or ', 'lms-gearbox' ) : __( ' and ', 'lms-gearbox' ), $names ) );
				} else {
					/* translators: 1: setting label, 2: companion settings */
					$text = sprintf( __( 'LearnDash shows %1$s as on while %2$s is set', 'lms-gearbox' ), '“' . $label( $key ) . '”', implode( __( ' or ', 'lms-gearbox' ), $names ) );
				}
				$bad[ $text ][] = $id;
			}
		}
	}
	if ( empty( $bad ) ) {
		return '';
	}
	$parts = array();
	foreach ( $bad as $text => $with ) {
		$names = array();
		foreach ( array_slice( $with, 0, 5 ) as $id ) {
			$t       = lmsgb_plain_title( $id );
			$names[] = '' !== $t ? $t : '#' . $id;
		}
		$more    = count( $with ) > 5 ? ' ' . sprintf( /* translators: %d: number of further items */ __( '(+%d more)', 'lms-gearbox' ), count( $with ) - 5 ) : '';
		/* translators: 1: rule, 2: number of items, 3: item names */
		$parts[] = sprintf( __( '%1$s — %2$d of the selected items: %3$s', 'lms-gearbox' ), $text, count( $with ), implode( ', ', $names ) . $more );
	}
	$tail = __( 'LearnDash keeps these settings together, so on its own the change would not show in LearnDash and its next save would undo it. Include the named setting with a value, set it in LearnDash first, or leave those items out. Nothing was changed.', 'lms-gearbox' );
	if ( isset( $rules['prerequisite'], $active['prerequisite'] ) && 'on' === $active['prerequisite'] && false !== strpos( implode( ' ', array_keys( $bad ) ), $label( '__prerequisite_list' ) ) ) {
		// rev32: the prerequisite list is not a Gearbox setting — say where to set it.
		$tail .= ' ' . __( 'The prerequisite quizzes are chosen on each quiz’s own LearnDash settings screen.', 'lms-gearbox' );
	}
	if ( false !== strpos( implode( ' ', array_keys( $bad ) ), $label( '__course_prerequisite_list' ) ) ) {
		// rev35g: the prerequisite course list is not a Gearbox setting either.
		$tail .= ' ' . __( 'The prerequisite courses are chosen on each course’s own LearnDash settings screen.', 'lms-gearbox' );
	}
	return implode( '. ', $parts ) . '. ' . $tail;
}

/**
 * The same Video / Assignment / Timer rule for ONE item, checked again right
 * before the background writer changes it (rev28).
 *
 * The preview and the Apply request check the items when the batch is
 * queued. A setting changed in LearnDash after that (before the item is
 * written) would otherwise leave two of them on. Called under the item's
 * post lock with LearnDash's current stored settings; on a conflict the item
 * is left unchanged and recorded as failed with this reason.
 *
 * @since 1.0.1 (rev28)
 *
 * @param string $post_type 'lesson' or 'topic' (others: no check).
 * @param int    $post_id   Item ID.
 * @param array  $settings  Settings this item is about to receive.
 * @return string Reason, or '' when the item can be written.
 */
function lmsgb_content_mode_item_conflict( $post_type, $post_id, $settings ) {
	if ( ! in_array( $post_type, array( 'lesson', 'topic' ), true ) || ! function_exists( 'lmsgb_settings_field_defs' ) ) {
		return '';
	}
	wp_cache_delete( (int) $post_id, 'post_meta' ); // Read what LearnDash has now.
	$defs = lmsgb_settings_field_defs( $post_type );
	if ( '' === lmsgb_content_mode_conflicts( $post_type, array( (int) $post_id ), (array) $settings, $defs, false ) ) {
		return '';
	}
	$pt     = 'topic' === $post_type ? 'sfwd-topic' : 'sfwd-lessons';
	$m      = get_post_meta( (int) $post_id, '_' . $pt, true );
	$m      = is_array( $m ) ? $m : array();
	$on     = '';
	$others = array();
	foreach ( $defs as $key => $meta ) {
		if ( ! is_array( $meta ) || empty( $meta['exclusive'] ) ) {
			continue;
		}
		$name = preg_replace( '/^' . preg_quote( __( 'Enable', 'lms-gearbox' ), '/' ) . '\\s+/u', '', isset( $meta['label'] ) ? (string) $meta['label'] : (string) $key );
		if ( isset( $settings[ $key ] ) && 'on' === $settings[ $key ] ) {
			$on = $name;
		} elseif ( ! array_key_exists( $key, (array) $settings ) && isset( $m[ $pt . '_' . $key ] ) && 'on' === lmsgb_ld_canon_value( $post_type, $key, $m[ $pt . '_' . $key ] ) ) { // rev35b
			$others[] = $name;
		}
	}
	return sprintf(
		/* translators: 1: settings now on in LearnDash, 2: setting the batch turns on */
		__( 'Left unchanged: %1$s is now on for this item in LearnDash (changed after this batch was queued), so turning on %2$s would leave two on — LearnDash keeps only one. Turn %1$s off, or include it set to Off, then apply again.', 'lms-gearbox' ),
		implode( ' / ', $others ),
		$on
	);
}

/**
 * Questions that an existing quiz uses (rev35, H-1).
 *
 * LearnDash links a question to its quizzes in three ways: the question's
 * `quiz_id` meta (primary quiz), the per-quiz `ld_quiz_{ID}` meta, and the
 * quiz's own `ld_quiz_questions` list. With "Shared Quiz Questions" on, the
 * Quiz Builder saves new questions with `quiz_id` 0 and LearnDash removes
 * `quiz_id` from questions shared by several quizzes, so `quiz_id` alone is
 * not enough. A question counts as in use when ANY existing quiz (any status,
 * trash included) references it in any of the three ways.
 *
 * @since 1.0.1 (rev35)
 *
 * @return array<int,bool> Question ID => true.
 */
function lmsgb_questions_in_use() {
	global $wpdb;
	static $cache = null;
	if ( null !== $cache ) {
		return $cache;
	}
	$quizzes = array_flip( array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s", 'sfwd-quiz' ) ) ) );
	$used    = array();
	// 1. Primary quiz.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", 'quiz_id' ) ) as $r ) {
		if ( isset( $quizzes[ (int) $r->meta_value ] ) ) {
			$used[ (int) $r->post_id ] = true;
		}
	}
	// 2. Shared questions: ld_quiz_{quiz ID} on the question.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( 'ld_quiz_' ) . '%' ) ) as $r ) {
		if ( preg_match( '/^ld_quiz_(\d+)$/', $r->meta_key, $m ) && isset( $quizzes[ (int) $m[1] ] ) ) {
			$used[ (int) $r->post_id ] = true;
		}
	}
	// 3. The quiz's own question list.
	foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", 'ld_quiz_questions' ) ) as $r ) {
		if ( ! isset( $quizzes[ (int) $r->post_id ] ) ) {
			continue;
		}
		$list = maybe_unserialize( $r->meta_value );
		if ( is_array( $list ) ) {
			foreach ( array_keys( $list ) as $qid ) {
				$used[ (int) $qid ] = true;
			}
		}
	}
	$cache = $used;
	return $used;
}

/**
 * Is a LearnDash question an orphan (no existing quiz uses it)? (rev35, H-1)
 *
 * @since 1.0.1 (rev35)
 *
 * @param int $question_id Question post ID.
 * @return bool
 */
function lmsgb_question_is_orphan( $question_id ) {
	$used = lmsgb_questions_in_use();
	return ! isset( $used[ (int) $question_id ] );
}

/**
 * Release schedule: a specific date that LearnDash would never use (rev34, R33-01).
 *
 * LearnDash releases a lesson or topic by its enrollment delay ("Visible After
 * (days)") first, and only looks at "Visible After Specific Date" when there is
 * no delay (ld_lesson_access_from()). Its own edit form therefore clears the
 * delay when the date is chosen. A request that sets a date while an item keeps
 * a delay would save a date LearnDash ignores. Such a request is refused before
 * anything is written, naming the items; it goes through only when it also
 * includes "Visible After (days)" set to 0 (the explicit switch from the delay
 * to the date). Gearbox never clears the delay on its own. Preview, Apply and
 * the background writer (per item, right before writing) use this rule.
 *
 * @since 1.0.1 (rev34)
 *
 * @param string $post_type  'lesson' or 'topic' (others: no check).
 * @param int[]  $ids        Items the request would update.
 * @param array  $settings   Validated settings of the request (key => value).
 * @param bool   $check_caps Skip items the current user cannot edit (Apply skips them too).
 * @return string Error message, or '' when the date would take effect for every item.
 */
function lmsgb_schedule_shadow_conflicts( $post_type, $ids, $settings, $check_caps = true ) {
	$pts = array( 'lesson' => 'sfwd-lessons', 'topic' => 'sfwd-topic' );
	if ( ! isset( $pts[ $post_type ] ) || ! is_array( $settings ) || ! array_key_exists( 'visible_after_specific_date', $settings ) ) {
		return '';
	}
	$date = is_scalar( $settings['visible_after_specific_date'] ) ? trim( (string) $settings['visible_after_specific_date'] ) : '';
	if ( '' === $date ) {
		return ''; // Removing the date: nothing can hide it.
	}
	$noun_one   = 'topic' === $post_type ? __( 'topic', 'lms-gearbox' ) : __( 'lesson', 'lms-gearbox' );
	$days_label = __( 'Visible After (days)', 'lms-gearbox' );
	$date_label = __( 'Visible After Specific Date', 'lms-gearbox' );
	if ( array_key_exists( 'visible_after', $settings ) ) {
		if ( absint( $settings['visible_after'] ) > 0 ) {
			/* translators: 1: "Visible After (days)", 2: "Visible After Specific Date" */
			return sprintf( __( '“%1$s” and “%2$s” are both set in this request. LearnDash releases by the days and ignores the date. Set “%1$s” to 0 to release on the date, or leave the date out. Nothing was changed.', 'lms-gearbox' ), $days_label, $date_label );
		}
		return ''; // Explicit switch: the delay is set to 0 together with the date.
	}
	$pt  = $pts[ $post_type ];
	$ids = array_values( array_filter( array_unique( array_map( 'absint', (array) $ids ) ), function ( $id ) use ( $pt, $check_caps ) {
		return $id && get_post_type( $id ) === $pt && ( ! $check_caps || current_user_can( 'edit_post', $id ) );
	} ) );
	$hit = array(); // id => days.
	foreach ( array_chunk( $ids, 200 ) as $chunk ) {
		update_meta_cache( 'post', $chunk );
		foreach ( $chunk as $id ) {
			$m    = get_post_meta( $id, '_' . $pt, true );
			$days = ( is_array( $m ) && isset( $m[ $pt . '_visible_after' ] ) && is_scalar( $m[ $pt . '_visible_after' ] ) ) ? absint( $m[ $pt . '_visible_after' ] ) : 0;
			if ( $days > 0 ) {
				$hit[ $id ] = $days;
			}
		}
	}
	if ( empty( $hit ) ) {
		return '';
	}
	$names = array();
	foreach ( array_slice( $hit, 0, 5, true ) as $id => $days ) {
		$t = lmsgb_plain_title( $id );
		/* translators: 1: item title, 2: item ID, 3: number of days */
		$names[] = sprintf( _n( '%1$s (ID %2$d, %3$d day after enrollment)', '%1$s (ID %2$d, %3$d days after enrollment)', $days, 'lms-gearbox' ), '' !== $t ? $t : '#' . $id, $id, $days );
	}
	$more = count( $hit ) > 5 ? ' ' . sprintf( /* translators: %d: number of further items */ __( '(+%d more)', 'lms-gearbox' ), count( $hit ) - 5 ) : '';
	$noun = 'topic' === $post_type ? _n( 'topic', 'topics', count( $hit ), 'lms-gearbox' ) : _n( 'lesson', 'lessons', count( $hit ), 'lms-gearbox' );
	return sprintf(
		/* translators: 1: "Visible After Specific Date", 2: number of items, 3: "topic(s)"/"lesson(s)", 4: item list, 5: "Visible After (days)" */
		__( '“%1$s” would not take effect for %2$d %3$s: %4$s. LearnDash releases these by their enrollment delay and ignores a specific date while a delay is set. To release them on the date, also include “%5$s” set to 0 (this removes the delay), or leave those items out. Nothing was changed.', 'lms-gearbox' ),
		$date_label,
		count( $hit ),
		$noun,
		implode( ', ', $names ) . $more,
		$days_label
	);
}

/**
 * The same release-schedule rule for ONE item, checked again right before the
 * background writer changes it (rev34, R33-01): a delay set in LearnDash after
 * the batch was queued must not make the queued date silently ineffective.
 *
 * @since 1.0.1 (rev34)
 *
 * @param string $post_type 'lesson' or 'topic'.
 * @param int    $post_id   Item ID.
 * @param array  $settings  Settings this item is about to receive.
 * @return string Reason, or '' when the item can be written.
 */
function lmsgb_schedule_shadow_item_conflict( $post_type, $post_id, $settings ) {
	if ( ! in_array( $post_type, array( 'lesson', 'topic' ), true ) ) {
		return '';
	}
	wp_cache_delete( (int) $post_id, 'post_meta' ); // Read what LearnDash has now.
	if ( '' === lmsgb_schedule_shadow_conflicts( $post_type, array( (int) $post_id ), (array) $settings, false ) ) {
		return '';
	}
	$pt   = 'topic' === $post_type ? 'sfwd-topic' : 'sfwd-lessons';
	$m    = get_post_meta( (int) $post_id, '_' . $pt, true );
	$days = ( is_array( $m ) && isset( $m[ $pt . '_visible_after' ] ) ) ? absint( $m[ $pt . '_visible_after' ] ) : 0;
	return sprintf(
		/* translators: %d: number of days */
		_n( 'Left unchanged: this item now has an enrollment delay of %d day in LearnDash (set after this batch was queued), so the specific date would be ignored. Include “Visible After (days)” set to 0 together with the date, then apply again.', 'Left unchanged: this item now has an enrollment delay of %d days in LearnDash (set after this batch was queued), so the specific date would be ignored. Include “Visible After (days)” set to 0 together with the date, then apply again.', $days, 'lms-gearbox' ),
		$days
	);
}

if ( ! function_exists( 'lmsgb_ld_date_moment' ) ) :
/**
 * The moment (Unix timestamp) LearnDash reads from a release-date value
 * (rev35, M-3): a number is a timestamp (what LearnDash's own Save stores);
 * text such as "2026-12-31" (what Gearbox stores) is parsed the way
 * ld_lesson_access_from() parses it. Null when empty or unreadable.
 *
 * @since 1.0.1 (rev35)
 *
 * @param mixed $value Stored value.
 * @return int|null
 */
function lmsgb_ld_date_moment( $value ) {
	if ( ! is_scalar( $value ) || '' === trim( (string) $value ) || '0' === trim( (string) $value ) ) {
		return null;
	}
	if ( is_numeric( $value ) ) {
		return (int) $value;
	}
	if ( function_exists( 'learndash_get_timestamp_from_date_string' ) ) {
		$ts = learndash_get_timestamp_from_date_string( (string) $value, true );
		return $ts ? (int) $ts : null;
	}
	$ts = strtotime( (string) $value );
	return false === $ts ? null : (int) $ts;
}

/**
 * The value LearnDash's own Save stores for a specific release date (rev35c):
 * the Unix timestamp of 00:00 site time on that date ("2027-03-15" → the GMT
 * moment of local midnight). A timestamp or an empty value is returned as it is.
 *
 * @since 1.0.1 (rev35c)
 *
 * @param mixed $value "YYYY-MM-DD", a timestamp, or ''.
 * @return int|string
 */
function lmsgb_ld_date_timestamp( $value ) {
	if ( ! is_scalar( $value ) ) {
		return '';
	}
	$value = trim( (string) $value );
	if ( '' === $value || is_numeric( $value ) ) {
		return '' === $value ? '' : (int) $value;
	}
	if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m ) ) {
		$gmt = get_gmt_from_date( sprintf( '%04d-%02d-%02d 00:00:00', $m[1], $m[2], $m[3] ), 'Y-m-d H:i:s' );
		$ts  = strtotime( $gmt . ' UTC' );
		return $ts ? (int) $ts : $value;
	}
	return $value;
}

/**
 * A release-date value as a readable site date (rev35, M-3): never a raw
 * timestamp. "2026-12-31", or "2026-12-31 09:30" when LearnDash saved a time.
 *
 * @since 1.0.1 (rev35)
 *
 * @param mixed $value Stored value.
 * @return string
 */
function lmsgb_display_ld_date( $value ) {
	if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
		return is_scalar( $value ) ? (string) $value : '';
	}
	if ( 0 === (int) $value ) {
		return '';
	}
	$ts = (int) $value;
	return '00:00' === wp_date( 'H:i', $ts ) ? wp_date( 'Y-m-d', $ts ) : wp_date( 'Y-m-d H:i', $ts );
}

/**
 * A setting value as the editor shows it, for Preview and History only
 * (rev35, L-6): On/Off for switches, the option label for a choice ("Free
 * Form", not "on"), a date for a release date, readable rich text. Returns
 * TEXT the caller escapes. Stored values are never changed.
 *
 * @since 1.0.1 (rev35)
 *
 * @param string $key   Editor field key.
 * @param mixed  $value Value.
 * @param array  $def   Field definition (type, options).
 * @return string
 */
function lmsgb_setting_display( $key, $value, $def ) {
	$def = is_array( $def ) ? $def : array();
	if ( is_array( $value ) ) {
		return (string) wp_json_encode( $value );
	}
	$str = (string) $value;
	if ( '' === $str && 'course_price_type' === preg_replace( '/^sfwd-courses_/', '', (string) $key ) ) {
		// rev35h: a course never saved in LearnDash has no price type; LearnDash
		// shows and treats it as its default (Free), so show that too.
		$d   = defined( 'LEARNDASH_DEFAULT_COURSE_PRICE_TYPE' ) ? (string) LEARNDASH_DEFAULT_COURSE_PRICE_TYPE : 'free';
		$lbl = ( ! empty( $def['options'] ) && isset( $def['options'][ $d ] ) ) ? wp_strip_all_tags( (string) $def['options'][ $d ] ) : ucfirst( $d );
		/* translators: %s: LearnDash's default price type, e.g. Free */
		return sprintf( __( 'Not saved yet (LearnDash shows %s)', 'lms-gearbox' ), $lbl );
	}
	if ( '' === $str && ! empty( $def['options'][''] ) && false !== strpos( (string) $def['options'][''], '…' ) ) {
		return ''; // rev35d: a "Select…" placeholder is not a value (shown as "(empty)").
	}
	if ( ! empty( $def['options'] ) && is_array( $def['options'] ) && array_key_exists( $str, $def['options'] ) && '' !== (string) $def['options'][ $str ] ) {
		return wp_strip_all_tags( (string) $def['options'][ $str ] );
	}
	if ( isset( $def['type'] ) && 'checkbox' === $def['type'] ) {
		return ( 'on' === $str || '1' === $str ) ? __( 'On', 'lms-gearbox' ) : __( 'Off', 'lms-gearbox' );
	}
	if ( 'visible_after_specific_date' === $key ) {
		return lmsgb_display_ld_date( $str );
	}
	if ( isset( $def['type'] ) && 'textarea' === $def['type'] ) {
		return lmsgb_display_text( $str );
	}
	return $str;
}
endif;

/**
 * Stored rich text (saved through wp_kses_post(), which writes "&" as
 * "&amp;") as readable plain TEXT for display: entities decoded. The caller's
 * output must still escape it — it is never meant to be rendered as HTML.
 * Display only; stored values are never rewritten.
 *
 * @since 1.0.1 (rev30)
 *
 * @param mixed $value Stored value.
 * @return string
 */
function lmsgb_display_text( $value ) {
	// rev37 (G1): LearnDash decodes Materials once (wp_specialchars_decode) before
	// the browser reads the entities, so "&amp;lt;" (stored for a typed "<") reads "<".
	return is_scalar( $value ) ? html_entity_decode( wp_specialchars_decode( (string) $value, ENT_QUOTES ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
}

/**
 * An item title as plain TEXT for screens that escape it themselves (rev32,
 * F-09). get_the_title() returns HTML (curly quotes as "&#8217;", "&" as
 * "&amp;"), which showed literally once escaped again ("Children&#8217;s").
 * Tags are removed and entities decoded; every caller must still escape.
 *
 * @since 1.0.1 (rev32)
 *
 * @param int $post_id Post ID.
 * @return string
 */
function lmsgb_plain_title( $post_id ) {
	$t = html_entity_decode( wp_strip_all_tags( get_the_title( (int) $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	// rev35i: an untitled item reads "(no title)", as in WordPress's lists.
	return '' === trim( $t ) ? __( '(no title)', 'lms-gearbox' ) : $t;
}

/**
 * Validate the enabled fields of the current request ($_POST['settings']).
 *
 * @since 4.2.3
 *
 * @param string[] $enabled_fields Field keys the user enabled.
 * @param array    $valid_keys     field key => definition.
 * @return array{settings:array,errors:array}
 */
function lmsgb_validate_settings_input( $enabled_fields, $valid_keys ) {
	$wanted = array(); // Enabled, declared fields (in the order enabled), '' when not posted.
	foreach ( (array) $enabled_fields as $field_key ) {
		if ( isset( $valid_keys[ $field_key ] ) ) {
			$wanted[ $field_key ] = '';
		}
	}
	// rev37 (WPORG-9): read and sanitised in one expression. Only the declared
	// fields are taken; lmsgb_validate_settings_values() is the per-field
	// sanitiser (type, range, allowed choices, HTML filtering) and refuses what
	// it cannot accept. Unslash once at the boundary; writers re-slash for
	// update_post_meta(). Callers verify the nonce.
	return lmsgb_validate_settings_values(
		array_replace( $wanted, isset( $_POST['settings'] ) && is_array( $_POST['settings'] ) ? array_intersect_key( wp_unslash( $_POST['settings'] ), $wanted ) : array() ), // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.NonceVerification.Missing -- sanitised by lmsgb_validate_settings_values() in this expression.
		$valid_keys
	);
}

/**
 * Sanitize the enabled fields (legacy entry point).
 *
 * @since 1.0.0
 * @since 4.2.3 Delegates to lmsgb_validate_settings_input(): an invalid field
 *              is LEFT OUT (never coerced, e.g. text → 0). Callers that apply
 *              changes must use lmsgb_validate_settings_input() and reject
 *              the request when it reports errors.
 *
 * @param string[] $enabled_fields Field keys the user enabled.
 * @param array    $valid_keys     field key => definition.
 * @return array
 */
function lmsgb_sanitize_settings_input( $enabled_fields, $valid_keys ) {
	$checked = lmsgb_validate_settings_input( $enabled_fields, $valid_keys );
	return $checked['settings'];
}

/**
 * Flat field definitions for an item type (course: Core; lesson/topic/quiz:
 * Bulk Settings), or an empty array when that type's fields are unavailable.
 *
 * @since 4.2.3
 *
 * @param string $post_type course|lesson|topic|quiz.
 * @return array
 */
function lmsgb_settings_field_defs( $post_type ) {
	$func = 'lmsgb_get_' . sanitize_key( $post_type ) . '_settings_fields';
	$defs = array();
	if ( in_array( $post_type, array( 'course', 'lesson', 'topic', 'quiz' ), true ) && function_exists( $func ) ) {
		foreach ( (array) call_user_func( $func ) as $section ) {
			if ( isset( $section['fields'] ) && is_array( $section['fields'] ) ) {
				foreach ( $section['fields'] as $k => $d ) {
					$defs[ $k ] = $d;
				}
			}
		}
	}
	return $defs;
}

/**
 * One message for invalid input (nothing was changed).
 *
 * @since 4.2.3
 *
 * @param array $errors field key => message.
 * @return string
 */
function lmsgb_settings_errors_message( $errors ) {
	/* translators: %s: list of problems */
	return sprintf( __( 'Nothing was changed. Please correct: %s', 'lms-gearbox' ), implode( ' ', array_values( (array) $errors ) ) );
}

/*--------------------------------------------------------------
 * 3. CAPABILITY / ACCESS LAYER
 *--------------------------------------------------------------*/

/**
 * Pages that are always administrator-only (global settings / dashboard).
 *
 * @since 4.2.0
 *
 * @return string[]
 */
function lmsgb_admin_only_pages() {
	return array( 'lms-gearbox', 'lmsgb-settings', 'lmsgb-addons', 'lmsgb-licenses' );
}

/**
 * Central tool-access policy.
 *
 * Administrators (manage_options) can use every tool. Other users can use a
 * tool page when ALL of these hold:
 *   - the tool currently exists (its add-on / free tool is registered),
 *   - an administrator granted one of the user's roles in Settings →
 *     Permissions,
 *   - the user can edit posts at all (baseline for content tools).
 * Object-level checks (edit_post / delete_post per item) are still applied
 * by every handler that reads or writes specific items.
 *
 * @since 3.2.0
 * @since 4.2.0 Central policy for menus, pages and AJAX; user argument.
 *
 * @param string   $page_slug Page slug (e.g., 'lmsgb-quiz-settings').
 * @param int|null $user_id   User ID (default current user).
 * @return bool
 */
function lmsgb_user_can_access( $page_slug, $user_id = null ) {
	$user = null === $user_id ? wp_get_current_user() : get_userdata( (int) $user_id );
	if ( ! $user || ! $user->exists() ) {
		return false;
	}
	if ( user_can( $user, 'manage_options' ) ) {
		return true;
	}
	if ( in_array( $page_slug, lmsgb_admin_only_pages(), true ) || ! user_can( $user, 'edit_posts' ) ) {
		return false;
	}
	if ( function_exists( 'lmsgb_available_tools' ) ) {
		$tools = lmsgb_available_tools();
		if ( ! isset( $tools[ $page_slug ] ) ) {
			return false;
		}
	}

	$caps = get_option( 'lmsgb_capabilities', array() );
	if ( empty( $caps[ $page_slug ] ) ) {
		return false; // Default: admin-only.
	}
	$allowed = (bool) array_intersect( (array) $user->roles, (array) $caps[ $page_slug ] );

	/**
	 * Filter whether a user may use an LMS Gearbox tool page.
	 *
	 * @since 4.2.0
	 *
	 * @param bool    $allowed   Policy result.
	 * @param string  $page_slug Tool page slug.
	 * @param WP_User $user      User.
	 */
	return (bool) apply_filters( 'lmsgb_user_can_access', $allowed, $page_slug, $user );
}

/**
 * Can the user access at least one of the given tools?
 *
 * @since 4.2.0
 *
 * @param string[] $slugs Page slugs.
 * @return bool
 */
function lmsgb_user_can_access_any( $slugs ) {
	foreach ( (array) $slugs as $slug ) {
		if ( lmsgb_user_can_access( $slug ) ) {
			return true;
		}
	}
	return false;
}

/**
 * The four bulk editors that make up the single "Bulk Settings" tool, in
 * tab order: Courses (free, Core) | Lessons | Topics | Quizzes (Bulk add-on).
 *
 * @since 4.2.5
 *
 * @return string[] Page slugs.
 */
function lmsgb_bulk_editor_slugs() {
	return array( 'lmsgb-bulk-editor', 'lmsgb-lesson-settings', 'lmsgb-topic-settings', 'lmsgb-quiz-settings' );
}

/**
 * Bulk editor page slug for an item type.
 *
 * @since 4.2.0
 *
 * @param string $type course|lesson|topic|quiz (or sfwd-* post type).
 * @return string
 */
function lmsgb_bulk_page_for_type( $type ) {
	$map = array(
		'course'       => 'lmsgb-bulk-editor',
		'lesson'       => 'lmsgb-lesson-settings',
		'topic'        => 'lmsgb-topic-settings',
		'quiz'         => 'lmsgb-quiz-settings',
		'sfwd-courses' => 'lmsgb-bulk-editor',
		'sfwd-lessons' => 'lmsgb-lesson-settings',
		'sfwd-topic'   => 'lmsgb-topic-settings',
		'sfwd-quiz'    => 'lmsgb-quiz-settings',
	);
	return isset( $map[ $type ] ) ? $map[ $type ] : '';
}

/**
 * Map LMS Gearbox meta capabilities used by the admin menu:
 *   lmsgb_access            — any tool (top-level menu);
 *   lmsgb_tool_{page-slug}  — one tool page.
 *
 * @since 4.2.0
 *
 * @param string[] $caps    Primitive caps.
 * @param string   $cap     Requested cap.
 * @param int      $user_id User ID.
 * @return string[]
 */
function lmsgb_map_meta_cap( $caps, $cap, $user_id ) {
	if ( 'lmsgb_access' === $cap ) {
		if ( user_can( $user_id, 'manage_options' ) ) {
			return array( 'exist' );
		}
		$tools = function_exists( 'lmsgb_available_tools' ) ? array_keys( lmsgb_available_tools() ) : array();
		foreach ( $tools as $slug ) {
			if ( lmsgb_user_can_access( $slug, $user_id ) ) {
				return array( 'exist' );
			}
		}
		return array( 'do_not_allow' );
	}
	if ( 0 === strpos( $cap, 'lmsgb_tool_' ) ) {
		return lmsgb_user_can_access( substr( $cap, 11 ), $user_id ) ? array( 'exist' ) : array( 'do_not_allow' );
	}
	return $caps;
}
add_filter( 'map_meta_cap', 'lmsgb_map_meta_cap', 10, 3 );

/**
 * Canonical string form of a LearnDash setting value (for comparisons).
 *
 * A missing value, null, false and '' are all equivalent ('').
 *
 * @since 4.2.0
 *
 * @param mixed $value Value.
 * @return string
 */
function lmsgb_setting_value_string( $value ) {
	if ( null === $value || false === $value ) {
		return '';
	}
	if ( true === $value ) {
		return '1';
	}
	if ( is_array( $value ) || is_object( $value ) ) {
		return (string) wp_json_encode( $value );
	}
	return (string) $value;
}

/**
 * The on-screen label of a Gearbox setting, for messages (rev32: failure
 * reasons showed the internal key, e.g. "course_points").
 *
 * @param string $post_type LearnDash post type slug.
 * @param string $key       Unprefixed setting key.
 * @return string Label, or the key when no label is known.
 */
function lmsgb_setting_label( $post_type, $key ) {
	$map = array(
		'sfwd-courses' => 'lmsgb_get_course_settings_fields',
		'sfwd-lessons' => 'lmsgb_get_lesson_settings_fields',
		'sfwd-topic'   => 'lmsgb_get_topic_settings_fields',
		'sfwd-quiz'    => 'lmsgb_get_quiz_settings_fields',
	);
	if ( isset( $map[ $post_type ] ) && function_exists( $map[ $post_type ] ) ) {
		foreach ( (array) call_user_func( $map[ $post_type ] ) as $section ) {
			if ( isset( $section['fields'][ $key ]['label'] ) ) {
				return trim( preg_replace( '/\s*\?$/', '', wp_strip_all_tags( (string) $section['fields'][ $key ]['label'] ) ) );
			}
		}
	}
	return (string) $key;
}

/**
 * Verify that settings really persisted in a post's serialized LearnDash meta.
 *
 * Reads the meta fresh from the database (cache bypassed) so a failed or
 * filtered write is reported instead of being counted as a success.
 *
 * @since 4.2.0
 *
 * @param int    $post_id   Post ID.
 * @param string $post_type LearnDash post type slug (e.g. 'sfwd-courses').
 * @param array  $settings  Unprefixed key => expected value.
 * @return true|WP_Error
 */
function lmsgb_verify_settings_saved( $post_id, $post_type, $settings ) {
	wp_cache_delete( $post_id, 'post_meta' );
	$meta = get_post_meta( $post_id, '_' . $post_type, true );
	$meta = is_array( $meta ) ? $meta : array();

	foreach ( (array) $settings as $key => $value ) {
		$stored = isset( $meta[ $post_type . '_' . $key ] ) ? $meta[ $post_type . '_' . $key ] : null;
		if ( lmsgb_setting_value_string( $stored ) !== lmsgb_setting_value_string( $value ) ) {
			return new WP_Error(
				'lmsgb_write_failed',
				/* translators: %s: setting name */
				sprintf( __( 'Setting "%s" did not save.', 'lms-gearbox' ), lmsgb_setting_label( $post_type, $key ) )
			);
		}
	}
	return true;
}

/**
 * LearnDash settings that learndash_update_setting() mirrors into separate
 * post meta (LearnDash 5.x includes/settings/settings-functions.php).
 *
 * Mode: raw      = meta always written with the value;
 *       absint   = meta written as absint( value );
 *       nonempty = meta written when non-empty, DELETED when empty;
 *       points   = learndash_format_course_points(), deleted when empty;
 *       bool     = read by LearnDash as a boolean (the WPProQuiz mapper
 *                  re-saves it as 1/'' — 'on' and '1' are equivalent).
 *
 * Structural relations (course, lesson, quiz, quiz_pro, course_access_list,
 * exam_challenge) are NOT settings and are never bulk-written.
 *
 * @since 4.2.1
 *
 * @return array setting key => array( meta key, mode ).
 */
function lmsgb_ld_mirror_map() {
	return array(
		'course_price_type'        => array( '_ld_price_type', 'raw' ),
		'certificate'              => array( '_ld_certificate', 'raw' ),
		'threshold'                => array( '_ld_certificate_threshold', 'raw' ),
		'course_points'            => array( 'course_points', 'points' ),
		'course_price_billing_t3'  => array( 'course_price_billing_t3', 'nonempty' ),
		'course_price_billing_p3'  => array( 'course_price_billing_p3', 'nonempty' ),
		'course_trial_duration_t1' => array( 'course_trial_duration_t1', 'nonempty' ),
		'course_trial_duration_p1' => array( 'course_trial_duration_p1', 'nonempty' ),
		'viewProfileStatistics'    => array( '_viewProfileStatistics', 'bool' ),
		'timeLimitCookie'          => array( '_timeLimitCookie', 'absint' ),
	);
}

/**
 * Verify LearnDash's mirrored side-meta matches the given setting values.
 *
 * Reads fresh from the database. A side-meta write that failed while the
 * serialized array write succeeded is reported as an error.
 *
 * @since 4.2.1
 *
 * @param int   $post_id  Post ID.
 * @param array $settings Unprefixed setting key => value LearnDash should mirror.
 * @return true|WP_Error
 */
function lmsgb_verify_ld_mirrors( $post_id, $settings ) {
	$map = lmsgb_ld_mirror_map();
	wp_cache_delete( $post_id, 'post_meta' );
	foreach ( (array) $settings as $key => $value ) {
		if ( ! isset( $map[ $key ] ) ) {
			continue;
		}
		list( $meta_key, $mode ) = $map[ $key ];
		$exists = metadata_exists( 'post', $post_id, $meta_key );
		$stored = lmsgb_setting_value_string( get_post_meta( $post_id, $meta_key, true ) );
		$want   = true;
		switch ( $mode ) {
			case 'absint':
				$expect = (string) absint( $value );
				break;
			case 'nonempty':
				$want   = ! empty( $value );
				$expect = lmsgb_setting_value_string( $value );
				break;
			case 'bool':
				$truthy = function ( $v ) {
					return ! in_array( lmsgb_setting_value_string( $v ), array( '', '0' ), true );
				};
				// A missing meta reads as false, so only the truth value matters.
				$expect = $truthy( $value ) ? '1' : '';
				$stored = $truthy( get_post_meta( $post_id, $meta_key, true ) ) ? '1' : '';
				$exists = true;
				break;
			case 'points':
				$points = function_exists( 'learndash_format_course_points' ) ? learndash_format_course_points( $value ) : $value;
				$want   = ! empty( $points );
				$expect = lmsgb_setting_value_string( $points );
				break;
			default:
				$expect = lmsgb_setting_value_string( $value );
		}
		if ( $want !== $exists || ( $want && $stored !== $expect ) ) {
			return new WP_Error(
				'lmsgb_mirror_failed',
				/* translators: 1: setting name 2: LearnDash meta key */
				sprintf( __( 'LearnDash side setting for "%1$s" (%2$s) did not save.', 'lms-gearbox' ), lmsgb_setting_label( (string) get_post_type( $post_id ), $key ), $meta_key )
			);
		}
	}
	return true;
}

/**
 * Translate LMS Gearbox quiz UI values to LearnDash SETTING values.
 *
 * The Bulk Settings quiz editor labels several toggles "Hide …" / "Disable …"
 * (UI 'on' = hidden), while LearnDash stores the inverse "show" value in the
 * setting (setting 'on' = shown). Non-inverted keys pass through.
 *
 * @since 4.2.1
 *
 * @param array $settings Unprefixed key => UI value.
 * @return array Unprefixed key => LearnDash setting value.
 */
function lmsgb_quiz_ui_to_ld( $settings ) {
	$inverted = lmsgb_quiz_inverted_keys();
	foreach ( (array) $settings as $k => $v ) {
		if ( isset( $inverted[ $k ] ) ) {
			$settings[ $k ] = ( 'on' === $v || true === $v ) ? '' : 'on';
		}
	}
	return $settings;
}

/**
 * A stored LearnDash setting value in the form Gearbox reads and compares
 * (rev35b): LearnDash 5.x's own Save stores many settings differently from
 * the values its settings form submits, and Gearbox reads both.
 *
 * - true / false → 'on' / '' (LearnDash stores switches as booleans).
 * - The 12 quiz "Hide …" / "Disable …" settings: LearnDash stores a boolean
 *   meaning HIDDEN (same as its quiz engine); the form value 'on' means SHOWN.
 *   A boolean is turned into the form value ('' when hidden, 'on' when shown).
 * - Question Display Mode: LearnDash stores the engine number (0–3) → 'single'
 *   / 'multiple'.
 * - A list (e.g. allowed file extensions) → "pdf,docx".
 * - Text is compared as readable text ("A &amp; B" = "A & B").
 * Used for display and comparison only; stored values are never rewritten.
 *
 * @since 1.0.1 (rev35b)
 *
 * @param string $post_type course|lesson|topic|quiz.
 * @param string $key       Unprefixed setting key.
 * @param mixed  $value     Stored value.
 * @return mixed Scalar in form terms (arrays of non-scalars are returned as they are).
 */
function lmsgb_ld_canon_value( $post_type, $key, $value ) {
	if ( null === $value ) {
		return '';
	}
	// rev35r: LearnDash 4.x stores "Enable Custom Pagination" as 'CUSTOM'
	// (LearnDash 5 stores 'on' and reads an older 'CUSTOM' as on).
	if ( 'course_lesson_per_page' === $key && 'CUSTOM' === $value && in_array( $post_type, array( 'course', 'sfwd-courses' ), true ) ) {
		return 'on';
	}
	if ( 'quiz' === $post_type && is_bool( $value ) ) {
		$inverted = lmsgb_quiz_inverted_keys();
		if ( isset( $inverted[ $key ] ) ) {
			return $value ? '' : 'on'; // Stored "hidden" → form "shown".
		}
	}
	if ( is_bool( $value ) ) {
		return $value ? 'on' : '';
	}
	if ( 'quiz' === $post_type && 'quizModus' === $key && is_numeric( $value ) ) {
		return 3 === (int) $value ? 'multiple' : 'single';
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $v ) {
			if ( ! is_scalar( $v ) ) {
				return $value;
			}
		}
		return implode( ',', array_map( 'trim', array_map( 'strval', array_values( $value ) ) ) );
	}
	if ( is_string( $value ) && false !== strpos( $value, '&' ) ) {
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}
	return is_scalar( $value ) ? (string) $value : $value;
}

/**
 * Translate a stored LearnDash quiz setting to its LMS Gearbox UI value.
 *
 * @since 4.2.1
 *
 * @param string $key   Unprefixed key.
 * @param array  $meta  The quiz's _sfwd-quiz array.
 * @return string UI value ('on' = hidden for inverted keys).
 */
function lmsgb_quiz_ld_to_ui( $key, $meta ) {
	$inverted = lmsgb_quiz_inverted_keys();
	$pk       = 'sfwd-quiz_' . $key;
	// rev35b: LearnDash's own Save stores booleans (and the 12 inverted
	// settings as "hidden"); read both forms.
	if ( ! isset( $inverted[ $key ] ) ) {
		return isset( $meta[ $pk ] ) ? lmsgb_ld_canon_value( 'quiz', $key, $meta[ $pk ] ) : '';
	}
	$ld = array_key_exists( $pk, $meta ) ? lmsgb_ld_canon_value( 'quiz', $key, $meta[ $pk ] ) : $inverted[ $key ];
	return ( 'on' === $ld ) ? '' : 'on';
}

/**
 * The value LearnDash stores for "Enable Custom Pagination" when on (rev35r):
 * 'CUSTOM' before LearnDash 5.0, 'on' from 5.0.
 *
 * @since 1.0.1
 *
 * @return string
 */
function lmsgb_ld_custom_pagination_on_value() {
	return ( defined( 'LEARNDASH_VERSION' ) && version_compare( LEARNDASH_VERSION, '5.0.0', '<' ) ) ? 'CUSTOM' : 'on';
}

/**
 * Undo the backslash loss learndash_update_setting() causes (rev35p).
 *
 * learndash_update_setting() re-saves the whole settings array through
 * update_post_meta() without slashing it, so every call removes one level of
 * backslashes from every OTHER stored setting. Given the array read before
 * those calls, put back each untouched setting whose stored value is only
 * that unslashed copy; real changes LearnDash made are kept.
 *
 * @since 1.0.1
 *
 * @param array $pre   Settings array read before the learndash_update_setting() calls.
 * @param array $fresh Settings array read after them.
 * @param array $skip  Prefixed keys the change itself wrote (left as they are).
 * @param int   $calls How many learndash_update_setting() calls were made.
 * @return array $fresh with the stripped values put back.
 */
function lmsgb_unslash_repair( $pre, $fresh, $skip, $calls ) {
	if ( ! is_array( $pre ) || ! is_array( $fresh ) ) {
		return $fresh;
	}
	$skip  = array_flip( (array) $skip );
	$calls = max( 1, (int) $calls );
	foreach ( $pre as $k => $v ) {
		if ( isset( $skip[ $k ] ) || ! array_key_exists( $k, $fresh ) || $fresh[ $k ] === $v ) {
			continue;
		}
		$u = $v;
		for ( $i = 0; $i < $calls; $i++ ) {
			$u = wp_unslash( $u );
			if ( $u === $fresh[ $k ] ) {
				$fresh[ $k ] = $v;
				break;
			}
		}
	}
	return $fresh;
}

/**
 * Single-mode-only quiz settings in a change that LearnDash would not use (rev35n).
 *
 * Show Back Button and Feedback Timing belong to Single display mode. For a quiz
 * whose engine is in Multiple mode, and a change that does not set Question
 * Display Mode, LearnDash neither shows nor uses them.
 *
 * @since 1.0.1
 *
 * @param int   $quiz_id  Quiz post ID.
 * @param array $settings Settings of the change (unprefixed keys).
 * @return string[] Keys of $settings to leave out (empty when none).
 */
function lmsgb_quiz_single_only_keys_unused( $quiz_id, $settings ) {
	$settings = (array) $settings;
	$keys     = array_values( array_intersect( array( 'quizModus_single_back_button', 'quizModus_single_feedback' ), array_keys( $settings ) ) );
	if ( ! $keys || array_key_exists( 'quizModus', $settings ) ) {
		return array();
	}
	if ( ! function_exists( 'lmsgb_sync_quiz_mode_state' ) && function_exists( 'lmsgb_require_shared_module' ) ) {
		lmsgb_require_shared_module( 'sync' );
	}
	$state = function_exists( 'lmsgb_sync_quiz_mode_state' ) ? lmsgb_sync_quiz_mode_state( $quiz_id ) : null;
	return ( is_array( $state ) && 3 === (int) $state['quiz_modus'] ) ? $keys : array();
}

/**
 * What LearnDash shows for quiz settings in EDITOR terms, including values it
 * keeps only in the quiz engine (rev35, M-1).
 *
 * When the quiz's settings array holds no value for an engine-held setting
 * (e.g. "Enable Quiz Statistics" on quizzes never saved in LearnDash's form),
 * LearnDash's screen and learndash_get_setting() show the WPProQuiz value.
 * Previews, pairing rules and History use this so "before" is what the admin
 * sees in LearnDash, not an empty array slot.
 *
 * @since 1.0.1 (rev35)
 *
 * @param int      $quiz_id Quiz post ID.
 * @param string[] $keys    Editor setting keys.
 * @param array    $meta    The quiz's _sfwd-quiz array (as read).
 * @return array key => editor value
 */
function lmsgb_quiz_ui_values( $quiz_id, $keys, $meta ) {
	$meta = is_array( $meta ) ? $meta : array();
	$keys = (array) $keys;
	// rev35d: LearnDash shows "Custom Answer Feedback" from its three answer
	// options (on while any of them is shown), all held by the quiz engine.
	$caf_kids = array( 'hideAnswerMessageBox', 'disabledAnswerMark', 'btnViewQuestionHidden' );
	$want_caf = in_array( 'custom_answer_feedback', $keys, true );
	$asked    = $keys;
	if ( $want_caf ) {
		$keys = array_values( array_unique( array_merge( $keys, $caf_kids ) ) );
	}
	if ( ! function_exists( 'lmsgb_sync_quiz_engine_values' ) && function_exists( 'lmsgb_require_shared_module' ) ) {
		lmsgb_require_shared_module( 'sync' );
	}
	// rev35b: LearnDash's quiz screen shows these settings FROM its quiz engine
	// (whatever the settings array holds), so the engine is what counts.
	if ( function_exists( 'lmsgb_sync_quiz_engine_values' ) ) {
		foreach ( (array) lmsgb_sync_quiz_engine_values( $quiz_id, $keys ) as $k => $v ) {
			$meta[ 'sfwd-quiz_' . $k ] = $v; // The engine's value, in LearnDash form terms.
		}
	}
	// Question Display Mode: LearnDash's screen shows the engine's mode.
	$mode_group = array( 'quizModus', 'quizModus_single_feedback', 'quizModus_single_back_button', 'quizModus_multiple_questionsPerPage' );
	if ( array_intersect( $keys, $mode_group ) && function_exists( 'lmsgb_sync_quiz_mode_state' ) && function_exists( 'lmsgb_sync_quiz_mode_settings' ) ) {
		$state = lmsgb_sync_quiz_mode_state( $quiz_id );
		if ( is_array( $state ) ) {
			$ms = lmsgb_sync_quiz_mode_settings( $state );
			foreach ( $mode_group as $mk ) {
				$meta[ 'sfwd-quiz_' . $mk ] = isset( $ms[ $mk ] ) ? $ms[ $mk ] : ( 'quizModus_multiple_questionsPerPage' === $mk ? '0' : '' );
			}
		}
	}
	$out = array();
	foreach ( $keys as $k ) {
		$v         = lmsgb_quiz_ld_to_ui( $k, $meta );
		$out[ $k ] = is_scalar( $v ) ? (string) $v : $v;
	}
	if ( $want_caf ) {
		$shown = false;
		foreach ( $caf_kids as $ck ) {
			$shown = $shown || 'on' !== $out[ $ck ]; // Editor "Hide …" off = shown.
		}
		$out['custom_answer_feedback'] = $shown ? 'on' : '';
	}
	return array_intersect_key( $out, array_flip( $asked ) );
}

/**
 * Quiz toggles whose LearnDash setting is the inverse of the WPProQuiz column
 * and of the LMS Gearbox UI label. Value = what a MISSING setting means to
 * LearnDash ('on' = shown/enabled). Same list as the shared sync module.
 *
 * @since 4.2.1
 *
 * @return array
 */
function lmsgb_quiz_inverted_keys() {
	return array(
		'btnRestartQuizHidden'         => 'on',
		'btnViewQuestionHidden'        => 'on',
		'disabledAnswerMark'           => 'on',
		'hideAnswerMessageBox'         => 'on',
		'hideResultCorrectQuestion'    => 'on',
		'hideResultPoints'             => 'on',
		'hideResultQuizTime'           => 'on',
		'hideQuestionNumbering'        => '',
		'hideQuestionPositionOverview' => '',
		'quizSummaryHide'              => '',
		'skipQuestionDisabled'         => '',
		'titleHidden'                  => '',
	);
}

/**
 * Whether LMS Gearbox keeps its activity log (who changed what and when).
 *
 * The activity log is a free Core feature: it is recorded and shown by Core
 * on every site (LMS Gearbox → Activity Log), and an administrator can turn it
 * off in LMS Gearbox → Settings. It never depends on any add-on.
 *
 * @since 1.0.1 (rev35b)
 * @since 1.1.0 A Core setting ("Keep an activity log", on by default).
 *
 * @return bool
 */
function lmsgb_records_activity() {
	$settings = get_option( 'lmsgb_settings', array() );
	$on       = ! ( is_array( $settings ) && isset( $settings['activity_log'] ) && 'off' === $settings['activity_log'] );

	/**
	 * Filter whether LMS Gearbox records its activity log.
	 *
	 * @since 1.0.1
	 *
	 * @param bool $on True unless the log is turned off in Settings.
	 */
	return (bool) apply_filters( 'lmsgb_record_activity', $on );
}

/**
 * Client IP address to store with a record.
 *
 * Core itself records no IP address: this returns '' unless a plugin supplies
 * one through the `lmsgb_client_ip` filter (for example an add-on that keeps
 * client details, or a site behind a known reverse proxy). Whatever is
 * supplied must be a valid IP address.
 *
 * @since 4.2.0
 * @since 1.1.0 Core no longer reads the address itself.
 *
 * @return string
 */
function lmsgb_get_client_ip() {
	/**
	 * Filter the client IP stored in LMS Gearbox records.
	 *
	 * @since 4.2.0
	 * @since 1.1.0 Receives '' (Core does not read the address).
	 *
	 * @param string $ip ''.
	 */
	$ip = apply_filters( 'lmsgb_client_ip', '' );
	return ( is_string( $ip ) && filter_var( $ip, FILTER_VALIDATE_IP ) ) ? $ip : '';
}

/**
 * Client user agent to store with a record: '' unless a plugin supplies one
 * through the `lmsgb_client_user_agent` filter (Core records none itself).
 *
 * @since 1.1.0
 *
 * @return string
 */
function lmsgb_get_client_user_agent() {
	/**
	 * Filter the browser user agent stored in LMS Gearbox records.
	 *
	 * @since 1.1.0
	 *
	 * @param string $ua ''.
	 */
	$ua = apply_filters( 'lmsgb_client_user_agent', '' );
	return is_string( $ua ) ? mb_substr( sanitize_text_field( $ua ), 0, 512 ) : '';
}

/**
 * Acquire an ownership-safe named lock.
 *
 * The lock row (wp_options, autoload off) stores "<timestamp>|<token>".
 * INSERT IGNORE makes acquisition atomic; a lock older than $ttl may be taken
 * over with a compare-and-swap on the exact stored value. Only the holder of
 * the returned token can renew or release the lock, so a slow worker whose
 * lock expired can never release (or keep renewing) a newer holder's lock.
 *
 * @since 4.2.0
 * @since 4.2.1 Returns an owner token; renewable; ownership-checked release.
 *
 * @param string $name Lock name.
 * @param int    $ttl  Seconds after which an un-renewed lock may be taken over.
 * @return string|false Owner token, or false when the lock is held.
 */
function lmsgb_acquire_lock( $name, $ttl = 300 ) {
	global $wpdb;
	$key   = 'lmsgb_lock_' . md5( $name );
	$token = wp_generate_password( 20, false );
	$value = time() . '|' . $token;

	// INSERT IGNORE is atomic: exactly one concurrent caller inserts the row.
	$inserted = $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'off')", $key, $value ) );
	wp_cache_delete( $key, 'options' );
	wp_cache_delete( 'notoptions', 'options' );
	if ( 1 === (int) $inserted ) {
		return $token;
	}

	$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
	$since   = (int) strtok( $current, '|' );
	if ( '' !== $current && ( time() - $since ) > $ttl ) {
		// Stale: take over only if the row still holds exactly what we read.
		$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $value, $key, $current ) );
		wp_cache_delete( $key, 'options' );
		return 1 === (int) $updated ? $token : false;
	}
	return false;
}

/**
 * Acquire a lock, waiting up to $wait seconds.
 *
 * @since 4.2.1
 *
 * @param string $name Lock name.
 * @param int    $ttl  Lock TTL.
 * @param float  $wait Max seconds to wait.
 * @return string|false Token or false.
 */
function lmsgb_acquire_lock_wait( $name, $ttl, $wait ) {
	$deadline = microtime( true ) + $wait;
	do {
		$token = lmsgb_acquire_lock( $name, $ttl );
		if ( $token ) {
			return $token;
		}
		usleep( 200000 );
	} while ( microtime( true ) < $deadline );
	return false;
}

/**
 * Renew a lock this caller still owns.
 *
 * @since 4.2.1
 *
 * @param string $name  Lock name.
 * @param string $token Owner token.
 * @return bool False when the lock was lost (expired and taken over).
 */
function lmsgb_renew_lock( $name, $token ) {
	global $wpdb;
	if ( ! $token ) {
		return false;
	}
	$key = 'lmsgb_lock_' . md5( $name );
	$n   = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value LIKE %s", time() . '|' . $token, $key, '%|' . $wpdb->esc_like( $token ) ) );
	wp_cache_delete( $key, 'options' );
	if ( 1 === (int) $n ) {
		return true;
	}
	// Same-second renewal changes nothing (0 rows) — still ours?
	return lmsgb_owns_lock( $name, $token );
}

/**
 * Does this token still own the lock?
 *
 * @since 4.2.1
 *
 * @param string $name  Lock name.
 * @param string $token Owner token.
 * @return bool
 */
function lmsgb_owns_lock( $name, $token ) {
	global $wpdb;
	if ( ! $token ) {
		return false;
	}
	$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", 'lmsgb_lock_' . md5( $name ) ) );
	return '' !== $current && substr( $current, -strlen( '|' . $token ) ) === '|' . $token;
}

/**
 * Release a lock — only when the caller still owns it.
 *
 * @since 4.2.0
 * @since 4.2.1 Requires the owner token.
 *
 * @param string $name  Lock name.
 * @param string $token Owner token returned by lmsgb_acquire_lock().
 * @return bool True when this call released the lock.
 */
function lmsgb_release_lock( $name, $token = '' ) {
	global $wpdb;
	if ( ! $token ) {
		return false;
	}
	$key = 'lmsgb_lock_' . md5( $name );
	$n   = $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value LIKE %s", $key, '%|' . $wpdb->esc_like( $token ) ) );
	wp_cache_delete( $key, 'options' );
	return 1 === (int) $n;
}

/**
 * Per-post coordination lock name (bulk apply, restore and replace all take
 * it while they read-modify-write one LearnDash item).
 *
 * @since 4.2.1
 *
 * @param int $post_id Post ID.
 * @return string
 */
function lmsgb_post_lock_name( $post_id ) {
	return 'post_' . absint( $post_id );
}

/**
 * Validate, authorise and dispatch a bulk-apply request, then send JSON.
 *
 * Shared by the Courses (Core) and Lessons/Topics/Quizzes (Bulk) editors.
 * IDs that are not of the expected LearnDash type are dropped; IDs the
 * current user cannot edit are refused (object-level authorisation).
 *
 * @since 4.2.0
 *
 * @param string $type     course|lesson|topic|quiz.
 * @param int[]  $post_ids Candidate post IDs.
 * @param array  $settings Sanitized settings to apply.
 */
function lmsgb_dispatch_bulk_apply( $type, $post_ids, $settings ) {
	$slugs = array(
		'course' => 'sfwd-courses',
		'lesson' => 'sfwd-lessons',
		'topic'  => 'sfwd-topic',
		'quiz'   => 'sfwd-quiz',
	);
	if ( ! isset( $slugs[ $type ] ) ) {
		wp_send_json_error( array( 'message' => __( 'Unsupported item type.', 'lms-gearbox' ) ), 400 );
	}

	$valid  = array();
	$denied = 0;
	foreach ( array_unique( array_filter( array_map( 'absint', (array) $post_ids ) ) ) as $id ) {
		if ( get_post_type( $id ) !== $slugs[ $type ] ) {
			continue;
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			++$denied;
			continue;
		}
		$valid[] = $id;
	}

	if ( empty( $valid ) ) {
		wp_send_json_error( array(
			'message' => $denied
				? __( 'You are not allowed to edit any of the selected items.', 'lms-gearbox' )
				: __( 'No matching items were found.', 'lms-gearbox' ),
		) );
	}

	// rev32 (F-05): settings LearnDash keeps together with another value.
	if ( function_exists( 'lmsgb_ld_pair_expand' ) ) {
		$settings = lmsgb_ld_pair_expand( $type, (array) $settings );
	}
	if ( function_exists( 'lmsgb_ld_pair_conflicts' ) && function_exists( 'lmsgb_settings_field_defs' ) ) {
		$pair = lmsgb_ld_pair_conflicts( $type, $valid, (array) $settings, (array) lmsgb_settings_field_defs( $type ) );
		if ( '' !== $pair ) {
			wp_send_json_error( array( 'message' => $pair, 'invalid' => array( '__pairs' ) ) );
		}
	}
	// rev35 (H-2): LearnDash's one enrollment requirement per course.
	if ( function_exists( 'lmsgb_enrollment_requirement_conflicts' ) ) {
		$req_msg = lmsgb_enrollment_requirement_conflicts( $type, $valid, (array) $settings );
		if ( '' !== $req_msg ) {
			wp_send_json_error( array( 'message' => $req_msg, 'invalid' => array( 'course_prerequisite_enabled', 'course_points_enabled' ) ) );
		}
	}
	// rev34 (R33-01): a specific date LearnDash would ignore because of an enrollment delay.
	if ( function_exists( 'lmsgb_schedule_shadow_conflicts' ) ) {
		$shadow = lmsgb_schedule_shadow_conflicts( $type, $valid, (array) $settings );
		if ( '' !== $shadow ) {
			wp_send_json_error( array( 'message' => $shadow, 'invalid' => array( 'visible_after_specific_date' ) ) );
		}
	}

	$batch_id = $type . '_' . wp_generate_password( 16, false );
	$result   = LMSGB_Background_Processor::schedule_batch( $batch_id, $valid, $type, $settings, get_current_user_id(), lmsgb_get_client_ip() );

	if ( ! empty( $result['error'] ) ) {
		wp_send_json_error( array( 'message' => $result['error'], 'batch_id' => $batch_id ) );
	}

	$skipped_note = $denied
		/* translators: %d: number of items skipped */
		? ' ' . sprintf( _n( '%d item was skipped because you cannot edit it.', '%d items were skipped because you cannot edit them.', $denied, 'lms-gearbox' ), $denied )
		: '';

	if ( 'async' === $result['mode'] ) {
		$queued = (int) $result['scheduled'];
		$msg    = sprintf(
			/* translators: %d: number of items */
			_n( 'Queued %d item for background processing.', 'Queued %d items for background processing.', $queued, 'lms-gearbox' ),
			$queued
		);
		if ( ! empty( $result['enqueue_failed'] ) ) {
			/* translators: %d: number of items */
			$msg .= ' ' . sprintf( _n( '%d item could not be queued.', '%d items could not be queued.', $result['enqueue_failed'], 'lms-gearbox' ), $result['enqueue_failed'] );
		}
		wp_send_json_success( array(
			'mode'           => 'async',
			'batch_id'       => $batch_id,
			'total'          => (int) $result['total'],
			'enqueue_failed' => (int) $result['enqueue_failed'],
			'skipped'        => $denied,
			'message'        => $msg . $skipped_note,
		) );
	}

	$msg = sprintf(
		/* translators: 1: items updated 2: items total */
		_n( 'Updated %1$d of %2$d item.', 'Updated %1$d of %2$d items.', (int) $result['total'], 'lms-gearbox' ), // rev30: singular
		$result['updated'],
		$result['total']
	);
	if ( $result['failed'] ) {
		$msg .= ' ' . ( lmsgb_history_records_changes()
			/* translators: %d: number of items */
			? sprintf( _n( '%d item failed — see History for details.', '%d items failed — see History for details.', $result['failed'], 'lms-gearbox' ), $result['failed'] )
			/* translators: %d: number of items */
			: sprintf( _n( '%d item failed:', '%d items failed:', $result['failed'], 'lms-gearbox' ), $result['failed'] ) );
	}
	// rev37 (A4): updated items whose History record could not be completed.
	$progress = LMSGB_Background_Processor::get_batch_progress( $batch_id );
	if ( ! empty( $progress['noted'] ) ) {
		/* translators: %d: number of items */
		$msg .= ' ' . sprintf( _n( '%d updated item has an incomplete History record:', '%d updated items have an incomplete History record:', (int) $progress['noted'], 'lms-gearbox' ), (int) $progress['noted'] );
	}
	$payload = array(
		'mode'     => 'sync',
		'batch_id' => $batch_id,
		'message'  => $msg . $skipped_note,
		'updated'  => (int) $result['updated'],
		'failed'   => (int) $result['failed'],
		'skipped'  => $denied,
		'total'    => (int) $result['total'],
		'progress' => $progress,
	);
	if ( 0 === (int) $result['updated'] ) {
		wp_send_json_error( $payload );
	}
	wp_send_json_success( $payload );
}

// rev35d: the privacy exporters/erasers live in includes/uninstall-cleanup.php
// (always loaded, also while LearnDash is inactive).

/**
 * Does a lesson/topic/quiz still belong to an existing course through
 * LearnDash's shared course steps (ld_course_{ID} post meta)? (rev35d)
 * A course in Trash still counts: restoring it brings its steps back.
 *
 * @since 1.0.1
 *
 * @param int $post_id Step post ID.
 * @return bool
 */
function lmsgb_step_has_course_link( $post_id ) {
	global $wpdb;
	$keys = $wpdb->get_col( $wpdb->prepare( "SELECT meta_key FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s", (int) $post_id, $wpdb->esc_like( 'ld_course_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( (array) $keys as $k ) {
		$cid = (int) substr( $k, strlen( 'ld_course_' ) );
		if ( $cid && 'sfwd-courses' === get_post_type( $cid ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Mark LMS Gearbox's own post writes (Search & Replace, orphan clean-up) so
 * they are not also logged as "edited in LearnDash" (rev35d) — those tools
 * write their own Activity Log entries.
 *
 * @since 1.0.1
 *
 * @param bool|null $on Set (true/false) or read (null).
 * @return bool
 */
function lmsgb_internal_write( $on = null ) {
	static $depth = 0;
	if ( true === $on ) {
		++$depth;
	} elseif ( false === $on && $depth > 0 ) {
		--$depth;
	}
	return $depth > 0;
}

/**
 * Does a plugin keep a change history that bulk changes can be reviewed in?
 * Core keeps none: false unless a plugin says so through the filter. Links
 * to a History page are shown only then (rev35d).
 *
 * @since 1.0.1
 * @since 1.1.0 Decided by the `lmsgb_history_records_changes` filter.
 *
 * @return bool
 */
function lmsgb_history_records_changes() {
	/**
	 * Filter whether bulk changes are recorded in a change history.
	 *
	 * @since 1.1.0
	 *
	 * @param bool $records False.
	 */
	return (bool) apply_filters( 'lmsgb_history_records_changes', false );
}

/**
 * The user who has this post open in the WordPress editor right now, when that
 * is not $user_id (rev35d). Same rule as WordPress's wp_check_post_lock(),
 * which its own Bulk Edit uses to skip posts: their next Update would put the
 * old values back.
 *
 * @since 1.0.1
 *
 * @param int $post_id Post ID.
 * @param int $user_id The user making the change.
 * @return int Locking user ID, or 0.
 */
function lmsgb_post_edit_lock_user( $post_id, $user_id ) {
	$lock = get_post_meta( (int) $post_id, '_edit_lock', true );
	if ( ! $lock || ! is_string( $lock ) ) {
		return 0;
	}
	$parts = explode( ':', $lock );
	$time  = isset( $parts[0] ) ? (int) $parts[0] : 0;
	$user  = isset( $parts[1] ) ? (int) $parts[1] : (int) get_post_meta( (int) $post_id, '_edit_last', true );
	/** This filter is documented in wp-admin/includes/post.php */
	$window = (int) apply_filters( 'wp_check_post_lock_window', 150 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress core's own filter, applied as wp_check_post_lock() does.
	return ( $time && $time > time() - $window && $user && $user !== (int) $user_id ) ? $user : 0;
}

/**
 * "Left unchanged: NAME has it open in the editor …" (rev35d).
 *
 * @since 1.0.1
 *
 * @param int $locker User ID.
 * @return string
 */
function lmsgb_post_edit_lock_message( $locker, $named = true ) {
	if ( ! $named ) {
		// rev35d: stored (queue records) — no person's name kept.
		return __( 'Left unchanged: another user had it open in the editor, and their next Update would have put the old values back. Run it again for this item when they are done.', 'lms-gearbox' );
	}
	$u = get_userdata( (int) $locker );
	/* translators: %s: user display name */
	return sprintf( __( 'Left unchanged: %s has it open in the editor right now, and their next Update would put the old values back. Run it again for this item when they are done.', 'lms-gearbox' ), $u ? $u->display_name : __( 'another user', 'lms-gearbox' ) );
}

/**
 * A post status as WordPress names it ("Published", "Scheduled", "Draft") (rev35d).
 *
 * @since 1.0.1
 *
 * @param string $status Post status.
 * @return string
 */
function lmsgb_status_label( $status ) {
	$o = get_post_status_object( (string) $status );
	return $o && ! empty( $o->label ) ? (string) $o->label : (string) $status;
}

