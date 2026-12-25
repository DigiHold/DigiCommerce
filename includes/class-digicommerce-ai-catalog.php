<?php
/**
 * Catalog readable by AI search: Product data on product pages, products in llms.txt, and a JSON feed of the products.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Product data is on by default; llms.txt and the feed stay off until the shop turns them on.
 */
class DigiCommerce_AI_Catalog {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'product_schema' ), 30 );
		add_filter( 'digiagent_llms_txt_lines', array( __CLASS__, 'llms_lines' ) );
		add_action( 'parse_request', array( __CLASS__, 'serve_llms_txt' ), 0 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/**
	 * Prints the Product data of a product page, unless the shop turned it off or an SEO plugin already prints it.
	 */
	public static function product_schema() {
		if ( ! is_singular( 'digi_product' ) || ! DigiCommerce()->get_option( 'product_schema', true ) || self::seo_plugin_prints_product( get_the_ID() ) ) {
			return;
		}

		$product = self::product( get_post() );
		$offer   = array(
			'@type'         => 'Offer',
			'price'         => self::price_text( $product['price'] ),
			'priceCurrency' => $product['currency'],
			'availability'  => 'https://schema.org/InStock',
			'url'           => $product['url'],
			'seller'        => array(
				'@type' => 'Organization',
				'name'  => $product['seller'],
			),
		);
		if ( $product['name_your_price'] ) {
			// The buyer names the price: what is shown is the least it costs.
			$offer['priceSpecification'] = array(
				'@type'         => 'UnitPriceSpecification',
				'minPrice'      => self::price_text( $product['price'] ),
				'price'         => self::price_text( $product['suggested'] ),
				'priceCurrency' => $product['currency'],
			);
		}
		if ( $product['subscription'] ) {
			// A subscription price is per billing period.
			$offer['priceSpecification'] = array(
				'@type'           => 'UnitPriceSpecification',
				'price'           => self::price_text( $product['price'] ),
				'priceCurrency'   => $product['currency'],
				'billingDuration' => array(
					'day'   => 'P1D',
					'week'  => 'P1W',
					'month' => 'P1M',
					'year'  => 'P1Y',
				)[ $product['subscription'] ] ?? 'P1M',
			);
		}
		if ( null !== $product['high_price'] ) {
			$offer = array(
				'@type'         => 'AggregateOffer',
				'lowPrice'      => self::price_text( $product['price'] ),
				'highPrice'     => self::price_text( $product['high_price'] ),
				'offerCount'    => $product['options'],
				'priceCurrency' => $product['currency'],
				'availability'  => 'https://schema.org/InStock',
				'url'           => $product['url'],
				'seller'        => $offer['seller'],
			);
		}

		$schema = array_filter(
			array(
				'@context'    => 'https://schema.org',
				'@type'       => 'Product',
				'name'        => $product['name'],
				'description' => $product['description'],
				'image'       => $product['image'],
				'url'         => $product['url'],
				'sku'         => (string) $product['id'],
				'brand'       => array(
					'@type' => 'Brand',
					'name'  => $product['seller'],
				),
				'offers'      => $offer,
			)
		);

		/**
		 * Product data of a product page. DigiCommerce Pro adds the rating of its reviews.
		 *
		 * @param array $schema  Schema.org Product.
		 * @param int   $post_id Product ID.
		 */
		$schema = apply_filters( 'digicommerce_product_schema', $schema, $product['id'] );
		if ( empty( $schema ) ) {
			return;
		}

		printf( "<script type=\"application/ld+json\">%s</script>\n", wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP ) );
	}

	/**
	 * Whether an SEO plugin already prints Product data for this page.
	 *
	 * @param int $post_id Product ID.
	 * @return bool
	 */
	private static function seo_plugin_prints_product( $post_id ) {
		$taken = metadata_exists( 'post', $post_id, 'rank_math_schema_Product' );

		/**
		 * Whether another plugin prints the Product data of this product, so DigiCommerce does not print it twice.
		 *
		 * @param bool $taken   Found by DigiCommerce.
		 * @param int  $post_id Product ID.
		 */
		return (bool) apply_filters( 'digicommerce_product_schema_taken', $taken, $post_id );
	}

	/**
	 * Adds the products to the llms.txt of DigiAgent.
	 *
	 * @param array $lines Markdown lines.
	 * @return array
	 */
	public static function llms_lines( $lines ) {
		return DigiCommerce()->get_option( 'ai_catalog' ) ? array_merge( (array) $lines, array( '' ), self::llms_products() ) : $lines;
	}

	/**
	 * Serves /llms.txt with the products, when the shop turned the catalog on and nothing else answers that address.
	 */
	public static function serve_llms_txt() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( (string) wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) !== $path || ! DigiCommerce()->get_option( 'ai_catalog' ) || self::llms_txt_taken() ) {
			return;
		}

		$lines = array( '# ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ), '' );
		$about = wp_specialchars_decode( (string) get_bloginfo( 'description' ), ENT_QUOTES );
		if ( '' !== $about ) {
			$lines[] = '> ' . $about;
			$lines[] = '';
		}

		status_header( 200 );
		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'X-Content-Type-Options: nosniff' );
		echo wp_strip_all_tags( implode( "\n", array_merge( $lines, self::llms_products() ) ) . "\n" ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain text with nosniff; HTML escaping would corrupt the Markdown.
		exit;
	}

	/**
	 * Whether DigiAgent SEO serves its own /llms.txt; an older DigiAgent without the check always did.
	 *
	 * @return bool
	 */
	private static function digiagent_llms_txt_on() {
		if ( ! class_exists( 'DigiAgent\Geo\LlmsTxt' ) ) {
			return false;
		}
		return ! is_callable( array( 'DigiAgent\Geo\LlmsTxt', 'active' ) ) || \DigiAgent\Geo\LlmsTxt::active();
	}

	/**
	 * Whether a real file, DigiAgent or an SEO plugin already answers /llms.txt.
	 *
	 * @return bool
	 */
	private static function llms_txt_taken() {
		$taken = file_exists( ABSPATH . 'llms.txt' )
			|| self::digiagent_llms_txt_on()
			|| function_exists( 'aioseo' )
			|| ( defined( 'WPSEO_VERSION' ) && ! empty( get_option( 'wpseo', array() )['enable_llms_txt'] ) )
			|| ( class_exists( 'RankMath\Helper' ) && method_exists( 'RankMath\Helper', 'is_module_active' ) && \RankMath\Helper::is_module_active( 'llms-txt' ) );

		/**
		 * Whether another plugin answers /llms.txt, so DigiCommerce leaves it alone.
		 *
		 * @param bool $taken Found by DigiCommerce.
		 */
		return (bool) apply_filters( 'digicommerce_llms_txt_taken', $taken );
	}

	/**
	 * The Products section of llms.txt.
	 *
	 * @return string[]
	 */
	private static function llms_products() {
		$lines = array( '## Products', '' );
		foreach ( self::products( 50 ) as $product ) {
			$price   = null === $product['high_price'] ? self::price_text( $product['price'] ) : self::price_text( $product['price'] ) . ' to ' . self::price_text( $product['high_price'] );
			$price   = $product['name_your_price'] ? self::price_text( $product['price'] ) . ' or more, buyer names the price' : $price;
			$lines[] = '- [' . $product['name'] . '](' . $product['url'] . '): ' . $price . ' ' . $product['currency'] . ( $product['subscription'] ? ' per ' . $product['subscription'] : '' ) . ( '' !== $product['description'] ? '. ' . $product['description'] : '' );
		}
		return $lines;
	}

	/**
	 * Registers the product feed.
	 */
	public static function routes() {
		register_rest_route(
			'digicommerce/v1',
			'/products',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'feed' ),
				'permission_callback' => static function () {
					return (bool) DigiCommerce()->get_option( 'ai_catalog' );
				},
			)
		);
	}

	/**
	 * JSON feed of the published products, the facts any visitor reads on the product pages.
	 *
	 * @return WP_REST_Response
	 */
	public static function feed() {
		$response = new WP_REST_Response(
			array(
				'store'    => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
				'url'      => home_url( '/' ),
				'currency' => DigiCommerce()->get_option( 'currency', 'USD' ),
				'products' => self::products( 500 ),
			)
		);
		$response->header( 'Cache-Control', 'public, max-age=3600' );
		return $response;
	}

	/**
	 * Published products, newest first.
	 *
	 * @param int $limit Most products returned.
	 * @return array[]
	 */
	private static function products( $limit ) {
		$posts = get_posts(
			array(
				'post_type'      => 'digi_product',
				'post_status'    => 'publish',
				'posts_per_page' => $limit,
				'has_password'   => false,
			)
		);
		return array_map( array( __CLASS__, 'product' ), $posts );
	}

	/**
	 * Public facts of a product.
	 *
	 * @param WP_Post $post Product.
	 * @return array id, name, description, url, image, price, high_price, options, currency, seller, subscription, name_your_price, suggested.
	 */
	private static function product( $post ) {
		$checkout = DigiCommerce_Checkout::instance();
		$named    = null;
		$prices   = array();
		$options  = 0;
		$period   = '';

		if ( 'variations' === get_post_meta( $post->ID, 'digi_price_mode', true ) ) {
			foreach ( (array) get_post_meta( $post->ID, 'digi_price_variations', true ) as $variation ) {
				if ( ! isset( $variation['name'] ) ) {
					continue;
				}
				$prices[] = (float) $checkout->get_product_price( $post->ID, $variation['name'] );
				++$options;
				$period = ! empty( $variation['subscription_enabled'] ) && '' === $period ? (string) ( $variation['subscription_period'] ?? 'month' ) : $period;
			}
		} else {
			$named    = $checkout->chosen_price( $post->ID );
			$prices[] = $named ? (float) $named['min'] : (float) $checkout->get_product_price( $post->ID );
		}
		$prices = $prices ? $prices : array( 0.0 );

		$description = (string) get_post_meta( $post->ID, 'digi_product_description', true );
		$description = '' !== $description ? $description : ( '' !== $post->post_excerpt ? $post->post_excerpt : $post->post_content );
		$description = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( strip_shortcodes( $description ) ) ) );

		return array(
			'id'           => (int) $post->ID,
			'name'         => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
			'description'  => wp_html_excerpt( $description, 300, '…' ),
			'url'          => get_permalink( $post ),
			'image'        => (string) get_the_post_thumbnail_url( $post, 'large' ),
			'price'        => min( $prices ),
			'high_price'   => count( array_unique( $prices ) ) > 1 ? max( $prices ) : null,
			'options'      => $options,
			'subscription' => '' !== $period ? $period : null,
			// The buyer names the price: price is the minimum, suggested the amount offered first.
			'name_your_price' => ! empty( $named ),
			'suggested'       => ! empty( $named ) ? (float) $named['suggested'] : null,
			'currency'     => DigiCommerce()->get_option( 'currency', 'USD' ),
			'seller'       => (string) ( DigiCommerce()->get_option( 'business_name' ) ? DigiCommerce()->get_option( 'business_name' ) : wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ) ),
		);
	}

	/**
	 * A price as schema.org and llms.txt write it.
	 *
	 * @param float $price Price.
	 * @return string
	 */
	private static function price_text( $price ) {
		return number_format( (float) $price, 2, '.', '' );
	}
}

DigiCommerce_AI_Catalog::init();
