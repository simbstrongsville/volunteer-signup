<?php
/**
 * End-to-end checks of the data layer, run inside a throwaway WordPress:
 *   wp eval-file dev-tests/test-flow.php
 * Wipes all vsu data first. Uses the vsu_now filter to travel in time and
 * pre_wp_mail to capture email instead of sending it.
 */

global $wpdb, $vsu_test_now, $vsu_mails;
$vsu_mails = array();
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	global $vsu_mails;
	$vsu_mails[] = $atts;
	return true;
}, 10, 2 );
$vsu_test_now = current_time( 'mysql' );
add_filter( 'vsu_now', function () {
	global $vsu_test_now;
	return $vsu_test_now;
} );
function t_travel( $seconds ) {
	global $vsu_test_now;
	$vsu_test_now = vsu_local( vsu_ts( $vsu_test_now ) + $seconds );
}
function t_ok( $cond, $msg ) {
	echo ( $cond ? 'PASS ' : 'FAIL ' ) . $msg . "\n";
	if ( ! $cond ) {
		$GLOBALS['vsu_fail'] = true;
	}
}
function t_mails_to( $email ) {
	global $vsu_mails;
	return array_values( array_filter( $vsu_mails, function ( $m ) use ( $email ) {
		return $m['to'] === $email;
	} ) );
}

// Clean slate.
foreach ( array( 'signups', 'shifts', 'volunteers' ) as $t ) {
	$wpdb->query( 'DELETE FROM ' . vsu_table( $t ) );
}
foreach ( get_posts( array( 'post_type' => 'vsu_event', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
	wp_delete_post( $id, true );
}
delete_option( 'vsu_last_release' );
delete_option( 'vsu_blast_queue' );
delete_option( 'vsu_blast_log' );
delete_option( 'vsu_settings' );

$today = substr( vsu_now(), 0, 10 );
vsu_update_settings( array( 'next_release' => substr( vsu_add_days( vsu_now(), 1 / 24 ), 0, 16 ), 'signup_page_url' => home_url( '/volunteer/' ) ) );

function t_event( $title, $days, $mode = 'auto', $shifts = null ) {
	$id   = wp_insert_post( array( 'post_type' => 'vsu_event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => 'Park by door 5.' ) );
	$date = substr( vsu_add_days( vsu_now(), $days ), 0, 10 );
	update_post_meta( $id, '_vsu_date', $date );
	update_post_meta( $id, '_vsu_release_mode', $mode );
	vsu_save_shift_rows( $id, $date, $shifts ? $shifts : array(
		array( 'name' => 'First half', 'start' => '18:00', 'end' => '20:00', 'spots' => 2, 'desc' => 'Grill' ),
		array( 'name' => 'Second half', 'start' => '20:00', 'end' => '22:30', 'spots' => 3 ),
	) );
	vsu_release_on_save( $id );
	return $id;
}
require_once VSU_DIR . 'includes/admin-event.php';

$a = t_event( 'Football vs Berea', 10 );
$b = t_event( 'Football vs Avon', 40 );
$c = t_event( 'Band Night', 5, 'hold' );
$n = t_event( 'Pancake breakfast', 3, 'now' );

t_ok( array( $n ) === vsu_visible_events(), 'only the "show now" event is visible before the first release' );
t_ok( vsu_release_date_for( vsu_event_date( $a ) ) === vsu_settings()['next_release'] . ':00', 'event in 10 days opens at the next release' );
t_ok( substr( vsu_release_date_for( vsu_event_date( $b ) ), 0, 10 ) === substr( vsu_add_days( vsu_settings()['next_release'] . ':00', 14 ), 0, 10 ), 'event in 40 days opens one release later' );
t_ok( 'held' === vsu_event_state( $c )['state'], 'held event says held' );

$shifts = vsu_event_shifts( $a );
t_ok( 2 === count( $shifts ) && 2.0 === (float) vsu_shift_length( $shifts[0] ) && 2.5 === (float) vsu_shift_length( $shifts[1] ), 'shifts saved with lengths 2 and 2.5 h' );
$over = t_event( 'Overnight', 12, 'auto', array( array( 'name' => 'Lock-in', 'start' => '22:00', 'end' => '02:00', 'spots' => 1 ) ) );
t_ok( 4.0 === (float) vsu_shift_length( vsu_event_shifts( $over )[0] ), 'shift past midnight ends the next day' );

// The release.
t_ok( false === vsu_maybe_auto_release(), 'release does not run early' );
t_travel( 2 * HOUR_IN_SECONDS );
t_ok( true === vsu_maybe_auto_release(), 'release runs when due' );
$vis = vsu_visible_events();
t_ok( in_array( $a, $vis, true ) && in_array( $over, $vis, true ) && ! in_array( $b, $vis, true ) && ! in_array( $c, $vis, true ), 'release opened the 10/12-day events, not the 40-day or held one' );
t_ok( vsu_ts( vsu_settings()['next_release'] ) > vsu_ts( vsu_now() ) + 13 * DAY_IN_SECONDS, 'next release moved forward 14 days' );
$late = t_event( 'Added late', 20 );
t_ok( in_array( $late, vsu_visible_events(), true ), 'event added later inside the open window shows right away' );
$late2 = t_event( 'Added late, too far', 35 );
t_ok( ! in_array( $late2, vsu_visible_events(), true ), 'event added later outside the window waits' );

// Signups.
$s1   = vsu_event_shifts( $a )[0];
$ann  = vsu_upsert_volunteer( 'Ann@Example.com', 'Ann Smith', '555-1234' );
t_ok( 'ann@example.com' === $ann->email, 'email stored lowercase' );
$sa   = vsu_create_signup( $s1, $ann );
t_ok( ! is_wp_error( $sa ) && 'pending' === $sa->status, 'signup starts pending' );
vsu_send_confirm_request( $sa );
$m = t_mails_to( 'ann@example.com' );
t_ok( 1 === count( $m ) && false !== strpos( $m[0]['message'], vsu_signup_token( $sa ) ), 'confirm email has the link' );
t_ok( 1 === vsu_get_shift( $s1->id )->taken, 'pending signup holds a spot' );
t_ok( null === vsu_get_signup_by_token( $sa->id . '-' . str_repeat( 'a', 32 ) ), 'forged link rejected' );
t_ok( (int) $sa->id === (int) vsu_get_signup_by_token( vsu_signup_token( $sa ) )->id, 'real link works' );

$bob = vsu_upsert_volunteer( 'bob@example.com', 'Bob Jones' );
$sb  = vsu_create_signup( $s1, $bob );
t_ok( 'Sorry, this shift is full.' === vsu_shift_closed_reason( vsu_get_shift( $s1->id ) ), 'shift full with two pending' );
$cat = vsu_upsert_volunteer( 'cat@example.com', 'Cat Lee' );

t_ok( 'confirmed' === vsu_confirm_signup( $sa ), 'Ann confirms' );
t_ok( 'already' === vsu_confirm_signup( vsu_get_signup( $sa->id ) ), 'second click says already' );
$m = t_mails_to( 'ann@example.com' );
t_ok( 2 === count( $m ) && false !== strpos( $m[1]['subject'], 'signed up' ), 'confirmed email sent' );

// Bob never confirms; hold runs out; Cat takes the spot; Bob's late click finds it full.
t_travel( 3 * HOUR_IN_SECONDS );
vsu_expire_holds();
t_ok( 'expired' === vsu_get_signup( $sb->id )->status, 'unconfirmed hold expires' );
$sc = vsu_create_signup( vsu_get_shift( $s1->id ), $cat );
t_ok( ! is_wp_error( $sc ), 'freed spot can be taken' );
vsu_confirm_signup( $sc );
t_ok( 'full' === vsu_confirm_signup( vsu_get_signup( $sb->id ) ), 'late confirm on a full shift says full' );

// Reminders: event is ~10 days out. None now.
$mails_before = count( $GLOBALS['vsu_mails'] );
t_ok( 0 === vsu_send_due_reminders(), 'no reminders 10 days out' );
$start = vsu_ts( $s1->start_at );
$GLOBALS['vsu_test_now'] = vsu_local( $start - 3 * DAY_IN_SECONDS + 600 );
t_ok( 2 === vsu_send_due_reminders(), '3-day reminder to both confirmed' );
t_ok( 0 === vsu_send_due_reminders(), 'not sent twice' );
$GLOBALS['vsu_test_now'] = vsu_local( $start - DAY_IN_SECONDS + 600 );
t_ok( 2 === vsu_send_due_reminders(), '1-day reminder' );
$m = t_mails_to( 'ann@example.com' );
t_ok( false !== strpos( end( $m )['subject'], 'tomorrow' ), 'reminder says tomorrow' );
t_ok( false !== strpos( end( $m )['message'], 'vsu=manage' ), 'reminder has cancel/switch link' );

// Confirming 2 days out doesn't send the 3-day reminder.
$s2  = vsu_event_shifts( $a )[1];
$dan = vsu_upsert_volunteer( 'dan@example.com', 'Dan' );
$GLOBALS['vsu_test_now'] = vsu_local( $start - 2 * DAY_IN_SECONDS );
$sd = vsu_create_signup( vsu_get_shift( $s2->id ), $dan );
vsu_confirm_signup( $sd );
t_ok( 0 === vsu_send_due_reminders(), 'late signup skips the 3-day reminder' );

// Swap and cancel.
t_ok( '' !== vsu_swap_signup( vsu_get_signup( $sa->id ), $s1->id ), 'swap to the same shift refused' );
t_ok( '' === vsu_swap_signup( vsu_get_signup( $sa->id ), $s2->id ), 'Ann switches to the second half' );
t_ok( (int) vsu_get_signup( $sa->id )->shift_id === (int) $s2->id, 'swap saved' );
t_ok( false !== strpos( end( t_mails_to( 'ann@example.com' ) )['subject'], 'changed' ), 'swap email sent' );
$overlap_shift = vsu_event_shifts( $over )[0];
vsu_cancel_signup( $sd->id );
t_ok( 'cancelled' === vsu_get_signup( $sd->id )->status, 'Dan cancels' );
t_ok( 1 === vsu_get_shift( $s2->id )->taken, 'cancel frees the spot' );

// Check-in, hours, no-shows.
$GLOBALS['vsu_test_now'] = vsu_local( $start + 30 * 60 );
vsu_check_in( $sc->id, 1 );
$GLOBALS['vsu_test_now'] = vsu_local( $start + 5 * HOUR_IN_SECONDS );
require_once VSU_DIR . 'includes/admin-volunteers.php';
$tot = vsu_history_totals( vsu_history_rows() );
t_ok( 2.0 === (float) $tot[ $cat->id ]->hours && 1 === $tot[ $cat->id ]->attended, 'Cat: 1 shift, 2 hours' );
t_ok( 1 === $tot[ $ann->id ]->noshows && 0.0 === (float) $tot[ $ann->id ]->hours, 'Ann: no-show, 0 hours' );
t_ok( 1 === $tot[ $dan->id ]->cancelled && 0 === $tot[ $dan->id ]->signed, 'Dan: cancelled, not counted' );
$wpdb->update( vsu_table( 'signups' ), array( 'hours' => 3.5 ), array( 'id' => $sc->id ) );
$tot = vsu_history_totals( vsu_history_rows() );
t_ok( 3.5 === (float) $tot[ $cat->id ]->hours, 'hours override counts' );

// Blasts.
$rec = vsu_blast_recipients();
sort( $rec );
$exp = array( (int) $ann->id, (int) $cat->id, (int) $dan->id );
sort( $exp );
t_ok( $exp === $rec, 'blast goes to everyone who ever confirmed (Ann, Cat, Dan), not Bob' );
vsu_set_subscribed( $dan->id, false );
t_ok( 2 === count( vsu_blast_recipients() ), 'unsubscribed Dan left out' );
update_option( 'vsu_blast_queue', array() );
vsu_update_settings( array( 'blast_batch' => 1 ) );
vsu_queue_blast( 'Help!', "We need people.\n\nThanks", null );
$n1 = count( $GLOBALS['vsu_mails'] );
vsu_blast_tick();
t_ok( count( $GLOBALS['vsu_mails'] ) === $n1 + 1 && 1 === count( get_option( 'vsu_blast_queue' ) ), 'blast sends one batch at a time' );
vsu_blast_tick();
t_ok( 0 === count( get_option( 'vsu_blast_queue' ) ) && 'Help!' === end( get_option( 'vsu_blast_log' ) )['subject'], 'blast finishes and is logged' );
$last = end( $GLOBALS['vsu_mails'] );
t_ok( false !== strpos( implode( "\n", $last['headers'] ), 'List-Unsubscribe' ), 'blast has List-Unsubscribe header' );

// Release blast queues when events open.
$GLOBALS['vsu_test_now'] = vsu_local( vsu_ts( vsu_settings()['next_release'] . ':00' ) + 60 );
vsu_update_settings( array( 'blast_batch' => 40 ) );
vsu_maybe_auto_release();
$q = get_option( 'vsu_blast_queue' );
t_ok( in_array( $b, vsu_visible_events(), true ), 'second release opens the 40-day event' );
t_ok( 1 === count( $q ) && 'release' === $q[0]['kind'] && false !== strpos( $q[0]['html'], 'Football vs Avon' ), 'release blast queued listing the new event' );

// Blocked domains.
vsu_update_settings( array( 'blocked_domains' => "school.org\n@students.example.net" ) );
t_ok( 'school.org' === vsu_email_blocked( 'kid@school.org' ), 'blocked domain refused' );
t_ok( 'school.org' === vsu_email_blocked( 'kid@Students.School.org' ), 'subdomain of a blocked domain refused' );
t_ok( '' === vsu_email_blocked( 'mom@myschool.org' ), 'look-alike domain allowed' );
t_ok( 'students.example.net' === vsu_email_blocked( 'a@students.example.net' ) && '' === vsu_email_blocked( 'a@example.net' ), '"@" in the list is ignored, parent domain allowed' );

// Calendar.
$ctx = vsu_signup_context( vsu_get_signup( $sc->id ) );
$ics = vsu_ics( $ctx );
t_ok( 0 === strpos( $ics, "BEGIN:VCALENDAR\r\n" ) && false !== strpos( $ics, 'DTSTART:' . gmdate( 'Ymd\THis\Z', vsu_ts( $s1->start_at ) ) ), '.ics has the shift start in UTC' );
$long = true;
foreach ( explode( "\r\n", $ics ) as $line ) {
	$long = $long && strlen( $line ) <= 75;
}
t_ok( $long, '.ics lines folded to 75 octets' );
$g = vsu_google_calendar_url( $ctx );
t_ok( 0 === strpos( $g, 'https://calendar.google.com/calendar/render?action=TEMPLATE' ) && false !== strpos( $g, 'dates=' . gmdate( 'Ymd\THis\Z', vsu_ts( $s1->start_at ) ) . '%2F' ), 'Google Calendar link has the dates' );
vsu_send_confirmed( vsu_get_signup( $sc->id ) );
$m = end( t_mails_to( 'cat@example.com' ) );
t_ok( false !== strpos( $m['message'], 'calendar.google.com' ) && false !== strpos( $m['message'], 'vsu=ics' ), '"You\'re signed up" email has both calendar links' );

echo empty( $GLOBALS['vsu_fail'] ) ? "ALL PASS\n" : "SOME FAILED\n";
