( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, TextControl } = wp.components;
	const ServerSideRender = wp.serverSideRender;

	registerBlockType( 'celos/rink-schedule', {
		edit: function ( props ) {
			const a = props.attributes;
			return el( Fragment, null,
				el( InspectorControls, null,
					el( PanelBody, { title: 'Rink schedule' },
						el( TextControl, {
							label: 'Heading',
							value: a.heading || '',
							onChange: function ( v ) { props.setAttributes( { heading: v } ); },
						} ),
						el( TextControl, {
							label: 'City location ID (optional)',
							help: 'Leave empty to use this page’s rink. The ID is the number after “id=” in the City’s web page for the park.',
							type: 'number',
							value: a.locationId || '',
							onChange: function ( v ) { props.setAttributes( { locationId: v ? Number( v ) : undefined } ); },
						} )
					)
				),
				el( 'div', useBlockProps(),
					el( ServerSideRender, { block: 'celos/rink-schedule', attributes: a, urlQueryArgs: { post_id: wp.data.select( 'core/editor' ).getCurrentPostId() } } )
				)
			);
		},
		save: function () { return null; },
	} );
} )( window.wp );
