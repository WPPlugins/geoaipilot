<?php
/**
 * Per-page check for posts, pages and WooCommerce products. The site loads its own page
 * and looks at the HTML; nothing is sent to geoaipilot.com or anywhere else.
 *
 * @package GEOAIPilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Post types that get the check.
 *
 * @return string[]
 */
function geoaipilot_check_types() {
	return array_filter( array( 'post', 'page', 'product' ), 'post_type_exists' );
}

/**
 * The four checks on a page's HTML.
 *
 * @param string $html Page HTML as the server sends it.
 * @return bool[] date, author, question, text.
 */
function geoaipilot_check_html( $html ) {
	$text = wp_strip_all_tags( preg_replace( '#<(script|style|noscript|nav|header|footer)\b.*?</\1>#is', ' ', $html ) );
	$text = trim( preg_replace( '/\s+/', ' ', $text ) );
	return array(
		'date'     => (bool) preg_match( '/<time[\s>]|\b\d{1,2}[\/.-]\d{1,2}[\/.-](19|20)\d\d\b|\b(19|20)\d\d-\d\d-\d\d\b|\b(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.? \d{1,2},? (19|20)\d\d\b|\b\d{1,2} (jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec)[a-z]*\.? (19|20)\d\d\b/i', $html ),
		'author'   => (bool) preg_match( '/rel=["\']author["\']|class=["\'][^"\']*(?<!comment-)\b(author|byline)\b|<meta[^>]+name=["\']author["\']|"(author|publisher)"\s*:|"@type"\s*:\s*"(Organization|LocalBusiness|Person)"/i', $html ),
		'question' => (bool) preg_match( '#<h[1-6][^>]*>(?:(?!</h[1-6]>).)*\?\s*(?:</[^>]+>\s*)*</h[1-6]>#is', $html ),
		// shortcut: "enough text" is 600 bytes outside menus, header and footer; it cannot tell your words from a theme's.
		'text'     => strlen( $text ) >= 600,
	);
}

/**
 * Load one published page from this site and keep the check result with the post.
 *
 * @param int $post_id Post ID.
 * @return array|WP_Error
 */
function geoaipilot_check_post( $post_id ) {
	if ( 'publish' !== get_post_status( $post_id ) ) {
		return new WP_Error( 'geoaipilot_check', __( 'Publish the page first; the check reads the public page.', 'geoaipilot' ) );
	}
	$res = wp_remote_get(
		get_permalink( $post_id ),
		array(
			'timeout'             => 10,
			'limit_response_size' => 1024 * 1024,
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for a site requesting itself.
			'sslverify'           => apply_filters( 'https_local_ssl_verify', false ),
		)
	);
	if ( is_wp_error( $res ) || 200 !== (int) wp_remote_retrieve_response_code( $res ) ) {
		return new WP_Error( 'geoaipilot_check', __( 'This site could not load its own page, so the check did not run. Some hosts block a site from requesting itself.', 'geoaipilot' ) );
	}
	$result      = geoaipilot_check_html( wp_remote_retrieve_body( $res ) );
	$result['t'] = time();
	update_post_meta( $post_id, '_geoaipilot_check', $result );
	return $result;
}
add_action( 'geoaipilot_check_post', 'geoaipilot_check_post' );

/**
 * Check each newly published post, page or product a minute later, in the background.
 *
 * @param string  $new_status New status.
 * @param string  $old_status Old status.
 * @param WP_Post $post Post.
 */
function geoaipilot_on_publish( $new_status, $old_status, $post ) {
	if ( 'publish' === $new_status && 'publish' !== $old_status && in_array( $post->post_type, geoaipilot_check_types(), true ) ) {
		wp_schedule_single_event( time() + MINUTE_IN_SECONDS, 'geoaipilot_check_post', array( $post->ID ) );
	}
}
add_action( 'transition_post_status', 'geoaipilot_on_publish', 10, 3 );

/**
 * Add the small panel to the editor.
 */
function geoaipilot_add_meta_box() {
	add_meta_box( 'geoaipilot_check', __( 'Can AI assistants read this page?', 'geoaipilot' ), 'geoaipilot_meta_box', geoaipilot_check_types(), 'side', 'low' );
}
add_action( 'add_meta_boxes', 'geoaipilot_add_meta_box' );

/**
 * The panel: last result and a link to run the check again.
 *
 * @param WP_Post $post Post being edited.
 */
function geoaipilot_meta_box( $post ) {
	$labels = array(
		'date'     => __( 'Shows a date', 'geoaipilot' ),
		'author'   => __( 'Names an author or organisation', 'geoaipilot' ),
		'question' => __( 'Has a heading written as a question', 'geoaipilot' ),
		'text'     => __( 'Text is in the HTML (readable without JavaScript)', 'geoaipilot' ),
	);
	$result = get_post_meta( $post->ID, '_geoaipilot_check', true );
	if ( is_array( $result ) ) {
		echo '<ul>';
		foreach ( $labels as $key => $label ) {
			echo '<li><span class="dashicons dashicons-' . ( empty( $result[ $key ] ) ? 'warning' : 'yes' ) . '" aria-hidden="true"></span> ' . esc_html( $label ) . ': <strong>' . ( empty( $result[ $key ] ) ? esc_html__( 'not found', 'geoaipilot' ) : esc_html__( 'yes', 'geoaipilot' ) ) . '</strong></li>';
		}
		echo '</ul><p class="description">';
		/* translators: %s: date and time of the check */
		echo esc_html( sprintf( __( 'Checked %s. A simple check of the public page; it can miss things.', 'geoaipilot' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $result['t'] ) ) );
		echo '</p>';
	} else {
		echo '<p>' . esc_html__( 'Not checked yet. The check loads the public page from this site; nothing is sent elsewhere.', 'geoaipilot' ) . '</p>';
	}
	if ( 'publish' === $post->post_status ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=geoaipilot&do=check_post&post=' . $post->ID ), 'geoaipilot_check_post' );
		echo '<p><a class="button" href="' . esc_url( $url ) . '">' . esc_html__( 'Check this page', 'geoaipilot' ) . '</a></p>';
	}
}
