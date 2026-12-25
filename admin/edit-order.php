<?php
/**
 * Single order: its products and totals, the billing details, its state and the notes.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$orders  = DigiCommerce_Orders::instance();
$product = DigiCommerce_Product::instance();

if ( ! $order ) {
	wp_die( esc_html__( 'Order not found.', 'digicommerce' ) );
}

$subscription_data = $orders->get_order_subscription_data( $order_id );
$billing           = $order['billing_details'] ?? array();
$with_taxes        = ! DigiCommerce()->get_option( 'remove_taxes' );
$timestamp         = strtotime( $order['date_created'] );
$status            = (string) $order['status'];

$statuses = array(
	'processing' => __( 'Processing', 'digicommerce' ),
	'completed'  => __( 'Completed', 'digicommerce' ),
	'cancelled'  => __( 'Cancelled', 'digicommerce' ),
	'refunded'   => __( 'Refunded', 'digicommerce' ),
);
if ( ! isset( $statuses[ $status ] ) ) {
	// An order in the trash keeps its place until the owner picks another status.
	$statuses = array( $status => 'trash' === $status ? __( 'Trash', 'digicommerce' ) : ucfirst( $status ) ) + $statuses;
}

$payment_labels = array(
	'stripe' => 'Stripe',
	'paypal' => 'PayPal',
	'free'   => __( 'Free', 'digicommerce' ),
);
$method         = (string) $order['payment_method'];
$method_label   = isset( $payment_labels[ $method ] ) ? $payment_labels[ $method ] : ucfirst( $method );

$periods = array(
	'day'   => __( 'Every day', 'digicommerce' ),
	'week'  => __( 'Every week', 'digicommerce' ),
	'month' => __( 'Every month', 'digicommerce' ),
	'year'  => __( 'Every year', 'digicommerce' ),
);
$trials  = array(
	'days'   => __( 'days', 'digicommerce' ),
	'weeks'  => __( 'weeks', 'digicommerce' ),
	'months' => __( 'months', 'digicommerce' ),
);

$subtotal = 0;
foreach ( $order['items'] as $item ) {
	$subtotal += (float) $item['price'];
}
$discount = (float) $order['discount_amount'];
$vat      = isset( $order['vat'] ) ? (float) $order['vat'] : 0;

$action_link = add_query_arg(
	array(
		'action'   => 'edit',
		'id'       => $order_id,
		'_wpnonce' => wp_create_nonce( 'edit_order_' . $order_id ),
	),
	admin_url( 'admin.php?page=digi-orders' )
);

$fields = array(
	'first_name' => array( __( 'First name', 'digicommerce' ), 'text' ),
	'last_name'  => array( __( 'Last name', 'digicommerce' ), 'text' ),
	'email'      => array( __( 'Email', 'digicommerce' ), 'email' ),
	'phone'      => array( __( 'Phone', 'digicommerce' ), 'text' ),
	'company'    => array( __( 'Company', 'digicommerce' ), 'text' ),
	'vat_number' => array( __( 'VAT number', 'digicommerce' ), 'text' ),
	'address'    => array( __( 'Address', 'digicommerce' ), 'text' ),
	'city'       => array( __( 'City', 'digicommerce' ), 'text' ),
	'postcode'   => array( __( 'Postcode', 'digicommerce' ), 'text' ),
	'state'      => array( __( 'State', 'digicommerce' ), 'text' ),
);
?>
<div class="wrap digicommerce-admin-wrap">
	<?php require DIGICOMMERCE_PLUGIN_DIR . 'admin/views/partials/header.php'; ?>

	<?php if ( isset( $_GET['updated'] ) && '1' === sanitize_text_field( wp_unslash( $_GET['updated'] ) ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only shows a message. ?>
		<div class="digicommerce-notice"><p><?php esc_html_e( 'Order updated.', 'digicommerce' ); ?></p></div>
	<?php endif; ?>

	<form id="edit-order-form" method="post" action="<?php echo esc_url( $action_link ); ?>">
		<?php wp_nonce_field( 'edit_order_nonce', 'edit_order_nonce_field' ); ?>

		<div class="digicommerce-entry-head">
			<div>
				<a class="digicommerce-back" href="<?php echo esc_url( admin_url( 'admin.php?page=digi-orders' ) ); ?>"><?php esc_html_e( 'Orders', 'digicommerce' ); ?></a>
				<h1>
					<?php
					/* translators: %s: order number */
					echo esc_html( sprintf( __( 'Order %s', 'digicommerce' ), $order['order_number'] ) );
					?>
					<span class="digicommerce-status <?php echo 'processing' === $status ? 'is-strong' : 'is-quiet'; ?>"><?php echo esc_html( isset( $statuses[ $status ] ) ? $statuses[ $status ] : ucfirst( $status ) ); ?></span>
				</h1>
				<p>
					<?php
					echo esc_html(
						'free' === $method
							? sprintf( /* translators: 1: date, 2: time */ __( 'Free order of %1$s at %2$s', 'digicommerce' ), date_i18n( get_option( 'date_format' ), $timestamp ), date_i18n( get_option( 'time_format' ), $timestamp ) )
							: sprintf( /* translators: 1: date, 2: time, 3: payment service */ __( 'Placed on %1$s at %2$s, paid with %3$s', 'digicommerce' ), date_i18n( get_option( 'date_format' ), $timestamp ), date_i18n( get_option( 'time_format' ), $timestamp ), $method_label )
					);
					?>
				</p>
			</div>
		</div>

		<div class="digicommerce-entry">
			<div class="digicommerce-entry-main">
				<div class="digicommerce-sheet">
					<section class="digicommerce-panel-section is-flush">
						<h2><?php esc_html_e( 'Products', 'digicommerce' ); ?></h2>
						<table class="digicommerce-table digicommerce-lines">
							<thead>
								<tr>
									<th scope="col"><?php esc_html_e( 'Product', 'digicommerce' ); ?></th>
									<th scope="col" class="is-end"><?php echo esc_html( $with_taxes ? __( 'Price before VAT', 'digicommerce' ) : __( 'Price', 'digicommerce' ) ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $order['items'] as $item ) : ?>
									<tr>
										<td>
											<span class="digicommerce-line-name"><?php echo esc_html( $item['name'] ); ?></span>
											<?php if ( ! empty( $item['variation_name'] ) ) : ?>
												<span class="is-second"><?php echo esc_html( $item['variation_name'] ); ?></span>
											<?php endif; ?>
											<?php
											if ( ! empty( $item['subscription_enabled'] ) ) {
												$period = ! empty( $item['subscription_period'] ) ? $item['subscription_period'] : 'month';
												$terms  = array( isset( $periods[ $period ] ) ? $periods[ $period ] : $period );
												if ( ! empty( $item['subscription_signup_fee'] ) && (float) $item['subscription_signup_fee'] > 0 ) {
													/* translators: %s: signup fee */
													$terms[] = sprintf( __( 'signup fee of %s', 'digicommerce' ), wp_strip_all_tags( $product->format_price( $item['subscription_signup_fee'] ) ) );
												}
												if ( ! empty( $item['subscription_free_trial']['duration'] ) && (int) $item['subscription_free_trial']['duration'] > 0 ) {
													/* translators: 1: free trial length, 2: unit of the free trial */
													$terms[] = sprintf( __( '%1$d %2$s free trial', 'digicommerce' ), (int) $item['subscription_free_trial']['duration'], $trials[ $item['subscription_free_trial']['period'] ] ?? $item['subscription_free_trial']['period'] );
												}
												echo '<span class="is-second">' . esc_html( implode( ', ', $terms ) ) . '</span>';
											}
											?>
										</td>
										<td class="is-figure"><?php echo wp_kses_post( $product->format_price( (float) $item['price'], 'price' ) ); ?></td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
						<dl class="digicommerce-totals">
							<div>
								<dt><?php esc_html_e( 'Subtotal', 'digicommerce' ); ?></dt>
								<dd><?php echo wp_kses_post( $product->format_price( $subtotal, 'price' ) ); ?></dd>
							</div>
							<?php if ( $discount > 0 ) : ?>
								<div>
									<dt>
										<?php
										$share = 'percentage' === $order['discount_type'] && (float) $order['subtotal'] > 0 ? ' ' . round( $discount / (float) $order['subtotal'] * 100, 2 ) . '%' : '';
										/* translators: %s: coupon code */
										echo esc_html( sprintf( __( 'Coupon %s', 'digicommerce' ), $order['discount_code'] . $share ) );
										?>
									</dt>
									<dd>-<?php echo wp_kses_post( $product->format_price( $discount, 'discount' ) ); ?></dd>
								</div>
							<?php endif; ?>
							<?php if ( $with_taxes || $vat > 0 ) : ?>
								<div>
									<dt>
										<?php
										$rate = (float) $order['vat_rate'] > 0 ? ' (' . round( (float) $order['vat_rate'] * 100, 2 ) . '%)' : '';
										echo esc_html( __( 'VAT', 'digicommerce' ) . $rate );
										?>
									</dt>
									<dd><?php echo wp_kses_post( $product->format_price( $vat, 'vat' ) ); ?></dd>
								</div>
							<?php endif; ?>
							<div class="is-total">
								<dt><?php esc_html_e( 'Total paid', 'digicommerce' ); ?></dt>
								<dd><?php echo wp_kses_post( $product->format_price( $order['total'], 'total' ) ); ?></dd>
							</div>
						</dl>
					</section>

					<section class="digicommerce-panel-section">
						<div class="digicommerce-panel-head">
							<h2><?php esc_html_e( 'Billing details', 'digicommerce' ); ?></h2>
							<button type="button" class="digicommerce-link-button" id="digicommerce-billing-edit" aria-expanded="false" aria-controls="digicommerce-billing-fields"><?php esc_html_e( 'Change', 'digicommerce' ); ?></button>
						</div>
						<?php
						$countries    = DigiCommerce()->get_countries();
						$country_code = $billing['country'] ?? '';
						$place        = trim( implode( ' ', array_filter( array( $billing['postcode'] ?? '', $billing['city'] ?? '' ) ) ) );
						$shown        = array_filter(
							array(
								__( 'Name', 'digicommerce' )       => trim( ( $billing['first_name'] ?? '' ) . ' ' . ( $billing['last_name'] ?? '' ) ),
								__( 'Email', 'digicommerce' )      => $billing['email'] ?? '',
								__( 'Phone', 'digicommerce' )      => $billing['phone'] ?? '',
								__( 'Company', 'digicommerce' )    => $billing['company'] ?? '',
								__( 'VAT number', 'digicommerce' ) => $billing['vat_number'] ?? '',
								__( 'Address', 'digicommerce' )    => implode( ', ', array_filter( array( $billing['address'] ?? '', $place, $billing['state'] ?? '', isset( $countries[ $country_code ] ) ? $countries[ $country_code ]['name'] : $country_code ) ) ),
							)
						);
						?>
						<dl class="digicommerce-facts is-wide" id="digicommerce-billing-view">
							<?php foreach ( $shown as $fact_name => $fact_value ) : ?>
								<div>
									<dt><?php echo esc_html( $fact_name ); ?></dt>
									<dd><?php echo esc_html( $fact_value ); ?></dd>
								</div>
							<?php endforeach; ?>
						</dl>
						<div class="digicommerce-fields" id="digicommerce-billing-fields" hidden>
							<?php foreach ( $fields as $key => $field ) : ?>
								<p>
									<label for="billing_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $field[0] ); ?></label>
									<input type="<?php echo esc_attr( $field[1] ); ?>" id="billing_<?php echo esc_attr( $key ); ?>" name="billing_<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $billing[ $key ] ?? '' ); ?>">
								</p>
							<?php endforeach; ?>
							<div class="is-full">
								<label for="billing_country"><?php esc_html_e( 'Country', 'digicommerce' ); ?></label>
								<select id="billing_country" name="billing_country" class="digicommerce__search">
									<option value=""><?php esc_html_e( 'Choose a country', 'digicommerce' ); ?></option>
									<?php foreach ( $countries as $code => $country ) : ?>
										<option value="<?php echo esc_attr( $code ); ?>" <?php selected( $billing['country'] ?? '', $code ); ?>><?php echo esc_html( $country['name'] ); ?></option>
									<?php endforeach; ?>
								</select>
							</div>
						</div>
					</section>
				</div>

				<?php if ( $subscription_data ) : ?>
					<?php
					$subscription_link = add_query_arg(
						array(
							'page'     => 'digi-subscriptions',
							'action'   => 'edit',
							'id'       => $subscription_data['id'],
							'_wpnonce' => wp_create_nonce( 'edit_subscription_' . $subscription_data['id'] ),
						),
						admin_url( 'admin.php' )
					);
					?>
					<div class="digicommerce-sheet">
						<section class="digicommerce-panel-section">
							<div class="digicommerce-panel-head">
								<h2><?php esc_html_e( 'Subscription', 'digicommerce' ); ?></h2>
								<a class="digicommerce-button-secondary" href="<?php echo esc_url( $subscription_link ); ?>"><?php esc_html_e( 'Open the subscription', 'digicommerce' ); ?></a>
							</div>
							<dl class="digicommerce-facts is-wide">
								<div>
									<dt><?php esc_html_e( 'Number', 'digicommerce' ); ?></dt>
									<dd><a class="digicommerce-row-link" href="<?php echo esc_url( $subscription_link ); ?>"><?php echo esc_html( $subscription_data['subscription_number'] ); ?></a></dd>
								</div>
								<div>
									<dt><?php esc_html_e( 'Status', 'digicommerce' ); ?></dt>
									<dd><?php echo esc_html( ucfirst( $subscription_data['status'] ) ); ?></dd>
								</div>
								<div>
									<dt><?php esc_html_e( 'Next payment', 'digicommerce' ); ?></dt>
									<dd><?php echo esc_html( $subscription_data['next_payment'] ? date_i18n( get_option( 'date_format' ), strtotime( $subscription_data['next_payment'] ) ) : '' ); ?></dd>
								</div>
								<div>
									<dt><?php esc_html_e( 'Billed', 'digicommerce' ); ?></dt>
									<dd><?php echo esc_html( isset( $periods[ $subscription_data['billing_period'] ] ) ? $periods[ $subscription_data['billing_period'] ] : $subscription_data['billing_period'] ); ?></dd>
								</div>
							</dl>
						</section>
					</div>
				<?php endif; ?>
			</div>

			<div class="digicommerce-entry-side">
				<div class="digicommerce-sheet">
					<section class="digicommerce-panel-section">
						<h2><?php esc_html_e( 'Order', 'digicommerce' ); ?></h2>
						<div class="digicommerce-field">
							<label for="order_status"><?php esc_html_e( 'Status', 'digicommerce' ); ?></label>
							<select id="order_status" name="order_status">
								<?php foreach ( $statuses as $value => $label ) : ?>
									<option value="<?php echo esc_attr( $value ); ?>" <?php selected( $status, $value ); ?>><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<dl class="digicommerce-facts">
							<div>
								<dt><?php esc_html_e( 'Number', 'digicommerce' ); ?></dt>
								<dd><?php echo esc_html( $order['order_number'] ); ?></dd>
							</div>
							<div>
								<dt><?php esc_html_e( 'Date', 'digicommerce' ); ?></dt>
								<dd><?php echo esc_html( date_i18n( get_option( 'date_format' ), $timestamp ) ); ?></dd>
							</div>
							<div>
								<dt><?php esc_html_e( 'Payment', 'digicommerce' ); ?></dt>
								<dd><?php echo esc_html( $method_label ); ?></dd>
							</div>
						</dl>
						<div class="digicommerce-entry-save">
							<span class="spinner"></span>
							<button type="submit" class="digicommerce-button" id="update-order-btn"><?php esc_html_e( 'Save the order', 'digicommerce' ); ?></button>
						</div>
					</section>
				</div>

				<div class="digicommerce-sheet">
					<section class="digicommerce-panel-section">
						<h2><?php esc_html_e( 'Notes', 'digicommerce' ); ?></h2>
						<?php if ( ! empty( $order['notes'] ) ) : ?>
							<ul class="digicommerce-notes">
								<?php foreach ( $order['notes'] as $note ) : ?>
									<li>
										<p><?php echo esc_html( $note['content'] ); ?></p>
										<span class="digicommerce-note-meta">
											<?php
											$written = date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $note['date'] ) );
											/* translators: 1: author name, 2: date of the note */
											echo esc_html( '' !== trim( (string) $note['author'] ) ? sprintf( __( '%1$s, %2$s', 'digicommerce' ), $note['author'], $written ) : $written );
											?>
										</span>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
						<div class="digicommerce-field">
							<label for="order_note"><?php esc_html_e( 'Add a note', 'digicommerce' ); ?></label>
							<textarea id="order_note" name="order_note" rows="3"></textarea>
							<p class="description"><?php esc_html_e( 'Only you see it. It is saved with the order.', 'digicommerce' ); ?></p>
						</div>
					</section>
				</div>
			</div>
		</div>
	</form>
</div>
