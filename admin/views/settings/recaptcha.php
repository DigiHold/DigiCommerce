<?php
/**
 * The reCAPTCHA tab: the keys of Google reCAPTCHA v3 for the forms of the shop.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$ui::section_open(
	'Google reCAPTCHA v3',
	sprintf(
		/* translators: %s: link to the guide */
		__( 'Checks the login, registration and checkout forms for robots, without a puzzle for your customers. %s.', 'digicommerce' ),
		'<a href="https://digihold.me/docs/digicommerce/recaptcha-tab/" target="_blank" rel="noopener noreferrer">' . __( 'Where to find the keys', 'digicommerce' ) . '</a>'
	),
	array(),
	( $options['recaptcha_site_key'] && $options['recaptcha_secret_key'] ) ? __( 'Keys saved', 'digicommerce' ) : __( 'Not set up yet', 'digicommerce' )
);

$ui::text(
	array(
		'key'        => 'recaptcha_site_key',
		'label'      => __( 'Site key', 'digicommerce' ),
		'value'      => $options['recaptcha_site_key'],
		'attributes' => array(
			'autocomplete' => 'off',
			'spellcheck'   => 'false',
		),
	)
);

$ui::secret(
	array(
		'key'   => 'recaptcha_secret_key',
		'label' => __( 'Secret key', 'digicommerce' ),
		'value' => $options['recaptcha_secret_key'],
	)
);

$ui::section_close();
