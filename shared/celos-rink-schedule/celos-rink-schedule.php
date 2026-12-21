<?php
/**
 * Plugin Name: CELOS Rink Schedule
 * Description: Shows the City of Toronto's drop-in skating schedule (from Toronto Open Data) on rink pages.
 * Version: 0.1.0
 * Requires at least: 6.5
 * Requires PHP: 8.0
 * Author: CELOS
 * License: GPL-2.0-or-later
 * Text Domain: celos-rink-schedule
 *
 * Data: "Registered Programs and Drop-in Courses Offering", City of Toronto Open Data,
 * Open Government Licence – Toronto. The City refreshes it weekly; this plugin fetches it daily.
 *
 * How a page gets a schedule: give it the City location ID (the `id=` in the City's
 * facility page URL) in the editor's "Rink schedule" panel, or with
 * `wp celos-rinks map <page> <location-id>`. The schedule then shows wherever the
 * "Rink schedule" block is placed, or, without the block, above the page's tabs.
 *
 * @package celos-rink-schedule
 */

defined( 'ABSPATH' ) || exit;

define( 'CELOS_RS_DIR', __DIR__ );
define( 'CELOS_RS_URL', plugin_dir_url( __FILE__ ) );
define( 'CELOS_RS_VERSION', '0.1.0' );

/** Post meta holding the City location ID of a page. */
const CELOS_RS_META = 'celos_city_location_id';
/** Option holding the fetched schedule. */
const CELOS_RS_OPTION = 'celos_rink_schedule_data';
/** The daily refresh event. */
const CELOS_RS_CRON = 'celos_rink_schedule_refresh';

require_once __DIR__ . '/inc/data.php';
require_once __DIR__ . '/inc/render.php';
require_once __DIR__ . '/inc/sitemap.php';
if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once __DIR__ . '/inc/cli.php';
}

add_action(
	'init',
	function () {
		register_post_meta(
			'page',
			CELOS_RS_META,
			array(
				'type'          => 'integer',
				'single'        => true,
				'default'       => 0,
				'show_in_rest'  => true,
				'auth_callback' => function ( $allowed, $meta_key, $post_id ) {
					return current_user_can( 'edit_post', $post_id );
				},
			)
		);
		// Registered here (not only on the front end) so the block editor shows it styled too.
		wp_register_style( 'celos-rink-schedule', CELOS_RS_URL . 'assets/schedule.css', array(), CELOS_RS_VERSION . '.' . filemtime( __DIR__ . '/assets/schedule.css' ) );
		register_block_type( __DIR__ . '/block' );
	}
);

/** The editor's "Rink schedule" panel for the page's City location ID. */
add_action(
	'enqueue_block_editor_assets',
	function () {
		if ( 'page' !== get_current_screen()?->post_type ) {
			return;
		}
		wp_enqueue_script(
			'celos-rink-schedule-panel',
			CELOS_RS_URL . 'assets/panel.js',
			array( 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data' ),
			CELOS_RS_VERSION,
			true
		);
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		wp_register_script( 'celos-rink-schedule', CELOS_RS_URL . 'assets/schedule.js', array(), CELOS_RS_VERSION . '.' . filemtime( __DIR__ . '/assets/schedule.js' ), array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
);

/**
 * At the end of a page with a location ID, unless the page places the block itself.
 */
add_filter(
	'the_content',
	function ( $content ) {
		if ( ! is_singular( 'page' ) || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		$post = get_post();
		if ( ! $post || has_block( 'celos/rink-schedule', $post ) ) {
			return $content;
		}
		$location = (int) get_post_meta( $post->ID, CELOS_RS_META, true );
		if ( ! $location ) {
			return $content;
		}
		$schedule = celos_rs_render( $location );
		/*
		 * People come for the schedule, so put it above the page's tabs
		 * (and above the separator line just before them, if there is one).
		 * Pages without tabs get it at the end.
		 */
		if ( preg_match( '/(?:<hr\b[^>]*>\s*)?<div\b[^>]*\bclass="wp-block-tabs\b/', $content, $m, PREG_OFFSET_CAPTURE ) ) {
			return substr_replace( $content, $schedule . "\n", $m[0][1], 0 );
		}
		return $content . $schedule;
	},
	20
);

/* Structured data for search engines and AI tools: the rink and its next week of sessions. */
add_action(
	'wp_head',
	function () {
		if ( ! is_singular( 'page' ) ) {
			return;
		}
		$post     = get_queried_object();
		$location = (int) get_post_meta( $post->ID, CELOS_RS_META, true );
		if ( ! $location || ! celos_rs_sessions( $location ) ) {
			return;
		}
		$graph = celos_rs_jsonld( $location, $post );
		if ( $graph ) {
			printf( "<script type=\"application/ld+json\">%s</script>\n", wp_json_encode( $graph, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) );
		}
	},
	20
);

/* Schedule daily, notices hourly. */
add_action( CELOS_RS_CRON, 'celos_rs_refresh' );
add_action( CELOS_RS_NOTICES_CRON, 'celos_rs_refresh_notices' );
add_action(
	'init',
	function () {
		if ( ! wp_next_scheduled( CELOS_RS_CRON ) ) {
			wp_schedule_event( time() + 60, 'daily', CELOS_RS_CRON );
		}
		if ( ! wp_next_scheduled( CELOS_RS_NOTICES_CRON ) ) {
			wp_schedule_event( time() + 30, 'hourly', CELOS_RS_NOTICES_CRON );
		}
	}
);
register_deactivation_hook(
	__FILE__,
	function () {
		wp_clear_scheduled_hook( CELOS_RS_CRON );
		wp_clear_scheduled_hook( CELOS_RS_NOTICES_CRON );
	}
);

/*
 * Notices change within the hour but pages can sit in a cache: the page script asks this
 * (uncached) endpoint for the current notices and replaces the ones in the HTML.
 */
add_action(
	'rest_api_init',
	function () {
		register_rest_route(
			'celos-rinks/v1',
			'/notices/(?P<location>\\d+)',
			array(
				'methods'             => 'GET',
				'permission_callback' => '__return_true',
				'args'                => array( 'location' => array( 'sanitize_callback' => 'absint' ) ),
				'callback'            => function ( WP_REST_Request $req ) {
					$res = new WP_REST_Response( array( 'html' => celos_rs_render_notices( (int) $req['location'] ) ) );
					$res->header( 'Cache-Control', 'public, max-age=300' );
					return $res;
				},
			)
		);
	}
);

/** A page whose location ID changes needs that location's sessions, which the stored data may not have yet. */
add_action(
	'updated_post_meta',
	function ( $meta_id, $post_id, $key, $value ) {
		if ( CELOS_RS_META === $key && (int) $value && ! celos_rs_has_location( (int) $value ) ) {
			wp_schedule_single_event( time(), CELOS_RS_CRON );
		}
	},
	10,
	4
);
add_action(
	'added_post_meta',
	function ( $meta_id, $post_id, $key, $value ) {
		if ( CELOS_RS_META === $key && (int) $value && ! celos_rs_has_location( (int) $value ) ) {
			wp_schedule_single_event( time(), CELOS_RS_CRON );
		}
	},
	10,
	4
);
