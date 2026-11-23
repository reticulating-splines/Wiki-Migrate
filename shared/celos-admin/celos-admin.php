<?php
/**
 * Plugin Name:       CELOS Admin
 * Description:       A calmer, friendlier WordPress admin for the CELOS sites. Adds "Simple mode" (a short menu, a friendly home screen, pages as folders, an "Edit this page" link on the site and a quieter editor) plus small refinements for everyone.
 * Version:           1.0.0
 * Requires at least: 6.6
 * Requires PHP:      7.4
 * Author:            CELOS
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       celos-admin
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

const VERSION = '1.0.0';
const FILE    = __FILE__;

/**
 * URL of a file inside the plugin, with a cache-busting version.
 *
 * @param string $path Path relative to the plugin folder.
 * @return string
 */
function asset_url( $path ) {
	return plugins_url( $path, FILE );
}

/**
 * Version string for an asset: plugin version plus file time, so edits show up at once.
 *
 * @param string $path Path relative to the plugin folder.
 * @return string
 */
function asset_ver( $path ) {
	$file = __DIR__ . '/' . $path;
	return VERSION . ( file_exists( $file ) ? '.' . filemtime( $file ) : '' );
}

require_once __DIR__ . '/inc/mode.php';
require_once __DIR__ . '/inc/folders.php';
require_once __DIR__ . '/inc/rest.php';
require_once __DIR__ . '/inc/menu.php';
require_once __DIR__ . '/inc/home.php';
require_once __DIR__ . '/inc/pages.php';
require_once __DIR__ . '/inc/howto.php';
require_once __DIR__ . '/inc/frontend.php';
require_once __DIR__ . '/inc/editor.php';
require_once __DIR__ . '/inc/patterns.php';
require_once __DIR__ . '/inc/polish.php';
require_once __DIR__ . '/inc/login.php';
