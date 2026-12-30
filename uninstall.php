<?php
/**
 * Removes the scan results and settings when the plugin is deleted, if the shop owner asked for it.
 *
 * @package SwiftSwoop\ProductDataHealthCheck
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$sws_pdh_settings = get_option( 'sws_pdh_settings', array() );
if ( ! is_array( $sws_pdh_settings ) || 'yes' !== ( $sws_pdh_settings['delete_data'] ?? 'no' ) ) {
	return;
}

global $wpdb;
// phpcs:disable WordPress.DB.DirectDatabaseQuery
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sws_pdh_findings' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sws_pdh_products' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange
$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_sws_pdh_ignored' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
$wpdb->delete( $wpdb->usermeta, array( 'meta_key' => 'sws_pdh_hide_howto' ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
// phpcs:enable
foreach ( array( 'sws_pdh_settings', 'sws_pdh_db_version', 'sws_pdh_scan', 'sws_pdh_last_scan', 'sws_pdh_needs_scan' ) as $sws_pdh_option ) {
	delete_option( $sws_pdh_option );
}
