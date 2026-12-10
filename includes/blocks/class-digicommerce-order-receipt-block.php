<?php
/**
 * DigiCommerce Order Receipt Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order Receipt Block Class: the invoice of the thank you page, who is billed and who sells, with its PDF.
 */
class DigiCommerce_Order_Receipt_Block {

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
		// Register using block.json from assets/blocks folder
		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/order-receipt',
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
			return '';
		}
		list( $order_id, $token, $order_data ) = $current;

		// Get wrapper attributes with all the styling supports
		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'dc' ) );

		ob_start();
		?>
		<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes each attribute. ?>>
			<?php
			DigiCommerce()->get_template(
				'checkout/thanks-billing.php',
				array(
					'order_id'   => $order_id,
					'token'      => $token,
					'order_data' => $order_data,
					'view'       => DigiCommerce_Order_Details_Block::view( $order_id, $token, $order_data ),
				)
			);
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Scripts of the thank you page: the PDF of the invoice and the Copy buttons of the license keys.
	 */
	public static function enqueue_scripts() {
		if ( wp_script_is( 'digicommerce-thanks', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script( 'digicommerce-thanks', DIGICOMMERCE_PLUGIN_URL . 'assets/js/front/thanks.js', array(), DIGICOMMERCE_VERSION, true );

		if ( wp_script_is( 'digicommerce-pdf-generator', 'enqueued' ) ) {
			return;
		}
		wp_enqueue_script( 'html2canvas', DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/html2canvas.js', array(), '1.4.1', true );
		wp_enqueue_script( 'jspdf', DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/jspdf.js', array(), '3.0.1', true );
		wp_enqueue_script( 'digicommerce-pdf-generator', DIGICOMMERCE_PLUGIN_URL . 'assets/js/front/pdf-generator.js', array( 'html2canvas', 'jspdf' ), DIGICOMMERCE_VERSION, true );
		wp_localize_script(
			'digicommerce-pdf-generator',
			'digicommercePDF',
			array(
				'i18n' => array(
					'invoice'           => esc_html__( 'invoice', 'digicommerce' ),
					'allRightsReserved' => str_replace(
						array( '{year}', '{site}' ),
						array( gmdate( 'Y' ), esc_html( get_bloginfo( 'name' ) ) ),
						wp_kses_post( DigiCommerce()->get_option( 'invoices_footer', esc_html__( 'Copyright © {year} {site} All rights reserved.', 'digicommerce' ) ) )
					),
					'generating'        => esc_html__( 'Generating PDF...', 'digicommerce' ),
					'errorMessage'      => esc_html__( 'Failed to generate PDF. Please try again.', 'digicommerce' ),
				),
			)
		);
	}
}

// Initialize the block
DigiCommerce_Order_Receipt_Block::init();
