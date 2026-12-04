<?php
/**
 * Optional visit counting with a self-hosted Umami (https://umami.is/).
 *
 * Off unless the option `celos_umami_website_id` holds the site's Umami website ID.
 * `celos_umami_script` overrides the script address. Counts only the site's own
 * address (so a staging copy is never counted), and never people who are signed in.
 *
 * @package celos
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'wp_head',
	function () {
		$id = (string) get_option( 'celos_umami_website_id', '' );
		if ( '' === $id || is_user_logged_in() ) {
			return;
		}
		$src  = (string) get_option( 'celos_umami_script', 'https://stats.broadreachcanada.ca/script.js' );
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		printf(
			'<script defer src="%s" data-website-id="%s" data-domains="%s"></script>' . "\n",
			esc_url( $src ),
			esc_attr( $id ),
			esc_attr( $host )
		);
	},
	20
);
