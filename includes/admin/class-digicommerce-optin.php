<?php
/**
 * Email offer of the settings screen, once the shop has a product online.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Offers the emails about a first sale. digihold.me receives the address only when the owner ticks the box and asks.
 */
class DigiCommerce_Optin {
	/**
	 * Signup route of digihold.me.
	 */
	const ENDPOINT = 'https://digihold.me/wp-json/digihold/v1/guide';

	/**
	 * Hooks the AJAX handlers.
	 */
	public static function init() {
		add_action( 'wp_ajax_digicommerce_optin_signup', array( __CLASS__, 'signup' ) );
		add_action( 'wp_ajax_digicommerce_optin_decline', array( __CLASS__, 'decline' ) );
	}

	/**
	 * Prints the card when it's the turn of this plugin.
	 */
	public static function render() {
		// The welcome wizard covers the whole screen, so the card would take its turn unseen.
		if ( ! DigiCommerce()->get_flag( 'wizard_completed' ) || ! DigiCommerce_Offer::shows( static fn() => wp_count_posts( 'digi_product' )->publish > 0 ) ) {
			return;
		}

		wp_enqueue_script( 'digicommerce-optin', DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/optin.js', array(), DIGICOMMERCE_VERSION, true );

		?>
		<section class="digicommerce-optin" aria-labelledby="digicommerce-optin-title" data-digicommerce-optin data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'digicommerce_optin' ) ); ?>" data-error="<?php echo esc_attr( self::unreachable() ); ?>">
			<div class="digicommerce-optin-text">
				<h2 id="digicommerce-optin-title"><?php esc_html_e( 'Want help with your first sale?', 'digicommerce' ); ?></h2>
				<p><?php esc_html_e( "Get 5 short emails over 8 days, each with one step that leads to a first sale. You'll also get the DigiHold newsletter, the new articles of the blog every Friday and one email when a Digi plugin ships a new version.", 'digicommerce' ); ?></p>
			</div>
			<form class="digicommerce-optin-form" novalidate>
				<div class="digicommerce-optin-fields" data-optin-fields>
					<label class="screen-reader-text" for="digicommerce-optin-email"><?php esc_html_e( 'Email address', 'digicommerce' ); ?></label>
					<input type="email" id="digicommerce-optin-email" name="email" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" autocomplete="email">
					<label class="digicommerce-optin-consent"><input type="checkbox" name="consent" value="1"> <span><?php esc_html_e( 'Yes, send these emails to this address', 'digicommerce' ); ?></span></label>
					<div class="digicommerce-optin-actions">
						<button type="submit" class="digicommerce-button" disabled><?php esc_html_e( 'Send me the first email', 'digicommerce' ); ?></button>
						<button type="button" class="digicommerce-link-button" data-optin-decline><?php esc_html_e( 'No thanks', 'digicommerce' ); ?></button>
					</div>
				</div>
				<p class="digicommerce-optin-status" role="status" aria-live="polite" data-optin-status></p>
				<p class="digicommerce-optin-privacy"><?php esc_html_e( 'Only this address and the name of this plugin go to digihold.me, nothing about your site, and every email has a link to stop it.', 'digicommerce' ); ?> <a href="https://digihold.me/privacy-policy/" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Privacy policy', 'digicommerce' ); ?></a></p>
			</form>
		</section>
		<?php
	}

	/**
	 * Sends the address to digihold.me from PHP, with a user agent that names the plugin and not the site.
	 */
	public static function signup() {
		self::check();

		$email = is_email( sanitize_text_field( wp_unslash( $_POST['email'] ?? '' ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in check().
		if ( ! $email ) {
			wp_send_json_error( array( 'message' => __( 'Please check the email address and try again.', 'digicommerce' ) ) );
		}
		if ( empty( $_POST['consent'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in check().
			wp_send_json_error( array( 'message' => self::unreachable() ) );
		}

		$response = wp_remote_post(
			self::ENDPOINT,
			array(
				'timeout'    => 10,
				'user-agent' => 'DigiCommerce/' . DIGICOMMERCE_VERSION,
				'headers'    => array( 'Content-Type' => 'application/json' ),
				'body'       => wp_json_encode(
					array(
						'email'  => $email,
						'guide'  => 'digicommerce-first-sale',
						'source' => 'digicommerce',
					)
				),
			)
		);
		$body     = json_decode( wp_remote_retrieve_body( $response ), true );

		if ( 200 === (int) wp_remote_retrieve_response_code( $response ) && ! empty( $body['ok'] ) ) {
			DigiCommerce_Offer::close();
			wp_send_json_success( array( 'message' => __( 'Done, the first email is on its way, so check your inbox in a few minutes.', 'digicommerce' ) ) );
		}

		$message = isset( $body['message'] ) && is_string( $body['message'] ) && '' !== $body['message'] ? sanitize_text_field( $body['message'] ) : self::unreachable();
		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * "No thanks" closes the offer for good, here and in the other Digi plugins.
	 */
	public static function decline() {
		self::check();
		DigiCommerce_Offer::close();
		wp_send_json_success();
	}

	/**
	 * Stops a request without a valid nonce, or from a user the card doesn't show to.
	 */
	private static function check() {
		check_ajax_referer( 'digicommerce_optin', 'nonce' );
		if ( ! DigiCommerce_Offer::waits() ) {
			wp_send_json_error( null, 403 );
		}
	}

	/**
	 * Message when digihold.me can't be reached.
	 *
	 * @return string
	 */
	private static function unreachable() {
		return __( "The email couldn't be sent, so please try again in a minute.", 'digicommerce' );
	}
}

DigiCommerce_Optin::init();
