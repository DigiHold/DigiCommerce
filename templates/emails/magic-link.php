<?php
/**
 * Sign in link email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/magic-link.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$emails  = DigiCommerce_Emails::instance();
$heading = __( 'Your sign in link', 'digicommerce' );
/* translators: %s: site name */
$intro = sprintf( __( 'Use the button below to sign in to your account on %s.', 'digicommerce' ), get_bloginfo( 'name' ) );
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
	echo wp_kses_post( $emails->spacer( 28 ) . $emails->button( $sign_in_url, __( 'Sign in', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->spacer( 12 ) );
	echo wp_kses_post( $emails->note( __( 'The link works once, for 15 minutes.', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->note( __( 'If you didn\'t ask for it, you can ignore this email. Nobody can sign in without opening the link.', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->note( __( 'Never share this link with anyone.', 'digicommerce' ) ) );
	echo wp_kses_post( $emails->end() );
	?>
</body>
</html>
