<?php
/**
 * Notice that asks for a review on WordPress.org, a week after activation.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * DigiCommerce review notice.
 */
class DigiCommerce_Review_Notice {
	/**
	 * Instance of this class.
	 *
	 * @var null
	 */
	private static $instance = null;

	/**
	 * Constructor
	 */
	private function __construct() {
		// Print the notice.
		add_action( 'admin_notices', array( $this, 'maybe_show_review_notice' ) );

		// Hide it for 30 days or for good.
		add_action( 'wp_ajax_digicommerce_dismiss_review_notice', array( $this, 'ajax_dismiss_review_notice' ) );

		// Its script, only where it shows.
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_scripts' ) );

		// Start counting the week on the first load.
		if ( ! get_option( 'digicommerce_activation_timestamp' ) ) {
			update_option( 'digicommerce_activation_timestamp', time() );
		}
	}

	/**
	 * Get the instance of this class.
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Whether the notice shows on this screen: to a site owner, a week after activation, outside the lists of posts and terms, until dismissed.
	 *
	 * @return bool
	 */
	private function should_show() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		$screen = get_current_screen();
		if ( $screen && 0 === strpos( $screen->base, 'edit' ) ) {
			return false;
		}

		if ( get_option( 'digicommerce_review_notice_dismissed' ) || get_transient( 'digicommerce_review_notice_dismissed_temporarily' ) ) {
			return false;
		}

		$activation_timestamp = get_option( 'digicommerce_activation_timestamp' );
		if ( empty( $activation_timestamp ) ) {
			update_option( 'digicommerce_activation_timestamp', time() );
			return false;
		}

		return ( time() - (int) $activation_timestamp ) >= 7 * DAY_IN_SECONDS;
	}

	/**
	 * Print the notice: one sentence, a link to the review form and two text buttons.
	 */
	public function maybe_show_review_notice() {
		if ( ! $this->should_show() ) {
			return;
		}
		?>
		<div class="notice digicommerce-review-notice">
			<p>
				<span><?php esc_html_e( 'A short review of DigiCommerce on WordPress.org helps other store owners find it.', 'digicommerce' ); ?></span>
				<span class="digicommerce-review-actions">
					<a href="https://wordpress.org/support/plugin/digicommerce/reviews/#new-post" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Leave a review', 'digicommerce' ); ?><span class="screen-reader-text"> <?php esc_html_e( '(opens in a new tab)', 'digicommerce' ); ?></span></a>
					<button type="button" class="button-link digicommerce-dismiss-review-notice"><?php esc_html_e( 'Maybe later', 'digicommerce' ); ?></button>
					<button type="button" class="button-link digicommerce-dismiss-review-notice" data-permanent="true"><?php esc_html_e( 'Already done', 'digicommerce' ); ?></button>
				</span>
			</p>
		</div>
		<?php
	}

	/**
	 * Script of the two text buttons and the few lines that space them, only where the notice shows.
	 */
	public function enqueue_admin_scripts() {
		if ( ! $this->should_show() ) {
			return;
		}

		wp_register_style( 'digicommerce-review-notice', false, array(), DIGICOMMERCE_VERSION );
		wp_enqueue_style( 'digicommerce-review-notice' );
		wp_add_inline_style( 'digicommerce-review-notice', '.digicommerce-review-notice p{display:flex;flex-wrap:wrap;align-items:baseline;gap:4px 16px}.digicommerce-review-actions{display:inline-flex;flex-wrap:wrap;align-items:baseline;gap:16px}.digicommerce-review-notice .button-link{color:#646970}.digicommerce-review-notice .button-link:hover,.digicommerce-review-notice .button-link:focus{color:#1d2327}' );

		wp_enqueue_script(
			'digicommerce-review-notice-js',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/review-notice.js',
			array(),
			DIGICOMMERCE_VERSION,
			true
		);

		wp_localize_script(
			'digicommerce-review-notice-js',
			'digicommerceReviewVars',
			array(
				'ajaxurl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'digicommerce_dismiss_review' ),
			)
		);
	}

	/**
	 * Handle AJAX dismiss review notice
	 */
	public function ajax_dismiss_review_notice() {
		// Verify the nonce.
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), 'digicommerce_dismiss_review' ) ) {
			wp_send_json_error( 'Invalid nonce' );
		}

		// Only a site owner sees the notice, so only a site owner hides it for the whole site.
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( 'Not allowed', 403 );
		}

		$permanent = isset( $_POST['permanent'] ) && 'true' === $_POST['permanent'];

		if ( $permanent ) {
			update_option( 'digicommerce_review_notice_dismissed', true );
		} else {
			// Remind again after 30 days.
			set_transient( 'digicommerce_review_notice_dismissed_temporarily', true, 30 * DAY_IN_SECONDS );
		}

		wp_send_json_success();
	}
}

// Start the notice.
DigiCommerce_Review_Notice::instance();