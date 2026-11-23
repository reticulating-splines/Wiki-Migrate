<?php
/**
 * Render celos/page-sidebar: the content of the sidebar page linked to the current page.
 *
 * @var array    $attributes
 * @var WP_Block $block
 */
$celos_id   = $block->context['postId'] ?? get_queried_object_id();
$celos_slot = 'left' === ( $attributes['slot'] ?? 'right' ) ? 'left' : 'right';
$celos_sid  = $celos_id ? (int) get_post_meta( $celos_id, "_celos_sidebar_$celos_slot", true ) : 0;
$celos_side = $celos_sid ? get_post( $celos_sid ) : null;
if ( ! $celos_side || 'publish' !== $celos_side->post_status ) {
	return;
}
if ( ! isset( $GLOBALS['celos_include_stack'] ) ) {
	$GLOBALS['celos_include_stack'] = array();
}
if ( in_array( $celos_sid, $GLOBALS['celos_include_stack'], true ) ) {
	return;
}
$GLOBALS['celos_include_stack'][] = $celos_sid;
$celos_html                       = do_blocks( $celos_side->post_content );
array_pop( $GLOBALS['celos_include_stack'] );
if ( ! trim( wp_strip_all_tags( $celos_html, true ) ) && false === strpos( $celos_html, '<img' ) ) {
	return;
}
$celos_edit = current_user_can( 'edit_post', $celos_sid )
	? sprintf( '<p class="celos-sidebar-edit"><a href="%s">%s</a></p>', esc_url( get_edit_post_link( $celos_sid ) ), esc_html__( 'Edit this sidebar', 'celos' ) )
	: '';
printf(
	'<div %s>%s%s</div>',
	get_block_wrapper_attributes( array( 'class' => 'celos-box celos-wiki-sidebar' ) ),
	$celos_html, // phpcs:ignore WordPress.Security.EscapeOutput -- rendered block content.
	$celos_edit // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
);
