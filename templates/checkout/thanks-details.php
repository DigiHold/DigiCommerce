<?php
/**
 * Thank you page: the downloads and the license keys, then the receipt on the side with what follows it.
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/thanks-details.php
 *
 * @var int    $order_id   Order ID.
 * @var string $token      Order token of the link.
 * @var array  $order_data Order.
 * @var array  $view       From DigiCommerce_Order_Details_Block::view().
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$product = DigiCommerce_Product::instance();
$copy    = array(
	'copy'   => __( 'Copy', 'digicommerce' ),
	'copied' => __( 'Copied', 'digicommerce' ),
);

DigiCommerce_Order_Receipt_Block::enqueue_scripts();
?>
<div class="dc-thanks-files">
	<?php if ( $view['downloads'] ) : ?>
		<section class="dc-section dc-downloads">
			<h2><?php esc_html_e( 'Downloads', 'digicommerce' ); ?></h2>
			<ul class="dc-lines dc-file-list">
				<?php foreach ( $view['downloads'] as $group ) : ?>
					<?php if ( $group['files'] ) : ?>
						<li>
							<div>
								<p class="dc-line-name"><?php echo esc_html( $group['file_name'] ); ?></p>
								<?php if ( $group['meta'] ) : ?>
									<p class="dc-line-meta"><?php echo esc_html( $group['meta'] ); ?></p>
								<?php endif; ?>
								<?php if ( $group['bundle'] ) : ?>
									<?php /* translators: %s: name of the bundle */ ?>
									<p class="dc-line-meta"><?php echo esc_html( sprintf( __( 'Included in %s', 'digicommerce' ), $group['bundle'] ) ); ?></p>
								<?php endif; ?>
							</div>
							<div class="dc-file-get">
								<?php if ( count( $group['files'] ) > 1 ) : ?>
									<div class="dc-field">
										<?php /* translators: %s: product name */ ?>
										<select name="file_select" id="file_select_<?php echo esc_attr( $group['product_id'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'File of %s', 'digicommerce' ), $group['name'] ) ); ?>">
											<?php foreach ( $group['files'] as $file ) : ?>
												<?php
												$label = DigiCommerce_Order_Details_Block::file_name( $file );
												if ( ! empty( $file['versions'] ) && is_array( $file['versions'] ) ) {
													$last = end( $file['versions'] );
													if ( ! empty( $last['version'] ) ) {
														/* translators: %s: version number */
														$label = sprintf( __( 'Version %s', 'digicommerce' ), $last['version'] );
													}
												}
												?>
												<option value="<?php echo esc_attr( $file['id'] ); ?>"><?php echo esc_html( $label ); ?></option>
											<?php endforeach; ?>
										</select>
									</div>
									<button type="button" class="dc-button-secondary download-item" data-order="<?php echo esc_attr( $order_id ); ?>" data-token="<?php echo esc_attr( $token ); ?>">
										<span class="text"><?php esc_html_e( 'Download', 'digicommerce' ); ?></span>
									</button>
								<?php else : ?>
									<?php /* translators: %s: file name */ ?>
									<button type="button" class="dc-button-secondary download-item" data-file="<?php echo esc_attr( $group['files'][0]['id'] ); ?>" data-order="<?php echo esc_attr( $order_id ); ?>" data-token="<?php echo esc_attr( $token ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Download %s', 'digicommerce' ), $group['file_name'] ) ); ?>">
										<span class="text"><?php esc_html_e( 'Download', 'digicommerce' ); ?></span>
									</button>
								<?php endif; ?>
							</div>
						</li>
					<?php else : ?>
						<li>
							<div>
								<p class="dc-line-name"><?php echo esc_html( $group['name'] ); ?></p>
								<?php if ( $group['bundle'] ) : ?>
									<?php /* translators: %s: name of the bundle */ ?>
									<p class="dc-line-meta"><?php echo esc_html( sprintf( __( 'Included in %s', 'digicommerce' ), $group['bundle'] ) ); ?></p>
								<?php endif; ?>
							</div>
						</li>
					<?php endif; ?>
					<?php if ( '' !== $group['instructions'] ) : ?>
						<li class="dc-instructions-line">
							<div class="dc-instructions">
								<h3><?php esc_html_e( 'Instructions', 'digicommerce' ); ?></h3>
								<?php echo wp_kses_post( wpautop( esc_html( $group['instructions'] ) ) ); ?>
							</div>
						</li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>

	<?php if ( $view['licenses'] ) : ?>
		<section class="dc-section dc-licenses">
			<h2><?php echo esc_html( _n( 'License key', 'License keys', count( $view['licenses'] ), 'digicommerce' ) ); ?></h2>
			<div>
				<?php foreach ( $view['licenses'] as $index => $license ) : ?>
					<div class="dc-license">
						<p class="dc-line-name"><?php echo esc_html( $license['name'] ); ?></p>
						<div class="dc-copy">
							<code id="dc-license-<?php echo esc_attr( $index ); ?>"><?php echo esc_html( $license['key'] ); ?></code>
							<?php /* translators: %s: product name */ ?>
							<button type="button" data-dc-copy="dc-license-<?php echo esc_attr( $index ); ?>" data-copied="<?php echo esc_attr( $copy['copied'] ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Copy the license key of %s', 'digicommerce' ), $license['product'] ) ); ?>"><?php echo esc_html( $copy['copy'] ); ?></button>
						</div>
						<?php
						/* translators: %s: product name */
						$note = sprintf( __( 'Enter it on your site to receive the updates of %s.', 'digicommerce' ), $license['product'] );
						?>
						<?php /** This filter is documented in templates/account/sections/view-order.php */ ?>
						<p class="dc-help"><?php echo esc_html( apply_filters( 'digicommerce_license_key_note', $note, $license, 'thanks' ) ); ?></p>
					</div>
				<?php endforeach; ?>
			</div>
			<?php if ( $view['licenses_url'] ) : ?>
				<a class="dc-small" href="<?php echo esc_url( $view['licenses_url'] ); ?>"><?php esc_html_e( 'Manage your licenses', 'digicommerce' ); ?></a>
			<?php endif; ?>
		</section>
	<?php endif; ?>
</div>

<div class="dc-thanks-side">
	<div class="dc-receipt" data-dc-invoice="2">
		<div class="dc-receipt-head">
			<?php /* translators: %s: order number */ ?>
			<h2><?php echo esc_html( sprintf( __( 'Order %s', 'digicommerce' ), $view['number'] ) ); ?></h2>
			<span class="dc-status"><?php echo esc_html( $view['status'] ); ?></span>
		</div>
		<ul class="dc-lines">
			<?php foreach ( $view['lines'] as $line ) : ?>
				<li>
					<div class="<?php echo $line['thumb'] ? 'dc-line-thumb' : 'dc-line-text'; ?>">
						<?php if ( $line['thumb'] ) : ?>
							<img src="<?php echo esc_url( $line['thumb'] ); ?>" alt="" width="56" height="42" loading="lazy">
						<?php endif; ?>
						<div>
							<p class="dc-line-name"><?php echo esc_html( $line['name'] ); ?></p>
							<?php if ( '' !== $line['meta'] ) : ?>
								<p class="dc-line-meta"><?php echo esc_html( $line['meta'] ); ?></p>
							<?php endif; ?>
						</div>
					</div>
					<p class="dc-line-amount"><?php echo wp_kses_post( $product->format_price( $line['amount'] ) ); ?></p>
				</li>
			<?php endforeach; ?>
		</ul>
		<dl class="dc-totals">
			<?php if ( $view['taxes'] || $view['discount'] > 0 ) : ?>
				<dt><?php esc_html_e( 'Subtotal', 'digicommerce' ); ?></dt>
				<dd><?php echo wp_kses_post( $product->format_price( $view['subtotal'] ) ); ?></dd>
			<?php endif; ?>
			<?php if ( $view['discount'] > 0 ) : ?>
				<?php /* translators: %s: coupon code */ ?>
				<dt><?php echo esc_html( '' !== $view['coupon'] ? sprintf( __( 'Coupon %s', 'digicommerce' ), $view['coupon'] ) : __( 'Coupon', 'digicommerce' ) ); ?></dt>
				<dd class="is-discount">&minus;<?php echo wp_kses_post( $product->format_price( $view['discount'] ) ); ?></dd>
			<?php endif; ?>
			<?php if ( $view['taxes'] ) : ?>
				<?php /* translators: %s: VAT rate, like 20% */ ?>
				<dt><?php echo esc_html( sprintf( __( 'VAT %s', 'digicommerce' ), rtrim( rtrim( number_format( $view['vat_rate'] * 100, 2, '.', '' ), '0' ), '.' ) . '%' ) ); ?></dt>
				<dd><?php echo wp_kses_post( $product->format_price( $view['vat'] ) ); ?></dd>
			<?php endif; ?>
			<dt class="is-total"><?php esc_html_e( 'Total paid', 'digicommerce' ); ?></dt>
			<dd class="is-total"><?php echo wp_kses_post( $product->format_price( $view['total'] ) ); ?></dd>
		</dl>
		<?php foreach ( $view['next'] as $payment ) : ?>
			<p class="dc-receipt-next">
				<?php
				$amount = '<strong>' . wp_kses_post( $product->format_price( $payment['amount'] ) ) . ' ' . esc_html( $payment['period'] ) . '</strong>';
				if ( count( $view['lines'] ) > 1 ) {
					/* translators: 1: price and period, 2: product name, 3: date */
					$sentence = sprintf( esc_html__( 'Then %1$s for %2$s, from %3$s.', 'digicommerce' ), $amount, esc_html( $payment['name'] ), esc_html( wp_date( get_option( 'date_format' ), $payment['date'] ) ) );
				} else {
					/* translators: 1: price and period, 2: date */
					$sentence = sprintf( esc_html__( 'Then %1$s from %2$s.', 'digicommerce' ), $amount, esc_html( wp_date( get_option( 'date_format' ), $payment['date'] ) ) );
				}
				echo wp_kses_post( $sentence );
				?>
			</p>
		<?php endforeach; ?>
	</div>

	<?php
	/**
	 * Under the receipt of the thank you page. DigiCommerce Pro shows its offer here.
	 *
	 * @param array $order_data Order.
	 */
	do_action( 'digicommerce_payment_success_after_thanks', $order_data );
	?>
</div>
