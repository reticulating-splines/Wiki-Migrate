/* Show one week at a time, starting with this week, and mark today. Without this script every week shows. */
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

		if ( weeks.length < 2 ) { return; }
		var nav = box.querySelector( '.celos-rs-nav' );
		var prev = nav.querySelector( '.celos-rs-prev' );
		var next = nav.querySelector( '.celos-rs-next' );
		var at = 0;
		function show( i ) {
			at = i;
			weeks.forEach( function ( w, j ) { w.hidden = j !== i; } );
			prev.disabled = i === 0;
			next.disabled = i === weeks.length - 1;
		}
		// The buttons are under the schedule: if the new week's heading is above the screen, bring it back.
		function go( i ) {
			show( i );
			var top = weeks[ i ].getBoundingClientRect().top;
			if ( top < 0 ) { weeks[ i ].scrollIntoView( { block: 'start' } ); }
		}
		prev.addEventListener( 'click', function () { go( Math.max( 0, at - 1 ) ); } );
		next.addEventListener( 'click', function () { go( Math.min( weeks.length - 1, at + 1 ) ); } );
		nav.hidden = false;
		box.classList.add( 'is-paged' );
		show( 0 );
	} );
} )();

/* Notices may be newer than a cached page: fetch the current ones from this site. */
( function () {
	document.querySelectorAll( '.celos-rs-notices[data-endpoint]' ).forEach( function ( box ) {
		if ( ! window.fetch ) { return; }
		fetch( box.dataset.endpoint, { credentials: 'omit' } )
			.then( function ( r ) { return r.ok ? r.json() : null; } )
			.then( function ( d ) {
				if ( ! d || typeof d.html !== 'string' ) { return; }
				var t = document.createElement( 'div' );
				t.innerHTML = d.html;
				var fresh = t.firstElementChild;
				if ( fresh ) { box.replaceWith( fresh ); }
			} )
			.catch( function () {} );
	} );
} )();
