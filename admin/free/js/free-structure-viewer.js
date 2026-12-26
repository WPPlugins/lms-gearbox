/**
 * LMS Gearbox (free) — structure viewer page script.
 * rev35 (L-2): moved from an inline <script> block into an enqueued file.
 *
 * @package LMSGB
 */
( function () {
	'use strict';

	function init() {
		var btn = document.getElementById( 'lmsgb-free-structure-btn' );
		if ( ! btn ) { return; }

		var spinner = document.getElementById( 'lmsgb-free-structure-spinner' );
		var result  = document.getElementById( 'lmsgb-free-structure-result' );

		btn.addEventListener( 'click', function () {
			// Reference the localized object HERE (exists by click time).
			if ( typeof lmsgb_ajax === 'undefined' ) { return; }

			btn.disabled = true;
			if ( spinner ) { spinner.classList.add( 'is-active' ); }
			result.innerHTML = '';

			var body = new URLSearchParams();
			body.append( 'action', 'lmsgb_free_structure' );
			body.append( 'nonce', lmsgb_ajax.nonce );

			fetch( lmsgb_ajax.ajax_url, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
				body: body.toString()
			} )
			.then( function ( r ) { return r.json(); } )
			.then( function ( res ) {
				btn.disabled = false;
				if ( spinner ) { spinner.classList.remove( 'is-active' ); }

				if ( ! res || ! res.success ) {
					result.innerHTML = '<div class="notice notice-error inline"><p>' + escapeHtml( ( res && res.data && res.data.message ) || 'Error.' ) + '</p></div>';
					return;
				}

				var courses = res.data.courses || [];
				if ( ! courses.length ) {
					result.innerHTML = '<p class="description">No courses found.</p>';
					return;
				}

				var html = '<table class="widefat striped" style="margin-top:14px;">';
				html += '<thead><tr>' +
					'<th>' + 'Course' + '</th>' +
					'<th style="width:90px;">' + 'Steps' + '</th>' +
					'<th style="width:90px;">' + 'Status' + '</th>' +
					'<th>' + 'Flags' + '</th>' +
					'</tr></thead><tbody>';

				courses.forEach( function ( c ) {
					var flags = '';
					( c.flags || [] ).forEach( function ( f ) {
						var cls = ( f.type === 'warn' ) ? 'lmsgb-flag lmsgb-flag-warn' : 'lmsgb-flag lmsgb-flag-info';
						flags += '<span class="' + cls + '">' + escapeHtml( f.label ) + '</span> ';
					} );
					if ( ! flags ) { flags = '<span class="lmsgb-flag lmsgb-flag-ok">OK</span>'; }

					var title = c.edit
						? '<a href="' + encodeURI( c.edit ) + '">' + escapeHtml( c.title ) + '</a>'
						: escapeHtml( c.title );

					html += '<tr>' +
						'<td><strong>' + title + '</strong></td>' +
						'<td>' + parseInt( c.steps, 10 ) + '</td>' +
						'<td>' + escapeHtml( c.status ) + '</td>' +
						'<td>' + flags + '</td>' +
						'</tr>';
				} );

				html += '</tbody></table>';
				html += '<p class="description" style="margin-top:8px;">' + courses.length + ' course(s).</p>';
				result.innerHTML = html;
			} )
			.catch( function () {
				btn.disabled = false;
				if ( spinner ) { spinner.classList.remove( 'is-active' ); }
				result.innerHTML = '<div class="notice notice-error inline"><p>Request failed.</p></div>';
			} );
		} );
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
