<?php
/**
 * Release schedule: when signups appear on the signup page.
 *
 * Kids sign up for everything months ahead and then don't show, so events
 * stay hidden until their release. Each event has a release mode:
 *   auto  (default) shows at the first scheduled release whose window covers
 *         its date: release time + lookahead_days (28) >= event date.
 *   now   shows as soon as it's published.
 *   hold  never shows until changed.
 *
 * Scheduled releases run every release_every_days (14) starting at
 * next_release (Settings). Each release stamps _vsu_released_at on the
 * events it opens, remembers itself in option vsu_last_release, and, if
 * "blast on release" is on, queues one email to past volunteers listing the
 * newly opened events. An auto event saved later that already falls inside
 * the last release's window shows right away (no blast for it).
 * "Release now" in Settings runs the same release immediately, off-schedule.
 */

defined( 'ABSPATH' ) || exit;

/**
 * When will an auto event dated $date first show? '' if automatic release
 * is off or not scheduled. Already-open windows return the last release.
 */
function vsu_release_date_for( $date ) {
	$s = vsu_settings();
	if ( ! $date ) {
		return '';
	}
	$look = (int) $s['lookahead_days'];
	$last = (string) get_option( 'vsu_last_release', '' );
	if ( $last && substr( vsu_add_days( $last, $look ), 0, 10 ) >= $date ) {
		return $last;
	}
	if ( ! $s['auto_release'] || ! $s['next_release'] ) {
		return '';
	}
	$every = max( 1, (int) $s['release_every_days'] );
	$when  = vsu_ts( $s['next_release'] );
	// First release whose window (release date + lookahead) reaches the event date.
	for ( $i = 0; $i < 500; $i++ ) {
		if ( substr( vsu_local( $when + $look * DAY_IN_SECONDS ), 0, 10 ) >= $date ) {
			return vsu_local( $when );
		}
		$when += $every * DAY_IN_SECONDS;
	}
	return '';
}

/**
 * Release every auto event inside the window from now. Returns the ids
 * that were newly released.
 *
 * @param bool $blast Queue the "new signups" email if anything opened.
 */
function vsu_run_release( $blast = true ) {
	$now   = vsu_now();
	$until = substr( vsu_add_days( $now, (int) vsu_setting( 'lookahead_days' ) ), 0, 10 );
	$ids   = get_posts(
		array(
			'post_type'      => 'vsu_event',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			'meta_query'     => array(
				array( 'key' => '_vsu_date', 'value' => array( vsu_today(), $until ), 'compare' => 'BETWEEN', 'type' => 'CHAR' ),
			),
		)
	);
	$opened = array();
	foreach ( $ids as $id ) {
		if ( 'auto' === vsu_event_release_mode( $id ) && '' === vsu_event_released_at( $id ) ) {
			update_post_meta( $id, '_vsu_released_at', $now );
			$opened[] = (int) $id;
		}
	}
	update_option( 'vsu_last_release', $now );

	$log   = (array) get_option( 'vsu_release_log', array() );
	$log[] = array( 'at' => $now, 'events' => $opened );
	update_option( 'vsu_release_log', array_slice( $log, -20 ), false );

	if ( $blast && $opened && vsu_setting( 'blast_on_release' ) ) {
		vsu_queue_release_blast( $opened );
	}
	do_action( 'vsu_released', $opened );
	return $opened;
}

/** Called from cron: run the scheduled release when it's due, then move the date on. */
function vsu_maybe_auto_release() {
	$s = vsu_settings();
	if ( ! $s['auto_release'] || ! $s['next_release'] ) {
		return false;
	}
	$now = vsu_ts( vsu_now() );
	$at  = vsu_ts( $s['next_release'] );
	if ( ! $at || $now < $at ) {
		return false;
	}
	if ( get_transient( 'vsu_release_lock' ) ) {
		return false;
	}
	set_transient( 'vsu_release_lock', 1, 5 * MINUTE_IN_SECONDS );

	$every = max( 1, (int) $s['release_every_days'] ) * DAY_IN_SECONDS;
	while ( $at <= $now ) {
		$at += $every;
	}
	vsu_update_settings( array( 'next_release' => wp_date( 'Y-m-d H:i', $at ) ) );
	vsu_run_release( true );
	delete_transient( 'vsu_release_lock' );
	return true;
}

/**
 * On event save: stamp released_at when it should already be showing
 * (mode "now", or auto and inside the last release's window).
 */
function vsu_release_on_save( $event_id ) {
	if ( 'publish' !== get_post_status( $event_id ) || vsu_event_released_at( $event_id ) ) {
		return;
	}
	$mode = vsu_event_release_mode( $event_id );
	$date = vsu_event_date( $event_id );
	$last = (string) get_option( 'vsu_last_release', '' );
	if ( 'now' === $mode
		|| ( 'auto' === $mode && $last && $date && substr( vsu_add_days( $last, (int) vsu_setting( 'lookahead_days' ) ), 0, 10 ) >= $date ) ) {
		update_post_meta( $event_id, '_vsu_released_at', vsu_now() );
	}
}
