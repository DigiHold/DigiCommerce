<?php
/**
 * Success page template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/payment-success.php
 *
 * @var int    $order_id        Order ID.
 * @var string $token           Order token of the link.
 * @var bool   $token_valid     Whether the link opens the order.
 * @var array  $order_data      Order, empty when the link does not open it.
 * @var array  $billing_info    Billing details of the account of the buyer.
 * @var array  $billing_details Billing details of the order.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

if ( ! empty( $order_data ) && class_exists( 'DigiCommerce_Order_Details_Block' ) ) :
	$view = DigiCommerce_Order_Details_Block::view( $order_id, $token, $order_data );
	$args = array(
		'order_id'   => $order_id,
		'token'      => $token,
		'order_data' => $order_data,
		'view'       => $view,
	);
	?>
	<div class="dc dc-thanks-page digicommerce-success">
		<?php DigiCommerce()->get_template( 'checkout/thanks-head.php', $args ); ?>
		<div class="dc-thanks">
			<?php DigiCommerce()->get_template( 'checkout/thanks-details.php', $args ); ?>
			<?php DigiCommerce()->get_template( 'checkout/thanks-billing.php', $args ); ?>
		</div>
	</div>
	<?php
else :
	$account_page_id = DigiCommerce()->get_option( 'account_page_id' );
	?>
	<div class="dc dc-thanks-page digicommerce-success">
		<div class="dc-expired">
			<h1><?php esc_html_e( 'Your session has expired', 'digicommerce' ); ?></h1>
			<p><?php esc_html_e( 'Log in to your account to see your orders and download their files.', 'digicommerce' ); ?></p>
			<?php if ( $account_page_id ) : ?>
				<a class="dc-button" href="<?php echo esc_url( get_permalink( $account_page_id ) ); ?>"><?php esc_html_e( 'Go to your account', 'digicommerce' ); ?></a>
			<?php endif; ?>
		</div>
	</div>
	<?php
endif;
