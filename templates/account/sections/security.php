<?php
/**
 * Profile security section template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/sections/security.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;
?>

<h1><?php esc_html_e( 'Security', 'digicommerce' ); ?></h1>

<form id="digicommerce-password-form" method="post" class="dc-section">
	<h2><?php esc_html_e( 'Change the password', 'digicommerce' ); ?></h2>
	<div class="dc-narrow">
		<div class="dc-field">
			<label for="current_password"><?php esc_html_e( 'Current password', 'digicommerce' ); ?></label>
			<div class="dc-password">
				<input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
				<button type="button" aria-controls="current_password" data-show="<?php esc_attr_e( 'Show', 'digicommerce' ); ?>" data-hide="<?php esc_attr_e( 'Hide', 'digicommerce' ); ?>"><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
			</div>
		</div>
		<div class="dc-field">
			<label for="new_password"><?php esc_html_e( 'New password', 'digicommerce' ); ?></label>
			<div class="dc-password">
				<input type="password" id="new_password" name="new_password" autocomplete="new-password" aria-describedby="password-strength" required>
				<button type="button" aria-controls="new_password" data-show="<?php esc_attr_e( 'Show', 'digicommerce' ); ?>" data-hide="<?php esc_attr_e( 'Hide', 'digicommerce' ); ?>"><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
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
	</div>

	<?php wp_nonce_field( 'digicommerce_change_password_nonce', 'digicommerce_change_password_nonce' ); ?>

	<div class="dc-form-foot">
		<button type="submit" class="dc-button"><span class="text"><?php esc_html_e( 'Update the password', 'digicommerce' ); ?></span></button>
		<div id="password-message" class="dc-status is-quiet" role="status" data-saved="<?php esc_attr_e( 'Changed, so use it the next time you log in.', 'digicommerce' ); ?>" hidden></div>
	</div>
</form>
