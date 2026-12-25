<?php
defined( 'ABSPATH' ) || exit;

/**
 * DigiCommerce Files Handler
 *
 * Handles secure file uploads, downloads, and management for digital products
 */
class DigiCommerce_Files {

	/**
	 * Full downloads a link sent by email serves before the buyer signs in to the account instead.
	 */
	const EMAIL_LINK_USES = 5;

	/**
	 * Singleton instance
	 *
	 * @var DigiCommerce_Files
	 */
	private static $instance = null;

	/**
	 * Upload directory path
	 *
	 * @var string
	 */
	private $upload_dir;

	/**
	 * Token expiry time in seconds
	 *
	 * @var int
	 */
	private $token_expiry = 7200; // 2 hours for regular downloads

	/**
	 * Chunk size for file streaming
	 *
	 * @var int
	 */
	private $chunk_size = 1024 * 1024; // 1MB chunks for better memory management

	/**
	 * Cache group for file-related data
	 *
	 * @var string
	 */
	private $cache_group = 'digicommerce_files';

	/**
	 * Product file cache
	 *
	 * @var array
	 */
	private static $product_file_cache = array();

	/**
	 * S3 handler instance
	 *
	 * @var DigiCommerce_Pro_S3
	 */
	private $s3;

	/**
	 * Pro status
	 *
	 * @var bool
	 */
	private $pro;

	/**
	 * Constructor
	 */
	private function __construct() {
		$wp_upload_dir    = wp_upload_dir();
		$this->upload_dir = trailingslashit( $wp_upload_dir['basedir'] ) . 'digicommerce-files';

		add_action( 'init', array( $this, 'register_download_endpoint' ), 1 );
		add_filter( 'query_vars', array( $this, 'add_query_vars' ) );

		// Register hooks with appropriate priority
		add_action( 'wp_ajax_digicommerce_download_token', array( $this, 'download_token' ) );
		add_action( 'wp_ajax_nopriv_digicommerce_download_token', array( $this, 'download_token' ) );
		add_action( 'template_redirect', array( $this, 'handle_download_request' ), 1 );
		add_action( 'wp_ajax_digicommerce_upload_file', array( $this, 'handle_upload_ajax' ) );
		add_filter( 'digicommerce_before_remove_file', array( $this, 'delete_physical_file' ), 10, 2 );

		// Initialize object cache group
		wp_cache_add_non_persistent_groups( $this->cache_group );

		// Wait for plugins_loaded to initialize S3 and directory
		add_action( 'plugins_loaded', array( $this, 'init_s3' ), 20 );
	}

	/**
	 * Get an instance of this class
	 *
	 * @return DigiCommerce_Files
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Initialize S3 handler and directory after all plugins are loaded
	 */
	public function init_s3() {
		// Initialize pro status
		$this->pro = class_exists( 'DigiCommerce_Pro' );
		if ( $this->pro && class_exists( 'DigiCommerce_Pro_S3' ) ) {
			$this->s3 = DigiCommerce_Pro_S3::instance();
		}

		if ( ! $this->pro || ( $this->s3 && ! DigiCommerce()->get_option( 'enable_s3' ) ) ) {
			$this->initialize_directory();
		}
	}

	/**
	 * Check if S3 is enabled and available
	 */
	public function is_s3_enabled() {
		return $this->pro && $this->s3 && DigiCommerce()->get_option( 'enable_s3' );
	}

	/**
	 * Whether a file lives on S3: its own flag when it has one, the S3 setting for files saved before the flag existed.
	 *
	 * @param array $file_info File.
	 * @return bool
	 */
	private function stored_on_s3( $file_info ) {
		$on_s3 = array_key_exists( 's3', $file_info ) ? ! empty( $file_info['s3'] ) : true;
		return $on_s3 && $this->is_s3_enabled();
	}

	/**
	 * Get S3 instance
	 */
	public function get_s3_instance() {
		return $this->s3;
	}

	/**
	 * Get upload directory path
	 */
	public function get_upload_dir() {
		return $this->upload_dir;
	}

	/**
	 * Register the download endpoint
	 */
	public function register_download_endpoint() {
		add_rewrite_rule(
			'^download/([a-f0-9]{64})/?$',
			'index.php?digicommerce_download=$matches[1]',
			'top'
		);

		// Flushed once, and once more for the narrower rule of 1.2.0, so /download/ pages of the site work again.
		if ( '1.2.0' !== get_option( 'digicommerce_rewrite_rules_flushed' ) ) {
			flush_rewrite_rules( false );
			update_option( 'digicommerce_rewrite_rules_flushed', '1.2.0' );
		}
	}

	/**
	 * Add custom query vars
	 *
	 * @param array $vars Query vars.
	 */
	public function add_query_vars( $vars ) {
		$vars[] = 'digicommerce_download';
		return $vars;
	}

	/**
	 * Initialize directory structure and protection files
	 */
	private function initialize_directory() {
		// Create main directory if it doesn't exist
		if ( ! file_exists( $this->upload_dir ) ) {
			wp_mkdir_p( $this->upload_dir );
		}

		// Create .htaccess file
		$htaccess_path = $this->upload_dir . '/.htaccess';
		if ( ! file_exists( $htaccess_path ) ) {
			$htaccess_content = '# Deny access to all files
<FilesMatch ".*">
    Order Deny,Allow
    Deny from all
</FilesMatch>

# Prevent directory listing
Options -Indexes

# Deny access to specific file types
<FilesMatch "\.(php|php\.|php3|php4|php5|phtml|pl|py|jsp|asp|htm|html|shtml|sh|cgi)$">
    Order Deny,Allow
    Deny from all
</FilesMatch>

# Additional security headers
<IfModule mod_headers.c>
    Header set X-Content-Type-Options "nosniff"
    Header set X-Frame-Options "DENY"
    Header set X-XSS-Protection "1; mode=block"
</IfModule>';

			file_put_contents( $htaccess_path, $htaccess_content ); // phpcs:ignore
		}

		// Create index.php
		$index_path = $this->upload_dir . '/index.php';
		if ( ! file_exists( $index_path ) ) {
			file_put_contents( $index_path, "<?php\n// Silence is golden." ); // phpcs:ignore
		}
	}

	/**
	 * AJAX handler for download token generation
	 */
	public function download_token() {
		check_ajax_referer( 'digicommerce_download_nonce', 'nonce' );

		$file_id     = isset( $_POST['file_id'] ) ? sanitize_text_field( $_POST['file_id'] ) : ''; // phpcs:ignore
		$order_id    = isset( $_POST['order_id'] ) ? intval( $_POST['order_id'] ) : 0;
		$order_token = isset( $_POST['order_token'] ) ? sanitize_text_field( $_POST['order_token'] ) : ''; // phpcs:ignore

		// A link is made only for the buyer of the order: the token of the thank you page, or the account that bought it.
		$orders  = DigiCommerce_Orders::instance();
		$allowed = '' !== $order_token ? $orders->verify_order_token( $order_id, $order_token ) : ( is_user_logged_in() && $orders->verify_order_access( $order_id ) );
		if ( ! $order_id || ! $allowed ) {
			wp_send_json_error( array( 'message' => esc_html__( 'Log in with the account that bought this file to download it.', 'digicommerce' ) ) );
			return;
		}

		// Generate fresh download URL with new token
		$download_url = $this->generate_secure_download_url( $file_id, $order_id, false, $order_token );

		if ( ! $download_url ) {
			wp_send_json_error(
				array(
					'message' => esc_html__( 'This file cannot be downloaded right now. Try again in a moment.', 'digicommerce' ),
				)
			);
			return;
		}

		wp_send_json_success(
			array(
				'download_url' => $download_url,
				'message'      => esc_html__( 'Download starting...', 'digicommerce' ),
			)
		);
	}

	/**
	 * Whether this request continues a download already started (a Range that does not begin at the first byte).
	 *
	 * @return bool
	 */
	private function is_continuation() {
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_RANGE'] ) ) : '';
		return (bool) preg_match( '/^bytes=\s*([0-9]+)-/', $range, $m ) && (int) $m[1] > 0;
	}

	/**
	 * Handle download requests
	 */
	public function handle_download_request() {
		if ( ! get_query_var( 'digicommerce_download' ) ) {
			return;
		}
	
		try {
			$token = get_query_var( 'digicommerce_download' );
	
			if ( ! $token ) {
				wp_die( esc_html__( 'Unable to process download request.', 'digicommerce' ) );
				return;
			}
	
			// Get and validate token data
			$token_data = get_transient( 'digicommerce_download_' . $token );
	
			if ( ! $token_data || ! is_array( $token_data ) ) {
				wp_die( esc_html__( 'Download link has expired. Please click the download button again.', 'digicommerce' ) );
				return;
			}
	
			// Check expiration
			if ( time() > $token_data['expires'] ) {
				delete_transient( 'digicommerce_download_' . $token );
				wp_die( esc_html__( 'Download link has expired. Please click the download button again.', 'digicommerce' ) );
				return;
			}
	
			// Check access based on context
			if ( ! empty( $token_data['license_key'] ) || ! empty( $token_data['is_license_download'] ) ) {
				// License update context - handle directly here
				if ( ! class_exists( 'DigiCommerce_Pro_License' ) ) {
					wp_die( esc_html__( 'License system not available.', 'digicommerce' ) );
					return;
				}
	
				$license_instance = DigiCommerce_Pro_License::instance();
				$license = $license_instance->get_license_by_key( $token_data['license_key'] );
				
				if ( ! $license || 'active' !== $license['status'] ) {
					wp_die( esc_html__( 'Invalid or inactive license.', 'digicommerce' ) );
					return;
				}
	
				// Check expiration
				if ( $license['expires_at'] && strtotime( $license['expires_at'] ) < time() ) {
					wp_die( esc_html__( 'License has expired.', 'digicommerce' ) );
					return;
				}
	
				// Get file info and serve it
				$file_info = $this->get_file_info( $token_data['file_id'] );
				if ( ! $file_info ) {
					wp_die( esc_html__( 'File not available.', 'digicommerce' ) );
					return;
				}
	
				// Handle the file download
				$log = array( $token_data['file_id'], 0, 0 );
				if ( $this->stored_on_s3( $file_info ) ) {
					$this->handle_s3_download( $file_info, $token_data, $log );
				} else {
					$this->handle_local_download( $file_info, $token_data, $log );
				}
				exit;
			} elseif ( ! empty( $token_data['order_token'] ) ) {
				// Thank you page context
				if ( ! DigiCommerce_Orders::instance()->verify_order_token( $token_data['order_id'], $token_data['order_token'] ) ) {
					wp_die( esc_html__( 'Invalid order access.', 'digicommerce' ) );
					return;
				}
			} elseif ( empty( $token_data['is_email'] ) ) {
				// Regular account page context
				if ( ! is_user_logged_in() || ! DigiCommerce_Orders::instance()->verify_order_access( $token_data['order_id'] ) ) {
					wp_die( esc_html__( 'Log in with the account that bought this file to download it.', 'digicommerce' ) );
					return;
				}
			}
	
			// A refund or a cancellation since the link was made closes it.
			if ( ! $this->order_allows_file( $token_data['order_id'], $token_data['file_id'] ) ) {
				delete_transient( 'digicommerce_download_' . $token );
				wp_die( esc_html__( 'This file is not available for this order anymore.', 'digicommerce' ) );
				return;
			}

			// Get file information for regular downloads
			$file_info = $this->get_file_info( $token_data['file_id'] );
	
			if ( ! $file_info ) {
				delete_transient( 'digicommerce_download_' . $token );
				wp_die( esc_html__( 'File not available. Please contact support.', 'digicommerce' ) );
				return;
			}
	
			// A link sent by email is a key anyone holding the email can use: it serves a few full downloads, then the account takes over.
			if ( ! empty( $token_data['is_email'] ) ) {
				$token_data['uses']     = (int) ( $token_data['uses'] ?? 0 ) + ( $this->is_continuation() ? 0 : 1 );
				$token_data['requests'] = (int) ( $token_data['requests'] ?? 0 ) + 1;
				if ( $token_data['uses'] > self::EMAIL_LINK_USES || $token_data['requests'] > self::EMAIL_LINK_USES * 10 ) {
					delete_transient( 'digicommerce_download_' . $token );
					wp_die( esc_html__( 'This download link was used too many times. Sign in to your account to download the file again.', 'digicommerce' ) );
					return;
				}
				set_transient( 'digicommerce_download_' . $token, $token_data, max( 60, (int) $token_data['expires'] - time() ) );
			}

			/**
			 * A local file sent in place of the stored one, such as a copy made for this buyer.
			 *
			 * @param string $path       Path of the file to send, empty to send the stored one.
			 * @param array  $file_info  File of the product.
			 * @param array  $token_data Download link, with the order and the buyer.
			 */
			$custom = (string) apply_filters( 'digicommerce_download_file_path', '', $file_info, $token_data );

			// Handle the file download based on storage type
			$log = array( $token_data['file_id'], $token_data['order_id'], $token_data['user_id'] ?? 0 );
			if ( '' !== $custom && is_readable( $custom ) ) {
				$this->handle_local_download( $file_info, $token_data, $log, $custom );
			} elseif ( $this->stored_on_s3( $file_info ) ) {
				$this->handle_s3_download( $file_info, $token_data, $log );
			} else {
				$this->handle_local_download( $file_info, $token_data, $log );
			}
	
		} catch ( Exception $e ) {
			wp_die( esc_html__( 'An error occurred. Please try again.', 'digicommerce' ) );
		}
	}

	/**
	 * Handle S3 downloads using presigned URLs
	 */
	private function handle_s3_download( $file_info, $token_data, $log = array() ) {
		try {
			// Get the base name from file info
			$stored_name = $file_info['name'] ?? $file_info['itemName'] ?? '';
			
			// Check if stored name already has the extension
			if ( ! empty( $stored_name ) ) {
				$stored_extension = pathinfo( $stored_name, PATHINFO_EXTENSION );
				$file_extension = pathinfo( $file_info['file'], PATHINFO_EXTENSION );
				
				// If stored name already has the correct extension, use it as is
				if ( $stored_extension === $file_extension ) {
					$filename = $stored_name;
				} else {
					// Otherwise, add the extension
					$filename = $stored_name . '.' . $file_extension;
				}
			} else {
				// Fallback to the actual filename
				$filename = basename( $file_info['file'] );
			}
	
			$signed_url = $this->s3->get_file_download_url( $file_info['file'], $filename );
	
			if ( ! $signed_url ) {
				throw new Exception( 'Failed to generate S3 signed URL' );
			}

			// Logged once the file is reachable, since the redirect ends the request.
			if ( $log ) {
				$this->log_download( ...$log );
			}
	
			// Redirect to the presigned URL
			wp_redirect( $signed_url ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- The signed link points to the storage host, outside this site.
			exit;
	
		} catch ( Exception $e ) {
			throw $e;
		}
	}

	/**
	 * Handle local file downloads
	 */
	private function handle_local_download( $file_info, $token_data, $log = array(), $path = '' ) {
		$file_path = '' !== $path ? $path : $this->safe_path( $file_info['file'] ?? '' );
	
		if ( ! $file_path ) {
			throw new Exception( 'Local file not found' );
		}

		// Logged once the file is found, since sending it ends the request; the next parts of a resumed download are the same download.
		if ( $log && ! $this->is_continuation() ) {
			$this->log_download( ...$log );
		}
	
		// Get the base name from file info
		$stored_name = $file_info['name'] ?? $file_info['itemName'] ?? '';
		
		// Check if stored name already has the extension
		if ( ! empty( $stored_name ) ) {
			$stored_extension = pathinfo( $stored_name, PATHINFO_EXTENSION );
			$file_extension = pathinfo( $file_info['file'], PATHINFO_EXTENSION );
			
			// If stored name already has the correct extension, use it as is
			if ( $stored_extension === $file_extension ) {
				$filename = $stored_name;
			} else {
				// Otherwise, add the extension
				$filename = $stored_name . '.' . $file_extension;
			}
		} else {
			// Fallback to the actual filename
			$filename = basename( $file_info['file'] );
		}
	
		if ( ! $this->send_file( $file_path, $filename ) ) {
			throw new Exception( 'Failed to send local file' );
		}
	
		exit;
	}

	/**
	 * Send file for download (public method for use by license class)
	 *
	 * @param string $file_path Path to the file.
	 * @param string $filename Optional filename for download.
	 * @return bool Success status.
	 */
	public function send_file( $file_path, $filename = null ) {
		if ( ! file_exists( $file_path ) ) {
			return false;
		}

		$size      = filesize( $file_path );
		$mime_type = $this->get_mime_type( $file_path );
		$filename  = $filename ?? basename( $file_path );

		// Support for range requests (resumable downloads)
		$range = isset( $_SERVER['HTTP_RANGE'] ) ? $this->get_range_header( $_SERVER['HTTP_RANGE'], $size ) : null; // phpcs:ignore

		// Clean output buffer
		while ( ob_get_level() ) {
			ob_end_clean();
		}

		if ( false === $range ) {
			status_header( 416 );
			header( 'Content-Range: bytes */' . $size );
			return true;
		}

		// Set headers
		nocache_headers();
		header( 'Content-Type: ' . $mime_type );
		header( 'Content-Disposition: attachment; filename="' . rawurlencode( $filename ) . '"' );
		header( 'Accept-Ranges: bytes' );

		if ( $range ) {
			header( 'HTTP/1.1 206 Partial Content' );
			header( 'Content-Length: ' . ( $range['end'] - $range['start'] + 1 ) );
			header( 'Content-Range: bytes ' . $range['start'] . '-' . $range['end'] . '/' . $size );
		} else {
			header( 'Content-Length: ' . $size );
		}

		// Security headers
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Frame-Options: DENY' );

		// Open file in binary mode
		$handle = fopen( $file_path, 'rb' ); // phpcs:ignore

		if ( false === $handle ) {
			return false;
		}

		// Set time limit to 0 only for the file streaming operation
		@set_time_limit( 0 ); // phpcs:ignore

		// Set initial position for range requests
		if ( $range ) {
			fseek( $handle, $range['start'] );
		}

		// Send file in chunks, only up to the end of the range asked for.
		$left = $range ? $range['end'] - $range['start'] + 1 : $size;
		while ( $left > 0 && ! feof( $handle ) ) {
			$buffer = fread( $handle, (int) min( $this->chunk_size, $left ) ); // phpcs:ignore
			$left  -= strlen( $buffer );
			echo $buffer; // phpcs:ignore
			flush();

			if ( connection_status() != CONNECTION_NORMAL ) {
				fclose( $handle ); // phpcs:ignore
				return false;
			}
		}

		fclose( $handle ); // phpcs:ignore
		return true;
	}

	/**
	 * Get file information
	 */
	public function get_file_info( $file_id ) {
		try {
			// Get product ID
			$product_id = $this->get_product_by_file_id( $file_id );

			if ( ! $product_id ) {
				return false;
			}

			// Check variations first
			$variations = get_post_meta( $product_id, 'digi_price_variations', true );
			if ( ! empty( $variations ) && is_array( $variations ) ) {
				foreach ( $variations as $variation ) {
					if ( ! empty( $variation['files'] ) && is_array( $variation['files'] ) ) {
						foreach ( $variation['files'] as $file ) {
							if ( isset( $file['id'] ) && $file['id'] === $file_id ) {
								return $file;
							}
						}
					}
				}
			}

			// Check regular files
			$files = get_post_meta( $product_id, 'digi_files', true );
			if ( ! empty( $files ) && is_array( $files ) ) {
				foreach ( $files as $file ) {
					if ( isset( $file['id'] ) && $file['id'] === $file_id ) {
						return $file;
					}
				}
			}

			return false;

		} catch ( Exception $e ) {
			return false;
		}
	}

	/**
	 * Handle AJAX file upload with improved S3 integration
	 */
	public function handle_upload_ajax() {
		if ( ! $this->is_s3_enabled() ) {
			$this->initialize_directory();
		}

		check_ajax_referer( 'digicommerce_upload', 'upload_nonce' );

		if ( ! current_user_can( 'edit_posts' ) || ! current_user_can( 'upload_files' ) ) {
			wp_send_json_error(
				array(
					'message' => esc_html__( 'Permission denied', 'digicommerce' ),
				)
			);
		}

		if ( ! isset( $_FILES['file'] ) ) {
			wp_send_json_error(
				array(
					'message' => esc_html__( 'No file uploaded', 'digicommerce' ),
				)
			);
		}

		$result = $this->handle_upload( $_FILES['file'] ); // phpcs:ignore

		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
				)
			);
		}

		wp_send_json_success( $result );
	}

	/**
	 * Handle file upload with improved S3 support
	 */
	public function handle_upload( $file ) {
		if ( ! isset( $file['tmp_name'] ) || UPLOAD_ERR_OK !== $file['error'] ) {
			return new WP_Error( 'upload_error', esc_html__( 'File upload failed', 'digicommerce' ) );
		}

		// Basic security checks
		$allowed_types = array(
			'pdf', 'doc', 'docx', 'xls', 'xlsx', 'txt', 'zip', 'rar', '7z',
			'jpg', 'jpeg', 'png', 'gif', 'svg', 'mp4', 'mp3', 'wav',
		);

		$file_ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( ! in_array( $file_ext, $allowed_types ) ) {
			return new WP_Error( 'invalid_type', esc_html__( 'Invalid file type', 'digicommerce' ) );
		}

		// Generate unique ID and filename, unique in its month folder so two products never share a file.
		$file_id  = wp_generate_uuid4();
		$year     = current_time( 'Y' );
		$month    = current_time( 'm' );
		$filename = sanitize_file_name( $file['name'] );
		$filename = $this->is_s3_enabled() ? substr( $file_id, 0, 8 ) . '-' . $filename : wp_unique_filename( trailingslashit( $this->upload_dir ) . $year . '/' . $month, $filename );

		$relative_path = 'digicommerce/' . $year . '/' . $month . '/' . $filename;

		// If S3 is enabled, upload directly to S3
		if ( $this->is_s3_enabled() ) {
			return $this->handle_s3_upload( $file, $file_id, $relative_path );
		} else {
			return $this->handle_local_upload( $file, $file_id, $relative_path );
		}
	}

	/**
	 * Handle S3 upload
	 */
	private function handle_s3_upload( $file, $file_id, $s3_key ) {
		try {
			// Upload directly to S3
			$s3_url = $this->s3->upload_file( $file['tmp_name'], $s3_key );

			if ( ! $s3_url ) {
				return new WP_Error( 's3_upload_error', __( 'Failed to upload file to S3', 'digicommerce' ) );
			}

			return array(
				'id'   => $file_id,
				'name' => $file['name'],
				'file' => $s3_key, // Store S3 key, not local path
				'type' => $file['type'],
				'size' => $file['size'],
				's3'   => true,
			);

		} catch ( Exception $e ) {
			return new WP_Error( 's3_upload_error', __( 'Failed to upload file to S3', 'digicommerce' ) );
		}
	}

	/**
	 * Handle local upload
	 */
	private function handle_local_upload( $file, $file_id, $relative_path ) {
		// Create year/month directories if they don't exist
		$year_dir  = $this->upload_dir . '/' . current_time( 'Y' );
		$month_dir = $year_dir . '/' . current_time( 'm' );

		if ( ! file_exists( $year_dir ) ) {
			wp_mkdir_p( $year_dir );
		}
		if ( ! file_exists( $month_dir ) ) {
			wp_mkdir_p( $month_dir );
		}

		// The types a product may ship, SVG included, for this upload only.
		$upload_overrides = array(
			'test_form' => false,
			'mimes'     => array_merge( get_allowed_mime_types(), array( 'svg' => 'image/svg+xml' ) ),
		);
		$moved_file       = wp_handle_upload( $file, $upload_overrides );

		if ( ! $moved_file || isset( $moved_file['error'] ) ) {
			return new WP_Error( 'move_error', $moved_file['error'] ?? __( 'Failed to move uploaded file', 'digicommerce' ) );
		}

		// Copy to our directory structure
		$final_path = trailingslashit( $this->upload_dir ) . ltrim( str_replace( 'digicommerce/', '', $relative_path ), '/' );
		if ( ! copy( $moved_file['file'], $final_path ) ) {
			@unlink( $moved_file['file'] ); // phpcs:ignore
			return new WP_Error( 'copy_error', __( 'Failed to copy file to final location', 'digicommerce' ) );
		}

		// Clean up temporary file
		@unlink( $moved_file['file'] ); // phpcs:ignore

		return array(
			'id'   => $file_id,
			'name' => $file['name'],
			'file' => ltrim( str_replace( 'digicommerce/', '', $relative_path ), '/' ),
			'type' => $file['type'],
			'size' => $file['size'],
			's3'   => false,
		);
	}

	/**
	 * Full path of a stored file, only when it is a real file inside the DigiCommerce files folder.
	 *
	 * @param string $name Path stored for the file, relative to the folder.
	 * @return string|false
	 */
	private function safe_path( $name ) {
		$this->initialize_directory();
		$name = wp_normalize_path( (string) $name );
		// Two dots are refused only as a folder step: a name like theme..v2.zip is a file.
		if ( '' === $name || preg_match( '#(^|/)\.\.(/|$)#', $name ) || 0 === strpos( $name, '/' ) || preg_match( '#^[a-z]+:#i', $name ) ) {
			return false;
		}
		$real   = realpath( trailingslashit( $this->upload_dir ) . $name );
		$folder = realpath( $this->upload_dir );
		if ( false === $real || false === $folder || 0 !== strpos( wp_normalize_path( $real ), trailingslashit( wp_normalize_path( $folder ) ) ) || ! is_file( $real ) ) {
			return false;
		}
		return $real;
	}

	/**
	 * Whether an order may download a file: the order is paid and one of its products, options or bundled products holds the file.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $file_id  File ID.
	 * @return bool
	 */
	public function order_allows_file( $order_id, $file_id ) {
		$order = $order_id ? DigiCommerce_Orders::instance()->get_order( (int) $order_id ) : false;
		if ( ! $order || ! in_array( $order['status'], array( 'completed', 'processing' ), true ) || '' === (string) $file_id ) {
			return false;
		}

		$ids = static function ( $files ) {
			return is_array( $files ) ? array_map( 'strval', wp_list_pluck( array_filter( $files, 'is_array' ), 'id' ) ) : array();
		};
		foreach ( (array) $order['items'] as $item ) {
			$product_id = (int) $item['product_id'];
			$allowed    = $ids( get_post_meta( $product_id, 'digi_files', true ) );
			// The price bought, by its ID so a renamed price keeps its files, by its name for older orders.
			$variation = DigiCommerce_Orders::instance()->item_price( $item );
			if ( $variation ) {
				$allowed = array_merge( $allowed, $ids( $variation['files'] ?? array() ) );
			}
			foreach ( array_filter( (array) get_post_meta( $product_id, 'digi_bundle_products', true ) ) as $bundled ) {
				$allowed = array_merge( $allowed, $ids( get_post_meta( (int) $bundled, 'digi_files', true ) ) );
			}

			/**
			 * Files an order item may download.
			 *
			 * @param string[] $allowed File IDs.
			 * @param array    $item    Order item.
			 * @param array    $order   Order.
			 */
			$allowed = (array) apply_filters( 'digicommerce_order_item_files', $allowed, $item, $order );
			if ( in_array( (string) $file_id, $allowed, true ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Generate secure download URL with context-aware expiration
	 */
	public function generate_secure_download_url( $file_id, $order_id, $is_email = false, $order_token = null, $license_key = null ) {
		// An order only opens the files it bought, while it is paid.
		if ( ! $license_key && ! $this->order_allows_file( $order_id, $file_id ) ) {
			return false;
		}

		// Generate token
		$token = bin2hex( random_bytes( 32 ) );

		// License updates last a day, links in emails a week, buttons on the site two hours.
		$expiry = $license_key ? DAY_IN_SECONDS : ( $is_email ? WEEK_IN_SECONDS : $this->token_expiry );

		// Prepare token data
		$token_data = array(
			'file_id'     => $file_id,
			'order_id'    => $order_id,
			'user_id'     => get_current_user_id(),
			'expires'     => time() + $expiry,
			'is_email'    => $is_email,
			'order_token' => $order_token,
			'license_key' => $license_key,
		);

		// Store token
		set_transient( 'digicommerce_download_' . $token, $token_data, $expiry );

		return home_url( "download/{$token}" );
	}

	/**
	 * Delete physical file with improved S3 support
	 */
	public function delete_physical_file( $result, $file ) {
		// A file on S3 is deleted there, a local one from the folder.
		if ( $this->stored_on_s3( (array) $file ) ) {
			try {
				if ( ! isset( $file['file'] ) ) {
					return false;
				}

				$s3_deleted = $this->s3->delete_file( $file['file'] );
				if ( $s3_deleted ) {
					// Clear related caches
					$this->clear_file_caches( $file['id'] );
					return true;
				}
				return false;
			} catch ( Exception $e ) {
				return false;
			}
		}

		// If S3 is not enabled, handle local file deletion
		$this->initialize_directory();

		if ( empty( $file['file'] ) ) {
			return false;
		}

		$file_path = $this->safe_path( $file['file'] );

		if ( $file_path ) {
			$deleted = @unlink( $file_path ); // phpcs:ignore

			if ( $deleted ) {
				// Clear related caches
				$this->clear_file_caches( $file['id'] );

				// Clean up empty directories
				$this->cleanup_empty_directories( dirname( $file_path ) );

				return true;
			}
		}

		return false;
	}

	/**
	 * Clean up empty directories
	 */
	private function cleanup_empty_directories( $dir ) {
		if ( ! is_dir( $dir ) || $dir === $this->upload_dir ) {
			return false;
		}

		$files = array_diff( scandir( $dir ), array( '.', '..' ) );
		if ( empty( $files ) ) {
			@rmdir( $dir ); // phpcs:ignore
			// Recursively clean parent directories
			$this->cleanup_empty_directories( dirname( $dir ) );
			return true;
		}
		return false;
	}

	/**
	 * Parse range header
	 */
	private function get_range_header( $range_header, $file_size ) {
		$range       = array();
		$range_parts = explode( '=', $range_header );

		if ( count( $range_parts ) == 2 ) {
			$range_values = explode( '-', $range_parts[1] );

			if ( count( $range_values ) == 2 ) {
				$range['start'] = '' === trim( $range_values[0] ) ? 0 : intval( $range_values[0] );
				// An end past the file means the end of the file.
				$range['end'] = '' === trim( $range_values[1] ) ? ( $file_size - 1 ) : min( intval( $range_values[1] ), $file_size - 1 );

				// A range the file cannot serve is refused, never answered with the whole file.
				if ( $range['start'] < 0 || $range['start'] >= $file_size || $range['start'] > $range['end'] ) {
					return false;
				}

				return $range;
			}
		}

		return null;
	}

	/**
	 * Cached mime type detection
	 */
	private function get_mime_type( $file_path ) {
		$cache_key = 'mime_' . md5( $file_path );

		$mime_type = wp_cache_get( $cache_key, $this->cache_group );
		if ( false === $mime_type ) {
			$mime_type = mime_content_type( $file_path );
			if ( ! $mime_type ) {
				$mime_type = 'application/octet-stream';
			}
			wp_cache_set( $cache_key, $mime_type, $this->cache_group, 3600 );
		}

		return $mime_type;
	}

	/**
	 * Get product by file ID with caching
	 */
	private function get_product_by_file_id( $file_id ) {
		global $wpdb;

		$cache_key = 'product_' . $file_id;

		// Check cache first
		$product_id = wp_cache_get( $cache_key, $this->cache_group );
		if ( false !== $product_id ) {
			return $product_id;
		}

		// Check both regular files and variation files
		$product_id = $wpdb->get_var( // phpcs:ignore
			$wpdb->prepare(
				"SELECT post_id 
				FROM {$wpdb->postmeta} 
				WHERE (meta_key = 'digi_files' OR meta_key = 'digi_price_variations')
				AND meta_value LIKE %s 
				LIMIT 1",
				'%' . $wpdb->esc_like( $file_id ) . '%'
			)
		);

		if ( $product_id ) {
			wp_cache_set( $cache_key, $product_id, $this->cache_group, 3600 );
		}

		return $product_id;
	}

	/**
	 * Log download attempt
	 */
	private function log_download( $file_id, $order_id, $user_id ) {
		$log = array(
			'file_id'    => $file_id,
			'order_id'   => $order_id,
			'user_id'    => $user_id,
			'ip'         => $this->get_client_ip(),
			'date'       => current_time( 'mysql' ),
			'user_agent' => isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '',
		);

		// Rate limiting check
		$rate_limit_key = 'digicommerce_download_rate_' . $user_id . '_' . $file_id;
		$download_count = get_transient( $rate_limit_key );

		if ( false === $download_count ) {
			set_transient( $rate_limit_key, 1, HOUR_IN_SECONDS );
		} else {
			set_transient( $rate_limit_key, $download_count + 1, HOUR_IN_SECONDS );
		}

		// One row per download in the order meta, so nothing is read or rewritten and the log serves as evidence later.
		if ( $order_id ) {
			global $wpdb;
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prefix . 'digicommerce_order_meta',
				array(
					'order_id'   => (int) $order_id,
					'meta_key'   => '_download', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value' => wp_json_encode( $log ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				),
				array( '%d', '%s', '%s' )
			);
		}

		// Track total downloads
		$this->increment_download_count( $file_id );
	}

	/**
	 * Increment download count with caching
	 */
	private function increment_download_count( $file_id ) {
		$cache_key = 'download_count_' . $file_id;
		$count     = wp_cache_get( $cache_key, $this->cache_group );

		if ( false === $count ) {
			$count = get_option( 'digicommerce_download_count_' . $file_id, 0 );
		}

		++$count;
		wp_cache_set( $cache_key, $count, $this->cache_group, 3600 );
		update_option( 'digicommerce_download_count_' . $file_id, $count, false );
	}

	/**
	 * Downloads of an order, newest first: file, time, address and browser of each.
	 *
	 * @param int $order_id Order ID.
	 * @return array[]
	 */
	public function get_download_log( $order_id ) {
		global $wpdb;
		$rows = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}digicommerce_order_meta WHERE order_id = %d AND meta_key = '_download' ORDER BY id DESC LIMIT 500", $order_id )
		);
		return array_values( array_filter( array_map( static fn( $row ) => json_decode( $row, true ), $rows ) ) );
	}

	/**
	 * Address of the visitor, read the same safe way as for logins, so download logs cannot be faked.
	 */
	private function get_client_ip() {
		$ip = DigiCommerce_Security::instance()->get_client_ip();
		return $ip ? $ip : '0.0.0.0';
	}

	/**
	 * Clear all caches related to a file
	 */
	private function clear_file_caches( $file_id ) {
		wp_cache_delete( 'product_' . $file_id, $this->cache_group );
		wp_cache_delete( 'download_count_' . $file_id, $this->cache_group );
		unset( self::$product_file_cache[ 'file_path_' . $file_id ] );
	}


	/**
	 * Function to manually flush rewrite rules
	 */
	public function flush_rewrite_rules() {
		$this->register_download_endpoint();
		flush_rewrite_rules( false );
		update_option( 'digicommerce_rewrite_rules_flushed', true );
	}
}
DigiCommerce_Files::instance();