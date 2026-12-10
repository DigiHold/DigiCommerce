<?php
/**
 * DigiCommerce Order Details Block
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Order Details Block Class: the downloads, the license keys and the receipt of the thank you page. It also gathers
 * what every part of that page shows, for the blocks and for the template of the shortcode.
 */
class DigiCommerce_Order_Details_Block {

	/**
	 * Views already built, by order.
	 *
	 * @var array
	 */
	private static $views = array();

	/**
	 * Initialize the block
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * Register the block
	 */
	public static function register_block() {
		// Register using block.json from assets/blocks folder
		register_block_type(
			DIGICOMMERCE_PLUGIN_DIR . 'assets/blocks/order-details',
			array(
				'render_callback' => array( __CLASS__, 'render_block' ),
			)
		);
	}

	/**
	 * The order of the thank you page, when its link opens it.
	 *
	 * @return array|null Order data with its ID and token, or null.
	 */
	public static function current_order() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- The order token is checked below.
		if ( ! isset( $_GET['order_id'], $_GET['token'] ) ) {
			return null;
		}
		$order_id = absint( $_GET['order_id'] );
		$token    = sanitize_text_field( wp_unslash( $_GET['token'] ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		if ( ! $order_id || ! DigiCommerce_Orders::instance()->verify_order_access( $order_id, $token ) ) {
			return null;
		}
		$order_data = DigiCommerce_Orders::instance()->get_order( $order_id );
		return $order_data ? array( $order_id, $token, $order_data ) : null;
	}

	/**
	 * Render the block
	 *
	 * @param array    $attributes Block attributes.
	 * @param string   $content Block content.
	 * @param WP_Block $block Block instance.
	 * @return string Rendered block.
	 */
	public static function render_block( $attributes, $content, $block ) {
		$current = self::current_order();
		if ( ! $current ) {
			return '';
		}
		list( $order_id, $token, $order_data ) = $current;

		$wrapper_attributes = get_block_wrapper_attributes( array( 'class' => 'dc dc-thanks dc-thanks-details' ) );

		ob_start();
		?>
		<div <?php echo $wrapper_attributes; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- get_block_wrapper_attributes() escapes each attribute. ?>>
			<?php
			DigiCommerce()->get_template(
				'checkout/thanks-details.php',
				array(
					'order_id'   => $order_id,
					'token'      => $token,
					'order_data' => $order_data,
					'view'       => self::view( $order_id, $token, $order_data ),
				)
			);
			?>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Everything the thank you page shows of an order: its files, its license keys, its lines, totals and parties.
	 *
	 * @param int    $order_id   Order ID.
	 * @param string $token      Order token of the link.
	 * @param array  $order_data Order, as DigiCommerce_Orders::get_order() returns it.
	 * @return array
	 */
	public static function view( $order_id, $token, $order_data ) {
		$order_id = (int) $order_id;
		if ( isset( self::$views[ $order_id ] ) ) {
			return self::$views[ $order_id ];
		}

		$orders    = DigiCommerce_Orders::instance();
		$countries = DigiCommerce()->get_countries();
		$items     = is_array( $order_data['items'] ?? null ) ? $order_data['items'] : array();
		$every     = array(
			'day'   => __( 'renews every day', 'digicommerce' ),
			'week'  => __( 'renews every week', 'digicommerce' ),
			'month' => __( 'renews every month', 'digicommerce' ),
			'year'  => __( 'renews every year', 'digicommerce' ),
		);
		$periods   = array(
			'day'   => __( 'a day', 'digicommerce' ),
			'week'  => __( 'a week', 'digicommerce' ),
			'month' => __( 'a month', 'digicommerce' ),
			'year'  => __( 'a year', 'digicommerce' ),
		);

		$lines     = array();
		$downloads = array();
		$next      = array();

		foreach ( $items as $item ) {
			$product_id = absint( $item['product_id'] ?? 0 );
			$is_sub     = ! empty( $item['subscription_enabled'] );
			$period     = $is_sub && ! empty( $item['subscription_period'] ) ? $item['subscription_period'] : 'month';
			$meta       = array();
			if ( ! empty( $item['variation_name'] ) ) {
				$meta[] = $item['variation_name'];
			}
			if ( $is_sub ) {
				$meta[] = $every[ $period ] ?? $period;
			}
			$lines[] = array(
				'name'   => $item['name'],
				'meta'   => implode( ', ', $meta ),
				'amount' => (float) ( $item['price'] ?? 0 ),
				'thumb'  => $product_id ? get_the_post_thumbnail_url( $product_id, 'thumbnail' ) : '',
			);

			if ( ! $product_id ) {
				continue;
			}

			// The files of the product, or of the products of a bundle.
			foreach ( self::item_files( $item, $order_id, $token ) as $group ) {
				$downloads[] = $group;
			}

			// The payment that follows, as the subscription stands.
			if ( $is_sub ) {
				$subscription = self::subscription( $order_id, $product_id );
				if ( $subscription && ! empty( $subscription['next_payment'] ) && in_array( $subscription['status'], array( 'active', 'pending' ), true ) ) {
					$next[] = array(
						'name'   => $item['name'],
						'amount' => (float) $subscription['total'],
						'period' => $periods[ $subscription['billing_period'] ] ?? $subscription['billing_period'],
						'date'   => strtotime( get_gmt_from_date( $subscription['next_payment'] ) ),
					);
				}
			}
		}

		// The license keys of the order, with DigiCommerce Pro.
		$licenses = array();
		if ( class_exists( 'DigiCommerce_Pro_License' ) && ! empty( $order_data['user_id'] ) ) {
			$all = DigiCommerce_Pro_License::instance()->get_user_licenses(
				$order_data['user_id'],
				array(
					'status'  => array( 'active', 'expired' ),
					'orderby' => 'date_created',
					'order'   => 'DESC',
				)
			);
			foreach ( (array) $all as $license ) {
				if ( (int) ( $license['order_id'] ?? 0 ) !== $order_id ) {
					continue;
				}
				$limit = (int) ( $license['activation_limit'] ?? 0 );
				$name  = $license['product_name'] ?? '';
				if ( $limit > 0 ) {
					/* translators: 1: product name, 2: number of sites */
					$name = sprintf( _n( '%1$s, %2$d site', '%1$s, %2$d sites', $limit, 'digicommerce' ), $name, $limit );
				}
				$licenses[] = array(
					'name'    => $name,
					'product' => $license['product_name'] ?? '',
					'key'     => $license['license_key'] ?? '',
				);
			}
		}

		// Totals as the order keeps them; the coupon comes off before VAT.
		$subtotal = (float) ( $order_data['subtotal'] ?? 0 );
		$discount = (float) ( $order_data['discount_amount'] ?? 0 );
		$vat      = (float) ( $order_data['vat'] ?? 0 );
		$vat_rate = (float) ( $order_data['vat_rate'] ?? 0 );
		$total    = (float) ( $order_data['total'] ?? 0 );

		// Billed to and sold by, line by line.
		$billing = is_array( $order_data['billing_details'] ?? null ) ? $order_data['billing_details'] : array();
		$billed  = array_filter(
			array(
				trim( ( $billing['first_name'] ?? '' ) . ' ' . ( $billing['last_name'] ?? '' ) ),
				$billing['company'] ?? '',
				$billing['address'] ?? '',
				! empty( $billing['city'] ) ? $orders->format_city_postal( $billing['city'], $billing['postcode'] ?? '', $billing['country'] ?? '', $countries ) : ( $billing['postcode'] ?? '' ),
				$billing['state'] ?? '',
				$countries[ $billing['country'] ?? '' ]['name'] ?? ( $billing['country'] ?? '' ),
				/* translators: %s: VAT number */
				! empty( $billing['vat_number'] ) ? sprintf( __( 'VAT %s', 'digicommerce' ), $billing['vat_number'] ) : '',
			)
		);
		$business = DigiCommerce()->get_option( 'business_country' );
		$city     = DigiCommerce()->get_option( 'business_city' );
		$sold     = array_filter(
			array(
				DigiCommerce()->get_option( 'business_name' ),
				DigiCommerce()->get_option( 'business_address' ),
				DigiCommerce()->get_option( 'business_address2' ),
				$city ? $orders->format_city_postal( $city, DigiCommerce()->get_option( 'business_postal' ), $business, $countries ) : '',
				$countries[ $business ]['name'] ?? $business,
				/* translators: %s: VAT number */
				DigiCommerce()->get_option( 'business_vat_number' ) ? sprintf( __( 'VAT %s', 'digicommerce' ), DigiCommerce()->get_option( 'business_vat_number' ) ) : '',
			)
		);

		$statuses = array(
			'completed'  => __( 'Completed', 'digicommerce' ),
			'processing' => __( 'Processing', 'digicommerce' ),
			'pending'    => __( 'Waiting for the payment', 'digicommerce' ),
			'cancelled'  => __( 'Cancelled', 'digicommerce' ),
			'refunded'   => __( 'Refunded', 'digicommerce' ),
			'failed'     => __( 'Failed', 'digicommerce' ),
		);
		$status   = (string) ( $order_data['status'] ?? '' );

		$account_page_id = DigiCommerce()->get_option( 'account_page_id' );
		$logo_id         = DigiCommerce()->get_option( 'business_logo' );

		self::$views[ $order_id ] = array(
			'number'       => $order_data['order_number'] ?? '',
			'date'         => date_i18n( get_option( 'date_format' ), strtotime( (string) ( $order_data['date_created'] ?? 'now' ) ) ),
			'email'        => $billing['email'] ?? '',
			'first_name'   => $billing['first_name'] ?? '',
			'status'       => $statuses[ $status ] ?? ucfirst( $status ),
			'lines'        => $lines,
			'downloads'    => $downloads,
			'licenses'     => $licenses,
			'next'         => $next,
			'subtotal'     => $subtotal,
			'discount'     => $discount,
			'coupon'       => (string) ( $order_data['discount_code'] ?? '' ),
			'vat'          => $vat,
			'vat_rate'     => $vat_rate,
			'total'        => $total,
			'billed'       => array_values( $billed ),
			'sold'         => array_values( $sold ),
			'logo'         => $logo_id ? wp_get_attachment_url( $logo_id ) : '',
			'licenses_url' => $account_page_id ? add_query_arg( 'section', 'licenses', get_permalink( $account_page_id ) ) : '',
			'order_url'    => $account_page_id
				? add_query_arg(
					array(
						'section'    => 'orders',
						'view-order' => $order_id,
					),
					get_permalink( $account_page_id )
				)
				: '',
			'taxes'        => ! DigiCommerce()->get_option( 'remove_taxes' ),
		);

		return self::$views[ $order_id ];
	}

	/**
	 * The downloadable files of one order line, grouped by product, with the download instructions of each product.
	 *
	 * @param array  $item     Order line.
	 * @param int    $order_id Order ID.
	 * @param string $token    Order token.
	 * @return array Groups: product name, files, instructions, bundle name.
	 */
	private static function item_files( $item, $order_id, $token ) {
		$product_id = absint( $item['product_id'] );
		$groups     = array();

		// A bundle lists the files of its products.
		$bundle = array_filter( (array) get_post_meta( $product_id, 'digi_bundle_products', true ) );
		if ( $bundle ) {
			$allowed = DigiCommerce_Orders::instance()->verify_order_access( $order_id, $token );
			foreach ( $bundle as $bundle_product_id ) {
				$bundle_product_id = absint( $bundle_product_id );
				if ( ! $bundle_product_id || ! get_post( $bundle_product_id ) ) {
					continue;
				}
				$files = $allowed ? array_values( array_filter( (array) get_post_meta( $bundle_product_id, 'digi_files', true ), array( __CLASS__, 'has_id' ) ) ) : array();
				$group = self::group( $bundle_product_id, get_the_title( $bundle_product_id ), $files, $item['name'] );
				if ( $group ) {
					$groups[] = $group;
				}
			}
			return $groups;
		}

		// The files of the price bought, else of the product.
		$files = array();
		if ( 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) && ( ! empty( $item['variation_name'] ) || ! empty( $item['variation_id'] ) ) ) {
			// The price bought, by its ID so a renamed price keeps its files, by its name for older orders.
			$variation = DigiCommerce_Orders::instance()->item_price( $item );
			if ( $variation && ! empty( $variation['files'] ) && is_array( $variation['files'] ) ) {
				$files = $variation['files'];
			}
		}
		if ( ! $files ) {
			$files = get_post_meta( $product_id, 'digi_files', true );
		}
		$files = array_values( array_filter( is_array( $files ) ? $files : array(), array( __CLASS__, 'has_id' ) ) );

		// A subscription gives its files while it runs, or until the end of a cancelled period.
		if ( $files && ! empty( $item['subscription_enabled'] ) ) {
			$subscription = self::subscription( $order_id, $product_id );
			$allowed      = $subscription && ( 'active' === $subscription['status'] || ( 'cancelled' === $subscription['status'] && time() < strtotime( $subscription['next_payment'] ) ) );
		} else {
			$allowed = DigiCommerce_Orders::instance()->verify_order_access( $order_id, $token );
		}

		$name  = $item['name'] . ( ! empty( $item['variation_name'] ) ? ', ' . $item['variation_name'] : '' );
		$group = self::group( $product_id, $name, $allowed ? $files : array(), '' );
		if ( $group ) {
			$groups[] = $group;
		}
		return $groups;
	}

	/**
	 * One product of the downloads: its files, newest first, and its instructions. Nothing when it has neither.
	 *
	 * @param int    $product_id Product ID.
	 * @param string $name       Name shown.
	 * @param array  $files      Files the buyer may download.
	 * @param string $bundle     Name of the bundle it comes with.
	 * @return array|null
	 */
	private static function group( $product_id, $name, $files, $bundle ) {
		$instructions = trim( (string) get_post_meta( $product_id, 'digi_instructions', true ) );
		if ( ! $files && '' === $instructions ) {
			return null;
		}
		$files  = array_reverse( $files );
		$newest = $files ? $files[0] : array();
		$meta   = array( $name );
		if ( ! empty( $newest['versions'] ) && is_array( $newest['versions'] ) ) {
			$last = end( $newest['versions'] );
			if ( ! empty( $last['version'] ) ) {
				/* translators: %s: version number */
				$meta[] = sprintf( __( 'version %s', 'digicommerce' ), $last['version'] );
			}
		}
		if ( ! empty( $newest['size'] ) ) {
			$meta[] = size_format( (int) $newest['size'], (int) $newest['size'] >= KB_IN_BYTES ? 1 : 0 );
		}
		return array(
			'product_id'   => $product_id,
			'name'         => $name,
			'file_name'    => $newest ? self::file_name( $newest ) : $name,
			'meta'         => $newest ? implode( ', ', $meta ) : '',
			'files'        => $files,
			'instructions' => $instructions,
			'bundle'       => $bundle,
		);
	}

	/**
	 * The name of a file a buyer reads: its name, else the name of the stored file.
	 *
	 * @param array $file File.
	 * @return string
	 */
	public static function file_name( $file ) {
		$name = (string) ( $file['name'] ?? '' );
		if ( '' === $name ) {
			$name = (string) ( $file['itemName'] ?? '' );
		}
		return '' !== $name ? $name : wp_basename( (string) ( $file['file'] ?? '' ) );
	}

	/**
	 * Whether a file can be asked for by its ID.
	 *
	 * @param mixed $file File.
	 * @return bool
	 */
	public static function has_id( $file ) {
		return is_array( $file ) && ! empty( $file['id'] );
	}

	/**
	 * The subscription a product of an order started, with DigiCommerce Pro.
	 *
	 * @param int $order_id   Order ID.
	 * @param int $product_id Product ID.
	 * @return array|null
	 */
	private static function subscription( $order_id, $product_id ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		$row      = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read once per page.
			$wpdb->prepare(
				"SELECT s.* FROM {$wpdb->prefix}digicommerce_subscription_items si
				JOIN {$wpdb->prefix}digicommerce_subscriptions s ON si.subscription_id = s.id
				WHERE si.order_id = %d AND si.product_id = %d
				LIMIT 1",
				$order_id,
				$product_id
			),
			ARRAY_A
		);
		$wpdb->suppress_errors( $suppress );
		return $row ? $row : null;
	}
}

// Initialize the block
DigiCommerce_Order_Details_Block::init();
