<?php
/**
 * Profile section template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/sections/profile.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$optional = '<span class="dc-optional">' . esc_html__( 'optional', 'digicommerce' ) . '</span>';
?>

<form id="digicommerce-profile-form">
	<section class="dc-section">
		<h1><?php esc_html_e( 'Profile', 'digicommerce' ); ?></h1>
		<div class="dc-fields">
			<div class="dc-field">
				<label for="billing_first_name"><?php esc_html_e( 'First name', 'digicommerce' ); ?></label>
				<input type="text" id="billing_first_name" name="billing_first_name" autocomplete="given-name" value="<?php echo esc_attr( $billing_info['first_name'] ?? '' ); ?>" required>
			</div>
			<div class="dc-field">
				<label for="billing_last_name"><?php esc_html_e( 'Last name', 'digicommerce' ); ?></label>
				<input type="text" id="billing_last_name" name="billing_last_name" autocomplete="family-name" value="<?php echo esc_attr( $billing_info['last_name'] ?? '' ); ?>" required>
			</div>
			<div class="dc-field">
				<label for="billing_email"><?php esc_html_e( 'Email', 'digicommerce' ); ?></label>
				<input type="email" id="billing_email" name="billing_email" autocomplete="email" value="<?php echo esc_attr( $billing_info['email'] ?? '' ); ?>" required>
			</div>
			<div class="dc-field">
				<label for="billing_phone"><?php esc_html_e( 'Phone', 'digicommerce' ); ?> <?php echo wp_kses_post( $optional ); ?></label>
				<input type="tel" id="billing_phone" name="billing_phone" autocomplete="tel" value="<?php echo esc_attr( $billing_info['phone'] ?? '' ); ?>">
			</div>
		</div>
	</section>

	<section class="dc-section">
		<h2><?php esc_html_e( 'Billing details', 'digicommerce' ); ?></h2>
		<p class="dc-help"><?php esc_html_e( 'New invoices use these details, and past invoices keep theirs.', 'digicommerce' ); ?></p>
		<div class="dc-fields">
			<div class="dc-field">
				<label for="billing_company"><?php esc_html_e( 'Company', 'digicommerce' ); ?> <?php echo wp_kses_post( $optional ); ?></label>
				<input type="text" id="billing_company" name="billing_company" autocomplete="organization" value="<?php echo esc_attr( $billing_info['company'] ?? '' ); ?>">
			</div>
			<div class="dc-field">
				<label for="billing_vat_number"><?php esc_html_e( 'VAT number', 'digicommerce' ); ?> <?php echo wp_kses_post( $optional ); ?></label>
				<input type="text" id="billing_vat_number" name="billing_vat_number" value="<?php echo esc_attr( $billing_info['vat_number'] ?? '' ); ?>">
			</div>
			<div class="dc-field is-full">
				<label for="billing_country"><?php esc_html_e( 'Country', 'digicommerce' ); ?></label>
				<select id="billing_country" name="billing_country" autocomplete="country">
					<option value=""><?php esc_html_e( 'Select your country', 'digicommerce' ); ?></option>
					<?php
					$countries        = DigiCommerce()->get_countries();
					$selected_country = $billing_info['country'] ?? '';

					foreach ( $countries as $code => $country ) {
						printf(
							'<option value="%s" %s>%s</option>',
							esc_attr( $code ),
							selected( $code, $selected_country, false ),
							esc_html( $country['name'] )
						);
					}
					?>
				</select>
			</div>
			<div class="dc-field is-full">
				<label for="billing_address"><?php esc_html_e( 'Address', 'digicommerce' ); ?></label>
				<input type="text" id="billing_address" name="billing_address" autocomplete="street-address" value="<?php echo esc_attr( $billing_info['address'] ?? '' ); ?>">
			</div>
			<div class="dc-field">
				<label for="billing_postcode"><?php esc_html_e( 'Postal code', 'digicommerce' ); ?></label>
				<input type="text" id="billing_postcode" name="billing_postcode" autocomplete="postal-code" value="<?php echo esc_attr( $billing_info['postcode'] ?? '' ); ?>">
			</div>
			<div class="dc-field">
				<label for="billing_city"><?php esc_html_e( 'City', 'digicommerce' ); ?></label>
				<input type="text" id="billing_city" name="billing_city" autocomplete="address-level2" value="<?php echo esc_attr( $billing_info['city'] ?? '' ); ?>">
			</div>
			<div class="dc-field">
				<label for="billing_state"><?php esc_html_e( 'State or region', 'digicommerce' ); ?> <?php echo wp_kses_post( $optional ); ?></label>
				<input type="text" id="billing_state" name="billing_state" autocomplete="address-level1" value="<?php echo esc_attr( $billing_info['state'] ?? '' ); ?>">
			</div>
		</div>
	</section>

	<?php wp_nonce_field( 'digicommerce_update_profile_nonce', 'digicommerce_update_profile_nonce' ); ?>

	<section class="dc-section">
		<div class="dc-form-foot">
			<button type="submit" class="dc-button"><span class="text"><?php esc_html_e( 'Save changes', 'digicommerce' ); ?></span></button>
			<div id="profile-message" class="dc-status is-quiet" role="status" data-saved="<?php esc_attr_e( 'Saved, and your next invoices use these details.', 'digicommerce' ); ?>" hidden></div>
		</div>
	</section>
</form>
