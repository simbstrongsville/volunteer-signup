<?php
/**
 * Email blast (Volunteers > Email blast): write a message to everyone who
 * has volunteered before, optionally with the list of open shifts, send a
 * test to yourself first, then send. Shows the send queue and past blasts.
 */

defined( 'ABSPATH' ) || exit;

function vsu_blast_page() {
	if ( ! current_user_can( VSU_CAP_MANAGE ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$count  = count( vsu_blast_recipients() );
	$events = vsu_visible_events();
	$draft  = get_transient( 'vsu_blast_draft_' . get_current_user_id() );
	$draft  = is_array( $draft ) ? $draft : array( 'subject' => '', 'message' => '', 'list' => 1 );

	echo '<div class="wrap"><h1>' . esc_html__( 'Email blast', 'volunteer-signup' ) . '</h1>';
	/* translators: %d: people */
	echo '<p>' . esc_html( sprintf( _n( 'Goes to %d person: everyone who has confirmed a volunteer signup before and hasn\'t unsubscribed.', 'Goes to %d people: everyone who has confirmed a volunteer signup before and hasn\'t unsubscribed.', $count, 'volunteer-signup' ), $count ) ) . '</p>';

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'vsu_blast' );
	echo '<input type="hidden" name="action" value="vsu_blast">'
		. '<table class="form-table" role="presentation">'
		. '<tr><th><label for="vsu-subject">' . esc_html__( 'Subject', 'volunteer-signup' ) . '</label></th><td><input type="text" id="vsu-subject" name="subject" class="large-text" required value="' . esc_attr( $draft['subject'] ) . '" placeholder="' . esc_attr__( 'Volunteers needed for this month\'s games', 'volunteer-signup' ) . '"></td></tr>'
		. '<tr><th><label for="vsu-message">' . esc_html__( 'Message', 'volunteer-signup' ) . '</label></th><td><textarea id="vsu-message" name="message" rows="8" class="large-text" required>' . esc_textarea( $draft['message'] ) . '</textarea><p class="description">' . esc_html__( 'Plain text. Each email starts with "Hi <first name>," and ends with a Sign up button and an unsubscribe link.', 'volunteer-signup' ) . '</p></td></tr>'
		/* translators: %d: events */
		. '<tr><th>' . esc_html__( 'Open shifts', 'volunteer-signup' ) . '</th><td><label><input type="checkbox" name="list" value="1"' . checked( ! empty( $draft['list'] ), true, false ) . '> ' . esc_html( sprintf( _n( 'List the %d event open for signups, with open spots', 'List the %d events open for signups, with open spots', count( $events ), 'volunteer-signup' ), count( $events ) ) ) . '</label></td></tr>'
		. '</table>'
		. '<p><button class="button" name="mode" value="test">' . esc_html__( 'Send a test to me', 'volunteer-signup' ) . '</button> '
		/* translators: %d: people */
		. '<button class="button button-primary" name="mode" value="send" data-vsu-confirm="' . esc_attr( sprintf( __( 'Send this email to %d people?', 'volunteer-signup' ), $count ) ) . '"' . disabled( $count, 0, false ) . '>' . esc_html__( 'Send to everyone', 'volunteer-signup' ) . '</button></p>'
		. '</form>';

	$queue = (array) get_option( 'vsu_blast_queue', array() );
	if ( $queue ) {
		echo '<h2>' . esc_html__( 'Sending now', 'volunteer-signup' ) . '</h2><ul>';
		foreach ( $queue as $job ) {
			/* translators: 1: subject, 2: done, 3: total */
			echo '<li>' . esc_html( sprintf( __( '"%1$s": %2$d of %3$d sent', 'volunteer-signup' ), $job['subject'], $job['pos'], count( $job['recipients'] ) ) ) . '</li>';
		}
		echo '</ul><p class="description">' . esc_html( sprintf( /* translators: %d: per minute */ __( 'About %d emails go out per minute while people visit the site.', 'volunteer-signup' ), (int) vsu_setting( 'blast_batch' ) ) ) . '</p>';
	}

	$log = array_reverse( (array) get_option( 'vsu_blast_log', array() ) );
	echo '<h2>' . esc_html__( 'Sent', 'volunteer-signup' ) . '</h2>';
	if ( ! $log ) {
		echo '<p>' . esc_html__( 'No blasts sent yet.', 'volunteer-signup' ) . '</p>';
	} else {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'When', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Subject', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Kind', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Sent', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Failed', 'volunteer-signup' ) . '</th></tr></thead><tbody>';
		$kinds = array( 'manual' => __( 'By hand', 'volunteer-signup' ), 'release' => __( 'New signups released', 'volunteer-signup' ), 'test' => __( 'Test', 'volunteer-signup' ) );
		foreach ( $log as $e ) {
			echo '<tr><td>' . esc_html( wp_date( 'M j, Y g:i A', vsu_ts( $e['created'] ) ) ) . '</td><td>' . esc_html( $e['subject'] ) . '</td><td>' . esc_html( $kinds[ $e['kind'] ] ?? $e['kind'] ) . '</td><td>' . (int) $e['sent'] . '</td><td>' . (int) $e['failed'] . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

add_action( 'admin_post_vsu_blast', function () {
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_blast' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$subject = sanitize_text_field( wp_unslash( $_POST['subject'] ?? '' ) );
	$message = sanitize_textarea_field( wp_unslash( $_POST['message'] ?? '' ) );
	$list    = ! empty( $_POST['list'] );
	$mode    = sanitize_key( wp_unslash( $_POST['mode'] ?? '' ) );
	$back    = admin_url( 'admin.php?page=vsu-blast' );
	if ( '' === $subject || '' === $message ) {
		vsu_admin_back( $back, '!' . __( 'Write a subject and a message.', 'volunteer-signup' ) );
	}

	if ( 'test' === $mode ) {
		set_transient( 'vsu_blast_draft_' . get_current_user_id(), compact( 'subject', 'message', 'list' ), DAY_IN_SECONDS );
		$user = wp_get_current_user();
		$job  = vsu_build_blast( '[TEST] ' . $subject, $message, $list ? null : false, array(), 'test' );
		$me   = (object) array( 'id' => 0, 'name' => $user->display_name, 'email' => $user->user_email );
		if ( ! vsu_blast_send_to( $job, $me ) ) {
			vsu_admin_back( $back, '!' . __( 'The test email could not be sent. Check WP Mail SMTP (WP Mail SMTP > Tools > Email Test).', 'volunteer-signup' ) );
		}
		/* translators: %s: email */
		vsu_admin_back( $back, sprintf( __( 'Test sent to %s.', 'volunteer-signup' ), $user->user_email ) );
	}

	delete_transient( 'vsu_blast_draft_' . get_current_user_id() );
	$job = vsu_queue_blast( $subject, $message, $list ? null : false, null, 'manual' );
	vsu_blast_tick();
	/* translators: %d: people */
	vsu_admin_back( $back, sprintf( __( 'Sending to %d people. You can leave this page.', 'volunteer-signup' ), count( $job['recipients'] ) ) );
} );
