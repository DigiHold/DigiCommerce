<?php
/**
 * Template for displaying product archives, categories, and tags
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/product-archive.php
 *
 * Receives $is_archive, $is_tax, $taxonomy, $term and $posts_per_page. The products come from the products grid
 * block, which reads the category, the tag and the order of the address like the block template does.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

// The shop has no page of the plugin around it, so it loads the stylesheet of the buyer pages itself.
DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();

get_header();

$shop_title = ! empty( $term ) && $term instanceof WP_Term ? $term->name : __( 'Shop', 'digicommerce' );
?>

<div class="dc dc-shop-page digicommerce-archive">
	<div class="dc-shop">
		<h1><?php echo esc_html( $shop_title ); ?></h1>

		<?php if ( ! empty( $term ) && $term instanceof WP_Term && '' !== trim( $term->description ) ) : ?>
			<div class="dc-prose dc-shop-intro"><?php echo wp_kses_post( wpautop( $term->description ) ); ?></div>
		<?php endif; ?>

		<div class="dc-shop-bar">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Blocks escape their own output.
			echo do_blocks( '<!-- wp:digicommerce/products-filters {"showTags":false,"filterStyle":"links"} /--><!-- wp:digicommerce/products-sorting /-->' );
			?>
		</div>

		<?php
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Blocks escape their own output.
		echo do_blocks( '<!-- wp:digicommerce/products-grid {"columns":3,"rows":4,"showPagination":true} /-->' );
		?>
	</div>
</div>

<?php
get_footer();
