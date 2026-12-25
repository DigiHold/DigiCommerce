<?php
defined( 'ABSPATH' ) || exit;

/**
 * PayPal Webhook Handler class
 */
class DigiCommerce_PayPal_Webhook {
	/**
	 * Singleton instance
	 *
	 * @var DigiCommerce_PayPal_Webhook
	 */
	private static $instance = null;

	/**
	 * Get the singleton instance
	 *
	 * @return DigiCommerce_PayPal_Webhook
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
		// Add webhook endpoint
		add_action( 'rest_api_init', array( $this, 'register_webhook_endpoint' ) );
		add_action( 'admin_notices', array( $this, 'rejection_notice' ) );
	}

	/**
	 * Register webhook endpoint
	 */
	public function register_webhook_endpoint() {
		register_rest_route(
			'digicommerce/v2',
			'/paypal-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_webhook' ),
				// Permission callback intentionally returns true for payment webhooks
				// Security is handled via signature verification inside the handler
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Main webhook handler
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response Response object.
	 */
	public function handle_webhook( $request ) {
		try {
			// Get request body
			$payload        = $request->get_body();
			$payload_length = strlen( $payload );

			// Parse the JSON payload
			$event = json_decode( $payload );

			// Check for JSON parsing errors
			if ( json_last_error() !== JSON_ERROR_NONE ) {
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => 'Invalid JSON: ' . json_last_error_msg(),
					),
					400
				);
			}

			// Validate event data
			if ( empty( $event ) ) {
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => 'Empty payload',
					),
					400
				);
			}

			if ( ! isset( $event->event_type ) ) {
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => 'Missing event_type',
					),
					400
				);
			}

			if ( ! isset( $event->resource ) ) {
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => 'Missing resource',
					),
					400
				);
			}

			// Only act on events that PayPal signed for this webhook.
			$verified = $this->verify_signature( $request, $payload );
			if ( is_wp_error( $verified ) ) {
				$error_data = $verified->get_error_data();
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => $verified->get_error_message(),
					),
					isset( $error_data['status'] ) ? (int) $error_data['status'] : 401
				);
			}

			// Extract event ID and type for verification and logging
			$event_id   = $event->id ?? 'unknown';
			$event_type = $event->event_type ?? 'unknown';

			// Log basic resource info
			if ( isset( $event->resource ) ) {
				$resource_id = isset( $event->resource->id ) ? $event->resource->id : 'unknown';
			}

			// Process the event based on type
			$processing_result = false;
			switch ( $event_type ) {
				case 'PAYMENT.CAPTURE.COMPLETED':
				case 'PAYMENT.SALE.COMPLETED':
					$processing_result = $this->process_payment_completed( $event );
					break;

				// Refund events - both capture and sale formats
				case 'PAYMENT.CAPTURE.REFUNDED':
				case 'PAYMENT.SALE.REFUNDED':
					$processing_result = $this->process_refund( $event );
					break;

				case 'BILLING.SUBSCRIPTION.ACTIVATED':
				case 'BILLING.SUBSCRIPTION.UPDATED':
				case 'BILLING.SUBSCRIPTION.CANCELLED':
				case 'BILLING.SUBSCRIPTION.SUSPENDED':
				case 'BILLING.SUBSCRIPTION.EXPIRED':
					$processing_result = $this->process_subscription_status_change( $event );
					break;

				case 'BILLING.SUBSCRIPTION.PAYMENT.FAILED':
					$processing_result = $this->process_subscription_payment_failed( $event );
					break;

				case 'CUSTOMER.DISPUTE.CREATED':
				case 'CUSTOMER.DISPUTE.UPDATED':
				case 'CUSTOMER.DISPUTE.RESOLVED':
					$processing_result = $this->process_dispute( $event );
					break;

				default:
					// Not an error, just not a handled event type
			}

			// Always return success
			return new WP_REST_Response(
				array(
					'status'     => 'success',
					'message'    => 'Webhook processed successfully',
					'event_type' => $event_type,
				),
				200
			);

		} catch ( Exception $e ) {
			// Return 200 even on errors to prevent PayPal from retrying
			return new WP_REST_Response(
				array(
					'status'  => 'success', // Still return success to prevent retries
					'message' => 'Webhook acknowledged',
				),
				200
			);
		}
	}

	/**
	 * Check with PayPal that it signed this event for one of this site's webhooks.
	 *
	 * Webhook IDs are tried in order: the PayPal Webhook ID setting, the last ID that
	 * worked, then the webhooks PayPal lists for this site's webhook URL.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @param string          $payload Raw request body, already validated as JSON.
	 * @return true|WP_Error True when PayPal confirms the signature.
	 */
	private function verify_signature( $request, $payload ) {
		$headers = array(
			'auth_algo'         => (string) $request->get_header( 'paypal-auth-algo' ),
			'cert_url'          => (string) $request->get_header( 'paypal-cert-url' ),
			'transmission_id'   => (string) $request->get_header( 'paypal-transmission-id' ),
			'transmission_sig'  => (string) $request->get_header( 'paypal-transmission-sig' ),
			'transmission_time' => (string) $request->get_header( 'paypal-transmission-time' ),
		);

		// Cheap checks first, so forged requests never reach the PayPal API.
		$cert      = wp_parse_url( $headers['cert_url'] );
		$cert_host = strtolower( $cert['host'] ?? '' );
		if ( in_array( '', $headers, true )
			|| 'SHA256withRSA' !== $headers['auth_algo']
			|| 'https' !== ( $cert['scheme'] ?? '' )
			|| ! preg_match( '/(^|\.)paypal\.com$/', $cert_host ) ) {
			return new WP_Error( 'paypal_unsigned', 'Missing or invalid PayPal signature headers', array( 'status' => 401 ) );
		}

		$access_token = $this->get_access_token();
		if ( is_wp_error( $access_token ) ) {
			return $this->reject( $access_token, $headers );
		}

		$paypal    = DigiCommerce_PayPal::instance();
		$cache_key = 'digicommerce_paypal_webhook_id_' . md5( $paypal->get_api_url() );
		$tried     = array();
		$ids       = array(
			trim( (string) DigiCommerce()->get_option( 'paypal_webhook_id', '' ) ),
			(string) get_option( $cache_key, '' ),
		);

		for ( $pass = 0; $pass < 2; $pass++ ) {
			if ( 1 === $pass ) {
				$ids = $this->find_webhook_ids( $access_token );
				if ( is_wp_error( $ids ) ) {
					return $this->reject( $ids, $headers );
				}
			}

			foreach ( $ids as $webhook_id ) {
				if ( '' === $webhook_id || in_array( $webhook_id, $tried, true ) ) {
					continue;
				}
				$tried[] = $webhook_id;

				$result = $this->request_signature_check( $access_token, $headers, $webhook_id, $payload );
				if ( is_wp_error( $result ) ) {
					return $this->reject( $result, $headers );
				}
				if ( true === $result ) {
					if ( get_option( $cache_key, '' ) !== $webhook_id ) {
						update_option( $cache_key, $webhook_id, false );
					}
					return true;
				}
			}
		}

		$error = empty( $tried )
			? new WP_Error( 'paypal_no_webhook_id', 'No PayPal webhook found for this site', array( 'status' => 401 ) )
			: new WP_Error( 'paypal_bad_signature', 'Invalid PayPal signature', array( 'status' => 401 ) );

		return $this->reject( $error, $headers );
	}

	/**
	 * Remember a rejected event so the admin notice can report it, then return the error.
	 *
	 * @param WP_Error $error   Error to return.
	 * @param array    $headers PayPal transmission headers.
	 * @return WP_Error
	 */
	private function reject( $error, $headers ) {
		update_option(
			'digicommerce_paypal_webhook_last_error',
			array(
				'time'            => time(),
				'code'            => $error->get_error_code(),
				'transmission_id' => $headers['transmission_id'],
			),
			false
		);

		return $error;
	}

	/**
	 * PayPal access token, cached for a few minutes.
	 *
	 * @return string|WP_Error
	 */
	private function get_access_token() {
		$paypal = DigiCommerce_PayPal::instance();
		$key    = 'digicommerce_paypal_token_' . md5( $paypal->get_api_url() . DigiCommerce()->get_option( 'paypal_client_id', '' ) );
		$token  = get_transient( $key );
		if ( is_string( $token ) && '' !== $token ) {
			return $token;
		}

		try {
			$token = $paypal->get_access_token();
		} catch ( Exception $e ) {
			return new WP_Error( 'paypal_unavailable', 'Could not reach PayPal to verify the webhook', array( 'status' => 503 ) );
		}

		set_transient( $key, $token, 15 * MINUTE_IN_SECONDS );
		return $token;
	}

	/**
	 * Ask PayPal to verify the signature of an event.
	 *
	 * The raw body goes in unchanged: decoding and encoding it again can alter it
	 * and PayPal would then reject a genuine signature.
	 *
	 * @param string $access_token PayPal access token.
	 * @param array  $headers      PayPal transmission headers.
	 * @param string $webhook_id   PayPal webhook ID.
	 * @param string $payload      Raw request body.
	 * @return bool|WP_Error True if verified, false if PayPal rejects it, WP_Error if PayPal could not be reached.
	 */
	private function request_signature_check( $access_token, $headers, $webhook_id, $payload ) {
		$body = '{';
		foreach ( $headers as $key => $value ) {
			$body .= wp_json_encode( $key ) . ':' . wp_json_encode( $value ) . ',';
		}
		$body .= '"webhook_id":' . wp_json_encode( $webhook_id ) . ',"webhook_event":' . $payload . '}';

		$response = wp_remote_post(
			DigiCommerce_PayPal::instance()->get_api_url() . '/v1/notifications/verify-webhook-signature',
			array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $access_token,
					'Content-Type'  => 'application/json',
				),
				'body'    => $body,
			)
		);

		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );

		// An unknown webhook ID is a wrong candidate, not an outage.
		if ( 400 === $code || 404 === $code ) {
			return false;
		}

		if ( 200 !== $code ) {
			return new WP_Error( 'paypal_unavailable', 'Could not reach PayPal to verify the webhook', array( 'status' => 503 ) );
		}

		$result = json_decode( wp_remote_retrieve_body( $response ), true );

		return isset( $result['verification_status'] ) && 'SUCCESS' === $result['verification_status'];
	}

	/**
	 * Webhook IDs that PayPal lists for this site's webhook URL, same host first.
	 *
	 * The list is cached for ten minutes, which also caps how often PayPal is asked.
	 *
	 * @param string $access_token PayPal access token.
	 * @return array|WP_Error
	 */
	private function find_webhook_ids( $access_token ) {
		$paypal = DigiCommerce_PayPal::instance();
		$key    = 'digicommerce_paypal_webhook_ids_' . md5( $paypal->get_api_url() );
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_remote_get(
			$paypal->get_api_url() . '/v1/notifications/webhooks',
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $access_token ),
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'paypal_unavailable', 'Could not reach PayPal to verify the webhook', array( 'status' => 503 ) );
		}

		$data     = json_decode( wp_remote_retrieve_body( $response ), true );
		$endpoint = wp_parse_url( rest_url( 'digicommerce/v2/paypal-webhook' ) );
		$host     = $this->bare_host( $endpoint['host'] ?? '' );
		$route    = '/digicommerce/v2/paypal-webhook';
		$same     = array();
		$other    = array();

		foreach ( (array) ( $data['webhooks'] ?? array() ) as $webhook ) {
			if ( empty( $webhook['id'] ) || empty( $webhook['url'] ) || false === strpos( $webhook['url'], $route ) ) {
				continue;
			}
			$url = wp_parse_url( $webhook['url'] );
			if ( $this->bare_host( $url['host'] ?? '' ) === $host ) {
				$same[] = $webhook['id'];
			} else {
				$other[] = $webhook['id'];
			}
		}

		$ids = array_merge( $same, $other );
		set_transient( $key, $ids, 10 * MINUTE_IN_SECONDS );

		return $ids;
	}

	/**
	 * Host name without www, lowercased.
	 *
	 * @param string $host Host.
	 * @return string
	 */
	private function bare_host( $host ) {
		return preg_replace( '/^www\./', '', strtolower( $host ) );
	}

	/**
	 * Warn admins when a PayPal event that looked genuine was rejected in the last three days.
	 */
	public function rejection_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$last = get_option( 'digicommerce_paypal_webhook_last_error' );
		if ( empty( $last['time'] ) || empty( $last['code'] ) || 'paypal_bad_signature' !== $last['code'] || ( time() - (int) $last['time'] ) > 3 * DAY_IN_SECONDS ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			wp_kses(
				sprintf(
					/* translators: 1: date and time, 2: settings URL */
					__( 'DigiCommerce rejected a PayPal webhook event on %1$s because PayPal did not confirm its signature. If a payment or subscription change is missing, check the PayPal Webhook ID in <a href="%2$s">DigiCommerce payment settings</a>.', 'digicommerce' ),
					esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ) ),
					esc_url( admin_url( 'admin.php?page=digicommerce-settings&tab=payment' ) )
				),
				array( 'a' => array( 'href' => array() ) )
			)
		);
	}

	/**
	 * Process a payment completion event
	 *
	 * @param object $event The webhook event.
	 * @return bool Success status.
	 */
	private function process_payment_completed( $event ) {
		try {
			global $wpdb;
			$resource   = $event->resource;
			$event_type = $event->event_type ?? 'unknown';

			// Get the capture ID and PayPal order ID
			$capture_id      = isset( $resource->id ) ? $resource->id : null;
			$paypal_order_id = null;

			// Use appropriate meta key based on event type
			$id_meta_key = '_paypal_capture_id';
			if ( 'PAYMENT.SALE.COMPLETED' === $event_type ) {
				$id_meta_key = '_paypal_sale_id';
			}

			if ( isset( $resource->supplementary_data ) &&
				isset( $resource->supplementary_data->related_ids ) &&
				isset( $resource->supplementary_data->related_ids->order_id ) ) {
				$paypal_order_id = $resource->supplementary_data->related_ids->order_id;
			}

			// We need the capture ID to proceed
			if ( ! $capture_id ) {
				return false;
			}

			// Determine if this is a subscription-related payment
			$is_subscription_payment = false;
			$billing_agreement_id    = null;

			// Check multiple possible locations for billing agreement ID
			if ( isset( $resource->billing_agreement_id ) ) {
				$billing_agreement_id    = $resource->billing_agreement_id;
				$is_subscription_payment = true;
			} elseif ( isset( $resource->supplementary_data ) &&
					isset( $resource->supplementary_data->related_ids ) &&
					isset( $resource->supplementary_data->related_ids->billing_agreement_id ) ) {
				$billing_agreement_id    = $resource->supplementary_data->related_ids->billing_agreement_id;
				$is_subscription_payment = true;
			}

			// Find the order using PayPal order ID
			$order_id = null;
			if ( $paypal_order_id ) {
				$order_id = $wpdb->get_var( // phpcs:ignore
					$wpdb->prepare(
						"SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta 
						WHERE meta_key = %s AND meta_value = %s AND order_id > 0",
						'_paypal_order_id',
						$paypal_order_id
					)
				);
			}

			if ( $order_id ) {
				// Check if this payment ID is already linked to this order
				$exists = $wpdb->get_var( // phpcs:ignore
					$wpdb->prepare(
						"SELECT COUNT(*) FROM {$wpdb->prefix}digicommerce_order_meta 
						WHERE order_id = %d AND meta_key = %s",
						$order_id,
						$id_meta_key
					)
				);

				if ( ! $exists ) {
					// Add the payment ID to the order
					$wpdb->insert( // phpcs:ignore
						$wpdb->prefix . 'digicommerce_order_meta',
						array(
							'order_id'   => $order_id,
							'meta_key'   => $id_meta_key, // phpcs:ignore
							'meta_value' => $capture_id, // phpcs:ignore
						),
						array( '%d', '%s', '%s' )
					);
				}
			} else {
				// Store the payment ID temporarily with order_id = 0
				$this->store_paypal_id( $capture_id, $id_meta_key );
			}

			// Process subscription payment if applicable
			if ( $is_subscription_payment && $billing_agreement_id ) {
				$paid = $resource->amount->total ?? ( $resource->amount->value ?? null );
				$when = ! empty( $resource->create_time ) ? strtotime( (string) $resource->create_time ) : false;
				$this->process_subscription_renewal_payment( $billing_agreement_id, $capture_id, null !== $paid ? (float) $paid : null, $when ? $when : time() );
			}

			return true;

		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Store a PayPal ID in the database for future reference
	 *
	 * @param string $id The PayPal ID to store.
	 * @param string $meta_key The meta key to use for storage.
	 */
	private function store_paypal_id( $id, $meta_key ) {
		global $wpdb;

		// Check if this ID is already in the database
		$exists = $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->prefix}digicommerce_order_meta 
				WHERE meta_key = %s AND meta_value = %s",
				$meta_key,
				$id
			)
		);

		if ( ! $exists ) {
			// We're not attaching to a specific order yet, just recording the ID
			// This is useful for future lookups, especially with refunds
			$wpdb->insert( // phpcs:ignore
				$wpdb->prefix . 'digicommerce_order_meta',
				array(
					'order_id'   => 0, // Placeholder, can be updated later
					'meta_key'   => $meta_key, // phpcs:ignore
					'meta_value' => $id, // phpcs:ignore
				),
				array( '%d', '%s', '%s' )
			);
		}
	}

	/**
	 * Process a refund event
	 *
	 * @param object $event The webhook event.
	 * @return bool Success status.
	 */
	private function process_refund( $event ) {
		global $wpdb;

		try {
			// Get refund ID
			$refund_id = $event->resource->id ?? '';

			// Handle different event types
			$event_type = $event->event_type ?? '';
			$payment_id = null;

			if ( 'PAYMENT.SALE.REFUNDED' === $event_type ) {
				// For subscription payments
				$payment_id = $event->resource->sale_id ?? '';
			} elseif ( 'PAYMENT.CAPTURE.REFUNDED' === $event_type ) {
				// For regular payments
				// Attempt to get ID from different possible fields
				if ( isset( $event->resource->links ) ) {
					foreach ( $event->resource->links as $link ) {
						if ( isset( $link->rel ) && 'up' === $link->rel && isset( $link->href ) ) {
							$parts      = explode( '/', $link->href );
							$payment_id = end( $parts );
							break;
						}
					}
				}

				// If not found in links, try other fields
				if ( ! $payment_id && isset( $event->resource->parent_payment ) ) {
					$payment_id = $event->resource->parent_payment;
				}

				if ( ! $payment_id && isset( $event->resource->parent_id ) ) {
					$payment_id = $event->resource->parent_id;
				}
			}

			if ( empty( $payment_id ) ) {
				return false;
			}

			// Only the order holding this exact PayPal payment: a refund of anything else (another site on the same PayPal account, a renewal payment) changes no order here.
			$order_id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta WHERE meta_key IN ('_paypal_capture_id', '_paypal_sale_id', '_paypal_order_id') AND meta_value = %s AND order_id > 0 ORDER BY id DESC LIMIT 1",
					$payment_id
				)
			);
			if ( ! $order_id ) {
				return true;
			}

			// PayPal sends an event again when it got no answer in time: a refund already recorded is done.
			if ( $refund_id && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = 'paypal_refund_id' AND meta_value = %s LIMIT 1", $order_id, $refund_id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return true;
			}

			// A partial refund made at PayPal keeps the order, its licenses and its subscription: a note records it.
			$full = $this->fully_refunded( $event_type, $payment_id );
			if ( true !== $full ) {
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'digicommerce_order_meta',
					array(
						'order_id'   => $order_id,
						'meta_key'   => 'paypal_refund_id', // phpcs:ignore WordPress.DB.SlowDBQuery
						'meta_value' => $refund_id, // phpcs:ignore WordPress.DB.SlowDBQuery
					),
					array( '%d', '%s', '%s' )
				);
				$amount = ( $event->resource->amount->value ?? ( $event->resource->amount->total ?? '?' ) ) . ' ' . ( $event->resource->amount->currency_code ?? ( $event->resource->amount->currency ?? '' ) );
				$note   = null === $full
					? sprintf( /* translators: 1: amount and currency, 2: PayPal refund ID */ __( 'Refund of %1$s made in PayPal (refund %2$s), but PayPal did not say whether the whole payment is refunded. The order is unchanged: check it in PayPal and mark it refunded here if needed.', 'digicommerce' ), $amount, $refund_id )
					: sprintf( /* translators: 1: amount and currency, 2: PayPal refund ID */ __( 'Partial refund of %1$s made in PayPal (refund %2$s). The order, its licenses and its subscription are unchanged.', 'digicommerce' ), $amount, $refund_id );
				$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prefix . 'digicommerce_order_notes',
					array(
						'order_id' => $order_id,
						'content'  => $note,
						'author'   => 'PayPal',
						'date'     => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s' )
				);
				return true;
			}

			// Start transaction
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore

			try {
				// Update order status to refunded
				$updated = $wpdb->update( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_orders',
					array(
						'status'        => 'refunded',
						'date_modified' => current_time( 'mysql' ),
					),
					array( 'id' => $order_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				// Store refund ID
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_order_meta',
					array(
						'order_id'   => $order_id,
						'meta_key'   => 'paypal_refund_id', // phpcs:ignore
						'meta_value' => $refund_id, // phpcs:ignore
					),
					array( '%d', '%s', '%s' )
				);

				// Add order note
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_order_notes',
					array(
						'order_id' => $order_id,
						'content'  => sprintf(
							'Order refunded in PayPal. Refund ID: %s, Payment ID: %s',
							$refund_id,
							$payment_id
						),
						'author'   => 'PayPal',
						'date'     => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s' )
				);

				// Check for subscription
				$subscription_id = $wpdb->get_var( // phpcs:ignore
					$wpdb->prepare(
						"SELECT si.subscription_id 
						FROM {$wpdb->prefix}digicommerce_subscription_items si
						WHERE si.order_id = %d",
						$order_id
					)
				);

				if ( $subscription_id ) {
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
							'meta_value'      => esc_html__( 'Subscription cancelled due to refund in PayPal.', 'digicommerce' ), // phpcs:ignore
						),
						array( '%d', '%s', '%s' )
					);

					do_action( 'digicommerce_subscription_cancelled', $subscription_id );
				}

				$wpdb->query( 'COMMIT' ); // phpcs:ignore

				// Trigger refund action
				DigiCommerce_Orders::instance()->refunded( $order_id, 0 );
				return true;
			} catch ( Exception $e ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore
				return false;
			}
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * A PayPal dispute on a payment of the shop: noted on its order, and handed to DigiCommerce Pro.
	 *
	 * @param object $event The webhook event.
	 * @return bool
	 */
	private function process_dispute( $event ) {
		global $wpdb;
		$dispute = $event->resource ?? null;
		$capture = (string) ( $dispute->disputed_transactions[0]->seller_transaction_id ?? '' );
		if ( '' === $capture ) {
			return true;
		}
		$order_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta WHERE meta_key IN ('_paypal_capture_id', '_paypal_sale_id') AND meta_value = %s AND order_id > 0 LIMIT 1", $capture ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $order_id ) {
			return true;
		}
		// A new dispute on the same order replaces the one stored before, with its status.
		$stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_paypal_dispute_id'", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '' !== $stored && $stored !== (string) ( $dispute->dispute_id ?? '' ) ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key IN ('_paypal_dispute_id', '_dispute_status')", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$stored = '';
		}
		if ( '' === $stored ) {
			$wpdb->insert( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => $order_id, 'meta_key' => '_paypal_dispute_id', 'meta_value' => (string) ( $dispute->dispute_id ?? '' ) ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
		}
		// A note when the status changes; PayPal sending the same event again adds nothing.
		$status = (string) ( $dispute->status ?? '' );
		if ( $status !== (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_dispute_status'", $order_id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => $order_id, 'meta_key' => '_dispute_status' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
			$wpdb->insert( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => $order_id, 'meta_key' => '_dispute_status', 'meta_value' => $status ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
			DigiCommerce_Orders::instance()->add_order_note(
				$order_id,
				sprintf(
					/* translators: 1: dispute status, 2: reason */
					__( 'PayPal dispute: %1$s (reason: %2$s).', 'digicommerce' ),
					strtolower( str_replace( '_', ' ', $status ) ),
					strtolower( str_replace( '_', ' ', (string) ( $dispute->reason ?? '' ) ) )
				)
			);
		}

		/**
		 * A dispute was opened, changed or closed on an order paid with PayPal.
		 *
		 * @param object $dispute  PayPal dispute.
		 * @param int    $order_id Order ID.
		 * @param string $type     PayPal event type.
		 */
		do_action( 'digicommerce_paypal_dispute', $dispute, $order_id, (string) ( $event->event_type ?? '' ) );
		return true;
	}

	/**
	 * Whether PayPal refunded the whole payment.
	 *
	 * @param string $event_type PAYMENT.CAPTURE.REFUNDED or PAYMENT.SALE.REFUNDED.
	 * @param string $payment_id Capture or sale ID.
	 * @return bool|null Null when PayPal could not be asked.
	 */
	private function fully_refunded( $event_type, $payment_id ) {
		$paypal   = DigiCommerce_PayPal::instance();
		$path     = 'PAYMENT.SALE.REFUNDED' === $event_type ? '/v1/payments/sale/' : '/v2/payments/captures/';
		$response = wp_remote_get(
			$paypal->get_api_url() . $path . rawurlencode( $payment_id ),
			array(
				'timeout' => 20,
				'headers' => array( 'Authorization' => 'Bearer ' . $paypal->get_access_token() ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$payment = json_decode( wp_remote_retrieve_body( $response ), true );
		return 'REFUNDED' === strtoupper( (string) ( $payment['status'] ?? ( $payment['state'] ?? '' ) ) );
	}

	/**
	 * Hands a paid renewal to DigiCommerce Pro, which records it as an order. The checkout order holds the first sale when
	 * it charged something: a sale made within 12 hours of that order, before any other, is that payment. Every period
	 * lasts at least a day, so a later sale is a renewal.
	 *
	 * @param int    $subscription_id Subscription ID.
	 * @param string $sale_id PayPal sale.
	 * @param float  $amount Amount paid.
	 * @param int    $paid_at When PayPal took it.
	 */
	private function renewal_order( $subscription_id, $sale_id, $amount, $paid_at ) {
		global $wpdb;
		if ( '' === $sale_id || ! ( (float) $amount > 0 ) ) {
			return;
		}
		$first = $wpdb->get_row( $wpdb->prepare( "SELECT o.id, o.total, o.date_created FROM {$wpdb->prefix}digicommerce_subscription_items si JOIN {$wpdb->prefix}digicommerce_orders o ON o.id = si.order_id WHERE si.subscription_id = %d ORDER BY si.id LIMIT 1", $subscription_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( $first && (float) $first->total > 0 && abs( $paid_at - (int) get_gmt_from_date( $first->date_created, 'U' ) ) < 12 * HOUR_IN_SECONDS ) {
			// Only completed payments count: a failed first attempt that PayPal retries is still the checkout payment.
			$other = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}digicommerce_subscription_meta WHERE subscription_id = %d AND meta_key = 'payment_transaction' AND meta_value LIKE %s AND meta_value NOT LIKE %s", $subscription_id, '%' . $wpdb->esc_like( '"status":"completed"' ) . '%', '%' . $wpdb->esc_like( '"' . $sale_id . '"' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			if ( ! $other ) {
				// The checkout order keeps its own sale, so its refund takes this payment and never a renewal.
				if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_paypal_capture_id' LIMIT 1", $first->id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->insert( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => (int) $first->id, 'meta_key' => '_paypal_capture_id', 'meta_value' => $sale_id ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
				}
				return;
			}
		}

		/** This action is documented in includes/gateways/class-digicommerce-stripe-webhook.php */
		do_action(
			'digicommerce_subscription_renewal_paid',
			$subscription_id,
			array(
				'gateway'     => 'paypal',
				'transaction' => $sale_id,
				'amount'      => round( (float) $amount, 2 ),
				'payment_id'  => $sale_id,
			)
		);
	}

	/**
	 * Process a subscription renewal payment
	 *
	 * @param string $billing_agreement_id The PayPal billing agreement ID.
	 * @param string $capture_id The capture/sale ID for this payment.
	 * @param float  $amount Amount of the payment, when PayPal sent it.
	 * @param int    $paid_at When PayPal took the payment, as a Unix time.
	 * @return bool Success status.
	 * @throws Exception If it fails.
	 */
	private function process_subscription_renewal_payment( $billing_agreement_id, $capture_id, $amount = null, $paid_at = 0 ) {
		global $wpdb;

		try {
			// Get local subscription ID
			$local_subscription_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id 
					FROM {$wpdb->prefix}digicommerce_subscription_items si
					JOIN {$wpdb->prefix}digicommerce_order_meta om ON si.order_id = om.order_id
					WHERE om.meta_key IN ('_paypal_subscription_id', 'paypal_subscription_id') 
					AND om.meta_value = %s",
					$billing_agreement_id
				)
			);

			// A subscription in the trash is left alone: PayPal events never bring it back.
			if ( ! $local_subscription_id || 'trash' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}digicommerce_subscriptions WHERE id = %d", $local_subscription_id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return false;
			}

			// A paid renewal gets its order on every delivery, whatever PayPal says of the subscription now: the order is made once.
			$this->renewal_order( (int) $local_subscription_id, (string) $capture_id, $amount, $paid_at ? (int) $paid_at : time() );

			// PayPal sends an event again when it got no answer in time: a payment already recorded is not counted twice.
			if ( $capture_id && $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}digicommerce_subscription_meta WHERE subscription_id = %d AND meta_key = 'payment_transaction' AND meta_value LIKE %s LIMIT 1", $local_subscription_id, '%' . $wpdb->esc_like( '"' . $capture_id . '"' ) . '%' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return true;
			}

			// Get the PayPal instance
			$paypal = DigiCommerce_PayPal::instance();

			// First verify the payment with PayPal API
			try {
				// Get access token
				$access_token = $paypal->get_access_token();

				// Get subscription details from PayPal API
				$api_url = $paypal->get_api_url() . "/v1/billing/subscriptions/{$billing_agreement_id}";

				$response = wp_remote_get(
					$api_url,
					array(
						'headers' => array(
							'Authorization' => 'Bearer ' . $access_token,
							'Content-Type'  => 'application/json',
						),
					),
				);

				if ( is_wp_error( $response ) ) {
					return false;
				}

				$subscription = json_decode( wp_remote_retrieve_body( $response ), true );

				// Verify subscription is active
				if ( ! isset( $subscription['status'] ) || 'ACTIVE' !== $subscription['status'] ) {
					return false;
				}
			} catch ( Exception $e ) {
				// If we can't verify with PayPal, don't proceed
				return false;
			}

			// Get subscription details from database to determine billing period
			$db_subscription = $wpdb->get_row( // phpcs:ignore
				$wpdb->prepare(
					"SELECT * FROM {$wpdb->prefix}digicommerce_subscriptions WHERE id = %d",
					$local_subscription_id
				)
			);

			if ( ! $db_subscription ) {
				return false;
			}

			// The next billing date PayPal plans, or one period from now when PayPal does not give it.
			$next_time    = isset( $subscription['billing_info']['next_billing_time'] ) ? strtotime( $subscription['billing_info']['next_billing_time'] ) : false;
			$next_payment = $next_time ? gmdate( 'Y-m-d H:i:s', $next_time ) : gmdate( 'Y-m-d H:i:s', strtotime( '+1 ' . $db_subscription->billing_period ) );

			// Begin transaction
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore

			try {
				// Update subscription next payment date
				$wpdb->update( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_subscriptions',
					array(
						'next_payment'  => $next_payment,
						'date_modified' => current_time( 'mysql' ),
						'status'        => 'active',
					),
					array( 'id' => $local_subscription_id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);

				// Get all orders for this subscription
				$order_ids = $wpdb->get_col( // phpcs:ignore
					$wpdb->prepare(
						"SELECT order_id FROM {$wpdb->prefix}digicommerce_subscription_items 
						WHERE subscription_id = %d",
						$local_subscription_id
					)
				);

				if ( ! empty( $order_ids ) ) {
					// Licenses of these orders and licenses upgraded by them follow the renewal; a revoked license stays revoked.
					DigiCommerce_Orders::instance()->extend_licenses( $order_ids, $next_payment );
				}

				// Record payment in subscription meta
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_subscription_meta',
					array(
						'subscription_id' => $local_subscription_id,
						'meta_key'        => 'payment_transaction', // phpcs:ignore
						'meta_value'      => wp_json_encode( // phpcs:ignore
							array(
								'transaction_id' => $capture_id,
								'date'           => current_time( 'mysql' ),
								'status'         => 'completed',
							)
						),
					),
					array( '%d', '%s', '%s' )
				);

				// Add subscription note
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_subscription_meta',
					array(
						'subscription_id' => $local_subscription_id,
						'meta_key'        => 'note', // phpcs:ignore
						'meta_value'      => sprintf( // phpcs:ignore
							// translators: %s is the next payment date.
							esc_html__( 'Subscription payment received. License expiration extended to %s', 'digicommerce' ),
							wp_date( get_option( 'date_format' ), strtotime( $next_payment . ' UTC' ) )
						),
					),
					array( '%d', '%s', '%s' )
				);

				$wpdb->query( 'COMMIT' ); // phpcs:ignore
				do_action( 'digicommerce_subscription_renewal_processed', $local_subscription_id, $next_payment );

				return true;
			} catch ( Exception $e ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore
				throw $e;
			}
		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Process a subscription status change event
	 *
	 * @param object $event The webhook event.
	 * @return bool Success status.
	 */
	private function process_subscription_status_change( $event ) {
		global $wpdb;

		try {
			if ( ! isset( $event->resource->id ) || ! isset( $event->resource->status ) ) {
				return false;
			}

			$subscription_id = $event->resource->id;
			$paypal_status   = $event->resource->status;

			// Get local subscription ID and current status
			$subscription_data = $wpdb->get_row( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id, s.status as current_status
					FROM {$wpdb->prefix}digicommerce_subscription_items si
					JOIN {$wpdb->prefix}digicommerce_order_meta om ON si.order_id = om.order_id
					JOIN {$wpdb->prefix}digicommerce_subscriptions s ON si.subscription_id = s.id
					WHERE om.meta_key IN ('_paypal_subscription_id', 'paypal_subscription_id') 
					AND om.meta_value = %s",
					$subscription_id
				)
			);

			if ( ! $subscription_data ) {
				return false;
			}

			$local_subscription_id = $subscription_data->subscription_id;
			$current_status        = $subscription_data->current_status;
			if ( 'trash' === $current_status ) {
				return false;
			}

			// Map PayPal status to local status
			$status_map = array(
				'ACTIVE'    => 'active',
				'SUSPENDED' => 'paused',
				'CANCELLED' => 'cancelled',
				'EXPIRED'   => 'expired',
			);

			// A status the shop does not know (APPROVAL_PENDING, APPROVED) changes nothing.
			if ( ! isset( $status_map[ $paypal_status ] ) ) {
				return true;
			}
			$new_status = $status_map[ $paypal_status ];

			// Only update if status actually changed
			if ( $current_status !== $new_status ) {
				// Update subscription status
				$wpdb->update( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_subscriptions',
					array(
						'status'        => $new_status,
						'date_modified' => current_time( 'mysql' ),
					),
					array( 'id' => $local_subscription_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				// If cancelled, cancel all pending schedules
				if ( 'cancelled' === $new_status ) {
					$wpdb->update( // phpcs:ignore
						$wpdb->prefix . 'digicommerce_subscription_schedule',
						array( 'status' => 'cancelled' ),
						array(
							'subscription_id' => $local_subscription_id,
							'status'          => 'pending',
						),
						array( '%s' ),
						array( '%d', '%s' )
					);
				}

				// Add subscription note
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_subscription_meta',
					array(
						'subscription_id' => $local_subscription_id,
						'meta_key'        => 'note', // phpcs:ignore
						'meta_value'      => sprintf( // phpcs:ignore
							// translators: %1$s is the current status, %2$s is the new status.
							esc_html__( 'Subscription status changed from %1$s to %2$s in PayPal.', 'digicommerce' ),
							$current_status,
							$new_status
						),
					),
					array( '%d', '%s', '%s' )
				);

				// An end decided at PayPal ends what the subscription gave, like a cancellation in the shop.
				if ( 'cancelled' === $new_status ) {
					do_action( 'digicommerce_subscription_cancelled', $local_subscription_id );
				} elseif ( 'expired' === $new_status ) {
					do_action( 'digicommerce_subscription_expired', $local_subscription_id );
				}

				do_action( 'digicommerce_subscription_updated', $local_subscription_id, $new_status );
			}

			return true;

		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Process a subscription payment failure event
	 *
	 * @param object $event The webhook event.
	 * @return bool Success status.
	 */
	private function process_subscription_payment_failed( $event ) {
		global $wpdb;

		try {
			if ( ! isset( $event->resource->id ) ) {
				return false;
			}

			$subscription_id = $event->resource->id;

			// Get local subscription ID
			$local_subscription_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id 
					FROM {$wpdb->prefix}digicommerce_subscription_items si
					JOIN {$wpdb->prefix}digicommerce_order_meta om ON si.order_id = om.order_id
					WHERE om.meta_key IN ('_paypal_subscription_id', 'paypal_subscription_id') 
					AND om.meta_value = %s",
					$subscription_id
				)
			);

			if ( ! $local_subscription_id ) {
				return false;
			}

			// Extract transaction details
			$transaction_id = isset( $event->resource->id ) ? $event->resource->id : null;
			$amount         = 0;
			$currency       = '';

			if ( isset( $event->resource->amount ) ) {
				$amount = isset( $event->resource->amount->value ) ? $event->resource->amount->value :
						( isset( $event->resource->amount->total ) ? $event->resource->amount->total : 0 );

				$currency = isset( $event->resource->amount->currency_code ) ? $event->resource->amount->currency_code :
							( isset( $event->resource->amount->currency ) ? $event->resource->amount->currency : '' );
			}

			// Store the failed attempt next to the payments of the subscription.
			$wpdb->insert( // phpcs:ignore
				$wpdb->prefix . 'digicommerce_subscription_meta',
				array(
					'subscription_id' => $local_subscription_id,
					'meta_key'        => 'payment_transaction', // phpcs:ignore
					'meta_value'      => wp_json_encode( // phpcs:ignore
						array(
							'transaction_id' => $transaction_id,
							'amount'         => (float) $amount,
							'currency'       => $currency,
							'date'           => current_time( 'mysql' ),
							'status'         => 'failed',
						)
					),
				),
				array( '%d', '%s', '%s' )
			);

			// Add subscription note
			$wpdb->insert( // phpcs:ignore
				$wpdb->prefix . 'digicommerce_subscription_meta',
				array(
					'subscription_id' => $local_subscription_id,
					'meta_key'        => 'note', // phpcs:ignore
					'meta_value'      => esc_html__( 'Subscription payment failed in PayPal.', 'digicommerce' ), // phpcs:ignore
				),
				array( '%d', '%s', '%s' )
			);

			do_action( 'digicommerce_subscription_payment_failed', $local_subscription_id );
			return true;

		} catch ( Exception $e ) {
			return false;
		}
	}
}

// Initialize the class
DigiCommerce_PayPal_Webhook::instance();
