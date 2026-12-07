<?php
/**
 * Runs when DigiCommerce is deleted from the Plugins screen. Data stays unless the owner asked for it to go.
 *
 * @package DigiCommerce
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$digicommerce_table = $wpdb->prefix . 'digicommerce';

// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The plugin keeps its settings in its own table.
$digicommerce_row = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$digicommerce_table} WHERE option_name = %s", 'digicommerce_options' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$digicommerce_options = $digicommerce_row ? maybe_unserialize( $digicommerce_row ) : array();

if ( empty( $digicommerce_options['delete_data_on_uninstall'] ) ) {
	return;
}

foreach ( array( 'digicommerce', 'digicommerce_orders', 'digicommerce_order_items', 'digicommerce_order_billing', 'digicommerce_order_meta', 'digicommerce_order_notes', 'digicommerce_sessions' ) as $digicommerce_name ) {
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$digicommerce_name}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Removes the plugin tables on request.
}

wp_clear_scheduled_hook( 'digicommerce_cleanup_sessions' );
