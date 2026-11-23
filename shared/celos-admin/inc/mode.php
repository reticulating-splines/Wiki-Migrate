<?php
/**
 * Simple mode: a per-user setting, switched from the admin bar.
 *
 * It is a mode, not a restriction: it changes what is shown, never what a
 * user is allowed to do. Stored in user meta `celos_simple_mode` ('1' or '0');
 * when unset, it is on for people who can't manage the site (Editors and
 * below) and off for Administrators.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

const MODE_META = 'celos_simple_mode';

/**
 * The default for a user who has never switched.
 *
 * @param \WP_User $user User.
 * @return bool
 */
function simple_mode_default( $user ) {
	$on = $user instanceof \WP_User && ! user_can( $user, 'manage_options' );
	/**
	 * Filters whether Simple mode starts on for a user who hasn't chosen yet.
	 *
	 * @param bool     $on   Default: on for everyone who can't manage options.
	 * @param \WP_User $user The user.
	 */
	return (bool) apply_filters( 'celos_admin_simple_mode_default', $on, $user );
}

/**
 * Is Simple mode on for a user (default: the current user)?
 *
 * @param int $user_id User ID, or 0 for the current user.
 * @return bool
 */
function is_simple( $user_id = 0 ) {
	$user_id = $user_id ? (int) $user_id : get_current_user_id();
	if ( ! $user_id || ! user_can( $user_id, 'edit_posts' ) ) {
		return false;
	}
	$stored = get_user_meta( $user_id, MODE_META, true );
	$on     = '' === $stored ? simple_mode_default( get_userdata( $user_id ) ) : '1' === $stored;
	/**
	 * Filters the final Simple mode state for a user.
	 *
	 * @param bool $on      Whether Simple mode is on.
	 * @param int  $user_id The user.
	 */
	return (bool) apply_filters( 'celos_admin_is_simple', $on, $user_id );
}

/**
 * URL that switches the current user's mode.
 *
 * @param bool   $simple   Switch to Simple mode (true) or the full admin (false).
 * @param string $redirect Where to go afterwards (defaults to the current page).
 * @return string
 */
function toggle_url( $simple, $redirect = '' ) {
	$args = array(
		'action' => 'celos_admin_mode',
		'mode'   => $simple ? 'simple' : 'full',
	);
	if ( $redirect ) {
		$args['redirect_to'] = rawurlencode( $redirect );
	}
	return wp_nonce_url( add_query_arg( $args, admin_url( 'admin-post.php' ) ), 'celos_admin_mode' );
}

/**
 * Handle the switch: capability and nonce checked, then back to where the user was.
 */
function handle_toggle() {
	if ( ! current_user_can( 'edit_posts' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'celos-admin' ), '', array( 'response' => 403 ) );
	}
	check_admin_referer( 'celos_admin_mode' );

	$simple = isset( $_GET['mode'] ) && 'simple' === sanitize_key( wp_unslash( $_GET['mode'] ) );
	update_user_meta( get_current_user_id(), MODE_META, $simple ? '1' : '0' );

	$to = isset( $_GET['redirect_to'] ) ? esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ) : '';
	if ( ! $to ) {
		$to = (string) wp_get_referer();
	}
	// Screens that only exist in one mode go to their counterpart in the other.
	if ( ! $simple && false !== strpos( $to, 'page=celos-home' ) ) {
		$to = admin_url( 'index.php' );
	}
	if ( $simple && preg_match( '#/wp-admin/(index\.php)?(\?|$)#', $to ) ) {
		$to = admin_url( 'admin.php?page=celos-home' );
	}
	wp_safe_redirect( $to ? $to : admin_url() );
	exit;
}
add_action( 'admin_post_celos_admin_mode', __NAMESPACE__ . '\handle_toggle' );

/**
 * The switch in the admin bar: "Simple mode: on/off".
 *
 * @param \WP_Admin_Bar $bar Admin bar.
 */
function admin_bar_toggle( $bar ) {
	if ( ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	$on    = is_simple();
	$label = $on ? __( 'Simple mode: on', 'celos-admin' ) : __( 'Simple mode: off', 'celos-admin' );
	$bar->add_node(
		array(
			'id'     => 'celos-simple-mode',
			'parent' => 'top-secondary',
			'title'  => '<span class="ab-icon" aria-hidden="true"></span><span class="ab-label">' . esc_html( $label ) . '</span>',
			'href'   => toggle_url( ! $on ),
			'meta'   => array(
				'class' => $on ? 'celos-is-on' : 'celos-is-off',
				'title' => $on ? __( 'Switch to the full WordPress admin', 'celos-admin' ) : __( 'Switch to the simpler admin', 'celos-admin' ),
			),
		)
	);
}
add_action( 'admin_bar_menu', __NAMESPACE__ . '\admin_bar_toggle', 5 );

/**
 * Small admin-bar styles for the switch (all screens where the bar shows).
 */
function admin_bar_style() {
	if ( ! is_admin_bar_showing() || ! current_user_can( 'edit_posts' ) ) {
		return;
	}
	wp_enqueue_style( 'celos-admin-bar', asset_url( 'assets/admin-bar.css' ), array( 'admin-bar' ), asset_ver( 'assets/admin-bar.css' ) );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\admin_bar_style' );
add_action( 'wp_enqueue_scripts', __NAMESPACE__ . '\admin_bar_style' );

/**
 * Body class so styles can follow the mode.
 *
 * @param string $classes Space-separated classes.
 * @return string
 */
function admin_body_class( $classes ) {
	return $classes . ( is_simple() ? ' celos-simple' : ' celos-full' );
}
add_filter( 'admin_body_class', __NAMESPACE__ . '\admin_body_class' );

/**
 * A Simple mode checkbox on the profile screen too, for people who look there first.
 *
 * @param \WP_User $user User being edited.
 */
function profile_field( $user ) {
	if ( ! user_can( $user, 'edit_posts' ) ) {
		return;
	}
	?>
	<h2><?php esc_html_e( 'Simple mode', 'celos-admin' ); ?></h2>
	<table class="form-table" role="presentation">
		<tr>
			<th scope="row"><?php esc_html_e( 'Admin style', 'celos-admin' ); ?></th>
			<td>
				<label for="celos_simple_mode">
					<input type="checkbox" name="celos_simple_mode" id="celos_simple_mode" value="1" <?php checked( is_simple( $user->ID ) ); ?> />
					<?php esc_html_e( 'Use Simple mode: a short menu, a friendly home screen and a quieter editor.', 'celos-admin' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'You can also switch at any time from the bar at the top of the screen.', 'celos-admin' ); ?></p>
				<?php wp_nonce_field( 'celos_admin_profile', 'celos_admin_profile_nonce' ); ?>
			</td>
		</tr>
	</table>
	<?php
}
add_action( 'show_user_profile', __NAMESPACE__ . '\profile_field' );
add_action( 'edit_user_profile', __NAMESPACE__ . '\profile_field' );

/**
 * Save the profile checkbox.
 *
 * @param int $user_id User being saved.
 */
function profile_save( $user_id ) {
	if ( ! isset( $_POST['celos_admin_profile_nonce'] ) || ! current_user_can( 'edit_user', $user_id ) || ! user_can( $user_id, 'edit_posts' ) ) {
		return;
	}
	if ( ! wp_verify_nonce( sanitize_key( wp_unslash( $_POST['celos_admin_profile_nonce'] ) ), 'celos_admin_profile' ) ) {
		return;
	}
	update_user_meta( $user_id, MODE_META, empty( $_POST['celos_simple_mode'] ) ? '0' : '1' );
}
add_action( 'personal_options_update', __NAMESPACE__ . '\profile_save' );
add_action( 'edit_user_profile_update', __NAMESPACE__ . '\profile_save' );

/**
 * Keep Simple mode on when someone who had it by default is made an Administrator.
 *
 * Without this, an Editor who is promoted (so they can, say, edit menus) would
 * suddenly land in the full admin. Only a role change that newly grants
 * `manage_options` counts, and only when the user never chose a mode.
 *
 * @param int      $user_id   User.
 * @param string   $role      New role.
 * @param string[] $old_roles Previous roles.
 */
function keep_simple_on_promotion( $user_id, $role, $old_roles ) {
	if ( empty( $old_roles ) || '' !== get_user_meta( $user_id, MODE_META, true ) ) {
		return;
	}
	$grants = function ( $roles ) {
		foreach ( (array) $roles as $r ) {
			$obj = get_role( $r );
			if ( $obj && $obj->has_cap( 'manage_options' ) ) {
				return true;
			}
		}
		return false;
	};
	$could_edit = false;
	foreach ( (array) $old_roles as $r ) {
		$obj        = get_role( $r );
		$could_edit = $could_edit || ( $obj && $obj->has_cap( 'edit_posts' ) );
	}
	if ( $could_edit && ! $grants( $old_roles ) && $grants( array( $role ) ) ) {
		update_user_meta( $user_id, MODE_META, '1' );
	}
}
add_action( 'set_user_role', __NAMESPACE__ . '\keep_simple_on_promotion', 10, 3 );
