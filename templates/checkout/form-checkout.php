<?php
/**
 * Checkout form template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/form-checkout.php
 *
 * @var array $user_data Billing details of the buyer, prefilled.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

// Settings
$stripe_enabled    = DigiCommerce()->is_stripe_enabled();
$paypal_enabled    = DigiCommerce()->is_paypal_enabled();
$login             = DigiCommerce()->get_option( 'login_during_checkout' ) && ! is_user_logged_in();
$recaptcha_enabled = DigiCommerce()->get_option( 'recaptcha_site_key' );
$minimal_fields    = DigiCommerce()->get_option( 'minimal_fields' );
$minimal_style     = (bool) DigiCommerce()->get_option( 'minimal_style' );
$order_agreement   = DigiCommerce()->get_option( 'order_agreement', '' );
$user_data         = isset( $user_data ) && is_array( $user_data ) ? $user_data : array();

$checkout   = DigiCommerce_Checkout::instance();
$cart_items = $checkout->get_cart_items();
$countries  = DigiCommerce()->get_countries();

// Country of the buyer: from the address of the checkout link, or from the account.
$selected_country = $user_data['country'] ?? '';
if ( isset( $_GET['country'] ) && isset( $countries[ strtoupper( sanitize_text_field( wp_unslash( $_GET['country'] ) ) ) ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Prefills a field.
	$selected_country = strtoupper( sanitize_text_field( wp_unslash( $_GET['country'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
}

$tax_rates = array();
if ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) {
	foreach ( $countries as $code => $country ) {
		if ( $country['tax_rate'] > 0 ) {
			$tax_rates[ $code ] = array(
				// Format the rate as a string with exactly 3 decimal places
				'rate' => number_format( (float) $country['tax_rate'], 3, '.', '' ),
				'eu'   => ! empty( $country['eu'] ),
			);
		}
	}
}

$summary   = $checkout->summary( $cart_items, $selected_country );
$has_trial = $summary['trial'] > 0.001;

// The gateways that take the money, named in one sentence.
if ( $stripe_enabled && $paypal_enabled ) {
	$secure_note = __( 'Paid through Stripe or PayPal. Your card number never reaches this site.', 'digicommerce' );
} elseif ( $stripe_enabled ) {
	$secure_note = __( 'Paid through Stripe. Your card number never reaches this site.', 'digicommerce' );
} elseif ( $paypal_enabled ) {
	$secure_note = __( 'Paid through PayPal. Your card number never reaches this site.', 'digicommerce' );
} else {
	$secure_note = '';
}

// Labels of the pay button, picked by the script as the total changes.
/* translators: %s: total to pay */
$label_pay   = __( 'Pay %s', 'digicommerce' );
$label_trial = __( 'Start the free trial', 'digicommerce' );
$label_free  = __( 'Place the order', 'digicommerce' );
if ( $summary['total'] > 0 ) {
	$pay_label = sprintf( esc_html( $label_pay ), wp_kses_post( DigiCommerce_Product::instance()->format_price( $summary['total'] ) ) );
} else {
	$pay_label = esc_html( $has_trial ? $label_trial : $label_free );
}

// Company details open at once when the buyer already has some.
$company_open = ! empty( $user_data['company'] ) || ! empty( $user_data['vat_number'] );

// What other plugins print before the payment, such as the mailing list choice of DigiCommerce Pro.
ob_start();
if ( ! empty( $cart_items ) ) {
	do_action( 'digicommerce_checkout_before_payment' );
}
$before_payment = trim( (string) ob_get_clean() );
?>

<div class="dc digicommerce-checkout<?php echo $minimal_style ? ' dc-checkout-minimal' : ''; ?>">
	<?php do_action( 'digicommerce_before_checkout' ); ?>
	<?php
	if ( empty( $cart_items ) ) :
		DigiCommerce()->get_template( 'checkout/empty-cart.php', '' );
	else :
		// Fields of the buyer, the same in both styles.
		ob_start();
		?>
		<div class="dc-fields">
			<div class="dc-field">
				<label for="billing_first_name"><?php esc_html_e( 'First name', 'digicommerce' ); ?></label>
				<input type="text" id="billing_first_name" name="billing_first_name" autocomplete="given-name" value="<?php echo esc_attr( $user_data['first_name'] ?? '' ); ?>" required>
			</div>
			<div class="dc-field">
				<label for="billing_last_name"><?php esc_html_e( 'Last name', 'digicommerce' ); ?></label>
				<input type="text" id="billing_last_name" name="billing_last_name" autocomplete="family-name" value="<?php echo esc_attr( $user_data['last_name'] ?? '' ); ?>" required>
			</div>
			<div class="dc-field is-full">
				<label for="country"><?php esc_html_e( 'Country', 'digicommerce' ); ?></label>
				<select id="country" name="billing_country" autocomplete="country" data-search="<?php esc_attr_e( 'Search for a country', 'digicommerce' ); ?>" required>
					<option value=""><?php esc_html_e( 'Select your country', 'digicommerce' ); ?></option>
					<?php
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
			<?php if ( ! $minimal_fields ) : ?>
				<div class="dc-field is-full">
					<label for="billing_address"><?php esc_html_e( 'Address', 'digicommerce' ); ?></label>
					<input type="text" id="billing_address" name="billing_address" autocomplete="street-address" value="<?php echo esc_attr( $user_data['address'] ?? '' ); ?>" required>
				</div>
				<div class="dc-field">
					<label for="billing_postcode"><?php esc_html_e( 'Postal code', 'digicommerce' ); ?></label>
					<input type="text" id="billing_postcode" name="billing_postcode" autocomplete="postal-code" value="<?php echo esc_attr( $user_data['postcode'] ?? '' ); ?>" required>
				</div>
				<div class="dc-field">
					<label for="billing_city"><?php esc_html_e( 'City', 'digicommerce' ); ?></label>
					<input type="text" id="billing_city" name="billing_city" autocomplete="address-level2" value="<?php echo esc_attr( $user_data['city'] ?? '' ); ?>" required>
				</div>
				<div class="dc-field">
					<label for="billing_state"><?php esc_html_e( 'State or region', 'digicommerce' ); ?> <span class="dc-optional"><?php esc_html_e( 'optional', 'digicommerce' ); ?></span></label>
					<input type="text" id="billing_state" name="billing_state" autocomplete="address-level1" value="<?php echo esc_attr( $user_data['state'] ?? '' ); ?>">
				</div>
				<div class="dc-field">
					<label for="billing_phone"><?php esc_html_e( 'Phone', 'digicommerce' ); ?> <span class="dc-optional"><?php esc_html_e( 'optional', 'digicommerce' ); ?></span></label>
					<input type="tel" id="billing_phone" name="billing_phone" autocomplete="tel" value="<?php echo esc_attr( $user_data['phone'] ?? '' ); ?>">
				</div>
			<?php endif; ?>
		</div>

		<?php if ( $minimal_fields ) : ?>
			<p><button type="button" class="dc-quiet-link" data-dc-toggle="dc-company" aria-controls="dc-company" aria-expanded="<?php echo $company_open ? 'true' : 'false'; ?>"><?php esc_html_e( 'Buying for a company', 'digicommerce' ); ?></button></p>
		<?php endif; ?>
		<div class="dc-fields" id="dc-company"<?php echo $minimal_fields && ! $company_open ? ' hidden' : ''; ?>>
			<div class="dc-field">
				<label for="billing_company">
					<?php esc_html_e( 'Company', 'digicommerce' ); ?>
					<?php if ( ! $minimal_fields ) : ?>
						<span class="dc-optional"><?php esc_html_e( 'optional', 'digicommerce' ); ?></span>
					<?php endif; ?>
				</label>
				<input type="text" id="billing_company" name="billing_company" autocomplete="organization" value="<?php echo esc_attr( $user_data['company'] ?? '' ); ?>">
			</div>
			<div class="dc-field" id="vat_number_field" hidden>
				<label for="vat_number">
					<?php esc_html_e( 'VAT number', 'digicommerce' ); ?>
					<?php if ( ! $minimal_fields ) : ?>
						<span class="dc-optional"><?php esc_html_e( 'optional', 'digicommerce' ); ?></span>
					<?php endif; ?>
				</label>
				<input type="text" id="vat_number" name="billing_vat_number" autocomplete="off" spellcheck="false" placeholder="FR12345678901" aria-describedby="vat_number_description vat_number_status" value="<?php echo esc_attr( $user_data['vat_number'] ?? '' ); ?>">
				<p class="dc-help" id="vat_number_description"><?php esc_html_e( 'It starts with your country code, without spaces.', 'digicommerce' ); ?></p>
				<div class="dc-help" id="vat_number_status" role="status" hidden></div>
			</div>
		</div>
		<?php
		$buyer_fields = ob_get_clean();

		// Payment methods: Stripe draws the card fields, PayPal its buttons.
		ob_start();
		if ( $stripe_enabled && $paypal_enabled ) :
			?>
			<ul class="dc-methods"<?php echo $minimal_style ? ' hidden' : ''; ?>>
				<li>
					<label for="payment_method_stripe">
						<input type="radio" id="payment_method_stripe" name="payment_method" value="stripe" checked>
						<span><?php esc_html_e( 'Card', 'digicommerce' ); ?></span>
						<span class="dc-cards"><?php esc_html_e( 'Visa, Mastercard, Amex', 'digicommerce' ); ?></span>
					</label>
				</li>
				<li>
					<label for="payment_method_paypal">
						<input type="radio" id="payment_method_paypal" name="payment_method" value="paypal">
						<span><?php esc_html_e( 'PayPal', 'digicommerce' ); ?></span>
						<span class="dc-cards"><?php esc_html_e( 'Pay from your PayPal account', 'digicommerce' ); ?></span>
					</label>
				</li>
			</ul>
			<?php
		endif;

		if ( $stripe_enabled ) :
			?>
			<div class="digicommerce-stripe<?php echo $paypal_enabled && ! $minimal_style ? ' dc-method-body' : ''; ?>">
				<input type="hidden" name="payment_intent_id" id="payment_intent_id">
				<?php if ( $minimal_style ) : ?>
					<p class="dc-label" id="dc-card-label"><?php esc_html_e( 'Card', 'digicommerce' ); ?></p>
				<?php endif; ?>
				<div id="payment-element"></div>
				<div id="card-errors" class="dc-help is-alert" role="alert" hidden></div>
			</div>
			<?php
		endif;

		if ( $paypal_enabled ) :
			?>
			<div class="digicommerce-paypal<?php echo $stripe_enabled && ! $minimal_style ? ' dc-method-body' : ''; ?>"<?php echo $stripe_enabled ? ' hidden' : ''; ?>>
				<p class="dc-help"><?php esc_html_e( 'You confirm the payment in a PayPal window, then come back here.', 'digicommerce' ); ?></p>
			</div>
			<?php
		endif;

		if ( $stripe_enabled && $paypal_enabled && $minimal_style ) :
			?>
			<p>
				<button type="button" class="dc-quiet-link" data-dc-method="paypal"><?php esc_html_e( 'Pay with PayPal instead', 'digicommerce' ); ?></button>
				<button type="button" class="dc-quiet-link" data-dc-method="stripe" hidden><?php esc_html_e( 'Pay by card instead', 'digicommerce' ); ?></button>
			</p>
			<?php
		endif;

		if ( ! $stripe_enabled && ! $paypal_enabled ) :
			?>
			<p class="dc-note is-error"><?php esc_html_e( 'At least one payment method must be configured to proceed with the checkout.', 'digicommerce' ); ?></p>
			<?php
		endif;
		$payment_fields = ob_get_clean();

		// Pay button, PayPal buttons and the terms.
		ob_start();
		if ( $stripe_enabled || $paypal_enabled ) :
			?>
			<input type="hidden" id="calculated_vat" name="calculated_vat" value="0">
			<input type="hidden" id="calculated_total" name="calculated_total" value="0">
			<button type="submit" class="dc-button is-block digicommerce-checkout-button" data-label-pay="<?php echo esc_attr( $label_pay ); ?>" data-label-trial="<?php echo esc_attr( $label_trial ); ?>" data-label-free="<?php echo esc_attr( $label_free ); ?>"<?php echo $stripe_enabled ? '' : ' hidden'; ?>>
				<span class="text"><?php echo wp_kses_post( $pay_label ); ?></span>
			</button>
			<?php if ( $paypal_enabled ) : ?>
				<div id="paypal-button-container" class="dc-paypal-buttons"<?php echo $stripe_enabled ? ' hidden' : ''; ?>></div>
			<?php endif; ?>
			<?php if ( ! empty( $order_agreement ) || ( $minimal_style && $secure_note ) ) : ?>
				<div class="dc-terms">
					<?php echo wp_kses_post( $order_agreement ); ?>
					<?php if ( $minimal_style && $secure_note ) : ?>
						<span><?php echo esc_html( $secure_note ); ?></span>
					<?php endif; ?>
				</div>
			<?php endif; ?>
			<?php
		endif;
		$pay_fields = ob_get_clean();

		// Hidden fields of the checkout form.
		ob_start();
		wp_nonce_field( 'digicommerce_process_checkout', 'checkout_nonce' );
		// If comes from abandoned cart
		if ( isset( $_GET['from_abandoned'] ) && DigiCommerce()->get_option( 'email_abandoned_cart' ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			?>
			<input type="hidden" name="from_abandoned" value="1">
			<?php
		endif;
		$hidden_fields = ob_get_clean();

		// Log in from the checkout, to fill in the details of the account.
		ob_start();
		if ( $login ) :
			?>
			<form id="digicommerce-login-checkout" method="post" class="dc-login" hidden>
				<div class="dc-fields">
					<div class="dc-field">
						<label for="username"><?php esc_html_e( 'Username or email', 'digicommerce' ); ?></label>
						<input type="text" id="username" name="username" autocomplete="username" required>
					</div>
					<div class="dc-field">
						<label for="password"><?php esc_html_e( 'Password', 'digicommerce' ); ?></label>
						<div class="dc-password">
							<input type="password" id="password" name="password" autocomplete="current-password" required>
							<button type="button" class="pass__icon" aria-pressed="false" data-show="<?php esc_attr_e( 'Show', 'digicommerce' ); ?>" data-hide="<?php esc_attr_e( 'Hide', 'digicommerce' ); ?>" aria-label="<?php esc_attr_e( 'Show the password', 'digicommerce' ); ?>"><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
						</div>
					</div>
				</div>
				<button type="submit" class="dc-button-secondary"><span class="text"><?php esc_html_e( 'Log in', 'digicommerce' ); ?></span></button>
				<?php if ( $recaptcha_enabled ) : ?>
					<p class="dc-help">
						<?php
						printf(
							/* translators: 1: link to the privacy policy of Google, 2: link to the terms of Google */
							esc_html__( 'Protected by reCAPTCHA, under the %1$s and the %2$s of Google.', 'digicommerce' ),
							'<a href="https://policies.google.com/privacy" target="_blank" rel="noopener">' . esc_html__( 'privacy policy', 'digicommerce' ) . '</a>',
							'<a href="https://policies.google.com/terms" target="_blank" rel="noopener">' . esc_html__( 'terms', 'digicommerce' ) . '</a>'
						);
						?>
					</p>
				<?php endif; ?>
				<div id="login-message" class="dc-note" role="alert" hidden></div>
				<?php wp_nonce_field( 'digicommerce_login_checkout_nonce', 'digicommerce_login_checkout_nonce' ); ?>
			</form>
			<?php
		endif;
		$login_form = ob_get_clean();

		if ( ! $minimal_style ) :
			?>
			<div class="dc-checkout-head">
				<h1><?php esc_html_e( 'Checkout', 'digicommerce' ); ?></h1>
				<?php if ( $secure_note ) : ?>
					<p><?php echo esc_html( $secure_note ); ?></p>
				<?php endif; ?>
			</div>

			<div class="dc-checkout">
				<div class="dc-checkout-main">
					<?php if ( $login ) : ?>
						<p class="dc-login-line">
							<?php esc_html_e( 'Have an account?', 'digicommerce' ); ?>
							<button type="button" class="dc-link-button login-checkout-link" aria-controls="digicommerce-login-checkout" aria-expanded="false"><?php esc_html_e( 'Log in', 'digicommerce' ); ?></button>
						</p>
						<?php echo $login_form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
					<?php endif; ?>

					<div id="checkout-message" class="dc-note is-error" role="alert" hidden></div>

					<form id="digicommerce-checkout-form" class="dc-checkout-form" data-tax-rates="<?php echo esc_attr( wp_json_encode( $tax_rates ) ); ?>" novalidate>
						<?php if ( $stripe_enabled ) : ?>
							<section class="dc-section" data-dc-express hidden>
								<p class="dc-express-label"><?php esc_html_e( 'Express checkout', 'digicommerce' ); ?></p>
								<div id="express-checkout-element"></div>
							</section>
						<?php endif; ?>

						<section class="dc-section">
							<h2><?php esc_html_e( 'Contact', 'digicommerce' ); ?></h2>
							<div class="dc-field">
								<label for="billing_email"><?php esc_html_e( 'Email', 'digicommerce' ); ?></label>
								<input type="email" id="billing_email" name="billing_email" autocomplete="email" placeholder="<?php esc_attr_e( 'you@example.com', 'digicommerce' ); ?>" aria-describedby="billing_email_help" value="<?php echo esc_attr( $user_data['email'] ?? '' ); ?>" required>
								<p class="dc-help" id="billing_email_help"><?php esc_html_e( 'Your receipt and your download links go there.', 'digicommerce' ); ?></p>
							</div>
						</section>

						<section class="dc-section">
							<h2><?php esc_html_e( 'Billing details', 'digicommerce' ); ?></h2>
							<?php echo $buyer_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
						</section>

						<?php if ( '' !== $before_payment ) : ?>
							<section class="dc-section dc-checkout-extra">
								<?php echo $before_payment; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by the plugins that hook in. ?>
							</section>
						<?php endif; ?>

						<section class="dc-section dc-payment">
							<h2><?php esc_html_e( 'Payment', 'digicommerce' ); ?></h2>
							<?php echo $payment_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
						</section>

						<?php if ( $stripe_enabled || $paypal_enabled ) : ?>
							<section class="dc-section dc-pay">
								<?php /* translators: %s: price and period of the payments that follow, like $10.00 a month */ ?>
								<p class="dc-pay-sum" data-then="<?php esc_attr_e( 'then %s', 'digicommerce' ); ?>">
									<span data-dc-pay-label><?php echo $has_trial ? esc_html__( 'Due today', 'digicommerce' ) : esc_html__( 'Total', 'digicommerce' ); ?></span>
									<strong data-dc-total><?php echo wp_kses_post( DigiCommerce_Product::instance()->format_price( $summary['total'] ) ); ?></strong>
									<span class="dc-muted" data-dc-then></span>
								</p>
								<?php echo $pay_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
							</section>
						<?php endif; ?>

						<?php echo $hidden_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
					</form>
				</div>

				<aside class="dc-checkout-side" id="dc-checkout-side" aria-label="<?php esc_attr_e( 'Your order', 'digicommerce' ); ?>">
					<button type="button" class="dc-order-toggle" aria-controls="dc-receipt" aria-expanded="false" data-show="<?php esc_attr_e( 'Show the order', 'digicommerce' ); ?>" data-hide="<?php esc_attr_e( 'Hide the order', 'digicommerce' ); ?>">
						<span><?php esc_html_e( 'Show the order', 'digicommerce' ); ?></span>
						<span data-dc-total><?php echo wp_kses_post( DigiCommerce_Product::instance()->format_price( $summary['total'] ) ); ?></span>
					</button>
					<div class="dc-receipt" id="dc-receipt">
						<h2><?php esc_html_e( 'Your order', 'digicommerce' ); ?></h2>
						<div id="dc-summary">
							<?php
							DigiCommerce()->get_template(
								'checkout/order-summary.php',
								array(
									'summary'       => $summary,
									'minimal_style' => false,
								)
							);
							?>
						</div>
						<?php do_action( 'digicommerce_after_checkout_total' ); ?>
					</div>
				</aside>
			</div>
			<?php
		else :
			// What other plugins add under the totals (the coupon of DigiCommerce Pro), with the login link.
			ob_start();
			do_action( 'digicommerce_after_checkout_total' );
			if ( $login ) :
				?>
				<button type="button" class="dc-quiet-link login-checkout-link" aria-controls="digicommerce-login-checkout" aria-expanded="false"><?php esc_html_e( 'Log in to fill in your details', 'digicommerce' ); ?></button>
				<?php
			endif;
			$till_links = trim( (string) ob_get_clean() );
			?>
			<div class="dc-till">
				<div id="dc-summary">
					<?php
					DigiCommerce()->get_template(
						'checkout/order-summary.php',
						array(
							'summary'       => $summary,
							'minimal_style' => true,
						)
					);
					?>
				</div>

				<?php if ( '' !== $till_links ) : ?>
					<div class="dc-till-links">
						<?php echo $till_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above and by the plugins that hook in. ?>
					</div>
				<?php endif; ?>

				<?php echo $login_form; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>

				<div id="checkout-message" class="dc-note is-error" role="alert" hidden></div>

				<form id="digicommerce-checkout-form" class="dc-till-pay" data-tax-rates="<?php echo esc_attr( wp_json_encode( $tax_rates ) ); ?>" novalidate>
					<?php if ( $stripe_enabled ) : ?>
						<div data-dc-express hidden>
							<div id="express-checkout-element"></div>
						</div>
					<?php endif; ?>

					<div class="dc-till-form">
						<div class="dc-field">
							<label for="billing_email"><?php esc_html_e( 'Email', 'digicommerce' ); ?></label>
							<input type="email" id="billing_email" name="billing_email" autocomplete="email" placeholder="<?php esc_attr_e( 'you@example.com', 'digicommerce' ); ?>" value="<?php echo esc_attr( $user_data['email'] ?? '' ); ?>" required>
						</div>
						<?php echo $buyer_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
						<?php echo $payment_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
						<?php echo $before_payment; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Printed by the plugins that hook in. ?>
					</div>

					<?php echo $hidden_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
					<?php echo $pay_fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>
				</form>
			</div>
			<?php
		endif;
	endif;
	?>
</div>

<?php if ( ! empty( $cart_items ) ) : ?>
	<div id="loading-overlay" class="dc dc-overlay" hidden>
		<div class="dc-overlay-box" role="status">
			<span class="dc-spinner" aria-hidden="true"></span>
			<p id="loading-message"><?php esc_html_e( 'Processing your payment', 'digicommerce' ); ?></p>
		</div>
	</div>
<?php endif; ?>
