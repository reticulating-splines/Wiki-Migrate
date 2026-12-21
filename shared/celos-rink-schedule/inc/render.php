<?php
/**
 * The schedule on the page: one table per week (programs down, days across) for wide
 * screens, and the same week as a list of days for phones. Every week from this one on is
 * in the HTML; a small script shows one at a time and marks today, so a page held in a
 * cache for a day or two still opens on the right week.
 *
 * @package celos-rink-schedule
 */

defined( 'ABSPATH' ) || exit;

/**
 * "9 am", "5:30 pm".
 *
 * @param string $hm "HH:MM".
 */
function celos_rs_time( $hm ) {
	list( $h, $m ) = array_map( 'intval', explode( ':', $hm ) );
	$ampm          = $h >= 12 && $h < 24 ? 'pm' : 'am';
	$h12           = $h % 12 ? $h % 12 : 12;
	if ( 12 === $h && 0 === $m ) {
		return 'noon';
	}
	return $m ? sprintf( '%d:%02d %s', $h12, $m, $ampm ) : sprintf( '%d %s', $h12, $ampm );
}

/**
 * "9 am – 4 pm".
 *
 * @param string $start "HH:MM".
 * @param string $end   "HH:MM".
 */
function celos_rs_range( $start, $end ) {
	return celos_rs_time( $start ) . ' – ' . celos_rs_time( $end );
}

/**
 * "All ages", "19+", "6–12".
 *
 * @param int $min Minimum age.
 * @param int $max Maximum age, 0 for none.
 */
function celos_rs_ages( $min, $max ) {
	if ( ! $max ) {
		return $min ? sprintf( 'Ages %d+', $min ) : 'All ages';
	}
	return sprintf( 'Ages %d–%d', $min, $max );
}

/**
 * The City's page for a location.
 *
 * @param int $location City location ID.
 */
function celos_rs_city_url( $location ) {
	return 'https://www.toronto.ca/explore-enjoy/parks-recreation/places-spaces/parks-and-recreation-facilities/location/?id=' . (int) $location;
}

/**
 * The schedule block for one City location, or '' when there is nothing to show.
 *
 * @param int    $location  City location ID.
 * @param string $heading   Heading text; '' for none.
 * @param int    $max_weeks Show only this many weeks (the editor's preview); 0 for all.
 */
function celos_rs_render( $location, $heading = 'Skating schedule', $max_weeks = 0 ) {
	$location = (int) $location;
	$data     = celos_rs_data();
	$sessions = celos_rs_sessions( $location );

	$tz    = wp_timezone();
	$today = new DateTimeImmutable( 'today', $tz );
	// From the Monday of this week; earlier days are kept so this week's table is whole.
	$from     = $today->modify( 'monday this week' )->format( 'Y-m-d' );
	$sessions = array_values( array_filter( $sessions, fn( $s ) => $s[0] >= $from ) );

	$city = celos_rs_city_url( $location );
	if ( ! $sessions ) {
		if ( ! $data['fetched'] ) {
			return '';
		}
		$notices = celos_rs_render_notices( $location );
		if ( str_contains( $notices, 'celos-rs-notice ' ) ) {
			wp_enqueue_style( 'celos-rink-schedule' );
		}
		return '<div class="celos-rink-schedule is-empty">'
			. ( $heading ? '<h2 class="wp-block-heading">' . esc_html( $heading ) . '</h2>' : '' )
			. $notices
			. '<p>The City has no drop-in skating times listed for this rink right now. '
			. '<a href="' . esc_url( $city ) . '">Check the City’s page for this location</a>.</p></div>';
	}

	// Group by week (Monday), then by program row and day.
	$weeks = array();
	foreach ( $sessions as $s ) {
		list( $date, $start, $end, $title, $min, $max ) = $s;
		$monday = ( new DateTimeImmutable( $date, $tz ) )->modify( 'monday this week' )->format( 'Y-m-d' );
		$row    = $title . "\0" . celos_rs_ages( $min, $max );
		$weeks[ $monday ]['rows'][ $row ][ $date ][] = array( $start, $end );
		$weeks[ $monday ]['days'][ $date ][]         = array( $start, $title, celos_rs_ages( $min, $max ), celos_rs_range( $start, $end ) );
	}
	ksort( $weeks );
	$all_weeks = count( $weeks );
	if ( $max_weeks > 0 ) {
		$weeks = array_slice( $weeks, 0, $max_weeks, true );
	}

	wp_enqueue_style( 'celos-rink-schedule' );
	wp_enqueue_script( 'celos-rink-schedule' );

	$id  = 'celos-rs-' . $location . '-' . wp_unique_id();
	$out = '<section class="celos-rink-schedule" id="' . esc_attr( $id ) . '" aria-label="' . esc_attr( $heading ? $heading : 'Skating schedule' ) . '">';
	if ( $heading ) {
		$out .= '<h2 class="wp-block-heading">' . esc_html( $heading ) . '</h2>';
	}
	$out .= celos_rs_render_notices( $location );

	if ( $max_weeks > 0 && $all_weeks > count( $weeks ) ) {
		$out .= '<p class="celos-rs-editor-note"><em>' . esc_html( sprintf( 'Preview of this week. On the site, visitors can page through all %d weeks. The schedule updates itself from the City’s data every day; it can’t be edited here.', $all_weeks ) ) . '</em></p>';
	}

	foreach ( $weeks as $monday => $week ) {
		$mon   = new DateTimeImmutable( $monday, $tz );
		$days  = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$days[] = $mon->modify( "+$i days" );
		}
		$sunday = end( $days );
		$label  = 'Week of ' . wp_date( 'F j', $mon->getTimestamp(), $tz );

		$out .= '<div class="celos-rs-week" data-start="' . esc_attr( $monday ) . '" data-end="' . esc_attr( $sunday->format( 'Y-m-d' ) ) . '">';
		$out .= '<h3 class="celos-rs-week-title">' . esc_html( $label ) . '</h3>';

		// Wide screens: a grid.
		$out .= '<div class="celos-rs-grid-wrap"><table class="celos-rs-grid"><caption class="screen-reader-text">' . esc_html( $label ) . '</caption><thead><tr><th scope="col">Program</th>';
		foreach ( $days as $d ) {
			$out .= '<th scope="col" data-date="' . esc_attr( $d->format( 'Y-m-d' ) ) . '"><abbr title="' . esc_attr( wp_date( 'l', $d->getTimestamp(), $tz ) ) . '">' . esc_html( wp_date( 'D', $d->getTimestamp(), $tz ) ) . '</abbr><span>' . esc_html( wp_date( 'M j', $d->getTimestamp(), $tz ) ) . '</span></th>';
		}
		$out .= '</tr></thead><tbody>';
		$rows = $week['rows'];
		uksort( $rows, 'strnatcasecmp' );
		foreach ( $rows as $row => $by_date ) {
			list( $title, $ages ) = explode( "\0", $row );
			$out                 .= '<tr><th scope="row">' . esc_html( $title ) . '<small>' . esc_html( $ages ) . '</small></th>';
			foreach ( $days as $d ) {
				$key   = $d->format( 'Y-m-d' );
				$times = $by_date[ $key ] ?? array();
				$out  .= '<td data-date="' . esc_attr( $key ) . '">';
				foreach ( $times as $t ) {
					$out .= '<span class="celos-rs-time"><span>' . esc_html( celos_rs_time( $t[0] ) ) . ' –</span> <span>' . esc_html( celos_rs_time( $t[1] ) ) . '</span></span>';
				}
				$out .= '</td>';
			}
			$out .= '</tr>';
		}
		$out .= '</tbody></table></div>';

		// Phones: a list of days.
		$out .= '<ol class="celos-rs-days">';
		foreach ( $days as $d ) {
			$key   = $d->format( 'Y-m-d' );
			$items = $week['days'][ $key ] ?? array();
			usort( $items, fn( $a, $b ) => $a[0] <=> $b[0] );
			$out .= '<li data-date="' . esc_attr( $key ) . '"><h4>' . esc_html( wp_date( 'l, M j', $d->getTimestamp(), $tz ) ) . '</h4>';
			if ( ! $items ) {
				$out .= '<p class="celos-rs-none">No drop-in skating.</p>';
			} else {
				$out .= '<ul>';
				foreach ( $items as $it ) {
					$out .= '<li><span class="celos-rs-time">' . esc_html( $it[3] ) . '</span> ' . esc_html( $it[1] ) . ' <small>(' . esc_html( $it[2] ) . ')</small></li>';
				}
				$out .= '</ul>';
			}
			$out .= '</li>';
		}
		$out .= '</ol></div>';
	}

	// Week buttons under the schedule: people come for the schedule itself.
	$out .= '<div class="celos-rs-nav" hidden>'
		. '<button type="button" class="celos-rs-prev" aria-controls="' . esc_attr( $id ) . '">‹ Previous week</button>'
		. '<button type="button" class="celos-rs-next" aria-controls="' . esc_attr( $id ) . '">Next week ›</button>'
		. '</div>';

	$out .= '<p class="celos-rs-intro"><em>Drop-in skating times from the City of Toronto. Times change, especially in bad weather: '
		. '<a href="' . esc_url( $city ) . '">check the City’s page</a> before you go.</em></p>';

	$updated = $data['refreshed'] ? wp_date( 'F j, Y', strtotime( $data['refreshed'] . ' 12:00' ), $tz ) : '';
	$out    .= '<p class="celos-rs-credit">Sources: City of Toronto Open Data, '
		. '<a href="https://open.toronto.ca/dataset/registered-programs-and-drop-in-courses-offering/">drop-in programs</a>'
		. ( $updated ? ' (updated ' . esc_html( $updated ) . ')' : '' )
		. ' and <a href="https://open.toronto.ca/dataset/outdoor-artificial-ice-rinks/">rink status</a> (checked every hour). '
		. 'Contains information licensed under the <a href="https://open.toronto.ca/open-data-license/">Open Government Licence – Toronto</a>.</p>';
	$out    .= '</section>';
	return $out;
}

/**
 * The City's current notices for a location, as a box; an empty (hidden) box when there are
 * none, so the page script can fill it in if a notice appears after the page was cached.
 *
 * @param int $location City location ID.
 */
function celos_rs_render_notices( $location ) {
	$location = (int) $location;
	$items    = celos_rs_notices( $location );
	$attrs    = ' data-location="' . esc_attr( $location ) . '" data-endpoint="' . esc_url( rest_url( 'celos-rinks/v1/notices/' . $location ) ) . '"';
	if ( ! $items ) {
		return '<div class="celos-rs-notices"' . $attrs . ' hidden></div>';
	}
	$tz  = wp_timezone();
	$out = '<div class="celos-rs-notices" role="status"' . $attrs . '>';
	foreach ( $items as $n ) {
		$when  = $n['posted'] ? strtotime( $n['posted'] . ' ' . $tz->getName() ) : 0;
		$class = 0 === $n['status'] ? 'is-closed' : 'is-notice';
		$label = $n['reason'] ? $n['reason'] : 'Notice';
		// Skip a comment that only repeats the reason.
		$comment = strcasecmp( trim( $n['comment'], " .\t" ), trim( $label, " .\t" ) ) && strcasecmp( str_replace( ' ', '', $n['comment'] ), str_replace( ' ', '', $label ) ) ? $n['comment'] : '';
		$out    .= '<p class="celos-rs-notice ' . $class . '"><strong>City notice: ' . esc_html( $label ) . '.</strong>';
		if ( $comment ) {
			$out .= ' ' . esc_html( $comment );
		}
		if ( $when ) {
			$out .= ' <span class="celos-rs-posted">(Posted ' . esc_html( wp_date( 'M j, g:i a', $when, $tz ) ) . ')</span>';
		}
		$out .= '</p>';
	}
	return $out . '</div>';
}

/**
 * Structured data (schema.org JSON-LD) for a rink page: the rink as an IceRink with its
 * address, and the next seven days of drop-in sessions as Events. Search engines and AI
 * tools can then answer "when is public skating at Dufferin Rink?" from the page.
 *
 * @param int     $location City location ID.
 * @param WP_Post $post     The rink page.
 * @return array|null The JSON-LD graph, or null when there is nothing to say.
 */
function celos_rs_jsonld( $location, $post ) {
	$tz    = wp_timezone();
	$today = new DateTimeImmutable( 'today', $tz );
	$until = $today->modify( '+7 days' )->format( 'Y-m-d' );
	$from  = $today->format( 'Y-m-d' );
	$place = celos_rs_place( $location );
	$url   = get_permalink( $post );
	$rink  = array(
		'@type'              => 'IceRink',
		'@id'                => $url . '#rink',
		'name'               => get_the_title( $post ),
		'url'                => $url,
		'sameAs'             => celos_rs_city_url( $location ),
		'publicAccess'       => true,
		'isAccessibleForFree' => true,
	);
	$address = array(
		'@type'           => 'PostalAddress',
		'addressLocality' => 'Toronto',
		'addressRegion'   => 'ON',
		'addressCountry'  => 'CA',
	);
	if ( $place ) {
		$address = array( '@type' => 'PostalAddress', 'streetAddress' => $place['address'] ) + $address + ( $place['postal'] ? array( 'postalCode' => $place['postal'] ) : array() );
		if ( null !== $place['lat'] ) {
			$rink['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => round( $place['lat'], 6 ), 'longitude' => round( $place['lon'], 6 ) );
		}
	}
	$rink['address'] = $address;
	// Google's Event check accepts only a plain Place here (not IceRink), and no @id
	// pointing at the rink node, whose other fields it would then check too.
	$where = array( '@type' => 'Place', 'name' => $rink['name'], 'address' => $address );
	if ( isset( $rink['geo'] ) ) {
		$where['geo'] = $rink['geo'];
	}
	$city  = array( '@type' => 'GovernmentOrganization', 'name' => 'City of Toronto Parks and Recreation', 'url' => 'https://www.toronto.ca/explore-enjoy/parks-recreation/' );

	// Recommended by Google for events: a picture (the page's own, else the site logo) and the price.
	$img_id = get_post_thumbnail_id( $post ) ? get_post_thumbnail_id( $post ) : (int) get_theme_mod( 'custom_logo' );
	$image  = $img_id ? wp_get_attachment_image_url( $img_id, 'full' ) : '';
	$offer  = array( '@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'CAD', 'availability' => 'https://schema.org/InStock', 'url' => $url );

	/*
	 * A fresh City closure notice (status 0, posted in the last 7 days) cancels the sessions
	 * from its posting date on. Older ones are often left up after the rink reopens (the City's
	 * own page then lists skating as usual), so they don't. When the City takes a notice
	 * down, the hourly refresh drops it and the sessions are listed as scheduled again.
	 */
	$closed_from = '';
	$closed_why  = '';
	$fresh       = $today->modify( '-7 days' )->format( 'Y-m-d H:i:s' );
	foreach ( celos_rs_notices( $location ) as $n ) {
		if ( 0 === $n['status'] && $n['posted'] >= $fresh ) {
			$closed_from = substr( $n['posted'], 0, 10 );
			$closed_why  = $n['reason'] ? $n['reason'] : 'Closed';
			break; // Newest first.
		}
	}

	$graph = array( $rink );
	foreach ( celos_rs_sessions( $location ) as $s ) {
		list( $date, $start, $end, $title, $min, $max ) = $s;
		if ( $date < $from || $date >= $until ) {
			continue;
		}
		$ages  = $max ? $min . '-' . $max : ( $min ? $min . '-' : '' );
		$event = array(
			'@type'               => 'Event',
			'name'                => $title . ' at ' . $rink['name'],
			'description'         => sprintf( 'Drop-in %s (%s), free. Times can change, especially in bad weather.', $title, celos_rs_ages( $min, $max ) ),
			'startDate'           => ( new DateTimeImmutable( "$date $start", $tz ) )->format( 'c' ),
			'endDate'             => ( new DateTimeImmutable( "$date $end", $tz ) )->format( 'c' ),
			'eventStatus'         => 'https://schema.org/EventScheduled',
			'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
			'isAccessibleForFree' => true,
			'location'            => $where,
			'organizer'           => $city,
			'offers'              => $offer,
			'url'                 => $url,
		);
		if ( $ages ) {
			$event['typicalAgeRange'] = $ages;
		}
		if ( $closed_from && $date >= $closed_from ) {
			$event['eventStatus'] = 'https://schema.org/EventCancelled';
			$event['description'] = sprintf( 'Cancelled: the City has posted a closure notice for this rink (%s). Check the City’s page for when it reopens.', $closed_why );
		}
		if ( $image ) {
			$event['image'] = $image;
		}
		$graph[] = $event;
	}
	return array( '@context' => 'https://schema.org', '@graph' => $graph );
}
