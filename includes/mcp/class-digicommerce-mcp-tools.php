<?php
/**
 * Store tools for AI apps: one definition served by the MCP endpoint and by the WordPress Abilities API.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reading is open to the shop admin once MCP is on; each kind of change has its own switch, and refunds a daily cap.
 */
class DigiCommerce_MCP_Tools {

	/**
	 * Tool definitions. DigiCommerce Pro adds its tools through the digicommerce_mcp_tools filter.
	 *
	 * @return array<string, array> name => title, description, input, write (setting key or empty), callback.
	 */
	public static function all() {
		$id      = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$limit   = array(
			'type'    => 'integer',
			'minimum' => 1,
			'maximum' => 100,
		);
		$offset  = array(
			'type'    => 'integer',
			'minimum' => 0,
		);
		$object  = static function ( $properties, $required = array() ) {
			$schema = array(
				'type'                 => 'object',
				'properties'           => empty( $properties ) ? new stdClass() : $properties,
				'additionalProperties' => false,
			);
			if ( $required ) {
				$schema['required'] = $required;
			}
			return $schema;
		};
		$statuses = array( 'processing', 'completed', 'cancelled', 'refunded' );

		$tools = array(
			'get_store_overview' => array(
				'title'       => __( 'Get store overview', 'digicommerce' ),
				'description' => __( 'Store name, currency, payment methods turned on, number of products and orders by status, and revenue of the last 30 days. Call it first.', 'digicommerce' ),
				'input'       => $object( array() ),
				'callback'    => array( __CLASS__, 'overview' ),
			),
			'list_products'      => array(
				'title'       => __( 'List products', 'digicommerce' ),
				'description' => __( 'Products with their price, sale price, status and whether they sell options or subscriptions.', 'digicommerce' ),
				'input'       => $object(
					array(
						'search' => array( 'type' => 'string' ),
						'status' => array(
							'type' => 'string',
							'enum' => array( 'publish', 'draft', 'any' ),
						),
						'limit'  => $limit,
						'offset' => $offset,
					)
				),
				'callback'    => array( __CLASS__, 'list_products' ),
			),
			'get_product'        => array(
				'title'       => __( 'Get product', 'digicommerce' ),
				'description' => __( 'One product with its description, prices, options, subscription terms and number of files.', 'digicommerce' ),
				'input'       => $object( array( 'id' => $id ), array( 'id' ) ),
				'callback'    => array( __CLASS__, 'get_product' ),
			),
			'list_orders'        => array(
				'title'       => __( 'List orders', 'digicommerce' ),
				'description' => __( 'Orders, newest first, with number, date, status, total, payment method and buyer email. Filter by status, buyer email or start date (YYYY-MM-DD).', 'digicommerce' ),
				'input'       => $object(
					array(
						'status' => array(
							'type' => 'string',
							'enum' => $statuses,
						),
						'email'  => array( 'type' => 'string' ),
						'since'  => array(
							'type'    => 'string',
							'pattern' => '^\\d{4}-\\d{2}-\\d{2}$',
						),
						'limit'  => $limit,
						'offset' => $offset,
					)
				),
				'callback'    => array( __CLASS__, 'list_orders' ),
			),
			'get_order'          => array(
				'title'       => __( 'Get order', 'digicommerce' ),
				'description' => __( 'One order with its items, billing details, notes, payment references and download log.', 'digicommerce' ),
				'input'       => $object( array( 'id' => $id ), array( 'id' ) ),
				'callback'    => array( __CLASS__, 'get_order' ),
			),
			'list_customers'     => array(
				'title'       => __( 'List customers', 'digicommerce' ),
				'description' => __( 'Customers who ordered, with their number of orders, total spent and last order date. Search by name or email.', 'digicommerce' ),
				'input'       => $object(
					array(
						'search' => array( 'type' => 'string' ),
						'limit'  => $limit,
						'offset' => $offset,
					)
				),
				'callback'    => array( __CLASS__, 'list_customers' ),
			),
			'get_sales_report'   => array(
				'title'       => __( 'Get sales report', 'digicommerce' ),
				'description' => __( 'Revenue, orders, average order, refunds and the five best selling products over the last N days.', 'digicommerce' ),
				'input'       => $object(
					array(
						'days' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 365,
						),
					)
				),
				'callback'    => array( __CLASS__, 'sales_report' ),
			),
			'create_product'     => array(
				'title'       => __( 'Create product', 'digicommerce' ),
				'description' => __( 'Creates a product with one price, as a draft unless status is publish. Files are added in WordPress.', 'digicommerce' ),
				'input'       => $object(
					array(
						'title'       => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'price'       => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'sale_price'  => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'status'      => array(
							'type' => 'string',
							'enum' => array( 'draft', 'publish' ),
						),
					),
					array( 'title', 'price' )
				),
				'write'       => 'mcp_products',
				'callback'    => array( __CLASS__, 'create_product' ),
			),
			'update_product'     => array(
				'title'       => __( 'Update product', 'digicommerce' ),
				'description' => __( 'Changes the title, description, status, price or sale price of a product sold at one price. A sale price of 0 removes the sale.', 'digicommerce' ),
				'input'       => $object(
					array(
						'id'          => $id,
						'title'       => array( 'type' => 'string' ),
						'description' => array( 'type' => 'string' ),
						'price'       => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'sale_price'  => array(
							'type'    => 'number',
							'minimum' => 0,
						),
						'status'      => array(
							'type' => 'string',
							'enum' => array( 'draft', 'publish' ),
						),
					),
					array( 'id' )
				),
				'write'       => 'mcp_products',
				'callback'    => array( __CLASS__, 'update_product' ),
			),
			'update_order_status' => array(
				'title'       => __( 'Update order status', 'digicommerce' ),
				'description' => __( 'Sets an order to processing, completed or cancelled. Refunds go through refund_order.', 'digicommerce' ),
				'input'       => $object(
					array(
						'id'     => $id,
						'status' => array(
							'type' => 'string',
							'enum' => array( 'processing', 'completed', 'cancelled' ),
						),
					),
					array( 'id', 'status' )
				),
				'write'       => 'mcp_orders',
				'callback'    => array( __CLASS__, 'update_order_status' ),
			),
			'add_order_note'     => array(
				'title'       => __( 'Add order note', 'digicommerce' ),
				'description' => __( 'Adds a private note to an order.', 'digicommerce' ),
				'input'       => $object(
					array(
						'id'   => $id,
						'note' => array(
							'type'      => 'string',
							'maxLength' => 2000,
						),
					),
					array( 'id', 'note' )
				),
				'write'       => 'mcp_orders',
				'callback'    => array( __CLASS__, 'add_order_note' ),
			),
			'refund_order'       => array(
				'title'       => __( 'Refund order', 'digicommerce' ),
				'description' => __( 'Refunds an order in full through Stripe or PayPal. confirm_total must repeat the order total, as a check. An order already refunded is not refunded again. The shop sets a daily limit.', 'digicommerce' ),
				'input'       => $object(
					array(
						'id'            => $id,
						'confirm_total' => array( 'type' => 'number' ),
					),
					array( 'id', 'confirm_total' )
				),
				'write'       => 'mcp_refunds',
				'callback'    => array( __CLASS__, 'refund_order' ),
			),
		);

		/**
		 * Tools of the store for AI apps. Each tool: title, description, input (JSON schema), callback, and write (the setting that allows it) for tools that change data.
		 *
		 * @param array $tools Tools by name.
		 */
		return apply_filters( 'digicommerce_mcp_tools', $tools );
	}

	/**
	 * Whether the current user may run a tool: a shop admin, and for a change, its switch on.
	 *
	 * @param array $tool Tool definition.
	 * @return bool
	 */
	public static function allowed( $tool ) {
		return current_user_can( 'manage_options' ) && ( empty( $tool['write'] ) || DigiCommerce()->get_option( $tool['write'] ) );
	}

	/**
	 * Tools for the tools/list answer, without those the shop has not allowed.
	 *
	 * @return array
	 */
	public static function listed() {
		$out = array();
		foreach ( self::all() as $name => $tool ) {
			if ( ! self::allowed( $tool ) ) {
				continue;
			}
			$out[] = array(
				'name'        => $name,
				'title'       => $tool['title'],
				'description' => $tool['description'],
				'inputSchema' => $tool['input'],
				'annotations' => array(
					'readOnlyHint'    => empty( $tool['write'] ),
					'destructiveHint' => 'mcp_refunds' === ( $tool['write'] ?? '' ),
					'idempotentHint'  => empty( $tool['write'] ),
					'openWorldHint'   => false,
				),
			);
		}
		return $out;
	}

	/**
	 * Runs a tool for tools/call.
	 *
	 * @param string $name Tool name.
	 * @param array  $args Arguments.
	 * @return array MCP tool result.
	 */
	public static function call( $name, $args ) {
		$tool = self::all()[ $name ] ?? null;
		if ( null === $tool || ! self::allowed( $tool ) ) {
			return self::error( __( 'Unknown tool, or this store does not allow it. The shop admin turns each kind of change on in DigiCommerce > Settings > AI apps.', 'digicommerce' ) );
		}

		try {
			$data = call_user_func( $tool['callback'], $args );
		} catch ( Throwable $e ) {
			// Messages are escaped for HTML when thrown; the app reads plain text.
			return self::error( html_entity_decode( wp_strip_all_tags( $e->getMessage() ), ENT_QUOTES, 'UTF-8' ) );
		}

		return array(
			'content'           => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				),
			),
			'structuredContent' => $data,
			'isError'           => false,
		);
	}

	/**
	 * A tool error the AI app can read.
	 *
	 * @param string $message Message.
	 * @return array
	 */
	private static function error( $message ) {
		return array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => $message,
				),
			),
			'isError' => true,
		);
	}

	/**
	 * Store overview.
	 *
	 * @return array
	 */
	public static function overview() {
		global $wpdb;
		$orders = $wpdb->prefix . 'digicommerce_orders';

		$by_status = array();
		foreach ( $wpdb->get_results( "SELECT status, COUNT(*) AS n FROM {$orders} WHERE status <> 'trash' GROUP BY status", ARRAY_A ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
			$by_status[ $row['status'] ] = (int) $row['n'];
		}

		$products = wp_count_posts( 'digi_product' );

		return array(
			'store'            => wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
			'url'              => home_url( '/' ),
			'currency'         => DigiCommerce()->get_option( 'currency', 'USD' ),
			'stripe'           => DigiCommerce()->is_stripe_enabled() ? ( 'live' === DigiCommerce()->get_option( 'stripe_mode', 'test' ) ? 'live' : 'test' ) : 'off',
			'paypal'           => DigiCommerce()->is_paypal_enabled() ? ( DigiCommerce()->get_option( 'paypal_sandbox' ) ? 'sandbox' : 'live' ) : 'off',
			'pro'              => class_exists( 'DigiCommerce_Pro' ),
			'products'         => array(
				'published' => (int) ( $products->publish ?? 0 ),
				'draft'     => (int) ( $products->draft ?? 0 ),
			),
			'orders_by_status' => $by_status,
			'last_30_days'     => self::sales( 30 ),
		);
	}

	/**
	 * Products.
	 *
	 * @param array $args search, status, limit, offset.
	 * @return array
	 */
	public static function list_products( $args ) {
		$query = new WP_Query(
			array(
				'post_type'      => 'digi_product',
				'post_status'    => 'any' === ( $args['status'] ?? 'any' ) ? array( 'publish', 'draft', 'pending', 'private' ) : sanitize_key( $args['status'] ),
				's'              => sanitize_text_field( (string) ( $args['search'] ?? '' ) ),
				'posts_per_page' => min( 100, max( 1, (int) ( $args['limit'] ?? 20 ) ) ),
				'offset'         => max( 0, (int) ( $args['offset'] ?? 0 ) ),
				'orderby'        => 'date',
				'order'          => 'DESC',
				'no_found_rows'  => false,
			)
		);

		return array(
			'total'    => (int) $query->found_posts,
			'products' => array_map( array( __CLASS__, 'product_summary' ), $query->posts ),
		);
	}

	/**
	 * One product.
	 *
	 * @param array $args id.
	 * @return array
	 * @throws Exception When the product does not exist.
	 */
	public static function get_product( $args ) {
		$post = self::product_post( $args['id'] ?? 0 );
		$data = self::product_summary( $post );

		$data['description'] = (string) get_post_meta( $post->ID, 'digi_product_description', true );
		$data['description'] = '' !== $data['description'] ? wp_strip_all_tags( $data['description'] ) : wp_strip_all_tags( $post->post_content );
		$files               = get_post_meta( $post->ID, 'digi_files', true );
		$data['files']       = is_array( $files ) ? count( $files ) : 0;
		if ( 'variations' === $data['price_mode'] ) {
			$data['options'] = array();
			foreach ( (array) get_post_meta( $post->ID, 'digi_price_variations', true ) as $variation ) {
				$data['options'][] = array(
					'name'         => (string) ( $variation['name'] ?? '' ),
					'price'        => (float) ( $variation['price'] ?? 0 ),
					'sale_price'   => (float) ( $variation['salePrice'] ?? 0 ),
					'subscription' => empty( $variation['subscription_enabled'] ) ? null : array(
						'period'     => $variation['subscription_period'] ?? 'month',
						'free_trial' => $variation['subscription_free_trial'] ?? null,
						'signup_fee' => (float) ( $variation['subscription_signup_fee'] ?? 0 ),
					),
				);
			}
		}
		return $data;
	}

	/**
	 * Orders.
	 *
	 * @param array $args status, email, since, limit, offset.
	 * @return array
	 */
	public static function list_orders( $args ) {
		global $wpdb;
		$orders  = $wpdb->prefix . 'digicommerce_orders';
		$billing = $wpdb->prefix . 'digicommerce_order_billing';
		$where   = array( "o.status <> 'trash'" );
		$values  = array();

		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'o.status = %s';
			$values[] = sanitize_key( $args['status'] );
		}
		if ( ! empty( $args['email'] ) ) {
			$where[]  = 'b.email = %s';
			$values[] = sanitize_email( $args['email'] );
		}
		if ( ! empty( $args['since'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $args['since'] ) ) {
			$where[]  = 'o.date_created >= %s';
			$values[] = $args['since'] . ' 00:00:00';
		}
		$values[] = min( 100, max( 1, (int) ( $args['limit'] ?? 20 ) ) );
		$values[] = max( 0, (int) ( $args['offset'] ?? 0 ) );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The values follow the conditions one by one.
				"SELECT o.id, o.order_number, o.date_created, o.status, o.total, o.payment_method, b.email, b.first_name, b.last_name FROM {$orders} o LEFT JOIN {$billing} b ON b.order_id = o.id WHERE " . implode( ' AND ', $where ) . ' ORDER BY o.id DESC LIMIT %d OFFSET %d', // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Each condition is a fixed string with its own placeholder.
				$values
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$row['id']    = (int) $row['id'];
			$row['total'] = (float) $row['total'];
		}
		return array( 'orders' => $rows );
	}

	/**
	 * One order.
	 *
	 * @param array $args id.
	 * @return array
	 * @throws Exception When the order does not exist.
	 */
	public static function get_order( $args ) {
		global $wpdb;
		$order = DigiCommerce_Orders::instance()->get_order( (int) ( $args['id'] ?? 0 ) );
		if ( ! $order || 'trash' === $order['status'] ) {
			throw new Exception( esc_html__( 'No order with this ID.', 'digicommerce' ) );
		}

		// The token opens the order page without signing in: it never leaves the site.
		unset( $order['token'], $order['token_expiry'], $order['session_key'] );

		$order['payment_references'] = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key LIKE %s AND meta_key <> '_download'", $order['id'], $wpdb->esc_like( '_' ) . '%' ),
			ARRAY_A
		);
		$order['download_log'] = class_exists( 'DigiCommerce_Files' ) ? DigiCommerce_Files::instance()->get_download_log( (int) $order['id'] ) : array();

		/**
		 * Extra facts about an order for AI apps, such as the download log or licenses.
		 *
		 * @param array $order Order.
		 */
		return apply_filters( 'digicommerce_mcp_order', $order );
	}

	/**
	 * Customers who ordered.
	 *
	 * @param array $args search, limit, offset.
	 * @return array
	 */
	public static function list_customers( $args ) {
		global $wpdb;
		$orders  = $wpdb->prefix . 'digicommerce_orders';
		$billing = $wpdb->prefix . 'digicommerce_order_billing';
		$search  = sanitize_text_field( (string) ( $args['search'] ?? '' ) );
		$like    = '%' . $wpdb->esc_like( $search ) . '%';

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
			$wpdb->prepare(
				"SELECT b.email, MAX(b.first_name) AS first_name, MAX(b.last_name) AS last_name, MAX(o.user_id) AS user_id, COUNT(*) AS orders, SUM(CASE WHEN o.status = 'completed' THEN o.total ELSE 0 END) AS spent, MAX(o.date_created) AS last_order FROM {$orders} o JOIN {$billing} b ON b.order_id = o.id WHERE o.status <> 'trash' AND ( %s = '' OR b.email LIKE %s OR b.first_name LIKE %s OR b.last_name LIKE %s ) GROUP BY b.email ORDER BY last_order DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$search,
				$like,
				$like,
				$like,
				min( 100, max( 1, (int) ( $args['limit'] ?? 20 ) ) ),
				max( 0, (int) ( $args['offset'] ?? 0 ) )
			),
			ARRAY_A
		);

		foreach ( $rows as &$row ) {
			$row['user_id'] = (int) $row['user_id'];
			$row['orders']  = (int) $row['orders'];
			$row['spent']   = round( (float) $row['spent'], 2 );
		}
		return array( 'customers' => $rows );
	}

	/**
	 * Sales report.
	 *
	 * @param array $args days.
	 * @return array
	 */
	public static function sales_report( $args ) {
		return self::sales( min( 365, max( 1, (int) ( $args['days'] ?? 30 ) ) ) );
	}

	/**
	 * Sales over the last days.
	 *
	 * @param int $days Days.
	 * @return array
	 */
	private static function sales( $days ) {
		global $wpdb;
		$orders = $wpdb->prefix . 'digicommerce_orders';
		$items  = $wpdb->prefix . 'digicommerce_order_items';
		$since  = gmdate( 'Y-m-d H:i:s', strtotime( current_time( 'mysql' ) ) - $days * DAY_IN_SECONDS );

		$totals = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
			$wpdb->prepare( "SELECT SUM(CASE WHEN status = 'completed' THEN total ELSE 0 END) AS revenue, SUM(status = 'completed') AS orders, SUM(status = 'refunded') AS refunds, SUM(CASE WHEN status = 'refunded' THEN total ELSE 0 END) AS refunded FROM {$orders} WHERE date_created >= %s", $since ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);
		$top    = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- The table name comes from $wpdb->prefix.
			$wpdb->prepare( "SELECT i.product_id, MAX(i.name) AS name, COUNT(*) AS sold, SUM(i.total) AS revenue FROM {$items} i JOIN {$orders} o ON o.id = i.order_id WHERE o.status = 'completed' AND o.date_created >= %s GROUP BY i.product_id ORDER BY sold DESC LIMIT 5", $since ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			ARRAY_A
		);

		$count = (int) ( $totals['orders'] ?? 0 );
		return array(
			'days'          => $days,
			'currency'      => DigiCommerce()->get_option( 'currency', 'USD' ),
			'revenue'       => round( (float) ( $totals['revenue'] ?? 0 ), 2 ),
			'orders'        => $count,
			'average_order' => $count ? round( (float) $totals['revenue'] / $count, 2 ) : 0,
			'refunds'       => (int) ( $totals['refunds'] ?? 0 ),
			'refunded'      => round( (float) ( $totals['refunded'] ?? 0 ), 2 ),
			'top_products'  => array_map(
				static function ( $row ) {
					return array(
						'product_id' => (int) $row['product_id'],
						'name'       => $row['name'],
						'sold'       => (int) $row['sold'],
						'revenue'    => round( (float) $row['revenue'], 2 ),
					);
				},
				$top
			),
		);
	}

	/**
	 * Creates a product.
	 *
	 * @param array $args title, description, price, sale_price, status.
	 * @return array
	 * @throws Exception When WordPress refuses the product.
	 */
	public static function create_product( $args ) {
		$id = wp_insert_post(
			array(
				'post_type'   => 'digi_product',
				'post_title'  => sanitize_text_field( (string) $args['title'] ),
				'post_status' => 'publish' === ( $args['status'] ?? '' ) ? 'publish' : 'draft',
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			throw new Exception( esc_html( $id->get_error_message() ) );
		}
		update_post_meta( $id, 'digi_price_mode', 'single' );
		self::save_product_fields( $id, $args );
		return self::get_product( array( 'id' => $id ) );
	}

	/**
	 * Updates a product.
	 *
	 * @param array $args id, title, description, price, sale_price, status.
	 * @return array
	 * @throws Exception When the product does not exist or sells options.
	 */
	public static function update_product( $args ) {
		$post = self::product_post( $args['id'] ?? 0 );
		if ( ( isset( $args['price'] ) || isset( $args['sale_price'] ) ) && 'variations' === get_post_meta( $post->ID, 'digi_price_mode', true ) ) {
			throw new Exception( esc_html__( 'This product sells options, each with its own price: change them in WordPress.', 'digicommerce' ) );
		}

		$update = array( 'ID' => $post->ID );
		if ( isset( $args['title'] ) ) {
			$update['post_title'] = sanitize_text_field( (string) $args['title'] );
		}
		if ( isset( $args['status'] ) ) {
			$update['post_status'] = 'publish' === $args['status'] ? 'publish' : 'draft';
		}
		if ( count( $update ) > 1 ) {
			wp_update_post( $update );
		}
		self::save_product_fields( $post->ID, $args );
		return self::get_product( array( 'id' => $post->ID ) );
	}

	/**
	 * Saves the prices and description sent for a product.
	 *
	 * @param int   $id Product ID.
	 * @param array $args price, sale_price, description.
	 */
	private static function save_product_fields( $id, $args ) {
		if ( isset( $args['price'] ) ) {
			update_post_meta( $id, 'digi_price', round( max( 0, (float) $args['price'] ), 2 ) );
		}
		if ( isset( $args['sale_price'] ) ) {
			update_post_meta( $id, 'digi_sale_price', (float) $args['sale_price'] > 0 ? round( (float) $args['sale_price'], 2 ) : '' );
		}
		if ( isset( $args['description'] ) ) {
			update_post_meta( $id, 'digi_product_description', wp_kses_post( (string) $args['description'] ) );
		}
	}

	/**
	 * Changes the status of an order.
	 *
	 * @param array $args id, status.
	 * @return array
	 * @throws Exception When the order does not exist or the status is not allowed.
	 */
	public static function update_order_status( $args ) {
		$order = self::order( $args['id'] ?? 0 );
		$to    = (string) ( $args['status'] ?? '' );
		if ( ! in_array( $to, array( 'processing', 'completed', 'cancelled' ), true ) ) {
			throw new Exception( esc_html__( 'The status must be processing, completed or cancelled.', 'digicommerce' ) );
		}
		if ( 'refunded' === $order['status'] ) {
			throw new Exception( esc_html__( 'A refunded order keeps its status.', 'digicommerce' ) );
		}
		if ( ! DigiCommerce_Orders::instance()->update_order_status( $order['id'], $to ) ) {
			throw new Exception( esc_html__( 'The order status could not be changed, so it stays as it was.', 'digicommerce' ) );
		}
		DigiCommerce_Orders::instance()->add_order_note( $order['id'], sprintf( /* translators: %s: new status */ __( 'Status set to %s by an AI app.', 'digicommerce' ), $to ) );
		return array(
			'id'     => (int) $order['id'],
			'status' => $to,
		);
	}

	/**
	 * Adds a note to an order.
	 *
	 * @param array $args id, note.
	 * @return array
	 * @throws Exception When the order does not exist.
	 */
	public static function add_order_note( $args ) {
		$order = self::order( $args['id'] ?? 0 );
		$note  = sanitize_textarea_field( mb_substr( (string) ( $args['note'] ?? '' ), 0, 2000 ) );
		if ( '' === $note ) {
			throw new Exception( esc_html__( 'The note is empty.', 'digicommerce' ) );
		}
		DigiCommerce_Orders::instance()->add_order_note( $order['id'], $note );
		return array(
			'id'    => (int) $order['id'],
			'added' => true,
		);
	}

	/**
	 * Refunds an order in full, once, within the daily limit of the shop.
	 *
	 * @param array $args id, confirm_total.
	 * @return array
	 * @throws Exception When the check fails, the limit is reached or the payment service refuses.
	 */
	public static function refund_order( $args ) {
		$order = self::order( $args['id'] ?? 0 );
		if ( 'refunded' === $order['status'] ) {
			return array(
				'id'      => (int) $order['id'],
				'status'  => 'refunded',
				'message' => __( 'This order was already refunded, nothing was sent again.', 'digicommerce' ),
			);
		}
		if ( abs( round( (float) ( $args['confirm_total'] ?? -1 ), 2 ) - round( (float) $order['total'], 2 ) ) > 0.001 ) {
			throw new Exception( esc_html( sprintf( /* translators: %s: order total */ __( 'confirm_total does not match the order total (%s), so nothing was refunded.', 'digicommerce' ), $order['total'] ) ) );
		}

		// A loop or a confused agent stops at the daily limit the shop set, counted under a lock so parallel calls cannot pass it.
		global $wpdb;
		if ( '1' !== (string) $wpdb->get_var( "SELECT GET_LOCK( 'digicommerce_mcp_refunds', 10 )" ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			throw new Exception( esc_html__( 'Another refund is running, try again in a moment.', 'digicommerce' ) );
		}
		$day   = 'digicommerce_mcp_refunds_' . gmdate( 'Ymd' );
		$done  = (int) get_option( $day, 0 );
		$limit = (int) DigiCommerce()->get_option( 'mcp_refunds_per_day', 3 );
		if ( $done >= $limit ) {
			$wpdb->query( "SELECT RELEASE_LOCK( 'digicommerce_mcp_refunds' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			throw new Exception( esc_html( sprintf( /* translators: %d: daily limit */ __( 'The daily limit of %d refunds by AI apps is reached. Refund in WordPress, or raise the limit in DigiCommerce > Settings > AI apps.', 'digicommerce' ), $limit ) ) );
		}
		update_option( $day, $done + 1, false );
		$wpdb->query( "SELECT RELEASE_LOCK( 'digicommerce_mcp_refunds' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		// Every attempt counts against the limit, even a failed one: money may have moved before the error.
		if ( ! DigiCommerce_Orders::instance()->update_order_status( $order['id'], 'refunded' ) ) {
			throw new Exception( esc_html__( 'The payment service did not refund this order. The order notes say why.', 'digicommerce' ) );
		}
		DigiCommerce_Orders::instance()->add_order_note( $order['id'], __( 'Refunded by an AI app.', 'digicommerce' ) );

		return array(
			'id'     => (int) $order['id'],
			'status' => 'refunded',
			'amount' => (float) $order['total'],
		);
	}

	/**
	 * A product post, or an error the AI app can read.
	 *
	 * @param int $id Product ID.
	 * @return WP_Post
	 * @throws Exception When it is not a product.
	 */
	private static function product_post( $id ) {
		$post = get_post( (int) $id );
		if ( ! $post || 'digi_product' !== $post->post_type || 'trash' === $post->post_status ) {
			throw new Exception( esc_html__( 'No product with this ID.', 'digicommerce' ) );
		}
		return $post;
	}

	/**
	 * Short facts about a product.
	 *
	 * @param WP_Post $post Product.
	 * @return array
	 */
	private static function product_summary( $post ) {
		$mode = 'variations' === get_post_meta( $post->ID, 'digi_price_mode', true ) ? 'variations' : 'single';
		$sale = (float) get_post_meta( $post->ID, 'digi_sale_price', true );
		return array(
			'id'         => (int) $post->ID,
			'title'      => get_the_title( $post ),
			'status'     => $post->post_status,
			'url'        => get_permalink( $post ),
			'price_mode' => $mode,
			'price'      => 'single' === $mode ? (float) get_post_meta( $post->ID, 'digi_price', true ) : null,
			'sale_price' => 'single' === $mode && $sale > 0 ? $sale : null,
		);
	}

	/**
	 * An order that is not in the trash.
	 *
	 * @param int $id Order ID.
	 * @return array
	 * @throws Exception When there is no such order.
	 */
	private static function order( $id ) {
		$order = DigiCommerce_Orders::instance()->get_order( (int) $id );
		if ( ! $order || 'trash' === $order['status'] ) {
			throw new Exception( esc_html__( 'No order with this ID.', 'digicommerce' ) );
		}
		return $order;
	}
}
