<?php
/**
 * The audit request to geoaipilot.com, score history, the monthly re-check and the two emails.
 *
 * @package GEOAIPilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Ask geoaipilot.com to audit the home page and keep a short copy of the result.
 * Sent: the site's home address and the label "wordpress-plugin". Nothing else.
 * Only called after the owner has agreed (see the admin page and geoaipilot_monthly()).
 *
 * @return array|WP_Error The kept result.
 */
function geoaipilot_run_audit() {
	$res = wp_remote_post(
		GEOAIPILOT_SITE . '/api/audit',
		array(
			'timeout' => 60,
			'headers' => array( 'Content-Type' => 'application/json' ),
			'body'    => wp_json_encode(
				array(
					'url' => (string) apply_filters( 'geoaipilot_audit_url', home_url( '/' ) ),
					'ref' => 'wordpress-plugin',
				)
			),
		)
	);
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$code = (int) wp_remote_retrieve_response_code( $res );
	$body = json_decode( wp_remote_retrieve_body( $res ), true );
	if ( 200 !== $code || ! is_array( $body ) || ! isset( $body['score'], $body['categories'] ) || ! is_numeric( $body['score'] ) || ! is_array( $body['categories'] ) ) {
		$why = is_array( $body ) && ! empty( $body['error'] ) ? sanitize_text_field( $body['error'] ) : __( 'geoaipilot.com did not return a result.', 'geoaipilot' );
		return new WP_Error( 'geoaipilot_audit', $why, array( 'status' => $code ) );
	}

	$audit = array(
		't'       => time(),
		'url'     => esc_url_raw( isset( $body['url'] ) ? $body['url'] : '' ),
		'score'   => (int) $body['score'],
		'grade'   => sanitize_text_field( isset( $body['grade'] ) ? $body['grade'] : '' ),
		'summary' => sanitize_text_field( isset( $body['summary'] ) ? $body['summary'] : '' ),
		'areas'   => array(),
		'checks'  => array(),
		'fixes'   => array(),
	);
	// Every field is checked before use: a reply with missing or odd parts is skipped, not trusted.
	$text = static function ( $row, $key ) {
		return is_array( $row ) && isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? sanitize_text_field( (string) $row[ $key ] ) : '';
	};
	foreach ( (array) $body['categories'] as $cat ) {
		if ( '' === $text( $cat, 'name' ) ) {
			continue;
		}
		$audit['areas'][ $text( $cat, 'name' ) ] = (int) $text( $cat, 'score' );
		foreach ( isset( $cat['checks'] ) && is_array( $cat['checks'] ) ? $cat['checks'] : array() as $check ) {
			if ( '' !== $text( $check, 'name' ) ) {
				$audit['checks'][ $text( $check, 'name' ) ] = sanitize_key( $text( $check, 'status' ) );
			}
		}
	}
	foreach ( array_slice( isset( $body['fixes'] ) && is_array( $body['fixes'] ) ? $body['fixes'] : array(), 0, 40 ) as $fix ) {
		if ( '' !== $text( $fix, 'name' ) ) {
			$audit['fixes'][] = array(
				'name'   => $text( $fix, 'name' ),
				'fix'    => $text( $fix, 'fix' ),
				'effort' => $text( $fix, 'effort' ),
				'gain'   => (float) $text( $fix, 'gain' ),
			);
		}
	}

	// A drop of 5 points or more is kept with the checks that stopped passing.
	$prev = get_option( 'geoaipilot_audit' );
	if ( is_array( $prev ) && $prev['score'] - $audit['score'] >= 5 ) {
		$changed = array();
		foreach ( $audit['checks'] as $name => $status ) {
			if ( 'pass' !== $status && isset( $prev['checks'][ $name ] ) && 'pass' === $prev['checks'][ $name ] ) {
				$changed[] = $name;
			}
		}
		$audit['drop'] = array(
			'from'    => (int) $prev['score'],
			'changed' => $changed,
		);
	}
	update_option( 'geoaipilot_audit', $audit, false );

	// One entry a day: a second check on the same day replaces the first.
	$history = (array) get_option( 'geoaipilot_history', array() );
	$last    = end( $history );
	if ( is_array( $last ) && wp_date( 'Y-m-d', $last[0] ) === wp_date( 'Y-m-d', $audit['t'] ) ) {
		array_pop( $history );
	}
	$history[] = array( $audit['t'], $audit['score'] );
	update_option( 'geoaipilot_history', array_slice( $history, -36 ), false );
	return $audit;
}

/**
 * Where the emails go: the address the owner chose, or the site admin address.
 *
 * @return string
 */
function geoaipilot_mail_to() {
	$to = sanitize_email( (string) geoaipilot_get( 'mail_to' ) );
	return $to ? $to : (string) get_option( 'admin_email' );
}

/**
 * Email (a): the monthly summary. Score, change, AI crawler visits, one suggested next step.
 *
 * @return bool Whether WordPress accepted the email for sending.
 */
function geoaipilot_send_summary() {
	$audit   = get_option( 'geoaipilot_audit' );
	$history = (array) get_option( 'geoaipilot_history', array() );
	$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$lines   = array();
	if ( is_array( $audit ) ) {
		/* translators: 1: score out of 100, 2: date of the check */
		$lines[] = sprintf( __( 'AI-readiness score: %1$d out of 100 (checked %2$s).', 'geoaipilot' ), $audit['score'], wp_date( get_option( 'date_format' ), $audit['t'] ) );
		if ( count( $history ) > 1 ) {
			$change = $audit['score'] - (int) $history[ count( $history ) - 2 ][1];
			/* translators: %s: change in points, for example +3 or -5 */
			$lines[] = 0 === $change ? __( 'No change since the check before.', 'geoaipilot' ) : sprintf( __( 'Change since the check before: %s points.', 'geoaipilot' ), ( $change > 0 ? '+' : '' ) . $change );
		}
	} else {
		$lines[] = __( 'No score yet. Run the check from Tools, GEOAIPilot.', 'geoaipilot' );
	}
	$lines[] = '';
	$totals  = geoaipilot_visit_totals( geoaipilot_visits( 30 ) );
	if ( $totals ) {
		$lines[] = __( 'AI tools that read your pages in the last 30 days:', 'geoaipilot' );
		foreach ( $totals as $bot => $hits ) {
			$lines[] = '  ' . $bot . ': ' . $hits;
		}
		$lines[] = __( '(Page caching or a CDN can answer these tools without WordPress seeing the visit, so real numbers may be higher.)', 'geoaipilot' );
	} else {
		$lines[] = __( 'No AI tool visits were recorded in the last 30 days. Page caching or a CDN can hide visits from WordPress.', 'geoaipilot' );
	}
	if ( is_array( $audit ) && $audit['fixes'] ) {
		$lines[] = '';
		$lines[] = __( 'Suggested next step:', 'geoaipilot' ) . ' ' . $audit['fixes'][0]['name'] . '. ' . $audit['fixes'][0]['fix'];
	}
	$lines[] = '';
	$lines[] = __( 'This score measures how well AI assistants can read your site. It does not show whether they mention or recommend your business.', 'geoaipilot' );
	$lines[] = admin_url( 'tools.php?page=geoaipilot' );
	$lines[] = __( 'You asked for this email in the GEOAIPilot plugin settings. Turn it off there at any time.', 'geoaipilot' );
	$lines[] = '';
	$lines[] = __( 'If you would like our team to do the remaining work, a one-time Fix Pack and monthly plans are at', 'geoaipilot' ) . ' ' . GEOAIPILOT_PLANS;
	/* translators: %s: site name */
	return wp_mail( geoaipilot_mail_to(), sprintf( __( '[%s] Monthly AI-readiness summary', 'geoaipilot' ), $site ), implode( "\n", $lines ) );
}

/**
 * Email (b): the score dropped by 5 points or more.
 *
 * @param array $audit Kept result with a 'drop' entry.
 * @return bool
 */
function geoaipilot_send_drop_alert( $audit ) {
	$site  = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
	$lines = array(
		/* translators: 1: earlier score, 2: new score */
		sprintf( __( 'Your AI-readiness score went from %1$d to %2$d out of 100.', 'geoaipilot' ), $audit['drop']['from'], $audit['score'] ),
		'',
	);
	if ( $audit['drop']['changed'] ) {
		$lines[] = __( 'Checks that passed before and do not pass now:', 'geoaipilot' );
		foreach ( $audit['drop']['changed'] as $name ) {
			$lines[] = '  - ' . $name;
		}
	} else {
		$lines[] = __( 'No single check stopped passing; several got slightly worse.', 'geoaipilot' );
	}
	$lines[] = '';
	$lines[] = admin_url( 'tools.php?page=geoaipilot' );
	$lines[] = __( 'You asked for this alert in the GEOAIPilot plugin settings. Turn it off there at any time.', 'geoaipilot' );
	/* translators: %s: site name */
	return wp_mail( geoaipilot_mail_to(), sprintf( __( '[%s] AI-readiness score dropped', 'geoaipilot' ), $site ), implode( "\n", $lines ) );
}

/**
 * Add a 30-day schedule; WordPress has none built in.
 *
 * @param array $schedules Known schedules.
 * @return array
 */
function geoaipilot_cron_schedules( $schedules ) {
	$schedules['geoaipilot_monthly'] = array(
		'interval' => 30 * DAY_IN_SECONDS,
		'display'  => __( 'Every 30 days (GEOAIPilot)', 'geoaipilot' ),
	);
	return $schedules;
}
add_filter( 'cron_schedules', 'geoaipilot_cron_schedules' ); // phpcs:ignore WordPress.WP.CronInterval.ChangeDetected -- 30 days.

/**
 * Keep the monthly job scheduled only while the owner has something switched on.
 * The first run is 30 days out plus a random part of a day, so many sites do not call the server at once.
 */
function geoaipilot_sync_schedule() {
	$wanted = geoaipilot_get( 'recheck' ) || geoaipilot_get( 'mail_summary' );
	if ( $wanted && ! wp_next_scheduled( 'geoaipilot_monthly' ) ) {
		wp_schedule_event( time() + 30 * DAY_IN_SECONDS + wp_rand( 0, DAY_IN_SECONDS ), 'geoaipilot_monthly', 'geoaipilot_monthly' );
	} elseif ( ! $wanted ) {
		wp_unschedule_hook( 'geoaipilot_monthly' );
	}
}

/**
 * The monthly job: re-check (if switched on and agreed to), then the emails the owner asked for.
 */
function geoaipilot_monthly() {
	if ( geoaipilot_get( 'recheck' ) && geoaipilot_get( 'consent' ) ) {
		$audit = geoaipilot_run_audit();
		if ( is_wp_error( $audit ) ) {
			// One retry an hour or two later (for example when the server is busy); after that, wait for next month.
			// No retry when the server refused the request itself (HTTP 400), such as the limit of five checks a day per site.
			$data = $audit->get_error_data();
			if ( ! ( is_array( $data ) && 400 === $data['status'] ) && ! get_transient( 'geoaipilot_retried' ) ) {
				set_transient( 'geoaipilot_retried', 1, DAY_IN_SECONDS );
				wp_schedule_single_event( time() + HOUR_IN_SECONDS + wp_rand( 0, HOUR_IN_SECONDS ), 'geoaipilot_monthly' );
				return;
			}
		} elseif ( isset( $audit['drop'] ) && geoaipilot_get( 'mail_drop' ) ) {
			geoaipilot_send_drop_alert( $audit );
		}
	}
	if ( geoaipilot_get( 'mail_summary' ) ) {
		geoaipilot_send_summary();
	}
}
add_action( 'geoaipilot_monthly', 'geoaipilot_monthly' );
