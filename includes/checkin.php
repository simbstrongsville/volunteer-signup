<?php
/**
 * Phone / tablet check-in: a full-screen page outside wp-admin at
 * /?vsu=checkin (optionally &event=<id>). Signed-in users with vsu_checkin
 * only; anyone else is sent to the WordPress login and comes straight back.
 *
 * Opens today's event (or lists today's / the next few days' events). Each
 * volunteer is one big row: tap to check in (time saved, like the roster),
 * tap again to undo. Search box, per-shift counts, "Add walk-in" form.
 * Talks to admin-ajax (vsu_ci_data / vsu_ci_toggle / vsu_ci_add) and
 * refreshes every 15 s so several phones at the stand stay in step.
 * Unconfirmed signups are listed too; checking one in confirms it, since
 * they showed up.
 */

defined( 'ABSPATH' ) || exit;

function vsu_checkin_url( $event_id = 0 ) {
	$args = array( 'vsu' => 'checkin' );
	if ( $event_id ) {
		$args['event'] = (int) $event_id;
	}
	return add_query_arg( $args, home_url( '/' ) );
}

/** Events for the picker: 2 days back to 7 days ahead, soonest first. */
function vsu_checkin_events() {
	$today = vsu_today();
	return get_posts(
		array(
			'post_type'      => 'vsu_event',
			'post_status'    => array( 'publish', 'private' ),
			'posts_per_page' => 30,
			'fields'         => 'ids',
			'meta_key'       => '_vsu_date',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array(
				array(
					'key'     => '_vsu_date',
					'value'   => array( substr( vsu_add_days( $today . ' 12:00:00', -2 ), 0, 10 ), substr( vsu_add_days( $today . ' 12:00:00', 7 ), 0, 10 ) ),
					'compare' => 'BETWEEN',
					'type'    => 'CHAR',
				),
			),
		)
	);
}

/** Everything the page shows for one event, as an array for JSON. */
function vsu_checkin_data( $event_id ) {
	$shifts = array();
	$total  = 0;
	$in     = 0;
	foreach ( vsu_event_shifts( $event_id ) as $sh ) {
		$people = array();
		foreach ( vsu_shift_signups( $sh->id, array( 'confirmed', 'pending', 'expired' ) ) as $s ) {
			$checked  = ! empty( $s->checked_in_at );
			$people[] = array(
				'id'        => (int) $s->id,
				'name'      => $s->name,
				'phone'     => $s->phone,
				'spots'     => vsu_signup_spots( $s ),
				'comment'   => (string) $s->comment,
				'confirmed' => 'confirmed' === $s->status,
				'checked'   => $checked,
				'at'        => $checked ? wp_date( 'g:i A', vsu_ts( $s->checked_in_at ) ) : '',
			);
			if ( 'confirmed' === $s->status || $checked ) {
				$total += vsu_signup_spots( $s );
			}
			if ( $checked ) {
				$in += vsu_signup_spots( $s );
			}
		}
		usort( $people, function ( $a, $b ) {
			return strcasecmp( $a['name'], $b['name'] );
		} );
		$shifts[] = array(
			'id'     => $sh->id,
			'name'   => $sh->name,
			'time'   => vsu_fmt_span_short( $sh->start_at, $sh->end_at ),
			'spots'  => $sh->spots,
			'over'   => vsu_ts( $sh->end_at ) < vsu_ts( vsu_now() ),
			'people' => $people,
		);
	}
	return array(
		'event'  => array(
			'id'       => (int) $event_id,
			'title'    => get_the_title( $event_id ),
			'date'     => wp_date( 'l, F j', vsu_ts( vsu_event_date( $event_id ) ) ),
			'location' => vsu_event_location( $event_id ),
		),
		'shifts' => $shifts,
		'total'  => $total,
		'in'     => $in,
	);
}

add_action( 'template_redirect', 'vsu_checkin_page', 0 );
function vsu_checkin_page() {
	if ( empty( $_GET['vsu'] ) || 'checkin' !== $_GET['vsu'] ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	$event_id = absint( $_GET['event'] ?? 0 );
	if ( ! is_user_logged_in() ) {
		wp_safe_redirect( wp_login_url( vsu_checkin_url( $event_id ) ) );
		exit;
	}
	if ( ! current_user_can( VSU_CAP_CHECKIN ) ) {
		vsu_render_page( __( 'Not allowed', 'volunteer-signup' ), '<p>' . esc_html__( 'Your account can\'t check volunteers in. Ask an administrator to give you the "Volunteer Check-in Helper" role.', 'volunteer-signup' ) . '</p>' );
	}

	$events = vsu_checkin_events();
	if ( ! $event_id ) {
		$today = array_values( array_filter( $events, function ( $id ) {
			return vsu_event_date( $id ) === vsu_today();
		} ) );
		if ( 1 === count( $today ) ) {
			$event_id = $today[0];
		}
	}
	if ( $event_id && 'vsu_event' !== get_post_type( $event_id ) ) {
		$event_id = 0;
	}

	$org   = vsu_setting( 'org_name' );
	$title = $event_id ? get_the_title( $event_id ) : __( 'Volunteer check-in', 'volunteer-signup' );
	echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow">'
		. '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="theme-color" content="#1d4ed8">'
		. '<title>' . esc_html( $title . ' – ' . __( 'Check-in', 'volunteer-signup' ) ) . '</title>'
		. '<link rel="stylesheet" href="' . esc_url( VSU_URL . 'assets/checkin.css?ver=' . VSU_VERSION ) . '">';
	$nav = vsu_checkin_nav_button(); // Menu board's ⋯ menu, when that plugin is active.
	echo '</head><body class="vsu-ci">';

	if ( ! $event_id ) {
		echo '<header class="ci-bar"><div class="ci-bar-title"><span class="ci-org">' . esc_html( $org ) . '</span><strong>' . esc_html__( 'Volunteer check-in', 'volunteer-signup' ) . '</strong></div>' . $nav . '</header><main class="ci-main">';
		if ( ! $events ) {
			echo '<p class="ci-empty">' . esc_html__( 'No events in the next week.', 'volunteer-signup' ) . '</p>';
		}
		echo '<ul class="ci-events">';
		foreach ( $events as $id ) {
			$d    = vsu_event_date( $id );
			$when = $d === vsu_today() ? __( 'Today', 'volunteer-signup' ) : wp_date( 'D, M j', vsu_ts( $d ) );
			echo '<li><a href="' . esc_url( vsu_checkin_url( $id ) ) . '"><span class="ci-ev-when' . ( $d === vsu_today() ? ' ci-today' : '' ) . '">' . esc_html( $when ) . '</span><span class="ci-ev-title">' . esc_html( get_the_title( $id ) ) . '</span></a></li>';
		}
		echo '</ul>';
		if ( current_user_can( VSU_CAP_CHECKIN ) ) {
			echo '<p class="ci-foot"><a href="' . esc_url( admin_url( 'admin.php?page=vsu-rosters' ) ) . '">' . esc_html__( 'Older events: full rosters', 'volunteer-signup' ) . '</a> · <a href="' . esc_url( wp_logout_url( vsu_checkin_url() ) ) . '">' . esc_html__( 'Log out', 'volunteer-signup' ) . '</a></p>';
		}
		echo '</main></body></html>';
		exit;
	}

	$boot = array(
		'ajax'    => admin_url( 'admin-ajax.php' ),
		'nonce'   => wp_create_nonce( 'vsu_checkin' ),
		'data'    => vsu_checkin_data( $event_id ),
		'i18n'    => array(
			'undo'     => __( 'Undo check-in for %s?', 'volunteer-signup' ),
			'offline'  => __( 'Can\'t reach the website. Check the connection and try again.', 'volunteer-signup' ),
			'none'     => __( 'Nobody signed up yet.', 'volunteer-signup' ),
			'nomatch'  => __( 'No one by that name.', 'volunteer-signup' ),
			'unconf'   => __( 'not confirmed', 'volunteer-signup' ),
			'of'       => __( '%1$d of %2$d checked in', 'volunteer-signup' ),
			'added'    => __( 'Added and checked in %s.', 'volunteer-signup' ),
			'tapin'    => __( 'Tap to check in', 'volunteer-signup' ),
			'noshow'   => __( 'No-show', 'volunteer-signup' ),
		),
	);
	echo '<header class="ci-bar"><a class="ci-back" href="' . esc_url( vsu_checkin_url() ) . '" aria-label="' . esc_attr__( 'All events', 'volunteer-signup' ) . '">‹</a>'
		. '<div class="ci-bar-title"><strong>' . esc_html( get_the_title( $event_id ) ) . '</strong><span class="ci-org">' . esc_html( wp_date( 'D, M j', vsu_ts( vsu_event_date( $event_id ) ) ) ) . '</span></div>'
		. '<span class="ci-count" id="ci-count"></span>' . $nav . '</header>';
	echo '<div class="ci-tools"><input type="search" id="ci-search" placeholder="' . esc_attr__( 'Find a name…', 'volunteer-signup' ) . '" autocomplete="off">'
		. '<button type="button" class="ci-btn" id="ci-add-open">' . esc_html__( '+ Walk-in', 'volunteer-signup' ) . '</button></div>';
	echo '<div class="ci-toast" id="ci-toast" role="status" aria-live="polite"></div>';
	echo '<main class="ci-main" id="ci-list"></main>';
	echo '<dialog class="ci-dialog" id="ci-add"><form method="dialog" id="ci-add-form"><h2>' . esc_html__( 'Add a walk-in', 'volunteer-signup' ) . '</h2>'
		. '<label>' . esc_html__( 'Name', 'volunteer-signup' ) . '<input name="name" required autocomplete="off"></label>'
		. '<label>' . esc_html__( 'Email', 'volunteer-signup' ) . '<input name="email" type="email" required autocomplete="off"><small>' . esc_html__( 'So their hours are counted.', 'volunteer-signup' ) . '</small></label>'
		. '<label>' . esc_html__( 'Phone (optional)', 'volunteer-signup' ) . '<input name="phone" type="tel" autocomplete="off"></label>'
		. '<label>' . esc_html__( 'Shift', 'volunteer-signup' ) . '<select name="shift" id="ci-add-shift"></select></label>'
		. '<p class="ci-err" id="ci-add-err"></p>'
		. '<div class="ci-dialog-btns"><button type="button" class="ci-btn ci-btn-plain" id="ci-add-cancel">' . esc_html__( 'Cancel', 'volunteer-signup' ) . '</button><button type="submit" class="ci-btn ci-btn-primary">' . esc_html__( 'Add and check in', 'volunteer-signup' ) . '</button></div></form></dialog>';
	echo '<script>window.VSU_CI=' . wp_json_encode( $boot ) . ';</script>';
	echo '<script src="' . esc_url( VSU_URL . 'assets/checkin.js?ver=' . VSU_VERSION ) . '"></script>';
	echo '</body></html>';
	exit;
}

/* ---------- AJAX ---------- */

function vsu_ci_guard() {
	if ( ! current_user_can( VSU_CAP_CHECKIN ) || ! check_ajax_referer( 'vsu_checkin', 'nonce', false ) ) {
		wp_send_json_error( array( 'message' => __( 'Please sign in again.', 'volunteer-signup' ) ), 403 );
	}
	nocache_headers();
}

add_action( 'wp_ajax_vsu_ci_data', function () {
	vsu_ci_guard();
	wp_send_json_success( vsu_checkin_data( absint( $_REQUEST['event'] ?? 0 ) ) );
} );

add_action( 'wp_ajax_vsu_ci_toggle', function () {
	global $wpdb;
	vsu_ci_guard();
	$signup = vsu_get_signup( absint( $_POST['signup'] ?? 0 ) );
	if ( ! $signup || 'cancelled' === $signup->status ) {
		wp_send_json_error( array( 'message' => __( 'That sign up was cancelled or removed.', 'volunteer-signup' ) ), 404 );
	}
	$on = ! empty( $_POST['on'] );
	if ( $on && ! $signup->checked_in_at ) {
		if ( 'confirmed' !== $signup->status ) {
			// They showed up, so they're confirmed now.
			$shift = vsu_get_shift( $signup->shift_id );
			$wpdb->update( vsu_table( 'signups' ), array( 'status' => 'confirmed', 'confirmed_at' => vsu_now(), 'reminded' => $shift ? vsu_reminders_already_due( $shift, vsu_now() ) : 0 ), array( 'id' => $signup->id ) );
		}
		vsu_check_in( $signup->id, get_current_user_id() );
	} elseif ( ! $on && $signup->checked_in_at ) {
		vsu_undo_check_in( $signup->id );
	}
	wp_send_json_success( vsu_checkin_data( (int) $signup->event_id ) );
} );

add_action( 'wp_ajax_vsu_ci_add', function () {
	vsu_ci_guard();
	$shift = vsu_get_shift( absint( $_POST['shift'] ?? 0 ) );
	$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	if ( ! $shift ) {
		wp_send_json_error( array( 'message' => __( 'Pick a shift.', 'volunteer-signup' ) ), 400 );
	}
	if ( '' === $name || ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Enter a name and a valid email.', 'volunteer-signup' ) ), 400 );
	}
	$new = vsu_add_walkin( $shift, $name, $email, sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) ), true );
	if ( is_wp_error( $new ) ) {
		wp_send_json_error( array( 'message' => $new->get_error_message() ), 400 );
	}
	wp_send_json_success( vsu_checkin_data( (int) $shift->event_id ) );
} );

/**
 * Concession Menu Board (0.11.1+) has a ⋯ menu on its phone page and sales
 * tally; add "Volunteer check-in" there for people who can check in.
 */
/**
 * The concession-menu-board ⋯ menu (Menu board, Sales tally, Volunteer
 * check-in, Log out) on the check-in page too (0.6.0, Bob's request). Prints
 * that plugin's nav CSS/JS (call inside <head>) and returns the header
 * button; '' when the menu board plugin isn't active.
 */
function vsu_checkin_nav_button() {
	if ( ! function_exists( 'cmb_nav_assets' ) ) {
		return '';
	}
	cmb_nav_assets( 'vsu-checkin' );
	return '<button type="button" class="cmb-nav-btn" data-cmb-nav aria-haspopup="true" aria-expanded="false" aria-label="' . esc_attr__( 'Menu', 'volunteer-signup' ) . '">⋯</button>';
}

add_filter( 'cmb_nav_links', function ( $links ) {
	if ( current_user_can( VSU_CAP_CHECKIN ) ) {
		$links[] = array(
			'id'    => 'vsu-checkin',
			'label' => __( 'Volunteer check-in', 'volunteer-signup' ),
			'url'   => vsu_checkin_url(),
		);
	}
	return $links;
} );
