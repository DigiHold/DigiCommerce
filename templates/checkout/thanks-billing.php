<?php
/**
 * Thank you page: the invoice, who is billed and who sells, with the PDF of the invoice.
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/thanks-billing.php
 *
 * @var int   $order_id Order ID.
 * @var array $view     From DigiCommerce_Order_Details_Block::view().
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

DigiCommerce_Order_Receipt_Block::enqueue_scripts();
?>
<section class="dc-section dc-thanks-billing" data-dc-invoice="1">
	<?php if ( $view['logo'] ) : ?>
		<img class="dc-invoice-logo" src="<?php echo esc_url( $view['logo'] ); ?>" alt="" data-dc-invoice-show hidden>
	<?php endif; ?>
	<div>
		<?php /* translators: %s: invoice number */ ?>
		<h2 class="pdf-id"><?php echo esc_html( sprintf( __( 'Invoice %s', 'digicommerce' ), $view['number'] ) ); ?></h2>
		<p class="dc-muted" data-dc-invoice-show hidden><?php echo esc_html( $view['date'] ); ?></p>
	</div>
	<div class="dc-parties">
		<div>
			<h3><?php esc_html_e( 'Billed to', 'digicommerce' ); ?></h3>
			<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $view['billed'] ) ), array( 'br' => array() ) ); ?></address>
		</div>
		<?php if ( $view['sold'] ) : ?>
			<div>
				<h3><?php esc_html_e( 'Sold by', 'digicommerce' ); ?></h3>
				<address><?php echo wp_kses( implode( '<br>', array_map( 'esc_html', $view['sold'] ) ), array( 'br' => array() ) ); ?></address>
			</div>
		<?php endif; ?>
	</div>
	<div class="dc-actions no-invoice">
		<button type="button" class="dc-button-secondary download-pdf" data-order="<?php echo esc_attr( $order_id ); ?>" data-file="<?php echo esc_attr( sanitize_file_name( ltrim( (string) $view['number'], '#' ) ) ); ?>">
			<span class="text"><?php esc_html_e( 'Download the invoice', 'digicommerce' ); ?></span>
		</button>
		<?php if ( $view['order_url'] ) : ?>
			<a class="dc-small" href="<?php echo esc_url( $view['order_url'] ); ?>"><?php esc_html_e( 'See this order in your account', 'digicommerce' ); ?></a>
		<?php endif; ?>
	</div>
</section>
