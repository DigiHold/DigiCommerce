<?php
defined( 'ABSPATH' ) || exit;

/**
 * Stripe Webhook Handler class
 */
class DigiCommerce_Stripe_Webhook {
	/**
	 * The single instance of the class
	 *
	 * @var DigiCommerce_Stripe_Webhook
	 */
	private static $instance = null;

	/**
	 * Instance
	 *
	 * @return DigiCommerce_Stripe_Webhook instance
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
	}

	/**
	 * Register webhook endpoint
	 */
	public function register_webhook_endpoint() {
		register_rest_route(
			'digicommerce/v2',
			'/stripe-webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_webhook' ),
				// Permission callback intentionally returns true for payment webhooks
				// Security is handled via signature verification inside the handler
				'permission_callback' => '__return_true',
				'args'                => array(
					'type' => array(
						'required'          => true,
						'type'              => 'string',
						'description'       => 'Stripe webhook event type',
						'enum'              => array(
							'charge.refunded',
							'invoice.payment_succeeded',
							'invoice.payment_failed',
							'customer.subscription.paused',
							'customer.subscription.updated',
						),
						'sanitize_callback' => 'sanitize_text_field',
					),
					'data' => array(
						'required'    => true,
						'type'        => 'object',
						'description' => 'Stripe webhook event data',
					),
				),
			)
		);
	}

	/**
	 * Handle webhook events
	 *
	 * @param WP_REST_Request $request Request object.
	 */
	public function handle_webhook( $request ) {
		$webhook_secret = DigiCommerce()->get_option( 'stripe_webhook_secret' );

		try {
			if ( empty( $webhook_secret ) ) {
				return new WP_Error(
					'invalid_webhook',
					'Stripe webhook secret is not configured',
					array( 'status' => 401 ),
				);
			}

			$payload    = $request->get_body();
			$sig_header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? ''; // phpcs:ignore

			if ( empty( $sig_header ) ) {
				return new WP_Error(
					'missing_signature',
					'Stripe signature header is missing',
					array( 'status' => 401 ),
				);
			}

			try {
				$event = \Stripe\Webhook::constructEvent(
					$payload,
					$sig_header,
					$webhook_secret
				);
			} catch ( \Stripe\Exception\SignatureVerificationException $e ) {
				return new WP_Error(
					'invalid_signature',
					'Invalid Stripe signature',
					array( 'status' => 401 ),
				);
			} catch ( \UnexpectedValueException $e ) {
				return new WP_Error(
					'invalid_payload',
					'Invalid payload',
					array( 'status' => 400 ),
				);
			}

			// Validate event data
			if ( empty( $event->type ) || empty( $event->data->object ) ) {
				return new WP_Error(
					'invalid_event',
					'Invalid event data',
					array( 'status' => 400 ),
				);
			}

			// Handle based on event type
			switch ( $event->type ) {
				case 'charge.refunded':
					$this->handle_refund_event( $event );
					break;

				case 'charge.dispute.created':
				case 'charge.dispute.updated':
				case 'charge.dispute.closed':
					$this->handle_dispute_event( $event );
					break;

				case 'payment_intent.succeeded':
					/**
					 * A Stripe payment went through. DigiCommerce Pro uses it to finish an offer paid on the thank you page.
					 *
					 * @param object $intent Stripe PaymentIntent.
					 */
					do_action( 'digicommerce_stripe_payment_succeeded', $event->data->object );
					break;

				case 'invoice.payment_succeeded':
				case 'invoice.payment_failed':
					if ( class_exists( 'DigiCommerce_Pro' ) ) {
						$this->handle_invoice_event( $event );
					}
					break;

				case 'customer.subscription.paused':
				case 'customer.subscription.resumed':
				case 'customer.subscription.updated':
				case 'customer.subscription.deleted':
					if ( class_exists( 'DigiCommerce_Pro' ) ) {
						$this->handle_subscription_update_event( $event );
					}
					break;

				default:
					// Other events are acknowledged, so Stripe never counts them as failures and never disables the endpoint.
					return new WP_REST_Response( array( 'status' => 'ignored' ), 200 );
			}

			return new WP_REST_Response(
				array(
					'status'     => 'success',
					'message'    => 'Webhook processed successfully',
					'event_type' => $event->type,
				),
				200
			);

		} catch ( Exception $e ) {
			return new WP_Error(
				'webhook_error',
				$e->getMessage(),
				array( 'status' => 500 ),
			);
		}
	}

	/**
	 * Handle refund events for both normal and subscription products
	 *
	 * @param object $event Stripe webhook event object.
	 * @throws Exception If an error occurs.
	 */
	public function handle_refund_event( $event ) {
		global $wpdb;

		try {
			$charge         = $event->data->object;
			$payment_intent = $charge->payment_intent ?? null;

			// Get order ID from various possible meta keys
			$order_id = null;

			// Try payment intent first
			if ( $payment_intent ) {
				$query    = $wpdb->prepare(
					"SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta 
					WHERE meta_key IN ('_stripe_payment_intent_id', '_stripe_initial_payment_intent_id') 
					AND meta_value = %s",
					$payment_intent
				);
				$order_id = $wpdb->get_var( $query ); // phpcs:ignore
			}

			// If still no order_id, try to find it from invoice
			if ( ! $order_id && isset( $charge->invoice ) ) {
				$invoice_id = $charge->invoice;

				$query      = $wpdb->prepare(
					"SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta 
					WHERE meta_key = '_stripe_invoice_id' AND meta_value = %s",
					$invoice_id
				);
				$order_id  = $wpdb->get_var( $query ); // phpcs:ignore
			}

			// If still no order_id, try to find by charge ID
			if ( ! $order_id ) {
				$query    = $wpdb->prepare(
					"SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta 
					WHERE meta_key = '_stripe_charge_id' AND meta_value = %s",
					$charge->id
				);
				$order_id = $wpdb->get_var( $query ); // phpcs:ignore
			}

			// Only the order holding this exact payment: a refund of anything else on the same Stripe account changes no order here.
			if ( ! $order_id ) {
				return;
			}

			// A partial refund made in Stripe keeps the order, its licenses and its subscription: a note records it once.
			if ( empty( $charge->refunded ) ) {
				// Charges no longer carry their refunds since Stripe API version 2022-11-15.
				$refund = $charge->refunds->data[0] ?? ( \Stripe\Refund::all( array( 'charge' => $charge->id, 'limit' => 1 ) )->data[0] ?? null );
				if ( $refund && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_stripe_refund_id' AND meta_value = %s", $order_id, $refund->id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prefix . 'digicommerce_order_meta',
						array(
							'order_id'   => $order_id,
							'meta_key'   => '_stripe_refund_id', // phpcs:ignore WordPress.DB.SlowDBQuery
							'meta_value' => $refund->id, // phpcs:ignore WordPress.DB.SlowDBQuery
						),
						array( '%d', '%s', '%s' )
					);
					$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prefix . 'digicommerce_order_notes',
						array(
							'order_id' => $order_id,
							'content'  => sprintf(
								/* translators: 1: refunded amount, 2: Stripe refund ID */
								__( 'Partial refund of %1$s made in Stripe (refund %2$s). The order, its licenses and its subscription are unchanged.', 'digicommerce' ),
								wp_strip_all_tags( DigiCommerce_Product::instance()->format_price( DigiCommerce_Stripe::instance()->convert_from_cents( (int) $refund->amount ) ) ),
								$refund->id
							),
							'author'   => 'Stripe',
							'date'     => current_time( 'mysql' ),
						),
						array( '%d', '%s', '%s', '%s' )
					);
				}
				return;
			}

			// Start transaction
			$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore

			try {
				// Update order status to refunded
				$update_result = $wpdb->update( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_orders',
					array(
						'status'        => 'refunded',
						'date_modified' => current_time( 'mysql' ),
					),
					array( 'id' => $order_id ),
					array( '%s', '%s' ),
					array( '%d' )
				);

				if ( false === $update_result ) {
					throw new Exception( 'Failed to update order status' );
				}

				// Get refund ID directly from the refund data if available
				$refund_id = null;

				// Try to get refund ID from the event data
				if ( ! empty( $charge->refunds ) && ! empty( $charge->refunds->data ) && is_array( $charge->refunds->data ) ) {
					$refund_id = $charge->refunds->data[0]->id;
				} else {
					// Fall back to API call
					$refunds   = \Stripe\Refund::all( [ 'charge' => $charge->id ] ); // phpcs:ignore
					$refund_id = ! empty( $refunds->data ) && is_array( $refunds->data ) ? $refunds->data[0]->id : null;
				}

				if ( $refund_id ) {
					// Check if refund ID already exists
					$existing_refund = $wpdb->get_var( // phpcs:ignore
						$wpdb->prepare(
							"SELECT id FROM {$wpdb->prefix}digicommerce_order_meta 
							WHERE order_id = %d AND meta_key = '_stripe_refund_id' AND meta_value = %s",
							$order_id,
							$refund_id
						)
					);

					if ( ! $existing_refund ) {
						// Store refund details in order meta
						$wpdb->insert( // phpcs:ignore
							$wpdb->prefix . 'digicommerce_order_meta',
							array(
								'order_id'   => $order_id,
								'meta_key'   => '_stripe_refund_id', // phpcs:ignore
								'meta_value' => $refund_id, // phpcs:ignore
							),
							array( '%d', '%s', '%s' )
						);
					}

					// Also store in the main order table's refund_id field
					$wpdb->update( // phpcs:ignore
						$wpdb->prefix . 'digicommerce_orders',
						array( 'refund_id' => $refund_id ),
						array( 'id' => $order_id ),
						array( '%s' ),
						array( '%d' )
					);
				}

				// Add order note
				$note_content = $refund_id ?
					sprintf(
						// Translators: %s is the refund ID
						esc_html__( 'Order refunded in Stripe. Refund ID: %s', 'digicommerce' ),
						$refund_id
					) : esc_html__( 'Order refunded in Stripe.', 'digicommerce' );

				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_order_notes',
					array(
						'order_id' => $order_id,
						'content'  => $note_content,
						'author'   => 'Stripe',
						'date'     => current_time( 'mysql' ),
					),
					array( '%d', '%s', '%s', '%s' )
				);

				// Handle subscription if exists
				$subscription_id = $wpdb->get_var( // phpcs:ignore
					$wpdb->prepare(
						"SELECT si.subscription_id 
						FROM {$wpdb->prefix}digicommerce_subscription_items si
						WHERE si.order_id = %d",
						$order_id
					)
				);

				if ( $subscription_id ) {
					// Handle subscription cancellation
					$stripe_subscription_id = $wpdb->get_var( // phpcs:ignore
						$wpdb->prepare(
							"SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta 
							WHERE order_id = %d AND meta_key = '_stripe_subscription_id'",
							$order_id
						)
					);

					if ( $stripe_subscription_id ) {
						$stripe_subscription = \Stripe\Subscription::retrieve( $stripe_subscription_id );
						if ( 'canceled' !== $stripe_subscription->status ) {
							$stripe_subscription->cancel();
						}
					}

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
							'meta_value'      => esc_html__( 'Subscription cancelled due to order refund in Stripe.', 'digicommerce' ), // phpcs:ignore
						),
						array( '%d', '%s', '%s' )
					);

					do_action( 'digicommerce_subscription_cancelled', $subscription_id );
				}

				$wpdb->query( 'COMMIT' ); // phpcs:ignore
				DigiCommerce_Orders::instance()->refunded( $order_id, 0 );

			} catch ( Exception $e ) {
				$wpdb->query( 'ROLLBACK' ); // phpcs:ignore
				throw $e;
			}
		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * Handle invoice payment events for subscriptions
	 *
	 * @param object $event Stripe webhook event object.
	 * @throws Exception If an error occurs.
	 */
	private function handle_invoice_event( $event ) {
		global $wpdb;

		try {
			$invoice = $event->data->object;
			// Webhooks created since API version 2025-03-31 carry the subscription under parent.
			$stripe_subscription_id = $invoice->subscription ?? ( $invoice->parent->subscription_details->subscription ?? '' );
			if ( empty( $stripe_subscription_id ) ) {
				return;
			}

			// Get subscription_id from order meta and subscription items
			$subscription_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id
					FROM {$wpdb->prefix}digicommerce_subscription_items si
					JOIN {$wpdb->prefix}digicommerce_order_meta om ON si.order_id = om.order_id
					WHERE om.meta_key = '_stripe_subscription_id' 
					AND om.meta_value = %s
					LIMIT 1",
					$stripe_subscription_id
				)
			);

			// A subscription in the trash is left alone: Stripe events never bring it back.
			if ( ! $subscription_id || 'trash' === $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$wpdb->prefix}digicommerce_subscriptions WHERE id = %d", $subscription_id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return;
			}

			if ( 'invoice.payment_succeeded' === $event->type ) {
				// First, verify the payment with Stripe
				$stripe_subscription = \Stripe\Subscription::retrieve( $stripe_subscription_id );

				// Get our database subscription details to determine the correct billing period
				$db_subscription = $wpdb->get_row( // phpcs:ignore
					$wpdb->prepare(
						"SELECT * FROM {$wpdb->prefix}digicommerce_subscriptions WHERE id = %d",
						$subscription_id
					)
				);

				if ( ! $db_subscription ) {
					return;
				}

				// The end of the period Stripe just billed, so a retried event or a trial never moves the date twice.
				$period_end   = $this->period_end( $stripe_subscription );
				$next_payment = $period_end ? gmdate( 'Y-m-d H:i:s', $period_end ) : gmdate( 'Y-m-d H:i:s', strtotime( '+1 ' . $db_subscription->billing_period ) );

				// Update subscription next payment date
				$result1 = $wpdb->update( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_subscriptions',
					array(
						'next_payment'  => $next_payment,
						'date_modified' => current_time( 'mysql' ),
						'status'        => 'active', // Ensure subscription is active
					),
					array( 'id' => $subscription_id ),
					array( '%s', '%s', '%s' ),
					array( '%d' )
				);

				// Update license expiration to match next payment
				// First, get all orders for this subscription
				$order_ids = $wpdb->get_col( // phpcs:ignore
					$wpdb->prepare(
						"SELECT order_id FROM {$wpdb->prefix}digicommerce_subscription_items 
						WHERE subscription_id = %d",
						$subscription_id
					)
				);

				if ( ! empty( $order_ids ) ) {
					// Licenses of these orders and licenses upgraded by them follow the renewal; a revoked license stays revoked.
					DigiCommerce_Orders::instance()->extend_licenses( $order_ids, $next_payment );
				}

				// A renewal leaves the same trace as a PayPal renewal, once per invoice even when Stripe sends the event again.
				if ( 'subscription_create' !== ( $invoice->billing_reason ?? '' ) && ! $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}digicommerce_subscription_meta WHERE subscription_id = %d AND meta_key = 'payment_transaction' AND meta_value LIKE %s LIMIT 1", $subscription_id, '%' . $wpdb->esc_like( '"' . $invoice->id . '"' ) . '%' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prefix . 'digicommerce_subscription_meta',
						array(
							'subscription_id' => $subscription_id,
							'meta_key'        => 'payment_transaction', // phpcs:ignore WordPress.DB.SlowDBQuery
							'meta_value'      => wp_json_encode( // phpcs:ignore WordPress.DB.SlowDBQuery
								array(
									'transaction_id' => $invoice->id,
									'amount'         => DigiCommerce_Stripe::instance()->convert_from_cents( (int) $invoice->amount_paid ),
									'date'           => current_time( 'mysql' ),
									'status'         => 'completed',
								)
							),
							'date_created'    => current_time( 'mysql' ),
						),
						array( '%d', '%s', '%s', '%s' )
					);
					$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
						$wpdb->prefix . 'digicommerce_subscription_meta',
						array(
							'subscription_id' => $subscription_id,
							'meta_key'        => 'note', // phpcs:ignore WordPress.DB.SlowDBQuery
							'meta_value'      => sprintf( // phpcs:ignore WordPress.DB.SlowDBQuery
								// translators: %s is the next payment date.
								__( 'Subscription payment received. License expiration extended to %s', 'digicommerce' ),
								wp_date( get_option( 'date_format' ), strtotime( $next_payment . ' UTC' ) )
							),
							'date_created'    => current_time( 'mysql' ),
						),
						array( '%d', '%s', '%s', '%s' )
					);
				}

				// Every paid renewal, so a delivery that failed on the shop side gets its order when Stripe sends it again.
				if ( 'subscription_create' !== ( $invoice->billing_reason ?? '' ) && (int) $invoice->amount_paid > 0 ) {
					/**
					 * A renewal of a subscription was paid. DigiCommerce Pro records it as an order, once per transaction.
					 *
					 * @param int   $subscription_id Subscription ID.
					 * @param array $payment gateway, transaction (Stripe invoice), amount, payment_id (PaymentIntent).
					 */
					do_action(
						'digicommerce_subscription_renewal_paid',
						$subscription_id,
						array(
							'gateway'     => 'stripe',
							'transaction' => (string) $invoice->id,
							'amount'      => DigiCommerce_Stripe::instance()->convert_from_cents( (int) $invoice->amount_paid ),
							'payment_id'  => $this->invoice_payment_intent( $invoice ),
						)
					);
				}

				do_action( 'digicommerce_subscription_payment_success', $subscription_id );
			} else {
				do_action( 'digicommerce_subscription_payment_failed', $subscription_id );
			}
		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * Handle subscription update events
	 *
	 * @param object $event Stripe webhook event object.
	 * @throws Exception If an error occurs.
	 */
	private function handle_subscription_update_event( $event ) {
		global $wpdb;

		try {
			$subscription = $event->data->object;

			// Get subscription_id from order meta and subscription items
			$subscription_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare(
					"SELECT si.subscription_id
                FROM {$wpdb->prefix}digicommerce_subscription_items si
                JOIN {$wpdb->prefix}digicommerce_order_meta om ON si.order_id = om.order_id
                WHERE om.meta_key = '_stripe_subscription_id' 
                AND om.meta_value = %s
                LIMIT 1",
					$subscription->id
				)
			);

			$known    = $subscription_id ? $wpdb->get_row( $wpdb->prepare( "SELECT status, next_payment FROM {$wpdb->prefix}digicommerce_subscriptions WHERE id = %d", $subscription_id ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$previous = $known ? $known->status : null;

			// A subscription in the trash is left alone: Stripe events never bring it back.
			if ( ! $previous || 'trash' === $previous ) {
				return;
			}

			$data   = array( 'date_modified' => current_time( 'mysql' ) );
			$status = (string) $subscription->status;

			if ( 'canceled' === $status || 'customer.subscription.deleted' === $event->type ) {
				$data['status'] = 'cancelled';
			} elseif ( in_array( $status, array( 'unpaid', 'incomplete_expired' ), true ) ) {
				// Stripe stopped retrying the renewal.
				$data['status'] = 'expired';
			} elseif ( 'paused' === $status || ! empty( $subscription->pause_collection ) ) {
				// A pause from the shop keeps the Stripe status active and sets pause_collection.
				$data['status'] = 'paused';
			} elseif ( in_array( $status, array( 'active', 'trialing' ), true ) ) {
				$data['status'] = 'active';
			}
			// past_due keeps the shop status while Stripe retries the payment.

			// The date moves only with a paid or trial period, so an unpaid renewal still shows the date it was due. Stripe
			// opens the next period while the status is still active, about an hour before it tries the card.
			$period_end = in_array( $status, array( 'active', 'trialing' ), true ) ? $this->period_end( $subscription ) : 0;
			if ( $period_end && ( 'trialing' === $status || $period_end <= strtotime( $known->next_payment . ' UTC' ) || $this->latest_invoice_settled( $subscription ) ) ) {
				$data['next_payment'] = gmdate( 'Y-m-d H:i:s', $period_end );
			}

			$wpdb->update( // phpcs:ignore
				$wpdb->prefix . 'digicommerce_subscriptions',
				$data,
				array( 'id' => $subscription_id ),
				array_fill( 0, count( $data ), '%s' ),
				array( '%d' )
			);

			// An end decided at Stripe (its dashboard, or retries that failed) ends what the subscription gave, like a cancellation in the shop.
			if ( isset( $data['status'] ) && $data['status'] !== $previous ) {
				if ( 'cancelled' === $data['status'] ) {
					do_action( 'digicommerce_subscription_cancelled', $subscription_id );
				} elseif ( 'expired' === $data['status'] ) {
					do_action( 'digicommerce_subscription_expired', $subscription_id );
				}
			}

			do_action( 'digicommerce_subscription_updated', $subscription_id, $subscription->status );

		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * PaymentIntent that paid an invoice, so a refund of a renewal finds its order. Newer Stripe versions keep it in the
	 * payments of the invoice.
	 *
	 * @param object $invoice Stripe invoice.
	 * @return string
	 */
	private function invoice_payment_intent( $invoice ) {
		if ( ! empty( $invoice->payment_intent ) ) {
			return is_string( $invoice->payment_intent ) ? $invoice->payment_intent : (string) $invoice->payment_intent->id;
		}
		try {
			foreach ( \Stripe\InvoicePayment::all( array( 'invoice' => $invoice->id, 'limit' => 5 ) )->data as $payment ) {
				$intent = $payment->payment->payment_intent ?? '';
				if ( 'paid' === ( $payment->status ?? '' ) && $intent ) {
					return is_string( $intent ) ? $intent : (string) $intent->id;
				}
			}
		} catch ( Exception $e ) {
			return '';
		}
		return '';
	}

	/**
	 * A dispute on a payment of the shop: noted on its order, and handed to DigiCommerce Pro, which prepares the evidence.
	 *
	 * @param object $event Stripe webhook event object.
	 */
	private function handle_dispute_event( $event ) {
		global $wpdb;
		$dispute = $event->data->object;
		$intent  = (string) ( $dispute->payment_intent ?? '' );
		if ( '' === $intent ) {
			return;
		}
		$order_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta WHERE meta_key IN ('_stripe_payment_intent_id', '_stripe_initial_payment_intent_id') AND meta_value = %s AND order_id > 0 LIMIT 1", $intent ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $order_id ) {
			return;
		}

		$orders = DigiCommerce_Orders::instance();
		// A new dispute on the same order replaces the one stored before, with its status.
		$stored = (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_stripe_dispute_id'", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( '' !== $stored && $stored !== (string) $dispute->id ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key IN ('_stripe_dispute_id', '_dispute_status')", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$known = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_dispute_status'", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( (string) $known !== (string) $dispute->status ) {
			$wpdb->delete( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => $order_id, 'meta_key' => '_dispute_status' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
			$wpdb->insert( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => $order_id, 'meta_key' => '_dispute_status', 'meta_value' => (string) $dispute->status ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
			if ( ! $known ) {
				$wpdb->insert( $wpdb->prefix . 'digicommerce_order_meta', array( 'order_id' => $order_id, 'meta_key' => '_stripe_dispute_id', 'meta_value' => (string) $dispute->id ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
			}
			$orders->add_order_note(
				$order_id,
				sprintf(
					/* translators: 1: dispute status, 2: reason given by the bank */
					__( 'Card dispute in Stripe: %1$s (reason: %2$s).', 'digicommerce' ),
					str_replace( '_', ' ', (string) $dispute->status ),
					str_replace( '_', ' ', (string) ( $dispute->reason ?? '' ) )
				)
			);
		}

		/**
		 * A dispute was opened, changed or closed on an order paid with Stripe.
		 *
		 * @param object $dispute  Stripe dispute.
		 * @param int    $order_id Order ID.
		 * @param string $type     Stripe event type.
		 */
		do_action( 'digicommerce_stripe_dispute', $dispute, $order_id, $event->type );
	}

	/**
	 * End of the current period of a Stripe subscription. Since API version 2025-03-31 Stripe gives it on each item.
	 *
	 * @param object $subscription Stripe subscription.
	 * @return int Timestamp, 0 when unknown.
	 */
	private function period_end( $subscription ) {
		if ( ! empty( $subscription->current_period_end ) ) {
			return (int) $subscription->current_period_end;
		}
		return (int) ( $subscription->items->data[0]->current_period_end ?? 0 );
	}

	/**
	 * Whether nothing is owed on the last invoice of a Stripe subscription. When Stripe does not answer, the event fails
	 * and Stripe sends it again.
	 *
	 * @param object $subscription Stripe subscription.
	 * @return bool
	 */
	private function latest_invoice_settled( $subscription ) {
		$invoice = $subscription->latest_invoice ?? '';
		if ( ! $invoice ) {
			return true;
		}
		$invoice = is_string( $invoice ) ? \Stripe\Invoice::retrieve( $invoice ) : $invoice;
		return in_array( (string) $invoice->status, array( 'paid', 'void' ), true );
	}

	/**
	 * Get subscription ID from Stripe subscription ID
	 *
	 * @param string $stripe_subscription_id Stripe subscription ID.
	 */
	private function get_subscription_id_from_stripe( $stripe_subscription_id ) {
		global $wpdb;
		return $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare(
				"SELECT si.subscription_id
            FROM {$wpdb->prefix}digicommerce_subscription_items si
            JOIN {$wpdb->prefix}digicommerce_order_meta om ON si.order_id = om.order_id
            WHERE om.meta_key = '_stripe_subscription_id' 
            AND om.meta_value = %s
            LIMIT 1",
				$stripe_subscription_id
			)
		);
	}
}

// Initialize the class
DigiCommerce_Stripe_Webhook::instance();
