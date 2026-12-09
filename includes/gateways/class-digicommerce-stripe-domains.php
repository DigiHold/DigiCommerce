<?php
/**
 * Registers the domain of the store with Stripe, so Apple Pay, Google Pay and Link show on the checkout without any step in Stripe.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stripe payment method domains.
 */
class DigiCommerce_Stripe_Domains {
	/**
	 * Option keeping the state of the domain in each mode.
	 */
	const OPTION = 'digicommerce_stripe_domains';

	/**
	 * Address where Apple looks for the file that proves the domain.
	 */
	const APPLE_FILE = '/.well-known/apple-developer-merchantid-domain-association';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'digicommerce_settings_saved', array( __CLASS__, 'settings_saved' ) );
		add_action( 'init', array( __CLASS__, 'serve_apple_file' ), 0 );
	}

	/**
	 * Registers the domain in each mode that has a secret key, every time the Payments tab is saved.
	 *
	 * @param string $tab Saved tab.
	 */
	public static function settings_saved( $tab ) {
		if ( 'payment' !== $tab ) {
			return;
		}

		$states = array();
		foreach ( array( 'test', 'live' ) as $mode ) {
			$secret = (string) DigiCommerce()->get_option( 'stripe_' . $mode . '_secret_key', '' );
			if ( '' !== $secret ) {
				$states[ $mode ] = self::register( $secret );
			}
		}
		update_option( self::OPTION, $states, false );
	}

	/**
	 * Registers the domain of the store with the account of one key, or asks Stripe to check it again.
	 *
	 * @param string $secret Stripe secret key.
	 * @return array domain, apple_pay, google_pay, link, error, time.
	 */
	public static function register( $secret ) {
		$host  = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$state = array(
			'domain' => $host,
			'time'   => time(),
		);

		// Stripe accepts only public domain names.
		if ( '' === $host || 'localhost' === $host || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(local|localhost|test|example|invalid)$/', $host ) ) {
			$state['error'] = __( 'Apple Pay and Google Pay need a public domain name, so they stay off on this site.', 'digicommerce' );
			return $state;
		}

		require_once DIGICOMMERCE_PLUGIN_DIR . 'vendor/autoload.php';
		$options = array( 'api_key' => $secret );

		try {
			$found  = \Stripe\PaymentMethodDomain::all(
				array(
					'domain_name' => $host,
					'limit'       => 1,
				),
				$options
			);
			$domain = $found->data[0] ?? null;

			if ( ! $domain ) {
				$domain = \Stripe\PaymentMethodDomain::create( array( 'domain_name' => $host ), $options );
			} elseif ( ! $domain->enabled ) {
				$domain = \Stripe\PaymentMethodDomain::update( $domain->id, array( 'enabled' => true ), $options );
			}

			if ( 'active' !== ( $domain->apple_pay->status ?? '' ) ) {
				$domain = $domain->validate( null, $options );
			}

			foreach ( array( 'apple_pay', 'google_pay', 'link' ) as $method ) {
				$state[ $method ] = $domain->{$method}->status ?? '';
			}
			if ( 'active' !== $state['apple_pay'] && ! empty( $domain->apple_pay->status_details->error_message ) ) {
				$state['error'] = $domain->apple_pay->status_details->error_message;
			}
		} catch ( \Stripe\Exception\ApiErrorException $e ) {
			$state['error'] = $e->getMessage();
		}

		return $state;
	}

	/**
	 * State of the domain in the current mode, for the Payments tab.
	 *
	 * @return array Empty when the tab was never saved with keys.
	 */
	public static function state() {
		$states = get_option( self::OPTION, array() );
		$mode   = 'live' === DigiCommerce()->get_option( 'stripe_mode', 'test' ) ? 'live' : 'test';
		return is_array( $states ) && isset( $states[ $mode ] ) ? $states[ $mode ] : array();
	}

	/**
	 * Serves the file Apple reads to prove the domain, when no real file is there.
	 */
	public static function serve_apple_file() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( self::APPLE_FILE !== $path || ! DigiCommerce()->is_stripe_enabled() ) {
			return;
		}

		header( 'Content-Type: text/plain; charset=utf-8' );
		header( 'Cache-Control: public, max-age=86400' );
		readfile( DIGICOMMERCE_PLUGIN_DIR . 'includes/gateways/files/apple-developer-merchantid-domain-association' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_readfile
		exit;
	}
}

DigiCommerce_Stripe_Domains::init();
