<?php
/**
 * Checkout tab: the checkout page, its legal texts and the empty cart.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$ui::section_open( __( 'Checkout page', 'digicommerce' ), __( 'What customers see while they pay.', 'digicommerce' ) );

foreach ( array(
	'remove_taxes'          => array( __( 'No VAT', 'digicommerce' ), __( 'Prices are charged without any VAT.', 'digicommerce' ) ),
	'login_during_checkout' => array( __( 'Login form', 'digicommerce' ), __( 'Returning customers log in and their details fill the form.', 'digicommerce' ) ),
	'minimal_style'         => array( __( 'Minimal layout', 'digicommerce' ), __( 'A lighter page, with less around the form.', 'digicommerce' ) ),
	'minimal_fields'        => array( __( 'Fewer fields', 'digicommerce' ), __( 'Only the fields a payment needs.', 'digicommerce' ) ),
	'remove_product'        => array( __( 'Hide the remove button', 'digicommerce' ), __( 'Customers cannot take a product out of the order on this page.', 'digicommerce' ) ),
) as $key => $texts ) {
	$ui::toggle(
		array(
			'key'         => $key,
			'label'       => $texts[0],
			'description' => $texts[1],
			'checked'     => ! empty( $options[ $key ] ),
		)
	);
}

$ui::section_close();

$ui::section_open( __( 'Legal texts', 'digicommerce' ) );

$ui::editor(
	array(
		'key'         => 'order_agreement',
		'label'       => __( 'Text under the order button', 'digicommerce' ),
		'description' => __( 'For the terms a customer accepts by paying.', 'digicommerce' ),
		'value'       => $options['order_agreement'],
		'rows'        => 3,
	)
);

$ui::editor(
	array(
		'key'         => 'modal_terms',
		'label'       => __( 'Terms in a window', 'digicommerce' ),
		'description' => __( 'A link with the class modal, in the text above, opens these terms over the page.', 'digicommerce' ),
		'value'       => $options['modal_terms'],
		'rows'        => 6,
	)
);

$ui::section_close();

$ui::section_open( __( 'Empty cart', 'digicommerce' ), __( 'Shown on the checkout page when the cart has nothing in it.', 'digicommerce' ) );

$ui::text(
	array(
		'key'   => 'empty_cart_title',
		'label' => __( 'Title', 'digicommerce' ),
		'value' => $options['empty_cart_title'],
	)
);

$ui::text(
	array(
		'key'   => 'empty_cart_text',
		'label' => __( 'Text', 'digicommerce' ),
		'value' => $options['empty_cart_text'],
	)
);

$ui::text(
	array(
		'key'   => 'empty_cart_button_text',
		'label' => __( 'Button text', 'digicommerce' ),
		'value' => $options['empty_cart_button_text'],
	)
);

$ui::text(
	array(
		'key'   => 'empty_cart_button_url',
		'type'  => 'url',
		'label' => __( 'Button address', 'digicommerce' ),
		'value' => $options['empty_cart_button_url'],
	)
);

$ui::toggle(
	array(
		'key'         => 'empty_cart_hide_products',
		'label'       => __( 'Hide the latest products', 'digicommerce' ),
		'description' => __( 'Under its message, the empty cart shows the three latest products of the shop.', 'digicommerce' ),
		'checked'     => ! empty( $options['empty_cart_hide_products'] ),
	)
);

$ui::section_close();
