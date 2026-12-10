<?php
/**
 * Order refunded email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/order-refunded.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$order = DigiCommerce_Orders::instance()->get_order( $order_id ); // phpcs:ignore
if ( ! $order ) {
	return;
}

$emails     = DigiCommerce_Emails::instance();
$first_name = $order['billing_details']['first_name'] ?? '';
$order_date = date_i18n( get_option( 'date_format' ), strtotime( $order['date_created'] ) );

$heading = __( 'Order refunded', 'digicommerce' );
if ( '' !== $first_name ) {
	/* translators: %1$s: customer first name, %2$s: order number, %3$s: order date */
	$intro = sprintf( __( 'Hi %1$s, we refunded your order %2$s, placed on %3$s.', 'digicommerce' ), $first_name, $order['order_number'], $order_date );
} else {
	/* translators: %1$s: order number, %2$s: order date */
	$intro = sprintf( __( 'We refunded your order %1$s, placed on %2$s.', 'digicommerce' ), $order['order_number'], $order_date );
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="x-apple-disable-message-reformatting">
	<meta name="color-scheme" content="light">
	<meta name="supported-color-schemes" content="light">
	<title><?php echo esc_html( $heading ); ?></title>
	<style type="text/css">
		<?php echo wp_strip_all_tags( $emails->get_styles() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS content needs to remain unescaped for email styling to work properly ?>
	</style>
</head>
<body style="margin:0;padding:0;background-color:#ffffff;">
	<?php
	echo wp_kses_post( $emails->start( $intro ) );
	echo wp_kses_post( $emails->title( $heading, $intro ) );
	echo wp_kses_post( $emails->paragraph( __( 'The money goes back to the payment method of the order within a few business days. If it takes longer, ask your bank.', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->order_receipt( $order, $emails->status_label( 'refunded' ), __( 'Total refunded', 'digicommerce' ), false, false ) );
	echo wp_kses_post( $emails->order_billing( $order ) );
	echo wp_kses_post( $emails->end() );
	?>
</body>
</html>
