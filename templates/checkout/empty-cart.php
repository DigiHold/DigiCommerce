<?php
/**
 * Empty cart template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/checkout/empty-cart.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

// Texts of the Checkout settings; the words of earlier versions give way to the current ones.
$empty_cart_title       = DigiCommerce()->get_option( 'empty_cart_title', '' );
$empty_cart_text        = DigiCommerce()->get_option( 'empty_cart_text', '' );
$empty_cart_button_text = DigiCommerce()->get_option( 'empty_cart_button_text', '' );
$empty_cart_button_url  = DigiCommerce()->get_option( 'empty_cart_button_url', '' );

if ( '' === trim( wp_strip_all_tags( (string) $empty_cart_title ) ) ) {
	$empty_cart_title = __( 'Your cart is empty', 'digicommerce' );
}
if ( '' === trim( wp_strip_all_tags( (string) $empty_cart_text ) ) || in_array( $empty_cart_text, array( "Looks like you haven't added any products to your cart yet.", 'Looks like you haven\\\'t added any products to your cart yet.' ), true ) ) {
	$empty_cart_text = __( 'Products you add from the shop show up here, ready to pay.', 'digicommerce' );
}
if ( '' === trim( wp_strip_all_tags( (string) $empty_cart_button_text ) ) || 'Browse Products' === $empty_cart_button_text ) {
	$empty_cart_button_text = __( 'Browse the shop', 'digicommerce' );
}
if ( empty( $empty_cart_button_url ) ) {
	$archive               = get_post_type_archive_link( 'digi_product' );
	$empty_cart_button_url = $archive ? $archive : home_url( '/' );
}

$account_page_id = DigiCommerce()->get_option( 'account_page_id' );

// A few products of the shop, the latest first, unless the shop hides them.
$more = DigiCommerce()->get_option( 'empty_cart_hide_products' ) ? array() : get_posts(
	array(
		'post_type'      => 'digi_product',
		'post_status'    => 'publish',
		'posts_per_page' => 3,
		'orderby'        => 'date',
		'order'          => 'DESC',
		'no_found_rows'  => true,
	)
);
?>

<div class="dc-empty">
	<div class="dc-empty-message">
		<h1><?php echo wp_kses_post( $empty_cart_title ); ?></h1>
		<p><?php echo wp_kses_post( $empty_cart_text ); ?></p>
		<a id="browse-products" class="dc-button" href="<?php echo esc_url( $empty_cart_button_url ); ?>"><?php echo wp_kses_post( $empty_cart_button_text ); ?></a>
		<?php if ( $account_page_id ) : ?>
			<p class="dc-muted dc-small">
				<?php
				printf(
					/* translators: %s: link to the account page */
					esc_html__( 'Your past orders and their downloads are in %s.', 'digicommerce' ),
					'<a href="' . esc_url( get_permalink( $account_page_id ) ) . '">' . esc_html__( 'your account', 'digicommerce' ) . '</a>'
				);
				?>
			</p>
		<?php endif; ?>
	</div>

	<?php if ( $more ) : ?>
		<section class="dc-section dc-empty-more">
			<h2><?php esc_html_e( 'From the shop', 'digicommerce' ); ?></h2>
			<ul class="dc-grid is-cols-3" style="--dc-columns: 3">
				<?php
				foreach ( $more as $item ) :
					$price = method_exists( 'DigiCommerce_Add_To_Cart_Block', 'tile_price_html' ) ? DigiCommerce_Add_To_Cart_Block::tile_price_html( $item->ID ) : '';
					$line  = method_exists( 'DigiCommerce_Products_Grid_Block', 'tile_line' ) ? DigiCommerce_Products_Grid_Block::tile_line( $item->ID ) : '';
					?>
					<li>
						<a class="dc-tile" href="<?php echo esc_url( get_permalink( $item ) ); ?>">
							<?php
							// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Image markup built by WordPress.
							echo has_post_thumbnail( $item ) ? get_the_post_thumbnail( $item, 'medium_large', array( 'alt' => '', 'loading' => 'lazy' ) ) : '<span class="dc-tile-blank" aria-hidden="true"></span>';
							?>
							<div class="dc-tile-text">
								<h3><?php echo esc_html( get_the_title( $item ) ); ?></h3>
								<?php if ( '' !== $price ) : ?>
									<p class="dc-tile-price"><?php echo wp_kses_post( $price ); ?></p>
								<?php endif; ?>
								<?php if ( '' !== $line ) : ?>
									<p class="dc-tile-line"><?php echo esc_html( $line ); ?></p>
								<?php endif; ?>
							</div>
						</a>
					</li>
				<?php endforeach; ?>
			</ul>
		</section>
	<?php endif; ?>
</div>
