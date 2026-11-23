<?php
/**
 * Render celos/include-page: the referenced page's content, rendered in place.
 *
 * @var array $attributes
 */
if ( ! isset( $GLOBALS['celos_include_stack'] ) ) {
	$GLOBALS['celos_include_stack'] = array();
}
$celos_include_stack = &$GLOBALS['celos_include_stack'];
$celos_pid  = isset( $attributes['pageId'] ) ? (int) $attributes['pageId'] : 0;
$celos_post = $celos_pid ? get_post( $celos_pid ) : null;
if ( ! $celos_post || in_array( $celos_pid, $celos_include_stack, true ) || count( $celos_include_stack ) > 3 ) {
	return;
}
if ( 'publish' !== $celos_post->post_status && ! current_user_can( 'read_post', $celos_pid ) ) {
	return;
}
$celos_include_stack[] = $celos_pid;
$celos_html            = do_blocks( $celos_post->post_content );
if ( ! empty( $attributes['showTitle'] ) ) {
	$celos_html = sprintf( '<h2 class="wp-block-heading celos-include-title">%s</h2>', esc_html( get_the_title( $celos_post ) ) ) . $celos_html;
}
array_pop( $celos_include_stack );
printf(
	'<div %s>%s</div>',
	get_block_wrapper_attributes( array( 'class' => 'celos-include' ) ),
	$celos_html // phpcs:ignore WordPress.Security.EscapeOutput -- rendered block content.
);
