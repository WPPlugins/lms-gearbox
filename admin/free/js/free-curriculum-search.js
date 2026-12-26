/**
 * LMS Gearbox (free) — curriculum search page script.
 * rev35 (L-2): moved from an inline <script> block into an enqueued file.
 * rev37 (B6, WPORG-G5): server-side paging, no result cap.
 *
 * @package LMSGB
 */
( function () {
	'use strict';

	// rev37 (B6, WPORG-G5): results are paged on the server; no 50-result cap.
	var L = window.lmsgbFreeSearch || {};

	function str( key, fallback ) {
		return ( L && typeof L[ key ] === 'string' ) ? L[ key ] : fallback;
	}

	function fill( tpl, args ) {
		return tpl.replace( /%(\d)\$s/g, function ( m, n ) {
			var v = args[ parseInt( n, 10 ) - 1 ];
			return v == null ? '' : String( v );
		} ).replace( /%s/g, function () { return args.length ? String( args[0] ) : ''; } );
	}

	function init() {
		var btn = document.getElementById( 'lmsgb-free-search-btn' );
		if ( ! btn ) { return; }

		var input   = document.getElementById( 'lmsgb-free-search-term' );
		var spinner = document.getElementById( 'lmsgb-free-search-spinner' );
		var result  = document.getElementById( 'lmsgb-free-search-result' );
		var pager   = document.getElementById( 'lmsgb-free-search-pager' );
		var prev    = document.getElementById( 'lmsgb-free-search-prev' );
		var next    = document.getElementById( 'lmsgb-free-search-next' );
		var range   = document.getElementById( 'lmsgb-free-search-range' );

		var state = { term: '', page: 1, pages: 1 };
		var seq   = 0; // Only the latest response is shown.

		function setBusy( on ) {
			btn.disabled = on;
			if ( prev ) { prev.disabled = on || state.page <= 1; }
			if ( next ) { next.disabled = on || state.page >= state.pages; }
			if ( spinner ) { spinner.classList[ on ? 'add' : 'remove' ]( 'is-active' ); }
		}

		function showPager( on ) {
			if ( pager ) { pager.hidden = ! on; }
		}

		function load( page, focusAfter ) {
			if ( typeof lmsgb_ajax === 'undefined' ) { return; }
			var mine = ++seq;
			state.page = page;
			setBusy( true );

			var body = new URLSearchParams();
			body.append( 'action', 'lmsgb_free_curriculum_search' );
			body.append( 'nonce', lmsgb_ajax.nonce );
			body.append( 'term', state.term );
			body.append( 'paged', String( page ) );

			fetch( lmsgb_ajax.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				if ( mine !== seq ) { return; }

				if ( ! res || ! res.success ) {
					state.pages = 1;
					setBusy( false );
					showPager( false );
					result.innerHTML = '<div class="notice notice-error inline"><p>' + escapeHtml( ( res && res.data && res.data.message ) || str( 'error', 'Error.' ) ) + '</p></div>';
					return;
				}

				var d     = res.data || {};
				var rows  = d.results || [];
				var total = parseInt( d.matched, 10 ) || 0;
				var per   = parseInt( d.per_page, 10 ) || 25;
				state.page  = parseInt( d.page, 10 ) || 1;
				state.pages = parseInt( d.pages, 10 ) || 1;
				setBusy( false );

				if ( ! rows.length && ! total ) {
					showPager( false );
					result.innerHTML = '<p class="description">' + escapeHtml( fill( str( 'noMatch', 'No matching courses for “%s”.' ), [ d.term ] ) ) + '</p>';
					return;
				}

				var html = '<table class="widefat striped lmsgb-free-search-table">';
				html += '<thead><tr><th scope="col">' + escapeHtml( str( 'course', 'Course' ) ) + '</th></tr></thead><tbody>';
				rows.forEach( function ( c ) {
					var title = c.edit
						? '<a href="' + escapeHtml( c.edit ) + '">' + escapeHtml( c.title ) + '</a>'
						: escapeHtml( c.title );
					html += '<tr><td>' + title + '</td></tr>';
				} );
				html += '</tbody></table>';
				result.innerHTML = html;

				var first = ( state.page - 1 ) * per + 1;
				var last  = Math.min( total, state.page * per );
				range.textContent = fill( str( 'range', 'Showing %1$s–%2$s of %3$s matching courses' ), [ first, last, total ] );
				showPager( true );
				if ( focusAfter && focusAfter.disabled ) {
					range.focus(); // The pressed button is now disabled: keep focus in the pager.
				} else if ( focusAfter ) {
					focusAfter.focus();
				}
			} )
			.catch( function () {
				if ( mine !== seq ) { return; }
				state.pages = 1;
				setBusy( false );
				showPager( false );
				result.innerHTML = '<div class="notice notice-error inline"><p>' + escapeHtml( str( 'failed', 'Request failed.' ) ) + '</p></div>';
			} );
		}

		function run() {
			var term = input ? input.value.trim() : '';
			if ( ! term ) {
				showPager( false );
				result.innerHTML = '<p class="description">' + escapeHtml( str( 'enterTerm', 'Enter a search term.' ) ) + '</p>';
				return;
			}
			state.term = term;
			result.innerHTML = '';
			load( 1, null );
		}

		btn.addEventListener( 'click', run );
		if ( input ) {
			input.addEventListener( 'keydown', function ( e ) {
				if ( e.key === 'Enter' ) { e.preventDefault(); run(); }
			} );
		}
		if ( prev ) {
			prev.addEventListener( 'click', function () { if ( state.page > 1 ) { load( state.page - 1, prev ); } } );
		}
		if ( next ) {
			next.addEventListener( 'click', function () { if ( state.page < state.pages ) { load( state.page + 1, next ); } } );
		}
	}

	// rev35 (B-1): quote-safe — values are also placed inside attributes.
	function escapeHtml( s ) {
		return String( s == null ? '' : s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
