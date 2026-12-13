<?php
/**
 * Runs when the plugin is deleted: removes its options, table, post meta and scheduled jobs on every site.
 *
 * @package GEOAIPilot
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

/**
 * Remove everything the plugin stored for the current site.
 */
function geoaipilot_uninstall_site() {
	global $wpdb;
	foreach ( array( 'geoaipilot_settings', 'geoaipilot_audit', 'geoaipilot_history' ) as $option ) {
		delete_option( $option );
	}
	foreach ( array( 'geoaipilot_daily', 'geoaipilot_monthly', 'geoaipilot_check_post' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
	delete_post_meta_by_key( '_geoaipilot_check' );
	delete_transient( 'geoaipilot_retried' );
	delete_transient( 'geoaipilot_install_wait' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing the plugin's own table.
	$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'geoaipilot_visits' ) );
}

if ( is_multisite() ) {
	// shortcut: all sites in one request; fine for ordinary networks, very large ones would need batching.
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $geoaipilot_site_id ) {
		switch_to_blog( $geoaipilot_site_id );
		geoaipilot_uninstall_site();
		restore_current_blog();
	}
} else {
	geoaipilot_uninstall_site();
}
