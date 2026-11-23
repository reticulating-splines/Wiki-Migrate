( function ( wp ) {
	const el = wp.element.createElement;
	const { useBlockProps, InspectorControls } = wp.blockEditor;
	const { PanelBody, TextControl } = wp.components;
	wp.blocks.registerBlockType( 'celos/section-pages', {
		edit: function ( props ) {
			return el( 'div', useBlockProps(),
				el( InspectorControls, null, el( PanelBody, { title: 'Settings' },
					el( TextControl, { label: 'Heading', value: props.attributes.heading, onChange: function ( v ) { props.setAttributes( { heading: v } ); } } ) ) ),
				el( 'p', { className: 'celos-box-title' }, props.attributes.heading ),
				el( 'p', { style: { fontSize: '0.8125rem', opacity: 0.7 } }, 'Lists the pages in whichever section the visitor is reading.' )
			);
		},
		save: function () { return null; },
	} );
} )( window.wp );
