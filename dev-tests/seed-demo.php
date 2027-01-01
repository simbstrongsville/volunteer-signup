<?php
/**
 * Demo data for screenshots: wp eval-file dev-tests/seed-demo.php
 * Wipes vsu data, adds a Concessions group, a signup page, four events
 * (two open now, one waiting for the next release, one held) and opens them.
 */
global $wpdb;
require_once VSU_DIR . 'includes/admin-event.php';
foreach ( array( 'signups', 'shifts', 'volunteers' ) as $t ) {
	$wpdb->query( 'DELETE FROM ' . vsu_table( $t ) );
}
foreach ( get_posts( array( 'post_type' => array( 'vsu_event', 'page' ), 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids' ) ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( array( 'vsu_last_release', 'vsu_blast_queue', 'vsu_blast_log', 'vsu_release_log', 'vsu_dev_mails', 'vsu_settings' ) as $o ) {
	delete_option( $o );
}
$term = term_exists( 'Concessions', 'vsu_group' );
$term = $term ? $term : wp_insert_term( 'Concessions', 'vsu_group' );
update_term_meta( (int) $term['term_id'], 'vsu_from_name', 'Concessions Volunteers' );
update_term_meta( (int) $term['term_id'], 'vsu_from_email', 'coordinator@example.com' ); // Gets cancel/switch notices.
delete_term_meta( (int) $term['term_id'], 'vsu_signup_url' );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Volunteer: Concessions', 'post_content' => '<!-- wp:shortcode -->[volunteer_signups group="concessions"]<!-- /wp:shortcode -->' ) );
vsu_update_settings( array(
	'signup_page_url' => get_permalink( $page ),
	'org_name'        => 'Music Boosters',
	'next_release'    => substr( vsu_add_days( vsu_now(), 14 ), 0, 10 ) . ' 19:00',
	'blocked_domains' => 'students.example.org',
) );

function seed_event( $title, $days, $loc, $shifts, $mode = 'auto', $desc = '' ) {
	$id   = wp_insert_post( array( 'post_type' => 'vsu_event', 'post_status' => 'publish', 'post_title' => $title, 'post_content' => $desc ) );
	$date = substr( vsu_add_days( vsu_now(), $days ), 0, 10 );
	update_post_meta( $id, '_vsu_date', $date );
	update_post_meta( $id, '_vsu_location', $loc );
	update_post_meta( $id, '_vsu_release_mode', $mode );
	wp_set_object_terms( $id, 'concessions', 'vsu_group' );
	vsu_save_shift_rows( $id, $date, $shifts );
	return $id;
}
$game = array(
	array( 'name' => 'Setup and first half', 'start' => '17:30', 'end' => '19:30', 'spots' => 6, 'desc' => 'Fire up the grill, stock the coolers, run the register.' ),
	array( 'name' => 'Second half', 'start' => '19:30', 'end' => '21:00', 'spots' => 6 ),
	array( 'name' => 'Cleanup', 'start' => '21:00', 'end' => '22:00', 'spots' => 3, 'desc' => 'Pack up, wipe down, take out trash.' ),
);
$e1 = seed_event( 'Football vs Berea-Midpark', 4, 'Pat Catan Stadium concession stand', $game, 'auto', 'Wear your boosters shirt if you have one. Enter through the gate by the band room.' );
$e2 = seed_event( 'Basketball vs Olmsted Falls', 11, 'High school gym lobby', array(
	array( 'name' => 'JV game', 'start' => '18:00', 'end' => '19:30', 'spots' => 3 ),
	array( 'name' => 'Varsity game', 'start' => '19:30', 'end' => '21:30', 'spots' => 4 ),
) );
$e3 = seed_event( 'Football vs Avon (playoff)', 38, 'Pat Catan Stadium concession stand', $game );
$e4 = seed_event( 'Spring Band Night', 60, 'Auditorium lobby', $game, 'hold' );
vsu_run_release( false );

// A few volunteers so the roster and hours pages have something in them.
$first = vsu_event_shifts( $e1 );
$names = array( 'Avery Johnson', 'Jordan Lee', 'Sam Patel', 'Taylor Brooks', 'Riley Chen' );
foreach ( $names as $i => $n ) {
	$v = vsu_upsert_volunteer( strtolower( str_replace( ' ', '.', $n ) ) . '@example.com', $n, '', vsu_affiliations()[ $i % 6 ] );
	$s = vsu_create_signup( $first[ $i % 2 ], $v, 'confirmed', 'web' );
}
echo "Seeded. Signup page: " . get_permalink( $page ) . "\n";
