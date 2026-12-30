/* "?" help icons (includes/admin/class-tip.php): tap to open or close, Escape closes, keeps the text on screen. */
( function () {
	'use strict';

	var tipClass = 'sws-pdh-tip';

	function tipOf( node ) {
		return node && node.closest ? node.closest( '.' + tipClass ) : null;
	}

	// Puts the text below the icon (above it near the bottom of the window), inside the window, in fixed
	// position, so that a scrolling table or a card with hidden overflow does not cut it off.
	function place( tip ) {
		var text = tip.querySelector( '.' + tipClass + '-text' );
		var button = tip.querySelector( '.' + tipClass + '-btn' );
		var icon, box, width, height, left, top, above;
		if ( ! text || ! button ) {
			return;
		}
		tip.classList.add( 'is-fixed' );
		text.style.left = '0px';
		text.style.top = '0px';
		box = text.getBoundingClientRect();
		if ( ! box.width ) {
			return;
		}
		icon = button.getBoundingClientRect();
		width = document.documentElement.clientWidth;
		height = document.documentElement.clientHeight;
		left = Math.max( 8, Math.min( icon.left + icon.width / 2 - box.width / 2, width - box.width - 8 ) );
		top = icon.bottom + 8;
		above = top + box.height > height - 8 && icon.top - box.height - 8 > 8;
		if ( above ) {
			top = icon.top - box.height - 8;
		}
		tip.classList.toggle( 'is-above', above );
		text.style.left = Math.round( left ) + 'px';
		text.style.top = Math.round( top ) + 'px';
	}

	function placeShown() {
		var shown = document.querySelectorAll( '.' + tipClass + '.is-open, .' + tipClass + ':hover, .' + tipClass + ':focus-within' );
		Array.prototype.forEach.call( shown, place );
	}

	function closeOthers( keep ) {
		var open = document.querySelectorAll( '.' + tipClass + '.is-open' );
		Array.prototype.forEach.call( open, function ( tip ) {
			if ( tip !== keep ) {
				tip.classList.remove( 'is-open' );
			}
		} );
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.' + tipClass + '-btn' ) : null;
		var tip, open;
		if ( ! button ) {
			if ( ! tipOf( event.target ) ) {
				closeOthers( null );
			}
			return;
		}
		// The icon can sit in a label or a summary: a tap must not tick a box or fold a section.
		event.preventDefault();
		tip = button.parentNode;
		open = tip.classList.contains( 'is-open' );
		closeOthers( tip );
		tip.classList.toggle( 'is-open', ! open );
		tip.classList.toggle( 'is-closed', open );
		if ( ! open ) {
			place( tip );
		}
	} );

	document.addEventListener( 'mouseover', function ( event ) {
		var tip = tipOf( event.target );
		if ( tip && ! tip.contains( event.relatedTarget ) ) {
			place( tip );
		}
	} );

	document.addEventListener( 'mouseout', function ( event ) {
		var tip = tipOf( event.target );
		if ( tip && ! tip.contains( event.relatedTarget ) && document.activeElement !== tip.firstChild ) {
			tip.classList.remove( 'is-closed' );
		}
	} );

	document.addEventListener( 'focusin', function ( event ) {
		var tip = tipOf( event.target );
		if ( tip ) {
			place( tip );
		}
	} );

	document.addEventListener( 'focusout', function ( event ) {
		var tip = tipOf( event.target );
		if ( tip && ! tip.contains( event.relatedTarget ) ) {
			tip.classList.remove( 'is-open', 'is-closed' );
		}
	} );

	window.addEventListener( 'scroll', placeShown, true );
	window.addEventListener( 'resize', placeShown );

	document.addEventListener( 'keydown', function ( event ) {
		var tip;
		if ( 'Escape' !== event.key && 'Esc' !== event.key ) {
			return;
		}
		tip = tipOf( document.activeElement );
		Array.prototype.forEach.call( document.querySelectorAll( '.' + tipClass + '.is-open, .' + tipClass + ':hover' ), function ( open ) {
			open.classList.remove( 'is-open' );
			open.classList.add( 'is-closed' );
		} );
		if ( tip ) {
			tip.classList.remove( 'is-open' );
			tip.classList.add( 'is-closed' );
		}
	} );
}() );
