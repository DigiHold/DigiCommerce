<?php
/**
 * Code form template: the second step of a two factor login, once the password was right
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/form-code.php
 *
 * @version 1.4.3
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Values of the password step, carried to the form.
$redirect_to = isset( $_GET['redirect_to'] ) ? wp_validate_redirect( esc_url_raw( wp_unslash( $_GET['redirect_to'] ) ), '' ) : '';
$remember    = ! empty( $_GET['rememberme'] );
// phpcs:enable WordPress.Security.NonceVerification.Recommended

$custom_logo_id = get_theme_mod( 'custom_logo' );
?>

<div class="dc">
	<div class="dc-auth is-centered">
		<!-- The logo of the site, or its name -->
		<p class="dc-auth-logo">
			<?php
			if ( $custom_logo_id ) {
				echo wp_get_attachment_image(
					$custom_logo_id,
					'full',
					false,
					array(
						'loading' => 'eager',
						'alt'     => get_bloginfo( 'name' ),
					)
				);
			} else {
				echo '<span>' . esc_html( get_bloginfo( 'name' ) ) . '</span>';
			}
			?>
		</p>

		<form id="digicommerce-code-form" method="post">
			<input type="hidden" name="<?php echo esc_attr( $step['token_field'] ); ?>" value="<?php echo esc_attr( $step['token'] ); ?>">
			<input type="hidden" name="redirect_to" value="<?php echo esc_url( $redirect_to ); ?>">
			<?php if ( $remember ) : ?>
				<input type="hidden" name="remember" value="on">
			<?php endif; ?>

			<div class="dc-auth-head">
				<h1><?php esc_html_e( 'Enter your code', 'digicommerce' ); ?></h1>
				<?php if ( ! $setup ) : ?>
					<p><?php esc_html_e( 'Type the 6 digit code from your authenticator app or your email, or one of your backup codes.', 'digicommerce' ); ?></p>
				<?php endif; ?>
			</div>

			<?php if ( $setup ) : ?>
				<div class="dc-auth-setup"><?php echo $setup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by the template of DigiTools. ?></div>
			<?php endif; ?>

			<div id="login-message" class="dc-note" role="alert" hidden></div>

			<div class="dc-field">
				<label for="login_code"><?php esc_html_e( 'Authentication code', 'digicommerce' ); ?></label>
				<input type="text" id="login_code" name="<?php echo esc_attr( $step['code_field'] ); ?>" inputmode="numeric" autocomplete="one-time-code" autocapitalize="off" autofocus required>
			</div>

			<button type="submit" class="dc-button is-block"><span class="text"><?php esc_html_e( 'Log in', 'digicommerce' ); ?></span></button>

			<?php wp_nonce_field( 'digicommerce_login_nonce', 'digicommerce_login_nonce' ); ?>

			<?php if ( $recaptcha_enabled ) : ?>
				<p class="dc-help">
					<?php
					printf(
						/* translators: 1: link to the privacy policy of Google, 2: link to the terms of Google */
						esc_html__( 'This form is protected by reCAPTCHA, and the Google %1$s and %2$s apply.', 'digicommerce' ),
						'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'digicommerce' ) . '</a>',
						'<a href="https://policies.google.com/terms" target="_blank" rel="noopener">' . esc_html__( 'terms', 'digicommerce' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</form>

		<p class="dc-auth-back"><a href="<?php echo esc_url( get_permalink( DigiCommerce()->get_option( 'account_page_id' ) ) ); ?>"><?php esc_html_e( 'Back to log in', 'digicommerce' ); ?></a></p>
	</div>
</div>
