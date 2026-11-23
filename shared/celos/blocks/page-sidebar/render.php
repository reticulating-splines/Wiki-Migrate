<?php
/**
 * Render celos/page-sidebar: the wiki page that fills a layout slot for the current page.
 *
 * @var array    $attributes
 * @var WP_Block $block
 */
$celos_id   = (int) ( $block->context['postId'] ?? get_queried_object_id() );
$celos_slot = sanitize_key( $attributes['slot'] ?? 'sidebar_right' );
$celos_slot = array( 'right' => 'sidebar_right', 'left' => 'sidebar_left' )[ $celos_slot ] ?? $celos_slot;
$celos_html = $celos_id ? celos_render_slot( $celos_id, $celos_slot ) : '';
if ( '' === $celos_html ) {
	return;
}
$celos_box   = ! empty( $attributes['box'] );
$celos_title = (string) ( $attributes['heading'] ?? '' );
printf(
	'<div %s>%s%s</div>',
	get_block_wrapper_attributes( array( 'class' => ( $celos_box ? 'celos-box ' : '' ) . 'celos-slot celos-slot-' . str_replace( '_', '-', $celos_slot ) ) ),
	$celos_title ? '<h2 class="celos-box-title">' . esc_html( $celos_title ) . '</h2>' : '',
	$celos_html // phpcs:ignore WordPress.Security.EscapeOutput -- rendered block content.
);
