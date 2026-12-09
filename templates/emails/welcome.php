<?php
/**
 * Welcome email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/welcome.php
 *
 * @version 1.0.0
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title>
		<?php
		printf(
			// translators: %s: website
			esc_html__( 'Welcome to %s', 'digicommerce' ),
			esc_html( get_bloginfo( 'name' ) )
		);
		?>
	</title>
	<style type="text/css">
		<?php echo wp_strip_all_tags( DigiCommerce_Emails::instance()->get_styles() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS content needs to remain unescaped for email styling to work properly ?>
	</style>
</head>
<body>
	<div class="container">
		<?php echo wp_kses_post( DigiCommerce_Emails::instance()->get_header() ); ?>

		<div class="content">
			<h2>
				<?php
				printf(
					// translators: %s: Site title.
					esc_html__( 'Welcome to %s', 'digicommerce' ),
					esc_html( get_bloginfo( 'name' ) )
				);
				?>
			</h2>
			
			<p>
				<?php
				printf(
					// translators: %s: Site title.
					esc_html__( 'Thanks for creating an account on %s. Choose your password with the button below, then log in with your email.', 'digicommerce' ),
					esc_html( get_bloginfo( 'name' ) )
				);
				?>
			</p>

			<div class="credentials-box">
				<p><strong><?php esc_html_e( 'Email:', 'digicommerce' ); ?></strong> <?php echo esc_html( $email ); ?></p>
			</div>

			<?php if ( ! empty( $set_password_url ) ) : ?>
				<div class="button-container">
					<a href="<?php echo esc_url( $set_password_url ); ?>" class="button">
						<?php esc_html_e( 'Choose your password', 'digicommerce' ); ?>
					</a>
				</div>
				<p class="important-note">
					<?php esc_html_e( 'This link works for 24 hours. After that, use "Lost your password?" on the login page.', 'digicommerce' ); ?>
				</p>
			<?php endif; ?>

			<div class="button-container">
				<a href="<?php echo esc_url( $login_url ); ?>" class="button">
					<?php esc_html_e( 'Login to Your Account', 'digicommerce' ); ?>
				</a>
			</div>
		</div>

		<?php echo wp_kses_post( DigiCommerce_Emails::instance()->get_footer() ); ?>
	</div>
</body>
</html>