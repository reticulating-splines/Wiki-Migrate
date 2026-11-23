<?php
/**
 * Pages as folders: a tree like PmWiki's groups, plus a "recently changed" view.
 *
 * Available to everyone as Pages › Folders; in Simple mode it replaces the
 * plain page list (the list is one click away for search and bulk actions).
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Register the screen under Pages.
 */
function register_pages_screen() {
	add_submenu_page( 'edit.php?post_type=page', __( 'Pages by folder', 'celos-admin' ), __( 'Folders', 'celos-admin' ), 'edit_pages', 'celos-pages', __NAMESPACE__ . '\render_pages', 1 );
}
add_action( 'admin_menu', __NAMESPACE__ . '\register_pages_screen' );

/**
 * In Simple mode, the bare page list opens as folders instead.
 */
function redirect_page_list() {
	// phpcs:disable WordPress.Security.NonceVerification -- read-only routing.
	if ( ! is_simple() || 'page' !== ( $_GET['post_type'] ?? '' ) ) {
		return;
	}
	$args = array_diff( array_keys( $_GET ), array( 'post_type' ) );
	// phpcs:enable
	if ( $args ) {
		return; // a search, filter, sort, bulk action or the "plain list" link: leave the list alone
	}
	wp_safe_redirect( admin_url( 'admin.php?page=celos-pages' ) );
	exit;
}
add_action( 'load-edit.php', __NAMESPACE__ . '\redirect_page_list' );

/**
 * All pages as light rows (no content), keyed by ID.
 *
 * @return object[]
 */
function page_rows() {
	global $wpdb;
	$statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );
	$in       = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title, post_parent, post_status, post_modified_gmt, post_author, menu_order FROM {$wpdb->posts} WHERE post_type = 'page' AND post_status IN ($in) ORDER BY menu_order ASC, post_title ASC", $statuses ) );

	$sidebar_ids = array_map(
		'intval',
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_celos_is_sidebar' AND meta_value <> ''" )
	);
	$can_all     = current_user_can( 'edit_others_pages' ) && current_user_can( 'edit_published_pages' ) && current_user_can( 'edit_private_pages' );
	$uid         = get_current_user_id();

	$out = array();
	foreach ( $rows as $r ) {
		$r->ID          = (int) $r->ID;
		$r->post_parent = (int) $r->post_parent;
		$r->title       = '' === trim( $r->post_title ) ? __( '(no title)', 'celos-admin' ) : html_entity_decode( wp_strip_all_tags( $r->post_title ), ENT_QUOTES, 'UTF-8' );
		$r->is_sidebar  = in_array( $r->ID, $sidebar_ids, true );
		if ( $can_all ) {
			$r->can_edit = true;
		} elseif ( (int) $r->post_author === $uid ) {
			$r->can_edit = current_user_can( 'edit_post', $r->ID );
		} else {
			$r->can_edit = false;
		}
		if ( 'private' === $r->post_status && ! $r->can_edit && ! current_user_can( 'read_private_pages' ) ) {
			continue;
		}
		$out[ $r->ID ] = $r;
	}
	// A parent we can't see (or that is trashed) shouldn't hide its children.
	foreach ( $out as $r ) {
		if ( $r->post_parent && ! isset( $out[ $r->post_parent ] ) ) {
			$r->post_parent = 0;
		}
	}
	return $out;
}

/**
 * Render one page row.
 *
 * @param object $r         Row.
 * @param string $folder    Folder label (plain text).
 * @param int    $kids      Number of pages inside (0 for a plain page).
 */
function page_row_html( $r, $folder, $kids = 0 ) {
	$view   = in_array( $r->post_status, array( 'publish', 'private' ), true ) ? get_permalink( $r->ID ) : '';
	$badge  = status_badge( $r->post_status );
	$search = strtolower( $r->title . ' ' . $folder );
	printf( '<div class="celos-row" data-search="%s">', esc_attr( $search ) );
	echo '<span class="celos-row-title">';
	if ( $kids ) {
		echo '<span class="dashicons dashicons-category" aria-hidden="true"></span>';
	} else {
		echo '<span class="dashicons dashicons-media-default" aria-hidden="true"></span>';
	}
	echo '<span class="celos-row-name">';
	if ( $r->can_edit ) {
		printf( '<a href="%s">%s</a>', esc_url( edit_url( $r->ID ) ), esc_html( $r->title ) );
	} else {
		echo esc_html( $r->title );
	}
	if ( $kids ) {
		/* translators: %d: number of pages. */
		printf( ' <span class="celos-count">%s</span>', esc_html( sprintf( _n( '%d page inside', '%d pages inside', $kids, 'celos-admin' ), $kids ) ) );
	}
	if ( $badge ) {
		printf( ' <span class="celos-badge celos-badge-%s">%s</span>', esc_attr( $r->post_status ), esc_html( $badge ) );
	}
	if ( $r->is_sidebar ) {
		printf( ' <span class="celos-badge celos-badge-sidebar" title="%s">%s</span>', esc_attr__( 'Shown inside other pages, e.g. as a sidebar', 'celos-admin' ), esc_html__( 'Sidebar box', 'celos-admin' ) );
	}
	echo '</span></span>';
	printf(
		'<span class="celos-row-folder">%s</span>',
		$folder ? esc_html( $folder ) : '<span class="celos-muted">' . esc_html__( 'Top level', 'celos-admin' ) . '</span>'
	);
	printf( '<span class="celos-row-date" title="%s">%s</span>', esc_attr__( 'Last changed', 'celos-admin' ), esc_html( when( $r->post_modified_gmt ) ) );
	echo '<span class="celos-row-actions">';
	if ( $view ) {
		/* translators: %s: page title. */
		printf( '<a href="%s" aria-label="%s">%s</a>', esc_url( $view ), esc_attr( sprintf( __( 'View %s', 'celos-admin' ), $r->title ) ), esc_html__( 'View', 'celos-admin' ) );
	}
	if ( $r->can_edit && current_user_can( 'edit_pages' ) ) {
		/* translators: %s: folder title. */
		printf( '<a href="%s" aria-label="%s">%s</a>', esc_url( new_page_url( $r->ID ) ), esc_attr( sprintf( __( 'Add a page inside %s', 'celos-admin' ), $r->title ) ), esc_html__( 'Add page inside', 'celos-admin' ) );
	}
	echo '</span></div>';
}

/**
 * Render a branch of the tree.
 *
 * @param int     $parent   Parent ID.
 * @param array   $children parent => child IDs.
 * @param array   $rows     All rows.
 * @param string[] $trail   Ancestor titles.
 */
function render_branch( $parent, $children, $rows, $trail ) {
	$folder = implode( ' › ', $trail );
	foreach ( $children[ $parent ] ?? array() as $id ) {
		$r     = $rows[ $id ];
		$kids  = count_descendants( $id, $children );
		if ( $kids ) {
			printf( '<details class="celos-folder" data-id="%d"><summary>', (int) $id );
			page_row_html( $r, $folder, $kids );
			echo '</summary><div class="celos-folder-body">';
			render_branch( $id, $children, $rows, array_merge( $trail, array( $r->title ) ) );
			echo '</div></details>';
		} else {
			page_row_html( $r, $folder );
		}
	}
}

/**
 * Number of pages under a page, at any depth.
 *
 * @param int   $id       Page.
 * @param array $children parent => child IDs.
 * @return int
 */
function count_descendants( $id, $children ) {
	$n = 0;
	foreach ( $children[ $id ] ?? array() as $kid ) {
		$n += 1 + count_descendants( $kid, $children );
	}
	return $n;
}

/**
 * Render the screen.
 */
function render_pages() {
	$view = isset( $_GET['view'] ) && 'recent' === $_GET['view'] ? 'recent' : 'folders'; // phpcs:ignore WordPress.Security.NonceVerification
	$q    = isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	$rows = page_rows();
	$base = admin_url( 'admin.php?page=celos-pages' );
	?>
	<div class="wrap celos-screen celos-pages">
		<h1 class="wp-heading-inline"><?php esc_html_e( 'Pages', 'celos-admin' ); ?></h1>
		<?php if ( current_user_can( 'edit_pages' ) ) : ?>
			<a class="page-title-action" href="<?php echo esc_url( new_page_url() ); ?>"><?php esc_html_e( 'Add a page', 'celos-admin' ); ?></a>
		<?php endif; ?>
		<hr class="wp-header-end" />

		<div class="celos-pages-bar">
			<nav class="celos-views" aria-label="<?php esc_attr_e( 'How to show pages', 'celos-admin' ); ?>">
				<a href="<?php echo esc_url( $base ); ?>" <?php echo 'folders' === $view ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'By folder', 'celos-admin' ); ?></a>
				<a href="<?php echo esc_url( add_query_arg( 'view', 'recent', $base ) ); ?>" <?php echo 'recent' === $view ? 'aria-current="page"' : ''; ?>><?php esc_html_e( 'Recently changed', 'celos-admin' ); ?></a>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=page&celos_list=1' ) ); ?>"><?php esc_html_e( 'Plain list (more tools)', 'celos-admin' ); ?></a>
			</nav>
			<p class="celos-filter">
				<label for="celos-filter-input"><?php esc_html_e( 'Find a page', 'celos-admin' ); ?></label>
				<input type="search" id="celos-filter-input" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php esc_attr_e( 'Type part of a name…', 'celos-admin' ); ?>" autocomplete="off" data-celos-filter />
				<span class="celos-filter-count" aria-live="polite"></span>
			</p>
		</div>

		<div class="celos-tree-head" aria-hidden="true">
			<span><?php esc_html_e( 'Page', 'celos-admin' ); ?></span>
			<span><?php esc_html_e( 'Folder', 'celos-admin' ); ?></span>
			<span><?php esc_html_e( 'Last changed', 'celos-admin' ); ?></span>
			<span></span>
		</div>
		<?php
		if ( 'recent' === $view ) {
			uasort( $rows, fn( $a, $b ) => strcmp( $b->post_modified_gmt, $a->post_modified_gmt ) );
			echo '<div class="celos-tree celos-flat" data-celos-tree>';
			foreach ( array_slice( $rows, 0, 100, true ) as $r ) {
				page_row_html( $r, folder_label( $r->ID ) );
			}
			echo '</div>';
		} else {
			$children = array();
			foreach ( $rows as $r ) {
				$children[ $r->post_parent ][] = $r->ID;
			}
			// Top-level pages with nothing inside go together at the top, like the wiki's main group.
			$folders = array();
			$loose   = array();
			foreach ( $children[0] ?? array() as $id ) {
				if ( ! empty( $children[ $id ] ) ) {
					$folders[] = $id;
				} else {
					$loose[] = $id;
				}
			}
			$front = (int) get_option( 'page_on_front' );
			usort( $loose, fn( $a, $b ) => ( $b === $front ) <=> ( $a === $front ) ?: strcasecmp( $rows[ $a ]->title, $rows[ $b ]->title ) );
			usort( $folders, fn( $a, $b ) => strcasecmp( $rows[ $a ]->title, $rows[ $b ]->title ) );

			echo '<div class="celos-tree" data-celos-tree>';
			if ( $loose ) {
				echo '<details class="celos-folder celos-folder-top" data-id="0"><summary><div class="celos-row celos-row-pseudo"><span class="celos-row-title"><span class="dashicons dashicons-admin-home" aria-hidden="true"></span><span class="celos-row-name">';
				esc_html_e( 'Main pages (top level, not in a folder)', 'celos-admin' );
				/* translators: %d: number of pages. */
				printf( ' <span class="celos-count">%s</span>', esc_html( sprintf( _n( '%d page', '%d pages', count( $loose ), 'celos-admin' ), count( $loose ) ) ) );
				echo '</span></span></div></summary><div class="celos-folder-body">';
				foreach ( $loose as $id ) {
					page_row_html( $rows[ $id ], '' );
				}
				echo '</div></details>';
			}
			$children[0] = $folders;
			render_branch( 0, $children, $rows, array() );
			echo '</div>';
		}
		?>
		<p class="celos-filter-empty" hidden><?php esc_html_e( 'No page names match. Try fewer letters, or search page text in the plain list.', 'celos-admin' ); ?></p>
		<p class="description celos-tree-help"><?php esc_html_e( 'Folders are pages that have other pages inside them. To move a page to another folder, open it and use "Move to another folder" under its title.', 'celos-admin' ); ?></p>
	</div>
	<?php
}
