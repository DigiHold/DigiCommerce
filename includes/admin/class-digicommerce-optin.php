<?php
/**
 * Email offer: on the last screen of the setup wizard, then on the settings screen until a signup or a second "No thanks".
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Offers the emails about a first sale. digihold.me receives the address only when the owner ticks the box and asks.
 */
class DigiCommerce_Optin {
	/**
	 * State of the offer: absent before the wizard ends, 'shown' once it reaches its last screen, 'declined' after
	 * "No thanks" on the wizard, 'closed' for good after a signup or "No thanks" on the settings screen.
	 */
	const OPTION = 'digicommerce_optin';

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
	 * Whether the card of a place shows: the wizard before it ends, the settings once the wizard card was shown.
	 *
	 * @param string $place 'wizard' or 'settings'.
	 * @return bool
	 */
	public static function shows( $place ) {
		if ( defined( 'DIGICOMMERCE_PRO_VERSION' ) || ! current_user_can( 'manage_options' ) ) {
			return false;
		}
		$state = get_option( self::OPTION, '' );
		return 'wizard' === $place ? '' === $state : in_array( $state, array( 'shown', 'declined' ), true );
	}

	/**
	 * Records that the wizard reached its last screen, so the settings screen keeps the offer if the card goes unanswered.
	 * Called when the business step saves: the only way to that screen, and the step that ends the wizard.
	 */
	public static function mark_shown() {
		if ( self::shows( 'wizard' ) ) {
			update_option( self::OPTION, 'shown', false );
		}
	}

	/**
	 * Prints the card of a place, when it shows.
	 *
	 * @param string $place 'wizard' or 'settings'.
	 */
	public static function render( $place ) {
		if ( ! self::shows( $place ) ) {
			return;
		}

		wp_enqueue_script( 'digicommerce-optin', DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/optin.js', array(), DIGICOMMERCE_VERSION, true );

		$id = 'digicommerce-optin-' . $place;
		?>
		<section class="digicommerce-optin" aria-labelledby="<?php echo esc_attr( $id ); ?>-title" data-digicommerce-optin data-place="<?php echo esc_attr( $place ); ?>" data-ajax="<?php echo esc_url( admin_url( 'admin-ajax.php' ) ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( 'digicommerce_optin' ) ); ?>" data-error="<?php echo esc_attr( self::unreachable() ); ?>">
			<div class="digicommerce-optin-text">
				<?php printf( '<%1$s id="%2$s-title">%3$s</%1$s>', 'wizard' === $place ? 'h3' : 'h2', esc_attr( $id ), esc_html__( 'Want help with your first sale?', 'digicommerce' ) ); ?>
				<p><?php esc_html_e( "Get 5 short emails over 8 days, each with one step that leads to a first sale. You'll also get the DigiHold newsletter, the new articles of the blog every Friday and one email when a Digi plugin ships a new version.", 'digicommerce' ); ?></p>
			</div>
			<form class="digicommerce-optin-form" novalidate>
				<div class="digicommerce-optin-fields" data-optin-fields>
					<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-email"><?php esc_html_e( 'Email address', 'digicommerce' ); ?></label>
					<input type="email" id="<?php echo esc_attr( $id ); ?>-email" name="email" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" autocomplete="email">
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
			update_option( self::OPTION, 'closed', false );
			wp_send_json_success( array( 'message' => __( 'Done, the first email is on its way, so check your inbox in a few minutes.', 'digicommerce' ) ) );
		}

		$message = isset( $body['message'] ) && is_string( $body['message'] ) && '' !== $body['message'] ? sanitize_text_field( $body['message'] ) : self::unreachable();
		wp_send_json_error( array( 'message' => $message ) );
	}

	/**
	 * "No thanks" on the wizard leaves the offer to the settings screen, "No thanks" there closes it.
	 */
	public static function decline() {
		self::check();
		$place = isset( $_POST['place'] ) ? sanitize_key( wp_unslash( $_POST['place'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked in check().
		update_option( self::OPTION, 'wizard' === $place ? 'declined' : 'closed', false );
		wp_send_json_success();
	}

	/**
	 * Stops a request without a valid nonce, from a user who can't manage options, with Pro active or once the offer is closed.
	 */
	private static function check() {
		check_ajax_referer( 'digicommerce_optin', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) || defined( 'DIGICOMMERCE_PRO_VERSION' ) || 'closed' === get_option( self::OPTION ) ) {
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
