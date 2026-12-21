<?php
/**
 * Rink schedule block: the block's own location, else the page's.
 *
 * @package celos-rink-schedule
 */

defined( 'ABSPATH' ) || exit;

$celos_rs_location = (int) ( $attributes['locationId'] ?? 0 );
if ( ! $celos_rs_location && isset( $block->context['postId'] ) ) {
	$celos_rs_location = (int) get_post_meta( (int) $block->context['postId'], CELOS_RS_META, true );
}
if ( ! $celos_rs_location ) {
	$celos_rs_location = (int) get_post_meta( (int) get_the_ID(), CELOS_RS_META, true );
}
if ( $celos_rs_location ) {
	// The editor's preview shows one week; the page itself has them all.
	$celos_rs_preview = defined( 'REST_REQUEST' ) && REST_REQUEST;
	echo celos_rs_render( $celos_rs_location, (string) ( $attributes['heading'] ?? '' ), $celos_rs_preview ? 1 : 0 ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in celos_rs_render().
} elseif ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
	echo '<p><em>Set this rink’s City location ID in the page’s “Rink schedule” panel.</em></p>';
}
