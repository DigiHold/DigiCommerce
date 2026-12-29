<?php
defined( 'ABSPATH' ) || exit;

/**
 * The last day of a sale. After it, the sale price of the product and of its options reads as empty
 * everywhere, and an event of WordPress removes it from the database at the first second of the next day.
 */
class DigiCommerce_Sale_End {

	const KEY   = 'digi_sale_end';
	const EVENT = 'digicommerce_end_sale';

	/**
	 * Instance of the class
	 *
	 * @var DigiCommerce_Sale_End
	 */
	private static $instance = null;

	/**
	 * True while this class reads the prices as they are stored
	 *
	 * @var bool
	 */
	private $reading = false;

	/**
	 * Get instance of the class
	 *
	 * @return DigiCommerce_Sale_End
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
	private function __construct() {
		add_action( 'init', array( $this, 'register_meta' ) );
		add_filter( 'get_post_metadata', array( $this, 'hide_ended_sale' ), 10, 3 );
		add_action( self::EVENT, array( $this, 'remove_ended_sale' ) );
		// Before a product is saved, so that a new sale at the same price is not taken for the old one.
		add_action( 'pre_post_update', array( $this, 'remove_ended_sale' ) );
		foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
			add_action( $hook, array( $this, 'plan' ), 10, 3 );
		}
	}

	/**
	 * Register the date, open to the block editor.
	 */
	public function register_meta() {
		register_post_meta(
			'digi_product',
			self::KEY,
			array(
				'show_in_rest'      => true,
				'single'            => true,
				'type'              => 'string',
				'default'           => '',
				'sanitize_callback' => array( __CLASS__, 'clean' ),
				'auth_callback'     => function () {
					return current_user_can( 'edit_posts' );
				},
			)
		);
	}

	/**
	 * Keep a real date, written year, month, day.
	 *
	 * @param mixed $date Date sent by a form.
	 * @return string The date, or an empty string.
	 */
	public static function clean( $date ) {
		$date = is_string( $date ) ? trim( $date ) : '';
		return preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $date, $found ) && checkdate( (int) $found[2], (int) $found[3], (int) $found[1] ) ? $date : '';
	}

	/**
	 * First second without the sale, in the time zone of the shop.
	 *
	 * @param int $product_id Product ID.
	 * @return int|null Null when the sale has no last day.
	 */
	public static function ends_at( $product_id ) {
		$date = self::clean( get_post_meta( $product_id, self::KEY, true ) );
		return $date ? ( new DateTimeImmutable( $date . ' 00:00:00', wp_timezone() ) )->modify( '+1 day' )->getTimestamp() : null;
	}

	/**
	 * Whether the last day of the sale is behind us.
	 *
	 * @param int $product_id Product ID.
	 * @return bool
	 */
	public static function has_ended( $product_id ) {
		$end = self::ends_at( $product_id );
		return null !== $end && time() >= $end;
	}

	/**
	 * Read a sale that has ended as no sale, whoever asks.
	 *
	 * @param mixed  $value      Null, or the value given by another filter.
	 * @param int    $product_id Product ID.
	 * @param string $key        Name of the meta.
	 * @return mixed
	 */
	public function hide_ended_sale( $value, $product_id, $key ) {
		if ( null !== $value || $this->reading || ! in_array( $key, array( 'digi_sale_price', 'digi_price_variations' ), true ) || ! self::has_ended( $product_id ) ) {
			return $value;
		}
		if ( 'digi_sale_price' === $key ) {
			return array( 0 );
		}
		$variations = $this->stored( $product_id, $key );
		return is_array( $variations ) ? array( $this->without_sale( $variations ) ) : $value;
	}

	/**
	 * Remove from the database the sale of a product whose last day is over.
	 *
	 * @param int $product_id Product ID.
	 */
	public function remove_ended_sale( $product_id ) {
		if ( 'digi_product' !== get_post_type( $product_id ) || ! self::has_ended( $product_id ) ) {
			return;
		}
		$variations = $this->stored( $product_id, 'digi_price_variations' );
		// The date goes first: the prices are then read and written as they are stored.
		delete_post_meta( $product_id, self::KEY );
		delete_post_meta( $product_id, 'digi_sale_price' );
		if ( is_array( $variations ) && $variations ) {
			update_post_meta( $product_id, 'digi_price_variations', wp_slash( $this->without_sale( $variations ) ) );
		}
		clean_post_cache( $product_id );

		/**
		 * Fires when the sale of a product has reached its last day.
		 *
		 * @param int $product_id Product ID.
		 */
		do_action( 'digicommerce_sale_ended', $product_id );
	}

	/**
	 * Plan the end of a sale each time its date changes.
	 *
	 * @param int|int[] $meta_id    ID of the meta.
	 * @param int       $product_id Product ID.
	 * @param string    $key        Name of the meta.
	 */
	public function plan( $meta_id, $product_id, $key ) {
		if ( self::KEY !== $key ) {
			return;
		}
		$arguments = array( (int) $product_id );
		wp_clear_scheduled_hook( self::EVENT, $arguments );
		$end = self::ends_at( $product_id );
		if ( null !== $end ) {
			wp_schedule_single_event( $end, self::EVENT, $arguments );
		}
	}

	/**
	 * A meta as stored, without the filter of this class.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $key        Name of the meta.
	 * @return mixed
	 */
	private function stored( $product_id, $key ) {
		$this->reading = true;
		$value         = get_post_meta( $product_id, $key, true );
		$this->reading = false;
		return $value;
	}

	/**
	 * Options of a product with their normal price only.
	 *
	 * @param array $variations Options of the product.
	 * @return array
	 */
	private function without_sale( $variations ) {
		foreach ( $variations as $index => $variation ) {
			if ( is_array( $variation ) && isset( $variation['salePrice'] ) ) {
				$variations[ $index ]['salePrice'] = null;
			}
		}
		return $variations;
	}
}
