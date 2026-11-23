( function ( wp ) {
	const el = wp.element.createElement;
	const { useBlockProps } = wp.blockEditor;
	wp.blocks.registerBlockType( 'celos/footer-links', {
		edit: function () {
			return el( 'p', useBlockProps(), 'A project of CELOS · Accessibility · Privacy · Site map' );
		},
		save: function () { return null; },
	} );
} )( window.wp );
