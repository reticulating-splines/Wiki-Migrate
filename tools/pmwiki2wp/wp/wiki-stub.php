<?php
/**
 * Placeholder for an old PmWiki entry point (/wiki/wiki.php, /oven/wiki/wiki.php ...).
 * nginx serves .php files directly, so old links never reach WordPress's router.
 * This loads WordPress and sends a permanent redirect to the page's new address.
 */
define( 'WP_USE_THEMES', false );
$celos_dir = __DIR__;
while ( ! file_exists( $celos_dir . '/wp-load.php' ) && dirname( $celos_dir ) !== $celos_dir ) {
	$celos_dir = dirname( $celos_dir );
}
require $celos_dir . '/wp-load.php';
$target = function_exists( 'celos_legacy_target' ) ? celos_legacy_target( $_SERVER['REQUEST_URI'] ?? '' ) : null;
wp_redirect( $target ? $target : home_url( '/' ), 301, 'CELOS legacy' );
exit;
