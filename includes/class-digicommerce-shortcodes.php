<?php
defined( 'ABSPATH' ) || exit;

/**
 * Manages all shortcodes for the plugin
 */
class DigiCommerce_Shortcodes {
	/**
	 * The single instance of the class
	 *
	 * @var DigiCommerce_Shortcodes|null
	 */
	private static $instance = null;

	/**
	 * Get the instance of the class
	 *
	 * @return DigiCommerce_Shortcodes
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize the class
	 */
	public function __construct() {
		add_shortcode( 'digicommerce_account', array( $this, 'render_account' ) );
		add_shortcode( 'digicommerce_reset_password', array( $this, 'render_reset_password' ) );
		add_shortcode( 'digicommerce_checkout', array( $this, 'render_checkout' ) );
		add_shortcode( 'digicommerce_payment_success', array( $this, 'render_payment_success' ) );
		add_action( 'template_redirect', array( $this, 'redirect_reset_page' ) );
	}

	/**
	 * Clean shortcode output from wpautop artifacts
	 *
	 * @param string $output The output to clean.
	 * @return string
	 */
	private function clean_shortcode_output( $output ) {
		// Remove empty paragraphs
		$output = preg_replace( '/<p[^>]*>[\s|&nbsp;]*<\/p>/', '', $output );
		
		// Remove <br /> tags at the beginning and end of block elements
		$output = preg_replace( '/<(div|section|article|aside|nav|form|table|thead|tbody|tfoot|tr|td|th)([^>]*)>\s*<br\s*\/?>/i', '<$1$2>', $output );
		$output = preg_replace( '/<br\s*\/?>\s*<\/(div|section|article|aside|nav|form|table|thead|tbody|tfoot|tr|td|th)>/i', '</$1>', $output );
		
		// Remove <p> tags wrapping block-level elements
		$output = preg_replace( '/<p[^>]*>\s*(<(?:div|section|article|aside|nav|form|table|ul|ol|h[1-6])[^>]*>)/i', '$1', $output );
		$output = preg_replace( '/(<\/(?:div|section|article|aside|nav|form|table|ul|ol|h[1-6])>)\s*<\/p>/i', '$1', $output );
		
		// Remove unnecessary line breaks after opening tags and before closing tags
		$output = preg_replace( '/>\s*<br\s*\/?>\s*</i', '><', $output );
		
		// Clean up multiple consecutive <br> tags
		$output = preg_replace( '/(<br\s*\/?>[\s]*){2,}/i', '<br />', $output );
		
		// Remove <p> and </p> tags that wrap shortcode content incorrectly
		$output = preg_replace( '/<p>(?=<(?:div|section|article|aside|nav|form|table|ul|ol|h[1-6]))/i', '', $output );
		$output = preg_replace( '/(<\/(?:div|section|article|aside|nav|form|table|ul|ol|h[1-6])>)<\/p>/i', '$1', $output );
		
		// Remove empty <p> tags with only whitespace or <br> tags
		$output = preg_replace( '/<p[^>]*>(\s|<br\s*\/?>)*<\/p>/i', '', $output );
		
		// Remove <br> tags immediately after block opening tags
		$output = preg_replace( '/(<(?:h[1-6]|p|div|section|article|li|td|th)[^>]*>)\s*<br\s*\/?>/i', '$1', $output );
		
		// Remove <br> tags immediately before block closing tags
		$output = preg_replace( '/<br\s*\/?>\s*(<\/(?:h[1-6]|p|div|section|article|li|td|th)>)/i', '$1', $output );
		
		return $output;
	}

	/**
	 * Render account page
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_account( $atts ) {
		ob_start();

		if ( is_user_logged_in() ) {
			$args = array(
				'user'         => wp_get_current_user(),
				'billing_info' => DigiCommerce()->get_billing_info(),
			);

			DigiCommerce()->get_template( 'account/my-account.php', $args );
		} else {
			$args = array(
				'recaptcha_enabled'  => ! empty( DigiCommerce()->get_option( 'recaptcha_site_key' ) ),
				'recaptcha_site_key' => DigiCommerce()->get_option( 'recaptcha_site_key' ),
				'register_text'      => DigiCommerce()->get_option( 'register_text' ),
				'login_text'         => DigiCommerce()->get_option( 'login_text' ),
			);

			// The password was right and the account has a two factor login: its code comes next.
			$args['step'] = DigiCommerce_Security::code_step( wp_unslash( $_GET ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the form, the token is signed and checked when it is sent.
			if ( $args['step'] ) {
				$args['setup'] = DigiCommerce_Security::setup_step( $args['step'] );
			}
			DigiCommerce()->get_template( $args['step'] ? 'account/form-code.php' : 'account/form-login.php', $args );
		}

		$output = ob_get_clean();
		
		// Clean the output from wpautop artifacts
		$output = $this->clean_shortcode_output( $output );
		
		return $output;
	}

	/**
	 * Sends signed in customers home from the reset password page, before the theme prints anything.
	 */
	public function redirect_reset_page() {
		$page = (int) DigiCommerce()->get_option( 'reset_password_page_id' );
		if ( $page && is_page( $page ) && is_user_logged_in() && ! current_user_can( 'manage_options' ) ) {
			wp_safe_redirect( home_url() );
			exit;
		}
	}

	/**
	 * Render reset password page
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_reset_password( $atts ) {
		// Allow backend editing for users with the necessary capabilities
		if ( is_admin() && current_user_can( 'edit_pages' ) ) {
			return ''; // Allow WordPress to handle the page editing.
		}

		// Display message for logged-in admin users on the frontend
		if ( is_user_logged_in() && ! is_admin() && ! wp_doing_ajax() && current_user_can( 'manage_options' ) ) {
			ob_start();
			?>
			<div class="digicommerce-reset-password-notice">
				<div class="digicommerce-notice-content">
					<?php esc_html_e( 'You cannot see the password reset form because you are already logged in', 'digicommerce' ); ?>
				</div>
			</div>
			<?php
			$output = ob_get_clean();
			$output = $this->clean_shortcode_output( $output );
			return $output;
		}

		// Signed in customers were sent home by redirect_reset_page(), before any output.
		if ( is_user_logged_in() && ! is_admin() && ! wp_doing_ajax() ) {
			return '';
		}

		ob_start();

		$login = isset( $_GET['login'] ) ? sanitize_user( wp_unslash( $_GET['login'] ) ) : ''; // phpcs:ignore
		$key   = isset( $_GET['key'] ) ? sanitize_text_field( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore

		// Verify reset key
		$user         = check_password_reset_key( $key, $login );
		$is_valid_key = ! is_wp_error( $user );

		$args = array(
			'login'              => $login,
			'key'                => $key,
			'is_valid_key'       => $is_valid_key,
			'recaptcha_enabled'  => ! empty( DigiCommerce()->get_option( 'recaptcha_site_key' ) ),
			'recaptcha_site_key' => DigiCommerce()->get_option( 'recaptcha_site_key' ),
		);

		DigiCommerce()->get_template( 'account/form-reset-password.php', $args );

		$output = ob_get_clean();
		
		// Clean the output from wpautop artifacts
		$output = $this->clean_shortcode_output( $output );
		
		return $output;
	}

	/**
	 * Render checkout page
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_checkout( $atts ) {
		ob_start();

		// Get user data if logged in
		$user_data = array();
		if ( is_user_logged_in() ) {
			$user_data = DigiCommerce()->get_billing_info();
		} else {
			$user_data = DigiCommerce_Checkout::instance()->abandoned_prefill();
		}

		$args = array(
			'user_data' => $user_data,
		);

		DigiCommerce()->get_template( 'checkout/form-checkout.php', $args );

		$output = ob_get_clean();
		
		// Clean the output from wpautop artifacts
		$output = $this->clean_shortcode_output( $output );
		
		return $output;
	}

	/**
	 * Render payment success page
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function render_payment_success( $atts ) {
		ob_start();

		// Get order ID and token from URL
		$order_id = isset( $_GET['order_id'] ) ? absint( $_GET['order_id'] ) : 0; // phpcs:ignore
		$token    = isset( $_GET['token'] ) ? sanitize_text_field( wp_unslash( $_GET['token'] ) ) : ''; // phpcs:ignore

		// Verify nonce
		$nonce_valid = false;
		if ( isset( $_GET['payment_nonce'] ) && wp_verify_nonce( sanitize_key( wp_unslash( $_GET['payment_nonce'] ) ), 'digicommerce_payment_' . $order_id ) ) { // phpcs:ignore
			$nonce_valid = true;
		}

		// Modify token_valid check to include nonce validation
		$token_valid = $nonce_valid && DigiCommerce_Orders::instance()->verify_order_token( $order_id, $token );

		// Get the order data if order_id and token exist
		$order_data = ( $order_id && $token && $token_valid ) ? DigiCommerce_Orders::instance()->get_order( $order_id ) : array();

		// Prepare arguments for the template
		$args = array(
			'order_id'        => $order_id,
			'token'           => $token,
			'token_valid'     => $token_valid,
			'order_data'      => $order_data,
			'billing_info'    => DigiCommerce()->get_billing_info( $order_data['user_id'] ?? 0 ),
			'billing_details' => $order_data['billing_details'] ?? array(),
		);

		DigiCommerce()->get_template( 'checkout/payment-success.php', $args );

		$output = ob_get_clean();
		
		// Clean the output from wpautop artifacts
		$output = $this->clean_shortcode_output( $output );
		
		return $output;
	}
}

// Initialize the shortcodes
DigiCommerce_Shortcodes::instance();