<?php
defined( 'ABSPATH' ) || exit;

/**
 * PayPal Payment Gateway for DigiCommerce
 */
class DigiCommerce_PayPal {
	/**
	 * Singleton instance
	 *
	 * @var DigiCommerce_PayPal
	 */
	private static $instance = null;

	/**
	 * PayPal client ID
	 *
	 * @var string
	 */
	private $client_id;

	/**
	 * PayPal client secret
	 *
	 * @var string
	 */
	private $client_secret;

	/**
	 * Whether PayPal is in sandbox mode
	 *
	 * @var bool
	 */
	private $is_sandbox;

	/**
	 * Get singleton instance
	 *
	 * @return DigiCommerce_PayPal
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		$this->is_sandbox    = DigiCommerce()->get_option( 'paypal_sandbox', '0' );
		$this->client_id     = DigiCommerce()->get_option( 'paypal_client_id', '' );
		$this->client_secret = DigiCommerce()->get_option( 'paypal_secret', '' );

		add_action( 'wp_ajax_digicommerce_create_paypal_plan', array( $this, 'create_paypal_plan' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_create_paypal_plan', array( $this, 'create_paypal_plan' ) );
		add_action( 'wp_ajax_digicommerce_paypal_checkout_order', array( $this, 'create_paypal_order' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_paypal_checkout_order', array( $this, 'create_paypal_order' ) );
	}

	/**
	 * Get PayPal API URL
	 *
	 * @return string
	 */
	public function get_api_url() {
		return $this->is_sandbox
			? 'https://api-m.sandbox.paypal.com'
			: 'https://api-m.paypal.com';
	}

	/**
	 * Get PayPal access token
	 *
	 * @return string
	 * @throws Exception If access token cannot be retrieved.
	 */
	public function get_access_token( $fresh = false ) {
		if ( empty( $this->client_id ) || empty( $this->client_secret ) ) {
			throw new Exception( esc_html__( 'PayPal configuration incomplete', 'digicommerce' ) );
		}

		// PayPal tokens last hours: one is kept until shortly before it ends, so a checkout does not wait for a new one.
		$cache_key = 'digicommerce_paypal_token_' . md5( $this->client_id . '|' . ( $this->is_sandbox ? 'sandbox' : 'live' ) );
		$cached    = $fresh ? false : get_transient( $cache_key );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}

		$api_url = $this->get_api_url() . '/v1/oauth2/token';

		$response = wp_remote_post(
			$api_url,
			array(
				'method'      => 'POST',
				'timeout'     => 45,
				'redirection' => 5,
				'httpversion' => '1.1',
				'blocking'    => true,
				'headers'     => array(
					'Authorization' => 'Basic ' . base64_encode( $this->client_id . ':' . $this->client_secret ),
					'Content-Type'  => 'application/x-www-form-urlencoded',
					'Accept'        => 'application/json',
				),
				'body'        => 'grant_type=client_credentials',
				'sslverify'   => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			throw new Exception( $response->get_error_message() ); // phpcs:ignore
		}

		$body   = json_decode( wp_remote_retrieve_body( $response ), true );
		$status = wp_remote_retrieve_response_code( $response );

		if ( 200 !== $status || empty( $body['access_token'] ) ) {
			$error_message = isset( $body['error_description'] ) ? $body['error_description'] : 'Unknown error';
			throw new Exception( esc_html__( 'Failed to get PayPal access token: ', 'digicommerce' ) . $error_message ); // phpcs:ignore
		}

		set_transient( $cache_key, $body['access_token'], max( 60, (int) ( $body['expires_in'] ?? 3600 ) - 300 ) );
		return $body['access_token'];
	}

	/**
	 * Create PayPal plan
	 *
	 * @throws Exception If plan creation fails.
	 */
	public function create_paypal_plan() {
		try {
			if ( ! check_ajax_referer( 'digicommerce_process_checkout', 'nonce', false ) ) {
				throw new Exception( __( 'Security check failed', 'digicommerce' ) );
			}

			// Get cart data
			$checkout     = DigiCommerce_Checkout::instance();
			$session_key  = $checkout->get_current_session_key();
			$session_data = $checkout->get_session( $session_key );

			// Items priced by the server, never the prices kept in the session.
			$cart_items   = $checkout->get_cart_items();
			$session_data = is_array( $session_data ) ? $session_data : array();
			$checkout->recheck_discount( $session_data, isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' );

			if ( empty( $cart_items ) ) {
				throw new Exception( __( 'Cart is empty', 'digicommerce' ) );
			}

			// Find subscription items and one-time items
			$subscription_items = array();
			$one_time_items = array();
			
			foreach ( $cart_items as $item ) {
				if ( ! empty( $item['subscription_enabled'] ) ) {
					$subscription_items[] = $item;
				} else {
					$one_time_items[] = $item;
				}
			}

			// PayPal subscriptions only support one subscription product
			if ( count( $subscription_items ) !== 1 ) {
				throw new Exception( esc_html__( 'PayPal subscriptions require exactly one subscription product', 'digicommerce' ) );
			}

			// We should not have one-time items with subscriptions for PayPal
			if ( ! empty( $one_time_items ) ) {
				throw new Exception( esc_html__( 'PayPal subscriptions cannot be mixed with one-time products', 'digicommerce' ) );
			}

			$subscription_item = $subscription_items[0];

			// Get base price and VAT information. An upgrade pays the prorated price once, then renews at the full price of its option.
			$is_upgrade  = ! empty( $subscription_item['meta']['subscription_upgrade'] ) && ! empty( $subscription_item['meta']['variation_price'] );
			$first_price = floatval( $subscription_item['price'] );
			$base_price  = $is_upgrade ? floatval( $subscription_item['meta']['variation_price'] ) : $first_price;
			$signup_fee = ! empty( $subscription_item['subscription_signup_fee'] ) ?
				floatval( $subscription_item['subscription_signup_fee'] ) : 0;

			$business_country = DigiCommerce()->get_option( 'business_country' );
			$country          = isset( $_POST['country'] ) ? sanitize_text_field( $_POST['country'] ) : ''; // phpcs:ignore
			$vat_number       = isset( $_POST['vat_number'] ) ? sanitize_text_field( $_POST['vat_number'] ) : ''; // phpcs:ignore

			if ( empty( $country ) ) {
				throw new Exception( esc_html__( 'Country is required', 'digicommerce' ) );
			}

			// Initialize VAT rate
			$vat_rate = 0;

			// Only calculate VAT if taxes are not disabled
			if ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) {
				$countries = DigiCommerce()->get_countries();

				if ( $country === $business_country ) {
					// Domestic sale: Always charge seller's country VAT
					$vat_rate = $countries[ $business_country ]['tax_rate'] ?? 0;
				} elseif ( ! empty( $countries[ $country ]['eu'] ) && ! empty( $countries[ $business_country ]['eu'] ) ) {
					// EU cross-border sale
					if ( empty( $vat_number ) || ! DigiCommerce_Orders::instance()->validate_vat_number( $vat_number, $country ) ) {
						// No valid VAT number - charge buyer's country rate
						$vat_rate = $countries[ $country ]['tax_rate'] ?? 0;
					}
					// With valid VAT number - no VAT (vat_rate remains 0)
				}
				// Non-EU sale - no VAT (vat_rate remains 0)
			}

			// Calculate subscription price (no discount on recurring, only on first payment)
			$subscription_vat_amount = $base_price * $vat_rate;
			$subscription_price      = $base_price + $subscription_vat_amount;

			// Calculate signup fee with VAT if exists
			$signup_fee_with_vat = 0;
			$final_signup_fee    = 0;
			if ( $signup_fee > 0 ) {
				$signup_fee_vat      = $signup_fee * $vat_rate;
				$signup_fee_with_vat = $signup_fee + $signup_fee_vat;
				$final_signup_fee    = $signup_fee_with_vat;
			}

			// Apply discount if exists (only to first payment)
			$has_discount             = $is_upgrade;
			$final_subscription_price = $subscription_price;
			$discounted_first_payment = $is_upgrade ? $first_price * ( 1 + $vat_rate ) : $subscription_price;

			if ( ! empty( $session_data['discount'] ) ) {
				$has_discount = true;
				$discount     = $session_data['discount'];

				// The discount comes off before VAT, as on the checkout page and with Stripe.
				$discounted = $signup_fee > 0 ? $signup_fee : $first_price;
				$discount_amount = 'percentage' === $discount['type']
					? ( $discounted * floatval( $discount['amount'] ) ) / 100
					: min( floatval( $discount['amount'] ), $discounted );
				if ( $signup_fee > 0 ) {
					$final_signup_fee = ( $signup_fee - $discount_amount ) * ( 1 + $vat_rate );
				} else {
					$discounted_first_payment = ( $first_price - $discount_amount ) * ( 1 + $vat_rate );
				}
			}

			// Create PayPal plan
			$plan_name = $subscription_item['name'];
			if ( ! empty( $subscription_item['variation_name'] ) ) {
				$plan_name .= " - {$subscription_item['variation_name']}";
			}

			$plan_id = $this->create_plan(
				$subscription_item['product_id'],
				$plan_name,
				$final_subscription_price, // Regular subscription price
				array(
					'subscription_enabled'    => true,
					'subscription_period'     => $subscription_item['subscription_period'],
					'subscription_free_trial' => $subscription_item['subscription_free_trial'],
					'subscription_signup_fee' => $final_signup_fee,
					'has_discount'            => $has_discount,
					'regular_price'           => $subscription_price,
					'discounted_first_payment' => $discounted_first_payment,
				)
			);

			// The checkout only accepts a subscription to this plan, for this same cart.
			$session_data                = $checkout->get_session( $session_key );
			$session_data                = is_array( $session_data ) ? $session_data : array();
			$session_data['paypal_plan'] = array(
				'id'   => $plan_id,
				'cart' => DigiCommerce_Checkout::instance()->cart_fingerprint( $cart_items, $session_data['discount'] ?? null, $country, $vat_number ),
			);
			$checkout->save_session( $session_key, $session_data );

			wp_send_json_success(
				array(
					'plan_id'           => $plan_id,
					'has_signup_fee'    => ( $signup_fee > 0 ),
					'signup_fee_amount' => $final_signup_fee,
					'has_discount'      => $has_discount,
				)
			);

		} catch ( Exception $e ) {
			wp_send_json_error(
				array(
					'message' => $e->getMessage(),
					'code'    => $e->getCode(),
				)
			);
		}
	}

	/**
	 * Asks PayPal whether the cart was really paid, before the order is created.
	 * A one time payment must be captured for the total of the order, and a subscription must be live on the plan made for this cart.
	 *
	 * @param string $paypal_order_id PayPal order ID sent by the checkout script.
	 * @param string $subscription_id PayPal subscription ID sent by the checkout script.
	 * @param array  $cart_items Cart items, priced by the server.
	 * @param float  $total Total of the order.
	 * @param array  $session_data Session of the buyer.
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number of the buyer.
	 * @return array PayPal IDs the order owns, by order meta key.
	 * @throws Exception When PayPal does not confirm the payment.
	 */
	public function verify_checkout_payment( $paypal_order_id, $subscription_id, $cart_items, $total, $session_data, $country, $vat_number ) {
		$refused          = __( 'PayPal did not confirm this payment, so no order was created.', 'digicommerce' );
		$has_subscription = false;
		foreach ( $cart_items as $item ) {
			if ( ! empty( $item['subscription_enabled'] ) ) {
				$has_subscription = true;
			}
		}

		try {
			if ( $has_subscription ) {
				$plan = $session_data['paypal_plan'] ?? array();
				if ( '' === $subscription_id || empty( $plan['id'] ) || DigiCommerce_Checkout::instance()->cart_fingerprint( $cart_items, $session_data['discount'] ?? null, $country, $vat_number ) !== ( $plan['cart'] ?? '' ) ) {
					throw new Exception( esc_html( $refused ) );
				}

				$subscription = $this->api_get( '/v1/billing/subscriptions/' . rawurlencode( $subscription_id ) );
				if ( ( $subscription['plan_id'] ?? '' ) !== $plan['id'] || ! in_array( $subscription['status'] ?? '', array( 'ACTIVE', 'APPROVED' ), true ) ) {
					throw new Exception( esc_html( $refused ) );
				}
				return array( '_paypal_subscription_id' => (string) $subscription['id'] );
			}

			if ( '' === $paypal_order_id ) {
				throw new Exception( esc_html( $refused ) );
			}

			// An order the server made for this cart is captured at once, the capture answer carrying the money taken.
			$order         = array();
			$made_for_cart = $session_data['paypal_order'] ?? array();
			if ( ( $made_for_cart['id'] ?? '' ) === $paypal_order_id
				&& ( $made_for_cart['cart'] ?? '' ) === DigiCommerce_Checkout::instance()->cart_fingerprint( $cart_items, $session_data['discount'] ?? null, $country, $vat_number ) ) {
				list( , $captured ) = $this->api_post( '/v2/checkout/orders/' . rawurlencode( $paypal_order_id ) . '/capture', array(), 'digicommerce-capture-' . $paypal_order_id );
				$capture            = $captured['purchase_units'][0]['payments']['captures'][0] ?? array();
				if ( 'COMPLETED' === ( $capture['status'] ?? '' ) && 'COMPLETED' === ( $captured['status'] ?? '' ) ) {
					$order                                = $captured;
					$order['purchase_units'][0]['amount'] = $capture['amount'];
				}
			}

			// Otherwise the order must already be captured, by an older checkout script; an order still waiting is never captured here.
			if ( empty( $order ) ) {
				$order = $this->api_get( '/v2/checkout/orders/' . rawurlencode( $paypal_order_id ) );
			}

			$amount = $order['purchase_units'][0]['amount'] ?? array();
			if ( 'COMPLETED' !== ( $order['status'] ?? '' )
				|| strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ) !== ( $amount['currency_code'] ?? '' )
				|| abs( (int) round( (float) ( $amount['value'] ?? 0 ) * 100 ) - (int) round( (float) $total * 100 ) ) > 1 ) {
				throw new Exception( esc_html( $refused ) );
			}
			$capture_id = (string) ( $order['purchase_units'][0]['payments']['captures'][0]['id'] ?? '' );
			return array_filter(
				array(
					'_paypal_order_id'   => (string) $order['id'],
					'_paypal_capture_id' => $capture_id,
				)
			);
		} catch ( Exception $e ) {
			throw new Exception( esc_html( $refused ) );
		}
	}

	/**
	 * Reads one object of the PayPal API.
	 *
	 * @param string $path Path of the object, starting with a slash.
	 * @return array Empty when PayPal does not answer with the object.
	 * @throws Exception When no access token can be had.
	 */
	private function api_get( $path ) {
		$args = array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->get_access_token(),
				'Content-Type'  => 'application/json',
			),
		);

		// A short network failure or a busy PayPal is tried once more before the buyer is refused.
		$response = wp_remote_get( $this->get_api_url() . $path, $args );
		if ( 401 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$args['headers']['Authorization'] = 'Bearer ' . $this->get_access_token( true );
			$response                         = wp_remote_get( $this->get_api_url() . $path, $args );
		}
		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) >= 429 ) {
			sleep( 2 );
			$response = wp_remote_get( $this->get_api_url() . $path, $args );
		}
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return array();
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		return is_array( $body ) ? $body : array();
	}

	/**
	 * Sends one request to the PayPal API.
	 *
	 * @param string $path Path, starting with a slash.
	 * @param array  $body Body, sent as JSON.
	 * @param string $request_id PayPal-Request-Id, so a repeated request is not run twice.
	 * @return array Status code and decoded body.
	 * @throws Exception When no access token can be had.
	 */
	private function api_post( $path, $body, $request_id = '' ) {
		$args = array(
			'timeout' => 30,
			'headers' => array(
				'Authorization' => 'Bearer ' . $this->get_access_token(),
				'Content-Type'  => 'application/json',
				'Prefer'        => 'return=representation',
			),
			'body'    => empty( $body ) ? '{}' : wp_json_encode( $body ),
		);
		if ( '' !== $request_id ) {
			$args['headers']['PayPal-Request-Id'] = $request_id;
		}

		$response = wp_remote_post( $this->get_api_url() . $path, $args );
		if ( 401 === (int) wp_remote_retrieve_response_code( $response ) ) {
			$args['headers']['Authorization'] = 'Bearer ' . $this->get_access_token( true );
			$response                         = wp_remote_post( $this->get_api_url() . $path, $args );
		}
		if ( is_wp_error( $response ) ) {
			return array( 0, array() );
		}
		$decoded = json_decode( wp_remote_retrieve_body( $response ), true );
		return array( (int) wp_remote_retrieve_response_code( $response ), is_array( $decoded ) ? $decoded : array() );
	}

	/**
	 * Creates the PayPal order of a one time cart, for the total the server computes. The buyer approves it in PayPal, then the checkout captures it.
	 */
	public function create_paypal_order() {
		check_ajax_referer( 'digicommerce_process_checkout', 'nonce' );

		$checkout     = DigiCommerce_Checkout::instance();
		$cart_items   = $checkout->get_cart_items();
		$session_key  = $checkout->get_current_session_key();
		$session_data = $checkout->get_session( $session_key );
		$session_data = is_array( $session_data ) ? $session_data : array();
		$country      = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
		$vat_number   = isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '';

		if ( empty( $cart_items ) ) {
			wp_send_json_error( array( 'message' => __( 'Your cart is empty.', 'digicommerce' ) ) );
		}

		$checkout->recheck_discount( $session_data, isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '' );
		$totals   = $checkout->order_totals( $country, $vat_number, $session_data );
		$currency = strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) );
		$money    = static function ( $value ) use ( $currency ) {
			return array(
				'currency_code' => $currency,
				'value'         => number_format( round( (float) $value, 2 ), 2, '.', '' ),
			);
		};
		$items    = array();
		foreach ( $cart_items as $item ) {
			$items[] = array(
				'name'        => mb_substr( $item['name'] . ( empty( $item['variation_name'] ) ? '' : ' (' . $item['variation_name'] . ')' ), 0, 127 ),
				'unit_amount' => $money( $item['price'] ),
				'quantity'    => '1',
				'category'    => 'DIGITAL_GOODS',
			);
		}

		// PayPal wants the parts to add up to the cent.
		$item_total = array_sum( array_map( static fn( $item ) => (float) $item['unit_amount']['value'], $items ) );
		$discount   = round( (float) $totals['discount_amount'], 2 );
		$tax        = round( (float) $totals['vat'], 2 );
		$breakdown  = array(
			'item_total' => $money( $item_total ),
			'tax_total'  => $money( $tax ),
		);
		if ( $discount > 0 ) {
			$breakdown['discount'] = $money( $discount );
		}

		try {
			list( $status, $order ) = $this->api_post(
				'/v2/checkout/orders',
				array(
					'intent'         => 'CAPTURE',
					'purchase_units' => array(
						array(
							'amount' => array_merge( $money( $item_total - $discount + $tax ), array( 'breakdown' => $breakdown ) ),
							'items'  => $items,
						),
					),
				)
			);
		} catch ( Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		if ( empty( $order['id'] ) || $status >= 300 ) {
			wp_send_json_error( array( 'message' => __( 'PayPal could not start the payment. Try again in a moment.', 'digicommerce' ) ) );
		}

		// The checkout captures only the order made for this cart.
		$session_data['paypal_order'] = array(
			'id'   => $order['id'],
			'cart' => $checkout->cart_fingerprint( $cart_items, $session_data['discount'] ?? null, $country, $vat_number ),
		);
		$checkout->save_session( $session_key, $session_data );

		wp_send_json_success( array( 'id' => $order['id'] ) );
	}

	/**
	 * Create PayPal plan
	 *
	 * @param int    $product_id The product ID.
	 * @param string $name The plan name.
	 * @param float  $price The plan price.
	 * @param array  $subscription_data Subscription data.
	 * @return string The PayPal plan ID.
	 * @throws Exception If plan creation fails.
	 */
	public function create_plan( $product_id, $name, $price, $subscription_data ) {
		// The same plan serves every checkout with the same price, so the buyer does not wait for a new one each time.
		$cache_key = 'digicommerce_paypal_plan_' . md5( wp_json_encode( array( $this->client_id, $this->is_sandbox, DigiCommerce()->get_option( 'currency', 'USD' ), (int) $product_id, $name, $price, $subscription_data ) ) );
		$cached    = get_transient( $cache_key );
		if ( is_array( $cached ) && ! empty( $cached['id'] ) ) {
			// Checked with PayPal once a day, so a plan turned off or deleted there is made again.
			if ( time() - (int) ( $cached['checked'] ?? 0 ) < DAY_IN_SECONDS ) {
				return $cached['id'];
			}
			try {
				$plan = $this->api_get( '/v1/billing/plans/' . rawurlencode( $cached['id'] ) );
			} catch ( Exception $e ) {
				// PayPal cannot be asked right now: the known plan serves.
				return $cached['id'];
			}
			if ( 'ACTIVE' === ( $plan['status'] ?? '' ) ) {
				set_transient( $cache_key, array( 'id' => $cached['id'], 'checked' => time() ), 30 * DAY_IN_SECONDS );
				return $cached['id'];
			}
			delete_transient( $cache_key );
		}

		try {
			// For subscription upgrades, use the full price instead of prorated
			if ( ! empty( $subscription_data['is_subscription_upgrade'] ) ) {
				$price = $subscription_data['full_price'];  // Use full upgrade price
			}

			$access_token = $this->get_access_token();

			// Create PayPal product
			$product_request = array(
				'name'     => wp_strip_all_tags( $name ),
				'type'     => 'DIGITAL',
				'category' => 'SOFTWARE',
			);

			$product_response = wp_remote_post(
				$this->get_api_url() . '/v1/catalogs/products',
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type'  => 'application/json',
					),
					'body'    => json_encode( $product_request ),
				)
			);

			if ( is_wp_error( $product_response ) ) {
				throw new Exception( 'Failed to create PayPal product: ' . $product_response->get_error_message() );
			}

			$product_data = json_decode( wp_remote_retrieve_body( $product_response ), true );

			if ( empty( $product_data['id'] ) ) {
				throw new Exception( 'Failed to get product ID from PayPal response' );
			}

			$product_id_paypal = $product_data['id'];

			// Create billing cycles array
			$billing_cycles = array();
			$sequence       = 1;

			// If has discount but no signup fee, add discounted first payment
			if ( $subscription_data['has_discount'] && empty( $subscription_data['subscription_signup_fee'] ) ) {
				// Add discounted first payment
				$billing_cycles[] = array(
					'frequency'      => array(
						'interval_unit'  => strtoupper( $subscription_data['subscription_period'] ),
						'interval_count' => 1,
					),
					'tenure_type'    => 'TRIAL',
					'sequence'       => $sequence++,
					'total_cycles'   => 1,
					'pricing_scheme' => array(
						'fixed_price' => array(
							'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
							'value'         => number_format( $subscription_data['discounted_first_payment'], 2, '.', '' ), // Discounted price
						),
					),
				);

				// Add regular price for subsequent payments
				$billing_cycles[] = array(
					'frequency'      => array(
						'interval_unit'  => strtoupper( $subscription_data['subscription_period'] ),
						'interval_count' => 1,
					),
					'tenure_type'    => 'REGULAR',
					'sequence'       => $sequence++,
					'total_cycles'   => 0,
					'pricing_scheme' => array(
						'fixed_price' => array(
							'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
							'value'         => number_format( $subscription_data['regular_price'], 2, '.', '' ), // Full price
						),
					),
				);
			} else {
				// Handle signup fee if exists
				if ( ! empty( $subscription_data['subscription_signup_fee'] ) &&
					floatval( $subscription_data['subscription_signup_fee'] ) > 0 ) {

					$billing_cycles[] = array(
						'frequency'      => array(
							'interval_unit'  => 'DAY',
							'interval_count' => 1,
						),
						'tenure_type'    => 'TRIAL',
						'sequence'       => $sequence++,
						'total_cycles'   => 1,
						'pricing_scheme' => array(
							'fixed_price' => array(
								'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
								'value'         => number_format( $subscription_data['subscription_signup_fee'], 2, '.', '' ),
							),
						),
					);
				}

				// Add free trial if exists
				if ( ! empty( $subscription_data['subscription_free_trial'] ) &&
					! empty( $subscription_data['subscription_free_trial']['duration'] ) &&
					intval( $subscription_data['subscription_free_trial']['duration'] ) > 0 ) {

					$trial_duration = intval( $subscription_data['subscription_free_trial']['duration'] );
					$trial_period   = strtoupper( $subscription_data['subscription_free_trial']['period'] );

					// Convert plural to singular for PayPal
					$trial_period = rtrim( $trial_period, 'S' ); // Remove trailing 'S'

					$billing_cycles[] = array(
						'frequency'      => array(
							'interval_unit'  => $trial_period,
							'interval_count' => $trial_duration,
						),
						'tenure_type'    => 'TRIAL',
						'sequence'       => $sequence++,
						'total_cycles'   => 1,
						'pricing_scheme' => array(
							'fixed_price' => array(
								'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
								'value'         => '0',
							),
						),
					);
				}

				// Regular subscription payment
				$billing_cycles[] = array(
					'frequency'      => array(
						'interval_unit'  => strtoupper( $subscription_data['subscription_period'] ),
						'interval_count' => 1,
					),
					'tenure_type'    => 'REGULAR',
					'sequence'       => $sequence,
					'total_cycles'   => 0,
					'pricing_scheme' => array(
						'fixed_price' => array(
							'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
							'value'         => number_format( $subscription_data['regular_price'] ?? $price, 2, '.', '' ),
						),
					),
				);
			}

			// Create plan data
			$plan_data = array(
				'product_id'          => $product_id_paypal,
				'name'                => wp_strip_all_tags( $name ),
				'billing_cycles'      => $billing_cycles,
				'payment_preferences' => array(
					'auto_bill_outstanding'     => true,
					'payment_failure_threshold' => 3,
				),
			);

			$plan_response = wp_remote_post(
				$this->get_api_url() . '/v1/billing/plans',
				array(
					'headers' => array(
						'Authorization' => 'Bearer ' . $access_token,
						'Content-Type'  => 'application/json',
						'Prefer'        => 'return=representation',
					),
					'body'    => json_encode( $plan_data ),
				)
			);

			if ( is_wp_error( $plan_response ) ) {
				throw new Exception( 'Failed to create PayPal plan: ' . $plan_response->get_error_message() );
			}

			$response_body = wp_remote_retrieve_body( $plan_response );
			$response_data = json_decode( $response_body, true );

			if ( empty( $response_data['id'] ) ) {
				throw new Exception( 'PayPal plan ID not found in response' );
			}

			set_transient( $cache_key, array( 'id' => $response_data['id'], 'checked' => time() ), 30 * DAY_IN_SECONDS );
			return $response_data['id'];

		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * Process refund for PayPal payments
	 *
	 * @param int        $order_id The order ID to refund.
	 * @param float|null $amount The amount to refund.
	 * @return bool Whether the refund was successful.
	 * @throws Exception If the refund fails.
	 */
	public function process_refund( $order_id, $amount = null ) {
		try {
			global $wpdb;

			// Get PayPal IDs
			$order_meta = $wpdb->get_results( // phpcs:ignore
				$wpdb->prepare(
					"SELECT meta_key, meta_value FROM {$wpdb->prefix}digicommerce_order_meta 
            WHERE order_id = %d AND meta_key IN ('_paypal_order_id', '_paypal_subscription_id', '_paypal_capture_id')",
					$order_id
				),
				ARRAY_A
			);

			if ( empty( $order_meta ) ) {
				throw new Exception( 'PayPal order/subscription ID not found' );
			}

			$paypal_ids   = array_column( $order_meta, 'meta_value', 'meta_key' );
			$access_token = $this->get_access_token();

			$refund_processed = false;

			// Get subscription ID if exists
			$subscription_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id 
            FROM {$wpdb->prefix}digicommerce_subscription_items si
            WHERE si.order_id = %d",
					$order_id
				)
			);

			// Handle subscription
			if ( ! empty( $paypal_ids['_paypal_subscription_id'] ) && $subscription_id ) {

				// 1. Process payment refund first
				if ( $amount > 0 ) {
					$capture_id = null;

					// First try to get capture ID from stored meta
					if ( ! empty( $paypal_ids['_paypal_capture_id'] ) ) {
						$capture_id = $paypal_ids['_paypal_capture_id'];
					}

					// If no stored capture ID, try to get from recent transactions
					if ( ! $capture_id ) {
						// Get transactions from last 30 days
						$start_time        = date( 'Y-m-d\TH:i:s\Z', strtotime( '-30 days' ) ); // phpcs:ignore
						$end_time          = date( 'Y-m-d\TH:i:s\Z' ); // phpcs:ignore
						$transactions_url  = $this->get_api_url() . "/v1/billing/subscriptions/{$paypal_ids['_paypal_subscription_id']}/transactions";
						$transactions_url .= "?start_time={$start_time}&end_time={$end_time}";

						$transactions_response = wp_remote_get(
							$transactions_url,
							array(
								'headers' => array(
									'Authorization' => 'Bearer ' . $access_token,
									'Content-Type'  => 'application/json',
								),
							)
						);

						if ( ! is_wp_error( $transactions_response ) ) {
							$transactions_data = json_decode( wp_remote_retrieve_body( $transactions_response ), true );
							if ( ! empty( $transactions_data['transactions'] ) ) {
								foreach ( $transactions_data['transactions'] as $transaction ) {
									if ( 'COMPLETED' === $transaction['status'] ) {
										$capture_id = $transaction['id'];
										break;
									}
								}
							}
						}
					}

					// If still no capture ID, try to get from order
					if ( ! $capture_id && ! empty( $paypal_ids['_paypal_order_id'] ) ) {
						$order_url      = $this->get_api_url() . "/v2/checkout/orders/{$paypal_ids['_paypal_order_id']}";
						$order_response = wp_remote_get(
							$order_url,
							array(
								'headers' => array(
									'Authorization' => 'Bearer ' . $access_token,
									'Content-Type'  => 'application/json',
								),
							)
						);

						if ( ! is_wp_error( $order_response ) ) {
							$order_data = json_decode( wp_remote_retrieve_body( $order_response ), true );
							$capture_id = $order_data['purchase_units'][0]['payments']['captures'][0]['id'] ?? null;
						}
					}

					// Process refund if we have a capture ID
					if ( $capture_id ) {
						$refund_url = $this->get_api_url() . "/v2/payments/captures/{$capture_id}/refund";

						$refund_data = array(
							'amount' => array(
								'value'         => number_format( $amount, 2, '.', '' ),
								'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
							),
						);

						$request_id      = uniqid( 'refund_', true );
						$refund_response = wp_remote_post(
							$refund_url,
							array(
								'headers' => array(
									'Authorization'     => 'Bearer ' . $access_token,
									'Content-Type'      => 'application/json',
									'PayPal-Request-Id' => $request_id,
								),
								'body'    => json_encode( $refund_data ),
							)
						);

						if ( ! is_wp_error( $refund_response ) ) {
							$refund_code = wp_remote_retrieve_response_code( $refund_response );
							if ( 201 === $refund_code || 200 === $refund_code ) {
								$refund_processed = true;

								// Log refund details
								$log_data = array(
									'amount'          => $amount,
									'capture_id'      => $capture_id,
									'refund_response' => json_decode( wp_remote_retrieve_body( $refund_response ), true ),
									'request_id'      => $request_id,
									'timestamp'       => current_time( 'mysql' ),
								);

								$wpdb->insert( // phpcs:ignore
									$wpdb->prefix . 'digicommerce_order_meta',
									array(
										'order_id'   => $order_id,
										'meta_key'   => 'refund_log', // phpcs:ignore
										'meta_value' => maybe_serialize( $log_data ), // phpcs:ignore
									),
									array( '%d', '%s', '%s' )
								);
							} else {
								throw new Exception( 'Failed to process refund: ' . wp_remote_retrieve_body( $refund_response ) );
							}
						} else {
							throw new Exception( 'Failed to process refund: ' . $refund_response->get_error_message() );
						}
					} else {
						throw new Exception( 'No valid capture ID found for refund' );
					}
				}

				// 2. Cancel subscription
				$subscription_url = $this->get_api_url() . "/v1/billing/subscriptions/{$paypal_ids['_paypal_subscription_id']}/cancel";
				$cancel_response  = wp_remote_post(
					$subscription_url,
					array(
						'headers' => array(
							'Authorization' => 'Bearer ' . $access_token,
							'Content-Type'  => 'application/json',
						),
						'body'    => json_encode( array( 'reason' => 'Refund requested' ) ),
					)
				);

				if ( ! is_wp_error( $cancel_response ) ) {
						$cancel_code = wp_remote_retrieve_response_code( $cancel_response );
					if ( 204 === $cancel_code ) {
						// Update subscription status
						$wpdb->update( // phpcs:ignore
							$wpdb->prefix . 'digicommerce_subscriptions',
							array(
								'status'        => 'cancelled',
								'date_modified' => current_time( 'mysql' ),
							),
							array( 'id' => $subscription_id ),
							array( '%s', '%s' ),
							array( '%d' )
						);

						// Cancel pending schedules
						$wpdb->update( // phpcs:ignore
							$wpdb->prefix . 'digicommerce_subscription_schedule',
							array( 'status' => 'cancelled' ),
							array(
								'subscription_id' => $subscription_id,
								'status'          => 'pending',
							),
							array( '%s' ),
							array( '%d', '%s' )
						);

						// Add subscription note
						$wpdb->insert( // phpcs:ignore
							$wpdb->prefix . 'digicommerce_subscription_meta',
							array(
								'subscription_id' => $subscription_id,
								'meta_key'        => 'note', // phpcs:ignore
								'meta_value'      => esc_html__( 'Subscription cancelled due to refund request.', 'digicommerce' ), // phpcs:ignore
							),
							array( '%d', '%s', '%s' )
						);

						do_action( 'digicommerce_subscription_cancelled', $subscription_id );
					} else {
						throw new Exception( 'Failed to cancel subscription: ' . wp_remote_retrieve_body( $cancel_response ) );
					}
				} else {
					throw new Exception( 'Failed to cancel subscription: ' . $cancel_response->get_error_message() );
				}
			} else { // phpcs:ignore
				// Handle regular order refund
				if ( ! empty( $paypal_ids['_paypal_order_id'] ) && $amount > 0 ) {
					$order_url      = $this->get_api_url() . "/v2/checkout/orders/{$paypal_ids['_paypal_order_id']}";
					$order_response = wp_remote_get(
						$order_url,
						array(
							'headers' => array(
								'Authorization' => 'Bearer ' . $access_token,
								'Content-Type'  => 'application/json',
							),
						)
					);

					if ( ! is_wp_error( $order_response ) ) {
						$order_data = json_decode( wp_remote_retrieve_body( $order_response ), true );
						$capture_id = $order_data['purchase_units'][0]['payments']['captures'][0]['id'] ?? null;

						if ( $capture_id ) {
							$refund_url = $this->get_api_url() . "/v2/payments/captures/{$capture_id}/refund";
							$request_id = uniqid( 'refund_', true );

							$refund_data = array(
								'amount' => array(
									'value'         => number_format( $amount, 2, '.', '' ),
									'currency_code' => strtoupper( DigiCommerce()->get_option( 'currency', 'USD' ) ),
								),
							);

							$refund_response = wp_remote_post(
								$refund_url,
								array(
									'headers' => array(
										'Authorization' => 'Bearer ' . $access_token,
										'Content-Type'  => 'application/json',
										'PayPal-Request-Id' => $request_id,
									),
									'body'    => json_encode( $refund_data ),
								)
							);

							if ( ! is_wp_error( $refund_response ) ) {
									$refund_code = wp_remote_retrieve_response_code( $refund_response );
								if ( 201 === $refund_code || 200 === $refund_code ) {
									$refund_processed = true;

									$log_data = array(
										'amount'          => $amount,
										'capture_id'      => $capture_id,
										'refund_response' => json_decode( wp_remote_retrieve_body( $refund_response ), true ),
										'request_id'      => $request_id,
										'timestamp'       => current_time( 'mysql' ),
									);

									$wpdb->insert( // phpcs:ignore
										$wpdb->prefix . 'digicommerce_order_meta',
										array(
											'order_id'   => $order_id,
											'meta_key'   => 'refund_log', // phpcs:ignore
											'meta_value' => maybe_serialize( $log_data ), // phpcs:ignore
										),
										array( '%d', '%s', '%s' )
									);
								} else {
									throw new Exception( 'Failed to process refund: ' . wp_remote_retrieve_body( $refund_response ) );
								}
							} else {
								throw new Exception( 'Failed to process refund: ' . $refund_response->get_error_message() );
							}
						} else {
							throw new Exception( 'No capture ID found in order' );
						}
					} else {
						throw new Exception( 'Failed to get order details: ' . $order_response->get_error_message() );
					}
				}
			}

			// Update order status if refund was processed
			if ( $refund_processed ) {
				$wpdb->update( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_orders',
					array(
						'status'        => 'refunded',
						'date_modified' => current_time( 'mysql' ),
					),
					array( 'id' => $order_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				DigiCommerce_Orders::instance()->refunded( $order_id, (float) $amount );
			}

			return true;

		} catch ( Exception $e ) {
			throw new Exception( 'Refund failed: ' . $e->getMessage() ); // phpcs:ignore
		}
	}
}

DigiCommerce_PayPal::instance();
