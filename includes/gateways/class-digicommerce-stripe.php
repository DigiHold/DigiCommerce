<?php
defined( 'ABSPATH' ) || exit;

/**
 * Stripe Payment Gateway for DigiCommerce
 */
class DigiCommerce_Stripe {
	/**
	 * Singleton instance
	 *
	 * @var DigiCommerce_Stripe
	 */
	private static $instance = null;

	/**
	 * Stripe secret key
	 *
	 * @var string
	 */
	private $secret_key;

	/**
	 * Stripe publishable key
	 *
	 * @var string
	 */
	private $publishable_key;

	/**
	 * Test mode flag
	 *
	 * @var bool
	 */
	private $is_test_mode;

	/**
	 * Payment methods whose payment stays pending for days. The checkout delivers at once, so it never offers them.
	 */
	const DELAYED_METHODS = array( 'acss_debit', 'au_becs_debit', 'bacs_debit', 'boleto', 'customer_balance', 'konbini', 'multibanco', 'oxxo', 'sepa_debit', 'us_bank_account' );

	/**
	 * Currencies Stripe counts in whole units.
	 */
	const ZERO_DECIMAL = array( 'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'VND', 'VUV', 'XAF', 'XOF', 'XPF' );

	/**
	 * Currencies Stripe counts in thousandths, the last digit always 0.
	 */
	const THREE_DECIMAL = array( 'BHD', 'JOD', 'KWD', 'OMR', 'TND' );

	/**
	 * Stripe objects this request already received, so the order check does not fetch them again.
	 *
	 * @var array
	 */
	private $known = array();

	/**
	 * Get singleton instance
	 *
	 * @return DigiCommerce_Stripe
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
		$this->is_test_mode    = DigiCommerce()->get_option( 'stripe_mode', 'test' ) === 'test';
		$this->secret_key      = $this->is_test_mode
			? DigiCommerce()->get_option( 'stripe_test_secret_key', '' )
			: DigiCommerce()->get_option( 'stripe_live_secret_key', '' );
		$this->publishable_key = $this->is_test_mode
			? DigiCommerce()->get_option( 'stripe_test_publishable_key', '' )
			: DigiCommerce()->get_option( 'stripe_live_publishable_key', '' );

		// Load Stripe SDK
		require_once DIGICOMMERCE_PLUGIN_DIR . 'vendor/autoload.php';

		// Initialize Stripe with API key
		\Stripe\Stripe::setApiKey( $this->secret_key );

		add_action( 'wp_ajax_digicommerce_process_stripe_payment', array( $this, 'handle_stripe_payment' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_process_stripe_payment', array( $this, 'handle_stripe_payment' ) );
		add_action( 'wp_ajax_digicommerce_stripe_complete', array( $this, 'complete_stripe_payment' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_stripe_complete', array( $this, 'complete_stripe_payment' ) );
	}

	/**
	 * Takes the payment of the checkout in one request: the browser sends a confirmation token, this confirms the intent with Stripe and creates the order when the payment went through at once.
	 * A payment that needs the bank (3D Secure, a redirect) answers with the client secret, then complete_stripe_payment() finishes it.
	 */
	public function handle_stripe_payment() {
		check_ajax_referer( 'digicommerce_process_checkout', 'checkout_nonce' );

		$cart         = DigiCommerce_Checkout::instance();
		$cart_items   = $cart->get_cart_items();
		$session_key  = $cart->get_current_session_key();
		$session_data = $cart->get_session( $session_key );
		$session_data = is_array( $session_data ) ? $session_data : array();

		if ( empty( $cart_items ) ) {
			wp_send_json_error( array( 'message' => __( 'Your cart is empty.', 'digicommerce' ) ) );
		}

		// Card testing guard: a few attempts per cart, then a pause.
		$attempts = get_transient( 'digicommerce_pay_' . md5( $session_key ) );
		$attempts = is_array( $attempts ) ? $attempts : array();
		$attempts = array_filter( $attempts, static fn( $time ) => $time > time() - 15 * MINUTE_IN_SECONDS );
		if ( count( $attempts ) >= 10 ) {
			wp_send_json_error( array( 'message' => __( 'Too many payment attempts. Wait a few minutes, then try again.', 'digicommerce' ) ) );
		}
		$attempts[] = time();
		set_transient( 'digicommerce_pay_' . md5( $session_key ), $attempts, 15 * MINUTE_IN_SECONDS );

		$fields = $cart->checkout_fields_from_request();
		$cart->recheck_discount( $session_data, $fields['email'] );
		$amounts = $this->calculate_initial_payment( $cart_items, $fields['country'], $fields['vat_number'], $session_data );
		$pending = array(
			'fields'   => $fields,
			'customer' => '',
		);

		// Nothing to charge and no subscription to start: the order is created without Stripe.
		if ( $amounts['total'] <= 0 && ! $amounts['has_subscription'] ) {
			$cart->complete_stripe_order( $fields, array() );
		}

		$token = isset( $_POST['confirmation_token'] ) ? sanitize_text_field( wp_unslash( $_POST['confirmation_token'] ) ) : '';
		if ( 0 !== strpos( $token, 'ctoken_' ) ) {
			wp_send_json_error( array( 'message' => __( 'The payment details are missing. Reload the page and try again.', 'digicommerce' ) ) );
		}

		// A payment of this cart already went through but its order never reached the buyer: it is finished, never charged again.
		$this->finish_paid_intent( $session_data, $amounts, $fields );

		try {
			$billing             = $this->billing_from_fields( $fields );
			$pending['customer'] = $this->get_or_create_customer( $billing, $session_data['stripe_pending']['customer'] ?? '' );

			$params = array(
				'customer'                      => $pending['customer'],
				'confirm'                       => true,
				'confirmation_token'            => $token,
				'automatic_payment_methods'     => array( 'enabled' => true ),
				'excluded_payment_method_types' => $this->excluded_methods(),
				'metadata'                      => $this->prepare_metadata( $cart_items, $billing ),
			);

			if ( $amounts['total'] > 0 ) {
				$params['amount']      = $this->convert_to_cents( $amounts['total'] );
				$params['currency']    = $this->currency();
				$params['description'] = $this->get_payment_description( $cart_items );
				$params['metadata']    = array_merge(
					$params['metadata'],
					array(
						'subtotal'        => $amounts['subtotal'],
						'vat_amount'      => $amounts['vat_amount'],
						'vat_applied'     => $amounts['apply_vat'] ? 'yes' : 'no',
						'tax_rate'        => $amounts['tax_rate'],
						'discount_amount' => $amounts['discount_amount'],
						'total'           => $amounts['total'],
					)
				);
				if ( $amounts['has_subscription'] ) {
					$params['setup_future_usage'] = 'off_session';
				} elseif ( $this->save_card_on_session( $cart_items ) ) {
					// An offer follows the payment: the card stays usable while the buyer is on the thank you page.
					$params['setup_future_usage'] = 'on_session';
				}
				$intent = \Stripe\PaymentIntent::create( $params );
			} else {
				// A free trial with nothing to pay today only saves the payment method for the renewals.
				$params['usage'] = 'off_session';
				$intent          = \Stripe\SetupIntent::create( $params );
			}
		} catch ( \Stripe\Exception\CardException $e ) {
			wp_send_json_error( array( 'message' => $this->refusal_message( $e->getError() ) ) );
		} catch ( \Stripe\Exception\ApiErrorException $e ) {
			wp_send_json_error( array( 'message' => $this->api_error_message( $e ) ) );
		}

		$pending['intent']              = $intent->id;
		$session_data['stripe_pending'] = $pending;
		$cart->save_session( $session_key, $session_data );

		$this->answer_intent( $intent, $pending );
	}

	/**
	 * Creates the order of the intent this cart started when it already succeeded for what the cart owes now, so a new press never pays twice.
	 * Returns without a word when there is no such intent, and the caller starts a new payment.
	 *
	 * @param array $session_data Session of the buyer.
	 * @param array $amounts What calculate_initial_payment() found for this cart.
	 * @param array $fields Checkout fields of this attempt.
	 */
	private function finish_paid_intent( $session_data, $amounts, $fields ) {
		$pending   = isset( $session_data['stripe_pending'] ) && is_array( $session_data['stripe_pending'] ) ? $session_data['stripe_pending'] : array();
		$intent_id = (string) ( $pending['intent'] ?? '' );
		$is_setup  = 0 === strpos( $intent_id, 'seti_' );
		$owes      = $amounts['total'] > 0;

		// A cart that owes money today matches a payment, a free trial matches a saved card.
		if ( '' === $intent_id || empty( $pending['customer'] ) || $owes === $is_setup ) {
			return;
		}

		try {
			$intent = $is_setup ? \Stripe\SetupIntent::retrieve( $intent_id ) : \Stripe\PaymentIntent::retrieve( $intent_id );
		} catch ( \Stripe\Exception\ApiErrorException $e ) {
			// Gone from Stripe, or made in the other mode: a new payment starts. Any other failure stops here rather than risk a second charge.
			if ( 'resource_missing' === $e->getStripeCode() ) {
				return;
			}
			wp_send_json_error( array( 'message' => $this->api_error_message( $e ) ) );
		}

		if ( 'succeeded' !== $intent->status || (string) $pending['customer'] !== (string) $intent->customer ) {
			return;
		}
		if ( ! $is_setup && ( $this->convert_to_cents( $amounts['total'] ) !== (int) $intent->amount || $this->currency() !== $intent->currency ) ) {
			return;
		}

		$pending['fields'] = $fields;
		$this->finish_order( $intent, $pending );
	}

	/**
	 * Finishes a payment after 3D Secure or after the buyer came back from a redirect payment method.
	 */
	public function complete_stripe_payment() {
		check_ajax_referer( 'digicommerce_process_checkout', 'checkout_nonce' );

		$cart         = DigiCommerce_Checkout::instance();
		$session_data = $cart->get_session( $cart->get_current_session_key() );
		$pending      = is_array( $session_data ) ? ( $session_data['stripe_pending'] ?? array() ) : array();
		$intent_id    = isset( $_POST['intent'] ) ? sanitize_text_field( wp_unslash( $_POST['intent'] ) ) : '';

		// Only the intent this cart started can finish it.
		if ( empty( $pending['intent'] ) || $pending['intent'] !== $intent_id ) {
			wp_send_json_error( array( 'message' => __( 'This payment is not linked to your cart anymore. If you were charged, contact us with the email you used.', 'digicommerce' ) ) );
		}

		try {
			$intent = 0 === strpos( $intent_id, 'seti_' ) ? \Stripe\SetupIntent::retrieve( $intent_id ) : \Stripe\PaymentIntent::retrieve( $intent_id );
		} catch ( \Stripe\Exception\ApiErrorException $e ) {
			wp_send_json_error( array( 'message' => $this->api_error_message( $e ) ) );
		}

		$this->answer_intent( $intent, $pending );
	}

	/**
	 * Answers the browser for the state of an intent: the order when it succeeded, the next step when the bank asks for one, the reason otherwise.
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent Intent of the checkout.
	 * @param array                                    $pending Fields and customer of the checkout.
	 */
	private function answer_intent( $intent, $pending ) {
		if ( 'succeeded' === $intent->status ) {
			$this->finish_order( $intent, $pending );
		}

		if ( 'requires_action' === $intent->status ) {
			wp_send_json_success(
				array(
					'requiresAction' => true,
					'clientSecret'   => $intent->client_secret,
					'intent'         => $intent->id,
				)
			);
		}

		$error = 'setup_intent' === $intent->object ? $intent->last_setup_error : $intent->last_payment_error;
		if ( 'processing' === $intent->status ) {
			$message = __( 'Your bank has not confirmed this payment yet, so no order was created. Choose another payment method.', 'digicommerce' );
		} else {
			$message = $this->refusal_message( $error );
		}
		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * Starts the subscriptions of the cart on the payment method the buyer just used, then creates the order.
	 *
	 * @param \Stripe\PaymentIntent|\Stripe\SetupIntent $intent Intent that succeeded.
	 * @param array                                    $pending Fields and customer of the checkout.
	 */
	private function finish_order( $intent, $pending ) {
		$cart           = DigiCommerce_Checkout::instance();
		$cart_items     = $cart->get_cart_items();
		$session_key    = $cart->get_current_session_key();
		$session_data   = $cart->get_session( $session_key );
		$session_data   = is_array( $session_data ) ? $session_data : array();
		$fields         = $pending['fields'];
		$payment_method = is_string( $intent->payment_method ) ? $intent->payment_method : ( $intent->payment_method->id ?? '' );
		$payment        = array(
			'customer_id'    => $pending['customer'],
			'payment_method' => $payment_method,
		);

		$this->known[ $intent->id ] = $intent;
		if ( 'setup_intent' === $intent->object ) {
			$payment['setup_intent_id'] = $intent->id;
		} else {
			$payment['payment_intent_id'] = $intent->id;
		}

		$amounts = $this->calculate_initial_payment( $cart_items, $fields['country'], $fields['vat_number'], $session_data );
		if ( $amounts['has_subscription'] ) {
			try {
				$subscription                  = $this->create_subscription( $pending['customer'], $payment_method, $cart_items, $this->billing_from_fields( $fields ), $amounts, $intent->id );
				$payment['subscription_id']    = $subscription->id;
				$this->known[ $subscription->id ] = $subscription;

				// The order check only accepts this subscription, for this same cart.
				$session_data['stripe_subscription'] = array(
					'id'   => $subscription->id,
					'cart' => $cart->cart_fingerprint( $cart_items, $session_data['discount'] ?? null, $fields['country'], $fields['vat_number'] ),
				);
				$cart->save_session( $session_key, $session_data );
			} catch ( Exception $e ) {
				$cart->remember_refused_payment( 'stripe', $fields['email'], $amounts['total'], array( $intent->id ) );
				wp_send_json_error( array( 'message' => __( 'Your payment went through but the subscription could not start. Contact us with the email you used, we will fix it.', 'digicommerce' ) ) );
			}
		}

		$cart->complete_stripe_order( $fields, $payment );
	}

	/**
	 * Creates the Stripe subscription of a paid cart. The first period, the signup fee and the one time products were charged with the checkout, so the subscription bills from the next period, or after its free trial.
	 *
	 * @param string $customer_id Stripe customer.
	 * @param string $payment_method Payment method saved by the checkout.
	 * @param array  $cart_items Cart items, priced by the server.
	 * @param array  $billing_data Billing data.
	 * @param array  $amounts What calculate_initial_payment() found.
	 * @param string $intent_id Intent of the checkout, so a second call returns the same subscription.
	 * @return \Stripe\Subscription
	 */
	private function create_subscription( $customer_id, $payment_method, $cart_items, $billing_data, $amounts, $intent_id ) {
		// The account page shows this card as the default one; the buyer does not wait for it.
		DigiCommerce_Checkout::instance()->defer(
			static function () use ( $customer_id, $payment_method ) {
				\Stripe\Customer::update( $customer_id, array( 'invoice_settings' => array( 'default_payment_method' => $payment_method ) ) );
			}
		);

		$params = array(
			'customer'               => $customer_id,
			'default_payment_method' => $payment_method,
			'items'                  => $this->prepare_subscription_items( $cart_items, $billing_data, $intent_id ),
			'metadata'               => $this->prepare_metadata( $cart_items, $billing_data ),
			'payment_settings'       => array( 'save_default_payment_method' => 'on_subscription' ),
			'collection_method'      => 'charge_automatically',
		);

		$trial_days = 0;
		foreach ( $amounts['subscription_items'] as $item ) {
			$trial_days = (int) $this->get_trial_period_days( $item['subscription_free_trial'] ?? array() );
			if ( $trial_days > 0 ) {
				break;
			}
		}

		if ( $trial_days > 0 ) {
			$params['trial_period_days'] = $trial_days;
		} else {
			$params['billing_cycle_anchor'] = strtotime( '+1 ' . $this->get_stripe_interval( $amounts['subscription_items'][0]['subscription_period'] ?? 'month' ) );
			$params['proration_behavior']   = 'none';
		}

		try {
			return \Stripe\Subscription::create( $params, array( 'idempotency_key' => 'digicommerce-subscription-' . $intent_id ) );
		} catch ( \Stripe\Exception\InvalidRequestException $e ) {
			// A product deleted in Stripe: the items are built again on new products, once.
			if ( 'resource_missing' !== $e->getStripeCode() ) {
				throw $e;
			}
			$params['items'] = $this->prepare_subscription_items( $cart_items, $billing_data, $intent_id, true );
			return \Stripe\Subscription::create( $params, array( 'idempotency_key' => 'digicommerce-subscription-' . $intent_id . '-2' ) );
		}
	}

	/**
	 * Billing data as Stripe metadata and customers use it.
	 *
	 * @param array $fields Checkout fields.
	 * @return array
	 */
	private function billing_from_fields( $fields ) {
		return array_intersect_key( $fields, array_flip( array( 'email', 'first_name', 'last_name', 'company', 'phone', 'address', 'city', 'postcode', 'state', 'country', 'vat_number' ) ) );
	}

	/**
	 * Payment methods the checkout never offers.
	 *
	 * @return array
	 */
	public function excluded_methods() {
		return array_values( (array) apply_filters( 'digicommerce_stripe_excluded_payment_methods', self::DELAYED_METHODS ) );
	}

	/**
	 * Currency of the store, as Stripe writes it.
	 *
	 * @return string
	 */
	public function currency() {
		return strtolower( DigiCommerce()->get_option( 'currency', 'USD' ) );
	}

	/**
	 * Language of the page as Stripe names it, for its card fields and its messages. Stripe follows the browser when it does not speak it.
	 *
	 * @return string
	 */
	public static function locale() {
		$locale = str_replace( '_', '-', get_locale() );
		$exact  = array(
			'es-ES' => 'es',
			'nb-NO' => 'nb',
			'nn-NO' => 'nb',
			'tl'    => 'fil',
			'zh-CN' => 'zh',
		);
		if ( isset( $exact[ $locale ] ) ) {
			return $exact[ $locale ];
		}
		if ( in_array( $locale, array( 'en-GB', 'fr-CA', 'pt-BR', 'zh-HK', 'zh-TW' ), true ) ) {
			return $locale;
		}
		$language = strtok( $locale, '-' );
		if ( 'es' === $language ) {
			return 'es-419';
		}
		$spoken = array( 'ar', 'bg', 'cs', 'da', 'de', 'el', 'en', 'et', 'fi', 'fr', 'he', 'hr', 'hu', 'id', 'it', 'ja', 'ko', 'lt', 'lv', 'ms', 'mt', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sv', 'th', 'tr', 'vi', 'zh' );
		return in_array( $language, $spoken, true ) ? $language : 'auto';
	}

	/**
	 * What the buyer reads when a payment is refused, in the language of the page: the API of Stripe only writes in English.
	 * A lost, stolen or blocked card reads like any other refusal, as Stripe asks.
	 *
	 * @param object|null $error Error of Stripe, from an exception or an intent.
	 * @return string
	 */
	public function refusal_message( $error ) {
		$code   = (string) ( $error->code ?? '' );
		$reason = (string) ( $error->decline_code ?? '' );
		switch ( '' === $reason || 'generic_decline' === $reason ? $code : $reason ) {
			case 'insufficient_funds':
				return __( 'Your card does not have enough funds for this payment. Use another card.', 'digicommerce' );
			case 'card_velocity_exceeded':
			case 'withdrawal_count_limit_exceeded':
				return __( 'Your card has reached its limit. Use another card, or contact your bank.', 'digicommerce' );
			case 'expired_card':
				return __( 'Your card has expired. Use another card.', 'digicommerce' );
			case 'incorrect_cvc':
			case 'invalid_cvc':
				return __( 'The security code of your card is wrong. Check it and try again.', 'digicommerce' );
			case 'incorrect_number':
			case 'invalid_number':
				return __( 'The number of your card is wrong. Check it and try again.', 'digicommerce' );
			case 'invalid_expiry_month':
			case 'invalid_expiry_year':
				return __( 'The expiry date of your card is wrong. Check it and try again.', 'digicommerce' );
			case 'incorrect_zip':
			case 'incorrect_address':
				return __( 'Your address does not match the one your bank has for this card. Check it and try again.', 'digicommerce' );
			case 'card_not_supported':
			case 'currency_not_supported':
				return __( 'Your card does not accept this kind of payment. Use another card.', 'digicommerce' );
			case 'authentication_required':
			case 'authentication_not_handled':
			case 'payment_intent_authentication_failure':
			case 'setup_intent_authentication_failure':
				return __( 'Your bank did not confirm this payment. Try again, or use another card.', 'digicommerce' );
			case 'processing_error':
			case 'issuer_not_available':
			case 'reenter_transaction':
				return __( 'Your bank did not answer. Try again in a moment.', 'digicommerce' );
		}
		return 'card_declined' === $code
			? __( 'Your card was declined. Use another card, or contact your bank.', 'digicommerce' )
			: __( 'The payment did not go through. Try again or use another payment method.', 'digicommerce' );
	}

	/**
	 * What the buyer reads when Stripe refuses a request: Stripe's own words in test mode, a plain sentence in live mode.
	 *
	 * @param \Stripe\Exception\ApiErrorException $e Error from Stripe.
	 * @return string
	 */
	public function api_error_message( $e ) {
		return $this->is_test_mode ? $e->getMessage() : __( 'The payment could not be started. Try again in a moment.', 'digicommerce' );
	}

	/**
	 * Amount the checkout charges now: one time products, subscriptions without a trial and signup fees, with VAT and the discount.
	 * The checkout payment and its check both use it, so they always agree.
	 *
	 * @param array  $cart_items Cart items, priced by the server.
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number of the buyer.
	 * @param array  $session_data Session of the buyer, for the discount.
	 * @return array
	 */
	public function calculate_initial_payment( $cart_items, $country, $vat_number, $session_data ) {
		$initial_payment             = 0;
		$has_subscription            = false;
		$has_free_trial              = false;
		$has_signup_fee              = false;
		$charge_subscription_upfront = false;
		$one_time_products_total     = 0;
		$subscription_products_total = 0;
		$subscription_items          = array();

		foreach ( $cart_items as $item ) {
			if ( ! empty( $item['subscription_enabled'] ) ) {
				$has_subscription = true;
				$subscription_items[] = $item;

				// Check for signup fee
				if ( ! empty( $item['subscription_signup_fee'] ) && floatval( $item['subscription_signup_fee'] ) > 0 ) {
					$has_signup_fee = true;
					$initial_payment += floatval( $item['subscription_signup_fee'] );
				}
				
				// Check for free trial
				if ( ! empty( $item['subscription_free_trial'] ) &&
					intval( $item['subscription_free_trial']['duration'] ) > 0 ) {
					$has_free_trial = true;
				} else {
					// No free trial - charge subscription upfront
					$subscription_products_total += floatval( $item['price'] );
					$charge_subscription_upfront = true;
				}
			} else {
				// One-time product
				$one_time_products_total += floatval( $item['price'] );
			}
		}

		// Calculate initial payment
		$initial_payment += $one_time_products_total;

		// For subscriptions without free trial, charge upfront
		if ( $charge_subscription_upfront ) {
			$initial_payment += $subscription_products_total;
		}

		// The discount comes off before VAT, as on the checkout page, the order and PayPal.
		$discount_amount = 0;
		if ( ! empty( $session_data['discount'] ) ) {
			$discount_data   = $session_data['discount'];
			$discount_amount = 'percentage' === $discount_data['type']
				? round( ( $initial_payment * $discount_data['amount'] ) / 100, 2 )
				: min( (float) $discount_data['amount'], $initial_payment );
		}
		$subtotal = $initial_payment - $discount_amount;

		$business_country = DigiCommerce()->get_option( 'business_country' );
		$vat_amount       = 0;
		$tax_rate         = 0;
		$apply_vat        = false;

		if ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) {
			$countries = DigiCommerce()->get_countries();

			if ( $country === $business_country ) {
				// Domestic sale: the VAT of the seller.
				$tax_rate  = $countries[ $business_country ]['tax_rate'] ?? 0;
				$apply_vat = true;
			} elseif ( ! empty( $countries[ $country ]['eu'] ) && ! empty( $countries[ $business_country ]['eu'] ) && ( empty( $vat_number ) || ! DigiCommerce_Orders::instance()->validate_vat_number( $vat_number, $country ) ) ) {
				// EU sale without a valid VAT number: the VAT of the buyer.
				$tax_rate  = $countries[ $country ]['tax_rate'] ?? 0;
				$apply_vat = true;
			}
			$vat_amount = round( $subtotal * $tax_rate, 2 );
		}

		$total = $subtotal + $vat_amount;

		return compact( 'has_subscription', 'has_free_trial', 'has_signup_fee', 'charge_subscription_upfront', 'one_time_products_total', 'subscription_items', 'subtotal', 'vat_amount', 'tax_rate', 'apply_vat', 'discount_amount', 'total' );
	}

	/**
	 * Asks Stripe whether the cart was really paid, before the order is created.
	 * The amount charged now must match the cart to the cent, and a cart with a subscription needs the live subscription made for this same cart.
	 *
	 * @param array  $payment_data IDs sent by the checkout script: customer_id, payment_intent_id, subscription_id.
	 * @param array  $cart_items Cart items, priced by the server.
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number of the buyer.
	 * @param array  $session_data Session of the buyer, for the discount.
	 * @return array Stripe IDs the order owns, by order meta key.
	 * @throws Exception When Stripe does not confirm the payment.
	 */
	public function verify_checkout_payment( $payment_data, $cart_items, $country, $vat_number, $session_data ) {
		$refused     = __( 'Stripe did not confirm this payment, so no order was created.', 'digicommerce' );
		$customer_id = isset( $payment_data['customer_id'] ) ? (string) $payment_data['customer_id'] : '';
		$amounts     = $this->calculate_initial_payment( $cart_items, $country, $vat_number, $session_data );
		$ids         = array();

		// A free cart without subscription owes Stripe nothing.
		if ( $amounts['total'] <= 0 && ! $amounts['has_subscription'] ) {
			return $ids;
		}
		if ( '' === $customer_id ) {
			throw new Exception( esc_html( $refused ) );
		}

		// A short network failure must not refuse a buyer who already paid.
		\Stripe\Stripe::setMaxNetworkRetries( 2 );

		try {
			if ( $amounts['total'] > 0 ) {
				$intent_id = isset( $payment_data['payment_intent_id'] ) ? (string) $payment_data['payment_intent_id'] : '';
				if ( '' === $intent_id ) {
					throw new Exception( esc_html( $refused ) );
				}

				$intent = $this->known[ $intent_id ] ?? \Stripe\PaymentIntent::retrieve( $intent_id );
				if ( 'succeeded' !== $intent->status
					|| $customer_id !== (string) $intent->customer
					|| $this->convert_to_cents( $amounts['total'] ) !== (int) $intent->amount
					|| $this->currency() !== $intent->currency ) {
					throw new Exception( esc_html( $refused ) );
				}
				$ids['_stripe_payment_intent_id'] = $intent->id;
			}

			if ( $amounts['has_subscription'] ) {
				$subscription_id = isset( $payment_data['subscription_id'] ) ? (string) $payment_data['subscription_id'] : '';
				$made_for_cart   = $session_data['stripe_subscription'] ?? array();
				if ( '' === $subscription_id
					|| ( $made_for_cart['id'] ?? '' ) !== $subscription_id
					|| ( $made_for_cart['cart'] ?? '' ) !== DigiCommerce_Checkout::instance()->cart_fingerprint( $cart_items, $session_data['discount'] ?? null, $country, $vat_number ) ) {
					throw new Exception( esc_html( $refused ) );
				}

				$subscription = $this->known[ $subscription_id ] ?? \Stripe\Subscription::retrieve( $subscription_id );
				if ( $customer_id !== (string) $subscription->customer || ! in_array( $subscription->status, array( 'active', 'trialing' ), true ) ) {
					throw new Exception( esc_html( $refused ) );
				}
				$ids['_stripe_subscription_id'] = $subscription->id;
			}
		} catch ( \Stripe\Exception\ApiErrorException $e ) {
			throw new Exception( esc_html( $refused ) );
		}

		return $ids;
	}

	/**
	 * Stripe customer of the buyer, updated with the billing details of this checkout. One request when the customer exists.
	 *
	 * @param array  $billing Billing data.
	 * @param string $session_customer Customer this cart already created at an earlier attempt.
	 * @return string Customer ID.
	 * @throws \Stripe\Exception\ApiErrorException When Stripe refuses the customer.
	 */
	private function get_or_create_customer( $billing, $session_customer = '' ) {
		$data = array(
			'email'    => $billing['email'],
			'name'     => trim( $billing['first_name'] . ' ' . $billing['last_name'] ),
			'phone'    => $billing['phone'],
			'address'  => array(
				'line1'       => $billing['address'],
				'city'        => $billing['city'],
				'postal_code' => $billing['postcode'],
				'state'       => $billing['state'],
				'country'     => $billing['country'],
			),
			'metadata' => array(
				'vat_number' => $billing['vat_number'],
				'company'    => $billing['company'],
				'user_id'    => get_current_user_id() ? get_current_user_id() : 'guest',
			),
		);

		$user_id  = get_current_user_id();
		$existing = $user_id ? (string) get_user_meta( $user_id, '_stripe_customer_id', true ) : '';
		$existing = '' !== $existing ? $existing : (string) $session_customer;

		if ( '' !== $existing ) {
			try {
				return \Stripe\Customer::update( $existing, $data )->id;
			} catch ( \Stripe\Exception\InvalidRequestException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
				// Deleted in Stripe, or from the other mode: a new one is created below.
			}
		}

		$customer = \Stripe\Customer::create( $data );
		if ( $user_id ) {
			update_user_meta( $user_id, '_stripe_customer_id', $customer->id );
		}
		return $customer->id;
	}

	/**
	 * Prepare metadata for Stripe payment
	 *
	 * @param array $cart_items Cart items.
	 * @param array $billing_data Billing data.
	 */
	private function prepare_metadata( $cart_items, $billing_data ) {
		$items_description = array();
		foreach ( $cart_items as $item ) {
			$desc = $item['name'];
			if ( ! empty( $item['variation_name'] ) ) {
				$desc .= ' (' . $item['variation_name'] . ')';
			}
			$items_description[] = $desc;
		}

		return array(
			'customer_email' => $billing_data['email'],
			'customer_name'  => trim( $billing_data['first_name'] . ' ' . $billing_data['last_name'] ),
			'company'        => $billing_data['company'],
			'address'        => $billing_data['address'],
			'city'           => $billing_data['city'],
			'postcode'       => $billing_data['postcode'],
			'state'          => $billing_data['state'],
			'country'        => $billing_data['country'],
			'vat_number'     => $billing_data['vat_number'],
			'items'          => substr( implode( ', ', $items_description ), 0, 499 ),
		);
	}

	/**
	 * Get payment description
	 *
	 * @param array $cart_items Cart items.
	 */
	private function get_payment_description( $cart_items ) {
		$descriptions = array();
		foreach ( $cart_items as $item ) {
			$desc = $item['name'];
			if ( ! empty( $item['variation_name'] ) ) {
				$desc .= ' (' . $item['variation_name'] . ')';
			}
			$descriptions[] = $desc;
		}
		return implode( ', ', $descriptions );
	}

	/**
	 * Get trial period days
	 *
	 * @param array $trial_data Trial data.
	 */
	public function get_trial_period_days( $trial_data ) {
		if ( empty( $trial_data ) || empty( $trial_data['duration'] ) || empty( $trial_data['period'] ) ) {
			return null;
		}

		$duration = intval( $trial_data['duration'] );
		if ( $duration <= 0 ) {
			return null;
		}

		switch ( $trial_data['period'] ) {
			case 'days':
				return $duration;
			case 'weeks':
				return $duration * 7;
			case 'months':
				return $duration * 30;
			default:
				return null;
		}
	}

	/**
	 * Subscription items for Stripe, priced inline on a Stripe product kept for each DigiCommerce product, so no price is created per checkout.
	 *
	 * @param array  $cart_items Cart items.
	 * @param array  $billing_data Billing data.
	 * @param string $intent_id Unused since 1.2.0, kept for callers.
	 * @param bool   $new_products Create the Stripe products again.
	 * @return array
	 */
	public function prepare_subscription_items( $cart_items, $billing_data, $intent_id = '', $new_products = false ) {
		$stripe_items     = array();
		$countries        = DigiCommerce()->get_countries();
		$business_country = DigiCommerce()->get_option( 'business_country' );
		$buyer_country    = $billing_data['country'];
		$vat_rate         = 0;
		$apply_vat        = false;

		// Same VAT rule as the amount charged at checkout.
		if ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) {
			if ( $buyer_country === $business_country ) {
				$vat_rate  = $countries[ $business_country ]['tax_rate'] ?? 0;
				$apply_vat = true;
			} elseif ( ! empty( $countries[ $buyer_country ]['eu'] ) && ! empty( $countries[ $business_country ]['eu'] ) && ( empty( $billing_data['vat_number'] ) || ! DigiCommerce_Orders::instance()->validate_vat_number( $billing_data['vat_number'], $buyer_country ) ) ) {
				$vat_rate  = $countries[ $buyer_country ]['tax_rate'] ?? 0;
				$apply_vat = true;
			}
		}

		foreach ( $cart_items as $item ) {
			if ( empty( $item['subscription_enabled'] ) ) {
				continue;
			}

			// An upgrade renews at the full price of its option, not at the prorated price paid today.
			$base_price = ! empty( $item['meta']['subscription_upgrade'] ) ? floatval( $item['meta']['variation_price'] ) : floatval( $item['price'] );
			$vat_amount = $apply_vat ? round( $base_price * $vat_rate, 2 ) : 0;

			$stripe_items[] = array(
				'price_data' => array(
					'currency'    => $this->currency(),
					'product'     => $this->stripe_product( $item, $new_products ),
					'recurring'   => array( 'interval' => $this->get_stripe_interval( $item['subscription_period'] ) ),
					'unit_amount' => $this->convert_to_cents( $base_price + $vat_amount ),
				),
				'metadata'   => array(
					'base_price'       => $base_price,
					'vat_rate'         => $vat_rate,
					'vat_amount'       => $vat_amount,
					'has_vat'          => $apply_vat ? 'yes' : 'no',
					'country'          => $buyer_country,
					'business_country' => $business_country,
					'vat_type'         => $buyer_country === $business_country ? 'domestic' : ( ! empty( $countries[ $buyer_country ]['eu'] ) ? 'eu' : 'non_eu' ),
				),
			);
		}

		return $stripe_items;
	}

	/**
	 * Stripe product of a DigiCommerce product, created once per mode and kept in the product meta.
	 *
	 * @param array $item Cart item.
	 * @param bool  $renew Create it again, when Stripe lost it.
	 * @return string Stripe product ID.
	 */
	private function stripe_product( $item, $renew = false ) {
		$key = '_digicommerce_stripe_product_' . ( $this->is_test_mode ? 'test' : 'live' );
		$id  = $renew ? '' : (string) get_post_meta( (int) $item['product_id'], $key, true );
		if ( '' === $id ) {
			$id = \Stripe\Product::create(
				array(
					'name'     => $item['name'],
					'metadata' => array( 'digicommerce_product_id' => (int) $item['product_id'] ),
				)
			)->id;
			update_post_meta( (int) $item['product_id'], $key, $id );
		}
		return $id;
	}

	/**
	 * Convert subscription period to Stripe interval
	 *
	 * @param string $period Subscription period.
	 */
	public function get_stripe_interval( $period ) {
		$intervals = array(
			'day'   => 'day',
			'week'  => 'week',
			'month' => 'month',
			'year'  => 'year',
		);

		return isset( $intervals[ $period ] ) ? $intervals[ $period ] : 'month';
	}

	/**
	 * Process refunds for any type of order (normal, subscription, or mixed)
	 *
	 * @param int    $order_id Order ID.
	 * @param float  $amount Refund amount.
	 * @param string $reason Refund reason.
	 * @throws Exception If refund fails.
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		try {
			global $wpdb;

			// Get order details
			$order = DigiCommerce_Orders::instance()->get_order( $order_id );
			if ( ! $order ) {
				throw new Exception( 'Order not found' );
			}

			// Get payment data from order meta
			$payment_intent_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta 
                WHERE order_id = %d AND meta_key = '_stripe_payment_intent_id'",
					$order_id
				)
			);

			// Get subscription ID
			$subscription_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id 
                FROM {$wpdb->prefix}digicommerce_subscription_items si
                WHERE si.order_id = %d",
					$order_id
				)
			);

			$refund_results = array();

			// Handle one-time payment refund if exists
			if ( $payment_intent_id ) {
				try {
					$one_time_refund = $this->process_one_time_refund( $payment_intent_id, $amount );
					if ( $one_time_refund ) {
						$refund_results['one_time'] = $one_time_refund;
					}
				} catch ( Exception $e ) {
					$refund_results['one_time'] = array(
						'status' => 'failed',
						'error'  => $e->getMessage(),
					);
				}
			}

			// Handle subscription refund if exists
			if ( $subscription_id ) {
				try {
					// Get Stripe subscription ID
					$stripe_subscription_id = $wpdb->get_var( // phpcs:ignore
						$wpdb->prepare(
							"SELECT meta_value 
                        FROM {$wpdb->prefix}digicommerce_order_meta 
                        WHERE order_id = %d AND meta_key = '_stripe_subscription_id'",
							$order_id
						)
					);

					if ( $stripe_subscription_id ) {
						$subscription_refund = $this->process_subscription_refund( $order_id, $subscription_id, $stripe_subscription_id, $amount );
						if ( $subscription_refund ) {
							$refund_results['subscription'] = $subscription_refund;
						}
					}
				} catch ( Exception $e ) {
					$refund_results['subscription'] = array(
						'status' => 'failed',
						'error'  => $e->getMessage(),
					);
				}
			}

			// Log refund attempt
			$this->log_refund( $order_id, $amount, $reason, $refund_results );

			// Check if any refund was successful
			$has_success = false;
			foreach ( $refund_results as $result ) {
				if ( isset( $result['status'] ) && 'succeeded' === $result['status'] ) {
					$has_success = true;
					break;
				}
			}

			if ( ! $has_success ) {
				throw new Exception( 'No successful refunds processed' );
			}

			DigiCommerce_Orders::instance()->refunded( $order_id, (float) $amount );

			return $refund_results;

		} catch ( Exception $e ) {
			// Log the error
			$this->log_refund( $order_id, $amount, $reason, array( 'error' => $e->getMessage() ) );
			throw $e;
		}
	}

	/**
	 * Process refund for one-time payment
	 *
	 * @param string $payment_intent_id Payment intent ID.
	 * @param float  $amount Refund amount.
	 * @throws Exception If refund fails.
	 */
	private function process_one_time_refund( $payment_intent_id, $amount ) {
		$payment_intent = \Stripe\PaymentIntent::retrieve( $payment_intent_id );

		if ( empty( $payment_intent->latest_charge ) ) {
			throw new Exception( 'No charge found in payment intent' );
		}

		$charge = \Stripe\Charge::retrieve( $payment_intent->latest_charge );

		if ( $charge->refunded ) {
			throw new Exception( 'Charge has already been refunded' );
		}
		if ( $amount && $this->convert_to_cents( $amount ) > (int) $charge->amount - (int) $charge->amount_refunded ) {
			$amount = $this->convert_from_cents( (int) $charge->amount - (int) $charge->amount_refunded );
		}

		if ( 'succeeded' !== $charge->status ) {
			throw new Exception( 'Charge status is not succeeded: ' . $charge->status ); // phpcs:ignore
		}

		$refund = \Stripe\Refund::create(
			array(
				'charge' => $payment_intent->latest_charge,
				'amount' => $amount ? $this->convert_to_cents( $amount ) : null,
			)
		);

		return array(
			'status'    => $refund->status,
			'amount'    => $amount ? $amount : $this->convert_from_cents( $charge->amount ),
			'refund_id' => $refund->id,
		);
	}

	/**
	 * Process refund for subscription
	 *
	 * @param int    $order_id Order ID.
	 * @param int    $subscription_id Subscription ID.
	 * @param string $stripe_subscription_id Stripe subscription ID.
	 * @param float  $amount Refund amount.
	 * @throws Exception If refund fails.
	 */
	private function process_subscription_refund( $order_id, $subscription_id, $stripe_subscription_id, $amount ) {
		global $wpdb;

		try {
			$refund_result = array();

			// First check if there was a signup fee payment
			$signup_fee_intent_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta 
                WHERE order_id = %d AND meta_key = '_stripe_signup_fee_intent_id'",
					$order_id
				)
			);

			// Get initial subscription payment intent
			$initial_payment_intent_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta 
                WHERE order_id = %d AND meta_key = '_stripe_initial_payment_intent_id'",
					$order_id
				)
			);

			// Process signup fee refund if exists
			if ( $signup_fee_intent_id ) {
				try {
					$payment_intent = \Stripe\PaymentIntent::retrieve( $signup_fee_intent_id );

					if ( ! empty( $payment_intent->latest_charge ) ) {
						// Calculate refund amount for signup fee
						$signup_fee_amount = $this->convert_from_cents( $payment_intent->amount );
						$refund_amount     = min( $amount, $signup_fee_amount );

						$refund = \Stripe\Refund::create(
							array(
								'charge' => $payment_intent->latest_charge,
								'amount' => $this->convert_to_cents( $refund_amount ),
							)
						);

						$refund_result['signup_fee'] = array(
							'status'    => $refund->status,
							'amount'    => $refund_amount,
							'refund_id' => $refund->id,
						);

						// Update remaining amount to refund
						$amount -= $refund_amount;
					}
				} catch ( Exception $e ) {
					$refund_result['signup_fee'] = array(
						'status' => 'failed',
						'error'  => $e->getMessage(),
					);
				}
			}

			// Process initial subscription payment refund if there's remaining amount
			if ( $amount > 0 && $initial_payment_intent_id ) {
				try {
					$payment_intent = \Stripe\PaymentIntent::retrieve( $initial_payment_intent_id );
					if ( ! empty( $payment_intent->latest_charge ) ) {
						$refund = \Stripe\Refund::create(
							array(
								'charge' => $payment_intent->latest_charge,
								'amount' => $this->convert_to_cents( $amount ),
							)
						);

						$refund_result['subscription'] = array(
							'status'    => $refund->status,
							'amount'    => $amount,
							'refund_id' => $refund->id,
						);
					}
				} catch ( Exception $e ) {
					$refund_result['subscription'] = array(
						'status' => 'failed',
						'error'  => $e->getMessage(),
					);
				}
			}

			// Cancel the subscription in Stripe
			try {
				$subscription = \Stripe\Subscription::retrieve( $stripe_subscription_id );
				if ( 'canceled' !== $subscription->status ) {
					$result = $subscription->cancel();
				}
			} catch ( Exception $e ) {
				throw $e;
			}

			// Update subscription status in database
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

			// Add subscription note with all refund details
			$note = esc_html__( 'Subscription cancelled due to refund.', 'digicommerce' );

			$wpdb->insert( // phpcs:ignore
				$wpdb->prefix . 'digicommerce_subscription_meta',
				array(
					'subscription_id' => $subscription_id,
					'meta_key'        => 'note', // phpcs:ignore
					'meta_value'      => $note, // phpcs:ignore
				),
				array( '%d', '%s', '%s' )
			);

			// Fire subscription cancelled action
			do_action( 'digicommerce_subscription_cancelled', $subscription_id );

			// Return combined refund results
			$total_refunded   = 0;
			$refund_status    = 'succeeded';
			$latest_refund_id = '';

			foreach ( $refund_result as $refund ) {
				if ( isset( $refund['amount'] ) ) {
					$total_refunded += $refund['amount'];
				}
				if ( isset( $refund['status'] ) && 'succeeded' !== $refund['status'] ) {
					$refund_status = 'partially_succeeded';
				}
				if ( isset( $refund['refund_id'] ) ) {
					$latest_refund_id = $refund['refund_id'];
				}
			}

			return array(
				'status'    => $refund_status,
				'amount'    => $total_refunded,
				'refund_id' => $latest_refund_id,
				'details'   => $refund_result,
			);

		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * Log refund details
	 *
	 * @param int    $order_id Order ID.
	 * @param float  $amount Refund amount.
	 * @param string $reason Refund reason.
	 * @param array  $results Refund results.
	 */
	private function log_refund( $order_id, $amount, $reason, $results ) {
		global $wpdb;

		$log_data = array(
			'amount'    => $amount,
			'reason'    => $reason,
			'results'   => $results,
			'timestamp' => current_time( 'mysql' ),
		);

		$wpdb->insert( // phpcs:ignore
			$wpdb->prefix . 'digicommerce_order_meta',
			array(
				'order_id'   => $order_id,
				'meta_key'   => 'refund_log', // phpcs:ignore
				'meta_value' => maybe_serialize( $log_data ), // phpcs:ignore
			)
		);
	}

	/**
	 * Whether a one time payment keeps its card for a payment the buyer makes right after, such as an offer on the thank you page.
	 * The checkout form is built with the same answer, since Stripe wants both to match.
	 *
	 * @param array $cart_items Cart items.
	 * @return bool
	 */
	public function save_card_on_session( $cart_items ) {
		/**
		 * Whether the card of this cart stays usable for a payment the buyer makes right after. DigiCommerce Pro says yes when an offer follows.
		 *
		 * @param bool  $save       False by default.
		 * @param array $cart_items Cart items.
		 */
		return (bool) apply_filters( 'digicommerce_stripe_save_card', false, (array) $cart_items );
	}

	/**
	 * Amount in the smallest unit Stripe counts for the store currency: cents, whole yen, or thousandths ending in 0.
	 *
	 * @param float $amount Amount.
	 * @return int
	 */
	public function convert_to_cents( $amount ) {
		switch ( $this->amount_mode() ) {
			case 'zero':
				return (int) round( $amount );
			case 'three':
				return (int) round( $amount * 100 ) * 10;
			case 'whole':
				// Whole units written with two zero decimals.
				return (int) round( $amount ) * 100;
			default:
				return (int) round( $amount * 100 );
		}
	}

	/**
	 * How Stripe counts the store currency: zero decimals, three decimals, whole units with two zero decimals (ISK, UGX), or two decimals.
	 *
	 * @return string zero, three, whole or two.
	 */
	public function amount_mode() {
		$currency = strtoupper( $this->currency() );
		if ( in_array( $currency, self::ZERO_DECIMAL, true ) ) {
			return 'zero';
		}
		if ( in_array( $currency, self::THREE_DECIMAL, true ) ) {
			return 'three';
		}
		return in_array( $currency, array( 'ISK', 'UGX' ), true ) ? 'whole' : 'two';
	}

	/**
	 * Amount from the smallest unit Stripe counts.
	 *
	 * @param int $amount Amount from Stripe.
	 * @return float
	 */
	public function convert_from_cents( $amount ) {
		$divisors = array(
			'zero'  => 1,
			'three' => 1000,
		);
		return $amount / ( $divisors[ $this->amount_mode() ] ?? 100 );
	}

	/**
	 * Get Stripe publishable key
	 */
	public function get_publishable_key() {
		return $this->publishable_key;
	}
}
DigiCommerce_Stripe::instance();
