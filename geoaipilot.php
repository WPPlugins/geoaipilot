<?php
/**
 * Plugin Name:       GEOAIPilot – AI Visibility Check and Fixes
 * Plugin URI:        https://geoaipilot.com/
 * Description:       Check how well AI assistants can read your site, apply three simple fixes in one click, and see which AI tools visit which pages.
 * Version:           0.1.0
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Secular Labs
 * Author URI:        https://geoaipilot.com/about
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       geoaipilot
 *
 * @package GEOAIPilot
 */

defined( 'ABSPATH' ) || exit;

define( 'GEOAIPILOT_VERSION', '0.1.0' );
define( 'GEOAIPILOT_DB', 1 );
define( 'GEOAIPILOT_SITE', 'https://geoaipilot.com' );
define( 'GEOAIPILOT_PLANS', 'https://geoaipilot.com/plans?src=wordpress' );

/**
 * Default settings. One option per site, so multisite sites never share settings.
 *
 * @return array
 */
function geoaipilot_defaults() {
	return array(
		'consent'      => 0,
		'fix_robots'   => 0,
		'fix_llms'     => 0,
		'fix_schema'   => 0,
		'recheck'      => 0,
		'mail_summary' => 0,
		'mail_drop'    => 0,
		'mail_to'      => '',
		'db'           => 0,
	);
}

/**
 * Read one setting.
 *
 * @param string $key Setting name.
 * @return mixed
 */
function geoaipilot_get( $key ) {
	$all = wp_parse_args( (array) get_option( 'geoaipilot_settings', array() ), geoaipilot_defaults() );
	return isset( $all[ $key ] ) ? $all[ $key ] : null;
}

/**
 * Change some settings.
 *
 * @param array $changes Setting name => value.
 */
function geoaipilot_set( $changes ) {
	$all = wp_parse_args( (array) get_option( 'geoaipilot_settings', array() ), geoaipilot_defaults() );
	update_option( 'geoaipilot_settings', array_merge( $all, array_intersect_key( $changes, geoaipilot_defaults() ) ) );
}

/**
 * Create the visit table and the daily clean-up for this site, once.
 * Called lazily (not only on activation) so network-activated and newly added multisite sites work too.
 */
function geoaipilot_maybe_install() {
	if ( ! wp_next_scheduled( 'geoaipilot_daily' ) ) {
		wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'geoaipilot_daily' );
	}
	if ( GEOAIPILOT_DB === (int) geoaipilot_get( 'db' ) || get_transient( 'geoaipilot_install_wait' ) ) {
		return;
	}
	global $wpdb;
	$table = $wpdb->prefix . 'geoaipilot_visits';
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	// Key stays under 767 bytes so it works on old MySQL with utf8mb4.
	dbDelta(
		"CREATE TABLE {$wpdb->prefix}geoaipilot_visits (
		day date NOT NULL,
		bot varchar(20) NOT NULL,
		path varchar(150) NOT NULL,
		hits int unsigned NOT NULL DEFAULT 0,
		PRIMARY KEY  (day,bot,path)
		) {$wpdb->get_charset_collate()};"
	);
	// Marked as installed only once the table is really there. If the database refused, nothing uses
	// the table, the plugin page says so, and this is tried again after ten minutes.
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-time check that the plugin's own table exists.
	if ( $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
		geoaipilot_set( array( 'db' => GEOAIPILOT_DB ) );
	} else {
		set_transient( 'geoaipilot_install_wait', 1, 10 * MINUTE_IN_SECONDS );
	}
}

/**
 * On activation: set up, and bring back the monthly job if the owner had it switched on before.
 */
function geoaipilot_activate() {
	geoaipilot_maybe_install();
	geoaipilot_sync_schedule();
}
register_activation_hook( __FILE__, 'geoaipilot_activate' );

/**
 * Stop this site's scheduled jobs. Settings and data stay until the plugin is deleted.
 */
function geoaipilot_deactivate() {
	foreach ( array( 'geoaipilot_daily', 'geoaipilot_monthly', 'geoaipilot_check_post' ) as $hook ) {
		wp_unschedule_hook( $hook );
	}
}
register_deactivation_hook( __FILE__, 'geoaipilot_deactivate' );

require_once __DIR__ . '/includes/crawlers.php';
require_once __DIR__ . '/includes/fixes.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/page-check.php';
if ( is_admin() ) {
	require_once __DIR__ . '/includes/admin.php';
}
