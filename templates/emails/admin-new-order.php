<?php
/**
 * Admin new order notification email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/admin-new-order.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$emails = DigiCommerce_Emails::instance();
$data   = $order_data['billing_details'] ?? array();
$name   = trim( ( $data['first_name'] ?? '' ) . ' ' . ( $data['last_name'] ?? '' ) );

$payment_methods = array(
	'stripe' => __( 'Card', 'digicommerce' ),
	'paypal' => 'PayPal',
);
$payment_method  = $payment_methods[ $order_data['payment_method'] ] ?? ucfirst( (string) $order_data['payment_method'] );

// The customer's profile, when the account still exists.
$profile_url = ( ! empty( $order_data['user_id'] ) && get_user_by( 'id', $order_data['user_id'] ) ) ? add_query_arg(
	array(
		'user_id' => $order_data['user_id'],
		'action'  => 'edit',
	),
	admin_url( 'user-edit.php' )
) : '';

// License keys made by this order.
$order_licenses = array();
if ( class_exists( 'DigiCommerce_Pro_License' ) ) {
	$licenses       = DigiCommerce_Pro_License::instance()->get_user_licenses(
		$order_data['user_id'],
		array(
			'status'  => array( 'active', 'expired' ),
			'orderby' => 'date_created',
			'order'   => 'DESC',
		)
	);
	$order_licenses = array_filter(
		(array) $licenses,
		function ( $license ) use ( $order_id ) {
			return (int) $license['order_id'] === (int) $order_id;
		}
	);
}

$edit_url = add_query_arg(
	array(
		'action' => 'edit',
		'id'     => $order_data['id'],
	),
	admin_url( 'admin.php?page=digi-orders' )
);

/* translators: %s: order number */
$heading = sprintf( __( 'New order %s', 'digicommerce' ), $order_data['order_number'] );
/* translators: %1$s: customer name, %2$s: order date */
$intro = sprintf( __( '%1$s placed this order on %2$s.', 'digicommerce' ), '' !== $name ? $name : $data['email'], date_i18n( get_option( 'date_format' ), strtotime( $order_data['date_created'] ) ) );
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

	if ( DigiCommerce_Orders::instance()->get_order( $order_id ) ) {
		echo wp_kses_post( $emails->spacer( 24 ) . $emails->button( $edit_url, __( 'Open the order', 'digicommerce' ) ) );
	}

	echo wp_kses_post( $emails->order_receipt( $order_data, $emails->status_label( $order_data['status'] ), __( 'Total', 'digicommerce' ), true ) );

	echo wp_kses_post( $emails->heading( __( 'Customer', 'digicommerce' ) ) );
	echo wp_kses_post(
		$emails->details(
			array(
				array( __( 'Email', 'digicommerce' ), $data['email'] ?? '', ! empty( $data['email'] ) ? 'mailto:' . $data['email'] : '' ),
				array( __( 'Phone', 'digicommerce' ), $data['phone'] ?? '' ),
				array( __( 'Payment method', 'digicommerce' ), $payment_method ),
				array( __( 'Account', 'digicommerce' ), $profile_url ? __( 'View the profile', 'digicommerce' ) : '', $profile_url ),
			)
		)
	);

	if ( $order_licenses ) {
		echo wp_kses_post( $emails->heading( _n( 'License key', 'License keys', count( $order_licenses ), 'digicommerce' ) ) );
		foreach ( $order_licenses as $license ) {
			echo wp_kses_post( $emails->subheading( $license['product_name'] ) );
			echo wp_kses_post( $emails->code( $license['license_key'] ) );
		}
	}

	echo wp_kses_post( $emails->order_billing( $order_data, false, false ) );

	echo wp_kses_post( $emails->end() );
	?>
</body>
</html>
