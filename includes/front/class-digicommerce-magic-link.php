<?php
/**
 * Sign in with a link sent by email, for customer accounts.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * The link holds a long random token stored only as a hash, works once for 15 minutes, and never signs in an account
 * that can change the site or one protected by a second step (DigiSecurity two factor).
 */
class DigiCommerce_Magic_Link {

	/**
	 * User meta holding the hash of the pending token and its end.
	 */
	const META = 'digicommerce_magic_link';

	/**
	 * Seconds a link works.
	 */
	const LIFETIME = 900;

	/**
	 * Hooks, when the shop turned the feature on.
	 */
	public static function init() {
		if ( ! DigiCommerce()->get_option( 'magic_link_login' ) ) {
			return;
		}
		add_action( 'wp_ajax_nopriv_digicommerce_magic_link', array( __CLASS__, 'request' ) );
		add_action( 'template_redirect', array( __CLASS__, 'use_link' ), 1 );
		// Signing in any other way ends a link still waiting.
		add_action( 'wp_login', array( __CLASS__, 'forget' ), 10, 2 );
	}

	/**
	 * Form asking for the link, shown under the login form.
	 *
	 * @return string HTML.
	 */
	public static function form() {
		if ( ! DigiCommerce()->get_option( 'magic_link_login' ) ) {
			return '';
		}
		return sprintf(
			'<form id="digicommerce-magic-link-form" class="digi__form w-full mt-6"><p class="text-sm text-dark-blue m-0 mb-2">%1$s</p><div class="field relative"><input type="email" id="magic_link_email" name="email" class="default-transition" autocomplete="email" required><label for="magic_link_email">%2$s</label></div><input type="hidden" name="nonce" value="%3$s"><button type="submit" class="digi__button w-full flex items-center justify-center gap-2 bg-dark-blue hover:bg-gold text-gold hover:text-dark-blue py-3 px-6 rounded-md default-transition"><span class="text">%4$s</span></button><div id="magic-link-message" class="text-sm mt-2" role="status"></div></form>',
			esc_html__( 'Or sign in without a password: we email you a link.', 'digicommerce' ),
			esc_html__( 'Email', 'digicommerce' ),
			esc_attr( wp_create_nonce( 'digicommerce_magic_link' ) ),
			esc_html__( 'Email me a sign in link', 'digicommerce' )
		);
	}

	/**
	 * Sends a link to the address typed, when it belongs to a customer account. The answer is the same either way.
	 */
	public static function request() {
		// Only visitors ask (the hook is for signed out visitors); a cached page may carry an old nonce, and the limits below hold anyway.
		check_ajax_referer( 'digicommerce_magic_link', 'nonce', false );
		$email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
		if ( ! is_email( $email ) ) {
			wp_send_json_error( array( 'message' => __( 'Enter a valid email address.', 'digicommerce' ) ) );
		}

		// Counted for every address, known or not, so the limits tell nothing about which accounts exist.
		$ip_key = 'digicommerce_magic_ip_' . md5( DigiCommerce_Security::instance()->get_client_ip() );
		$to_key = 'digicommerce_magic_to_' . md5( strtolower( $email ) );
		if ( (int) get_transient( $ip_key ) >= 5 || (int) get_transient( $to_key ) >= 3 ) {
			wp_send_json_error( array( 'message' => __( 'Too many requests. Try again later.', 'digicommerce' ) ) );
		}
		set_transient( $ip_key, (int) get_transient( $ip_key ) + 1, 15 * MINUTE_IN_SECONDS );
		set_transient( $to_key, (int) get_transient( $to_key ) + 1, HOUR_IN_SECONDS );

		$user = get_user_by( 'email', $email );
		if ( $user && self::allowed( $user ) ) {
			$token = bin2hex( random_bytes( 32 ) );
			update_user_meta(
				$user->ID,
				self::META,
				array(
					'hash'    => self::hash( $token ),
					'expires' => time() + self::LIFETIME,
				)
			);
			$account = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
			$url     = add_query_arg(
				array(
					'digicommerce_magic' => $token,
					'u'                  => $user->ID,
				),
				$account ? $account : home_url( '/' )
			);
			DigiCommerce_Checkout::instance()->defer(
				static function () use ( $email, $url ) {
					DigiCommerce_Emails::instance()->send_magic_link( $email, $url );
				}
			);
		}

		wp_send_json_success( array( 'message' => __( 'If an account uses this address, a sign in link is on its way. It works once, for 15 minutes.', 'digicommerce' ) ) );
	}

	/**
	 * Opening the link shows a button, and the button signs in: a mail scanner that opens every link never uses it up.
	 */
	public static function use_link() {
		// phpcs:disable WordPress.Security.NonceVerification -- The token is the proof; the POST also carries a nonce.
		$token   = isset( $_REQUEST['digicommerce_magic'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['digicommerce_magic'] ) ) : '';
		$user_id = isset( $_REQUEST['u'] ) ? absint( $_REQUEST['u'] ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification
		if ( '' === $token ) {
			return;
		}
		$account = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
		$account = $account ? $account : home_url( '/' );
		$invalid = sprintf(
			'%s <a href="%s">%s</a>',
			esc_html__( 'This sign in link is invalid or has expired.', 'digicommerce' ),
			esc_url( $account ),
			esc_html__( 'Ask for a new one', 'digicommerce' )
		);

		$pending = $user_id ? get_user_meta( $user_id, self::META, true ) : array();
		if ( ! is_array( $pending ) || empty( $pending['hash'] ) || time() > (int) $pending['expires'] || ! hash_equals( $pending['hash'], self::hash( $token ) ) ) {
			wp_die( wp_kses_post( $invalid ), esc_html__( 'Sign in', 'digicommerce' ), array( 'response' => 403 ) );
		}

		if ( 'POST' !== ( isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '' ) ) {
			$form = sprintf(
				'<form method="post"><p>%1$s</p><input type="hidden" name="digicommerce_magic" value="%2$s"><input type="hidden" name="u" value="%3$d">%4$s<p><button type="submit" class="button button-primary">%5$s</button></p></form>',
				esc_html__( 'Sign in to your account with this link.', 'digicommerce' ),
				esc_attr( $token ),
				$user_id,
				wp_nonce_field( 'digicommerce_magic_use', '_wpnonce', true, false ),
				esc_html__( 'Sign in', 'digicommerce' )
			);
			wp_die( $form, esc_html__( 'Sign in', 'digicommerce' ), array( 'response' => 200 ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		}

		check_admin_referer( 'digicommerce_magic_use' );

		// Used once: the token is gone before anything else happens.
		delete_user_meta( $user_id, self::META );
		$user = get_userdata( $user_id );
		if ( ! $user || ! self::allowed( $user ) ) {
			wp_die( wp_kses_post( $invalid ), esc_html__( 'Sign in', 'digicommerce' ), array( 'response' => 403 ) );
		}

		wp_set_current_user( $user->ID );
		wp_set_auth_cookie( $user->ID, false, is_ssl() );
		// Sign in logs and other plugins see it as any login.
		do_action( 'wp_login', $user->user_login, $user ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The WordPress login action, fired as any login fires it.
		wp_safe_redirect( $account );
		exit;
	}

	/**
	 * Drops a pending link once the account signed in.
	 *
	 * @param string  $login User login.
	 * @param WP_User $user  User.
	 */
	public static function forget( $login, $user ) {
		delete_user_meta( $user->ID, self::META );
	}

	/**
	 * Only customer accounts: never one that can write on the site, nor one with a second sign in step.
	 *
	 * @param WP_User $user User.
	 * @return bool
	 */
	private static function allowed( $user ) {
		if ( user_can( $user, 'edit_posts' ) ) {
			return false;
		}
		if ( class_exists( 'DigiSecurity_Two_Factor' ) && method_exists( 'DigiSecurity_Two_Factor', 'is_enabled_for' ) && DigiSecurity_Two_Factor::is_enabled_for( $user->ID ) ) {
			return false;
		}

		/**
		 * Whether this account may sign in with a link sent by email.
		 *
		 * @param bool    $allowed Found by DigiCommerce.
		 * @param WP_User $user    Account.
		 */
		return (bool) apply_filters( 'digicommerce_magic_link_allowed', true, $user );
	}

	/**
	 * Hash stored in place of the token.
	 *
	 * @param string $token Token.
	 * @return string
	 */
	private static function hash( $token ) {
		return hash_hmac( 'sha256', $token, wp_salt( 'auth' ) );
	}
}

// On init, once DigiCommerce is built: calling it while it loads would build it twice.
add_action( 'init', array( 'DigiCommerce_Magic_Link', 'init' ), 5 );
