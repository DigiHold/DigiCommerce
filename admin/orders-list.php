<?php
/**
 * Orders list.
 *
 * @package DigiCommerce
 */

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template included from a method: its variables are local.

$views = array(
	'all'        => array( __( 'All', 'digicommerce' ), $total_all ),
	'completed'  => array( __( 'Completed', 'digicommerce' ), $total_completed ),
	'processing' => array( __( 'Processing', 'digicommerce' ), $total_processing ),
	'refunded'   => array( __( 'Refunded', 'digicommerce' ), $total_refunded ),
	'cancelled'  => array( __( 'Cancelled', 'digicommerce' ), $total_cancelled ),
	'trash'      => array( __( 'Trash', 'digicommerce' ), $total_trash ),
);

$status_labels = array(
	'completed'  => __( 'Completed', 'digicommerce' ),
	'processing' => __( 'Processing', 'digicommerce' ),
	'refunded'   => __( 'Refunded', 'digicommerce' ),
	'cancelled'  => __( 'Cancelled', 'digicommerce' ),
	'trash'      => __( 'Trash', 'digicommerce' ),
);

// Only an order waiting for something gets weight; the others step back.
$status_tones = array(
	'completed'  => 'is-quiet',
	'processing' => 'is-strong',
	'refunded'   => 'is-quiet',
	'cancelled'  => 'is-quiet',
	'trash'      => 'is-quiet',
);

$payment_labels = array(
	'stripe' => 'Stripe',
	'paypal' => 'PayPal',
	'free'   => __( 'Free', 'digicommerce' ),
);

$total_pages  = max( 1, (int) ceil( $total_items / $per_page ) );
$list_page = min( max( 1, (int) $pagenum ), $total_pages );
$first_shown  = $total_items ? ( $list_page - 1 ) * $per_page + 1 : 0;
$last_shown   = min( $total_items, $list_page * $per_page );
$this_year    = gmdate( 'Y' );
$done         = isset( $_GET['bulk_action_done'] ) ? absint( $_GET['bulk_action_done'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only a count to show.
?>
<div class="wrap digicommerce-admin-wrap">
	<?php require DIGICOMMERCE_PLUGIN_DIR . 'admin/views/partials/header.php'; ?>

	<div class="digicommerce-sheet digicommerce-list">
		<div class="digicommerce-list-head">
			<h1><?php esc_html_e( 'Orders', 'digicommerce' ); ?></h1>
			<details class="digicommerce-menu">
				<summary class="digicommerce-button-secondary"><?php esc_html_e( 'Export', 'digicommerce' ); ?></summary>
				<div class="digicommerce-menu-list">
					<a href="<?php echo esc_url( DigiCommerce_CSV_Export::url( 'orders', array( 'status' => $current_status ) ) ); ?>"><?php esc_html_e( 'Orders as a CSV file', 'digicommerce' ); ?></a>
					<a href="<?php echo esc_url( DigiCommerce_CSV_Export::url( 'customers' ) ); ?>"><?php esc_html_e( 'Customers as a CSV file', 'digicommerce' ); ?></a>
				</div>
			</details>
		</div>

		<?php if ( $done ) : ?>
			<div class="digicommerce-notice digicommerce-list-notice">
				<p>
					<?php
					$done_action = isset( $_GET['bulk_action'] ) ? sanitize_key( wp_unslash( $_GET['bulk_action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only picks the message.
					if ( 'trash' === $done_action ) {
						/* translators: %d: number of orders */
						$message = _n( '%d order moved to the trash.', '%d orders moved to the trash.', $done, 'digicommerce' );
					} elseif ( 'restore' === $done_action ) {
						/* translators: %d: number of orders */
						$message = _n( '%d order restored.', '%d orders restored.', $done, 'digicommerce' );
					} elseif ( 'delete' === $done_action ) {
						/* translators: %d: number of orders */
						$message = _n( '%d order deleted for good.', '%d orders deleted for good.', $done, 'digicommerce' );
					} else {
						/* translators: %d: number of orders */
						$message = _n( '%d order updated.', '%d orders updated.', $done, 'digicommerce' );
					}
					echo esc_html( sprintf( $message, $done ) );
					?>
				</p>
			</div>
		<?php endif; ?>

		<form id="posts-filter" method="get">
			<?php wp_nonce_field( 'digi_orders_bulk_action', '_wpnonce_bulk' ); ?>
			<input type="hidden" name="page" value="digi-orders">
			<input type="hidden" name="status" value="<?php echo esc_attr( $current_status ); ?>">

			<div class="digicommerce-list-bar">
				<ul class="digicommerce-list-views">
					<?php foreach ( $views as $view => $view_data ) : ?>
						<?php
						if ( 'trash' === $view && ! $view_data[1] && 'trash' !== $current_status ) {
							continue;
						}
						?>
						<li>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=digi-orders&status=' . $view ) ); ?>" <?php echo $view === $current_status ? 'class="is-current" aria-current="page"' : ''; ?>>
								<?php echo esc_html( $view_data[0] ); ?> <span><?php echo esc_html( number_format_i18n( (int) $view_data[1] ) ); ?></span>
							</a>
						</li>
					<?php endforeach; ?>
				</ul>
				<p class="digicommerce-list-search">
					<label class="screen-reader-text" for="post-search-input"><?php esc_html_e( 'Search orders', 'digicommerce' ); ?></label>
					<input type="search" id="post-search-input" name="s" value="<?php echo esc_attr( $search_query ); ?>" placeholder="<?php esc_attr_e( 'Search by order, name or email', 'digicommerce' ); ?>">
					<?php wp_nonce_field( 'digicommerce_orders_search', 'search_nonce', false ); ?>
					<input type="hidden" name="is_search" value="1">
				</p>
			</div>

			<div class="digicommerce-list-bulk">
				<label for="bulk-action-selector-top" class="screen-reader-text"><?php esc_html_e( 'Action on the checked orders', 'digicommerce' ); ?></label>
				<select name="action" id="bulk-action-selector-top">
					<option value="-1"><?php esc_html_e( 'Bulk actions', 'digicommerce' ); ?></option>
					<?php if ( 'trash' === $current_status ) : ?>
						<option value="restore"><?php esc_html_e( 'Restore', 'digicommerce' ); ?></option>
						<option value="delete"><?php esc_html_e( 'Delete for good', 'digicommerce' ); ?></option>
					<?php else : ?>
						<option value="mark_completed"><?php esc_html_e( 'Mark completed', 'digicommerce' ); ?></option>
						<option value="mark_processing"><?php esc_html_e( 'Mark processing', 'digicommerce' ); ?></option>
						<option value="mark_cancelled"><?php esc_html_e( 'Mark cancelled', 'digicommerce' ); ?></option>
						<option value="trash"><?php esc_html_e( 'Move to trash', 'digicommerce' ); ?></option>
					<?php endif; ?>
				</select>
				<input type="submit" id="doaction" class="button action" value="<?php esc_attr_e( 'Apply', 'digicommerce' ); ?>">
			</div>

			<table class="digicommerce-table">
				<colgroup>
					<col class="is-check">
					<col class="is-w-10">
					<col class="is-w-24">
					<col class="is-w-18">
					<col class="is-w-14">
					<col class="is-w-10">
					<col class="is-w-12">
					<col class="is-w-12">
				</colgroup>
				<thead>
					<tr>
						<td class="check-column">
							<label class="screen-reader-text" for="cb-select-all-1"><?php esc_html_e( 'Select all', 'digicommerce' ); ?></label>
							<input id="cb-select-all-1" type="checkbox">
						</td>
						<th scope="col"><?php esc_html_e( 'Order', 'digicommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Product', 'digicommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Customer', 'digicommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Date', 'digicommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Payment', 'digicommerce' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'digicommerce' ); ?></th>
						<th scope="col" class="is-end"><?php esc_html_e( 'Total', 'digicommerce' ); ?></th>
					</tr>
				</thead>
				<tbody id="the-list">
					<?php if ( ! empty( $orders ) ) : ?>
						<?php foreach ( $orders as $order ) : // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited ?>
							<?php
							$edit_link = add_query_arg(
								array(
									'action'   => 'edit',
									'id'       => $order['id'],
									'_wpnonce' => wp_create_nonce( 'edit_order_' . $order['id'] ),
								),
								admin_url( 'admin.php?page=digi-orders' )
							);
							$customer  = trim( (string) $order['first_name'] . ' ' . (string) $order['last_name'] );
							$product   = (string) $order['first_item'];
							$others    = max( 0, (int) $order['item_count'] - 1 );
							$timestamp = strtotime( $order['date_created'] );
							$status    = (string) $order['status'];
							$method    = (string) $order['payment_method'];
							?>
							<tr id="order-<?php echo esc_attr( $order['id'] ); ?>">
								<th scope="row" class="check-column">
									<label class="screen-reader-text" for="cb-select-<?php echo esc_attr( $order['id'] ); ?>">
										<?php
										/* translators: %s: order number */
										echo esc_html( sprintf( __( 'Select order %s', 'digicommerce' ), $order['order_number'] ) );
										?>
									</label>
									<input id="cb-select-<?php echo esc_attr( $order['id'] ); ?>" type="checkbox" name="post[]" value="<?php echo esc_attr( $order['id'] ); ?>">
								</th>
								<td><a class="digicommerce-row-link" href="<?php echo esc_url( $edit_link ); ?>"><?php echo esc_html( $order['order_number'] ); ?></a></td>
								<td class="is-quiet" title="<?php echo esc_attr( $product ); ?>">
									<?php
									echo esc_html( $product );
									if ( $others ) {
										/* translators: %d: number of other products in the order */
										echo ' <span class="is-time">' . esc_html( sprintf( _n( 'and %d more', 'and %d more', $others, 'digicommerce' ), $others ) ) . '</span>';
									}
									?>
								</td>
								<td title="<?php echo esc_attr( $order['email'] ); ?>"><?php echo esc_html( '' !== $customer ? $customer : (string) $order['email'] ); ?></td>
								<td class="is-hide-phone">
									<?php if ( gmdate( 'Y', $timestamp ) === $this_year ) : ?>
										<?php echo esc_html( date_i18n( __( 'M j', 'digicommerce' ), $timestamp ) ); ?>
										<span class="is-time"><?php echo esc_html( date_i18n( get_option( 'time_format' ), $timestamp ) ); ?></span>
									<?php else : ?>
										<?php // An order of an earlier year shows its year instead of its time. ?>
										<?php echo esc_html( date_i18n( __( 'M j, Y', 'digicommerce' ), $timestamp ) ); ?>
									<?php endif; ?>
								</td>
								<td class="is-quiet is-hide-phone"><?php echo esc_html( isset( $payment_labels[ $method ] ) ? $payment_labels[ $method ] : ucfirst( $method ) ); ?></td>
								<td><span class="digicommerce-status <?php echo esc_attr( isset( $status_tones[ $status ] ) ? $status_tones[ $status ] : '' ); ?>"><?php echo esc_html( isset( $status_labels[ $status ] ) ? $status_labels[ $status ] : ucfirst( $status ) ); ?></span></td>
								<td class="is-figure<?php echo in_array( $status, array( 'refunded', 'cancelled', 'trash' ), true ) ? ' is-quiet' : ''; ?>">
									<?php
									$amount = DigiCommerce_Product::instance()->format_price( $order['total'], 'total' );
									echo 'refunded' === $status ? '<span class="is-strike">' . wp_kses_post( $amount ) . '</span>' : wp_kses_post( $amount );
									?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php else : ?>
						<tr class="is-empty">
							<td colspan="8">
								<?php
								if ( '' !== $search_query ) {
									esc_html_e( 'No order matches this search.', 'digicommerce' );
								} elseif ( 'all' === $current_status ) {
									esc_html_e( 'No orders yet. They show here from the first sale.', 'digicommerce' );
								} else {
									esc_html_e( 'No orders with this status.', 'digicommerce' );
								}
								?>
							</td>
						</tr>
					<?php endif; ?>
				</tbody>
			</table>
		</form>

		<div class="digicommerce-list-foot">
			<span>
				<?php
				/* translators: 1: first order shown, 2: last order shown, 3: number of orders */
				echo esc_html( sprintf( _n( '%1$s to %2$s of %3$s order', '%1$s to %2$s of %3$s orders', $total_items, 'digicommerce' ), number_format_i18n( $first_shown ), number_format_i18n( $last_shown ), number_format_i18n( $total_items ) ) );
				?>
			</span>
			<?php if ( $total_pages > 1 ) : ?>
				<div class="digicommerce-list-pages">
					<?php
					$pages = array(
						'prev' => array( $list_page - 1, __( 'Previous page', 'digicommerce' ), 'm10 4-4 4 4 4' ),
						'next' => array( $list_page + 1, __( 'Next page', 'digicommerce' ), 'm6 4 4 4-4 4' ),
					);
					foreach ( $pages as $target ) :
						$enabled = $target[0] >= 1 && $target[0] <= $total_pages;
						$url     = add_query_arg(
							array(
								'paged'    => $target[0],
								'_wpnonce' => wp_create_nonce( 'digi_orders_pagination' ),
							),
							remove_query_arg( array( 'bulk_action_done', 'bulk_action' ) )
						);
						?>
						<a class="digicommerce-button-secondary" href="<?php echo esc_url( $enabled ? $url : '#' ); ?>" aria-label="<?php echo esc_attr( $target[1] ); ?>" <?php echo $enabled ? '' : 'aria-disabled="true" tabindex="-1"'; ?>>
							<svg viewBox="0 0 16 16" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="<?php echo esc_attr( $target[2] ); ?>"/></svg>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
	</div>
</div>
