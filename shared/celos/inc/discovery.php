<?php
/**
 * Accessibility, search-engine and LLM friendliness.
 *
 * - "Content last modified on" as real text (not CSS), for screen readers.
 * - Meta description, Open Graph and JSON-LD (WebSite, WebPage, BreadcrumbList),
 *   skipped when an SEO plugin is active so nothing is printed twice.
 * - Wiki sidebar pages (shown inside other pages' sidebars) are kept out of
 *   search results, sitemaps, page lists and search engines.
 * - /llms.txt: a plain-Markdown guide to the site for language models.
 *
 * @package celos
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prefix the page's modified date with visible text.
 */
add_filter(
	'render_block_core/post-date',
	function ( $html, $block ) {
		if ( false !== strpos( $block['attrs']['className'] ?? '', 'celos-modified' ) ) {
			$html = preg_replace( '/(<time\b)/', '<span class="celos-modified-label">' . esc_html__( 'Content last modified on', 'celos' ) . ' </span>$1', $html, 1 );
		}
		return $html;
	},
	10,
	2
);

/**
 * Is a dedicated SEO plugin handling meta tags?
 *
 * @return bool
 */
function celos_seo_plugin_active() {
	return defined( 'WPSEO_VERSION' ) || class_exists( 'RankMath' ) || defined( 'AIOSEO_VERSION' )
		|| defined( 'SEOPRESS_VERSION' ) || defined( 'THE_SEO_FRAMEWORK_VERSION' ) || defined( 'SLIM_SEO_VER' );
}

/**
 * Is this page a wiki sidebar (shown inside other pages, not on its own)?
 *
 * @param int $id Post ID.
 * @return bool
 */
function celos_is_sidebar_page( $id ) {
	return (bool) get_post_meta( $id, '_celos_is_sidebar', true );
}

/**
 * A short plain-text description of a post.
 *
 * @param WP_Post $post Post.
 * @return string
 */
function celos_description( $post ) {
	$text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
	$text = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $text ) ) ) );
	return wp_trim_words( $text, 30, '…' );
}

/**
 * First image in a post's content, else the site logo.
 *
 * @param WP_Post|null $post Post.
 * @return string URL or ''.
 */
function celos_share_image( $post ) {
	if ( $post && preg_match( '/wp-image-(\d+)/', $post->post_content, $m ) ) {
		$url = wp_get_attachment_image_url( (int) $m[1], 'full' );
		if ( $url ) {
			return $url;
		}
	}
	$logo = (int) get_theme_mod( 'custom_logo' );
	return $logo ? (string) wp_get_attachment_image_url( $logo, 'full' ) : '';
}

add_action(
	'wp_head',
	function () {
		if ( celos_seo_plugin_active() || is_404() ) {
			return;
		}
		$site  = get_bloginfo( 'name' );
		$home  = home_url( '/' );
		$post  = is_singular() ? get_queried_object() : null;
		$title = wp_get_document_title();
		if ( $post ) {
			$desc = celos_description( $post );
			$url  = get_permalink( $post );
		} else {
			$desc = get_bloginfo( 'description' );
			$url  = is_front_page() ? $home : '';
		}
		$img = celos_share_image( $post );

		if ( $desc ) {
			printf( "<meta name=\"description\" content=\"%s\">\n", esc_attr( $desc ) );
		}
		$og = array(
			'og:site_name'   => $site,
			'og:title'       => $post ? get_the_title( $post ) : $site,
			'og:description' => $desc,
			'og:type'        => $post && ! is_front_page() ? 'article' : 'website',
			'og:url'         => $url,
			'og:image'       => $img,
			'og:locale'      => str_replace( '-', '_', get_bloginfo( 'language' ) ),
		);
		foreach ( array_filter( $og ) as $k => $v ) {
			printf( "<meta property=\"%s\" content=\"%s\">\n", esc_attr( $k ), esc_attr( $v ) );
		}
		printf( "<meta name=\"twitter:card\" content=\"%s\">\n", $img ? 'summary_large_image' : 'summary' );

		// Structured data.
		$graph   = array();
		$graph[] = array(
			'@type'           => 'WebSite',
			'@id'             => $home . '#website',
			'url'             => $home,
			'name'            => $site,
			'description'     => get_bloginfo( 'description' ),
			'inLanguage'      => get_bloginfo( 'language' ),
			'potentialAction' => array(
				'@type'       => 'SearchAction',
				'target'      => $home . '?s={search_term_string}',
				'query-input' => 'required name=search_term_string',
			),
		);
		if ( $post ) {
			$crumbs = array();
			$pos    = 1;
			$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => $site, 'item' => $home );
			foreach ( array_reverse( get_post_ancestors( $post ) ) as $aid ) {
				$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos++, 'name' => get_the_title( $aid ), 'item' => get_permalink( $aid ) );
			}
			if ( ! is_front_page() ) {
				$crumbs[] = array( '@type' => 'ListItem', 'position' => $pos, 'name' => get_the_title( $post ), 'item' => $url );
			}
			$page = array(
				'@type'         => 'WebPage',
				'@id'           => $url . '#webpage',
				'url'           => $url,
				'name'          => get_the_title( $post ),
				'description'   => $desc,
				'isPartOf'      => array( '@id' => $home . '#website' ),
				'inLanguage'    => get_bloginfo( 'language' ),
				'datePublished' => get_post_time( 'c', true, $post ),
				'dateModified'  => get_post_modified_time( 'c', true, $post ),
			);
			if ( $img ) {
				$page['primaryImageOfPage'] = array( '@type' => 'ImageObject', 'url' => $img );
			}
			if ( count( $crumbs ) > 1 ) {
				$page['breadcrumb'] = array( '@type' => 'BreadcrumbList', 'itemListElement' => $crumbs );
			}
			$graph[] = $page;
		}
		printf(
			"<script type=\"application/ld+json\">%s</script>\n",
			wp_json_encode( array( '@context' => 'https://schema.org', '@graph' => $graph ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		);
	},
	2
);

/**
 * Sidebar pages: not indexed, not in sitemaps, search results or page lists.
 */
add_filter(
	'wp_robots',
	function ( $robots ) {
		if ( is_singular( 'page' ) && celos_is_sidebar_page( get_queried_object_id() ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
		}
		return $robots;
	}
);

$celos_not_sidebar = array(
	'key'     => '_celos_is_sidebar',
	'compare' => 'NOT EXISTS',
);

add_filter(
	'wp_sitemaps_posts_query_args',
	function ( $args, $post_type ) use ( $celos_not_sidebar ) {
		if ( 'page' === $post_type ) {
			$args['meta_query'] = array( $celos_not_sidebar ); // phpcs:ignore WordPress.DB.SlowDBQuery
		}
		return $args;
	},
	10,
	2
);

add_action(
	'pre_get_posts',
	function ( $q ) use ( $celos_not_sidebar ) {
		if ( ! is_admin() && $q->is_main_query() && $q->is_search() ) {
			$q->set( 'meta_query', array( $celos_not_sidebar ) );
		}
	}
);

add_filter(
	'get_pages',
	function ( $pages ) {
		if ( is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! $pages ) {
			return $pages;
		}
		update_meta_cache( 'post', wp_list_pluck( $pages, 'ID' ) );
		return array_values( array_filter( $pages, fn( $p ) => ! celos_is_sidebar_page( $p->ID ) ) );
	}
);

/**
 * /llms.txt — a Markdown overview of the site for language models
 * (see https://llmstxt.org): title, summary, then the sections and pages.
 */
add_action(
	'parse_request',
	function () {
		$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( trim( substr( $path, strlen( rtrim( $base, '/' ) ) ), '/' ) !== 'llms.txt' ) {
			return;
		}
		$cache = get_transient( 'celos_llms_txt' );
		if ( false === $cache ) {
			$cache = celos_build_llms_txt();
			set_transient( 'celos_llms_txt', $cache, DAY_IN_SECONDS );
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $cache; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text.
		exit;
	}
);

add_action( 'save_post_page', fn() => delete_transient( 'celos_llms_txt' ) );

/**
 * Build the llms.txt body.
 *
 * @return string
 */
function celos_build_llms_txt() {
	$pages = get_pages(
		array(
			'sort_column' => 'menu_order,post_title',
			'post_status' => 'publish',
		)
	);
	$kids = array();
	foreach ( $pages as $p ) {
		$kids[ (int) $p->post_parent ][] = $p;
	}
	$out   = array();
	$out[] = '# ' . get_bloginfo( 'name' );
	$out[] = '';
	if ( get_bloginfo( 'description' ) ) {
		$out[] = '> ' . get_bloginfo( 'description' );
		$out[] = '';
	}
	$front = (int) get_option( 'page_on_front' );
	if ( $front ) {
		$out[] = celos_description( get_post( $front ) );
		$out[] = '';
	}
	$out[] = 'This site was converted from a PmWiki site. Each page below links to its HTML version; '
		. 'the page text is in the <main> element of each page.';
	$out[] = '';
	$line = function ( $p ) {
		$d = celos_description( $p );
		return '- [' . get_the_title( $p ) . '](' . get_permalink( $p ) . ')' . ( $d ? ': ' . $d : '' );
	};
	$limit = 2000;
	$count = 0;
	foreach ( $kids[0] ?? array() as $top ) {
		if ( $top->ID === $front ) {
			continue;
		}
		$children = $kids[ $top->ID ] ?? array();
		if ( ! $children ) {
			continue;
		}
		$out[] = '## ' . get_the_title( $top );
		$out[] = '';
		$out[] = $line( $top );
		$stack = array_reverse( $children );
		while ( $stack && $count < $limit ) {
			$p     = array_pop( $stack );
			$out[] = $line( $p );
			++$count;
			foreach ( array_reverse( $kids[ $p->ID ] ?? array() ) as $c ) {
				$stack[] = $c;
			}
		}
		$out[] = '';
	}
	$out[] = '## Other pages';
	$out[] = '';
	foreach ( $kids[0] ?? array() as $top ) {
		if ( $top->ID !== $front && empty( $kids[ $top->ID ] ) && $count++ < $limit ) {
			$out[] = $line( $top );
		}
	}
	$out[] = '';
	$out[] = '## Optional';
	$out[] = '';
	$out[] = '- [Sitemap (XML)](' . home_url( '/wp-sitemap.xml' ) . ')';
	return html_entity_decode( implode( "\n", $out ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) . "\n";
}

/**
 * Home page title: kept as the page's <h1> for screen readers and search
 * engines, but hidden on screen when the old home page showed none.
 */
add_filter(
	'render_block_core/post-title',
	function ( $html ) {
		if ( is_front_page() && get_option( 'celos_hide_front_title' ) ) {
			$html = preg_replace( '/\bclass="/', 'class="screen-reader-text ', $html, 1 );
		}
		return $html;
	}
);
