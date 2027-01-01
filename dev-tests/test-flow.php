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
$ann  = vsu_upsert_volunteer( 'Ann@Example.com', 'Ann Smith', '', 'Tri-M Member' );
t_ok( 'Tri-M Member' === $ann->affiliation, 'volunteer keeps an affiliation' );
t_ok( 6 === count( vsu_affiliations() ) && 'SIMB Member' === vsu_affiliations()[0], 'six affiliation choices by default, SIMB Member first' );
t_ok( 'Student' === vsu_clean_affiliation( 'Student' ) && '' === vsu_clean_affiliation( 'Made up' ), 'only listed affiliations are accepted' );
t_ok( false !== strpos( vsu_affiliation_select(), '<option value="" selected>' ) && false !== strpos( vsu_affiliation_select(), ' required' ), 'affiliation pulldown is required with nothing picked' );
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

// Several spots on one signup, with a comment.
$fam_shift = vsu_event_shifts( $late )[1]; // 3 spots.
$fam = vsu_upsert_volunteer( 'fam@example.com', 'Fam Ily' );
$GLOBALS['vsu_test_now'] = vsu_local( vsu_ts( $fam_shift->start_at ) - 5 * DAY_IN_SECONDS );
t_ok( '' === vsu_shift_closed_reason( $fam_shift, 0, 3 ) && '' !== vsu_shift_closed_reason( $fam_shift, 0, 4 ), 'asking for more spots than are left is refused' );
$sf = vsu_create_signup( $fam_shift, $fam, 'pending', 'web', 2, 'Me and my son Alex' );
t_ok( 2 === vsu_get_shift( $fam_shift->id )->taken && 1 === vsu_get_shift( $fam_shift->id )->left, 'a 2-spot signup takes 2 spots' );
t_ok( 'Me and my son Alex' === vsu_get_signup( $sf->id )->comment, 'comment saved' );
$other = vsu_create_signup( vsu_get_shift( $fam_shift->id ), vsu_upsert_volunteer( 'o@example.com', 'Other' ), 'pending', 'web', 2 );
t_ok( is_wp_error( $other ), 'second 2-spot signup on the last spot is refused' );
t_ok( 'confirmed' === vsu_confirm_signup( $sf ), '2-spot signup confirms' );
vsu_send_confirmed( vsu_get_signup( $sf->id ) );
$m = end( t_mails_to( 'fam@example.com' ) );
t_ok( false !== strpos( $m['message'], 'Me and my son Alex' ) && false !== strpos( $m['message'], '>2<' ), 'confirmation shows spots and comment' );
$GLOBALS['vsu_test_now'] = vsu_local( vsu_ts( $fam_shift->start_at ) + 600 );
vsu_check_in( $sf->id, 1 );
t_ok( abs( vsu_signup_hours( vsu_get_signup( $sf->id ) ) - 2 * vsu_shift_length( $fam_shift ) ) < 0.01, 'hours = shift length x 2 spots' );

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


// Several shifts at once (multi.php): one email, one link confirms them all.
$m_ev  = t_event( 'Multi night', 9, 'now' );
$m_sh  = vsu_event_shifts( $m_ev );
$m_vol = vsu_upsert_volunteer( 'multi@example.com', 'Mia Multi', '' );
$batch = 'testbatch01';
$m_su  = array();
foreach ( $m_sh as $i => $sh ) {
	$x = vsu_create_signup( $sh, $m_vol, 'pending', 'web', 1 + $i, 'Bringing a friend' );
	$wpdb->update( vsu_table( 'signups' ), array( 'batch' => $batch ), array( 'id' => $x->id ) );
	$m_su[] = vsu_get_signup( $x->id );
}
t_ok( 2 === count( vsu_batch_signups( $m_su[1] ) ), 'batch finds both signups' );
$before = count( t_mails_to( 'multi@example.com' ) );
vsu_send_confirm_request_batch( $m_su );
$mm = t_mails_to( 'multi@example.com' );
t_ok( count( $mm ) === $before + 1 && false !== strpos( end( $mm )['message'], 'First half' ) && false !== strpos( end( $mm )['message'], 'Second half' ), 'one "please confirm" email lists both shifts' );
list( $ok, $fail ) = vsu_confirm_batch( $m_su[1] );
t_ok( 2 === count( $ok ) && ! $fail && 'confirmed' === vsu_get_signup( $m_su[0]->id )->status, 'one link confirms the whole batch' );
$mm = t_mails_to( 'multi@example.com' );
t_ok( count( $mm ) === $before + 2 && false !== strpos( end( $mm )['subject'], '2 volunteer shifts' ), 'one combined "signed up" email (not one per shift)' );
t_ok( 2 === substr_count( end( $mm )['message'], 'vsu=manage' ) && 2 === substr_count( end( $mm )['message'], 'vsu=ics' ), 'combined email has a cancel/switch and calendar link per shift' );
list( $ok ) = vsu_confirm_batch( $m_su[0] );
t_ok( count( t_mails_to( 'multi@example.com' ) ) === $before + 2 && 2 === count( $ok ), 'clicking the link again sends nothing new' );

// Sender per signup group.
function t_term( $name ) {
	$t = term_exists( $name, 'vsu_group' );
	$t = $t ? $t : wp_insert_term( $name, 'vsu_group' );
	delete_term_meta( (int) $t['term_id'], 'vsu_from_name' );
	delete_term_meta( (int) $t['term_id'], 'vsu_from_email' );
	return $t;
}
$g1 = t_term( 'Test sender group' );
$g2 = t_term( 'Test plain group' );
update_term_meta( $g1['term_id'], 'vsu_from_name', 'Concessions Team' );
update_term_meta( $g1['term_id'], 'vsu_from_email', 'concessions@example.org' );
wp_set_object_terms( $m_ev, array( (int) $g1['term_id'] ), 'vsu_group' );
$other = t_event( 'Uniform fitting', 10, 'now' );
wp_set_object_terms( $other, array( (int) $g2['term_id'] ), 'vsu_group' );
vsu_update_settings( array( 'from_name' => 'Boosters', 'reply_to' => 'office@example.org' ) );
t_ok( array( 'name' => 'Concessions Team', 'email' => 'concessions@example.org' ) === vsu_mail_sender( $m_ev ), 'group sender used for its events' );
t_ok( array( 'name' => 'Boosters', 'email' => '' ) === vsu_mail_sender( $other ), 'group without a sender falls back to Settings' );
t_ok( array( 'name' => 'Boosters', 'email' => '' ) === vsu_mail_sender( array( $m_ev, $other ) ), 'mixed groups fall back to Settings' );
$seen = array();
$cap  = function ( $v ) use ( &$seen ) { $seen[] = $v; return $v; };
add_filter( 'wp_mail_from', $cap, 100 );
add_filter( 'wp_mail_from_name', $cap, 100 );
remove_all_filters( 'pre_wp_mail' );
add_filter( 'pre_wp_mail', function ( $n, $atts ) { // Run the From filters the way wp_mail() does, then stop.
	global $vsu_mails;
	$vsu_mails[] = $atts;
	apply_filters( 'wp_mail_from', 'wordpress@example.org' );
	apply_filters( 'wp_mail_from_name', 'WordPress' );
	return true;
}, 10, 2 );
vsu_send_reminder( vsu_get_signup( $m_su[0]->id ) );
$last = end( $vsu_mails );
t_ok( in_array( 'concessions@example.org', $seen, true ) && in_array( 'Concessions Team', $seen, true ), 'reminder goes out from the group sender' );
t_ok( false !== strpos( implode( "\n", (array) $last['headers'] ), 'Reply-To: concessions@example.org' ), 'replies go to the group sender' );
$seen = array();
vsu_mail( 'x@example.com', 'Test', 'Hi', array( 'events' => $other ) );
t_ok( in_array( 'wordpress@example.org', $seen, true ) && in_array( 'Boosters', $seen, true ), 'other group: normal address, Settings name' );

// Blast sent by a group: its sender, its signup page link, its events only.
update_term_meta( (int) $g1['term_id'], 'vsu_signup_url', 'https://example.org/volunteer/concessions/' );
$job = vsu_build_blast( 'Help!', 'We need you.', null, array(), 'test', (int) $g1['term_id'] );
t_ok( false !== strpos( $job['html'], 'https://example.org/volunteer/concessions/' ), 'group blast button opens the group\'s signup page' );
t_ok( false !== strpos( $job['html'], 'Multi night' ) && false === strpos( $job['html'], 'Uniform fitting' ), 'group blast lists only that group\'s events' );
$seen = array();
vsu_blast_send_to( $job, (object) array( 'id' => 1, 'name' => 'Pat', 'email' => 'pat@example.com' ) );
t_ok( in_array( 'concessions@example.org', $seen, true ) && in_array( 'Concessions Team', $seen, true ), 'group blast comes from the group sender' );
$job = vsu_build_blast( 'Help!', 'We need you.', null, array(), 'test', 0 );
t_ok( false !== strpos( $job['html'], home_url( '/volunteer/' ) ) && false !== strpos( $job['html'], 'Uniform fitting' ), 'no group: Settings signup page, all events' );
$seen = array();
vsu_blast_send_to( $job, (object) array( 'id' => 1, 'name' => 'Pat', 'email' => 'pat@example.com' ) );
t_ok( in_array( 'wordpress@example.org', $seen, true ), 'no group: normal sender' );
$u_vol = vsu_upsert_volunteer( 'uni@example.com', 'Uma Uniform', '' );
$u_su  = vsu_create_signup( vsu_event_shifts( $other )[0], $u_vol, 'pending' );
vsu_confirm_signup( $u_su );
$r1 = vsu_blast_recipients( (int) $g1['term_id'] );
$r2 = vsu_blast_recipients( (int) $g2['term_id'] );
t_ok( in_array( (int) $m_vol->id, $r1, true ) && ! in_array( (int) $u_vol->id, $r1, true ) && array( (int) $u_vol->id ) === $r2, 'group blast goes only to that group\'s past volunteers' );
$job = vsu_build_blast( 'Hi', 'x', null, null, 'manual', (int) $g2['term_id'] );
t_ok( array( (int) $u_vol->id ) === $job['recipients'], 'manual group blast queues only those people' );
$job = vsu_build_blast( 'Hi', 'x', array( $other ), null, 'release', (int) $g2['term_id'] );
t_ok( count( $job['recipients'] ) === count( vsu_blast_recipients() ), 'release email still goes to everyone' );
t_ok( (int) $g1['term_id'] === vsu_events_group( array( $m_ev ) ) && 0 === vsu_events_group( array( $m_ev, $other ) ), 'release blast uses the group when all new events share one' );

// Names and comments under each shift (show_names).
$html = do_shortcode( '[volunteer_signups]' );
t_ok( false !== strpos( $html, 'Mia Multi' ) && false !== strpos( $html, 'Bringing a friend' ) && false !== strpos( $html, 'vsu-people' ), 'signup page lists confirmed names and comments' );
t_ok( 1 === preg_match( '#Mia Multi</span> \((<span class="vsu-person-x">[0-9]+ spots</span>, )?<span class="vsu-person-note">Bringing a friend</span>\)#', $html ), 'spots and note share one set of brackets' );
$pend = vsu_upsert_volunteer( 'pend@example.com', 'Pending Person', '' );
vsu_create_signup( vsu_event_shifts( $other )[1], $pend, 'pending' );
t_ok( false === strpos( do_shortcode( '[volunteer_signups]' ), 'Pending Person' ), 'unconfirmed signups are not listed' );
vsu_update_settings( array( 'show_names' => 0 ) );
t_ok( false === strpos( do_shortcode( '[volunteer_signups]' ), 'Mia Multi' ), 'switch off: no names on the page' );
vsu_update_settings( array( 'show_names' => 1 ) );

// Menu Editors can check volunteers in (role from concession-menu-board).
if ( get_role( 'cmb_menu_editor' ) ) {
	$me_id = username_exists( 'vsu_test_menu_editor' );
	$me_id = $me_id ? $me_id : wp_insert_user( array( 'user_login' => 'vsu_test_menu_editor', 'user_pass' => wp_generate_password(), 'role' => 'cmb_menu_editor' ) );
	$me    = new WP_User( $me_id );
	t_ok( $me->has_cap( VSU_CAP_CHECKIN ) && ! $me->has_cap( VSU_CAP_MANAGE ), 'Menu Editor can check in, but not manage' );
	t_ok( cmb_manage_url() === apply_filters( 'login_redirect', admin_url(), admin_url(), $me ), 'Menu Editor still lands on the menu board after login' );
	wp_delete_user( $me_id );
} else {
	echo "SKIP Menu Editor checks (menu board plugin not active)\n";
}

// "Need to change your signup?": email the links again.
$n0 = count( $vsu_mails );
t_ok( vsu_send_links_email( 'multi@example.com' ) && count( $vsu_mails ) === $n0 + 1, 'links email sent to someone with signups' );
$lm = end( $vsu_mails );
t_ok( 2 === substr_count( $lm['message'], 'vsu=manage' ) && 'Your volunteer sign ups' === $lm['subject'], 'links email has a cancel/switch link per upcoming shift' );
t_ok( false === vsu_send_links_email( 'nobody@example.com' ) && count( $vsu_mails ) === $n0 + 1, 'nothing sent to an address with no signups' );
$page_html = do_shortcode( '[volunteer_signups]' );
t_ok( false !== strpos( $page_html, 'Change or Remove Sign Up' ) && false !== strpos( $page_html, 'vsu-button-go' ), 'sign up page has the Sign up and "Change or Remove Sign Up" buttons' );
$empty_ev = wp_insert_post( array( 'post_type' => 'vsu_event', 'post_status' => 'publish', 'post_title' => 'No sign ups yet' ) );
t_ok( '' === vsu_change_link_html( $empty_ev ), 'no "Need to change" strip for an event with no sign ups' );
wp_delete_post( $empty_ev, true );

// Cancel/switch notices go to the group's Sender email only.
$ctx = vsu_signup_context( vsu_get_signup( $m_su[0]->id ) );
vsu_notify_coordinator( $ctx, 'cancelled' );
t_ok( 'concessions@example.org' === end( $vsu_mails )['to'], 'change notice goes to the group\'s Sender email' );
$n1 = count( $vsu_mails );
vsu_notify_coordinator( vsu_signup_context( vsu_get_signup( $u_su->id ) ), 'cancelled' );
t_ok( count( $vsu_mails ) === $n1, 'group without a Sender email: no notice' );

// 0.14.0: events made, moved and called off from code (concession-games does this).
$d1  = substr( vsu_add_days( vsu_now(), 2 ), 0, 10 );
$d2  = substr( vsu_add_days( vsu_now(), 20 ), 0, 10 );
$new = array( 'title' => "Band's night", 'date' => $d1, 'location' => 'Gym', 'shifts' => array( array( 'name' => 'Late', 'start' => '22:00', 'end' => '01:00', 'spots' => 2 ) ) );
t_ok( is_wp_error( vsu_create_event( array( 'shifts' => array() ) + $new ) ) && is_wp_error( vsu_create_event( array( 'title' => '' ) + $new ) ), 'event without shifts or title is refused' );
$ce  = vsu_create_event( $new );
$csh = vsu_event_shifts( $ce )[0];
t_ok( "Band's night" === get_post( $ce )->post_title && $d1 . ' 22:00:00' === $csh->start_at && vsu_shift_clock( $d1 . ' 01:00:00', 1 ) === $csh->end_at, 'event created with a shift past midnight' );
$csu = vsu_create_signup( $csh, vsu_upsert_volunteer( 'moved@example.com', 'Moved Person' ), 'confirmed' );
$wpdb->update( vsu_table( 'signups' ), array( 'reminded' => 1 ), array( 'id' => $csu->id ) );
vsu_move_event( $ce, $d2, 30 );
t_ok( $d2 . ' 22:30:00' === vsu_event_shifts( $ce )[0]->start_at && $d2 === vsu_event_date( $ce ) && 0 === (int) vsu_get_signup( $csu->id )->reminded, 'moving an event moves its shifts and starts the reminders over' );
$sum = vsu_events_summary( array( $ce, 99999999 ) );
t_ok( 1 === count( $sum ) && 1 === $sum[ $ce ]['shifts'][0]['taken'] && '22:30' === $sum[ $ce ]['shifts'][0]['start'], 'summary counts spots and skips missing events' );
update_post_meta( $ce, '_vsu_release_mode', 'now' );
vsu_release_on_save( $ce );
vsu_call_off_event( $ce );
vsu_call_off_event( $ce );
t_travel( 19 * DAY_IN_SECONDS + 12 * HOUR_IN_SECONDS );
vsu_send_due_reminders();
t_ok( ! t_mails_to( 'moved@example.com' ) && ! vsu_event_is_visible( $ce ) && 'held' === vsu_event_state( $ce )['state'], 'called off: not shown, no reminder' );
vsu_put_back_event( $ce );
vsu_send_due_reminders();
t_ok( 1 === count( t_mails_to( 'moved@example.com' ) ) && vsu_event_is_visible( $ce ) && 'now' === vsu_event_release_mode( $ce ), 'back on: shown again with its old setting, reminder goes out' );

echo empty( $GLOBALS['vsu_fail'] ) ? "ALL PASS\n" : "SOME FAILED\n";
