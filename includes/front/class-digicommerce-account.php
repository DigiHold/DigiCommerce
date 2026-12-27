<?php
defined( 'ABSPATH' ) || exit;

/**
 * Handles all account related functionalities with enhanced security
 */
class DigiCommerce_Account {

	/**
	 * Instance of the class
	 *
	 * @var DigiCommerce_Account
	 */
	private static $instance = null;

	/**
	 * Security class instance
	 *
	 * @var DigiCommerce_Security
	 */
	private $security;

	/**
	 * Get instance of the class
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize the class
	 */
	public function __construct() {
		// AJAX handlers for logged-out users
		add_action( 'wp_ajax_nopriv_digicommerce_login', array( $this, 'handle_login' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_register', array( $this, 'handle_register' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_lost_password', array( $this, 'handle_lost_password' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_reset_password', array( $this, 'handle_reset_password' ) );

		// AJAX handlers for logged-in users
		add_action( 'wp_ajax_digicommerce_update_profile', array( $this, 'handle_update_profile' ) );
		add_action( 'wp_ajax_digicommerce_change_password', array( $this, 'handle_change_password' ) );

		// Page redirections
		add_action( 'init', array( $this, 'handle_login_redirects' ) );
		add_action( 'wp_logout', array( $this, 'handle_logout_redirect' ) );
		if ( DigiCommerce()->get_option( 'redirect_login' ) ) {
			add_filter( 'login_url', array( $this, 'custom_login_url' ), 10, 2 );
			add_filter( 'lostpassword_url', array( $this, 'custom_lostpassword_url' ), 10, 2 );
			add_action( 'template_redirect', array( $this, 'close_session_popup' ), 1 );
		}


		// Initialize the security instance
		$this->security = DigiCommerce_Security::instance();
	}

	/**
	 * Handle login form submission with rate limiting
	 *
	 * @throws Exception If any error occurs.
	 */
	public function handle_login() {
		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_login_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			// Check rate limiting
			$ip_address = $this->security->get_client_ip();
			if ( ! $this->security->check_rate_limit( 'login', $ip_address ) ) {
				throw new Exception( esc_html__( 'Too many login attempts. Please try again later.', 'digicommerce' ) );
			}

			// Check reCAPTCHA if enabled
			$recaptcha_token = isset( $_POST['recaptcha_token'] ) ? sanitize_text_field( $_POST['recaptcha_token'] ) : ''; // phpcs:ignore
			if ( ! empty( DigiCommerce()->get_option( 'recaptcha_site_key' ) ) ) {
				if ( ! $this->security->verify_recaptcha( $recaptcha_token ) ) {
					$this->security->increment_rate_limit( 'login', $ip_address );
					throw new Exception( esc_html__( 'reCAPTCHA verification failed.', 'digicommerce' ) );
				}
			}

			// Get and sanitize login data
			$username = isset( $_POST['username'] ) ? sanitize_user( $_POST['username'] ) : ''; // phpcs:ignore
			// A password is never cleaned: it is checked exactly as typed, as WordPress does.
			$password = isset( $_POST['password'] ) ? (string) $_POST['password'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			$remember = isset( $_POST['remember'] ) ? (bool) $_POST['remember'] : false;

			// The second step of a two factor login: the password was right, the code is checked alone.
			$with_code = null !== DigiCommerce_Security::code_step( wp_unslash( $_POST ) );

			if ( ! $with_code && ( empty( $username ) || empty( $password ) ) ) {
				throw new Exception( esc_html__( 'Please enter both username and password.', 'digicommerce' ) );
			}

			$user = $with_code ? $this->security->signon_with_code( $remember ) : $this->security->signon( $username, $password, $remember );

			if ( is_wp_error( $user ) ) {
				$this->security->increment_rate_limit( 'login', $ip_address );
				throw new Exception( $with_code ? wp_strip_all_tags( $user->get_error_message() ) : esc_html__( 'Username or password invalid.', 'digicommerce' ) );
			}

			// Important: Set auth cookie and current user
			wp_set_auth_cookie( $user->ID, $remember );
			wp_set_current_user( $user->ID );

			// Failed attempts are not cleared by a success, so signing into one account never opens more guesses on another.

			// Check for redirect_to URL first
			$redirect_url = '';
			if ( ! empty( $_POST['redirect_to'] ) ) {
				$redirect_to = esc_url_raw( wp_unslash( $_POST['redirect_to'] ) );
				if ( wp_validate_redirect( $redirect_to ) ) {
					$redirect_url = $redirect_to;
				}
			}

			// If no redirect_to or invalid URL, use default redirects
			if ( empty( $redirect_url ) ) {
				if ( current_user_can( 'manage_options' ) ) { // phpcs:ignore
					$redirect_url = admin_url();
				} else {
					$redirect_url = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
				}
			}

			$popup_end    = self::session_popup_end();
			$redirect_url = $popup_end ? $popup_end : $redirect_url;

			wp_send_json_success(
				array(
					'message'      => esc_html__( 'Login successful. Redirecting...', 'digicommerce' ),
					'redirect_url' => $redirect_url,
					// Backup codes of an app DigiTools has just set up: they are shown once, before the visitor goes on.
					'codes'        => $with_code && method_exists( 'DigiTools\Modules\TwoFactor', 'new_codes' ) ? \DigiTools\Modules\TwoFactor::new_codes( $redirect_url, 'dc-button is-block' ) : '',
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
	 * Handle register form submission
	 *
	 * @throws Exception If any error occurs.
	 */
	public function handle_register() {
		if ( ! DigiCommerce()->get_option( 'register_form' ) ) {
			return;
		}

		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_register_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			// Check reCAPTCHA if enabled
			$recaptcha_token = isset( $_POST['recaptcha_token'] ) ? sanitize_text_field( $_POST['recaptcha_token'] ) : ''; // phpcs:ignore
			if ( ! empty( DigiCommerce()->get_option( 'recaptcha_site_key' ) ) ) {
				if ( ! $this->security->verify_recaptcha( $recaptcha_token ) ) {
					throw new Exception( esc_html__( 'reCAPTCHA verification failed.', 'digicommerce' ) );
				}
			}

			// Get and sanitize registration data
			$email           = isset( $_POST['email'] ) ? sanitize_email( $_POST['email'] ) : ''; // phpcs:ignore
			$username        = isset( $_POST['username'] ) ? sanitize_user( $_POST['username'] ) : ''; // phpcs:ignore
			$password        = isset( $_POST['password'] ) ? $_POST['password'] : ''; // phpcs:ignore
			$password_repeat = isset( $_POST['password_repeat'] ) ? $_POST['password_repeat'] : ''; // phpcs:ignore

			// Validate fields
			if ( empty( $email ) || empty( $username ) || empty( $password ) || empty( $password_repeat ) ) {
				throw new Exception( esc_html__( 'Please fill in all fields.', 'digicommerce' ) );
			}

			// Validate email
			if ( ! is_email( $email ) ) {
				throw new Exception( esc_html__( 'Invalid email address.', 'digicommerce' ) );
			}

			// Check if email exists
			if ( email_exists( $email ) ) {
				throw new Exception( esc_html__( 'This email is already registered.', 'digicommerce' ) );
			}

			// Check if username exists
			if ( username_exists( $username ) ) {
				throw new Exception( esc_html__( 'This username is already taken.', 'digicommerce' ) );
			}

			// Validate password match
			if ( $password !== $password_repeat ) {
				throw new Exception( esc_html__( 'Passwords do not match.', 'digicommerce' ) );
			}

			// Validate password strength
			if ( strlen( $password ) < 8 ) {
				throw new Exception( esc_html__( 'Password must be at least 8 characters long.', 'digicommerce' ) );
			}

			// Create user
			$user_id = wp_create_user( $username, $password, $email );

			if ( is_wp_error( $user_id ) ) {
				throw new Exception( $user_id->get_error_message() );
			}

			// Log the user in
			$creds = array(
				'user_login'    => $username,
				'user_password' => $password,
				'remember'      => true,
			);

			$user = wp_signon( $creds, false );

			if ( is_wp_error( $user ) ) {
				throw new Exception( esc_html__( 'Error logging in after registration.', 'digicommerce' ) );
			}

			// Set auth cookie
			wp_set_auth_cookie( $user->ID, true );
			wp_set_current_user( $user->ID );

			// Determine redirect URL
			$redirect_url = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
			if ( ! $redirect_url ) {
				$redirect_url = home_url();
			}

			wp_send_json_success(
				array(
					'message'      => esc_html__( 'Registration successful! Redirecting...', 'digicommerce' ),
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
	 * Handle lost password request with rate limiting
	 *
	 * @throws Exception If any error occurs.
	 */
	public function handle_lost_password() {
		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_lost_password_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			// Check rate limiting
			$ip_address = $this->security->get_client_ip();
			if ( ! $this->security->check_rate_limit( 'password_reset', $ip_address ) ) {
				throw new Exception( esc_html__( 'Too many password reset attempts. Please try again later.', 'digicommerce' ) );
			}

			// Check reCAPTCHA if enabled
			$recaptcha_token = isset( $_POST['recaptcha_token'] ) ? sanitize_text_field( $_POST['recaptcha_token'] ) : ''; // phpcs:ignore
			if ( ! empty( DigiCommerce()->get_option( 'recaptcha_site_key' ) ) ) {
				if ( ! $this->security->verify_recaptcha( $recaptcha_token ) ) {
					throw new Exception( esc_html__( 'reCAPTCHA verification failed.', 'digicommerce' ) );
				}
			}

			$user_email = isset( $_POST['user_email'] ) ? sanitize_user( $_POST['user_email'] ) : ''; // phpcs:ignore

			if ( empty( $user_email ) ) {
				throw new Exception( esc_html__( 'Please enter an email address.', 'digicommerce' ) );
			}

			if ( strpos( $user_email, '@' ) ) {
				$user = get_user_by( 'email', sanitize_email( $user_email ) );
			} else {
				$user = get_user_by( 'login', $user_email );
			}

			// Every request counts, and the answer is the same whether the account exists or not.
			$this->security->increment_rate_limit( 'password_reset', $ip_address );
			if ( ! $user ) {
				wp_send_json_success(
					array(
						'message'      => esc_html__( 'Check your email for the confirmation link.', 'digicommerce' ),
						'redirect_url' => null,
					)
				);
			}

			// Get password reset key
			$key = get_password_reset_key( $user );
			if ( is_wp_error( $key ) ) {
				throw new Exception( esc_html__( 'Error generating password reset link.', 'digicommerce' ) );
			}

			// Send lost password email
			DigiCommerce_Emails::instance()->send_password_reset( $user->user_email, $key, $user->user_login );

			wp_send_json_success(
				array(
					'message'      => esc_html__( 'Check your email for the confirmation link.', 'digicommerce' ),
					'redirect_url' => null,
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
	 * Handle password reset with enhanced security
	 *
	 * @throws Exception If any error occurs.
	 */
	public function handle_reset_password() {
		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_reset_password_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			$rp_key   = isset( $_POST['rp_key'] ) ? sanitize_text_field( wp_unslash( $_POST['rp_key'] ) ) : '';
			$rp_login = isset( $_POST['rp_login'] ) ? sanitize_user( wp_unslash( $_POST['rp_login'] ) ) : '';
			$password = isset( $_POST['password'] ) ? (string) $_POST['password'] : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- A password is stored as typed, as WordPress does.

			// Check if reset link has expired
			$expires = isset( $_POST['expires'] ) ? (int) $_POST['expires'] : 0;
			if ( $expires < time() ) {
				throw new Exception( esc_html__( 'This password reset link has expired. Please request a new one.', 'digicommerce' ) );
			}

			// Validate password strength
			$password_strength = $this->security->check_password_strength( $password );
			if ( is_array( $password_strength ) ) {
				throw new Exception( implode( ' ', $password_strength ) );
			}

			// Verify key and login
			$user = check_password_reset_key( $rp_key, $rp_login );
			if ( is_wp_error( $user ) ) {
				$this->invalidate_reset_key( $user, $rp_key );
				throw new Exception( esc_html__( 'This password reset link is invalid or has expired.', 'digicommerce' ) );
			}

			// Reset password
			reset_password( $user, $password );

			// Invalidate all existing password reset keys
			$this->invalidate_reset_key( $user, $rp_key );

			// Log the password change
			$this->log_security_event( 'password_reset', $user->ID );

			wp_send_json_success(
				array(
					'message'      => esc_html__( 'Your password has been reset. Redirecting to login...', 'digicommerce' ),
					'redirect_url' => get_permalink( DigiCommerce()->get_option( 'account_page_id' ) ),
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
	 * Invalidate password reset key
	 *
	 * @param WP_User $user User object.
	 * @param string  $key  Reset key.
	 */
	private function invalidate_reset_key( $user, $key ) {
		global $wpdb;
		$hash = time() . wp_generate_password( 20, false );
		$wpdb->update( // phpcs:ignore
			$wpdb->users,
			array( 'user_activation_key' => '' ),
			array( 'user_login' => $user->user_login )
		);
	}

	/**
	 * Log security events
	 *
	 * @param string $event_type Event type.
	 * @param int    $user_id    User ID.
	 */
	private function log_security_event( $event_type, $user_id ) {
		$security_log = array(
			'event_type' => sanitize_text_field( $event_type ),
			'user_id'    => absint( $user_id ),
			'ip_address' => $this->security->get_client_ip(),
			'timestamp'  => current_time( 'mysql' ),
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( $_SERVER['HTTP_USER_AGENT'] ) : '', // phpcs:ignore
		);

		do_action( 'digicommerce_security_event_logged', $security_log );
	}

	/**
	 * Handle account information update
	 *
	 * @throws Exception If any error occurs.
	 */
	public function handle_update_profile() {
		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_update_profile_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			if ( ! is_user_logged_in() ) {
				throw new Exception( esc_html__( 'You must be logged in to update your profile.', 'digicommerce' ) );
			}

			$user_id = get_current_user_id();

			// First update WordPress core user data
			$userdata = array(
				'ID'         => $user_id,
				'first_name' => sanitize_text_field( $_POST['billing_first_name'] ), // phpcs:ignore
				'last_name'  => sanitize_text_field( $_POST['billing_last_name'] ), // phpcs:ignore
				'user_email' => sanitize_email( $_POST['billing_email'] ), // phpcs:ignore
			);

			$user_id = wp_update_user( $userdata );
			if ( is_wp_error( $user_id ) ) {
				throw new Exception( $user_id->get_error_message() );
			}

			// Billing details of the account; fields the form did not send (hidden in minimal mode) keep their value.
			$billing_keys = array( 'billing_first_name', 'billing_last_name', 'billing_email', 'billing_phone', 'billing_company', 'billing_address', 'billing_postcode', 'billing_city', 'billing_state', 'billing_country', 'billing_vat_number' );
			foreach ( $billing_keys as $key ) {
				if ( isset( $_POST[ $key ] ) ) {
					$value = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized on the next line.
					update_user_meta( $user_id, $key, 'billing_email' === $key ? sanitize_email( $value ) : sanitize_text_field( $value ) );
				}
			}

			// Past orders keep the billing details they were invoiced with.
			wp_send_json_success(
				array(
					'message' => esc_html__( 'Your information has been successfully updated.', 'digicommerce' ),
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
	 * Handle password change for logged-in users
	 *
	 * @throws Exception If any error occurs.
	 */
	public function handle_change_password() {
		try {
			// Verify nonce
			if ( ! check_ajax_referer( 'digicommerce_change_password_nonce', 'nonce', false ) ) {
				throw new Exception( esc_html__( 'Security check failed.', 'digicommerce' ) );
			}

			if ( ! is_user_logged_in() ) {
				throw new Exception( esc_html__( 'You must be logged in to change your password.', 'digicommerce' ) );
			}

			$user             = wp_get_current_user();
			$current_password = isset( $_POST['current_password'] ) ? $_POST['current_password'] : ''; // phpcs:ignore
			$new_password     = isset( $_POST['new_password'] ) ? $_POST['new_password'] : ''; // phpcs:ignore

			// Verify current password
			if ( ! wp_check_password( $current_password, $user->user_pass, $user->ID ) ) {
				throw new Exception( esc_html__( 'Current password is incorrect.', 'digicommerce' ) );
			}

			// Validate new password strength
			$password_strength = $this->security->check_password_strength( $new_password );
			if ( is_array( $password_strength ) ) {
				throw new Exception( implode( ' ', $password_strength ) );
			}

			// Update password
			wp_set_password( $new_password, $user->ID );

			// Log the user back in
			wp_set_auth_cookie( $user->ID );

			wp_send_json_success(
				array(
					'message' => esc_html__( 'Password updated successfully.', 'digicommerce' ),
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
	 * Handle login page redirections
	 */
	public function handle_login_redirects() {
		// Don't redirect AJAX requests
		if ( wp_doing_ajax() ) {
			return;
		}

		$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH );

		// The login page of WordPress leads to the account page when the shop asks for it.
		if ( DigiCommerce()->get_option( 'redirect_login' ) && 'wp-login.php' === basename( $path ) && ! self::core_login_action() ) {
			wp_safe_redirect( get_permalink( DigiCommerce()->get_option( 'account_page_id' ) ) );
			exit;
		}

		// Customers who cannot write posts go back to the shop, when the shop asks for it. Signed out visitors meet the login instead.
		if ( DigiCommerce()->get_option( 'block_admin' ) && is_user_logged_in() && false !== strpos( $path, '/wp-admin' )
			&& ! in_array( basename( $path ), array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ), true )
			&& ! ( current_user_can( 'manage_options' ) || current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) ) ) {
			wp_safe_redirect( home_url() );
			exit;
		}
	}

	/**
	 * Whether a wp-login.php request is one the account page cannot replace: logout, a protected post password, a privacy confirmation, a set password link, a screen added by another plugin, or a form being sent.
	 *
	 * @return bool
	 */
	public static function core_login_action() {
		// phpcs:disable WordPress.Security.NonceVerification -- Only reads which screen is asked for.
		$action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		// The code of DigiSecurity is typed on the account page.
		return in_array( $action, array( 'logout', 'postpass', 'confirmaction', 'rp', 'resetpass', 'confirm_admin_email' ), true )
			|| ( ! in_array( $action, array( '', 'login', 'register', 'lostpassword', 'retrievepassword', 'digisecurity_2fa' ), true ) && has_action( 'login_form_' . $action ) )
			|| ( isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'] );
		// phpcs:enable WordPress.Security.NonceVerification
	}

	/**
	 * Where a log in form sent from the session popup of the admin goes next: the page that closes the popup.
	 *
	 * @return string Empty for a form sent from anywhere else.
	 */
	public static function session_popup_end() {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Only reads where the form was shown; the handler of the form checks its nonce first.
		return empty( $_POST['interim-login'] ) ? '' : add_query_arg( 'interim-login', '1', (string) get_permalink( DigiCommerce()->get_option( 'account_page_id' ) ) );
	}

	/**
	 * Closes the popup in which WordPress asks to log in again when a session ends on an admin screen. WordPress looks for this class on the body of the page in the popup, then gives the screen behind it back as it was.
	 */
	public function close_session_popup() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks what is shown.
		if ( ! isset( $_GET['interim-login'] ) || ! is_user_logged_in() ) {
			return;
		}

		nocache_headers();
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
	<meta charset="<?php bloginfo( 'charset' ); ?>">
	<meta name="robots" content="noindex">
	<title><?php bloginfo( 'name' ); ?></title>
</head>
<body class="interim-login-success">
	<p style="margin:40px 20px;font:16px/1.5 sans-serif;text-align:center"><?php esc_html_e( 'Login successful. Redirecting...', 'digicommerce' ); ?></p>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * Handle logout redirect with security measures
	 */
	public function handle_logout_redirect() {
		global $pagenow;

		// Get redirect URL from options or default to account page
		$redirect_page_id = DigiCommerce()->get_option( 'redirect_after_logout' );
		$redirect_url     = $redirect_page_id ? get_permalink( $redirect_page_id ) : get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );

		// Clear all auth cookies
		wp_clear_auth_cookie();

		// Destroy session
		if ( session_status() === PHP_SESSION_ACTIVE ) {
			session_destroy();
		}

		// Log the logout
		if ( is_user_logged_in() ) {
			$this->log_security_event( 'logout', get_current_user_id() );
		}

		// Remove the WordPress logout confirmation
		if ( 'wp-login.php' === $pagenow && isset( $_GET['action'] ) && 'logout' === $_GET['action'] ) { // phpcs:ignore
			wp_safe_redirect( $redirect_url );
			exit;
		}
	}

	/**
	 * Customize login URL
	 *
	 * @param string $login_url Login URL.
	 * @param string $redirect  Redirect URL.
	 */
	public function custom_login_url( $login_url, $redirect ) {
		return get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
	}

	/**
	 * Customize lost password URL
	 *
	 * @param string $lostpassword_url Lost password URL.
	 * @param string $redirect         Redirect URL.
	 */
	public function custom_lostpassword_url( $lostpassword_url, $redirect ) {
		return get_permalink( DigiCommerce()->get_option( 'reset_password_page_id' ) );
	}
}
DigiCommerce_Account::instance();
