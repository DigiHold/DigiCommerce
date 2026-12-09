<?php
/**
 * CSV exports of the orders and of the customers, for accounting and spreadsheets.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Streams the rows in batches, so a large shop exports without running out of memory.
 */
class DigiCommerce_CSV_Export {

	/**
	 * Rows read per query.
	 */
	const BATCH = 500;

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_post_digicommerce_export_orders', array( __CLASS__, 'orders' ) );
		add_action( 'admin_post_digicommerce_export_customers', array( __CLASS__, 'customers' ) );
	}

	/**
	 * Address of an export, signed for the current admin.
	 *
	 * @param string $what orders or customers.
	 * @param array  $args Filters added to the address.
	 * @return string
	 */
	public static function url( $what, $args = array() ) {
		return wp_nonce_url( add_query_arg( array_merge( array( 'action' => 'digicommerce_export_' . $what ), $args ), admin_url( 'admin-post.php' ) ), 'digicommerce_export_' . $what );
	}

	/**
	 * Exports the orders, all of them or those of one status.
	 */
	public static function orders() {
		self::guard( 'orders' );
		global $wpdb;

		$status = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : 'all'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- guard() checked the nonce.
		$where  = in_array( $status, array( 'completed', 'processing', 'cancelled', 'refunded' ), true ) ? $wpdb->prepare( 'o.status = %s', $status ) : "o.status <> 'trash'";
		$out    = self::start( 'orders-' . ( 'all' === $status ? 'all' : $status ) );

		self::row( $out, array( 'Order', 'Date', 'Status', 'Payment method', 'Payment reference', 'First name', 'Last name', 'Email', 'Company', 'Country', 'VAT number', 'Products', 'Subtotal', 'Discount', 'Discount code', 'VAT rate', 'VAT', 'Total', 'Currency' ) );

		$currency = DigiCommerce()->get_option( 'currency', 'USD' );
		$last     = PHP_INT_MAX;
		do {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
				$wpdb->prepare(
					"SELECT o.id, o.order_number, o.date_created, o.status, o.payment_method, o.subtotal, o.discount_amount, o.discount_code, o.vat_rate, o.vat, o.total, b.first_name, b.last_name, b.email, b.company, b.country, b.vat_number,
						( SELECT GROUP_CONCAT( CONCAT( i.name, IF( i.variation_name IS NULL OR i.variation_name = '', '', CONCAT( ' (', i.variation_name, ')' ) ) ) SEPARATOR ', ' ) FROM {$wpdb->prefix}digicommerce_order_items i WHERE i.order_id = o.id ) AS products,
						( SELECT m.meta_value FROM {$wpdb->prefix}digicommerce_order_meta m WHERE m.order_id = o.id AND m.meta_key IN ( '_stripe_payment_intent_id', '_stripe_subscription_id', '_paypal_order_id', '_paypal_subscription_id' ) LIMIT 1 ) AS reference
					FROM {$wpdb->prefix}digicommerce_orders o LEFT JOIN {$wpdb->prefix}digicommerce_order_billing b ON b.order_id = o.id
					WHERE {$where} AND o.id < %d ORDER BY o.id DESC LIMIT %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where is prepared above.
					$last,
					self::BATCH
				),
				ARRAY_A
			);
			foreach ( $rows as $order ) {
				self::row( $out, array( $order['order_number'], $order['date_created'], $order['status'], $order['payment_method'], $order['reference'], $order['first_name'], $order['last_name'], $order['email'], $order['company'], $order['country'], $order['vat_number'], $order['products'], $order['subtotal'], $order['discount_amount'], $order['discount_code'], $order['vat_rate'], $order['vat'], $order['total'], $currency ) );
				$last = (int) $order['id'];
			}
		} while ( count( $rows ) === self::BATCH );

		exit;
	}

	/**
	 * Exports one line per customer email, with what each bought.
	 */
	public static function customers() {
		self::guard( 'customers' );
		global $wpdb;

		$out = self::start( 'customers' );
		self::row( $out, array( 'Email', 'First name', 'Last name', 'Company', 'Country', 'Phone', 'Orders', 'Completed orders total', 'First order', 'Last order', 'User ID' ) );

		$offset = 0;
		do {
			$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare(
					"SELECT b.email, MAX(b.first_name) AS first_name, MAX(b.last_name) AS last_name, MAX(b.company) AS company, MAX(b.country) AS country, MAX(b.phone) AS phone, COUNT(*) AS orders, SUM( CASE WHEN o.status = 'completed' THEN o.total ELSE 0 END ) AS spent, MIN(o.date_created) AS first_order, MAX(o.date_created) AS last_order, MAX(o.user_id) AS user_id
					FROM {$wpdb->prefix}digicommerce_orders o JOIN {$wpdb->prefix}digicommerce_order_billing b ON b.order_id = o.id
					WHERE o.status <> 'trash' GROUP BY b.email ORDER BY last_order DESC LIMIT %d OFFSET %d",
					self::BATCH,
					$offset
				),
				ARRAY_A
			);
			foreach ( $rows as $customer ) {
				self::row( $out, array_values( $customer ) );
			}
			$offset += self::BATCH;
		} while ( count( $rows ) === self::BATCH );

		exit;
	}

	/**
	 * Only a shop admin with a fresh link exports.
	 *
	 * @param string $what orders or customers.
	 */
	private static function guard( $what ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to export this.', 'digicommerce' ), 403 );
		}
		check_admin_referer( 'digicommerce_export_' . $what );
		wp_raise_memory_limit( 'admin' );
		set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- A large export needs time.
	}

	/**
	 * Sends the download headers and opens the output.
	 *
	 * @param string $name Name of the file, without the date.
	 * @return resource
	 */
	private static function start( $name ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="digicommerce-' . sanitize_file_name( $name ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		// Byte order mark, so spreadsheets read the accents right.
		fwrite( $out, "\xEF\xBB\xBF" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		return $out;
	}

	/**
	 * Writes one row. A cell that a spreadsheet would run as a formula gets a quote in front.
	 *
	 * @param resource $out Output.
	 * @param array    $cells Cells.
	 */
	private static function row( $out, $cells ) {
		foreach ( $cells as &$cell ) {
			$cell = (string) $cell;
			if ( '' !== $cell && in_array( $cell[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $cell ) ) {
				$cell = "'" . $cell;
			}
		}
		fputcsv( $out, $cells, ',', '"', '\\' );
	}
}

DigiCommerce_CSV_Export::init();
