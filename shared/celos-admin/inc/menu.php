<?php
/**
 * Simple mode menu: Home, Pages, Photos & files, Menus, My profile.
 *
 * Only the menu is trimmed; every screen stays reachable by URL and the
 * full menu returns the moment Simple mode is switched off.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Where "Menus" goes for this theme, or '' if the user can't edit menus.
 *
 * @return string Admin-relative URL.
 */
function menus_url() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return '';
	}
	if ( function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() ) {
		return 'site-editor.php?p=%2Fnavigation';
	}
	return current_theme_supports( 'menus' ) ? 'nav-menus.php' : '';
}

/**
 * Trim and relabel the admin menu.
 */
function simple_menu() {
	global $menu, $submenu;
	if ( ! is_simple() || ! is_array( $menu ) ) {
		return;
	}

	/**
	 * Filters the top-level menu items kept in Simple mode (by menu slug).
	 *
	 * Add 'edit.php' to keep Posts on a site that uses them.
	 *
	 * @param string[] $keep Menu slugs.
	 */
	$keep = (array) apply_filters(
		'celos_admin_simple_menu',
		array( 'celos-home', 'edit.php?post_type=page', 'upload.php', 'profile.php', 'celos-menus' )
	);

	// Administrators have Profile under Users; give everyone a top-level "My profile".
	if ( ! isset( $submenu['profile.php'] ) && ! in_array( 'profile.php', wp_list_pluck( $menu, 2 ), true ) ) {
		add_menu_page( __( 'My profile', 'celos-admin' ), __( 'My profile', 'celos-admin' ), 'read', 'profile.php', '', 'dashicons-admin-users', 70 );
	}
	$menus = menus_url();
	if ( $menus ) {
		add_menu_page( __( 'Menus', 'celos-admin' ), __( 'Menus', 'celos-admin' ), 'edit_theme_options', $menus, '', 'dashicons-menu', 65 );
		$keep[] = $menus;
	}

	$labels = array(
		'edit.php?post_type=page' => __( 'Pages', 'celos-admin' ),
		'upload.php'              => __( 'Photos & files', 'celos-admin' ),
		'profile.php'             => __( 'My profile', 'celos-admin' ),
	);
	foreach ( $menu as $pos => $item ) {
		$slug = $item[2] ?? '';
		if ( ! in_array( $slug, $keep, true ) ) {
			unset( $menu[ $pos ] );
			continue;
		}
		if ( isset( $labels[ $slug ] ) ) {
			$menu[ $pos ][0] = esc_html( $labels[ $slug ] );
		}
	}

	// Calm submenus.
	if ( isset( $submenu['edit.php?post_type=page'] ) ) {
		// Keep the registered folder screen entry (WordPress checks access against it).
		$folders = null;
		foreach ( $submenu['edit.php?post_type=page'] as $item ) {
			if ( 'celos-pages' === ( $item[2] ?? '' ) ) {
				$folders    = $item;
				$folders[0] = __( 'All pages', 'celos-admin' );
			}
		}
		$submenu['edit.php?post_type=page'] = array_values(
			array_filter(
				array(
					$folders ? $folders : array( __( 'All pages', 'celos-admin' ), 'edit_pages', 'edit.php?post_type=page' ),
					array( __( 'Add a page', 'celos-admin' ), 'edit_pages', 'post-new.php?post_type=page' ),
				)
			)
		);
	}
	if ( isset( $submenu['upload.php'] ) ) {
		$submenu['upload.php'] = array(
			array( __( 'All photos & files', 'celos-admin' ), 'upload_files', 'upload.php' ),
			array( __( 'Add photos or files', 'celos-admin' ), 'upload_files', 'media-new.php' ),
		);
	}
	unset( $submenu['profile.php'], $submenu['celos-home'] );
}
add_action( 'admin_menu', __NAMESPACE__ . '\simple_menu', 999 );

/**
 * Keep the right menu item highlighted on screens we route around (the folder view).
 *
 * @param string $parent_file Parent menu slug.
 * @return string
 */
function simple_parent_file( $parent_file ) {
	global $plugin_page, $submenu_file;
	if ( 'celos-pages' === $plugin_page ) {
		$submenu_file = 'edit.php?post_type=page'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		return 'edit.php?post_type=page';
	}
	if ( 'celos-howto' === $plugin_page && is_simple() ) {
		return 'celos-home';
	}
	return $parent_file;
}
add_filter( 'parent_file', __NAMESPACE__ . '\simple_parent_file' );

/**
 * Simple mode admin bar: drop the clutter (WordPress logo, comments, "New").
 *
 * @param \WP_Admin_Bar $bar Admin bar.
 */
function simple_admin_bar( $bar ) {
	if ( ! is_simple() ) {
		return;
	}
	foreach ( array( 'wp-logo', 'comments', 'new-content', 'updates', 'customize', 'search' ) as $id ) {
		$bar->remove_node( $id );
	}
}
add_action( 'admin_bar_menu', __NAMESPACE__ . '\simple_admin_bar', 999 );
