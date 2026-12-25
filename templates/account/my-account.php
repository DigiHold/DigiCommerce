<?php
/**
 * My Account template
 *
 * This template can be overridden by copying it to yourtheme/digicommerce/account/my-account.php
 *
 * @version 1.4.0
 */

defined( 'ABSPATH' ) || exit;

global $wpdb;

// Orders the nav shows a count for: the same statuses as the Orders section.
$orders_count = (int) $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->prepare(
		"SELECT COUNT(*) FROM {$wpdb->prefix}digicommerce_orders WHERE user_id = %d AND status IN ('processing', 'completed', 'cancelled', 'refunded')",
		$user->ID
	)
);

$sections = apply_filters(
	'digicommerce_account_sections',
	array(
		'orders'   => array(
			'title' => esc_html__( 'Orders', 'digicommerce' ),
			'icon'  => '',
			'count' => $orders_count,
		),
		'profile'  => array(
			'title' => esc_html__( 'Profile', 'digicommerce' ),
			'icon'  => '',
		),
		'security' => array(
			'title' => esc_html__( 'Security', 'digicommerce' ),
			'icon'  => '',
		),
	)
);

// The nav follows the order of a purchase: what was bought first, the account itself last; other sections sit before the profile.
$nav_order = apply_filters( 'digicommerce_account_sections_order', array( 'orders', 'subscriptions', 'licenses', 'programs', 'bookings', 'payment_methods', 'profile', 'security' ) );
$position  = array_flip( $nav_order );
$keys      = array_keys( $sections );
$fallback  = isset( $position['profile'] ) ? $position['profile'] - 0.5 : count( $nav_order );
usort(
	$keys,
	function ( $a, $b ) use ( $position, $keys, $fallback ) {
		$pa = isset( $position[ $a ] ) ? $position[ $a ] : $fallback;
		$pb = isset( $position[ $b ] ) ? $position[ $b ] : $fallback;
		if ( $pa === $pb ) {
			return array_search( $a, $keys, true ) - array_search( $b, $keys, true );
		}
		return $pa < $pb ? -1 : 1;
	}
);
$sections = array_merge( array_flip( $keys ), $sections );

// The account opens on the first entry of its nav.
$active_section = isset( $_GET['section'] ) ? sanitize_key( $_GET['section'] ) : (string) array_key_first( $sections ); // phpcs:ignore

// Who is signed in, above the nav.
$who_name  = trim( ( $billing_info['first_name'] ?? '' ) . ' ' . ( $billing_info['last_name'] ?? '' ) );
$who_name  = '' !== $who_name ? $who_name : $user->display_name;
$who_email = ! empty( $billing_info['email'] ) ? $billing_info['email'] : $user->user_email;
?>
<div class="dc alignwide">
	<div class="dc-account">
		<div class="dc-account-side">
			<p class="dc-account-who"><?php echo esc_html( $who_name ); ?><br><?php echo esc_html( $who_email ); ?></p>
			<nav class="dc-account-nav" aria-label="<?php esc_attr_e( 'Account', 'digicommerce' ); ?>">
				<ul>
					<?php foreach ( $sections as $key => $section ) : ?>
						<li>
							<a href="<?php echo esc_url( add_query_arg( 'section', $key, get_permalink() ) ); ?>"<?php echo $active_section === $key ? ' aria-current="page"' : ''; ?>>
								<?php echo esc_html( $section['title'] ); ?>
								<?php if ( ! empty( $section['count'] ) ) : ?>
									<span class="dc-count"><?php echo esc_html( number_format_i18n( (int) $section['count'] ) ); ?></span>
								<?php endif; ?>
							</a>
						</li>
					<?php endforeach; ?>
					<li class="dc-account-out"><a href="<?php echo esc_url( wp_logout_url( home_url() ) ); ?>"><?php esc_html_e( 'Log out', 'digicommerce' ); ?></a></li>
				</ul>
			</nav>
		</div>

		<div class="dc-account-main">
			<?php
			// An order opens on its own page; an order of someone else shows the list.
			if ( 'orders' === $active_section && isset( $_GET['view-order'] ) ) { // phpcs:ignore
				$order_id = absint( $_GET['view-order'] ); // phpcs:ignore
				if ( $order_id && DigiCommerce_Orders::instance()->verify_order_access( $order_id ) ) {
					DigiCommerce()->get_template(
						'account/sections/view-order.php',
						array(
							'order_data'   => DigiCommerce_Orders::instance()->get_order( $order_id ),
							'billing_info' => $billing_info,
						)
					);
				} else {
					DigiCommerce()->get_template(
						'account/sections/orders.php',
						array(
							'user' => $user,
						)
					);
				}
			} else {
				switch ( $active_section ) {
					case 'profile':
						DigiCommerce()->get_template(
							'account/sections/profile.php',
							array(
								'user'         => $user,
								'billing_info' => $billing_info,
							)
						);
						break;

					case 'orders':
						DigiCommerce()->get_template(
							'account/sections/orders.php',
							array(
								'user' => $user,
							)
						);
						break;

					case 'security':
						DigiCommerce()->get_template(
							'account/sections/security.php',
							array(
								'user' => $user,
							)
						);
						break;

					default:
						do_action( 'digicommerce_account_section_' . $active_section, $user );
						break;
				}
			}
			?>
		</div>
	</div>
</div>
