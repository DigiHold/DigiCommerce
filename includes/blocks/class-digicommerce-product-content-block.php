<?php
/**
 * DigiCommerce Product Content Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product Content Block Class
 */
class DigiCommerce_Product_Content_Block {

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
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/product-content',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: the long description of the product, under its title.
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

		$product_post = get_post( $product_id );
		$output       = '';

		if ( $product_post && '' !== trim( $product_post->post_content ) ) {
			$show_title = isset( $attributes['showTitle'] ) ? (bool) $attributes['showTitle'] : false;
			$title      = isset( $attributes['title'] ) && '' !== trim( (string) $attributes['title'] ) ? $attributes['title'] : __( 'About this product', 'digicommerce' );

			// The content filters run on this product, not on the post of the page around the block.
			$processed = apply_filters( 'the_content', $product_post->post_content );

			$output .= '<section class="dc-section">';
			if ( $show_title ) {
				$output .= '<h2 class="digicommerce-product-content__title">' . esc_html( $title ) . '</h2>';
			}
			$output .= '<div class="dc-prose digicommerce-product-content__body">' . $processed . '</div>';
			$output .= '</section>';
		}

		// The reviews follow the block, not inside it, so the page can give them the whole width.
		$after = self::after_product( $product_id );
		if ( '' === $output ) {
			return $after;
		}

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'dc' ) ),
			$output
		) . $after;
	}

	/**
	 * What add-ons print after a product page (the reviews), in block themes where no PHP template fires the hook.
	 * Once per page, for the product of the page only.
	 *
	 * @param int $product_id Product ID.
	 * @return string HTML.
	 */
	private static function after_product( $product_id ) {
		static $done = false;
		if ( $done || ! function_exists( 'wp_is_block_theme' ) || ! wp_is_block_theme() || ! is_singular( 'digi_product' ) || (int) get_queried_object_id() !== (int) $product_id ) {
			return '';
		}
		$done = true;
		ob_start();
		do_action( 'digicommerce_after_single_product' );
		return (string) ob_get_clean();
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
DigiCommerce_Product_Content_Block::init();
