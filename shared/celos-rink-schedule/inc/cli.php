<?php
/**
 * WP-CLI: wp celos-rinks refresh | status | map | import-map
 *
 * @package celos-rink-schedule
 */

defined( 'ABSPATH' ) || exit;

/**
 * The City's drop-in skating schedule on rink pages.
 */
class Celos_Rink_Schedule_CLI {

	/**
	 * Fetch the City's schedule now.
	 *
	 * @subcommand refresh
	 */
	public function refresh() {
		$r = celos_rs_refresh();
		if ( is_wp_error( $r ) ) {
			WP_CLI::error( $r->get_error_message() );
		}
		$this->status();
	}

	/**
	 * Show which pages have a location and how many sessions each has.
	 *
	 * @subcommand status
	 */
	public function status() {
		$data = celos_rs_data();
		WP_CLI::log( sprintf( 'Fetched: %s. City data updated: %s.', $data['fetched'] ? wp_date( 'Y-m-d H:i', $data['fetched'] ) : 'never', $data['refreshed'] ? $data['refreshed'] : '?' ) );
		$pages = get_posts(
			array(
				'post_type'   => 'page',
				'post_status' => array( 'publish', 'private', 'draft' ),
				'numberposts' => -1,
				'meta_key'    => CELOS_RS_META, // phpcs:ignore WordPress.DB.SlowDBQuery
				'orderby'     => 'title',
				'order'       => 'ASC',
			)
		);
		$rows = array();
		foreach ( $pages as $p ) {
			$loc = (int) get_post_meta( $p->ID, CELOS_RS_META, true );
			if ( ! $loc ) {
				continue;
			}
			$s      = celos_rs_sessions( $loc );
			$rows[] = array(
				'page'     => $p->ID,
				'title'    => $p->post_title,
				'location' => $loc,
				'sessions' => count( $s ),
				'until'    => $s ? end( $s )[0] : '',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'page', 'title', 'location', 'sessions', 'until' ) );
	}

	/**
	 * Set (or with 0, remove) a page's City location ID.
	 *
	 * ## OPTIONS
	 *
	 * <page>
	 * : Page ID or slug.
	 *
	 * <location>
	 * : City location ID, or 0 to remove.
	 *
	 * @subcommand map
	 */
	public function map( $args ) {
		$page = $this->page( $args[0] );
		$loc  = (int) $args[1];
		if ( $loc ) {
			update_post_meta( $page->ID, CELOS_RS_META, $loc );
		} else {
			delete_post_meta( $page->ID, CELOS_RS_META );
		}
		WP_CLI::success( sprintf( '%s -> %s', $page->post_title, $loc ? $loc : 'none' ) );
	}

	/**
	 * Set location IDs from a JSON file of { "page-slug": location-id, ... }.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The JSON file.
	 *
	 * @subcommand import-map
	 */
	public function import_map( $args ) {
		$map = json_decode( (string) file_get_contents( $args[0] ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( ! is_array( $map ) ) {
			WP_CLI::error( 'Not a JSON object.' );
		}
		$done = 0;
		foreach ( $map as $slug => $loc ) {
			if ( str_starts_with( (string) $slug, '_' ) ) {
				continue; // Comments.
			}
			$page = get_page_by_path( (string) $slug, OBJECT, 'page' );
			if ( ! $page ) {
				WP_CLI::warning( "No page '$slug'." );
				continue;
			}
			update_post_meta( $page->ID, CELOS_RS_META, (int) $loc );
			++$done;
		}
		WP_CLI::success( "$done pages mapped." );
	}

	/**
	 * A page by ID or slug.
	 *
	 * @param string $ref ID or slug.
	 */
	private function page( $ref ) {
		$page = is_numeric( $ref ) ? get_post( (int) $ref ) : get_page_by_path( $ref, OBJECT, 'page' );
		if ( ! $page || 'page' !== $page->post_type ) {
			WP_CLI::error( "No page '$ref'." );
		}
		return $page;
	}
}
WP_CLI::add_command( 'celos-rinks', 'Celos_Rink_Schedule_CLI' );
