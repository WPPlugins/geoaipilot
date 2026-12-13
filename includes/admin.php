<?php
/**
 * The plugin's one admin page (Tools, GEOAIPilot) and its form handler.
 * Nothing is shown outside this page.
 *
 * @package GEOAIPilot
 */

defined( 'ABSPATH' ) || exit;

/**
 * Add the page under Tools.
 */
function geoaipilot_menu() {
	add_management_page( 'GEOAIPilot', 'GEOAIPilot', 'manage_options', 'geoaipilot', 'geoaipilot_page' );
}
add_action( 'admin_menu', 'geoaipilot_menu' );

/**
 * Keep a message for the current user to show once, back on the plugin page.
 *
 * @param string $text Message.
 * @param string $type success, warning or error.
 */
function geoaipilot_notice( $text, $type = 'success' ) {
	set_transient( 'geoaipilot_notice_' . get_current_user_id(), array( $type, $text ), 60 );
}

/**
 * Handle every button on the page and the editor panel's link.
 */
function geoaipilot_handle() {
	$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
	check_admin_referer( 'geoaipilot_' . $do );

	if ( 'check_post' === $do ) {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'geoaipilot' ), 403 );
		}
		geoaipilot_check_post( $post_id );
		wp_safe_redirect( get_edit_post_link( $post_id, 'url' ) );
		exit;
	}

	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'You are not allowed to do that.', 'geoaipilot' ), 403 );
	}

	if ( 'audit' === $do ) {
		if ( empty( $_POST['consent'] ) ) {
			geoaipilot_set( array( 'consent' => 0 ) );
			geoaipilot_notice( __( 'Nothing was sent. Tick the box to agree before running the check.', 'geoaipilot' ), 'warning' );
		} else {
			geoaipilot_set( array( 'consent' => time() ) );
			$audit = geoaipilot_run_audit();
			if ( is_wp_error( $audit ) ) {
				$data = $audit->get_error_data();
				$busy = is_array( $data ) && 429 === $data['status'] ? ' ' . __( 'The free check allows a few runs a minute for each server address; shared hosting can use that up. Try again in a minute.', 'geoaipilot' ) : '';
				/* translators: %s: reason */
				geoaipilot_notice( sprintf( __( 'The check did not finish: %s', 'geoaipilot' ), $audit->get_error_message() ) . $busy, 'error' );
			} else {
				geoaipilot_notice( __( 'Check finished.', 'geoaipilot' ) );
			}
		}
	} elseif ( 'fix' === $do ) {
		$fix = isset( $_POST['fix'] ) ? sanitize_key( wp_unslash( $_POST['fix'] ) ) : '';
		$on  = ! empty( $_POST['on'] );
		if ( in_array( $fix, array( 'fix_robots', 'fix_llms', 'fix_schema' ), true ) ) {
			$blocked = '';
			if ( $on && 'fix_robots' === $fix && file_exists( ABSPATH . 'robots.txt' ) ) {
				$blocked = __( 'Nothing was changed: your site has its own robots.txt file, which WordPress cannot change.', 'geoaipilot' );
			} elseif ( $on && 'fix_schema' === $fix && geoaipilot_seo_plugin() ) {
				$blocked = __( 'Nothing was changed: your SEO plugin already outputs these details.', 'geoaipilot' );
			} elseif ( $on && 'fix_llms' === $fix && ( geoaipilot_other_llms() || true === geoaipilot_llms_served() ) ) {
				$blocked = __( 'Nothing was changed: your site already answers /llms.txt.', 'geoaipilot' );
			}
			if ( $blocked ) {
				geoaipilot_notice( $blocked, 'warning' );
			} else {
				geoaipilot_set( array( $fix => $on ? 1 : 0 ) );
				$served = $on && 'fix_llms' === $fix ? geoaipilot_llms_served() : true;
				if ( false === $served ) {
					geoaipilot_notice( __( 'Switched on, but /llms.txt does not open on this site. Your web server is not passing that address to WordPress (common with plain permalinks): choose any other permalink setting, or undo this fix.', 'geoaipilot' ), 'warning' );
				} elseif ( null === $served ) {
					geoaipilot_notice( __( 'Fix applied. This site could not request its own address to confirm it, which some hosts do not allow. Open /llms.txt in your browser to check.', 'geoaipilot' ) );
				} elseif ( $on && 'fix_robots' === $fix && 404 === geoaipilot_robots_status() ) {
					geoaipilot_notice( __( 'Switched on, but /robots.txt does not open on this site. Your web server is not passing that address to WordPress (common with plain permalinks): choose any other permalink setting, or undo this fix.', 'geoaipilot' ), 'warning' );
				} else {
					geoaipilot_notice( $on ? __( 'Fix applied.', 'geoaipilot' ) : __( 'Fix undone.', 'geoaipilot' ) );
				}
			}
		}
	} elseif ( 'settings' === $do ) {
		$to      = isset( $_POST['mail_to'] ) ? sanitize_email( wp_unslash( $_POST['mail_to'] ) ) : '';
		$changes = array(
			'recheck'      => empty( $_POST['recheck'] ) ? 0 : 1,
			'mail_summary' => empty( $_POST['mail_summary'] ) ? 0 : 1,
			'mail_drop'    => empty( $_POST['mail_drop'] ) ? 0 : 1,
			'mail_to'      => $to,
		);
		geoaipilot_set( $changes );
		geoaipilot_sync_schedule();
		geoaipilot_notice( __( 'Settings saved.', 'geoaipilot' ) );
	} elseif ( 'test_summary' === $do ) {
		$sent = geoaipilot_send_summary();
		/* translators: %s: email address */
		geoaipilot_notice( $sent ? sprintf( __( 'Summary sent to %s.', 'geoaipilot' ), geoaipilot_mail_to() ) : __( 'WordPress could not send the email. Check that this site can send email at all.', 'geoaipilot' ), $sent ? 'success' : 'error' );
	}
	wp_safe_redirect( admin_url( 'tools.php?page=geoaipilot' ) );
	exit;
}
add_action( 'admin_post_geoaipilot', 'geoaipilot_handle' );

/**
 * The reminder that a score is a snapshot, shown under the score on the plugin page and in the dashboard widget.
 *
 * @param int $time When the check ran.
 * @return string
 */
function geoaipilot_snapshot_text( $time ) {
	/* translators: %s: date of the check */
	return sprintf( __( 'This is the score for your home page only, not your whole site, from the check on %s. It changes when your site changes: new pages, a redesign or new features can move it up or down. Anyone can run the free check at geoaipilot.com to see the current score.', 'geoaipilot' ), wp_date( get_option( 'date_format' ), $time ) );
}

/**
 * Print a small form that is one button.
 *
 * @param string $action The "do" value.
 * @param string $label Button text.
 * @param array  $fields Hidden fields.
 * @param string $css Button class.
 */
function geoaipilot_button( $action, $label, $fields = array(), $css = 'button' ) {
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
	echo '<input type="hidden" name="action" value="geoaipilot"><input type="hidden" name="do" value="' . esc_attr( $action ) . '">';
	wp_nonce_field( 'geoaipilot_' . $action );
	foreach ( $fields as $name => $value ) {
		echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
	}
	echo '<button class="' . esc_attr( $css ) . '">' . esc_html( $label ) . '</button></form>';
}

/**
 * One fix: what it does, its state, and an apply or undo button.
 *
 * @param string $key Setting name.
 * @param string $title Title.
 * @param string $text What it does.
 * @param string $blocked Why it cannot be applied here, or ''.
 */
function geoaipilot_fix_row( $key, $title, $text, $blocked ) {
	$on = (bool) geoaipilot_get( $key );
	echo '<tr><th scope="row">' . esc_html( $title ) . '</th><td><p>' . esc_html( $text ) . '</p>';
	if ( $blocked ) {
		echo '<p><em>' . esc_html( $blocked ) . '</em></p>';
	}
	echo '<p>';
	if ( $on ) {
		echo '<strong>' . ( $blocked ? esc_html__( 'Switched on, but not doing anything for the reason above.', 'geoaipilot' ) : esc_html__( 'On.', 'geoaipilot' ) ) . '</strong> ';
		geoaipilot_button( 'fix', __( 'Undo', 'geoaipilot' ), array( 'fix' => $key ) );
	} elseif ( ! $blocked ) {
		geoaipilot_button(
			'fix',
			__( 'Apply this fix', 'geoaipilot' ),
			array(
				'fix' => $key,
				'on'  => 1,
			),
			'button button-primary'
		);
	}
	echo '</p></td></tr>';
}

/**
 * The page.
 */
function geoaipilot_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	geoaipilot_maybe_install();
	$audit  = get_option( 'geoaipilot_audit' );
	$notice = get_transient( 'geoaipilot_notice_' . get_current_user_id() );
	$seo    = geoaipilot_seo_plugin();
	$host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );

	echo '<div class="wrap"><h1>GEOAIPilot</h1>';
	echo '<p>' . esc_html__( 'More people now ask AI assistants such as ChatGPT, Claude and Perplexity instead of searching. This page shows how well those assistants can read your site, and fixes three simple things for you.', 'geoaipilot' ) . '</p>';
	if ( is_array( $notice ) ) {
		delete_transient( 'geoaipilot_notice_' . get_current_user_id() );
		echo '<div class="notice notice-' . esc_attr( $notice[0] ) . ' inline"><p>' . esc_html( $notice[1] ) . '</p></div>';
	}

	// 1. Score.
	echo '<h2>' . esc_html__( 'Your AI-readiness score', 'geoaipilot' ) . '</h2>';
	if ( is_array( $audit ) ) {
		echo '<p style="font-size:2.2em;line-height:1.2;margin:.2em 0"><strong>' . esc_html( $audit['score'] ) . '</strong> / 100 <span style="font-size:.5em">' . esc_html( $audit['grade'] ) . '</span></p>';
		/* translators: 1: page address, 2: date */
		echo '<p class="description">' . esc_html( sprintf( __( 'Home page %1$s, checked %2$s.', 'geoaipilot' ), $audit['url'], wp_date( get_option( 'date_format' ), $audit['t'] ) ) ) . '</p>';
		echo '<p class="description">' . esc_html( geoaipilot_snapshot_text( $audit['t'] ) ) . '</p>';
		echo '<p>' . esc_html( $audit['summary'] ) . '</p>';
		if ( isset( $audit['drop'] ) ) {
			/* translators: 1: earlier score, 2: new score */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( __( 'The score dropped from %1$d to %2$d.', 'geoaipilot' ), $audit['drop']['from'], $audit['score'] ) );
			if ( $audit['drop']['changed'] ) {
				echo ' ' . esc_html__( 'Checks that passed before and do not pass now:', 'geoaipilot' ) . ' ' . esc_html( implode( ', ', $audit['drop']['changed'] ) );
			}
			echo '</p></div>';
		}
		echo '<table class="widefat striped" style="max-width:520px"><thead><tr><th>' . esc_html__( 'Area', 'geoaipilot' ) . '</th><th>' . esc_html__( 'Score out of 100', 'geoaipilot' ) . '</th></tr></thead><tbody>';
		foreach ( $audit['areas'] as $name => $score ) {
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( $score ) . '</td></tr>';
		}
		echo '</tbody></table>';
		$others = geoaipilot_other_pages();
		if ( $others ) {
			/* translators: %d: number of pages */
			echo '<p>' . esc_html( sprintf( _n( 'This checked your home page only. Your site has %d other published page that was not checked.', 'This checked your home page only. Your site has %d other published pages that were not checked.', $others, 'geoaipilot' ), $others ) ) . '</p>';
		}
		if ( $audit['fixes'] ) {
			echo '<h3>' . esc_html__( 'What is left to fix on the home page', 'geoaipilot' ) . '</h3>';
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Issue and what to do', 'geoaipilot' ) . '</th><th>' . esc_html__( 'Worth up to', 'geoaipilot' ) . '</th><th>' . esc_html__( 'Who can fix it', 'geoaipilot' ) . '</th></tr></thead><tbody>';
			foreach ( $audit['fixes'] as $fix ) {
				$mine = geoaipilot_fix_for( $fix['name'] );
				if ( $mine && geoaipilot_get( $mine ) ) {
					$who = __( 'Fixed for free. Check again to update your score.', 'geoaipilot' );
				} elseif ( $mine ) {
					$who = __( 'Free fix: apply it below', 'geoaipilot' );
				} else {
					$who = __( 'You, your web developer, or our team', 'geoaipilot' );
				}
				/* translators: %s: number of points */
				echo '<tr><td><strong>' . esc_html( $fix['name'] ) . '</strong><br>' . esc_html( $fix['fix'] ) . '</td><td>' . esc_html( sprintf( __( '+%s points', 'geoaipilot' ), $fix['gain'] ) ) . '</td><td>' . esc_html( $who ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		$history = (array) get_option( 'geoaipilot_history', array() );
		if ( count( $history ) > 1 ) {
			$points = array();
			foreach ( array_slice( $history, -12 ) as $entry ) {
				$points[] = wp_date( 'j M Y', $entry[0] ) . ': ' . (int) $entry[1];
			}
			echo '<p><strong>' . esc_html__( 'Score history:', 'geoaipilot' ) . '</strong> ' . esc_html( implode( ' → ', $points ) ) . '</p>';
		}
		echo '<p><a href="' . esc_url( GEOAIPILOT_SITE . '/' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Run the full report on geoaipilot.com: all 36 checks with the evidence behind each one, and a PDF', 'geoaipilot' ) . '</a></p>';
	} else {
		echo '<p>' . esc_html__( 'No score yet.', 'geoaipilot' ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="geoaipilot"><input type="hidden" name="do" value="audit">';
	wp_nonce_field( 'geoaipilot_audit' );
	echo '<p><label><input type="checkbox" name="consent" value="1"' . checked( (bool) geoaipilot_get( 'consent' ), true, false ) . '> ';
	/* translators: 1: the site's home address, 2: address of the public score page */
	echo esc_html( sprintf( __( 'I agree that this site\'s address (%1$s) is sent to geoaipilot.com, which then reads my public home page to score it. Nothing else is sent. The score, without the details, is then shown on a public page (%2$s). That page shows the latest score for the home page only, with its date, and each new check updates it. It also explains how to have it removed.', 'geoaipilot' ), home_url( '/' ), 'geoaipilot.com/score/' . $host ) );
	echo '</label> <a href="' . esc_url( GEOAIPILOT_SITE . '/privacy#wordpress' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Privacy', 'geoaipilot' ) . '</a> · <a href="' . esc_url( GEOAIPILOT_SITE . '/terms#wordpress' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Terms', 'geoaipilot' ) . '</a></p>';
	echo '<p><button class="button button-primary">' . ( is_array( $audit ) ? esc_html__( 'Check again', 'geoaipilot' ) : esc_html__( 'Check my site', 'geoaipilot' ) ) . '</button> <span class="description">' . esc_html__( 'Takes up to a minute. Your site must be reachable from the internet.', 'geoaipilot' ) . '</span></p></form>';

	// 2. Fixes.
	echo '<h2>' . esc_html__( 'Three fixes you can apply here', 'geoaipilot' ) . '</h2>';
	echo '<p>' . esc_html__( 'Each fix is a switch. Nothing is written to your files, and Undo puts things back exactly as they were. The crawler rules, the llms.txt file and the organisation details are produced by this plugin while it is active: if you deactivate or delete the plugin, they stop.', 'geoaipilot' ) . '</p><table class="form-table" role="presentation">';
	$robots_blocked = file_exists( ABSPATH . 'robots.txt' ) ? __( 'Your site has its own robots.txt file, so WordPress does not create one and this plugin changes nothing. To allow AI tools, edit that file yourself or ask your web developer.', 'geoaipilot' ) : ( get_option( 'blog_public' ) ? '' : __( 'Your site asks search engines to stay away (Settings, Reading). While that is on, this fix adds nothing.', 'geoaipilot' ) );
	geoaipilot_fix_row( 'fix_robots', __( 'Let AI tools in', 'geoaipilot' ), __( 'Adds lines to your robots.txt that name the main AI tools (ChatGPT, Claude, Perplexity and others) and allow them to read your public pages. If another rule already names one of them, that rule is left as it is.', 'geoaipilot' ), $robots_blocked );
	$other_llms = geoaipilot_other_llms();
	/* translators: %s: what already provides the file, for example Yoast SEO */
	geoaipilot_fix_row( 'fix_llms', __( 'Add an llms.txt', 'geoaipilot' ), __( 'Serves a short, always up-to-date list of your main pages at /llms.txt, a file some AI tools look for.', 'geoaipilot' ), $other_llms ? sprintf( __( 'Your site already has an llms.txt from %s, so this plugin does not add a second one.', 'geoaipilot' ), $other_llms ) : '' );
	/* translators: %s: SEO plugin name */
	geoaipilot_fix_row( 'fix_schema', __( 'Say who you are', 'geoaipilot' ), __( 'Adds your organisation\'s name, web address and logo to the home page in the format AI tools and search engines read (Organization details).', 'geoaipilot' ), $seo ? sprintf( __( '%s already outputs organisation details, so this plugin does not add them twice. Fill them in there.', 'geoaipilot' ), $seo ) : '' );
	echo '</table>';

	// 3. Crawler visits.
	echo '<h2>' . esc_html__( 'Which AI tools read which pages', 'geoaipilot' ) . '</h2>';
	$rows30 = geoaipilot_visits( 30 );
	$week   = geoaipilot_visit_totals( geoaipilot_visits( 7 ) );
	$month  = geoaipilot_visit_totals( $rows30 );
	if ( $month ) {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'AI tool', 'geoaipilot' ) . '</th><th>' . esc_html__( 'Last 7 days', 'geoaipilot' ) . '</th><th>' . esc_html__( 'Last 30 days', 'geoaipilot' ) . '</th><th>' . esc_html__( 'Pages read most (30 days)', 'geoaipilot' ) . '</th></tr></thead><tbody>';
		foreach ( $month as $bot => $hits ) {
			$pages = array();
			foreach ( $rows30 as $row ) {
				if ( $row['bot'] === $bot && count( $pages ) < 5 ) {
					$pages[] = $row['path'] . ' (' . (int) $row['hits'] . ')';
				}
			}
			echo '<tr><td>' . esc_html( $bot ) . '</td><td>' . esc_html( isset( $week[ $bot ] ) ? $week[ $bot ] : 0 ) . '</td><td>' . esc_html( $hits ) . '</td><td>' . esc_html( implode( ', ', $pages ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	} elseif ( GEOAIPILOT_DB !== (int) geoaipilot_get( 'db' ) ) {
		echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'The visit log is not set up: your database did not allow this plugin to create its table. The rest of the plugin works. It will try again in ten minutes; if this message stays, ask your host whether your database user may create tables.', 'geoaipilot' ) . '</p></div>';
	} else {
		echo '<p>' . esc_html__( 'No visits recorded yet. Counting starts when the plugin is switched on.', 'geoaipilot' ) . '</p>';
	}
	echo '<p class="description">' . esc_html__( 'How to read this: only the tool\'s name, the day and the page are counted, never an IP address. Page caching or a CDN can answer an AI tool without WordPress running, so real numbers can be higher. A tool\'s name can also be faked by someone else. Counts are deleted after 90 days.', 'geoaipilot' ) . '</p>';

	// 4 and 5. Schedule and emails.
	echo '<h2>' . esc_html__( 'Monthly check and emails', 'geoaipilot' ) . '</h2>';
	echo '<p>' . esc_html__( 'All of these are off until you switch them on. The emails are sent by your own WordPress site.', 'geoaipilot' ) . '</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="geoaipilot"><input type="hidden" name="do" value="settings">';
	wp_nonce_field( 'geoaipilot_settings' );
	$boxes = array(
		'recheck'      => __( 'Check my score again every 30 days (sends my site address to geoaipilot.com each time; needs the agreement box above)', 'geoaipilot' ),
		'mail_summary' => __( 'Email me a monthly summary: score, change, AI tool visits and one suggested next step', 'geoaipilot' ),
		'mail_drop'    => __( 'Email me when the score drops by 5 points or more (needs the 30-day check)', 'geoaipilot' ),
	);
	foreach ( $boxes as $key => $label ) {
		echo '<p><label><input type="checkbox" name="' . esc_attr( $key ) . '" value="1"' . checked( (bool) geoaipilot_get( $key ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
	}
	echo '<p><label>' . esc_html__( 'Send emails to:', 'geoaipilot' ) . ' <input type="email" class="regular-text" name="mail_to" value="' . esc_attr( geoaipilot_get( 'mail_to' ) ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"></label></p>';
	echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'geoaipilot' ) . '</button></p></form>';
	$next = wp_next_scheduled( 'geoaipilot_monthly' );
	if ( $next ) {
		/* translators: %s: date */
		echo '<p class="description">' . esc_html( sprintf( __( 'Next monthly run: %s.', 'geoaipilot' ), wp_date( get_option( 'date_format' ), $next ) ) ) . '</p>';
	}
	echo '<p>';
	geoaipilot_button( 'test_summary', __( 'Send me the summary now', 'geoaipilot' ) );
	echo '</p>';

	// 7. What this plugin does not do, and the paid options. Shown here only; no notices elsewhere.
	echo '<h2>' . esc_html__( 'Go further', 'geoaipilot' ) . '</h2>';
	echo '<p>' . esc_html__( 'This plugin checks whether AI assistants can read your site, and fixes three things. It does not rewrite your pages, it does not get your business mentioned on other sites, and it does not track whether assistants name your business. No one can promise that an assistant will mention you. If you want that work done for you, our team offers two paid options:', 'geoaipilot' ) . '</p><ul class="ul-disc">';
	echo '<li><a href="' . esc_url( GEOAIPILOT_PLANS . '#fix-pack' ) . '" target="_blank" rel="noopener">' . esc_html__( 'Fix Pack', 'geoaipilot' ) . '</a>: ' . esc_html__( 'one-time fixes for the major pages of your site, with expert help.', 'geoaipilot' ) . '</li>';
	echo '<li><a href="' . esc_url( GEOAIPILOT_PLANS ) . '" target="_blank" rel="noopener">' . esc_html__( 'Monthly plans', 'geoaipilot' ) . '</a>: ' . esc_html__( 'ongoing work by our team, month by month.', 'geoaipilot' ) . '</li></ul>';
	if ( $host && is_array( $audit ) ) {
		echo '<p class="description">' . esc_html__( 'Your public score page, with the steps to remove it:', 'geoaipilot' ) . ' <a href="' . esc_url( GEOAIPILOT_SITE . '/score/' . $host ) . '" target="_blank" rel="noopener">' . esc_html( 'geoaipilot.com/score/' . $host ) . '</a></p>';
	}
	echo '</div>';
}

/**
 * Dashboard widget for site administrators: the score and the last 7 days of AI crawler visits.
 * It can be hidden from Screen Options like any other widget.
 */
function geoaipilot_dashboard_setup() {
	if ( current_user_can( 'manage_options' ) ) {
		wp_add_dashboard_widget( 'geoaipilot_widget', __( 'GEOAIPilot: AI assistants and your site', 'geoaipilot' ), 'geoaipilot_dashboard_widget' );
	}
}
add_action( 'wp_dashboard_setup', 'geoaipilot_dashboard_setup' );

/**
 * The widget's content.
 */
function geoaipilot_dashboard_widget() {
	$audit  = get_option( 'geoaipilot_audit' );
	$totals = geoaipilot_visit_totals( geoaipilot_visits( 7 ) );
	if ( is_array( $audit ) ) {
		/* translators: 1: score out of 100, 2: date */
		echo '<p>' . esc_html( sprintf( __( 'AI-readiness score: %1$d out of 100 (checked %2$s).', 'geoaipilot' ), $audit['score'], wp_date( get_option( 'date_format' ), $audit['t'] ) ) ) . '</p>';
		echo '<p class="description">' . esc_html( geoaipilot_snapshot_text( $audit['t'] ) ) . '</p>';
	} else {
		echo '<p>' . esc_html__( 'No score yet.', 'geoaipilot' ) . '</p>';
	}
	if ( $totals ) {
		echo '<p>' . esc_html__( 'AI tool visits in the last 7 days:', 'geoaipilot' ) . '</p><ul>';
		foreach ( $totals as $bot => $hits ) {
			echo '<li>' . esc_html( $bot . ': ' . $hits ) . '</li>';
		}
		echo '</ul>';
	} else {
		echo '<p>' . esc_html__( 'No AI tool visits recorded in the last 7 days.', 'geoaipilot' ) . '</p>';
	}
	echo '<p><a href="' . esc_url( admin_url( 'tools.php?page=geoaipilot' ) ) . '">' . esc_html__( 'Open GEOAIPilot', 'geoaipilot' ) . '</a></p>';
}
