<?php
/**
 * Products tab: the addresses of products and whether they have pages of their own.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$ui::section_open(
	__( 'Addresses', 'digicommerce' ),
	__( 'Changing a base breaks the links already shared to your products, and search engines take time to find the new addresses.', 'digicommerce' )
);

foreach ( array(
	'product_slug'     => array( __( 'Product base', 'digicommerce' ), 'digital-product', 'my-product' ),
	'product_cat_slug' => array( __( 'Category base', 'digicommerce' ), 'digital-product-category', 'my-category' ),
	'product_tag_slug' => array( __( 'Tag base', 'digicommerce' ), 'digital-product-tag', 'my-tag' ),
) as $key => $field ) {
	$base = $options[ $key ] ? $options[ $key ] : $field[1];
	$ui::text(
		array(
			'key'         => $key,
			'label'       => $field[0],
			'description' => esc_html( trailingslashit( home_url( $base ) ) . $field[2] ),
			'value'       => $options[ $key ],
			'placeholder' => $field[1],
		)
	);
}

$ui::section_close();

$ui::section_open( __( 'Product pages', 'digicommerce' ) );

$ui::toggle(
	array(
		'key'         => 'product_cpt',
		'label'       => __( 'Turn off product pages', 'digicommerce' ),
		'description' => __( 'For a shop that only sells through the DigiCommerce button or shortcode.', 'digicommerce' ),
		'checked'     => ! empty( $options['product_cpt'] ),
	)
);

$ui::section_close();
