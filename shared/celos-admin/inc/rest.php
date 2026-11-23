<?php
/**
 * REST: find pages by title as you type (home screen search, folder picker).
 *
 * GET /wp-json/celos-admin/v1/find?search=oven[&exclude=12]
 *
 * Title matches come first (exact, then starts-with, then word-start, then
 * anywhere); if there are few, pages that merely mention the words follow.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Post types the finder searches.
 *
 * @return string[]
 */
function find_post_types() {
	/**
	 * Filters the post types searched by "Find a page" (default: pages only).
	 *
	 * @param string[] $types Post type names.
	 */
	$types = (array) apply_filters( 'celos_admin_find_post_types', array( 'page' ) );
	return array_values( array_filter( $types, 'post_type_exists' ) );
}

add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'celos-admin/v1',
			'/find',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => function () {
					return current_user_can( 'edit_posts' );
				},
				'args'                => array(
					'search'  => array(
						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'exclude' => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'limit'   => array(
						'type'    => 'integer',
						'default' => 12,
						'minimum' => 1,
						'maximum' => 50,
					),
				),
				'callback'            => __NAMESPACE__ . '\rest_find',
			)
		);
		register_rest_route(
			'celos-admin/v1',
			'/folders',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => function () {
					return current_user_can( 'edit_pages' );
				},
				'args'                => array(
					'exclude' => array(
						'type'    => 'integer',
						'default' => 0,
					),
				),
				'callback'            => __NAMESPACE__ . '\rest_folders',
			)
		);
	}
);

/**
 * IDs of a page and everything inside it (it can't move into any of these).
 *
 * @param int $id Page ID.
 * @return int[]
 */
function self_and_descendants( $id ) {
	if ( ! $id ) {
		return array();
	}
	$post = get_post( $id );
	if ( ! $post ) {
		return array( (int) $id );
	}
	$kids = get_pages(
		array(
			'child_of'    => (int) $id,
			'post_type'   => $post->post_type,
			'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
		)
	);
	return array_merge( array( (int) $id ), array_map( 'intval', wp_list_pluck( $kids, 'ID' ) ) );
}

/**
 * Every folder (a page with pages inside it), for the folder picker.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response
 */
function rest_folders( $request ) {
	global $wpdb;
	$skip = self_and_descendants( (int) $request['exclude'] );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$ids = $wpdb->get_col(
		"SELECT DISTINCT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->posts} c ON c.post_parent = p.ID AND c.post_type = 'page' AND c.post_status IN ('publish','draft','pending','private','future')
		 WHERE p.post_type = 'page' AND p.post_status IN ('publish','draft','pending','private','future')"
	);
	$out = array();
	foreach ( $ids as $id ) {
		$id = (int) $id;
		if ( in_array( $id, $skip, true ) || ! current_user_can( 'read_post', $id ) ) {
			continue;
		}
		$trail = folder_trail( $id );
		$trail[] = title_of( $id );
		$out[]   = array(
			'id'    => $id,
			'title' => title_of( $id ),
			'path'  => implode( ' › ', $trail ),
		);
	}
	usort( $out, fn( $a, $b ) => strcasecmp( $a['path'], $b['path'] ) );
	return rest_ensure_response( $out );
}

/**
 * Find pages for the current user.
 *
 * @param \WP_REST_Request $request Request.
 * @return \WP_REST_Response
 */
function rest_find( $request ) {
	global $wpdb;
	$q       = trim( (string) $request['search'] );
	$limit   = (int) $request['limit'];
	$exclude = (int) $request['exclude'];
	$types   = find_post_types();
	if ( '' === $q || ! $types ) {
		return rest_ensure_response( array() );
	}

	$statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );
	$in_types = implode( ',', array_fill( 0, count( $types ), '%s' ) );
	$in_stat  = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	$like     = '%' . $wpdb->esc_like( $q ) . '%';
	$start    = $wpdb->esc_like( $q ) . '%';
	$word     = '% ' . $wpdb->esc_like( $q ) . '%';

	// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders built above.
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts}
			 WHERE post_type IN ($in_types) AND post_status IN ($in_stat) AND post_title LIKE %s AND ID <> %d
			 ORDER BY (post_title = %s) DESC, (post_title LIKE %s) DESC, (post_title LIKE %s) DESC, post_modified_gmt DESC
			 LIMIT %d",
			array_merge( $types, $statuses, array( $like, $exclude, $q, $start, $word, $limit * 2 ) )
		)
	);
	// phpcs:enable

	$skip = self_and_descendants( $exclude );
	$ids  = array_values( array_diff( array_map( 'intval', $ids ), $skip ) );
	$out  = array();
	foreach ( $ids as $id ) {
		$item = find_item( (int) $id, 'title' );
		if ( $item ) {
			$out[] = $item;
		}
		if ( count( $out ) >= $limit ) {
			break;
		}
	}

	// A few pages that mention the words, if titles alone found little.
	if ( count( $out ) < 5 && mb_strlen( $q ) >= 3 ) {
		$more = get_posts(
			array(
				'post_type'        => $types,
				'post_status'      => $statuses,
				's'                => $q,
				'posts_per_page'   => 5,
				'fields'           => 'ids',
				'post__not_in'     => array_merge( $ids, $skip, array( 0 ) ),
				'suppress_filters' => false,
			)
		);
		foreach ( $more as $id ) {
			$item = find_item( (int) $id, 'text' );
			if ( $item ) {
				$out[] = $item;
			}
		}
	}
	return rest_ensure_response( $out );
}

/**
 * One search result, or null if the user can't edit it.
 *
 * @param int    $id    Post ID.
 * @param string $match 'title' or 'text'.
 * @return array|null
 */
function find_item( $id, $match ) {
	$post = get_post( $id );
	if ( ! $post || ! current_user_can( 'edit_post', $id ) ) {
		return null;
	}
	return array(
		'id'       => $id,
		'title'    => title_of( $post ),
		'folder'   => folder_label( $post ),
		'status'   => status_badge( $post->post_status ),
		'modified' => when( $post->post_modified_gmt ),
		'edit'     => edit_url( $id ),
		'view'     => 'publish' === $post->post_status || 'private' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ),
		'match'    => $match,
	);
}
