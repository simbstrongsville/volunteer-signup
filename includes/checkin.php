<?php
/**
 * Phone / tablet check-in: a full-screen page outside wp-admin at
 * /?vsu=checkin (optionally &event=<id>). Signed-in users with vsu_checkin
 * only; anyone else is sent to the WordPress login and comes straight back.
 *
 * Tabs at the bottom: Past, Today, Upcoming. Starts on Today, whose event
 * opens by itself; with nothing today it shows the next one. Upcoming events only show who has
 * signed up and let you add people: no check-in before the day. Each
 * volunteer is one big row: tap to check in (time saved, like the roster),
 * tap again to undo. Search box, per-shift counts, "+ Add" form.
 * Talks to admin-ajax (vsu_ci_data / vsu_ci_toggle / vsu_ci_add) and
 * refreshes every 15 s so several phones at the stand stay in step.
 * Unconfirmed signups are listed too; checking one in confirms it, since
 * they showed up.
 */

defined( 'ABSPATH' ) || exit;

function vsu_checkin_url( $event_id = 0, $tab = '' ) {
	$args = array( 'vsu' => 'checkin' );
	if ( $event_id ) {
		$args['event'] = (int) $event_id;
	} elseif ( $tab ) {
		$args['tab'] = $tab;
	}
	return add_query_arg( $args, home_url( '/' ) );
}

define( 'VSU_CHECKIN_PER_PAGE', 30 );

/** "Tue, Dec 29", with the year when it's more than half a year away. */
function vsu_checkin_date( $date ) {
	$far = abs( vsu_ts( $date ) - vsu_ts( vsu_today() ) ) > 183 * DAY_IN_SECONDS;
	return wp_date( $far ? 'D, M j, Y' : 'D, M j', vsu_ts( $date ) );
}

/** Which tab an event belongs to: 'past', 'today' or 'upcoming'. */
function vsu_checkin_when( $event_id ) {
	$date = vsu_event_date( $event_id );
	return $date === vsu_today() ? 'today' : ( $date > vsu_today() ? 'upcoming' : 'past' );
}

/**
 * Event ids for one tab: past events newest first, the others soonest first.
 * One more than a page is asked for, so the caller can tell there is more.
 */
function vsu_checkin_events( $tab, $page = 1 ) {
	$compare = array( 'past' => '<', 'today' => '=', 'upcoming' => '>' );
	return get_posts(
		array(
			'post_type'      => 'vsu_event',
			'post_status'    => array( 'publish', 'private' ),
			'posts_per_page' => VSU_CHECKIN_PER_PAGE + 1,
			'offset'         => VSU_CHECKIN_PER_PAGE * ( max( 1, $page ) - 1 ),
			'fields'         => 'ids',
			'meta_key'       => '_vsu_date',
			'orderby'        => array( 'meta_value' => 'past' === $tab ? 'DESC' : 'ASC', 'ID' => 'ASC' ),
			'meta_query'     => array(
				array(
					'key'     => '_vsu_date',
					'value'   => vsu_today(),
					'compare' => $compare[ $tab ],
					'type'    => 'CHAR',
				),
				array(
					'key'     => '_vsu_date',
					'value'   => '',
					'compare' => '!=',
				),
			),
		)
	);
}

/** Per event: spots offered, spots confirmed, spots checked in. */
function vsu_checkin_counts( array $event_ids ) {
	global $wpdb;
	$out = array_fill_keys( $event_ids, array( 'spots' => 0, 'signed' => 0, 'in' => 0 ) );
	if ( ! $event_ids ) {
		return $out;
	}
	$in = implode( ',', array_map( 'intval', $event_ids ) );
	// phpcs:disable WordPress.DB
	foreach ( $wpdb->get_results( 'SELECT event_id, SUM(spots) AS n FROM ' . vsu_table( 'shifts' ) . " WHERE event_id IN ($in) GROUP BY event_id" ) as $r ) {
		$out[ $r->event_id ]['spots'] = (int) $r->n;
	}
	foreach ( $wpdb->get_results( 'SELECT event_id, SUM(spots) AS n, SUM(CASE WHEN checked_in_at IS NULL THEN 0 ELSE spots END) AS c FROM ' . vsu_table( 'signups' ) . " WHERE status = 'confirmed' AND event_id IN ($in) GROUP BY event_id" ) as $r ) {
		$out[ $r->event_id ]['signed'] = (int) $r->n;
		$out[ $r->event_id ]['in']     = (int) $r->c;
	}
	// phpcs:enable
	return $out;
}

/** The Past / Today / Upcoming menu at the bottom, same look as the inventory page's. */
function vsu_checkin_tabs_html( $current ) {
	$tabs = array(
		'past'     => array( __( 'Past', 'volunteer-signup' ), '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/>' ),
		'today'    => array( __( 'Today', 'volunteer-signup' ), '<path d="M9 4H6.5A1.5 1.5 0 0 0 5 5.5v14A1.5 1.5 0 0 0 6.5 21h11a1.5 1.5 0 0 0 1.5-1.5v-14A1.5 1.5 0 0 0 17.5 4H15"/><rect x="9" y="2.5" width="6" height="3.5" rx="1"/><path d="M8.5 13.5l2.5 2.5 4.5-5"/>' ),
		'upcoming' => array( __( 'Upcoming', 'volunteer-signup' ), '<rect x="3.5" y="5" width="17" height="15.5" rx="2"/><path d="M3.5 10h17M8 2.5V6M16 2.5V6"/>' ),
	);
	$h = '<nav class="ci-tabs" aria-label="' . esc_attr__( 'Events', 'volunteer-signup' ) . '"><div>';
	foreach ( $tabs as $id => $t ) {
		$h .= '<a href="' . esc_url( vsu_checkin_url( 0, $id ) ) . '"' . ( $id === $current ? ' aria-current="page"' : '' ) . '><span class="ci-ico"><svg viewBox="0 0 24 24" aria-hidden="true">' . $t[1] . '</svg></span><span>' . esc_html( $t[0] ) . '</span></a>';
	}
	return $h . '</div></nav>';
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
				'aff'       => (string) $s->affiliation, // 0.13.0: affiliation replaces the phone / call button.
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
			'soon'   => vsu_ts( $sh->start_at ) - vsu_ts( vsu_now() ) <= HOUR_IN_SECONDS, // Someone added now is probably at the stand.
			'over'   => vsu_ts( $sh->end_at ) < vsu_ts( vsu_now() ) && ! vsu_event_called_off( $event_id ),
			'people' => $people,
		);
	}
	return array(
		'event'  => array(
			'id'       => (int) $event_id,
			'when'     => vsu_checkin_when( $event_id ),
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

	if ( $event_id && ( 'vsu_event' !== get_post_type( $event_id ) || ! in_array( get_post_status( $event_id ), array( 'publish', 'private' ), true ) ) ) {
		$event_id = 0;
	}
	$tab  = sanitize_key( $_GET['tab'] ?? '' );
	$page = max( 1, absint( $_GET['pg'] ?? 1 ) );
	if ( $event_id ) {
		$tab = vsu_checkin_when( $event_id );
	} else {
		$events = array();
		if ( ! in_array( $tab, array( 'upcoming', 'past' ), true ) ) {
			$tab    = 'today';
			$events = vsu_checkin_events( 'today' ); // Just one opens by itself.
			if ( 1 === count( $events ) ) {
				$event_id = $events[0];
			}
		} else {
			$events = vsu_checkin_events( $tab, $page );
		}
	}

	$org   = vsu_setting( 'org_name' );
	$title = $event_id ? get_the_title( $event_id ) : __( 'Volunteer check-in', 'volunteer-signup' );
	echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8">'
		. '<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover"><meta name="robots" content="noindex,nofollow">'
		. '<meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="theme-color" content="#10261a">'
		. '<title>' . esc_html( $title . ' – ' . __( 'Check-in', 'volunteer-signup' ) ) . '</title>'
		. '<link rel="stylesheet" href="' . esc_url( VSU_URL . 'assets/checkin.css?ver=' . VSU_VERSION ) . '">';
	$nav = vsu_checkin_nav_button(); // Menu board's ☰ menu, when that plugin is active.
	echo '</head><body class="vsu-ci">';

	if ( ! $event_id ) {
		echo '<header class="ci-bar">' . $nav . '<div class="ci-bar-title"><span class="ci-org">' . esc_html( $org ) . '</span><strong>' . esc_html__( 'Volunteer check-in', 'volunteer-signup' ) . '</strong></div></header><main class="ci-main">';
		if ( ! $events ) {
			$none = array(
				'today'    => __( 'No event today.', 'volunteer-signup' ),
				'upcoming' => __( 'No upcoming events.', 'volunteer-signup' ),
				'past'     => __( 'No past events.', 'volunteer-signup' ),
			);
			echo '<p class="ci-empty">' . esc_html( $none[ $tab ] ) . '</p>';
			$events = 'today' === $tab ? array_slice( vsu_checkin_events( 'upcoming' ), 0, 1 ) : array();
			if ( $events ) {
				echo '<h2 class="ci-next">' . esc_html__( 'Next event', 'volunteer-signup' ) . '</h2>';
			}
		}
		$more   = count( $events ) > VSU_CHECKIN_PER_PAGE;
		$events = array_slice( $events, 0, VSU_CHECKIN_PER_PAGE );
		$counts = vsu_checkin_counts( $events );
		echo '<ul class="ci-events">';
		foreach ( $events as $id ) {
			$d    = vsu_event_date( $id );
			$n    = $counts[ $id ];
			$soon = 'upcoming' === vsu_checkin_when( $id );
			$now  = 'today' === vsu_checkin_when( $id );
			$when = $now ? __( 'Today', 'volunteer-signup' ) : vsu_checkin_date( $d );
			$info = $soon
				? sprintf( __( '%1$d of %2$d spots filled', 'volunteer-signup' ), $n['signed'], $n['spots'] )
				: ( $n['signed'] ? sprintf( __( '%1$d of %2$d checked in', 'volunteer-signup' ), $n['in'], $n['signed'] ) : __( 'Nobody signed up', 'volunteer-signup' ) );
			if ( vsu_event_called_off( $id ) ) {
				$info = __( 'Called off', 'volunteer-signup' );
			}
			echo '<li><a href="' . esc_url( vsu_checkin_url( $id ) ) . '"><span class="ci-ev-when' . ( $now ? ' ci-today' : '' ) . '">' . esc_html( $when ) . '</span><span class="ci-ev-title">' . esc_html( get_the_title( $id ) ) . '</span><span class="ci-ev-info">' . esc_html( $info ) . '</span></a></li>';
		}
		echo '</ul>';
		$foot = array();
		if ( $page > 1 ) {
			$foot[] = '<a href="' . esc_url( add_query_arg( 'pg', $page - 1, vsu_checkin_url( 0, $tab ) ) ) . '">' . esc_html__( '‹ Back', 'volunteer-signup' ) . '</a>';
		}
		if ( $more ) {
			$foot[] = '<a href="' . esc_url( add_query_arg( 'pg', $page + 1, vsu_checkin_url( 0, $tab ) ) ) . '">' . ( 'past' === $tab ? esc_html__( 'Older events ›', 'volunteer-signup' ) : esc_html__( 'Later events ›', 'volunteer-signup' ) ) . '</a>';
		}
		if ( ! $nav ) { // Log out is in the ☰ menu; without that menu it has to be here.
			$foot[] = '<a href="' . esc_url( wp_logout_url( vsu_checkin_url() ) ) . '">' . esc_html__( 'Log out', 'volunteer-signup' ) . '</a>';
		}
		if ( $foot ) {
			echo '<p class="ci-foot">' . implode( ' · ', $foot ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput
		}
		echo '</main>' . vsu_checkin_tabs_html( $tab ) . '</body></html>'; // phpcs:ignore WordPress.Security.EscapeOutput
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
			'added'    => __( 'Added %s.', 'volunteer-signup' ),
			'addedin'  => __( 'Added and checked in %s.', 'volunteer-signup' ),
			'add'      => __( 'Add', 'volunteer-signup' ),
			'addin'    => __( 'Add and check in', 'volunteer-signup' ),
			'full'     => __( 'full', 'volunteer-signup' ),
			'tapin'    => __( 'Tap to check in', 'volunteer-signup' ),
			'filled'   => __( '%1$d of %2$d filled', 'volunteer-signup' ),
			'late'     => __( 'This event is over. Check in %s anyway?', 'volunteer-signup' ),
			'signedup' => __( 'Signed up', 'volunteer-signup' ),
			'noshow'   => __( 'No-show', 'volunteer-signup' ),
		),
	);
	echo '<header class="ci-bar">' . $nav . '' . ( 'today' === $tab && count( vsu_checkin_events( 'today' ) ) < 2 ? '' : '<a class="ci-back" href="' . esc_url( vsu_checkin_url( 0, $tab ) ) . '" aria-label="' . esc_attr__( 'All events', 'volunteer-signup' ) . '">‹</a>' )
		. '<div class="ci-bar-title"><strong>' . esc_html( get_the_title( $event_id ) ) . '</strong><span class="ci-org">' . esc_html( vsu_checkin_date( vsu_event_date( $event_id ) ) ) . '</span></div>'
		. '<span class="ci-count" id="ci-count"></span></header>';
	echo '<div class="ci-tools"><input type="search" id="ci-search" placeholder="' . esc_attr__( 'Find a name…', 'volunteer-signup' ) . '" autocomplete="off">'
		. '<button type="button" class="ci-btn" id="ci-add-open">' . esc_html__( '+ Add', 'volunteer-signup' ) . '</button></div>';
	$max   = max( 1, (int) vsu_setting( 'max_spots' ) );
	$spots = '';
	for ( $i = 1; $i <= $max; $i++ ) {
		$spots .= '<option>' . $i . '</option>';
	}
	echo '<div class="ci-toast" id="ci-toast" role="status" aria-live="polite"></div>';
	echo '<main class="ci-main" id="ci-list"></main>';
	echo '<dialog class="ci-dialog" id="ci-add"><form method="dialog" id="ci-add-form"><h2>' . esc_html__( 'Add a volunteer', 'volunteer-signup' ) . '</h2>'
		. '<label>' . esc_html__( 'Name', 'volunteer-signup' ) . '<input name="name" required autocomplete="off"></label>'
		. '<label>' . esc_html__( 'Email', 'volunteer-signup' ) . '<input name="email" type="email" required autocomplete="off"><small>' . esc_html__( 'For reminders and to count their hours.', 'volunteer-signup' ) . '</small></label>'
		. ( vsu_affiliations() ? '<label>' . esc_html__( 'Affiliation', 'volunteer-signup' ) . vsu_affiliation_select() . '</label>' : '' )
		. '<label>' . esc_html__( 'Shift', 'volunteer-signup' ) . '<select name="shift" id="ci-add-shift"></select></label>'
		. ( $max > 1 ? '<label>' . esc_html__( 'Spots', 'volunteer-signup' ) . '<select name="spots">' . $spots . '</select></label>' : '' )
		// Today it's a choice; before the day never, on a past event always.
		. ( 'today' === $tab ? '<label class="ci-tick"><input type="checkbox" name="checkin" value="1"> ' . esc_html__( 'They\'re here now, check them in', 'volunteer-signup' ) . '</label>' : '' )
		. '<p class="ci-err" id="ci-add-err"></p>'
		. '<div class="ci-dialog-btns"><button type="button" class="ci-btn ci-btn-plain" id="ci-add-cancel">' . esc_html__( 'Cancel', 'volunteer-signup' ) . '</button><button type="submit" class="ci-btn ci-btn-primary" id="ci-add-go"></button></div></form></dialog>';
	echo vsu_checkin_tabs_html( $tab ); // phpcs:ignore WordPress.Security.EscapeOutput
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
	if ( $on && 'upcoming' === vsu_checkin_when( $signup->event_id ) ) {
		wp_send_json_error( array( 'message' => __( 'Check-in opens on the day of the event.', 'volunteer-signup' ) ), 400 );
	}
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
	$when    = vsu_checkin_when( $shift->event_id );
	$checkin = 'past' === $when || ( 'today' === $when && ! empty( $_POST['checkin'] ) );
	$spots   = max( 1, min( max( 1, (int) vsu_setting( 'max_spots' ) ), absint( $_POST['spots'] ?? 1 ) ) );
	if ( '' === $name || ! is_email( $email ) ) {
		wp_send_json_error( array( 'message' => __( 'Enter a name and a valid email.', 'volunteer-signup' ) ), 400 );
	}
	$affil = vsu_clean_affiliation( wp_unslash( $_POST['affiliation'] ?? '' ) );
	if ( '' === $affil && vsu_affiliations() ) {
		wp_send_json_error( array( 'message' => __( 'Choose an affiliation.', 'volunteer-signup' ) ), 400 );
	}
	$vol  = vsu_get_volunteer_by_email( $email );
	$have = $vol ? vsu_find_active_signup( $vol->id, $shift->id ) : null;
	if ( $have ) {
		if ( 'confirmed' === $have->status && ( ! $checkin || $have->checked_in_at ) ) {
			/* translators: %s: name */
			wp_send_json_error( array( 'message' => sprintf( __( '%s is already on this shift with that email.', 'volunteer-signup' ), $vol->name ) ), 400 );
		}
		$spots = max( $spots, vsu_signup_spots( $have ) ); // Don't shrink what they signed up for.
	}
	$new = vsu_add_walkin( $shift, $name, $email, '', $checkin, $spots, '', $affil );
	if ( is_wp_error( $new ) ) {
		wp_send_json_error( array( 'message' => $new->get_error_message() ), 400 );
	}
	wp_send_json_success( vsu_checkin_data( (int) $shift->event_id ) );
} );

/**
 * The concession-menu-board ☰ menu (Menu board, Sales tally, Volunteer
 * check-in, Inventory, Log out) on the check-in page too. Prints that plugin's
 * nav CSS/JS (call inside <head>) and returns the button that goes first in
 * the header; '' when the menu board plugin isn't active or is older than
 * 0.12.0, whose menu could only open from the right.
 */
function vsu_checkin_nav_button() {
	if ( ! function_exists( 'cmb_nav_button' ) ) {
		return '';
	}
	cmb_nav_assets( 'vsu-checkin' );
	return cmb_nav_button();
}

// And "Volunteer check-in" in that menu, for people who can check in.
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
