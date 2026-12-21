/*
 * Show one week at a time, starting with this week, and mark today. On phones (the list of
 * days), show today and half of the next day, fading out, with a button for the rest.
 * Without this script every week shows in full.
 */
( function () {
	function pad( n ) { return ( n < 10 ? '0' : '' ) + n; }
	var now = new Date();
	var today = now.getFullYear() + '-' + pad( now.getMonth() + 1 ) + '-' + pad( now.getDate() );

	document.querySelectorAll( '.celos-rink-schedule' ).forEach( function ( box ) {
		var weeks = Array.prototype.slice.call( box.querySelectorAll( '.celos-rs-week' ) );
		// Weeks already over are dropped; if all are over, keep the last.
		var current = weeks.filter( function ( w ) { return w.dataset.end >= today; } );
		weeks.forEach( function ( w ) { if ( current.indexOf( w ) < 0 ) { w.remove(); } } );
		if ( ! current.length ) { return; }
		weeks = current;

		box.querySelectorAll( '[data-date="' + today + '"]' ).forEach( function ( el ) {
			el.classList.add( 'is-today' );
		} );
		box.querySelectorAll( '[data-date]' ).forEach( function ( el ) {
			if ( el.dataset.date < today ) { el.classList.add( 'is-past' ); }
		} );

		var nav = box.querySelector( '.celos-rs-nav' );
		var at = 0;

		/* Phones: cut the list of days after today and half of the next day. */
		var expanded = false;
		var more = document.createElement( 'button' );
		more.type = 'button';
		more.className = 'celos-rs-more';
		more.hidden = true;
		weeks[ weeks.length - 1 ].after( more );

		function fit() {
			var ol = weeks[ at ].querySelector( '.celos-rs-days' );
			var days = [];
			if ( ol && getComputedStyle( ol ).display !== 'none' ) {
				days = Array.prototype.filter.call( ol.children, function ( li ) {
					return getComputedStyle( li ).display !== 'none';
				} );
			}
			if ( days.length < 3 ) { // Nothing worth hiding (or the grid is showing).
				box.classList.remove( 'is-collapsed' );
				more.hidden = true;
				return;
			}
			more.hidden = false;
			more.setAttribute( 'aria-expanded', expanded ? 'true' : 'false' );
			if ( expanded ) {
				box.classList.remove( 'is-collapsed' );
				more.textContent = 'Show less';
				return;
			}
			var top = ol.getBoundingClientRect().top;
			var second = days[ 1 ].getBoundingClientRect();
			ol.style.setProperty( '--rs-cut', Math.round( second.top - top + second.height / 2 ) + 'px' );
			box.classList.add( 'is-collapsed' );
			more.textContent = 'Show the rest of the week';
		}
		more.addEventListener( 'click', function () {
			expanded = ! expanded;
			fit();
			if ( ! expanded && weeks[ at ].getBoundingClientRect().top < 0 ) {
				weeks[ at ].scrollIntoView( { block: 'start' } );
			}
		} );
		// Re-measure when the layout changes: rotating a phone, or opening the tab it sits in.
		var queued = false;
		function refit() {
			if ( queued ) { return; }
			queued = true;
			requestAnimationFrame( function () { queued = false; fit(); } );
		}
		if ( window.ResizeObserver ) {
			new ResizeObserver( refit ).observe( box );
		} else {
			window.addEventListener( 'resize', refit );
		}

		/* Week buttons. */
		function show( i ) {
			at = i;
			weeks.forEach( function ( w, j ) { w.hidden = j !== i; } );
			if ( nav ) {
				nav.querySelector( '.celos-rs-prev' ).disabled = i === 0;
				nav.querySelector( '.celos-rs-next' ).disabled = i === weeks.length - 1;
			}
			fit();
		}
		if ( weeks.length > 1 && nav ) {
			// The buttons are under the schedule: if the new week's heading is above the screen, bring it back.
			var go = function ( i ) {
				show( i );
				if ( weeks[ i ].getBoundingClientRect().top < 0 ) { weeks[ i ].scrollIntoView( { block: 'start' } ); }
			};
			nav.querySelector( '.celos-rs-prev' ).addEventListener( 'click', function () { go( Math.max( 0, at - 1 ) ); } );
			nav.querySelector( '.celos-rs-next' ).addEventListener( 'click', function () { go( Math.min( weeks.length - 1, at + 1 ) ); } );
			nav.hidden = false;
			box.classList.add( 'is-paged' );
			show( 0 );
		} else {
			fit();
		}
	} );
} )();

/* Notices may be newer than a cached page: fetch the current ones from this site (once per rink). */
( function () {
	if ( ! window.fetch ) { return; }
	var asked = {};
	document.querySelectorAll( '.celos-rs-notices[data-endpoint]' ).forEach( function ( box ) {
		var url = box.dataset.endpoint;
		asked[ url ] = asked[ url ] || fetch( url, { credentials: 'omit' } )
			.then( function ( r ) { return r.ok ? r.json() : null; } )
			.catch( function () { return null; } );
		asked[ url ].then( function ( d ) {
			if ( ! d || typeof d.html !== 'string' ) { return; }
			var t = document.createElement( 'div' );
			t.innerHTML = d.html;
			var fresh = t.firstElementChild;
			if ( fresh ) { box.replaceWith( fresh ); }
		} );
	} );
} )();
