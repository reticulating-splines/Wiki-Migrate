<?php
/**
 * "Folders": the plain-language name for page hierarchy, as PmWiki groups were.
 *
 * A page inside another page is "in the folder" named after that page. Pages
 * with no parent sit at the top level.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Titles of a page's ancestors, outermost first.
 *
 * @param int|\WP_Post $post Page.
 * @return string[]
 */
function folder_trail( $post ) {
	$post = get_post( $post );
	if ( ! $post || ! $post->post_parent ) {
		return array();
	}
	$titles = array();
	foreach ( array_reverse( get_post_ancestors( $post ) ) as $id ) {
		$titles[] = title_of( $id );
	}
	return $titles;
}

/**
 * "Dufferin Grove Park › Oven diary", or '' at the top level.
 *
 * @param int|\WP_Post $post Page.
 * @return string Plain text (escape when printing).
 */
function folder_label( $post ) {
	return implode( ' › ', folder_trail( $post ) );
}

/**
 * A post title as plain text, with a stand-in for empty titles.
 *
 * @param int|\WP_Post $post Post.
 * @return string
 */
function title_of( $post ) {
	$title = html_entity_decode( wp_strip_all_tags( get_the_title( $post ) ), ENT_QUOTES, 'UTF-8' );
	return '' === trim( $title ) ? __( '(no title)', 'celos-admin' ) : $title;
}

/**
 * Plain-language status for anything that isn't simply "on the site".
 *
 * @param string $status Post status.
 * @return string '' for published.
 */
function status_label( $status ) {
	$labels = array(
		'draft'   => __( 'Draft (not on the site yet)', 'celos-admin' ),
		'pending' => __( 'Waiting for review', 'celos-admin' ),
		'private' => __( 'Private (only signed-in editors)', 'celos-admin' ),
		'future'  => __( 'Scheduled', 'celos-admin' ),
	);
	return $labels[ $status ] ?? '';
}

/**
 * Short status badge text.
 *
 * @param string $status Post status.
 * @return string
 */
function status_badge( $status ) {
	$labels = array(
		'draft'   => __( 'Draft', 'celos-admin' ),
		'pending' => __( 'Pending', 'celos-admin' ),
		'private' => __( 'Private', 'celos-admin' ),
		'future'  => __( 'Scheduled', 'celos-admin' ),
	);
	return $labels[ $status ] ?? '';
}

/**
 * "3 hours ago" / "12 March 2024", for a GMT MySQL date.
 *
 * @param string $gmt_mysql Date in GMT (post_modified_gmt).
 * @return string
 */
function when( $gmt_mysql ) {
	$ts = strtotime( $gmt_mysql . ' UTC' );
	if ( ! $ts ) {
		return '';
	}
	$ago = time() - $ts;
	if ( $ago >= 0 && $ago < DAY_IN_SECONDS * 7 ) {
		/* translators: %s: human time difference, e.g. "3 hours". */
		return sprintf( __( '%s ago', 'celos-admin' ), human_time_diff( $ts ) );
	}
	return wp_date( get_option( 'date_format' ) ? get_option( 'date_format' ) : 'j F Y', $ts );
}

/**
 * Link to the page's history (PmWiki's "History").
 *
 * With $undo false it opens on the most recent change, showing what changed.
 * With $undo true it opens on the version from before the last save, whose
 * "Restore This Revision" button undoes that save.
 *
 * @param int  $post_id Post.
 * @param bool $undo    Open on the version to go back to.
 * @return string URL or '' when there is no earlier version.
 */
function history_url( $post_id, $undo = false ) {
	if ( ! wp_revisions_enabled( get_post( $post_id ) ) || ! current_user_can( 'edit_post', $post_id ) ) {
		return '';
	}
	$revs = wp_get_post_revisions(
		$post_id,
		array(
			'posts_per_page' => 2,
			'fields'         => 'ids',
		)
	);
	$revs = array_values( array_map( 'intval', (array) $revs ) );
	if ( count( $revs ) < 2 ) {
		return '';
	}
	return add_query_arg( 'revision', (int) ( $undo ? $revs[1] : $revs[0] ), admin_url( 'revision.php' ) );
}

/**
 * Raw edit link (no capability check; callers check).
 *
 * @param int $post_id Post.
 * @return string
 */
function edit_url( $post_id ) {
	return add_query_arg(
		array(
			'post'   => (int) $post_id,
			'action' => 'edit',
		),
		admin_url( 'post.php' )
	);
}

/**
 * Link to add a new page inside a folder.
 *
 * @param int $parent_id Folder (parent page) ID, 0 for the top level.
 * @return string
 */
function new_page_url( $parent_id = 0 ) {
	$args = array( 'post_type' => 'page' );
	if ( $parent_id ) {
		$args['celos_parent'] = (int) $parent_id;
	}
	return add_query_arg( $args, admin_url( 'post-new.php' ) );
}

/**
 * Put a new page in the folder it was created from ("Add a page here").
 *
 * Only applies while WordPress creates the empty draft for post-new.php.
 *
 * @param array $data    Post data about to be saved.
 * @param array $postarr Raw post array.
 * @return array
 */
function new_page_parent( $data, $postarr ) {
	global $pagenow;
	if ( 'post-new.php' !== $pagenow || 'auto-draft' !== ( $data['post_status'] ?? '' ) || ! empty( $postarr['ID'] ) ) {
		return $data;
	}
	if ( ! isset( $_GET['celos_parent'] ) || ! is_post_type_hierarchical( $data['post_type'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- only pre-fills the user's own new draft.
		return $data;
	}
	$parent = get_post( absint( $_GET['celos_parent'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $parent && $parent->post_type === $data['post_type'] && current_user_can( 'read_post', $parent->ID ) ) {
		$data['post_parent'] = $parent->ID;
	}
	return $data;
}
add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\new_page_parent', 10, 2 );
