<?php
defined( 'ABSPATH' ) || exit;

/**
 * Administration options management for DigiCommerce
 */
class DigiCommerce_Settings {
	/**
	 * Instance of the class
	 *
	 * @var DigiCommerce_Settings
	 */
	private static $instance = null;

	/**
	 * Get instance of the class
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor: Initialize hooks
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_plugin_admin_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_init', array( $this, 'process_form_submission' ) );
		add_action( 'admin_post_digicommerce_hide_upgrade', array( $this, 'hide_upgrade' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ), 99 );
		add_filter( 'update_footer', array( $this, 'update_footer' ), 99 );
		add_filter( 'language_attributes', array( $this, 'attribute_to_html' ) );
	}

	/**
	 * Initialize the administration page
	 */
	public function add_plugin_admin_menu() {
		// Add main menu
		add_menu_page(
			esc_html__( 'DigiCommerce', 'digicommerce' ),
			esc_html__( 'DigiCommerce', 'digicommerce' ),
			'manage_options',
			'digicommerce-settings',
			array( $this, 'render_settings_page' ),
			'data:image/svg+xml;base64,' . base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 512 512"><path d="M431.8096,405.658c7.805,0,14.8577,3.0646,19.9946,8.0013,5.291,5.125,8.2577,12.0753,8.2461,19.3185,0,7.5368-3.1537,14.3732-8.2461,19.31-5.303,5.1279-12.4966,8.0048-19.9946,7.9962-7.4913.0114-14.6783-2.8663-19.9697-7.9962-5.2996-5.1175-8.274-12.0661-8.2657-19.3099,0-7.5505,3.1626-14.3732,8.2657-19.3185,5.2926-5.1289,12.4784-8.008,19.9697-8.0013h0ZM161.2157,405.658c7.8033,0,14.8666,3.0646,19.9698,8.0013,5.3053,5.1176,8.2816,12.0708,8.2693,19.3185,0,7.5368-3.1572,14.3732-8.2693,19.31-5.2898,5.1323-12.4779,8.0105-19.9698,7.9962-7.489.013-14.6738-2.8652-19.9609-7.9962-5.3041-5.1148-8.2804-12.0649-8.2693-19.3099,0-7.5505,3.1572-14.3732,8.2693-19.3185,5.2881-5.1301,12.4718-8.0097,19.9609-8.0013h0ZM70.8173,51.7125l13.3742,54.3146H11.9984c-6.6265,0-11.9984,5.1967-11.9984,11.6071s5.3719,11.6071,11.9984,11.6071h168.0415c6.6251,0,11.9957,5.1955,11.9957,11.6045s-5.3707,11.6045-11.9957,11.6045h-84.4148l4.059,16.5034h-15.0427c-6.6265,0-11.9984,5.1967-11.9984,11.6071s5.3719,11.6071,11.9984,11.6071h107.8548c6.6265.0781,11.9329,5.3382,11.8521,11.7486-.0794,6.3002-5.3395,11.3888-11.8521,11.4656h-81.3891l4.2156,17.1315H19.4637c-6.6222,0-11.9904,5.1949-11.9904,11.6045s5.37,11.6045,11.9904,11.6045h189.6423c6.6265.0776,11.9334,5.3371,11.8532,11.7475-.0788,6.301-5.3398,11.3905-11.8532,11.4667h-82.3443l4.4522,18.0986c-10.6172,1.1959-20.169,5.8934-27.3728,12.8521-8.392,8.127-13.6001,19.3375-13.6001,31.6785s5.2099,23.5567,13.6001,31.675c8.4009,8.1322,19.9893,13.167,32.757,13.167h4.3081c-6.2068,2.5447-11.849,6.2217-16.6186,10.8302-9.8154,9.4669-15.3236,22.3293-15.3042,35.7377,0,13.9499,5.8449,26.5783,15.3042,35.7239,9.4539,9.1456,22.5169,14.7999,36.9281,14.7999,14.4201,0,27.4884-5.6543,36.9423-14.7999,9.4539-9.1456,15.2988-21.774,15.2988-35.7239.0189-13.4072-5.487-26.2688-15.2988-35.7377-4.7717-4.6085-10.4157-8.2854-16.624-10.8302h229.9554c-6.2038,2.5444-11.8426,6.2215-16.608,10.8302-9.4539,9.1456-15.3042,21.7826-15.3042,35.7377s5.8502,26.5783,15.3042,35.7239c9.4539,9.1456,22.5062,14.7999,36.9281,14.7999s27.4635-5.6543,36.9228-14.7999c9.4592-9.1456,15.3273-21.774,15.3273-35.7239s-5.8698-26.592-15.3273-35.7377c-4.7546-4.6126-10.3878-8.2904-16.5884-10.8302h17.122c6.5973,0,11.9815-5.1949,11.9815-11.6097s-5.3842-11.6097-11.9815-11.6097H136.5981c-6.1366,0-11.7236-2.4348-15.7897-6.3529-4.0501-3.9284-6.5777-9.3246-6.5777-15.2697,0-5.9365,2.5276-11.3327,6.5777-15.2594,4.0644-3.9181,9.6531-6.3632,15.7897-6.3632h291.9422c9.7154,0,18.714-3.1438,25.8822-8.5967,7.1309-5.4289,12.4173-13.1429,14.7456-22.3212l42.25-167.6998c.3924-1.1921.5887-2.4365.5816-3.6875,0-6.4097-5.3362-11.6097-11.9815-11.6097H108.8518l-16.7983-68.2231c-1.1326-5.4143-6.0524-9.3065-11.7627-9.3057H30.0631c-6.626-.0019-11.9991,5.1929-12.0011,11.6028v.0069c0,6.409,5.3707,11.6045,11.9957,11.6045h40.7595v-.0017Z" fill="currentColor" fill-rule="evenodd"/></svg>' ),
			50
		);

		// Add submenu for the options page
		add_submenu_page(
			'digicommerce-settings',
			esc_html__( 'Settings', 'digicommerce' ),
			esc_html__( 'Settings', 'digicommerce' ),
			'manage_options',
			'digicommerce-settings',
			array( $this, 'render_settings_page' )
		);
	}

	/**
	 * Register settings
	 */
	public function register_settings() {
		$text = array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_text_field_callback' ),
		);

		$email = array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_email_callback' ),
		);

		$absint = array(
			'type'              => 'integer',
			'sanitize_callback' => array( $this, 'sanitize_absint_callback' ),
		);

		$kses = array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_kses_callback' ),
		);

		$bool = array(
			'type'              => 'boolean',
			'sanitize_callback' => array( $this, 'sanitize_bool_callback' ),
		);

		$email_bool = array(
			'type'              => 'boolean',
			'sanitize_callback' => array( $this, 'sanitize_bool_callback' ),
			'default'           => 1,
		);

		$hex = array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_hex_callback' ),
		);

		$raw = array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_url_callback' ),
		);

		$social = array(
			'type'              => 'array',
			'sanitize_callback' => array( $this, 'sanitize_social_links' ),
		);

		$separator = array(
			'type'              => 'string',
			'sanitize_callback' => array( $this, 'sanitize_separator_callback' ),
		);

		// General Tab.
		register_setting( 'digicommerce_options', 'digicommerce_business_name', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_vat_number', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_country', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_address', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_address2', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_city', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_postal', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_business_logo', $absint ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_currency', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_currency_position', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_thousand_sep', $separator ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_decimal_sep', $separator ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_num_decimals', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_block_admin', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_redirect_login', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_redirect_after_logout', $absint ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_register_form', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_register_text', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_login_text', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_invoices_footer', $kses ); // phpcs:ignore

		// Product Tab.
		register_setting( 'digicommerce_options', 'digicommerce_product_slug', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_product_cat_slug', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_product_tag_slug', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_product_cpt', $bool ); // phpcs:ignore

		// Pages Tab.
		register_setting( 'digicommerce_options', 'digicommerce_account_page_id', $absint ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_reset_password_page_id', $absint ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_checkout_page_id', $absint ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_payment_success_page_id', $absint ); // phpcs:ignore

		// reCAPTCHA Tab.
		register_setting( 'digicommerce_options', 'digicommerce_recaptcha_site_key', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_recaptcha_secret_key', $text ); // phpcs:ignore

		// Payment Tab.
		register_setting( 'digicommerce_options', 'digicommerce_stripe_mode', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_stripe_test_publishable_key', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_stripe_test_secret_key', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_stripe_live_publishable_key', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_stripe_live_secret_key', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_stripe_webhook_secret', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_paypal_sandbox', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_paypal_client_id', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_paypal_secret', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_paypal_webhook_id', $text ); // phpcs:ignore

		// Checkout Tab.
		register_setting( 'digicommerce_options', 'digicommerce_remove_taxes', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_login_during_checkout', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_minimal_style', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_minimal_fields', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_order_agreement', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_modal_terms', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_remove_product', $bool ); // phpcs:ignore

		// Empty Cart Tab.
		register_setting( 'digicommerce_options', 'digicommerce_empty_cart_title', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_empty_cart_text', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_empty_cart_button_text', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_empty_cart_button_url', $raw ); // phpcs:ignore

		// Emails Tab.
		register_setting( 'digicommerce_options', 'digicommerce_email_from_name', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_from_address', $email ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_header_logo', $absint ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_header_logo_width', $text ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_new_account', $email_bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_order_confirmation', $email_bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_order_cancelled', $email_bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_order_refunded', $email_bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_new_order_admin', $email_bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_email_footer_text', $kses ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_show_social_links_in_email', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_social_links', $social ); // phpcs:ignore

		// Styling Tab.
		register_setting( 'digicommerce_options', 'digicommerce_disable_styling', $bool ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_gold', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_yellow', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_border', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_light_blue', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_light_blue_bg', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_dark_blue', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_dark_blue_10', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_dark_blue_20', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_hover_blue', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_grey', $hex ); // phpcs:ignore
		register_setting( 'digicommerce_options', 'digicommerce_color_dark_grey', $hex ); // phpcs:ignore
	}

	/**
	 * Sanitize text fields.
	 *
	 * @param string $input Text to sanitize.
	 * @return string
	 */
	public function sanitize_text_field_callback( $input ) {
		return sanitize_text_field( $input );
	}

	/**
	 * Sanitize email fields.
	 *
	 * @param string $input Email to sanitize.
	 * @return string
	 */
	public function sanitize_email_callback( $input ) {
		return sanitize_email( $input );
	}

	/**
	 * Sanitize integer fields.
	 *
	 * @param mixed $input Value to convert to integer.
	 * @return int
	 */
	public function sanitize_absint_callback( $input ) {
		return absint( $input );
	}

	/**
	 * Sanitize HTML content with allowed tags.
	 *
	 * @param string $input HTML content to sanitize.
	 * @return string
	 */
	public function sanitize_kses_callback( $input ) {
		return wp_kses_post( $input );
	}

	/**
	 * Sanitize boolean values.
	 *
	 * @param mixed $input Value to convert to boolean.
	 * @return int 0 or 1
	 */
	public function sanitize_bool_callback( $input ) {
		return isset( $input ) && 1 === (int) $input ? 1 : 0;
	}

	/**
	 * Sanitize URL fields.
	 *
	 * @param string $input URL to sanitize.
	 * @return string
	 */
	public function sanitize_url_callback( $input ) {
		return esc_url_raw( $input );
	}

	/**
	 * Sanitize hex color values.
	 *
	 * @param string $input Color hex code to sanitize.
	 * @return string
	 */
	public function sanitize_hex_callback( $input ) {
		return sanitize_hex_color( $input );
	}

	/**
	 * Sanitize separator fields (thousand_sep, decimal_sep).
	 *
	 * @param string $input Separator to sanitize.
	 * @return string
	 */
	public function sanitize_separator_callback( $input ) {
		// One character, a space included: "1 000" is how many countries write numbers.
		$input = (string) $input;
		return '' === trim( $input ) && '' !== $input ? ' ' : mb_substr( trim( $input ), 0, 1 );
	}

	/**
	 * Hides the DigiCommerce Pro box of the settings screen for this user, for good.
	 */
	public function hide_upgrade() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'digicommerce' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'digicommerce_hide_upgrade' );
		update_user_meta( get_current_user_id(), 'digicommerce_hide_upgrade', 1 );
		wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url( 'admin.php?page=digicommerce-settings' ) );
		exit;
	}

	/**
	 * Save the tab that was posted: only its settings, each cleaned for its type, in one write.
	 */
	public function process_form_submission() {
		if ( ! isset( $_POST['digicommerce_save_settings'] ) || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		check_admin_referer( 'digicommerce_settings_nonce' );

		$tab    = isset( $_POST['active_tab'] ) ? sanitize_key( wp_unslash( $_POST['active_tab'] ) ) : '';
		$schema = DigiCommerce_Settings_Schema::get();

		if ( ! isset( $schema[ $tab ] ) ) {
			return;
		}

		$slugs  = array( 'product_slug', 'product_cat_slug', 'product_tag_slug' );
		$before = array_map( array( DigiCommerce(), 'get_option' ), $slugs );
		$values = array();

		foreach ( $schema[ $tab ] as $key => $field ) {
			if ( isset( $_POST[ $key ] ) ) {
				$raw = wp_unslash( $_POST[ $key ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Cleaned for its type on the next line.
			} elseif ( in_array( $field['type'], array( 'bool', 'yesno', 'repeater' ), true ) ) {
				// An unticked box and an empty list are not posted.
				$raw = 'repeater' === $field['type'] ? array() : '0';
			} else {
				continue;
			}

			$values[ $key ] = DigiCommerce_Settings_Schema::clean( $raw, $field, DigiCommerce()->get_option( $key, null ) );
		}

		DigiCommerce()->set_options( $values );

		/**
		 * After the settings of one tab are saved.
		 *
		 * @since 1.1.0
		 *
		 * @param string $tab    Tab id.
		 * @param array  $values Saved values.
		 */
		do_action( 'digicommerce_settings_saved', $tab, $values );

		// Addresses of products are rebuilt only when one of their bases changed.
		if ( array_map( array( DigiCommerce(), 'get_option' ), $slugs ) !== $before ) {
			flush_rewrite_rules();
		}

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'digicommerce-settings',
					'tab'              => $tab,
					'settings-updated' => 'true',
				),
				admin_url( 'admin.php' )
			)
		);
		exit;
	}

	/**
	 * Sanitization method for social medias
	 *
	 * @param array $links Social links.
	 */
	public function sanitize_social_links( $links ) {
		if ( ! is_array( $links ) ) {
			return array();
		}

		$platforms = array( 'facebook', 'twitter', 'instagram', 'linkedin', 'youtube', 'pinterest', 'tiktok', 'github' );
		$clean     = array();

		foreach ( $links as $link ) {
			if ( ! is_array( $link ) || empty( $link['url'] ) || ! in_array( $link['platform'] ?? '', $platforms, true ) ) {
				continue;
			}
			$clean[] = array(
				'platform' => $link['platform'],
				'url'      => esc_url_raw( $link['url'] ),
			);
		}

		return $clean;
	}

	/**
	 * Tabs of the settings screen, in groups. Tabs added by another plugin and not placed in a group land in the last one.
	 *
	 * @return array<string, array{title: string, tabs: array<string, string>}>
	 */
	public function get_tab_groups() {
		$tabs = apply_filters(
			'digicommerce_settings_tabs',
			array(
				'general'   => esc_html__( 'General', 'digicommerce' ),
				'product'   => esc_html__( 'Products', 'digicommerce' ),
				'pages'     => esc_html__( 'Pages', 'digicommerce' ),
				'payment'   => esc_html__( 'Payments', 'digicommerce' ),
				'checkout'  => esc_html_x( 'Checkout', 'settings of the checkout page', 'digicommerce' ),
				'emails'    => esc_html__( 'Emails', 'digicommerce' ),
				'styling'   => esc_html__( 'Styling', 'digicommerce' ),
				'recaptcha' => esc_html__( 'reCAPTCHA', 'digicommerce' ),
				'ai'        => esc_html__( 'AI apps', 'digicommerce' ),
			)
		);

		$groups = array(
			'store'       => array(
				'title' => __( 'Store', 'digicommerce' ),
				'ids'   => array( 'general', 'product', 'pages', 'payment', 'checkout', 'emails', 'styling', 'recaptcha' ),
			),
			'selling'     => array(
				'title' => __( 'Selling', 'digicommerce' ),
				'ids'   => array( 'coupon', 'subscriptions', 'license', 'side-cart', 'abandoned-cart', 'reviews', 'affiliation' ),
			),
			'courses'     => array(
				'title' => __( 'Bookings and courses', 'digicommerce' ),
				'ids'   => array( 'booking', 'programs' ),
			),
			'connections' => array(
				'title' => __( 'Connections', 'digicommerce' ),
				'ids'   => array( 'ai', 's3', 'mailing-list', 'social-login' ),
			),
		);

		$result = array();
		foreach ( $groups as $group_id => $group ) {
			$result[ $group_id ] = array(
				'title' => $group['title'],
				'tabs'  => array_intersect_key( $tabs, array_flip( $group['ids'] ) ),
			);
			$tabs = array_diff_key( $tabs, array_flip( $group['ids'] ) );
		}

		$result['connections']['tabs'] += $tabs;

		return array_filter(
			$result,
			static function ( $group ) {
				return ! empty( $group['tabs'] );
			}
		);
	}

	/**
	 * The tab asked for in the address, or General when it is not a known tab.
	 *
	 * @param array $groups Tab groups.
	 * @return string
	 */
	private function get_active_tab( array $groups ) {
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'general'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the tab to show.

		foreach ( $groups as $group ) {
			if ( isset( $group['tabs'][ $tab ] ) ) {
				return $tab;
			}
		}

		return 'general';
	}

	/**
	 * Display settings page
	 */
	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$groups     = $this->get_tab_groups();
		$active_tab = $this->get_active_tab( $groups );
		$schema     = DigiCommerce_Settings_Schema::get();
		$options    = $this->get_options();

		require DIGICOMMERCE_PLUGIN_DIR . 'admin/views/settings.php';
	}

	/**
	 * Print the fields of one tab.
	 *
	 * @param string $tab_id  Tab id.
	 * @param array  $options Settings with their defaults.
	 */
	public function render_tab_content( $tab_id, $options ) {
		$file = DIGICOMMERCE_PLUGIN_DIR . 'admin/views/settings/' . $tab_id . '.php';

		if ( in_array( $tab_id, array( 'general', 'product', 'pages', 'payment', 'checkout', 'emails', 'styling', 'recaptcha', 'ai' ), true ) && file_exists( $file ) ) {
			$ui = 'DigiCommerce_Admin_UI';
			require $file;
			return;
		}

		/**
		 * Print the fields of a tab another plugin adds.
		 *
		 * @param string $tab_id Tab id.
		 */
		do_action( 'digicommerce_render_tab_content', $tab_id );
	}

	/**
	 * Get options helper
	 */
	public function get_options() {
		$options = array(
			// General Tab.
			'business_name'               => DigiCommerce()->get_option( 'business_name' ),
			'business_vat_number'         => DigiCommerce()->get_option( 'business_vat_number' ),
			'business_country'            => DigiCommerce()->get_option( 'business_country' ),
			'business_address'            => DigiCommerce()->get_option( 'business_address' ),
			'business_address2'           => DigiCommerce()->get_option( 'business_address2' ),
			'business_city'               => DigiCommerce()->get_option( 'business_city' ),
			'business_postal'             => DigiCommerce()->get_option( 'business_postal' ),
			'business_logo'               => DigiCommerce()->get_option( 'business_logo' ),
			'currency'                    => DigiCommerce()->get_option( 'currency', 'USD' ),
			'currency_position'           => DigiCommerce()->get_option( 'currency_position', 'left' ),
			'thousand_sep'                => DigiCommerce()->get_option( 'thousand_sep', ',' ),
			'decimal_sep'                 => DigiCommerce()->get_option( 'decimal_sep', '.' ),
			'num_decimals'                => DigiCommerce()->get_option( 'num_decimals', '2' ),
			'block_admin'                 => DigiCommerce()->get_option( 'block_admin', false ),
			'redirect_login'              => DigiCommerce()->get_option( 'redirect_login', false ),
			'magic_link_login'            => DigiCommerce()->get_option( 'magic_link_login', false ),
			'redirect_after_logout'       => DigiCommerce()->get_option( 'redirect_after_logout', '' ),
			'register_form'               => DigiCommerce()->get_option( 'register_form', false ),
			'register_text'               => wp_kses_post(
				DigiCommerce()->get_option(
					'register_text',
					sprintf(
					/* translators: %1$s: Link HTML */
						esc_html__( 'Not a customer yet? %1$sLet\'s get started%2$s', 'digicommerce' ),
						'<a href="#" id="show-register">',
						'</a>',
					)
				)
			),
			'login_text'                  => wp_kses_post(
				DigiCommerce()->get_option(
					'login_text',
					sprintf(
					/* translators: %1$s: Link HTML */
						esc_html__( 'Already a member? %1$sLogin to your account%2$s', 'digicommerce' ),
						'<a href="#" id="show-login">',
						'</a>',
					)
				)
			),
			'invoices_footer'             => wp_kses_post(
				DigiCommerce()->get_option(
					'invoices_footer',
					sprintf(
					/* translators: %1$s: Year placeholder, %2$s: Site name placeholder */
						esc_html__( 'Copyright © %1$s %2$s All rights reserved.', 'digicommerce' ),
						'{year}',
						'{site}'
					)
				)
			),

			// Product Tab.
			'product_slug'                => DigiCommerce()->get_option( 'product_slug', 'digital-product' ),
			'product_cat_slug'            => DigiCommerce()->get_option( 'product_cat_slug', 'digital-product-category' ),
			'product_tag_slug'            => DigiCommerce()->get_option( 'product_tag_slug', 'digital-product-tag' ),
			'product_cpt'                 => DigiCommerce()->get_option( 'product_cpt', false ),

			// Pages Tab.
			'account_page_id'             => DigiCommerce()->get_option( 'account_page_id', '' ),
			'reset_password_page_id'      => DigiCommerce()->get_option( 'reset_password_page_id', '' ),
			'checkout_page_id'            => DigiCommerce()->get_option( 'checkout_page_id', '' ),
			'payment_success_page_id'     => DigiCommerce()->get_option( 'payment_success_page_id', '' ),

			// reCAPTCHA Tab.
			'recaptcha_site_key'          => DigiCommerce()->get_option( 'recaptcha_site_key', '' ),
			'recaptcha_secret_key'        => DigiCommerce()->get_option( 'recaptcha_secret_key', '' ),

			// Payment Tab.
			'stripe_mode'                 => DigiCommerce()->get_option( 'stripe_mode', 'test' ),
			'stripe_test_publishable_key' => DigiCommerce()->get_option( 'stripe_test_publishable_key', '' ),
			'stripe_test_secret_key'      => DigiCommerce()->get_option( 'stripe_test_secret_key', '' ),
			'stripe_live_publishable_key' => DigiCommerce()->get_option( 'stripe_live_publishable_key', '' ),
			'stripe_live_secret_key'      => DigiCommerce()->get_option( 'stripe_live_secret_key', '' ),
			'stripe_webhook_secret'       => DigiCommerce()->get_option( 'stripe_webhook_secret', '' ),
			'paypal_sandbox'              => DigiCommerce()->get_option( 'paypal_sandbox', '0' ),
			'paypal_client_id'            => DigiCommerce()->get_option( 'paypal_client_id', '' ),
			'paypal_secret'               => DigiCommerce()->get_option( 'paypal_secret', '' ),
			'paypal_webhook_id'           => DigiCommerce()->get_option( 'paypal_webhook_id', '' ),

			// Checkout Tab.
			'remove_taxes'                => DigiCommerce()->get_option( 'remove_taxes', false ),
			'login_during_checkout'       => DigiCommerce()->get_option( 'login_during_checkout', false ),
			'minimal_style'               => DigiCommerce()->get_option( 'minimal_style', false ),
			'minimal_fields'              => DigiCommerce()->get_option( 'minimal_fields', false ),
			'order_agreement'             => DigiCommerce()->get_option( 'order_agreement', '' ),
			'modal_terms'                 => DigiCommerce()->get_option( 'modal_terms', '' ),
			'remove_product'              => DigiCommerce()->get_option( 'remove_product', false ),

			// Empty cart Tab.
			'empty_cart_title'            => DigiCommerce()->get_option( 'empty_cart_title', esc_html__( 'Your cart is empty', 'digicommerce' ) ),
			'empty_cart_text'             => DigiCommerce()->get_option( 'empty_cart_text', esc_html__( 'Products you add from the shop show up here, ready to pay.', 'digicommerce' ) ),
			'empty_cart_button_text'      => DigiCommerce()->get_option( 'empty_cart_button_text', esc_html__( 'Browse the shop', 'digicommerce' ) ),
			'empty_cart_button_url'       => DigiCommerce()->get_option( 'empty_cart_button_url', esc_url( get_home_url() ) ),
			'empty_cart_hide_products'    => DigiCommerce()->get_option( 'empty_cart_hide_products', false ),

			// Emails Tab.
			'email_from_name'             => DigiCommerce()->get_option( 'email_from_name', esc_html( get_bloginfo( 'name' ) ) ),
			'email_from_address'          => DigiCommerce()->get_option( 'email_from_address', esc_html( get_bloginfo( 'admin_email' ) ) ),
			'email_header_logo'           => DigiCommerce()->get_option( 'email_header_logo', '' ),
			'email_header_logo_width'     => DigiCommerce()->get_option( 'email_header_logo_width', '' ),
			'email_new_account'           => DigiCommerce()->get_option( 'email_new_account' ),
			'email_order_confirmation'    => DigiCommerce()->get_option( 'email_order_confirmation' ),
			'email_order_cancelled'       => DigiCommerce()->get_option( 'email_order_cancelled' ),
			'email_order_refunded'        => DigiCommerce()->get_option( 'email_order_refunded' ),
			'email_new_order_admin'       => DigiCommerce()->get_option( 'email_new_order_admin' ),
			'email_footer_text'           => wp_kses_post(
				DigiCommerce()->get_option(
					'email_footer_text',
					sprintf(
						/* translators: %1$s: Year placeholder, %2$s: Site name placeholder */
						__( '<p>Copyright © %1$s %2$s All rights reserved.<br>You received this message because you\'re a member of %2$s.</p> <p>Our mailing address is:<br>%2$s - 48 Street address - City, 1022 Country</p>', 'digicommerce' ),
						'{year}',
						'{site}'
					)
				)
			),
			'show_social_links_in_email'  => DigiCommerce()->get_option( 'show_social_links_in_email', false ),
			'social_links'                => DigiCommerce()->get_option( 'social_links', array() ),

			// Styling Tab.
			'disable_styling'             => DigiCommerce()->get_option( 'disable_styling' ),
			'color_gold'                  => DigiCommerce()->get_option( 'color_gold', '' ),
			'color_yellow'                => DigiCommerce()->get_option( 'color_yellow', '' ),
			'color_border'                => DigiCommerce()->get_option( 'color_border', '' ),
			'color_light_blue'            => DigiCommerce()->get_option( 'color_light_blue', '' ),
			'color_light_blue_bg'         => DigiCommerce()->get_option( 'color_light_blue_bg', '' ),
			'color_dark_blue'             => DigiCommerce()->get_option( 'color_dark_blue', '' ),
			'color_dark_blue_10'          => DigiCommerce()->get_option( 'color_dark_blue_10', '' ),
			'color_dark_blue_20'          => DigiCommerce()->get_option( 'color_dark_blue_20', '' ),
			'color_hover_blue'            => DigiCommerce()->get_option( 'color_hover_blue', '' ),
			'color_grey'                  => DigiCommerce()->get_option( 'color_grey', '' ),
			'color_dark_grey'             => DigiCommerce()->get_option( 'color_dark_grey', '' ),
			'delete_data_on_uninstall'    => DigiCommerce()->get_option( 'delete_data_on_uninstall', 0 ),
		);

		// AI apps tab.
		foreach ( array( 'mcp_enabled', 'mcp_products', 'mcp_orders', 'mcp_refunds' ) as $key ) {
			$options[ $key ] = (bool) DigiCommerce()->get_option( $key, false );
		}
		$options['mcp_refunds_per_day'] = (int) DigiCommerce()->get_option( 'mcp_refunds_per_day', 3 );
		$options['product_schema']      = (bool) DigiCommerce()->get_option( 'product_schema', true );
		$options['ai_catalog']          = (bool) DigiCommerce()->get_option( 'ai_catalog', false );

		return apply_filters( 'digicommerce_get_options', $options );
	}

	/**
	 * Assets of the settings screen. The stylesheet also dresses the other DigiCommerce screens that print the header.
	 *
	 * @param string $hook The current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( false === strpos( $hook, 'digicommerce' ) && false === strpos( $hook, 'digi-' ) ) {
			return;
		}

		wp_enqueue_style( 'digicommerce-settings', DIGICOMMERCE_PLUGIN_URL . 'assets/css/admin/settings.css', array(), DIGICOMMERCE_VERSION );

		if ( 'toplevel_page_digicommerce-settings' !== $hook ) {
			wp_enqueue_script( 'digicommerce-list', DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/list.js', array(), DIGICOMMERCE_VERSION, true );
			wp_localize_script(
				'digicommerce-list',
				'digicommerceList',
				array(
					'i18n' => array(
						/* translators: %d: number of checked entries */
						'selected'      => __( '%d selected', 'digicommerce' ),
						'clear'         => __( 'Clear', 'digicommerce' ),
						'confirmDelete' => __( 'Delete the checked entries for good? This cannot be undone.', 'digicommerce' ),
					),
				)
			);
			return;
		}

		wp_enqueue_media();
		wp_enqueue_script( 'choices', DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/choices.js', array(), '11.0.2', true );
		wp_enqueue_script( 'digicommerce-admin', DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/options.js', array( 'choices' ), DIGICOMMERCE_VERSION, true );

		wp_localize_script(
			'digicommerce-admin',
			'digiCommerceAdmin',
			array(
				'i18n'      => array(
					'changes'     => __( 'You have changes to save', 'digicommerce' ),
					'saved'       => __( 'All changes are saved', 'digicommerce' ),
					'copy'        => __( 'Copy', 'digicommerce' ),
					'copied'      => __( 'Copied', 'digicommerce' ),
					'show'        => __( 'Show', 'digicommerce' ),
					'hide'        => __( 'Hide', 'digicommerce' ),
					'chooseImage' => __( 'Choose an image', 'digicommerce' ),
					'useImage'    => __( 'Use this image', 'digicommerce' ),
					'search'      => __( 'Type to search', 'digicommerce' ),
					'noResults'   => __( 'Nothing found', 'digicommerce' ),
					'remove'      => __( 'Remove', 'digicommerce' ),
					'profileUrl'  => __( 'Address of the profile', 'digicommerce' ),
					'platform'    => __( 'Network', 'digicommerce' ),
				),
				'platforms' => array(
					'facebook'  => 'Facebook',
					'twitter'   => 'X',
					'instagram' => 'Instagram',
					'linkedin'  => 'LinkedIn',
					'youtube'   => 'YouTube',
					'pinterest' => 'Pinterest',
					'tiktok'    => 'TikTok',
				),
			)
		);
	}

	/**
	 * One sentence at the bottom of the DigiCommerce screens.
	 *
	 * @param string $text Default footer text.
	 * @return string
	 */
	public function footer_text( $text ) {
		$screen = get_current_screen();

		if ( ! $screen || ( false === strpos( $screen->id, 'digicommerce' ) && false === strpos( $screen->id, 'digi-' ) ) ) {
			return $text;
		}

		return sprintf(
			/* translators: %s: link to the reviews of DigiCommerce on WordPress.org */
			esc_html__( 'If DigiCommerce helps you, %s helps other people find it.', 'digicommerce' ),
			'<a href="https://wordpress.org/support/plugin/digicommerce/reviews/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'a review on WordPress.org', 'digicommerce' ) . '</a>'
		);
	}

	/**
	 * Versions at the bottom right of the DigiCommerce screens.
	 *
	 * @param string $version Version text.
	 * @return string
	 */
	public function update_footer( $version ) {
		$screen = get_current_screen();

		if ( $screen && ( false !== strpos( $screen->id, 'digicommerce' ) || false !== strpos( $screen->id, 'digi-' ) ) ) {
			$version .= ' | DigiCommerce ' . DIGICOMMERCE_VERSION;
			if ( defined( 'DIGICOMMERCE_PRO_VERSION' ) ) {
				$version .= ' | DigiCommerce Pro ' . DIGICOMMERCE_PRO_VERSION;
			}
		}

		return $version;
	}

	/**
	 * Add dir attr to HTML for LTR direction for compatibility with Tailwind
	 *
	 * @param string $lang_attr The current lang attribute.
	 */
	public function attribute_to_html( $lang_attr ) {
		if ( ! is_rtl() ) {
			// Only add dir="ltr" when the site is NOT in RTL mode
			return $lang_attr . ' dir="ltr"';
		}

		return $lang_attr;
	}
}

// Initialize the settings class.
DigiCommerce_Settings::instance();
