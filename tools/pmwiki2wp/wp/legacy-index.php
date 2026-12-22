<?php
/**
 * Placed in folders that exist only for old wiki addresses (/oven/, /oven/wiki/ ...).
 * A real folder would hide a WordPress page with the same address, so this hands
 * the request to WordPress as if the folder were not there. A wiki's own folder
 * (/skating/) goes to that wiki's front page unless a page has that exact address.
 */
$celos_dir = __DIR__;
while ( ! file_exists( $celos_dir . '/wp-blog-header.php' ) && dirname( $celos_dir ) !== $celos_dir ) {
	$celos_dir = dirname( $celos_dir );
}
$_SERVER['PHP_SELF']    = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';
define( 'WP_USE_THEMES', true );
require_once $celos_dir . '/wp-load.php';
$celos_path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
$celos_page = '' !== $celos_path ? get_page_by_path( $celos_path ) : null; // Also finds attachments.
if ( '' !== $celos_path && function_exists( 'celos_legacy_target' ) && ( ! $celos_page || 'page' !== $celos_page->post_type ) ) {
	$celos_to = celos_legacy_target( '/' . preg_replace( '#/wiki$#', '', $celos_path ) . '/wiki/' );
	if ( $celos_to ) {
		wp_safe_redirect( $celos_to, 301, 'CELOS legacy' );
		exit;
	}
}
require $celos_dir . '/wp-blog-header.php';
