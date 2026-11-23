<?php
/**
 * Longer sign-ins.
 *
 * "Remember me" is ticked by default and, when ticked, the sign-in lasts a
 * year (WordPress's default is 14 days) so occasional editors aren't asked
 * for their password every time. Unticking it still gives the usual
 * browser-session sign-in, for shared computers.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * How long a remembered sign-in lasts.
 *
 * @param int  $seconds  Default length.
 * @param int  $user_id  User.
 * @param bool $remember Whether "Remember me" was ticked.
 * @return int
 */
function remember_length( $seconds, $user_id, $remember ) {
	if ( ! $remember ) {
		return $seconds;
	}
	/**
	 * Filters how many days a "Remember me" sign-in lasts.
	 *
	 * @param int $days    Days (default 365).
	 * @param int $user_id User.
	 */
	$days = (int) apply_filters( 'celos_admin_remember_days', 365, $user_id );
	return $days > 0 ? max( $seconds, $days * DAY_IN_SECONDS ) : $seconds;
}
add_filter( 'auth_cookie_expiration', __NAMESPACE__ . '\remember_length', 20, 3 );

/**
 * Whether to tick "Remember me" by default.
 *
 * @return bool
 */
function remember_by_default() {
	/**
	 * Filters whether "Remember me" starts ticked on the sign-in screen.
	 *
	 * @param bool $on Default true.
	 */
	return (bool) apply_filters( 'celos_admin_remember_by_default', true );
}

/**
 * Plainer label on the sign-in screen.
 *
 * @param string $translation Translated text.
 * @param string $text        Original text.
 * @param string $domain      Text domain.
 * @return string
 */
function login_words( $translation, $text, $domain ) {
	if ( 'default' === $domain && 'Remember Me' === $text ) {
		return __( 'Keep me signed in on this computer', 'celos-admin' );
	}
	return $translation;
}

/**
 * Sign-in screen only: plainer label.
 */
function login_init() {
	if ( remember_by_default() ) {
		add_filter( 'gettext', __NAMESPACE__ . '\login_words', 10, 3 );
	}
}
add_action( 'login_init', __NAMESPACE__ . '\login_init' );

/**
 * Tick "Remember me" unless the form was just sent (then keep the person's choice).
 */
function tick_remember() {
	if ( ! remember_by_default() || 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		return;
	}
	echo "<script>(function(){var b=document.getElementById('rememberme');if(b){b.checked=true;}})();</script>\n";
}
add_action( 'login_footer', __NAMESPACE__ . '\tick_remember' );
