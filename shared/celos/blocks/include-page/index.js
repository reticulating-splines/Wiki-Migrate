( function ( wp ) {
	const { registerBlockType } = wp.blocks;
	const { createElement: el, Fragment } = wp.element;
	const { InspectorControls, useBlockProps } = wp.blockEditor;
	const { PanelBody, ComboboxControl, Placeholder, ToggleControl } = wp.components;
	const { useSelect } = wp.data;
	const ServerSideRender = wp.serverSideRender;

	registerBlockType( 'celos/include-page', {
		edit: function ( props ) {
			const pageId = props.attributes.pageId;
			const pages = useSelect( function ( select ) {
				return select( 'core' ).getEntityRecords( 'postType', 'page', { per_page: -1, status: [ 'publish', 'private' ], orderby: 'title', order: 'asc', _fields: 'id,title' } );
			}, [] );
			const options = ( pages || [] ).map( function ( p ) {
				return { value: p.id, label: p.title.rendered || '(untitled #' + p.id + ')' };
			} );
			const picker = el( ComboboxControl, {
				label: 'Page to include',
				value: pageId || null,
				options: options,
				onChange: function ( v ) { props.setAttributes( { pageId: v ? Number( v ) : undefined } ); },
			} );
			const blockProps = useBlockProps( { className: 'celos-include is-editor-preview' } );
			return el( Fragment, null,
				el( InspectorControls, null, el( PanelBody, { title: 'Included page' }, picker,
					el( ToggleControl, {
						label: 'Show the page title as a heading',
						checked: !! props.attributes.showTitle,
						onChange: function ( v ) { props.setAttributes( { showTitle: v } ); },
					} ) ) ),
				el( 'div', blockProps,
					pageId
						? el( ServerSideRender, { block: 'celos/include-page', attributes: props.attributes } )
						: el( Placeholder, { label: 'Include page', instructions: 'Choose a page whose content should appear here.' }, picker )
				)
			);
		},
		save: function () { return null; },
	} );
} )( window.wp );
