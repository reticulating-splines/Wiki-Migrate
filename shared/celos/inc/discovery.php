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
	$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$text = trim( preg_replace( '/\s*…$/u', '', $text ) );
	if ( '' === $text ) {
		// Pages with no text of their own (site map, lists): say what they are.
		$site = get_bloginfo( 'name' );
		if ( 'site-map' === $post->post_name ) {
			return sprintf( /* translators: %s: site name */ __( 'A list of every page on %s.', 'celos' ), $site );
		}
		return sprintf( '%s — %s', get_the_title( $post ), $site );
	}
	// Search engines show about 155 characters; cut at a word boundary.
	if ( mb_strlen( $text ) > 155 ) {
		$text = mb_substr( $text, 0, 155 );
		$text = preg_replace( '/[\s,;:.\-–—]+\S*$/u', '', $text ) . '…';
	}
	return $text;
}

/**
 * Images with no alt attribute at all get alt="" (decorative) so screen
 * readers don't read out the file name. Images with alt text are untouched.
 */
add_filter(
	'render_block',
	function ( $html ) {
		if ( false === stripos( $html, '<img' ) ) {
			return $html;
		}
		return preg_replace( '/<img\b(?![^>]*\balt=)/i', '<img alt=""', $html );
	}
);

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
 * /llms.txt and /llms-full.txt (see https://llmstxt.org).
 *
 * llms.txt is a short guide: title, summary, then each section with its
 * main pages. llms-full.txt lists every page with a one-line summary.
 */
add_action(
	'parse_request',
	function () {
		$path = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		$base = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		$file = trim( substr( $path, strlen( rtrim( $base, '/' ) ) ), '/' );
		if ( 'llms.txt' !== $file && 'llms-full.txt' !== $file ) {
			return;
		}
		$full  = 'llms-full.txt' === $file;
		$key   = $full ? 'celos_llms_full_txt' : 'celos_llms_txt';
		$cache = get_transient( $key );
		if ( false === $cache ) {
			$cache = celos_build_llms_txt( $full );
			set_transient( $key, $cache, DAY_IN_SECONDS );
		}
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		echo $cache; // phpcs:ignore WordPress.Security.EscapeOutput -- plain text.
		exit;
	}
);

add_action(
	'save_post_page',
	function () {
		delete_transient( 'celos_llms_txt' );
		delete_transient( 'celos_llms_full_txt' );
	}
);

/**
 * Build the llms.txt (or llms-full.txt) body.
 *
 * @param bool $full Every page, with summaries (true) or a short guide (false).
 * @return string
 */
function celos_build_llms_txt( $full = false ) {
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
	$out[] = sprintf(
		'This site has %d pages, converted from a PmWiki site. Each link goes to the HTML page; the page text is in its <main> element.',
		count( $pages )
	);
	if ( ! $full ) {
		$out[] = 'Every page, with a one-line summary, is listed in ' . home_url( '/llms-full.txt' ) . '.';
	}
	$out[] = '';
	$line = function ( $p, $desc = true ) {
		$d = $desc ? celos_description( $p ) : '';
		return '- [' . get_the_title( $p ) . '](' . get_permalink( $p ) . ')' . ( $d ? ': ' . $d : '' );
	};
	$count_tree = function ( $id ) use ( &$count_tree, $kids ) {
		$n = 0;
		foreach ( $kids[ $id ] ?? array() as $c ) {
			$n += 1 + $count_tree( $c->ID );
		}
		return $n;
	};
	// Keep the short guide short: fewer pages per section on big sites.
	$sections    = count( array_filter( $kids[0] ?? array(), fn( $t ) => $t->ID !== $front && ! empty( $kids[ $t->ID ] ) ) );
	$per_section = $full ? 0 : max( 0, min( 15, intdiv( 300, max( 1, $sections ) ) - 1 ) );
	foreach ( $kids[0] ?? array() as $top ) {
		if ( $top->ID === $front || empty( $kids[ $top->ID ] ) ) {
			continue;
		}
		$out[] = '## ' . get_the_title( $top );
		$out[] = '';
		$out[] = $line( $top );
		if ( $full ) {
			$stack = array_reverse( $kids[ $top->ID ] );
			while ( $stack ) {
				$p     = array_pop( $stack );
				$out[] = $line( $p );
				foreach ( array_reverse( $kids[ $p->ID ] ?? array() ) as $c ) {
					$stack[] = $c;
				}
			}
		} else {
			$children = $kids[ $top->ID ];
			foreach ( array_slice( $children, 0, $per_section ) as $p ) {
				$out[] = $line( $p, false );
			}
			$more = $count_tree( $top->ID ) - min( $per_section, count( $children ) );
			if ( $more > 0 ) {
				$out[] = sprintf( '- …and %d more pages in this section (see %s).', $more, get_permalink( $top ) );
			}
		}
		$out[] = '';
	}
	$others = array_filter( $kids[0] ?? array(), fn( $t ) => $t->ID !== $front && empty( $kids[ $t->ID ] ) );
	if ( $others ) {
		$out[] = $full ? '## Other pages' : '## Optional';
		$out[] = '';
		$shown = $full ? $others : array_slice( $others, 0, 40 );
		foreach ( $shown as $t ) {
			$out[] = $line( $t, $full );
		}
		if ( count( $others ) > count( $shown ) ) {
			$out[] = sprintf( '- …and %d more pages (see %s).', count( $others ) - count( $shown ), home_url( '/llms-full.txt' ) );
		}
		$out[] = '';
	}
	if ( $full ) {
		$out[] = '## Optional';
		$out[] = '';
	}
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

/**
 * Email addresses in page content are scrambled into HTML entities
 * (WordPress's antispambot), which browsers show normally but simple
 * address-harvesting bots can't read.
 */
add_filter(
	'render_block',
	function ( $html ) {
		if ( false === strpos( $html, '@' ) || is_admin() ) {
			return $html;
		}
		return preg_replace_callback(
			'/(?<![\w.+-])[\w.+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,}(?![\w-])/',
			fn( $m ) => antispambot( $m[0] ),
			$html
		);
	},
	20
);
