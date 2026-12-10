<?php
/**
 * DigiCommerce Products Filters Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Products Filters Block Class
 */
class DigiCommerce_Products_Filters_Block {

	/**
	 * Initialize the block
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the block
	 */
	public static function register_block() {
		// Register using block.json from assets/blocks folder
		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/products-filters',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * Render the block: the categories as links in a row, or checkboxes and lists with a button.
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content Block content.
	 * @param WP_Block $block Block instance.
	 * @return string Rendered block.
	 */
	public static function render_block( $attributes, $content, $block ) {
		$show_categories  = isset( $attributes['showCategories'] ) ? (bool) $attributes['showCategories'] : true;
		$show_tags        = isset( $attributes['showTags'] ) ? (bool) $attributes['showTags'] : true;
		$show_count       = isset( $attributes['showCount'] ) ? (bool) $attributes['showCount'] : true;
		$categories_title = isset( $attributes['categoriesTitle'] ) && '' !== trim( (string) $attributes['categoriesTitle'] ) ? $attributes['categoriesTitle'] : __( 'Categories', 'digicommerce' );
		$tags_title       = isset( $attributes['tagsTitle'] ) && '' !== trim( (string) $attributes['tagsTitle'] ) ? $attributes['tagsTitle'] : __( 'Tags', 'digicommerce' );
		$filter_style     = isset( $attributes['filterStyle'] ) ? $attributes['filterStyle'] : 'checkboxes';

		if ( class_exists( 'DigiCommerce_Add_To_Cart_Block' ) ) {
			DigiCommerce_Add_To_Cart_Block::enqueue_shop_style();
		}

		if ( 'links' === $filter_style ) {
			$taxonomies = array();
			if ( $show_categories ) {
				$taxonomies[] = 'digi_product_cat';
			}
			if ( $show_tags ) {
				$taxonomies[] = 'digi_product_tag';
			}
			$nav = self::links_html( $taxonomies, $show_count );
			return '' === $nav ? '' : '<div ' . get_block_wrapper_attributes( array( 'class' => 'dc' ) ) . '>' . $nav . '</div>';
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading the filters of a public listing.
		$selected_categories = isset( $_GET['product_cat'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['product_cat'] ) ) : array();
		$selected_tags       = isset( $_GET['product_tag'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['product_tag'] ) ) : array();
		$hidden              = '';
		foreach ( wp_unslash( $_GET ) as $key => $value ) {
			if ( ! in_array( $key, array( 'product_cat', 'product_tag', 'paged' ), true ) && is_scalar( $value ) ) {
				$hidden .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$html  = '<form class="dc-filter-form digicommerce-products-filters__form" method="get" action="' . esc_url( self::base_url() ) . '">' . $hidden;
		$html .= $show_categories ? self::group_html( 'digi_product_cat', 'product_cat', $selected_categories, $show_count, $categories_title, $filter_style, __( 'All categories', 'digicommerce' ) ) : '';
		$html .= $show_tags ? self::group_html( 'digi_product_tag', 'product_tag', $selected_tags, $show_count, $tags_title, $filter_style, __( 'All tags', 'digicommerce' ) ) : '';
		$html .= '<div class="dc-filter-actions"><button type="submit" class="dc-button-secondary digicommerce-products-filters__submit">' . esc_html__( 'Apply the filters', 'digicommerce' ) . '</button>';
		if ( ! empty( $selected_categories ) || ! empty( $selected_tags ) ) {
			$html .= '<a class="dc-link-button digicommerce-products-filters__clear" href="' . esc_url( remove_query_arg( array( 'product_cat', 'product_tag' ) ) ) . '">' . esc_html__( 'Clear the filters', 'digicommerce' ) . '</a>';
		}
		$html .= '</div></form>';

		return '<div ' . get_block_wrapper_attributes( array( 'class' => 'dc' ) ) . '>' . $html . '</div>';
	}

	/**
	 * Address of the listing the filters apply to.
	 *
	 * @return string
	 */
	private static function base_url() {
		if ( is_post_type_archive( 'digi_product' ) ) {
			return (string) get_post_type_archive_link( 'digi_product' );
		}
		if ( is_tax() ) {
			$link = get_term_link( get_queried_object() );
			return is_wp_error( $link ) ? '' : $link;
		}
		return (string) get_permalink();
	}

	/**
	 * The categories as links in a row: All, then each category with its number of products; the current one marked.
	 *
	 * @param array $taxonomies Taxonomies to list.
	 * @param bool  $show_count Show the number of products.
	 * @return string HTML, empty when there is no term.
	 */
	public static function links_html( $taxonomies = array( 'digi_product_cat' ), $show_count = true ) {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Reading the filters of a public listing.
		$asked   = isset( $_GET['product_cat'] ) ? array_map( 'intval', (array) wp_unslash( $_GET['product_cat'] ) ) : array();
		$orderby = isset( $_GET['orderby'] ) ? sanitize_key( wp_unslash( $_GET['orderby'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$current = is_tax( $taxonomies ) ? get_queried_object_id() : 0;
		$items   = '';

		foreach ( $taxonomies as $taxonomy ) {
			// A parent counts the products of its children, as it lists them.
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => true,
					'pad_counts' => true,
				)
			);
			if ( empty( $terms ) || is_wp_error( $terms ) ) {
				continue;
			}
			foreach ( $terms as $term ) {
				$link = get_term_link( $term );
				if ( is_wp_error( $link ) ) {
					continue;
				}
				$on     = (int) $term->term_id === (int) $current || in_array( (int) $term->term_id, $asked, true );
				$items .= self::link_item( $orderby ? add_query_arg( 'orderby', $orderby, $link ) : $link, $term->name, $show_count ? (int) $term->count : null, $on );
			}
		}
		if ( '' === $items ) {
			return '';
		}

		$all   = get_post_type_archive_link( 'digi_product' );
		$count = wp_count_posts( 'digi_product' );
		$all   = self::link_item( $orderby ? add_query_arg( 'orderby', $orderby, $all ) : $all, __( 'All', 'digicommerce' ), $show_count ? (int) $count->publish : null, ! $current && empty( $asked ) );

		return '<nav class="dc-filter" aria-label="' . esc_attr__( 'Categories', 'digicommerce' ) . '"><ul>' . $all . $items . '</ul></nav>';
	}

	/**
	 * One link of the row.
	 *
	 * @param string   $url     Address.
	 * @param string   $name    Name.
	 * @param int|null $count   Number of products, none when null.
	 * @param bool     $current Whether it is the listing shown.
	 * @return string HTML.
	 */
	private static function link_item( $url, $name, $count, $current ) {
		return sprintf(
			'<li><a href="%1$s"%2$s>%3$s%4$s</a></li>',
			esc_url( $url ),
			$current ? ' aria-current="page"' : '',
			esc_html( $name ),
			null === $count ? '' : ' <span class="dc-count">' . esc_html( number_format_i18n( $count ) ) . '</span>'
		);
	}

	/**
	 * One group of filters: checkboxes, or a list with every term.
	 *
	 * @param string $taxonomy    Taxonomy name.
	 * @param string $field_name  Field name for form submission.
	 * @param array  $selected    Selected term IDs.
	 * @param bool   $show_count  Show post count.
	 * @param string $title       Title of the group.
	 * @param string $style       checkboxes or dropdown.
	 * @param string $placeholder First option of the list.
	 * @return string HTML.
	 */
	private static function group_html( $taxonomy, $field_name, $selected, $show_count, $title, $style, $placeholder ) {
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => true,
			)
		);
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '';
		}

		if ( 'dropdown' === $style ) {
			$id      = wp_unique_id( 'digicommerce-filter-' );
			$current = ! empty( $selected ) ? (int) $selected[0] : 0;
			$options = '<option value="">' . esc_html( $placeholder ) . '</option>';
			foreach ( $terms as $term ) {
				$options .= '<option value="' . esc_attr( $term->term_id ) . '"' . selected( $current, (int) $term->term_id, false ) . '>' . esc_html( $term->name . ( $show_count ? ' (' . number_format_i18n( $term->count ) . ')' : '' ) ) . '</option>';
			}
			return '<div class="dc-field digicommerce-products-filters__section"><label for="' . esc_attr( $id ) . '">' . esc_html( $title ) . '</label><select id="' . esc_attr( $id ) . '" name="' . esc_attr( $field_name ) . '" class="digicommerce-products-filters__select">' . $options . '</select></div>';
		}

		$boxes = '';
		foreach ( $terms as $term ) {
			$boxes .= sprintf(
				'<label class="dc-check digicommerce-products-filters__checkbox-label"><input type="checkbox" name="%1$s[]" value="%2$d"%3$s><span>%4$s%5$s</span></label>',
				esc_attr( $field_name ),
				(int) $term->term_id,
				checked( in_array( (int) $term->term_id, $selected, true ), true, false ),
				esc_html( $term->name ),
				$show_count ? ' <span class="dc-count">' . esc_html( number_format_i18n( $term->count ) ) . '</span>' : ''
			);
		}
		return '<fieldset class="dc-fieldset digicommerce-products-filters__section"><legend class="dc-legend">' . esc_html( $title ) . '</legend>' . $boxes . '</fieldset>';
	}
}

// Initialize the block
DigiCommerce_Products_Filters_Block::init();
