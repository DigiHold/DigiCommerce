<?php
/**
 * One order of My Account: the receipt, the files, the license keys and the billing details
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/sections/view-order.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

// Get order ID from the order data
$order_id = isset( $order_data['id'] ) ? absint( $order_data['id'] ) : 0;

$product   = DigiCommerce_Product::instance();
$countries = DigiCommerce()->get_countries();

// Fetch business details from plugin settings
$business_name         = DigiCommerce()->get_option( 'business_name' );
$business_address      = DigiCommerce()->get_option( 'business_address' );
$business_address2     = DigiCommerce()->get_option( 'business_address2' );
$business_city         = DigiCommerce()->get_option( 'business_city' );
$business_postal       = DigiCommerce()->get_option( 'business_postal' );
$business_vat          = DigiCommerce()->get_option( 'business_vat_number' );
$business_country      = DigiCommerce()->get_option( 'business_country' );
$business_country_name = isset( $countries[ $business_country ] ) ? $countries[ $business_country ]['name'] : $business_country;

// Business logo, at the top of the invoice.
$logo_id  = DigiCommerce()->get_option( 'business_logo' );
$logo_url = $logo_id ? wp_get_attachment_url( $logo_id ) : null;

if ( ! $order_data ) :
	?>
	<section class="dc-section">
		<h1><?php esc_html_e( 'Order not found', 'digicommerce' ); ?></h1>
		<p><a href="<?php echo esc_url( add_query_arg( 'section', 'orders', get_permalink() ) ); ?>"><?php esc_html_e( 'Back to the orders', 'digicommerce' ); ?></a></p>
	</section>
	<?php
	return;
endif;

// Billing details: the order keeps those it was billed with, the profile fills what the order lacks.
$billing_details = $order_data['billing_details'] ?? array();
$billing_value   = static function ( $key ) use ( $billing_details, $billing_info ) {
	if ( ! empty( $billing_details[ $key ] ) ) {
		return $billing_details[ $key ];
	}
	return ! empty( $billing_details ) && ! empty( $billing_info[ $key ] ) ? $billing_info[ $key ] : '';
};

$company              = $billing_value( 'company' );
$first_name           = $billing_value( 'first_name' );
$last_name            = $billing_value( 'last_name' );
$billing_address      = $billing_value( 'address' );
$billing_city         = $billing_value( 'city' );
$billing_postcode     = $billing_value( 'postcode' );
$billing_state        = $billing_value( 'state' );
$vat_number           = $billing_value( 'vat_number' );
$billing_country      = $billing_value( 'country' );
$billing_country_name = isset( $countries[ $billing_country ] ) ? $countries[ $billing_country ]['name'] : $billing_country;

global $wpdb;

// The subscription this order started or renewed.
$subscription = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"SELECT s.* FROM {$wpdb->prefix}digicommerce_subscription_items si JOIN {$wpdb->prefix}digicommerce_subscriptions s ON si.subscription_id = s.id WHERE si.order_id = %d LIMIT 1",
		$order_id
	),
	ARRAY_A
);

$date_format  = get_option( 'date_format' );
$order_status = $order_data['status'] ?? '';
$status_words = array(
	'completed'  => __( 'Completed', 'digicommerce' ),
	'processing' => __( 'Processing', 'digicommerce' ),
	'cancelled'  => __( 'Cancelled', 'digicommerce' ),
	'refunded'   => __( 'Refunded', 'digicommerce' ),
	'pending'    => __( 'Pending', 'digicommerce' ),
);
$status_text  = $status_words[ $order_status ] ?? ucfirst( $order_status );
$status_class = 'processing' === $order_status ? 'dc-status' : 'dc-status is-quiet';

// Words of a billing period.
$every_one   = array(
	'day'   => __( 'every day', 'digicommerce' ),
	'week'  => __( 'every week', 'digicommerce' ),
	'month' => __( 'every month', 'digicommerce' ),
	'year'  => __( 'every year', 'digicommerce' ),
);
$per_one     = array(
	/* translators: %s: amount */
	'day'   => __( '%s a day', 'digicommerce' ),
	/* translators: %s: amount */
	'week'  => __( '%s a week', 'digicommerce' ),
	/* translators: %s: amount */
	'month' => __( '%s a month', 'digicommerce' ),
	/* translators: %s: amount */
	'year'  => __( '%s a year', 'digicommerce' ),
);
$trial_units = array(
	'days'   => __( 'days', 'digicommerce' ),
	'weeks'  => __( 'weeks', 'digicommerce' ),
	'months' => __( 'months', 'digicommerce' ),
	'years'  => __( 'years', 'digicommerce' ),
);

// A subscription still in its free trial says until when.
foreach ( (array) $order_data['items'] as $item ) {
	$trial = $item['subscription_free_trial'] ?? array();
	if ( 'completed' === $order_status && ! empty( $item['subscription_enabled'] ) && is_array( $trial ) && ! empty( $trial['duration'] ) ) {
		$trial_end = strtotime( '+' . absint( $trial['duration'] ) . ' ' . sanitize_key( $trial['period'] ?? 'days' ), strtotime( $order_data['date_created'] ) );
		if ( $trial_end && $trial_end > time() ) {
			/* translators: %s: date the free trial ends */
			$status_text  = sprintf( __( 'Free trial until %s', 'digicommerce' ), date_i18n( $date_format, $trial_end ) );
			$status_class = 'dc-status';
		}
	}
}

$payment_names = array(
	'stripe' => 'Stripe',
	'paypal' => 'PayPal',
	'free'   => __( 'Free order', 'digicommerce' ),
);
$payment_name  = ! empty( $order_data['payment_method'] ) ? ( $payment_names[ $order_data['payment_method'] ] ?? ucfirst( $order_data['payment_method'] ) ) : '';

// The VAT rate the order was charged with; the country's rate only for old orders that did not keep it.
$vat_rate = (float) ( $order_data['vat_rate'] ?? 0 );
if ( ! $vat_rate && (float) ( $order_data['vat'] ?? 0 ) > 0 ) {
	$country_code = $billing_details['country'] ?? '';
	$vat_rate     = isset( $countries[ $country_code ]['tax_rate'] ) ? (float) $countries[ $country_code ]['tax_rate'] : 0;
}

// The files of the order, with the download instructions of each product.
ob_start();
DigiCommerce()->get_template(
	'account/sections/order-downloads.php',
	array(
		'order_data'        => $order_data,
		'with_product'      => count( (array) $order_data['items'] ) > 1,
		'show_instructions' => true,
	)
);
$downloads = trim( ob_get_clean() );

// The license keys this order gave or upgraded, when DigiCommerce Pro sells licenses.
$order_licenses = array();
if ( class_exists( 'DigiCommerce_Pro_License' ) ) {
	$licenses = DigiCommerce_Pro_License::instance()->get_user_licenses(
		(int) $order_data['user_id'],
		array(
			'status'  => array( 'active', 'expired' ),
			'orderby' => 'date_created',
			'order'   => 'DESC',
		)
	);
	foreach ( $licenses as $license ) {
		$upgrade_orders = ! empty( $license['upgrade_orders'] ) ? json_decode( $license['upgrade_orders'], true ) : array();
		if ( (int) $license['order_id'] === $order_id || ( is_array( $upgrade_orders ) && in_array( $order_id, array_map( 'intval', $upgrade_orders ), true ) ) ) {
			$order_licenses[] = $license;
		}
	}
}

// Lines of an address, without empty parts.
$address_lines = static function ( $lines ) {
	return implode( '<br>', array_map( 'esc_html', array_filter( array_map( 'trim', $lines ) ) ) );
};

$orders_url = add_query_arg( 'section', 'orders', get_permalink() );
?>
<div class="dc-view">
	<div class="dc-view-head">
		<p class="dc-crumbs"><a href="<?php echo esc_url( $orders_url ); ?>"><?php esc_html_e( 'Orders', 'digicommerce' ); ?></a> / <?php echo esc_html( $order_data['order_number'] ); ?></p>
		<div class="dc-section-head">
			<h1>
				<?php
				/* translators: %s: order number */
				printf( esc_html__( 'Order %s', 'digicommerce' ), esc_html( $order_data['order_number'] ) );
				?>
			</h1>
			<button type="button" class="dc-button-secondary download-pdf" data-order="<?php echo esc_attr( $order_id ); ?>" data-file="<?php echo esc_attr( sanitize_file_name( ltrim( (string) $order_data['order_number'], '#' ) ) ); ?>">
				<span class="text"><?php esc_html_e( 'Download the invoice', 'digicommerce' ); ?></span>
			</button>
		</div>
		<p class="dc-view-meta">
			<span><?php echo esc_html( date_i18n( $date_format, strtotime( $order_data['date_created'] ) ) ); ?></span>
			<span class="<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_text ); ?></span>
			<?php if ( $subscription ) : ?>
				<?php
				$subscription_url = add_query_arg(
					array(
						'section'           => 'subscriptions',
						'view-subscription' => $subscription['id'],
					),
					get_permalink()
				);
				?>
				<a href="<?php echo esc_url( $subscription_url ); ?>">
					<?php
					/* translators: %s: subscription number */
					printf( esc_html__( 'Subscription %s', 'digicommerce' ), esc_html( $subscription['subscription_number'] ) );
					?>
				</a>
			<?php endif; ?>
		</p>
	</div>

	<div id="digicommerce-receipt" class="dc dc-invoice">
		<section class="dc-section" data-dc-invoice="1">
			<?php // The head of the invoice shows only in the PDF: the page has its own title. ?>
			<div class="dc-invoice-head" data-dc-invoice-show hidden>
				<?php if ( $logo_url ) : ?>
					<img class="dc-invoice-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $business_name ? $business_name : get_bloginfo( 'name' ) ); ?>">
				<?php endif; ?>
				<h2 class="pdf-id">
					<?php
					/* translators: %s: invoice number */
					printf( esc_html__( 'Invoice %s', 'digicommerce' ), esc_html( $order_data['order_number'] ) );
					?>
				</h2>
				<p class="dc-muted"><?php echo esc_html( date_i18n( $date_format, strtotime( $order_data['date_created'] ) ) ); ?>, <?php echo esc_html( $status_text ); ?></p>
			</div>
			<div class="dc-receipt">
				<ul class="dc-lines">
					<?php
					foreach ( (array) $order_data['items'] as $item ) :
						$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
						$thumb      = $product_id ? get_the_post_thumbnail_url( $product_id, 'thumbnail' ) : '';

						// Under the name: the option, then how a subscription bills.
						$meta = array();
						if ( ! empty( $item['variation_name'] ) ) {
							$meta[] = esc_html( $item['variation_name'] );
						}
						if ( ! empty( $item['subscription_enabled'] ) ) {
							$period = ! empty( $item['subscription_period'] ) ? $item['subscription_period'] : 'month';
							$meta[] = esc_html( $every_one[ $period ] ?? $period );

							$trial = $item['subscription_free_trial'] ?? array();
							if ( is_array( $trial ) && ! empty( $trial['duration'] ) ) {
								$unit = $trial_units[ $trial['period'] ?? 'days' ] ?? ( $trial['period'] ?? '' );
								/* translators: 1: length of the free trial, 2: days, weeks, months or years */
								$meta[] = esc_html( sprintf( __( 'free trial of %1$d %2$s', 'digicommerce' ), absint( $trial['duration'] ), $unit ) );
							}

							$signup_fee = ! empty( $item['subscription_signup_fee'] ) ? (float) $item['subscription_signup_fee'] : 0;
							if ( $signup_fee > 0 ) {
								/* translators: %s: amount of the fee */
								$meta[] = sprintf( esc_html__( 'a fee of %s with the first payment', 'digicommerce' ), wp_kses_post( $product->format_price( $signup_fee, '' ) ) );
							}
						}
						?>
						<li>
							<div<?php echo $thumb ? ' class="dc-line-thumb"' : ''; ?>>
								<?php if ( $thumb ) : ?>
									<img src="<?php echo esc_url( $thumb ); ?>" alt="">
								<?php endif; ?>
								<div>
									<p class="dc-line-name"><?php echo esc_html( $item['name'] ); ?></p>
									<?php if ( ! empty( $meta ) ) : ?>
										<p class="dc-line-meta"><?php echo wp_kses_post( implode( ', ', $meta ) ); ?></p>
									<?php endif; ?>
								</div>
							</div>
							<p class="dc-line-amount"><?php echo wp_kses_post( $product->format_price( $item['price'], 'total-price' ) ); ?></p>
						</li>
					<?php endforeach; ?>
				</ul>

				<dl class="dc-totals">
					<?php if ( ! DigiCommerce()->get_option( 'remove_taxes' ) ) : ?>
						<dt><?php esc_html_e( 'Subtotal', 'digicommerce' ); ?></dt>
						<dd><?php echo wp_kses_post( $product->format_price( $order_data['subtotal'], 'subtotal-price' ) ); ?></dd>
						<dt>
							<?php
							/* translators: %s: VAT rate, a number */
							printf( esc_html__( 'VAT %s%%', 'digicommerce' ), esc_html( rtrim( rtrim( number_format( $vat_rate * 100, 3 ), '0' ), '.' ) ) );
							?>
						</dt>
						<dd><?php echo wp_kses_post( $product->format_price( $order_data['vat'], 'vat-price' ) ); ?></dd>
					<?php endif; ?>

					<?php if ( ! empty( $order_data['discount_amount'] ) && (float) $order_data['discount_amount'] > 0 ) : ?>
						<dt>
							<?php
							if ( ! empty( $order_data['discount_code'] ) ) {
								/* translators: %s: coupon code */
								printf( esc_html__( 'Coupon %s', 'digicommerce' ), esc_html( $order_data['discount_code'] ) );
							} else {
								esc_html_e( 'Coupon', 'digicommerce' );
							}
							?>
						</dt>
						<dd class="is-discount">&minus;<?php echo wp_kses_post( $product->format_price( $order_data['discount_amount'], 'discount-amount' ) ); ?></dd>
					<?php endif; ?>

					<dt class="is-total"><?php echo in_array( $order_status, array( 'completed', 'processing' ), true ) ? esc_html__( 'Total paid', 'digicommerce' ) : esc_html__( 'Total', 'digicommerce' ); ?></dt>
					<dd class="is-total"><?php echo wp_kses_post( $product->format_price( $order_data['total'], 'total-price' ) ); ?></dd>
				</dl>

				<?php
				if ( $subscription && in_array( $subscription['status'], array( 'active', 'paused' ), true ) && strtotime( $subscription['next_payment'] ) > time() ) :
					$period   = $subscription['billing_period'] ?? 'month';
					$interval = max( 1, (int) ( $subscription['billing_interval'] ?? 1 ) );
					$amount   = $product->format_price( $subscription['total'], 'subscription-price' );
					if ( 1 === $interval && isset( $per_one[ $period ] ) ) {
						$recurring = sprintf( $per_one[ $period ], $amount );
					} else {
						$per_several = array(
							/* translators: 1: amount, 2: number of days */
							'day'   => _n( '%1$s every %2$d day', '%1$s every %2$d days', $interval, 'digicommerce' ),
							/* translators: 1: amount, 2: number of weeks */
							'week'  => _n( '%1$s every %2$d week', '%1$s every %2$d weeks', $interval, 'digicommerce' ),
							/* translators: 1: amount, 2: number of months */
							'month' => _n( '%1$s every %2$d month', '%1$s every %2$d months', $interval, 'digicommerce' ),
							/* translators: 1: amount, 2: number of years */
							'year'  => _n( '%1$s every %2$d year', '%1$s every %2$d years', $interval, 'digicommerce' ),
						);
						$recurring   = sprintf( $per_several[ $period ] ?? $per_several['month'], $amount, $interval );
					}
					?>
					<p class="dc-receipt-next">
						<?php
						/* translators: 1: amount and period, such as $20.00 a month, 2: date of the next payment */
						printf( wp_kses_post( __( 'Then <strong>%1$s</strong> from %2$s.', 'digicommerce' ) ), wp_kses_post( $recurring ), esc_html( date_i18n( $date_format, strtotime( $subscription['next_payment'] ) ) ) );
						?>
					</p>
				<?php endif; ?>

				<?php if ( '' !== $payment_name ) : ?>
					<p class="dc-receipt-note">
						<?php
						/* translators: %s: payment service, such as Stripe or PayPal */
						printf( esc_html__( 'Payment method: %s', 'digicommerce' ), esc_html( $payment_name ) );
						?>
					</p>
				<?php endif; ?>
			</div>
		</section>

		<?php if ( '' !== $downloads ) : ?>
			<section class="dc-section no-invoice">
				<h2><?php esc_html_e( 'Downloads', 'digicommerce' ); ?></h2>
				<ul class="dc-lines">
					<?php echo $downloads; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in order-downloads.php. ?>
				</ul>
			</section>
		<?php endif; ?>

		<?php
		foreach ( $order_licenses as $license ) :
			$limit     = (int) $license['activation_limit'];
			$is_active = 'active' === $license['status'];
			?>
			<section class="dc-section no-invoice">
				<div class="dc-section-head">
					<h2>
						<?php
						if ( count( $order_licenses ) > 1 ) {
							/* translators: %s: product name */
							printf( esc_html__( 'License key for %s', 'digicommerce' ), esc_html( $license['product_name'] ) );
						} else {
							esc_html_e( 'License key', 'digicommerce' );
						}
						?>
					</h2>
					<?php if ( $is_active ) : ?>
						<?php
						$sites_url = add_query_arg(
							array(
								'section'          => 'licenses',
								'view-activations' => $license['license_key'],
							),
							get_permalink()
						);
						?>
						<a href="<?php echo esc_url( $sites_url ); ?>"><?php esc_html_e( 'Manage the sites', 'digicommerce' ); ?></a>
					<?php endif; ?>
				</div>
				<div class="dc-copy">
					<code><?php echo esc_html( $license['license_key'] ); ?></code>
					<button type="button" class="copy-license" data-key="<?php echo esc_attr( $license['license_key'] ); ?>" data-copied="<?php esc_attr_e( 'Copied', 'digicommerce' ); ?>"><?php esc_html_e( 'Copy', 'digicommerce' ); ?></button>
				</div>
				<p class="dc-help">
					<?php
					if ( ! $is_active ) {
						$note = __( 'This license has expired, so the key no longer gets updates.', 'digicommerce' );
					} elseif ( $limit <= 0 ) {
						$note = __( 'Enter it in the plugin settings to get updates on unlimited sites.', 'digicommerce' );
					} else {
						/* translators: %d: number of sites the license allows */
						$note = sprintf( _n( 'Enter it in the plugin settings to get updates on %d site.', 'Enter it in the plugin settings to get updates on up to %d sites.', $limit, 'digicommerce' ), $limit );
					}
					/**
					 * Filters the line under a license key, which tells the buyer how to use it.
					 *
					 * @param string $note    Line shown.
					 * @param array  $license License, as the template has it.
					 * @param string $where   Where it shows: order, thanks or email.
					 */
					echo esc_html( apply_filters( 'digicommerce_license_key_note', $note, $license, 'order' ) );
					?>
				</p>
			</section>
		<?php endforeach; ?>

		<section class="dc-section" data-dc-invoice="2">
			<h2><?php esc_html_e( 'Billing details', 'digicommerce' ); ?></h2>
			<div class="dc-addresses">
				<div>
					<h3><?php esc_html_e( 'Billed to', 'digicommerce' ); ?></h3>
					<address>
						<?php
						echo wp_kses(
							$address_lines(
								array(
									$first_name . ' ' . $last_name,
									$company,
									$billing_address,
									( $billing_city || $billing_postcode ) ? DigiCommerce_Orders::instance()->format_city_postal( $billing_city, $billing_postcode, $billing_country, $countries ) : '',
									$billing_state,
									$billing_country_name,
									/* translators: %s: VAT number */
									$vat_number ? sprintf( __( 'VAT %s', 'digicommerce' ), $vat_number ) : '',
								)
							),
							array( 'br' => array() )
						);
						?>
					</address>
				</div>
				<div>
					<h3><?php esc_html_e( 'Sold by', 'digicommerce' ); ?></h3>
					<address>
						<?php
						echo wp_kses(
							$address_lines(
								array(
									$business_name ? $business_name : get_bloginfo( 'name' ),
									$business_address,
									$business_address2,
									( $business_city || $business_postal ) ? DigiCommerce_Orders::instance()->format_city_postal( $business_city, $business_postal, $business_country, $countries ) : '',
									$business_country_name,
									/* translators: %s: VAT number */
									$business_vat ? sprintf( __( 'VAT %s', 'digicommerce' ), $business_vat ) : '',
								)
							),
							array( 'br' => array() )
						);
						?>
					</address>
				</div>
			</div>
		</section>
	</div>
</div>
