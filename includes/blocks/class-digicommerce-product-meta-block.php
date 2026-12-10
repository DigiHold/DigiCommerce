<?php
/**
 * DigiCommerce Product Meta Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product Meta Block Class
 */
class DigiCommerce_Product_Meta_Block {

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
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/product-meta',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: the categories and tags of the product as facts, on one line, or as the trail above the product.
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

		$show_categories = isset( $attributes['showCategories'] ) ? (bool) $attributes['showCategories'] : true;
		$show_tags       = isset( $attributes['showTags'] ) ? (bool) $attributes['showTags'] : true;
		$layout          = isset( $attributes['layout'] ) ? $attributes['layout'] : 'stacked';
		$separator       = isset( $attributes['separator'] ) ? (string) $attributes['separator'] : ', ';

		if ( 'crumbs' === $layout ) {
			$html = self::crumbs_html( $product_id );
		} else {
			$rows = self::facts_rows( $product_id, $show_categories, $show_tags, $separator );
			$html = '' === $rows ? '' : '<dl class="' . ( 'inline' === $layout ? 'dc-meta-inline' : 'dc-facts' ) . '">' . $rows . '</dl>';
		}
		if ( '' === $html ) {
			return '';
		}

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		return sprintf(
			'<div %s>%s</div>',
			get_block_wrapper_attributes( array( 'class' => 'dc digicommerce-meta-layout-' . sanitize_html_class( $layout ) ) ),
			$html
		);
	}

	/**
	 * Category and tags of a product as rows of facts.
	 *
	 * @param int    $product_id      Product ID.
	 * @param bool   $show_categories Show the categories.
	 * @param bool   $show_tags       Show the tags.
	 * @param string $separator       Between two terms.
	 * @return string HTML of dt and dd pairs, empty when the product has none.
	 */
	public static function facts_rows( $product_id, $show_categories = true, $show_tags = true, $separator = ', ' ) {
		$rows   = '';
		$groups = array();
		if ( $show_categories ) {
			$groups['digi_product_cat'] = __( 'Category', 'digicommerce' );
		}
		if ( $show_tags ) {
			$groups['digi_product_tag'] = __( 'Tags', 'digicommerce' );
		}
		foreach ( $groups as $taxonomy => $label ) {
			$terms = get_the_terms( $product_id, $taxonomy );
			if ( ! $terms || is_wp_error( $terms ) ) {
				continue;
			}
			$links = array();
			foreach ( $terms as $term ) {
				$links[] = sprintf( '<a href="%s">%s</a>', esc_url( get_term_link( $term ) ), esc_html( $term->name ) );
			}
			$rows .= '<dt>' . esc_html( $label ) . '</dt><dd>' . implode( esc_html( $separator ), $links ) . '</dd>';
		}
		return $rows;
	}

	/**
	 * Trail above a product: the shop, then its first category.
	 *
	 * @param int $product_id Product ID.
	 * @return string HTML.
	 */
	public static function crumbs_html( $product_id ) {
		$shop = get_post_type_archive_link( 'digi_product' );
		$html = $shop ? '<a href="' . esc_url( $shop ) . '">' . esc_html__( 'Shop', 'digicommerce' ) . '</a>' : esc_html__( 'Shop', 'digicommerce' );
		$cats = get_the_terms( $product_id, 'digi_product_cat' );
		if ( $cats && ! is_wp_error( $cats ) ) {
			$cat   = reset( $cats );
			$html .= ' / <a href="' . esc_url( get_term_link( $cat ) ) . '">' . esc_html( $cat->name ) . '</a>';
		}
		return '<nav class="dc-crumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'digicommerce' ) . '"><p>' . $html . '</p></nav>';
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
DigiCommerce_Product_Meta_Block::init();
