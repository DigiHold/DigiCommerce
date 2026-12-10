<?php
/**
 * DigiCommerce Products Sorting Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Products Sorting Block Class
 */
class DigiCommerce_Products_Sorting_Block {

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
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/products-sorting',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: a field that orders the products, sent as soon as it changes.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content Block content.
	 * @param WP_Block $block Block instance.
	 * @return string Rendered block.
	 */
	public static function render_block( $attributes, $content, $block ) {
		$show_label = isset( $attributes['showLabel'] ) ? (bool) $attributes['showLabel'] : true;
		$label_text = isset( $attributes['labelText'] ) && '' !== trim( (string) $attributes['labelText'] ) ? rtrim( trim( $attributes['labelText'] ), ':' ) : __( 'Sort by', 'digicommerce' );

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'dc' ) ) . '>' . self::form_html( $show_label ? $label_text : '', $label_text ) . '</div>';
	}

	/**
	 * Sorting options, by the value of the orderby query argument.
	 *
	 * @return array
	 */
	public static function options() {
		return array(
			'date'       => __( 'Latest', 'digicommerce' ),
			'date-asc'   => __( 'Oldest', 'digicommerce' ),
			'title'      => __( 'Name, A to Z', 'digicommerce' ),
			'title-desc' => __( 'Name, Z to A', 'digicommerce' ),
			'price'      => __( 'Price, low to high', 'digicommerce' ),
			'price-desc' => __( 'Price, high to low', 'digicommerce' ),
		);
	}

	/**
	 * The sorting form, which keeps the other query arguments of the page.
	 *
	 * @param string $label      Visible label, none when empty.
	 * @param string $aria_label Label read by screen readers when none shows.
	 * @return string HTML.
	 */
	public static function form_html( $label = '', $aria_label = '' ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading the order of a public listing.
		$current = isset( $_GET['orderby'] ) ? sanitize_text_field( wp_unslash( $_GET['orderby'] ) ) : 'date';
		$base    = get_permalink();
		if ( is_post_type_archive( 'digi_product' ) ) {
			$base = get_post_type_archive_link( 'digi_product' );
		} elseif ( is_tax() ) {
			$base = get_term_link( get_queried_object() );
		}

		$hidden = '';
		foreach ( wp_unslash( $_GET ) as $key => $value ) {
			if ( 'orderby' === $key || 'paged' === $key ) {
				continue;
			}
			foreach ( (array) $value as $one ) {
				if ( is_scalar( $one ) ) {
					$hidden .= '<input type="hidden" name="' . esc_attr( is_array( $value ) ? $key . '[]' : $key ) . '" value="' . esc_attr( $one ) . '">';
				}
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$options = '';
		foreach ( self::options() as $value => $text ) {
			$options .= '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>';
		}

		$id    = wp_unique_id( 'digicommerce-orderby-' );
		$label = '' !== $label
			? '<label for="' . esc_attr( $id ) . '" class="digicommerce-products-sorting__label">' . esc_html( $label ) . '</label>'
			: '';
		$aria  = '' === $label ? ' aria-label="' . esc_attr( '' !== $aria_label ? $aria_label : __( 'Sort by', 'digicommerce' ) ) . '"' : '';

		return '<form class="dc-field dc-sort digicommerce-products-sorting__form" method="get" action="' . esc_url( is_wp_error( $base ) ? '' : $base ) . '">'
			. $hidden . $label
			. '<select name="orderby" id="' . esc_attr( $id ) . '" class="digicommerce-products-sorting__select"' . $aria . '>' . $options . '</select>'
			. '<noscript><button type="submit" class="dc-button-secondary">' . esc_html__( 'Sort', 'digicommerce' ) . '</button></noscript>'
			. '</form>';
	}
}

// Initialize the block
DigiCommerce_Products_Sorting_Block::init();
