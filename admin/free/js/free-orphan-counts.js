/**
 * LMS Gearbox (free) — orphan counts page script.
 * rev35 (L-2): moved from an inline <script> block into an enqueued file.
 * rev37 (WPORG-G5): totals plus a read-only, paged list of the items.
 *
 * @package LMSGB
 */
( function () {
	'use strict';

	function escapeHtml( s ) {
		return String( s == null ? '' : s ).replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' ).replace( /'/g, '&#39;' );
	}

	// rev37 (WPORG-G5): the free tool lists the orphaned items (read-only, paged on the server).
	var L = window.lmsgbFreeOrphans || {};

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
		var btn = document.getElementById( 'lmsgb-free-orphan-btn' );
		if ( ! btn ) { return; }

		var spinner = document.getElementById( 'lmsgb-free-orphan-spinner' );
		var result  = document.getElementById( 'lmsgb-free-orphan-result' );
		var listBox = document.getElementById( 'lmsgb-free-orphan-list' );
		var typeSel = document.getElementById( 'lmsgb-free-orphan-type' );
		var tbody   = document.getElementById( 'lmsgb-free-orphan-rows' );
		var prev    = document.getElementById( 'lmsgb-free-orphan-prev' );
		var next    = document.getElementById( 'lmsgb-free-orphan-next' );
		var range   = document.getElementById( 'lmsgb-free-orphan-range' );

		var state = { type: 'all', page: 1, pages: 1 };
		var seq   = 0; // Only the latest response is shown.

		function setBusy( on ) {
			btn.disabled = on;
			if ( typeSel ) { typeSel.disabled = on; }
			if ( prev ) { prev.disabled = on || state.page <= 1; }
			if ( next ) { next.disabled = on || state.page >= state.pages; }
			if ( spinner ) { spinner.classList[ on ? 'add' : 'remove' ]( 'is-active' ); }
		}

		function renderCounts( d ) {
			var types = L.types || { lessons: 'Lessons', topics: 'Topics', quizzes: 'Quizzes', questions: 'Questions' };
			var html = '<table class="widefat striped lmsgb-free-counts">';
			html += '<thead><tr><th scope="col">' + escapeHtml( str( 'type', 'Type' ) ) + '</th><th scope="col">' + escapeHtml( str( 'orphans', 'Orphans' ) ) + '</th></tr></thead><tbody>';
			[ 'lessons', 'topics', 'quizzes', 'questions' ].forEach( function ( k ) {
				var n = parseInt( d[ k ], 10 ) || 0;
				html += '<tr><td>' + escapeHtml( types[ k ] ) + '</td><td>' +
					( n > 0 ? '<strong class="lmsgb-free-count-hit">' + n + '</strong>' : '<span class="lmsgb-free-count-ok">' + n + '</span>' ) +
					'</td></tr>';
			} );
			var total = parseInt( d.total, 10 ) || 0;
			html += '<tr><td><strong>' + escapeHtml( str( 'total', 'Total' ) ) + '</strong></td><td><strong>' + total + '</strong></td></tr>';
			html += '</tbody></table>';
			html += total > 0
				? '<p class="description">' + escapeHtml( str( 'hint', '' ) ) + '</p>'
				: '<p class="description lmsgb-free-count-ok">' + escapeHtml( str( 'none', 'No orphans found.' ) ) + '</p>';
			result.innerHTML = html;
			return total;
		}

		function renderRows( items ) {
			while ( tbody.firstChild ) { tbody.removeChild( tbody.firstChild ); }
			if ( ! items.length ) {
				var tr0 = document.createElement( 'tr' );
				var td0 = document.createElement( 'td' );
				td0.colSpan = 5;
				td0.textContent = str( 'noneType', 'No orphans of this type.' );
				tr0.appendChild( td0 );
				tbody.appendChild( tr0 );
				return;
			}
			items.forEach( function ( it ) {
				var tr = document.createElement( 'tr' );
				[ it.title, it.type, it.status, it.modified ].forEach( function ( v ) {
					var td = document.createElement( 'td' );
					td.textContent = v == null ? '' : String( v );
					tr.appendChild( td );
				} );
				var tdA = document.createElement( 'td' );
				if ( it.edit && /^https?:\/\//i.test( it.edit ) ) {
					var a = document.createElement( 'a' );
					a.href = it.edit;
					a.textContent = str( 'edit', 'Edit' );
					a.setAttribute( 'aria-label', fill( str( 'editItem', 'Edit “%s”' ), [ it.title ] ) );
					tdA.appendChild( a );
				}
				tr.appendChild( tdA );
				tbody.appendChild( tr );
			} );
		}

		function load( page, focusAfter, rescan ) {
			if ( typeof lmsgb_ajax === 'undefined' ) { return; }
			var mine = ++seq;
			state.page = page;
			setBusy( true );

			var body = new URLSearchParams();
			body.append( 'action', str( 'action', 'lmsgb_free_orphan_list' ) );
			body.append( 'nonce', lmsgb_ajax.nonce );
			body.append( 'type', state.type );
			body.append( 'paged', String( page ) );
			if ( rescan ) {
				body.append( 'scan', '1' ); // rev37 (F1): only Scan rescans; pages and type changes reuse that scan.
			}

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
					setBusy( false );
					result.innerHTML = '<div class="notice notice-error inline"><p>' + escapeHtml( ( res && res.data && res.data.message ) || str( 'error', 'Error.' ) ) + '</p></div>';
					if ( listBox ) { listBox.hidden = true; }
					return;
				}
				var d = res.data || {};
				var all = renderCounts( d.counts || {} );
				state.page  = parseInt( d.page, 10 ) || 1;
				state.pages = parseInt( d.pages, 10 ) || 1;
				var total = parseInt( d.total, 10 ) || 0;
				var per   = parseInt( d.per_page, 10 ) || 25;
				renderRows( d.items || [] );
				var first = total ? ( state.page - 1 ) * per + 1 : 0;
				var last  = Math.min( total, state.page * per );
				range.textContent = fill( str( 'range', 'Showing %1$s–%2$s of %3$s' ), [ first, last, total ] );
				if ( listBox ) { listBox.hidden = all < 1; }
				setBusy( false );
				if ( focusAfter && focusAfter.disabled ) {
					range.focus(); // The pressed button is now disabled: keep focus in the pager.
				} else if ( focusAfter ) {
					focusAfter.focus();
				}
			} )
			.catch( function () {
				if ( mine !== seq ) { return; }
				setBusy( false );
				result.innerHTML = '<div class="notice notice-error inline"><p>' + escapeHtml( str( 'failed', 'Request failed.' ) ) + '</p></div>';
				if ( listBox ) { listBox.hidden = true; }
			} );
		}

		btn.addEventListener( 'click', function () {
			result.innerHTML = '';
			load( 1, null, true );
		} );
		if ( typeSel ) {
			typeSel.addEventListener( 'change', function () {
				state.type = typeSel.value;
				load( 1, typeSel );
			} );
		}
		if ( prev ) {
			prev.addEventListener( 'click', function () { if ( state.page > 1 ) { load( state.page - 1, prev ); } } );
		}
		if ( next ) {
			next.addEventListener( 'click', function () { if ( state.page < state.pages ) { load( state.page + 1, next ); } } );
		}
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
