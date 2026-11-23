/**
 * CELOS Admin: block editor refinements.
 *
 * Plain JavaScript using WordPress's own packages (no build step).
 */
( function ( wp, cfg ) {
	'use strict';

	if ( ! wp || ! wp.data || ! cfg ) {
		return;
	}

	const { __, sprintf } = wp.i18n;
	const el = wp.element.createElement;
	const { useState, useEffect, useMemo, createPortal, Fragment } = wp.element;
	const { useSelect, useDispatch, select, dispatch, subscribe } = wp.data;
	const { Button, Modal, SearchControl, Spinner } = wp.components;
	const decode = ( s ) => ( wp.htmlEntities ? wp.htmlEntities.decodeEntities( s || '' ) : s || '' );
	const simple = !! cfg.simple;

	/* ------------------------------------------------------------------
	 * 1. PmWiki heading shortcuts: "!! " → heading 2, "!!! " → 3, "!!!! " → 4.
	 * ------------------------------------------------------------------ */
	wp.hooks.addFilter( 'blocks.registerBlockType', 'celos-admin/pmwiki-headings', function ( settings, name ) {
		if ( 'core/heading' !== name || ! settings.transforms ) {
			return settings;
		}
		const extra = [ 2, 3, 4 ].map( function ( level ) {
			return {
				type: 'prefix',
				prefix: '!'.repeat( level ),
				transform: function ( content ) {
					return wp.blocks.createBlock( 'core/heading', { level, content } );
				},
			};
		} );
		return Object.assign( {}, settings, {
			transforms: Object.assign( {}, settings.transforms, {
				from: ( settings.transforms.from || [] ).concat( extra ),
			} ),
		} );
	} );

	/* ------------------------------------------------------------------
	 * 2. Letter / Announcement / Document boxes as their own inserter items.
	 * ------------------------------------------------------------------ */
	const boxIcons = { letter: 'email-alt', announce: 'megaphone', document: 'media-document' };
	const boxTitles = {
		letter: __( 'Letter box', 'celos-admin' ),
		announce: __( 'Announcement box', 'celos-admin' ),
		document: __( 'Document box', 'celos-admin' ),
	};
	const boxHelp = {
		letter: __( 'A cream box with a brown edge and serif type, for letters and statements.', 'celos-admin' ),
		announce: __( 'A box with a heavy border and a green wash, for notices and news.', 'celos-admin' ),
		document: __( 'A box with a dashed border, for quoted documents and minutes.', 'celos-admin' ),
	};

	/** Run fn once a block type is registered (core blocks register late). */
	function whenBlock( name, fn ) {
		if ( select( 'core/blocks' ).getBlockType( name ) ) {
			fn();
			return;
		}
		const stop = subscribe( function () {
			if ( select( 'core/blocks' ).getBlockType( name ) ) {
				stop();
				fn();
			}
		} );
	}

	whenBlock( 'core/group', function () {
		Object.keys( cfg.boxStyles || {} ).forEach( function ( key ) {
			const cls = 'is-style-' + key;
			wp.blocks.registerBlockVariation( 'core/group', {
				name: 'celos-' + key,
				title: boxTitles[ key ] || cfg.boxStyles[ key ],
				description: boxHelp[ key ] || '',
				icon: boxIcons[ key ] || 'admin-page',
				keywords: [ 'box', cfg.boxStyles[ key ] ],
				attributes: { className: cls, layout: { type: 'constrained' } },
				innerBlocks: [ [ 'core/paragraph', { placeholder: __( 'Type here…', 'celos-admin' ) } ] ],
				scope: [ 'inserter', 'transform' ],
				isActive: function ( attrs ) {
					return ( ' ' + ( attrs.className || '' ) + ' ' ).indexOf( ' ' + cls + ' ' ) !== -1;
				},
			} );
		} );
		if ( simple ) {
			// Row / Stack / Grid are layout jargon; plain Group and Columns cover them.
			[ 'group-row', 'group-stack', 'group-grid' ].forEach( function ( v ) {
				try {
					wp.blocks.unregisterBlockVariation( 'core/group', v );
				} catch ( e ) {}
			} );
		}
	} );

	/* ------------------------------------------------------------------
	 * 3. Simple mode: the editor opens the same calm way every time.
	 * ------------------------------------------------------------------ */
	if ( simple ) {
		const wanted = [
			[ 'core/edit-post', 'welcomeGuide', false ],
			[ 'core/edit-post', 'fullscreenMode', true ],
			[ 'core', 'fixedToolbar', true ],
			[ 'core', 'showIconLabels', true ],
			[ 'core', 'editorMode', 'visual' ],
			[ 'core', 'distractionFree', false ],
			[ 'core', 'focusMode', false ],
			[ 'core', 'enableChoosePatternModal', false ],
			[ 'core', 'isPublishSidebarEnabled', false ],
		];
		const applyPrefs = function () {
			const prefs = select( 'core/preferences' );
			wanted.forEach( function ( w ) {
				if ( prefs.get( w[ 0 ], w[ 1 ] ) !== w[ 2 ] ) {
					dispatch( 'core/preferences' ).set( w[ 0 ], w[ 1 ], w[ 2 ] );
				}
			} );
		};
		applyPrefs();
		wp.domReady( applyPrefs ); // again after the editor sets its own defaults

		// Plainer words for the few buttons people press most.
		const words = {
			Save: __( 'Save changes', 'celos-admin' ),
			'Switch to draft': __( 'Take off the site', 'celos-admin' ),
			'Document Overview': __( 'Page outline', 'celos-admin' ),
			'Add title': __( 'Type the page title', 'celos-admin' ),
			'Submit for Review': __( 'Send for review', 'celos-admin' ),
		};
		wp.hooks.addFilter( 'i18n.gettext_default', 'celos-admin/plain-words', function ( translation, text ) {
			return Object.prototype.hasOwnProperty.call( words, text ) && translation === text ? words[ text ] : translation;
		} );
	}

	/* ------------------------------------------------------------------
	 * 4. "In folder: …" under the page title, with an easy folder picker.
	 * ------------------------------------------------------------------ */

	/** Find (or make) the spot just under the title, inside the editor canvas. */
	function findNoteHost() {
		const iframe = document.querySelector( 'iframe[name="editor-canvas"]' );
		const docs = [];
		if ( iframe && iframe.contentDocument ) {
			docs.push( iframe.contentDocument );
		}
		docs.push( document );
		for ( let i = 0; i < docs.length; i++ ) {
			const doc = docs[ i ];
			const existing = doc.getElementById( 'celos-folder-note' );
			if ( existing && existing.isConnected ) {
				return existing;
			}
			const title = doc.querySelector( '.editor-post-title' );
			if ( title && title.parentNode ) {
				const host = doc.createElement( 'div' );
				host.id = 'celos-folder-note';
				host.className = 'celos-folder-note-host';
				host.setAttribute( 'contenteditable', 'false' );
				title.insertAdjacentElement( 'afterend', host );
				return host;
			}
		}
		return null;
	}

	function useNoteHost() {
		const [ host, setHost ] = useState( null );
		useEffect( function () {
			const tick = function () {
				const h = findNoteHost();
				setHost( function ( prev ) {
					return prev === h ? prev : h;
				} );
			};
			tick();
			const timer = window.setInterval( tick, 400 );
			return function () {
				window.clearInterval( timer );
				const h = findNoteHost();
				if ( h ) {
					h.remove();
				}
			};
		}, [] );
		return host;
	}

	const noteStyle = {
		display: 'flex',
		flexWrap: 'wrap',
		alignItems: 'center',
		gap: '4px 12px',
		margin: '6px 0 20px',
		padding: '7px 12px',
		background: '#eef6ee',
		borderLeft: '4px solid #72a372',
		borderRadius: '3px',
		color: '#2b3d2b',
		font: '14px/1.4 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif',
		maxWidth: '100%',
		boxSizing: 'border-box',
	};
	const linkButtonStyle = {
		font: 'inherit',
		fontWeight: 600,
		color: '#2f5f2f',
		background: 'transparent',
		border: '1px solid #8db88d',
		borderRadius: '3px',
		padding: '2px 10px',
		cursor: 'pointer',
	};

	function FolderNote() {
		const info = useSelect( function ( s ) {
			const ed = s( 'core/editor' );
			return {
				type: ed.getCurrentPostType(),
				id: ed.getCurrentPostId(),
				parent: ed.getEditedPostAttribute( 'parent' ) || 0,
				title: ed.getEditedPostAttribute( 'title' ) || '',
			};
		}, [] );

		// Folder names from the top down, joined into a string so the value is stable.
		const trail = useSelect(
			function ( s ) {
				if ( 'page' !== info.type || ! info.parent ) {
					return '';
				}
				const names = [];
				let id = info.parent;
				let guard = 0;
				while ( id && guard++ < 12 ) {
					const rec = s( 'core' ).getEntityRecord( 'postType', 'page', id );
					if ( ! rec ) {
						return '…';
					}
					const t = rec.title && ( rec.title.raw !== undefined ? rec.title.raw : rec.title.rendered );
					names.unshift( decode( t ) || __( '(no title)', 'celos-admin' ) );
					id = rec.parent;
				}
				return names.join( ' › ' );
			},
			[ info.type, info.parent ]
		);

		const kids = useSelect(
			function ( s ) {
				if ( 'page' !== info.type || ! info.id ) {
					return 0;
				}
				const recs = s( 'core' ).getEntityRecords( 'postType', 'page', {
					parent: info.id,
					per_page: 100,
					_fields: 'id',
					status: 'publish,draft,pending,private,future',
				} );
				return recs ? recs.length : 0;
			},
			[ info.type, info.id ]
		);

		const host = useNoteHost();
		const [ open, setOpen ] = useState( false );

		if ( 'page' !== info.type ) {
			return null;
		}

		let text;
		if ( info.parent ) {
			text = el( Fragment, null, __( 'In folder:', 'celos-admin' ) + ' ', el( 'strong', null, trail ) );
		} else if ( cfg.frontPage && cfg.frontPage === info.id ) {
			text = __( 'This is the home page of the site.', 'celos-admin' );
		} else if ( kids ) {
			text = sprintf(
				/* translators: %d: number of pages. */
				__( 'This page is a folder with %d pages inside. It sits at the top level of the site.', 'celos-admin' ),
				kids
			);
		} else {
			text = __( 'This page sits at the top level of the site (not in a folder).', 'celos-admin' );
		}

		const isFront = !! cfg.frontPage && cfg.frontPage === info.id;
		const note = el(
			'div',
			{ style: noteStyle, className: 'celos-folder-note' },
			el( 'span', { 'aria-hidden': 'true' }, isFront ? '🏠' : '📁' ),
			el( 'span', null, text ),
			isFront && ! info.parent ? null : el(
				'button',
				{
					type: 'button',
					style: linkButtonStyle,
					onClick: function () {
						setOpen( true );
					},
				},
				info.parent ? __( 'Move to another folder', 'celos-admin' ) : __( 'Put in a folder', 'celos-admin' )
			)
		);

		return el(
			Fragment,
			null,
			host ? createPortal( note, host ) : null,
			open
				? el( FolderPicker, {
						postId: info.id,
						parent: info.parent,
						title: decode( info.title ),
						onClose: function () {
							setOpen( false );
						},
				  } )
				: null
		);
	}

	function FolderPicker( props ) {
		const [ folders, setFolders ] = useState( null );
		const [ query, setQuery ] = useState( '' );
		const [ found, setFound ] = useState( [] );
		const [ busy, setBusy ] = useState( false );
		const { editPost } = useDispatch( 'core/editor' );
		const { createNotice } = useDispatch( 'core/notices' );

		useEffect( function () {
			wp.apiFetch( { path: '/celos-admin/v1/folders?exclude=' + ( props.postId || 0 ) } )
				.then( setFolders )
				.catch( function () {
					setFolders( [] );
				} );
		}, [] );

		useEffect(
			function () {
				const q = query.trim();
				if ( q.length < 2 ) {
					setFound( [] );
					return;
				}
				setBusy( true );
				const timer = window.setTimeout( function () {
					wp.apiFetch( {
						path: '/celos-admin/v1/find?limit=10&search=' + encodeURIComponent( q ) + '&exclude=' + ( props.postId || 0 ),
					} )
						.then( function ( r ) {
							setFound( r.filter( ( x ) => 'title' === x.match ) );
						} )
						.catch( function () {
							setFound( [] );
						} )
						.finally( function () {
							setBusy( false );
						} );
				}, 250 );
				return function () {
					window.clearTimeout( timer );
				};
			},
			[ query ]
		);

		const choose = function ( id, label ) {
			editPost( { parent: id } );
			createNotice(
				'info',
				id
					? sprintf( /* translators: %s: folder name. */ __( 'Will move into “%s” when you save changes.', 'celos-admin' ), label )
					: __( 'Will move to the top level when you save changes.', 'celos-admin' ),
				{ type: 'snackbar', id: 'celos-folder-move' }
			);
			props.onClose();
		};

		const q = query.trim().toLowerCase();
		const rows = useMemo(
			function () {
				const list = [];
				( folders || [] ).forEach( function ( f ) {
					if ( ! q || f.path.toLowerCase().indexOf( q ) !== -1 ) {
						list.push( { id: f.id, label: f.title, sub: f.path !== f.title ? f.path : '', isFolder: true } );
					}
				} );
				const have = {};
				list.forEach( ( r ) => ( have[ r.id ] = true ) );
				found.forEach( function ( p ) {
					if ( ! have[ p.id ] ) {
						list.push( {
							id: p.id,
							label: p.title,
							sub: p.folder
								? sprintf( /* translators: %s: folder. */ __( 'a page in %s – it will become a folder', 'celos-admin' ), p.folder )
								: __( 'a page at the top level – it will become a folder', 'celos-admin' ),
							isFolder: false,
						} );
					}
				} );
				return list;
			},
			[ folders, found, q ]
		);

		const rowButton = function ( r ) {
			const current = r.id === props.parent;
			return el(
				'li',
				{ key: r.id },
				el(
					Button,
					{
						className: 'celos-picker-row' + ( current ? ' is-current' : '' ),
						onClick: function () {
							choose( r.id, r.label );
						},
						disabled: current,
						'aria-current': current ? 'true' : undefined,
					},
					el( 'span', { className: 'celos-picker-icon', 'aria-hidden': 'true' }, r.isFolder ? '📁' : '📄' ),
					el(
						'span',
						{ className: 'celos-picker-text' },
						el( 'span', { className: 'celos-picker-label' }, r.label ),
						r.sub ? el( 'span', { className: 'celos-picker-sub' }, r.sub ) : null
					),
					current ? el( 'span', { className: 'celos-picker-here' }, __( 'here now', 'celos-admin' ) ) : null
				)
			);
		};

		return el(
			Modal,
			{
				title: props.title
					? sprintf( /* translators: %s: page title. */ __( 'Which folder should “%s” be in?', 'celos-admin' ), props.title )
					: __( 'Which folder should this page be in?', 'celos-admin' ),
				onRequestClose: props.onClose,
				className: 'celos-picker',
				size: 'medium',
			},
			el(
				'p',
				{ className: 'celos-picker-intro' },
				__( 'A folder is a page with other pages inside it. Pick one below, or type to find any page. The page moves when you save changes.', 'celos-admin' )
			),
			el( SearchControl, {
				__nextHasNoMarginBottom: true,
				label: __( 'Find a folder or page', 'celos-admin' ),
				value: query,
				onChange: setQuery,
				placeholder: __( 'Type part of a name…', 'celos-admin' ),
			} ),
			el(
				'ul',
				{ className: 'celos-picker-list' },
				! q
					? rowButton( { id: 0, label: __( 'Top level (not in a folder)', 'celos-admin' ), sub: '', isFolder: false } )
					: null,
				rows.map( rowButton )
			),
			null === folders || busy ? el( 'p', { className: 'celos-picker-status' }, el( Spinner ) ) : null,
			folders && ! busy && q && ! rows.length
				? el( 'p', { className: 'celos-picker-status' }, __( 'No folder or page has that name.', 'celos-admin' ) )
				: null
		);
	}

	wp.plugins.registerPlugin( 'celos-admin-folder-note', { render: FolderNote } );
} )( window.wp, window.celosAdmin );
