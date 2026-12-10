<?php
/**
 * Orders section template for My Account page
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/sections/orders.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

// Get user's orders
$orders = DigiCommerce_Orders::instance()->get_user_orders(
	get_current_user_id(),
	array(
		'status'  => array( 'processing', 'completed', 'cancelled', 'refunded' ),
		'orderby' => 'date_created',
		'order'   => 'DESC',
	)
);

$product = DigiCommerce_Product::instance();

$allowed_html = array(
	'span' => array(
		'class' => array(),
	),
	's'    => array(),
);

$status_words = array(
	'completed'  => __( 'Completed', 'digicommerce' ),
	'processing' => __( 'Processing', 'digicommerce' ),
	'cancelled'  => __( 'Cancelled', 'digicommerce' ),
	'refunded'   => __( 'Refunded', 'digicommerce' ),
);

// The files of every paid order, newest order first, one line per file.
$downloads = '';
foreach ( $orders as $order ) { // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	if ( ! in_array( $order['status'], array( 'completed', 'processing' ), true ) ) {
		continue;
	}
	// A renewal holds the files of its first order, listed there and closed with the subscription.
	if ( DigiCommerce_Orders::instance()->get_order_meta( $order['order_id'], '_renewal_of' ) ) {
		continue;
	}
	ob_start();
	DigiCommerce()->get_template(
		'account/sections/order-downloads.php',
		array(
			'order_data'        => DigiCommerce_Orders::instance()->get_order( $order['order_id'] ),
			'with_product'      => true,
			'show_instructions' => false,
		)
	);
	$downloads .= ob_get_clean();
}
?>

<section class="dc-section">
	<h1><?php esc_html_e( 'Orders', 'digicommerce' ); ?></h1>

	<?php if ( ! empty( $orders ) ) : ?>
		<table class="dc-table">
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e( 'Order', 'digicommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Product', 'digicommerce' ); ?></th>
					<th scope="col" class="is-hide-phone"><?php esc_html_e( 'Date', 'digicommerce' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Status', 'digicommerce' ); ?></th>
					<th scope="col" class="is-figure"><?php esc_html_e( 'Total', 'digicommerce' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $orders as $order ) : // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
					$order_link = add_query_arg(
						array(
							'section'    => 'orders',
							'view-order' => $order['order_id'],
						),
						get_permalink()
					);

					// What was bought: each product with its option.
					$item_names = array();
					foreach ( (array) ( $order['items'] ?? array() ) as $item ) {
						$item_name = $item['name'] ?? '';
						if ( ! empty( $item['variation_name'] ) ) {
							/* translators: 1: product name, 2: name of the chosen option */
							$item_name = sprintf( __( '%1$s, %2$s', 'digicommerce' ), $item_name, $item['variation_name'] );
						}
						$item_names[] = $item_name;
					}

					// A subscription still in its free trial says until when.
					$order_status = $order['status'];
					$status_text  = $status_words[ $order_status ] ?? ucfirst( $order_status );
					$status_class = in_array( $order_status, array( 'processing' ), true ) ? 'dc-status' : 'dc-status is-quiet';
					if ( 'completed' === $order_status ) {
						foreach ( (array) ( $order['items'] ?? array() ) as $item ) {
							$trial = maybe_unserialize( $item['subscription_free_trial'] ?? '' );
							if ( ! empty( $item['subscription_enabled'] ) && is_array( $trial ) && ! empty( $trial['duration'] ) ) {
								$trial_end = strtotime( '+' . absint( $trial['duration'] ) . ' ' . sanitize_key( $trial['period'] ?? 'days' ), strtotime( $order['date_created'] ) );
								if ( $trial_end && $trial_end > time() ) {
									/* translators: %s: date the free trial ends */
									$status_text  = sprintf( __( 'Free trial until %s', 'digicommerce' ), date_i18n( get_option( 'date_format' ), $trial_end ) );
									$status_class = 'dc-status';
								}
							}
						}
					}

					$total = $product->format_price( $order['total'], 'order-price' );
					if ( 'refunded' === $order_status ) {
						$total = '<s>' . $total . '</s>';
					}
					?>
					<tr>
						<td><a href="<?php echo esc_url( $order_link ); ?>"><?php echo esc_html( $order['order_number'] ); ?></a></td>
						<td><?php echo esc_html( implode( ', ', array_filter( $item_names ) ) ); ?></td>
						<td class="is-hide-phone"><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $order['date_created'] ) ) ); ?></td>
						<td><span class="<?php echo esc_attr( $status_class ); ?>"><?php echo esc_html( $status_text ); ?></span></td>
						<td class="is-figure"><?php echo wp_kses( $total, $allowed_html ); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php else : ?>
		<p class="dc-muted"><?php esc_html_e( 'You have no order yet, and your purchases will show here.', 'digicommerce' ); ?></p>
	<?php endif; ?>
</section>

<?php if ( '' !== trim( $downloads ) ) : ?>
	<section class="dc-section">
		<h2><?php esc_html_e( 'Downloads', 'digicommerce' ); ?></h2>
		<ul class="dc-lines">
			<?php echo $downloads; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in order-downloads.php. ?>
		</ul>
	</section>
<?php endif; ?>
