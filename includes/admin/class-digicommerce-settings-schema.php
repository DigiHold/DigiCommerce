<?php
/**
 * What each setting is: its tab, its type and its limits. The settings screen saves one tab at a time with it.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Typed list of the settings stored in the digicommerce_options row.
 */
class DigiCommerce_Settings_Schema {

	/**
	 * Settings by tab. DigiCommerce Pro adds its tabs through the filter.
	 *
	 * @return array<string, array<string, array>>
	 */
	public static function get() {
		$bool   = array( 'type' => 'bool' );
		$text   = array( 'type' => 'text' );
		$secret = array( 'type' => 'secret' );
		$page   = array( 'type' => 'page' );
		$html   = array( 'type' => 'html' );
		$color  = array( 'type' => 'color' );

		$schema = array(
			'general'   => array(
				'business_name'         => $text,
				'business_vat_number'   => $text,
				'business_address'      => $text,
				'business_address2'     => $text,
				'business_city'         => $text,
				'business_postal'       => $text,
				'business_country'      => $text,
				'business_logo'         => array( 'type' => 'image' ),
				'currency'              => $text,
				'currency_position'     => array(
					'type'    => 'choice',
					'options' => array( 'left', 'right', 'left_space', 'right_space' ),
					'default' => 'left',
				),
				'thousand_sep'          => array( 'type' => 'separator' ),
				'decimal_sep'           => array( 'type' => 'separator' ),
				'num_decimals'          => array(
					'type' => 'int',
					'min'  => 0,
					'max'  => 4,
				),
				'block_admin'           => $bool,
				'redirect_login'        => $bool,
				'magic_link_login'      => $bool,
				'redirect_after_logout' => $page,
				'register_form'         => $bool,
				'register_text'         => $html,
				'login_text'            => $html,
				'invoices_footer'       => $html,
				'delete_data_on_uninstall' => $bool,
			),
			'product'   => array(
				'product_slug'     => array( 'type' => 'slug' ),
				'product_cat_slug' => array( 'type' => 'slug' ),
				'product_tag_slug' => array( 'type' => 'slug' ),
				'product_cpt'      => $bool,
			),
			'pages'     => array(
				'account_page_id'         => $page,
				'reset_password_page_id'  => $page,
				'checkout_page_id'        => $page,
				'payment_success_page_id' => $page,
			),
			'payment'   => array(
				'stripe_mode'                 => array(
					'type'    => 'choice',
					'options' => array( 'test', 'live' ),
					'default' => 'test',
				),
				'stripe_test_publishable_key' => $text,
				'stripe_test_secret_key'      => $secret,
				'stripe_live_publishable_key' => $text,
				'stripe_live_secret_key'      => $secret,
				'stripe_webhook_secret'       => $secret,
				'paypal_sandbox'              => $bool,
				'paypal_client_id'            => $text,
				'paypal_secret'               => $secret,
				'paypal_webhook_id'           => $text,
			),
			'ai'        => array(
				'mcp_enabled'         => $bool,
				'mcp_products'        => $bool,
				'mcp_orders'          => $bool,
				'mcp_refunds'         => $bool,
				'mcp_refunds_per_day' => array(
					'type' => 'int',
					'min'  => 1,
					'max'  => 50,
				),
				'product_schema'      => $bool,
				'ai_catalog'          => $bool,
			),
			'checkout'  => array(
				'remove_taxes'           => $bool,
				'login_during_checkout'  => $bool,
				'minimal_style'          => $bool,
				'minimal_fields'         => $bool,
				'remove_product'         => $bool,
				'order_agreement'        => $html,
				'modal_terms'            => $html,
				'empty_cart_title'       => $html,
				'empty_cart_text'        => $html,
				'empty_cart_button_text' => $html,
				'empty_cart_button_url'  => array( 'type' => 'url' ),
				'empty_cart_hide_products' => $bool,
			),
			'emails'    => array(
				'email_from_name'            => $text,
				'email_from_address'         => array( 'type' => 'email' ),
				'email_header_logo'          => array( 'type' => 'image' ),
				'email_header_logo_width'    => array(
					'type' => 'int',
					'min'  => 0,
					'max'  => 1200,
				),
				'email_new_account'          => $bool,
				'email_order_confirmation'   => $bool,
				'email_order_cancelled'      => $bool,
				'email_order_refunded'       => $bool,
				'email_new_order_admin'      => $bool,
				'email_footer_text'          => $html,
				'show_social_links_in_email' => $bool,
				'social_links'               => array(
					'type'     => 'repeater',
					'sanitize' => array( DigiCommerce_Settings::instance(), 'sanitize_social_links' ),
				),
			),
			'styling'   => array(
				'disable_styling'     => $bool,
				'color_gold'          => $color,
				'color_yellow'        => $color,
				'color_border'        => $color,
				'color_light_blue'    => $color,
				'color_light_blue_bg' => $color,
				'color_dark_blue'     => $color,
				'color_dark_blue_10'  => $color,
				'color_dark_blue_20'  => $color,
				'color_hover_blue'    => $color,
				'color_grey'          => $color,
				'color_dark_grey'     => $color,
			),
			'recaptcha' => array(
				'recaptcha_site_key'   => $text,
				'recaptcha_secret_key' => $secret,
			),
		);

		/**
		 * Settings by tab, with their type. A tab with no entry here cannot be saved.
		 *
		 * @since 1.1.0
		 *
		 * @param array $schema Settings by tab.
		 */
		return apply_filters( 'digicommerce_settings_schema', $schema );
	}

	/**
	 * One value, cleaned for its type. A value that does not fit keeps the stored one.
	 *
	 * @param mixed $value    Posted value, unslashed.
	 * @param array $field    Field definition.
	 * @param mixed $previous Stored value.
	 * @return mixed
	 */
	public static function clean( $value, array $field, $previous = null ) {
		if ( 'repeater' === $field['type'] ) {
			return is_array( $value ) ? call_user_func( $field['sanitize'], $value ) : array();
		}

		if ( is_array( $value ) ) {
			return $previous;
		}

		$value = (string) $value;

		switch ( $field['type'] ) {
			case 'bool':
				return ( '' !== $value && '0' !== $value ) ? 1 : 0;

			case 'yesno':
				return ( '' !== $value && '0' !== $value && 'no' !== $value ) ? 'yes' : 'no';

			case 'int':
				if ( '' === trim( $value ) ) {
					return '';
				}
				if ( ! is_numeric( $value ) ) {
					return $previous;
				}
				$number = (int) round( (float) $value );
				$number = isset( $field['min'] ) ? max( $field['min'], $number ) : $number;
				return isset( $field['max'] ) ? min( $field['max'], $number ) : $number;

			case 'float':
				if ( '' === trim( $value ) ) {
					return '';
				}
				if ( ! is_numeric( $value ) ) {
					return $previous;
				}
				return max( isset( $field['min'] ) ? $field['min'] : 0, (float) $value );

			case 'page':
			case 'image':
				return absint( $value );

			case 'choice':
				return in_array( $value, $field['options'], true ) ? $value : ( null !== $previous ? $previous : $field['default'] );

			case 'color':
				return preg_match( '/^#[0-9a-f]{6}$/i', $value ) ? $value : '';

			case 'slug':
				return sanitize_title( $value );

			case 'separator':
				return DigiCommerce_Settings::instance()->sanitize_separator_callback( $value );

			case 'url':
				return esc_url_raw( $value );

			case 'email':
				return sanitize_email( $value );

			case 'html':
				return wp_kses_post( $value );

			case 'textarea':
				return sanitize_textarea_field( $value );

			default:
				return sanitize_text_field( $value );
		}
	}
}
