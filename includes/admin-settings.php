<?php
/**
 * Settings (Volunteers > Settings): signup page, emails, holds, reminders,
 * the release schedule ("Release now" button and a preview of what the
 * next release will open), and blast-on-release.
 */

defined( 'ABSPATH' ) || exit;

function vsu_settings_page() {
	if ( ! current_user_can( VSU_CAP_MANAGE ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$s    = vsu_settings();
	$last = (string) get_option( 'vsu_last_release', '' );

	$text = function ( $key, $label, $help = '', $type = 'text', $attrs = '' ) use ( $s ) {
		return '<tr><th><label for="vsu-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td><input type="' . esc_attr( $type ) . '" id="vsu-' . esc_attr( $key ) . '" name="vsu[' . esc_attr( $key ) . ']" value="' . esc_attr( $s[ $key ] ) . '" ' . $attrs . ( 'text' === $type || 'url' === $type || 'email' === $type ? ' class="regular-text"' : ' class="small-text"' ) . '>'
			. ( $help ? '<p class="description">' . wp_kses_post( $help ) . '</p>' : '' ) . '</td></tr>';
	};
	$check = function ( $key, $label, $help = '' ) use ( $s ) {
		return '<tr><th>' . esc_html( $label ) . '</th><td><label><input type="checkbox" name="vsu[' . esc_attr( $key ) . ']" value="1"' . checked( ! empty( $s[ $key ] ), true, false ) . '> ' . wp_kses_post( $help ) . '</label></td></tr>';
	};

	echo '<div class="wrap"><h1>' . esc_html__( 'Volunteer settings', 'volunteer-signup' ) . '</h1>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'vsu_settings' );
	echo '<input type="hidden" name="action" value="vsu_settings">';

	echo '<h2>' . esc_html__( 'Sign up page', 'volunteer-signup' ) . '</h2><table class="form-table" role="presentation">'
		. $text( 'signup_page_url', __( 'Sign up page address', 'volunteer-signup' ), __( 'The page people sign up on. Put <code>[volunteer_signups]</code> on it (or <code>[volunteer_signups group="concessions"]</code> to show one sign up group). Emails link here.', 'volunteer-signup' ), 'url' )
		. '<tr><th><label for="vsu-affiliations">' . esc_html__( 'Affiliation choices', 'volunteer-signup' ) . '</label></th><td><textarea id="vsu-affiliations" name="vsu[affiliations]" rows="7" class="regular-text">' . esc_textarea( $s['affiliations'] ) . '</textarea><p class="description">' . esc_html__( 'The "Affiliation" pulldown on the sign up form, one choice per line, in this order. Everyone must pick one. To add a choice, type it on a new line; to remove one, delete its line. People who already picked a removed choice keep it.', 'volunteer-signup' ) . '</p></td></tr>'
		. $check( 'show_names', __( 'Show who signed up', 'volunteer-signup' ), __( 'List confirmed volunteers\' names and comments under each shift on the sign up page (anyone can see the page)', 'volunteer-signup' ) )
		. $check( 'multi_shift', __( 'Several shifts at once', 'volunteer-signup' ), __( 'Let people tick several shifts and sign up for all of them with one form and one confirmation email. Untick to go back to one form per shift.', 'volunteer-signup' ) )
		. $check( 'ask_comment', __( 'Comment box', 'volunteer-signup' ), __( 'Show an optional comment box on the sign up form', 'volunteer-signup' ) )
		. $text( 'max_spots', __( 'Spots per sign up', 'volunteer-signup' ), __( 'The most spots one person (one email) can take in a shift, e.g. a parent signing up with their kids. 1 = one spot each.', 'volunteer-signup' ), 'number', 'min="1" max="20"' )
		. '<tr><th><label for="vsu-blocked_domains">' . esc_html__( 'Blocked email domains', 'volunteer-signup' ) . '</label></th><td><textarea id="vsu-blocked_domains" name="vsu[blocked_domains]" rows="4" class="regular-text" placeholder="students.example.org">' . esc_textarea( $s['blocked_domains'] ) . '</textarea><p class="description">' . esc_html__( 'One per line. People can\'t sign up with an email address from these domains (the part after the @). Blocking a domain also blocks its subdomains, so "school.org" also blocks "students.school.org". Staff can still add anyone on a roster.', 'volunteer-signup' ) . '</p></td></tr>'
		. $text( 'hold_minutes', __( 'Hold unconfirmed spots for', 'volunteer-signup' ), __( 'minutes. A sign up counts as soon as the form is sent, and is released if the email link isn\'t clicked in this time.', 'volunteer-signup' ), 'number', 'min="5" max="2880"' )
		. $text( 'close_hours', __( 'Close sign ups', 'volunteer-signup' ), __( 'hours before a shift starts (0 = take sign ups until it starts).', 'volunteer-signup' ), 'number', 'min="0" max="168" step="0.5"' )
		. '</table>';

	echo '<h2>' . esc_html__( 'Release schedule', 'volunteer-signup' ) . '</h2>';
	echo '<p>' . esc_html__( 'Events set to "Automatic" stay hidden until a release opens them. Each release opens every event within the look-ahead window, so people can\'t sign up months ahead and forget.', 'volunteer-signup' ) . '</p>';
	echo '<table class="form-table" role="presentation">'
		. $check( 'auto_release', __( 'Automatic release', 'volunteer-signup' ), __( 'Open new sign ups on a schedule', 'volunteer-signup' ) )
		. '<tr><th><label for="vsu-next_release">' . esc_html__( 'Next release', 'volunteer-signup' ) . '</label></th><td><input type="datetime-local" id="vsu-next_release" name="vsu[next_release]" value="' . esc_attr( $s['next_release'] ? str_replace( ' ', 'T', $s['next_release'] ) : '' ) . '">'
		. '<p class="description">' . esc_html__( 'Date and time of the next release. After each one it moves forward by the number of days below.', 'volunteer-signup' ) . '</p></td></tr>'
		. $text( 'release_every_days', __( 'Release every', 'volunteer-signup' ), __( 'days', 'volunteer-signup' ), 'number', 'min="1" max="90"' )
		. $text( 'lookahead_days', __( 'Open events up to', 'volunteer-signup' ), __( 'days ahead of each release', 'volunteer-signup' ), 'number', 'min="1" max="365"' )
		. $check( 'blast_on_release', __( 'Email on release', 'volunteer-signup' ), __( 'When a release opens events, email everyone who has volunteered before', 'volunteer-signup' ) )
		. $text( 'blast_subject', __( 'Release email subject', 'volunteer-signup' ), '', 'text', 'placeholder="' . esc_attr__( 'New volunteer sign ups are open', 'volunteer-signup' ) . '"' )
		. '<tr><th><label for="vsu-blast_intro">' . esc_html__( 'Release email message', 'volunteer-signup' ) . '</label></th><td><textarea id="vsu-blast_intro" name="vsu[blast_intro]" rows="3" class="large-text">' . esc_textarea( $s['blast_intro'] ) . '</textarea><p class="description">' . esc_html__( 'The newly opened events and a Sign up button are added below this.', 'volunteer-signup' ) . '</p></td></tr>'
		. '</table>';

	echo '<h2>' . esc_html__( 'Emails', 'volunteer-signup' ) . '</h2><p>' . esc_html__( 'All email is sent through WordPress, so WP Mail SMTP delivers it.', 'volunteer-signup' ) . '</p><table class="form-table" role="presentation">'
		. $text( 'org_name', __( 'Sign emails as', 'volunteer-signup' ), __( 'Shown at the bottom of every email and on the confirmation pages.', 'volunteer-signup' ) )
		. $text( 'from_name', __( 'From name', 'volunteer-signup' ), __( 'Leave empty to use the WP Mail SMTP setting.', 'volunteer-signup' ) )
		. $text( 'reply_to', __( 'Reply-to address', 'volunteer-signup' ), __( 'Where replies to volunteer emails go (e.g. the volunteer coordinator).', 'volunteer-signup' ), 'email' )
		. $text( 'reminder_days', __( 'Reminders', 'volunteer-signup' ), __( 'Days before the shift, separated by commas. "3,1" sends one 3 days before and one the day before. Empty = no reminders.', 'volunteer-signup' ) )
		. $text( 'blast_batch', __( 'Blast speed', 'volunteer-signup' ), __( 'emails per minute. Lower it if your mail service limits sending.', 'volunteer-signup' ), 'number', 'min="1" max="500"' )
		. '</table>';

	submit_button( __( 'Save settings', 'volunteer-signup' ) );
	echo '</form>';

	// Release status and "Release now".
	echo '<hr><h2>' . esc_html__( 'Release status', 'volunteer-signup' ) . '</h2><ul>';
	echo '<li>' . esc_html__( 'Last release:', 'volunteer-signup' ) . ' <strong>' . esc_html( $last ? wp_date( 'l, F j, g:i A', vsu_ts( $last ) ) : __( 'never', 'volunteer-signup' ) ) . '</strong></li>';
	if ( $s['auto_release'] && $s['next_release'] ) {
		echo '<li>' . esc_html__( 'Next release:', 'volunteer-signup' ) . ' <strong>' . esc_html( wp_date( 'l, F j, g:i A', vsu_ts( $s['next_release'] ) ) ) . '</strong></li>';
	}
	echo '</ul>';

	$pending = vsu_release_preview();
	if ( $pending ) {
		echo '<p>' . esc_html__( 'Releasing now would open:', 'volunteer-signup' ) . '</p><ul style="list-style:disc;margin-left:20px">';
		foreach ( $pending as $id ) {
			echo '<li>' . esc_html( get_the_title( $id ) ) . ' – ' . esc_html( wp_date( 'D M j', vsu_ts( vsu_event_date( $id ) ) ) ) . '</li>';
		}
		echo '</ul>';
	} else {
		echo '<p>' . esc_html__( 'Nothing is waiting to be released inside the look-ahead window.', 'volunteer-signup' ) . '</p>';
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'vsu_release_now' );
	echo '<input type="hidden" name="action" value="vsu_release_now">'
		. '<p><label><input type="checkbox" name="blast" value="1"' . checked( ! empty( $s['blast_on_release'] ), true, false ) . '> ' . esc_html__( 'Also email past volunteers about them', 'volunteer-signup' ) . '</label></p>'
		. '<p><button class="button"' . disabled( ! $pending, true, false ) . ' data-vsu-confirm="' . esc_attr__( 'Open these sign ups now?', 'volunteer-signup' ) . '">' . esc_html__( 'Release now', 'volunteer-signup' ) . '</button> <span class="description">' . esc_html__( 'Doesn\'t change the schedule.', 'volunteer-signup' ) . '</span></p></form>';

	$log = array_reverse( (array) get_option( 'vsu_release_log', array() ) );
	if ( $log ) {
		echo '<h3>' . esc_html__( 'Recent releases', 'volunteer-signup' ) . '</h3><ul>';
		foreach ( array_slice( $log, 0, 8 ) as $e ) {
			$names = array_map( 'get_the_title', (array) $e['events'] );
			echo '<li>' . esc_html( wp_date( 'M j, g:i A', vsu_ts( $e['at'] ) ) ) . ': ' . esc_html( $names ? implode( ', ', $names ) : __( 'nothing new', 'volunteer-signup' ) ) . '</li>';
		}
		echo '</ul>';
	}
	echo '</div>';
}

/** Auto events a release right now would open. */
function vsu_release_preview() {
	$until = substr( vsu_add_days( vsu_now(), (int) vsu_setting( 'lookahead_days' ) ), 0, 10 );
	$ids   = get_posts(
		array(
			'post_type'      => 'vsu_event',
			'post_status'    => 'publish',
			'posts_per_page' => -1,
			'fields'         => 'ids',
			'meta_key'       => '_vsu_date',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array( array( 'key' => '_vsu_date', 'value' => array( vsu_today(), $until ), 'compare' => 'BETWEEN', 'type' => 'CHAR' ) ),
		)
	);
	return array_values( array_filter( $ids, function ( $id ) {
		return 'auto' === vsu_event_release_mode( $id ) && '' === vsu_event_released_at( $id );
	} ) );
}

add_action( 'admin_post_vsu_settings', function () {
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_settings' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$in  = isset( $_POST['vsu'] ) && is_array( $_POST['vsu'] ) ? wp_unslash( $_POST['vsu'] ) : array(); // phpcs:ignore -- sanitized below.
	$d   = vsu_settings_defaults();
	$out = array();
	foreach ( array( 'org_name', 'from_name', 'blast_subject' ) as $k ) {
		$out[ $k ] = sanitize_text_field( $in[ $k ] ?? '' );
	}
	$out['org_name']        = '' === $out['org_name'] ? $d['org_name'] : $out['org_name'];
	$out['signup_page_url'] = esc_url_raw( $in['signup_page_url'] ?? '' );
	foreach ( array( 'reply_to' ) as $k ) {
		$out[ $k ] = is_email( $in[ $k ] ?? '' ) ? sanitize_email( $in[ $k ] ) : '';
	}
	$out['blast_intro']        = sanitize_textarea_field( $in['blast_intro'] ?? '' );
	$out['blocked_domains']    = implode( "\n", array_filter( array_map( function ( $d ) {
		return trim( preg_replace( '/^[*.@]+/', '', strtolower( trim( $d ) ) ), '.' );
	}, preg_split( '/[\s,;]+/', (string) ( $in['blocked_domains'] ?? '' ) ) ) ) );
	$out['hold_minutes']       = max( 5, min( 2880, absint( $in['hold_minutes'] ?? $d['hold_minutes'] ) ) );
	$out['close_hours']        = max( 0, min( 168, (float) ( $in['close_hours'] ?? 0 ) ) );
	$out['release_every_days'] = max( 1, min( 90, absint( $in['release_every_days'] ?? $d['release_every_days'] ) ) );
	$out['lookahead_days']     = max( 1, min( 365, absint( $in['lookahead_days'] ?? $d['lookahead_days'] ) ) );
	$out['blast_batch']        = max( 1, min( 500, absint( $in['blast_batch'] ?? $d['blast_batch'] ) ) );
	$out['reminder_days']      = implode( ',', array_map( 'vsu_fmt_hours', array_filter( array_map( 'floatval', explode( ',', (string) ( $in['reminder_days'] ?? '' ) ) ) ) ) );
	$out['max_spots']          = max( 1, min( 20, absint( $in['max_spots'] ?? 1 ) ) );
	$out['affiliations'] = implode( "\n", array_values( array_unique( array_filter( array_map( function ( $a ) {
		return mb_substr( trim( sanitize_text_field( $a ) ), 0, 100 );
	}, preg_split( '/\r\n|\r|\n/', (string) ( $in['affiliations'] ?? '' ) ) ) ) ) ) );
	foreach ( array( 'ask_comment', 'multi_shift', 'show_names', 'auto_release', 'blast_on_release' ) as $k ) {
		$out[ $k ] = empty( $in[ $k ] ) ? 0 : 1;
	}
	$next                = sanitize_text_field( $in['next_release'] ?? '' );
	$out['next_release'] = preg_match( '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2})/', $next, $m ) ? $m[1] . ' ' . $m[2] : '';
	vsu_update_settings( $out );
	vsu_admin_back( admin_url( 'admin.php?page=vsu-settings' ), __( 'Settings saved.', 'volunteer-signup' ) );
} );

add_action( 'admin_post_vsu_release_now', function () {
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_release_now' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$ids  = vsu_run_release( false );
	$note = sprintf( /* translators: %d: events */ _n( 'Opened %d event.', 'Opened %d events.', count( $ids ), 'volunteer-signup' ), count( $ids ) );
	if ( $ids && ! empty( $_POST['blast'] ) ) {
		$job   = vsu_queue_release_blast( $ids );
		$note .= ' ' . sprintf( /* translators: %d: people */ __( 'Emailing %d past volunteers.', 'volunteer-signup' ), count( $job['recipients'] ) );
	}
	vsu_admin_back( admin_url( 'admin.php?page=vsu-settings' ), $note );
} );
