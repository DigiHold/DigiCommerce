<?php
defined( 'ABSPATH' ) || exit;

/**
 * Checkout class for DigiCommerce
 */
class DigiCommerce_Checkout {
	/**
	 * The single instance of the class
	 *
	 * @var DigiCommerce_Checkout
	 */
	private static $instance = null;

	/**
	 * Cart items
	 *
	 * @var array
	 */
	private $cart_items = array();

	/**
	 * Session cookie name
	 *
	 * @var string
	 */
	private $_cookie;

	/**
	 * Flag to indicate if a session cookie is set
	 *
	 * @var bool
	 */
	private $_has_cookie = false;

	/**
	 * Work to run once the answer is sent.
	 *
	 * @var callable[]
	 */
	private $deferred = array();

	/**
	 * Instance
	 *
	 * @return DigiCommerce_Checkout - Main instance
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
		$this->_cookie = 'digicommerce_session_' . COOKIEHASH;

		// Only initialize session on specific pages or actions
		if ( $this->should_start_session() ) {
			add_action( 'init', array( $this, 'init_session' ), 5 );
		}

		add_action( 'shutdown', array( $this, 'maybe_set_cart_cookies' ), 0 );

		add_action( 'init', array( $this, 'init' ) );
		add_action( 'wp_ajax_digicommerce_add_to_cart', array( $this, 'add_to_cart' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_add_to_cart', array( $this, 'add_to_cart' ) );
		add_action( 'wp_ajax_digicommerce_free_for_email', array( $this, 'free_for_email' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_free_for_email', array( $this, 'free_for_email' ) );
		add_action( 'wp_ajax_digicommerce_process_checkout', array( $this, 'process_checkout' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_process_checkout', array( $this, 'process_checkout' ) );
		add_action( 'admin_notices', array( $this, 'refused_payment_notice' ) );

		if ( DigiCommerce()->get_option( 'login_during_checkout' ) ) :
			add_action( 'wp_ajax_digicommerce_login_checkout', array( $this, 'login_checkout' ) );
			add_action( 'wp_ajax_nopriv_digicommerce_login_checkout', array( $this, 'login_checkout' ) );
		endif;

		if ( ! DigiCommerce()->get_option( 'remove_product' ) ) :
			add_action( 'wp_ajax_digicommerce_remove_cart_item', array( $this, 'remove_cart_item' ) );
			add_action( 'wp_ajax_nopriv_digicommerce_remove_cart_item', array( $this, 'remove_cart_item' ) );
		endif;

		// Add modal to footer
		if ( ! empty( DigiCommerce()->get_option( 'modal_terms', '' ) ) ) :
			add_action( 'wp_footer', array( $this, 'modal' ) );
		endif;

		// Add handlers for user login/logout to get/remove sessions
		add_action( 'wp_login', array( $this, 'handle_user_login' ), 10, 2 );
		add_action( 'wp_logout', array( $this, 'handle_user_logout' ) );

		// Add cleanup schedule if not already scheduled
		if ( ! wp_next_scheduled( 'digicommerce_cleanup_sessions' ) ) {
			wp_schedule_event( time(), 'daily', 'digicommerce_cleanup_sessions' );
		}
		add_action( 'digicommerce_cleanup_sessions', array( $this, 'cleanup_expired_sessions' ) );
	}

	/**
	 * Start session if necessary
	 *
	 * @return array
	 */
	private function should_start_session() {
		// Always start session for AJAX requests
		if ( wp_doing_ajax() ) {
			return true;
		}

		// Start session for checkout page
		if ( DigiCommerce()->is_checkout_page() ) {
			return true;
		}

		// Start session if we have order parameters (success page)
		if ( isset( $_GET['order_id'] ) && isset( $_GET['token'] ) ) { // phpcs:ignore
			return true;
		}

		// Check if there's an existing valid session
		if ( isset( $_COOKIE[ $this->_cookie ] ) ) {
			$session_key = sanitize_text_field( $_COOKIE[ $this->_cookie ] ); // phpcs:ignore

			$session_data = $this->get_session( $session_key );
			if ( $session_data ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Initialize session
	 */
	public function init_session() {
		$session_data     = $this->current_session();
		$this->cart_items = isset( $session_data['cart'] ) ? $this->reprice_cart_items( $session_data['cart'] ) : array();

		// Make cart items available globally
		add_filter( 'digicommerce_cart_items', array( $this, 'get_cart_items' ) );
	}

	/**
	 * Initialize
	 */
	public function init() {
		// Check for direct checkout parameters when getting cart items
		$this->maybe_handle_direct_checkout();
	}

	/**
	 * Install tables
	 */
	public function install_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = $wpdb->prefix . 'digicommerce_sessions';
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE $table_name (
            session_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            session_key VARCHAR(64) NOT NULL,
            session_value LONGTEXT NOT NULL,
            session_expiry BIGINT(20) NOT NULL,
            PRIMARY KEY (session_id),
            UNIQUE KEY session_key (session_key)
        ) $charset_collate;";

		dbDelta( $sql );
	}

	/**
	 * Get session cookie
	 */
	private function get_session_cookie() {
		return isset( $_COOKIE[ $this->_cookie ] ) ? sanitize_text_field( $_COOKIE[ $this->_cookie ] ) : false; // phpcs:ignore
	}

	/**
	 * Set session cookie
	 *
	 * @param bool   $force - Force setting the cookie.
	 * @param string $session_key - Session key.
	 */
	public function set_session_cookie( $force = false, $session_key = null ) {
		if ( headers_sent() ) {
			return;
		}

		// Don't set cookie for logged in users
		if ( is_user_logged_in() ) {
			return;
		}

		if ( $force || ! $this->get_session_cookie() ) {
			$key_to_use = $session_key ? $session_key : $this->generate_session_key();

			$secure = apply_filters( 'digicommerce_cookie_secure', is_ssl() );

			setcookie(
				$this->_cookie,
				$key_to_use,
				array(
					'expires'  => time() + 30 * DAY_IN_SECONDS,
					'path'     => COOKIEPATH ? COOKIEPATH : '/',
					'domain'   => COOKIE_DOMAIN,
					'secure'   => $secure,
					'httponly' => true,
					'samesite' => 'Lax',
				)
			);

			$_COOKIE[ $this->_cookie ] = $key_to_use;
			$this->_has_cookie         = true;
		}
	}

	/**
	 * Generate session key
	 */
	private function generate_session_key() {
		$random_string = wp_generate_password( 32, true, true );
		return 't_' . substr( md5( $random_string ), 2 );
	}

	/**
	 * Ends the session of a cart that is empty. Most requests never read the cart, so its session says what it holds. A
	 * coupon taken before the first product waits there too.
	 */
	public function maybe_set_cart_cookies() {
		if ( headers_sent() || ! did_action( 'wp_loaded' ) || ! empty( $this->cart_items ) || ! isset( $_COOKIE[ $this->_cookie ] ) ) {
			return;
		}
		$session = $this->get_session( sanitize_text_field( wp_unslash( $_COOKIE[ $this->_cookie ] ) ) );
		if ( empty( $session['cart'] ) && empty( $session['discount'] ) ) {
			$this->clear_session_cookie();
		}
	}

	/**
	 * Clear session cookie
	 */
	private function clear_session_cookie() {
		if ( headers_sent() ) {
			return;
		}

		setcookie(
			$this->_cookie,
			'',
			array(
				'expires'  => time() - YEAR_IN_SECONDS,
				'path'     => COOKIEPATH ? COOKIEPATH : '/',
				'domain'   => COOKIE_DOMAIN,
				'secure'   => is_ssl(),
				'httponly' => true,
				'samesite' => 'Strict',
			)
		);

		unset( $_COOKIE[ $this->_cookie ] );
		$this->_has_cookie = false;
	}

	/**
	 * Get current session key
	 */
	public function get_current_session_key() {
		// For logged-in users, always use user ID
		if ( is_user_logged_in() ) {
			$key = 'user_' . get_current_user_id();
			return $key;
		}

		// Check for existing cookie
		if ( isset( $_COOKIE[ $this->_cookie ] ) ) {
			$key = sanitize_text_field( $_COOKIE[ $this->_cookie ] ); // phpcs:ignore

			// Return the existing key, even if session data is missing
			return $key;
		}

		// If no cookie exists, generate a new key
		$new_key = $this->generate_session_key();
		$this->set_session_cookie( true, $new_key );

		return $new_key;
	}

	/**
	 * Session of the visitor. Unlike get_current_session_key(), it gives a new visitor no cookie, so a page that only
	 * reads the cart can stay in a page cache.
	 *
	 * @return array|null
	 */
	public function current_session() {
		return is_user_logged_in() || $this->get_session_cookie() ? $this->get_session( $this->get_current_session_key() ) : null;
	}

	/**
	 * Get session
	 *
	 * @param string $session_key - Session key.
	 */
	public function get_session( $session_key ) {
		global $wpdb;

		$table_name   = $wpdb->prefix . 'digicommerce_sessions';
		$session_data = $wpdb->get_row( // phpcs:ignore
			$wpdb->prepare( "SELECT session_value, session_expiry FROM $table_name WHERE session_key = %s", $session_key ) // phpcs:ignore
		);

		if ( $session_data ) {
			if ( $session_data->session_expiry > time() ) {
				$unserialized = maybe_unserialize( $session_data->session_value );
				return $unserialized;
			}
		}

		return null;
	}

	/**
	 * Save session
	 *
	 * @param string $session_key - Session key.
	 * @param array  $session_value - Session value.
	 */
	public function save_session( $session_key, $session_value ) {
		global $wpdb;

		$table_name     = $wpdb->prefix . 'digicommerce_sessions';
		$session_expiry = time() + 30 * DAY_IN_SECONDS;

		$result = $wpdb->replace( // phpcs:ignore
			$table_name,
			array(
				'session_key'    => $session_key,
				'session_value'  => maybe_serialize( $session_value ),
				'session_expiry' => $session_expiry,
			),
			array( '%s', '%s', '%d' )
		);

		return $result;
	}

	/**
	 * Delete session
	 *
	 * @param string $session_key - Session key.
	 */
	private function delete_session( $session_key ) {
		global $wpdb;

		$table_name = $wpdb->prefix . 'digicommerce_sessions';
		$wpdb->delete( $table_name, array( 'session_key' => $session_key ), array( '%s' ) ); // phpcs:ignore
	}

	/**
	 * Cleanup expired sessions
	 */
	public function cleanup_expired_sessions() {
		global $wpdb;
		$table_name = $wpdb->prefix . 'digicommerce_sessions';

		// Delete expired sessions and empty carts
		$wpdb->query( // phpcs:ignore
			$wpdb->prepare( "DELETE FROM {$table_name} WHERE session_expiry < %d OR ( session_value LIKE %s AND session_key NOT LIKE %s )", // phpcs:ignore
				time(),
				'%' . $wpdb->esc_like( serialize( array( 'cart' => array() ) ) ) . '%', // phpcs:ignore
				'user_%'
			)
		);
	}

	/**
	 * Handle user login
	 *
	 * @param string $user_login - User login.
	 * @param object $user - User object.
	 */
	public function handle_user_login( $user_login, $user ) {
		if ( isset( $_COOKIE[ $this->_cookie ] ) ) {
			$guest_session_key = sanitize_text_field( $_COOKIE[ $this->_cookie ] ); // phpcs:ignore
			$user_session_key  = 'user_' . $user->ID;

			$guest_session = $this->get_session( $guest_session_key );

			if ( $guest_session ) {
				$this->save_session( $user_session_key, $guest_session );
				$this->delete_session( $guest_session_key );
			}

			$this->clear_session_cookie();
		}
	}

	/**
	 * Handle user logout
	 */
	public function handle_user_logout() {
		if ( ! empty( $this->cart_items ) ) {
			$session_key = $this->generate_session_key();
			$this->save_session( $session_key, array( 'cart' => $this->cart_items ) );
			$this->set_session_cookie( true, $session_key );
		}
	}

	/**
	 * Add to cart
	 *
	 * @throws Exception - Exception.
	 */
	public function add_to_cart() {
		try {
			// More lenient nonce check for cart operations
			$nonce_check = check_ajax_referer( 'digicommerce_add_to_cart', 'nonce', false );
        
			// For cart operations, we allow non-logged users but still verify the nonce when possible
			if ( ! $nonce_check && is_user_logged_in() ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'digicommerce' ) ) );
				return;
			}

			// Ensure session is initialized for AJAX requests
			if ( ! did_action( 'init' ) || empty( $this->cart_items ) ) {
				$this->init_session();
			}

			$product_id     = isset( $_POST['product_id'] ) ? intval( $_POST['product_id'] ) : 0;
			$variation_name = isset( $_POST['variation_name'] ) ? sanitize_text_field( wp_unslash( $_POST['variation_name'] ) ) : ''; // phpcs:ignore
			$variation_id   = isset( $_POST['variation_id'] ) ? sanitize_text_field( wp_unslash( $_POST['variation_id'] ) ) : ''; // phpcs:ignore

			// Get the product details
			$product = get_post( $product_id );
			if ( ! $product || 'digi_product' !== $product->post_type || 'publish' !== $product->post_status ) {
				throw new Exception( esc_html__( 'Invalid product.', 'digicommerce' ) );
			}

			// The price comes from the product, never from the request, except the amount a buyer names where the product allows it.
			$named = $this->chosen_price( $product_id, isset( $_POST['chosen_price'] ) ? sanitize_text_field( wp_unslash( $_POST['chosen_price'] ) ) : null );
			$asked = isset( $_POST['chosen_price'] ) ? round( (float) sanitize_text_field( wp_unslash( $_POST['chosen_price'] ) ), 2 ) : null;
			if ( $named && null !== $asked && $asked < $named['min'] ) {
				/* translators: %s: minimum price */
				throw new Exception( esc_html( sprintf( __( 'The price of this product is at least %s.', 'digicommerce' ), wp_strip_all_tags( DigiCommerce_Product::instance()->format_price( $named['min'] ) ) ) ) );
			}
			// An amount a card cannot pay is refused with the smallest one, never raised without telling the buyer.
			if ( $named && null !== $asked && $asked > 0 && $asked < $this->minimum_charge() ) {
				/* translators: %s: smallest amount */
				throw new Exception( esc_html( sprintf( __( 'Choose 0 or at least %s, the smallest amount a card can pay.', 'digicommerce' ), wp_strip_all_tags( DigiCommerce_Product::instance()->format_price( $this->minimum_charge() ) ) ) ) );
			}
			$price = $named ? $named['price'] : $this->get_product_price( $product_id, $variation_name, $variation_id );
			if ( null === $price ) {
				throw new Exception( esc_html__( 'Choose one of the options of this product.', 'digicommerce' ) );
			}

			// The cart keeps the ID of the chosen price with its name, so the order finds it again after a rename.
			$variation      = ! $named && 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) ? DigiCommerce_Orders::instance()->find_price( $product_id, $variation_id, $variation_name ) : null;
			$variation_id   = $variation ? (string) ( $variation['id'] ?? '' ) : '';
			$variation_name = $variation ? sanitize_text_field( (string) ( $variation['name'] ?? '' ) ) : $variation_name;

			// Get current session and cart data
			$session_key  = $this->get_current_session_key();
			$session_data = $this->get_session( $session_key );

			if ( ! isset( $session_data['cart'] ) ) {
				$session_data['cart'] = array();
			}

			$cart_items     = array();
			// A price of the product was chosen, named or not.
			$has_variations = ! empty( $variation_name ) || ! empty( $variation );

			// Process existing cart items
			foreach ( $session_data['cart'] as $cart_item ) {
				if ( $cart_item['product_id'] === $product_id ) {
					// A new amount named for a product already in the cart replaces the earlier one.
					if ( $has_variations || $named ) {
						// Skip this product entirely - we'll add the new variation
						continue;
					} else {
						// For non-variation products, if it exists, don't add it again
						wp_send_json_success(
							array(
								'message'  => esc_html__( 'Product already in cart.', 'digicommerce' ),
								'cart'     => $this->cart_items,
								'redirect' => get_permalink( DigiCommerce()->get_option( 'checkout_page_id', '' ) ),
							)
						);
						return;
					}
				}
				// Keep all other products
				$cart_items[] = $cart_item;
			}

			// Get subscription details
			$subscription_data = array();
			if ( $has_variations ) {
				// Subscription settings of the chosen price.
				if ( $variation ) {
					$subscription_data = array(
						'subscription_enabled'    => ! empty( $variation['subscription_enabled'] ),
						'subscription_period'     => $variation['subscription_period'] ?? 'month',
						'subscription_free_trial' => $variation['subscription_free_trial'] ?? array(
							'duration' => 0,
							'period'   => 'days',
						),
						'subscription_signup_fee' => $variation['subscription_signup_fee'] ?? 0,
					);
				}
			} else {
				// Get regular product subscription settings
				$subscription_data = array(
					'subscription_enabled'    => get_post_meta( $product_id, 'digi_subscription_enabled', true ),
					'subscription_period'     => get_post_meta( $product_id, 'digi_subscription_period', true ),
					'subscription_free_trial' => get_post_meta( $product_id, 'digi_subscription_free_trial', true ),
					'subscription_signup_fee' => get_post_meta( $product_id, 'digi_subscription_signup_fee', true ),
				);
			}

			// Create new cart item
			$new_item = array(
				'product_id'     => $product_id,
				'name'           => $product->post_title,
				'price'          => $price,
				'variation_name' => $variation_name,
				'variation_id'   => $variation_id,
			);
			if ( $named ) {
				$new_item['chosen_price'] = $price;
			}

			// Add subscription data if enabled
			if ( ! empty( $subscription_data ) && ! empty( $subscription_data['subscription_enabled'] ) ) {
				$new_item['subscription_enabled']    = $subscription_data['subscription_enabled'];
				$new_item['subscription_period']     = $subscription_data['subscription_period'];
				$new_item['subscription_free_trial'] = $subscription_data['subscription_free_trial'];
				$new_item['subscription_signup_fee'] = $subscription_data['subscription_signup_fee'];

				if ( DigiCommerce()->is_paypal_enabled() ) {
					$new_item['needs_paypal_plan'] = true;
				}
			}

			// Add new item to cart
			$cart_items[] = $new_item;

			// Update session data
			$session_data['cart'] = $cart_items;
			$this->cart_items     = $cart_items;

			// Save to session
			$this->save_session( $session_key, $session_data );

			// Get checkout page URL
			$checkout_url = get_permalink( DigiCommerce()->get_option( 'checkout_page_id', '' ) );

			// Determine appropriate success message
			$message = $has_variations ?
				esc_html__( 'Product variation updated in cart.', 'digicommerce' ) :
				esc_html__( 'Product added to cart.', 'digicommerce' );

			wp_send_json_success(
				array(
					'message'  => $message,
					'cart'     => $this->cart_items,
					'redirect' => $checkout_url,
				)
			);

		} catch ( Exception $e ) {
			wp_send_json_error(
				array(
					'message' => $e->getMessage(),
				)
			);
		}
	}

	/**
	 * Log in during checkout
	 *
	 * @throws Exception - Exception.
	 */
	public function login_checkout() {
		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_login_checkout_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			// Initialize the security instance
			$security = DigiCommerce_Security::instance();

			// Check rate limiting
			$ip_address = $security->get_client_ip();
			if ( ! $security->check_rate_limit( 'login', $ip_address ) ) {
				throw new Exception( esc_html__( 'Too many login attempts. Please try again later.', 'digicommerce' ) );
			}

			// Check reCAPTCHA if enabled
			$recaptcha_token = isset( $_POST['recaptcha_token'] ) ? sanitize_text_field( $_POST['recaptcha_token'] ) : ''; // phpcs:ignore
			if ( ! empty( DigiCommerce()->get_option( 'recaptcha_site_key' ) ) ) {
				if ( ! $security->verify_recaptcha( $recaptcha_token ) ) {
					$security->increment_rate_limit( 'login', $ip_address );
					throw new Exception( esc_html__( 'reCAPTCHA verification failed.', 'digicommerce' ) );
				}
			}

			// Get and sanitize login data
			$username = isset( $_POST['username'] ) ? sanitize_user( $_POST['username'] ) : ''; // phpcs:ignore
			$password = isset( $_POST['password'] ) ? (string) $_POST['password'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- A password is checked as typed, as WordPress does.

			if ( empty( $username ) || empty( $password ) ) {
				throw new Exception( esc_html__( 'Please enter both username and password.', 'digicommerce' ) );
			}

			// Store the guest session key before login
			$guest_session_key = $this->get_current_session_key();
			$guest_session     = $this->get_session( $guest_session_key );

			$user = $security->signon( $username, $password );

			if ( is_wp_error( $user ) ) {
				$security->increment_rate_limit( 'login', $ip_address );
				throw new Exception( esc_html__( 'Username or password invalid.', 'digicommerce' ) );
			}

			// Set auth cookie and current user
			wp_set_auth_cookie( $user->ID );
			wp_set_current_user( $user->ID );

			// Transfer cart from guest session to user session
			if ( $guest_session && isset( $guest_session['cart'] ) ) {
				$user_session_key = 'user_' . $user->ID;

				// Merge with existing user cart if any
				$user_session = $this->get_session( $user_session_key );
				if ( ! isset( $user_session['cart'] ) ) {
					$user_session['cart'] = array();
				}

				// Merge carts avoiding duplicates
				$merged_cart          = $this->merge_carts( $guest_session['cart'], $user_session['cart'] );
				$user_session['cart'] = $merged_cart;

				// Save merged cart to user session
				$this->save_session( $user_session_key, $user_session );

				// Clean up guest session
				$this->delete_session( $guest_session_key );
				$this->clear_session_cookie();
			}


			// Determine redirect URL
			$redirect_url = home_url();
			if ( current_user_can( 'manage_options' ) ) { // phpcs:ignore
				$redirect_url = admin_url();
			} else {
				$redirect_url = get_permalink( DigiCommerce()->get_option( 'checkout_page_id' ) );
			}

			wp_send_json_success(
				array(
					'message'      => esc_html__( 'Login successful. Redirecting...', 'digicommerce' ),
					'redirect_url' => $redirect_url,
				)
			);

		} catch ( Exception $e ) {
			wp_send_json_error(
				array(
					'message' => $e->getMessage(),
				)
			);
		}
	}

	/**
	 * Merge guest and user carts
	 *
	 * @param array $guest_cart - Guest cart.
	 * @param array $user_cart - User cart.
	 */
	private function merge_carts( $guest_cart, $user_cart ) {
		$merged_cart = $user_cart;

		foreach ( $guest_cart as $guest_item ) {
			$exists = false;
			foreach ( $user_cart as $user_item ) {
				// The same price by its ID, or by its name for items without one.
				$same_price = ! empty( $guest_item['variation_id'] ) && ! empty( $user_item['variation_id'] )
					? (string) $guest_item['variation_id'] === (string) $user_item['variation_id']
					: ( $guest_item['variation_name'] ?? '' ) === ( $user_item['variation_name'] ?? '' );
				if ( $guest_item['product_id'] === $user_item['product_id'] && $same_price ) {
					$exists = true;
					// If subscription data exists, ensure it's merged correctly
					if ( ! empty( $guest_item['subscription_enabled'] ) ) {
						$user_item['subscription_enabled']    = $guest_item['subscription_enabled'];
						$user_item['subscription_period']     = $guest_item['subscription_period'];
						$user_item['subscription_free_trial'] = $guest_item['subscription_free_trial'];
						$user_item['subscription_signup_fee'] = $guest_item['subscription_signup_fee'];
					}
					break;
				}
			}
			if ( ! $exists ) {
				$merged_cart[] = $guest_item;
			}
		}

		return $merged_cart;
	}

	/**
	 * Remove cart item
	 */
	public function remove_cart_item() {
		try {
			// More lenient nonce check for cart operations
			$nonce_check = check_ajax_referer( 'digicommerce_order_nonce', 'nonce', false );
        
			// For cart operations, we allow non-logged users but still verify the nonce when possible
			if ( ! $nonce_check && is_user_logged_in() ) {
				wp_send_json_error( array( 'message' => __( 'Security check failed.', 'digicommerce' ) ) );
				return;
			}
	
			// Ensure session is initialized
			if ( empty( $this->cart_items ) ) {
				$this->init_session();
			}

			// Ensure cart exists
			$session_key  = $this->get_current_session_key();
			$session_data = $this->get_session( $session_key );

			if ( empty( $session_data['cart'] ) || ! is_array( $session_data['cart'] ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Cart not initialized or session expired.', 'digicommerce' ) ) );
				return;
			}

			// The page shows the repriced cart, so the index points into it.
			$session_data['cart'] = $this->reprice_cart_items( $session_data['cart'] );

			$index = isset( $_POST['index'] ) ? intval( $_POST['index'] ) : -1;

			// Validate index
			if ( $index < 0 || ! array_key_exists( $index, $session_data['cart'] ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Invalid cart item.', 'digicommerce' ) ) );
				return;
			}

			// Remove the item and reindex
			unset( $session_data['cart'][ $index ] );
			$session_data['cart'] = array_values( $session_data['cart'] );

			// Save updated cart to the session
			$this->save_session( $session_key, $session_data );

			// What the cart that is left costs today, as the payment charges it.
			$new_subtotal = 0;
			foreach ( $session_data['cart'] as $item ) {
				$new_subtotal += $this->amount_today( $item );
			}

			// Check if taxes are disabled
			$taxes_disabled = DigiCommerce()->get_option( 'remove_taxes' );

			// Get class instance
			$product = DigiCommerce_Product::instance();

			// Get discount from session if any
			$session_data    = $this->get_session( $session_key );
			$discount_amount = 0;
			if ( ! empty( $session_data['discount'] ) ) {
				$discount_data = $session_data['discount'];
				if ( 'percentage' === $discount_data['type'] ) {
					// Apply percentage discount to subtotal
					$discount_amount = round( ( $new_subtotal * $discount_data['amount'] ) / 100, 2 );
				} else {
					// Apply fixed discount to subtotal
					$discount_amount = min( $discount_data['amount'], $new_subtotal );
				}
			}

			// Calculate discounted subtotal
			$discounted_subtotal = $new_subtotal - $discount_amount;

			// Initialize VAT calculation
			$new_vat = 0;
			$tax_rate = 0;

			// Only calculate VAT if taxes are not disabled
			if ( ! $taxes_disabled ) {
				// Get current country and VAT number from AJAX request
				$buyer_country = isset( $_POST['country'] ) ? sanitize_text_field( wp_unslash( $_POST['country'] ) ) : '';
				$vat_number = isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '';
				
				// Fallback to session data if not provided in request
				if ( empty( $buyer_country ) && ! empty( $session_data['selected_country'] ) ) {
					$buyer_country = $session_data['selected_country'];
				}
				
				// Fallback to user billing country if logged in
				if ( empty( $buyer_country ) && is_user_logged_in() ) {
					$buyer_country = get_user_meta( get_current_user_id(), 'billing_country', true );
					if ( empty( $vat_number ) ) {
						$vat_number = get_user_meta( get_current_user_id(), 'billing_vat_number', true );
					}
				}
				
				if ( ! empty( $buyer_country ) ) {
					$business_country = DigiCommerce()->get_option( 'business_country' );
					$countries = DigiCommerce()->get_countries();
					
					// Apply the same VAT logic as in process_checkout
					if ( $buyer_country === $business_country ) {
						// Domestic sale: Always charge seller's country VAT
						$tax_rate = $countries[ $business_country ]['tax_rate'] ?? 0;
						$new_vat = $discounted_subtotal * $tax_rate;
					} elseif ( ! empty( $countries[ $buyer_country ]['eu'] ) && ! empty( $countries[ $business_country ]['eu'] ) ) {
						// EU cross-border sale
						$is_valid_vat = false;
						if ( ! empty( $vat_number ) ) {
							// Use the same VAT validation as in DigiCommerce_Orders
							if ( class_exists( 'DigiCommerce_Orders' ) ) {
								$is_valid_vat = DigiCommerce_Orders::instance()->validate_vat_number( $vat_number, $buyer_country );
							}
						}
						
						if ( ! $is_valid_vat ) {
							// No valid VAT number - charge buyer's country rate
							$tax_rate = $countries[ $buyer_country ]['tax_rate'] ?? 0;
							$new_vat = $discounted_subtotal * $tax_rate;
						}
						// With valid VAT number - no VAT (new_vat remains 0)
					}
					// Non-EU sale - no VAT (new_vat remains 0)
				}
			}

			// Calculate final total
			$new_total = $discounted_subtotal + $new_vat;

			// Format prices
			$formatted_subtotal = $product->format_price( $new_subtotal, 'subtotal-price' );
			$formatted_vat      = $product->format_price( $new_vat, 'vat-price' );
			$formatted_total    = $product->format_price( $new_total, 'total-price' );

			// The checkout draws its summary again from this, and the payment form prices the cart that is left.
			$this->cart_items = $session_data['cart'];

			wp_send_json_success(
				array(
					'formatted_prices' => array(
						'subtotal' => $formatted_subtotal,
						'vat'      => $formatted_vat,
						'total'    => $formatted_total,
					),
					'vat_rate'         => $tax_rate,
					'raw_values'       => array(
						'subtotal' => $new_subtotal,
						'vat'      => $new_vat,
						'total'    => $new_total,
					),
					'html'             => $this->render_summary( $this->cart_items, $buyer_country ?? '' ),
					'cart_items'       => wp_json_encode( $this->cart_items ),
					'count'            => count( $this->cart_items ),
				)
			);

		} catch ( Exception $e ) {
			wp_send_json_error(
				array(
					'message' => esc_html__( 'An error occurred while processing your request.', 'digicommerce' ),
					'debug'   => WP_DEBUG ? $e->getMessage() : null,
				)
			);
		}
	}

	/**
	 * Figures of the checkout summary: its lines, what is paid today and the payments that follow.
	 *
	 * @param array  $cart_items Cart items, as get_cart_items() returns them.
	 * @param string $country    Country of the buyer, for VAT.
	 * @return array
	 */
	public function summary( $cart_items, $country = '' ) {
		$product   = DigiCommerce_Product::instance();
		$countries = DigiCommerce()->get_countries();
		$session   = $this->current_session();
		$discount  = ! empty( $session['discount']['type'] ) ? $session['discount'] : null;
		$every     = array(
			'day'   => __( 'every day', 'digicommerce' ),
			'week'  => __( 'every week', 'digicommerce' ),
			'month' => __( 'every month', 'digicommerce' ),
			'year'  => __( 'every year', 'digicommerce' ),
		);
		$lines     = array();
		$recurring = array();
		$trials    = array();
		$full      = 0.0;
		$today     = 0.0;

		foreach ( (array) $cart_items as $index => $item ) {
			$price  = (float) ( $item['price'] ?? 0 );
			$is_sub = ! empty( $item['subscription_enabled'] );
			$period = $is_sub && ! empty( $item['subscription_period'] ) ? (string) $item['subscription_period'] : 'month';
			$fee    = $is_sub ? max( 0.0, (float) ( $item['subscription_signup_fee'] ?? 0 ) ) : 0.0;
			$trial  = $is_sub && ! empty( $item['subscription_free_trial']['duration'] ) && (int) $item['subscription_free_trial']['duration'] > 0 ? $item['subscription_free_trial'] : null;
			$meta   = array();

			if ( ! empty( $item['variation_name'] ) ) {
				$meta[] = $item['variation_name'];
			}
			if ( $is_sub ) {
				$meta[] = $every[ $period ] ?? $period;
			}
			if ( $fee > 0 ) {
				/* translators: %s: signup fee */
				$meta[] = sprintf( __( 'signup fee of %s included', 'digicommerce' ), wp_strip_all_tags( $product->format_price( $fee ) ) );
			}

			// The products of a bundle, by name.
			$bundle = array_filter( (array) get_post_meta( (int) $item['product_id'], 'digi_bundle_products', true ) );
			$names  = array();
			foreach ( $bundle as $bundle_id ) {
				if ( 'publish' === get_post_status( (int) $bundle_id ) ) {
					$names[] = get_the_title( (int) $bundle_id );
				}
			}
			if ( $names ) {
				// Words before the names, which themes have changed through this filter since 1.0.
				$label  = apply_filters( 'digicommerce_bundle_includes_title', __( 'includes', 'digicommerce' ), $item );
				$meta[] = trim( wp_strip_all_tags( (string) $label ), " \t\n\r:" ) . ' ' . implode( ', ', $names );
			}

			$amount = $price + $fee;
			$paid   = $this->amount_today( $item );
			$full  += $amount;
			$today += $paid;

			if ( $trial ) {
				$trials[] = $trial;
			}
			if ( $is_sub ) {
				$units       = array(
					'days'   => 'day',
					'weeks'  => 'week',
					'months' => 'month',
					'years'  => 'year',
				);
				$first       = $trial ? '+' . (int) $trial['duration'] . ' ' . ( $units[ $trial['period'] ?? 'days' ] ?? 'day' ) : '+1 ' . $period;
				$recurring[] = array(
					'name'   => $item['name'],
					'amount' => $price,
					'period' => $period,
					'date'   => strtotime( $first ),
					'trial'  => (bool) $trial,
				);
			}

			$lines[] = array(
				'index'  => $index,
				'name'   => $item['name'],
				'meta'   => implode( ', ', $meta ),
				'amount' => $amount,
				'today'  => $paid,
				'thumb'  => get_the_post_thumbnail_url( (int) $item['product_id'], 'thumbnail' ),
			);
		}

		// One trial is named with its length, several are summed up.
		$trial_label = '';
		if ( 1 === count( $trials ) ) {
			$length      = (int) $trials[0]['duration'];
			$lengths     = array(
				/* translators: %d: number of weeks */
				'weeks'  => _n( '%d week', '%d weeks', $length, 'digicommerce' ),
				/* translators: %d: number of months */
				'months' => _n( '%d month', '%d months', $length, 'digicommerce' ),
				/* translators: %d: number of years */
				'years'  => _n( '%d year', '%d years', $length, 'digicommerce' ),
			);
			/* translators: %d: number of days */
			$unit = $lengths[ $trials[0]['period'] ?? 'days' ] ?? _n( '%d day', '%d days', $length, 'digicommerce' );
			/* translators: %s: length of the trial, like 14 days */
			$trial_label = sprintf( __( 'Free trial, %s', 'digicommerce' ), sprintf( $unit, $length ) );
		} elseif ( $trials ) {
			$trial_label = __( 'Free trials', 'digicommerce' );
		}

		// VAT as the checkout starts: the seller's at home, the buyer's within the EU until a VAT number is confirmed.
		$rate = 0.0;
		if ( ! DigiCommerce()->get_option( 'remove_taxes' ) && '' !== (string) $country ) {
			$business = DigiCommerce()->get_option( 'business_country' );
			if ( $country === $business ) {
				$rate = (float) ( $countries[ $business ]['tax_rate'] ?? 0 );
			} elseif ( ! empty( $countries[ $country ]['eu'] ) && ! empty( $countries[ $business ]['eu'] ) ) {
				$rate = (float) ( $countries[ $country ]['tax_rate'] ?? 0 );
			}
		}

		// The coupon comes off what is paid today, before VAT, as the payment does.
		$off = 0.0;
		if ( $discount ) {
			$off = 'percentage' === $discount['type'] ? round( $today * (float) $discount['amount'] / 100, 2 ) : min( (float) $discount['amount'], $today );
		}
		$vat   = round( ( $today - $off ) * $rate, 2 );
		$total = apply_filters(
			'digicommerce_calculate_total',
			$today - $off + $vat,
			array(
				'subtotal'   => $today,
				'vat'        => $vat,
				'cart_items' => $cart_items,
			)
		);

		return array(
			'lines'       => $lines,
			'full'        => $full,
			'today'       => $today,
			'trial'       => $full - $today,
			'trial_label' => $trial_label,
			'discount'    => $discount,
			'off'         => $off,
			'rate'        => $rate,
			'vat'         => $vat,
			'total'       => (float) $total,
			'recurring'   => $recurring,
		);
	}

	/**
	 * The checkout summary drawn from its template, for the page and for the script that removes a line.
	 *
	 * @param array  $cart_items Cart items.
	 * @param string $country    Country of the buyer, for VAT.
	 * @return string
	 */
	public function render_summary( $cart_items, $country = '' ) {
		ob_start();
		DigiCommerce()->get_template(
			'checkout/order-summary.php',
			array(
				'summary'       => $this->summary( $cart_items, $country ),
				'minimal_style' => (bool) DigiCommerce()->get_option( 'minimal_style' ),
			)
		);
		return (string) ob_get_clean();
	}

	/**
	 * Direct checkout handler
	 */
	private function maybe_handle_direct_checkout() {
		// Check for POST upgrade request first
		if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] && isset( $_POST['upgrade_license'] ) && isset( $_POST['upgrade_path'] ) ) {
			// Verify nonce
			if ( ! isset( $_POST['upgrade_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['upgrade_nonce'] ) ), 'digicommerce_upgrade_license' ) ) {
				wp_die( esc_html__( 'Security check failed.', 'digicommerce' ), esc_html__( 'Security error', 'digicommerce' ), array( 'response' => 403 ) );
				return;
			}

			if ( ! class_exists( 'DigiCommerce_Pro_License' ) ) {
				return;
			}

			$license_id           = intval( $_POST['upgrade_license'] );
			$upgrade_variation_id = sanitize_text_field( wp_unslash( $_POST['upgrade_path'] ) );

			// Get license details
			$license = DigiCommerce_Pro_License::instance()->get_license_by_id( $license_id );

			// Only the owner of a license can upgrade it.
			if ( ! $license || 'active' !== $license['status'] || (int) $license['user_id'] !== get_current_user_id() ) {
				wp_die( esc_html__( 'Invalid license', 'digicommerce' ) );
				return;
			}

			// Get upgrade paths and price variations
			$upgrade_paths_value = get_post_meta( $license['product_id'], 'digi_upgrade_paths', true );
			$upgrade_paths       = $upgrade_paths_value ? $upgrade_paths_value : array();

			$price_variations_value = get_post_meta( $license['product_id'], 'digi_price_variations', true );
			$price_variations       = $price_variations_value ? $price_variations_value : array();

			// Find selected upgrade path
			$selected_path = null;
			foreach ( $upgrade_paths as $path ) {
				if ( $path['variation_id'] === $upgrade_variation_id ) {
					$selected_path = $path;
					break;
				}
			}

			if ( ! $selected_path ) {
				return;
			}

			// Find current and target variations
			$current_variation = null;
			$target_variation  = null;

			foreach ( $price_variations as $variation ) {
				// An empty variation would match every option, since strpos() finds '' at position 0.
				if ( '' !== (string) $license['variation_id'] && 0 === strpos( (string) $variation['id'], (string) $license['variation_id'] ) ) {
					$current_variation = $variation;
				}

				if ( $variation['id'] === $upgrade_variation_id ) {
					$target_variation = $variation;
				}
			}

			if ( ! $current_variation || ! $target_variation ) {
				return;
			}

			global $wpdb;

			// What was paid for this product, in the first order and each upgrade, without the other products of those orders and after their discount.
			$upgrade_orders = ! empty( $license['upgrade_orders'] ) ? json_decode( $license['upgrade_orders'], true ) : array();
			$paid_orders    = array_merge( array( (int) $license['order_id'] ), array_map( 'intval', is_array( $upgrade_orders ) ? $upgrade_orders : array() ) );
			$paid_lines     = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
				$wpdb->prepare(
					"SELECT i.price, i.discount_amount, i.subscription_signup_fee, i.meta FROM {$wpdb->prefix}digicommerce_order_items i JOIN {$wpdb->prefix}digicommerce_orders o ON o.id = i.order_id WHERE o.status = 'completed' AND i.product_id = %d AND i.order_id IN (" . implode( ',', array_fill( 0, count( $paid_orders ), '%d' ) ) . ')', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder per order.
					array_merge( array( (int) $license['product_id'] ), $paid_orders )
				)
			);
			$total_paid     = 0.0;
			foreach ( $paid_lines as $line ) {
				$paid = (float) $line->price - (float) $line->discount_amount;
				$meta = maybe_unserialize( $line->meta );
				// Since 1.2.1 a subscription line holds what was paid that day, signup fee included: only the share of the period counts.
				if ( is_array( $meta ) && isset( $meta['period_price'] ) && (float) $line->price > 0 ) {
					$paid *= max( 0.0, (float) $line->price - min( (float) $line->subscription_signup_fee, (float) $line->price ) ) / (float) $line->price;
				}
				$total_paid += $paid;
			}

			// Get target variation price, the sale price only when it is lower.
			$upgrade_price = $this->pick_price( $target_variation['price'] ?? 0, $target_variation['salePrice'] ?? 0 );

			// Calculate final price with proration considering total paid
			$final_price = $selected_path['prorate'] ?
				( $upgrade_price - $total_paid ) :
				$upgrade_price;

			// Apply configured discount
			if ( ! empty( $selected_path['include_coupon'] ) ) {
				if ( 'percentage' === $selected_path['discount_type'] ) {
					$final_price *= ( 1 - ( floatval( $selected_path['discount_amount'] ) / 100 ) );
				} else {
					$final_price -= floatval( $selected_path['discount_amount'] );
				}
			}

			// An upgrade never costs less than nothing.
			$final_price = max( 0, round( $final_price, 2 ) );

			// Get target variation subscription details
			$is_subscription = ! empty( $target_variation['subscription_enabled'] );

			// Get the subscription ID for the original order if this is a subscription upgrade
			$original_subscription_id = null;
			if ( $is_subscription ) {
				// Get subscription ID from the original order
				$original_subscription_id = $wpdb->get_var($wpdb->prepare( "SELECT si.subscription_id FROM {$wpdb->prefix}digicommerce_subscription_items si JOIN {$wpdb->prefix}digicommerce_orders o ON si.order_id = o.id WHERE o.id = %d", $license['order_id'] ) ); // phpcs:ignore
			}

			// Create cart item
			$cart_item = array(
				'product_id'     => $license['product_id'],
				'name'           => get_the_title( $license['product_id'] ),
				'price'          => $final_price,  // This is the prorated price for immediate payment
				'variation_name' => $target_variation['name'],
				'variation_id'   => (string) $target_variation['id'],
				'meta'           => array(
					'upgrade_from_license'     => $license_id,
					'upgrade_path_id'          => $upgrade_variation_id,
					'variation_price'          => $upgrade_price,  // Full price for new subscription
					'total_paid'               => $total_paid,
					'subscription_upgrade'     => $is_subscription,
					'original_subscription_id' => $original_subscription_id,
				),
			);

			// Add subscription data if target variation is a subscription
			if ( $is_subscription ) {
				$cart_item['subscription_enabled']    = true;
				$cart_item['subscription_period']     = $target_variation['subscription_period'];
				$cart_item['subscription_free_trial'] = array(
					'duration' => 0,
					'period'   => 'days',
				);
				$cart_item['subscription_signup_fee'] = 0;
				// Note: The actual subscription will be created at full_price
			}

			// Initialize session with upgrade item
			$session_key          = $this->get_current_session_key();
			$session_data_value   = $this->get_session( $session_key );
			$session_data         = $session_data_value ? $session_data_value : array( 'cart' => array() );
			$session_data['cart'] = array( $cart_item );

			// Save session and update cart items
			$this->save_session( $session_key, $session_data );
			$this->cart_items = $session_data['cart'];

			// Redirect to checkout
			wp_redirect( get_permalink( DigiCommerce()->get_option( 'checkout_page_id' ) ) ); // phpcs:ignore
			exit;
		}

		// Check for abandoned cart
		// A recovery link restores its cart only with its signed token, never with an email alone.
		if ( isset( $_GET['from_abandoned'], $_GET['recovery'] ) && '1' === $_GET['from_abandoned'] && class_exists( 'DigiCommerce_Pro' ) ) {
			$token   = sanitize_text_field( wp_unslash( $_GET['recovery'] ) );
			$cart_id = (int) strtok( $token, '.' );
			global $wpdb;
			$abandoned_cart = $cart_id ? $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}digicommerce_abandoned_carts WHERE id = %d AND recovered = 0", $cart_id ) ) : null; // phpcs:ignore WordPress.DB.DirectDatabaseQuery

			if ( $abandoned_cart && hash_equals( self::recovery_token( $cart_id, $abandoned_cart->email ), $token ) && ! empty( $abandoned_cart->cart_contents ) ) {
				$cart_items = json_decode( $abandoned_cart->cart_contents, true );
				if ( empty( $this->cart_items ) && is_array( $cart_items ) ) {
					$this->cart_items = $cart_items;
				}
				$session_key  = $this->get_current_session_key();
				$session_data = $this->get_session( $session_key );
				$session_data = is_array( $session_data ) ? $session_data : array();
				$session_data['cart'] = $this->cart_items;

				// The form is filled from the saved cart, so no personal detail travels in the link.
				$session_data['abandoned_prefill'] = array(
					'email'      => $abandoned_cart->email,
					'first_name' => $abandoned_cart->first_name,
					'last_name'  => $abandoned_cart->last_name,
					'phone'      => $abandoned_cart->phone,
					'company'    => $abandoned_cart->company,
					'address'    => $abandoned_cart->address,
					'city'       => $abandoned_cart->city,
					'postcode'   => $abandoned_cart->postcode,
					'country'    => $abandoned_cart->country,
					'vat_number' => $abandoned_cart->vat_number,
				);
				$this->save_session( $session_key, $session_data );
			}
		}

		// Parse multiple products from URL parameters
		$products_to_add = $this->parse_multiple_products_from_url();

		if ( empty( $products_to_add ) ) {
			return; // No products to add
		}

		// Get current session and cart data
		$session_key  = $this->get_current_session_key();
		$session_data = $this->get_session( $session_key );

		if ( ! isset( $session_data['cart'] ) ) {
			$session_data['cart'] = array();
		}

		$cart_items = array();
		$products_added = array();

		// Keep existing cart items (except those being replaced)
		foreach ( $session_data['cart'] as $cart_item ) {
			$should_keep = true;

			foreach ( $products_to_add as $new_product ) {
				// Remove existing product if it's the same product
				// For variations, this will replace the variation
				if ( $cart_item['product_id'] === $new_product['product_id'] ) {
					if ( $new_product['has_variations'] ) {
						// Skip this product entirely - we'll add the new variation
						$should_keep = false;
						break;
					} else {
						// For non-variation products, check if it already exists
						$should_keep = false;
						break;
					}
				}
			}

			if ( $should_keep ) {
				$cart_items[] = $cart_item;
			}
		}

		// Add new products to cart
		foreach ( $products_to_add as $product_data ) {
			$product = get_post( $product_data['product_id'] );

			if ( ! $product || 'digi_product' !== $product->post_type ) {
				continue; // Skip invalid products
			}

			// Create cart item
			$cart_item = array(
				'product_id'     => $product_data['product_id'],
				'name'           => $product->post_title,
				'price'          => $product_data['price'],
				'variation_name' => $product_data['variation_name'],
				'variation_id'   => $product_data['variation_id'] ?? '',
			);
			if ( isset( $product_data['chosen_price'] ) ) {
				$cart_item['chosen_price'] = $product_data['chosen_price'];
			}

			// Add subscription data if subscription is enabled
			if ( ! empty( $product_data['subscription_data']['subscription_enabled'] ) ) {
				$cart_item['subscription_enabled']    = $product_data['subscription_data']['subscription_enabled'];
				$cart_item['subscription_period']     = $product_data['subscription_data']['subscription_period'];
				$cart_item['subscription_free_trial'] = $product_data['subscription_data']['subscription_free_trial'];
				$cart_item['subscription_signup_fee'] = $product_data['subscription_data']['subscription_signup_fee'];

				// Add PayPal plan flag if needed
				if ( DigiCommerce()->is_paypal_enabled() ) {
					$cart_item['needs_paypal_plan'] = true;
				}
			}

			$cart_items[] = $cart_item;
			$products_added[] = $product->post_title;
		}

		// Update session data
		$session_data['cart'] = $cart_items;

		// Save updated session data
		$this->save_session( $session_key, $session_data );
		$this->cart_items = $cart_items;
	}

	/**
	 * Parse multiple products from URL parameters
	 * Handles URLs like: ?id=123&id=456&variation=1&id=789&variation=2
	 *
	 * @return array Array of product data to add to cart
	 */
	private function parse_multiple_products_from_url() {
		// Get the raw query string to preserve parameter order
		$query_string = $_SERVER['QUERY_STRING'] ?? '';
		
		if ( empty( $query_string ) ) {
			return array();
		}

		// Parse the query string manually to preserve order and handle duplicate keys
		$params = array();
		$pairs = explode( '&', $query_string );
		
		foreach ( $pairs as $pair ) {
			if ( strpos( $pair, '=' ) !== false ) {
				list( $key, $value ) = explode( '=', $pair, 2 );
				$key = urldecode( $key );
				$value = urldecode( $value );
				
				// Only capture 'id', 'variation' and 'price' (the amount named for a product sold at the buyer's price)
				if ( in_array( $key, array( 'id', 'variation', 'price' ), true ) ) {
					$params[] = array(
						'key' => $key,
						'value' => $value,
					);
				}
			}
		}

		if ( empty( $params ) ) {
			return array();
		}

		// Group parameters into products
		$products = array();
		$current_product = null;

		foreach ( $params as $param ) {
			if ( 'id' === $param['key'] ) {
				// Save previous product if exists
				if ( $current_product !== null ) {
					$product_data = $this->process_single_product( $current_product['id'], $current_product['variation'], $current_product['price'] );
					if ( $product_data ) {
						$products[] = $product_data;
					}
				}

				// Start new product
				$current_product = array(
					'id' => intval( $param['value'] ),
					'variation' => -1, // Default: no variation
					'price' => null,
				);
			} elseif ( 'variation' === $param['key'] && $current_product !== null ) {
				// Set variation for current product (convert to 0-based index)
				$current_product['variation'] = intval( $param['value'] ) - 1;
			} elseif ( 'price' === $param['key'] && $current_product !== null ) {
				$current_product['price'] = sanitize_text_field( $param['value'] );
			}
		}

		// Don't forget the last product
		if ( $current_product !== null ) {
			$product_data = $this->process_single_product( $current_product['id'], $current_product['variation'], $current_product['price'] );
			if ( $product_data ) {
				$products[] = $product_data;
			}
		}

		return $products;
	}

	/**
	 * Process a single product and return its data
	 *
	 * @param int $product_id Product ID
	 * @param int $variation_index Variation index (-1 for no variation)
	 * @param string|null $chosen Amount named in the link, for a product sold at the buyer's price.
	 * @return array|null Product data or null if invalid
	 */
	private function process_single_product( $product_id, $variation_index = -1, $chosen = null ) {
		$product = get_post( $product_id );

		if ( ! $product || 'digi_product' !== $product->post_type ) {
			return null;
		}

		// A product sold at the buyer's price takes the amount of the link, never under its minimum, or its suggested amount.
		$named = $this->chosen_price( $product_id, $chosen );
		if ( $named ) {
			return array(
				'product_id'        => $product_id,
				'price'             => $named['price'],
				'chosen_price'      => $named['price'],
				'variation_name'    => '',
				'variation_id'      => '',
				'has_variations'    => false,
				'subscription_data' => array(),
			);
		}

		// Determine price and variation details
		$price_mode        = get_post_meta( $product_id, 'digi_price_mode', true );
		$price             = 0;
		$variation_name    = '';
		$variation_id      = '';
		$subscription_data = array();
		$has_variations    = false;

		// Handle variations
		if ( 'variations' === $price_mode && $variation_index >= 0 ) {
			$has_variations = true;
			$variations     = get_post_meta( $product_id, 'digi_price_variations', true );

			if ( isset( $variations[ $variation_index ] ) ) {
				$variation      = $variations[ $variation_index ];
				$regular_price  = floatval( $variation['price'] );
				$sale_price     = isset( $variation['salePrice'] ) ? floatval( $variation['salePrice'] ) : 0;
				$variation_name = sanitize_text_field( $variation['name'] );
				$variation_id   = (string) ( $variation['id'] ?? '' );

				// Get subscription data from variation
				$subscription_data = array(
					'subscription_enabled'    => ! empty( $variation['subscription_enabled'] ),
					'subscription_period'     => $variation['subscription_period'] ?? 'month',
					'subscription_free_trial' => $variation['subscription_free_trial'] ?? array(
						'duration' => 0,
						'period'   => 'days',
					),
					'subscription_signup_fee' => $variation['subscription_signup_fee'] ?? 0,
				);

				// Use sale price if it exists and is greater than 0
				if ( ! empty( $sale_price ) && $sale_price > 0 ) {
					$price = $sale_price;
				} else {
					$price = $regular_price;
				}
			} else {
				return null; // Invalid variation
			}
		} else {
			// Handle simple product
			$regular_price = floatval( get_post_meta( $product_id, 'digi_price', true ) );
			$sale_price    = floatval( get_post_meta( $product_id, 'digi_sale_price', true ) );

			// Get subscription data for simple product
			$subscription_data = array(
				'subscription_enabled'    => get_post_meta( $product_id, 'digi_subscription_enabled', true ),
				'subscription_period'     => get_post_meta( $product_id, 'digi_subscription_period', true ),
				'subscription_free_trial' => get_post_meta( $product_id, 'digi_subscription_free_trial', true ),
				'subscription_signup_fee' => get_post_meta( $product_id, 'digi_subscription_signup_fee', true ),
			);

			// Use sale price if it exists and is greater than 0
			if ( ! empty( $sale_price ) && $sale_price > 0 ) {
				$price = $sale_price;
			} else {
				$price = $regular_price;
			}
		}

		if ( $price <= 0 ) {
			return null; // Invalid price
		}

		return array(
			'product_id'        => $product_id,
			'price'             => $price,
			'variation_name'    => $variation_name,
			'variation_id'      => $variation_id,
			'has_variations'    => $has_variations,
			'subscription_data' => $subscription_data,
		);
	}

	/**
	 * Process checkout
	 *
	 * @throws Exception - Exception.
	 */
	public function process_checkout() {
		// Verify nonce
		check_ajax_referer( 'digicommerce_process_checkout', 'checkout_nonce' );

		$data            = array();
		$required_fields = array(
			'country',
			'email',
			'first_name',
			'last_name',
			'phone',
			'company',
			'address',
			'city',
			'postcode',
			'state',
			'vat_number',
			'payment_method',
			'setup_intent_id',
			'payment_intent_id',
			'order_notes',
			'from_abandoned',
		);

		foreach ( $required_fields as $field ) {
			if ( isset( $_POST[ $field ] ) ) {
				// Apply appropriate sanitization based on field type
				if ( 'email' === $field ) {
					$data[ $field ] = sanitize_email( wp_unslash( $_POST[ $field ] ) );
				} elseif ( in_array( $field, array( 'order_notes' ), true ) ) {
					$data[ $field ] = sanitize_textarea_field( wp_unslash( $_POST[ $field ] ) );
				} elseif ( 'from_abandoned' === $field ) {
					$data[ $field ] = (bool) $_POST[ $field ];
				} else {
					$data[ $field ] = sanitize_text_field( wp_unslash( $_POST[ $field ] ) );
				}
			}
		}
		$minimal_fields = DigiCommerce()->get_option( 'minimal_fields' );

		try {
			// Save selected country to the session
			$selected_country = sanitize_text_field( $data['country'] ?? '' );
			if ( ! empty( $selected_country ) ) {
				$session_key                      = $this->get_current_session_key();
				$session_data                     = $this->get_session( $session_key );
				$session_data['selected_country'] = $selected_country;
				$this->save_session( $session_key, $session_data );
			}

			// Validate email
			$email = isset( $data['email'] ) ? sanitize_email( $data['email'] ) : '';
			if ( empty( $email ) ) {
				wp_send_json_error( esc_html__( 'Billing email is required.', 'digicommerce' ) );
			}

			// Get session data for discount
			$session_key  = $this->get_current_session_key();
			$session_data = $this->get_session( $session_key );
			$session_data = is_array( $session_data ) ? $session_data : array();
			$this->recheck_discount( $session_data, $email );
			$buyer_country = $data['country'] ?? '';
			$vat_number    = $data['vat_number'] ?? '';

			$totals          = $this->order_totals( $buyer_country, $vat_number, $session_data );
			$subtotal        = $totals['subtotal'];
			$discount_amount = $totals['discount_amount'];
			$discount_type   = $totals['discount_type'];
			$discount_code   = $totals['discount_code'];
			$tax_rate        = $totals['tax_rate'];
			$vat             = $totals['vat'];
			$total           = $totals['total'];

			if ( empty( $this->cart_items ) ) {
				wp_send_json_error( array( 'message' => esc_html__( 'Your cart is empty.', 'digicommerce' ) ) );
			}

			// The payment is confirmed with Stripe or PayPal before the order exists, because creating the order hands out licenses and downloads.
			try {
				$verified_ids = $this->verify_payment( sanitize_text_field( $data['payment_method'] ?? '' ), $total, $buyer_country, $vat_number, $session_data );
			} catch ( Exception $e ) {
				$this->remember_refused_payment( sanitize_text_field( $data['payment_method'] ?? '' ), $email, $total );
				wp_send_json_error( array( 'message' => $e->getMessage() ) );
			}

			// The account is created and its billing details saved only once the payment is confirmed.
			// Check if user is logged in
			$user_id = get_current_user_id();
			if ( ! $user_id ) {
				$user_id = $this->create_user( $data );
				if ( is_wp_error( $user_id ) ) {
					wp_send_json_error( $user_id->get_error_message() );
				}

				// If the email already exists, create_user will return the user ID
				if ( ! $user_id ) {
					wp_send_json_error( esc_html__( 'Could not create or find the user.', 'digicommerce' ) );
				}
			}

			// Map billing fields
			$billing_fields = array(
				'first_name',
				'last_name',
				'email',
				'phone',
				'company',
				'address',
				'city',
				'postcode',
				'country',
				'state',
				'vat_number',
			);

			$mapped_data = array();
			foreach ( $billing_fields as $field ) {
				$key         = $field; // Original key in $_POST
				$billing_key = 'billing_' . $field; // Key expected in update_user_billing

				// Use value from $_POST if available, otherwise retain the existing profile value
				$new_value = $data[ $key ] ?? '';
				if ( is_null( $new_value ) ) {
					$existing_value = ( 'email' === $field || 'first_name' === $field || 'last_name' === $field )
						? get_user_meta( $user_id, $field, true ) // Default WordPress fields
						: get_user_meta( $user_id, $billing_key, true ); // Custom billing fields
					$new_value      = $existing_value ? $existing_value : ''; // Retain existing value or set to empty
				}

				$mapped_data[ $billing_key ] = $new_value;
			}

			// Ensure WordPress default fields are also updated
			$default_fields = array(
				'first_name' => $mapped_data['billing_first_name'] ?? '',
				'last_name'  => $mapped_data['billing_last_name'] ?? '',
				'email'      => $mapped_data['billing_email'] ?? '',
			);

			// Update billing details
			try {
				$this->update_user_billing( $user_id, $mapped_data, $default_fields );
			} catch ( Exception $e ) {
				wp_send_json_error( esc_html__( 'Error updating billing details.', 'digicommerce' ) );
			}

			// Prepare order data
			$order_data = array(
				'user_id'           => $user_id,
				'items'             => $this->prepare_order_items(),
				'subtotal'          => $subtotal,
				'discount_amount'   => $discount_amount,
				'discount_type'     => $discount_type,
				'discount_code'     => $discount_code,
				'vat_rate'          => $tax_rate,
				'vat'               => $vat,
				'total'             => $total,
				'payment_method'    => sanitize_text_field( $data['payment_method'] ?? '' ),
				'setup_intent_id'   => sanitize_text_field( $_POST['setup_intent_id'] ?? null ), // phpcs:ignore
				'payment_intent_id' => sanitize_text_field( $_POST['payment_intent_id'] ?? null ), // phpcs:ignore
				'customer_note'     => sanitize_textarea_field( $data['order_notes'] ?? '' ),
				'billing_details'   => array(
					'first_name' => sanitize_text_field( $data['first_name'] ?? '' ),
					'last_name'  => sanitize_text_field( $data['last_name'] ?? '' ),
					'company'    => sanitize_text_field( $data['company'] ?? '' ),
					'email'      => $email,
					'phone'      => $minimal_fields ? '' : sanitize_text_field( $data['phone'] ?? '' ),
					'address'    => $minimal_fields ? '' : sanitize_text_field( $data['address'] ?? '' ),
					'city'       => $minimal_fields ? '' : sanitize_text_field( $data['city'] ?? '' ),
					'postcode'   => $minimal_fields ? '' : sanitize_text_field( $data['postcode'] ?? '' ),
					'state'      => $minimal_fields ? '' : sanitize_text_field( $data['state'] ?? '' ),
					'country'    => sanitize_text_field( $data['country'] ?? '' ),
					'vat_number' => sanitize_text_field( $data['vat_number'] ?? '' ),
				),
				'from_abandoned'    => ! empty( $data['from_abandoned'] ) ? 1 : 0,
			);

			// Create the order
			$order_id = DigiCommerce_Orders::instance()->create_order( $order_data );
			if ( is_wp_error( $order_id ) ) {
				wp_send_json_error( $order_id->get_error_message() );
			}

			// Fetch token for the order
			$order = DigiCommerce_Orders::instance()->get_order( $order_id );
			if ( ! $order || empty( $order['token'] ) ) {
				wp_send_json_error( esc_html__( 'Failed to retrieve order token.', 'digicommerce' ) );
			}
			$token = $order['token'];

			// Handle payment method, confirmed above by verify_payment().
			$payment_method = sanitize_text_field( $order_data['payment_method'] ?? '' );

			// Add $wpdb to update database
			global $wpdb;

			switch ( $payment_method ) {
				case 'stripe':
					// Get stripe payment data from form submission
					$stripe_payment_data = isset( $_POST['stripe_payment_data'] ) ? json_decode( stripslashes( sanitize_text_field( wp_unslash( $_POST['stripe_payment_data'] ) ) ), true ) : null;

					if ( ! is_array( $stripe_payment_data ) ) {
						throw new Exception( esc_html__( 'Payment data not found', 'digicommerce' ) );
					}

					// Array of payment data to store
					$payment_meta = array();

					// Always add customer ID if present
					if ( ! empty( $stripe_payment_data['customer_id'] ) ) {
						$payment_meta['_stripe_customer_id'] = $stripe_payment_data['customer_id'];
					}

					// Add payment intent ID if present
					if ( ! empty( $stripe_payment_data['payment_intent_id'] ) ) {
						$payment_meta['_stripe_payment_intent_id'] = $stripe_payment_data['payment_intent_id'];
					}

					// Add setup intent ID if present
					if ( ! empty( $stripe_payment_data['setup_intent_id'] ) ) {
						$payment_meta['_stripe_setup_intent_id'] = $stripe_payment_data['setup_intent_id'];
					}

					// Add payment method if present
					if ( ! empty( $stripe_payment_data['payment_method'] ) ) {
						$payment_meta['_stripe_payment_method'] = $stripe_payment_data['payment_method'];
					}

					// Add subscription ID if present
					if ( ! empty( $stripe_payment_data['subscription_id'] ) ) {
						$payment_meta['_stripe_subscription_id'] = $stripe_payment_data['subscription_id'];
					}

					// Store all payment-related meta
					foreach ( $payment_meta as $meta_key => $meta_value ) {
						if ( ! empty( $meta_value ) ) {
							$wpdb->insert( // phpcs:ignore
								$wpdb->prefix . 'digicommerce_order_meta',
								array(
									'order_id'   => $order_id,
									'meta_key'   => $meta_key, // phpcs:ignore
									'meta_value' => $meta_value, // phpcs:ignore
								),
								array( '%d', '%s', '%s' ),
							);
						}
					}
					break;

				case 'paypal':
					$payment_result      = false;
					$has_subscription    = false;
					$has_free_trial      = false;
					$has_initial_payment = false;

					// Check cart items for subscriptions and free trials - same logic as Stripe
					foreach ( $order_data['items'] as $item ) {
						if ( ! empty( $item['subscription_enabled'] ) ) {
							$has_subscription = true;

							// Check for free trial
							if ( ! empty( $item['subscription_free_trial'] ) &&
								intval( $item['subscription_free_trial']['duration'] ) > 0 ) {
								$has_free_trial = true;
							}

							// Check for initial payment (signup fee or first payment)
							if ( floatval( $item['subscription_signup_fee'] ) > 0 || ! $has_free_trial ) {
								$has_initial_payment = true;
							}
						}
					}

					// Determine which type of payment to process
					if ( $has_subscription ) {
						if ( empty( $_POST['paypal_subscription_id'] ) ) {
							throw new Exception( __( 'Subscription ID required for subscription', 'digicommerce' ) );
						}

						$payment_result = $this->process_paypal_payment(
							$order_id,
							isset( $_POST['paypal_order_id'] )
								? sanitize_text_field( wp_unslash( $_POST['paypal_order_id'] ) )
								: sanitize_text_field( wp_unslash( $_POST['paypal_subscription_id'] ) ),
							sanitize_text_field( wp_unslash( $_POST['paypal_subscription_id'] ) )
						);
					} else {
						// Regular one-time payment
						if ( empty( $_POST['paypal_order_id'] ) ) {
							throw new Exception( esc_html__( 'Payment ID required for one-time payment', 'digicommerce' ) );
						}
						$payment_result = $this->process_paypal_payment(
							$order_id,
							$_POST['paypal_order_id'] // phpcs:ignore
						);
					}

					if ( false === $payment_result ) {
						throw new Exception( esc_html__( 'PayPal payment processing failed.', 'digicommerce' ) );
					}

					// The capture is what a PayPal refund names, so the refund finds this order.
					if ( ! empty( $verified_ids['_paypal_capture_id'] ) ) {
						$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
							$wpdb->prefix . 'digicommerce_order_meta',
							array(
								'order_id'   => $order_id,
								'meta_key'   => '_paypal_capture_id', // phpcs:ignore WordPress.DB.SlowDBQuery
								'meta_value' => $verified_ids['_paypal_capture_id'], // phpcs:ignore WordPress.DB.SlowDBQuery
							),
							array( '%d', '%s', '%s' )
						);
					}
					break;

				default:
					throw new Exception( esc_html__( 'Invalid payment method selected.', 'digicommerce' ) );
			}

			// Clear discount data from session after successful payment
			$session_data = $this->get_session( $session_key );
			unset( $session_data['discount'] );
			$this->save_session( $session_key, $session_data );

			// Update order status
			$payment_method = sanitize_text_field( $order_data['payment_method'] ?? '' );

			$updated = $wpdb->update( // phpcs:ignore
				$wpdb->prefix . 'digicommerce_orders',
				array(
					'payment_method' => $payment_method,
					'status'         => 'completed',
					'date_modified'  => current_time( 'mysql' ),
				),
				array( 'id' => $order_id ),
				array( '%s', '%s', '%s' ),
				array( '%d' )
			);

			if ( false === $updated ) {
				throw new Exception( esc_html__( 'Failed to update order status', 'digicommerce' ) );
			}

			// Add order note with dynamic payment method
			if ( class_exists( 'DigiCommerce_Orders' ) ) {
				$note = sprintf(
					// translators: %s: payment method
					esc_html__( 'Payment completed via %s', 'digicommerce' ),
					ucfirst( $payment_method )
				);
				DigiCommerce_Orders::instance()->add_order_note( $order_id, $note );
			}

			// Clear session after successful payment
			$this->clear_cart();
			$this->delete_session( $session_key );
			$this->clear_session_cookie();

			// The buyer gets the answer first, the email right after.
			if ( DigiCommerce()->get_option( 'email_order_confirmation' ) ) {
				$this->defer(
					static function () use ( $order_id ) {
						DigiCommerce_Emails::instance()->send_order_confirmation( $order_id );
					}
				);
			}

			do_action( 'digicommerce_after_process_checkout', $order_id );

			// Get success page URL
			$success_page_url = get_permalink( DigiCommerce()->get_option( 'payment_success_page_id', '' ) );
			if ( ! $success_page_url ) {
				wp_send_json_error( esc_html__( 'Success page URL not configured.', 'digicommerce' ) );
			}

			// Add order ID and token to success URL
			$redirect_url = add_query_arg(
				array(
					'order_id'      => $order_id,
					'token'         => $token,
					'payment_nonce' => wp_create_nonce( 'digicommerce_payment_' . $order_id ),
				),
				$success_page_url
			);

			wp_send_json_success(
				array(
					'order_id' => $order_id,
					'redirect' => $redirect_url,
				)
			);

		} catch ( Exception $e ) {
			wp_send_json_error( esc_html__( 'An error occurred during checkout. Please try again.', 'digicommerce' ) );
		}
	}

	/**
	 * Signed token of an abandoned cart recovery link: the cart ID, then a signature of the cart and its email.
	 *
	 * @param int    $cart_id Abandoned cart ID.
	 * @param string $email   Email of the cart.
	 * @return string
	 */
	public static function recovery_token( $cart_id, $email ) {
		return (int) $cart_id . '.' . substr( hash_hmac( 'sha256', (int) $cart_id . '|' . strtolower( (string) $email ), wp_salt( 'auth' ) ), 0, 32 );
	}

	/**
	 * Billing details a recovery link restored for this visitor, to fill the checkout form.
	 *
	 * @return array
	 */
	public function abandoned_prefill() {
		$session = $this->current_session();
		return is_array( $session ) && ! empty( $session['abandoned_prefill'] ) && is_array( $session['abandoned_prefill'] ) ? $session['abandoned_prefill'] : array();
	}

	/**
	 * Checks the discount of the session again at payment time, on the cart about to be charged. A coupon that no longer applies leaves the session.
	 *
	 * @param array  $session_data Session of the buyer, changed in place.
	 * @param string $email        Email of the buyer.
	 */
	public function recheck_discount( &$session_data, $email = '' ) {
		if ( empty( $session_data['discount'] ) ) {
			return;
		}

		/**
		 * Discount of the session at payment time. DigiCommerce Pro checks its coupon again; null removes it.
		 *
		 * @param array  $discount   Discount: code, type, amount.
		 * @param array  $cart_items Cart items, priced by the server.
		 * @param string $email      Email of the buyer.
		 */
		$discount = apply_filters( 'digicommerce_checkout_discount', $session_data['discount'], $this->get_cart_items(), (string) $email );
		if ( $discount === $session_data['discount'] ) {
			return;
		}
		if ( empty( $discount ) ) {
			unset( $session_data['discount'] );
		} else {
			$session_data['discount'] = $discount;
		}
		$this->save_session( $this->get_current_session_key(), $session_data );
	}

	/**
	 * Totals of the order for the cart: the discount comes off the subtotal, VAT is added on what is left.
	 *
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number of the buyer.
	 * @param array  $session_data Session of the buyer, for the discount.
	 * @return array subtotal, discount_amount, discount_type, discount_code, tax_rate, vat, total.
	 */
	public function order_totals( $country, $vat_number, $session_data ) {
		// What the buyer pays today, as Stripe and PayPal charge it: a subscription in its free trial pays nothing yet.
		$subtotal = 0;
		foreach ( $this->cart_items as $item ) {
			$subtotal += $this->amount_today( $item );
		}
		$discount_amount = 0;
		$discount_type   = null;
		$discount_code   = null;
		if ( ! empty( $session_data['discount'] ) ) {
			$discount_type   = $session_data['discount']['type'];
			$discount_code   = $session_data['discount']['code'];
			$discount_amount = 'percentage' === $discount_type
				? round( ( $subtotal * $session_data['discount']['amount'] ) / 100, 2 )
				: min( $session_data['discount']['amount'], $subtotal );
		}

		$business_country = DigiCommerce()->get_option( 'business_country' );
		$tax_rate         = 0;
		if ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) {
			$countries = DigiCommerce()->get_countries();
			if ( $country === $business_country ) {
				$tax_rate = $countries[ $business_country ]['tax_rate'] ?? 0;
			} elseif ( ! empty( $countries[ $country ]['eu'] ) && ! empty( $countries[ $business_country ]['eu'] ) && ( empty( $vat_number ) || ! DigiCommerce_Orders::instance()->validate_vat_number( $vat_number, $country ) ) ) {
				$tax_rate = $countries[ $country ]['tax_rate'] ?? 0;
			}
		}

		$vat   = ( $subtotal - $discount_amount ) * $tax_rate;
		$total = $subtotal - $discount_amount + $vat;

		return compact( 'subtotal', 'discount_amount', 'discount_type', 'discount_code', 'tax_rate', 'vat', 'total' );
	}

	/**
	 * Confirms the payment of the cart with Stripe or PayPal, before the order is created.
	 *
	 * @param string $payment_method Payment method of the checkout, stripe or paypal.
	 * @param float  $total Total of the order, the amount of a PayPal one time payment.
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number of the buyer.
	 * @param array  $session_data Session of the buyer.
	 * @return array Payment IDs this order owns, by order meta key.
	 * @throws Exception When the payment is missing, does not match the cart, or already paid another order.
	 */
	private function verify_payment( $payment_method, $total, $country, $vat_number, $session_data ) {
		global $wpdb;

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- process_checkout() checked the nonce.
		if ( 'stripe' === $payment_method && class_exists( 'DigiCommerce_Stripe' ) ) {
			$payment_data = isset( $_POST['stripe_payment_data'] ) ? json_decode( sanitize_text_field( wp_unslash( $_POST['stripe_payment_data'] ) ), true ) : null;
			$ids          = DigiCommerce_Stripe::instance()->verify_checkout_payment( is_array( $payment_data ) ? $payment_data : array(), $this->cart_items, $country, $vat_number, $session_data );
		} elseif ( 'paypal' === $payment_method && class_exists( 'DigiCommerce_PayPal' ) ) {
			$this->validate_paypal_cart( $this->cart_items );
			$ids = DigiCommerce_PayPal::instance()->verify_checkout_payment(
				isset( $_POST['paypal_order_id'] ) ? sanitize_text_field( wp_unslash( $_POST['paypal_order_id'] ) ) : '',
				isset( $_POST['paypal_subscription_id'] ) ? sanitize_text_field( wp_unslash( $_POST['paypal_subscription_id'] ) ) : '',
				$this->cart_items,
				$total,
				$session_data,
				$country,
				$vat_number
			);
		} else {
			throw new Exception( esc_html__( 'Invalid payment method selected.', 'digicommerce' ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		if ( empty( $ids ) ) {
			return $ids;
		}

		// One named lock for all the IDs, held until this request ends, makes a second request with the same payment wait, then find the order of the first.
		$lock = 'digicommerce_payment_' . md5( wp_json_encode( $ids ) );
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 20 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			throw new Exception( esc_html__( 'This payment is being processed, try again in a moment.', 'digicommerce' ) );
		}

		// Older versions stored some IDs under other keys.
		$older = array(
			'_stripe_payment_intent_id' => array( '_stripe_initial_payment_intent_id' ),
			'_paypal_subscription_id'   => array( 'paypal_subscription_id' ),
		);
		foreach ( $ids as $meta_key => $value ) {
			$keys = array_merge( array( $meta_key ), $older[ $meta_key ] ?? array() );
			$used = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT order_id FROM {$wpdb->prefix}digicommerce_order_meta WHERE meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ') AND meta_value = %s LIMIT 1', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
					array_merge( $keys, array( $value ) )
				)
			);
			if ( $used ) {
				throw new Exception( esc_html__( 'This payment already paid another order.', 'digicommerce' ) );
			}
		}

		return $ids;
	}

	/**
	 * Keeps the last refused checkouts, so the admin can find a buyer who was charged but got no order.
	 *
	 * @param string $payment_method Payment method of the checkout.
	 * @param string $email Email of the buyer.
	 * @param float  $total Total of the cart.
	 * @param array  $ids Payment IDs, read from the request when not given.
	 */
	public function remember_refused_payment( $payment_method, $email, $total, $ids = null ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- process_checkout() checked the nonce.
		$sent = is_array( $ids ) ? $ids : array();
		if ( null === $ids && isset( $_POST['stripe_payment_data'] ) ) {
			$stripe = json_decode( sanitize_text_field( wp_unslash( $_POST['stripe_payment_data'] ) ), true );
			foreach ( array( 'payment_intent_id', 'subscription_id' ) as $key ) {
				if ( ! empty( $stripe[ $key ] ) && is_string( $stripe[ $key ] ) ) {
					$sent[] = sanitize_text_field( $stripe[ $key ] );
				}
			}
		}
		foreach ( null === $ids ? array( 'paypal_order_id', 'paypal_subscription_id' ) : array() as $key ) {
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			if ( '' !== $value && 'undefined' !== $value && 'null' !== $value ) {
				$sent[] = $value;
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$products = array();
		foreach ( $this->cart_items as $item ) {
			$products[] = trim( ( $item['name'] ?? '' ) . ' ' . ( $item['variation_name'] ?? '' ) );
		}

		$refused   = get_option( 'digicommerce_refused_payments', array() );
		$refused   = is_array( $refused ) ? $refused : array();
		$refused[] = array(
			'time'     => time(),
			'method'   => $payment_method,
			'ids'      => array_slice( $sent, 0, 2 ),
			'email'    => $email,
			'total'    => round( (float) $total, 2 ),
			'products' => implode( ', ', $products ),
		);
		update_option( 'digicommerce_refused_payments', array_slice( $refused, -20 ), false );
	}

	/**
	 * Warns admins when a checkout was refused in the last seven days, because the buyer may have been charged.
	 */
	public function refused_payment_notice() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$refused = get_option( 'digicommerce_refused_payments', array() );
		$last    = is_array( $refused ) ? end( $refused ) : false;
		if ( empty( $last['time'] ) || empty( $last['ids'] ) || ( time() - (int) $last['time'] ) > 7 * DAY_IN_SECONDS ) {
			return;
		}

		printf(
			'<div class="notice notice-warning"><p>%s</p></div>',
			esc_html(
				sprintf(
					/* translators: 1: date and time, 2: Stripe or PayPal, 3: payment IDs, 4: buyer email, 5: total, 6: products */
					__( 'DigiCommerce refused a checkout on %1$s because %2$s did not confirm the payment (%3$s, %4$s, %5$s for %6$s). If this buyer was charged, find the payment in your %2$s account, then refund it or create the order by hand.', 'digicommerce' ),
					wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['time'] ),
					'paypal' === $last['method'] ? 'PayPal' : 'Stripe',
					implode( ', ', $last['ids'] ),
					$last['email'],
					$last['total'],
					$last['products']
				)
			)
		);
	}

	/**
	 * Process PayPal payment
	 *
	 * @param int         $order_id Order ID.
	 * @param string|null $paypal_order_id PayPal Order ID.
	 * @param string|null $subscription_id PayPal Subscription ID.
	 * @throws Exception - Exception.
	 */
	private function process_paypal_payment( $order_id, $paypal_order_id = null, $subscription_id = null ) {
		try {
			global $wpdb;

			// Store PayPal IDs in order meta
			if ( $subscription_id ) {
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_order_meta',
					array(
						'order_id'   => $order_id,
						'meta_key'   => '_paypal_subscription_id', // phpcs:ignore
						'meta_value' => $subscription_id, // phpcs:ignore
					)
				);
			}

			if ( $paypal_order_id ) {
				$wpdb->insert( // phpcs:ignore
					$wpdb->prefix . 'digicommerce_order_meta',
					array(
						'order_id'   => $order_id,
						'meta_key'   => '_paypal_order_id', // phpcs:ignore
						'meta_value' => $paypal_order_id, // phpcs:ignore
					)
				);
			}

			return true;

		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * Validate PayPal cart before processing
	 *
	 * @param array $cart_items Cart items to validate.
	 */
	private function validate_paypal_cart( $cart_items ) {
		$subscription_items = array();
		$one_time_items = array();
		
		foreach ( $cart_items as $item ) {
			if ( ! empty( $item['subscription_enabled'] ) ) {
				$subscription_items[] = $item;
			} else {
				$one_time_items[] = $item;
			}
		}
		
		// PayPal subscription limitations
		if ( ! empty( $subscription_items ) ) {
			// PayPal subscriptions require exactly one subscription product
			if ( count( $subscription_items ) > 1 ) {
				throw new Exception( esc_html__( 'PayPal does not support multiple subscription products in one transaction.', 'digicommerce' ) );
			}
			
			// PayPal subscriptions cannot be mixed with one-time products
			if ( ! empty( $one_time_items ) ) {
				throw new Exception( esc_html__( 'PayPal subscriptions cannot be combined with one-time products. Please checkout subscription and one-time products separately.', 'digicommerce' ) );
			}
		}
		
		return true;
	}
	
	/**
	 * Send properly formatted error response
	 *
	 * @param string $message Error message.
	 * @param string|null $code Error code.
	 */
	private function send_paypal_error( $message, $code = null ) {
		wp_send_json_error( 
			array( 
				'message' => $message,
				'code'    => $code,
				'type'    => 'paypal_error'
			) 
		);
	}

	/**
	 * Prepare order items
	 */
	private function prepare_order_items() {
		$items_data = array();
		foreach ($this->cart_items as $item) {
			$product = get_post($item['product_id']);
			$item_data = array(
				'product_id' => $item['product_id'],
				'name' => $product->post_title,
				'variation_name' => $item['variation_name'] ?? '',
				'variation_id' => $item['variation_id'] ?? '',
				// The order line shows what this product cost today; its subscription keeps the price it renews at.
				'price' => $this->amount_today( $item ),
				'subscription_price' => $item['price'],
				'quantity' => 1,
			);
	
			// Check if this is a bundle product (automatically detect)
			$bundle_products = get_post_meta($item['product_id'], 'digi_bundle_products', true);
			$is_bundle = !empty($bundle_products) && is_array($bundle_products) && count(array_filter($bundle_products)) > 0;
	
			if ($is_bundle) {
				$item_data['is_bundle'] = true;
				$item_data['bundle_products'] = array();
				
				foreach ($bundle_products as $bundle_product_id) {
					if (empty($bundle_product_id)) continue; // Skip empty selections
					
					$bundle_product_id = intval($bundle_product_id);
					$bundle_product = get_post($bundle_product_id);
					if ($bundle_product && $bundle_product->post_status === 'publish') {
						// Get files for this bundled product - check both regular files and variation files
						$bundle_files = array();
						
						// Get regular files first
						$regular_files = get_post_meta($bundle_product_id, 'digi_files', true);
						if (!empty($regular_files) && is_array($regular_files)) {
							$bundle_files = $regular_files;
						}
						
						// Check if the bundled product has variations and get files from default variation
						$price_mode = get_post_meta($bundle_product_id, 'digi_price_mode', true);
						if ($price_mode === 'variations') {
							$variations = get_post_meta($bundle_product_id, 'digi_price_variations', true);
							if (!empty($variations) && is_array($variations)) {
								// Find default variation or use first variation
								$default_variation = null;
								foreach ($variations as $variation) {
									if (!empty($variation['isDefault'])) {
										$default_variation = $variation;
										break;
									}
								}
								
								// If no default found, use first variation
								if (!$default_variation && !empty($variations[0])) {
									$default_variation = $variations[0];
								}
								
								// Use variation files if available and not empty
								if ($default_variation && !empty($default_variation['files']) && is_array($default_variation['files'])) {
									$bundle_files = $default_variation['files'];
								}
							}
						}
						
						$item_data['bundle_products'][] = array(
							'product_id' => $bundle_product_id,
							'name' => $bundle_product->post_title,
							'files' => $bundle_files,
						);
					}
				}
			}
	
			// Add subscription data if present
			if (!empty($item['subscription_enabled'])) {
				$item_data['subscription_enabled'] = $item['subscription_enabled'];
				$item_data['subscription_period'] = $item['subscription_period'];
				$item_data['subscription_free_trial'] = $item['subscription_free_trial'];
				$item_data['subscription_signup_fee'] = $item['subscription_signup_fee'];
			}
	
			// Add any meta data from cart item
			if (!empty($item['meta'])) {
				$item_data['meta'] = $item['meta'];
			}

			// Marks a line that holds what was paid today, so an upgrade credits only the share of the period, not the signup fee.
			if ( ! empty( $item['subscription_enabled'] ) ) {
				$item_data['meta']                 = isset( $item_data['meta'] ) && is_array( $item_data['meta'] ) ? $item_data['meta'] : array();
				$item_data['meta']['period_price'] = (float) $item['price'];
			}
	
			$items_data[] = $item_data;
		}
	
		return $items_data;
	}

	/**
	 * Get session data
	 *
	 * @param string $session_key - Session key.
	 */
	private function get_session_tax_rate( $session_key ) {
		// Get session data
		$session_data = $this->get_session( $session_key );
		$tax_rate     = 0;

		// First check session for selected country
		if ( ! empty( $session_data['selected_country'] ) ) {
			$selected_country = $session_data['selected_country'];
			$countries        = DigiCommerce()->get_countries();
			if ( isset( $countries[ $selected_country ]['tax_rate'] ) ) {
				$tax_rate = floatval( $countries[ $selected_country ]['tax_rate'] );
			}
		} elseif ( is_user_logged_in() ) {
			$user         = wp_get_current_user();
			$user_country = get_user_meta( $user->ID, 'billing_country', true );
			if ( ! empty( $user_country ) ) {
				$countries = DigiCommerce()->get_countries();
				if ( isset( $countries[ $user_country ]['tax_rate'] ) ) {
					$tax_rate = floatval( $countries[ $user_country ]['tax_rate'] );
				}
			}
		}

		return $tax_rate;
	}

	/**
	 * Create a new user account
	 *
	 * @param array $data - User data.
	 */
	private function create_user( $data ) {
		$email = sanitize_email( $data['email'] );

		// Check if the email already exists
		$existing_user = get_user_by( 'email', $email );
		if ( $existing_user ) {
			return $existing_user->ID; // Return the user ID if the email exists
		}

		$username     = sanitize_user( current( explode( '@', $email ) ) );
		$counter      = 1;
		$new_username = $username;

		while ( username_exists( $new_username ) ) {
			$new_username = $username . $counter;
			++$counter;
		}

		$password = wp_generate_password();
		$user_id  = wp_create_user( $new_username, $password, $email );

		if ( ! is_wp_error( $user_id ) ) {
			wp_update_user(
				array(
					'ID'         => $user_id,
					'first_name' => sanitize_text_field( $data['first_name'] ),
					'last_name'  => sanitize_text_field( $data['last_name'] ),
				)
			);

			// Send welcome email with login details only if enabled in settings
			if ( DigiCommerce()->get_option( 'email_new_account' ) ) {
				DigiCommerce_Emails::instance()->send_welcome_email( $email, $password );
			}
		}

		return $user_id;
	}

	/**
	 * Update user billing details
	 *
	 * @param int   $user_id - User ID.
	 * @param array $billing_data - Billing data.
	 * @param array $default_data - Default data.
	 */
	private function update_user_billing( $user_id, $billing_data, $default_data = array() ) {
		// Define billing fields to be processed
		$billing_fields = array(
			'first_name',
			'last_name',
			'company',
			'address',
			'city',
			'postcode',
			'state',
			'country',
			'phone',
			'email',
			'vat_number',
		);

		// Keep track of changed fields for order update
		$changed_values = array();

		foreach ( $billing_fields as $field ) {
			$meta_key = 'billing_' . $field;

			// Retrieve the new value from $billing_data or fallback to existing value
			$new_value = isset( $billing_data[ $meta_key ] ) ? $billing_data[ $meta_key ] : get_user_meta( $user_id, $meta_key, true );

			// Skip updating if the value is null, empty, or explicitly 'null'
			if ( null === $new_value || 'null' === strtolower( (string) $new_value ) || '' === $new_value ) {
				continue;
			}

			// Sanitize the input
			$sanitized_value = ( 'email' === $field ) ? sanitize_email( $new_value ) : sanitize_text_field( $new_value );

			// Get the current value in user meta
			$current_value = get_user_meta( $user_id, $meta_key, true );

			// Update only if the new value is different
			if ( $sanitized_value !== $current_value ) {
				if ( update_user_meta( $user_id, $meta_key, $sanitized_value ) ) {
					// Store changed value for order update
					$changed_values[ $field ] = $sanitized_value;

					// Synchronization mapping
					$map = array(
						'email'      => 'user_email',
						'first_name' => 'first_name',
						'last_name'  => 'last_name',
					);

					foreach ( $map as $billing_field => $wp_field ) {
						if ( $field === $billing_field ) {
							// Get the current value of the corresponding WordPress field
							$current_value = ( 'user_email' === $wp_field ) ? get_userdata( $user_id )->user_email : get_user_meta( $user_id, $wp_field, true );

							// Update if the new value is different
							if ( $sanitized_value !== $current_value ) {
								if ( 'user_email' === $wp_field ) {
									$update_result = wp_update_user(
										array(
											'ID'         => $user_id,
											'user_email' => $sanitized_value,
										)
									);
								} else {
									update_user_meta( $user_id, $wp_field, $sanitized_value );
								}
							}
						}
					}
				}
			}
		}

		// Update orders if we have any changed values
		if ( ! empty( $changed_values ) ) {
			global $wpdb;

			// Get all orders for this user
			$orders = $wpdb->get_results( // phpcs:ignore
				$wpdb->prepare(
					"SELECT id FROM {$wpdb->prefix}digicommerce_orders WHERE user_id = %d",
					$user_id
				),
				ARRAY_A
			);

			if ( ! empty( $orders ) ) {
				foreach ( $orders as $order ) {
					$wpdb->update( // phpcs:ignore
						$wpdb->prefix . 'digicommerce_order_billing',
						$changed_values,
						array( 'order_id' => $order['id'] ),
						array_fill( 0, count( $changed_values ), '%s' ),
						array( '%d' )
					);
				}
			}
		}
	}

	/**
	 * Clear cart
	 */
	private function clear_cart() {
		$this->cart_items = array();
		$session_key      = $this->get_current_session_key();
		$this->save_session( $session_key, array( 'cart' => $this->cart_items ) );
	}

	/**
	 * Checkout fields sent by the checkout script, sanitized.
	 *
	 * @return array
	 */
	public function checkout_fields_from_request() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The callers checked the checkout nonce.
		$fields = array();
		foreach ( array( 'first_name', 'last_name', 'company', 'phone', 'address', 'city', 'postcode', 'state', 'country', 'vat_number' ) as $key ) {
			$fields[ $key ] = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
		}
		$fields['email']       = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$fields['order_notes'] = isset( $_POST['order_notes'] ) ? sanitize_textarea_field( wp_unslash( $_POST['order_notes'] ) ) : '';
		foreach ( array( 'subscribe_mailing_list', 'from_abandoned', 'recovery_coupon' ) as $key ) {
			if ( ! empty( $_POST[ $key ] ) ) {
				$fields[ $key ] = sanitize_text_field( wp_unslash( $_POST[ $key ] ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		return $fields;
	}

	/**
	 * Creates the order of a Stripe checkout once Stripe took the payment, through the same steps as every checkout.
	 *
	 * @param array $fields Checkout fields from checkout_fields_from_request().
	 * @param array $payment Stripe IDs: customer_id, payment_intent_id, setup_intent_id, payment_method, subscription_id.
	 */
	public function complete_stripe_order( $fields, $payment ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- The callers checked the checkout nonce.
		foreach ( $fields as $key => $value ) {
			$_POST[ $key ] = wp_slash( $value );
		}
		$_POST['payment_method']      = 'stripe';
		$_POST['stripe_payment_data'] = wp_slash( wp_json_encode( $payment ) );
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$this->process_checkout();
	}

	/**
	 * Runs work the buyer does not wait for, emails and calls to other services, once the answer is sent.
	 *
	 * @param callable $callback Work to run.
	 */
	public function defer( $callback ) {
		if ( empty( $this->deferred ) ) {
			add_action( 'shutdown', array( $this, 'run_deferred' ), 100 );
		}
		$this->deferred[] = $callback;
	}

	/**
	 * Sends the answer to the browser, then runs the deferred work.
	 */
	public function run_deferred() {
		if ( function_exists( 'fastcgi_finish_request' ) ) {
			fastcgi_finish_request();
		} elseif ( function_exists( 'litespeed_finish_request' ) ) {
			litespeed_finish_request();
		}
		ignore_user_abort( true );

		$deferred       = $this->deferred;
		$this->deferred = array();
		foreach ( $deferred as $callback ) {
			try {
				call_user_func( $callback );
			} catch ( Throwable $e ) {
				error_log( 'DigiCommerce: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
			}
		}
	}

	/**
	 * Get cart items
	 */
	public function get_cart_items() {
		// If user is logged in, ensure we're getting cart from user session.
		if ( is_user_logged_in() ) {
			$session_key  = 'user_' . get_current_user_id();
			$session_data = $this->get_session( $session_key );
			if ( $session_data && isset( $session_data['cart'] ) ) {
				$this->cart_items = $this->reprice_cart_items( $session_data['cart'] );
			}
		}

		return $this->cart_items;
	}

	/**
	 * Price of a product, or of one of its options, read from the product itself.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $variation_name Name of the option, for a product sold with options.
	 * @param string $variation_id   ID of the option, found before the name.
	 * @return float|null Null when the product has options and none has this ID or name.
	 */
	public function get_product_price( $product_id, $variation_name = '', $variation_id = '' ) {
		if ( 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) ) {
			$variation = DigiCommerce_Orders::instance()->find_price( $product_id, $variation_id, wp_unslash( (string) $variation_name ) );
			return $variation ? $this->pick_price( $variation['price'] ?? 0, $variation['salePrice'] ?? 0 ) : null;
		}

		return $this->pick_price( get_post_meta( $product_id, 'digi_price', true ), get_post_meta( $product_id, 'digi_sale_price', true ) );
	}

	/**
	 * Whether a product is given for an email: free, one price, not a subscription, and set so.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public function is_free_for_email( $product_id ) {
		return 'digi_product' === get_post_type( $product_id )
			&& 'publish' === get_post_status( $product_id )
			&& get_post_meta( $product_id, 'digi_free_for_email', true )
			&& 'variations' !== get_post_meta( $product_id, 'digi_price_mode', true )
			&& ! get_post_meta( $product_id, 'digi_pwyw', true )
			&& ! get_post_meta( $product_id, 'digi_subscription_enabled', true )
			&& 0.0 === (float) $this->get_product_price( $product_id );
	}

	/**
	 * Gives a free product to the email typed on its page: an order with only that email, and the email that delivers the files.
	 * Bounded so the form cannot flood an inbox nor the shop: per visitor, per address, and one order per address and product.
	 */
	public function free_for_email() {
		// A page served from a cache can carry an old nonce: visitors still pass, held by the limits and the hidden field below.
		if ( ! check_ajax_referer( 'digicommerce_free_for_email', 'nonce', false ) && is_user_logged_in() ) {
			wp_send_json_error( array( 'message' => __( 'Reload the page and try again.', 'digicommerce' ) ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked above.
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$email      = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		$trap       = isset( $_POST['website'] ) ? sanitize_text_field( wp_unslash( $_POST['website'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		$sent = array( 'message' => __( 'Check your inbox: the download link is on its way.', 'digicommerce' ) );

		if ( ! $this->is_free_for_email( $product_id ) ) {
			wp_send_json_error( array( 'message' => __( 'This product is not given for an email.', 'digicommerce' ) ) );
		}
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid email address.', 'digicommerce' ) ) );
		}
		// A robot filling the hidden field gets the usual answer and nothing else.
		if ( '' !== $trap ) {
			wp_send_json_success( $sent );
		}

		$ip_key = 'digicommerce_free_ip_' . md5( DigiCommerce_Security::instance()->get_client_ip() );
		$to_key = 'digicommerce_free_to_' . md5( strtolower( $email ) );
		if ( (int) get_transient( $ip_key ) >= 10 || (int) get_transient( $to_key ) >= 3 ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Try again later.', 'digicommerce' ) ) );
		}
		set_transient( $ip_key, (int) get_transient( $ip_key ) + 1, HOUR_IN_SECONDS );
		set_transient( $to_key, (int) get_transient( $to_key ) + 1, DAY_IN_SECONDS );

		global $wpdb;
		$orders = DigiCommerce_Orders::instance();
		// One order per address and product: asking again sends the same files again.
		$order_id = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT o.id FROM {$wpdb->prefix}digicommerce_orders o JOIN {$wpdb->prefix}digicommerce_order_billing b ON b.order_id = o.id JOIN {$wpdb->prefix}digicommerce_order_items i ON i.order_id = o.id WHERE b.email = %s AND i.product_id = %d AND o.status = 'completed' ORDER BY o.id DESC LIMIT 1",
				$email,
				$product_id
			)
		);

		if ( ! $order_id ) {
			$user             = get_user_by( 'email', $email );
			$this->cart_items = array(
				array(
					'product_id'     => $product_id,
					'name'           => get_the_title( $product_id ),
					'price'          => 0,
					'variation_name' => '',
				),
			);
			$order_id = $orders->create_order(
				array(
					'user_id'         => $user ? (int) $user->ID : 0,
					'items'           => $this->prepare_order_items(),
					'subtotal'        => 0,
					'discount_amount' => 0,
					'discount_type'   => null,
					'discount_code'   => null,
					'payment_method'  => 'free',
					'billing_details' => array_merge( array_fill_keys( array( 'first_name', 'last_name', 'company', 'phone', 'address', 'city', 'postcode', 'state', 'country', 'vat_number' ), '' ), array( 'email' => $email ) ),
				)
			);
			if ( ! $order_id || is_wp_error( $order_id ) ) {
				wp_send_json_error( array( 'message' => __( 'The product could not be sent. Try again in a moment.', 'digicommerce' ) ) );
			}
			$orders->update_order_status( $order_id, 'completed' );
			$orders->add_order_note( $order_id, __( 'Given for an email.', 'digicommerce' ) );

			// The DigiCommerce Pro mailing list adds the address only when the visitor ticked its box.
			do_action( 'digicommerce_after_process_checkout', $order_id );
		}

		// The email is the delivery, sent whatever the order emails setting says.
		$this->defer(
			static function () use ( $order_id ) {
				DigiCommerce_Emails::instance()->send_order_confirmation( $order_id );
			}
		);
		wp_send_json_success( $sent );
	}

	/**
	 * For a product sold at the price the buyer names: its minimum, its suggested amount, and the price to charge.
	 * The price never goes under the minimum, and an amount a card cannot pay is raised to the smallest it can.
	 *
	 * @param int        $product_id Product ID.
	 * @param float|null $chosen     Amount the buyer named, null for the suggested one.
	 * @return array|null min, suggested, price; null when the product has a fixed price.
	 */
	public function chosen_price( $product_id, $chosen = null ) {
		// One price, and not a subscription: a renewal never charges an amount named once.
		if ( ! get_post_meta( $product_id, 'digi_pwyw', true ) || 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) || get_post_meta( $product_id, 'digi_subscription_enabled', true ) ) {
			return null;
		}
		$min       = max( 0, round( (float) get_post_meta( $product_id, 'digi_pwyw_min', true ), 2 ) );
		$suggested = max( $min, round( (float) get_post_meta( $product_id, 'digi_pwyw_suggested', true ), 2 ) );
		$price     = null === $chosen || '' === $chosen ? $suggested : min( 999999.99, max( $min, round( (float) $chosen, 2 ) ) );

		$card_minimum = $this->minimum_charge();
		if ( $price > 0 && $price < $card_minimum ) {
			$price = $card_minimum;
		}
		return array(
			'min'       => $min,
			'suggested' => $suggested,
			'price'     => $price,
		);
	}

	/**
	 * Smallest amount a card payment may charge in the store currency, from the minimums Stripe lists.
	 *
	 * @return float
	 */
	public function minimum_charge() {
		$minimums = array(
			'AUD' => 0.5,
			'BRL' => 0.5,
			'CAD' => 0.5,
			'CHF' => 0.5,
			'CZK' => 15,
			'DKK' => 2.5,
			'EUR' => 0.5,
			'GBP' => 0.3,
			'HKD' => 4,
			'HUF' => 175,
			'INR' => 0.5,
			'JPY' => 50,
			'MXN' => 10,
			'MYR' => 2,
			'NOK' => 3,
			'NZD' => 0.5,
			'PLN' => 2,
			'RON' => 2,
			'SEK' => 3,
			'SGD' => 0.5,
			'THB' => 10,
			'USD' => 0.5,
		);
		$currency = strtoupper( (string) DigiCommerce()->get_option( 'currency', 'USD' ) );

		/**
		 * Smallest amount a card payment may charge, in the store currency.
		 *
		 * @param float  $minimum  Amount.
		 * @param string $currency Store currency.
		 */
		return (float) apply_filters( 'digicommerce_minimum_charge', $minimums[ $currency ] ?? 0.5, $currency );
	}

	/**
	 * The sale price when it is set and lower than the regular price, the rule the add to cart block shows.
	 *
	 * @param mixed $regular_price Regular price.
	 * @param mixed $sale_price Sale price.
	 * @return float
	 */
	private function pick_price( $regular_price, $sale_price ) {
		$regular_price = floatval( $regular_price );
		$sale_price    = floatval( $sale_price );
		return ( $sale_price > 0 && $sale_price < $regular_price ) ? $sale_price : $regular_price;
	}

	/**
	 * Short print of what a cart costs, to tie a Stripe or PayPal subscription to the cart it was made for.
	 *
	 * @param array      $cart_items Cart items, priced by the server.
	 * @param array|null $discount Discount of the session.
	 * @param string     $country Country of the buyer.
	 * @param string     $vat_number VAT number of the buyer.
	 * @return string
	 */
	public function cart_fingerprint( $cart_items, $discount, $country, $vat_number ) {
		$lines = array();
		foreach ( $cart_items as $item ) {
			// The price by its ID, which a rename during the payment does not change, else by its name.
			$price   = ! empty( $item['variation_id'] ) ? (string) $item['variation_id'] : (string) ( $item['variation_name'] ?? '' );
			$lines[] = array( (int) $item['product_id'], $price, round( (float) $item['price'], 2 ) );
		}
		return md5( wp_json_encode( array( $lines, $discount, (string) $country, (string) $vat_number ) ) );
	}

	/**
	 * Gives every product of a cart its current price, so a price kept in a session never counts.
	 * Products deleted or no longer published leave the cart. License upgrades and items of other kinds (programs) keep the price the server set for them.
	 *
	 * @param array $items Cart items.
	 * @return array
	 */
	private function reprice_cart_items( $items ) {
		$priced = array();
		foreach ( is_array( $items ) ? $items : array() as $item ) {
			if ( empty( $item['product_id'] ) ) {
				continue;
			}
			if ( empty( $item['meta']['upgrade_from_license'] ) ) {
				$post = get_post( $item['product_id'] );
				if ( ! $post || 'publish' !== $post->post_status ) {
					continue;
				}
				if ( 'digi_product' === $post->post_type ) {
					$named = $this->chosen_price( (int) $item['product_id'], $item['chosen_price'] ?? null );
					$price = $named ? $named['price'] : $this->get_product_price( (int) $item['product_id'], $item['variation_name'] ?? '', $item['variation_id'] ?? '' );
					if ( null === $price ) {
						continue;
					}
					$item['price'] = $price;
					// A price renamed since it was added shows its new name, and an item added before its ID was kept gets it.
					$variation = ! $named && 'variations' === get_post_meta( (int) $item['product_id'], 'digi_price_mode', true ) ? DigiCommerce_Orders::instance()->item_price( $item ) : null;
					if ( $variation ) {
						$item['variation_name'] = sanitize_text_field( (string) ( $variation['name'] ?? '' ) );
						$item['variation_id']   = (string) ( $variation['id'] ?? '' );
					}
				} else {
					/**
					 * Current price of a cart item that is not a product, such as a program of DigiCommerce Pro. Null keeps the price set when it was added.
					 *
					 * @param float|null $price Price.
					 * @param array      $item  Cart item.
					 */
					$price = apply_filters( 'digicommerce_cart_item_price', null, $item );
					if ( null !== $price ) {
						$item['price'] = (float) $price;
					}
				}
			}
			$priced[] = $item;
		}
		return $priced;
	}

	/**
	 * What one cart item costs on the day of the purchase, before the coupon and VAT: a subscription pays its signup fee
	 * with its first period, or the fee alone when a free trial comes first. Stripe and PayPal charge it this way, and
	 * the checkout page, the order and its lines use it, so they show what the buyer really paid.
	 *
	 * @param array $item Cart item.
	 * @return float
	 */
	public function amount_today( $item ) {
		$price = (float) ( $item['price'] ?? 0 );
		if ( empty( $item['subscription_enabled'] ) ) {
			return $price;
		}
		$fee   = max( 0.0, (float) ( $item['subscription_signup_fee'] ?? 0 ) );
		$trial = ! empty( $item['subscription_free_trial'] ) && is_array( $item['subscription_free_trial'] ) && (int) ( $item['subscription_free_trial']['duration'] ?? 0 ) > 0;
		return $fee + ( $trial ? 0.0 : $price );
	}

	/**
	 * Total of the cart at the prices of its products.
	 *
	 * @return float
	 */
	public function get_cart_total() {
		$total = 0;
		foreach ( $this->cart_items as $item ) {
			$total += $item['price'];
		}
		return $total;
	}

	/**
	 * Modal
	 */
	public function modal() {
		if ( ! DigiCommerce()->is_checkout_page() ) :
			return;
		endif;
		?>
		<div id="terms-modal" class="dc dc-modal" hidden>
			<div class="modal-overlay dc-scrim"></div>
			<div class="modal-container dc-modal-box" role="dialog" aria-modal="true" aria-labelledby="terms-modal-title" tabindex="-1">
				<div class="dc-modal-head">
					<h2 id="terms-modal-title"><?php esc_html_e( 'Terms and conditions', 'digicommerce' ); ?></h2>
					<button type="button" class="close-modal dc-link-button"><?php esc_html_e( 'Close', 'digicommerce' ); ?></button>
				</div>
				<div class="dc-modal-body">
					<?php echo wp_kses_post( wpautop( DigiCommerce()->get_option( 'modal_terms', '' ) ) ); ?>
				</div>
				<div class="dc-modal-foot">
					<button type="button" class="close-modal dc-button is-block"><?php esc_html_e( 'Back to the checkout', 'digicommerce' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}
}
DigiCommerce_Checkout::instance();