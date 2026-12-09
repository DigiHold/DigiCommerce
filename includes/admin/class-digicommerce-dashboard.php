<?php
defined( 'ABSPATH' ) || exit;

/**
 * DigiCommerce Dashboard Widget: Sales Summary
 */
class DigiCommerce_Dashboard_Widget {
	/**
	 * Singleton instance
	 *
	 * @var DigiCommerce_Dashboard_Widget
	 */
	private static $instance = null;

	/**
	 * Table name for orders
	 *
	 * @var string
	 */
	private $table_orders;

	/**
	 * Currency settings
	 *
	 * @var string
	 */
	private $currency;

	/**
	 * Currency position
	 *
	 * @var string
	 */
	private $currency_position;

	/**
	 * Cache key for stats
	 *
	 * @var string
	 */
	private $stats_cache_key = 'digicommerce_dashboard_stats';

	/**
	 * Get an instance of this class
	 *
	 * @return DigiCommerce_Dashboard_Widget
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	private function __construct() {
		global $wpdb;
		$this->table_orders = $wpdb->prefix . 'digicommerce_orders';

		// Get currency settings
		$this->currency          = DigiCommerce()->get_option( 'currency', 'USD' );
		$this->currency_position = DigiCommerce()->get_option( 'currency_position', 'left' );

		// Add dashboard widget
		add_action( 'wp_dashboard_setup', array( $this, 'add_dashboard_widget' ) );

		// Order status change hooks
		add_action( 'digicommerce_order_created', array( $this, 'invalidate_stats_cache' ) );
		add_action( 'digicommerce_order_status_updated', array( $this, 'invalidate_stats_cache' ) );
		add_action( 'digicommerce_order_deleted', array( $this, 'invalidate_stats_cache' ) );
	}

	/**
	 * Add the dashboard widget
	 */
	public function add_dashboard_widget() {
		wp_add_dashboard_widget(
			'digicommerce_dashboard_sales',
			esc_html__( 'DigiCommerce sales', 'digicommerce' ),
			array( $this, 'render_dashboard_widget' )
		);

		// Enqueue required scripts
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_dashboard_scripts' ) );
	}

	/**
	 * Enqueue scripts and styles for the dashboard widget
	 *
	 * @param string $hook The current admin page.
	 */
	public function enqueue_dashboard_scripts( $hook ) {
		if ( 'index.php' !== $hook ) {
			return;
		}

		wp_enqueue_style(
			'digicommerce-dashboard-style',
			DIGICOMMERCE_PLUGIN_URL . 'assets/css/admin/dashboard.css',
			array(),
			DIGICOMMERCE_VERSION
		);
	}

	/**
	 * Invalidate stats cache when orders change
	 */
	public function invalidate_stats_cache() {
		wp_cache_delete( $this->stats_cache_key, 'digicommerce' );
	}

	/**
	 * Get cached stats or calculate if cache is empty
	 *
	 * @param string $period Period for which to get stats.
	 */
	private function get_stats( $period = '' ) {
		// Try to get from object cache first
		$all_stats = wp_cache_get( $this->stats_cache_key, 'digicommerce' );

		if ( false === $all_stats || ! isset( $all_stats[ $period ] ) ) {
			// Calculate stats if not in cache
			$stats = $this->calculate_fresh_stats( $period );

			// Cache all periods together
			$cache_result         = wp_cache_get( $this->stats_cache_key, 'digicommerce' );
			$all_stats            = $cache_result ? $cache_result : array();
			$all_stats[ $period ] = $stats;
			wp_cache_set( $this->stats_cache_key, $all_stats, 'digicommerce', HOUR_IN_SECONDS );
		}

		return $all_stats[ $period ];
	}

	/**
	 * Calculate fresh stats for a given period
	 *
	 * @param string $period Period for which to calculate stats.
	 */
	private function calculate_fresh_stats( $period ) {
		global $wpdb;

		$stats = array(
			'earnings' => 0,
			'sales'    => 0,
			'vat'      => 0,
		);

		$date_range = $this->get_date_range( $period );
		if ( empty( $date_range ) ) {
			return $stats;
		}

		$results = $wpdb->get_row( // phpcs:ignore
			$wpdb->prepare( "SELECT COUNT(*) as total_sales, SUM(total) as total_earnings, SUM(vat) as total_vat FROM {$this->table_orders} WHERE status = 'completed' AND date_created BETWEEN %s AND %s", $date_range['start'], $date_range['end'] ) // phpcs:ignore
		);

		if ( $results ) {
			$stats['earnings'] = floatval( $results->total_earnings );
			$stats['sales']    = intval( $results->total_sales );
			$stats['vat']      = floatval( $results->total_vat );
		}

		return $stats;
	}

	/**
	 * Get date range for a given period
	 *
	 * @param string $period Period for which to get date range.
	 */
	private function get_date_range( $period ) {
		$now      = current_time( 'mysql' );
		$today    = date( 'Y-m-d 00:00:00', strtotime( $now ) ); // phpcs:ignore
		$tomorrow = date( 'Y-m-d 00:00:00', strtotime( $today . ' +1 day' ) ); // phpcs:ignore

		switch ( $period ) {
			case 'today':
				return array(
					'start' => $today,
					'end'   => $tomorrow,
				);

			case 'month':
				$start_month = date( 'Y-m-01 00:00:00', strtotime( $now ) ); // phpcs:ignore
				$end_month   = date( 'Y-m-t 23:59:59', strtotime( $now ) ); // phpcs:ignore
				return array(
					'start' => $start_month,
					'end'   => $end_month,
				);

			case 'last_month':
				$start_last_month = date( 'Y-m-01 00:00:00', strtotime( 'first day of last month' ) ); // phpcs:ignore
				$end_last_month   = date( 'Y-m-t 23:59:59', strtotime( 'last day of last month' ) ); // phpcs:ignore
				return array(
					'start' => $start_last_month,
					'end'   => $end_last_month,
				);

			case 'all_time':
				return array(
					'start' => '1970-01-01 00:00:00',
					'end'   => $tomorrow,
				);
		}

		return array();
	}

	/**
	 * Format price with currency symbol
	 *
	 * @param float $amount Amount to format.
	 */
	private function format_price( $amount ) {
		$currencies = DigiCommerce()->get_currencies();
		$symbol     = $currencies[ $this->currency ]['symbol'];
		$amount     = number_format( $amount, 2 );

		switch ( $this->currency_position ) {
			case 'left':
				return $symbol . $amount;
			case 'right':
				return $amount . $symbol;
			case 'left_space':
				return $symbol . ' ' . $amount;
			case 'right_space':
				return $amount . ' ' . $symbol;
			default:
				return $symbol . $amount;
		}
	}

	/**
	 * Render the dashboard widget
	 */
	public function render_dashboard_widget() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( -1 );
		}

		// Get stats for all periods
		$today_stats      = $this->get_stats( 'today' );
		$month_stats      = $this->get_stats( 'month' );
		$last_month_stats = $this->get_stats( 'last_month' );
		$all_time_stats   = $this->get_stats( 'all_time' );
		?>
		<?php
		$periods = array(
			array( __( 'Today', 'digicommerce' ), $today_stats ),
			array( __( 'This month', 'digicommerce' ), $month_stats ),
			array( __( 'Last month', 'digicommerce' ), $last_month_stats ),
			array( __( 'All time', 'digicommerce' ), $all_time_stats ),
		);
		?>
		<div class="digicommerce-dashboard">
			<dl class="digicommerce-widget-figures">
				<?php foreach ( $periods as $period ) : ?>
					<div>
						<dt><?php echo esc_html( $period[0] ); ?></dt>
						<dd>
							<strong><?php echo wp_kses_post( $this->format_price( $period[1]['earnings'] ) ); ?></strong>
							<span>
								<?php
								/* translators: %s: number of sales */
								echo esc_html( sprintf( _n( '%s sale', '%s sales', (int) $period[1]['sales'], 'digicommerce' ), number_format_i18n( (int) $period[1]['sales'] ) ) );
								?>
							</span>
						</dd>
					</div>
				<?php endforeach; ?>
			</dl>
			<p class="digicommerce-widget-link"><a href="<?php echo esc_url( admin_url( 'admin.php?page=digicommerce-reports' ) ); ?>"><?php esc_html_e( 'Open the reports', 'digicommerce' ); ?></a></p>
		</div>
		<?php
	}
}

// Initialize the class
DigiCommerce_Dashboard_Widget::instance();