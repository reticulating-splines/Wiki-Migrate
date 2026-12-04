<?php
/**
 * Give attackers less to go on. None of this changes what visitors see.
 *
 * - Login names stay private: the public REST user list, author archives
 *   (?author=1 → /author/admin/), the users sitemap and the author fields in
 *   link previews (oEmbed) are turned off for anyone not signed in.
 * - The WordPress version is not advertised in page headers or feeds.
 *
 * @package celos
 */

defined( 'ABSPATH' ) || exit;

add_filter(
	'rest_endpoints',
	function ( $endpoints ) {
		if ( ! is_user_logged_in() ) {
			foreach ( array_keys( $endpoints ) as $route ) {
				if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
					unset( $endpoints[ $route ] );
				}
			}
		}
		return $endpoints;
	}
);

add_action(
	'template_redirect',
	function () {
		if ( is_author() || ( isset( $_GET['author'] ) && ! is_user_logged_in() ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			wp_safe_redirect( home_url( '/' ), 301, 'CELOS' );
			exit;
		}
	},
	0
);

add_filter(
	'redirect_canonical',
	function ( $url, $requested ) {
		// Don't turn ?author=1 into /author/<login>/ before the redirect above runs.
		return ( false !== strpos( (string) $requested, 'author=' ) && ! is_user_logged_in() ) ? false : $url;
	},
	10,
	2
);

add_filter(
	'wp_sitemaps_add_provider',
	fn( $provider, $name ) => 'users' === $name ? false : $provider,
	10,
	2
);

add_filter(
	'oembed_response_data',
	function ( $data ) {
		unset( $data['author_name'], $data['author_url'] );
		return $data;
	}
);

remove_action( 'wp_head', 'wp_generator' );
add_filter( 'the_generator', '__return_empty_string' );
