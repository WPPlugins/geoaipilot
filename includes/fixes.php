<?php
/**
 * The three one-click fixes. Each is a switch in the settings: nothing is written to disk,
 * so turning a switch off undoes the fix completely.
 *
 * @package GEOAIPilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Name of an active SEO plugin that already outputs organisation details, or ''.
 *
 * @return string
 */
function geoaipilot_seo_plugin() {
	$known = array(
		'WPSEO_VERSION'     => 'Yoast SEO',
		'RANK_MATH_VERSION' => 'Rank Math',
		'AIOSEO_VERSION'    => 'All in One SEO',
		'SEOPRESS_VERSION'  => 'SEOPress',
	);
	foreach ( $known as $constant => $name ) {
		if ( defined( $constant ) ) {
			return $name;
		}
	}
	return '';
}

/**
 * What already provides /llms.txt, or ''.
 * shortcut: knows the Yoast and Rank Math switches and a file on disk; anything else is caught
 * by the live request made before the fix is switched on (see geoaipilot_llms_served()).
 *
 * @return string
 */
function geoaipilot_other_llms() {
	$yoast = get_option( 'wpseo' );
	if ( defined( 'WPSEO_VERSION' ) && is_array( $yoast ) && ! empty( $yoast['enable_llms_txt'] ) ) {
		return 'Yoast SEO';
	}
	if ( defined( 'RANK_MATH_VERSION' ) && in_array( 'llms-txt', (array) get_option( 'rank_math_modules', array() ), true ) ) {
		return 'Rank Math';
	}
	if ( file_exists( ABSPATH . 'llms.txt' ) ) {
		return __( 'a file on your server', 'geoaipilot' );
	}
	return '';
}

/**
 * Whether the site answers /llms.txt right now: true, false, or null when the site could not reach itself.
 *
 * @return bool|null
 */
function geoaipilot_llms_served() {
	$res = wp_remote_get(
		home_url( '/llms.txt' ),
		array(
			'timeout'   => 8,
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for a site requesting itself.
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
		)
	);
	if ( is_wp_error( $res ) ) {
		return null;
	}
	$type = (string) wp_remote_retrieve_header( $res, 'content-type' );
	return 200 === wp_remote_retrieve_response_code( $res ) && ( false !== stripos( $type, 'text/plain' ) || false !== stripos( $type, 'markdown' ) );
}

/**
 * The HTTP status this site gives for its own /robots.txt, or 0 when the site could not reach itself.
 *
 * @return int
 */
function geoaipilot_robots_status() {
	$res = wp_remote_get(
		home_url( '/robots.txt' ),
		array(
			'timeout'   => 8,
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for a site requesting itself.
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
		)
	);
	return is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );
}

/**
 * Fix 1: name the AI crawlers in WordPress's own robots.txt and allow them.
 * Crawlers already named by another rule are left alone. Does nothing when the site asks search engines to stay away.
 *
 * @param string $output Robots.txt so far.
 * @param bool   $is_public Whether the site is visible to search engines.
 * @return string
 */
function geoaipilot_robots_txt( $output, $is_public ) {
	if ( ! $is_public || ! geoaipilot_get( 'fix_robots' ) ) {
		return $output;
	}
	$lines = '';
	foreach ( geoaipilot_robots_tokens() as $token ) {
		if ( ! preg_match( '/^\s*user-agent:\s*' . preg_quote( $token, '/' ) . '\s*$/mi', $output ) ) {
			$lines .= 'User-agent: ' . $token . "\n";
		}
	}
	if ( '' === $lines ) {
		return $output;
	}
	$path = (string) wp_parse_url( site_url(), PHP_URL_PATH );
	return rtrim( $output ) . "\n\n# Added by GEOAIPilot: AI assistants may read this site\n" . $lines
		. "Allow: /\nDisallow: {$path}/wp-admin/\nAllow: {$path}/wp-admin/admin-ajax.php\n";
}
add_filter( 'robots_txt', 'geoaipilot_robots_txt', 99, 2 );

/**
 * The text of the generated llms.txt: site name, tagline and links to the main pages.
 *
 * @return string
 */
function geoaipilot_llms_text() {
	$strip = static function ( $text ) {
		return trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( html_entity_decode( (string) $text, ENT_QUOTES, 'UTF-8' ) ) ) );
	};
	$out   = '# ' . $strip( get_bloginfo( 'name' ) ) . "\n";
	if ( '' !== $strip( get_bloginfo( 'description' ) ) ) {
		$out .= "\n> " . $strip( get_bloginfo( 'description' ) ) . "\n";
	}
	$groups = array(
		'page'    => array( __( 'Pages', 'geoaipilot' ), 20, 'menu_order' ),
		'product' => array( __( 'Products', 'geoaipilot' ), 20, 'date' ),
		'post'    => array( __( 'Latest posts', 'geoaipilot' ), 10, 'date' ),
	);
	// Shop pages that say nothing about the business (cart, checkout, account) are left out.
	$skip = function_exists( 'wc_get_page_id' ) ? array_filter( array_map( 'wc_get_page_id', array( 'cart', 'checkout', 'myaccount' ) ), static function ( $id ) {
		return $id > 0;
	} ) : array();
	foreach ( $groups as $type => $group ) {
		if ( ! post_type_exists( $type ) ) {
			continue;
		}
		$posts = get_posts(
			array(
				'post_type'    => $type,
				'numberposts'  => $group[1],
				'orderby'      => $group[2],
				'order'        => 'menu_order' === $group[2] ? 'ASC' : 'DESC',
				'has_password' => false,
			)
		);
		if ( ! $posts ) {
			continue;
		}
		$out .= "\n## " . $group[0] . "\n\n";
		foreach ( $posts as $post ) {
			if ( in_array( $post->ID, $skip, true ) ) {
				continue;
			}
			$title = str_replace( array( '[', ']' ), '', $strip( get_the_title( $post ) ) );
			$out  .= '- [' . ( '' === $title ? get_permalink( $post ) : $title ) . '](' . get_permalink( $post ) . ")\n";
		}
	}
	return (string) apply_filters( 'geoaipilot_llms_txt', $out );
}

/**
 * Fix 2: answer /llms.txt. Checked against the request path, so it needs no rewrite rule
 * and works with any permalink setting whenever the web server passes the request to WordPress.
 */
function geoaipilot_serve_llms() {
	if ( ! geoaipilot_get( 'fix_llms' ) || empty( $_SERVER['REQUEST_URI'] ) || geoaipilot_other_llms() ) {
		return;
	}
	$path = (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH );
	if ( wp_parse_url( home_url( '/llms.txt' ), PHP_URL_PATH ) !== $path ) {
		return;
	}
	geoaipilot_log_visit( true );
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text response; tags are stripped in geoaipilot_llms_text().
	echo geoaipilot_llms_text();
	exit;
}
add_action( 'template_redirect', 'geoaipilot_serve_llms', 1 );

/**
 * Basic organisation details from the site's own settings.
 *
 * @return array
 */
function geoaipilot_schema_data() {
	$data = array(
		'@context' => 'https://schema.org',
		'@type'    => 'Organization',
		'name'     => wp_strip_all_tags( html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) ),
		'url'      => home_url( '/' ),
	);
	$logo = get_theme_mod( 'custom_logo' ) ? wp_get_attachment_image_url( (int) get_theme_mod( 'custom_logo' ), 'full' ) : get_site_icon_url( 512 );
	if ( $logo ) {
		$data['logo'] = $logo;
	}
	return (array) apply_filters( 'geoaipilot_schema', $data );
}

/**
 * Fix 3: output organisation details on the front page, unless an SEO plugin already does.
 */
function geoaipilot_output_schema() {
	if ( ! is_front_page() || ! geoaipilot_get( 'fix_schema' ) || geoaipilot_seo_plugin() ) {
		return;
	}
	// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for a script tag; wp_json_encode escapes slashes, so "</script>" cannot appear.
	echo '<script type="application/ld+json">' . wp_json_encode( geoaipilot_schema_data() ) . "</script>\n";
}
add_action( 'wp_head', 'geoaipilot_output_schema', 20 );

/**
 * Which of the plugin's own fixes answers an audit issue, matched on the issue's name.
 *
 * @param string $name Issue name from the audit.
 * @return string Setting name of the fix, or '' when the plugin cannot fix it.
 */
function geoaipilot_fix_for( $name ) {
	if ( false !== stripos( $name, 'llms.txt' ) ) {
		return 'fix_llms';
	}
	if ( false !== stripos( $name, 'AI crawlers' ) ) {
		return 'fix_robots';
	}
	if ( false !== stripos( $name, 'Organization / WebSite' ) || false !== stripos( $name, 'JSON-LD structured data' ) ) {
		return 'fix_schema';
	}
	return '';
}

/**
 * Published pages, posts and products other than the home page: the audit reads the home page only.
 *
 * @return int
 */
function geoaipilot_other_pages() {
	$count = 0;
	foreach ( array( 'page', 'post', 'product' ) as $type ) {
		if ( post_type_exists( $type ) ) {
			$count += (int) wp_count_posts( $type )->publish;
		}
	}
	return max( 0, $count - ( 'page' === get_option( 'show_on_front' ) && get_option( 'page_on_front' ) ? 1 : 0 ) );
}
