<?php
/**
 * General tab: the business, the currency, customer accounts, invoices and the data on uninstall.
 *
 * Variables from DigiCommerce_Settings::render_tab_content(): $options, $ui.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$countries  = array( '' => __( 'Choose a country', 'digicommerce' ) );
$currencies = array();

foreach ( DigiCommerce()->get_countries() as $code => $country ) {
	$countries[ $code ] = $country['name'];
}

foreach ( DigiCommerce()->get_currencies() as $code => $currency ) {
	$currencies[ $code ] = $currency['name'] . ' (' . $currency['symbol'] . ')';
}

$ui::section_open( _x( 'Business', 'settings section', 'digicommerce' ), __( 'Printed on invoices and in the emails your customers get.', 'digicommerce' ) );

foreach ( array(
	'business_name'       => __( 'Business name', 'digicommerce' ),
	'business_vat_number' => __( 'VAT number', 'digicommerce' ),
	'business_address'    => __( 'Address', 'digicommerce' ),
	'business_address2'   => __( 'Address, second line', 'digicommerce' ),
	'business_city'       => __( 'City', 'digicommerce' ),
	'business_postal'     => __( 'Postal code', 'digicommerce' ),
) as $key => $label ) {
	$ui::text(
		array(
			'key'   => $key,
			'label' => $label,
			'value' => $options[ $key ],
		)
	);
}

$ui::select(
	array(
		'key'        => 'business_country',
		'label'      => __( 'Country', 'digicommerce' ),
		'value'      => $options['business_country'],
		'options'    => $countries,
		'attributes' => array( 'data-search' => '1' ),
	)
);

$ui::image(
	array(
		'key'         => 'business_logo',
		'label'       => __( 'Logo', 'digicommerce' ),
		'description' => __( 'Shown at the top of each invoice.', 'digicommerce' ),
		'value'       => $options['business_logo'],
	)
);

$ui::section_close();

$ui::section_open( __( 'Currency', 'digicommerce' ), __( 'How prices are written on your shop, in the cart and on invoices.', 'digicommerce' ) );

$ui::select(
	array(
		'key'        => 'currency',
		'label'      => __( 'Currency', 'digicommerce' ),
		'value'      => $options['currency'],
		'options'    => $currencies,
		'attributes' => array( 'data-search' => '1' ),
	)
);

$ui::select(
	array(
		'key'     => 'currency_position',
		'label'   => __( 'Symbol position', 'digicommerce' ),
		'value'   => $options['currency_position'],
		'options' => array(
			'left'        => __( 'Before the price, $99', 'digicommerce' ),
			'right'       => __( 'After the price, 99$', 'digicommerce' ),
			'left_space'  => __( 'Before the price with a space, $ 99', 'digicommerce' ),
			'right_space' => __( 'After the price with a space, 99 $', 'digicommerce' ),
		),
	)
);

$ui::text(
	array(
		'key'         => 'thousand_sep',
		'label'       => __( 'Thousands separator', 'digicommerce' ),
		'description' => __( 'One character, a space included.', 'digicommerce' ),
		'value'       => $options['thousand_sep'],
		'attributes'  => array(
			'class'     => 'digicommerce-tiny-field',
			'maxlength' => '1',
		),
	)
);

$ui::text(
	array(
		'key'        => 'decimal_sep',
		'label'      => __( 'Decimal separator', 'digicommerce' ),
		'value'      => $options['decimal_sep'],
		'attributes' => array(
			'class'     => 'digicommerce-tiny-field',
			'maxlength' => '1',
		),
	)
);

$ui::number(
	array(
		'key'   => 'num_decimals',
		'label' => __( 'Decimals', 'digicommerce' ),
		'value' => $options['num_decimals'],
		'min'   => 0,
		'max'   => 4,
	)
);

$ui::section_close();

$ui::section_open( __( 'Customer accounts', 'digicommerce' ), __( 'Where customers log in, and what they see of WordPress.', 'digicommerce' ) );

$ui::toggle(
	array(
		'key'         => 'block_admin',
		'label'       => __( 'Keep customers out of the WordPress admin', 'digicommerce' ),
		'description' => __( 'Accounts that cannot write posts go back to the shop.', 'digicommerce' ),
		'checked'     => ! empty( $options['block_admin'] ),
	)
);

$ui::toggle(
	array(
		'key'         => 'magic_link_login',
		'label'       => __( 'Sign in with a link by email', 'digicommerce' ),
		'description' => __( 'Customers can ask for a link that signs them in once, for 15 minutes, without their password. Never for accounts that can edit the site or that use two factor sign in.', 'digicommerce' ),
		'checked'     => ! empty( $options['magic_link_login'] ),
	)
);

$ui::toggle(
	array(
		'key'         => 'redirect_login',
		'label'       => __( 'Log in on the account page', 'digicommerce' ),
		'description' => __( 'The login and password pages of WordPress lead to your account page instead.', 'digicommerce' ),
		'checked'     => ! empty( $options['redirect_login'] ),
	)
);

$ui::page_select(
	array(
		'key'   => 'redirect_after_logout',
		'label' => __( 'Page after logging out', 'digicommerce' ),
		'value' => $options['redirect_after_logout'],
		'none'  => __( 'The account page', 'digicommerce' ),
	)
);

$ui::toggle(
	array(
		'key'         => 'register_form',
		'label'       => __( 'Registration form', 'digicommerce' ),
		'description' => __( 'Visitors can create an account from the account page.', 'digicommerce' ),
		'checked'     => ! empty( $options['register_form'] ),
	)
);

if ( ! defined( 'DIGICOMMERCE_PRO_VERSION' ) ) :
	?>
	<div class="digicommerce-form-row digicommerce-locked">
		<div class="digicommerce-row-label">
			<span class="digicommerce-row-title"><?php esc_html_e( 'Social login', 'digicommerce' ); ?> <span class="digicommerce-pro-tag">Pro</span></span>
			<p class="description"><?php esc_html_e( 'Let customers sign in or register with their social accounts.', 'digicommerce' ); ?></p>
		</div>
		<div class="digicommerce-field-wrap">
			<label class="digicommerce-toggle-switch"><input type="checkbox" disabled aria-label="<?php esc_attr_e( 'Social login', 'digicommerce' ); ?>"><span class="digicommerce-toggle-slider"></span></label>
			<p class="description"><a href="https://digihold.me/pricing/?utm_source=digicommerce&amp;utm_medium=locked-setting" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Available in DigiBundle', 'digicommerce' ); ?></a></p>
		</div>
	</div>
	<?php
endif;

$register_shown = array(
	'when'    => 'register_form',
	'value'   => '1',
	'visible' => ! empty( $options['register_form'] ),
);

$ui::editor(
	array(
		'key'         => 'register_text',
		'label'       => __( 'Text under the login title', 'digicommerce' ),
		'description' => __( 'A link with the id show-register opens the registration form.', 'digicommerce' ),
		'value'       => $options['register_text'],
		'rows'        => 3,
		'show'        => $register_shown,
	)
);

$ui::editor(
	array(
		'key'         => 'login_text',
		'label'       => __( 'Text under the registration title', 'digicommerce' ),
		'description' => __( 'A link with the id show-login opens the login form.', 'digicommerce' ),
		'value'       => $options['login_text'],
		'rows'        => 3,
		'show'        => $register_shown,
	)
);

$ui::section_close();

$ui::section_open( __( 'Invoices', 'digicommerce' ) );

$ui::editor(
	array(
		'key'         => 'invoices_footer',
		'label'       => __( 'Footer of each invoice', 'digicommerce' ),
		'description' => __( 'Write {year} for the current year and {site} for the name of the site.', 'digicommerce' ),
		'value'       => $options['invoices_footer'],
		'rows'        => 3,
	)
);

$ui::section_close();

$ui::section_open( __( 'Uninstall', 'digicommerce' ) );

$ui::toggle(
	array(
		'key'         => 'delete_data_on_uninstall',
		'label'       => __( 'Delete everything when the plugin is deleted', 'digicommerce' ),
		'description' => __( 'The settings and every record of the shop (orders, subscriptions, licenses, bookings, carts) are removed for good. Products, courses, pages and the files you sell stay.', 'digicommerce' ),
		'checked'     => ! empty( $options['delete_data_on_uninstall'] ),
	)
);

$ui::section_close();
