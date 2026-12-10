<?php
/**
 * DigiCommerce Success Message Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Success Message Block Class: the title of the thank you page and the line under it.
 */
class DigiCommerce_Success_Message_Block {

	/**
	 * Initialize the block
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the block
	 */
	public static function register_block() {
		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/success-message',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content Block content.
	 * @param WP_Block $block Block instance.
	 * @return string Rendered block.
	 */
	public static function render_block( $attributes, $content, $block ) {
		$current = DigiCommerce_Order_Details_Block::current_order();
		if ( ! $current ) {
			return self::render_expired_session( $attributes );
		}
		list( $order_id, $token, $order_data ) = $current;

		// Texts of the block; the default texts of earlier versions give way to the current ones.
		$title   = $attributes['successTitle'] ?? '';
		$message = $attributes['successMessage'] ?? '';
		if ( 'Thank you for your purchase {name}!' === $title ) {
			$title = '';
		}
		if ( 'View the details of your order below.' === $message ) {
			$message = '';
		}

		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'dc dc-thanks-page digicommerce-success-message' ) );

		ob_start();
		?>
		<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes each attribute. ?>>
			<?php
			DigiCommerce()->get_template(
				'checkout/thanks-head.php',
				array(
					'view'    => DigiCommerce_Order_Details_Block::view( $order_id, $token, $order_data ),
					'title'   => $title,
					'message' => $message,
				)
			);
			?>
		</div>
		<?php
		$output = ob_get_clean();

		// The order details block shows the offer of DigiCommerce Pro under its receipt; without it, the offer follows the title.
		$template = (string) ( $GLOBALS['_wp_current_template_content'] ?? '' );
		if ( false === strpos( $template, 'digicommerce/order-details' ) && ! has_block( 'digicommerce/order-details' ) ) {
			ob_start();
			/** This action is documented in templates/checkout/thanks-details.php */
			do_action( 'digicommerce_payment_success_after_thanks', $order_data );
			$after = trim( (string) ob_get_clean() );
			if ( '' !== $after ) {
				$output .= '<div class="dc dc-thanks-page">' . $after . '</div>';
			}
		}

		return $output;
	}

	/**
	 * Render expired session message
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	private static function render_expired_session( $attributes ) {
		// Get customizable attributes with defaults
		$expired_title       = ! empty( $attributes['expiredTitle'] ) ? $attributes['expiredTitle'] : __( 'Your session has expired', 'digicommerce' );
		$expired_message     = ! empty( $attributes['expiredMessage'] ) && 'Your session has expired. Please log in to view your orders.' !== $attributes['expiredMessage'] ? $attributes['expiredMessage'] : __( 'Log in to your account to see your orders and download their files.', 'digicommerce' );
		$expired_button_text = ! empty( $attributes['expiredButtonText'] ) ? $attributes['expiredButtonText'] : __( 'Go to your account', 'digicommerce' );
		$account_page_id     = DigiCommerce()->get_option( 'account_page_id' );

		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'dc dc-thanks-page digicommerce-success' ) );

		ob_start();
		?>
		<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes each attribute. ?>>
			<div class="dc-expired">
				<h1><?php echo wp_kses_post( $expired_title ); ?></h1>
				<p><?php echo wp_kses_post( $expired_message ); ?></p>
				<?php if ( $account_page_id ) : ?>
					<a class="dc-button" href="<?php echo esc_url( get_permalink( $account_page_id ) ); ?>"><?php echo esc_html( $expired_button_text ); ?></a>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}
}

// Initialize the block
DigiCommerce_Success_Message_Block::init();
