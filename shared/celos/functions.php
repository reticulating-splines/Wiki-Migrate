<?php
/**
 * CELOS block theme.
 *
 * @package celos
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/discovery.php';
require_once __DIR__ . '/inc/stats.php';
require_once __DIR__ . '/inc/hardening.php';

add_action(
	'after_setup_theme',
	function () {
		add_theme_support( 'editor-styles' );
		add_editor_style( 'assets/celos.css' );
		add_theme_support( 'custom-logo' );
	}
);

add_action(
	'wp_enqueue_scripts',
	function () {
		$ver = wp_get_theme()->get( 'Version' );
		wp_enqueue_style( 'celos', get_theme_file_uri( 'assets/celos.css' ), array(), $ver . '.' . filemtime( get_theme_file_path( 'assets/celos.css' ) ) );
		$art = (int) get_option( 'celos_header_art' );
		if ( $art && wp_get_attachment_url( $art ) ) {
			wp_add_inline_style( 'celos', sprintf( ':root{--celos-header-art:url(%s);}', esc_url( wp_get_attachment_url( $art ) ) ) );
		}
	}
);

/**
 * Per-site look: the `celos_style` option adds a body class (e.g. "celos-style-chalkboard").
 */
add_filter(
	'body_class',
	function ( $classes ) {
		$style = sanitize_html_class( (string) get_option( 'celos_style' ) );
		if ( $style ) {
			$classes[] = 'celos-style-' . $style;
		}
		$front = sanitize_html_class( (string) get_option( 'celos_front_style' ) );
		if ( $front && is_front_page() ) {
			$classes[] = 'celos-front-' . $front;
		}
		return $classes;
	}
);

/**
 * Box styles carried over from the PmWiki skin, offered in the editor's Styles panel for Group blocks.
 */
add_action(
	'init',
	function () {
		register_block_style( 'core/group', array( 'name' => 'letter', 'label' => __( 'Letter', 'celos' ) ) );
		register_block_style( 'core/group', array( 'name' => 'announce', 'label' => __( 'Announcement', 'celos' ) ) );
		register_block_style( 'core/group', array( 'name' => 'document', 'label' => __( 'Document', 'celos' ) ) );
		register_block_style( 'core/image', array( 'name' => 'frame', 'label' => __( 'Framed', 'celos' ) ) );
		register_block_style( 'core/group', array( 'name' => 'crossbar', 'label' => __( 'Crossbar (band)', 'celos' ) ) );
		register_block_style( 'core/group', array( 'name' => 'sidebar-right', 'label' => __( 'Side box, right', 'celos' ) ) );
		register_block_style( 'core/group', array( 'name' => 'sidebar-left', 'label' => __( 'Side box, left', 'celos' ) ) );

		register_block_type( __DIR__ . '/blocks/include-page' );
		register_block_type( __DIR__ . '/blocks/section-pages' );
		register_block_type( __DIR__ . '/blocks/page-sidebar' );
		register_block_type( __DIR__ . '/blocks/footer-links' );
	}
);

/**
 * Old PmWiki URLs (wiki.php?n=Group.Page, /wiki/uploads/...) -> new permalinks.
 * The map is written by the migration into the `celos_legacy_redirects` option.
 */
add_action(
	'template_redirect',
	function () {
		if ( ! is_404() && ! isset( $_GET['n'] ) && ! isset( $_GET['pagename'] ) ) {
			return;
		}
		$target = celos_legacy_target( $_SERVER['REQUEST_URI'] ?? '' );
		if ( $target ) {
			wp_safe_redirect( $target, 301, 'CELOS legacy' );
			exit;
		}
	},
	1
);

/**
 * Pages that moved after the migration. The `celos_moved_pages` option maps an old
 * path to a new one ("trinity-rink" => "trinity-bellwoods-rink"), and pages below
 * the old path follow it. Longer paths win. Runs before WordPress guesses.
 */
add_action(
	'template_redirect',
	function () {
		// WordPress can match an old path's last part to a file of that name (/dogs-2/news/ -> news.html).
		$moved = is_404() || is_attachment() ? get_option( 'celos_moved_pages' ) : null;
		if ( ! is_array( $moved ) ) {
			return;
		}
		$url  = wp_parse_url( $_SERVER['REQUEST_URI'] ?? '' );
		$path = trim( rawurldecode( $url['path'] ?? '' ), '/' );
		uksort( $moved, fn( $a, $b ) => strlen( $b ) - strlen( $a ) );
		foreach ( $moved as $old => $new ) {
			if ( $path === $old || str_starts_with( $path, $old . '/' ) ) {
				$to = home_url( user_trailingslashit( '/' . $new . substr( $path, strlen( $old ) ) ) );
				wp_safe_redirect( $to . ( isset( $url['query'] ) ? '?' . $url['query'] : '' ), 301, 'CELOS moved' );
				exit;
			}
		}
	},
	1
);

/**
 * Look up a legacy PmWiki request in the redirect map.
 *
 * @param string $uri Request URI.
 * @return string|null Absolute URL to redirect to.
 */
function celos_legacy_target( $uri ) {
	$map = get_option( 'celos_legacy_redirects' );
	if ( ! is_array( $map ) ) {
		return null;
	}
	$parts = wp_parse_url( $uri );
	$path  = rawurldecode( $parts['path'] ?? '' );
	parse_str( $parts['query'] ?? '', $q );
	$wikis = $map['wikis'] ?? array( '' => 'Main' );

	if ( ! preg_match( '#^/(?:([\w/-]+?)/)?wiki(/.*)?$#i', $path, $m ) ) {
		return isset( $q['n'] ) ? celos_legacy_page( $map, '', $q['n'], $wikis ) : null;
	}
	$prefix = strtolower( $m[1] ?? '' );
	$rest   = $m[2] ?? '';
	if ( ! array_key_exists( $prefix, $wikis ) ) {
		return null;
	}
	if ( preg_match( '#^/uploads/(.+)$#i', $rest, $u ) ) {
		$key = 'upload:' . strtolower( ( $prefix ? $prefix . '/' : '' ) . $u[1] );
		return $map['media'][ $key ] ?? null;
	}
	if ( preg_match( '#^/wiki\.php/(.+)$#i', $rest, $pi ) ) {
		return celos_legacy_page( $map, $prefix, $pi[1], $wikis );
	}
	if ( '' === $rest || '/' === $rest || preg_match( '#^/wiki\.php$#i', $rest ) ) {
		$n = $q['n'] ?? $q['pagename'] ?? '';
		return celos_legacy_page( $map, $prefix, $n, $wikis );
	}
	return null;
}

/**
 * Resolve one PmWiki page name within a wiki to its new URL.
 *
 * @param array  $map    Redirect map.
 * @param string $prefix Wiki prefix ('' for /wiki/).
 * @param string $name   Group.Page, Group/Page, Group or ''.
 * @param array  $wikis  prefix => default group.
 * @return string|null
 */
function celos_legacy_page( $map, $prefix, $name, $wikis ) {
	$pre  = $prefix ? $prefix . ':' : '';
	$dg   = strtolower( $wikis[ $prefix ] ?? 'Main' );
	$name = strtolower( trim( str_replace( '/', '.', (string) $name ), '. ' ) );
	if ( '' === $name ) {
		return $map['pages'][ $pre . $dg . '.frontpage' ] ?? home_url( '/' );
	}
	if ( false === strpos( $name, '.' ) ) {
		$try = array( $pre . $name . '.frontpage', $pre . $name . '.homepage', $pre . $dg . '.' . $name );
	} else {
		$try = array( $pre . $name );
	}
	foreach ( $try as $k ) {
		if ( isset( $map['pages'][ $k ] ) ) {
			return $map['pages'][ $k ];
		}
	}
	// Unknown page in a known group: the group's landing page, else the wiki's.
	$group = strtok( $name, '.' );
	foreach ( array( $pre . $group . '.frontpage', $pre . $group . '.homepage', $pre . $dg . '.frontpage' ) as $k ) {
		if ( isset( $map['pages'][ $k ] ) ) {
			return $map['pages'][ $k ];
		}
	}
	return null;
}

/**
 * Render the wiki page that fills one of a page's layout slots (sidebar,
 * folder contents, department tabs ...), or '' when there is none. Links to
 * the current page get aria-current; links to its ancestors get a class, so
 * tab strips and menus can show where the reader is.
 *
 * @param int    $post_id Current page.
 * @param string $slot    Slot name (sidebar_right, sidebar_left, folder_contents, related, tabs).
 * @return string
 */
function celos_render_slot( $post_id, $slot ) {
	$sid  = (int) get_post_meta( $post_id, '_celos_slot_' . $slot, true );
	$side = $sid ? get_post( $sid ) : null;
	if ( ! $side || 'publish' !== $side->post_status ) {
		return '';
	}
	if ( ! isset( $GLOBALS['celos_include_stack'] ) ) {
		$GLOBALS['celos_include_stack'] = array();
	}
	if ( in_array( $sid, $GLOBALS['celos_include_stack'], true ) ) {
		return '';
	}
	$GLOBALS['celos_include_stack'][] = $sid;
	$html                             = do_blocks( $side->post_content );
	array_pop( $GLOBALS['celos_include_stack'] );
	if ( ! trim( wp_strip_all_tags( $html, true ) ) && false === strpos( $html, '<img' ) ) {
		return '';
	}
	$here = untrailingslashit( (string) wp_make_link_relative( get_permalink( $post_id ) ) );
	$anc  = array_map( fn( $a ) => untrailingslashit( (string) wp_make_link_relative( get_permalink( $a ) ) ), get_post_ancestors( $post_id ) );
	$html = preg_replace_callback(
		'/<a href="([^"#]*)"/',
		function ( $m ) use ( $here, $anc ) {
			$h = untrailingslashit( (string) wp_make_link_relative( $m[1] ) );
			if ( $h === $here ) {
				return $m[0] . ' aria-current="page"';
			}
			return in_array( $h, $anc, true ) ? $m[0] . ' class="is-current-ancestor"' : $m[0];
		},
		$html
	);
	if ( 'tabs' !== $slot && current_user_can( 'edit_post', $sid ) ) {
		$html .= sprintf( '<p class="celos-sidebar-edit"><a href="%s">%s</a></p>', esc_url( get_edit_post_link( $sid ) ), esc_html__( 'Edit this', 'celos' ) );
	}
	return $html;
}


/**
 * A site whose old header was a lettered graphic (Dufferin Grove Park News)
 * shows that graphic as its title: assets/sites/{name}-green.svg, or the
 * -white version on a dark home page. The site name stays as its alt text.
 */
add_filter(
	'render_block_core/site-title',
	function ( $html ) {
		$name = (string) get_option( 'celos_title_image' );
		if ( '' === $name ) {
			return $html;
		}
		$dark = is_front_page() && get_option( 'celos_front_style' );
		$file = 'assets/sites/' . $name . ( $dark ? '-white' : '-green' ) . '.svg';
		if ( ! file_exists( get_theme_file_path( $file ) ) ) {
			return $html;
		}
		$img = sprintf(
			'<img class="celos-title-image" src="%s" alt="%s" width="2052" height="300">',
			esc_url( get_theme_file_uri( $file ) ),
			esc_attr( get_bloginfo( 'name' ) )
		);
		return preg_replace( '#(<a\b[^>]*>).*?(</a>)#s', '$1' . $img . '$2', $html, 1 );
	}
);

/**
 * A site's own line under its title (the `celos_header_tagline` option, with links and
 * line breaks allowed), e.g. City Rinks' "The unofficial website of Toronto's outdoor
 * skating rinks". It replaces the welcome lines the old wiki put at the top of each page.
 * A <span> in it is shown as a smaller second line on wide screens.
 */
add_filter(
	'render_block_core/site-title',
	function ( $html, $block ) {
		$tagline = trim( (string) get_option( 'celos_header_tagline' ) );
		// Only the header's site title (the footer has one too).
		$is_header = str_contains( (string) ( $block['attrs']['className'] ?? '' ), 'celos-site-title' );
		if ( '' === $tagline || ! $is_header || is_admin() ) {
			return $html;
		}
		$tagline = wp_kses(
			$tagline,
			array(
				'a'      => array( 'href' => true ),
				'em'     => array(),
				'strong' => array(),
				'span'   => array(),
			)
		);
		return '<div class="celos-title-stack">' . $html . '<p class="celos-header-tagline">' . $tagline . '</p></div>';
	},
	20,
	2
);
