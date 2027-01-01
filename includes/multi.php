<?php
/**
 * Several shifts in one go (0.4.0, trial at Bob's request; switch:
 * Settings > "Several shifts at once", setting multi_shift).
 *
 * With it on (0.8.0), each event has a "Sign up" button that opens a pop-up
 * for that event: tick its shifts, pick spots, enter the details once.
 * (0.4.0-0.7.x had tick boxes on the page and a bar at the bottom instead.)
 *
 * Sending it creates one pending signup per shift, all sharing a batch id,
 * and sends ONE "please confirm" email. Its link confirms the whole batch
 * and sends ONE "you're signed up" email listing every shift, each with its
 * own cancel/switch and calendar links. Everything after that (reminders,
 * manage, check-in, hours) is per signup, exactly as before.
 *
 * Turning the setting off brings back the one-form-per-shift layout; spots
 * per signup and the comment box work in both. To remove the feature
 * entirely, delete this file, its require, the batch branches marked
 * "multi.php" in public.php / mail.php, and assets/public.js.
 */

defined( 'ABSPATH' ) || exit;

function vsu_multi_enabled() {
	return (bool) vsu_setting( 'multi_shift' );
}

/** Signups in the same batch (including this one), oldest first. */
function vsu_batch_signups( $signup ) {
	global $wpdb;
	if ( empty( $signup->batch ) ) {
		return array( $signup );
	}
	return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . vsu_table( 'signups' ) . ' WHERE batch = %s ORDER BY id ASC', $signup->batch ) );
}

/* ---------- Rendering (0.8.0: "Sign up" button + pop-up per event) ---------- */

/*
 * Bob's 0.8.0 layout: the shift list has no tick boxes. Each event's shaded
 * footer has a green "Sign up" button (left) and, once the event has sign
 * ups, a grey "Change or Remove Sign Up" button (right). Each opens a
 * pop-up for that one event: Sign up = that event's open shifts with tick
 * boxes and spots, then name / email / affiliation / note; Change = the email box
 * that sends the person their links (vsu_handle_resend_links).
 *
 * The pop-ups are plain <div>s printed after the list. Without JavaScript
 * the buttons are #links and CSS :target shows the pop-up; public.js adds
 * Esc / backdrop close, focus and the "Sign up for 2 shifts" button text.
 */
function vsu_render_events_multi( $events, $show_description ) {
	wp_enqueue_script( 'vsu-public', VSU_URL . 'assets/public.js', array(), VSU_VERSION, true );
	$GLOBALS['vsu_modals'] = array();
	$out = '<div class="vsu-multi" id="vsu-multi">';
	foreach ( $events as $event_id ) {
		$out .= vsu_render_event( $event_id, $show_description, 'vsu_render_shift_plain', 'vsu_event_footer_html' );
	}
	$out .= '</div>' . implode( '', $GLOBALS['vsu_modals'] );
	$GLOBALS['vsu_modals'] = array();
	return $out;
}

/** A shift in the list: name, time, spots left, who's signed up. No controls. */
function vsu_render_shift_plain( $shift ) {
	$reason = vsu_shift_closed_reason( $shift );
	$full   = $shift->left <= 0;
	/* translators: 1: spots left, 2: total spots */
	$spots = $full ? __( 'Full', 'volunteer-signup' ) : sprintf( __( '%1$d of %2$d left', 'volunteer-signup' ), $shift->left, $shift->spots );
	$desc  = trim( (string) $shift->description );
	$note  = ( $reason && ! $full ) ? '<span class="vsu-shift-note">' . esc_html( $reason ) . '</span>' : '';
	return '<li class="vsu-shift' . ( $reason ? ' vsu-shift-closed' : '' ) . '" id="vsu-shift-' . (int) $shift->id . '"><div class="vsu-shift-row">'
		. '<span class="vsu-shift-main"><span class="vsu-shift-name">' . esc_html( $shift->name ) . '</span> '
		. '<span class="vsu-shift-time">' . esc_html( vsu_fmt_span_short( $shift->start_at, $shift->end_at ) ) . '</span>'
		. ( $desc ? '<span class="vsu-shift-desc">' . esc_html( preg_replace( '/\s+/', ' ', $desc ) ) . '</span>' : '' ) . '</span>'
		. '<span class="vsu-shift-spots' . ( $full ? ' vsu-full' : '' ) . '">' . esc_html( $spots ) . '</span>' . $note
		. '</div>' . vsu_shift_people_html( $shift ) . '</li>';
}

/** The event card's footer: Sign up (left), Change or Remove Sign Up (right). Queues the pop-ups. */
function vsu_event_footer_html( $event_id ) {
	$event_id = (int) $event_id;
	$shifts   = vsu_event_shifts( $event_id );
	$open     = array();
	$any_room = false;
	foreach ( $shifts as $s ) {
		if ( ! vsu_shift_closed_reason( $s ) ) {
			$open[] = $s;
		}
		$any_room = $any_room || $s->left > 0;
	}
	$out = '<div class="vsu-foot">';
	if ( $open ) {
		$out .= '<a class="vsu-button vsu-button-go" href="#vsu-su-' . $event_id . '" data-vsu-open="vsu-su-' . $event_id . '">' . esc_html__( 'Sign up', 'volunteer-signup' ) . '</a>';
		$GLOBALS['vsu_modals'][] = vsu_signup_modal_html( $event_id, $open );
	} elseif ( $shifts ) {
		$out .= '<span class="vsu-foot-note">' . esc_html( $any_room ? __( 'Sign ups are closed', 'volunteer-signup' ) : __( 'All spots filled', 'volunteer-signup' ) ) . '</span>';
	}
	if ( vsu_event_has_signups( $event_id ) ) {
		$out .= '<a class="vsu-button vsu-button-grey" href="#vsu-chg-' . $event_id . '" data-vsu-open="vsu-chg-' . $event_id . '">' . esc_html__( 'Change or Remove Sign Up', 'volunteer-signup' ) . '</a>';
		$GLOBALS['vsu_modals'][] = vsu_change_modal_html( $event_id );
	}
	return $out . '</div>';
}

/** Hidden fields every public form needs: action, return address, 2-second stamp, honeypot. */
function vsu_public_form_hidden( $action ) {
	$return = get_permalink() ? get_permalink() : home_url( add_query_arg( array() ) );
	$ts     = time();
	return '<input type="hidden" name="action" value="' . esc_attr( $action ) . '">'
		. '<input type="hidden" name="return" value="' . esc_url( $return ) . '">'
		. '<input type="hidden" name="ts" value="' . $ts . '-' . esc_attr( substr( wp_hash( 'vsu-ts|' . $ts ), 0, 12 ) ) . '">'
		. '<p class="vsu-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
}

function vsu_modal_open_html( $id, $title, $sub, $event_id ) {
	return '<div class="vsu vsu-modal" id="' . esc_attr( $id ) . '" role="dialog" aria-modal="true" aria-labelledby="' . esc_attr( $id ) . '-t">'
		. '<div class="vsu-modal-box"><div class="vsu-modal-head"><div><h3 class="vsu-modal-title" id="' . esc_attr( $id ) . '-t">' . esc_html( $title ) . '</h3>'
		. '<p class="vsu-modal-sub">' . esc_html( $sub ) . '</p></div>'
		. '<a class="vsu-modal-x" href="#vsu-event-' . (int) $event_id . '" data-vsu-close aria-label="' . esc_attr__( 'Close', 'volunteer-signup' ) . '">×</a></div>';
}

function vsu_event_sub( $event_id ) {
	$loc = vsu_event_location( $event_id );
	return get_the_title( $event_id ) . ' · ' . wp_date( 'D, M j', vsu_ts( vsu_event_date( $event_id ) ) ) . ( $loc ? ' · ' . $loc : '' );
}

/** The Sign up pop-up for one event: its open shifts with tick boxes, then the fields. */
function vsu_signup_modal_html( $event_id, $open ) {
	$f   = 'vsu-su-' . (int) $event_id;
	$max = max( 1, (int) vsu_setting( 'max_spots' ) );
	$out = vsu_modal_open_html( $f, __( 'Sign up', 'volunteer-signup' ), vsu_event_sub( $event_id ), $event_id );
	$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vsu-modal-form vsu-su-form" novalidate>' . vsu_public_form_hidden( 'vsu_signup_multi' );
	$out .= '<fieldset class="vsu-picks"><legend>' . esc_html( count( $open ) > 1 ? __( 'Pick your shifts', 'volunteer-signup' ) : __( 'Shift', 'volunteer-signup' ) ) . '</legend><ul class="vsu-shifts">';
	foreach ( $open as $shift ) {
		$id  = (int) $shift->id;
		$top = min( $max, $shift->left );
		$sel = '';
		if ( $top > 1 ) {
			$sel = '<select name="spots[' . $id . ']" aria-label="' . esc_attr( sprintf( /* translators: %s: shift name */ __( 'Spots for %s', 'volunteer-signup' ), $shift->name ) ) . '">';
			for ( $n = 1; $n <= $top; $n++ ) {
				/* translators: %d: spots */
				$sel .= '<option value="' . $n . '">' . esc_html( sprintf( _n( '%d spot', '%d spots', $n, 'volunteer-signup' ), $n ) ) . '</option>';
			}
			$sel = '<label class="vsu-pick-spots">' . $sel . '</select></label>';
		}
		/* translators: 1: spots left, 2: total spots */
		$left = sprintf( __( '%1$d of %2$d left', 'volunteer-signup' ), $shift->left, $shift->spots );
		$out .= '<li class="vsu-shift vsu-shift-pickable' . ( 1 === count( $open ) ? ' vsu-picked' : '' ) . '"><div class="vsu-shift-row">'
			. '<label class="vsu-pick"><input type="checkbox" class="vsu-tick" name="pick[]" value="' . $id . '"' . ( 1 === count( $open ) ? ' checked' : '' ) . '>'
			. '<span class="vsu-shift-main"><span class="vsu-shift-name">' . esc_html( $shift->name ) . '</span> <span class="vsu-shift-time">' . esc_html( vsu_fmt_span_short( $shift->start_at, $shift->end_at ) ) . '</span></span>'
			. '<span class="vsu-shift-spots">' . esc_html( $left ) . '</span></label>' . $sel . '</div></li>';
	}
	$out .= '</ul></fieldset><div class="vsu-fields">';
	$out .= '<label><span>' . esc_html__( 'Your name', 'volunteer-signup' ) . '</span><input type="text" name="name" required maxlength="100" autocomplete="name"></label>';
	$out .= '<label><span>' . esc_html__( 'Email', 'volunteer-signup' ) . '</span><input type="email" name="email" required maxlength="190" autocomplete="email"></label>';
	$aff = vsu_affiliation_select();
	if ( $aff ) {
		$out .= '<label class="vsu-f-aff"><span>' . esc_html__( 'Affiliation', 'volunteer-signup' ) . '</span>' . $aff . '</label>';
	}
	if ( vsu_setting( 'ask_comment' ) ) {
		$out .= '<label class="vsu-f-comment"><span>' . esc_html__( 'Note (optional)', 'volunteer-signup' ) . '</span><input type="text" name="comment" maxlength="300" placeholder="' . esc_attr__( 'e.g. names of others coming with you', 'volunteer-signup' ) . '"></label>';
	}
	$out .= '</div>' . ( vsu_public_names_note() ? '<p class="vsu-small vsu-names-note">' . esc_html( trim( vsu_public_names_note() ) ) . '</p>' : '' );
	// Bob picked "B" (0.8.1): two numbered steps in an amber-edged box above the button.
	$out .= '<ol class="vsu-steps"><li>' . esc_html__( 'Tap Sign up, and we will email you a link.', 'volunteer-signup' ) . '</li>'
		. '<li><strong>' . esc_html__( 'Check your email and click the link to confirm.', 'volunteer-signup' ) . '</strong> ' . sprintf( /* translators: %s: "not final", underlined */ esc_html__( 'Your spots are %s until you confirm with the email link.', 'volunteer-signup' ), '<u class="vsu-u">' . esc_html__( 'not final', 'volunteer-signup' ) . '</u>' ) . '</li></ol>';
	$out .= '<p class="vsu-multi-err" role="alert"></p>';
	$out .= '<p class="vsu-modal-actions"><button type="submit" class="vsu-button vsu-button-go vsu-su-submit">' . esc_html__( 'Sign up', 'volunteer-signup' ) . '</button></p>';
	return $out . '</form></div></div>';
}

/** The Change or Remove Sign Up pop-up: email box -> links email. */
function vsu_change_modal_html( $event_id ) {
	$f   = 'vsu-chg-' . (int) $event_id;
	$out = vsu_modal_open_html( $f, __( 'Change or remove your sign up', 'volunteer-signup' ), vsu_event_sub( $event_id ), $event_id );
	$out .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vsu-modal-form vsu-chg-form" novalidate>' . vsu_public_form_hidden( 'vsu_resend_links' );
	$out .= '<p>' . esc_html__( 'Enter the email you signed up with. We\'ll email you a link for each shift you\'re signed up for, to switch shifts or cancel.', 'volunteer-signup' ) . '</p>';
	$out .= '<div class="vsu-fields"><label><span>' . esc_html__( 'Your email', 'volunteer-signup' ) . '</span><input type="email" name="email" required maxlength="190" autocomplete="email"></label></div>';
	$out .= '<p class="vsu-multi-err" role="alert"></p>';
	$out .= '<p class="vsu-modal-actions"><button type="submit" class="vsu-button vsu-button-grey">' . esc_html__( 'Email me my links', 'volunteer-signup' ) . '</button></p>';
	return $out . '</form></div></div>';
}

/* ---------- Form handler ---------- */

add_action( 'admin_post_nopriv_vsu_signup_multi', 'vsu_handle_signup_multi' );
add_action( 'admin_post_vsu_signup_multi', 'vsu_handle_signup_multi' );
function vsu_handle_signup_multi() {
	global $wpdb;
	$return = wp_validate_redirect( esc_url_raw( wp_unslash( $_POST['return'] ?? '' ) ), home_url( '/' ) );
	$done   = function ( $code, $bad = array() ) use ( $return ) {
		$args = array( 'vsu_msg' => $code );
		if ( $bad ) {
			$args['vsu_bad'] = implode( '.', array_map( 'intval', $bad ) );
		}
		wp_safe_redirect( add_query_arg( $args, remove_query_arg( array( 'vsu_msg', 'vsu_bad' ), $return ) ) . '#vsu-msg' );
		exit;
	};

	$ts = explode( '-', (string) wp_unslash( $_POST['ts'] ?? '' ) );
	if ( '' !== trim( (string) wp_unslash( $_POST['website'] ?? '' ) )
		|| 2 !== count( $ts )
		|| ! hash_equals( substr( wp_hash( 'vsu-ts|' . (int) $ts[0] ), 0, 12 ), $ts[1] )
		|| time() - (int) $ts[0] < 2 ) {
		$done( 'error' );
	}

	$name    = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email   = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$affil   = vsu_clean_affiliation( wp_unslash( $_POST['affiliation'] ?? '' ) );
	$comment = vsu_setting( 'ask_comment' ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['comment'] ?? '' ) ), 0, 300 ) : '';
	$picked  = array_values( array_unique( array_filter( array_map( 'absint', (array) ( $_POST['pick'] ?? array() ) ) ) ) );
	$counts  = (array) ( $_POST['spots'] ?? array() );
	$max     = max( 1, (int) vsu_setting( 'max_spots' ) );

	if ( ! $picked ) {
		$done( 'nopick' );
	}
	if ( count( $picked ) > 20 ) {
		$done( 'error' );
	}
	if ( '' === $name || ! is_email( $email ) ) {
		$done( 'invalid' );
	}
	if ( '' === $affil && vsu_affiliations() ) {
		$done( 'affiliation' );
	}
	if ( vsu_email_blocked( $email ) ) {
		$done( 'domain' );
	}

	$ip  = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	$key = 'vsu_rl_' . md5( $ip );
	$n   = (int) get_transient( $key );
	if ( $n >= (int) apply_filters( 'vsu_rate_limit', 15 ) ) {
		$done( 'slow' );
	}
	set_transient( $key, $n + 1, HOUR_IN_SECONDS );

	// Check every shift first; all or nothing.
	$vol    = vsu_get_volunteer_by_email( $email );
	$want   = array();
	$bad    = array();
	$code   = '';
	foreach ( $picked as $sid ) {
		$shift = vsu_get_shift( $sid );
		$spots = max( 1, min( $max, absint( $counts[ $sid ] ?? 1 ) ) );
		$prev  = ( $shift && $vol ) ? vsu_find_active_signup( $vol->id, $shift->id ) : null;
		if ( $prev && 'confirmed' === $prev->status ) {
			$bad[] = $sid;
			$code  = $code ? $code : 'already_some';
			continue;
		}
		if ( ! $shift || vsu_shift_closed_reason( $shift, $prev ? $prev->id : 0, $spots ) ) {
			$bad[] = $sid;
			$code  = $code ? $code : 'some_full';
			continue;
		}
		if ( $vol && vsu_find_overlap( $vol->id, $shift ) ) {
			$bad[] = $sid;
			$code  = $code ? $code : 'overlap_some';
			continue;
		}
		$want[] = array( $shift, $spots, $prev );
	}
	// Two picked shifts at the same time.
	for ( $i = 0; $i < count( $want ); $i++ ) {
		for ( $j = $i + 1; $j < count( $want ); $j++ ) {
			if ( $want[ $i ][0]->start_at < $want[ $j ][0]->end_at && $want[ $j ][0]->start_at < $want[ $i ][0]->end_at ) {
				$bad[] = $want[ $j ][0]->id;
				$code  = $code ? $code : 'overlap_pick';
			}
		}
	}
	if ( $bad ) {
		$done( $code, $bad );
	}

	$vol     = vsu_upsert_volunteer( $email, $name, '', $affil );
	$batch   = wp_generate_password( 12, false );
	$created = array();
	foreach ( $want as $w ) {
		list( $shift, $spots, $prev ) = $w;
		if ( $prev ) {
			$wpdb->update( vsu_table( 'signups' ), array( 'status' => 'pending', 'created_at' => vsu_now(), 'spots' => $spots, 'comment' => $comment, 'batch' => $batch ), array( 'id' => $prev->id ) );
			$created[] = vsu_get_signup( $prev->id );
			continue;
		}
		$s = vsu_create_signup( $shift, $vol, 'pending', 'web', $spots, $comment );
		if ( is_wp_error( $s ) ) {
			foreach ( $created as $c ) { // Roll back: all or nothing.
				if ( empty( $c->batch ) || $c->batch === $batch ) {
					$wpdb->delete( vsu_table( 'signups' ), array( 'id' => $c->id, 'status' => 'pending' ) );
				}
			}
			$done( 'some_full', array( $shift->id ) );
		}
		$wpdb->update( vsu_table( 'signups' ), array( 'batch' => $batch ), array( 'id' => $s->id ) );
		$created[] = vsu_get_signup( $s->id );
	}
	$done( vsu_send_confirm_request_batch( $created ) ? 'sent' : 'mail' );
}

/* ---------- Emails ---------- */

/** "Please confirm" for a batch: one email, one link. Falls back to the single email for one shift. */
function vsu_send_confirm_request_batch( array $signups ) {
	if ( 1 === count( $signups ) ) {
		return vsu_send_confirm_request( $signups[0] );
	}
	$first = vsu_signup_context( $signups[0] );
	if ( ! $first ) {
		return false;
	}
	$list = '';
	foreach ( $signups as $s ) {
		$ctx = vsu_signup_context( $s );
		if ( $ctx ) {
			$list .= vsu_mail_shift_line( $ctx );
		}
	}
	$body = vsu_hello( $first )
		. '<p>' . esc_html__( 'Thanks for signing up to volunteer! Please click the button below to confirm these shifts. Your sign up is not final until you do.', 'volunteer-signup' ) . '</p>'
		. $list
		. vsu_mail_button( vsu_link( 'confirm', $signups[0] ), __( 'Confirm my spots', 'volunteer-signup' ) )
		. '<p style="color:#666;font-size:14px">' . esc_html__( 'We hold your spots for a little while. After that they may go to someone else. If you didn\'t sign up, just ignore this email.', 'volunteer-signup' ) . '</p>';
	return vsu_mail( $first['volunteer']->email, __( 'Please confirm your volunteer spots', 'volunteer-signup' ), $body, array( 'events' => wp_list_pluck( $signups, 'event_id' ) ) );
}

/** A compact block for one shift in a multi-shift email. */
function vsu_mail_shift_line( $ctx, $links = false ) {
	$sh    = $ctx['shift'];
	$sp    = vsu_signup_spots( $ctx['signup'] );
	$loc   = vsu_event_location( $ctx['event']->ID );
	$html  = '<div style="border:1px solid #e5e7eb;border-radius:6px;padding:10px 12px;margin:0 0 10px">'
		. '<strong>' . esc_html( get_the_title( $ctx['event'] ) ) . '</strong><br>'
		. esc_html( wp_date( 'l, F j', vsu_ts( $sh->start_at ) ) . ' · ' . $sh->name . ' · ' . vsu_fmt_span( $sh->start_at, $sh->end_at ) )
		/* translators: %d: spots */
		. ( $sp > 1 ? ' · ' . esc_html( sprintf( __( '%d spots', 'volunteer-signup' ), $sp ) ) : '' )
		. ( $loc ? '<br><span style="color:#666">' . esc_html( $loc ) . '</span>' : '' );
	if ( $links ) {
		$a     = 'color:#1d4ed8;font-size:14px;margin-right:12px';
		$html .= '<br><a href="' . esc_url( vsu_google_calendar_url( $ctx ) ) . '" style="' . $a . '">' . esc_html__( 'Google Calendar', 'volunteer-signup' ) . '</a>'
			. '<a href="' . esc_url( vsu_link( 'ics', $ctx['signup'] ) ) . '" style="' . $a . '">' . esc_html__( 'Apple / Outlook', 'volunteer-signup' ) . '</a>'
			. '<a href="' . esc_url( vsu_link( 'manage', $ctx['signup'] ) ) . '" style="' . $a . '">' . esc_html__( 'Cancel or switch', 'volunteer-signup' ) . '</a>';
	}
	return $html . '</div>';
}

/** One "you're signed up" email for a whole batch. */
function vsu_send_confirmed_batch( array $signups ) {
	$first = vsu_signup_context( $signups[0] );
	if ( ! $first ) {
		return false;
	}
	$list = '';
	foreach ( $signups as $s ) {
		$ctx = vsu_signup_context( $s );
		if ( $ctx ) {
			$list .= vsu_mail_shift_line( $ctx, true );
		}
	}
	$comment = trim( (string) $signups[0]->comment );
	$body    = vsu_hello( $first )
		. '<p><strong>' . esc_html__( 'You\'re signed up. Thank you!', 'volunteer-signup' ) . '</strong></p>'
		. $list
		. ( $comment ? '<p>' . esc_html__( 'Your comment:', 'volunteer-signup' ) . ' ' . esc_html( $comment ) . '</p>' : '' )
		. '<p>' . esc_html__( 'We\'ll send you a reminder before each shift. If your plans change, use the "Cancel or switch" link for that shift so someone else can take your spot.', 'volunteer-signup' ) . '</p>';
	/* translators: %d: shifts */
	return vsu_mail( $first['volunteer']->email, sprintf( __( 'You\'re signed up for %d volunteer shifts', 'volunteer-signup' ), count( $signups ) ), $body, array( 'events' => wp_list_pluck( $signups, 'event_id' ) ) );
}

/* ---------- Confirm link for a batch ---------- */

/**
 * Confirm every signup in the batch; one "you're signed up" email for the
 * ones newly confirmed. Returns array( confirmed signups, failed signups ).
 */
function vsu_confirm_batch( $signup ) {
	$GLOBALS['vsu_batch_confirming'] = true; // mail.php: skip the one-per-signup email.
	$ok   = array();
	$fail = array();
	$new  = 0;
	foreach ( vsu_batch_signups( $signup ) as $s ) {
		$r = vsu_confirm_signup( $s );
		if ( 'confirmed' === $r || 'already' === $r ) {
			$ok[] = vsu_get_signup( $s->id );
			$new += 'confirmed' === $r ? 1 : 0;
		} elseif ( 'cancelled' !== $r ) {
			$fail[] = $s;
		}
	}
	$GLOBALS['vsu_batch_confirming'] = false;
	if ( $new ) {
		vsu_send_confirmed_batch( $ok );
	}
	return array( $ok, $fail );
}

/** The confirm link of a batch: confirm them all and show one page. Exits. */
function vsu_confirm_batch_page( $signup ) {
	list( $ok, $fail ) = vsu_confirm_batch( $signup );
	$body = '';
	if ( $ok ) {
		$body .= '<p class="vsu-msg vsu-msg-ok">' . esc_html__( 'Thank you! Your spots are confirmed. We\'ll email you a reminder before each shift.', 'volunteer-signup' ) . '</p>';
		foreach ( $ok as $s ) {
			$ctx   = vsu_signup_context( $s );
			$body .= '<div class="vsu-card">' . vsu_mail_shift_line( $ctx ) . vsu_calendar_links_html( $ctx ) . vsu_page_manage_link( $s ) . '</div>';
		}
	}
	foreach ( $fail as $s ) {
		$ctx = vsu_signup_context( $s );
		if ( $ctx ) {
			/* translators: 1: shift, 2: event */
			$body .= '<p class="vsu-msg vsu-msg-err">' . esc_html( sprintf( __( 'Sorry, %1$s at %2$s filled up or has started, so that one isn\'t confirmed.', 'volunteer-signup' ), $ctx['shift']->name, get_the_title( $ctx['event'] ) ) ) . '</p>';
		}
	}
	if ( ! $ok && ! $fail ) {
		$body .= '<p>' . esc_html__( 'These sign ups were cancelled earlier, so there is nothing to confirm.', 'volunteer-signup' ) . '</p>';
	}
	vsu_render_page( $ok ? __( 'You\'re signed up!', 'volunteer-signup' ) : __( 'Not confirmed', 'volunteer-signup' ), $body . vsu_page_back() );
}
