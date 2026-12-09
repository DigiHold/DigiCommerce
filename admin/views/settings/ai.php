<?php
/**
 * AI apps tab: the MCP connection of the store and what AI apps may change.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$endpoint = rest_url( 'digicommerce/v1/mcp' );
$header   = DigiCommerce_MCP_Server::unseal( get_transient( 'digicommerce_mcp_shown_' . get_current_user_id() ) );
if ( $header ) {
	// The password shows once.
	delete_transient( 'digicommerce_mcp_shown_' . get_current_user_id() );
}

$ui::section_open(
	__( 'Connect AI apps', 'digicommerce' ),
	__( 'Claude, Cursor and other apps that speak MCP can read your products, orders, customers and sales, and change what you allow below. They sign in with an application password of your account.', 'digicommerce' ),
	array(),
	$options['mcp_enabled'] ? __( 'On', 'digicommerce' ) : __( 'Off', 'digicommerce' )
);

$ui::toggle(
	array(
		'key'         => 'mcp_enabled',
		'label'       => __( 'Allow AI apps', 'digicommerce' ),
		'description' => __( 'Turning it off cuts every connected app at once.', 'digicommerce' ),
		'checked'     => $options['mcp_enabled'],
	)
);

$ui::copy(
	array(
		'id'          => 'digicommerce_mcp_endpoint',
		'label'       => __( 'Server address', 'digicommerce' ),
		'description' => __( 'The MCP address of this store.', 'digicommerce' ),
		'value'       => $endpoint,
	)
);

if ( $header ) {
	$snippets = array(
		__( 'Authorization header', 'digicommerce' ) => $header,
		'Claude Code'                                 => 'claude mcp add --transport http digicommerce ' . $endpoint . ' --header "Authorization: ' . $header . '"',
		'Cursor'                                      => wp_json_encode(
			array(
				'mcpServers' => array(
					'digicommerce' => array(
						'url'     => $endpoint,
						'headers' => array( 'Authorization' => $header ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		),
		'VS Code'                                     => wp_json_encode(
			array(
				'servers' => array(
					'digicommerce' => array(
						'type'    => 'http',
						'url'     => $endpoint,
						'headers' => array( 'Authorization' => $header ),
					),
				),
			),
			JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES
		),
	);
	$index = 0;
	foreach ( $snippets as $label => $value ) {
		$ui::copy(
			array(
				'id'          => 'digicommerce_mcp_snippet_' . ( ++$index ),
				'label'       => $label,
				'description' => 1 === $index ? __( 'Shown once: copy what your app needs now. Create a new password if you lose it.', 'digicommerce' ) : '',
				'value'       => $value,
			)
		);
	}
} else {
	$ui::row_start(
		array(
			'id'          => 'digicommerce_mcp_connect',
			'label'       => __( 'Connection', 'digicommerce' ),
			'description' => __( 'Creates the password AI apps sign in with and turns AI apps on. A new password replaces the previous one.', 'digicommerce' ),
		)
	);
	printf(
		'<a class="button" href="%s">%s</a>',
		esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=digicommerce_mcp_connect' ), 'digicommerce_mcp_connect' ) ),
		esc_html__( 'Create the connection', 'digicommerce' )
	);
	$notices = array(
		'unavailable' => __( 'Application passwords are off on this site: they need HTTPS, and a security plugin may block them.', 'digicommerce' ),
		'failed'      => __( 'WordPress could not create the password. Try again.', 'digicommerce' ),
	);
	$notice  = isset( $_GET['mcp'] ) ? sanitize_key( wp_unslash( $_GET['mcp'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks a message to show.
	if ( isset( $notices[ $notice ] ) ) {
		printf( '<p class="description">%s</p>', esc_html( $notices[ $notice ] ) );
	}
	$ui::row_end();
}

$ui::section_close();

$ui::section_open(
	__( 'What AI apps may change', 'digicommerce' ),
	__( 'Reading is always allowed once AI apps are on. Each kind of change stays off until you turn it on.', 'digicommerce' )
);

$ui::toggle(
	array(
		'key'         => 'mcp_products',
		'label'       => __( 'Products', 'digicommerce' ),
		'description' => __( 'Create products, change titles, descriptions, prices and status.', 'digicommerce' ),
		'checked'     => $options['mcp_products'],
	)
);

$ui::toggle(
	array(
		'key'         => 'mcp_orders',
		'label'       => __( 'Orders', 'digicommerce' ),
		'description' => __( 'Mark orders completed or cancelled and add notes.', 'digicommerce' ),
		'checked'     => $options['mcp_orders'],
	)
);

$ui::toggle(
	array(
		'key'         => 'mcp_refunds',
		'label'       => __( 'Refunds', 'digicommerce' ),
		'description' => __( 'Refund orders in full through Stripe or PayPal. Real money goes back to the buyer.', 'digicommerce' ),
		'checked'     => $options['mcp_refunds'],
	)
);

$ui::number(
	array(
		'key'         => 'mcp_refunds_per_day',
		'label'       => __( 'Refunds per day', 'digicommerce' ),
		'description' => __( 'AI apps stop at this number of refunds each day, even when asked for more.', 'digicommerce' ),
		'value'       => $options['mcp_refunds_per_day'],
		'min'         => 1,
		'max'         => 50,
		'show'        => array(
			'when'    => 'mcp_refunds',
			'value'   => '1',
			'visible' => $options['mcp_refunds'],
		),
	)
);

$ui::section_close();

$ui::section_open(
	__( 'Catalog for AI search', 'digicommerce' ),
	__( 'Helps ChatGPT, Perplexity, Google and other AI search tools read your products and quote the right price.', 'digicommerce' )
);

$ui::toggle(
	array(
		'key'         => 'product_schema',
		'label'       => __( 'Product data on product pages', 'digicommerce' ),
		'description' => __( 'Adds the name, price, currency and seller of each product in a format search engines read. Skipped when Rank Math already adds it.', 'digicommerce' ),
		'checked'     => $options['product_schema'],
	)
);

$ui::toggle(
	array(
		'key'         => 'ai_catalog',
		'label'       => __( 'Products in llms.txt and a product feed', 'digicommerce' ),
		'description' => sprintf(
			/* translators: 1: llms.txt address, 2: feed address */
			__( 'Lists your products in %1$s and at %2$s. A real llms.txt file or the one of another plugin is never replaced; with DigiAgent, the products are added to its file.', 'digicommerce' ),
			'<code>' . esc_html( home_url( '/llms.txt' ) ) . '</code>',
			'<code>' . esc_html( rest_url( 'digicommerce/v1/products' ) ) . '</code>'
		),
		'checked'     => $options['ai_catalog'],
	)
);

$ui::section_close();
