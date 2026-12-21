/* Page settings panel: the City location ID whose skating schedule this page shows. */
( function ( wp ) {
	const { registerPlugin } = wp.plugins;
	const { PluginDocumentSettingPanel } = wp.editor;
	const { TextControl, ExternalLink } = wp.components;
	const { useSelect, useDispatch } = wp.data;
	const { createElement: el } = wp.element;
	const KEY = 'celos_city_location_id';

	function Panel() {
		const meta = useSelect( function ( s ) { return s( 'core/editor' ).getEditedPostAttribute( 'meta' ) || {}; }, [] );
		const { editPost } = useDispatch( 'core/editor' );
		const id = meta[ KEY ] || '';
		return el( PluginDocumentSettingPanel, { name: 'celos-rink-schedule', title: 'Rink schedule' },
			el( TextControl, {
				label: 'City location ID',
				type: 'number',
				value: id,
				help: 'The number after “id=” in the City of Toronto’s web page for this park. The City’s drop-in skating times then show at the end of this page. Leave empty for none.',
				onChange: function ( v ) {
					const next = Object.assign( {}, meta );
					next[ KEY ] = v ? parseInt( v, 10 ) || 0 : 0;
					editPost( { meta: next } );
				},
			} ),
			id ? el( ExternalLink, { href: 'https://www.toronto.ca/explore-enjoy/parks-recreation/places-spaces/parks-and-recreation-facilities/location/?id=' + id }, 'The City’s page for this location' ) : null
		);
	}
	registerPlugin( 'celos-rink-schedule', { render: Panel } );
} )( window.wp );
