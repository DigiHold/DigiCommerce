<?php
/**
 * DigiCommerce Products Grid Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Products Grid Block Class
 */
class DigiCommerce_Products_Grid_Block {

	/**
	 * Initialize the block
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_filter( 'posts_clauses', array( __CLASS__, 'price_clauses' ), 10, 2 );
	}

	/**
	 * Orders the grid by the price a buyer pays (the sale when it is lower), and keeps the products without a single
	 * price (several prices) after the others instead of leaving them out.
	 *
	 * @param array    $clauses Clauses of the query.
	 * @param WP_Query $query   Query.
	 * @return array
	 */
	public static function price_clauses( $clauses, $query ) {
		$order = $query->get( 'digicommerce_price_order' );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			return $clauses;
		}
		global $wpdb;
		$meta = array(
			'dc_price' => 'digi_price',
			'dc_sale'  => 'digi_sale_price',
			'dc_mode'  => 'digi_price_mode',
			'dc_pwyw'  => 'digi_pwyw',
			'dc_min'   => 'digi_pwyw_min',
		);
		foreach ( $meta as $alias => $key ) {
			$clauses['join'] .= $wpdb->prepare( " LEFT JOIN {$wpdb->postmeta} AS {$alias} ON ( {$alias}.post_id = {$wpdb->posts}.ID AND {$alias}.meta_key = %s )", $key ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Aliases and table names are fixed.
		}
		// A product with several prices has none to compare; a product at the buyer's price compares at its minimum.
		$amount             = "( CASE WHEN dc_mode.meta_value = 'variations' THEN NULL WHEN dc_pwyw.meta_value = '1' THEN CAST( dc_min.meta_value AS DECIMAL(12,2) ) WHEN CAST( dc_sale.meta_value AS DECIMAL(12,2) ) > 0 AND CAST( dc_sale.meta_value AS DECIMAL(12,2) ) < CAST( dc_price.meta_value AS DECIMAL(12,2) ) THEN CAST( dc_sale.meta_value AS DECIMAL(12,2) ) WHEN dc_price.meta_value = '' THEN NULL ELSE CAST( dc_price.meta_value AS DECIMAL(12,2) ) END )";
		$clauses['orderby'] = "{$amount} IS NULL ASC, {$amount} {$order}, {$wpdb->posts}.post_date DESC";
		return $clauses;
	}

	/**
	 * Register the block
	 */
	public static function register_block() {
		// Register using block.json from assets/blocks folder
		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/products-grid',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: the products as tiles, the image, the name and its price on one line, one line about it.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content Block content.
	 * @param WP_Block $block Block instance.
	 * @return string Rendered block.
	 */
	public static function render_block( $attributes, $content, $block ) {
		$columns         = isset( $attributes['columns'] ) ? max( 1, min( 6, absint( $attributes['columns'] ) ) ) : 3;
		$rows            = isset( $attributes['rows'] ) ? max( 1, absint( $attributes['rows'] ) ) : 4;
		$show_pagination = isset( $attributes['showPagination'] ) ? (bool) $attributes['showPagination'] : true;
		$show_image      = isset( $attributes['showImage'] ) ? (bool) $attributes['showImage'] : true;
		$show_title      = isset( $attributes['showTitle'] ) ? (bool) $attributes['showTitle'] : true;
		$show_price      = isset( $attributes['showPrice'] ) ? (bool) $attributes['showPrice'] : true;
		$show_button     = isset( $attributes['showButton'] ) ? (bool) $attributes['showButton'] : false;

		// Archives number their pages with paged, a page holding the block with page.
		$paged          = max( 1, absint( get_query_var( 'paged' ) ), absint( get_query_var( 'page' ) ) );
		$products_query = new WP_Query( self::get_query_args( $columns * $rows, $paged ) );

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'dc' ) );

		if ( ! $products_query->have_posts() ) {
			return '<div ' . $wrapper_attributes . '><p class="dc-grid-empty digicommerce-products-grid__empty">' . esc_html__( 'No products found.', 'digicommerce' ) . '</p></div>';
		}

		$has_price_block = class_exists( 'DigiCommerce_Add_To_Cart_Block' );

		ob_start();
		?>
		<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes each attribute. ?>>
			<ul class="dc-grid is-cols-<?php echo esc_attr( $columns ); ?>" style="--dc-columns: <?php echo esc_attr( $columns ); ?>">
				<?php
				while ( $products_query->have_posts() ) :
					$products_query->the_post();
					$product_id = get_the_ID();
					$price      = $show_price && $has_price_block ? DigiCommerce_Add_To_Cart_Block::tile_price_html( $product_id ) : '';
					$line       = self::tile_line( $product_id );
					?>
					<li>
						<a class="dc-tile" href="<?php the_permalink(); ?>">
							<?php
							if ( $show_image ) {
								// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Image markup built by WordPress.
								echo has_post_thumbnail()
									? get_the_post_thumbnail(
										$product_id,
										'medium_large',
										array(
											'alt'     => '',
											'loading' => 'lazy',
										)
									)
									: '<span class="dc-tile-blank" aria-hidden="true"></span>';
							}
							?>
							<div class="dc-tile-text">
								<?php if ( $show_title ) : ?>
									<h2><?php the_title(); ?></h2>
								<?php endif; ?>
								<?php if ( '' !== $price ) : ?>
									<p class="dc-tile-price"><?php echo wp_kses_post( $price ); ?></p>
								<?php endif; ?>
								<?php if ( '' !== $line ) : ?>
									<p class="dc-tile-line"><?php echo esc_html( $line ); ?></p>
								<?php endif; ?>
							</div>
						</a>
						<?php if ( $show_button ) : ?>
							<a class="dc-button-secondary dc-tile-button" href="<?php the_permalink(); ?>">
								<?php esc_html_e( 'View product', 'digicommerce' ); ?>
								<span class="dc-visually-hidden"><?php the_title(); ?></span>
							</a>
						<?php endif; ?>
					</li>
					<?php
				endwhile;
				wp_reset_postdata();
				?>
			</ul>

			<?php if ( $show_pagination && $products_query->max_num_pages > 1 ) : ?>
				<nav class="dc-pages" aria-label="<?php esc_attr_e( 'Pages of products', 'digicommerce' ); ?>">
					<?php
					echo wp_kses_post(
						paginate_links(
							array(
								'total'     => $products_query->max_num_pages,
								'current'   => $paged,
								'prev_text' => __( 'Previous', 'digicommerce' ),
								'next_text' => __( 'Next', 'digicommerce' ),
								'type'      => 'list',
							)
						)
					);
					?>
				</nav>
			<?php endif; ?>
		</div>
		<?php

		return ob_get_clean();
	}

	/**
	 * One line about a product in a grid: its excerpt, else its short description, at most 20 words.
	 *
	 * @param int $product_id Product ID.
	 * @return string Plain text.
	 */
	public static function tile_line( $product_id ) {
		$text = (string) get_post_field( 'post_excerpt', $product_id );
		if ( '' === trim( $text ) ) {
			$text = (string) get_post_meta( $product_id, 'digi_product_description', true );
		}
		return wp_trim_words( wp_strip_all_tags( $text ), 20 );
	}

	/**
	 * Get query args based on current context
	 *
	 * @param int $posts_per_page Number of posts per page.
	 * @param int $paged Current page number.
	 * @return array Query arguments.
	 */
	private static function get_query_args( $posts_per_page, $paged ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The order and filters of a public listing.
		$args = array(
			'post_type'      => 'digi_product',
			'post_status'    => 'publish',
			'posts_per_page' => $posts_per_page,
			'paged'          => $paged,
			'orderby'        => 'date',
			'order'          => 'DESC',
		);

		// Handle sorting from products-sorting block
		if ( isset( $_GET['orderby'] ) ) {
			$orderby = sanitize_text_field( wp_unslash( $_GET['orderby'] ) );

			switch ( $orderby ) {
				case 'date':
					$args['orderby'] = 'date';
					$args['order']   = 'DESC';
					break;
				case 'date-asc':
					$args['orderby'] = 'date';
					$args['order']   = 'ASC';
					break;
				case 'title':
					$args['orderby'] = 'title';
					$args['order']   = 'ASC';
					break;
				case 'title-desc':
					$args['orderby'] = 'title';
					$args['order']   = 'DESC';
					break;
				case 'price':
					$args['digicommerce_price_order'] = 'ASC';
					break;
				case 'price-desc':
					$args['digicommerce_price_order'] = 'DESC';
					break;
			}
		}

		// Handle category filter from products-filters block
		$selected_categories = array();
		if ( isset( $_GET['product_cat'] ) && '' !== $_GET['product_cat'] ) {
			$selected_categories = array_map( 'intval', (array) $_GET['product_cat'] );
			$selected_categories = array_filter( $selected_categories ); // Remove any zeros from empty values
		}

		$selected_tags = array();
		if ( isset( $_GET['product_tag'] ) && '' !== $_GET['product_tag'] ) {
			$selected_tags = array_map( 'intval', (array) $_GET['product_tag'] );
			$selected_tags = array_filter( $selected_tags ); // Remove any zeros from empty values
		}

		$tax_query = array();

		// Add category filter
		if ( ! empty( $selected_categories ) ) {
			$tax_query[] = array(
				'taxonomy' => 'digi_product_cat',
				'field'    => 'term_id',
				'terms'    => $selected_categories,
				'operator' => 'IN',
			);
		}

		// Add tag filter
		if ( ! empty( $selected_tags ) ) {
			$tax_query[] = array(
				'taxonomy' => 'digi_product_tag',
				'field'    => 'term_id',
				'terms'    => $selected_tags,
				'operator' => 'IN',
			);
		}

		// Check if we're on a category page (existing functionality)
		if ( is_tax( 'digi_product_cat' ) ) {
			$current_term = get_queried_object();
			if ( $current_term && isset( $current_term->term_id ) ) {
				$tax_query[] = array(
					'taxonomy' => 'digi_product_cat',
					'field'    => 'term_id',
					'terms'    => $current_term->term_id,
				);
			}
		}

		// Check if we're on a tag page (existing functionality)
		elseif ( is_tax( 'digi_product_tag' ) ) {
			$current_term = get_queried_object();
			if ( $current_term && isset( $current_term->term_id ) ) {
				$tax_query[] = array(
					'taxonomy' => 'digi_product_tag',
					'field'    => 'term_id',
					'terms'    => $current_term->term_id,
				);
			}
		}

		// Check if we're on any product taxonomy (existing functionality)
		elseif ( is_tax() ) {
			$current_term = get_queried_object();
			if ( $current_term && isset( $current_term->taxonomy ) && isset( $current_term->term_id ) ) {
				$product_taxonomies = get_object_taxonomies( 'digi_product' );
				if ( in_array( $current_term->taxonomy, $product_taxonomies, true ) ) {
					$tax_query[] = array(
						'taxonomy' => $current_term->taxonomy,
						'field'    => 'term_id',
						'terms'    => $current_term->term_id,
					);
				}
			}
		}

		// Add tax query to args if not empty
		if ( ! empty( $tax_query ) ) {
			// If more than one tax query, set relation to AND
			if ( count( $tax_query ) > 1 ) {
				$tax_query['relation'] = 'AND';
			}
			$args['tax_query'] = $tax_query;
		}

		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// Allow filtering of query args
		return apply_filters( 'digicommerce_products_grid_query_args', $args );
	}
}

// Initialize the block
DigiCommerce_Products_Grid_Block::init();