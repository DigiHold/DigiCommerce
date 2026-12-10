<?php
/**
 * DigiCommerce Product Features Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product Features Block Class
 */
class DigiCommerce_Product_Features_Block {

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
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/product-features',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: the features of the product, a name and a value per ruled line.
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

		$features = get_post_meta( $product_id, 'digi_features', true );
		if ( empty( $features ) || ! is_array( $features ) ) {
			return '';
		}

		$show_title = isset( $attributes['showTitle'] ) ? (bool) $attributes['showTitle'] : true;
		$title      = isset( $attributes['title'] ) && '' !== trim( (string) $attributes['title'] ) ? $attributes['title'] : __( 'What you get', 'digicommerce' );
		$classes    = array( 'dc', 'dc-product-facts' );
		if ( isset( $attributes['showBorders'] ) && ! $attributes['showBorders'] ) {
			$classes[] = 'is-plain';
		}
		if ( ! empty( $attributes['alternateRows'] ) ) {
			$classes[] = 'is-striped';
		}

		$list = self::features_html( $features );
		if ( '' === $list ) {
			return '';
		}

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		$html  = '<section class="dc-section">';
		$html .= $show_title ? '<h2 class="digicommerce-product-features__title">' . esc_html( $title ) . '</h2>' : '';
		$html .= $list . '</section>';

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => implode( ' ', $classes ) ) ),
			$html
		);
	}

	/**
	 * The features as a list of facts.
	 *
	 * @param array $features Product features, each with a name and a text.
	 * @return string HTML, empty when no feature has a name.
	 */
	public static function features_html( $features ) {
		$rows = '';
		foreach ( (array) $features as $feature ) {
			if ( empty( $feature['name'] ) ) {
				continue;
			}
			$rows .= '<dt>' . esc_html( $feature['name'] ) . '</dt><dd>' . esc_html( $feature['text'] ?? '' ) . '</dd>';
		}
		return '' === $rows ? '' : '<dl class="dc-facts">' . $rows . '</dl>';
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
DigiCommerce_Product_Features_Block::init();
