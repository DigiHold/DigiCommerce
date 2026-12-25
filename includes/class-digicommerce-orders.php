<?php
defined( 'ABSPATH' ) || exit;

/**
 * Orders class for DigiCommerce
 * Handles all order-related functionality using custom database tables
 */
class DigiCommerce_Orders {
	/**
	 * Singleton instance
	 *
	 * @var DigiCommerce_Orders
	 */
	private static $instance = null;

	/**
	 * Main orders table name
	 *
	 * @var string
	 */
	private $table_orders;

	/**
	 * Order items table name
	 *
	 * @var string
	 */
	private $table_items;

	/**
	 * Order notes table name
	 *
	 * @var string
	 */
	private $table_notes;

	/**
	 * Order meta table name
	 *
	 * @var string
	 */
	private $table_meta;

	/**
	 * Order billing details table name
	 *
	 * @var string
	 */
	private $table_billing;

	/**
	 * Version of the order tables, raised when a column is added.
	 *
	 * @var string
	 */
	const DB_VERSION = '1.4.0';

	/**
	 * Returns the singleton instance
	 *
	 * @return DigiCommerce_Orders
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
		global $wpdb;
		// Set up table names
		$this->table_orders  = $wpdb->prefix . 'digicommerce_orders';
		$this->table_items   = $wpdb->prefix . 'digicommerce_order_items';
		$this->table_notes   = $wpdb->prefix . 'digicommerce_order_notes';
		$this->table_meta    = $wpdb->prefix . 'digicommerce_order_meta';
		$this->table_billing = $wpdb->prefix . 'digicommerce_order_billing';

		// A shop updated from an older version gets the new columns before any order is saved.
		add_action( 'init', array( $this, 'maybe_update_tables' ), 1 );

		// General
		add_action( 'admin_menu', array( $this, 'add_menu_items' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_init', array( $this, 'handle_edit_order_form' ) );
		add_action( 'admin_init', array( $this, 'handle_actions' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		// Screen options
		add_action( 'load-digicommerce_page_digi-orders', array( $this, 'add_screen_options' ) );
		add_filter( 'set-screen-option', array( $this, 'set_screen_option' ), 10, 3 );

		// Custom footer texts
	}

	/**
	 * Install database tables
	 */
	public function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();

		// Main orders table
		$sql_orders = "CREATE TABLE {$this->table_orders} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_number varchar(32) NOT NULL,
            user_id bigint(20) unsigned NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'processing',
            payment_method varchar(50) DEFAULT NULL,
            refund_id varchar(255) DEFAULT NULL,
            total decimal(10,2) NOT NULL DEFAULT 0.00,
            subtotal decimal(10,2) NOT NULL DEFAULT 0.00,
            discount_amount decimal(10,2) DEFAULT 0.00,
            discount_type varchar(20) DEFAULT NULL,
            discount_code varchar(32) DEFAULT NULL,
            vat decimal(10,2) DEFAULT 0.00,
            vat_rate decimal(4,2) DEFAULT 0.00,
            vat_number varchar(50) DEFAULT NULL,
            date_created datetime NOT NULL,
            date_modified datetime NOT NULL,
            token varchar(64) DEFAULT NULL,
            token_expiry datetime DEFAULT NULL,
            session_key varchar(64) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY order_number (order_number),
            KEY user_id (user_id),
            KEY status (status),
            KEY date_created (date_created)
        ) $charset_collate;";

		// Order items table
		$sql_items = "CREATE TABLE {$this->table_items} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            product_id bigint(20) unsigned NOT NULL,
            name varchar(255) NOT NULL,
            variation_name varchar(255) DEFAULT NULL,
            variation_id varchar(64) DEFAULT NULL,
            price decimal(10,2) NOT NULL,
            vat_amount decimal(10,2) NOT NULL,
            discount_amount decimal(10,2) DEFAULT 0.00,
            total decimal(10,2) NOT NULL,
            subscription_enabled tinyint(1) DEFAULT 0,
            subscription_period varchar(20) DEFAULT NULL,
            subscription_free_trial text DEFAULT NULL,
            subscription_signup_fee decimal(10,2) DEFAULT 0.00,
			meta longtext DEFAULT NULL,
            PRIMARY KEY (id),
            KEY order_id (order_id),
            KEY product_id (product_id)
        ) $charset_collate;";

		// Order notes table
		$sql_notes = "CREATE TABLE {$this->table_notes} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            content text NOT NULL,
            author varchar(100) NOT NULL,
            date datetime NOT NULL,
            PRIMARY KEY (id),
            KEY order_id (order_id)
        ) $charset_collate;";

		// Order meta table
		$sql_meta = "CREATE TABLE {$this->table_meta} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            meta_key varchar(255) NOT NULL,
            meta_value longtext,
            PRIMARY KEY (id),
            KEY order_id (order_id),
            KEY meta_key (meta_key)
        ) $charset_collate;";

		// Billing details table
		$sql_billing = "CREATE TABLE {$this->table_billing} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            order_id bigint(20) unsigned NOT NULL,
            first_name varchar(100) DEFAULT NULL,
            last_name varchar(100) DEFAULT NULL,
            company varchar(100) DEFAULT NULL,
            email varchar(200) DEFAULT NULL,
            phone varchar(50) DEFAULT NULL,
            address text DEFAULT NULL,
            city varchar(100) DEFAULT NULL,
            postcode varchar(20) DEFAULT NULL,
            state varchar(100) DEFAULT NULL,
            country varchar(2) DEFAULT NULL,
            vat_number varchar(50) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY order_id (order_id)
        ) $charset_collate;";

		// Create tables
		dbDelta( $sql_orders );
		dbDelta( $sql_items );
		dbDelta( $sql_notes );
		dbDelta( $sql_meta );
		dbDelta( $sql_billing );

		// Marked as done only once the new column is there, so a change the database refused runs again on a later request.
		if ( $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM {$this->table_items} LIKE %s", 'variation_id' ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			update_option( 'digicommerce_orders_db_version', self::DB_VERSION );
		}
	}

	/**
	 * Updates the order tables once after the plugin was updated, as an update does not run the activation.
	 */
	public function maybe_update_tables() {
		if ( self::DB_VERSION !== get_option( 'digicommerce_orders_db_version' ) ) {
			$this->install_tables();
		}
	}

	/**
	 * A value saved with an order, such as the order a renewal follows.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $key      Meta key.
	 * @return string The value, or an empty string.
	 */
	public function get_order_meta( $order_id, $key ) {
		global $wpdb;
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$this->table_meta} WHERE order_id = %d AND meta_key = %s ORDER BY id DESC LIMIT 1", (int) $order_id, (string) $key ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * One price of a product sold with several prices: found by its ID, then by its name for order lines saved before
	 * the ID was kept with them. A renamed price keeps its ID, so its buyers keep their files and licenses.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $price_id   ID of the price, empty when unknown.
	 * @param string $name       Name of the price.
	 * @return array|null The price, or null when the product has no such price.
	 */
	public function find_price( $product_id, $price_id = '', $name = '' ) {
		$prices = get_post_meta( (int) $product_id, 'digi_price_variations', true );
		if ( ! is_array( $prices ) ) {
			return null;
		}
		$prices = array_filter( $prices, 'is_array' );

		if ( '' !== (string) $price_id ) {
			foreach ( $prices as $price ) {
				if ( isset( $price['id'] ) && (string) $price['id'] === (string) $price_id ) {
					return $price;
				}
			}
		}

		$name = sanitize_text_field( (string) $name );
		if ( '' !== $name ) {
			foreach ( $prices as $price ) {
				if ( isset( $price['name'] ) && sanitize_text_field( (string) $price['name'] ) === $name ) {
					return $price;
				}
			}
		}

		return null;
	}

	/**
	 * The price an order line or a cart item was bought at, found by its ID first and by its name for older lines.
	 *
	 * @param array $item Order line or cart item, with product_id, variation_id and variation_name.
	 * @return array|null The price, or null for a product with one price.
	 */
	public function item_price( $item ) {
		$item = (array) $item;
		if ( empty( $item['product_id'] ) || ( empty( $item['variation_id'] ) && ! isset( $item['variation_name'] ) ) ) {
			return null;
		}
		return $this->find_price( (int) $item['product_id'], (string) ( $item['variation_id'] ?? '' ), (string) ( $item['variation_name'] ?? '' ) );
	}

	/**
	 * Add admin menu items
	 */
	public function add_menu_items() {
		add_submenu_page(
			'digicommerce-settings',
			esc_html__( 'Orders', 'digicommerce' ),
			esc_html__( 'Orders', 'digicommerce' ),
			'manage_options',
			'digi-orders',
			array( $this, 'render_orders_page' )
		);
	}

	/**
	 * Creates a new order
	 *
	 * @param array $order_data Order data.
	 * @throws Exception If the order creation fails.
	 */
	public function create_order( $order_data ) {
		global $wpdb;

		$order_number = $this->generate_order_number();

		// Get session ID from checkout class
		$session_key = DigiCommerce_Checkout::instance()->get_current_session_key();

		$token        = wp_generate_password( 32, false );
		$token_expiry = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );

		// Start transaction
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore

		try {
			// Get seller's country and buyer's country
			$business_country = DigiCommerce()->get_option( 'business_country' );
			$buyer_country    = $order_data['billing_details']['country'] ?? '';
			$countries        = DigiCommerce()->get_countries();
			$vat_number       = $order_data['billing_details']['vat_number'] ?? '';

			// Initialize VAT rate and amount
			$tax_rate   = 0;
			$vat_amount = 0;

			if ( isset( $order_data['charged_vat'] ) ) {
				// The payment already went through with this VAT: the order records what the card paid.
				$tax_rate = (float) ( $order_data['charged_vat_rate'] ?? 0 );
			} elseif ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) {
				// Only calculate VAT if taxes are not disabled
				if ( $buyer_country === $business_country ) {
					// Domestic sale: Always charge seller's country VAT
					$tax_rate = $countries[ $business_country ]['tax_rate'] ?? 0;
				} elseif ( ! empty( $countries[ $buyer_country ]['eu'] ) && ! empty( $countries[ $business_country ]['eu'] ) ) {
					// EU cross-border sale
					if ( empty( $vat_number ) || ! $this->validate_vat_number( $vat_number, $buyer_country ) ) {
						// No valid VAT number - charge buyer's country rate
						$tax_rate = $countries[ $buyer_country ]['tax_rate'] ?? 0;
					} elseif ( DigiCommerce_Vies::enabled() ) {
						// The answer of VIES stays with the order, as the proof of a sale without VAT.
						$order_data['order_meta']['_vies_check'] = wp_json_encode( DigiCommerce_Vies::check( $buyer_country, $vat_number ) );
					}
					// With valid VAT number - no VAT (vat_amount and tax_rate remain 0)
				}
				// Non-EU sale - no VAT (vat_amount and tax_rate remain 0)
			}

			// Discount first, then VAT on what is left: the amount Stripe and PayPal charged.
			$discount_amount = min( (float) ( $order_data['discount_amount'] ?? 0 ), (float) $order_data['subtotal'] );
			$vat_amount      = isset( $order_data['charged_vat'] ) ? round( (float) $order_data['charged_vat'], 2 ) : round( ( $order_data['subtotal'] - $discount_amount ) * $tax_rate, 2 );
			$total_with_vat  = $order_data['subtotal'] - $discount_amount + $vat_amount;

			$vat_number = null;
			if ( ! empty( $order_data['billing_details']['vat_number'] ) ) {
				$vat_number = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', $order_data['billing_details']['vat_number'] ) );
			}

			// Create token for order access
			$token        = wp_generate_password( 32, false );
			$token_expiry = gmdate( 'Y-m-d H:i:s', time() + HOUR_IN_SECONDS );

			// Insert main order
			$inserted = $wpdb->insert( // phpcs:ignore
				$this->table_orders,
				array(
					'order_number'    => $order_number,
					'user_id'         => $order_data['user_id'],
					'status'          => 'processing',
					'payment_method'  => $order_data['payment_method'] ?? '',
					'total'           => $total_with_vat,
					'subtotal'        => $order_data['subtotal'],
					'discount_amount' => $order_data['discount_amount'] ?? 0,
					'discount_type'   => $order_data['discount_type'],
					'discount_code'   => $order_data['discount_code'],
					'vat'             => $vat_amount,
					'vat_rate'        => $tax_rate,
					'vat_number'      => $vat_number,
					'date_created'    => current_time( 'mysql' ),
					'date_modified'   => current_time( 'mysql' ),
					'token'           => $token,
					'token_expiry'    => $token_expiry,
					'session_key'     => $session_key,
				),
				array(
					'%s',
					'%d',
					'%s',
					'%s',
					'%f',
					'%f',
					'%f',
					'%s',
					'%s',
					'%f',
					'%f',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
					'%s',
				)
			);

			if ( ! $inserted ) {
				throw new Exception( 'Failed to insert order' );
			}

			$order_id = $wpdb->insert_id;

			// Insert order items
			if ( ! empty( $order_data['items'] ) ) {
				$total_discount = $order_data['discount_amount'] ?? 0;
				$subtotal       = $order_data['subtotal'];

				foreach ( $order_data['items'] as $item ) {
					// Calculate proportional discount for this item
					$item_discount = 0;
					if ( $total_discount > 0 && $subtotal > 0 ) {
						// Calculate discount proportion based on item price relative to subtotal
						$item_discount = ( $item['price'] / $subtotal ) * $total_discount;
					}

					$item_price = $item['price'];
					$item_total = $item_price * ( 1 + $tax_rate );

					$item_saved = $wpdb->insert( // phpcs:ignore
						$this->table_items,
						array(
							'order_id'                => $order_id,
							'product_id'              => $item['product_id'],
							'name'                    => $item['name'],
							'variation_name'          => $item['variation_name'] ?? null,
							// The ID finds the price again after the shop renames it.
							'variation_id'            => isset( $item['variation_id'] ) && '' !== (string) $item['variation_id'] ? (string) $item['variation_id'] : null,
							'price'                   => $item_price,
							'vat_amount'              => $item_price * $tax_rate,
							'discount_amount'         => $item_discount,
							'total'                   => $item_total - $item_discount,
							'subscription_enabled'    => $item['subscription_enabled'] ?? 0,
							'subscription_period'     => $item['subscription_period'] ?? null,
							'subscription_free_trial' => isset( $item['subscription_free_trial'] ) ? maybe_serialize( $item['subscription_free_trial'] ) : null,
							'subscription_signup_fee' => $item['subscription_signup_fee'] ?? 0.00,
							'meta'                    => ! empty( $item['meta'] ) ? maybe_serialize( $item['meta'] ) : null,
						),
						array( '%d', '%d', '%s', '%s', '%s', '%f', '%f', '%f', '%f', '%d', '%s', '%s', '%f', '%s' )
					);
					// An order without its lines would give the buyer nothing: the whole order is undone instead.
					if ( false === $item_saved ) {
						throw new Exception( 'Failed to insert order item' );
					}
				}
			}

			// Insert billing details
			if ( ! empty( $order_data['billing_details'] ) ) {
				$billing_data = array_merge(
					array( 'order_id' => $order_id ),
					$order_data['billing_details']
				);

				$billing_saved = $wpdb->query( // phpcs:ignore
					$wpdb->prepare( "INSERT INTO {$this->table_billing} (order_id, first_name, last_name, company, address, city, postcode, state, country, email, phone, vat_number)  VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s) ON DUPLICATE KEY UPDATE  first_name = VALUES(first_name), last_name = VALUES(last_name), company = VALUES(company), address = VALUES(address), city = VALUES(city), postcode = VALUES(postcode), state = VALUES(state), country = VALUES(country), email = VALUES(email), phone = VALUES(phone), vat_number = VALUES(vat_number)", $billing_data['order_id'], $billing_data['first_name'], $billing_data['last_name'], $billing_data['company'], $billing_data['address'], $billing_data['city'], $billing_data['postcode'], $billing_data['state'] ?? '', $billing_data['country'], $billing_data['email'], $billing_data['phone'], $billing_data['vat_number'] ) // phpcs:ignore
				);
				if ( false === $billing_saved ) {
					throw new Exception( 'Failed to insert order billing' );
				}
			}

			// Meta saved with the order in one transaction, so a key that guards against a second order is never missing.
			if ( ! empty( $order_data['order_meta'] ) && is_array( $order_data['order_meta'] ) ) {
				foreach ( $order_data['order_meta'] as $meta_key => $meta_value ) {
					$wpdb->insert( "{$wpdb->prefix}digicommerce_order_meta", array( 'order_id' => $order_id, 'meta_key' => (string) $meta_key, 'meta_value' => (string) $meta_value ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
				}
			}

			$wpdb->query( 'COMMIT' ); // phpcs:ignore
			$committed = true;

			// The purchase is over: its VAT answer is no longer held for it.
			if ( ! empty( $order_data['billing_details']['vat_number'] ) ) {
				DigiCommerce_Vies::forget( $buyer_country, $order_data['billing_details']['vat_number'] );
			}

			// Handle subscriptions if the subscriptions module of DigiCommerce Pro is loaded
			if ( class_exists( 'DigiCommerce_Pro_Subscriptions' ) ) {
				foreach ( $order_data['items'] as $item ) {
					if ( ! empty( $item['subscription_enabled'] ) ) {
						// Create subscription with data from the item
						DigiCommerce_Pro_Subscriptions::instance()->maybe_create_subscription(
							array(
								'order_id'                => $order_id,
								'user_id'                 => $order_data['user_id'],
								'product_id'              => $item['product_id'],
								'name'                    => $item['name'],
								// The price it renews at, while the order line holds what was paid today.
								'price'                   => $item['subscription_price'] ?? $item['price'],
								'payment_method'          => $order_data['payment_method'],
								'billing_details'         => $order_data['billing_details'],
								'subscription_enabled'    => $item['subscription_enabled'],
								'subscription_period'     => $item['subscription_period'],
								'subscription_free_trial' => $item['subscription_free_trial'],
								'subscription_signup_fee' => $item['subscription_signup_fee'],
								// An upgrade carries the full price its renewals charge.
								'meta'                    => $item['meta'] ?? array(),
							)
						);
					}
				}
			}

			// Record coupon usage if discount was applied
			if ( ! empty( $order_data['discount_code'] ) && ! empty( $order_data['discount_amount'] ) ) {
				// Only when the coupons module is loaded: a paid order must never stop here.
				if ( class_exists( 'DigiCommerce_Pro_Coupons' ) ) {
					// Get coupon ID from code
					$coupon = DigiCommerce_Pro_Coupons::instance()->get_coupon_by_code( $order_data['discount_code'] );
					if ( $coupon ) {
						DigiCommerce_Pro_Coupons::instance()->record_coupon_usage(
							$order_id,
							$coupon['id'],
							$order_data['discount_amount']
						);
					}
				}
			}

			// The admin email leaves once the buyer has the answer; a renewal is not a new order for the owner.
			if ( DigiCommerce()->get_option( 'email_new_order_admin' ) && empty( $order_data['renewal_of'] ) ) {
				DigiCommerce_Checkout::instance()->defer(
					static function () use ( $order_id ) {
						DigiCommerce_Emails::instance()->send_new_order_admin( $order_id );
					}
				);
			}

			do_action( 'digicommerce_order_created', $order_id, $order_data );

			return $order_id;

		} catch ( Throwable $e ) {
			// Once saved, the order exists: a failure after that must never make the caller create it again.
			if ( ! empty( $committed ) ) {
				error_log( 'DigiCommerce: order ' . $order_id . ' was saved, then failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				return $order_id;
			}
			$wpdb->query( 'ROLLBACK' ); // phpcs:ignore
			return false;
		}
	}

	/**
	 * Gets order data
	 *
	 * @param int $order_id Order ID.
	 */
	public function get_order( $order_id ) {
		global $wpdb;

		// Get main order data
		$order = $wpdb->get_row( // phpcs:ignore
			$wpdb->prepare( "SELECT * FROM {$this->table_orders} WHERE id = %d", $order_id ), // phpcs:ignore
			ARRAY_A
		);

		if ( ! $order ) {
			return false;
		}

		// Get order items
		$order['items'] = $wpdb->get_results( // phpcs:ignore
			$wpdb->prepare( "SELECT * FROM {$this->table_items} WHERE order_id = %d", $order_id ), // phpcs:ignore
			ARRAY_A
		);

		// Unserialize if it exists
		if ( ! empty( $order['items'] ) ) {
			foreach ( $order['items'] as &$item ) {
				$item['meta']                    = ! empty( $item['meta'] ) ? maybe_unserialize( $item['meta'] ) : array();
				$item['subscription_free_trial'] = ! empty( $item['subscription_free_trial'] ) ?
					maybe_unserialize( $item['subscription_free_trial'] ) : null;
			}
		}

		// Get billing details
		$order['billing_details'] = $wpdb->get_row( // phpcs:ignore
			$wpdb->prepare( "SELECT * FROM {$this->table_billing} WHERE order_id = %d", $order_id ), // phpcs:ignore
			ARRAY_A
		);

		// Get order notes
		$order['notes'] = $wpdb->get_results( // phpcs:ignore
			$wpdb->prepare( "SELECT * FROM {$this->table_notes} WHERE order_id = %d ORDER BY date DESC", $order_id ), // phpcs:ignore
			ARRAY_A
		);

		return $order;
	}

	/**
	 * Gets user orders
	 *
	 * @param int   $user_id User ID.
	 * @param array $args    Arguments.
	 */
	public function get_user_orders( $user_id, $args = array() ) {
		global $wpdb;

		$defaults = array(
			'status'  => array( 'processing', 'completed', 'cancelled', 'refunded' ),
			'orderby' => 'date_created',
			'order'   => 'DESC',
			'limit'   => -1,
			'offset'  => 0,
		);

		$args = wp_parse_args( $args, $defaults );

		$orderby = esc_sql( $args['orderby'] );
		$order   = esc_sql( $args['order'] );
		$limit   = $args['limit'] > 0 ? 'LIMIT ' . intval( $args['limit'] ) : '';
		$offset  = $args['offset'] > 0 ? 'OFFSET ' . intval( $args['offset'] ) : '';

		// Start building the query
		// The order's columns come after the billing ones, so id stays the order's own, with or without a billing row.
		$select = "SELECT b.*, o.*, o.id AS order_id, b.id AS billing_id FROM {$this->table_orders} o
				LEFT JOIN {$this->table_billing} b ON o.id = b.order_id";

		// Handle status filtering
		if ( ! empty( $args['status'] ) ) {
			if ( is_array( $args['status'] ) ) {
				// For array of statuses, we need to handle the IN clause specially
				$status_placeholders = array();
				$status_values       = array();

				foreach ( $args['status'] as $status ) {
					$status_placeholders[] = '%s';
					$status_values[]       = $status;
				}

				$query = $wpdb->prepare( "$select WHERE o.user_id = %d AND o.status IN (" . implode( ',', $status_placeholders ) . ") ORDER BY o.{$orderby} {$order} {$limit} {$offset}", array_merge( array( $user_id ), $status_values ) ); // phpcs:ignore
			} else {
				// Single status
				$query = $wpdb->prepare( "$select WHERE o.user_id = %d AND o.status = %s ORDER BY o.{$orderby} {$order} {$limit} {$offset}", $user_id, $args['status'] ); // phpcs:ignore
			}
		} else {
			// No status filter
			$query = $wpdb->prepare( "$select WHERE o.user_id = %d ORDER BY o.{$orderby} {$order} {$limit} {$offset}", $user_id ); // phpcs:ignore
		}

		$results = $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore

		if ( empty( $results ) ) {
			return array();
		}

		// Get items for all orders
		$order_ids = array_filter( wp_list_pluck( $results, 'id' ) );

		// If there are no valid IDs, return an empty array to avoid running a query
		if ( empty( $order_ids ) ) {
			return $results;
		}

		// Safely construct the query for items
		$placeholders = implode( ',', array_fill( 0, count( $order_ids ), '%d' ) );
		$items_query  = $wpdb->prepare( "SELECT * FROM {$this->table_items} WHERE order_id IN ($placeholders)", ...$order_ids ); // phpcs:ignore
		$items = $wpdb->get_results( $items_query, ARRAY_A ); // phpcs:ignore

		// Organize items by order
		$items_by_order = array();
		foreach ( $items as $item ) {
			$items_by_order[ $item['order_id'] ][] = $item;
		}

		// Add items to orders
		foreach ( $results as &$order ) {
			$order['items'] = isset( $items_by_order[ $order['id'] ] ) ? $items_by_order[ $order['id'] ] : array();
		}

		return $results;
	}

	/**
	 * Generates a unique order number
	 */
	private function generate_order_number() {
		global $wpdb;

		$prefix = apply_filters( 'digicommerce_order_number_prefix', '#' );

		// Get the last order number
		$last_order = $wpdb->get_var( "SELECT order_number FROM {$this->table_orders} ORDER BY id DESC LIMIT 1" ); // phpcs:ignore

		if ( $last_order ) {
			// Extract the numeric part
			$numeric_part = (int) str_replace( $prefix, '', $last_order );
			// Increment it
			$next_number = $numeric_part + 1;
		} else {
			// Start from 1
			$next_number = 1;
		}

		// Format the number
		if ( $next_number < 10000 ) {
			$formatted_number = $prefix . sprintf( '%04d', $next_number );
		} else {
			$formatted_number = $prefix . $next_number;
		}

		return $formatted_number;
	}

	/**
	 * Add order note
	 *
	 * @param int    $order_id     Order ID.
	 * @param string $note_content Note content.
	 * @param string $author       Author.
	 */
	public function add_order_note( $order_id, $note_content, $author = '' ) {
		global $wpdb;

		if ( empty( $author ) ) {
			$current_user = wp_get_current_user();
			$author       = $current_user->display_name;
		}

		return $wpdb->insert( // phpcs:ignore
			$this->table_notes,
			array(
				'order_id' => $order_id,
				'content'  => $note_content,
				'author'   => $author,
				'date'     => current_time( 'mysql' ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Update billing details
	 *
	 * @param int   $order_id     Order ID.
	 * @param array $billing_data Billing data.
	 */
	public function update_billing_details( $order_id, $billing_data ) {
		global $wpdb;

		return $wpdb->update( // phpcs:ignore
			$this->table_billing,
			$billing_data,
			array( 'order_id' => $order_id ),
			array_fill( 0, count( $billing_data ), '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Verify order access
	 *
	 * @param int    $order_id Order ID.
	 * @param string $token    Token.
	 */
	public function verify_order_access( $order_id, $token = null ) {
		// If token is provided (success page), only verify token
		if ( null !== $token ) {
			$has_token_access = $this->verify_order_token( $order_id, $token );
			return $has_token_access;
		}

		// For regular order access (account page), verify user ownership
		if ( current_user_can( 'manage_options' ) ) {
			return true;
		}

		if ( ! is_user_logged_in() ) {
			return false;
		}

		global $wpdb;
		$count = $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare( "SELECT COUNT(*) FROM {$this->table_orders} WHERE id = %d AND user_id = %d", $order_id, get_current_user_id() ) // phpcs:ignore
		);

		return ( $count > 0 );
	}

	/**
	 * Verify order token
	 *
	 * @param int    $order_id Order ID.
	 * @param string $token    Token.
	 */
	public function verify_order_token( $order_id, $token ) {
		global $wpdb;

		// Fetch order details
		$order = $wpdb->get_row( // phpcs:ignore
			$wpdb->prepare( "SELECT * FROM {$this->table_orders} WHERE id = %d", $order_id ), // phpcs:ignore
			ARRAY_A
		);

		if ( ! $order ) {
			return false;
		}

		// 1. Token validation
		if ( ! hash_equals( $order['token'], $token ) ) {
			return false;
		}

		// 2. Token expiry check
		if ( strtotime( $order['token_expiry'] ) <= time() ) {
			return false;
		}

		return true;
	}

	/**
	 * Render orders page in admin
	 */
	public function render_orders_page() {
		// Add permission check
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view orders.', 'digicommerce' ) );
		}

		// Handle actions
		if ( isset( $_GET['action'] ) && 'edit' === $_GET['action'] && isset( $_GET['id'] ) ) { // phpcs:ignore
			// Verify nonce when accessing the edit page
			if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_key( $_GET['_wpnonce'] ), 'edit_order_' . intval( $_GET['id'] ) ) ) {
				// A link from an email carries no token of this session: the admin's click on this button opens the order.
				$open = wp_nonce_url(
					add_query_arg(
						array(
							'page'   => 'digi-orders',
							'action' => 'edit',
							'id'     => intval( $_GET['id'] ),
						),
						admin_url( 'admin.php' )
					),
					'edit_order_' . intval( $_GET['id'] )
				);
				$linked = $this->get_order( intval( $_GET['id'] ) );
				printf(
					'<div class="wrap"><p><a class="button button-primary" href="%1$s">%2$s</a></p></div>',
					esc_url( $open ),
					esc_html(
						sprintf(
							/* translators: %s: order number */
							__( 'Open order %s', 'digicommerce' ),
							$linked ? $linked['order_number'] : intval( $_GET['id'] )
						)
					)
				);
				return;
			}

			// Render the Edit Order page
			$this->render_edit_order_page( intval( $_GET['id'] ) ); // phpcs:ignore
		} else {
			// Render the Orders List page
			$this->render_orders_list_page();
		}
	}

	/**
	 * Add screen options
	 */
	public function add_screen_options() {
		$screen = get_current_screen();

		// Only add to our orders page
		if ( ! is_null( $screen ) && 'digicommerce_page_digi-orders' === $screen->id ) {
			add_screen_option(
				'per_page',
				array(
					'label'   => esc_html__( 'Orders per page', 'digicommerce' ),
					'default' => 20,
					'option'  => 'digicommerce_orders_per_page',
				)
			);
		}
	}

	/**
	 * Save screen options
	 *
	 * @param string $status Status.
	 * @param string $option Option.
	 * @param int    $value Value.
	 */
	public function set_screen_option( $status, $option, $value ) {
		if ( 'digicommerce_orders_per_page' === $option ) {
			return $value;
		}
		return $status;
	}

	/**
	 * Handle actions
	 */
	public function handle_actions() {
		if ( ! isset( $_GET['page'] ) || 'digi-orders' !== $_GET['page'] || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Single action handling
		if ( isset( $_GET['action'] ) && ! empty( $_GET['id'] ) ) {
			$order_id = intval( $_GET['id'] );
			$action   = sanitize_text_field( $_GET['action'] ); // phpcs:ignore

			// Skip nonce verification for edit action since it uses form nonce
			if ( 'edit' === $action ) {
				return;
			}

			// Verify nonce with combined action and order ID
			if ( ! isset( $_GET['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['nonce'] ) ), "digi_order_{$action}_{$order_id}" ) ) {
				wp_die( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			switch ( $action ) {
				case 'trash':
					$this->delete_order( $order_id );
					wp_safe_redirect(
						add_query_arg(
							array(
								'page' => 'digi-orders',
							),
							admin_url( 'admin.php' )
						)
					);
					break;
				case 'restore':
					$this->restore_order( $order_id );
					wp_safe_redirect( admin_url( 'admin.php?page=digi-orders&status=trash' ) );
					break;
				case 'delete_permanently':
					$this->delete_order_permanently( $order_id );
					wp_safe_redirect( admin_url( 'admin.php?page=digi-orders&status=trash' ) );
					break;
			}
			exit;
		}

		// Handle bulk actions
		if ( ( isset( $_GET['action'] ) && '-1' !== $_GET['action'] ) ||
		( isset( $_GET['action2'] ) && '-1' !== $_GET['action2'] ) ) {
			// Verify the bulk actions nonce
			if ( ! check_admin_referer( 'digi_orders_bulk_action', '_wpnonce_bulk' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			// Determine the action to process
			$action = ( '-1' !== $_GET['action'] ) ? sanitize_text_field( $_GET['action'] ) : sanitize_text_field( $_GET['action2'] ); // phpcs:ignore
			$ids    = isset( $_GET['post'] ) ? array_map( 'intval', $_GET['post'] ) : array();

			if ( ! empty( $ids ) ) {
				foreach ( $ids as $id ) {
					switch ( $action ) {
						case 'mark_completed':
							$this->update_order_status( $id, 'completed' );
							break;
						case 'mark_processing':
							$this->update_order_status( $id, 'processing' );
							break;
						case 'mark_cancelled':
							$this->update_order_status( $id, 'cancelled' );
							break;
						case 'mark_refunded':
							$this->update_order_status( $id, 'refunded' );
							break;
						case 'trash':
							$this->delete_order( $id );
							break;
						case 'restore':
							$this->restore_order( $id );
							break;
						case 'delete':
							$this->delete_order_permanently( $id );
							break;
					}
				}
			}

			// Back to the same view, with the number of orders changed.
			$view = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all';
			wp_safe_redirect(
				add_query_arg(
					array(
						'status'           => $view,
						'bulk_action_done' => count( $ids ),
						'bulk_action'      => $action,
					),
					admin_url( 'admin.php?page=digi-orders' )
				)
			);
			exit;
		}
	}

	/**
	 * Render orders list page in admin
	 */
	public function render_orders_list_page() {
		global $wpdb;

		// Get screen options
		$screen   = get_current_screen();
		$per_page = (int) get_user_meta( get_current_user_id(), 'digicommerce_orders_per_page', true );
		if ( ! $per_page ) {
			$per_page = 20; // Default value
		}

		// Get total counts for each status
		$total_all        = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} WHERE status != 'trash'" ); // phpcs:ignore
		$total_completed  = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} WHERE status = 'completed'" ); // phpcs:ignore
		$total_processing = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} WHERE status = 'processing'" ); // phpcs:ignore
		$total_cancelled  = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} WHERE status = 'cancelled'" ); // phpcs:ignore
		$total_refunded   = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} WHERE status = 'refunded'" ); // phpcs:ignore
		$total_trash      = $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} WHERE status = 'trash'" ); // phpcs:ignore

		// Get the current status filter
		$valid_statuses = array( 'all', 'completed', 'processing', 'cancelled', 'refunded', 'trash' );
		$current_status = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : 'all';

		// Validate the status against allowed values
		if ( ! in_array( $current_status, $valid_statuses, true ) ) {
			$current_status = 'all'; // Default to 'all' if an invalid status is provided
		}

		$pagenum = $this->get_pagenum();
		$offset  = ( $pagenum - 1 ) * $per_page;

		// Get search query with nonce verification if search is performed
		$search_query = '';
		if ( isset( $_GET['s'] ) && isset( $_GET['is_search'] ) ) {
			// When performing a dedicated search, verify the nonce
			if ( ! isset( $_GET['search_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['search_nonce'] ) ), 'digicommerce_orders_search' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}
			$search_query = sanitize_text_field( wp_unslash( $_GET['s'] ) );
		}

		// Fetch orders with appropriate filtering
		$query_args  = array(
			'offset' => $offset,
			'limit'  => $per_page,
			'status' => 'all' === $current_status ? '' : $current_status,
			's'      => $search_query,
		);
		$total_items = $this->get_orders( array_merge( $query_args, array( 'count' => true ) ) );
		$orders      = $this->get_orders( $query_args );

		// Include the template
		include DIGICOMMERCE_PLUGIN_DIR . 'admin/orders-list.php';
	}

	/**
	 * Tells the modules about a refund once, with its amount and the total refunded so far on the order.
	 * A payment service reporting back a refund the shop already counted changes nothing.
	 *
	 * @param int   $order_id Order ID.
	 * @param float $amount   Amount of this refund; 0 means whatever was not refunded yet.
	 */
	public function refunded( $order_id, $amount ) {
		global $wpdb;
		$order = $this->get_order( $order_id );
		if ( ! $order ) {
			return;
		}

		$lock = 'digicommerce_refunded_' . (int) $order_id;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 10 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			// The modules still hear about the refund: a license or a commission must never stay as if nothing happened.
			error_log( 'DigiCommerce: refund of order ' . (int) $order_id . ' recorded without its lock.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		$meta  = $wpdb->prefix . 'digicommerce_order_meta';
		$total = (float) $order['total'];
		$done  = (float) $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$meta} WHERE order_id = %d AND meta_key = '_refunded_total'", $order_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
		$left  = round( $total - $done, 2 );
		$this_refund = $amount > 0 ? min( round( (float) $amount, 2 ), $left ) : $left;
		if ( $this_refund <= 0 ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		$done = round( $done + $this_refund, 2 );
		$wpdb->delete( $meta, array( 'order_id' => $order_id, 'meta_key' => '_refunded_total' ), array( '%d', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
		$wpdb->insert( $meta, array( 'order_id' => $order_id, 'meta_key' => '_refunded_total', 'meta_value' => $done ), array( '%d', '%s', '%s' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.SlowDBQuery
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		/**
		 * An order was refunded, in full or in part.
		 *
		 * @param int   $order_id      Order ID.
		 * @param float $amount        Amount of this refund.
		 * @param float $refunded      Total refunded on the order so far, this refund included.
		 */
		do_action( 'digicommerce_order_refunded', $order_id, $this_refund, $done );
	}

	/**
	 * Moves the expiry of the licenses bought or upgraded by some orders, after a renewal was paid.
	 *
	 * @param int[]  $order_ids Orders of the renewed subscription.
	 * @param string $expires   New expiry date.
	 */
	public function extend_licenses( $order_ids, $expires ) {
		global $wpdb;
		$table = $wpdb->prefix . 'digicommerce_licenses';
		if ( empty( $order_ids ) || $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return;
		}
		$order_ids = array_map( 'intval', $order_ids );

		// Upgraded licenses keep their first order and list the upgrade orders as JSON.
		$like = array();
		foreach ( $order_ids as $order_id ) {
			$like[] = '%' . $wpdb->esc_like( (string) $order_id ) . '%';
		}
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
			$wpdb->prepare(
				"SELECT id, order_id, upgrade_orders FROM {$table} WHERE order_id IN (" . implode( ',', array_fill( 0, count( $order_ids ), '%d' ) ) . ') OR ' . implode( ' OR ', array_fill( 0, count( $order_ids ), 'upgrade_orders LIKE %s' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder per value.
				array_merge( $order_ids, $like )
			),
			ARRAY_A
		);

		$ids = array();
		foreach ( $rows as $row ) {
			$upgrades = json_decode( (string) $row['upgrade_orders'], true );
			if ( in_array( (int) $row['order_id'], $order_ids, true ) || array_intersect( $order_ids, array_map( 'intval', is_array( $upgrades ) ? $upgrades : array() ) ) ) {
				$ids[] = (int) $row['id'];
			}
		}
		if ( $ids ) {
			$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET expires_at = %s, status = 'active', date_modified = %s WHERE id IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ") AND status <> 'revoked'", array_merge( array( $expires, current_time( 'mysql' ) ), $ids ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,PluginCheck.Security.DirectDB.UnescapedDBParameter -- One placeholder per ID; the table name comes from $wpdb->prefix.
		}
	}

	/**
	 * Update order status
	 *
	 * @param int    $order_id Order ID.
	 * @param string $status   New status.
	 * @return bool
	 * @throws Exception If refund fails.
	 */
	public function update_order_status( $order_id, $status ) {
		global $wpdb;

		$valid_statuses = array( 'processing', 'completed', 'cancelled', 'refunded', 'trash' );

		if ( ! in_array( $status, $valid_statuses, true ) ) {
			return false;
		}

		// Get current status before updating
		$current_status = $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare( "SELECT status FROM {$this->table_orders} WHERE id = %d", $order_id ) // phpcs:ignore
		);

		// If status is being changed to refunded, process the refund first
		$refund_lock = '';
		if ( 'refunded' === $status && 'refunded' !== $current_status ) {
			// One refund per order at a time: a second click waits, then finds the order refunded.
			$refund_lock = 'digicommerce_refund_' . (int) $order_id;
			if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 30 )', $refund_lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return false;
			}
			$current_status = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$this->table_orders} WHERE id = %d", $order_id ) ); // phpcs:ignore
		}

		if ( 'refunded' === $status && 'refunded' === $current_status && $refund_lock ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $refund_lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return true;
		}

		if ( 'refunded' === $status && 'refunded' !== $current_status ) {
			try {
				// Get order details
				$order = $this->get_order( $order_id );
				if ( ! $order ) {
					throw new Exception( 'Order not found' );
				}

				// Process refund based on payment method
				switch ( $order['payment_method'] ) {
					case 'stripe':
						$stripe         = DigiCommerce_Stripe::instance();
						$refund_results = $stripe->process_refund(
							$order_id,
							$order['total']
						);

						// Check refund results
						if ( empty( $refund_results ) ) {
							throw new Exception( 'No refund results returned' );
						}

						// Store refund details in order meta
						$wpdb->insert( // phpcs:ignore
							$this->table_meta,
							array(
								'order_id'   => $order_id,
								'meta_key'   => 'refund_details', // phpcs:ignore
								'meta_value' => maybe_serialize( $refund_results ), // phpcs:ignore
							),
							array( '%d', '%s', '%s' )
						);

						// Store individual refund IDs if available
						if ( ! empty( $refund_results['one_time']['refund_id'] ) ) {
							$wpdb->insert( // phpcs:ignore
								$this->table_meta,
								array(
									'order_id'   => $order_id,
									'meta_key'   => 'stripe_refund_id', // phpcs:ignore
									'meta_value' => $refund_results['one_time']['refund_id'], // phpcs:ignore
								),
								array( '%d', '%s', '%s' )
							);
						}

						if ( ! empty( $refund_results['subscription']['refund_id'] ) ) {
							$wpdb->insert( // phpcs:ignore
								$this->table_meta,
								array(
									'order_id'   => $order_id,
									'meta_key'   => 'stripe_subscription_refund_id', // phpcs:ignore
									'meta_value' => $refund_results['subscription']['refund_id'], // phpcs:ignore
								),
								array( '%d', '%s', '%s' )
							);
						}

						// Add note about the refund
						$note = 'Order refunded via Stripe.';

						$this->add_order_note( $order_id, trim( $note ) );
						break;
					case 'paypal':
						// Handle PayPal refund
						$paypal         = DigiCommerce_PayPal::instance();
						$refund_results = $paypal->process_refund( $order_id, $order['total'] );

						// Check refund results
						if ( empty( $refund_results ) ) {
							throw new Exception( 'No refund results returned' );
						}

						// Store refund details in order meta
						$wpdb->insert( // phpcs:ignore
							$this->table_meta,
							array(
								'order_id'   => $order_id,
								'meta_key'   => 'refund_details', // phpcs:ignore
								'meta_value' => maybe_serialize( $refund_results ), // phpcs:ignore
							),
							array( '%d', '%s', '%s' )
						);

						// Add note about the refund
						$note = 'Order refunded via PayPal.';

						$this->add_order_note( $order_id, trim( $note ) );
						break;

					default:
						throw new Exception( 'Unsupported payment method for refund: ' . $order['payment_method'] );
				}
			} catch ( Exception $e ) {
				$this->add_order_note( $order_id, 'Refund failed: ' . $e->getMessage() );
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $refund_lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				return false;
			}
		}

		// For non-refund status changes
		$updated = $wpdb->update( // phpcs:ignore
			$this->table_orders,
			array(
				'status'        => $status,
				'date_modified' => current_time( 'mysql' ),
			),
			array( 'id' => $order_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		if ( $refund_lock ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $refund_lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}

		// Zero rows changed is still a success: a payment service may have set the status already.
		if ( false !== $updated ) {
			do_action( 'digicommerce_order_status_updated', $order_id, $status, $current_status );
			return true;
		}

		return false;
	}

	/**
	 * Delete orders
	 *
	 * @param int $order_id Order ID.
	 */
	public function delete_order( $order_id ) {
		global $wpdb;

		// The status before the trash comes back with a restore.
		$before = $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$this->table_orders} WHERE id = %d", $order_id ) ); // phpcs:ignore
		if ( $before && 'trash' !== $before ) {
			$wpdb->delete( $this->table_meta, array( 'order_id' => $order_id, 'meta_key' => '_status_before_trash' ), array( '%d', '%s' ) ); // phpcs:ignore
			$wpdb->insert( $this->table_meta, array( 'order_id' => $order_id, 'meta_key' => '_status_before_trash', 'meta_value' => $before ), array( '%d', '%s', '%s' ) ); // phpcs:ignore
		}

		// Update the order status to 'trash'
		$updated = $wpdb->update( // phpcs:ignore
			$this->table_orders,
			array( 'status' => 'trash' ),
			array( 'id' => $order_id ),
			array( '%s' ),
			array( '%d' )
		);

		return false !== $updated;
	}

	/**
	 * Restore an order from trash
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public function restore_order( $order_id ) {
		global $wpdb;

		// Back to the status it had before the trash; orders trashed before 1.2.4 come back as processing.
		$before = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$this->table_meta} WHERE order_id = %d AND meta_key = '_status_before_trash' ORDER BY id DESC LIMIT 1", $order_id ) ); // phpcs:ignore
		$status = in_array( $before, array( 'completed', 'processing', 'cancelled', 'refunded' ), true ) ? $before : 'processing';

		$updated = $wpdb->update( // phpcs:ignore
			$this->table_orders,
			array( 'status' => $status ),
			array( 'id' => $order_id ),
			array( '%s' ),
			array( '%d' )
		);
		$wpdb->delete( $this->table_meta, array( 'order_id' => $order_id, 'meta_key' => '_status_before_trash' ), array( '%d', '%s' ) ); // phpcs:ignore

		return false !== $updated;
	}

	/**
	 * Permanently delete an order
	 *
	 * @param int $order_id Order ID.
	 * @return bool
	 */
	public function delete_order_permanently( $order_id ) {
		global $wpdb;

		$deleted = $wpdb->delete( // phpcs:ignore
			$this->table_orders,
			array( 'id' => $order_id ),
			array( '%d' )
		);

		if ( $deleted ) {
			// Nothing of the order stays behind: its products, billing details, notes and meta go with it.
			foreach ( array( $this->table_items, $this->table_billing, $this->table_notes, $this->table_meta ) as $table ) {
				$wpdb->delete( $table, array( 'order_id' => $order_id ), array( '%d' ) ); // phpcs:ignore
			}
			do_action( 'digicommerce_order_deleted', $order_id );
		}

		return false !== $deleted;
	}

	/**
	 * Get subscription data for order
	 *
	 * @param int $order_id Order ID.
	 */
	public function get_order_subscription_data( $order_id ) {
		if ( ! class_exists( 'DigiCommerce_Pro' ) ) {
			return false;
		}

		global $wpdb;
		return $wpdb->get_row( // phpcs:ignore
			$wpdb->prepare(
				"SELECT s.* FROM {$wpdb->prefix}digicommerce_subscriptions s
            INNER JOIN {$wpdb->prefix}digicommerce_subscription_items si 
            ON s.id = si.subscription_id
            WHERE si.order_id = %d",
				$order_id
			),
			ARRAY_A
		);
	}

	/**
	 * Render order item page in admin
	 *
	 * @param int $order_id Order ID.
	 */
	public function render_edit_order_page( $order_id ) {
		if ( ! $order_id || ! is_numeric( $order_id ) ) {
			wp_die( esc_html__( 'Invalid order ID.', 'digicommerce' ) );
		}

		$order = $this->get_order( $order_id );
		if ( ! $order ) {
			wp_die( esc_html__( 'Order not found.', 'digicommerce' ) );
		}

		// Include your custom edit page
		include DIGICOMMERCE_PLUGIN_DIR . 'admin/edit-order.php';
	}

	/**
	 * Handle the order edit form submission
	 */
	public function handle_edit_order_form() {
		// Check if this is an order edit form submission
		if ( ! isset( $_POST['edit_order_nonce_field'] ) ) {
			return;
		}

		// Verify nonce
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['edit_order_nonce_field'] ) ), 'edit_order_nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'digicommerce' ) );
		}

		// Check permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to edit orders.', 'digicommerce' ) );
		}

		global $wpdb;

		// Get order ID from URL
		$order_id = isset( $_GET['id'] ) ? intval( $_GET['id'] ) : 0;
		if ( ! $order_id ) {
			wp_die( esc_html__( 'Invalid order ID.', 'digicommerce' ) );
		}

		// Get current order status
		$current_order  = $this->get_order( $order_id );
		$current_status = $current_order['status'];

		// Update order status if changed
		if ( isset( $_POST['order_status'] ) ) {
			$new_status     = sanitize_text_field( $_POST['order_status'] ); // phpcs:ignore
			$valid_statuses = array( 'processing', 'completed', 'cancelled', 'refunded' );

			if ( in_array( $new_status, $valid_statuses ) ) {
				$this->update_order_status( $order_id, $new_status );

				// Send cancelled email if status changed to cancelled and email notification is enabled
				if ( 'cancelled' === $new_status && 'cancelled' !== $current_status && DigiCommerce()->get_option( 'email_order_cancelled' ) ) {
					DigiCommerce_Emails::instance()->send_order_cancelled( $order_id );
				}

				// Send refunded email if status changed to refunded and email notification is enabled
				if ( 'refunded' === $new_status && 'refunded' !== $current_status && DigiCommerce()->get_option( 'email_order_refunded' ) ) {
					DigiCommerce_Emails::instance()->send_order_refunded( $order_id );
				}
			}
		}

		// Update billing details
		$billing_fields = array(
			'first_name' => 'sanitize_text_field',
			'last_name'  => 'sanitize_text_field',
			'email'      => 'sanitize_email',
			'phone'      => 'sanitize_text_field',
			'company'    => 'sanitize_text_field',
			'address'    => 'sanitize_textarea_field',
			'city'       => 'sanitize_text_field',
			'postcode'   => 'sanitize_text_field',
			'country'    => 'sanitize_text_field',
			'vat_number' => 'sanitize_text_field',
		);

		$billing_data = array();
		foreach ( $billing_fields as $field => $sanitize_function ) {
			if ( isset( $_POST[ 'billing_' . $field ] ) ) {
				$billing_data[ $field ] = $sanitize_function( $_POST[ 'billing_' . $field ] ); // phpcs:ignore
			}
		}

		if ( ! empty( $billing_data ) ) {
			$this->update_billing_details( $order_id, $billing_data );

			// Get user ID from orders table
			$user_id = $wpdb->get_var( // phpcs:ignore
				$wpdb->prepare( "SELECT user_id FROM {$this->table_orders} WHERE id = %d", $order_id ) // phpcs:ignore
			);

			if ( $user_id ) {
				// First update WordPress core user data
				$userdata = array(
					'ID'         => $user_id,
					'first_name' => $billing_data['first_name'],
					'last_name'  => $billing_data['last_name'],
					'user_email' => $billing_data['email'],
				);

				// Then update user meta fields
				foreach ( $billing_data as $field => $value ) {
					$meta_key = 'billing_' . $field;
					update_user_meta( $user_id, $meta_key, $value );
				}
			}
		}

		// Handle note
		if ( ! empty( $_POST['order_note'] ) ) {
			$note_content = sanitize_textarea_field( $_POST['order_note'] ); // phpcs:ignore
			$this->add_order_note( $order_id, $note_content );
		}

		// Set update message
		$redirect_url = add_query_arg(
			array(
				'page'     => 'digi-orders',
				'action'   => 'edit',
				'id'       => $order_id,
				'_wpnonce' => wp_create_nonce( 'edit_order_' . $order_id ),
				'updated'  => '1',
			),
			admin_url( 'admin.php' )
		);

		wp_redirect( $redirect_url ); // phpcs:ignore
		exit;
	}

	/**
	 * Get orders for admin list
	 *
	 * @param array $args Arguments for fetching orders.
	 */
	private function get_orders( $args = array() ) {
		global $wpdb;

		$defaults = array(
			'offset'  => 0,
			'limit'   => 20,
			'orderby' => 'date_created',
			'order'   => 'DESC',
			'status'  => '',
			's'       => '', // Search query
		);

		$args = wp_parse_args( $args, $defaults );

		$where = 'WHERE 1=1';

		// Exclude trash for "all" status
		if ( 'all' === $args['status'] || '' === $args['status'] ) {
			$where .= " AND o.status != 'trash'";
		} elseif ( ! empty( $args['status'] ) ) {
			$where .= $wpdb->prepare( ' AND o.status = %s', $args['status'] );
		}

		// Search query: the order number, the name or the email of the buyer.
		if ( ! empty( $args['s'] ) ) {
			$search = '%' . $wpdb->esc_like( $args['s'] ) . '%';
			$where .= $wpdb->prepare(
				' AND (o.order_number LIKE %s OR b.first_name LIKE %s OR b.last_name LIKE %s OR b.email LIKE %s OR CONCAT(b.first_name, \' \', b.last_name) LIKE %s)',
				$search,
				$search,
				$search,
				$search,
				$search
			);
		}

		if ( ! empty( $args['count'] ) ) {
			return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$this->table_orders} o LEFT JOIN {$this->table_billing} b ON o.id = b.order_id $where" ); // phpcs:ignore
		}

		// Sanitize orderby and order parameters
		$allowed_orderby = array( 'id', 'order_number', 'user_id', 'status', 'total', 'date_created', 'date_modified' );
		$orderby_column  = in_array( $args['orderby'], $allowed_orderby ) ? $args['orderby'] : 'date_created';
		$order_direction = strtoupper( $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';

		// Construct the query with fully prepared SQL
		$query = $wpdb->prepare( "SELECT o.*, b.first_name, b.last_name, b.email, (SELECT i.name FROM {$this->table_items} i WHERE i.order_id = o.id ORDER BY i.id LIMIT 1) AS first_item, (SELECT COUNT(*) FROM {$this->table_items} i WHERE i.order_id = o.id) AS item_count FROM {$this->table_orders} o LEFT JOIN {$this->table_billing} b ON o.id = b.order_id $where ORDER BY o." . $orderby_column . " " . $order_direction . " LIMIT %d OFFSET %d", $args['limit'], $args['offset'] ); // phpcs:ignore

		return $wpdb->get_results( $query, ARRAY_A ); // phpcs:ignore
	}

	/**
	 * Get current admin page number
	 */
	private function get_pagenum() {
		// Only allow pagination for users with appropriate permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			return 1;
		}

		$pagenum = 1;

		// Check if paged parameter exists and verify nonce when necessary
		if ( isset( $_REQUEST['paged'] ) ) {
			// Only verify nonce if this is a form submission or explicit navigation
			if ( isset( $_REQUEST['_wpnonce'] ) && wp_verify_nonce( sanitize_key( $_REQUEST['_wpnonce'] ), 'digi_orders_pagination' ) ) {
				$pagenum = absint( $_REQUEST['paged'] );
			} elseif ( ! isset( $_REQUEST['_wpnonce'] ) && is_admin() ) {
				// Allow pagination from WP admin navigation links which don't include nonces
				$pagenum = absint( $_REQUEST['paged'] );
			}
		}

		return max( 1, $pagenum );
	}

	/**
	 * Correct format for EU countries
	 *
	 * @param string $city City name.
	 * @param string $postal_code Postal code.
	 * @param string $country_code Country code.
	 * @param array  $countries List of countries.
	 */
	public function format_city_postal( $city, $postal_code, $country_code, $countries ) {
		// Check if the country is in the EU
		$is_eu = isset( $countries[ $country_code ]['eu'] ) ? $countries[ $country_code ]['eu'] : false;

		// Postal code first in the EU, city first elsewhere, and a part left empty leaves no comma behind.
		$parts = $is_eu ? array( $postal_code, $city ) : array( $city, $postal_code );
		return implode( ', ', array_filter( array_map( 'trim', array_map( 'strval', $parts ) ), 'strlen' ) );
	}

	/**
	 * Enqueue admin assets
	 *
	 * @param string $hook Current page hook.
	 */
	public function enqueue_admin_assets( $hook ) {
		if ( strpos( $hook, 'digi-orders' ) === false ) {
			return;
		}

		wp_enqueue_script(
			'choices',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/choices.js',
			array(),
			'11.0.2',
			true
		);

		wp_enqueue_script(
			'digicommerce-orders-admin',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/orders-admin.js',
			array( 'choices' ),
			DIGICOMMERCE_VERSION,
			true
		);
	}

	/**
	 * Enqueue frontend assets
	 *
	 * @param string $hook Current page hook.
	 */
	public function enqueue_frontend_assets( $hook ) {
		// Only enqueue on account page
		if ( ! DigiCommerce()->is_account_page() ) {
			return;
		}

		// Only enqueue when viewing an order or subscription
		if ( ! isset( $_GET['view-order'] ) && ! isset( $_GET['view-subscription'] ) ) { // phpcs:ignore
			return;
		}

		wp_enqueue_script(
			'html2canvas',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/html2canvas.js',
			array(),
			'1.4.1',
			true
		);

		wp_enqueue_script(
			'jspdf',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/jspdf.js',
			array(),
			'3.0.1',
			true
		);

		wp_enqueue_script(
			'digicommerce-pdf-generator',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/front/pdf-generator.js',
			array( 'html2canvas', 'jspdf' ),
			DIGICOMMERCE_VERSION,
			true
		);

		// Localize the script
		wp_localize_script(
			'digicommerce-pdf-generator',
			'digicommercePDF',
			array(
				'i18n' => array(
					'unknown'           => esc_html__( 'Unknown', 'digicommerce' ),
					'invoiceId'         => esc_html__( 'Invoice ID', 'digicommerce' ),
					'date'              => esc_html__( 'Date', 'digicommerce' ),
					'nextDate'          => esc_html__( 'Next Payment', 'digicommerce' ),
					'from'              => esc_html_x( 'From', 'sender of an invoice', 'digicommerce' ),
					'billTo'            => esc_html__( 'Bill To', 'digicommerce' ),
					'orderDetails'      => esc_html__( 'Order Details', 'digicommerce' ),
					'product'           => esc_html__( 'Product', 'digicommerce' ),
					'total'             => esc_html__( 'Total', 'digicommerce' ),
					'totalLabel'        => esc_html__( 'Total:', 'digicommerce' ),
					'invoice'           => esc_html__( 'invoice', 'digicommerce' ),
					'allRightsReserved' => str_replace(
						array( '{year}', '{site}' ),
						array( date( 'Y' ), esc_html( get_bloginfo( 'name' ) ) ), // phpcs:ignore
						wp_kses_post( DigiCommerce()->get_option( 'invoices_footer', esc_html__( 'Copyright © {year} {site} All rights reserved.', 'digicommerce' ) ) )
					),
					'generating'        => esc_html__( 'Generating PDF...', 'digicommerce' ),
					'errorMessage'      => esc_html__( 'Failed to generate PDF. Please try again.', 'digicommerce' ),
				),
			)
		);
	}

	/**
	 * Whether a VAT number lets a sale to another EU country go without VAT: its format is right and VIES, the register
	 * of the European Commission, says it exists. When VIES does not answer, the sale keeps its VAT.
	 *
	 * @param string $vat_number VAT number.
	 * @param string $country_code Country of the buyer.
	 * @return bool
	 */
	public function validate_vat_number( $vat_number, $country_code ) {
		if ( ! $this->vat_number_format( $vat_number, $country_code ) ) {
			return false;
		}

		if ( ! DigiCommerce_Vies::enabled() ) {
			return true;
		}
		return 'valid' === DigiCommerce_Vies::check( $country_code, $vat_number )['state'];
	}

	/**
	 * Whether a VAT number has the format of its EU country.
	 *
	 * @param string $vat_number VAT number.
	 * @param string $country_code Country of the buyer.
	 * @return bool
	 */
	public function vat_number_format( $vat_number, $country_code ) {
		// Remove any spaces or special characters
		$vat_number = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat_number ) );

		// Greek numbers start with EL.
		$country_code = DigiCommerce_Vies::prefix( $country_code );

		// Check if VAT number starts with country code
		if ( ! str_starts_with( $vat_number, $country_code ) ) {
			return false;
		}

		// Define VAT number formats for EU countries
		$formats = array(
			'AT' => '/^ATU[0-9]{8}$/',
			'BE' => '/^BE[0-9]{10}$/',
			'BG' => '/^BG[0-9]{9,10}$/',
			'CY' => '/^CY[0-9]{8}[A-Z]$/',
			'CZ' => '/^CZ[0-9]{8,10}$/',
			'DE' => '/^DE[0-9]{9}$/',
			'DK' => '/^DK[0-9]{8}$/',
			'EE' => '/^EE[0-9]{9}$/',
			'EL' => '/^EL[0-9]{9}$/',
			'ES' => '/^ES[A-Z0-9][0-9]{7}[A-Z0-9]$/',
			'FI' => '/^FI[0-9]{8}$/',
			'FR' => '/^FR[0-9A-Z]{2}[0-9]{9}$/',
			'HR' => '/^HR[0-9]{11}$/',
			'HU' => '/^HU[0-9]{8}$/',
			'IE' => '/^IE[0-9][A-Z0-9][0-9]{5}[A-Z]$/',
			'IT' => '/^IT[0-9]{11}$/',
			'LT' => '/^LT([0-9]{9}|[0-9]{12})$/',
			'LU' => '/^LU[0-9]{8}$/',
			'LV' => '/^LV[0-9]{11}$/',
			'MT' => '/^MT[0-9]{8}$/',
			'NL' => '/^NL[0-9]{9}B[0-9]{2}$/',
			'PL' => '/^PL[0-9]{10}$/',
			'PT' => '/^PT[0-9]{9}$/',
			'RO' => '/^RO[0-9]{2,10}$/',
			'SE' => '/^SE[0-9]{12}$/',
			'SI' => '/^SI[0-9]{8}$/',
			'SK' => '/^SK[0-9]{10}$/',
		);

		// Check if country has a defined format
		if ( ! isset( $formats[ $country_code ] ) ) {
			return false;
		}

		// Validate against the country's format
		return (bool) preg_match( $formats[ $country_code ], $vat_number );
	}
}

// Initialize the class
DigiCommerce_Orders::instance();
