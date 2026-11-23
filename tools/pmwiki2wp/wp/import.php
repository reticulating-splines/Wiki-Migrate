<?php
/**
 * WordPress side of the PmWiki migration. Run with WP-CLI:
 *
 *   wp eval-file import.php <phase> <export_dir> <uploads_dir> [site_config.json]
 *
 * Phases: setup | media | pages | content | site
 * Every phase is idempotent: re-running updates what it created before
 * (matched by the _pmwiki_key / _pmwiki_name post meta).
 */

// phpcs:disable WordPress.Files.FileName

if ( ! defined( 'WP_CLI' ) ) {
	exit;
}

$phase    = $args[0] ?? '';
$export   = rtrim( $args[1] ?? '', '/' );
$uploads  = rtrim( $args[2] ?? '', '/' );
$cfg_file = $args[3] ?? '';
$cfg      = $cfg_file && file_exists( $cfg_file ) ? json_decode( file_get_contents( $cfg_file ), true ) : array();

wp_set_current_user( 1 );
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

function pm_json( $file ) {
	$d = json_decode( file_get_contents( $file ), true );
	if ( null === $d ) {
		WP_CLI::error( "Cannot read $file" );
	}
	return $d;
}
function pm_write( $file, $data ) {
	file_put_contents( $file, wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
}
function pm_find( $post_type, $meta_key, $value ) {
	$q = get_posts(
		array(
			'post_type'      => $post_type,
			'post_status'    => 'any',
			'meta_key'       => $meta_key,
			'meta_value'     => $value,
			'posts_per_page' => 1,
			'fields'         => 'ids',
		)
	);
	return $q ? (int) $q[0] : 0;
}
function pm_rel( $url ) {
	return wp_make_link_relative( $url );
}

switch ( $phase ) {

	// ------------------------------------------------------------------
	case 'setup':
		switch_theme( 'celos' );
		update_option( 'permalink_structure', '/%postname%/' );
		update_option( 'uploads_use_yearmonth_folders', 0 );
		update_option( 'timezone_string', $cfg['timezone'] ?? 'America/Toronto' );
		update_option( 'blogname', $cfg['title'] ?? 'Site' );
		update_option( 'blogdescription', $cfg['tagline'] ?? '' );
		update_option( 'default_comment_status', 'closed' );
		update_option( 'default_ping_status', 'closed' );
		foreach ( array( 'hello-world', 'sample-page' ) as $slug ) {
			$p = get_page_by_path( $slug, OBJECT, array( 'post', 'page' ) );
			if ( $p ) {
				wp_delete_post( $p->ID, true );
			}
		}
		flush_rewrite_rules();
		WP_CLI::success( 'Site settings applied.' );
		break;

	// ------------------------------------------------------------------
	case 'media':
		$list    = pm_json( "$export/media.json" );
		$extra   = $cfg['extra_media'] ?? array();
		$w0      = $cfg['wikis'][0] ?? array( 'dir' => 'wiki', 'prefix' => '' );
		$w0p     = ( $w0['prefix'] ?? '' ) ? $w0['prefix'] . '/' : '';
		foreach ( $extra as $rel ) {
			$list[] = array( 'key' => 'upload:' . strtolower( $w0p . $rel ), 'file' => $w0['dir'] . '/uploads/' . $rel, 'subdir' => '/' . $w0p . 'wiki/' . explode( '/', $rel )[0] );
		}
		foreach ( $cfg['extra_files'] ?? array() as $rel ) {
			$list[] = array( 'key' => 'file:' . strtolower( $rel ), 'file' => $rel, 'subdir' => '/wiki/site' );
		}
		// One query for everything earlier runs imported.
		global $wpdb;
		$known = array();
		foreach ( $wpdb->get_results( "SELECT post_id, meta_value FROM $wpdb->postmeta WHERE meta_key = '_pmwiki_key'" ) as $r ) {
			$known[ $r->meta_value ] = (int) $r->post_id;
		}
		$map     = file_exists( "$export/media_map.json" ) ? pm_json( "$export/media_map.json" ) : array();
		$sub     = '';
		$filter  = function ( $dirs ) use ( &$sub ) {
			$dirs['subdir'] = $sub;
			$dirs['path']   = $dirs['basedir'] . $sub;
			$dirs['url']    = $dirs['baseurl'] . $sub;
			return $dirs;
		};
		add_filter( 'upload_dir', $filter );
		// The originals are small; skip generating intermediate sizes for speed.
		add_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
		$n = 0;
		foreach ( $list as $m ) {
			$key = $m['key'];
			$id  = $known[ $key ] ?? 0;
			if ( ! $id ) {
				$sub = isset( $m['subdir'] ) ? implode( '/', array_map( 'sanitize_file_name', explode( '/', $m['subdir'] ) ) ) : '/wiki/' . sanitize_file_name( $m['group'] );
				if ( isset( $m['url'] ) ) {
					$tmp  = download_url( $m['url'], 30 );
					$name = basename( wp_parse_url( $m['url'], PHP_URL_PATH ) );
				} else {
					$src = "$uploads/{$m['file']}";
					if ( ! file_exists( $src ) ) {
						WP_CLI::warning( "missing $src" );
						continue;
					}
					$tmp = wp_tempnam( basename( $src ) );
					copy( $src, $tmp );
					$name = basename( $src );
				}
				if ( is_wp_error( $tmp ) ) {
					WP_CLI::warning( "download failed {$m['url']}: " . $tmp->get_error_message() );
					continue;
				}
				$id = media_handle_sideload( array( 'name' => $name, 'tmp_name' => $tmp ), 0, null, array( 'post_title' => pathinfo( $name, PATHINFO_FILENAME ) ) );
				if ( is_wp_error( $id ) ) {
					WP_CLI::warning( "import failed $key: " . $id->get_error_message() );
					@unlink( $tmp );
					continue;
				}
				update_post_meta( $id, '_pmwiki_key', $key );
				++$n;
				if ( 0 === $n % 250 ) {
					WP_CLI::log( "  $n imported…" );
				}
			}
			$map[ $key ] = array(
				'id'   => $id,
				'url'  => pm_rel( wp_get_attachment_url( $id ) ),
				'mime' => get_post_mime_type( $id ),
			);
		}
		remove_filter( 'upload_dir', $filter );
		pm_write( "$export/media_map.json", $map );
		WP_CLI::success( "$n new attachments; " . count( $map ) . ' mapped.' );
		break;

	// ------------------------------------------------------------------
	case 'pages':
		$site  = pm_json( "$export/site.json" );
		$pages = $site['pages'];
		$map   = array();
		// Parents first.
		uasort( $pages, fn( $a, $b ) => ( $a['parent'] ? 1 : 0 ) <=> ( $b['parent'] ? 1 : 0 ) );
		foreach ( $pages as $name => $p ) {
			$id     = pm_find( 'page', '_pmwiki_name', $name );
			$parent = $p['parent'] && isset( $map[ $p['parent'] ] ) ? $map[ $p['parent'] ]['id'] : 0;
			$date   = wp_date( 'Y-m-d H:i:s', $p['ctime'] ?: $p['mtime'] );
			$data   = array(
				'ID'            => $id,
				'post_type'     => 'page',
				'post_title'    => $p['title'],
				'post_name'     => $p['slug'],
				'post_parent'   => $parent,
				'post_status'   => $p['status'],
				'menu_order'    => min( (int) $p['menu_order'], 1000 ),
				'post_date'     => $date,
				'post_date_gmt' => get_gmt_from_date( $date ),
			);
			if ( ! $id ) {
				$data['post_content'] = '';
			}
			$id = wp_insert_post( wp_slash( $data ), true );
			if ( is_wp_error( $id ) ) {
				WP_CLI::warning( "$name: " . $id->get_error_message() );
				continue;
			}
			update_post_meta( $id, '_pmwiki_name', $name );
			$map[ $name ] = array( 'id' => $id, 'url' => pm_rel( get_permalink( $id ) ) );
		}
		// Permalinks for children depend on parents; recompute now everything exists.
		foreach ( $map as $name => $m ) {
			$map[ $name ]['url'] = pm_rel( get_permalink( $m['id'] ) );
		}
		pm_write( "$export/page_map.json", $map );
		WP_CLI::success( count( $map ) . ' pages created/updated.' );
		break;

	// ------------------------------------------------------------------
	case 'content':
		// Imports are not edits: keep them out of each page's revision history.
		add_filter( 'wp_revisions_to_keep', '__return_zero' );
		global $wpdb;
		$site    = pm_json( "$export/site.json" );
		$content = pm_json( "$export/content.json" );
		$pmap    = pm_json( "$export/page_map.json" );
		kses_remove_filters();
		foreach ( $content as $name => $html ) {
			if ( ! isset( $pmap[ $name ] ) ) {
				continue;
			}
			$id = $pmap[ $name ]['id'];
			wp_update_post( array( 'ID' => $id, 'post_content' => wp_slash( $html ) ) );
			// Keep the wiki's last-edited date as the page's modified date.
			$mt = wp_date( 'Y-m-d H:i:s', $site['pages'][ $name ]['mtime'] );
			// A plain-text summary for search results and meta descriptions.
			$excerpt = wp_trim_words( trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $html ) ) ), 30, '…' );
			$wpdb->update(
				$wpdb->posts,
				array( 'post_modified' => $mt, 'post_modified_gmt' => get_gmt_from_date( $mt ), 'post_excerpt' => $excerpt ),
				array( 'ID' => $id )
			);
			$pm = $site['pages'][ $name ];
			foreach ( array_keys( get_post_meta( $id ) ) as $mk ) {
				if ( 0 === strpos( $mk, '_celos_slot_' ) || 0 === strpos( $mk, '_celos_sidebar_' ) ) {
					delete_post_meta( $id, $mk );
				}
			}
			foreach ( $pm['slots'] ?? array() as $slot => $skey ) {
				if ( isset( $pmap[ $skey ] ) ) {
					update_post_meta( $id, '_celos_slot_' . sanitize_key( $slot ), $pmap[ $skey ]['id'] );
				}
			}
			! empty( $pm['is_sidebar'] ) ? update_post_meta( $id, '_celos_is_sidebar', 1 ) : delete_post_meta( $id, '_celos_is_sidebar' );
			clean_post_cache( $id );
		}
		WP_CLI::success( count( $content ) . ' pages filled.' );
		break;

	// ------------------------------------------------------------------
	case 'site':
		$site  = pm_json( "$export/site.json" );
		$pmap  = pm_json( "$export/page_map.json" );
		$mmap  = pm_json( "$export/media_map.json" );
		$theme = get_stylesheet();

		// Front page.
		$home = $pmap[ $site['home'] ]['id'];
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home );

		// Site logo and header art.
		$media_id = function ( $ref ) use ( $mmap ) {
			if ( ! $ref ) {
				return 0;
			}
			$k = preg_match( '/^(upload|file|url):/', $ref ) ? $ref : 'upload:' . $ref;
			$k = 0 === strpos( $k, 'url:' ) ? $k : strtolower( $k );
			return isset( $mmap[ $k ] ) ? (int) $mmap[ $k ]['id'] : 0;
		};
		$logo = $media_id( $cfg['logo'] ?? null ) ?: $media_id( $site['logo_key'] ?? null );
		if ( $logo ) {
			update_option( 'site_logo', $logo );
			set_theme_mod( 'custom_logo', $logo );
		}
		$art = $media_id( $cfg['header_art'] ?? null ) ?: $media_id( $site['header_art_key'] ?? null );
		if ( $art ) {
			update_option( 'celos_header_art', $art );
		} else {
			delete_option( 'celos_header_art' );
		}
		if ( ! empty( $cfg['style'] ) ) {
			update_option( 'celos_style', $cfg['style'] );
		}
		update_option( 'celos_auto_folder_contents', empty( $cfg['folder_contents_auto'] ) && isset( $cfg['folder_contents_auto'] ) ? 0 : 1 );
		update_option( 'celos_front_style', sanitize_html_class( (string) ( $cfg['front_style'] ?? '' ) ) );
		update_option( 'celos_title_image', sanitize_file_name( (string) ( $cfg['title_image'] ?? '' ) ) );
		// The old home page showed no title bar unless its text began with a heading.
		$home_meta = $site['pages'][ $site['home'] ] ?? array();
		update_option( 'celos_hide_front_title', empty( $home_meta['lead'] ) ? 1 : 0 );

		$title_of = function ( $name ) use ( $pmap ) {
			return isset( $pmap[ $name ] ) ? get_the_title( $pmap[ $name ]['id'] ) : null;
		};
		$link = function ( $name, $label = null ) use ( $pmap, $title_of ) {
			if ( ! isset( $pmap[ $name ] ) ) {
				return '';
			}
			$label = $label ?: $title_of( $name );
			return sprintf(
				'<!-- wp:navigation-link %s /-->',
				wp_json_encode( array( 'label' => $label, 'type' => 'page', 'id' => $pmap[ $name ]['id'], 'url' => $pmap[ $name ]['url'], 'kind' => 'post-type' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			);
		};
		$label_for = function ( $item ) use ( $title_of ) {
			$l = $item['label'] ?? null;
			if ( ! $l || '+' === $l ) {
				return $title_of( $item['target'] );
			}
			if ( '!+' === $l ) {
				return $title_of( strtok( $item['target'], '.' ) . '.FrontPage' ) ?: $title_of( $item['target'] );
			}
			return $l;
		};
		$nav_post = function ( $slug, $title, $content ) {
			$existing = get_page_by_path( $slug, OBJECT, 'wp_navigation' );
			$id       = wp_insert_post(
				wp_slash(
					array(
						'ID'           => $existing ? $existing->ID : 0,
						'post_type'    => 'wp_navigation',
						'post_status'  => 'publish',
						'post_name'    => $slug,
						'post_title'   => $title,
						'post_content' => $content,
					)
				)
			);
			return $id;
		};

		// Header tabs.
		$tabs = '';
		foreach ( $cfg['tabs'] ?? $site['tabs'] ?? array() as $t ) {
			if ( ! empty( $t['page'] ) ) {
				$tabs .= $link( $t['page'], $t['label'] ) . "\n";
			} elseif ( ! empty( $t['url'] ) ) {
				$tabs .= '<!-- wp:navigation-link ' . wp_json_encode( array( 'label' => $t['label'], 'url' => $t['url'], 'kind' => 'custom' ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . " /-->\n";
			}
		}
		$tabs_id = $nav_post( 'header-tabs', 'Header tabs', $tabs );

		// Folder tree.
		$tree = '';
		foreach ( $site['folders'] as $item ) {
			if ( ! isset( $pmap[ $item['target'] ] ) ) {
				continue;
			}
			if ( empty( $item['children'] ) ) {
				$tree .= $link( $item['target'], $label_for( $item ) ) . "\n";
				continue;
			}
			$kids = '';
			foreach ( $item['children'] as $c ) {
				$kids .= $link( $c['target'], $label_for( $c ) ) . "\n";
			}
			$attrs = array(
				'label' => $label_for( $item ),
				'type'  => 'page',
				'id'    => $pmap[ $item['target'] ]['id'],
				'url'   => $pmap[ $item['target'] ]['url'],
				'kind'  => 'post-type',
			);
			$tree .= '<!-- wp:navigation-submenu ' . wp_json_encode( $attrs, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . " -->\n$kids<!-- /wp:navigation-submenu -->\n";
		}
		$folders_id = $nav_post( 'folders', 'Folders', $tree );

		// Site-specific template parts (stored in the database, editable in the Site Editor).
		$part = function ( $slug, $area, $title, $content ) use ( $theme ) {
			$existing = get_posts(
				array(
					'post_type'   => 'wp_template_part',
					'name'        => $slug,
					'post_status' => 'any',
					'tax_query'   => array( array( 'taxonomy' => 'wp_theme', 'field' => 'name', 'terms' => $theme ) ),
				)
			);
			$id = wp_insert_post(
				wp_slash(
					array(
						'ID'           => $existing ? $existing[0]->ID : 0,
						'post_type'    => 'wp_template_part',
						'post_status'  => 'publish',
						'post_name'    => $slug,
						'post_title'   => $title,
						'post_content' => $content,
					)
				)
			);
			wp_set_object_terms( $id, $theme, 'wp_theme' );
			wp_set_object_terms( $id, $area, 'wp_template_part_area' );
			return $id;
		};

		$header = file_get_contents( get_theme_file_path( 'parts/header.html' ) );
		$header = str_replace( '<!-- wp:navigation {"overlayMenu"', '<!-- wp:navigation {"ref":' . $tabs_id . ',"overlayMenu"', $header );
		$part( 'header', 'header', 'Header', $header );

		// Site map page (the wiki's Site.SiteMap): every page, as a nested list.
		$sm = get_page_by_path( 'site-map' );
		$sm_id = wp_insert_post(
			array(
				'ID'           => $sm ? $sm->ID : 0,
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => 'site-map',
				'post_title'   => 'Site map',
				'post_content' => '<!-- wp:page-list /-->',
				'menu_order'   => 9999,
			)
		);
		$fc_title = $cfg['folder_contents_title'] ?? '';
		$left     = '<!-- wp:celos/section-pages' . ( $fc_title ? ' ' . wp_json_encode( array( 'heading' => $fc_title ) ) : '' ) . ' /-->' . "\n\n"
			. '<!-- wp:celos/page-sidebar ' . wp_json_encode( array( 'slot' => 'related', 'heading' => $cfg['related_title'] ?? 'Related folders' ) ) . ' /-->' . "\n\n"
			. '<!-- wp:group {"className":"celos-box","layout":{"type":"default"}} -->' . "\n"
			. '<div class="wp-block-group celos-box"><!-- wp:heading {"className":"celos-box-title"} -->' . "\n"
			. '<h2 class="wp-block-heading celos-box-title">' . esc_html( $cfg['folders_title'] ?? 'Folders' ) . '</h2>' . "\n<!-- /wp:heading -->\n\n"
			. '<!-- wp:navigation {"ref":' . $folders_id . ',"overlayMenu":"never","className":"celos-folders","layout":{"type":"flex","orientation":"vertical"}} /--></div>' . "\n<!-- /wp:group -->"
			. "\n\n<!-- wp:paragraph {\"className\":\"celos-see-also\"} -->\n<p class=\"celos-see-also\">See also <a href=\"" . esc_url( get_permalink( $sm_id ) ) . "\">Site map</a></p>\n<!-- /wp:paragraph -->";
		$left .= "\n\n" . '<!-- wp:celos/page-sidebar {"slot":"sidebar_left"} /-->';
		if ( file_exists( "$export/sidebar_left.html" ) ) {
			$left .= "\n\n" . file_get_contents( "$export/sidebar_left.html" );
		}
		$part( 'sidebar-left', 'uncategorized', 'Left sidebar (folders)', $left );

		$right = $cfg['sidebar_right'] ?? '';
		$wiki_right = file_exists( "$export/sidebar_right.html" ) ? file_get_contents( "$export/sidebar_right.html" ) : '';
		if ( ! $right ) {
			$box   = function ( $title, $inner ) {
				$cls = 'celos-box celos-box-' . sanitize_title( $title );
				return '<!-- wp:group {"className":"' . $cls . '","layout":{"type":"default"}} -->' . "\n"
					. '<div class="wp-block-group ' . $cls . '"><!-- wp:heading {"className":"celos-box-title"} -->' . "\n"
					. '<h2 class="wp-block-heading celos-box-title">' . esc_html( $title ) . "</h2>\n<!-- /wp:heading -->\n\n" . $inner . "</div>\n<!-- /wp:group -->";
			};
			$parts = array();
			if ( ! empty( $cfg['contact_email'] ) ) {
				$e       = esc_html( $cfg['contact_email'] );
				$parts[] = $box( 'Contact', "<!-- wp:paragraph -->\n<p><a href=\"mailto:$e\">$e</a></p>\n<!-- /wp:paragraph -->" );
			}
			if ( $wiki_right ) {
				$parts = array( $wiki_right ); // the wiki's own sidebar has the contact details
			}
			if ( false === strpos( $wiki_right, 'wp:search' ) ) {
				$parts[] = $box( 'Search', '<!-- wp:search {"label":"Search","showLabel":false,"placeholder":"Search this site","buttonText":"Search","buttonUseIcon":true} /-->' );
			}
			$right = implode( "\n\n", $parts );
		}
		$right = preg_replace_callback(
			'/\{\{(media|page):([^}]+)\}\}/',
			function ( $m ) use ( $mmap, $pmap ) {
				if ( 'media' === $m[1] ) {
					$k = 'upload:' . strtolower( $m[2] );
					return isset( $mmap[ $k ] ) ? $mmap[ $k ]['url'] : '';
				}
				return $pmap[ $m[2] ]['url'] ?? '';
			},
			$right
		);
		$right = preg_replace_callback(
			'/\{\{media-id:([^}]+)\}\}/',
			fn( $m ) => (string) ( $mmap[ 'upload:' . strtolower( $m[1] ) ]['id'] ?? 0 ),
			$right
		);
		$right .= "\n\n" . '<!-- wp:celos/page-sidebar {"slot":"sidebar_right"} /-->';
		if ( $right ) {
			$part( 'sidebar-right', 'uncategorized', 'Right sidebar (contact)', $right );
		}

		// Legacy URL map for the theme's redirect handler.
		$redir = array( 'pages' => array(), 'media' => array(), 'wikis' => array() );
		foreach ( $site['wikis'] ?? array() as $w ) {
			$redir['wikis'][ strtolower( $w['prefix'] ) ] = $w['default_group'];
		}
		foreach ( $pmap as $name => $m ) {
			$redir['pages'][ strtolower( $name ) ] = home_url( $m['url'] );
		}
		foreach ( $mmap as $k => $m ) {
			$redir['media'][ $k ] = home_url( $m['url'] );
		}
		update_option( 'celos_legacy_redirects', $redir, false );
		flush_rewrite_rules();
		WP_CLI::success( 'Front page, logo, menus, template parts and redirects set.' );
		break;

	default:
		WP_CLI::error( 'Phase must be one of: setup media pages content site' );
}
