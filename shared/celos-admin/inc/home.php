<?php
/**
 * Simple mode home screen, replacing the stock Dashboard.
 *
 * Find a page (as you type), Add a page, your recent pages, recent changes on
 * the whole site (PmWiki's RecentChanges) and a link to the how-to page.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Register the Home and How-to screens.
 *
 * In Simple mode Home is the first menu item. Otherwise it is still
 * reachable by URL (hidden), so links never break when the mode changes.
 */
function register_home() {
	if ( is_simple() ) {
		add_menu_page( __( 'Home', 'celos-admin' ), __( 'Home', 'celos-admin' ), 'edit_posts', 'celos-home', __NAMESPACE__ . '\render_home', 'dashicons-admin-home', 1 );
		add_submenu_page( 'celos-home', __( 'How to edit this site', 'celos-admin' ), __( 'How to…', 'celos-admin' ), 'edit_posts', 'celos-howto', __NAMESPACE__ . '\render_howto' );
	} else {
		add_submenu_page( '', __( 'Home', 'celos-admin' ), '', 'edit_posts', 'celos-home', __NAMESPACE__ . '\render_home' );
		add_submenu_page( 'index.php', __( 'How to edit this site', 'celos-admin' ), __( 'How to edit', 'celos-admin' ), 'edit_posts', 'celos-howto', __NAMESPACE__ . '\render_howto' );
	}
}
add_action( 'admin_menu', __NAMESPACE__ . '\register_home' );

/**
 * In Simple mode, the Dashboard is replaced by Home.
 */
function redirect_dashboard() {
	if ( is_simple() && current_user_can( 'edit_posts' ) && ! is_network_admin() ) {
		wp_safe_redirect( admin_url( 'admin.php?page=celos-home' ) );
		exit;
	}
}
add_action( 'load-index.php', __NAMESPACE__ . '\redirect_dashboard' );

/**
 * Assets for Home.
 *
 * @param string $hook Screen hook.
 */
function home_assets( $hook ) {
	if ( false === strpos( $hook, 'celos-home' ) && false === strpos( $hook, 'celos-howto' ) && false === strpos( $hook, 'celos-pages' ) ) {
		return;
	}
	wp_enqueue_style( 'celos-admin-screens', asset_url( 'assets/screens.css' ), array(), asset_ver( 'assets/screens.css' ) );
	wp_enqueue_script( 'celos-admin-screens', asset_url( 'assets/screens.js' ), array( 'wp-api-fetch', 'wp-i18n', 'wp-a11y' ), asset_ver( 'assets/screens.js' ), true );
	wp_set_script_translations( 'celos-admin-screens', 'celos-admin' );
}
add_action( 'admin_enqueue_scripts', __NAMESPACE__ . '\home_assets' );

/**
 * Pages, newest change first.
 *
 * @param array $extra Extra WP_Query args.
 * @return \WP_Post[]
 */
function recent_pages( $extra = array() ) {
	return get_posts(
		array_merge(
			array(
				'post_type'              => find_post_types(),
				'post_status'            => array( 'publish', 'draft', 'pending', 'private', 'future' ),
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'posts_per_page'         => 8,
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			),
			$extra
		)
	);
}

/**
 * One row in a "recent" list.
 *
 * @param \WP_Post $post     Page.
 * @param bool     $show_who Show who changed it.
 */
function recent_row( $post, $show_who = false ) {
	$can    = current_user_can( 'edit_post', $post->ID );
	$folder = folder_label( $post );
	$badge  = status_badge( $post->post_status );
	$who    = '';
	if ( $show_who ) {
		$last = (int) get_post_meta( $post->ID, '_edit_last', true );
		$user = $last ? get_userdata( $last ) : null;
		$who  = $user ? $user->display_name : '';
	}
	echo '<li class="celos-recent-item">';
	if ( $can ) {
		printf( '<a class="celos-recent-title" href="%s">%s</a>', esc_url( edit_url( $post->ID ) ), esc_html( title_of( $post ) ) );
	} else {
		printf( '<span class="celos-recent-title">%s</span>', esc_html( title_of( $post ) ) );
	}
	if ( $badge ) {
		printf( ' <span class="celos-badge celos-badge-%s">%s</span>', esc_attr( $post->post_status ), esc_html( $badge ) );
	}
	echo '<span class="celos-recent-meta">';
	if ( $folder ) {
		/* translators: %s: folder name. */
		printf( '<span class="celos-folder">%s</span> · ', esc_html( sprintf( __( 'in %s', 'celos-admin' ), $folder ) ) );
	}
	echo esc_html( when( $post->post_modified_gmt ) );
	if ( $who ) {
		/* translators: %s: person's name. */
		echo ' · ' . esc_html( sprintf( __( 'by %s', 'celos-admin' ), $who ) );
	}
	echo '</span><span class="celos-recent-actions">';
	if ( in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
		printf( '<a href="%s">%s</a>', esc_url( get_permalink( $post ) ), esc_html__( 'View', 'celos-admin' ) );
	}
	$undo = $can ? history_url( $post->ID, true ) : '';
	if ( $undo ) {
		printf( ' <a href="%s">%s</a>', esc_url( $undo ), esc_html__( 'Undo last change', 'celos-admin' ) );
	}
	echo '</span></li>';
}

/**
 * Render Home.
 */
function render_home() {
	$user   = wp_get_current_user();
	$name   = $user->first_name ? $user->first_name : $user->display_name;
	$mine   = recent_pages(
		array(
			'meta_key'   => '_edit_last', // phpcs:ignore WordPress.DB.SlowDBQuery
			'meta_value' => (string) $user->ID, // phpcs:ignore WordPress.DB.SlowDBQuery
		)
	);
	$recent = recent_pages( array( 'posts_per_page' => 12 ) );
	?>
	<div class="wrap celos-screen celos-home">
		<h1 class="celos-hello">
			<?php
			/* translators: %s: the user's first name. */
			echo esc_html( sprintf( __( 'Hello, %s', 'celos-admin' ), $name ) );
			?>
		</h1>
		<p class="celos-lede">
			<?php
			/* translators: %s: site name. */
			echo esc_html( sprintf( __( 'What would you like to do on %s today?', 'celos-admin' ), get_bloginfo( 'name' ) ) );
			?>
		</p>

		<form class="celos-find" role="search" action="<?php echo esc_url( admin_url( 'admin.php' ) ); ?>" method="get" data-celos-find>
			<input type="hidden" name="page" value="celos-pages" />
			<label for="celos-find-input" class="celos-find-label"><?php esc_html_e( 'Find a page to edit', 'celos-admin' ); ?></label>
			<div class="celos-find-box">
				<span class="dashicons dashicons-search" aria-hidden="true"></span>
				<input type="search" id="celos-find-input" name="s" autocomplete="off" spellcheck="false"
					placeholder="<?php esc_attr_e( 'Start typing part of the page name…', 'celos-admin' ); ?>"
					role="combobox" aria-expanded="false" aria-controls="celos-find-results" aria-autocomplete="list" />
			</div>
			<ul id="celos-find-results" class="celos-find-results" role="listbox" hidden></ul>
			<p class="celos-find-hint" id="celos-find-hint"><?php esc_html_e( 'Results appear as you type. Use the arrow keys and Enter, or click.', 'celos-admin' ); ?></p>
		</form>

		<div class="celos-actions">
			<?php if ( current_user_can( 'edit_pages' ) ) : ?>
				<a class="celos-action celos-action-primary" href="<?php echo esc_url( new_page_url() ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add a page', 'celos-admin' ); ?></a>
				<a class="celos-action" href="<?php echo esc_url( admin_url( 'edit.php?post_type=page' ) ); ?>"><span class="dashicons dashicons-category" aria-hidden="true"></span><?php esc_html_e( 'All pages, by folder', 'celos-admin' ); ?></a>
			<?php endif; ?>
			<?php if ( current_user_can( 'upload_files' ) ) : ?>
				<a class="celos-action" href="<?php echo esc_url( admin_url( 'media-new.php' ) ); ?>"><span class="dashicons dashicons-format-image" aria-hidden="true"></span><?php esc_html_e( 'Add photos or files', 'celos-admin' ); ?></a>
			<?php endif; ?>
			<a class="celos-action" href="<?php echo esc_url( home_url( '/' ) ); ?>"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span><?php esc_html_e( 'Go to the site', 'celos-admin' ); ?></a>
			<a class="celos-action" href="<?php echo esc_url( admin_url( 'admin.php?page=celos-howto' ) ); ?>"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e( 'How to…', 'celos-admin' ); ?></a>
		</div>

		<div class="celos-columns">
			<section class="celos-card" aria-labelledby="celos-mine-h">
				<h2 id="celos-mine-h"><?php esc_html_e( 'Pages you edited recently', 'celos-admin' ); ?></h2>
				<?php if ( $mine ) : ?>
					<ul class="celos-recent">
						<?php
						foreach ( $mine as $p ) {
							recent_row( $p );
						}
						?>
					</ul>
				<?php else : ?>
					<p class="celos-empty"><?php esc_html_e( 'Pages you change will be listed here, so you can get back to them quickly.', 'celos-admin' ); ?></p>
				<?php endif; ?>
			</section>
			<section class="celos-card" aria-labelledby="celos-recent-h">
				<h2 id="celos-recent-h"><?php esc_html_e( 'Recent changes (whole site)', 'celos-admin' ); ?></h2>
				<ul class="celos-recent">
					<?php
					foreach ( $recent as $p ) {
						recent_row( $p, true );
					}
					?>
				</ul>
				<p><a href="<?php echo esc_url( admin_url( 'admin.php?page=celos-pages&view=recent' ) ); ?>"><?php esc_html_e( 'More recent changes', 'celos-admin' ); ?></a></p>
			</section>
		</div>

		<p class="celos-mode-note">
			<?php if ( is_simple() ) : ?>
				<?php esc_html_e( 'You are using Simple mode.', 'celos-admin' ); ?>
				<a href="<?php echo esc_url( toggle_url( false, admin_url( 'index.php' ) ) ); ?>"><?php esc_html_e( 'Show the full WordPress admin', 'celos-admin' ); ?></a>
			<?php else : ?>
				<a href="<?php echo esc_url( toggle_url( true, admin_url( 'admin.php?page=celos-home' ) ) ); ?>"><?php esc_html_e( 'Switch to Simple mode', 'celos-admin' ); ?></a>
			<?php endif; ?>
		</p>
	</div>
	<?php
}
