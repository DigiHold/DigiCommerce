<?php
/**
 * Payments tab: Stripe and PayPal, each with its mode, its keys and its webhook.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$guide = static function ( $anchor, $text ) {
	return '<a href="https://digihold.me/docs/digicommerce/payment-tab/#' . esc_attr( $anchor ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>';
};

$stripe_live  = 'live' === $options['stripe_mode'];
$stripe_ready = $stripe_live ? ( $options['stripe_live_publishable_key'] && $options['stripe_live_secret_key'] ) : ( $options['stripe_test_publishable_key'] && $options['stripe_test_secret_key'] );
$stripe_state = $stripe_ready ? ( $stripe_live ? __( 'Live keys saved', 'digicommerce' ) : __( 'Test keys saved', 'digicommerce' ) ) : __( 'Not set up yet', 'digicommerce' );

$ui::section_open(
	'Stripe',
	sprintf(
		/* translators: %s: link to the guide */
		__( 'Take cards, Apple Pay, Google Pay, Link and the local payment methods you turn on in Stripe. The keys are in your Stripe dashboard, under Developers, and %s.', 'digicommerce' ),
		$guide( 'stripe', __( 'this guide shows where to find them', 'digicommerce' ) )
	),
	array(),
	$stripe_state
);

$ui::choice(
	array(
		'key'         => 'stripe_mode',
		'label'       => __( 'Mode', 'digicommerce' ),
		'description' => __( 'Test mode takes no real money, so use it until your first order works.', 'digicommerce' ),
		'value'       => $stripe_live ? 'live' : 'test',
		'options'     => array(
			'test' => __( 'Test', 'digicommerce' ),
			'live' => __( 'Live', 'digicommerce' ),
		),
	)
);

foreach ( array( 'test', 'live' ) as $stripe_mode ) {
	$shown = array(
		'when'    => 'stripe_mode',
		'value'   => $stripe_mode,
		'visible' => ( 'live' === $stripe_mode ) === $stripe_live,
	);

	$ui::text(
		array(
			'key'        => 'stripe_' . $stripe_mode . '_publishable_key',
			'label'      => 'test' === $stripe_mode ? __( 'Test publishable key', 'digicommerce' ) : __( 'Live publishable key', 'digicommerce' ),
			'value'      => $options[ 'stripe_' . $stripe_mode . '_publishable_key' ],
			'show'       => $shown,
			'attributes' => array(
				'autocomplete' => 'off',
				'spellcheck'   => 'false',
				'placeholder'  => 'pk_' . $stripe_mode . '_',
			),
		)
	);

	$ui::secret(
		array(
			'key'         => 'stripe_' . $stripe_mode . '_secret_key',
			'label'       => 'test' === $stripe_mode ? __( 'Test secret key', 'digicommerce' ) : __( 'Live secret key', 'digicommerce' ),
			'description' => __( 'Stays on your server and is never sent to the browser of a customer.', 'digicommerce' ),
			'value'       => $options[ 'stripe_' . $stripe_mode . '_secret_key' ],
			'show'        => $shown,
		)
	);
}

$ui::copy(
	array(
		'id'          => 'digicommerce_stripe_webhook_url',
		'label'       => __( 'Webhook address', 'digicommerce' ),
		'description' => __( 'Add this address as a webhook endpoint in Stripe, so paid orders are confirmed here.', 'digicommerce' ),
		'value'       => rest_url( 'digicommerce/v2/stripe-webhook' ),
	)
);

$ui::secret(
	array(
		'key'         => 'stripe_webhook_secret',
		'label'       => __( 'Webhook signing secret', 'digicommerce' ),
		'description' => __( 'Stripe shows it once the endpoint above is created.', 'digicommerce' ),
		'value'       => $options['stripe_webhook_secret'],
	)
);

if ( $stripe_ready ) {
	$wallets = DigiCommerce_Stripe_Domains::state();
	if ( empty( $wallets ) ) {
		$wallets_text = __( 'Save this tab once and DigiCommerce registers your domain with Stripe.', 'digicommerce' );
	} elseif ( ! empty( $wallets['error'] ) ) {
		$wallets_text = $wallets['error'];
	} elseif ( 'active' === ( $wallets['apple_pay'] ?? '' ) ) {
		/* translators: %s: domain name */
		$wallets_text = sprintf( __( 'Ready on %s. The buttons show to buyers whose device offers them.', 'digicommerce' ), $wallets['domain'] );
	} else {
		/* translators: %s: domain name */
		$wallets_text = sprintf( __( 'Stripe is still checking %s. Save this tab again in a few minutes to see the result.', 'digicommerce' ), $wallets['domain'] );
	}

	$ui::row_start(
		array(
			'id'          => 'digicommerce_stripe_wallets',
			'label'       => __( 'Apple Pay, Google Pay and Link', 'digicommerce' ),
			'description' => __( 'Shown at the top of the checkout. Nothing to set up in Stripe.', 'digicommerce' ),
		)
	);
	printf( '<p class="description">%s</p>', esc_html( $wallets_text ) );
	$ui::row_end();
}

$ui::section_close();

$paypal_ready = $options['paypal_client_id'] && $options['paypal_secret'];
$paypal_state = $paypal_ready ? ( $options['paypal_sandbox'] ? __( 'Sandbox keys saved', 'digicommerce' ) : __( 'Live keys saved', 'digicommerce' ) ) : __( 'Not set up yet', 'digicommerce' );

$ui::section_open(
	'PayPal',
	sprintf(
		/* translators: %s: link to the guide */
		__( 'Let customers pay with their PayPal account. The credentials come from an app you create in the PayPal developer dashboard, as %s.', 'digicommerce' ),
		$guide( 'paypal', __( 'this guide explains', 'digicommerce' ) )
	),
	array(),
	$paypal_state
);

$ui::toggle(
	array(
		'key'         => 'paypal_sandbox',
		'label'       => __( 'Use the sandbox', 'digicommerce' ),
		'description' => __( 'Orders go to the PayPal test environment and no real money moves.', 'digicommerce' ),
		'checked'     => ! empty( $options['paypal_sandbox'] ),
	)
);

$ui::text(
	array(
		'key'        => 'paypal_client_id',
		'label'      => __( 'Client ID', 'digicommerce' ),
		'value'      => $options['paypal_client_id'],
		'attributes' => array(
			'autocomplete' => 'off',
			'spellcheck'   => 'false',
		),
	)
);

$ui::secret(
	array(
		'key'   => 'paypal_secret',
		'label' => __( 'Secret', 'digicommerce' ),
		'value' => $options['paypal_secret'],
	)
);

$ui::copy(
	array(
		'id'          => 'digicommerce_paypal_webhook_url',
		'label'       => __( 'Webhook address', 'digicommerce' ),
		'description' => __( 'Add this address as a webhook in your PayPal app.', 'digicommerce' ),
		'value'       => rest_url( 'digicommerce/v2/paypal-webhook' ),
	)
);

$ui::text(
	array(
		'key'         => 'paypal_webhook_id',
		'label'       => __( 'Webhook ID', 'digicommerce' ),
		'description' => __( 'PayPal shows it once the webhook above is saved.', 'digicommerce' ),
		'value'       => $options['paypal_webhook_id'],
		'attributes'  => array(
			'autocomplete' => 'off',
			'spellcheck'   => 'false',
		),
	)
);

$ui::section_close();
