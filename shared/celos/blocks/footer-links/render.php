<?php
/**
 * Render celos/footer-links: "A project of CELOS · Accessibility · Privacy · Site map · How this site was made".
 * The pages are the ones the importer made (meta _celos_generated), so links
 * survive slug changes; any that are missing are simply left out.
 *
 * @var array $attributes
 */
$celos_items = array();
if ( get_option( 'celos_footer_project', 1 ) ) {
	$celos_items[] = sprintf(
		/* translators: %s: link to celos.ca */
		esc_html__( 'A project of %s', 'celos' ),
		'<a href="https://celos.ca/">CELOS</a>'
	);
}
foreach ( array( 'accessibility', 'privacy', 'site-map', 'made' ) as $celos_kind ) {
	if ( 'site-map' === $celos_kind ) {
		$celos_sm = get_page_by_path( 'site-map' );
		if ( $celos_sm && 'publish' === $celos_sm->post_status ) {
			$celos_items[] = sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $celos_sm ) ), esc_html( get_the_title( $celos_sm ) ) );
		}
		continue;
	}
	$celos_page = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'meta_key'       => '_celos_generated', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value'     => $celos_kind, // phpcs:ignore WordPress.DB.SlowDBQuery
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	if ( $celos_page ) {
		$celos_items[] = sprintf( '<a href="%s">%s</a>', esc_url( get_permalink( $celos_page[0] ) ), esc_html( get_the_title( $celos_page[0] ) ) );
	}
}
if ( ! $celos_items ) {
	return;
}
printf(
	'<p %s>%s</p>',
	get_block_wrapper_attributes( array( 'class' => 'celos-footer-links' ) ),
	implode( ' <span aria-hidden="true">·</span> ', $celos_items ) // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
);
