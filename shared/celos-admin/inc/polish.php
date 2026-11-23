<?php
/**
 * Small refinements: the CELOS green admin colour scheme (everyone) and a
 * quieter admin in Simple mode (no help tabs, screen options or update nags).
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

const COLOR_CHOSEN_META = 'celos_admin_color_chosen';

/**
 * Register the "CELOS green" colour scheme.
 */
function register_color_scheme() {
	wp_admin_css_color(
		'celos',
		_x( 'CELOS green', 'admin color scheme', 'celos-admin' ),
		add_query_arg( 'ver', asset_ver( 'assets/colors-celos.css' ), asset_url( 'assets/colors-celos.css' ) ),
		array( '#1f3324', '#3f6e3f', '#72a372', '#cde8cd' ),
		array(
			'base'    => '#b9d0b6',
			'focus'   => '#fff',
			'current' => '#fff',
		)
	);
}
add_action( 'admin_init', __NAMESPACE__ . '\register_color_scheme' );

/**
 * Use CELOS green for anyone still on the WordPress default scheme who hasn't
 * picked one themselves; anyone can choose another under My profile.
 *
 * @param string   $scheme Stored scheme.
 * @param string   $option Option name.
 * @param \WP_User $user   User.
 * @return string
 */
function default_color_scheme( $scheme, $option = '', $user = null ) {
	/**
	 * Filters whether CELOS green is the default admin colour scheme.
	 *
	 * @param bool $on Default true.
	 */
	if ( ! apply_filters( 'celos_admin_default_color_scheme', true ) ) {
		return $scheme;
	}
	if ( in_array( (string) $scheme, array( '', 'fresh', 'modern' ), true ) && ! get_user_meta( $user instanceof \WP_User ? $user->ID : get_current_user_id(), COLOR_CHOSEN_META, true ) ) {
		return 'celos';
	}
	return $scheme;
}
add_filter( 'get_user_option_admin_color', __NAMESPACE__ . '\default_color_scheme', 10, 3 );

/**
 * Once someone saves their profile, their colour choice is theirs.
 *
 * @param int $user_id User.
 */
function remember_color_choice( $user_id ) {
	if ( current_user_can( 'edit_user', $user_id ) && isset( $_POST['admin_color'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- core verified the profile nonce.
		update_user_meta( $user_id, COLOR_CHOSEN_META, '1' );
	}
}
add_action( 'personal_options_update', __NAMESPACE__ . '\remember_color_choice', 5 );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\remember_color_choice', 5 );

/**
 * Simple mode: no help tabs or "Screen Options" on any screen.
 *
 * @param \WP_Screen $screen Screen.
 */
function calm_screen( $screen ) {
	if ( is_simple() && $screen instanceof \WP_Screen ) {
		$screen->remove_help_tabs();
		add_filter( 'screen_options_show_screen', '__return_false' );
	}
}
add_action( 'current_screen', __NAMESPACE__ . '\calm_screen', 99 );

/**
 * Some screens add their help tabs after the screen is set up; remove those too.
 */
function calm_late_help() {
	if ( is_simple() && function_exists( 'get_current_screen' ) && get_current_screen() ) {
		get_current_screen()->remove_help_tabs();
	}
}
add_action( 'admin_head', __NAMESPACE__ . '\calm_late_help', 99 );

/**
 * Simple mode: no WordPress update and maintenance nags (the site's admin handles those).
 */
function calm_notices() {
	if ( ! is_simple() ) {
		return;
	}
	remove_action( 'admin_notices', 'update_nag', 3 );
	remove_action( 'network_admin_notices', 'update_nag', 3 );
	remove_action( 'admin_notices', 'maintenance_nag', 10 );
	remove_action( 'admin_notices', 'site_admin_notice' );
	remove_action( 'admin_notices', 'default_password_nag' );
	/**
	 * Fires when Simple mode quietens admin notices, so other code can remove its own.
	 */
	do_action( 'celos_admin_calm_notices' );
}
add_action( 'admin_head', __NAMESPACE__ . '\calm_notices', 1 );

/**
 * Simple mode footer: a pointer to the how-to instead of WordPress credits.
 *
 * @param string $text Footer text.
 * @return string
 */
function footer_text( $text ) {
	if ( ! is_simple() ) {
		return $text;
	}
	return sprintf(
		'<a href="%s">%s</a>',
		esc_url( admin_url( 'admin.php?page=celos-howto' ) ),
		esc_html__( 'How to edit this site', 'celos-admin' )
	);
}
add_filter( 'admin_footer_text', __NAMESPACE__ . '\footer_text', 20 );

/**
 * Simple mode: hide the WordPress version in the footer.
 *
 * @param string $text Footer text.
 * @return string
 */
function footer_version( $text ) {
	return is_simple() ? '' : $text;
}
add_filter( 'update_footer', __NAMESPACE__ . '\footer_version', 20 );

/**
 * Shared admin styles (mode switch, simple-mode tidy-ups) on every admin screen.
 */
function admin_styles() {
	wp_enqueue_style( 'celos-admin-common', asset_url( 'assets/admin.css' ), array(), asset_ver( 'assets/admin.css' ) );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\admin_styles' );

/**
 * Sensible defaults for media inserted the classic way (links off, large size).
 *
 * @param mixed $value Option value.
 * @return mixed
 */
function image_link_default( $value ) {
	return $value ? $value : 'none';
}
add_filter( 'option_image_default_link_type', __NAMESPACE__ . '\image_link_default' );
add_filter( 'default_option_image_default_link_type', __NAMESPACE__ . '\image_link_default' );
