<?php
defined( 'ABSPATH' ) || exit;

/**
 * Reports Class for DigiCommerce
 * Handles all reporting functionality
 */
class DigiCommerce_Reports {
	/**
	 * Instance of the class
	 *
	 * @var DigiCommerce_Reports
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
		// Add menu item
		add_action( 'admin_menu', array( $this, 'add_reports_menu' ), 99 );

		// Add scripts and styles
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );

		// Register AJAX endpoints
		add_action( 'wp_ajax_digicommerce_reports_overview', array( $this, 'get_overview_data' ) );
		add_action( 'wp_ajax_digicommerce_reports_products', array( $this, 'get_products_data' ) );
		add_action( 'wp_ajax_digicommerce_reports_customers', array( $this, 'get_customers_data' ) );
		add_action( 'wp_ajax_digicommerce_reports_taxes', array( $this, 'get_taxes_data' ) );
		if ( class_exists( 'DigiCommerce_Pro' ) ) {
			if ( DigiCommerce()->get_option( 'enable_coupon_code', false ) ) {
				add_action( 'wp_ajax_digicommerce_reports_coupons', array( $this, 'get_coupons_data' ) );
			}
			if ( DigiCommerce()->get_option( 'enable_subscriptions', false ) ) {
				add_action( 'wp_ajax_digicommerce_reports_subscriptions', array( $this, 'get_subscriptions_data' ) );
			}
			if ( DigiCommerce()->get_option( 'enable_abandoned_cart', false ) ) {
				add_action( 'wp_ajax_digicommerce_reports_abandoned_cart', array( $this, 'get_abandoned_cart_data' ) );
			}
		}

		// Custom footer texts

		// Add dir attr to HTML for LTR compatibility with Tailwind
		add_filter( 'language_attributes', array( $this, 'attribute_to_html' ) );
	}

	/**
	 * Add reports menu
	 */
	public function add_reports_menu() {
		add_submenu_page(
			'digicommerce-settings',
			esc_html__( 'Reports', 'digicommerce' ),
			esc_html__( 'Reports', 'digicommerce' ),
			'manage_options',
			'digicommerce-reports',
			array( $this, 'render_reports_page' )
		);
	}

	/**
	 * Enqueue scripts and styles
	 *
	 * @param string $hook Current admin page.
	 */
	public function enqueue_scripts( $hook ) {
		if ( 'digicommerce_page_digicommerce-reports' !== $hook ) {
			return;
		}

		// Enqueue Chart.js
		wp_enqueue_script(
			'chartjs',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/vendor/chartjs.js',
			array(),
			'4.4.1',
			true
		);

		// Enqueue our reports script
		wp_enqueue_script(
			'digicommerce-reports',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/reports.js',
			array( 'chartjs' ),
			DIGICOMMERCE_VERSION,
			true
		);

		// Localize script
		wp_localize_script(
			'digicommerce-reports',
			'digicommerceReports',
			array(
				'nonce'             => wp_create_nonce( 'digicommerce_reports_nonce' ),
				'ajaxurl'           => admin_url( 'admin-ajax.php' ),
				'currency'          => DigiCommerce()->get_option( 'currency', 'USD' ),
				'currency_position' => DigiCommerce()->get_option( 'currency_position', 'left' ),
				'countries'         => DigiCommerce()->get_countries(),
				'locale'            => str_replace( '_', '-', get_user_locale() ),
				'money'             => array(
					'symbol'   => DigiCommerce_Product::instance()->get_currency_symbol( DigiCommerce()->get_option( 'currency', 'USD' ) ),
					'position' => DigiCommerce()->get_option( 'currency_position', 'left' ),
					'thousand' => DigiCommerce()->get_option( 'thousand_sep', ',' ),
					'decimal'  => DigiCommerce()->get_option( 'decimal_sep', '.' ),
					'decimals' => (int) DigiCommerce()->get_option( 'num_decimals', '2' ),
				),
				'i18n'              => array(
					'revenue'              => esc_html__( 'Revenue', 'digicommerce' ),
					'loading'              => esc_html__( 'Loading', 'digicommerce' ),
					'error_loading'        => esc_html__( 'The report did not load. Try again in a moment.', 'digicommerce' ),
					'product'              => esc_html__( 'Product', 'digicommerce' ),
					'orders_header'        => esc_html__( 'Orders', 'digicommerce' ),
					'revenue_header'       => esc_html__( 'Revenue', 'digicommerce' ),
					'country'              => esc_html__( 'Country', 'digicommerce' ),
					'vat_rate'             => esc_html__( 'VAT rate', 'digicommerce' ),
					'vat_amount'           => esc_html__( 'VAT', 'digicommerce' ),
					'total_amount'         => esc_html__( 'Total', 'digicommerce' ),
					'customer'             => esc_html__( 'Customer', 'digicommerce' ),
					'total_spent'          => esc_html__( 'Spent', 'digicommerce' ),
					'last_order'           => esc_html__( 'Last order', 'digicommerce' ),
					'top_customers'        => esc_html__( 'Ten best customers', 'digicommerce' ),
					'previous_none'        => esc_html__( 'Nothing in the period before', 'digicommerce' ),
					/* translators: %s: change in percent, with its sign */
					'previous_change'      => esc_html__( '%s on the period before', 'digicommerce' ),
					'previous_same'        => esc_html__( 'Same as the period before', 'digicommerce' ),
					'top_products'         => esc_html__( 'Products sold', 'digicommerce' ),
					'vat_by_country'       => esc_html__( 'VAT by country', 'digicommerce' ),
					'avg_lifetime'         => esc_html__( 'Average spent per customer', 'digicommerce' ),
					'max_lifetime'         => esc_html__( 'Most spent by one customer', 'digicommerce' ),
					'coupon_code'          => esc_html__( 'Coupon', 'digicommerce' ),
					'coupons_used'         => esc_html__( 'Coupons used', 'digicommerce' ),
					'usage_count'          => esc_html__( 'Uses', 'digicommerce' ),
					'total_discount'       => esc_html__( 'Discount given', 'digicommerce' ),
					'subscription_status'  => esc_html__( 'Status', 'digicommerce' ),
					'subscription_count'   => esc_html__( 'Subscriptions', 'digicommerce' ),
					'by_status'            => esc_html__( 'Subscriptions by status', 'digicommerce' ),
					'mrr'                  => esc_html__( 'Monthly recurring revenue', 'digicommerce' ),
					'churn_rate'           => esc_html__( 'Churn rate', 'digicommerce' ),
					'no_data'              => esc_html__( 'Nothing in this period.', 'digicommerce' ),
					'active_subscriptions' => esc_html__( 'Active', 'digicommerce' ),
					'total_abandoned'      => esc_html__( 'Carts left', 'digicommerce' ),
					'total_recovered'      => esc_html__( 'Carts recovered', 'digicommerce' ),
					'recovery_rate'        => esc_html__( 'Recovery rate', 'digicommerce' ),
					'recovered_carts'      => esc_html__( 'Recovered carts', 'digicommerce' ),
					'customer_email'       => esc_html__( 'Email', 'digicommerce' ),
					'recovered_date'       => esc_html__( 'Recovered on', 'digicommerce' ),
					'order_id'             => esc_html__( 'Order', 'digicommerce' ),
					'coupon_used'          => esc_html__( 'Coupon', 'digicommerce' ),
				),
			)
		);
	}

	/**
	 * AJAX handler for overview data
	 */
	public function get_overview_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';

		// Enhanced date validation
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			// Validate start date
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			// Validate end date
			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}

			// Additional validation for date range
			$start = new DateTime( $start_date );
			$end   = new DateTime( $end_date );

			if ( $end < $start ) {
				wp_send_json_error( __( 'End date must be after start date', 'digicommerce' ) );
			}
		}

		$data = array(
			'summary'         => $this->get_reports_data( $range, $start_date, $end_date ),
			'top_products'    => $this->get_top_products(),
			'payment_methods' => $this->get_revenue_by_payment_method(),
			'refund_stats'    => $this->get_refund_stats(),
		);

		// Add subscription data if Pro is active
		if ( class_exists( 'DigiCommerce_Pro' ) ) {
			$data['subscription_stats'] = $this->get_subscription_analytics();
		}

		wp_send_json_success( $data );
	}

	/**
	 * Validate date format
	 *
	 * @param string $date Date string.
	 */
	private function validate_date( $date ) {
		$d = DateTime::createFromFormat( 'Y-m-d', $date );
		return $d && $d->format( 'Y-m-d' ) === $date;
	}

	/**
	 * AJAX handler for products data
	 */
	public function get_products_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range      = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}
		}

		$dates = $this->get_date_range( $range, $start_date, $end_date );
		$data  = $this->get_top_products( -1, $dates['start'], $dates['end'] );
		wp_send_json_success( $data );
	}

	/**
	 * AJAX handler for customers data
	 */
	public function get_customers_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range      = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}
		}

		$dates = $this->get_date_range( $range, $start_date, $end_date );
		$data  = array(
			'top_customers'  => $this->get_top_customers( 10, $dates['start'], $dates['end'] ),
			'lifetime_value' => $this->get_customer_lifetime_value( $dates['start'], $dates['end'] ),
		);

		wp_send_json_success( $data );
	}

	/**
	 * AJAX handler for taxes data
	 */
	public function get_taxes_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range      = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}
		}

		$dates = $this->get_date_range( $range, $start_date, $end_date );
		$data  = array(
			'vat_totals' => $this->get_vat_totals( $dates['start'], $dates['end'] ),
		);

		wp_send_json_success( $data );
	}

	/**
	 * AJAX handler for coupons data
	 */
	public function get_coupons_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range      = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}
		}

		$dates = $this->get_date_range( $range, $start_date, $end_date );
		$stats = $this->get_coupon_usage_stats( $dates['start'], $dates['end'] );

		wp_send_json_success( array( 'usage' => $stats ) );
	}

	/**
	 * AJAX handler for subscriptions data
	 */
	public function get_subscriptions_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range      = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}
		}

		$dates = $this->get_date_range( $range, $start_date, $end_date );
		$stats = $this->get_subscription_stats( $dates['start'], $dates['end'] );

		wp_send_json_success( array( 'stats' => $stats ) );
	}

	/**
	 * AJAX handler for abandoned cart data
	 */
	public function get_abandoned_cart_data() {
		check_ajax_referer( 'digicommerce_reports_nonce', 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( __( 'Insufficient permissions', 'digicommerce' ) );
		}

		$range      = isset( $_POST['range'] ) ? sanitize_text_field( wp_unslash( $_POST['range'] ) ) : 'this_month';
		$start_date = null;
		$end_date   = null;

		if ( 'custom' === $range ) {
			if ( isset( $_POST['start_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['start_date'] ) ) ) ) {
				$start_date = sanitize_text_field( wp_unslash( $_POST['start_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid start date format', 'digicommerce' ) );
			}

			if ( isset( $_POST['end_date'] ) && $this->validate_date( sanitize_text_field( wp_unslash( $_POST['end_date'] ) ) ) ) {
				$end_date = sanitize_text_field( wp_unslash( $_POST['end_date'] ) );
			} else {
				wp_send_json_error( __( 'Invalid end date format', 'digicommerce' ) );
			}
		}

		$dates = $this->get_date_range( $range, $start_date, $end_date );
		$stats = $this->get_abandoned_cart_stats( $dates['start'], $dates['end'] );

		wp_send_json_success( array( 'stats' => $stats ) );
	}

	/**
	 * Get reports data
	 *
	 * @param string $range Date range.
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	public function get_reports_data( $range = 'this_month', $start_date = null, $end_date = null ) {
		global $wpdb;

		// Get date range
		$dates = $this->get_date_range( $range, $start_date, $end_date );

		// Get current period data
		$current_data = $this->get_period_data( $dates['start'], $dates['end'] );

		// Get chart data
		$chart_data = $this->get_chart_data( $dates['start'], $dates['end'] );

		// The same length of time just before, for the comparison under each figure.
		$start_time = strtotime( $dates['start'] );
		$length     = max( 0, strtotime( $dates['end'] ) - $start_time );
		$previous   = $this->get_period_data( gmdate( 'Y-m-d H:i:s', $start_time - 1 - $length ), gmdate( 'Y-m-d H:i:s', $start_time - 1 ) );

		return array(
			'revenue'  => $current_data['revenue'],
			'net'      => $current_data['net'],
			'orders'   => $current_data['orders'],
			'average'  => $current_data['average'],
			'chart'    => $chart_data,
			'previous' => $previous,
		);
	}

	/**
	 * Get period data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	private function get_period_data( $start_date, $end_date ) {
		global $wpdb;

		// Gross is everything customers paid, VAT included, refunded orders too. Net is what the store keeps once refunds and VAT are out.
		$results = $wpdb->get_row( $wpdb->prepare( "SELECT SUM(status = 'completed') as orders, SUM(total) as revenue, SUM(CASE WHEN status = 'completed' THEN total - COALESCE(vat, 0) ELSE 0 END) as net, SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END) as kept FROM {$wpdb->prefix}digicommerce_orders WHERE status IN ('completed', 'refunded') AND date_created BETWEEN %s AND %s", $start_date, $end_date ) ); // phpcs:ignore

		$orders = intval( $results->orders );

		return array(
			'orders'  => $orders,
			'revenue' => floatval( $results->revenue ),
			'net'     => floatval( $results->net ),
			'average' => $orders ? floatval( $results->kept ) / $orders : 0,
		);
	}

	/**
	 * Get chart data
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	private function get_chart_data( $start_date, $end_date ) {
		global $wpdb;

		$results = $wpdb->get_results( $wpdb->prepare( "SELECT DATE(date_created) as date, SUM(total) as revenue FROM {$wpdb->prefix}digicommerce_orders WHERE status IN ('completed') AND date_created BETWEEN %s AND %s GROUP BY DATE(date_created) ORDER BY date_created ASC", $start_date, $end_date ) ); // phpcs:ignore

		$labels = array();
		$data   = array();

		$current  = new DateTime( $start_date );
		$end      = new DateTime( $end_date );
		$interval = new DateInterval( 'P1D' );

		// Create a lookup array for the results
		$revenue_by_date = array();
		foreach ( $results as $row ) {
			$revenue_by_date[ $row->date ] = $row->revenue;
		}

		// Fill in all dates
		while ( $current <= $end ) {
			$date     = $current->format( 'Y-m-d' );
			/* translators: short date, day and month, in PHP date format: https://www.php.net/date */
			$labels[] = date_i18n( __( 'M j', 'digicommerce' ), strtotime( $date ) );
			$data[]   = isset( $revenue_by_date[ $date ] ) ? floatval( $revenue_by_date[ $date ] ) : 0;
			$current->add( $interval );
		}

		return array(
			'labels'  => $labels,
			'revenue' => $data,
		);
	}

	/**
	 * Get top products
	 *
	 * @param int    $limit Number of products to return.
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	private function get_top_products( $limit = 5, $start_date = null, $end_date = null ) {
		global $wpdb;

		$query = "SELECT 
			i.product_id,
			i.name,
			COUNT(DISTINCT i.order_id) as orders,
			SUM(i.total) as revenue
		FROM {$wpdb->prefix}digicommerce_order_items i
		JOIN {$wpdb->prefix}digicommerce_orders o ON i.order_id = o.id
		WHERE o.status IN ('completed')";

		if ( $start_date && $end_date ) {
			$query .= $wpdb->prepare( " AND o.date_created BETWEEN %s AND %s", $start_date, $end_date ); // phpcs:ignore
		}

		$query .= ' GROUP BY i.product_id, i.name
					ORDER BY revenue DESC';

		if ( $limit > 0 ) {
			$query .= $wpdb->prepare( ' LIMIT %d', $limit );
		}

		return $wpdb->get_results( $query ); // phpcs:ignore
	}

	/**
	 * Get VAT totals by country
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	private function get_vat_totals( $start_date = null, $end_date = null ) {
		global $wpdb;

		$query = "SELECT 
			b.country,
			o.vat_rate,
			COUNT(*) as orders,
			SUM(o.vat) as vat_amount,
			SUM(o.total) as total_amount
		FROM {$wpdb->prefix}digicommerce_orders o
		JOIN {$wpdb->prefix}digicommerce_order_billing b ON o.id = b.order_id
		WHERE o.status IN ('completed')
		AND o.vat > 0";

		if ( $start_date && $end_date ) {
			$query .= $wpdb->prepare( ' AND o.date_created BETWEEN %s AND %s', $start_date, $end_date );
		}

		$query .= ' GROUP BY b.country, o.vat_rate
					ORDER BY vat_amount DESC';

		return $wpdb->get_results( $query ); // phpcs:ignore
	}

	/**
	 * Get revenue by payment method
	 */
	private function get_revenue_by_payment_method() {
		global $wpdb;

		return $wpdb->get_results( // phpcs:ignore
			"SELECT 
				payment_method,
				COUNT(*) as orders,
				SUM(total) as revenue
			FROM {$wpdb->prefix}digicommerce_orders
			WHERE status IN ('completed')
			AND payment_method != ''
			GROUP BY payment_method
			ORDER BY revenue DESC"
		);
	}

	/**
	 * Get refund stats
	 */
	private function get_refund_stats() {
		global $wpdb;

		return $wpdb->get_row( // phpcs:ignore
			"SELECT 
				COUNT(*) as total_refunds,
				SUM(total) as refunded_amount,
				AVG(total) as average_refund
			FROM {$wpdb->prefix}digicommerce_orders
			WHERE status = 'refunded'"
		);
	}

	/**
	 * Get top customers
	 *
	 * @param int    $limit Number of customers to return.
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	private function get_top_customers( $limit = 5, $start_date = null, $end_date = null ) {
		global $wpdb;

		$query = "SELECT 
			o.user_id,
			u.display_name as name,
			u.user_email as email,
			COUNT(*) as orders,
			SUM(o.total) as total_spent,
			MAX(o.date_created) as last_order
		FROM {$wpdb->prefix}digicommerce_orders o
		JOIN {$wpdb->users} u ON o.user_id = u.ID
		WHERE o.status IN ('completed')";

		if ( $start_date && $end_date ) {
			$query .= $wpdb->prepare( ' AND o.date_created BETWEEN %s AND %s', $start_date, $end_date );
		}

		$query .= ' GROUP BY o.user_id, u.display_name, u.user_email
					ORDER BY total_spent DESC';

		if ( $limit > 0 ) {
			$query .= $wpdb->prepare( ' LIMIT %d', $limit );
		}

		return $wpdb->get_results( $query ); // phpcs:ignore
	}

	/**
	 * Get customer lifetime value
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	private function get_customer_lifetime_value( $start_date = null, $end_date = null ) {
		global $wpdb;

		$subquery = "SELECT 
			user_id,
			SUM(total) as total_spent
		FROM {$wpdb->prefix}digicommerce_orders
		WHERE status IN ('completed')";

		if ( $start_date && $end_date ) {
			$subquery .= $wpdb->prepare( ' AND date_created BETWEEN %s AND %s', $start_date, $end_date );
		}

		$subquery .= ' GROUP BY user_id';

		return $wpdb->get_row( "SELECT AVG(total_spent) as avg_lifetime_value, MAX(total_spent) as max_lifetime_value FROM ($subquery) as customer_totals" ); // phpcs:ignore
	}

	/**
	 * Get coupon usage statistics
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	public function get_coupon_usage_stats( $start_date = null, $end_date = null ) {
		// Use Pro Coupons class instance
		if ( class_exists( 'DigiCommerce_Pro_Coupons' ) ) {
			return DigiCommerce_Pro_Coupons::instance()->get_coupon_usage_stats( $start_date, $end_date );
		}
		return array();
	}

	/**
	 * Get subscription statistics
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	public function get_subscription_stats( $start_date = null, $end_date = null ) {
		// Use Pro Subscriptions class instance
		if ( class_exists( 'DigiCommerce_Pro_Subscriptions' ) ) {
			return DigiCommerce_Pro_Subscriptions::instance()->get_subscription_stats( $start_date, $end_date );
		}
		return array();
	}

	/**
	 * Get abandoned cart statistics
	 *
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 */
	public function get_abandoned_cart_stats( $start_date = null, $end_date = null ) {
		// Use Pro Coupons class instance
		if ( class_exists( 'DigiCommerce_Pro' ) && DigiCommerce()->get_option( 'enable_abandoned_cart', false ) ) {
			return DigiCommerce_Pro_Abandoned_Cart::instance()->get_abandoned_cart_stats( $start_date, $end_date );
		}
		return array();
	}

	/**
	 * Get subscription analytics if Pro version is active
	 */
	private function get_subscription_analytics() {
		// The table exists once the subscriptions of Pro are turned on.
		if ( ! class_exists( 'DigiCommerce_Pro' ) || ! DigiCommerce()->get_option( 'enable_subscriptions', false ) ) {
			return false;
		}

		global $wpdb;

		return $wpdb->get_row( // phpcs:ignore
			"SELECT 
				COUNT(*) as total_subscriptions,
				SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_subscriptions,
				AVG(total) as average_subscription_value  /* Changed from amount to total */
			FROM {$wpdb->prefix}digicommerce_subscriptions"
		);
	}

	/**
	 * Get date range
	 *
	 * @param string $range Date range.
	 * @param string $start_date Start date.
	 * @param string $end_date End date.
	 * @throws Exception If invalid date format.
	 */
	private function get_date_range( $range, $start_date = null, $end_date = null ) {
		$now = new DateTime();
		$now->setTime( 23, 59, 59 );

		switch ( $range ) {
			case 'today':
				$start = new DateTime();
				$start->setTime( 0, 0, 0 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $now->format( 'Y-m-d H:i:s' ),
				);

			case 'yesterday':
				$start = new DateTime( 'yesterday' );
				$start->setTime( 0, 0, 0 );
				$end = new DateTime( 'yesterday' );
				$end->setTime( 23, 59, 59 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $end->format( 'Y-m-d H:i:s' ),
				);

			case 'this_week':
				$start = new DateTime();
				$start->modify( 'this week monday' );
				$start->setTime( 0, 0, 0 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $now->format( 'Y-m-d H:i:s' ),
				);

			case 'last_week':
				$start = new DateTime();
				$start->modify( 'last week monday' );
				$start->setTime( 0, 0, 0 );
				$end = clone $start;
				$end->modify( 'sunday' );
				$end->setTime( 23, 59, 59 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $end->format( 'Y-m-d H:i:s' ),
				);

			case 'this_month':
				$start = new DateTime( 'first day of this month' );
				$start->setTime( 0, 0, 0 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $now->format( 'Y-m-d H:i:s' ),
				);

			case 'last_month':
				$start = new DateTime( 'first day of last month' );
				$start->setTime( 0, 0, 0 );
				$end = new DateTime( 'last day of last month' );
				$end->setTime( 23, 59, 59 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $end->format( 'Y-m-d H:i:s' ),
				);

			case 'this_quarter':
				$start = new DateTime();
				$start->setTime( 0, 0, 0 );
				$start->setDate( $start->format( 'Y' ), ceil( $start->format( 'n' ) / 3 ) * 3 - 2, 1 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $now->format( 'Y-m-d H:i:s' ),
				);

			case 'last_quarter':
				$start = new DateTime();
				$start->setTime( 0, 0, 0 );
				$start->modify( '-3 months' );
				$start->setDate( $start->format( 'Y' ), ceil( $start->format( 'n' ) / 3 ) * 3 - 2, 1 );
				$end = clone $start;
				$end->modify( '+2 months' );
				$end->modify( 'last day of this month' );
				$end->setTime( 23, 59, 59 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $end->format( 'Y-m-d H:i:s' ),
				);

			case 'this_year':
				$start = new DateTime( 'first day of January ' . date( 'Y' ) ); // phpcs:ignore
				$start->setTime( 0, 0, 0 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $now->format( 'Y-m-d H:i:s' ),
				);

			case 'last_year':
				$start = new DateTime( 'first day of January ' . ( date( 'Y' ) - 1 ) ); // phpcs:ignore
				$start->setTime( 0, 0, 0 );
				$end = new DateTime( 'last day of December ' . ( date( 'Y' ) - 1 ) ); // phpcs:ignore
				$end->setTime( 23, 59, 59 );
				return array(
					'start' => $start->format( 'Y-m-d H:i:s' ),
					'end'   => $end->format( 'Y-m-d H:i:s' ),
				);

			case 'custom':
				try {
					// Validate date format and existence
					if ( ! $start_date || ! $end_date ) {
						throw new Exception( 'Both start and end dates are required for custom range' );
					}

					// Create DateTime objects and validate dates
					$start = new DateTime( $start_date );
					$end   = new DateTime( $end_date );

					// Validate date range
					if ( $end < $start ) {
						throw new Exception( 'End date must be after start date' );
					}

					// Set proper time bounds
					$start->setTime( 0, 0, 0 );
					$end->setTime( 23, 59, 59 );

					return array(
						'start' => $start->format( 'Y-m-d H:i:s' ),
						'end'   => $end->format( 'Y-m-d H:i:s' ),
					);
				} catch ( Exception $e ) {
					// Fall back to current month only if there's an error
					$start = new DateTime( 'first day of this month' );
					$start->setTime( 0, 0, 0 );
					return array(
						'start' => $start->format( 'Y-m-d H:i:s' ),
						'end'   => $now->format( 'Y-m-d H:i:s' ),
					);
				}
				break;
		}

		// Default to this month if no valid range specified
		$start = new DateTime( 'first day of this month' );
		$start->setTime( 0, 0, 0 );
		return array(
			'start' => $start->format( 'Y-m-d H:i:s' ),
			'end'   => $now->format( 'Y-m-d H:i:s' ),
		);
	}

	/**
	 * Render reports page
	 */
	public function render_reports_page() {
		// Get current tab
		$current_tab = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : 'overview'; // phpcs:ignore

		// Define tabs
		$tabs = array(
			'overview'  => esc_html__( 'Overview', 'digicommerce' ),
			'products'  => esc_html__( 'Products', 'digicommerce' ),
			'customers' => esc_html__( 'Customers', 'digicommerce' ),
			'taxes'     => esc_html__( 'Taxes', 'digicommerce' ),
		);

		// If DigiCommerce Pro
		if ( class_exists( 'DigiCommerce_Pro' ) ) {
			// Add Coupons tab if enabled
			if ( DigiCommerce()->get_option( 'enable_coupon_code', false ) ) {
				$tabs['coupons'] = esc_html__( 'Coupons', 'digicommerce' );
			}

			// Add Subscriptions tab if enabled
			if ( DigiCommerce()->get_option( 'enable_subscriptions', false ) ) {
				$tabs['subscriptions'] = esc_html__( 'Subscriptions', 'digicommerce' );
			}

			// Add Abandoned Cart tab if enabled
			if ( DigiCommerce()->get_option( 'enable_abandoned_cart', false ) ) {
				$tabs['abandoned_cart'] = esc_html__( 'Abandoned carts', 'digicommerce' );
			}
		}

		// Allow filtering of tabs
		$tabs = apply_filters( 'digicommerce_report_tabs', $tabs );

		if ( ! isset( $tabs[ $current_tab ] ) ) {
			$current_tab = 'overview';
		}

		$ranges = array(
			'today'        => esc_html__( 'Today', 'digicommerce' ),
			'yesterday'    => esc_html__( 'Yesterday', 'digicommerce' ),
			'this_week'    => esc_html__( 'This week', 'digicommerce' ),
			'last_week'    => esc_html__( 'Last week', 'digicommerce' ),
			'this_month'   => esc_html__( 'This month', 'digicommerce' ),
			'last_month'   => esc_html__( 'Last month', 'digicommerce' ),
			'this_quarter' => esc_html__( 'This quarter', 'digicommerce' ),
			'last_quarter' => esc_html__( 'Last quarter', 'digicommerce' ),
			'this_year'    => esc_html__( 'This year', 'digicommerce' ),
			'last_year'    => esc_html__( 'Last year', 'digicommerce' ),
			'custom'       => esc_html__( 'Dates of my choice', 'digicommerce' ),
		);

		$figures = array(
			'revenue' => esc_html__( 'Gross revenue', 'digicommerce' ),
			'net'     => esc_html__( 'Net revenue', 'digicommerce' ),
			'orders'  => esc_html__( 'Orders', 'digicommerce' ),
			'average' => esc_html__( 'Average order', 'digicommerce' ),
		);
		?>
		<div class="wrap digicommerce-admin-wrap">
			<?php require DIGICOMMERCE_PLUGIN_DIR . 'admin/views/partials/header.php'; ?>

			<div class="digicommerce-sheet digicommerce-list digicommerce-report">
				<div class="digicommerce-list-head">
					<h1><?php esc_html_e( 'Reports', 'digicommerce' ); ?></h1>
					<div class="digicommerce-report-period">
						<label class="screen-reader-text" for="digicommerce-report-range"><?php esc_html_e( 'Period', 'digicommerce' ); ?></label>
						<select id="digicommerce-report-range" class="digi-date-range">
							<?php foreach ( $ranges as $range_id => $range_label ) : ?>
								<option value="<?php echo esc_attr( $range_id ); ?>" <?php selected( 'this_month', $range_id ); ?>><?php echo esc_html( $range_label ); ?></option>
							<?php endforeach; ?>
						</select>
						<span class="custom-date-range digicommerce-report-period" hidden>
							<label class="screen-reader-text" for="digicommerce-report-start"><?php esc_html_e( 'First day', 'digicommerce' ); ?></label>
							<input type="date" id="digicommerce-report-start" class="start-date">
							<label class="screen-reader-text" for="digicommerce-report-end"><?php esc_html_e( 'Last day', 'digicommerce' ); ?></label>
							<input type="date" id="digicommerce-report-end" class="end-date">
							<button type="button" class="digicommerce-button-secondary apply-custom-range"><?php esc_html_e( 'Show', 'digicommerce' ); ?></button>
						</span>
					</div>
				</div>

				<div class="digicommerce-list-bar">
					<ul class="digicommerce-list-views" role="tablist">
						<?php foreach ( $tabs as $tab_id => $tab_label ) : ?>
							<li role="presentation">
								<a href="<?php echo esc_url( add_query_arg( 'tab', $tab_id, admin_url( 'admin.php?page=digicommerce-reports' ) ) ); ?>" data-tab="<?php echo esc_attr( $tab_id ); ?>" role="tab" aria-selected="<?php echo $current_tab === $tab_id ? 'true' : 'false'; ?>" class="digicommerce-tab<?php echo $current_tab === $tab_id ? ' is-current' : ''; ?>"><?php echo esc_html( $tab_label ); ?></a>
							</li>
						<?php endforeach; ?>
					</ul>
				</div>

				<div class="digicommerce-report-body" aria-live="polite">
					<div class="digicommerce-figures stats-overview"<?php echo 'overview' === $current_tab ? '' : ' hidden'; ?>>
						<?php foreach ( $figures as $figure_id => $figure_label ) : ?>
							<div>
								<span class="digicommerce-figure-name"><?php echo esc_html( $figure_label ); ?></span>
								<p class="digicommerce-figure-value <?php echo esc_attr( $figure_id ); ?>-amount">&nbsp;</p>
								<span class="digicommerce-figure-change" data-figure="<?php echo esc_attr( $figure_id ); ?>">&nbsp;</span>
							</div>
						<?php endforeach; ?>
					</div>

					<section class="digicommerce-report-section charts-container"<?php echo 'overview' === $current_tab ? '' : ' hidden'; ?>>
						<h2><?php esc_html_e( 'Revenue by day', 'digicommerce' ); ?></h2>
						<div class="digicommerce-chart">
							<canvas id="revenueChart" role="img" aria-label="<?php esc_attr_e( 'Revenue of the period, day by day', 'digicommerce' ); ?>"></canvas>
						</div>
					</section>

					<div class="tab-content"></div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Add dir attr to HTML for LTR direction for compatibility with Tailwind
	 *
	 * @param string $lang_attr HTML lang attribute.
	 */
	public function attribute_to_html( $lang_attr ) {
		if ( ! is_rtl() ) {
			// Only add dir="ltr" when the site is NOT in RTL mode
			return $lang_attr . ' dir="ltr"';
		}

		return $lang_attr;
	}
}

// Initialize the reports
DigiCommerce_Reports::instance();