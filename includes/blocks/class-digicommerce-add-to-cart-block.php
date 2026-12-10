<?php
/**
 * DigiCommerce Add to Cart Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Add to Cart Block Class: the buy form of a product, and the price helpers its page shares with the price block and the templates.
 */
class DigiCommerce_Add_To_Cart_Block {

	/**
	 * Initialize the block
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the block, and the stylesheet of the buyer pages that the product blocks show in the editor.
	 */
	public static function register_block() {
		wp_register_style( 'digicommerce-shop-editor', DIGICOMMERCE_PLUGIN_URL . 'assets/css/shop.css', array(), DIGICOMMERCE_VERSION );

		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/add-to-cart',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Loads the stylesheet of the buyer pages where a product block or template shows, unless the shop turned styling off.
	 */
	public static function enqueue_shop_style() {
		static $waiting = false;
		if ( DigiCommerce()->get_option( 'disable_styling' ) || ! apply_filters( 'digicommerce_style', true ) ) {
			return;
		}
		$enqueue = static function () {
			wp_enqueue_style( 'digicommerce-shop', DIGICOMMERCE_PLUGIN_URL . 'assets/css/shop.css', array(), DIGICOMMERCE_VERSION );
		};
		// Before the head, wait for the plugin's own enqueue so the order of the stylesheets stays the same.
		if ( did_action( 'wp_enqueue_scripts' ) ) {
			$enqueue();
		} elseif ( ! $waiting ) {
			$waiting = true;
			add_action( 'wp_enqueue_scripts', $enqueue, 20 );
		}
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

		$form = self::form_html(
			$product_id,
			array(
				'button_text' => isset( $attributes['buttonText'] ) ? (string) $attributes['buttonText'] : '',
				'show_legend' => isset( $attributes['showVariationLabels'] ) ? (bool) $attributes['showVariationLabels'] : true,
			)
		);
		if ( '' === $form ) {
			return '';
		}

		self::enqueue_shop_style();

		// Outside the pages of the plugin, the form brings its own script and the few settings it reads.
		if ( ! DigiCommerce()->is_plugin_page() && ! wp_script_is( 'digicommerce-single-product', 'enqueued' ) ) {
			wp_enqueue_script( 'digicommerce-single-product', DIGICOMMERCE_PLUGIN_URL . 'assets/js/front/single-product.js', array(), DIGICOMMERCE_VERSION, true );
			wp_localize_script(
				'digicommerce-single-product',
				'digicommerceVars',
				array(
					'ajaxurl'        => admin_url( 'admin-ajax.php' ),
					'proVersion'     => class_exists( 'DigiCommerce_Pro' ),
					'enableSideCart' => (bool) DigiCommerce()->get_option( 'enable_side_cart', false ),
					'autoOpen'       => (bool) DigiCommerce()->get_option( 'side_cart_trigger', false ),
				)
			);
		}

		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'dc' ) ) . '>' . $form . '</div>';
	}

	/**
	 * A price as text, in the currency, separators and position of the shop settings.
	 *
	 * @param float $amount Amount.
	 * @return string
	 */
	public static function money( $amount ) {
		$number = number_format(
			(float) $amount,
			(int) DigiCommerce()->get_option( 'num_decimals', '2' ),
			(string) DigiCommerce()->get_option( 'decimal_sep', '.' ),
			(string) DigiCommerce()->get_option( 'thousand_sep', ',' )
		);
		$symbol = DigiCommerce_Product::instance()->get_currency_symbol( DigiCommerce()->get_option( 'currency', 'USD' ) );
		switch ( DigiCommerce()->get_option( 'currency_position', 'left' ) ) {
			case 'left_space':
				return $symbol . "\xc2\xa0" . $number;
			case 'right':
				return $number . $symbol;
			case 'right_space':
				return $number . "\xc2\xa0" . $symbol;
			default:
				return $symbol . $number;
		}
	}

	/**
	 * Every price a product sells at: one for a single price, one per option otherwise.
	 *
	 * @param int $product_id Product ID.
	 * @return array List of offers: index, name, price, regular, period, trial, fee, sites, default.
	 */
	public static function offers( $product_id ) {
		$pro    = class_exists( 'DigiCommerce_Pro' );
		$offers = array();

		if ( 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) ) {
			$variations = get_post_meta( $product_id, 'digi_price_variations', true );
			if ( ! is_array( $variations ) ) {
				return array();
			}
			foreach ( $variations as $index => $variation ) {
				if ( ! is_array( $variation ) || ! isset( $variation['name'], $variation['price'] ) ) {
					continue;
				}
				$regular  = (float) $variation['price'];
				$sale     = isset( $variation['salePrice'] ) ? (float) $variation['salePrice'] : 0.0;
				$offers[] = self::offer(
					array(
						'index'   => (int) $index,
						'id'      => (string) ( $variation['id'] ?? '' ),
						'name'    => (string) $variation['name'],
						'regular' => $regular,
						'sale'    => $sale,
						'sub'     => $pro && ! empty( $variation['subscription_enabled'] ),
						'period'  => $variation['subscription_period'] ?? 'month',
						'trial'   => $variation['subscription_free_trial'] ?? array(),
						'fee'     => $variation['subscription_signup_fee'] ?? 0,
						'sites'   => $pro && ! empty( $variation['license_enabled'] ) ? self::sites( $variation['license_limit'] ?? null ) : 0,
						'default' => ! empty( $variation['isDefault'] ),
					)
				);
			}
		} else {
			$regular = get_post_meta( $product_id, 'digi_price', true );
			if ( '' === $regular || null === $regular ) {
				return array();
			}
			$offers[] = self::offer(
				array(
					'index'   => -1,
					'id'      => '',
					'name'    => '',
					'regular' => (float) $regular,
					'sale'    => (float) get_post_meta( $product_id, 'digi_sale_price', true ),
					'sub'     => $pro && get_post_meta( $product_id, 'digi_subscription_enabled', true ),
					'period'  => get_post_meta( $product_id, 'digi_subscription_period', true ),
					'trial'   => get_post_meta( $product_id, 'digi_subscription_free_trial', true ),
					'fee'     => get_post_meta( $product_id, 'digi_subscription_signup_fee', true ),
					'sites'   => $pro && get_post_meta( $product_id, 'digi_license_enabled', true ) ? self::sites( get_post_meta( $product_id, 'digi_license_limit', true ) ) : 0,
					'default' => true,
				)
			);
		}

		// The option marked as default is the one chosen when the page opens, else the first one.
		$chosen = 0;
		foreach ( $offers as $position => $offer ) {
			if ( $offer['default'] ) {
				$chosen = $position;
				break;
			}
		}
		foreach ( $offers as $position => $offer ) {
			$offers[ $position ]['default'] = $position === $chosen;
		}

		return $offers;
	}

	/**
	 * Sites a license key of an offer works on: -1 when the limit is 0, unlimited; a limit never saved is one site.
	 *
	 * @param mixed $limit Saved limit.
	 * @return int
	 */
	private static function sites( $limit ) {
		if ( is_numeric( $limit ) && 0 === (int) $limit ) {
			return -1;
		}
		return max( 1, (int) ( is_numeric( $limit ) ? $limit : 1 ) );
	}

	/**
	 * One offer from raw price data, the sale kept only when it is lower than the price.
	 *
	 * @param array $raw Raw data.
	 * @return array
	 */
	private static function offer( $raw ) {
		$on_sale = $raw['sale'] > 0 && $raw['sale'] < $raw['regular'];
		$trial   = is_array( $raw['trial'] ) && (int) ( $raw['trial']['duration'] ?? 0 ) > 0 ? array(
			'duration' => (int) $raw['trial']['duration'],
			'period'   => in_array( $raw['trial']['period'] ?? 'days', array( 'days', 'weeks', 'months' ), true ) ? $raw['trial']['period'] : 'days',
		) : null;
		$period  = in_array( $raw['period'], array( 'day', 'week', 'month', 'year' ), true ) ? $raw['period'] : 'month';

		return array(
			'index'   => $raw['index'],
			'id'      => $raw['id'],
			'name'    => $raw['name'],
			'price'   => $on_sale ? $raw['sale'] : $raw['regular'],
			'regular' => $on_sale ? $raw['regular'] : 0.0,
			'period'  => $raw['sub'] ? $period : '',
			'trial'   => $raw['sub'] ? $trial : null,
			'fee'     => $raw['sub'] ? max( 0.0, (float) $raw['fee'] ) : 0.0,
			'sites'   => (int) $raw['sites'],
			'default' => (bool) $raw['default'],
		);
	}

	/**
	 * Words after an amount that renews: a day, a week, a month, a year.
	 *
	 * @param string $period Period.
	 * @return string
	 */
	private static function per( $period ) {
		$words = array(
			'day'   => __( 'a day', 'digicommerce' ),
			'week'  => __( 'a week', 'digicommerce' ),
			'month' => __( 'a month', 'digicommerce' ),
			'year'  => __( 'a year', 'digicommerce' ),
		);
		return $words[ $period ] ?? $words['month'];
	}

	/**
	 * Words for how often a subscription renews: every day, every week, every month, every year.
	 *
	 * @param string $period Period.
	 * @return string
	 */
	private static function every( $period ) {
		$words = array(
			'day'   => __( 'every day', 'digicommerce' ),
			'week'  => __( 'every week', 'digicommerce' ),
			'month' => __( 'every month', 'digicommerce' ),
			'year'  => __( 'every year', 'digicommerce' ),
		);
		return $words[ $period ] ?? $words['month'];
	}

	/**
	 * Length of a free trial: 7 days, 2 weeks, 1 month.
	 *
	 * @param array $trial Duration and period.
	 * @return string
	 */
	private static function trial_length( $trial ) {
		$count = (int) $trial['duration'];
		if ( 'weeks' === $trial['period'] ) {
			/* translators: %d: number of weeks */
			return sprintf( _n( '%d week', '%d weeks', $count, 'digicommerce' ), $count );
		}
		if ( 'months' === $trial['period'] ) {
			/* translators: %d: number of months */
			return sprintf( _n( '%d month', '%d months', $count, 'digicommerce' ), $count );
		}
		/* translators: %d: number of days */
		return sprintf( _n( '%d day', '%d days', $count, 'digicommerce' ), $count );
	}

	/**
	 * Inside of the large price for one offer: the amount, then what it pays for, the old price struck before it on a sale.
	 *
	 * @param array $offer Offer.
	 * @return string HTML.
	 */
	public static function hero_inner( $offer ) {
		$after = $offer['period'] ? self::per( $offer['period'] ) : __( 'paid once', 'digicommerce' );
		$was   = $offer['regular'] > 0 ? '<s>' . esc_html( self::money( $offer['regular'] ) ) . '</s> ' : '';
		return esc_html( self::money( $offer['price'] ) ) . '<small>' . $was . esc_html( $after ) . '</small>';
	}

	/**
	 * Line under a price choice: sites, renewal, trial or signup fee.
	 *
	 * @param array $offer Offer.
	 * @return string
	 */
	private static function terms( $offer ) {
		$parts = array();
		if ( $offer['sites'] > 0 ) {
			/* translators: %d: number of sites a license key works on */
			$parts[] = sprintf( _n( '%d site', '%d sites', $offer['sites'], 'digicommerce' ), $offer['sites'] );
		} elseif ( $offer['sites'] < 0 ) {
			$parts[] = __( 'unlimited sites', 'digicommerce' );
		}
		if ( $offer['period'] && $offer['trial'] ) {
			/* translators: 1: length of the free trial, like 14 days, 2: how often it renews, like every year */
			$parts[] = sprintf( __( '%1$s free, then %2$s', 'digicommerce' ), self::trial_length( $offer['trial'] ), self::every( $offer['period'] ) );
		} elseif ( $offer['period'] ) {
			/* translators: %s: how often it renews, like every year */
			$parts[] = sprintf( __( 'renews %s', 'digicommerce' ), self::every( $offer['period'] ) );
		} else {
			$parts[] = __( 'paid once', 'digicommerce' );
		}
		if ( $offer['fee'] > 0 ) {
			/* translators: %s: amount of the signup fee */
			$parts[] = sprintf( __( '%s signup fee', 'digicommerce' ), self::money( $offer['fee'] ) );
		}
		$text = implode( ', ', $parts );
		return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 ) : ucfirst( $text );
	}

	/**
	 * Words of the button for one offer.
	 *
	 * @param array  $offer  Offer.
	 * @param string $custom Text set on the block, if any.
	 * @return string
	 */
	private static function button( $offer, $custom = '' ) {
		if ( '' !== $custom ) {
			return $custom;
		}
		if ( $offer['trial'] ) {
			return __( 'Start the free trial', 'digicommerce' );
		}
		return $offer['index'] >= 0 ? __( 'Buy now', 'digicommerce' ) : __( 'Add to cart', 'digicommerce' );
	}

	/**
	 * Line under the button: what the buyer pays and when, or how the files arrive.
	 *
	 * @param array $offer     Offer.
	 * @param bool  $has_files Whether the product has files to download.
	 * @return string
	 */
	private static function after( $offer, $has_files ) {
		if ( ! $offer['period'] ) {
			return $has_files ? __( 'The download link arrives by email right after payment.', 'digicommerce' ) : '';
		}
		$price  = self::money( $offer['price'] );
		$per    = self::per( $offer['period'] );
		$cancel = __( 'Cancel any time from your account.', 'digicommerce' );
		if ( $offer['trial'] && $offer['fee'] > 0 ) {
			/* translators: 1: signup fee, 2: price, 3: a month or a year, 4: length of the free trial */
			$text = sprintf( __( '%1$s today, then %2$s %3$s after %4$s.', 'digicommerce' ), self::money( $offer['fee'] ), $price, $per, self::trial_length( $offer['trial'] ) );
		} elseif ( $offer['trial'] ) {
			/* translators: 1: length of the free trial, 2: price, 3: a month or a year */
			$text = sprintf( __( 'Nothing to pay for %1$s, then %2$s %3$s.', 'digicommerce' ), self::trial_length( $offer['trial'] ), $price, $per );
		} elseif ( $offer['fee'] > 0 ) {
			/* translators: 1: first payment with the signup fee, 2: price, 3: a month or a year */
			$text = sprintf( __( '%1$s today with the signup fee, then %2$s %3$s.', 'digicommerce' ), self::money( $offer['price'] + $offer['fee'] ), $price, $per );
		} else {
			/* translators: %s: how often it renews, like every year */
			$text = sprintf( __( 'Renews %s.', 'digicommerce' ), self::every( $offer['period'] ) );
		}
		return $text . ' ' . $cancel;
	}

	/**
	 * Legend above the choices: a license, a plan or an option, after what every choice gives.
	 *
	 * @param array $offers Offers.
	 * @return string
	 */
	private static function legend( $offers ) {
		$licenses = count( array_filter( array_column( $offers, 'sites' ) ) );
		$plans    = count( array_filter( array_column( $offers, 'period' ) ) );
		if ( count( $offers ) === $licenses ) {
			return __( 'Choose a license', 'digicommerce' );
		}
		if ( count( $offers ) === $plans ) {
			return __( 'Choose a plan', 'digicommerce' );
		}
		return __( 'Choose an option', 'digicommerce' );
	}

	/**
	 * The large price of a product page, which follows the option the buyer chooses.
	 *
	 * @param int  $product_id Product ID.
	 * @param bool $follow     Whether it follows the chosen option; otherwise the lowest price after From.
	 * @return string HTML, empty when the product has no price.
	 */
	public static function hero_html( $product_id, $follow = true ) {
		$checkout = DigiCommerce_Checkout::instance();
		$open     = '<p class="dc-price-hero" data-dc-hero="' . (int) $product_id . '">';

		if ( $checkout->is_free_for_email( $product_id ) ) {
			return $open . esc_html__( 'Free', 'digicommerce' ) . '<small>' . esc_html__( 'for your email', 'digicommerce' ) . '</small></p>';
		}

		$named = $checkout->chosen_price( $product_id );
		if ( $named ) {
			if ( $named['suggested'] <= 0 ) {
				return $open . esc_html__( 'Your price', 'digicommerce' ) . '</p>';
			}
			return $open . esc_html( self::money( $named['suggested'] ) ) . '<small>' . esc_html__( 'suggested', 'digicommerce' ) . '</small></p>';
		}

		$offers = self::offers( $product_id );
		if ( empty( $offers ) ) {
			return '';
		}
		if ( ! $follow && count( $offers ) > 1 ) {
			$lowest = $offers[0];
			foreach ( $offers as $offer ) {
				if ( $offer['price'] < $lowest['price'] ) {
					$lowest = $offer;
				}
			}
			return '<p class="dc-price-hero"><small class="dc-price-from">' . esc_html__( 'From', 'digicommerce' ) . '</small> ' . self::hero_inner( $lowest ) . '</p>';
		}
		foreach ( $offers as $offer ) {
			if ( $offer['default'] ) {
				if ( 0.0 === (float) $offer['price'] && ! $offer['period'] ) {
					return $open . esc_html__( 'Free', 'digicommerce' ) . '</p>';
				}
				return $open . self::hero_inner( $offer ) . '</p>';
			}
		}
		return '';
	}

	/**
	 * Short price of a product in a grid: From and the lowest price, what it pays for, the old price struck on a sale.
	 *
	 * @param int $product_id Product ID.
	 * @return string HTML.
	 */
	public static function tile_price_html( $product_id ) {
		$checkout = DigiCommerce_Checkout::instance();
		if ( $checkout->is_free_for_email( $product_id ) ) {
			return esc_html__( 'Free', 'digicommerce' );
		}
		$named = $checkout->chosen_price( $product_id );
		if ( $named ) {
			return $named['min'] > 0
				? '<span>' . esc_html__( 'From', 'digicommerce' ) . '</span> ' . esc_html( self::money( $named['min'] ) )
				: '<span>' . esc_html__( 'Your price', 'digicommerce' ) . '</span>';
		}
		$offers = self::offers( $product_id );
		if ( empty( $offers ) ) {
			return '';
		}
		$lowest = $offers[0];
		foreach ( $offers as $offer ) {
			if ( $offer['price'] < $lowest['price'] ) {
				$lowest = $offer;
			}
		}
		if ( 0.0 === (float) $lowest['price'] && ! $lowest['period'] && 1 === count( $offers ) ) {
			return esc_html__( 'Free', 'digicommerce' );
		}
		$html = count( $offers ) > 1 ? '<span>' . esc_html__( 'From', 'digicommerce' ) . '</span> ' : '';
		if ( $lowest['regular'] > 0 ) {
			$html .= '<s>' . esc_html( self::money( $lowest['regular'] ) ) . '</s>';
		}
		$html .= esc_html( self::money( $lowest['price'] ) );
		if ( $lowest['period'] ) {
			$html .= ' <span>' . esc_html( self::per( $lowest['period'] ) ) . '</span>';
		}
		return $html;
	}

	/**
	 * The buy form of a product: the price choices or the buyer's own price, the button and what follows a purchase.
	 * A product given for an email gets the email form instead.
	 *
	 * @param int   $product_id Product ID.
	 * @param array $args       button_text: words of the button, show_legend: whether the legend of the choices shows.
	 * @return string HTML, empty when the product cannot be bought.
	 */
	public static function form_html( $product_id, $args = array() ) {
		$args    = wp_parse_args(
			$args,
			array(
				'button_text' => '',
				'show_legend' => true,
			)
		);
		$product = DigiCommerce_Product::instance();

		$free_form = $product->free_for_email_form( $product_id );
		if ( '' !== $free_form ) {
			return $free_form;
		}

		$named  = DigiCommerce_Checkout::instance()->chosen_price( $product_id );
		$offers = $named ? array() : self::offers( $product_id );
		if ( ! $named && empty( $offers ) ) {
			return '';
		}

		$files     = get_post_meta( $product_id, 'digi_files', true );
		$has_files = ! empty( $files ) && is_array( $files );
		$several   = count( $offers ) > 1 || ( isset( $offers[0] ) && $offers[0]['index'] >= 0 );
		$chosen    = null;
		foreach ( $offers as $offer ) {
			if ( $offer['default'] ) {
				$chosen = $offer;
			}
		}

		$html  = '<form class="dc-buy-form digicommerce-add-to-cart" method="post" action=""';
		$html .= ' data-added="' . esc_attr__( 'Added to your cart.', 'digicommerce' ) . '"';
		$html .= ' data-error="' . esc_attr__( 'The product could not be added to your cart. Try again in a moment.', 'digicommerce' ) . '">';
		$html .= wp_nonce_field( 'digicommerce_add_to_cart', 'cart_nonce', true, false );
		$html .= '<input type="hidden" name="action" value="add_to_cart">';
		$html .= '<input type="hidden" name="product_id" value="' . esc_attr( $product_id ) . '">';

		if ( $several ) {
			$html .= '<input type="hidden" name="variation_name" id="variation-name" value="' . esc_attr( $chosen ? $chosen['name'] : '' ) . '">';
			// The ID of the chosen price, since two prices can share a name or have none.
			$html .= '<input type="hidden" name="variation_id" value="' . esc_attr( $chosen ? $chosen['id'] : '' ) . '">';
			$html .= '<input type="hidden" name="variation_price" id="variation-price" value="' . esc_attr( $chosen ? $chosen['price'] : '' ) . '">';
			$html .= '<fieldset class="dc-fieldset"><legend class="dc-legend' . ( $args['show_legend'] ? '' : ' dc-visually-hidden' ) . '">' . esc_html( self::legend( $offers ) ) . '</legend><ul class="dc-choices">';
			foreach ( $offers as $offer ) {
				$id     = 'variation-' . $product_id . '-' . $offer['index'];
				$amount = ( $offer['regular'] > 0 ? '<s>' . esc_html( self::money( $offer['regular'] ) ) . '</s>' : '' ) . esc_html( self::money( $offer['price'] ) );
				$html  .= '<li><label for="' . esc_attr( $id ) . '">';
				$html  .= '<input type="radio" id="' . esc_attr( $id ) . '" name="price_variation" value="' . esc_attr( $offer['price'] ) . '"';
				$html  .= ' data-name="' . esc_attr( $offer['name'] ) . '"';
				$html  .= ' data-id="' . esc_attr( $offer['id'] ) . '"';
				$html  .= ' data-formatted-price="' . esc_attr( self::money( $offer['price'] ) ) . '"';
				$html  .= ' data-hero="' . esc_attr( self::hero_inner( $offer ) ) . '"';
				$html  .= ' data-button="' . esc_attr( self::button( $offer, $args['button_text'] ) ) . '"';
				$html  .= ' data-after="' . esc_attr( self::after( $offer, $has_files ) ) . '"';
				$html  .= checked( $offer['default'], true, false ) . '>';
				// Spaces between the parts keep the line readable when the shop turns styling off.
				$html .= ' <span class="dc-line-name">' . esc_html( $offer['name'] ) . '</span>';
				$html .= ' <span class="dc-line-amount">' . $amount . '</span>';
				$html .= ' <span class="dc-choice-terms">' . esc_html( self::terms( $offer ) ) . '</span>';
				$html .= '</label></li>';
			}
			$html .= '</ul></fieldset>';
		} elseif ( ! $named ) {
			$html .= '<input type="hidden" name="product_price" value="' . esc_attr( $chosen['price'] ) . '">';
		}

		// The amount the buyer names, for a product sold at the buyer's price.
		$html .= $product->name_price_field( $product_id );

		if ( $named ) {
			$button = '' !== $args['button_text'] ? $args['button_text'] : __( 'Add to cart', 'digicommerce' );
			$after  = $has_files ? __( 'The download link arrives by email right after payment.', 'digicommerce' ) : '';
		} else {
			$button = self::button( $chosen, $args['button_text'] );
			$after  = self::after( $chosen, $has_files );
		}

		$html .= '<button type="submit" class="dc-button is-block" id="add-to-cart-button">' . esc_html( $button ) . '</button>';
		$html .= '<p class="dc-buy-after"' . ( '' === $after ? ' hidden' : '' ) . '>' . esc_html( $after ) . '</p>';
		$html .= '<p class="dc-note dc-buy-note" role="status" hidden></p>';
		$html .= '</form>';

		return $html;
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
DigiCommerce_Add_To_Cart_Block::init();
