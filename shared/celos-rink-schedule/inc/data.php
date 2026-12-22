<?php
/**
 * Fetching and storing the City's drop-in schedule.
 *
 * @package celos-rink-schedule
 */

defined( 'ABSPATH' ) || exit;

/** CKAN API of Toronto Open Data, and the dataset with the drop-in schedule. */
const CELOS_RS_CKAN    = 'https://ckan0.cf.opendata.inter.prod-toronto.ca/api/3/action/package_show?id=registered-programs-and-drop-in-courses-offering';
const CELOS_RS_CSV     = 'https://ckan0.cf.opendata.inter.prod-toronto.ca/dataset/1a5be46a-4039-48cd-a2d2-8e702abf9516/resource/90f7fffe-658b-4a79-bce3-a91c1b5886de/download/drop-in.csv';
const CELOS_RS_SECTION = 'Skate - Drop-In';

/**
 * The location IDs that pages ask for.
 *
 * @return int[]
 */
function celos_rs_mapped_locations() {
	global $wpdb;
	$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", CELOS_RS_META ) );
	$ids = array_filter( array_map( 'intval', $ids ) );
	/**
	 * Location IDs to keep besides those set on pages (for blocks that name a location themselves).
	 *
	 * @param int[] $ids Location IDs.
	 */
	$ids = (array) apply_filters( 'celos_rink_schedule_locations', $ids );
	return array_values( array_unique( array_map( 'intval', $ids ) ) );
}

/**
 * About the stored data: fetched (unix time), refreshed (the City's date), asked (location IDs).
 *
 * @return array{fetched:int,refreshed:string,asked:int[]}
 */
function celos_rs_data() {
	$data = get_option( CELOS_RS_OPTION );
	return is_array( $data ) ? $data + array( 'asked' => array() ) : array( 'fetched' => 0, 'refreshed' => '', 'asked' => array() );
}

/**
 * One location's sessions, each [date, start, end, title, age min, age max (0 = none)]. One option per location, so a page loads only its own.
 *
 * @param int $location City location ID.
 * @return array<int,array>
 */
function celos_rs_sessions( $location ) {
	$s = get_option( CELOS_RS_OPTION . '_' . (int) $location );
	return is_array( $s ) ? $s : array();
}

/**
 * Whether the stored data was fetched with this location in it.
 *
 * @param int $location City location ID.
 */
function celos_rs_has_location( $location ) {
	$data = celos_rs_data();
	return in_array( (int) $location, $data['asked'] ?? array(), true );
}

/**
 * Where the CSV is today, and the City's refresh date. Falls back to the known address.
 *
 * @return array{0:string,1:string}
 */
function celos_rs_source() {
	$res = wp_remote_get( CELOS_RS_CKAN, array( 'timeout' => 20 ) );
	if ( ! is_wp_error( $res ) && 200 === wp_remote_retrieve_response_code( $res ) ) {
		$pkg = json_decode( wp_remote_retrieve_body( $res ), true );
		foreach ( $pkg['result']['resources'] ?? array() as $r ) {
			if ( 'drop-in.csv' === strtolower( $r['name'] ?? '' ) && ! empty( $r['url'] ) ) {
				return array( $r['url'], substr( (string) ( $pkg['result']['last_refreshed'] ?? '' ), 0, 10 ) );
			}
		}
	}
	return array( CELOS_RS_CSV, '' );
}

/**
 * Fetch the City's CSV and keep the skating drop-ins of the mapped locations.
 *
 * @return true|WP_Error
 */
function celos_rs_refresh() {
	$wanted = array_flip( celos_rs_mapped_locations() );
	if ( ! $wanted ) {
		return new WP_Error( 'celos_rs_none', 'No page has a City location ID yet.' );
	}

	list( $url, $refreshed ) = celos_rs_source();
	require_once ABSPATH . 'wp-admin/includes/file.php';
	$file = download_url( $url, 120 );
	if ( is_wp_error( $file ) ) {
		return $file;
	}

	$fh = fopen( $file, 'r' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( ! $fh ) {
		wp_delete_file( $file );
		return new WP_Error( 'celos_rs_read', 'Could not read the downloaded file.' );
	}
	$head = fgetcsv( $fh, 0, ',', '"', '' );
	$head = array_map( fn( $h ) => trim( preg_replace( '/^\xEF\xBB\xBF/', '', (string) $h ) ), (array) $head );
	$col  = array_flip( $head );
	foreach ( array( 'Location ID', 'Course Title', 'Section', 'Age Min', 'Age Max', 'Start Hour', 'Start Minute', 'End Hour', 'End Min', 'First Date', 'Last Date' ) as $need ) {
		if ( ! isset( $col[ $need ] ) ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_delete_file( $file );
			return new WP_Error( 'celos_rs_format', "The City's file has no '$need' column; its format may have changed." );
		}
	}

	$locations = array();
	$rows      = 0;
	while ( ( $r = fgetcsv( $fh, 0, ',', '"', '' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition
		if ( count( $r ) < count( $head ) || CELOS_RS_SECTION !== $r[ $col['Section'] ] ) {
			continue;
		}
		$loc = (int) $r[ $col['Location ID'] ];
		if ( ! isset( $wanted[ $loc ] ) ) {
			continue;
		}
		$start = sprintf( '%02d:%02d', (int) $r[ $col['Start Hour'] ], (int) $r[ $col['Start Minute'] ] );
		$end   = sprintf( '%02d:%02d', (int) $r[ $col['End Hour'] ], (int) $r[ $col['End Min'] ] );
		$min   = is_numeric( $r[ $col['Age Min'] ] ) ? (int) $r[ $col['Age Min'] ] : 0;
		$max   = is_numeric( $r[ $col['Age Max'] ] ) ? (int) $r[ $col['Age Max'] ] : 0;
		// Every row is one day so far; expand a range just in case, one session per day.
		$day  = strtotime( $r[ $col['First Date'] ] . ' 12:00 UTC' );
		$last = strtotime( $r[ $col['Last Date'] ] . ' 12:00 UTC' );
		if ( ! $day || ! $last || $last < $day || $last - $day > 400 * DAY_IN_SECONDS ) {
			continue;
		}
		$dow = isset( $col['DayOftheWeek'] ) ? strtolower( trim( $r[ $col['DayOftheWeek'] ] ) ) : '';
		for ( ; $day <= $last; $day += DAY_IN_SECONDS ) {
			if ( $dow && $day !== $last && strtolower( gmdate( 'l', $day ) ) !== $dow ) {
				continue;
			}
			$locations[ $loc ][] = array( gmdate( 'Y-m-d', $day ), $start, $end, trim( $r[ $col['Course Title'] ] ), $min, $max >= 90 ? 0 : $max );
			++$rows;
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	wp_delete_file( $file );

	if ( ! $rows ) {
		// Keep the old data rather than show nothing because of a bad download.
		return new WP_Error( 'celos_rs_empty', 'The City file had no skating sessions for the mapped locations; kept the previous data.' );
	}
	foreach ( $locations as &$sessions ) {
		usort( $sessions, fn( $a, $b ) => array( $a[0], $a[1] ) <=> array( $b[0], $b[1] ) );
	}
	unset( $sessions );

	$old = celos_rs_data()['asked'];
	foreach ( array_keys( $wanted ) as $loc ) {
		update_option( CELOS_RS_OPTION . '_' . $loc, $locations[ $loc ] ?? array(), false );
	}
	foreach ( array_diff( $old, array_keys( $wanted ) ) as $loc ) {
		delete_option( CELOS_RS_OPTION . '_' . (int) $loc );
	}
	update_option(
		CELOS_RS_OPTION,
		array(
			'fetched'   => time(),
			'refreshed' => $refreshed,
			'asked'     => array_keys( $wanted ),
		),
		false
	);
	/** Fires after the schedule data changes (e.g. to purge page caches). */
	do_action( 'celos_rink_schedule_updated', array_keys( $wanted ) );
	return true;
}

/**
 * Clear the cached copies of the pages that show these locations (xSpeed page cache).
 * Does nothing on a site without xSpeed.
 *
 * @param int[] $locations City location IDs.
 * @return int Pages asked for.
 */
function celos_rs_purge_pages( $locations ) {
	$locations = array_filter( array_map( 'intval', (array) $locations ) );
	if ( ! $locations || ! is_callable( array( 'XSpeed\\Cache', 'purge_urls' ) ) ) {
		return 0;
	}
	$ids  = get_posts(
		array(
			'post_type'      => 'any',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery -- cron only, about 50 pages.
				array(
					'key'     => CELOS_RS_META,
					'value'   => $locations,
					'compare' => 'IN',
				),
			),
		)
	);
	$urls = array_filter( array_map( 'get_permalink', $ids ) );
	if ( $urls ) {
		XSpeed\Cache::purge_urls( array_values( $urls ), 'rink schedule' );
	}
	return count( $urls );
}
add_action( 'celos_rink_schedule_updated', 'celos_rs_purge_pages' );
add_action( 'celos_rink_notices_updated', 'celos_rs_purge_pages' );

/* ---------------------------------------------------------------------------
 * Live notices: closures and problems the City posts per rink
 * ("Live Rink Statuses" in the Outdoor Artificial Ice Rinks dataset).
 * ------------------------------------------------------------------------- */

const CELOS_RS_LIVE           = 'https://www.toronto.ca/data/parks/live/skate_allupdates.json';
const CELOS_RS_NOTICES_OPTION = 'celos_rink_notices';
const CELOS_RS_NOTICES_CRON   = 'celos_rink_notices_refresh';

/**
 * Fetch the City's live notices (a few KB) and keep them all.
 *
 * @return true|WP_Error
 */
function celos_rs_refresh_notices() {
	$res = wp_remote_get( CELOS_RS_LIVE, array( 'timeout' => 20 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'celos_rs_live', 'The City notice feed answered ' . wp_remote_retrieve_response_code( $res ) . '.' );
	}
	$feed = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $feed['locations'] ?? null ) ) {
		return new WP_Error( 'celos_rs_live', 'The City notice feed has changed format.' );
	}
	$notices = array();
	foreach ( $feed['locations'] as $key => $items ) {
		$loc = (int) preg_replace( '/\D/', '', (string) $key );
		foreach ( (array) $items as $n ) {
			if ( ! is_array( $n ) || ! $loc ) {
				continue;
			}
			$reason  = trim( (string) ( $n['Reason'] ?? '' ) );
			$comment = trim( (string) ( $n['Comments'] ?? '' ) );
			if ( 'None' === $reason ) {
				$reason = '';
			}
			if ( '' === $reason && '' === $comment ) {
				continue;
			}
			$notices[ $loc ][] = array(
				'posted'  => (string) ( $n['PostedDate'] ?? '' ),
				'status'  => isset( $n['Status'] ) ? (int) $n['Status'] : -1,
				'reason'  => $reason,
				'comment' => $comment,
				'asset'   => trim( (string) ( $n['AssetName'] ?? '' ) ),
			);
		}
	}
	$old = get_option( CELOS_RS_NOTICES_OPTION );
	$old = is_array( $old['notices'] ?? null ) ? $old['notices'] : array();
	update_option(
		CELOS_RS_NOTICES_OPTION,
		array(
			'fetched' => time(),
			'notices' => $notices,
		),
		false
	);
	$changed = array();
	foreach ( array_unique( array_merge( array_keys( $old ), array_keys( $notices ) ) ) as $loc ) {
		if ( ( $old[ $loc ] ?? array() ) !== ( $notices[ $loc ] ?? array() ) ) {
			$changed[] = (int) $loc;
		}
	}
	if ( $changed ) {
		/** Fires after the City's notices change, with the locations they changed for. */
		do_action( 'celos_rink_notices_updated', $changed );
	}
	return true;
}

/**
 * The notices to show for a location, newest first.
 *
 * A "Closed for the Season" notice is dropped when the City also lists skating there from
 * today on and the notice is over two weeks old: the City sometimes leaves last season's
 * closing notice up after the rink has opened.
 *
 * @param int $location City location ID.
 * @return array<int,array>
 */
function celos_rs_notices( $location ) {
	$data  = get_option( CELOS_RS_NOTICES_OPTION );
	$items = is_array( $data ) ? ( $data['notices'][ (int) $location ] ?? array() ) : array();
	if ( ! $items ) {
		return array();
	}
	$tz    = wp_timezone();
	$today = ( new DateTimeImmutable( 'today', $tz ) )->format( 'Y-m-d' );
	$open  = (bool) array_filter( celos_rs_sessions( $location ), fn( $s ) => $s[0] >= $today );
	$old   = ( new DateTimeImmutable( '-14 days', $tz ) )->format( 'Y-m-d H:i:s' );
	$items = array_values(
		array_filter(
			$items,
			fn( $n ) => ! ( $open && stripos( $n['reason'], 'closed for the season' ) !== false && $n['posted'] < $old )
		)
	);
	usort( $items, fn( $a, $b ) => strcmp( $b['posted'], $a['posted'] ) );
	return $items;
}

/*
 * Where each rink is: address, postal code and map point, from the City's "Outdoor
 * Artificial Ice Rinks" list. Used for the structured data (schema.org) on rink pages.
 * Fetched with the schedule, once a day; the list barely changes.
 */
const CELOS_RS_PLACES_OPTION = 'celos_rink_places';
const CELOS_RS_PLACES_CSV    = 'https://ckan0.cf.opendata.inter.prod-toronto.ca/dataset/e51b5d31-a53c-4fc5-a204-36c43243dd3b/resource/2eb364c8-3a89-41df-a17b-67b3e8862ea6/download/outdoor-artificial-ice-rinks-4326.csv';

/**
 * Fetch the rink list into the celos_rink_places option.
 *
 * @return true|WP_Error
 */
function celos_rs_refresh_places() {
	$res = wp_remote_get( CELOS_RS_PLACES_CSV, array( 'timeout' => 30 ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( 200 !== wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'celos_rs_places', 'Rink list: HTTP ' . wp_remote_retrieve_response_code( $res ) );
	}
	$fh = fopen( 'php://temp', 'r+' );
	fwrite( $fh, wp_remote_retrieve_body( $res ) );
	rewind( $fh );
	$head   = fgetcsv( $fh, 0, ',', '"', '' );
	$col    = is_array( $head ) ? array_flip( array_map( fn( $h ) => trim( (string) $h, "\xEF\xBB\xBF \t" ), $head ) ) : array();
	$places = array();
	if ( isset( $col['locationid'], $col['Address'] ) ) {
		while ( ( $row = fgetcsv( $fh, 0, ',', '"', '' ) ) !== false ) {
			$loc = (int) ( $row[ $col['locationid'] ] ?? 0 );
			if ( ! $loc || isset( $places[ $loc ] ) ) {
				continue; // A park with two pads is listed twice.
			}
			$geo = json_decode( (string) ( $row[ $col['geometry'] ?? -1 ] ?? '' ), true );
			$pt  = $geo['coordinates'][0] ?? null;
			$places[ $loc ] = array(
				'name'    => (string) ( $row[ $col['Public Name'] ?? -1 ] ?? '' ),
				'address' => (string) $row[ $col['Address'] ],
				'postal'  => (string) ( $row[ $col['Postal Code'] ?? -1 ] ?? '' ),
				'lat'     => is_array( $pt ) ? (float) $pt[1] : null,
				'lon'     => is_array( $pt ) ? (float) $pt[0] : null,
			);
		}
	}
	fclose( $fh );
	if ( ! $places ) {
		return new WP_Error( 'celos_rs_places', 'Rink list: no rows read.' );
	}
	update_option( CELOS_RS_PLACES_OPTION, $places, false );
	return true;
}
add_action( 'celos_rink_schedule_updated', 'celos_rs_refresh_places' );

/**
 * Where a rink is, or null when the City's list does not have it.
 *
 * @param int $location City location ID.
 * @return array{name:string,address:string,postal:string,lat:?float,lon:?float}|null
 */
function celos_rs_place( $location ) {
	$places = get_option( CELOS_RS_PLACES_OPTION );
	return is_array( $places ) && isset( $places[ (int) $location ] ) ? $places[ (int) $location ] : null;
}
