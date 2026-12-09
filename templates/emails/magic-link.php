<?php
/**
 * Sign-in link email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/magic-link.php
 *
 * @version 1.2.0
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php esc_html_e( 'Your sign-in link', 'digicommerce' ); ?></title>
	<style type="text/css">
		<?php echo wp_strip_all_tags( DigiCommerce_Emails::instance()->get_styles() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS content needs to remain unescaped for email styling to work properly ?>
	</style>
</head>
<body>
	<div class="container">
		<?php echo wp_kses_post( DigiCommerce_Emails::instance()->get_header() ); ?>

		<div class="content">
			<h2><?php esc_html_e( 'Your sign-in link', 'digicommerce' ); ?></h2>

			<p>
				<?php
				printf(
					/* translators: %s: site name */
					esc_html__( 'Use the button below to sign in to your account on %s.', 'digicommerce' ),
					esc_html( get_bloginfo( 'name' ) )
				);
				?>
			</p>

			<div class="button-container">
				<a href="<?php echo esc_url( $sign_in_url ); ?>" class="button">
					<?php esc_html_e( 'Sign in', 'digicommerce' ); ?>
				</a>
			</div>

			<div class="security-box">
				<h4><?php esc_html_e( 'Security Notice', 'digicommerce' ); ?></h4>
				<ul>
					<li><?php esc_html_e( 'The link works once, for 15 minutes.', 'digicommerce' ); ?></li>
					<li><?php esc_html_e( 'If you did not ask for it, ignore this email: nobody can sign in without opening it.', 'digicommerce' ); ?></li>
					<li><?php esc_html_e( 'Never share this link with anyone.', 'digicommerce' ); ?></li>
				</ul>
			</div>
		</div>

		<?php echo wp_kses_post( DigiCommerce_Emails::instance()->get_footer() ); ?>
	</div>
</body>
</html>
