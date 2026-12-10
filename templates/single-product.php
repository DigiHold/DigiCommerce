<?php
/**
 * Single product template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/single-product.php
 *
 * Receives $product_id, $price_mode, $single_price, $price_variations, $files, $has_files, $currency and $currency_position.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

get_header();

if ( have_posts() ) {
	the_post();
}

$product             = DigiCommerce_Product::instance();
$product_description = get_post_meta( $product_id, 'digi_product_description', true );
$features            = get_post_meta( $product_id, 'digi_features', true );
$gallery_html        = DigiCommerce_Product_Gallery_Block::gallery_html( $product_id );
$features_html       = is_array( $features ) ? DigiCommerce_Product_Features_Block::features_html( $features ) : '';
$facts_rows          = DigiCommerce_Product_Meta_Block::facts_rows( $product_id );
$has_content         = '' !== trim( (string) get_post_field( 'post_content', $product_id ) );
?>

<?php do_action( 'digicommerce_before_wrapper' ); ?>

<div class="dc dc-product-page digicommerce-single-product">
	<?php echo DigiCommerce_Product_Meta_Block::crumbs_html( $product_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>

	<div class="dc-product<?php echo '' === $gallery_html ? ' has-no-media' : ''; ?>">
		<?php if ( '' !== $gallery_html ) : ?>
			<div class="product-gallery">
				<?php echo $gallery_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
			</div>
		<?php endif; ?>

		<div class="dc-buy">
			<?php do_action( 'digicommerce_before_single_product_summary' ); ?>

			<div class="dc-buy-head">
				<h1 class="dc-product-title"><?php the_title(); ?></h1>

				<?php do_action( 'digicommerce_after_single_product_title' ); ?>

				<?php if ( ! empty( $product_description ) ) : ?>
					<div class="dc-buy-lead">
						<?php echo wp_kses_post( wpautop( $product_description ) ); ?>
					</div>
				<?php endif; ?>
			</div>

			<?php echo DigiCommerce_Add_To_Cart_Block::hero_html( $product_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>

			<?php do_action( 'digicommerce_single_product_summary' ); ?>

			<?php echo DigiCommerce_Add_To_Cart_Block::form_html( $product_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>

			<?php if ( '' !== $facts_rows ) : ?>
				<dl class="dc-facts">
					<?php echo $facts_rows; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
				</dl>
			<?php endif; ?>

			<?php echo DigiCommerce_Product_Share_Block::share_html( $product_id, array( 'facebook', 'twitter', 'pinterest', 'email' ), __( 'Share', 'digicommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>

			<?php do_action( 'digicommerce_after_single_product_summary' ); ?>
		</div>
	</div>

	<?php if ( $has_content || '' !== $features_html ) : ?>
		<div class="dc-product-more">
			<?php if ( $has_content ) : ?>
				<section class="dc-section product-description">
					<h2><?php esc_html_e( 'About this product', 'digicommerce' ); ?></h2>
					<div class="dc-prose">
						<?php the_content(); ?>
					</div>
				</section>
			<?php endif; ?>

			<?php if ( '' !== $features_html ) : ?>
				<section class="dc-section dc-product-facts">
					<h2><?php esc_html_e( 'What you get', 'digicommerce' ); ?></h2>
					<?php echo $features_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped where it is built. ?>
				</section>
			<?php endif; ?>
		</div>
	<?php endif; ?>

	<?php do_action( 'digicommerce_after_single_product' ); ?>
</div>

<?php do_action( 'digicommerce_after_wrapper' ); ?>

<?php
get_footer();
