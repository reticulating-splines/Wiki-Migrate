<?php
/**
 * A calmer block editor.
 *
 * Simple mode: about ten blocks, the theme's colours and sizes only, no code
 * editor, no welcome guide, toolbar fixed at the top, plainer button words.
 * Everyone: the folder line under a page's title with an easy folder picker,
 * Letter/Announcement/Document boxes in the inserter, PmWiki heading
 * shortcuts, and sensible image defaults.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Blocks offered in Simple mode.
 *
 * @return string[]
 */
function simple_blocks() {
	$blocks = array(
		'core/paragraph',
		'core/heading',
		'core/list',
		'core/list-item',
		'core/image',
		'core/separator',
		'core/columns',
		'core/column',
		'core/group',
	);
	$registry = \WP_Block_Type_Registry::get_instance();
	foreach ( array( 'celos/include-page', 'celos/section-pages' ) as $name ) {
		if ( $registry->is_registered( $name ) ) {
			$blocks[] = $name;
		}
	}
	/**
	 * Filters the blocks offered in Simple mode.
	 *
	 * @param string[] $blocks Block names.
	 */
	return array_values( array_unique( (array) apply_filters( 'celos_admin_simple_blocks', $blocks ) ) );
}

/**
 * Block names used in some content, at any depth.
 *
 * @param string $content Post content.
 * @return string[]
 */
function blocks_in( $content ) {
	$names = array();
	$walk  = function ( $blocks ) use ( &$walk, &$names ) {
		foreach ( $blocks as $b ) {
			if ( ! empty( $b['blockName'] ) ) {
				$names[ $b['blockName'] ] = true;
			}
			if ( ! empty( $b['innerBlocks'] ) ) {
				$walk( $b['innerBlocks'] );
			}
		}
	};
	$walk( parse_blocks( (string) $content ) );
	return array_keys( $names );
}

/**
 * Limit the inserter in Simple mode (post and page editor only).
 *
 * Blocks the page already contains stay allowed, so older content
 * (tables, tabs and so on) keeps working and can still be edited.
 *
 * @param bool|string[]            $allowed Allowed blocks.
 * @param \WP_Block_Editor_Context $context Editor context.
 * @return bool|string[]
 */
function allowed_blocks( $allowed, $context ) {
	if ( ! is_simple() || 'core/edit-post' !== ( $context->name ?? '' ) || empty( $context->post ) ) {
		return $allowed;
	}
	$list = array_merge( simple_blocks(), blocks_in( $context->post->post_content ) );
	if ( is_array( $allowed ) ) {
		$list = array_intersect( $list, $allowed );
	}
	return array_values( array_unique( $list ) );
}
add_filter( 'allowed_block_types_all', __NAMESPACE__ . '\allowed_blocks', 20, 2 );

/**
 * Simple mode: only the theme's colours, sizes and fonts; fewer design knobs.
 *
 * Applies only in the admin, so the public site's styles are untouched.
 *
 * @param \WP_Theme_JSON_Data $data Theme data.
 * @return \WP_Theme_JSON_Data
 */
function calm_theme_json( $data ) {
	if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return $data;
	}
	if ( ! is_simple() ) {
		return $data;
	}
	return $data->update_with(
		array(
			'version'  => 3,
			'settings' => array(
						// Admin only (see above), so emptying the duotone and shadow
				// lists hides those controls without touching the public site.
				'color'      => array(
					'custom'         => false,
					'customGradient' => false,
					'customDuotone'  => false,
					'defaultDuotone' => false,
					'duotone'        => array(),
				),
				'shadow'     => array(
					'defaultPresets' => false,
				),
				'typography' => array(
					'customFontSize' => false,
					'dropCap'        => false,
					'fontStyle'      => false,
					'fontWeight'     => false,
					'letterSpacing'  => false,
					'lineHeight'     => false,
					'textDecoration' => false,
					'textTransform'  => false,
					'writingMode'    => false,
				),
				'spacing'    => array(
					'customSpacingSize' => false,
					'margin'            => false,
					'padding'           => false,
				),
				'border'     => array(
					'color'  => false,
					'radius' => false,
					'style'  => false,
					'width'  => false,
				),
				'dimensions' => array(
					'minHeight' => false,
				),
				'background' => array(
					'backgroundImage' => false,
					'backgroundSize'  => false,
				),
				'position'   => array(
					'sticky' => false,
				),
			),
		)
	);
}
add_filter( 'wp_theme_json_data_theme', __NAMESPACE__ . '\calm_theme_json', 20 );

/**
 * Editor settings: image defaults for everyone; Simple mode turns off the code
 * editor, custom fields panel, block locking and font uploads.
 *
 * @param array                    $settings Editor settings.
 * @param \WP_Block_Editor_Context $context  Context.
 * @return array
 */
function editor_settings( $settings, $context ) {
	$settings['imageDefaultSize'] = 'large';
	if ( is_simple() ) {
		$settings['codeEditingEnabled']     = false;
		$settings['enableCustomFields']     = false;
		$settings['canLockBlocks']          = false;
		$settings['fontLibraryEnabled']     = false;
		$settings['disableCustomColors']    = true;
		$settings['disableCustomFontSizes'] = true;
		$settings['disableCustomGradients'] = true;
	}
	return $settings;
}
add_filter( 'block_editor_settings_all', __NAMESPACE__ . '\editor_settings', 20, 2 );

/**
 * Simple mode: no WordPress sample patterns or pattern-directory downloads;
 * only the site's own (and CELOS) patterns.
 */
function simple_patterns() {
	if ( is_simple() ) {
		remove_theme_support( 'core-block-patterns' );
		add_filter( 'should_load_remote_block_patterns', '__return_false' );
	}
}
add_action( 'init', __NAMESPACE__ . '\simple_patterns', 1 );

/**
 * Clearer save messages for everyone ("Changes saved." rather than "Page updated.").
 *
 * @param object $labels Post type labels.
 * @return object
 */
function clearer_labels( $labels ) {
	$labels->item_updated   = __( 'Changes saved.', 'celos-admin' );
	$labels->item_published = __( 'Published. It is now on the site.', 'celos-admin' );
	$labels->item_reverted_to_draft = __( 'Taken off the site (now a draft).', 'celos-admin' );
	return $labels;
}
add_filter( 'post_type_labels_page', __NAMESPACE__ . '\clearer_labels' );
add_filter( 'post_type_labels_post', __NAMESPACE__ . '\clearer_labels' );

/**
 * The editor script.
 */
function editor_assets() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen || 'post' !== $screen->base ) {
		return; // the post/page editor only, not the site editor or widgets
	}
	$styles = array();
	if ( class_exists( '\WP_Block_Styles_Registry' ) ) {
		$registered = \WP_Block_Styles_Registry::get_instance()->get_registered_styles_for_block( 'core/group' );
		foreach ( array( 'letter', 'announce', 'document' ) as $name ) {
			if ( isset( $registered[ $name ] ) ) {
				$styles[ $name ] = wp_strip_all_tags( $registered[ $name ]['label'] ?? $name );
			}
		}
	}
	wp_enqueue_script(
		'celos-admin-editor',
		asset_url( 'assets/editor.js' ),
		array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-compose', 'wp-core-data', 'wp-data', 'wp-dom-ready', 'wp-editor', 'wp-element', 'wp-hooks', 'wp-i18n', 'wp-plugins', 'wp-preferences', 'wp-api-fetch', 'wp-html-entities' ),
		asset_ver( 'assets/editor.js' ),
		true
	);
	wp_add_inline_script(
		'celos-admin-editor',
		'window.celosAdmin = ' . wp_json_encode(
			array(
				'simple'    => is_simple(),
				'boxStyles' => $styles,
				'frontPage' => (int) get_option( 'page_on_front' ),
			)
		) . ';',
		'before'
	);
	wp_set_script_translations( 'celos-admin-editor', 'celos-admin' );
	wp_enqueue_style( 'celos-admin-editor', asset_url( 'assets/editor.css' ), array(), asset_ver( 'assets/editor.css' ) );
}
add_action( 'enqueue_block_editor_assets', __NAMESPACE__ . '\editor_assets' );

/**
 * Simple mode: friendlier placeholders in an empty page.
 *
 * @param string $text Placeholder.
 * @return string
 */
function title_placeholder( $text ) {
	return is_simple() ? __( 'Type the page title', 'celos-admin' ) : $text;
}
add_filter( 'enter_title_here', __NAMESPACE__ . '\title_placeholder', 20 );

/**
 * Simple mode: say how to start writing.
 *
 * @param string $text Placeholder.
 * @return string
 */
function body_placeholder( $text ) {
	return is_simple() ? __( 'Start typing here. Press Enter for a new paragraph, or + to add a photo or heading.', 'celos-admin' ) : $text;
}
add_filter( 'write_your_story', __NAMESPACE__ . '\body_placeholder', 20 );
