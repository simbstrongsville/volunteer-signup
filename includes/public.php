<?php
/**
 * Public side: the [volunteer_signups] shortcode, the signup form handler,
 * and the pages behind email links (?vsu=confirm|manage|unsubscribe).
 *
 * Shortcode attributes:
 *   group="concessions"   only events in that signup group (comma list ok)
 *   description="no"      hide event descriptions
 * Put it on any page, e.g. the concessions volunteer page, in place of the
 * old signup links. The page is marked no-cache so spot counts stay live.
 */

defined( 'ABSPATH' ) || exit;

add_shortcode( 'volunteer_signups', 'vsu_shortcode' );

add_action( 'wp_enqueue_scripts', function () {
	wp_register_style( 'vsu-public', VSU_URL . 'assets/public.css', array(), VSU_VERSION );
} );

// Pages with the shortcode must not be cached (spots left, messages).
add_action( 'template_redirect', function () {
	if ( is_singular() ) {
		$post = get_queried_object();
		if ( $post && isset( $post->post_content ) && has_shortcode( $post->post_content, 'volunteer_signups' ) ) {
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true );
			}
			nocache_headers();
		}
	}
}, 5 );

function vsu_shortcode( $atts ) {
	$atts = shortcode_atts( array( 'group' => '', 'description' => 'yes' ), $atts, 'volunteer_signups' );
	wp_enqueue_style( 'vsu-public' );

	$events = vsu_visible_events( $atts['group'] );
	// Blocked email domains are flagged as people type (public.js, 0.8.5); the server still checks on submit.
	wp_enqueue_script( 'vsu-public', VSU_URL . 'assets/public.js', array(), VSU_VERSION, true );
	$out    = '<div class="vsu" data-vsu-blocked="' . esc_attr( implode( ',', vsu_blocked_domains() ) ) . '" data-vsu-blocked-msg="' . esc_attr( vsu_blocked_message() ) . '">';
	$out   .= vsu_flash_message();

	if ( ! $events ) {
		$out .= '<p class="vsu-empty">' . esc_html__( 'No volunteer sign ups are open right now.', 'volunteer-signup' ) . '</p>';
	}
	if ( $events && vsu_multi_enabled() ) {
		$out .= vsu_render_events_multi( $events, 'no' !== $atts['description'] ); // multi.php
	} else {
		foreach ( $events as $event_id ) {
			$out .= vsu_render_event( $event_id, 'no' !== $atts['description'] );
		}
	}
	$out .= vsu_change_forms_html(); // Outside the several-shifts form: forms can't nest.
	$next = vsu_setting( 'auto_release' ) ? (string) vsu_setting( 'next_release' ) : '';
	if ( $next && vsu_ts( $next ) > vsu_ts( vsu_now() ) ) {
		/* translators: %s: date */
		$out .= '<p class="vsu-next">' . esc_html( sprintf( __( 'More sign ups open %s.', 'volunteer-signup' ), wp_date( 'l, F j', vsu_ts( $next ) ) ) ) . '</p>';
	}
	return $out . '</div>';
}

function vsu_blocked_message() {
	return __( 'Sorry, email addresses from that domain can\'t be used to sign up. Please use a different email address (for example a parent\'s or a personal one).', 'volunteer-signup' );
}

function vsu_flash_message() {
	if ( empty( $_GET['vsu_msg'] ) ) {
		return '';
	}
	$code = sanitize_key( wp_unslash( $_GET['vsu_msg'] ) );
	$msgs = array(
		'sent'    => array( 'ok', __( 'Almost done! We sent you an email. Click the link in it to confirm your spot. (Check your spam folder if you don\'t see it.)', 'volunteer-signup' ) ),
		'resent'  => array( 'ok', __( 'You already started this sign up, so we sent the confirmation email again. Click the link in it to confirm your spot.', 'volunteer-signup' ) ),
		'already' => array( 'ok', __( 'You\'re already signed up for that shift. Check your email for the details.', 'volunteer-signup' ) ),
		'full'    => array( 'err', __( 'Sorry, that shift just filled up. Please pick another one.', 'volunteer-signup' ) ),
		'closed'  => array( 'err', __( 'Sorry, sign ups for that shift are closed.', 'volunteer-signup' ) ),
		'fewer'   => array( 'err', __( 'Sorry, that shift doesn\'t have that many spots left. Please pick fewer spots.', 'volunteer-signup' ) ),
		'overlap' => array( 'err', __( 'You\'re already signed up for another shift at that time.', 'volunteer-signup' ) ),
		'domain'  => array( 'err', vsu_blocked_message() ),
		'invalid' => array( 'err', __( 'Please enter your name and a valid email address.', 'volunteer-signup' ) ),
		'affiliation' => array( 'err', __( 'Please choose your affiliation.', 'volunteer-signup' ) ),
		'slow'    => array( 'err', __( 'Too many sign ups from your connection. Please wait a while and try again.', 'volunteer-signup' ) ),
		'error'   => array( 'err', __( 'Something went wrong. Please try again.', 'volunteer-signup' ) ),
		'nopick'       => array( 'err', __( 'Please tick at least one shift.', 'volunteer-signup' ) ),
		'some_full'    => array( 'err', __( 'Sorry, not enough spots are left in: %s. Nothing was signed up yet; please change your picks and try again.', 'volunteer-signup' ) ),
		'already_some' => array( 'err', __( 'You\'re already signed up for: %s. Untick it and try again.', 'volunteer-signup' ) ),
		'overlap_some' => array( 'err', __( 'You\'re already signed up for another shift at the same time as: %s. Untick it and try again.', 'volunteer-signup' ) ),
		'overlap_pick' => array( 'err', __( 'Two of your picks are at the same time: %s. Untick one and try again.', 'volunteer-signup' ) ),
		'links'         => array( 'ok', __( 'Thanks! If that email address has any upcoming sign ups, we\'ve emailed it a link for each one. (Check your spam folder if you don\'t see it.)', 'volunteer-signup' ) ),
		'invalid_email' => array( 'err', __( 'Please enter a valid email address.', 'volunteer-signup' ) ),
		'mail'    => array( 'err', __( 'We saved your spot but could not send the confirmation email. Please check your email address, or contact us.', 'volunteer-signup' ) ),
	);
	if ( ! isset( $msgs[ $code ] ) ) {
		return '';
	}
	$text = $msgs[ $code ][1];
	if ( false !== strpos( $text, '%s' ) ) { // multi.php: name the shifts.
		$names = array();
		foreach ( array_slice( array_map( 'absint', explode( '.', sanitize_text_field( wp_unslash( $_GET['vsu_bad'] ?? '' ) ) ) ), 0, 20 ) as $sid ) {
			$sh = $sid ? vsu_get_shift( $sid ) : null;
			if ( $sh ) {
				$names[] = $sh->name . ' (' . wp_date( 'M j', vsu_ts( $sh->start_at ) ) . ')';
			}
		}
		$text = sprintf( $text, $names ? implode( ', ', $names ) : __( 'one of your shifts', 'volunteer-signup' ) );
	}
	return '<div class="vsu-msg vsu-msg-' . esc_attr( $msgs[ $code ][0] ) . '" role="status" id="vsu-msg">' . esc_html( $text ) . '</div>';
}

function vsu_render_event( $event_id, $show_description = true, $render_shift = 'vsu_render_shift', $footer = 'vsu_change_link_html' ) {
	$event  = get_post( $event_id );
	$shifts = vsu_event_shifts( $event_id );
	$loc    = vsu_event_location( $event_id );
	$date   = vsu_event_date( $event_id );

	$out  = '<section class="vsu-event" id="vsu-event-' . (int) $event_id . '">';
	$out .= '<header class="vsu-event-head"><h3 class="vsu-event-title">' . esc_html( get_the_title( $event ) ) . '</h3>'
		. '<span class="vsu-event-when"><time datetime="' . esc_attr( $date ) . '">' . esc_html( wp_date( 'D, M j', vsu_ts( $date ) ) ) . '</time>'
		. ( $loc ? ' · ' . esc_html( $loc ) : '' ) . '</span></header>';
	if ( $show_description && trim( wp_strip_all_tags( $event->post_content ) ) ) {
		$out .= '<div class="vsu-event-desc">' . wp_kses_post( wpautop( $event->post_content ) ) . '</div>';
	}
	if ( ! $shifts ) {
		$out .= '<p class="vsu-small">' . esc_html__( 'Shifts coming soon.', 'volunteer-signup' ) . '</p>';
	}
	$out .= '<ul class="vsu-shifts">';
	foreach ( $shifts as $shift ) {
		$out .= call_user_func( $render_shift, $shift );
	}
	return $out . '</ul>' . call_user_func( $footer, $event_id ) . '</section>';
}

/** "5:00 – 7:00 PM", or "11:00 AM – 1:00 PM" across noon. */
function vsu_fmt_span_short( $start, $end ) {
	$s = vsu_ts( $start );
	$e = vsu_ts( $end );
	if ( wp_date( 'A', $s ) === wp_date( 'A', $e ) ) {
		return wp_date( 'g:i', $s ) . ' – ' . wp_date( 'g:i A', $e );
	}
	return vsu_fmt_span( $start, $end );
}

/**
 * One shift = one compact row: name and time, spots left, Sign up. The
 * whole row is the <summary> of a <details>, so tapping it opens the form
 * underneath (no JavaScript). Closed or full shifts are a plain row.
 */
function vsu_render_shift( $shift ) {
	$reason = vsu_shift_closed_reason( $shift );
	$full   = $shift->left <= 0;
	if ( $full ) {
		$spots = __( 'Full', 'volunteer-signup' );
	} else {
		/* translators: 1: spots left, 2: total spots */
		$spots = sprintf( __( '%1$d of %2$d left', 'volunteer-signup' ), $shift->left, $shift->spots );
	}
	$desc = trim( (string) $shift->description );
	$row  = '<span class="vsu-shift-main"><span class="vsu-shift-name">' . esc_html( $shift->name ) . '</span> '
		. '<span class="vsu-shift-time">' . esc_html( vsu_fmt_span_short( $shift->start_at, $shift->end_at ) ) . '</span>'
		. ( $desc ? '<span class="vsu-shift-desc">' . esc_html( preg_replace( '/\s+/', ' ', $desc ) ) . '</span>' : '' ) . '</span>'
		. '<span class="vsu-shift-spots' . ( $full ? ' vsu-full' : '' ) . '">' . esc_html( $spots ) . '</span>';

	$id = 'vsu-shift-' . (int) $shift->id;
	if ( $reason ) {
		$note = $full ? '' : '<span class="vsu-shift-note">' . esc_html( $reason ) . '</span>';
		return '<li class="vsu-shift vsu-shift-closed" id="' . $id . '"><div class="vsu-shift-row">' . $row . $note . '</div>' . vsu_shift_people_html( $shift ) . '</li>';
	}
	return '<li class="vsu-shift" id="' . $id . '"><details class="vsu-signup"><summary class="vsu-shift-row">' . $row
		. '<span class="vsu-button vsu-button-sm">' . esc_html__( 'Sign up', 'volunteer-signup' ) . '</span></summary>'
		. vsu_render_form( $shift ) . '</details>' . vsu_shift_people_html( $shift ) . '</li>';
}

/**
 * Who is signed up (0.6.0, Bob's request): confirmed volunteers' names, spots
 * and comments under the shift, in small text. Setting show_names.
 */
function vsu_shift_people_html( $shift ) {
	if ( ! vsu_setting( 'show_names' ) ) {
		return '';
	}
	$out = '';
	foreach ( vsu_shift_signups( $shift->id, array( 'confirmed' ) ) as $p ) {
		$sp      = vsu_signup_spots( $p );
		$comment = trim( (string) $p->comment );
		// One set of brackets (0.13.2, Bob): "Name (4 spots, note)", "Name (4 spots)", "Name (note)".
		$bits = array();
		if ( $sp > 1 ) {
			$bits[] = '<span class="vsu-person-x">' . esc_html( sprintf( /* translators: %d: spots */ __( '%d spots', 'volunteer-signup' ), $sp ) ) . '</span>';
		}
		if ( '' !== $comment ) {
			$bits[] = '<span class="vsu-person-note">' . esc_html( $comment ) . '</span>';
		}
		$out .= '<li><span class="vsu-person">' . esc_html( $p->name ) . '</span>' . ( $bits ? ' (' . implode( ', ', $bits ) . ')' : '' ) . '</li>';
	}
	return $out ? '<ul class="vsu-people" aria-label="' . esc_attr__( 'Signed up', 'volunteer-signup' ) . '">' . $out . '</ul>' : '';
}

/*
 * "Need to change your signup?" (0.7.0, Bob's request): a small text link
 * under each event. It opens an email box; sending it emails that address
 * its cancel/switch links again (vsu_handle_resend_links). The page always
 * says the same thing, so it never shows whether an email has a signup.
 * The inputs use the form="" attribute and the <form> elements are printed
 * after the list, because in the several-shifts layout the events sit
 * inside the big signup form and forms can't be nested.
 */
function vsu_change_link_html( $event_id ) {
	// Hidden until the event has someone signed up (confirmed, or still waiting to confirm), Bob 0.7.6.
	if ( ! vsu_event_has_signups( $event_id ) ) {
		return '';
	}
	$f = 'vsu-chg-' . (int) $event_id;
	$GLOBALS['vsu_change_forms'][] = $f;
	return '<details class="vsu-change"><summary>' . esc_html__( 'Need to change your sign up?', 'volunteer-signup' ) . '</summary>'
		. '<div class="vsu-change-box"><label for="' . $f . '-email">' . esc_html__( 'Your email', 'volunteer-signup' ) . '</label> '
		. '<input type="email" id="' . $f . '-email" name="email" form="' . $f . '" required maxlength="190" autocomplete="email">'
		. '<input type="text" name="website" form="' . $f . '" class="vsu-hp" tabindex="-1" autocomplete="off" aria-hidden="true">'
		. ' <button type="submit" form="' . $f . '" class="vsu-button vsu-button-sm">' . esc_html__( 'Email me my links', 'volunteer-signup' ) . '</button>'
		. '<span class="vsu-small vsu-change-help">' . esc_html__( 'We\'ll email you a link for each shift you\'re signed up for, to cancel or switch.', 'volunteer-signup' ) . '</span></div></details>';
}

/** Someone is signed up (confirmed, or still waiting to confirm) for this event. */
function vsu_event_has_signups( $event_id ) {
	global $wpdb;
	return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . vsu_table( 'signups' ) . " WHERE event_id = %d AND status IN ('confirmed','pending')", $event_id ) );
}

function vsu_change_forms_html() {
	$out    = '';
	$return = get_permalink() ? get_permalink() : home_url( add_query_arg( array() ) );
	$ts     = time();
	foreach ( (array) ( $GLOBALS['vsu_change_forms'] ?? array() ) as $f ) {
		$out .= '<form id="' . esc_attr( $f ) . '" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vsu-change-form">'
			. '<input type="hidden" name="action" value="vsu_resend_links">'
			. '<input type="hidden" name="return" value="' . esc_url( $return ) . '">'
			. '<input type="hidden" name="ts" value="' . $ts . '-' . esc_attr( substr( wp_hash( 'vsu-ts|' . $ts ), 0, 12 ) ) . '"></form>';
	}
	$GLOBALS['vsu_change_forms'] = array();
	return $out;
}

add_action( 'admin_post_nopriv_vsu_resend_links', 'vsu_handle_resend_links' );
add_action( 'admin_post_vsu_resend_links', 'vsu_handle_resend_links' );
function vsu_handle_resend_links() {
	$return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return'] ?? '' ) ), home_url( '/' ) );
	$done   = function ( $code ) use ( $return ) {
		wp_safe_redirect( add_query_arg( array( 'vsu_msg' => $code ), remove_query_arg( array( 'vsu_msg', 'vsu_bad' ), $return ) ) . '#vsu-msg' );
		exit;
	};
	$ts = explode( '-', (string) wp_unslash( $_POST['ts'] ?? '' ) );
	if ( '' !== trim( (string) wp_unslash( $_POST['website'] ?? '' ) )
		|| 2 !== count( $ts )
		|| ! hash_equals( substr( wp_hash( 'vsu-ts|' . (int) $ts[0] ), 0, 12 ), $ts[1] )
		|| time() - (int) $ts[0] < 2 ) {
		$done( 'error' );
	}
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	if ( ! is_email( $email ) ) {
		$done( 'invalid_email' );
	}
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'vsu_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= (int) apply_filters( 'vsu_rate_limit', 15 ) ) {
		$done( 'slow' );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );
	// At most one of these emails per address every 10 minutes, so the box can't be used to flood someone.
	$mkey = 'vsu_links_' . md5( strtolower( $email ) );
	if ( ! get_transient( $mkey ) ) {
		set_transient( $mkey, 1, 10 * MINUTE_IN_SECONDS );
		vsu_send_links_email( $email );
	}
	$done( 'links' ); // Same answer either way.
}

/** Upcoming signups (confirmed or still pending) for an email address. */
function vsu_upcoming_signups_for( $email ) {
	global $wpdb;
	$vol = vsu_get_volunteer_by_email( $email );
	if ( ! $vol ) {
		return array();
	}
	return $wpdb->get_results( $wpdb->prepare(
		'SELECT s.* FROM ' . vsu_table( 'signups' ) . ' s JOIN ' . vsu_table( 'shifts' ) . " sh ON sh.id = s.shift_id
		 WHERE s.volunteer_id = %d AND s.status IN ('confirmed','pending') AND sh.start_at > %s ORDER BY sh.start_at ASC",
		$vol->id,
		vsu_now()
	) );
}

/** "Your volunteer signups" email with each shift's links. Nothing is sent when there are none. */
function vsu_send_links_email( $email ) {
	$signups = vsu_upcoming_signups_for( $email );
	if ( ! $signups ) {
		return false;
	}
	$first = vsu_signup_context( $signups[0] );
	$list  = '';
	foreach ( $signups as $s ) {
		$ctx = vsu_signup_context( $s );
		if ( ! $ctx ) {
			continue;
		}
		if ( 'confirmed' === $s->status ) {
			$list .= vsu_mail_shift_line( $ctx, true );
		} else {
			$list .= str_replace( '</div>', '<br><a href="' . esc_url( vsu_link( 'confirm', $s ) ) . '" style="color:#b45309;font-size:14px;font-weight:bold">' . esc_html__( 'Not confirmed yet: click to confirm', 'volunteer-signup' ) . '</a></div>', vsu_mail_shift_line( $ctx ) );
		}
	}
	$body = vsu_hello( $first )
		. '<p>' . esc_html__( 'Here are your upcoming volunteer shifts. Use "Cancel or switch" if your plans change, so someone else can take your spot.', 'volunteer-signup' ) . '</p>'
		. $list
		. '<p style="color:#666;font-size:14px">' . esc_html__( 'You asked for this email on the sign up page. If you didn\'t, you can ignore it.', 'volunteer-signup' ) . '</p>';
	return vsu_mail( $first['volunteer']->email, __( 'Your volunteer sign ups', 'volunteer-signup' ), $body, array( 'events' => wp_list_pluck( $signups, 'event_id' ) ) );
}

/** Small note on the forms when names show on the page. */
function vsu_public_names_note() {
	return vsu_setting( 'show_names' ) ? ' ' . __( 'Your name and note will show on this page.', 'volunteer-signup' ) : '';
}

function vsu_render_form( $shift ) {
	$id     = (int) $shift->id;
	$return = get_permalink() ? get_permalink() : home_url( add_query_arg( array() ) );
	$ts     = time();
	$out    = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vsu-form vsu-form-inline">';
	$out   .= '<input type="hidden" name="action" value="vsu_signup">';
	$out   .= '<input type="hidden" name="shift" value="' . $id . '">';
	$out   .= '<input type="hidden" name="return" value="' . esc_url( $return ) . '">';
	$out   .= '<input type="hidden" name="ts" value="' . $ts . '-' . esc_attr( substr( wp_hash( 'vsu-ts|' . $ts ), 0, 12 ) ) . '">';
	$out   .= '<p class="vsu-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
	$out   .= '<div class="vsu-fields">';
	$out   .= '<label for="vsu-name-' . $id . '"><span>' . esc_html__( 'Your name', 'volunteer-signup' ) . '</span><input type="text" id="vsu-name-' . $id . '" name="name" required maxlength="100" autocomplete="name"></label>';
	$out   .= '<label for="vsu-email-' . $id . '"><span>' . esc_html__( 'Email', 'volunteer-signup' ) . '</span><input type="email" id="vsu-email-' . $id . '" name="email" required maxlength="190" autocomplete="email"></label>';
	$max = min( max( 1, (int) vsu_setting( 'max_spots' ) ), max( 1, (int) $shift->left ) );
	if ( $max > 1 ) {
		$out .= '<label for="vsu-spots-' . $id . '" class="vsu-f-spots"><span>' . esc_html__( 'Spots', 'volunteer-signup' ) . '</span><select id="vsu-spots-' . $id . '" name="spots">';
		for ( $n = 1; $n <= $max; $n++ ) {
			$out .= '<option value="' . $n . '">' . $n . '</option>';
		}
		$out .= '</select></label>';
	}
	$aff = vsu_affiliation_select( 'id="vsu-aff-' . $id . '"' );
	if ( $aff ) {
		$out .= '<label for="vsu-aff-' . $id . '" class="vsu-f-aff"><span>' . esc_html__( 'Affiliation', 'volunteer-signup' ) . '</span>' . $aff . '</label>';
	}
	if ( vsu_setting( 'ask_comment' ) ) {
		$out .= '<label for="vsu-comment-' . $id . '" class="vsu-f-comment"><span>' . esc_html__( 'Note (optional)', 'volunteer-signup' ) . '</span><input type="text" id="vsu-comment-' . $id . '" name="comment" maxlength="300" placeholder="' . esc_attr__( 'e.g. names of others coming with you', 'volunteer-signup' ) . '"></label>';
	}
	$out .= '<button type="submit" class="vsu-button">' . esc_html__( 'Sign up', 'volunteer-signup' ) . '</button>';
	$out .= '</div>';
	$out .= '<p class="vsu-small">' . esc_html( __( 'We\'ll email you a link to confirm. Your spot is final once you click it.', 'volunteer-signup' ) . vsu_public_names_note() ) . '</p>';
	return $out . '</form>';
}

/* ---------- Form handler ---------- */

add_action( 'admin_post_nopriv_vsu_signup', 'vsu_handle_signup' );
add_action( 'admin_post_vsu_signup', 'vsu_handle_signup' );
function vsu_handle_signup() {
	$return   = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return'] ?? '' ) ), home_url( '/' ) );
	$shift_id = absint( $_POST['shift'] ?? 0 );
	$done     = function ( $code ) use ( $return, $shift_id ) {
		$url = add_query_arg( array( 'vsu_msg' => $code ), remove_query_arg( 'vsu_msg', $return ) ) . '#vsu-msg';
		wp_safe_redirect( $url );
		exit;
	};

	// Bots: honeypot filled in, or the form sent within 2 seconds of loading.
	$ts = explode( '-', (string) wp_unslash( $_POST['ts'] ?? '' ) );
	if ( '' !== trim( (string) wp_unslash( $_POST['website'] ?? '' ) )
		|| 2 !== count( $ts )
		|| ! hash_equals( substr( wp_hash( 'vsu-ts|' . (int) $ts[0] ), 0, 12 ), $ts[1] )
		|| time() - (int) $ts[0] < 2 ) {
		$done( 'error' );
	}

	$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$affil   = vsu_clean_affiliation( wp_unslash( $_POST['affiliation'] ?? '' ) );
	$spots   = max( 1, min( max( 1, (int) vsu_setting( 'max_spots' ) ), absint( $_POST['spots'] ?? 1 ) ) );
	$comment = vsu_setting( 'ask_comment' ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['comment'] ?? '' ) ), 0, 300 ) : '';
	if ( '' === $name || ! is_email( $email ) ) {
		$done( 'invalid' );
	}
	if ( '' === $affil && vsu_affiliations() ) {
		$done( 'affiliation' );
	}
	if ( vsu_email_blocked( $email ) ) {
		$done( 'domain' );
	}

	// Rate limit: 15 signups an hour from one address.
	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'vsu_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= (int) apply_filters( 'vsu_rate_limit', 15 ) ) {
		$done( 'slow' );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	$shift = vsu_get_shift( $shift_id );
	$vol   = vsu_get_volunteer_by_email( $email );

	// Same person, same shift: don't make a second one.
	if ( $shift && $vol ) {
		$existing = vsu_find_active_signup( $vol->id, $shift->id );
		if ( $existing && 'confirmed' === $existing->status ) {
			$done( 'already' );
		}
		if ( $existing && ! vsu_shift_closed_reason( $shift, $existing->id, $spots ) ) {
			global $wpdb;
			// Restart the hold (with what they asked for this time) and send the link again.
			$wpdb->update( vsu_table( 'signups' ), array( 'status' => 'pending', 'created_at' => vsu_now(), 'spots' => $spots, 'comment' => $comment ), array( 'id' => $existing->id ) );
			vsu_send_confirm_request( vsu_get_signup( $existing->id ) );
			$done( 'resent' );
		}
	}

	$reason = vsu_shift_closed_reason( $shift );
	if ( $reason ) {
		$done( $shift && $shift->left <= 0 ? 'full' : 'closed' );
	}
	if ( vsu_shift_closed_reason( $shift, 0, $spots ) ) {
		$done( 'fewer' );
	}
	if ( $vol && vsu_find_overlap( $vol->id, $shift ) ) {
		$done( 'overlap' );
	}

	$vol    = vsu_upsert_volunteer( $email, $name, '', $affil );
	$signup = vsu_create_signup( $shift, $vol, 'pending', 'web', $spots, $comment );
	if ( is_wp_error( $signup ) ) {
		$done( 'vsu_full' === $signup->get_error_code() ? 'full' : 'error' );
	}
	$done( vsu_send_confirm_request( $signup ) ? 'sent' : 'mail' );
}

/* ---------- Email link pages ---------- */

add_action( 'template_redirect', 'vsu_link_pages', 1 );
function vsu_link_pages() {
	if ( empty( $_GET['vsu'] ) ) {
		return;
	}
	$action = sanitize_key( wp_unslash( $_GET['vsu'] ) );
	if ( ! in_array( $action, array( 'confirm', 'manage', 'unsubscribe', 'ics' ), true ) ) {
		return;
	}
	nocache_headers();
	header( 'X-Robots-Tag: noindex, nofollow' );
	header( 'Referrer-Policy: no-referrer' );

	if ( 'unsubscribe' === $action ) {
		vsu_page_unsubscribe();
	}

	$token  = sanitize_text_field( wp_unslash( $_GET['t'] ?? '' ) );
	$signup = vsu_get_signup_by_token( $token );
	$ctx    = vsu_signup_context( $signup );
	if ( ! $ctx ) {
		vsu_render_page( __( 'Link not found', 'volunteer-signup' ), '<p>' . esc_html__( 'This link is not valid any more. If you copied it, make sure you got all of it.', 'volunteer-signup' ) . '</p>' . vsu_page_back() );
	}

	if ( 'ics' === $action ) {
		if ( 'confirmed' !== $signup->status ) {
			vsu_render_page( __( 'Not confirmed', 'volunteer-signup' ), '<p>' . esc_html__( 'This sign up isn\'t confirmed (or was cancelled), so there\'s nothing to add to your calendar.', 'volunteer-signup' ) . '</p>' . vsu_page_back() );
		}
		vsu_serve_ics( $ctx );
	}

	if ( 'confirm' === $action && ! empty( $signup->batch ) && count( vsu_batch_signups( $signup ) ) > 1 ) {
		vsu_confirm_batch_page( $signup ); // multi.php
	}
	if ( 'confirm' === $action ) {
		$result = vsu_confirm_signup( $signup );
		$signup = vsu_get_signup( $signup->id );
		$ctx    = vsu_signup_context( $signup );
		switch ( $result ) {
			case 'confirmed':
			case 'already':
				vsu_render_page(
					__( 'You\'re signed up!', 'volunteer-signup' ),
					'<p class="vsu-msg vsu-msg-ok">' . esc_html__( 'Thank you! Your spot is confirmed. We\'ll email you a reminder before your shift.', 'volunteer-signup' ) . '</p>'
					. vsu_page_details( $ctx ) . vsu_calendar_links_html( $ctx ) . vsu_page_manage_link( $signup ) . vsu_page_back()
				);
				// No break: vsu_render_page exits.
			case 'cancelled':
				vsu_render_page( __( 'Sign up cancelled', 'volunteer-signup' ), '<p>' . esc_html__( 'This sign up was cancelled earlier, so there is nothing to confirm. You\'re welcome to sign up again.', 'volunteer-signup' ) . '</p>' . vsu_page_back() );
			case 'full':
				vsu_render_page( __( 'Sorry, this shift filled up', 'volunteer-signup' ), '<p>' . esc_html__( 'Your spot was released because it wasn\'t confirmed in time, and the shift is now full. Please pick another shift.', 'volunteer-signup' ) . '</p>' . vsu_page_details( $ctx ) . vsu_page_back() );
			default:
				vsu_render_page( __( 'Sign ups closed', 'volunteer-signup' ), '<p>' . esc_html__( 'Sign ups for this shift have closed, so it can\'t be confirmed.', 'volunteer-signup' ) . '</p>' . vsu_page_back() );
		}
	}

	vsu_page_manage( $signup, $ctx );
}

function vsu_page_manage( $signup, $ctx ) {
	$msg  = '';
	$open = vsu_ts( $ctx['shift']->start_at ) > vsu_ts( vsu_now() );

	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) && $open ) {
		$do = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
		if ( 'cancel' === $do && in_array( $signup->status, array( 'confirmed', 'pending', 'expired' ), true ) ) {
			vsu_cancel_signup( $signup->id );
			vsu_send_cancelled( vsu_get_signup( $signup->id ) );
			vsu_render_page( __( 'Sign up cancelled', 'volunteer-signup' ), '<p class="vsu-msg vsu-msg-ok">' . esc_html__( 'Your sign up is cancelled. Thanks for letting us know, so someone else can take the spot.', 'volunteer-signup' ) . '</p>' . vsu_page_details( $ctx ) . vsu_page_back() );
		}
		if ( 'swap' === $do && 'confirmed' === $signup->status ) {
			$err = vsu_swap_signup( $signup, absint( $_POST['shift'] ?? 0 ) );
			if ( '' === $err ) {
				$signup = vsu_get_signup( $signup->id );
				$ctx    = vsu_signup_context( $signup );
				$msg    = '<p class="vsu-msg vsu-msg-ok">' . esc_html__( 'Done! You\'re now signed up for this shift. We emailed you the new details.', 'volunteer-signup' ) . '</p>';
			} else {
				$msg = '<p class="vsu-msg vsu-msg-err">' . esc_html( $err ) . '</p>';
			}
		}
	}

	$s    = $signup->status;
	$body = $msg . vsu_page_details( $ctx );

	if ( 'cancelled' === $s ) {
		vsu_render_page( __( 'Sign up cancelled', 'volunteer-signup' ), '<p>' . esc_html__( 'This sign up is cancelled.', 'volunteer-signup' ) . '</p>' . $body . vsu_page_back() );
	}
	if ( ! $open ) {
		vsu_render_page( __( 'Your volunteer shift', 'volunteer-signup' ), $body . '<p>' . esc_html__( 'This shift has started or is over, so it can\'t be changed here.', 'volunteer-signup' ) . '</p>' . vsu_page_back() );
	}
	if ( 'confirmed' !== $s ) {
		$body = '<p class="vsu-msg vsu-msg-err">' . esc_html__( 'This sign up isn\'t confirmed yet.', 'volunteer-signup' ) . '</p>' . $body
			. '<p><a class="vsu-button" href="' . esc_url( vsu_link( 'confirm', $signup ) ) . '">' . esc_html__( 'Confirm my spot', 'volunteer-signup' ) . '</a></p>';
	}

	// Switch: other open shifts at the same event.
	if ( 'confirmed' === $s ) {
		$body   .= vsu_calendar_links_html( $ctx );
		$choices = '';
		foreach ( vsu_event_shifts( $ctx['shift']->event_id ) as $other ) {
			if ( $other->id === (int) $signup->shift_id || vsu_shift_closed_reason( $other ) ) {
				continue;
			}
			/* translators: %d: spots left */
			$left     = sprintf( _n( '%d spot left', '%d spots left', $other->left, 'volunteer-signup' ), $other->left );
			$choices .= '<label class="vsu-choice"><input type="radio" name="shift" value="' . (int) $other->id . '" required> <strong>' . esc_html( $other->name ) . '</strong> ' . esc_html( vsu_fmt_span( $other->start_at, $other->end_at ) ) . ' <span class="vsu-small">(' . esc_html( $left ) . ')</span></label>';
		}
		$body .= '<h2>' . esc_html__( 'Switch to a different shift', 'volunteer-signup' ) . '</h2>';
		if ( $choices ) {
			$body .= '<form method="post" class="vsu-form"><input type="hidden" name="do" value="swap">' . $choices
				. '<p><button type="submit" class="vsu-button">' . esc_html__( 'Switch shifts', 'volunteer-signup' ) . '</button></p></form>';
		} else {
			$body .= '<p>' . esc_html__( 'No other shifts at this event have room right now.', 'volunteer-signup' ) . '</p>';
		}
	}

	$body .= '<h2>' . esc_html__( 'Can\'t make it?', 'volunteer-signup' ) . '</h2>'
		. '<form method="post" class="vsu-form" onsubmit="return confirm(\'' . esc_js( __( 'Cancel this sign up?', 'volunteer-signup' ) ) . '\');"><input type="hidden" name="do" value="cancel">'
		. '<p><button type="submit" class="vsu-button vsu-button-danger">' . esc_html__( 'Cancel my sign up', 'volunteer-signup' ) . '</button></p></form>'
		. vsu_page_back();

	vsu_render_page( __( 'Your volunteer shift', 'volunteer-signup' ), $body );
}

function vsu_page_unsubscribe() {
	$vid = absint( $_GET['v'] ?? 0 );
	$key = sanitize_text_field( wp_unslash( $_GET['k'] ?? '' ) );
	$vol = $vid ? vsu_get_volunteer( $vid ) : null;
	if ( ! $vol || ! hash_equals( vsu_unsubscribe_key( $vid ), $key ) ) {
		vsu_render_page( __( 'Link not found', 'volunteer-signup' ), '<p>' . esc_html__( 'This link is not valid.', 'volunteer-signup' ) . '</p>' . vsu_page_back() );
	}
	if ( 'POST' === ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) {
		$on = ! empty( $_POST['resubscribe'] );
		vsu_set_subscribed( $vid, $on );
		if ( isset( $_POST['List-Unsubscribe'] ) ) { // Mail app one-click (RFC 8058).
			status_header( 200 );
			exit;
		}
		vsu_render_page(
			$on ? __( 'You\'re back on the list', 'volunteer-signup' ) : __( 'You\'re unsubscribed', 'volunteer-signup' ),
			'<p>' . ( $on ? esc_html__( 'You\'ll get emails about new volunteer sign ups again.', 'volunteer-signup' ) : esc_html__( 'You won\'t get emails about new volunteer sign ups any more. You\'ll still get confirmations and reminders for shifts you sign up for.', 'volunteer-signup' ) ) . '</p>'
			. ( $on ? '' : '<form method="post"><input type="hidden" name="resubscribe" value="1"><p><button class="vsu-button" type="submit">' . esc_html__( 'Oops, keep sending them', 'volunteer-signup' ) . '</button></p></form>' )
			. vsu_page_back()
		);
	}
	vsu_render_page(
		__( 'Stop volunteer emails?', 'volunteer-signup' ),
		/* translators: %s: email */
		'<p>' . esc_html( sprintf( __( 'Stop sending emails about new volunteer sign ups to %s?', 'volunteer-signup' ), $vol->email ) ) . '</p>'
		. '<form method="post"><p><button class="vsu-button" type="submit">' . esc_html__( 'Yes, unsubscribe me', 'volunteer-signup' ) . '</button></p></form>'
		. vsu_page_back()
	);
}

function vsu_page_details( $ctx ) {
	return '<div class="vsu-card">' . vsu_mail_details( $ctx ) . '</div>';
}

function vsu_page_manage_link( $signup ) {
	return '<p><a href="' . esc_url( vsu_link( 'manage', $signup ) ) . '">' . esc_html__( 'Need to cancel or switch shifts?', 'volunteer-signup' ) . '</a></p>';
}

function vsu_page_back() {
	return '<p class="vsu-back"><a href="' . esc_url( vsu_signup_url() ) . '">' . esc_html__( '← Back to volunteer sign ups', 'volunteer-signup' ) . '</a></p>';
}

/** A small standalone page (theme-independent), then exit. */
function vsu_render_page( $title, $body ) {
	status_header( 200 );
	header( 'Content-Type: text/html; charset=utf-8' );
	$org = vsu_setting( 'org_name' );
	echo '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">'
		. '<title>' . esc_html( $title . ' – ' . $org ) . '</title>'
		. '<link rel="stylesheet" href="' . esc_url( VSU_URL . 'assets/public.css?ver=' . VSU_VERSION ) . '">'
		. '</head><body class="vsu-page"><main class="vsu vsu-page-main">'
		. '<p class="vsu-org">' . esc_html( $org ) . '</p>'
		. '<h1>' . esc_html( $title ) . '</h1>' . $body // phpcs:ignore -- built from escaped parts.
		. '</main></body></html>';
	exit;
}
