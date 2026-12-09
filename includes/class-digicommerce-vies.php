<?php
/**
 * Checks EU VAT numbers with VIES, the free service of the European Commission, before a sale goes without VAT.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * A buyer in another EU country with a VAT number pays no VAT only when VIES says the number is registered. The
 * checkout asks while the buyer types, and the answer is kept, so the payment rarely waits for VIES. When VIES does not
 * answer, VAT is charged. Within one purchase the first answer the payment used stays, so the amount charged, the amount
 * checked after a bank step and the order always agree.
 */
class DigiCommerce_Vies {

	/**
	 * VIES endpoint of the European Commission.
	 */
	const URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

	/**
	 * Answers of this request.
	 *
	 * @var array
	 */
	private static $checked = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_ajax_digicommerce_check_vat', array( __CLASS__, 'ajax' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_check_vat', array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Whether numbers are checked with VIES.
	 *
	 * @return bool
	 */
	public static function enabled() {
		/**
		 * Whether VAT numbers are checked with VIES. Turning it off trusts any number in the right format.
		 *
		 * @param bool $check Default true.
		 */
		return (bool) apply_filters( 'digicommerce_check_vat_with_vies', true );
	}

	/**
	 * VAT prefix of a country: Greek numbers start with EL.
	 *
	 * @param string $country Country code.
	 * @return string
	 */
	public static function prefix( $country ) {
		$country = strtoupper( (string) $country );
		return 'GR' === $country ? 'EL' : $country;
	}

	/**
	 * Prefix and number, as VIES knows them.
	 *
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number, with or without its prefix.
	 * @return array prefix, number.
	 */
	private static function split( $country, $vat_number ) {
		$prefix = self::prefix( $country );
		$number = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat_number ) );
		if ( 0 === strpos( $number, $prefix ) ) {
			$number = substr( $number, strlen( $prefix ) );
		}
		return array( $prefix, $number );
	}

	/**
	 * What VIES says of a number: valid, invalid, or unknown when it could not answer.
	 *
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number, with or without its prefix.
	 * @param bool   $retry True when the buyer asks again: an unanswered check is tried once more, until a payment used it.
	 * @return array state, name, proof (VIES consultation number), date.
	 */
	public static function check( $country, $vat_number, $retry = false ) {
		list( $prefix, $number ) = self::split( $country, $vat_number );

		// The answer this purchase already used, kept one hour and dropped once the order exists.
		$memo = self::memo_key( $prefix . $number );
		if ( $memo ) {
			$kept = get_transient( $memo );
			if ( is_array( $kept ) && isset( $kept['state'] ) && ! ( $retry && 'unknown' === $kept['state'] && empty( $kept['used'] ) ) ) {
				// A payment that reads the answer fixes it for the rest of the purchase.
				if ( ! $retry && empty( $kept['used'] ) ) {
					$kept['used'] = true;
					set_transient( $memo, $kept, HOUR_IN_SECONDS );
				}
				return $kept;
			}
		}

		$result = self::answer( $prefix, $number, $retry );
		if ( $memo ) {
			set_transient( $memo, $result + array( 'used' => ! $retry ), HOUR_IN_SECONDS );
		}
		return $result;
	}

	/**
	 * Drops the answer kept for a purchase, once its order exists.
	 *
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number.
	 */
	public static function forget( $country, $vat_number ) {
		list( $prefix, $number ) = self::split( $country, $vat_number );
		$memo                    = self::memo_key( $prefix . $number );
		if ( $memo ) {
			delete_transient( $memo );
		}
	}

	/**
	 * Key of the answer kept for the purchase of this buyer, during the checkout requests only.
	 *
	 * @param string $id Prefix and number.
	 * @return string Empty outside a checkout request.
	 */
	private static function memo_key( $id ) {
		if ( ! wp_doing_ajax() || ! class_exists( 'DigiCommerce_Checkout' ) ) {
			return '';
		}
		$session = (string) DigiCommerce_Checkout::instance()->get_current_session_key();
		return '' === $session ? '' : 'digicommerce_vies_s_' . md5( $session . '|' . $id );
	}

	/**
	 * Answer of VIES, from the shared cache or a new request. A valid answer is kept a week, an invalid one a day, a
	 * missing one two minutes. New requests are limited per visitor: one at a time, twenty every ten minutes.
	 *
	 * @param string $prefix VAT prefix.
	 * @param string $number Number without its prefix.
	 * @param bool   $retry Whether an unanswered check is asked again.
	 * @return array
	 */
	private static function answer( $prefix, $number, $retry ) {
		global $wpdb;
		$key = 'digicommerce_vies_' . md5( $prefix . $number );
		if ( isset( self::$checked[ $key ] ) && ( ! $retry || 'unknown' !== self::$checked[ $key ]['state'] ) ) {
			return self::$checked[ $key ];
		}
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['state'] ) && ( ! $retry || 'unknown' !== $cached['state'] ) ) {
			self::$checked[ $key ] = $cached;
			return $cached;
		}

		$result = array(
			'state' => 'unknown',
			'name'  => '',
			'proof' => '',
			'date'  => gmdate( 'c' ),
		);

		// A burst of numbers can neither hold the server's workers on VIES nor use the shop as a free relay to it.
		$visitor = class_exists( 'DigiCommerce_Security' ) ? md5( DigiCommerce_Security::instance()->get_client_ip() ) : 'server';
		$lock    = 'digicommerce_vies_' . $visitor;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 2 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return $result;
		}
		$count_key = 'digicommerce_vies_ip_' . $visitor;
		$count     = (int) get_transient( $count_key );
		if ( $count >= 20 ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			return $result;
		}
		set_transient( $count_key, $count + 1, 10 * MINUTE_IN_SECONDS );

		$with_shop = true;
		for ( $try = 0; $try < 3; $try++ ) {
			$data = self::request( $prefix, $number, $with_shop );
			// A wrong shop number in the settings must never block the check: asked again without it.
			if ( $with_shop && is_array( $data ) && self::has_error( $data, 'REQUESTER' ) ) {
				error_log( 'DigiCommerce: VIES refused the VAT number of the shop in the General settings; checks run without it.' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				$with_shop = false;
				continue;
			}
			// A register busy with checks from all over Europe answers at once: asked again a second later.
			if ( is_array( $data ) && ( self::has_error( $data, 'MAX_CONCURRENT_REQ' ) || self::has_error( $data, 'SERVICE_UNAVAILABLE' ) ) ) {
				sleep( 1 );
				continue;
			}
			break;
		}
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Only a clear yes or no counts; an error of VIES or of the country's register is no answer.
		if ( is_array( $data ) && 200 === $data['http_code'] && isset( $data['valid'] ) && empty( $data['errorWrappers'] ) && ( ! isset( $data['actionSucceed'] ) || $data['actionSucceed'] ) ) {
			$result['state'] = $data['valid'] ? 'valid' : 'invalid';
			$result['name']  = ( isset( $data['name'] ) && '---' !== $data['name'] ) ? sanitize_text_field( (string) $data['name'] ) : '';
			$result['proof'] = sanitize_text_field( (string) ( $data['requestIdentifier'] ?? '' ) );
		}

		$keep = array(
			'valid'   => WEEK_IN_SECONDS,
			'invalid' => DAY_IN_SECONDS,
			'unknown' => 2 * MINUTE_IN_SECONDS,
		);
		set_transient( $key, $result, $keep[ $result['state'] ] );
		self::$checked[ $key ] = $result;
		return $result;
	}

	/**
	 * One request to VIES.
	 *
	 * @param string $prefix VAT prefix.
	 * @param string $number Number without its prefix.
	 * @param bool   $with_shop Whether the shop's own number goes with it, for a consultation number.
	 * @return array|null Decoded answer with its http_code, null when VIES did not answer.
	 */
	private static function request( $prefix, $number, $with_shop ) {
		$body = array(
			'countryCode' => $prefix,
			'vatNumber'   => $number,
		);
		// With the shop's own number, VIES returns a consultation number: the proof the sale went without VAT rightly.
		$own = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) DigiCommerce()->get_option( 'business_vat_number' ) ) );
		if ( $with_shop && strlen( $own ) > 4 && ctype_alpha( substr( $own, 0, 2 ) ) ) {
			$body['requesterMemberStateCode'] = self::prefix( substr( $own, 0, 2 ) );
			$body['requesterNumber']          = substr( $own, 2 );
		}
		$response = wp_remote_post(
			self::URL,
			array(
				// France and Germany often take 4 to 6 seconds; past 10 the sale keeps its VAT.
				'timeout' => 10,
				'headers' => array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
				),
				'body'    => wp_json_encode( $body ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$data['http_code'] = (int) wp_remote_retrieve_response_code( $response );
		return $data;
	}

	/**
	 * Whether an answer of VIES holds an error of this kind.
	 *
	 * @param array  $data Answer of VIES.
	 * @param string $kind Part of the error code.
	 * @return bool
	 */
	private static function has_error( $data, $kind ) {
		foreach ( (array) ( $data['errorWrappers'] ?? array() ) as $error ) {
			if ( false !== strpos( (string) ( $error['error'] ?? '' ), $kind ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Checks the number the buyer typed, while the checkout is being filled in.
	 */
	public static function ajax() {
		// The answer is public register data; a cached checkout page may hold an old nonce, and the limits hold anyway.
		check_ajax_referer( 'digicommerce_check_vat', 'nonce', false );
		$country = isset( $_POST['country'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_POST['country'] ) ) ) : '';
		$number  = isset( $_POST['vat_number'] ) ? sanitize_text_field( wp_unslash( $_POST['vat_number'] ) ) : '';

		$countries = DigiCommerce()->get_countries();
		$business  = (string) DigiCommerce()->get_option( 'business_country' );
		if ( $country === $business || empty( $countries[ $country ]['eu'] ) || empty( $countries[ $business ]['eu'] ) ) {
			wp_send_json_success( array( 'state' => 'not_needed' ) );
		}
		if ( ! DigiCommerce_Orders::instance()->vat_number_format( $number, $country ) ) {
			wp_send_json_success( array( 'state' => 'invalid' ) );
		}
		// Same rule as the payment: without VIES, the format decides.
		if ( ! self::enabled() ) {
			wp_send_json_success( array( 'state' => 'valid' ) );
		}

		$result = self::check( $country, $number, true );
		wp_send_json_success(
			array(
				'state' => $result['state'],
				'name'  => $result['name'],
			)
		);
	}
}

DigiCommerce_Vies::init();
