<?php
defined( 'ABSPATH' ) || exit;

/**
 * Plugin Security Management
 */
class DigiCommerce_Security {
	/**
	 * Unique instance
	 *
	 * @var DigiCommerce_Security
	 */
	private static $instance = null;

	/**
	 * Maximum number of login attempts
	 */
	const MAX_LOGIN_ATTEMPTS = 5;

	/**
	 * Lockout duration in seconds (15 minutes)
	 */
	const LOCKOUT_DURATION = 900;

	/**
	 * Private constructor
	 */
	private function __construct() {
		$this->init_hooks();
	}

	/**
	 * Returns the unique instance
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize hooks
	 */
	private function init_hooks() {
		add_filter( 'authenticate', array( $this, 'check_login_attempts' ), 30, 3 );
		add_action( 'wp_authenticate', array( $this, 'follow_second_step' ) );
	}

	/**
	 * Verify reCAPTCHA
	 *
	 * @param string $token reCAPTCHA token.
	 */
	public function verify_recaptcha( $token ) {
		$recaptcha_secret = DigiCommerce()->get_option( 'recaptcha_secret_key' );

		if ( empty( $recaptcha_secret ) ) {
			return true;
		}

		$response = wp_remote_post(
			'https://www.google.com/recaptcha/api/siteverify',
			array(
				'body' => array(
					'secret'   => $recaptcha_secret,
					'response' => $token,
				),
			)
		);

		if ( is_wp_error( $response ) ) {
			return false;
		}

		$body = wp_remote_retrieve_body( $response );
		$data = json_decode( $body );

		// Check both success and score.
		if ( ! isset( $data->success ) || ! $data->success ) {
			return false;
		}

		// For v3, check the score (0.0 to 1.0).
		if ( ! isset( $data->score ) || $data->score < 0.5 ) { // Google's recommended threshold
			return false;
		}

		return true;
	}

	/**
	 * Check rate limit for a given action
	 *
	 * @param string $action Action name.
	 * @param string $ip IP address.
	 */
	public function check_rate_limit( $action, $ip ) {
		$attempts = get_transient( "digicommerce_{$action}_attempts_{$ip}" );
		return ! $attempts || $attempts < self::MAX_LOGIN_ATTEMPTS;
	}

	/**
	 * Increment rate limit counter
	 *
	 * @param string $action Action name.
	 * @param string $ip IP address.
	 */
	public function increment_rate_limit( $action, $ip ) {
		$transient_value = get_transient( "digicommerce_{$action}_attempts_{$ip}" );
		$attempts        = false !== $transient_value ? $transient_value : 0;
		set_transient(
			"digicommerce_{$action}_attempts_{$ip}",
			$attempts + 1,
			self::LOCKOUT_DURATION
		);
	}

	/**
	 * Reset rate limit counter
	 *
	 * @param string $action Action name.
	 * @param string $ip IP address.
	 */
	public function reset_rate_limit( $action, $ip ) {
		delete_transient( "digicommerce_{$action}_attempts_{$ip}" );
	}

	/**
	 * Check login attempts
	 *
	 * @param WP_User|WP_Error $user User object if login successful, WP_Error otherwise.
	 * @param string           $username Username.
	 * @param string           $password Password.
	 */
	public function check_login_attempts( $user, $username, $password ) {
		if ( empty( $username ) ) {
			return $user;
		}

		$ip       = $this->get_client_ip();
		$attempts = get_transient( 'digicommerce_login_attempts_' . $ip );

		if ( $attempts && $attempts >= self::MAX_LOGIN_ATTEMPTS ) {
			return new WP_Error(
				'too_many_attempts',
				sprintf(
					'Too many login attempts. Please try again in %d minutes.',
					ceil( self::LOCKOUT_DURATION / 60 )
				)
			);
		}

		return $user;
	}

	/**
	 * Handle failed login attempt
	 *
	 * @param string $ip IP address.
	 */
	private function handle_failed_login( $ip ) {
		$attempts = get_transient( 'digicommerce_login_attempts_' . $ip );
		$attempts = $attempts ? $attempts + 1 : 1;

		set_transient(
			'digicommerce_login_attempts_' . $ip,
			$attempts,
			self::LOCKOUT_DURATION
		);

		return $attempts;
	}

	/**
	 * Reset login attempts
	 *
	 * @param string $ip IP address.
	 */
	private function reset_login_attempts( $ip ) {
		delete_transient( 'digicommerce_login_attempts_' . $ip );
	}

	/**
	 * Get client IP securely
	 */
	public function get_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$ip     = $remote;

		// A forwarded address counts only when it comes from Cloudflare or from a proxy on the same network, never from the visitor.
		if ( isset( $_SERVER['HTTP_CF_CONNECTING_IP'] ) && $this->is_cloudflare( $remote ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CF_CONNECTING_IP'] ) );
		} elseif ( isset( $_SERVER['HTTP_X_FORWARDED_FOR'] ) && filter_var( $remote, FILTER_VALIDATE_IP ) && ! filter_var( $remote, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			// Each proxy appends the address it saw, so the visitor is the last public address read from the right; what the visitor sent stays on the left.
			$forwarded = array_reverse( array_map( 'trim', explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) );
			foreach ( $forwarded as $hop ) {
				if ( ! filter_var( $hop, FILTER_VALIDATE_IP ) ) {
					break;
				}
				$ip = $hop;
				if ( filter_var( $hop, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					break;
				}
			}
		}

		/**
		 * Address of the visitor, for sites behind another proxy.
		 *
		 * @param string $ip     Address found.
		 * @param string $remote Address of the connection.
		 */
		$ip = apply_filters( 'digicommerce_client_ip', $ip, $remote );

		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : $remote;
	}

	/**
	 * Whether an address belongs to Cloudflare, from the ranges it publishes on cloudflare.com/ips.
	 *
	 * @param string $ip Address of the connection.
	 * @return bool
	 */
	private function is_cloudflare( $ip ) {
		$packed = filter_var( $ip, FILTER_VALIDATE_IP ) ? inet_pton( $ip ) : false;
		if ( false === $packed ) {
			return false;
		}

		$ranges = array( '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22', '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32' );
		foreach ( $ranges as $range ) {
			list( $subnet, $bits ) = explode( '/', $range );
			$subnet                = inet_pton( $subnet );
			if ( strlen( $subnet ) !== strlen( $packed ) ) {
				continue;
			}
			$bytes = intdiv( (int) $bits, 8 );
			$rest  = (int) $bits % 8;
			if ( substr( $packed, 0, $bytes ) !== substr( $subnet, 0, $bytes ) ) {
				continue;
			}
			if ( 0 === $rest || ( ord( $packed[ $bytes ] ) >> ( 8 - $rest ) ) === ( ord( $subnet[ $bytes ] ) >> ( 8 - $rest ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Signs a user in with the password exactly as posted, the way WordPress itself stores passwords. Passwords saved by older DigiCommerce versions, which cleaned them first, still work.
	 *
	 * @param string $login    Username or email.
	 * @param string $password Password from $_POST, still slashed.
	 * @param bool   $remember Remember the user.
	 * @return WP_User|WP_Error
	 */
	public function signon( $login, $password, $remember = false ) {
		// A password saved by an older version matches only in its cleaned form. It is checked first, so one attempt counts as one attempt for lockout plugins.
		$legacy  = sanitize_text_field( wp_unslash( $password ) );
		$account = is_email( $login ) ? get_user_by( 'email', $login ) : false;
		$account = $account ? $account : get_user_by( 'login', $login );
		if ( $account && '' !== $legacy && $legacy !== $password && ! wp_check_password( $password, $account->user_pass, $account->ID ) && wp_check_password( $legacy, $account->user_pass, $account->ID ) ) {
			$password = $legacy;
		}

		return wp_signon(
			array(
				'user_login'    => $login,
				'user_password' => $password,
				'remember'      => $remember,
			),
			is_ssl()
		);
	}

	/**
	 * Lets the forms of the shop go on to the second step of a two factor login.
	 *
	 * The plugin that asks for the code redirects in the middle of the sign in. The forms wait for JSON, so they get the address of the next screen: the account page when it replaces wp-login.php, the screen of the plugin otherwise.
	 *
	 * @param string $login Username or email.
	 */
	public function follow_second_step( $login ) {
		// phpcs:disable WordPress.Security.NonceVerification -- Only reads which form is sent; the handler of the form checks its nonce first.
		$action   = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : '';
		$remember = ! empty( $_POST['remember'] );
		// phpcs:enable WordPress.Security.NonceVerification
		if ( ! wp_doing_ajax() || 0 !== strpos( $action, 'digicommerce_' ) ) {
			return;
		}

		// The screen of a plugin lives on wp-login.php.
		remove_filter( 'login_url', array( DigiCommerce_Account::instance(), 'custom_login_url' ) );
		remove_filter( 'login_url', array( DigiCommerce_Login_Handler::instance(), 'redirect_login_url' ) );

		add_filter(
			'wp_redirect',
			static function ( $location ) use ( $login, $remember ) {
				// Some sites send a wrong password to a page of their own: the form says it in place.
				if ( did_action( 'wp_login_failed' ) ) {
					wp_send_json_error( array( 'message' => esc_html__( 'Username or password invalid.', 'digicommerce' ) ) );
				}
				$account = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
				wp_parse_str( (string) wp_parse_url( $location, PHP_URL_QUERY ), $query );
				$step = self::code_step( $query );
				// An account that has to set its app up first needs a QR code, which DigiTools 1.0.0 shows on its own screen only.
				$ready = $step && ( 'digitools_2fa' !== $step['token_field'] || method_exists( 'DigiTools\Modules\TwoFactor', 'setup' ) || \DigiTools\Modules\TwoFactor::has( (int) $step['token'] ) );
				if ( $account && $ready && DigiCommerce()->get_option( 'redirect_login' ) ) {
					$location = add_query_arg( array_map( 'rawurlencode', array_filter( array_intersect_key( $query, array_flip( array( 'action', $step['token_field'], 'redirect_to' ) ) ) ) ), $account );
				} elseif ( isset( $query['redirect_to'] ) && '' === $query['redirect_to'] ) {
					// An empty destination would leave a blank page after the code.
					$user     = get_user_by( is_email( $login ) ? 'email' : 'login', $login );
					$next     = $user && user_can( $user, 'manage_options' ) ? admin_url() : $account;
					$next     = DigiCommerce_Account::session_popup_end() ? DigiCommerce_Account::session_popup_end() : $next;
					$location = add_query_arg( 'redirect_to', rawurlencode( $next ? $next : home_url( '/' ) ), $location );
				}
				if ( $remember ) {
					$location = add_query_arg( 'rememberme', 'forever', $location );
				}
				wp_send_json_success(
					array(
						'message'      => esc_html__( 'Password accepted. Redirecting...', 'digicommerce' ),
						'redirect_url' => $location,
					)
				);
			},
			PHP_INT_MAX
		);
	}

	/**
	 * The second step a request carries: the signed token that proves the password was right, and the field of the code, as DigiSecurity or DigiTools name them.
	 *
	 * @param array $request Query or form, without slashes.
	 * @return array|null token_field, code_field and token.
	 */
	public static function code_step( $request ) {
		$plugins = array(
			'digisecurity_2fa_token' => array( 'digisecurity_2fa_code', 'DigiSecurity_Two_Factor' ),
			'digitools_2fa'          => array( 'digitools_2fa_code', 'DigiTools\Modules\TwoFactor' ),
		);
		foreach ( $plugins as $token_field => list( $code_field, $class ) ) {
			if ( ! empty( $request[ $token_field ] ) && is_string( $request[ $token_field ] ) && class_exists( $class ) ) {
				return array(
					'token_field' => $token_field,
					'code_field'  => $code_field,
					'token'       => sanitize_text_field( $request[ $token_field ] ),
				);
			}
		}
		return null;
	}

	/**
	 * The QR code of an app that DigiTools asks an account to set up before its first code.
	 *
	 * @param array $step Second step, from code_step().
	 * @return string Empty when the account has its app.
	 */
	public static function setup_step( $step ) {
		if ( 'digitools_2fa' !== $step['token_field'] || ! method_exists( 'DigiTools\Modules\TwoFactor', 'setup' ) ) {
			return '';
		}
		ob_start();
		\DigiTools\Modules\TwoFactor::setup( $step['token'] );
		return (string) ob_get_clean();
	}

	/**
	 * Signs a user in with the code typed on the account page. The plugin that asked for it reads the code and its token from the request.
	 *
	 * @param bool $remember Remember the user.
	 * @return WP_User|WP_Error
	 */
	public function signon_with_code( $remember = false ) {
		// A refused code stays refused, with its own message: without a username, WordPress looks at the cookie of an older session next.
		$refused = null;
		add_filter(
			'authenticate',
			static function ( $user ) use ( &$refused ) {
				$refused = is_wp_error( $user ) ? $user : null;
				return $user;
			},
			10
		);
		add_filter(
			'authenticate',
			static function ( $user ) use ( &$refused ) {
				if ( ! $refused ) {
					return $user;
				}
				// The plugin counts a wrong code itself. WordPress counts nothing for this error code, so one mistake stays one mistake.
				return did_action( 'wp_login_failed' ) ? new WP_Error( 'empty_password', $refused->get_error_message() ) : $refused;
			},
			PHP_INT_MAX
		);

		return wp_signon(
			array(
				'user_login'    => '',
				'user_password' => '',
				'remember'      => $remember,
			),
			is_ssl()
		);
	}

	/**
	 * Check password strength
	 *
	 * @param string $password Password.
	 */
	public function check_password_strength( $password ) {
		$errors = array();

		if ( strlen( $password ) < 8 ) {
			$errors[] = 'Password must contain at least 8 characters';
		}

		if ( ! preg_match( '/[0-9]/', $password ) ) {
			$errors[] = 'Password must contain at least one number';
		}

		if ( ! preg_match( '/[A-Z]/', $password ) ) {
			$errors[] = 'Password must contain at least one uppercase letter';
		}

		if ( ! preg_match( '/[^A-Za-z0-9]/', $password ) ) {
			$errors[] = 'Password must contain at least one special character';
		}

		return empty( $errors ) ? true : $errors;
	}

	/**
	 * Generate strong random password
	 *
	 * @param int $length Password length.
	 */
	public function generate_strong_password( $length = 12 ) {
		$chars    = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()_+-=[]{}|;:,.<>?';
		$password = '';

		for ( $i = 0; $i < $length; $i++ ) {
			$password .= $chars[ random_int( 0, strlen( $chars ) - 1 ) ];
		}

		// Ensure password contains at least one uppercase, one number and one special character
		$password = substr_replace( $password, chr( random_int( 65, 90 ) ), random_int( 0, $length - 1 ), 1 );
		$password = substr_replace( $password, chr( random_int( 48, 57 ) ), random_int( 0, $length - 1 ), 1 );
		$password = substr_replace( $password, '!@#$%^&*()_+-=[]{}|;:,.<>?'[ random_int( 0, 27 ) ], random_int( 0, $length - 1 ), 1 );

		return $password;
	}

	/**
	 * Sanitize form data
	 *
	 * @param string $data Data to sanitize.
	 * @param string $type Data type.
	 */
	public function sanitize_form_data( $data, $type = 'text' ) {
		switch ( $type ) {
			case 'email':
				return sanitize_email( $data );
			case 'url':
				return esc_url_raw( $data );
			case 'int':
				return intval( $data );
			case 'float':
				return floatval( $data );
			case 'html':
				return wp_kses_post( $data );
			default:
				return sanitize_text_field( $data );
		}
	}
}
DigiCommerce_Security::instance();
