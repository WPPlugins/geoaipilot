<?php
/**
 * AI crawler names, the matcher and the visit log (daily counts only: bot, day, path).
 *
 * @package GEOAIPilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * AI tools that fetch pages and identify themselves in the user agent.
 *
 * @return string[]
 */
function geoaipilot_crawlers() {
	return (array) apply_filters(
		'geoaipilot_crawlers',
		array( 'GPTBot', 'OAI-SearchBot', 'ChatGPT-User', 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'PerplexityBot', 'Perplexity-User', 'CCBot', 'Bytespider' )
	);
}

/**
 * Names used in robots.txt. Google-Extended and Applebot-Extended are robots.txt names only:
 * no request ever carries them, so they are not in the visit log.
 *
 * @return string[]
 */
function geoaipilot_robots_tokens() {
	return array_merge( geoaipilot_crawlers(), array( 'Google-Extended', 'Applebot-Extended' ) );
}

/**
 * Which AI crawler, if any, a user agent names. One pattern check per call.
 *
 * @param string $ua User agent.
 * @return string Crawler name or ''.
 */
function geoaipilot_match_crawler( $ua ) {
	static $names = null, $pattern = '';
	if ( null === $names ) {
		$names   = geoaipilot_crawlers();
		$pattern = '/' . implode( '|', array_map( 'preg_quote', $names ) ) . '/i';
	}
	if ( '' === (string) $ua || ! $names || ! preg_match( $pattern, $ua, $m ) ) {
		return '';
	}
	foreach ( $names as $name ) {
		if ( 0 === strcasecmp( $name, $m[0] ) ) {
			return $name;
		}
	}
	return '';
}

/**
 * Count a front-end request from an AI crawler. Nothing is written for ordinary visitors.
 * Stored: crawler name, day, path (no query string). No IP address, no full user agent.
 * Requests for pages that do not exist are not counted, and each crawler gets at most 200 different
 * pages a day (the rest are added up under one row), so made-up addresses cannot fill the table.
 *
 * @param bool|string $force True to count even when WordPress has no page at this address (used for /llms.txt).
 */
function geoaipilot_log_visit( $force = false ) {
	if ( empty( $_SERVER['HTTP_USER_AGENT'] ) || ( true !== $force && is_404() ) ) {
		return;
	}
	$bot = geoaipilot_match_crawler( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) );
	if ( '' === $bot ) {
		return;
	}
	geoaipilot_maybe_install();
	if ( GEOAIPILOT_DB !== (int) geoaipilot_get( 'db' ) ) {
		return;
	}
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	$path = '' === $path ? '/' : substr( $path, 0, 150 );
	$bot  = substr( $bot, 0, 20 );
	$day  = current_time( 'Y-m-d' );
	global $wpdb;
	$table = $wpdb->prefix . 'geoaipilot_visits';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one indexed count on the plugin's own table.
	$pages = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE day = %s AND bot = %s', $table, $day, $bot ) );
	if ( $pages >= (int) apply_filters( 'geoaipilot_max_pages_per_day', 200 ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- as above.
		$known = $wpdb->get_var( $wpdb->prepare( 'SELECT hits FROM %i WHERE day = %s AND bot = %s AND path = %s', $table, $day, $bot, $path ) );
		if ( null === $known ) {
			$path = '(other pages)';
		}
	}
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- single-row counter upsert on the plugin's own table.
	$wpdb->query(
		$wpdb->prepare(
			'INSERT INTO %i (day, bot, path, hits) VALUES (%s, %s, %s, 1) ON DUPLICATE KEY UPDATE hits = hits + 1',
			$table,
			$day,
			$bot,
			$path
		)
	);
}
add_action( 'template_redirect', 'geoaipilot_log_visit', 0 );

/**
 * Daily clean-up: visit counts older than 90 days are deleted.
 */
function geoaipilot_prune() {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- clean-up of the plugin's own table.
	$wpdb->query(
		$wpdb->prepare(
			'DELETE FROM %i WHERE day < %s',
			$wpdb->prefix . 'geoaipilot_visits',
			gmdate( 'Y-m-d', time() - 90 * DAY_IN_SECONDS )
		)
	);
}
add_action( 'geoaipilot_daily', 'geoaipilot_prune' );

/**
 * Visit counts since a number of days ago, biggest first.
 *
 * @param int $days Days back.
 * @return array[] Rows with bot, path, hits.
 */
function geoaipilot_visits( $days ) {
	if ( GEOAIPILOT_DB !== (int) geoaipilot_get( 'db' ) ) {
		return array();
	}
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- small report read from the plugin's own table.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT bot, path, SUM(hits) AS hits FROM %i WHERE day >= %s GROUP BY bot, path ORDER BY hits DESC LIMIT 500',
			$wpdb->prefix . 'geoaipilot_visits',
			gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS )
		),
		ARRAY_A
	);
	return $rows ? $rows : array();
}

/**
 * Total visits per crawler from visit rows.
 *
 * @param array[] $rows Rows from geoaipilot_visits().
 * @return int[] Crawler name => visits.
 */
function geoaipilot_visit_totals( $rows ) {
	$totals = array();
	foreach ( $rows as $row ) {
		$totals[ $row['bot'] ] = ( isset( $totals[ $row['bot'] ] ) ? $totals[ $row['bot'] ] : 0 ) + (int) $row['hits'];
	}
	arsort( $totals );
	return $totals;
}
