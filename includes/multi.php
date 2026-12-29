<?php
/**
 * Several shifts in one go (0.4.0, trial at Bob's request; switch:
 * Settings > "Several shifts at once", setting multi_shift).
 *
 * With it on, the shortcode renders one <form> around the whole list: each
 * open shift row has a checkbox (and a spots picker once ticked), one set of
 * fields (name, email, phone, comment) sits below the list, and a slim bar
 * stuck to the bottom of the screen shows "2 shifts · 3 spots [Continue]".
 * No popup. Without JavaScript the form still works (everything visible).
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

/* ---------- Rendering ---------- */

function vsu_render_events_multi( $events, $show_description ) {
	wp_enqueue_script( 'vsu-public', VSU_URL . 'assets/public.js', array(), VSU_VERSION, true );
	$return = get_permalink() ? get_permalink() : home_url( add_query_arg( array() ) );
	$ts     = time();
	$out    = '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vsu-multi" id="vsu-multi" novalidate>';
	$out   .= '<input type="hidden" name="action" value="vsu_signup_multi">';
	$out   .= '<input type="hidden" name="return" value="' . esc_url( $return ) . '">';
	$out   .= '<input type="hidden" name="ts" value="' . $ts . '-' . esc_attr( substr( wp_hash( 'vsu-ts|' . $ts ), 0, 12 ) ) . '">';
	$out   .= '<p class="vsu-hp" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></p>';
	$out   .= '<p class="vsu-multi-hint vsu-small">' . esc_html__( 'Tick the shifts you want, then fill in your details below.', 'volunteer-signup' ) . '</p>';
	foreach ( $events as $event_id ) {
		$out .= vsu_render_event( $event_id, $show_description, 'vsu_render_shift_multi' );
	}

	$out .= '<div class="vsu-multi-form" id="vsu-multi-form">';
	$out .= '<p class="vsu-multi-summary" id="vsu-multi-summary"></p>';
	$out .= '<div class="vsu-fields">';
	$out .= '<label for="vsu-m-name"><span>' . esc_html__( 'Your name', 'volunteer-signup' ) . '</span><input type="text" id="vsu-m-name" name="name" required maxlength="100" autocomplete="name"></label>';
	$out .= '<label for="vsu-m-email"><span>' . esc_html__( 'Email', 'volunteer-signup' ) . '</span><input type="email" id="vsu-m-email" name="email" required maxlength="190" autocomplete="email"></label>';
	if ( vsu_setting( 'ask_phone' ) ) {
		$out .= '<label for="vsu-m-phone"><span>' . esc_html__( 'Phone (optional)', 'volunteer-signup' ) . '</span><input type="tel" id="vsu-m-phone" name="phone" maxlength="40" autocomplete="tel"></label>';
	}
	if ( vsu_setting( 'ask_comment' ) ) {
		$out .= '<label for="vsu-m-comment" class="vsu-f-comment"><span>' . esc_html__( 'Comment (optional)', 'volunteer-signup' ) . '</span><input type="text" id="vsu-m-comment" name="comment" maxlength="300" placeholder="' . esc_attr__( 'e.g. names of others coming with you', 'volunteer-signup' ) . '"></label>';
	}
	$out .= '</div>';
	$out .= '<p class="vsu-multi-err" id="vsu-multi-err" role="alert"></p>';
	$out .= '<p><button type="submit" class="vsu-button" id="vsu-multi-submit">' . esc_html__( 'Sign up', 'volunteer-signup' ) . '</button></p>';
	$out .= '<p class="vsu-small">' . esc_html( __( 'We\'ll email you one link to confirm. Your spots are final once you click it.', 'volunteer-signup' ) . vsu_public_names_note() ) . '</p>';
	$out .= '</div>';

	$out .= '<div class="vsu-bar" id="vsu-bar" hidden><span class="vsu-bar-text" id="vsu-bar-text"></span><button type="button" class="vsu-button vsu-button-sm" id="vsu-bar-go">' . esc_html__( 'Continue', 'volunteer-signup' ) . '</button></div>';
	$out .= '</form>';
	return $out;
}

/** One shift line with a checkbox (and a spots picker for ticked shifts). */
function vsu_render_shift_multi( $shift ) {
	$reason = vsu_shift_closed_reason( $shift );
	$full   = $shift->left <= 0;
	/* translators: 1: spots left, 2: total spots */
	$spots = $full ? __( 'Full', 'volunteer-signup' ) : sprintf( __( '%1$d of %2$d left', 'volunteer-signup' ), $shift->left, $shift->spots );
	$desc  = trim( (string) $shift->description );
	$id    = (int) $shift->id;
	$main  = '<span class="vsu-shift-main"><span class="vsu-shift-name">' . esc_html( $shift->name ) . '</span> '
		. '<span class="vsu-shift-time">' . esc_html( vsu_fmt_span_short( $shift->start_at, $shift->end_at ) ) . '</span>'
		. ( $desc ? '<span class="vsu-shift-desc">' . esc_html( preg_replace( '/\s+/', ' ', $desc ) ) . '</span>' : '' ) . '</span>'
		. '<span class="vsu-shift-spots' . ( $full ? ' vsu-full' : '' ) . '">' . esc_html( $spots ) . '</span>';

	if ( $reason ) {
		$note = $full ? '' : '<span class="vsu-shift-note">' . esc_html( $reason ) . '</span>';
		return '<li class="vsu-shift vsu-shift-closed" id="vsu-shift-' . $id . '"><div class="vsu-shift-row"><span class="vsu-tick vsu-tick-off"></span>' . $main . $note . '</div>' . vsu_shift_people_html( $shift ) . '</li>';
	}
	$max = min( max( 1, (int) vsu_setting( 'max_spots' ) ), $shift->left );
	$sel = '';
	if ( $max > 1 ) {
		$sel = '<label class="vsu-pick-spots"><span class="screen-reader-text">' . esc_html__( 'Spots', 'volunteer-signup' ) . '</span><select name="spots[' . $id . ']" aria-label="' . esc_attr__( 'Spots', 'volunteer-signup' ) . '">';
		for ( $n = 1; $n <= $max; $n++ ) {
			/* translators: %d: spots */
			$sel .= '<option value="' . $n . '">' . esc_html( sprintf( _n( '%d spot', '%d spots', $n, 'volunteer-signup' ), $n ) ) . '</option>';
		}
		$sel .= '</select></label>';
	}
	return '<li class="vsu-shift vsu-shift-pickable" id="vsu-shift-' . $id . '" data-name="' . esc_attr( $shift->name . ' (' . wp_date( 'M j', vsu_ts( $shift->start_at ) ) . ')' ) . '">'
		. '<div class="vsu-shift-row"><label class="vsu-pick"><input type="checkbox" class="vsu-tick" name="pick[]" value="' . $id . '">' . $main . '</label>' . $sel . '</div>' . vsu_shift_people_html( $shift ) . '</li>';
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
	$phone   = sanitize_text_field( wp_unslash( $_POST['phone'] ?? '' ) );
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

	$vol     = vsu_upsert_volunteer( $email, $name, $phone );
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
