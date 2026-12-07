<?php
/**
 * Pages tab: the pages that hold the account, checkout and confirmation of the shop.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$ui::section_open( __( 'Pages of the shop', 'digicommerce' ), __( 'DigiCommerce created these pages when it was installed. Each one holds a shortcode.', 'digicommerce' ) );

foreach ( array(
	'account_page_id'         => array( __( 'Account', 'digicommerce' ), '[digicommerce_account]' ),
	'reset_password_page_id'  => array( __( 'New password', 'digicommerce' ), '[digicommerce_reset_password]' ),
	'checkout_page_id'        => array( __( 'Checkout', 'digicommerce' ), '[digicommerce_checkout]' ),
	'payment_success_page_id' => array( __( 'Order confirmation', 'digicommerce' ), '[digicommerce_payment_success]' ),
) as $key => $shop_page ) {
	$page_id = absint( $options[ $key ] );
	$note    = sprintf(
		/* translators: %s: shortcode */
		__( 'The page holds %s.', 'digicommerce' ),
		'<code>' . esc_html( $shop_page[1] ) . '</code>'
	);

	if ( $page_id && get_post( $page_id ) ) {
		$note .= ' <a href="' . esc_url( get_permalink( $page_id ) ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View the page', 'digicommerce' ) . '</a>';
	}

	$ui::page_select(
		array(
			'key'         => $key,
			'label'       => $shop_page[0],
			'description' => $note,
			'value'       => $page_id,
			'none'        => __( 'Choose a page', 'digicommerce' ),
		)
	);
}

$ui::section_close();
