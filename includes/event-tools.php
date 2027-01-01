<?php
/**
 * Creating and changing events from code. The concession-games plugin calls
 * these to make sign ups for its schedule, so keep the names and arguments.
 *
 * None of them check who is asking; the caller does. Nothing here sends
 * email: staff are told who signed up and tell people themselves.
 */

defined( 'ABSPATH' ) || exit;

/**
 * Create and publish an event with its shifts. When it shows on the sign up
 * page is decided by the regular release schedule.
 *
 * @param array $in title, date (Y-m-d), location, description, group (term id),
 *                  shifts: list of { name, start, end (HH:MM), spots, description }.
 *                  An end at or before the start is the next day.
 * @return int|WP_Error Event id.
 */
function vsu_create_event( array $in ) {
	global $wpdb;
	$date   = (string) ( $in['date'] ?? '' );
	$title  = sanitize_text_field( $in['title'] ?? '' );
	$shifts = array();
	foreach ( (array) ( $in['shifts'] ?? array() ) as $s ) {
		$hhmm = '/^([01]\d|2[0-3]):[0-5]\d$/';
		if ( ! preg_match( $hhmm, $s['start'] ?? '' ) || ! preg_match( $hhmm, $s['end'] ?? '' ) ) {
			return new WP_Error( 'vsu_event', __( 'Every shift needs a start and an end time.', 'volunteer-signup' ) );
		}
		$name     = sanitize_text_field( $s['name'] ?? '' );
		$start    = $date . ' ' . $s['start'] . ':00';
		$end      = $date . ' ' . $s['end'] . ':00';
		$shifts[] = array(
			'name'        => '' === $name ? __( 'Shift', 'volunteer-signup' ) : $name,
			'description' => sanitize_textarea_field( $s['description'] ?? '' ),
			'start_at'    => $start,
			'end_at'      => $end <= $start ? vsu_shift_clock( $end, 1 ) : $end,
			'spots'       => max( 1, min( 999, (int) ( $s['spots'] ?? 1 ) ) ),
			'sort'        => count( $shifts ),
		);
	}
	if ( '' === $title || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || ! $shifts ) {
		return new WP_Error( 'vsu_event', __( 'An event needs a title, a date and at least one shift.', 'volunteer-signup' ) );
	}

	// A draft until it's complete: publishing is what can put it on the page.
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'vsu_event',
				'post_status'  => 'draft',
				'post_title'   => $title,
				'post_content' => wp_kses_post( $in['description'] ?? '' ),
			)
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		return $id;
	}
	update_post_meta( $id, '_vsu_date', $date );
	update_post_meta( $id, '_vsu_location', wp_slash( sanitize_text_field( $in['location'] ?? '' ) ) );
	update_post_meta( $id, '_vsu_release_mode', 'auto' );
	if ( ! empty( $in['group'] ) && term_exists( (int) $in['group'], 'vsu_group' ) ) {
		wp_set_object_terms( $id, (int) $in['group'], 'vsu_group' );
	}
	foreach ( $shifts as $s ) {
		if ( ! $wpdb->insert( vsu_table( 'shifts' ), array( 'event_id' => $id ) + $s ) ) {
			$wpdb->delete( vsu_table( 'shifts' ), array( 'event_id' => $id ) );
			wp_delete_post( $id, true );
			return new WP_Error( 'vsu_event', __( 'The shifts could not be saved.', 'volunteer-signup' ) );
		}
	}
	wp_update_post( array( 'ID' => $id, 'post_status' => 'publish' ) );
	vsu_release_on_save( $id );
	return (int) $id;
}

/** A stored local time moved by days and minutes on the clock, whatever daylight saving does. */
function vsu_shift_clock( $local, $days, $minutes = 0 ) {
	$d = new DateTimeImmutable( $local, new DateTimeZone( 'UTC' ) );
	return $d->modify( sprintf( '%+d days %+d minutes', $days, $minutes ) )->format( 'Y-m-d H:i:s' );
}

/**
 * Move an event to another date and its shifts with it, and optionally all
 * shifts earlier or later. Sign ups stay. A reminder that went out for the old
 * time goes out again when it's due for the new one.
 */
function vsu_move_event( $event_id, $date, $minutes = 0 ) {
	global $wpdb;
	$utc  = new DateTimeZone( 'UTC' );
	$old  = vsu_event_date( $event_id );
	$days = $old ? (int) ( new DateTimeImmutable( $old, $utc ) )->diff( new DateTimeImmutable( $date, $utc ) )->format( '%r%a' ) : 0;
	update_post_meta( $event_id, '_vsu_date', $date );
	foreach ( vsu_event_shifts( $event_id ) as $sh ) {
		$wpdb->update(
			vsu_table( 'shifts' ),
			array( 'start_at' => vsu_shift_clock( $sh->start_at, $days, $minutes ), 'end_at' => vsu_shift_clock( $sh->end_at, $days, $minutes ) ),
			array( 'id' => $sh->id )
		);
		$due = vsu_reminders_already_due( vsu_get_shift( $sh->id ), vsu_now() );
		foreach ( vsu_shift_signups( $sh->id, array( 'confirmed' ) ) as $s ) {
			$wpdb->update( vsu_table( 'signups' ), array( 'reminded' => (int) $s->reminded & $due ), array( 'id' => $s->id ) );
		}
	}
	vsu_release_on_save( $event_id );
}

/**
 * Called off: held back from the sign up page, no reminders, and nobody is
 * counted as a no-show. Sign ups are kept, so staff can see who to tell.
 */
function vsu_call_off_event( $event_id ) {
	if ( ! vsu_event_called_off( $event_id ) ) {
		update_post_meta( $event_id, '_vsu_called_off', vsu_event_release_mode( $event_id ) ); // To put back later.
		update_post_meta( $event_id, '_vsu_release_mode', 'hold' );
	}
}

function vsu_event_called_off( $event_id ) {
	return '' !== (string) get_post_meta( $event_id, '_vsu_called_off', true );
}

/** Back on, with the release setting it had. */
function vsu_put_back_event( $event_id ) {
	if ( vsu_event_called_off( $event_id ) ) {
		update_post_meta( $event_id, '_vsu_release_mode', get_post_meta( $event_id, '_vsu_called_off', true ) );
		delete_post_meta( $event_id, '_vsu_called_off' );
		vsu_release_on_save( $event_id );
	}
}

/**
 * Everything about a list of events in a few queries. Trashed and deleted
 * events are left out.
 *
 * @return array event id => { id, title, date, location, description, group,
 *               state, label, shifts: [ { id, name, description, start, end, spots, taken } ] }
 */
function vsu_events_summary( array $event_ids ) {
	global $wpdb;
	$out = array();
	$ids = array_values( array_unique( array_filter( array_map( 'absint', $event_ids ) ) ) );
	if ( ! $ids ) {
		return $out;
	}
	_prime_post_caches( $ids );
	foreach ( $ids as $id ) {
		$post = get_post( $id );
		if ( ! $post || 'vsu_event' !== $post->post_type || 'trash' === $post->post_status ) {
			continue;
		}
		$out[ $id ] = array(
			'id'          => $id,
			'title'       => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
			'date'        => vsu_event_date( $id ),
			'location'    => vsu_event_location( $id ),
			'description' => $post->post_content,
			'group'       => vsu_events_group( array( $id ) ),
			'shifts'      => array(),
		) + vsu_event_state( $id );
	}
	$in     = implode( ',', $ids );
	$cutoff = vsu_local( vsu_ts( vsu_now() ) - (int) vsu_setting( 'hold_minutes' ) * MINUTE_IN_SECONDS );
	$taken  = array();
	// phpcs:disable WordPress.DB
	foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT shift_id, SUM(spots) AS n FROM ' . vsu_table( 'signups' ) . " WHERE event_id IN ($in) AND ( status = 'confirmed' OR ( status = 'pending' AND created_at >= %s ) ) GROUP BY shift_id", $cutoff ) ) as $r ) {
		$taken[ $r->shift_id ] = (int) $r->n;
	}
	foreach ( $wpdb->get_results( 'SELECT * FROM ' . vsu_table( 'shifts' ) . " WHERE event_id IN ($in) ORDER BY sort ASC, start_at ASC, id ASC" ) as $r ) {
		if ( isset( $out[ $r->event_id ] ) ) {
			$out[ $r->event_id ]['shifts'][] = array(
				'id'          => (int) $r->id,
				'name'        => $r->name,
				'description' => (string) $r->description,
				'start'       => substr( (string) $r->start_at, 11, 5 ),
				'end'         => substr( (string) $r->end_at, 11, 5 ),
				'spots'       => (int) $r->spots,
				'taken'       => $taken[ $r->id ] ?? 0,
			);
		}
	}
	// phpcs:enable
	return $out;
}
