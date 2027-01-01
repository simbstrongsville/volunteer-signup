<?php
/**
 * Shifts, volunteers and signups (custom tables, see install.php).
 *
 * A signup can hold several spots (spots column, e.g. a parent and two kids
 * on one email) and an optional comment. Spot counts, rosters and hours all
 * use spots: hours credited = shift length x spots unless overridden.
 *
 * Signup statuses:
 *   pending    form sent, waiting for the email link. Holds a spot for
 *              hold_minutes, then turns "expired" (cron).
 *   expired    never confirmed in time. The link still works if there's room.
 *   confirmed  counts toward the shift's spots; gets reminders.
 *   cancelled  by the volunteer (manage link) or an admin.
 * Check-in is separate: checked_in_at set = showed up. Hours count only for
 * checked-in signups: the hours column if set, else the shift's length.
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Shifts ---------- */

function vsu_get_shift( $id ) {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vsu_table( 'shifts' ) . ' WHERE id = %d', $id ) );
	return $row ? vsu_shift_prepare( $row ) : null;
}

/** Shifts of an event in order, each with ->taken and ->left. */
function vsu_event_shifts( $event_id ) {
	global $wpdb;
	$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . vsu_table( 'shifts' ) . ' WHERE event_id = %d ORDER BY sort ASC, start_at ASC, id ASC', $event_id ) );
	return array_map( 'vsu_shift_prepare', $rows );
}

function vsu_shift_prepare( $row ) {
	$row->id       = (int) $row->id;
	$row->event_id = (int) $row->event_id;
	$row->spots    = (int) $row->spots;
	$row->taken    = vsu_shift_taken( $row->id );
	$row->left     = max( 0, $row->spots - $row->taken );
	return $row;
}

/** Hours a shift lasts. */
function vsu_shift_length( $shift ) {
	$s = vsu_ts( $shift->start_at );
	$e = vsu_ts( $shift->end_at );
	return $e > $s ? round( ( $e - $s ) / HOUR_IN_SECONDS, 2 ) : 0;
}

/**
 * Spots in use: confirmed plus pending ones still inside their hold.
 *
 * @param int $exclude_signup Don't count this signup (when confirming it).
 */
function vsu_shift_taken( $shift_id, $exclude_signup = 0 ) {
	global $wpdb;
	$cutoff = vsu_local( vsu_ts( vsu_now() ) - (int) vsu_setting( 'hold_minutes' ) * MINUTE_IN_SECONDS );
	return (int) $wpdb->get_var(
		$wpdb->prepare(
			'SELECT COALESCE(SUM(spots),0) FROM ' . vsu_table( 'signups' ) . " WHERE shift_id = %d AND id <> %d AND ( status = 'confirmed' OR ( status = 'pending' AND created_at >= %s ) )",
			$shift_id,
			$exclude_signup,
			$cutoff
		)
	);
}

/**
 * Can the public sign up for this shift now? Returns '' if yes, else a reason.
 */
function vsu_shift_closed_reason( $shift, $exclude_signup = 0, $need = 1 ) {
	if ( ! $shift || ! vsu_event_is_visible( $shift->event_id ) ) {
		return __( 'Sign ups for this event are not open.', 'volunteer-signup' );
	}
	$close = vsu_ts( $shift->start_at ) - (float) vsu_setting( 'close_hours' ) * HOUR_IN_SECONDS;
	if ( vsu_ts( vsu_now() ) >= $close ) {
		return __( 'Sign ups for this shift have closed.', 'volunteer-signup' );
	}
	$taken = vsu_shift_taken( $shift->id, $exclude_signup );
	if ( $taken >= $shift->spots ) {
		return __( 'Sorry, this shift is full.', 'volunteer-signup' );
	}
	if ( $taken + max( 1, (int) $need ) > $shift->spots ) {
		/* translators: %d: spots left */
		return sprintf( _n( 'Sorry, this shift only has %d spot left.', 'Sorry, this shift only has %d spots left.', $shift->spots - $taken, 'volunteer-signup' ), $shift->spots - $taken );
	}
	return '';
}

/* ---------- Volunteers ---------- */

function vsu_get_volunteer( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vsu_table( 'volunteers' ) . ' WHERE id = %d', $id ) );
}

function vsu_get_volunteer_by_email( $email ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vsu_table( 'volunteers' ) . ' WHERE email = %s', strtolower( trim( $email ) ) ) );
}

/**
 * Find a volunteer by email or add one. Name and affiliation are refreshed from
 * the newest signup. Signing up again does not undo an unsubscribe from
 * blasts (an admin can, on the volunteer's page).
 */
function vsu_upsert_volunteer( $email, $name, $phone = '', $affiliation = '' ) {
	global $wpdb;
	$email = strtolower( trim( $email ) );
	$v     = vsu_get_volunteer_by_email( $email );
	if ( $v ) {
		$changes = array( 'name' => $name );
		if ( '' !== $phone ) {
			$changes['phone'] = $phone; // Nothing asks for a phone since 0.13.0; old numbers stay stored.
		}
		if ( '' !== $affiliation ) {
			$changes['affiliation'] = $affiliation;
		}
		$wpdb->update( vsu_table( 'volunteers' ), $changes, array( 'id' => $v->id ) );
		return vsu_get_volunteer( $v->id );
	}
	$wpdb->insert(
		vsu_table( 'volunteers' ),
		array(
			'email'      => $email,
			'name'       => $name,
			'phone'       => $phone,
			'affiliation' => $affiliation,
			'created_at'  => vsu_now(),
			'subscribed' => 1,
		)
	);
	return vsu_get_volunteer( $wpdb->insert_id );
}

/* ---------- Signups ---------- */

/**
 * Link token for a signup: "<id>-<32 hex>", an HMAC of the id and creation
 * time with the site's salt. Nothing secret is stored, every email for the
 * same signup carries the same working link, and changing the WordPress
 * salts (wp-config.php) would invalidate old links.
 */
function vsu_signup_token( $signup ) {
	return (int) $signup->id . '-' . substr( hash_hmac( 'sha256', 'signup|' . (int) $signup->id . '|' . $signup->created_at, wp_salt( 'auth' ) ), 0, 32 );
}

function vsu_get_signup( $id ) {
	global $wpdb;
	return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . vsu_table( 'signups' ) . ' WHERE id = %d', $id ) );
}

function vsu_get_signup_by_token( $token ) {
	if ( ! preg_match( '/^(\d+)-[a-f0-9]{32}$/', (string) $token, $m ) ) {
		return null;
	}
	$signup = vsu_get_signup( (int) $m[1] );
	return ( $signup && hash_equals( vsu_signup_token( $signup ), (string) $token ) ) ? $signup : null;
}

/** The volunteer's live (pending in hold or confirmed) signup for a shift, if any. */
function vsu_find_active_signup( $volunteer_id, $shift_id ) {
	global $wpdb;
	return $wpdb->get_row(
		$wpdb->prepare(
			'SELECT * FROM ' . vsu_table( 'signups' ) . " WHERE volunteer_id = %d AND shift_id = %d AND status IN ('pending','confirmed','expired') ORDER BY id DESC LIMIT 1",
			$volunteer_id,
			$shift_id
		)
	);
}

/** A confirmed signup of this volunteer whose shift overlaps $shift, if any. */
function vsu_find_overlap( $volunteer_id, $shift, $exclude_signup = 0 ) {
	global $wpdb;
	return $wpdb->get_row(
		$wpdb->prepare(
			'SELECT s.*, sh.name AS shift_name, sh.event_id AS sh_event FROM ' . vsu_table( 'signups' ) . ' s JOIN ' . vsu_table( 'shifts' ) . " sh ON sh.id = s.shift_id
			 WHERE s.volunteer_id = %d AND s.status = 'confirmed' AND s.id <> %d AND s.shift_id <> %d AND sh.start_at < %s AND sh.end_at > %s LIMIT 1",
			$volunteer_id,
			$exclude_signup,
			$shift->id,
			$shift->end_at,
			$shift->start_at
		)
	);
}

/**
 * Create a signup. Returns the signup row or WP_Error.
 *
 * @param string $status pending (public form) or confirmed (added by an admin).
 */
function vsu_create_signup( $shift, $volunteer, $status = 'pending', $source = 'web', $spots = 1, $comment = '' ) {
	global $wpdb;
	$now   = vsu_now();
	$row   = array(
		'shift_id'     => $shift->id,
		'event_id'     => $shift->event_id,
		'volunteer_id' => $volunteer->id,
		'status'       => $status,
		'source'       => $source,
		'created_at'   => $now,
		'spots'        => max( 1, (int) $spots ),
		'comment'      => (string) $comment,
	);
	if ( 'confirmed' === $status ) {
		$row['confirmed_at'] = $now;
		$row['reminded']     = vsu_reminders_already_due( $shift, $now );
	}
	if ( ! $wpdb->insert( vsu_table( 'signups' ), $row ) ) {
		return new WP_Error( 'vsu_db', __( 'Could not save the sign up. Please try again.', 'volunteer-signup' ) );
	}
	$id = (int) $wpdb->insert_id;

	// Two people grabbing the last spot at once: the later one loses.
	if ( 'web' === $source && vsu_shift_taken( $shift->id ) > $shift->spots ) {
		$wpdb->delete( vsu_table( 'signups' ), array( 'id' => $id ) );
		return new WP_Error( 'vsu_full', __( 'Sorry, this shift just filled up.', 'volunteer-signup' ) );
	}
	return vsu_get_signup( $id );
}

/**
 * Bitmask of reminders that are already due at $when, so confirming two
 * days out doesn't fire the "3 days to go" reminder right away.
 */
function vsu_reminders_already_due( $shift, $when ) {
	$mask  = 0;
	$until = vsu_ts( $shift->start_at ) - vsu_ts( $when );
	foreach ( vsu_reminder_days() as $i => $days ) {
		if ( $until <= $days * DAY_IN_SECONDS ) {
			$mask |= 1 << $i;
		}
	}
	return $mask;
}

/**
 * Confirm from the email link. Returns 'confirmed' | 'already' | 'cancelled'
 * | 'full' | 'closed'.
 */
function vsu_confirm_signup( $signup ) {
	global $wpdb;
	if ( 'confirmed' === $signup->status ) {
		return 'already';
	}
	if ( 'cancelled' === $signup->status ) {
		return 'cancelled';
	}
	$shift = vsu_get_shift( $signup->shift_id );
	if ( ! $shift || vsu_ts( $shift->start_at ) <= vsu_ts( vsu_now() ) || vsu_event_called_off( $shift->event_id ) ) {
		return 'closed';
	}
	if ( vsu_shift_taken( $shift->id, $signup->id ) + vsu_signup_spots( $signup ) > $shift->spots ) {
		return 'full';
	}
	$now = vsu_now();
	$wpdb->update(
		vsu_table( 'signups' ),
		array(
			'status'       => 'confirmed',
			'confirmed_at' => $now,
			'reminded'     => vsu_reminders_already_due( $shift, $now ),
		),
		array( 'id' => $signup->id )
	);
	do_action( 'vsu_signup_confirmed', (int) $signup->id );
	return 'confirmed';
}

function vsu_cancel_signup( $signup_id ) {
	global $wpdb;
	$wpdb->update(
		vsu_table( 'signups' ),
		array( 'status' => 'cancelled', 'cancelled_at' => vsu_now() ),
		array( 'id' => $signup_id )
	);
	do_action( 'vsu_signup_cancelled', (int) $signup_id );
}

/** Move a confirmed signup to another shift. Returns '' or an error message. */
function vsu_swap_signup( $signup, $new_shift_id ) {
	global $wpdb;
	$new = vsu_get_shift( $new_shift_id );
	if ( ! $new || (int) $new->id === (int) $signup->shift_id ) {
		return __( 'Please pick a different shift.', 'volunteer-signup' );
	}
	$reason = vsu_shift_closed_reason( $new, 0, vsu_signup_spots( $signup ) );
	if ( $reason ) {
		return $reason;
	}
	$clash = vsu_find_overlap( $signup->volunteer_id, $new, $signup->id );
	if ( $clash ) {
		return __( 'You already have another shift at that time.', 'volunteer-signup' );
	}
	$wpdb->update(
		vsu_table( 'signups' ),
		array(
			'shift_id' => $new->id,
			'event_id' => $new->event_id,
			'reminded' => vsu_reminders_already_due( $new, vsu_now() ),
		),
		array( 'id' => $signup->id )
	);
	do_action( 'vsu_signup_swapped', (int) $signup->id, (int) $signup->shift_id );
	return '';
}

function vsu_check_in( $signup_id, $user_id ) {
	global $wpdb;
	$wpdb->update(
		vsu_table( 'signups' ),
		array( 'checked_in_at' => vsu_now(), 'checked_in_by' => (int) $user_id ),
		array( 'id' => $signup_id )
	);
}

function vsu_undo_check_in( $signup_id ) {
	global $wpdb;
	$wpdb->query( $wpdb->prepare( 'UPDATE ' . vsu_table( 'signups' ) . ' SET checked_in_at = NULL, checked_in_by = 0 WHERE id = %d', $signup_id ) );
}

/**
 * Staff add someone to a shift (walk-in or phoned in): confirmed at once,
 * no emails, optionally checked in. Re-uses their live signup if they
 * already had one. Returns the signup or WP_Error.
 */
function vsu_add_walkin( $shift, $name, $email, $phone = '', $checkin = false, $spots = 1, $comment = '', $affiliation = '' ) {
	global $wpdb;
	$vol      = vsu_upsert_volunteer( $email, $name, $phone, $affiliation );
	$existing = vsu_find_active_signup( $vol->id, $shift->id );
	if ( $existing ) {
		$row = array( 'status' => 'confirmed', 'confirmed_at' => $existing->confirmed_at ? $existing->confirmed_at : vsu_now(), 'spots' => max( 1, (int) $spots ) );
		if ( '' !== (string) $comment ) {
			$row['comment'] = (string) $comment;
		}
		$wpdb->update( vsu_table( 'signups' ), $row, array( 'id' => $existing->id ) );
		$new = vsu_get_signup( $existing->id );
	} else {
		$new = vsu_create_signup( $shift, $vol, 'confirmed', 'admin', $spots, $comment );
	}
	if ( ! is_wp_error( $new ) && $checkin && ! $new->checked_in_at ) {
		vsu_check_in( $new->id, get_current_user_id() );
		$new = vsu_get_signup( $new->id );
	}
	return $new;
}

/** Hours credited for a signup (0 unless checked in). */
function vsu_signup_hours( $signup, $shift = null ) {
	if ( empty( $signup->checked_in_at ) ) {
		return 0;
	}
	if ( null !== $signup->hours && '' !== $signup->hours ) {
		return (float) $signup->hours;
	}
	$shift = $shift ? $shift : vsu_get_shift( $signup->shift_id );
	return $shift ? vsu_shift_length( $shift ) * vsu_signup_spots( $signup ) : 0;
}

/** Spots a signup holds (1 for rows from before 0.4.0). */
function vsu_signup_spots( $signup ) {
	return max( 1, (int) ( $signup->spots ?? 1 ) );
}

/** Signups of a shift, with volunteer fields, for rosters. */
function vsu_shift_signups( $shift_id, $statuses = array( 'confirmed', 'pending' ) ) {
	global $wpdb;
	$in = implode( ',', array_fill( 0, count( $statuses ), '%s' ) );
	return $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.*, v.name, v.email, v.phone, v.affiliation FROM ' . vsu_table( 'signups' ) . ' s JOIN ' . vsu_table( 'volunteers' ) . " v ON v.id = s.volunteer_id
			 WHERE s.shift_id = %d AND s.status IN ($in) ORDER BY s.status = 'confirmed' DESC, v.name ASC",
			array_merge( array( $shift_id ), $statuses )
		)
	);
}

/**
 * Everything the email templates and pages need about one signup.
 *
 * @return array|null { signup, shift, volunteer, event (WP_Post) }
 */
function vsu_signup_context( $signup ) {
	if ( ! $signup ) {
		return null;
	}
	$shift = vsu_get_shift( $signup->shift_id );
	$vol   = vsu_get_volunteer( $signup->volunteer_id );
	$event = $shift ? get_post( $shift->event_id ) : null;
	if ( ! $shift || ! $vol || ! $event ) {
		return null;
	}
	return array( 'signup' => $signup, 'shift' => $shift, 'volunteer' => $vol, 'event' => $event );
}

/* ---------- Links ---------- */

function vsu_link( $action, $signup ) {
	return add_query_arg( array( 'vsu' => $action, 't' => vsu_signup_token( $signup ) ), home_url( '/' ) );
}

function vsu_unsubscribe_key( $volunteer_id ) {
	return substr( hash_hmac( 'sha256', 'unsub|' . (int) $volunteer_id, wp_salt( 'auth' ) ), 0, 24 );
}

function vsu_unsubscribe_link( $volunteer_id ) {
	return add_query_arg(
		array( 'vsu' => 'unsubscribe', 'v' => (int) $volunteer_id, 'k' => vsu_unsubscribe_key( $volunteer_id ) ),
		home_url( '/' )
	);
}
