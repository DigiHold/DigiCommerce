<?php
/**
 * Password reset email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/password-reset.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$emails  = DigiCommerce_Emails::instance();
$heading = __( 'Reset your password', 'digicommerce' );
/* translators: %1$s: username, %2$s: site name */
$intro = sprintf( __( 'Someone asked to reset the password of the account %1$s on %2$s.', 'digicommerce' ), $user_login, get_bloginfo( 'name' ) );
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
	echo wp_kses_post( $emails->spacer( 28 ) . $emails->button( $reset_url, __( 'Choose a new password', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->spacer( 12 ) );
	echo wp_kses_post( $emails->note( __( 'The link works for 1 hour. If you didn\'t ask for it, ignore this email and your password stays the same.', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->note( __( 'If the button doesn\'t work, copy this link into your browser:', 'digicommerce' ) ) );
	?>
	<p class="dc-email-break" style="margin:4px 0 0;font-size:13px;line-height:1.5;color:<?php echo esc_attr( $emails->colors()['muted'] ); ?>;"><?php echo esc_html( $reset_url ); ?></p>
	<?php echo wp_kses_post( $emails->end() ); ?>
</body>
</html>
