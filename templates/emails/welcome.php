<?php
/**
 * Welcome email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/welcome.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$emails = DigiCommerce_Emails::instance();
/* translators: %s: site name */
$heading = sprintf( __( 'Welcome to %s', 'digicommerce' ), get_bloginfo( 'name' ) );
/* translators: %s: site name */
$intro = sprintf( __( 'Thanks for creating an account on %s. Choose your password with the button below, then log in with your email.', 'digicommerce' ), get_bloginfo( 'name' ) );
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
	echo wp_kses_post( $emails->spacer( 28 ) . $emails->details( array( array( __( 'Email', 'digicommerce' ), $email ) ) ) );

	if ( ! empty( $set_password_url ) ) {
		echo wp_kses_post( $emails->spacer( 20 ) . $emails->button( $set_password_url, __( 'Choose your password', 'digicommerce' ) ) );
		echo wp_kses_post( $emails->spacer( 12 ) );
		echo wp_kses_post( $emails->note( __( 'This link works for 24 hours. After that, use "Lost your password?" on the login page.', 'digicommerce' ) ) );
		if ( ! empty( $login_url ) ) {
			echo '<p style="margin:16px 0 0;font-size:15px;">' . wp_kses_post( $emails->link( $login_url, __( 'Sign in to your account', 'digicommerce' ) ) ) . '</p>';
		}
	} elseif ( ! empty( $login_url ) ) {
		echo wp_kses_post( $emails->spacer( 20 ) . $emails->button( $login_url, __( 'Sign in to your account', 'digicommerce' ) ) );
	}

	echo wp_kses_post( $emails->end() );
	?>
</body>
</html>
