<?php
/**
 * MCP server of the store: JSON-RPC 2.0 over the WordPress REST API, signed in with an application password.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Endpoint POST /wp-json/digicommerce/v1/mcp, and the same tools as WordPress abilities.
 */
class DigiCommerce_MCP_Server {

	/**
	 * Protocol revisions this server speaks, newest first.
	 */
	const PROTOCOLS = array( '2025-11-25', '2025-06-18', '2025-03-26' );

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'ability_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'abilities' ) );
		add_action( 'admin_post_digicommerce_mcp_connect', array( __CLASS__, 'connect' ) );
	}

	/**
	 * Registers the route.
	 */
	public static function routes() {
		register_rest_route(
			'digicommerce/v1',
			'/mcp',
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'handle' ),
					'permission_callback' => array( __CLASS__, 'permission' ),
				),
				array(
					'methods'             => 'GET',
					'callback'            => static function () {
						return new WP_REST_Response( array( 'message' => 'This MCP endpoint only accepts POST.' ), 405 );
					},
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Who may use MCP: a shop admin, once MCP is on.
	 *
	 * @return true|WP_Error
	 */
	public static function permission() {
		if ( ! DigiCommerce()->get_option( 'mcp_enabled' ) ) {
			return new WP_Error( 'digicommerce_mcp_off', __( 'MCP is turned off. The shop admin turns it on in DigiCommerce > Settings > AI apps.', 'digicommerce' ), array( 'status' => 403 ) );
		}
		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'digicommerce_mcp_auth', __( 'Sign in with a WordPress application password (Authorization: Basic header).', 'digicommerce' ), array( 'status' => 401 ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'digicommerce_mcp_role', __( 'Only a shop admin can use the store over MCP.', 'digicommerce' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Handles one JSON-RPC message.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function handle( WP_REST_Request $request ) {
		$message = json_decode( $request->get_body(), true );
		if ( ! is_array( $message ) || ! isset( $message['jsonrpc'] ) || '2.0' !== $message['jsonrpc'] || ! is_string( $message['method'] ?? null ) ) {
			return self::error( null, -32600, 'Invalid request' );
		}
		// A notification has no id and gets no answer.
		if ( ! array_key_exists( 'id', $message ) ) {
			return new WP_REST_Response( null, 202 );
		}

		$id     = $message['id'];
		$params = is_array( $message['params'] ?? null ) ? $message['params'] : array();

		switch ( $message['method'] ) {
			case 'initialize':
				$asked = (string) ( $params['protocolVersion'] ?? '' );
				return self::result(
					$id,
					array(
						'protocolVersion' => in_array( $asked, self::PROTOCOLS, true ) ? $asked : self::PROTOCOLS[0],
						'capabilities'    => array( 'tools' => array( 'listChanged' => false ) ),
						'serverInfo'      => array(
							'name'    => 'DigiCommerce',
							'title'   => 'DigiCommerce for ' . wp_specialchars_decode( (string) get_bloginfo( 'name' ), ENT_QUOTES ),
							'version' => DIGICOMMERCE_VERSION,
						),
						'instructions'    => 'DigiCommerce runs this WordPress store of digital products. Call get_store_overview first. Reading is always allowed; product changes, order changes and refunds work only when the shop admin turned them on, and refunds have a daily limit.',
					)
				);
			case 'ping':
				return self::result( $id, new stdClass() );
			case 'tools/list':
				return self::result( $id, array( 'tools' => DigiCommerce_MCP_Tools::listed() ) );
			case 'tools/call':
				if ( ! is_string( $params['name'] ?? null ) ) {
					return self::error( $id, -32602, 'Missing tool name' );
				}
				return self::result( $id, DigiCommerce_MCP_Tools::call( $params['name'], is_array( $params['arguments'] ?? null ) ? $params['arguments'] : array() ) );
		}

		return self::error( $id, -32601, 'Method not found' );
	}

	/**
	 * Registers the ability category, for sites with the WordPress Abilities API.
	 */
	public static function ability_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return;
		}
		wp_register_ability_category(
			'digicommerce',
			array(
				'label'       => __( 'DigiCommerce', 'digicommerce' ),
				'description' => __( 'Products, orders, customers and sales of the store.', 'digicommerce' ),
			)
		);
	}

	/**
	 * Registers one ability per tool, so the official MCP Adapter shows the same tools. Nothing depends on it.
	 */
	public static function abilities() {
		if ( ! function_exists( 'wp_register_ability' ) ) {
			return;
		}
		foreach ( DigiCommerce_MCP_Tools::all() as $name => $tool ) {
			wp_register_ability(
				'digicommerce/' . str_replace( '_', '-', $name ),
				array(
					'label'               => $tool['title'],
					'description'         => $tool['description'],
					'category'            => 'digicommerce',
					'input_schema'        => $tool['input'],
					'execute_callback'    => static function ( $input = array() ) use ( $tool ) {
						return call_user_func( $tool['callback'], is_array( $input ) ? $input : array() );
					},
					'permission_callback' => static function () use ( $tool ) {
						return DigiCommerce()->get_option( 'mcp_enabled' ) && DigiCommerce_MCP_Tools::allowed( $tool );
					},
					'meta'                => array(
						'annotations' => array(
							'readonly'    => empty( $tool['write'] ),
							'destructive' => 'mcp_refunds' === ( $tool['write'] ?? '' ),
							'idempotent'  => empty( $tool['write'] ),
						),
						'mcp'         => array( 'public' => true ),
					),
				)
			);
		}
	}

	/**
	 * Encrypts a secret with a key drawn from this site's salts.
	 *
	 * @param string $secret Secret.
	 * @return string
	 */
	public static function seal( $secret ) {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return base64_encode( $nonce . sodium_crypto_secretbox( $secret, $nonce, self::sealing_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Binary to text.
	}

	/**
	 * Decrypts what seal() made, or returns an empty string.
	 *
	 * @param string $sealed Encrypted secret.
	 * @return string
	 */
	public static function unseal( $sealed ) {
		$raw = base64_decode( (string) $sealed, true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Text to binary.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return '';
		}
		$secret = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::sealing_key() );
		return false === $secret ? '' : $secret;
	}

	/**
	 * Key of seal(), never stored.
	 *
	 * @return string
	 */
	private static function sealing_key() {
		return sodium_crypto_generichash( wp_salt( 'auth' ) . '|digicommerce_mcp', '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}

	/**
	 * Creates the application password AI apps sign in with, turns MCP on, and shows the ready to copy settings once.
	 */
	public static function connect() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'digicommerce' ), 403 );
		}
		check_admin_referer( 'digicommerce_mcp_connect' );

		$user = wp_get_current_user();
		$back = admin_url( 'admin.php?page=digicommerce-settings&tab=ai' );
		if ( ! wp_is_application_passwords_available_for_user( $user ) ) {
			wp_safe_redirect( add_query_arg( 'mcp', 'unavailable', $back ) );
			exit;
		}

		// One password for AI apps: a new one replaces the old one.
		foreach ( WP_Application_Passwords::get_user_application_passwords( $user->ID ) as $item ) {
			if ( 'DigiCommerce MCP' === $item['name'] ) {
				WP_Application_Passwords::delete_application_password( $user->ID, $item['uuid'] );
			}
		}
		$created = WP_Application_Passwords::create_new_application_password( $user->ID, array( 'name' => 'DigiCommerce MCP' ) );
		if ( is_wp_error( $created ) ) {
			wp_safe_redirect( add_query_arg( 'mcp', 'failed', $back ) );
			exit;
		}

		DigiCommerce()->set_options( array( 'mcp_enabled' => true ) );

		// Shown once, to this admin only, then gone.
		// Kept encrypted for the two minutes the settings page needs to show it once, so a database copy never holds it readable.
		set_transient( 'digicommerce_mcp_shown_' . $user->ID, self::seal( 'Basic ' . base64_encode( $user->user_login . ':' . $created[0] ) ), 2 * MINUTE_IN_SECONDS ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- HTTP Basic authentication value.
		wp_safe_redirect( add_query_arg( 'mcp', 'created', $back ) );
		exit;
	}

	/**
	 * JSON-RPC result.
	 *
	 * @param mixed $id Request ID.
	 * @param mixed $result Result.
	 * @return WP_REST_Response
	 */
	private static function result( $id, $result ) {
		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			),
			200
		);
	}

	/**
	 * JSON-RPC error.
	 *
	 * @param mixed  $id Request ID.
	 * @param int    $code Error code.
	 * @param string $message Message.
	 * @return WP_REST_Response
	 */
	private static function error( $id, $code, $message ) {
		return new WP_REST_Response(
			array(
				'jsonrpc' => '2.0',
				'id'      => $id,
				'error'   => array(
					'code'    => $code,
					'message' => $message,
				),
			),
			200
		);
	}
}

DigiCommerce_MCP_Server::init();
