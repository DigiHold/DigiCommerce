<?php
/**
 * DigiCommerce Product Metaboxes for Classic Editor - Core Version
 *
 * @package DigiCommerce
 * @since 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * DigiCommerce_Product_Metaboxes class
 *
 * Handles metaboxes for classic editor with hooks for Pro extensions
 */
class DigiCommerce_Product_Metaboxes {

	/**
	 * Instance of this class.
	 *
	 * @var object
	 */
	private static $instance = null;

	/**
	 * Get instance of the class
	 *
	 * @return DigiCommerce_Product_Metaboxes
	 */
	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Constructor
	 */
	public function __construct() {
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_meta_boxes' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_kit' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Small icons of the editors, inline SVG with a 1.6 stroke.
	 *
	 * @param string $name  Icon name: plus, pen, x, next, back, grip.
	 * @param string $class Class of the svg element.
	 * @return string SVG markup.
	 */
	public static function icon( $name, $class = '' ) {
		$paths = array(
			'plus' => '<path d="M8 3v10M3 8h10" stroke-linecap="round"/>',
			'pen'  => '<path d="M3 13l1-3.5 6.5-6.5 2.5 2.5L6.5 12z" stroke-linejoin="round"/>',
			'x'    => '<path d="m4 4 8 8M12 4l-8 8" stroke-linecap="round"/>',
			'next' => '<path d="m6 4 4 4-4 4" stroke-linecap="round" stroke-linejoin="round"/>',
			'back' => '<path d="m10 4-4 4 4 4" stroke-linecap="round" stroke-linejoin="round"/>',
		);

		if ( 'grip' === $name ) {
			return '<svg viewBox="0 0 14 14" fill="currentColor" aria-hidden="true" focusable="false"><circle cx="5" cy="3" r="1.2"/><circle cx="9" cy="3" r="1.2"/><circle cx="5" cy="7" r="1.2"/><circle cx="9" cy="7" r="1.2"/><circle cx="5" cy="11" r="1.2"/><circle cx="9" cy="11" r="1.2"/></svg>';
		}

		if ( ! isset( $paths[ $name ] ) ) {
			return '';
		}

		$class_attr = $class ? ' class="' . esc_attr( $class ) . '"' : '';

		return '<svg' . $class_attr . ' viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true" focusable="false">' . $paths[ $name ] . '</svg>';
	}

	/**
	 * Prints an icon.
	 *
	 * @param string $name  Icon name.
	 * @param string $class Class of the svg element.
	 */
	public static function the_icon( $name, $class = '' ) {
		echo self::icon( $name, $class ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed markup, the class is escaped.
	}

	/**
	 * Adds a box that shows in the classic editor only, with the look of the DigiCommerce editors.
	 *
	 * @param string   $id        Box ID.
	 * @param string   $title     Box title.
	 * @param callable $callback  Render callback.
	 * @param string   $post_type Post type.
	 * @param string   $context   normal or side.
	 * @param string   $priority  Priority.
	 */
	public static function add_box( $id, $title, $callback, $post_type, $context = 'normal', $priority = 'default' ) {
		// The block editor has its own sidebar: the box stays out of it so nothing shows twice.
		add_meta_box( $id, $title, $callback, $post_type, $context, $priority, array( '__back_compat_meta_box' => true ) );
		add_filter( "postbox_classes_{$post_type}_{$id}", array( __CLASS__, 'postbox_classes' ) );
	}

	/**
	 * Classes of our boxes: the tokens and the frame of the editors.
	 *
	 * @param array $classes Classes of the box.
	 * @return array
	 */
	public static function postbox_classes( $classes ) {
		$classes[] = 'digicommerce-editor';
		$classes[] = 'digicommerce-postbox';
		return $classes;
	}

	/**
	 * Add meta boxes for product settings
	 *
	 * @param string $post_type Current post type.
	 */
	public function add_meta_boxes( $post_type ) {
		if ( 'digi_product' !== $post_type ) {
			return;
		}

		self::add_box( 'digicommerce_pricing', __( 'Pricing', 'digicommerce' ), array( $this, 'render_pricing_metabox' ), 'digi_product', 'normal', 'high' );
		self::add_box( 'digicommerce_files', __( 'Files', 'digicommerce' ), array( $this, 'render_files_metabox' ), 'digi_product' );
		self::add_box( 'digicommerce_gallery', __( 'Gallery', 'digicommerce' ), array( $this, 'render_gallery_metabox' ), 'digi_product', 'side' );
		self::add_box( 'digicommerce_product_data', __( 'Description and features', 'digicommerce' ), array( $this, 'render_product_data_metabox' ), 'digi_product' );
		self::add_box( 'digicommerce_bundle', __( 'Bundle', 'digicommerce' ), array( $this, 'render_bundle_metabox' ), 'digi_product' );

		// Pro features - only add if Pro is active and license enabled.
		if ( $this->license_enabled() ) {
			self::add_box( 'digicommerce_upgrade_paths', __( 'Upgrade paths', 'digicommerce' ), array( $this, 'render_upgrade_paths_metabox' ), 'digi_product' );
			self::add_box( 'digicommerce_api_data', __( 'API data', 'digicommerce' ), array( $this, 'render_api_data_metabox' ), 'digi_product' );
		}
	}

	/**
	 * Whether Pro license keys are on.
	 *
	 * @return bool
	 */
	private function license_enabled() {
		return class_exists( 'DigiCommerce_Pro' ) && class_exists( 'DigiCommerce_Pro_License' ) && DigiCommerce()->get_option( 'enable_license', false );
	}

	/**
	 * Currency symbol of the shop.
	 *
	 * @return string
	 */
	public static function currency_symbol() {
		$code       = DigiCommerce()->get_option( 'currency', 'USD' );
		$currencies = DigiCommerce()->get_currencies();
		return isset( $currencies[ $code ]['symbol'] ) ? $currencies[ $code ]['symbol'] : $code;
	}

	/**
	 * Prints a money field: the currency inside, before the amount.
	 *
	 * @param array $args id, name, value, placeholder, data (attribute string already escaped).
	 */
	public static function money_field( $args ) {
		$symbol = self::currency_symbol();
		$long   = function_exists( 'mb_strlen' ) ? mb_strlen( $symbol ) > 1 : strlen( $symbol ) > 1;
		?>
		<div class="digicommerce-money<?php echo $long ? ' is-long' : ''; ?>">
			<span aria-hidden="true"><?php echo esc_html( $symbol ); ?></span>
			<input type="number" <?php echo ! empty( $args['id'] ) ? 'id="' . esc_attr( $args['id'] ) . '"' : ''; ?> name="<?php echo esc_attr( $args['name'] ); ?>" value="<?php echo esc_attr( $args['value'] ?? '' ); ?>" step="any" min="0" inputmode="decimal"<?php echo ! empty( $args['placeholder'] ) ? ' placeholder="' . esc_attr( $args['placeholder'] ) . '"' : ''; ?><?php echo ! empty( $args['data'] ) ? ' ' . $args['data'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes built and escaped by the caller. ?> />
		</div>
		<?php
	}

	/**
	 * Prints our switch.
	 *
	 * @param array $args id, name, checked, value, hidden (value posted when off, or null), control (data-dc-control key), data.
	 */
	public static function switch_field( $args ) {
		if ( isset( $args['hidden'] ) && null !== $args['hidden'] ) {
			echo '<input type="hidden" name="' . esc_attr( $args['name'] ) . '" value="' . esc_attr( $args['hidden'] ) . '" />';
		}
		?>
		<span class="digicommerce-toggle-switch">
			<input type="checkbox" <?php echo ! empty( $args['id'] ) ? 'id="' . esc_attr( $args['id'] ) . '"' : ''; ?> name="<?php echo esc_attr( $args['name'] ); ?>" value="<?php echo esc_attr( $args['value'] ?? '1' ); ?>" <?php checked( ! empty( $args['checked'] ) ); ?><?php echo ! empty( $args['control'] ) ? ' data-dc-control="' . esc_attr( $args['control'] ) . '"' : ''; ?><?php echo ! empty( $args['data'] ) ? ' ' . $args['data'] : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Attributes built and escaped by the caller. ?> />
			<span class="digicommerce-toggle-slider"></span>
		</span>
		<?php
	}

	/**
	 * Checkout address of a product or one of its prices.
	 *
	 * @param int      $post_id Product ID.
	 * @param int|null $number  Position of the price, from 1.
	 * @return string Empty without a checkout page.
	 */
	private function purchase_url( $post_id, $number = null ) {
		$checkout = get_permalink( DigiCommerce()->get_option( 'checkout_page_id', '' ) );
		if ( ! $checkout ) {
			return '';
		}
		$args = array( 'id' => $post_id );
		if ( null !== $number ) {
			$args['variation'] = $number;
		}
		return add_query_arg( $args, $checkout );
	}

	/**
	 * Prints the direct purchase link of a product or of one price.
	 *
	 * @param string $url    Link.
	 * @param string $id     ID of the output.
	 * @param bool   $is_var Whether the link belongs to one price.
	 */
	private function render_purchase_link( $url, $id, $is_var = false ) {
		if ( ! $url ) {
			return;
		}
		?>
		<div class="digicommerce-group">
			<div class="digicommerce-field">
				<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Direct purchase link', 'digicommerce' ); ?></label>
				<div class="digicommerce-joined-field">
					<output id="<?php echo esc_attr( $id ); ?>" title="<?php echo esc_attr( $url ); ?>"<?php echo $is_var ? ' data-dc-price-link' : ''; ?>><?php echo esc_html( $url ); ?></output>
					<button type="button" data-dc-copy><?php esc_html_e( 'Copy', 'digicommerce' ); ?></button>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Render pricing metabox with hooks for Pro features
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_pricing_metabox( $post ) {
		wp_nonce_field( 'digicommerce_product_metabox', 'digicommerce_product_nonce' );

		$price_mode       = get_post_meta( $post->ID, 'digi_price_mode', true ) ?: 'single';
		$price            = get_post_meta( $post->ID, 'digi_price', true ) ?: 0;
		$sale_price       = get_post_meta( $post->ID, 'digi_sale_price', true ) ?: '';
		$price_variations = get_post_meta( $post->ID, 'digi_price_variations', true ) ?: array();
		$pwyw             = (bool) get_post_meta( $post->ID, 'digi_pwyw', true );
		?>
		<div class="digicommerce-editor digicommerce-box">
			<input type="hidden" name="digicommerce_sent_lists[]" value="variations" />
			<div class="digicommerce-stack">
				<div class="digicommerce-button-group" role="radiogroup" aria-label="<?php esc_attr_e( 'Pricing', 'digicommerce' ); ?>" data-dc-control="price-mode">
					<label><input type="radio" name="digi_price_mode" value="single" <?php checked( 'variations' !== $price_mode ); ?> /><span><?php esc_html_e( 'One price', 'digicommerce' ); ?></span></label>
					<label><input type="radio" name="digi_price_mode" value="variations" <?php checked( 'variations', $price_mode ); ?> /><span><?php esc_html_e( 'Several prices', 'digicommerce' ); ?></span></label>
				</div>

				<div data-dc-show="price-mode:single"<?php echo 'variations' === $price_mode ? ' hidden' : ''; ?>>
					<div class="digicommerce-group">
						<div class="digicommerce-pair">
							<div class="digicommerce-field">
								<label for="digi_price"><?php esc_html_e( 'Price', 'digicommerce' ); ?></label>
								<?php
								self::money_field(
									array(
										'id'    => 'digi_price',
										'name'  => 'digi_price',
										'value' => $price,
									)
								);
								?>
							</div>
							<div class="digicommerce-field">
								<label for="digi_sale_price"><?php esc_html_e( 'Sale price', 'digicommerce' ); ?></label>
								<?php
								self::money_field(
									array(
										'id'          => 'digi_sale_price',
										'name'        => 'digi_sale_price',
										'value'       => $sale_price,
										'placeholder' => _x( 'None', 'sale price', 'digicommerce' ),
									)
								);
								?>
							</div>
						</div>
					</div>

					<div class="digicommerce-group">
						<div class="digicommerce-prop is-parent">
							<label for="digi_free_for_email"><?php esc_html_e( 'Free for an email', 'digicommerce' ); ?></label>
							<?php
							self::switch_field(
								array(
									'id'      => 'digi_free_for_email',
									'name'    => 'digi_free_for_email',
									'checked' => (bool) get_post_meta( $post->ID, 'digi_free_for_email', true ),
									'hidden'  => '0',
								)
							);
							?>
							<p class="digicommerce-help"><?php esc_html_e( 'With a price of 0, visitors type only their email and receive the download link there.', 'digicommerce' ); ?></p>
						</div>
					</div>

					<div class="digicommerce-group">
						<div class="digicommerce-prop is-parent">
							<label for="digi_pwyw"><?php esc_html_e( 'Buyers name the price', 'digicommerce' ); ?></label>
							<?php
							self::switch_field(
								array(
									'id'      => 'digi_pwyw',
									'name'    => 'digi_pwyw',
									'checked' => $pwyw,
									'hidden'  => '0',
									'control' => 'pwyw',
								)
							);
							?>
							<p class="digicommerce-help"><?php esc_html_e( 'Buyers pay what they want, never less than your minimum.', 'digicommerce' ); ?></p>
						</div>
						<div class="digicommerce-depends" data-dc-show="pwyw:on"<?php echo $pwyw ? '' : ' hidden'; ?>>
							<div class="digicommerce-prop">
								<label for="digi_pwyw_min"><?php esc_html_e( 'Minimum price', 'digicommerce' ); ?></label>
								<?php
								self::money_field(
									array(
										'id'    => 'digi_pwyw_min',
										'name'  => 'digi_pwyw_min',
										'value' => (float) get_post_meta( $post->ID, 'digi_pwyw_min', true ),
									)
								);
								?>
							</div>
							<div class="digicommerce-prop">
								<label for="digi_pwyw_suggested"><?php esc_html_e( 'Suggested price', 'digicommerce' ); ?></label>
								<?php
								self::money_field(
									array(
										'id'    => 'digi_pwyw_suggested',
										'name'  => 'digi_pwyw_suggested',
										'value' => (float) get_post_meta( $post->ID, 'digi_pwyw_suggested', true ),
									)
								);
								?>
								<p class="digicommerce-help"><?php esc_html_e( 'Filled in for the buyer, who can change it.', 'digicommerce' ); ?></p>
							</div>
						</div>
					</div>

					<?php
					/**
					 * Hook for Pro features to add single price settings
					 *
					 * @param WP_Post $post Current post object.
					 */
					do_action( 'digicommerce_single_price_settings', $post );

					$this->render_purchase_link( $this->purchase_url( $post->ID ), 'digicommerce-purchase-link' );
					?>
				</div>

				<div class="digicommerce-stack" data-dc-show="price-mode:variations"<?php echo 'variations' === $price_mode ? '' : ' hidden'; ?>>
					<p class="digicommerce-empty" data-dc-empty="prices"<?php echo empty( $price_variations ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No price yet.', 'digicommerce' ); ?></p>
					<ol class="digicommerce-prices" data-dc-list="prices" data-dc-name="variations" data-dc-sortable<?php echo empty( $price_variations ) ? ' hidden' : ''; ?>>
						<?php $this->render_price_variations( $price_variations, $post ); ?>
					</ol>
					<button type="button" class="digicommerce-add" data-dc-add="prices" data-dc-template="variation-template"><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a price', 'digicommerce' ); ?></button>
				</div>

				<div class="digicommerce-field">
					<label for="digi_sale_end"><?php esc_html_e( 'Last day of the sale', 'digicommerce' ); ?></label>
					<input type="date" id="digi_sale_end" name="digi_sale_end" value="<?php echo esc_attr( get_post_meta( $post->ID, DigiCommerce_Sale_End::KEY, true ) ); ?>" aria-describedby="digi_sale_end_help" />
					<p class="digicommerce-help" id="digi_sale_end_help"><?php esc_html_e( 'The sale price is removed at the end of that day. Leave it empty for a sale with no end.', 'digicommerce' ); ?></p>
				</div>
			</div>
		</div>

		<script type="text/template" id="variation-template">
			<?php $this->render_variation_template( $post ); ?>
		</script>
		<?php
		$this->render_file_templates();
	}

	/**
	 * Render price variations
	 *
	 * @param array   $variations Price variations.
	 * @param WP_Post $post       Current post object.
	 */
	private function render_price_variations( $variations, $post = null ) {
		if ( empty( $variations ) || ! is_array( $variations ) ) {
			return;
		}

		foreach ( array_values( $variations ) as $index => $variation ) {
			$this->render_single_variation( $variation, $index, $post );
		}
	}

	/**
	 * Render single variation with file support
	 *
	 * @param array        $variation Variation data.
	 * @param int|string   $index     Variation index, or {{INDEX}} in the template.
	 * @param WP_Post|null $post      Current post object.
	 */
	private function render_single_variation( $variation, $index, $post = null ) {
		$is_template = '{{INDEX}}' === $index;
		$key         = $is_template ? 'v{{KEY}}' : 'v' . $index;
		$name        = $variation['name'] ?? '';
		$files       = isset( $variation['files'] ) && is_array( $variation['files'] ) ? $variation['files'] : array();
		$is_default  = ! empty( $variation['isDefault'] );
		$base        = 'variations[' . $index . ']';
		$post_id     = $post ? $post->ID : 0;
		?>
		<li class="digicommerce-price" data-dc-item data-dc-scope data-dc-price>
			<button type="button" class="digicommerce-grip" aria-label="<?php esc_attr_e( 'Move this price, with the up and down arrow keys', 'digicommerce' ); ?>"><?php self::the_icon( 'grip' ); ?></button>
			<details<?php echo $is_template ? ' open' : ''; ?>>
				<summary class="digicommerce-price-line">
					<span class="digicommerce-price-name"><span data-dc-title-out data-dc-fallback="<?php esc_attr_e( 'Unnamed price', 'digicommerce' ); ?>"><?php echo esc_html( '' !== $name ? $name : __( 'Unnamed price', 'digicommerce' ) ); ?></span><span class="digicommerce-price-default" data-dc-show="default:on"<?php echo $is_default ? '' : ' hidden'; ?>><?php esc_html_e( 'Default', 'digicommerce' ); ?></span></span>
					<span class="digicommerce-price-amount" data-dc-amount></span>
					<?php self::the_icon( 'next', 'digicommerce-price-go' ); ?>
					<span class="digicommerce-price-terms" data-dc-terms></span>
				</summary>
				<div class="digicommerce-price-body">
					<input type="hidden" name="<?php echo esc_attr( $base ); ?>[id]" value="<?php echo esc_attr( $variation['id'] ?? '' ); ?>" />
					<input type="hidden" name="<?php echo esc_attr( $base ); ?>[files]" value="<?php echo esc_attr( wp_json_encode( array_values( $files ) ) ); ?>" data-dc-files-input />

					<div class="digicommerce-group">
						<div class="digicommerce-field">
							<label for="<?php echo esc_attr( $key ); ?>-name"><?php esc_html_e( 'Name', 'digicommerce' ); ?></label>
							<input type="text" id="<?php echo esc_attr( $key ); ?>-name" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( $name ); ?>" data-dc-title />
						</div>
						<div class="digicommerce-pair">
							<div class="digicommerce-field">
								<label for="<?php echo esc_attr( $key ); ?>-price"><?php esc_html_e( 'Price', 'digicommerce' ); ?></label>
								<?php
								self::money_field(
									array(
										'id'    => $key . '-price',
										'name'  => $base . '[price]',
										'value' => $variation['price'] ?? '',
										'data'  => 'data-dc-field="price"',
									)
								);
								?>
							</div>
							<div class="digicommerce-field">
								<label for="<?php echo esc_attr( $key ); ?>-sale"><?php esc_html_e( 'Sale price', 'digicommerce' ); ?></label>
								<?php
								self::money_field(
									array(
										'id'          => $key . '-sale',
										'name'        => $base . '[salePrice]',
										'value'       => $variation['salePrice'] ?? '',
										'placeholder' => _x( 'None', 'sale price', 'digicommerce' ),
										'data'        => 'data-dc-field="sale"',
									)
								);
								?>
							</div>
						</div>
					</div>

					<?php
					if ( $is_template ) {
						/**
						 * Hook for Pro features to add variation template settings
						 */
						do_action( 'digicommerce_variation_template_settings' );
					} else {
						/**
						 * Hook for Pro features to add variation settings
						 *
						 * @param array $variation Variation data.
						 * @param int   $index     Variation index.
						 */
						do_action( 'digicommerce_variation_settings', $variation, $index );
					}
					?>

					<div class="digicommerce-group">
						<div class="digicommerce-prop">
							<label for="<?php echo esc_attr( $key ); ?>-default"><?php esc_html_e( 'Selected by default', 'digicommerce' ); ?></label>
							<?php
							self::switch_field(
								array(
									'id'      => $key . '-default',
									'name'    => $base . '[isDefault]',
									'checked' => $is_default,
									'control' => 'default',
									'data'    => 'data-dc-default',
								)
							);
							?>
						</div>
					</div>

					<div class="digicommerce-group" data-dc-files="variation">
						<div class="digicommerce-prop is-parent is-alone"><span class="digicommerce-label"><?php esc_html_e( 'Files of this price', 'digicommerce' ); ?></span></div>
						<p class="digicommerce-help" data-dc-empty="price-files"<?php echo empty( $files ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No file of its own yet.', 'digicommerce' ); ?></p>
						<ul class="digicommerce-entries" data-dc-list="price-files"<?php echo empty( $files ) ? ' hidden' : ''; ?>>
							<?php
							foreach ( array_values( $files ) as $file ) {
								$this->render_file_item( $file );
							}
							?>
						</ul>
						<div class="digicommerce-editor-note" role="status" data-dc-note hidden></div>
						<button type="button" class="digicommerce-add" data-dc-upload><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a file', 'digicommerce' ); ?></button>
					</div>

					<?php
					if ( $is_template ) {
						$this->render_purchase_link( $this->purchase_url( $post_id, 1 ), $key . '-link', true );
					} else {
						$this->render_purchase_link( $this->purchase_url( $post_id, (int) $index + 1 ), $key . '-link', true );
					}
					?>

					<div class="digicommerce-group">
						<button type="button" class="digicommerce-remove" data-dc-remove><?php esc_html_e( 'Remove this price', 'digicommerce' ); ?></button>
					</div>
				</div>
			</details>
		</li>
		<?php
	}

	/**
	 * Render variation template for JavaScript with file support
	 *
	 * @param WP_Post|null $post Current post object.
	 */
	private function render_variation_template( $post = null ) {
		$this->render_single_variation( array(), '{{INDEX}}', $post );
	}

	/**
	 * Render files metabox with modern REST API integration
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_files_metabox( $post ) {
		$files = get_post_meta( $post->ID, 'digi_files', true ) ?: array();
		$files = is_array( $files ) ? array_values( $files ) : array();
		?>
		<div class="digicommerce-editor digicommerce-box" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
			<div class="digicommerce-stack" data-dc-files="product">
				<p class="digicommerce-empty" data-dc-empty="files"<?php echo empty( $files ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No file yet. Buyers download the files you add here.', 'digicommerce' ); ?></p>
				<ul class="digicommerce-entries" data-dc-list="files"<?php echo empty( $files ) ? ' hidden' : ''; ?>>
					<?php
					foreach ( $files as $file ) {
						$this->render_file_item( $file );
					}
					?>
				</ul>
				<div class="digicommerce-editor-note" role="status" data-dc-note hidden></div>
				<button type="button" class="digicommerce-add" data-dc-upload><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a file', 'digicommerce' ); ?></button>
				<input type="hidden" name="digi_files" id="digi_files" value="<?php echo esc_attr( wp_json_encode( $files ) ); ?>" data-dc-files-input />
			</div>
		</div>
		<?php
	}

	/**
	 * Render individual file item
	 *
	 * @param array $file File data.
	 */
	private function render_file_item( $file ) {
		$file     = is_array( $file ) ? $file : array();
		$name     = $file['name'] ?? '';
		$versions = isset( $file['versions'] ) && is_array( $file['versions'] ) ? $file['versions'] : array();
		$label    = '' !== $name ? $name : basename( (string) ( $file['file'] ?? '' ) );
		?>
		<li class="digicommerce-entry" data-dc-item data-dc-scope data-dc-file="<?php echo esc_attr( wp_json_encode( $file ) ); ?>">
			<details>
				<summary>
					<span class="digicommerce-row-main">
						<span class="digicommerce-row-title" data-dc-title-out data-dc-fallback="<?php esc_attr_e( 'Unnamed file', 'digicommerce' ); ?>"><?php echo esc_html( '' !== $label ? $label : __( 'Unnamed file', 'digicommerce' ) ); ?></span>
						<span class="digicommerce-row-meta" data-dc-file-meta><?php echo esc_html( $this->file_meta( $file ) ); ?></span>
					</span>
					<?php self::the_icon( 'next', 'digicommerce-entry-go' ); ?>
				</summary>
				<div class="digicommerce-entry-body">
					<?php $this->render_file_fields( $file, $versions ); ?>
				</div>
			</details>
			<button type="button" class="digicommerce-x" data-dc-remove aria-label="<?php echo esc_attr( sprintf( /* translators: %s: file name */ __( 'Remove %s and delete it from your server', 'digicommerce' ), '' !== $label ? $label : __( 'this file', 'digicommerce' ) ) ); ?>"><?php self::the_icon( 'x' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Fields of a file: names, where it is stored, its versions.
	 *
	 * @param array $file     File data.
	 * @param array $versions Versions of the file.
	 */
	private function render_file_fields( $file, $versions ) {
		$uid = empty( $file ) ? 'f{{KEY}}' : 'f' . substr( md5( wp_json_encode( $file ) . wp_rand() ), 0, 8 );
		?>
		<div class="digicommerce-group">
			<div class="digicommerce-pair">
				<div class="digicommerce-field">
					<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Name', 'digicommerce' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-name" value="<?php echo esc_attr( $file['name'] ?? '' ); ?>" data-dc-file-field="name" data-dc-title />
				</div>
				<div class="digicommerce-field">
					<label for="<?php echo esc_attr( $uid ); ?>-item"><?php esc_html_e( 'Item name', 'digicommerce' ); ?></label>
					<input type="text" id="<?php echo esc_attr( $uid ); ?>-item" value="<?php echo esc_attr( $file['itemName'] ?? '' ); ?>" data-dc-file-field="itemName" />
				</div>
			</div>
			<div class="digicommerce-field">
				<label for="<?php echo esc_attr( $uid ); ?>-path"><?php esc_html_e( 'Stored as', 'digicommerce' ); ?></label>
				<input type="text" id="<?php echo esc_attr( $uid ); ?>-path" value="<?php echo esc_attr( $file['file'] ?? '' ); ?>" readonly />
			</div>
		</div>
		<?php if ( $this->license_enabled() ) : ?>
			<div class="digicommerce-group">
				<div class="digicommerce-group-title"><?php esc_html_e( 'Versions', 'digicommerce' ); ?></div>
				<p class="digicommerce-help" data-dc-empty="versions"<?php echo empty( $versions ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No version yet. Versions feed the updates of licensed plugins.', 'digicommerce' ); ?></p>
				<ul class="digicommerce-rows" data-dc-list="versions"<?php echo empty( $versions ) ? ' hidden' : ''; ?>>
					<?php
					foreach ( array_values( $versions ) as $version ) {
						$this->render_version_row( $version );
					}
					?>
				</ul>
				<button type="button" class="digicommerce-add" data-dc-add="versions" data-dc-template="digicommerce-version-template"><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a version', 'digicommerce' ); ?></button>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * One version of a file, edited in place.
	 *
	 * @param array $version Version data, empty in the template.
	 */
	private function render_version_row( $version ) {
		$uid = empty( $version ) ? 'r{{KEY}}' : 'r' . substr( md5( wp_json_encode( $version ) . wp_rand() ), 0, 8 );
		?>
		<li class="digicommerce-row has-fields" data-dc-item data-dc-version="<?php echo esc_attr( wp_json_encode( empty( $version ) ? new stdClass() : $version ) ); ?>">
			<div class="digicommerce-row-main">
				<div class="digicommerce-row-fields">
					<div class="digicommerce-field is-short">
						<label for="<?php echo esc_attr( $uid ); ?>-v"><?php esc_html_e( 'Version', 'digicommerce' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $uid ); ?>-v" value="<?php echo esc_attr( $version['version'] ?? '' ); ?>" placeholder="1.0.0" data-dc-version-field="version" />
					</div>
					<div class="digicommerce-field">
						<label for="<?php echo esc_attr( $uid ); ?>-c"><?php esc_html_e( 'Changelog', 'digicommerce' ); ?></label>
						<textarea id="<?php echo esc_attr( $uid ); ?>-c" rows="3" placeholder="<?php esc_attr_e( 'What is new in this version', 'digicommerce' ); ?>" data-dc-version-field="changelog"><?php echo esc_textarea( $version['changelog'] ?? '' ); ?></textarea>
					</div>
				</div>
			</div>
			<button type="button" class="digicommerce-x" data-dc-remove aria-label="<?php esc_attr_e( 'Remove this version', 'digicommerce' ); ?>"><?php self::the_icon( 'x' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Templates of a new file and of a new version.
	 */
	private function render_file_templates() {
		?>
		<script type="text/template" id="digicommerce-file-template">
			<?php $this->render_file_item( array() ); ?>
		</script>
		<script type="text/template" id="digicommerce-version-template">
			<?php $this->render_version_row( array() ); ?>
		</script>
		<?php
	}

	/**
	 * Line under a file name: latest version and size.
	 *
	 * @param array $file File data.
	 * @return string
	 */
	private function file_meta( $file ) {
		$parts = array();
		if ( ! empty( $file['versions'] ) && is_array( $file['versions'] ) ) {
			// The highest version, whatever the order of the list (the newest is usually first).
			$latest = '';
			foreach ( $file['versions'] as $entry ) {
				if ( ! empty( $entry['version'] ) && ( '' === $latest || version_compare( $entry['version'], $latest, '>' ) ) ) {
					$latest = (string) $entry['version'];
				}
			}
			if ( '' !== $latest ) {
				/* translators: %s: version number */
				$parts[] = sprintf( __( 'Version %s', 'digicommerce' ), $latest );
			}
		}
		if ( ! empty( $file['size'] ) ) {
			$parts[] = $this->format_file_size( (int) $file['size'] );
		}
		return implode( ', ', $parts );
	}

	/**
	 * Format file size for display
	 *
	 * @param int $bytes File size in bytes.
	 * @return string Formatted file size.
	 */
	private function format_file_size( $bytes ) {
		if ( $bytes <= 0 ) {
			return '0 B';
		}

		$k     = 1024;
		$sizes = array( 'B', 'KB', 'MB', 'GB' );
		$i     = min( 3, (int) floor( log( $bytes ) / log( $k ) ) );

		return round( $bytes / pow( $k, $i ), 1 ) . ' ' . $sizes[ $i ];
	}

	/**
	 * Render gallery metabox
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_gallery_metabox( $post ) {
		$gallery = get_post_meta( $post->ID, 'digi_gallery', true ) ?: array();
		$gallery = is_array( $gallery ) ? $gallery : array();
		?>
		<div class="digicommerce-editor digicommerce-box">
			<div class="digicommerce-stack">
				<ul class="digicommerce-gallery" data-dc-gallery<?php echo empty( $gallery ) ? ' hidden' : ''; ?>>
					<?php $this->render_gallery_preview( $gallery ); ?>
				</ul>
				<p class="digicommerce-empty" data-dc-gallery-empty<?php echo empty( $gallery ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No image yet.', 'digicommerce' ); ?></p>
				<button type="button" class="digicommerce-add" data-dc-gallery-pick><?php self::the_icon( 'plus' ); ?><span data-dc-gallery-label><?php echo empty( $gallery ) ? esc_html__( 'Add images', 'digicommerce' ) : esc_html__( 'Add or remove images', 'digicommerce' ); ?></span></button>
				<input type="hidden" name="digi_gallery" id="digi_gallery" value="<?php echo esc_attr( wp_json_encode( $gallery ) ); ?>" />
			</div>
		</div>
		<?php
	}

	/**
	 * Render gallery preview
	 *
	 * @param array $gallery Gallery images.
	 */
	private function render_gallery_preview( $gallery ) {
		foreach ( $gallery as $image ) {
			if ( empty( $image['url'] ) ) {
				continue;
			}
			echo '<li><img src="' . esc_url( $image['url'] ) . '" alt="' . esc_attr( $image['alt'] ?? '' ) . '" /></li>';
		}
	}

	/**
	 * Render product data metabox
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_product_data_metabox( $post ) {
		$description  = get_post_meta( $post->ID, 'digi_product_description', true );
		$features     = get_post_meta( $post->ID, 'digi_features', true ) ?: array();
		$instructions = get_post_meta( $post->ID, 'digi_instructions', true );
		$features     = is_array( $features ) ? array_values( $features ) : array();
		?>
		<div class="digicommerce-editor digicommerce-box">
			<input type="hidden" name="digicommerce_sent_lists[]" value="features" />
			<div class="digicommerce-group">
				<div class="digicommerce-field is-wide">
					<label for="digi_product_description"><?php esc_html_e( 'Description', 'digicommerce' ); ?></label>
					<textarea id="digi_product_description" name="digi_product_description" rows="4"><?php echo esc_textarea( $description ); ?></textarea>
				</div>
			</div>

			<div class="digicommerce-group">
				<div class="digicommerce-group-title" id="digicommerce-features-title"><?php esc_html_e( 'Features', 'digicommerce' ); ?></div>
				<p class="digicommerce-help" data-dc-empty="features"<?php echo empty( $features ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No feature yet. Each one is a line with a name and its value.', 'digicommerce' ); ?></p>
				<ul class="digicommerce-rows" data-dc-list="features" data-dc-sortable aria-labelledby="digicommerce-features-title"<?php echo empty( $features ) ? ' hidden' : ''; ?>>
					<?php
					foreach ( $features as $index => $feature ) {
						$this->render_feature_row( $feature, $index );
					}
					?>
				</ul>
				<button type="button" class="digicommerce-add" data-dc-add="features" data-dc-template="digicommerce-feature-template"><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a feature', 'digicommerce' ); ?></button>
			</div>

			<div class="digicommerce-group">
				<div class="digicommerce-field is-wide">
					<label for="digi_instructions"><?php esc_html_e( 'Download instructions', 'digicommerce' ); ?></label>
					<textarea id="digi_instructions" name="digi_instructions" rows="4"><?php echo esc_textarea( $instructions ); ?></textarea>
					<p class="digicommerce-help"><?php esc_html_e( 'Shown to customers after their purchase.', 'digicommerce' ); ?></p>
				</div>
			</div>
		</div>

		<script type="text/template" id="digicommerce-feature-template">
			<?php $this->render_feature_row( array(), '{{INDEX}}' ); ?>
		</script>
		<?php
	}

	/**
	 * One feature, edited in place.
	 *
	 * @param array      $feature Feature data.
	 * @param int|string $index   Feature index, or {{INDEX}} in the template.
	 */
	private function render_feature_row( $feature, $index ) {
		$uid = '{{INDEX}}' === $index ? 'ft{{KEY}}' : 'ft' . $index;
		?>
		<li class="digicommerce-row has-fields" data-dc-item>
			<button type="button" class="digicommerce-grip" aria-label="<?php esc_attr_e( 'Move this feature, with the up and down arrow keys', 'digicommerce' ); ?>"><?php self::the_icon( 'grip' ); ?></button>
			<div class="digicommerce-row-main">
				<div class="digicommerce-pair">
					<div class="digicommerce-field">
						<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Name', 'digicommerce' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $uid ); ?>-name" name="features[<?php echo esc_attr( $index ); ?>][name]" value="<?php echo esc_attr( $feature['name'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Sites', 'digicommerce' ); ?>" />
					</div>
					<div class="digicommerce-field">
						<label for="<?php echo esc_attr( $uid ); ?>-text"><?php esc_html_e( 'Value', 'digicommerce' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $uid ); ?>-text" name="features[<?php echo esc_attr( $index ); ?>][text]" value="<?php echo esc_attr( $feature['text'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '1, 5 or unlimited', 'digicommerce' ); ?>" />
					</div>
				</div>
			</div>
			<button type="button" class="digicommerce-x" data-dc-remove aria-label="<?php esc_attr_e( 'Remove this feature', 'digicommerce' ); ?>"><?php self::the_icon( 'x' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Render bundle metabox
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_bundle_metabox( $post ) {
		$bundle_products = get_post_meta( $post->ID, 'digi_bundle_products', true ) ?: array();
		$bundle_products = is_array( $bundle_products ) ? array_values( $bundle_products ) : array();

		// Every published product except this one, plus saved ones that are not published any more.
		$products = self::with_saved_products(
			get_posts(
				array(
					'post_type'   => 'digi_product',
					'post_status' => 'publish',
					'numberposts' => -1,
					'exclude'     => array( $post->ID ),
				)
			),
			$bundle_products
		);
		?>
		<div class="digicommerce-editor digicommerce-box">
			<div class="digicommerce-stack">
				<p class="digicommerce-help"><?php esc_html_e( 'Buyers get the downloads of every product you add here.', 'digicommerce' ); ?></p>
				<?php if ( class_exists( 'DigiCommerce_Pro' ) && DigiCommerce()->get_option( 'enable_license', false ) ) : ?>
					<p class="digicommerce-help"><?php esc_html_e( 'When this product has license keys, buyers get one master key that works for every product of the bundle.', 'digicommerce' ); ?></p>
				<?php endif; ?>

				<?php if ( empty( $products ) ) : ?>
					<p class="digicommerce-empty"><?php esc_html_e( 'No other published product to add yet.', 'digicommerce' ); ?></p>
				<?php endif; ?>

				<ul class="digicommerce-rows" data-dc-list="bundle" data-dc-name="bundle_products"<?php echo empty( $bundle_products ) ? ' hidden' : ''; ?>>
					<?php
					foreach ( $bundle_products as $index => $selected_product ) {
						$this->render_bundle_row( $selected_product, $index, $products );
					}
					?>
				</ul>
				<?php if ( ! empty( $products ) ) : ?>
					<button type="button" class="digicommerce-add" data-dc-add="bundle" data-dc-template="digicommerce-bundle-template"><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a product', 'digicommerce' ); ?></button>
				<?php endif; ?>
			</div>
		</div>

		<script type="text/template" id="digicommerce-bundle-template">
			<?php $this->render_bundle_row( '', '{{INDEX}}', $products ); ?>
		</script>
		<?php
	}

	/**
	 * One product of a bundle.
	 *
	 * @param string|int $selected_product Selected product ID.
	 * @param int|string $index            Row index, or {{INDEX}} in the template.
	 * @param array      $products         Products to choose from.
	 */
	private function render_bundle_row( $selected_product, $index, $products ) {
		$uid = '{{INDEX}}' === $index ? 'bp{{KEY}}' : 'bp' . $index;
		?>
		<li class="digicommerce-row has-fields" data-dc-item>
			<div class="digicommerce-row-main">
				<div class="digicommerce-field">
					<label for="<?php echo esc_attr( $uid ); ?>"><?php esc_html_e( 'Product', 'digicommerce' ); ?></label>
					<select id="<?php echo esc_attr( $uid ); ?>" name="bundle_products[<?php echo esc_attr( $index ); ?>]">
						<option value=""><?php esc_html_e( 'Choose a product', 'digicommerce' ); ?></option>
						<?php foreach ( $products as $product ) : ?>
							<option value="<?php echo esc_attr( $product->ID ); ?>" <?php selected( (string) $selected_product, (string) $product->ID ); ?>><?php echo esc_html( self::product_label( $product ) ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>
			<button type="button" class="digicommerce-x" data-dc-remove aria-label="<?php esc_attr_e( 'Remove this product from the bundle', 'digicommerce' ); ?>"><?php self::the_icon( 'x' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Adds the saved products a list points to when they are not in it (draft, private), so a save keeps them.
	 *
	 * @param WP_Post[] $products Products of the list.
	 * @param array     $ids      Saved product IDs.
	 * @return WP_Post[]
	 */
	private static function with_saved_products( $products, $ids ) {
		$listed = wp_list_pluck( $products, 'ID' );
		foreach ( (array) $ids as $id ) {
			$id      = (int) $id;
			$product = $id && ! in_array( $id, $listed, true ) ? get_post( $id ) : null;
			if ( $product && 'digi_product' === $product->post_type && 'trash' !== $product->post_status ) {
				$products[] = $product;
				$listed[]   = $id;
			}
		}
		return $products;
	}

	/**
	 * Name of a product in a select, with its status when it is not published.
	 *
	 * @param WP_Post $product Product.
	 * @return string
	 */
	private static function product_label( $product ) {
		if ( 'publish' === $product->post_status ) {
			return $product->post_title;
		}
		$status = get_post_status_object( $product->post_status );
		/* translators: 1: product name, 2: status such as Draft */
		return sprintf( __( '%1$s (%2$s)', 'digicommerce' ), $product->post_title, $status ? $status->label : $product->post_status );
	}

	/**
	 * Products with license keys, on one price at least or on the single price.
	 *
	 * @return array
	 */
	private function licensed_products() {
		$all_products = get_posts(
			array(
				'post_type'   => 'digi_product',
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		);

		$products = array();
		foreach ( $all_products as $product ) {
			$license_enabled  = get_post_meta( $product->ID, 'digi_license_enabled', true );
			$price_variations = get_post_meta( $product->ID, 'digi_price_variations', true );

			$has_license = (bool) $license_enabled;
			if ( ! $has_license && is_array( $price_variations ) ) {
				foreach ( $price_variations as $variation ) {
					if ( ! empty( $variation['license_enabled'] ) ) {
						$has_license = true;
						break;
					}
				}
			}

			if ( $has_license ) {
				$products[] = $product;
			}
		}
		return $products;
	}

	/**
	 * Render upgrade paths metabox
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_upgrade_paths_metabox( $post ) {
		$upgrade_paths = get_post_meta( $post->ID, 'digi_upgrade_paths', true ) ?: array();
		$upgrade_paths = is_array( $upgrade_paths ) ? array_values( $upgrade_paths ) : array();
		$products      = self::with_saved_products( $this->licensed_products(), wp_list_pluck( $upgrade_paths, 'product_id' ) );
		?>
		<div class="digicommerce-editor digicommerce-box">
			<div class="digicommerce-stack">
				<?php if ( empty( $products ) ) : ?>
					<p class="digicommerce-help"><?php esc_html_e( 'Upgrade paths lead to products with license keys. Turn on license keys on a product first.', 'digicommerce' ); ?></p>
				<?php else : ?>
					<p class="digicommerce-empty" data-dc-empty="upgrade-paths"<?php echo empty( $upgrade_paths ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No upgrade path yet. A path lets a buyer move to a bigger license.', 'digicommerce' ); ?></p>
					<input type="hidden" name="digicommerce_sent_lists[]" value="upgrade_paths" />
					<ul class="digicommerce-entries" data-dc-list="upgrade-paths" data-dc-name="upgrade_paths"<?php echo empty( $upgrade_paths ) ? ' hidden' : ''; ?>>
						<?php
						foreach ( $upgrade_paths as $index => $path ) {
							$this->render_upgrade_path( $path, $index, $products, $post->ID );
						}
						?>
					</ul>
					<button type="button" class="digicommerce-add" data-dc-add="upgrade-paths" data-dc-template="upgrade-path-template"><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add an upgrade path', 'digicommerce' ); ?></button>
				<?php endif; ?>
			</div>
		</div>
		<?php if ( ! empty( $products ) ) : ?>
			<script type="text/template" id="upgrade-path-template">
				<?php $this->render_upgrade_path( array(), '{{INDEX}}', $products, $post->ID ); ?>
			</script>
		<?php endif; ?>
		<?php
	}

	/**
	 * One upgrade path: where it leads, and what the buyer pays.
	 *
	 * @param array      $path       Path data, empty in the template.
	 * @param int|string $index      Path index, or {{INDEX}} in the template.
	 * @param array      $products   Licensed products.
	 * @param int        $current_id Current product ID.
	 */
	private function render_upgrade_path( $path, $index, $products, $current_id ) {
		$uid                   = '{{INDEX}}' === $index ? 'up{{KEY}}' : 'up' . $index;
		$base                  = 'upgrade_paths[' . $index . ']';
		$selected_product_id   = (string) ( $path['product_id'] ?? '' );
		$selected_variation_id = (string) ( $path['variation_id'] ?? '' );
		$product_variations    = array();
		$coupon                = ! empty( $path['include_coupon'] );

		if ( '' !== $selected_product_id ) {
			$all_variations     = get_post_meta( (int) $selected_product_id, 'digi_price_variations', true ) ?: array();
			$product_variations = array_filter(
				is_array( $all_variations ) ? $all_variations : array(),
				function ( $variation ) {
					return ! empty( $variation['license_enabled'] );
				}
			);
		}
		?>
		<li class="digicommerce-entry" data-dc-item data-dc-scope data-dc-path>
			<details<?php echo '{{INDEX}}' === $index ? ' open' : ''; ?>>
				<summary>
					<span class="digicommerce-row-main">
						<span class="digicommerce-row-title" data-dc-path-title></span>
						<span class="digicommerce-row-meta" data-dc-path-meta></span>
					</span>
					<?php self::the_icon( 'next', 'digicommerce-entry-go' ); ?>
				</summary>
				<div class="digicommerce-entry-body">
					<div class="digicommerce-group">
						<div class="digicommerce-prop">
							<label for="<?php echo esc_attr( $uid ); ?>-product"><?php esc_html_e( 'Product', 'digicommerce' ); ?></label>
							<select id="<?php echo esc_attr( $uid ); ?>-product" name="<?php echo esc_attr( $base ); ?>[product_id]" class="target-product-select">
								<option value=""><?php esc_html_e( 'Choose a product', 'digicommerce' ); ?></option>
								<?php foreach ( $products as $product ) : ?>
									<option value="<?php echo esc_attr( $product->ID ); ?>" <?php selected( $selected_product_id, (string) $product->ID ); ?> data-title="<?php echo esc_attr( $product->post_title ); ?>" data-variations="<?php echo esc_attr( wp_json_encode( get_post_meta( $product->ID, 'digi_price_variations', true ) ?: array() ) ); ?>"><?php echo esc_html( $product->ID === (int) $current_id ? sprintf( /* translators: %s: product name */ __( '%s, this product', 'digicommerce' ), $product->post_title ) : self::product_label( $product ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="digicommerce-prop">
							<label for="<?php echo esc_attr( $uid ); ?>-price"><?php esc_html_e( 'Price', 'digicommerce' ); ?></label>
							<select id="<?php echo esc_attr( $uid ); ?>-price" name="<?php echo esc_attr( $base ); ?>[variation_id]" class="target-variation-select" data-selected="<?php echo esc_attr( $selected_variation_id ); ?>"<?php echo empty( $product_variations ) ? ' disabled' : ''; ?>>
								<?php if ( empty( $product_variations ) ) : ?>
									<option value=""><?php echo '' === $selected_product_id ? esc_html__( 'Choose a product first', 'digicommerce' ) : esc_html__( 'No price with license keys', 'digicommerce' ); ?></option>
								<?php else : ?>
									<option value=""><?php esc_html_e( 'Choose a price', 'digicommerce' ); ?></option>
									<?php foreach ( $product_variations as $variation ) : ?>
										<option value="<?php echo esc_attr( $variation['id'] ?? '' ); ?>" <?php selected( $selected_variation_id, (string) ( $variation['id'] ?? '' ) ); ?>><?php echo esc_html( ! empty( $variation['name'] ) ? $variation['name'] : __( 'Unnamed price', 'digicommerce' ) ); ?></option>
									<?php endforeach; ?>
								<?php endif; ?>
							</select>
						</div>
					</div>

					<div class="digicommerce-group">
						<div class="digicommerce-prop">
							<label for="<?php echo esc_attr( $uid ); ?>-prorate"><?php esc_html_e( 'Pay only the difference', 'digicommerce' ); ?></label>
							<?php
							self::switch_field(
								array(
									'id'      => $uid . '-prorate',
									'name'    => $base . '[prorate]',
									'checked' => ! empty( $path['prorate'] ),
								)
							);
							?>
							<p class="digicommerce-help"><?php esc_html_e( 'The buyer pays the new price minus the price already paid.', 'digicommerce' ); ?></p>
						</div>
					</div>

					<div class="digicommerce-group">
						<div class="digicommerce-prop is-parent">
							<label for="<?php echo esc_attr( $uid ); ?>-coupon"><?php esc_html_e( 'Discount', 'digicommerce' ); ?></label>
							<?php
							self::switch_field(
								array(
									'id'      => $uid . '-coupon',
									'name'    => $base . '[include_coupon]',
									'checked' => $coupon,
									'control' => 'coupon',
								)
							);
							?>
						</div>
						<div class="digicommerce-depends" data-dc-show="coupon:on"<?php echo $coupon ? '' : ' hidden'; ?>>
							<div class="digicommerce-prop">
								<label for="<?php echo esc_attr( $uid ); ?>-type"><?php esc_html_e( 'Discount type', 'digicommerce' ); ?></label>
								<select id="<?php echo esc_attr( $uid ); ?>-type" name="<?php echo esc_attr( $base ); ?>[discount_type]">
									<option value="fixed" <?php selected( $path['discount_type'] ?? 'fixed', 'fixed' ); ?>><?php esc_html_e( 'Fixed amount', 'digicommerce' ); ?></option>
									<option value="percentage" <?php selected( $path['discount_type'] ?? 'fixed', 'percentage' ); ?>><?php esc_html_e( 'Percentage', 'digicommerce' ); ?></option>
								</select>
							</div>
							<div class="digicommerce-prop">
								<label for="<?php echo esc_attr( $uid ); ?>-amount"><?php esc_html_e( 'Amount', 'digicommerce' ); ?></label>
								<input type="number" id="<?php echo esc_attr( $uid ); ?>-amount" name="<?php echo esc_attr( $base ); ?>[discount_amount]" value="<?php echo esc_attr( $path['discount_amount'] ?? '' ); ?>" step="any" min="0" inputmode="decimal" />
							</div>
						</div>
					</div>
				</div>
			</details>
			<button type="button" class="digicommerce-x" data-dc-remove aria-label="<?php esc_attr_e( 'Remove this upgrade path', 'digicommerce' ); ?>"><?php self::the_icon( 'x' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Render API data metabox
	 *
	 * @param WP_Post $post Current post object.
	 */
	public function render_api_data_metabox( $post ) {
		$api_data     = get_post_meta( $post->ID, 'digi_api_data', true ) ?: array();
		$api_data     = is_array( $api_data ) ? $api_data : array();
		$contributors = isset( $api_data['contributors'] ) && is_array( $api_data['contributors'] ) ? array_values( $api_data['contributors'] ) : array();
		?>
		<div class="digicommerce-editor digicommerce-box">
			<div class="digicommerce-group">
				<p class="digicommerce-help"><?php esc_html_e( 'What WordPress shows about your plugin in the update screens, read from this product.', 'digicommerce' ); ?></p>
				<div class="digicommerce-pair">
					<div class="digicommerce-field">
						<label for="api_homepage"><?php esc_html_e( 'Homepage', 'digicommerce' ); ?></label>
						<input type="url" id="api_homepage" name="api_data[homepage]" value="<?php echo esc_attr( $api_data['homepage'] ?? '' ); ?>" placeholder="https://" />
					</div>
					<div class="digicommerce-field">
						<label for="api_author"><?php esc_html_e( 'Author', 'digicommerce' ); ?></label>
						<input type="text" id="api_author" name="api_data[author]" value="<?php echo esc_attr( $api_data['author'] ?? '' ); ?>" />
					</div>
				</div>
			</div>

			<div class="digicommerce-group">
				<div class="digicommerce-group-title"><?php esc_html_e( 'Requirements', 'digicommerce' ); ?></div>
				<div class="digicommerce-prop">
					<label for="api_requires"><?php esc_html_e( 'Requires WordPress', 'digicommerce' ); ?></label>
					<input type="text" id="api_requires" name="api_data[requires]" value="<?php echo esc_attr( $api_data['requires'] ?? '' ); ?>" placeholder="6.0" />
				</div>
				<div class="digicommerce-prop">
					<label for="api_requires_php"><?php esc_html_e( 'Requires PHP', 'digicommerce' ); ?></label>
					<input type="text" id="api_requires_php" name="api_data[requires_php]" value="<?php echo esc_attr( $api_data['requires_php'] ?? '' ); ?>" placeholder="7.4" />
				</div>
				<div class="digicommerce-prop">
					<label for="api_tested"><?php esc_html_e( 'Tested up to', 'digicommerce' ); ?></label>
					<input type="text" id="api_tested" name="api_data[tested]" value="<?php echo esc_attr( $api_data['tested'] ?? '' ); ?>" placeholder="6.8" />
				</div>
			</div>

			<div class="digicommerce-group">
				<div class="digicommerce-field is-wide">
					<label for="api_description"><?php esc_html_e( 'Description', 'digicommerce' ); ?></label>
					<textarea id="api_description" name="api_data[description]" rows="4"><?php echo esc_textarea( $api_data['description'] ?? '' ); ?></textarea>
					<p class="digicommerce-help"><?php esc_html_e( 'HTML is allowed in the description and the installation.', 'digicommerce' ); ?></p>
				</div>
				<div class="digicommerce-field is-wide">
					<label for="api_installation"><?php esc_html_e( 'Installation', 'digicommerce' ); ?></label>
					<textarea id="api_installation" name="api_data[installation]" rows="4"><?php echo esc_textarea( $api_data['installation'] ?? '' ); ?></textarea>
				</div>
				<div class="digicommerce-field is-wide">
					<label for="api_upgrade_notice"><?php esc_html_e( 'Upgrade notice', 'digicommerce' ); ?></label>
					<textarea id="api_upgrade_notice" name="api_data[upgrade_notice]" rows="2"><?php echo esc_textarea( $api_data['upgrade_notice'] ?? '' ); ?></textarea>
				</div>
			</div>

			<div class="digicommerce-group">
				<div class="digicommerce-group-title"><?php esc_html_e( 'Images', 'digicommerce' ); ?></div>
				<div class="digicommerce-field">
					<label for="api_icon"><?php esc_html_e( 'Icon', 'digicommerce' ); ?></label>
					<input type="url" id="api_icon" name="api_data[icons][default]" value="<?php echo esc_attr( $api_data['icons']['default'] ?? '' ); ?>" placeholder="https://" />
					<p class="digicommerce-help"><?php esc_html_e( 'Address of a square image, 256 by 256 pixels.', 'digicommerce' ); ?></p>
				</div>
				<div class="digicommerce-field">
					<label for="api_banner_low"><?php esc_html_e( 'Banner', 'digicommerce' ); ?></label>
					<input type="url" id="api_banner_low" name="api_data[banners][low]" value="<?php echo esc_attr( $api_data['banners']['low'] ?? '' ); ?>" placeholder="https://" />
					<p class="digicommerce-help"><?php esc_html_e( 'Address of an image of 772 by 250 pixels.', 'digicommerce' ); ?></p>
				</div>
				<div class="digicommerce-field">
					<label for="api_banner_high"><?php esc_html_e( 'Large banner', 'digicommerce' ); ?></label>
					<input type="url" id="api_banner_high" name="api_data[banners][high]" value="<?php echo esc_attr( $api_data['banners']['high'] ?? '' ); ?>" placeholder="https://" />
					<p class="digicommerce-help"><?php esc_html_e( 'Address of an image of 1544 by 500 pixels.', 'digicommerce' ); ?></p>
				</div>
			</div>

			<div class="digicommerce-group">
				<div class="digicommerce-group-title" id="digicommerce-contributors-title"><?php esc_html_e( 'Contributors', 'digicommerce' ); ?></div>
				<p class="digicommerce-help" data-dc-empty="contributors"<?php echo empty( $contributors ) ? '' : ' hidden'; ?>><?php esc_html_e( 'No contributor yet. They show next to the author.', 'digicommerce' ); ?></p>
				<ul class="digicommerce-rows" data-dc-list="contributors" aria-labelledby="digicommerce-contributors-title"<?php echo empty( $contributors ) ? ' hidden' : ''; ?>>
					<?php
					foreach ( $contributors as $index => $contributor ) {
						$this->render_contributor_row( $contributor, $index );
					}
					?>
				</ul>
				<button type="button" class="digicommerce-add" data-dc-add="contributors" data-dc-template="contributor-template"><?php self::the_icon( 'plus' ); ?><?php esc_html_e( 'Add a contributor', 'digicommerce' ); ?></button>
			</div>
		</div>

		<script type="text/template" id="contributor-template">
			<?php $this->render_contributor_row( array(), '{{INDEX}}' ); ?>
		</script>
		<?php
	}

	/**
	 * One contributor, edited in place.
	 *
	 * @param array      $contributor Contributor data.
	 * @param int|string $index       Row index, or {{INDEX}} in the template.
	 */
	private function render_contributor_row( $contributor, $index ) {
		$uid  = '{{INDEX}}' === $index ? 'ct{{KEY}}' : 'ct' . $index;
		$base = 'api_data[contributors][' . $index . ']';
		?>
		<li class="digicommerce-row has-fields" data-dc-item>
			<div class="digicommerce-row-main">
				<div class="digicommerce-trio">
					<div class="digicommerce-field">
						<label for="<?php echo esc_attr( $uid ); ?>-user"><?php esc_html_e( 'WordPress.org username', 'digicommerce' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $uid ); ?>-user" name="<?php echo esc_attr( $base ); ?>[username]" value="<?php echo esc_attr( $contributor['username'] ?? '' ); ?>" />
					</div>
					<div class="digicommerce-field">
						<label for="<?php echo esc_attr( $uid ); ?>-name"><?php esc_html_e( 'Name shown', 'digicommerce' ); ?></label>
						<input type="text" id="<?php echo esc_attr( $uid ); ?>-name" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( $contributor['name'] ?? '' ); ?>" />
					</div>
					<div class="digicommerce-field">
						<label for="<?php echo esc_attr( $uid ); ?>-avatar"><?php esc_html_e( 'Photo address', 'digicommerce' ); ?></label>
						<input type="url" id="<?php echo esc_attr( $uid ); ?>-avatar" name="<?php echo esc_attr( $base ); ?>[avatar]" value="<?php echo esc_attr( $contributor['avatar'] ?? '' ); ?>" placeholder="https://" />
					</div>
				</div>
			</div>
			<button type="button" class="digicommerce-x" data-dc-remove aria-label="<?php esc_attr_e( 'Remove this contributor', 'digicommerce' ); ?>"><?php self::the_icon( 'x' ); ?></button>
		</li>
		<?php
	}

	/**
	 * Clean list of files posted as JSON: a stored path never leaves the files folder.
	 *
	 * @param mixed     $decoded    Decoded files.
	 * @param bool|null $s3_default S3 flag of a file that does not say, or null for false.
	 * @return array
	 */
	private function clean_files( $decoded, $s3_default = null ) {
		$files = array();
		if ( ! is_array( $decoded ) ) {
			return $files;
		}
		foreach ( $decoded as $file ) {
			if ( ! is_array( $file ) || empty( $file['file'] ) || preg_match( '#(^|/)\.\.(/|$)#', wp_normalize_path( (string) $file['file'] ) ) || 0 === strpos( (string) $file['file'], '/' ) ) {
				continue;
			}
			$versions = array();
			if ( isset( $file['versions'] ) && is_array( $file['versions'] ) ) {
				foreach ( $file['versions'] as $version ) {
					if ( ! is_array( $version ) ) {
						continue;
					}
					$clean = array();
					foreach ( $version as $key => $value ) {
						if ( is_scalar( $value ) ) {
							$clean[ sanitize_key( $key ) ] = 'changelog' === $key ? sanitize_textarea_field( (string) $value ) : sanitize_text_field( (string) $value );
						}
					}
					$versions[] = $clean;
				}
			}
			$files[] = array(
				'id'       => isset( $file['id'] ) && '' !== $file['id'] ? sanitize_text_field( (string) $file['id'] ) : uniqid(),
				'name'     => sanitize_text_field( $file['name'] ?? '' ),
				'file'     => sanitize_text_field( $file['file'] ?? '' ),
				'type'     => sanitize_text_field( $file['type'] ?? '' ),
				'size'     => intval( $file['size'] ?? 0 ),
				'itemName' => sanitize_text_field( $file['itemName'] ?? '' ),
				's3'       => isset( $file['s3'] ) ? ( 'true' === $file['s3'] || '1' === $file['s3'] || true === $file['s3'] || 1 === $file['s3'] ) : (bool) $s3_default,
				'versions' => $versions,
			);
		}
		return $files;
	}

	/**
	 * Save meta boxes
	 *
	 * @param int     $post_id Post ID.
	 * @param WP_Post $post    Post object.
	 */
	public function save_meta_boxes( $post_id, $post ) {
		// Verify nonce.
		if ( ! isset( $_POST['digicommerce_product_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['digicommerce_product_nonce'] ) ), 'digicommerce_product_metabox' ) ) {
			return;
		}

		// Check if user has permission to edit.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Skip autosave.
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		// Only save for our post type.
		if ( 'digi_product' !== $post->post_type ) {
			return;
		}

		// update_post_meta() unslashes what it stores: values cleaned from wp_unslash() go back slashed.
		$update = function ( $key, $value ) use ( $post_id ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		};

		// Lists the form sent, so an emptied list is saved empty.
		$sent_lists = isset( $_POST['digicommerce_sent_lists'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['digicommerce_sent_lists'] ) ) : array();

		// Save price mode.
		if ( isset( $_POST['digi_price_mode'] ) ) {
			$update( 'digi_price_mode', sanitize_text_field( wp_unslash( $_POST['digi_price_mode'] ) ) );
		}

		// Save single pricing.
		if ( isset( $_POST['digi_price'] ) ) {
			$update( 'digi_price', floatval( $_POST['digi_price'] ) );
		}

		if ( isset( $_POST['digi_sale_price'] ) ) {
			$sale_price = ! empty( $_POST['digi_sale_price'] ) ? floatval( $_POST['digi_sale_price'] ) : '';
			$update( 'digi_sale_price', $sale_price );
		}

		if ( isset( $_POST['digi_sale_end'] ) ) {
			$update( DigiCommerce_Sale_End::KEY, DigiCommerce_Sale_End::clean( sanitize_text_field( wp_unslash( $_POST['digi_sale_end'] ) ) ) );
		}

		if ( isset( $_POST['digi_free_for_email'] ) ) {
			$update( 'digi_free_for_email', '1' === sanitize_text_field( wp_unslash( $_POST['digi_free_for_email'] ) ) );
		}

		// The price buyers name: on or off, its minimum, and a suggestion never under the minimum.
		if ( isset( $_POST['digi_pwyw'] ) ) {
			$pwyw_min = isset( $_POST['digi_pwyw_min'] ) ? max( 0, round( floatval( $_POST['digi_pwyw_min'] ), 2 ) ) : 0;
			$update( 'digi_pwyw', '1' === sanitize_text_field( wp_unslash( $_POST['digi_pwyw'] ) ) );
			$update( 'digi_pwyw_min', $pwyw_min );
			$update( 'digi_pwyw_suggested', isset( $_POST['digi_pwyw_suggested'] ) ? max( $pwyw_min, round( floatval( $_POST['digi_pwyw_suggested'] ), 2 ) ) : $pwyw_min );
		}

		// Save variations.
		if ( isset( $_POST['variations'] ) && is_array( $_POST['variations'] ) ) {
			$variations = array();
			foreach ( wp_unslash( $_POST['variations'] ) as $variation ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below.
				if ( ! is_array( $variation ) ) {
					continue;
				}
				if ( ! empty( $variation['name'] ) || ! empty( $variation['price'] ) ) {
					// Handle files data.
					$files = array();
					if ( isset( $variation['files'] ) && is_string( $variation['files'] ) ) {
						$files = $this->clean_files( json_decode( $variation['files'], true ) );
					}

					$variation_data = array(
						// The ID stays, upgrade paths and orders point to it.
						'id'        => ! empty( $variation['id'] ) ? sanitize_text_field( $variation['id'] ) : uniqid(),
						'name'      => sanitize_text_field( $variation['name'] ?? '' ),
						'price'     => floatval( $variation['price'] ?? 0 ),
						'salePrice' => ! empty( $variation['salePrice'] ) ? floatval( $variation['salePrice'] ) : null,
						'isDefault' => ! empty( $variation['isDefault'] ),
						'files'     => $files,
					);

					// Allow Pro features to add their data.
					$variation_data = apply_filters( 'digicommerce_save_variation_data', $variation_data, $variation );

					$variations[] = $variation_data;
				}
			}
			$update( 'digi_price_variations', $variations );
		} elseif ( in_array( 'variations', $sent_lists, true ) && ! empty( get_post_meta( $post_id, 'digi_price_variations', true ) ) ) {
			// Every price was removed.
			$update( 'digi_price_variations', array() );
		}

		// Save files.
		if ( isset( $_POST['digi_files'] ) && is_string( $_POST['digi_files'] ) ) {
			$s3_enabled    = class_exists( 'DigiCommerce_Pro' ) && class_exists( 'DigiCommerce_Pro_S3' ) && DigiCommerce()->get_option( 'enable_s3', false );
			$decoded_files = json_decode( wp_unslash( $_POST['digi_files'] ), true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each file is sanitized by clean_files().
			if ( JSON_ERROR_NONE === json_last_error() && is_array( $decoded_files ) ) {
				$update( 'digi_files', $this->clean_files( $decoded_files, $s3_enabled ) );
			}
		} else {
			// If no files posted, keep existing files.
			$existing_files = get_post_meta( $post_id, 'digi_files', true );
			if ( ! $existing_files ) {
				$update( 'digi_files', array() );
			}
		}

		// Save gallery.
		if ( isset( $_POST['digi_gallery'] ) ) {
			$gallery_data = wp_unslash( $_POST['digi_gallery'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each image is sanitized below.

			if ( is_string( $gallery_data ) ) {
				$gallery_data = json_decode( $gallery_data, true );
				if ( JSON_ERROR_NONE !== json_last_error() ) {
					$gallery_data = null;
				}
			}

			if ( is_array( $gallery_data ) ) {
				$gallery = array();
				foreach ( $gallery_data as $image ) {
					if ( ! empty( $image['id'] ) && ! empty( $image['url'] ) ) {
						$gallery[] = array(
							'id'  => intval( $image['id'] ),
							'url' => esc_url_raw( $image['url'] ),
							'alt' => sanitize_text_field( $image['alt'] ?? '' ),
						);
					}
				}
				$update( 'digi_gallery', $gallery );
			}
		}

		// Save product description.
		if ( isset( $_POST['digi_product_description'] ) ) {
			$update( 'digi_product_description', sanitize_textarea_field( wp_unslash( $_POST['digi_product_description'] ) ) );
		}

		// Save instructions.
		if ( isset( $_POST['digi_instructions'] ) ) {
			$update( 'digi_instructions', sanitize_textarea_field( wp_unslash( $_POST['digi_instructions'] ) ) );
		}

		// Save features.
		if ( isset( $_POST['features'] ) && is_array( $_POST['features'] ) ) {
			$features = array();
			foreach ( wp_unslash( $_POST['features'] ) as $feature ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below.
				if ( ! empty( $feature['name'] ) || ! empty( $feature['text'] ) ) {
					$features[] = array(
						'name' => sanitize_text_field( $feature['name'] ?? '' ),
						'text' => sanitize_text_field( $feature['text'] ?? '' ),
					);
				}
			}
			$update( 'digi_features', $features );
		} elseif ( in_array( 'features', $sent_lists, true ) || ! get_post_meta( $post_id, 'digi_features', true ) ) {
			// Every feature was removed, or there never was one.
			$update( 'digi_features', array() );
		}

		// Save bundle products.
		if ( isset( $_POST['bundle_products'] ) && is_array( $_POST['bundle_products'] ) ) {
			$bundle_products = array();
			foreach ( wp_unslash( $_POST['bundle_products'] ) as $product_id ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Kept only when numeric.
				if ( ! empty( $product_id ) && is_numeric( $product_id ) ) {
					$bundle_products[] = intval( $product_id );
				}
			}
			$update( 'digi_bundle_products', $bundle_products );
		} else {
			// Always save an empty array, never null.
			$update( 'digi_bundle_products', array() );
		}

		// Save upgrade paths (Pro feature).
		if ( $this->license_enabled() ) {
			if ( isset( $_POST['upgrade_paths'] ) && is_array( $_POST['upgrade_paths'] ) ) {
				$upgrade_paths = array();
				foreach ( wp_unslash( $_POST['upgrade_paths'] ) as $path ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below.
					if ( ! empty( $path['product_id'] ) ) {
						$upgrade_paths[] = array(
							'product_id'      => sanitize_text_field( $path['product_id'] ),
							'variation_id'    => sanitize_text_field( $path['variation_id'] ?? '' ),
							'prorate'         => ! empty( $path['prorate'] ),
							'include_coupon'  => ! empty( $path['include_coupon'] ),
							'discount_type'   => sanitize_text_field( $path['discount_type'] ?? 'fixed' ),
							'discount_amount' => sanitize_text_field( $path['discount_amount'] ?? '' ),
						);
					}
				}

				$update( 'digi_upgrade_paths', $upgrade_paths );
			} elseif ( in_array( 'upgrade_paths', $sent_lists, true ) ) {
				// Every path was removed; a box that showed no list keeps what is saved.
				$update( 'digi_upgrade_paths', array() );
			}

			// Save API data; keys the form does not show stay as they are.
			if ( isset( $_POST['api_data'] ) && is_array( $_POST['api_data'] ) ) {
				$posted   = wp_unslash( $_POST['api_data'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each value is sanitized below.
				$existing = get_post_meta( $post_id, 'digi_api_data', true );
				$api_data = is_array( $existing ) ? $existing : array();

				// Basic info.
				$api_data['homepage'] = esc_url_raw( $posted['homepage'] ?? '' );
				$api_data['author']   = sanitize_text_field( $posted['author'] ?? '' );

				// Requirements.
				$api_data['requires']     = sanitize_text_field( $posted['requires'] ?? '' );
				$api_data['requires_php'] = sanitize_text_field( $posted['requires_php'] ?? '' );
				$api_data['tested']       = sanitize_text_field( $posted['tested'] ?? '' );

				// Descriptions.
				$api_data['description']    = wp_kses_post( $posted['description'] ?? '' );
				$api_data['installation']   = wp_kses_post( $posted['installation'] ?? '' );
				$api_data['upgrade_notice'] = sanitize_textarea_field( $posted['upgrade_notice'] ?? '' );

				// Assets.
				$api_data['icons']   = array(
					'default' => esc_url_raw( $posted['icons']['default'] ?? '' ),
				);
				$api_data['banners'] = array(
					'low'  => esc_url_raw( $posted['banners']['low'] ?? '' ),
					'high' => esc_url_raw( $posted['banners']['high'] ?? '' ),
				);

				// Contributors.
				$contributors = array();
				if ( isset( $posted['contributors'] ) && is_array( $posted['contributors'] ) ) {
					foreach ( $posted['contributors'] as $contributor ) {
						if ( ! empty( $contributor['username'] ) || ! empty( $contributor['name'] ) ) {
							$contributors[] = array(
								'username' => sanitize_text_field( $contributor['username'] ?? '' ),
								'name'     => sanitize_text_field( $contributor['name'] ?? '' ),
								'avatar'   => esc_url_raw( $contributor['avatar'] ?? '' ),
							);
						}
					}
				}
				$api_data['contributors'] = $contributors;

				$update( 'digi_api_data', $api_data );
			}
		}

		// Allow Pro extensions to save their data.
		do_action( 'digicommerce_save_product_metabox', $post_id, $post );
	}

	/**
	 * Whether the current screen edits a DigiCommerce post in the classic editor.
	 *
	 * @param string $hook_suffix Current admin page.
	 * @return bool
	 */
	private function is_classic_screen( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return false;
		}
		$screen = get_current_screen();
		return $screen && 0 === strpos( (string) $screen->post_type, 'digi_' ) && ! $screen->is_block_editor();
	}

	/**
	 * Behaviour shared by the boxes of every DigiCommerce post type in the classic editor.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_kit( $hook_suffix ) {
		if ( ! $this->is_classic_screen( $hook_suffix ) ) {
			return;
		}

		// Name of the old box stylesheet, empty: DigiCommerce Pro 1.3.0 and older declare their styles after it.
		wp_register_style( 'digicommerce-product-metaboxes', false, array(), DIGICOMMERCE_VERSION );

		wp_enqueue_script(
			'digicommerce-metabox-kit',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/metabox-kit.js',
			array(),
			DIGICOMMERCE_VERSION,
			true
		);

		wp_localize_script(
			'digicommerce-metabox-kit',
			'digicommerceKitVars',
			array(
				'i18n' => array(
					'removeConfirm' => __( 'Remove this entry?', 'digicommerce' ),
					'copy'          => __( 'Copy', 'digicommerce' ),
					'copied'        => __( 'Copied', 'digicommerce' ),
				),
			)
		);
	}

	/**
	 * Enqueue scripts for metaboxes
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		global $post_type;

		if ( ! $this->is_classic_screen( $hook_suffix ) || 'digi_product' !== $post_type ) {
			return;
		}

		wp_enqueue_media();

		wp_enqueue_script(
			'digicommerce-product-metaboxes',
			DIGICOMMERCE_PLUGIN_URL . 'assets/js/admin/product-metaboxes.js',
			array( 'digicommerce-metabox-kit', 'wp-api-fetch' ),
			DIGICOMMERCE_VERSION,
			true
		);

		// Localization.
		$pro_active      = class_exists( 'DigiCommerce_Pro' );
		$s3_enabled      = $pro_active && class_exists( 'DigiCommerce_Pro_S3' ) && DigiCommerce()->get_option( 'enable_s3', false );
		$license_enabled = $this->license_enabled();

		wp_localize_script(
			'digicommerce-product-metaboxes',
			'digicommerceVars',
			array(
				'ajaxurl'          => admin_url( 'admin-ajax.php' ),
				'upload_nonce'     => wp_create_nonce( 'digicommerce_upload' ),
				'delete_nonce'     => wp_create_nonce( 'wp_rest' ),
				'checkout_page_id' => DigiCommerce()->get_option( 'checkout_page_id', '' ),
				'checkout_url'     => get_permalink( DigiCommerce()->get_option( 'checkout_page_id', '' ) ),
				'currency'          => self::currency_symbol(),
				'currency_position' => DigiCommerce()->get_option( 'currency_position', 'left' ),
				'decimal_sep'       => DigiCommerce()->get_option( 'decimal_sep', '.' ),
				'pro_active'       => $pro_active,
				's3_enabled'       => $s3_enabled,
				'license_enabled'  => $license_enabled,
				'i18n'             => array(
					'uploading'          => __( 'Uploading', 'digicommerce' ),
					's3_uploading'       => __( 'Uploading to Amazon S3', 'digicommerce' ),
					'uploaded'           => __( 'Uploaded. Save the product to keep it.', 'digicommerce' ),
					'upload_failed'      => __( 'The upload failed. Try again.', 'digicommerce' ),
					'file_too_large'     => __( 'This file is larger than 100 MB.', 'digicommerce' ),
					'invalid_file'       => __( 'This type of file is not accepted.', 'digicommerce' ),
					'deleting'           => __( 'Deleting the file', 'digicommerce' ),
					'deleted'            => __( 'File deleted. Save the product to keep the change.', 'digicommerce' ),
					'delete_failed'      => __( 'The file could not be deleted. Try again.', 'digicommerce' ),
					'removeFileConfirm'  => __( 'Remove this file and delete it from your server?', 'digicommerce' ),
					'removeFileConfirmS3' => __( 'Remove this file and delete it from your Amazon S3 bucket?', 'digicommerce' ),
					'removePriceConfirm' => __( 'Remove this price?', 'digicommerce' ),
					'removePriceFilesConfirm' => __( 'Remove this price? Its files are also deleted from your server.', 'digicommerce' ),
					'removePriceFilesConfirmS3' => __( 'Remove this price? Its files are also deleted from your Amazon S3 bucket.', 'digicommerce' ),
					'semanticVersioning' => __( 'Write the version as three numbers, like 1.0.5.', 'digicommerce' ),
					'selectImages'       => __( 'Gallery images', 'digicommerce' ),
					'useImages'          => __( 'Use these images', 'digicommerce' ),
					'addImages'          => __( 'Add images', 'digicommerce' ),
					'editImages'         => __( 'Add or remove images', 'digicommerce' ),
					'unnamedFile'        => __( 'Unnamed file', 'digicommerce' ),
					/* translators: %s: version number */
					'version'            => __( 'Version %s', 'digicommerce' ),
					'chooseProductFirst' => __( 'Choose a product first', 'digicommerce' ),
					'choosePrice'        => __( 'Choose a price', 'digicommerce' ),
					'noLicensedPrice'    => __( 'No price with license keys', 'digicommerce' ),
					'unnamedPrice'       => __( 'Unnamed price', 'digicommerce' ),
					'newPath'            => __( 'New upgrade path', 'digicommerce' ),
					/* translators: 1: product name, 2: price name */
					'pathTo'             => __( 'To %1$s, %2$s', 'digicommerce' ),
					/* translators: %s: product name */
					'pathToProduct'      => __( 'To %s', 'digicommerce' ),
					'payDifference'      => __( 'Pays the difference', 'digicommerce' ),
					'fullPrice'          => __( 'Pays the full price', 'digicommerce' ),
					/* translators: %s: discount, like 20% or $10 */
					'off'                => __( '%s off', 'digicommerce' ),
					/* translators: %s: billing period */
					'renews'             => __( 'renews every %s', 'digicommerce' ),
					'periods'            => array(
						'day'   => __( 'day', 'digicommerce' ),
						'week'  => __( 'week', 'digicommerce' ),
						'month' => __( 'month', 'digicommerce' ),
						'year'  => __( 'year', 'digicommerce' ),
					),
					/* translators: 1: number, 2: unit (days, weeks, months) */
					'trial'              => __( '%1$s %2$s free', 'digicommerce' ),
					'trialUnits'         => array(
						'days'   => __( 'days', 'digicommerce' ),
						'weeks'  => __( 'weeks', 'digicommerce' ),
						'months' => __( 'months', 'digicommerce' ),
					),
					'oneSite'            => __( '1 site', 'digicommerce' ),
					/* translators: %d: number of sites */
					'sites'              => __( '%d sites', 'digicommerce' ),
					'unlimitedSites'     => __( 'unlimited sites', 'digicommerce' ),
					'oneTime'            => __( 'paid once', 'digicommerce' ),
				),
			)
		);

		// Allow Pro features to enqueue their scripts.
		do_action( 'digicommerce_enqueue_metabox_scripts', $hook_suffix );
	}
}

// Initialize the class.
DigiCommerce_Product_Metaboxes::get_instance();
