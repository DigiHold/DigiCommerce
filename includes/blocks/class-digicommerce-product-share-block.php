<?php
/**
 * DigiCommerce Product Share Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product Share Block Class
 */
class DigiCommerce_Product_Share_Block {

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
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/product-share',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: one quiet line of share links.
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

		$show_title = isset( $attributes['showTitle'] ) ? (bool) $attributes['showTitle'] : true;
		$title      = isset( $attributes['title'] ) && '' !== trim( (string) $attributes['title'] ) ? $attributes['title'] : __( 'Share', 'digicommerce' );
		$platforms  = isset( $attributes['platforms'] ) && is_array( $attributes['platforms'] ) ? $attributes['platforms'] : array( 'facebook', 'twitter', 'pinterest', 'email' );

		$line = self::share_html( $product_id, $platforms, $show_title ? $title : '' );
		if ( '' === $line ) {
			return '';
		}

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'dc' ) ) . '>' . $line . '</div>';
	}

	/**
	 * The share line of a product.
	 *
	 * @param int    $product_id Product ID.
	 * @param array  $platforms  Platforms, in order: facebook, twitter, pinterest, linkedin, email.
	 * @param string $title      Words before the links, none when empty.
	 * @return string HTML.
	 */
	public static function share_html( $product_id, $platforms = array( 'facebook', 'twitter', 'pinterest', 'email' ), $title = '' ) {
		$url   = get_permalink( $product_id );
		$name  = get_the_title( $product_id );
		$image = (string) get_the_post_thumbnail_url( $product_id, 'large' );
		$data  = array(
			'facebook'  => array( 'https://www.facebook.com/sharer/sharer.php?u=' . rawurlencode( $url ), __( 'Facebook', 'digicommerce' ) ),
			'twitter'   => array( 'https://twitter.com/intent/tweet?url=' . rawurlencode( $url ) . '&text=' . rawurlencode( $name ), __( 'X', 'digicommerce' ) ),
			'pinterest' => array( 'https://pinterest.com/pin/create/button/?url=' . rawurlencode( $url ) . '&media=' . rawurlencode( $image ) . '&description=' . rawurlencode( $name ), __( 'Pinterest', 'digicommerce' ) ),
			'linkedin'  => array( 'https://www.linkedin.com/sharing/share-offsite/?url=' . rawurlencode( $url ), __( 'LinkedIn', 'digicommerce' ) ),
			'email'     => array( 'mailto:?subject=' . rawurlencode( $name ) . '&body=' . rawurlencode( $url ), __( 'Email', 'digicommerce' ) ),
		);

		$links = '';
		foreach ( $platforms as $platform ) {
			if ( ! isset( $data[ $platform ] ) ) {
				continue;
			}
			$external = 'email' !== $platform;
			$links   .= sprintf(
				' <a href="%1$s" class="share-link digicommerce-share-%2$s" data-platform="%2$s"%3$s>%4$s</a>',
				esc_url( $data[ $platform ][0], $external ? null : array( 'mailto' ) ),
				esc_attr( $platform ),
				$external ? ' target="_blank" rel="noopener noreferrer"' : '',
				esc_html( $data[ $platform ][1] )
			);
		}
		if ( '' === $links ) {
			return '';
		}

		return '<p class="dc-share">' . ( '' !== $title ? '<span>' . esc_html( $title ) . '</span>' : '' ) . $links . '</p>';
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
DigiCommerce_Product_Share_Block::init();
