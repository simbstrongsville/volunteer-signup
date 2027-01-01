<?php
/**
 * Emails. Everything goes through wp_mail(), so the site's WP Mail SMTP setup
 * does the delivery. Emails are simple HTML with a plain layout that reads
 * fine in any mail app.
 *
 * Sent automatically: confirm request (on signup), confirmed, reminder(s),
 * cancelled, shift changed, and blasts (blast.php). Coordinator copy of
 * cancellations goes to the "notify" address in Settings.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Send one HTML email.
 *
 * @param string $to
 * @param string $subject
 * @param string $body_html Inner HTML (already escaped).
 * @param array  $opts      { unsubscribe_url, headers }
 */
function vsu_mail( $to, $subject, $body_html, $opts = array() ) {
	$s        = vsu_settings();
	$sender   = ! empty( $opts['group'] ) ? vsu_group_sender( $opts['group'] ) : vsu_mail_sender( $opts['events'] ?? array() );
	$headers  = array( 'Content-Type: text/html; charset=UTF-8' );
	$reply_to = $sender['email'] ? $sender['email'] : $s['reply_to'];
	if ( $reply_to && is_email( $reply_to ) ) {
		$headers[] = 'Reply-To: ' . $reply_to;
	}
	if ( ! empty( $opts['unsubscribe_url'] ) ) {
		$headers[] = 'List-Unsubscribe: <' . esc_url_raw( $opts['unsubscribe_url'] ) . '>';
		$headers[] = 'List-Unsubscribe-Post: List-Unsubscribe=One-Click';
	}
	$headers = array_merge( $headers, (array) ( $opts['headers'] ?? array() ) );

	$from_name  = $sender['name'];
	$from_email = $sender['email'];
	$set_name   = function () use ( $from_name ) {
		return $from_name;
	};
	$set_email  = function () use ( $from_email ) {
		return $from_email;
	};
	if ( '' !== $from_name ) {
		add_filter( 'wp_mail_from_name', $set_name, 99 );
	}
	if ( '' !== $from_email ) {
		add_filter( 'wp_mail_from', $set_email, 99 );
	}
	$ok = wp_mail( $to, $subject, vsu_mail_layout( $subject, $body_html, $opts ), $headers );
	remove_filter( 'wp_mail_from_name', $set_name, 99 );
	remove_filter( 'wp_mail_from', $set_email, 99 );
	return (bool) $ok;
}

/**
 * Sender for an email about these events: the signup group's "Sender name"
 * and "Sender email" (Volunteers > Signup groups), when every event points
 * to the same sender; otherwise the Settings "From name" and the site's
 * normal address (WP Mail SMTP). An email covering several groups (blasts,
 * release emails) therefore uses Settings.
 *
 * @return array { name, email } ('' = leave to WordPress / WP Mail SMTP)
 */
/** The first "Sender email" among the event's signup groups, or ''. */
function vsu_event_group_email( $event_id ) {
	$terms = get_the_terms( $event_id, 'vsu_group' );
	foreach ( is_array( $terms ) ? $terms : array() as $t ) {
		$e = trim( (string) get_term_meta( $t->term_id, 'vsu_from_email', true ) );
		if ( is_email( $e ) ) {
			return $e;
		}
	}
	return '';
}

/** One group's sender, with Settings filling any blank part. */
function vsu_group_sender( $group_id ) {
	$n = trim( (string) get_term_meta( (int) $group_id, 'vsu_from_name', true ) );
	$e = trim( (string) get_term_meta( (int) $group_id, 'vsu_from_email', true ) );
	return array( 'name' => $n ? $n : trim( (string) vsu_setting( 'from_name' ) ), 'email' => is_email( $e ) ? $e : '' );
}

/** The one signup group all these events belong to (their first group), or 0. */
function vsu_events_group( $event_ids ) {
	$found = null;
	foreach ( array_unique( array_filter( array_map( 'absint', (array) $event_ids ) ) ) as $id ) {
		$terms = get_the_terms( $id, 'vsu_group' );
		$g     = is_array( $terms ) && $terms ? (int) $terms[0]->term_id : 0;
		if ( null !== $found && $found !== $g ) {
			return 0;
		}
		$found = $g;
	}
	return (int) $found;
}

function vsu_mail_sender( $event_ids ) {
	$default = array( 'name' => trim( (string) vsu_setting( 'from_name' ) ), 'email' => '' );
	$found   = null;
	foreach ( array_unique( array_filter( array_map( 'absint', (array) $event_ids ) ) ) as $id ) {
		$one   = array( 'name' => '', 'email' => '' );
		$terms = get_the_terms( $id, 'vsu_group' );
		foreach ( is_array( $terms ) ? $terms : array() as $t ) {
			$n = trim( (string) get_term_meta( $t->term_id, 'vsu_from_name', true ) );
			$e = trim( (string) get_term_meta( $t->term_id, 'vsu_from_email', true ) );
			if ( $n || $e ) {
				$one = array( 'name' => $n, 'email' => is_email( $e ) ? $e : '' );
				break;
			}
		}
		if ( null !== $found && $found !== $one ) {
			return $default; // Different senders: use Settings.
		}
		$found = $one;
	}
	if ( ! $found ) {
		return $default;
	}
	return array( 'name' => $found['name'] ? $found['name'] : $default['name'], 'email' => $found['email'] );
}

function vsu_mail_layout( $title, $body_html, $opts = array() ) {
	$org    = esc_html( vsu_setting( 'org_name' ) );
	$footer = $org;
	if ( ! empty( $opts['unsubscribe_url'] ) ) {
		$footer .= ' · <a href="' . esc_url( $opts['unsubscribe_url'] ) . '" style="color:#666">' . esc_html__( 'Stop these emails', 'volunteer-signup' ) . '</a>';
	}
	return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . esc_html( $title ) . '</title></head>'
		. '<body style="margin:0;padding:0;background:#f3f4f6;font-family:Arial,Helvetica,sans-serif;color:#1f2937;font-size:16px;line-height:1.5">'
		. '<div style="max-width:560px;margin:0 auto;padding:24px 16px">'
		. '<div style="background:#ffffff;border-radius:8px;padding:24px">' . $body_html . '</div>'
		. '<p style="text-align:center;color:#666;font-size:13px;margin:16px 0">' . $footer . '</p>'
		. '</div></body></html>';
}

function vsu_mail_button( $url, $label ) {
	return '<p style="margin:24px 0"><a href="' . esc_url( $url ) . '" style="display:inline-block;background:#1d4ed8;color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 20px;border-radius:6px">' . esc_html( $label ) . '</a></p>';
}

/** The "what, when, where" box. */
function vsu_mail_details( $ctx ) {
	$shift = $ctx['shift'];
	$event = $ctx['event'];
	$loc   = vsu_event_location( $event->ID );
	$rows  = array(
		__( 'Event', 'volunteer-signup' ) => get_the_title( $event ),
		__( 'Date', 'volunteer-signup' )  => vsu_fmt_date( $shift->start_at ),
		__( 'Shift', 'volunteer-signup' ) => $shift->name . ' (' . vsu_fmt_span( $shift->start_at, $shift->end_at ) . ')',
	);
	if ( $loc ) {
		$rows[ __( 'Where', 'volunteer-signup' ) ] = $loc;
	}
	if ( vsu_signup_spots( $ctx['signup'] ) > 1 ) {
		$rows[ __( 'Spots', 'volunteer-signup' ) ] = (string) vsu_signup_spots( $ctx['signup'] );
	}
	if ( '' !== trim( (string) ( $ctx['signup']->comment ?? '' ) ) ) {
		$rows[ __( 'Your comment', 'volunteer-signup' ) ] = $ctx['signup']->comment;
	}
	$html = '<table style="border-collapse:collapse;margin:16px 0;width:100%">';
	foreach ( $rows as $k => $v ) {
		$html .= '<tr><td style="padding:4px 12px 4px 0;color:#666;vertical-align:top;white-space:nowrap">' . esc_html( $k ) . '</td><td style="padding:4px 0;font-weight:bold">' . esc_html( $v ) . '</td></tr>';
	}
	$html .= '</table>';
	if ( trim( (string) $shift->description ) ) {
		$html .= '<p style="margin:0 0 12px">' . nl2br( esc_html( $shift->description ) ) . '</p>';
	}
	if ( trim( wp_strip_all_tags( $event->post_content ) ) ) {
		$html .= '<div style="margin:0 0 12px;padding:12px;background:#f9fafb;border-radius:6px">' . wp_kses_post( wpautop( $event->post_content ) ) . '</div>';
	}
	return $html;
}

function vsu_hello( $ctx ) {
	/* translators: %s: first name */
	return '<p>' . esc_html( sprintf( __( 'Hi %s,', 'volunteer-signup' ), vsu_first_name( $ctx['volunteer']->name ) ) ) . '</p>';
}

function vsu_first_name( $name ) {
	$parts = preg_split( '/\s+/', trim( (string) $name ) );
	return $parts && '' !== $parts[0] ? $parts[0] : __( 'there', 'volunteer-signup' );
}

/* ---------- The messages ---------- */

function vsu_send_confirm_request( $signup ) {
	$ctx = vsu_signup_context( $signup );
	if ( ! $ctx ) {
		return false;
	}
	$mins = (int) vsu_setting( 'hold_minutes' );
	$hold = $mins >= 120 && 0 === $mins % 60
		/* translators: %d: hours */
		? sprintf( _n( '%d hour', '%d hours', $mins / 60, 'volunteer-signup' ), $mins / 60 )
		/* translators: %d: minutes */
		: sprintf( _n( '%d minute', '%d minutes', $mins, 'volunteer-signup' ), $mins );

	$body = vsu_hello( $ctx )
		. '<p>' . esc_html__( 'Thanks for signing up to volunteer! Please click the button below to confirm your spot. Your sign up is not final until you do.', 'volunteer-signup' ) . '</p>'
		. vsu_mail_details( $ctx )
		. vsu_mail_button( vsu_link( 'confirm', $signup ), __( 'Confirm my spot', 'volunteer-signup' ) )
		/* translators: %s: e.g. "2 hours" */
		. '<p style="color:#666;font-size:14px">' . esc_html( sprintf( __( 'We hold your spot for %s. After that it may go to someone else. If you didn\'t sign up, just ignore this email.', 'volunteer-signup' ), $hold ) ) . '</p>';

	return vsu_mail( $ctx['volunteer']->email, __( 'Please confirm your volunteer spot', 'volunteer-signup' ), $body, array( 'events' => $ctx['event']->ID ) );
}

function vsu_send_confirmed( $signup ) {
	$ctx = vsu_signup_context( $signup );
	if ( ! $ctx ) {
		return false;
	}
	$body = vsu_hello( $ctx )
		. '<p><strong>' . esc_html__( 'You\'re signed up. Thank you!', 'volunteer-signup' ) . '</strong></p>'
		. vsu_mail_details( $ctx )
		. vsu_calendar_links_html( $ctx, true )
		. '<p>' . esc_html__( 'We\'ll send you a reminder before your shift. If your plans change, please cancel or switch shifts so someone else can take your spot:', 'volunteer-signup' ) . '</p>'
		. vsu_mail_button( vsu_link( 'manage', $signup ), __( 'Cancel or switch shifts', 'volunteer-signup' ) );
	/* translators: 1: event, 2: date */
	$subject = sprintf( __( 'You\'re signed up: %1$s, %2$s', 'volunteer-signup' ), get_the_title( $ctx['event'] ), wp_date( 'M j', vsu_ts( $ctx['shift']->start_at ) ) );
	return vsu_mail( $ctx['volunteer']->email, $subject, $body, array( 'events' => $ctx['event']->ID ) );
}

function vsu_send_reminder( $signup ) {
	$ctx = vsu_signup_context( $signup );
	if ( ! $ctx ) {
		return false;
	}
	$start = vsu_ts( $ctx['shift']->start_at );
	$days  = (int) floor( ( strtotime( wp_date( 'Y-m-d', $start ) ) - strtotime( vsu_today() ) ) / DAY_IN_SECONDS );
	if ( $days <= 0 ) {
		$when = __( 'today', 'volunteer-signup' );
	} elseif ( 1 === $days ) {
		$when = __( 'tomorrow', 'volunteer-signup' );
	} else {
		/* translators: %d: days */
		$when = sprintf( __( 'in %d days', 'volunteer-signup' ), $days );
	}
	$body = vsu_hello( $ctx )
		/* translators: %s: today / tomorrow / in 3 days */
		. '<p>' . esc_html( sprintf( __( 'This is a reminder that you\'re volunteering %s. Thank you!', 'volunteer-signup' ), $when ) ) . '</p>'
		. vsu_mail_details( $ctx )
		. '<p>' . esc_html__( 'Can\'t make it? Please cancel or switch shifts so we can fill your spot:', 'volunteer-signup' ) . '</p>'
		. vsu_mail_button( vsu_link( 'manage', $signup ), __( 'Cancel or switch shifts', 'volunteer-signup' ) );
	/* translators: 1: when, 2: event */
	$subject = sprintf( __( 'Reminder: volunteering %1$s at %2$s', 'volunteer-signup' ), $when, get_the_title( $ctx['event'] ) );
	return vsu_mail( $ctx['volunteer']->email, $subject, $body, array( 'events' => $ctx['event']->ID ) );
}

function vsu_send_cancelled( $signup ) {
	$ctx = vsu_signup_context( $signup );
	if ( ! $ctx ) {
		return false;
	}
	$body = vsu_hello( $ctx )
		. '<p>' . esc_html__( 'Your volunteer sign up has been cancelled:', 'volunteer-signup' ) . '</p>'
		. vsu_mail_details( $ctx )
		. '<p>' . esc_html__( 'Thanks for letting us know. We hope to see you at another event!', 'volunteer-signup' ) . '</p>'
		. vsu_mail_button( vsu_signup_url(), __( 'See other sign ups', 'volunteer-signup' ) );
	vsu_mail( $ctx['volunteer']->email, __( 'Your volunteer sign up was cancelled', 'volunteer-signup' ), $body, array( 'events' => $ctx['event']->ID ) );
	vsu_notify_coordinator( $ctx, __( 'cancelled', 'volunteer-signup' ) );
	return true;
}

function vsu_send_swapped( $signup, $old_shift_id ) {
	$ctx = vsu_signup_context( $signup );
	if ( ! $ctx ) {
		return false;
	}
	$body = vsu_hello( $ctx )
		. '<p><strong>' . esc_html__( 'Your shift has been changed. Here are your new details:', 'volunteer-signup' ) . '</strong></p>'
		. vsu_mail_details( $ctx )
		. vsu_mail_button( vsu_link( 'manage', $signup ), __( 'Cancel or switch shifts', 'volunteer-signup' ) );
	vsu_mail( $ctx['volunteer']->email, __( 'Your volunteer shift changed', 'volunteer-signup' ), $body, array( 'events' => $ctx['event']->ID ) );
	$old = vsu_get_shift( $old_shift_id );
	/* translators: %s: old shift name */
	vsu_notify_coordinator( $ctx, $old ? sprintf( __( 'switched from "%s" to', 'volunteer-signup' ), $old->name ) : __( 'switched to', 'volunteer-signup' ) );
	return true;
}

/**
 * Short note about a cancel or switch, to the event's signup group "Sender
 * email" (0.7.0, Bob's request: the group address gets all its
 * notifications; the old Settings "Tell me about changes" is gone). A
 * group without one gets no notice.
 */
function vsu_notify_coordinator( $ctx, $what ) {
	$to = vsu_event_group_email( $ctx['event']->ID );
	if ( ! $to ) {
		return;
	}
	$v     = $ctx['volunteer'];
	$shift = $ctx['shift'];
	/* translators: 1: volunteer name, 2: what happened, 3: shift, 4: event, 5: date */
	$line = sprintf( __( '%1$s %2$s %3$s at %4$s on %5$s.', 'volunteer-signup' ), $v->name, $what, $shift->name, get_the_title( $ctx['event'] ), vsu_fmt_date( $shift->start_at ) );
	$url  = admin_url( 'admin.php?page=vsu-rosters&event=' . (int) $shift->event_id );
	$sp   = vsu_signup_spots( $ctx['signup'] );
	$body = '<p>' . esc_html( $line ) . ( $sp > 1 ? ' ' . esc_html( sprintf( /* translators: %d: spots */ __( '(%d spots)', 'volunteer-signup' ), $sp ) ) : '' ) . '</p><p>' . esc_html( $v->email . ( ! empty( $v->affiliation ) ? ' · ' . $v->affiliation : '' ) ) . '</p>'
		. ( '' !== trim( (string) $ctx['signup']->comment ) ? '<p>' . esc_html__( 'Comment:', 'volunteer-signup' ) . ' ' . esc_html( $ctx['signup']->comment ) . '</p>' : '' )
		/* translators: %d: open spots */
		. '<p>' . esc_html( sprintf( _n( 'That shift now has %d open spot.', 'That shift now has %d open spots.', $shift->left, 'volunteer-signup' ), $shift->left ) ) . '</p>'
		. vsu_mail_button( $url, __( 'Open the roster', 'volunteer-signup' ) );
	/* translators: %s: volunteer name */
	vsu_mail( $to, sprintf( __( 'Volunteer change: %s', 'volunteer-signup' ), $v->name ), $body, array( 'events' => $ctx['event']->ID ) );
}

add_action( 'vsu_signup_confirmed', function ( $id ) {
	if ( ! empty( $GLOBALS['vsu_batch_confirming'] ) ) {
		return; // multi.php sends one email for the whole batch.
	}
	vsu_send_confirmed( vsu_get_signup( $id ) );
} );
add_action( 'vsu_signup_swapped', function ( $id, $old ) {
	vsu_send_swapped( vsu_get_signup( $id ), $old );
}, 10, 2 );
