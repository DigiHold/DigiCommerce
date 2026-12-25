<?php
/**
 * Order confirmation email template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/emails/order-confirmation.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$order = DigiCommerce_Orders::instance()->get_order( $order_id ); // phpcs:ignore
if ( ! $order ) {
	return;
}

$emails     = DigiCommerce_Emails::instance();
$first_name = $order['billing_details']['first_name'] ?? '';
$order_date = date_i18n( get_option( 'date_format' ), strtotime( $order['date_created'] ) );

// One download line per file, with a link that works for a week.
$file_line = static function ( $file, $product_name ) use ( $order_id ) {
	if ( empty( $file['id'] ) ) {
		return null;
	}
	$url = DigiCommerce_Files::instance()->generate_secure_download_url( $file['id'], $order_id, true );
	if ( ! $url ) {
		return null;
	}
	$version = '';
	if ( ! empty( $file['versions'] ) && is_array( $file['versions'] ) ) {
		foreach ( $file['versions'] as $entry ) {
			if ( ! empty( $entry['version'] ) && ( '' === $version || version_compare( $entry['version'], $version, '>' ) ) ) {
				$version = (string) $entry['version'];
			}
		}
	}
	$name = $file['itemName'] ?? $file['name'] ?? _x( 'Download', 'name of a file', 'digicommerce' );
	// The grey line names the product only when the file has a name of its own.
	$same = 0 === strcasecmp( trim( (string) $name ), trim( (string) $product_name ) );
	return array(
		'name'   => $name,
		'meta'   => array(
			$same ? '' : $product_name,
			/* translators: %s: version number of the file */
			'' !== $version ? ( $same ? sprintf( __( 'Version %s', 'digicommerce' ), $version ) : sprintf( __( 'version %s', 'digicommerce' ), $version ) ) : '',
			! empty( $file['size'] ) ? size_format( (int) $file['size'] ) : '',
		),
		'button' => array( $url, __( 'Download', 'digicommerce' ) ),
	);
};

// The latest file of a product, the files of the bought price, every file of a bundle; the instructions under them.
$downloads = array();
foreach ( $order['items'] as $item ) {
	$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
	if ( ! $product_id ) {
		continue;
	}

	// A bundle lists the products it holds; older orders only have them in the product.
	$bundle = ( ! empty( $item['is_bundle'] ) && ! empty( $item['bundle_products'] ) && is_array( $item['bundle_products'] ) ) ? $item['bundle_products'] : array();
	if ( ! $bundle ) {
		$bundle_meta = get_post_meta( $product_id, 'digi_bundle_products', true );
		if ( is_array( $bundle_meta ) ) {
			foreach ( array_filter( $bundle_meta ) as $bundle_product_id ) {
				$bundle_post = get_post( (int) $bundle_product_id );
				if ( $bundle_post ) {
					$bundle_files = get_post_meta( $bundle_post->ID, 'digi_files', true );
					$bundle[]     = array(
						'product_id' => $bundle_post->ID,
						'name'       => $bundle_post->post_title,
						'files'      => is_array( $bundle_files ) ? $bundle_files : array(),
					);
				}
			}
		}
	}

	if ( $bundle ) {
		foreach ( $bundle as $bundle_product ) {
			$bundle_product_id = isset( $bundle_product['product_id'] ) ? (int) $bundle_product['product_id'] : 0;
			if ( ! $bundle_product_id || empty( $bundle_product['name'] ) ) {
				continue;
			}
			$lines = array();
			foreach ( (array) ( $bundle_product['files'] ?? array() ) as $file ) {
				$line = $file_line( $file, $bundle_product['name'] );
				if ( $line ) {
					$lines[] = $line;
				}
			}
			$instructions = $emails->instructions( $bundle_product_id );
			if ( ! $lines && $instructions ) {
				$lines[] = array( 'name' => $bundle_product['name'] );
			}
			if ( $lines ) {
				$lines[ count( $lines ) - 1 ]['below'] = $instructions;
				$downloads                             = array_merge( $downloads, $lines );
			}
		}
		$instructions = $emails->instructions( $product_id );
		if ( $instructions ) {
			$downloads[] = array(
				'name'  => $item['name'],
				'below' => $instructions,
			);
		}
		continue;
	}

	$product_name = $item['name'] . ( ! empty( $item['variation_name'] ) ? ', ' . $item['variation_name'] : '' );
	$files        = array();
	if ( 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) && ( ! empty( $item['variation_name'] ) || ! empty( $item['variation_id'] ) ) ) {
		// The price bought, by its ID so a renamed price keeps its files, by its name for older orders.
		$variation = DigiCommerce_Orders::instance()->item_price( $item );
		if ( $variation && ! empty( $variation['files'] ) && is_array( $variation['files'] ) ) {
			$files = $variation['files'];
		}
	}
	if ( ! $files ) {
		$files = wp_cache_get( 'product_files_' . $product_id, 'digicommerce_files' );
		if ( false === $files ) {
			$files = get_post_meta( $product_id, 'digi_files', true );
			if ( ! empty( $files ) && is_array( $files ) ) {
				wp_cache_set( 'product_files_' . $product_id, $files, 'digicommerce_files', HOUR_IN_SECONDS );
			}
		}
	}

	$line         = ( ! empty( $files ) && is_array( $files ) ) ? $file_line( end( $files ), $product_name ) : null;
	$instructions = $emails->instructions( $product_id );
	if ( ! $line && $instructions ) {
		$line = array( 'name' => $product_name );
	}
	if ( $line ) {
		$line['below'] = $instructions;
		$downloads[]   = $line;
	}
}

// License keys made by this order.
$order_licenses = array();
if ( class_exists( 'DigiCommerce_Pro_License' ) ) {
	$licenses       = DigiCommerce_Pro_License::instance()->get_user_licenses(
		$order['user_id'],
		array(
			'status'  => array( 'active', 'expired' ),
			'orderby' => 'date_created',
			'order'   => 'DESC',
		)
	);
	$order_licenses = array_filter(
		(array) $licenses,
		function ( $license ) use ( $order_id ) {
			return (int) $license['order_id'] === (int) $order_id;
		}
	);
}

$account_page_id = DigiCommerce()->get_option( 'account_page_id' );
$account_url     = $account_page_id ? get_permalink( $account_page_id ) : '';
$order_url       = $account_url ? add_query_arg(
	array(
		'section'    => 'orders',
		'view-order' => $order_id,
	),
	$account_url
) : '';

$heading = (float) $order['total'] > 0 ? __( 'Payment received', 'digicommerce' ) : __( 'Order confirmed', 'digicommerce' );
if ( '' !== $first_name ) {
	/* translators: %1$s: customer first name, %2$s: order number, %3$s: order date */
	$intro = sprintf( __( 'Thank you for your order, %1$s. Here is your receipt for order %2$s, placed on %3$s.', 'digicommerce' ), $first_name, $order['order_number'], $order_date );
} else {
	/* translators: %1$s: order number, %2$s: order date */
	$intro = sprintf( __( 'Thank you for shopping with us. Here is your receipt for order %1$s, placed on %2$s.', 'digicommerce' ), $order['order_number'], $order_date );
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( get_bloginfo( 'language' ) ); ?>">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<meta name="x-apple-disable-message-reformatting">
	<meta name="color-scheme" content="light">
	<meta name="supported-color-schemes" content="light">
	<title><?php echo esc_html( $heading ); ?></title>
	<style type="text/css">
		<?php echo wp_strip_all_tags( $emails->get_styles() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSS content needs to remain unescaped for email styling to work properly ?>
	</style>
</head>
<body style="margin:0;padding:0;background-color:#ffffff;">
	<?php
	echo wp_kses_post( $emails->start( $intro ) );
	echo wp_kses_post( $emails->title( $heading, $intro ) );

	if ( $downloads ) {
		echo wp_kses_post( $emails->heading( __( 'Downloads', 'digicommerce' ) ) );
		echo wp_kses_post( $emails->lines( $downloads ) );
		echo wp_kses_post( $emails->note( __( 'These links work for 7 days. After that, download your files from your account.', 'digicommerce' ) ) );
	}

	if ( $order_licenses ) {
		echo wp_kses_post( $emails->heading( _n( 'License key', 'License keys', count( $order_licenses ), 'digicommerce' ) ) );
		foreach ( $order_licenses as $license ) {
			echo wp_kses_post( $emails->subheading( $license['product_name'] ) );
			echo wp_kses_post( $emails->code( $license['license_key'] ) );
			/* translators: %s: product name */
			$note = sprintf( __( 'Enter it on your site to receive the updates of %s.', 'digicommerce' ), $license['product_name'] );
			/** This filter is documented in templates/account/sections/view-order.php */
			echo wp_kses_post( $emails->note( apply_filters( 'digicommerce_license_key_note', $note, $license, 'email' ) ) );
		}
		if ( $account_url ) {
			echo '<p style="margin:12px 0 0;font-size:14px;">' . wp_kses_post( $emails->link( add_query_arg( 'section', 'licenses', $account_url ), __( 'Manage your licenses', 'digicommerce' ) ) ) . '</p>';
		}
	}

	echo wp_kses_post( $emails->order_receipt( $order, $emails->status_label( $order['status'] ), __( 'Total paid', 'digicommerce' ) ) );

	if ( $order_url ) {
		echo wp_kses_post( $emails->spacer( 28 ) . $emails->button( $order_url, __( 'View your order', 'digicommerce' ) ) );
	}

	echo wp_kses_post( $emails->order_billing( $order, true ) );

	echo wp_kses_post( $emails->end() );
	?>
</body>
</html>
