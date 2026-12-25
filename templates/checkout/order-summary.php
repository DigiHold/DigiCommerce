<?php
/**
 * Order summary of the checkout: the lines, the totals and the payments that follow. The checkout draws it again
 * when a line is removed.
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/order-summary.php
 *
 * @var array $summary       Figures from DigiCommerce_Checkout::summary().
 * @var bool  $minimal_style Whether the checkout uses its one column style.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$product      = DigiCommerce_Product::instance();
$remove_taxes = DigiCommerce()->get_option( 'remove_taxes' );
$can_remove   = ! DigiCommerce()->get_option( 'remove_product' );
$discount     = $summary['discount'];
$has_trial    = $summary['trial'] > 0.001;
$money        = array(
	'decimals' => (int) DigiCommerce()->get_option( 'num_decimals', '2' ),
	'dec'      => (string) DigiCommerce()->get_option( 'decimal_sep', '.' ),
	'thou'     => (string) DigiCommerce()->get_option( 'thousand_sep', ',' ),
);
$periods      = array(
	'day'   => __( 'a day', 'digicommerce' ),
	'week'  => __( 'a week', 'digicommerce' ),
	'month' => __( 'a month', 'digicommerce' ),
	'year'  => __( 'a year', 'digicommerce' ),
);
$allowed      = array(
	'span'   => array(
		'class'             => array(),
		'data-dc-recurring' => array(),
		'data-amount'       => array(),
	),
	'strong' => array(),
);

// The payments after today, one sentence for each subscription.
$next = array();
foreach ( $summary['recurring'] as $payment ) {
	$amount = sprintf(
		/* translators: 1: price, 2: period, like "a year" */
		__( '%1$s %2$s', 'digicommerce' ),
		'<span data-dc-recurring="1" data-amount="' . esc_attr( $payment['amount'] ) . '">' . $product->format_price( $payment['amount'] * ( 1 + $summary['rate'] ), 'recurring-price' ) . '</span>',
		esc_html( $periods[ $payment['period'] ] ?? $payment['period'] )
	);
	$date = wp_date( get_option( 'date_format' ), $payment['date'] );
	if ( count( $summary['lines'] ) > 1 ) {
		/* translators: 1: price and period, 2: product name, 3: date */
		$sentence = sprintf( __( 'Then %1$s for %2$s, from %3$s.', 'digicommerce' ), '<strong>' . $amount . '</strong>', esc_html( $payment['name'] ), esc_html( $date ) );
	} else {
		/* translators: 1: price and period, 2: date */
		$sentence = sprintf( __( 'Then %1$s from %2$s.', 'digicommerce' ), '<strong>' . $amount . '</strong>', esc_html( $date ) );
	}
	if ( $payment['trial'] ) {
		$sentence .= ' ' . esc_html__( 'Cancel before that day and nothing is charged.', 'digicommerce' );
	}
	$next[] = $sentence;
}

if ( $minimal_style ) :
	$shop = DigiCommerce()->get_option( 'business_name' );
	$shop = $shop ? $shop : get_bloginfo( 'name' );
	?>
	<div class="dc-till-head">
		<?php /* translators: %s: name of the shop */ ?>
		<p class="dc-till-shop"><?php echo esc_html( sprintf( _x( 'Pay %s', 'name of the shop', 'digicommerce' ), $shop ) ); ?></p>
		<p class="dc-price-hero" data-dc-total><?php echo wp_kses_post( $product->format_price( $summary['total'] ) ); ?></p>
		<?php foreach ( $next as $sentence ) : ?>
			<p class="dc-till-next"><?php echo wp_kses( $sentence, $allowed ); ?></p>
		<?php endforeach; ?>
	</div>

	<ul class="dc-till-lines">
		<?php foreach ( $summary['lines'] as $line ) : ?>
			<li class="cart-item" data-item-index="<?php echo esc_attr( $line['index'] ); ?>">
				<span class="dc-line-name"><?php echo esc_html( $line['name'] ); ?></span>
				<span class="dc-line-amount"><?php echo wp_kses_post( $product->format_price( $line['amount'], 'product-price' ) ); ?></span>
				<?php if ( '' !== $line['meta'] ) : ?>
					<span class="dc-line-meta"><?php echo esc_html( $line['meta'] ); ?></span>
				<?php endif; ?>
				<?php if ( $can_remove ) : ?>
					<?php /* translators: %s: product name */ ?>
					<button type="button" class="dc-till-remove remove-item-btn" data-index="<?php echo esc_attr( $line['index'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'digicommerce' ), $line['name'] ) ); ?>"><?php esc_html_e( 'Remove', 'digicommerce' ); ?></button>
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
<?php else : ?>
	<ul class="dc-lines">
		<?php foreach ( $summary['lines'] as $line ) : ?>
			<li class="cart-item" data-item-index="<?php echo esc_attr( $line['index'] ); ?>">
				<div class="<?php echo $line['thumb'] ? 'dc-line-thumb' : 'dc-line-text'; ?>">
					<?php if ( $line['thumb'] ) : ?>
						<img src="<?php echo esc_url( $line['thumb'] ); ?>" alt="" width="56" height="42" loading="lazy">
					<?php endif; ?>
					<div>
						<p class="dc-line-name"><?php echo esc_html( $line['name'] ); ?></p>
						<?php if ( '' !== $line['meta'] ) : ?>
							<p class="dc-line-meta"><?php echo esc_html( $line['meta'] ); ?></p>
						<?php endif; ?>
						<?php if ( $can_remove ) : ?>
							<?php /* translators: %s: product name */ ?>
							<button type="button" class="dc-line-remove remove-item-btn" data-index="<?php echo esc_attr( $line['index'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Remove %s', 'digicommerce' ), $line['name'] ) ); ?>"><?php esc_html_e( 'Remove', 'digicommerce' ); ?></button>
						<?php endif; ?>
					</div>
				</div>
				<p class="dc-line-amount"><?php echo wp_kses_post( $product->format_price( $line['amount'], 'product-price' ) ); ?></p>
			</li>
		<?php endforeach; ?>
	</ul>
<?php endif; ?>

<dl class="dc-totals<?php echo $minimal_style ? ' dc-till-totals' : ''; ?>" id="dc-totals" data-today="<?php echo esc_attr( $summary['today'] ); ?>" data-money="<?php echo esc_attr( wp_json_encode( $money ) ); ?>">
	<dt data-dc-subtotal><?php esc_html_e( 'Subtotal', 'digicommerce' ); ?></dt>
	<dd id="cart-subtotal" data-dc-subtotal><?php echo wp_kses_post( $product->format_price( $summary['full'], 'subtotal-price' ) ); ?></dd>

	<?php if ( $has_trial ) : ?>
		<dt><?php echo esc_html( $summary['trial_label'] ); ?></dt>
		<dd class="is-discount">&minus;<?php echo wp_kses_post( $product->format_price( $summary['trial'], 'trial-price' ) ); ?></dd>
	<?php endif; ?>

	<?php /* translators: %s: coupon code */ ?>
	<dt data-dc-discount<?php echo $summary['off'] > 0 ? '' : ' hidden'; ?>><?php echo wp_kses( sprintf( __( 'Coupon %s', 'digicommerce' ), '<span id="dc-coupon-code">' . esc_html( $discount['code'] ?? '' ) . '</span>' ), array( 'span' => array( 'id' => array() ) ) ); ?></dt>
	<dd id="cart-discount" class="is-discount" data-dc-discount<?php echo $summary['off'] > 0 ? '' : ' hidden'; ?>>&minus;<?php echo wp_kses_post( $product->format_price( $summary['off'], 'discount-amount' ) ); ?></dd>

	<?php if ( ! $remove_taxes ) : ?>
		<dt id="vat_section"><?php esc_html_e( 'VAT', 'digicommerce' ); ?> <span id="vat_rate"><?php echo esc_html( rtrim( rtrim( number_format( $summary['rate'] * 100, 3, '.', '' ), '0' ), '.' ) . '%' ); ?></span></dt>
		<dd id="cart-vat"><?php echo wp_kses_post( $product->format_price( $summary['vat'], 'vat-price' ) ); ?></dd>
	<?php endif; ?>

	<dt class="is-total"><?php echo $has_trial ? esc_html__( 'Due today', 'digicommerce' ) : esc_html__( 'Total', 'digicommerce' ); ?></dt>
	<dd class="is-total" id="cart-total" data-dc-total data-current-total="<?php echo esc_attr( $summary['total'] ); ?>" data-discount-raw="<?php echo esc_attr( $discount['amount'] ?? 0 ); ?>" data-discount-type="<?php echo esc_attr( $discount['type'] ?? 'fixed' ); ?>"><?php echo wp_kses_post( $product->format_price( $summary['total'], 'total-price' ) ); ?></dd>
</dl>

<?php if ( ! $minimal_style ) : ?>
	<?php foreach ( $next as $sentence ) : ?>
		<p class="dc-receipt-next"><?php echo wp_kses( $sentence, $allowed ); ?></p>
	<?php endforeach; ?>
<?php endif; ?>
