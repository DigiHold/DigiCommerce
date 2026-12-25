<?php
/**
 * Runs when DigiCommerce is deleted from the Plugins screen. Data stays unless the owner asked for it to go.
 *
 * @package DigiCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Removes the data of DigiCommerce from the current site, when its owner asked for it.
 */
function digicommerce_uninstall_site() {
	global $wpdb;

	$table = $wpdb->prefix . 'digicommerce';
	$row   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s", 'digicommerce_options' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- The plugin keeps its settings in its own table.
	$options = $row ? maybe_unserialize( $row ) : array();
	if ( empty( $options['delete_data_on_uninstall'] ) ) {
		return;
	}

	// Every table of the shop, those of DigiCommerce Pro included: orders, subscriptions, licenses, bookings, carts.
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'digicommerce' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( $tables as $name ) {
		$wpdb->query( "DROP TABLE IF EXISTS `{$name}`" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Names listed from this site's own DigiCommerce tables.
	}

	// Products, courses, pages and the files sold stay, as the setting says.

	// Options and transients of the plugin. Billing details of users stay: other shop plugins share those keys.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'digicommerce_' ) . '%', $wpdb->esc_like( '_transient_digicommerce_' ) . '%', $wpdb->esc_like( '_transient_timeout_digicommerce_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Scheduled tasks of DigiCommerce and DigiCommerce Pro.
	foreach ( (array) _get_cron_array() as $events ) {
		foreach ( array_keys( (array) $events ) as $hook ) {
			if ( 0 === strpos( $hook, 'digicommerce_' ) ) {
				wp_unschedule_hook( $hook );
			}
		}
	}
}

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $digicommerce_site ) {
		switch_to_blog( $digicommerce_site );
		digicommerce_uninstall_site();
		restore_current_blog();
	}
} else {
	digicommerce_uninstall_site();
}

// Answer to the email offer, deleted whatever the owner chose for the shop data.
require_once __DIR__ . '/includes/admin/class-digicommerce-offer.php';
DigiCommerce_Offer::forget();
