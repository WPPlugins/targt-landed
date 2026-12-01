<?php
/**
 * Runs when the plugin is deleted. Landed's data (suppliers, costs, purchase orders) is kept
 * unless the store owner ticked "Delete all Landed data when I delete the plugin" in Settings,
 * so deleting and reinstalling never loses anything by accident.
 * WooCommerce data (orders, products, stock) is never touched.
 */
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

wp_clear_scheduled_hook( 'landed_daily' );
wp_clear_scheduled_hook( 'landed_recalculate_once' );
wp_clear_scheduled_hook( 'landed_weekly_digest' );
// Left over from versions before 0.3.0.
delete_transient( 'landed_allowed_ids' );
delete_transient( 'landed_update_info' );
delete_site_transient( 'landed_update_info' );

$landed_settings = get_option( 'landed_settings', array() );
if ( empty( $landed_settings['delete_on_uninstall'] ) ) {
	return;
}

global $wpdb;
foreach ( array( 'suppliers', 'products', 'forecast', 'stock_log', 'pos', 'po_items' ) as $landed_table ) {
	// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom/WC Analytics tables named from $wpdb->prefix; values prepared.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'landed_' . $landed_table ) );
	// phpcs:enable
}
foreach ( array( 'landed_settings', 'landed_license', 'landed_db_version', 'landed_last_run', 'landed_po_seq', 'landed_setup_hidden' ) as $landed_option ) {
	delete_option( $landed_option );
}
delete_metadata( 'user', 0, 'landed_sales_view', '', true );
