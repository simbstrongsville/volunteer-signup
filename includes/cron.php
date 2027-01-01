<?php
/**
 * Background work, every 15 minutes through WP-Cron (which runs when the
 * site gets visits; a real server cron hitting wp-cron.php makes it exact):
 *   - pending signups past their hold turn "expired"
 *   - reminder emails
 *   - the scheduled release (release.php)
 * Blasts have their own one-minute tick (blast.php).
 */

defined( 'ABSPATH' ) || exit;

add_filter( 'cron_schedules', 'vsu_cron_schedules' );
function vsu_cron_schedules( $s ) {
	$s['vsu_15min'] = array( 'interval' => 15 * MINUTE_IN_SECONDS, 'display' => 'Every 15 minutes (Volunteer Signup)' );
	return $s;
}

function vsu_schedule_cron() {
	if ( ! wp_next_scheduled( 'vsu_cron' ) ) {
		wp_schedule_event( time() + 60, 'vsu_15min', 'vsu_cron' );
	}
}

function vsu_unschedule_cron() {
	wp_clear_scheduled_hook( 'vsu_cron' );
	wp_clear_scheduled_hook( 'vsu_blast_tick' );
}

// Self-heal if the event went missing (e.g. a cron plugin cleared it).
add_action( 'init', function () {
	if ( ! wp_installing() ) {
		vsu_schedule_cron();
	}
} );

add_action( 'vsu_cron', 'vsu_run_cron' );
function vsu_run_cron() {
	vsu_expire_holds();
	vsu_send_due_reminders();
	vsu_maybe_auto_release();
}

function vsu_expire_holds() {
	global $wpdb;
	$cutoff = vsu_local( vsu_ts( vsu_now() ) - (int) vsu_setting( 'hold_minutes' ) * MINUTE_IN_SECONDS );
	return $wpdb->query( $wpdb->prepare( 'UPDATE ' . vsu_table( 'signups' ) . " SET status = 'expired' WHERE status = 'pending' AND created_at < %s", $cutoff ) );
}

/**
 * Each reminder (e.g. 3 days and 1 day before) goes once. Bit i of
 * "reminded" is reminder i; sending one also sets the earlier (bigger)
 * ones, so a late cron never sends "3 days to go" after "tomorrow".
 */
function vsu_send_due_reminders() {
	global $wpdb;
	$days = vsu_reminder_days();
	if ( ! $days ) {
		return 0;
	}
	$now  = vsu_now();
	$max  = vsu_add_days( $now, $days[0] );
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT s.*, sh.start_at FROM ' . vsu_table( 'signups' ) . ' s JOIN ' . vsu_table( 'shifts' ) . " sh ON sh.id = s.shift_id
			 WHERE s.status = 'confirmed' AND sh.start_at > %s AND sh.start_at <= %s",
			$now,
			$max
		)
	);
	$sent = 0;
	foreach ( $rows as $row ) {
		if ( vsu_event_called_off( $row->event_id ) ) {
			continue;
		}
		$until = vsu_ts( $row->start_at ) - vsu_ts( $now );
		$due   = -1;
		foreach ( $days as $i => $d ) {
			if ( $until <= $d * DAY_IN_SECONDS ) {
				$due = $i; // Keep going: the smallest window that applies wins.
			}
		}
		if ( $due < 0 || ( (int) $row->reminded & ( 1 << $due ) ) ) {
			continue;
		}
		$mask = (int) $row->reminded;
		for ( $i = 0; $i <= $due; $i++ ) {
			$mask |= 1 << $i;
		}
		// Mark first so a crash never sends the same reminder twice.
		$wpdb->update( vsu_table( 'signups' ), array( 'reminded' => $mask ), array( 'id' => $row->id ) );
		unset( $row->start_at );
		if ( vsu_send_reminder( vsu_get_signup( $row->id ) ) ) {
			$sent++;
		}
	}
	return $sent;
}
