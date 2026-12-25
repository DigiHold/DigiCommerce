<?php
/**
 * Lists of WordPress for the DigiCommerce post types and taxonomies, in the look of the DigiCommerce screens.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the DigiCommerce header above the lists of products, programs, bookings and their terms, loads the
 * admin stylesheet there and adds the columns worth a glance. WordPress keeps drawing and running each list.
 */
class DigiCommerce_List_Screens {

	/**
	 * Instance of this class.
	 *
	 * @var DigiCommerce_List_Screens|null
	 */
	private static $instance = null;

	/**
	 * Address and name of the current list, empty outside the lists.
	 *
	 * @var array
	 */
	private $list = array();

	/**
	 * Get the instance of this class.
	 *
	 * @return DigiCommerce_List_Screens
	 */
	public static function instance() {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Hooks.
	 */
	private function __construct() {
		add_action( 'current_screen', array( $this, 'detect' ) );

		add_filter( 'manage_digi_product_posts_columns', array( $this, 'product_columns' ) );
		add_action( 'manage_digi_product_posts_custom_column', array( $this, 'product_column' ), 10, 2 );

		// Also on the rows quick edit draws again by AJAX, where no screen is set: each one checks its own type.
		add_filter( 'post_date_column_status', array( $this, 'date_status' ), 10, 2 );
		add_filter( 'post_date_column_time', array( $this, 'date_time' ), 10, 2 );
		add_filter( 'term_name', array( $this, 'term_name' ), 10, 2 );
	}

	/**
	 * Post types and taxonomies whose list takes the look, with the name of their tab in the header.
	 *
	 * @return array Post type or taxonomy => name.
	 */
	public static function screens() {
		$screens = array(
			'digi_product'         => __( 'Products', 'digicommerce' ),
			'digi_product_cat'     => __( 'Product categories', 'digicommerce' ),
			'digi_product_tag'     => __( 'Product tags', 'digicommerce' ),
			'digi_program'         => __( 'Programs', 'digicommerce' ),
			'digi_lesson'          => __( 'Lessons', 'digicommerce' ),
			'digi_quiz'            => __( 'Quizzes', 'digicommerce' ),
			'digi_program_section' => __( 'Sections', 'digicommerce' ),
			'digi_booking_service' => __( 'Booking services', 'digicommerce' ),
			'digi_booking_type'    => __( 'Booking types', 'digicommerce' ),
		);

		/**
		 * Lists of WordPress shown in the look of DigiCommerce, with the name of their tab in the header.
		 *
		 * @since 1.4.0
		 *
		 * @param array $screens Post type or taxonomy => name.
		 */
		return apply_filters( 'digicommerce_list_screens', $screens );
	}

	/**
	 * On a list of a DigiCommerce post type or taxonomy, hook the header, the stylesheet and the footer.
	 *
	 * @param WP_Screen $screen Current screen.
	 */
	public function detect( $screen ) {
		if ( ! $screen || ! in_array( $screen->base, array( 'edit', 'edit-tags' ), true ) ) {
			return;
		}

		$is_terms = 'edit-tags' === $screen->base;
		$key      = $is_terms ? $screen->taxonomy : $screen->post_type;
		$screens  = self::screens();
		if ( ! $key || ! isset( $screens[ $key ] ) ) {
			return;
		}

		$this->list = array(
			'url'   => $is_terms ? 'edit-tags.php?taxonomy=' . $key . '&post_type=' . $screen->post_type : 'edit.php?post_type=' . $key,
			'label' => $screens[ $key ],
		);

		add_filter( 'admin_body_class', array( $this, 'body_class' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'header' ), -100 );
		add_filter( 'views_' . $screen->id, array( $this, 'views' ) );
		add_filter( 'admin_footer_text', array( $this, 'footer_text' ), 100 );
		add_filter( 'update_footer', array( $this, 'update_footer' ), 100 );
	}

	/**
	 * Class the stylesheet scopes the look to.
	 *
	 * @param string $classes Body classes.
	 * @return string
	 */
	public function body_class( $classes ) {
		return $classes . ' digicommerce-list-screen';
	}

	/**
	 * The admin stylesheet of DigiCommerce, which holds the look of the lists.
	 */
	public function enqueue() {
		wp_enqueue_style( 'digicommerce-settings', DIGICOMMERCE_PLUGIN_URL . 'assets/css/admin/settings.css', array(), DIGICOMMERCE_VERSION );

		// On a phone the tabs scroll sideways and the list's tab comes last: bring it into view.
		wp_register_script( 'digicommerce-list-screens', false, array(), DIGICOMMERCE_VERSION, true );
		wp_enqueue_script( 'digicommerce-list-screens' );
		wp_add_inline_script( 'digicommerce-list-screens', '(function(){var n=document.querySelector(".digicommerce-list-screen-head .digicommerce-header-nav"),c=n&&n.querySelector(".is-current");if(c&&n.scrollWidth>n.clientWidth){n.scrollLeft=n.scrollWidth;n.classList.add("is-end");}})();' );
	}

	/**
	 * The header of the DigiCommerce screens, above the list, with the list as the current tab.
	 */
	public function header() {
		$list_screen = $this->list;
		echo '<div class="digicommerce-admin-wrap digicommerce-list-screen-head">';
		require DIGICOMMERCE_PLUGIN_DIR . 'admin/views/partials/header.php';
		echo '</div>';
	}

	/**
	 * Counts of the views without their brackets, as in the other lists.
	 *
	 * @param array $views View key => link.
	 * @return array
	 */
	public function views( $views ) {
		foreach ( $views as $key => $view ) {
			$views[ $key ] = preg_replace( '#<span class="count">\((.*?)\)</span>#', '<span class="count">$1</span>', $view );
		}
		return $views;
	}

	/**
	 * State above the date: none for a published entry, as in the other lists; drafts and scheduled entries keep theirs.
	 *
	 * @param string  $status State in words.
	 * @param WP_Post $post   Entry.
	 * @return string
	 */
	public function date_status( $status, $post ) {
		return ( 'publish' === $post->post_status && isset( self::screens()[ $post->post_type ] ) ) ? '' : $status;
	}

	/**
	 * Date as the other lists write it: the day and the time this year, the day and the year before.
	 *
	 * @param string  $time Date and time of WordPress.
	 * @param WP_Post $post Entry.
	 * @return string
	 */
	public function date_time( $time, $post ) {
		$timestamp = get_post_timestamp( $post );
		if ( ! $timestamp || ! isset( self::screens()[ $post->post_type ] ) ) {
			return $time;
		}

		if ( wp_date( 'Y', $timestamp ) !== wp_date( 'Y' ) ) {
			/* translators: short date with the year, in PHP date format: https://www.php.net/date */
			return esc_html( wp_date( __( 'M j, Y', 'digicommerce' ), $timestamp ) );
		}

		/* translators: short date, day and month, in PHP date format: https://www.php.net/date */
		return esc_html( wp_date( __( 'M j', 'digicommerce' ), $timestamp ) ) . ' <span class="digicommerce-list-time">' . esc_html( wp_date( get_option( 'time_format' ), $timestamp ) ) . '</span>';
	}

	/**
	 * Name of a child term without the long dashes of WordPress: the stylesheet indents it by its level instead.
	 *
	 * @param string  $name Name, padded with dashes below the top level.
	 * @param WP_Term $term Term.
	 * @return string
	 */
	public function term_name( $name, $term ) {
		if ( ! $term instanceof WP_Term || ! isset( self::screens()[ $term->taxonomy ] ) ) {
			return $name;
		}
		return preg_replace( '/^(?:&#8212; |\x{2014} )+\s*/u', '', ltrim( $name ) );
	}

	/**
	 * Sentence at the bottom of the lists, as on the other DigiCommerce screens.
	 *
	 * @return string
	 */
	public function footer_text() {
		return sprintf(
			/* translators: %s: link to the reviews of DigiCommerce on WordPress.org */
			esc_html__( 'If DigiCommerce helps you, %s helps other people find it.', 'digicommerce' ),
			'<a href="https://wordpress.org/support/plugin/digicommerce/reviews/" target="_blank" rel="noopener noreferrer">' . esc_html__( 'a review on WordPress.org', 'digicommerce' ) . '</a>'
		);
	}

	/**
	 * Versions at the bottom right of the lists.
	 *
	 * @param string $version Version text.
	 * @return string
	 */
	public function update_footer( $version ) {
		$version .= ' | DigiCommerce ' . DIGICOMMERCE_VERSION;
		if ( defined( 'DIGICOMMERCE_PRO_VERSION' ) ) {
			$version .= ' | DigiCommerce Pro ' . DIGICOMMERCE_PRO_VERSION;
		}
		return $version;
	}

	/**
	 * A Price column after the title of the products.
	 *
	 * @param array $columns Column key => name.
	 * @return array
	 */
	public function product_columns( $columns ) {
		$ordered = array();
		foreach ( $columns as $key => $name ) {
			$ordered[ $key ] = $name;
			if ( 'title' === $key ) {
				$ordered['digi_price'] = __( 'Price', 'digicommerce' );
			}
		}
		return $ordered;
	}

	/**
	 * Content of the Price column: the price or the range of the prices, a sale beside the regular price,
	 * and one quiet word for a subscription, a price the buyer names or a product given for an email.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Product ID.
	 */
	public function product_column( $column, $post_id ) {
		if ( 'digi_price' !== $column ) {
			return;
		}

		$product = DigiCommerce_Product::instance();
		$note    = '';

		if ( 'variations' === get_post_meta( $post_id, 'digi_price_mode', true ) ) {
			$variations = get_post_meta( $post_id, 'digi_price_variations', true );
			$prices     = array();
			$periods    = array();
			foreach ( is_array( $variations ) ? $variations : array() as $variation ) {
				$regular  = isset( $variation['price'] ) ? (float) $variation['price'] : 0.0;
				$sale     = isset( $variation['salePrice'] ) ? (float) $variation['salePrice'] : 0.0;
				$prices[] = ( $sale > 0 && $sale < $regular ) ? $sale : $regular;
				if ( ! empty( $variation['subscription_enabled'] ) ) {
					$periods[] = isset( $variation['subscription_period'] ) ? (string) $variation['subscription_period'] : 'month';
				}
			}

			if ( empty( $prices ) ) {
				return;
			}

			$low  = min( $prices );
			$high = max( $prices );
			if ( $low === $high ) {
				echo wp_kses_post( $this->amount( $low ) );
			} else {
				/* translators: 1: lowest price, 2: highest price */
				echo wp_kses_post( sprintf( __( '%1$s to %2$s', 'digicommerce' ), $this->amount( $low ), $this->amount( $high ) ) );
			}

			if ( $periods ) {
				$note = 1 === count( array_unique( $periods ) ) ? $this->period( $periods[0] ) : __( 'Subscription', 'digicommerce' );
			}
		} else {
			$regular = (float) get_post_meta( $post_id, 'digi_price', true );
			$sale    = (float) get_post_meta( $post_id, 'digi_sale_price', true );

			if ( $sale > 0 && $sale < $regular ) {
				echo wp_kses_post( $this->amount( $sale ) ) . ' <span class="digicommerce-list-strike">' . wp_kses_post( $product->format_price( $regular, '', true ) ) . '</span>';
			} else {
				echo wp_kses_post( $this->amount( $regular ) );
			}

			if ( get_post_meta( $post_id, 'digi_pwyw', true ) ) {
				$note = __( 'Buyer names the price', 'digicommerce' );
			} elseif ( $regular <= 0 && get_post_meta( $post_id, 'digi_free_for_email', true ) ) {
				$note = __( 'Given for an email', 'digicommerce' );
			}
		}

		if ( $note ) {
			echo '<span class="digicommerce-list-note">' . esc_html( $note ) . '</span>';
		}
	}

	/**
	 * A price in the store currency, or Free.
	 *
	 * @param float $price Price.
	 * @return string
	 */
	private function amount( $price ) {
		return $price > 0 ? DigiCommerce_Product::instance()->format_price( $price, '', true ) : esc_html__( 'Free', 'digicommerce' );
	}

	/**
	 * How often a subscription renews, in words.
	 *
	 * @param string $period day, week, month or year.
	 * @return string
	 */
	private function period( $period ) {
		$periods = array(
			'day'   => __( 'Every day', 'digicommerce' ),
			'week'  => __( 'Every week', 'digicommerce' ),
			'month' => __( 'Every month', 'digicommerce' ),
			'year'  => __( 'Every year', 'digicommerce' ),
		);
		return isset( $periods[ $period ] ) ? $periods[ $period ] : __( 'Subscription', 'digicommerce' );
	}
}

DigiCommerce_List_Screens::instance();
