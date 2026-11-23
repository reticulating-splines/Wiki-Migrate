<?php
/**
 * Render celos/section-pages: the current page's section as a list.
 *
 * @var array    $attributes
 * @var WP_Block $block
 */
$celos_id = $block->context['postId'] ?? get_queried_object_id();
if ( ! $celos_id || 'page' !== get_post_type( $celos_id ) ) {
	return;
}
// The wiki's own list for this folder (Group.DocumentList, Group.ArticleList), if it has one.
$celos_own = celos_render_slot( $celos_id, 'folder_contents' );
if ( '' !== $celos_own ) {
	printf(
		'<nav %s><h2 class="celos-box-title">%s</h2>%s</nav>',
		get_block_wrapper_attributes( array( 'class' => 'celos-box celos-folder-contents', 'aria-label' => esc_attr( $attributes['heading'] ) ) ),
		esc_html( $attributes['heading'] ),
		$celos_own // phpcs:ignore WordPress.Security.EscapeOutput -- rendered block content.
	);
	return;
}
if ( ! get_option( 'celos_auto_folder_contents', 1 ) ) {
	return; // this site's folders only list pages the wiki itself listed
}
$celos_anc  = get_post_ancestors( $celos_id );
$celos_root = $celos_anc ? end( $celos_anc ) : $celos_id;
$celos_kids = get_pages(
	array(
		'child_of'    => $celos_root,
		'sort_column' => 'menu_order,post_title',
		'post_status' => is_user_logged_in() ? array( 'publish', 'private' ) : array( 'publish' ),
	)
);
$celos_items = $celos_kids ? array_merge( array( get_post( $celos_root ) ), $celos_kids ) : array();
if ( ! $celos_items ) {
	// Pages of the home folder sit at the top level, so list the pages from
	// the same wiki folder (group) instead, as PmWiki's "Folder contents" did.
	$celos_name = (string) get_post_meta( $celos_id, '_pmwiki_name', true );
	if ( ! preg_match( '/^(.*?\.)[^.]+$/', $celos_name, $celos_m ) ) {
		return;
	}
	$celos_root  = 0;
	$celos_items = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => is_user_logged_in() ? array( 'publish', 'private' ) : array( 'publish' ),
			'posts_per_page' => 200,
			'post_parent'    => 0,
			'orderby'        => 'title',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_celos_is_sidebar',
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => '_pmwiki_name',
					'value'   => '^' . preg_quote( $celos_m[1], '' ),
					'compare' => 'REGEXP',
				),
			),
		)
	);
	$celos_front = (int) get_option( 'page_on_front' );
	usort( $celos_items, fn( $a, $b ) => ( (int) $b->ID === $celos_front ) <=> ( (int) $a->ID === $celos_front ) );
	if ( count( $celos_items ) < 2 ) {
		return;
	}
	$celos_root = (int) $celos_items[0]->ID;
}
$celos_li    = '';
foreach ( $celos_items as $celos_p ) {
	$celos_current = (int) $celos_p->ID === (int) $celos_id;
	$celos_li     .= sprintf(
		'<li class="%s"><a href="%s"%s>%s</a></li>',
		$celos_p->ID === $celos_root ? 'is-section-root' : ( $celos_p->post_parent && $celos_p->post_parent !== $celos_root ? 'is-nested' : '' ),
		esc_url( get_permalink( $celos_p ) ),
		$celos_current ? ' aria-current="page"' : '',
		esc_html( get_the_title( $celos_p ) )
	);
}
printf(
	'<nav %s><h2 class="celos-box-title">%s</h2><ul>%s</ul></nav>',
	get_block_wrapper_attributes( array( 'class' => 'celos-box', 'aria-label' => esc_attr( $attributes['heading'] ) ) ),
	esc_html( $attributes['heading'] ),
	$celos_li // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
);
