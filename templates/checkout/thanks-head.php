<?php
/**
 * Thank you page: the title and the line under it.
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/thanks-head.php
 *
 * @var array  $view    From DigiCommerce_Order_Details_Block::view().
 * @var string $title   Title, with {name}, {number}, {date} and {email} replaced. Empty for the default.
 * @var string $message Line under the title, with the same placeholders. Empty for the default.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$title   = isset( $title ) && '' !== trim( (string) $title ) ? $title : ( $view['total'] > 0 ? __( 'Payment received', 'digicommerce' ) : __( 'Order confirmed', 'digicommerce' ) );
$message = isset( $message ) && '' !== trim( (string) $message ) ? $message : '';
if ( '' === $message ) {
	/* translators: 1: order number, 2: order date */
	$message = sprintf( __( 'Order %1$s of %2$s.', 'digicommerce' ), '{number}', '{date}' );
	if ( DigiCommerce()->get_option( 'email_order_confirmation' ) && '' !== $view['email'] ) {
		/* translators: %s: email address of the buyer */
		$message .= ' ' . sprintf( __( 'The receipt and the download links also went to %s.', 'digicommerce' ), '{email}' );
	}
}

$replace = array(
	'{name}'   => esc_html( $view['first_name'] ),
	'{number}' => esc_html( $view['number'] ),
	'{date}'   => esc_html( $view['date'] ),
	'{email}'  => esc_html( $view['email'] ),
);
?>
<div class="dc-checkout-head">
	<h1><?php echo wp_kses_post( strtr( $title, $replace ) ); ?></h1>
	<p><?php echo wp_kses_post( strtr( $message, $replace ) ); ?></p>
</div>
