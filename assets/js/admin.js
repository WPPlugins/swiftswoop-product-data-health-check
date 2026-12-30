/* Product Data Health Check admin behaviour: the scan with its progress bar, and the "How to use" box. */
( function () {
	'use strict';
	var cfg = window.swsPdh || {};

	function format( text, a, b ) {
		var nf = window.Intl ? new Intl.NumberFormat( cfg.locale || undefined ) : null;
		var fa = nf ? nf.format( a ) : String( a );
		var fb = nf ? nf.format( b ) : String( b );
		return String( text ).replace( '%1$s', fa ).replace( '%2$s', fb );
	}

	function request( action ) {
		var body = new window.FormData();
		body.append( 'action', 'sws_pdh_scan' );
		body.append( 'nonce', cfg.nonce );
		body.append( 'do', action );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( response ) {
			return response.json().then( function ( json ) {
				if ( ! response.ok || ! json || ! json.success ) {
					throw new Error( json && json.data && json.data.message ? json.data.message : String( response.status ) );
				}
				return json.data;
			} );
		} );
	}

	function scan( box, first ) {
		var progress = box.querySelector( '.sws-pdh-progress' );
		var bar = box.querySelector( '.sws-pdh-bar' );
		var fill = bar.querySelector( 'span' );
		var text = box.querySelector( '.sws-pdh-progress-text' );
		var error = box.querySelector( '.sws-pdh-progress-error' );
		var buttons = box.querySelectorAll( '.sws-pdh-start' );

		buttons.forEach( function ( b ) {
			b.disabled = true;
		} );
		progress.hidden = false;
		error.hidden = true;
		text.textContent = cfg.starting;

		function show( data ) {
			var total = Math.max( 1, data.total || 0 );
			var pct = Math.min( 100, Math.round( 100 * ( data.done || 0 ) / total ) );
			fill.style.width = pct + '%';
			bar.setAttribute( 'aria-valuenow', String( pct ) );
			text.textContent = data.done >= data.total && ! data.finished ? cfg.finishing : format( cfg.progress, data.done || 0, data.total || 0 );
		}

		function next( data ) {
			show( data );
			if ( data.finished ) {
				fill.style.width = '100%';
				window.location.href = cfg.done;
				return;
			}
			request( 'step' ).then( next ).catch( fail );
		}

		function fail( err ) {
			error.textContent = cfg.failed + ( err && err.message ? ' (' + err.message + ')' : '' );
			error.hidden = false;
			buttons.forEach( function ( b ) {
				b.disabled = false;
			} );
		}

		request( first ).then( next ).catch( fail );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '.sws-pdh-start' );
		if ( ! button ) {
			return;
		}
		event.preventDefault();
		if ( button.dataset.do === 'restart' && cfg.confirm && ! window.confirm( cfg.confirm ) ) {
			return;
		}
		scan( button.closest( '.sws-pdh-scan' ), button.dataset.do || 'start' );
	} );

	// "Scan now" links from notices start the scan right away.
	document.addEventListener( 'DOMContentLoaded', function () {
		var box = document.getElementById( 'sws-pdh-scan' );
		if ( box && box.dataset.auto === '1' && ! box.querySelector( '.sws-pdh-start[data-do="step"]' ) ) {
			scan( box, 'start' );
		}
	} );

	// The "How to use" box closes without reloading the page.
	document.addEventListener( 'click', function ( event ) {
		var link = event.target.closest( '.sws-pdh-howto-close' );
		if ( ! link || ! window.fetch ) {
			return;
		}
		event.preventDefault();
		var box = document.getElementById( 'sws-pdh-howto' );
		if ( box ) {
			box.remove();
		}
		window.fetch( link.href, { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } } );
	} );
}() );
