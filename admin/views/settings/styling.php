<?php
/**
 * Styling tab: the colours of the shop pages, or no styles at all.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$ui::section_open( __( 'Styles', 'digicommerce' ) );

$ui::toggle(
	array(
		'key'         => 'disable_styling',
		'label'       => __( 'Turn off the styles of DigiCommerce', 'digicommerce' ),
		'description' => __( 'For a theme that styles the shop pages itself.', 'digicommerce' ),
		'checked'     => ! empty( $options['disable_styling'] ),
	)
);

$ui::section_close();

$ui::section_open(
	__( 'Colors', 'digicommerce' ),
	__( 'Used by the account, checkout and product pages. Each color starts on its default.', 'digicommerce' ),
	array(
		'when'    => 'disable_styling',
		'value'   => '0',
		'visible' => empty( $options['disable_styling'] ),
	)
);

$colors = array(
	'color_gold'          => array( __( 'Gold', 'digicommerce' ), '#ccb161' ),
	'color_yellow'        => array( __( 'Yellow', 'digicommerce' ), '#ffe599' ),
	'color_dark_blue'     => array( __( 'Dark blue', 'digicommerce' ), '#09053a' ),
	'color_hover_blue'    => array( __( 'Blue on hover', 'digicommerce' ), '#362f85' ),
	'color_grey'          => array( __( 'Grey', 'digicommerce' ), '#646071' ),
	'color_dark_grey'     => array( __( 'Dark grey', 'digicommerce' ), '#5b5766' ),
	'color_border'        => array( __( 'Borders', 'digicommerce' ), '#caced9' ),
	'color_light_blue'    => array( __( 'Light blue', 'digicommerce' ), '#e1e4ed' ),
	'color_light_blue_bg' => array( __( 'Light blue background', 'digicommerce' ), '#f6f7f9' ),
	'color_dark_blue_10'  => array( __( 'Dark blue, light shade', 'digicommerce' ), '#e6e5eb' ),
	'color_dark_blue_20'  => array( __( 'Dark blue, medium shade', 'digicommerce' ), '#bab8c8' ),
);

foreach ( $colors as $key => $color ) {
	$ui::color(
		array(
			'key'     => $key,
			'label'   => $color[0],
			'value'   => $options[ $key ],
			'default' => $color[1],
		)
	);
}

$ui::section_close();
