<?php
/**
 * Reset password form template: the new password the email link opens, or the link to ask for one
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/form-reset-password.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$account_url = get_permalink( DigiCommerce()->get_option( 'account_page_id' ) );
$show_words  = sprintf(
	'data-show="%s" data-hide="%s"',
	esc_attr__( 'Show', 'digicommerce' ),
	esc_attr__( 'Hide', 'digicommerce' )
);
?>

<div class="dc">
	<div class="dc-auth">
		<?php if ( $is_valid_key ) : ?>
			<!-- The page the email link opens: the new password. -->
			<form id="digicommerce-reset-password-form" method="post">
				<div class="dc-auth-head">
					<h1><?php esc_html_e( 'New password', 'digicommerce' ); ?></h1>
				</div>

				<div id="reset-password-message" class="dc-note" role="alert" hidden></div>

				<input type="hidden" name="rp_key" value="<?php echo esc_attr( $key ); ?>">
				<input type="hidden" name="rp_login" value="<?php echo esc_attr( $login ); ?>">

				<div class="dc-field">
					<label for="password"><?php esc_html_e( 'Password', 'digicommerce' ); ?></label>
					<div class="dc-password">
						<input type="password" id="password" name="password" autocomplete="new-password" aria-describedby="password-strength" required>
						<button type="button" aria-controls="password" <?php echo $show_words; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
					</div>
					<p class="dc-help" id="password-strength" aria-live="polite" data-empty="<?php esc_attr_e( 'not set yet', 'digicommerce' ); ?>" data-weak="<?php esc_attr_e( 'weak', 'digicommerce' ); ?>" data-medium="<?php esc_attr_e( 'medium', 'digicommerce' ); ?>" data-strong="<?php esc_attr_e( 'strong', 'digicommerce' ); ?>">
						<?php esc_html_e( 'Strength:', 'digicommerce' ); ?> <span class="dc-status is-quiet"><?php esc_html_e( 'not set yet', 'digicommerce' ); ?></span>
					</p>
				</div>

				<ul class="dc-rules">
					<li data-requirement="length"><?php esc_html_e( 'At least 8 characters', 'digicommerce' ); ?></li>
					<li data-requirement="uppercase"><?php esc_html_e( 'One uppercase letter', 'digicommerce' ); ?></li>
					<li data-requirement="lowercase"><?php esc_html_e( 'One lowercase letter', 'digicommerce' ); ?></li>
					<li data-requirement="number"><?php esc_html_e( 'One number', 'digicommerce' ); ?></li>
					<li data-requirement="special"><?php esc_html_e( 'One special character', 'digicommerce' ); ?></li>
				</ul>

				<button type="submit" class="dc-button is-block"><span class="text"><?php esc_html_e( 'Save the new password', 'digicommerce' ); ?></span></button>

				<input type="hidden" name="expires" value="<?php echo isset( $_GET['expires'] ) ? esc_attr( sanitize_text_field( wp_unslash( $_GET['expires'] ) ) ) : ''; // phpcs:ignore ?>">

				<?php wp_nonce_field( 'digicommerce_reset_password_nonce', 'digicommerce_reset_password_nonce' ); ?>
			</form>
		<?php elseif ( '' === $key && '' === $login ) : ?>
			<!-- The page itself, without a link: ask for one. -->
			<form id="digicommerce-lost-password-form">
				<div class="dc-auth-head">
					<h1><?php esc_html_e( 'Reset password', 'digicommerce' ); ?></h1>
					<p><?php esc_html_e( 'Enter the email of your account. We send you a link to choose a new password.', 'digicommerce' ); ?></p>
				</div>

				<div class="dc-field">
					<label for="user_email"><?php esc_html_e( 'Email', 'digicommerce' ); ?></label>
					<input type="email" id="user_email" name="user_email" autocomplete="email" placeholder="<?php esc_attr_e( 'you@example.com', 'digicommerce' ); ?>" required>
				</div>

				<button type="submit" class="dc-button is-block"><span class="text"><?php esc_html_e( 'Email me a reset link', 'digicommerce' ); ?></span></button>

				<div id="lost-password-message" class="dc-note" role="status" data-sent="<?php esc_attr_e( 'If an account uses this address, a reset link is on its way, and it works for one hour.', 'digicommerce' ); ?>" hidden></div>

				<?php wp_nonce_field( 'digicommerce_lost_password_nonce', 'digicommerce_lost_password_nonce' ); ?>

				<?php if ( $recaptcha_enabled ) : ?>
					<p class="dc-help">
						<?php
						echo wp_kses_post(
							sprintf(
								/* translators: 1: link to the privacy policy of Google, 2: link to the terms of Google */
								__( 'This form is protected by reCAPTCHA, and the Google %1$s and %2$s apply.', 'digicommerce' ),
								'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'digicommerce' ) . '</a>',
								'<a href="https://policies.google.com/terms" target="_blank" rel="noopener">' . esc_html__( 'terms', 'digicommerce' ) . '</a>'
							)
						);
						?>
					</p>
				<?php endif; ?>

				<p><a href="<?php echo esc_url( $account_url ); ?>"><?php esc_html_e( 'Back to log in', 'digicommerce' ); ?></a></p>
			</form>
		<?php else : ?>
			<!-- A link that was used or is too old. -->
			<div class="dc-auth-head">
				<h1><?php esc_html_e( 'Reset password', 'digicommerce' ); ?></h1>
				<p class="dc-note is-error">
					<?php esc_html_e( 'This reset link is invalid or has expired.', 'digicommerce' ); ?>
					<a href="<?php echo esc_url( add_query_arg( 'action', 'lostpassword', $account_url ) ); ?>"><?php esc_html_e( 'Ask for a new link', 'digicommerce' ); ?></a>
				</p>
			</div>
		<?php endif; ?>
	</div>
</div>
