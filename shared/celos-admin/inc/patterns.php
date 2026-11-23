<?php
/**
 * Ready-made patterns: a letter, a dated diary entry with a photo, a photo with a caption.
 *
 * They use the theme's Letter box and Framed image styles when the CELOS theme
 * is active, and plain blocks otherwise.
 *
 * @package celos-admin
 */

namespace CELOS\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Is a block style registered (i.e. is the CELOS theme providing it)?
 *
 * @param string $block Block name.
 * @param string $style Style name.
 * @return bool
 */
function has_block_style( $block, $style ) {
	return class_exists( '\WP_Block_Styles_Registry' ) && \WP_Block_Styles_Registry::get_instance()->is_registered( $block, $style );
}

/**
 * Register the patterns (after the theme registers its block styles).
 */
function register_patterns() {
	if ( ! function_exists( 'register_block_pattern' ) ) {
		return;
	}
	register_block_pattern_category( 'celos', array( 'label' => __( 'CELOS', 'celos-admin' ) ) );

	$letter_cls = has_block_style( 'core/group', 'letter' ) ? 'is-style-letter' : '';
	$frame_cls  = has_block_style( 'core/image', 'frame' ) ? ' is-style-frame' : '';
	$today      = wp_date( 'l, j F Y' );
	$p          = function ( $text, $attrs = '' ) {
		return '<!-- wp:paragraph' . ( $attrs ? ' ' . $attrs : '' ) . ' --><p' . ( false !== strpos( $attrs, '"align":"right"' ) ? ' class="has-text-align-right"' : '' ) . '>' . esc_html( $text ) . '</p><!-- /wp:paragraph -->';
	};

	// A letter.
	$group_attrs = $letter_cls ? wp_json_encode( array( 'className' => $letter_cls, 'layout' => array( 'type' => 'constrained' ) ) ) : wp_json_encode( array( 'layout' => array( 'type' => 'constrained' ) ) );
	register_block_pattern(
		'celos-admin/letter',
		array(
			'title'       => __( 'Letter', 'celos-admin' ),
			'description' => __( 'A letter in a letter box: date, greeting, text and signature.', 'celos-admin' ),
			'categories'  => array( 'celos', 'text' ),
			'keywords'    => array( 'letter', 'correspondence', 'email' ),
			'postTypes'   => array( 'page', 'post' ),
			'content'     => '<!-- wp:group ' . $group_attrs . ' --><div class="wp-block-group' . ( $letter_cls ? ' ' . $letter_cls : '' ) . '">'
				. $p( $today, '{"align":"right"}' )
				. $p( __( 'Dear …,', 'celos-admin' ) )
				. $p( __( 'Write the letter here. Press Enter for each new paragraph.', 'celos-admin' ) )
				. $p( __( 'Sincerely,', 'celos-admin' ) )
				. $p( __( 'Your name', 'celos-admin' ) )
				. '</div><!-- /wp:group -->',
		)
	);

	// A dated diary entry with a photo beside the text.
	register_block_pattern(
		'celos-admin/diary-entry',
		array(
			'title'       => __( 'Diary entry with photo', 'celos-admin' ),
			'description' => __( 'A dated heading, a photo on the right and the day\'s news.', 'celos-admin' ),
			'categories'  => array( 'celos', 'text' ),
			'keywords'    => array( 'diary', 'date', 'news', 'photo', 'entry' ),
			'postTypes'   => array( 'page', 'post' ),
			'content'     => '<!-- wp:heading {"level":3} --><h3 class="wp-block-heading">' . esc_html( $today ) . '</h3><!-- /wp:heading -->'
				. '<!-- wp:image ' . wp_json_encode( array_filter( array( 'align' => 'right', 'sizeSlug' => 'medium', 'linkDestination' => 'none', 'className' => trim( $frame_cls ) ) ) ) . ' --><figure class="wp-block-image alignright size-medium' . $frame_cls . '"><img alt=""/><figcaption class="wp-element-caption">' . esc_html__( 'What the photo shows', 'celos-admin' ) . '</figcaption></figure><!-- /wp:image -->'
				. $p( __( 'What happened today. Replace the date above if this is about another day.', 'celos-admin' ) )
				. '<!-- wp:separator {"className":"is-style-wide"} --><hr class="wp-block-separator has-alpha-channel-opacity is-style-wide"/><!-- /wp:separator -->',
		)
	);

	// A photo with a caption.
	register_block_pattern(
		'celos-admin/photo-caption',
		array(
			'title'       => __( 'Photo with caption', 'celos-admin' ),
			'description' => __( 'A large photo with a caption underneath.', 'celos-admin' ),
			'categories'  => array( 'celos', 'media' ),
			'keywords'    => array( 'photo', 'picture', 'image', 'caption' ),
			'postTypes'   => array( 'page', 'post' ),
			'content'     => '<!-- wp:image {"sizeSlug":"large","linkDestination":"none"} --><figure class="wp-block-image size-large"><img alt=""/><figcaption class="wp-element-caption">' . esc_html__( 'Say what is in the photo, and who took it.', 'celos-admin' ) . '</figcaption></figure><!-- /wp:image -->',
		)
	);
}
add_action( 'init', __NAMESPACE__ . '\register_patterns', 20 );
