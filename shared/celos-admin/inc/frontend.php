<?php
/**
 * On the public site: a small "Edit this page" link in place of the admin bar
 * (Simple mode), and PmWiki's ?action=edit / ?action=diff / ?action=login
 * addresses (everyone).
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Hide the admin bar on the site in Simple mode; the edit link replaces it.
 *
 * @param bool $show Show the bar.
 * @return bool
 */
function front_admin_bar( $show ) {
	return ( ! is_admin() && is_simple() ) ? false : $show;
}
add_filter( 'show_admin_bar', __NAMESPACE__ . '\front_admin_bar', 20 );

/**
 * The post the visitor is looking at, if it is a single editable thing.
 *
 * @return int
 */
function front_post_id() {
	if ( is_singular() ) {
		return (int) get_queried_object_id();
	}
	if ( is_home() && ! is_front_page() ) {
		return (int) get_option( 'page_for_posts' );
	}
	return 0;
}

/**
 * Styles for the edit link.
 */
function front_assets() {
	if ( ! is_simple() ) {
		return;
	}
	wp_enqueue_style( 'celos-admin-front', asset_url( 'assets/front.css' ), array(), asset_ver( 'assets/front.css' ) );
}
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\front_assets' );

/**
 * Print the edit link.
 */
function front_edit_link() {
	if ( ! is_simple() ) {
		return;
	}
	$id    = front_post_id();
	$links = array();
	if ( $id && current_user_can( 'edit_post', $id ) ) {
		$links[] = sprintf(
			'<a class="celos-edit-main" href="%s"><span aria-hidden="true">✎</span> %s</a>',
			esc_url( edit_url( $id ) ),
			esc_html__( 'Edit this page', 'celos-admin' )
		);
		$hist = history_url( $id );
		if ( $hist ) {
			$links[] = sprintf( '<a href="%s">%s</a>', esc_url( $hist ), esc_html__( 'History', 'celos-admin' ) );
		}
	}
	if ( current_user_can( 'edit_pages' ) ) {
		$links[] = sprintf(
			'<a href="%s">%s</a>',
			esc_url( new_page_url( $id && 'page' === get_post_type( $id ) ? (int) wp_get_post_parent_id( $id ) : 0 ) ),
			esc_html__( 'New page', 'celos-admin' )
		);
	}
	$links[] = sprintf( '<a href="%s">%s</a>', esc_url( admin_url() ), esc_html__( 'Site admin', 'celos-admin' ) );

	printf(
		'<nav class="celos-edit-pill" aria-label="%s">%s</nav>',
		esc_attr__( 'Editing tools', 'celos-admin' ),
		implode( '<span class="celos-sep" aria-hidden="true">·</span>', $links ) // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
	);
}
add_action( 'wp_footer', __NAMESPACE__ . '\front_edit_link', 50 );

/**
 * PmWiki habits: page?action=edit opens the editor, ?action=diff the history,
 * ?action=login the sign-in screen (coming back to the page afterwards).
 */
function pmwiki_actions() {
	// phpcs:ignore WordPress.Security.NonceVerification -- read-only routing to screens that check permissions themselves.
	$action = isset( $_GET['action'] ) ? sanitize_key( wp_unslash( $_GET['action'] ) ) : '';
	if ( ! in_array( $action, array( 'edit', 'diff', 'login' ), true ) || is_admin() ) {
		return;
	}
	$id   = front_post_id();
	$here = $id ? get_permalink( $id ) : home_url( '/' );

	if ( 'login' === $action ) {
		wp_safe_redirect( is_user_logged_in() ? $here : wp_login_url( $here ) );
		exit;
	}
	if ( ! $id ) {
		return;
	}
	$target = 'edit' === $action ? edit_url( $id ) : add_query_arg( 'post', $id, admin_url( 'post.php' ) );
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( 'edit' === $action ? $target : $here ) );
		exit;
	}
	if ( ! current_user_can( 'edit_post', $id ) ) {
		return;
	}
	if ( 'diff' === $action ) {
		$target = history_url( $id );
		if ( ! $target ) {
			return;
		}
	}
	wp_safe_redirect( $target );
	exit;
}
add_action( 'template_redirect', __NAMESPACE__ . '\pmwiki_actions', 5 );
