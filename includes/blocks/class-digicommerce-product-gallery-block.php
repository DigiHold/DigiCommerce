<?php
/**
 * DigiCommerce Product Gallery Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product Gallery Block Class
 */
class DigiCommerce_Product_Gallery_Block {

	/**
	 * Initialize the block
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the block
	 */
	public static function register_block() {
		// Register using block.json from assets/blocks folder
		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/product-gallery',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content Block content.
	 * @param WP_Block $block Block instance.
	 * @return string Rendered block.
	 */
	public static function render_block( $attributes, $content, $block ) {
		$product_id = self::get_current_product_id( $block );
		if ( ! $product_id ) {
			return '';
		}

		$gallery = self::gallery_html(
			$product_id,
			array(
				'thumbnails' => isset( $attributes['showThumbnails'] ) ? (bool) $attributes['showThumbnails'] : true,
				'position'   => isset( $attributes['thumbnailsPosition'] ) ? $attributes['thumbnailsPosition'] : 'bottom',
				'lightbox'   => isset( $attributes['enableLightbox'] ) ? (bool) $attributes['enableLightbox'] : true,
			)
		);
		if ( '' === $gallery ) {
			return '';
		}

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'dc product-gallery' ) ) . '>' . $gallery . '</div>';
	}

	/**
	 * Get gallery data for a product: the featured image first, then the gallery.
	 *
	 * @param int $product_id Product ID.
	 * @return array Gallery images data.
	 */
	public static function get_gallery_data( $product_id ) {
		$ids = array();
		if ( has_post_thumbnail( $product_id ) ) {
			$ids[] = (int) get_post_thumbnail_id( $product_id );
		}
		$gallery = get_post_meta( $product_id, 'digi_gallery', true );
		if ( ! empty( $gallery ) && is_array( $gallery ) ) {
			foreach ( $gallery as $image ) {
				if ( ! empty( $image['id'] ) ) {
					$ids[] = (int) $image['id'];
				}
			}
		}

		$images = array();
		foreach ( $ids as $image_id ) {
			$full = wp_get_attachment_image_url( $image_id, 'full' );
			if ( ! $full ) {
				continue;
			}
			$meta     = wp_get_attachment_metadata( $image_id );
			$images[] = array(
				'id'    => $image_id,
				'src'   => $full,
				'large' => wp_get_attachment_image_url( $image_id, 'large' ),
				'thumb' => wp_get_attachment_image_url( $image_id, 'medium' ),
				'w'     => $meta['width'] ?? 800,
				'h'     => $meta['height'] ?? 600,
				'alt'   => (string) get_post_meta( $image_id, '_wp_attachment_image_alt', true ),
			);
		}

		return $images;
	}

	/**
	 * The images of a product: one large image, the thumbnails under it switch it, a click on it opens the lightbox.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $args       thumbnails: show them, position: top or bottom, lightbox: open the large image in it.
	 * @return string HTML, empty when the product has no image.
	 */
	public static function gallery_html( $product_id, $args = array() ) {
		$args   = wp_parse_args(
			$args,
			array(
				'thumbnails' => true,
				'position'   => 'bottom',
				'lightbox'   => true,
			)
		);
		$images = self::get_gallery_data( $product_id );
		if ( empty( $images ) ) {
			return '';
		}

		$title = get_the_title( $product_id );
		$first = $images[0];
		$alt   = '' !== $first['alt'] ? $first['alt'] : $title;
		$img   = sprintf(
			// The inline size keeps the image inside the page when the shop turns its styling off.
			'<img class="dc-gallery-main" src="%s" width="%d" height="%d" alt="%s" style="max-width:100%%;height:auto">',
			esc_url( $first['large'] ),
			(int) $first['w'],
			(int) $first['h'],
			esc_attr( $alt )
		);

		$classes = 'dc-gallery' . ( 'top' === $args['position'] ? ' is-thumbs-top' : '' );
		$html    = '<div class="' . esc_attr( $classes ) . '" data-dc-gallery>';
		if ( $args['lightbox'] ) {
			$html .= sprintf(
				'<a class="dc-gallery-frame" href="%1$s" data-pswp-width="%2$d" data-pswp-height="%3$d" aria-label="%4$s">%5$s</a>',
				esc_url( $first['src'] ),
				(int) $first['w'],
				(int) $first['h'],
				esc_attr__( 'Open the image in full size', 'digicommerce' ),
				$img
			);
		} else {
			$html .= '<div class="dc-gallery-frame">' . $img . '</div>';
		}

		if ( $args['thumbnails'] && count( $images ) > 1 ) {
			$html .= '<ul class="dc-gallery-thumbs">';
			foreach ( $images as $index => $image ) {
				$label = sprintf(
					/* translators: 1: number of the image, 2: number of images */
					__( 'Show image %1$d of %2$d', 'digicommerce' ),
					$index + 1,
					count( $images )
				);
				$html .= sprintf(
					'<li><button type="button" aria-label="%1$s" data-large="%2$s" data-full="%3$s" data-width="%4$d" data-height="%5$d" data-alt="%6$s"%7$s><img src="%8$s" alt="" loading="lazy" style="max-width:100%%;height:auto"></button></li>',
					esc_attr( $label ),
					esc_url( $image['large'] ),
					esc_url( $image['src'] ),
					(int) $image['w'],
					(int) $image['h'],
					esc_attr( '' !== $image['alt'] ? $image['alt'] : $title ),
					0 === $index ? ' aria-current="true"' : '',
					esc_url( $image['thumb'] )
				);
			}
			$html .= '</ul>';
		}

		return $html . '</div>';
	}

	/**
	 * Get current product ID from context
	 *
	 * @param WP_Block $block Block instance.
	 * @return int Product ID or 0 if not found.
	 */
	private static function get_current_product_id( $block = null ) {
		// Try block context first
		if ( $block && isset( $block->context['postId'] ) ) {
			$context_post_id = absint( $block->context['postId'] );
			if ( get_post_type( $context_post_id ) === 'digi_product' ) {
				return $context_post_id;
			}
		}

		// Try global post
		global $post;
		if ( is_singular( 'digi_product' ) && $post ) {
			return $post->ID;
		}

		return 0;
	}
}

// Initialize the block
DigiCommerce_Product_Gallery_Block::init();
