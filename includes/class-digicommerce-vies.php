<?php
/**
 * Checks EU VAT numbers with VIES, the free service of the European Commission, before a sale goes without VAT.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * A buyer in another EU country with a VAT number pays no VAT only when VIES says the number is registered. The answer
 * is kept, so the checkout asks VIES once while the buyer types and the payment never waits for it. When VIES does not
 * answer, VAT is charged.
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
	 * What VIES says of a number: valid, invalid, or unknown when it could not answer. A valid answer is kept a week, an
	 * invalid one a day, a missing one two minutes.
	 *
	 * @param string $country Country of the buyer.
	 * @param string $vat_number VAT number, with or without its prefix.
	 * @return array state, name, proof (VIES consultation number), date.
	 */
	public static function check( $country, $vat_number ) {
		$prefix = self::prefix( $country );
		$number = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) $vat_number ) );
		if ( 0 === strpos( $number, $prefix ) ) {
			$number = substr( $number, strlen( $prefix ) );
		}
		$key = 'digicommerce_vies_' . md5( $prefix . $number );
		if ( isset( self::$checked[ $key ] ) ) {
			return self::$checked[ $key ];
		}
		$cached = get_transient( $key );
		if ( is_array( $cached ) && isset( $cached['state'] ) ) {
			self::$checked[ $key ] = $cached;
			return $cached;
		}

		$body = array(
			'countryCode' => $prefix,
			'vatNumber'   => $number,
		);
		// With the shop's own number, VIES returns a consultation number: the proof the sale went without VAT rightly.
		$own = strtoupper( preg_replace( '/[^A-Za-z0-9]/', '', (string) DigiCommerce()->get_option( 'business_vat_number' ) ) );
		if ( strlen( $own ) > 4 && ctype_alpha( substr( $own, 0, 2 ) ) ) {
			$body['requesterMemberStateCode'] = substr( $own, 0, 2 );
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
		$data   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		$result = array(
			'state' => 'unknown',
			'name'  => '',
			'proof' => '',
			'date'  => gmdate( 'c' ),
		);
		// Only a clear yes or no counts; an error of VIES or of the country's register is no answer.
		if ( ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response ) && is_array( $data ) && isset( $data['valid'] ) && empty( $data['errorWrappers'] ) && ( ! isset( $data['actionSucceed'] ) || $data['actionSucceed'] ) ) {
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
	 * Checks the number the buyer typed, while the checkout is being filled in.
	 */
	public static function ajax() {
		// The answer is public register data; a cached checkout page may hold an old nonce, and the limits below hold anyway.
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

		// One check at a time per visitor and twenty every ten minutes: a burst of numbers can neither hold the
		// server's workers on VIES nor use the shop as a free relay to it.
		global $wpdb;
		$visitor = md5( DigiCommerce_Security::instance()->get_client_ip() );
		$lock    = 'digicommerce_vies_' . $visitor;
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK( %s, 0 )', $lock ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_send_json_success( array( 'state' => 'unknown' ) );
		}
		$ip_key = 'digicommerce_vies_ip_' . $visitor;
		$count  = (int) get_transient( $ip_key );
		if ( $count >= 20 ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			wp_send_json_success( array( 'state' => 'unknown' ) );
		}
		set_transient( $ip_key, $count + 1, 10 * MINUTE_IN_SECONDS );

		$result = self::check( $country, $number );
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK( %s )', $lock ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_send_json_success(
			array(
				'state' => $result['state'],
				'name'  => $result['name'],
			)
		);
	}
}

DigiCommerce_Vies::init();
