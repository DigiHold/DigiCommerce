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
	$row   = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$table} WHERE option_name = %s", 'digicommerce_options' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The plugin keeps its settings in its own table.
	$options = $row ? maybe_unserialize( $row ) : array();
	if ( empty( $options['delete_data_on_uninstall'] ) ) {
		return;
	}

	foreach ( array( 'digicommerce', 'digicommerce_orders', 'digicommerce_order_items', 'digicommerce_order_billing', 'digicommerce_order_meta', 'digicommerce_order_notes', 'digicommerce_sessions' ) as $name ) {
		$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$name}" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Removes the plugin tables on request.
	}

	// Products with their meta and terms.
	foreach ( get_posts( array( 'post_type' => 'digi_product', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $product_id ) {
		wp_delete_post( $product_id, true );
	}
	// The taxonomies are not registered while uninstalling, so their terms go by query.
	$terms = $wpdb->get_col( "SELECT term_id FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ( 'digi_product_cat', 'digi_product_tag' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE r FROM {$wpdb->term_relationships} r JOIN {$wpdb->term_taxonomy} t ON t.term_taxonomy_id = r.term_taxonomy_id WHERE t.taxonomy IN ( 'digi_product_cat', 'digi_product_tag' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE FROM {$wpdb->term_taxonomy} WHERE taxonomy IN ( 'digi_product_cat', 'digi_product_tag' )" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	foreach ( array_map( 'intval', $terms ) as $term_id ) {
		if ( ! $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE term_id = %d", $term_id ) ) ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->terms, array( 'term_id' => $term_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->delete( $wpdb->termmeta, array( 'term_id' => $term_id ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
	}

	// Options and transients of the plugin. Billing details of users stay: other shop plugins share those keys.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( 'digicommerce_' ) . '%', $wpdb->esc_like( '_transient_digicommerce_' ) . '%', $wpdb->esc_like( '_transient_timeout_digicommerce_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

	// Files sold by the shop.
	$folder = trailingslashit( wp_upload_dir()['basedir'] ) . 'digicommerce-files';
	if ( is_dir( $folder ) ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( WP_Filesystem() ) {
			global $wp_filesystem;
			$wp_filesystem->rmdir( $folder, true );
		}
	}

	foreach ( array( 'digicommerce_cleanup_sessions', 'digicommerce_daily_tasks' ) as $hook ) {
		wp_clear_scheduled_hook( $hook );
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
