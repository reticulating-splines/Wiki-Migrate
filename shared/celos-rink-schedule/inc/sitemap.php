<?php
/**
 * A sitemap of the rink pages only, at /rinks-sitemap.xml, for submitting to search engines
 * on its own. The rinks are the pages with a City location plus every page the rink list
 * (/list-of-rinks/) links to, so a rink added to that list is in the sitemap too.
 * On a site without that list (dufferinpark.ca, a single rink) they are the pages with a
 * City location and the pages below them: its whole Skating section.
 *
 * @package celos-rink-schedule
 */

defined( 'ABSPATH' ) || exit;

const CELOS_RS_SITEMAP_PATH = 'rinks-sitemap.xml';
const CELOS_RS_SITEMAP_KEY  = 'celos_rs_sitemap';

/**
 * The published page listing every rink, or null.
 *
 * @return WP_Post|null
 */
function celos_rs_sitemap_list() {
	/**
	 * The page listing every rink; the pages it links to are in the sitemap.
	 *
	 * @param string $path Page path.
	 */
	$list = get_page_by_path( (string) apply_filters( 'celos_rink_schedule_sitemap_list', 'list-of-rinks' ) );
	return $list && 'publish' === $list->post_status ? $list : null;
}

/**
 * The rink pages: [post ID => last modified, unix time].
 *
 * @return array<int,int>
 */
function celos_rs_sitemap_pages() {
	$cached = get_transient( CELOS_RS_SITEMAP_KEY );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$ids = get_posts(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
				array(
					'key'     => CELOS_RS_META,
					'value'   => 0,
					'compare' => '>',
					'type'    => 'NUMERIC',
				),
			),
		)
	);
	$scheduled = array_flip( $ids );

	$list = celos_rs_sitemap_list();
	if ( $list ) {
		$ids[] = $list->ID;
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		preg_match_all( '#href="([^"\#?]+)#', $list->post_content, $m );
		foreach ( array_unique( $m[1] ) as $href ) {
			$host = wp_parse_url( $href, PHP_URL_HOST );
			if ( ( $host && $host !== $home ) || ! preg_match( '#^(https?://[^/]+)?/[^.]*$#', $href ) ) {
				continue; // Other sites, mail links and files.
			}
			$id = url_to_postid( $host ? $href : home_url( $href ) );
			if ( $id && (int) get_option( 'page_on_front' ) !== $id && 'page' === get_post_type( $id ) && 'publish' === get_post_status( $id ) && ! post_password_required( $id ) ) {
				$ids[] = $id;
			}
		}
	} else {
		foreach ( array_keys( $scheduled ) as $id ) {
			foreach ( get_pages( array( 'child_of' => $id ) ) as $page ) {
				// Not the sidebar pages (kept out of search) or empty ones.
				if ( '' !== trim( $page->post_content ) && ! $page->post_password && ! get_post_meta( $page->ID, '_celos_is_sidebar', true ) ) {
					$ids[] = $page->ID;
				}
			}
		}
	}

	// A page whose schedule was refreshed has changed since it was last edited.
	$fetched = (int) celos_rs_data()['fetched'];
	$pages   = array();
	foreach ( array_unique( $ids ) as $id ) {
		$t            = (int) get_post_modified_time( 'U', true, $id );
		$pages[ $id ] = isset( $scheduled[ $id ] ) ? max( $t, $fetched ) : $t;
	}
	arsort( $pages );
	set_transient( CELOS_RS_SITEMAP_KEY, $pages, 6 * HOUR_IN_SECONDS );
	return $pages;
}

/** Forget the list when a page changes or the schedule is refreshed. */
function celos_rs_sitemap_forget() {
	delete_transient( CELOS_RS_SITEMAP_KEY );
}
add_action( 'save_post_page', 'celos_rs_sitemap_forget' );
add_action( 'deleted_post', 'celos_rs_sitemap_forget' );
add_action( 'celos_rink_schedule_updated', 'celos_rs_sitemap_forget' );

// Served before WordPress looks the address up, so no rewrite rules need flushing.
add_action(
	'parse_request',
	function () {
		$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( ltrim( $base . '/' . CELOS_RS_SITEMAP_PATH, '/' ) !== $path || ! celos_rs_sitemap_pages() ) {
			return;
		}
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'X-Robots-Tag: noindex, follow' );
		echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( celos_rs_sitemap_pages() as $id => $t ) {
			printf(
				"\t<url><loc>%s</loc><lastmod>%s</lastmod></url>\n",
				esc_xml( get_permalink( $id ) ),
				esc_xml( gmdate( 'c', $t ) )
			);
		}
		echo "</urlset>\n";
		exit;
	},
	0
);

// Named in robots.txt beside WordPress's own sitemap.
add_filter(
	'robots_txt',
	function ( $out, $is_public ) {
		return $is_public && celos_rs_sitemap_pages() ? rtrim( $out ) . "\nSitemap: " . home_url( '/' . CELOS_RS_SITEMAP_PATH ) . "\n" : $out;
	},
	20,
	2
);
