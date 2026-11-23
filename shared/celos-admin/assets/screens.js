/**
 * CELOS Admin: "Find a page" as you type (Home) and the folder filter (Pages).
 */
( function ( wp ) {
	'use strict';

	const __ = wp.i18n.__;
	const sprintf = wp.i18n.sprintf;
	const speak = wp.a11y && wp.a11y.speak ? wp.a11y.speak : function () {};

	/* Home: find a page ---------------------------------------------------- */
	function initFinder( form ) {
		const input = form.querySelector( 'input[type="search"]' );
		const list = form.querySelector( '.celos-find-results' );
		let items = [];
		let active = -1;
		let timer = null;
		let seq = 0;

		function close() {
			list.hidden = true;
			input.setAttribute( 'aria-expanded', 'false' );
			input.removeAttribute( 'aria-activedescendant' );
			active = -1;
		}

		function mark( i ) {
			const lis = list.querySelectorAll( 'li[role="option"]' );
			lis.forEach( function ( li, n ) {
				li.setAttribute( 'aria-selected', n === i ? 'true' : 'false' );
			} );
			active = i;
			if ( lis[ i ] ) {
				input.setAttribute( 'aria-activedescendant', lis[ i ].id );
				lis[ i ].scrollIntoView( { block: 'nearest' } );
			}
		}

		function render( results, q ) {
			list.innerHTML = '';
			items = results;
			if ( ! results.length ) {
				const li = document.createElement( 'li' );
				li.className = 'celos-r-note';
				li.textContent = sprintf( __( 'No page called “%s”. Try fewer letters, or another word from the name.', 'celos-admin' ), q );
				list.appendChild( li );
				speak( __( 'No pages found.', 'celos-admin' ) );
			} else {
				let lastMatch = '';
				results.forEach( function ( r, i ) {
					if ( 'text' === r.match && lastMatch !== 'text' ) {
						const g = document.createElement( 'li' );
						g.className = 'celos-r-group';
						g.setAttribute( 'role', 'presentation' );
						g.textContent = __( 'Pages that mention it', 'celos-admin' );
						list.appendChild( g );
					}
					lastMatch = r.match;
					const li = document.createElement( 'li' );
					li.id = 'celos-find-opt-' + i;
					li.setAttribute( 'role', 'option' );
					li.setAttribute( 'aria-selected', 'false' );
					const a = document.createElement( 'a' );
					a.href = r.edit;
					a.tabIndex = -1;
					const t = document.createElement( 'span' );
					t.className = 'celos-r-title';
					t.textContent = r.title;
					const m = document.createElement( 'span' );
					m.className = 'celos-r-meta';
					const bits = [];
					bits.push( r.folder ? sprintf( __( 'in %s', 'celos-admin' ), r.folder ) : __( 'top level', 'celos-admin' ) );
					if ( r.status ) {
						bits.push( r.status );
					}
					if ( r.modified ) {
						bits.push( sprintf( __( 'changed %s', 'celos-admin' ), r.modified ) );
					}
					m.textContent = bits.join( ' · ' );
					a.appendChild( t );
					a.appendChild( m );
					li.appendChild( a );
					li.addEventListener( 'mousemove', function () {
						mark( i );
					} );
					list.appendChild( li );
				} );
				speak( sprintf( __( '%d pages found. Use the up and down arrows to choose.', 'celos-admin' ), results.length ) );
			}
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
			active = -1;
		}

		function search() {
			const q = input.value.trim();
			if ( q.length < 2 ) {
				close();
				return;
			}
			const mine = ++seq;
			wp.apiFetch( { path: '/celos-admin/v1/find?search=' + encodeURIComponent( q ) } )
				.then( function ( results ) {
					if ( mine === seq ) {
						render( results, q );
					}
				} )
				.catch( function () {
					if ( mine === seq ) {
						render( [], q );
					}
				} );
		}

		input.addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( search, 180 );
		} );
		input.addEventListener( 'keydown', function ( e ) {
			if ( list.hidden ) {
				return;
			}
			if ( 'ArrowDown' === e.key ) {
				e.preventDefault();
				mark( Math.min( active + 1, items.length - 1 ) );
			} else if ( 'ArrowUp' === e.key ) {
				e.preventDefault();
				mark( Math.max( active - 1, 0 ) );
			} else if ( 'Enter' === e.key ) {
				const pick = items[ active >= 0 ? active : 0 ];
				if ( pick ) {
					e.preventDefault();
					window.location.href = pick.edit;
				}
			} else if ( 'Escape' === e.key ) {
				close();
			}
		} );
		document.addEventListener( 'click', function ( e ) {
			if ( ! form.contains( e.target ) ) {
				close();
			}
		} );
		input.focus();
	}

	/* Pages: filter the folder tree ---------------------------------------- */
	function initTreeFilter( input ) {
		const tree = document.querySelector( '[data-celos-tree]' );
		if ( ! tree ) {
			return;
		}
		const count = input.parentNode.querySelector( '.celos-filter-count' );
		const empty = document.querySelector( '.celos-filter-empty' );
		const rows = Array.prototype.slice.call( tree.querySelectorAll( '.celos-row[data-search]' ) );
		const folders = Array.prototype.slice.call( tree.querySelectorAll( 'details.celos-folder' ) );
		const KEY = 'celosAdminOpenFolders';
		let saved = {};
		try {
			saved = JSON.parse( window.localStorage.getItem( KEY ) || '{}' ) || {};
		} catch ( e ) {}

		// Remember which folders were open (this browser only).
		folders.forEach( function ( d ) {
			const id = d.getAttribute( 'data-id' );
			if ( Object.prototype.hasOwnProperty.call( saved, id ) ) {
				d.open = !! saved[ id ];
			}
			d.addEventListener( 'toggle', function () {
				if ( input.value.trim() ) {
					return; // don't remember folders opened by a search
				}
				saved[ id ] = d.open;
				try {
					window.localStorage.setItem( KEY, JSON.stringify( saved ) );
				} catch ( e ) {}
			} );
		} );
		const before = {};

		function apply() {
			const q = input.value.trim().toLowerCase();
			let shown = 0;
			if ( ! q ) {
				rows.forEach( ( r ) => r.classList.remove( 'is-filtered-out' ) );
				folders.forEach( function ( d ) {
					d.classList.remove( 'is-filtered-out' );
					const id = d.getAttribute( 'data-id' );
					if ( Object.prototype.hasOwnProperty.call( before, id ) ) {
						d.open = before[ id ];
						delete before[ id ];
					}
				} );
				count.textContent = '';
				empty.hidden = true;
				return;
			}
			folders.forEach( function ( d ) {
				const id = d.getAttribute( 'data-id' );
				if ( ! Object.prototype.hasOwnProperty.call( before, id ) ) {
					before[ id ] = d.open;
				}
				d.classList.add( 'is-filtered-out' );
			} );
			const words = q.split( /\s+/ );
			rows.forEach( function ( r ) {
				const text = r.getAttribute( 'data-search' );
				const hit = words.every( ( w ) => text.indexOf( w ) !== -1 );
				const inSummary = r.parentNode.tagName === 'SUMMARY';
				r.classList.toggle( 'is-filtered-out', ! hit && ! inSummary );
				if ( hit ) {
					shown++;
					// Show and open every folder around a match.
					let p = inSummary ? r.parentNode.parentNode : r.parentNode;
					while ( p && p !== tree ) {
						if ( p.tagName === 'DETAILS' ) {
							p.classList.remove( 'is-filtered-out' );
							if ( p !== r.parentNode.parentNode || ! inSummary ) {
								p.open = true;
							}
						}
						p = p.parentNode;
					}
				}
			} );
			count.textContent = sprintf( __( '%d found', 'celos-admin' ), shown );
			empty.hidden = shown > 0;
		}

		let t = null;
		input.addEventListener( 'input', function () {
			window.clearTimeout( t );
			t = window.setTimeout( apply, 120 );
		} );
		if ( input.value ) {
			apply();
		}
		input.focus();
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		const form = document.querySelector( '[data-celos-find]' );
		if ( form ) {
			initFinder( form );
		}
		const filter = document.querySelector( '[data-celos-filter]' );
		if ( filter ) {
			initTreeFilter( filter );
		}
	} );
} )( window.wp );
