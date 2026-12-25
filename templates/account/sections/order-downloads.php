<?php
/**
 * Files of one order, one ruled line per file, for the Downloads lists of My account
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/sections/order-downloads.php
 *
 * Receives $order_data (as DigiCommerce_Orders::get_order() returns it), $with_product (the product name on each
 * line) and $show_instructions (the download instructions of each product under its files). Prints <li> only.
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

$order_id          = isset( $order_data['id'] ) ? absint( $order_data['id'] ) : 0;
$with_product      = ! empty( $with_product );
$show_instructions = ! empty( $show_instructions );

if ( ! $order_id || empty( $order_data['items'] ) || ! DigiCommerce_Orders::instance()->verify_order_access( $order_id ) ) {
	return;
}

global $wpdb;

// Each product of the order with the files it gives and its download instructions.
$groups = array();

foreach ( $order_data['items'] as $item ) {
	$product_id = isset( $item['product_id'] ) ? absint( $item['product_id'] ) : 0;
	if ( ! $product_id ) {
		continue;
	}

	$item_name = $item['name'] ?? get_the_title( $product_id );
	if ( ! empty( $item['variation_name'] ) ) {
		/* translators: 1: product name, 2: name of the chosen option */
		$item_name = sprintf( __( '%1$s, %2$s', 'digicommerce' ), $item_name, $item['variation_name'] );
	}

	// A bundle gives the files of each product it holds.
	$bundle_products = ! empty( $item['is_bundle'] ) && ! empty( $item['bundle_products'] ) && is_array( $item['bundle_products'] ) ? $item['bundle_products'] : array();
	if ( empty( $bundle_products ) ) {
		$bundle_meta = get_post_meta( $product_id, 'digi_bundle_products', true );
		if ( is_array( $bundle_meta ) ) {
			foreach ( array_filter( $bundle_meta ) as $bundle_product_id ) {
				$bundle_post = get_post( (int) $bundle_product_id );
				if ( $bundle_post ) {
					$bundle_files      = get_post_meta( $bundle_post->ID, 'digi_files', true );
					$bundle_products[] = array(
						'product_id' => $bundle_post->ID,
						'name'       => $bundle_post->post_title,
						'files'      => is_array( $bundle_files ) ? $bundle_files : array(),
					);
				}
			}
		}
	}

	if ( ! empty( $bundle_products ) ) {
		if ( $show_instructions ) {
			$groups[] = array(
				'name'         => $item_name,
				'files'        => array(),
				'instructions' => (string) get_post_meta( $product_id, 'digi_instructions', true ),
			);
		}
		foreach ( $bundle_products as $bundle_product ) {
			$bundle_product_id = isset( $bundle_product['product_id'] ) ? absint( $bundle_product['product_id'] ) : 0;
			if ( ! $bundle_product_id || empty( $bundle_product['name'] ) ) {
				continue;
			}
			$groups[] = array(
				'name'         => $bundle_product['name'],
				'files'        => isset( $bundle_product['files'] ) && is_array( $bundle_product['files'] ) ? $bundle_product['files'] : array(),
				'instructions' => (string) get_post_meta( $bundle_product_id, 'digi_instructions', true ),
			);
		}
		continue;
	}

	// The files of the chosen option when it has its own, otherwise the files of the product.
	$files = array();
	if ( 'variations' === get_post_meta( $product_id, 'digi_price_mode', true ) && ( ! empty( $item['variation_name'] ) || ! empty( $item['variation_id'] ) ) ) {
		// The price bought, by its ID so a renamed price keeps its files, by its name for older orders.
		$variation = DigiCommerce_Orders::instance()->item_price( $item );
		if ( $variation && ! empty( $variation['files'] ) && is_array( $variation['files'] ) ) {
			$files = $variation['files'];
		}
	}
	if ( empty( $files ) ) {
		$files = get_post_meta( $product_id, 'digi_files', true );
		$files = is_array( $files ) ? $files : array();
	}

	// A subscription gives its files while it runs, and until the end of the paid period once cancelled.
	if ( ! empty( $item['subscription_enabled'] ) && ! empty( $files ) ) {
		$subscription = $wpdb->get_row( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT s.status, s.next_payment FROM {$wpdb->prefix}digicommerce_subscription_items si JOIN {$wpdb->prefix}digicommerce_subscriptions s ON si.subscription_id = s.id WHERE si.order_id = %d AND si.product_id = %d LIMIT 1",
				$order_id,
				$product_id
			),
			ARRAY_A
		);
		$running      = $subscription && ( 'active' === $subscription['status'] || ( 'cancelled' === $subscription['status'] && time() < strtotime( $subscription['next_payment'] ) ) );
		if ( ! $running ) {
			$files = array();
		}
	}

	$groups[] = array(
		'name'         => $item_name,
		'files'        => $files,
		'instructions' => (string) get_post_meta( $product_id, 'digi_instructions', true ),
	);
}

foreach ( $groups as $group ) :
	// The newest file first, as the files list of the product.
	$files = array();
	foreach ( array_reverse( (array) $group['files'] ) as $file ) {
		if ( is_array( $file ) && ! empty( $file['id'] ) ) {
			$files[] = $file;
		}
	}

	foreach ( $files as $file ) :
		$file_name = ! empty( $file['itemName'] ) ? $file['itemName'] : ( ! empty( $file['name'] ) ? $file['name'] : basename( (string) ( $file['file'] ?? '' ) ) );

		// Under the name: the product when the file has a name of its own, the latest version and the size, as known.
		$named = $with_product && 0 !== strcasecmp( trim( (string) $file_name ), trim( (string) $group['name'] ) );
		$meta  = array();
		if ( $named ) {
			$meta[] = $group['name'];
		}
		if ( ! empty( $file['versions'] ) && is_array( $file['versions'] ) ) {
			$latest = '';
			foreach ( $file['versions'] as $entry ) {
				if ( ! empty( $entry['version'] ) && ( '' === $latest || version_compare( $entry['version'], $latest, '>' ) ) ) {
					$latest = (string) $entry['version'];
				}
			}
			if ( '' !== $latest ) {
				/* translators: %s: version number */
				$meta[] = sprintf( $named ? __( 'version %s', 'digicommerce' ) : __( 'Version %s', 'digicommerce' ), $latest );
			}
		}
		if ( ! empty( $file['size'] ) ) {
			$meta[] = size_format( (int) $file['size'], 1 );
		}
		?>
		<li>
			<div>
				<p class="dc-line-name"><?php echo esc_html( $file_name ); ?></p>
				<?php if ( ! empty( $meta ) ) : ?>
					<p class="dc-line-meta"><?php echo esc_html( implode( ', ', $meta ) ); ?></p>
				<?php endif; ?>
			</div>
			<button type="button" class="dc-button-secondary download-item" data-file="<?php echo esc_attr( $file['id'] ); ?>" data-order="<?php echo esc_attr( $order_id ); ?>">
				<span class="text"><?php esc_html_e( 'Download', 'digicommerce' ); ?></span>
			</button>
		</li>
		<?php
	endforeach;

	if ( $show_instructions && '' !== trim( $group['instructions'] ) ) :
		?>
		<li class="dc-instructions">
			<h3><?php esc_html_e( 'Instructions', 'digicommerce' ); ?></h3>
			<?php if ( empty( $files ) || count( $groups ) > 1 ) : ?>
				<p class="dc-line-meta"><?php echo esc_html( $group['name'] ); ?></p>
			<?php endif; ?>
			<div class="dc-instructions-text"><?php echo wp_kses_post( wpautop( esc_html( $group['instructions'] ) ) ); ?></div>
		</li>
		<?php
	endif;
endforeach;
