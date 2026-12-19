<?php
/**
 * "Add to your calendar" for a confirmed signup:
 *   ?vsu=ics&t=<token>   downloads a .ics file (Apple Calendar, Outlook, most phones)
 *   Google Calendar      a calendar.google.com "add event" link
 * Both are read-only, so a mail scanner opening them changes nothing.
 * Times go out in UTC so no time-zone block is needed in the .ics.
 * Shown in the "You're signed up" email, the confirm page and the manage page.
 */

defined( 'ABSPATH' ) || exit;

/** Title, times (UTC, Ymd\THis\Z), location and notes for the calendar entry. */
function vsu_calendar_fields( $ctx ) {
	$shift = $ctx['shift'];
	$event = $ctx['event'];
	$notes = array();
	if ( trim( (string) $shift->description ) ) {
		$notes[] = trim( $shift->description );
	}
	$desc = trim( wp_strip_all_tags( $event->post_content ) );
	if ( '' !== $desc ) {
		$notes[] = $desc;
	}
	/* translators: %s: link */
	$notes[] = sprintf( __( 'Cancel or switch shifts: %s', 'volunteer-signup' ), vsu_link( 'manage', $ctx['signup'] ) );
	return array(
		/* translators: 1: event, 2: shift */
		'title'    => sprintf( __( 'Volunteer: %1$s (%2$s)', 'volunteer-signup' ), get_the_title( $event ), $shift->name ),
		'start'    => gmdate( 'Ymd\THis\Z', vsu_ts( $shift->start_at ) ),
		'end'      => gmdate( 'Ymd\THis\Z', vsu_ts( $shift->end_at ) ),
		'location' => vsu_event_location( $event->ID ),
		'notes'    => implode( "\n\n", $notes ),
	);
}

function vsu_google_calendar_url( $ctx ) {
	$f = vsu_calendar_fields( $ctx );
	return 'https://calendar.google.com/calendar/render?' . http_build_query(
		array(
			'action'   => 'TEMPLATE',
			'text'     => $f['title'],
			'dates'    => $f['start'] . '/' . $f['end'],
			'details'  => $f['notes'],
			'location' => $f['location'],
		),
		'',
		'&',
		PHP_QUERY_RFC3986
	);
}

/** Escape a text value for iCalendar (RFC 5545 3.3.11). */
function vsu_ics_text( $s ) {
	return str_replace( array( '\\', ';', ',', "\r\n", "\n" ), array( '\\\\', '\\;', '\\,', '\\n', '\\n' ), (string) $s );
}

/** Fold a content line at 75 octets without splitting a UTF-8 character. */
function vsu_ics_fold( $line ) {
	$out = '';
	while ( strlen( $line ) > 75 ) {
		$cut = 75;
		while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
			$cut--;
		}
		$out .= substr( $line, 0, $cut ) . "\r\n ";
		$line = substr( $line, $cut );
	}
	return $out . $line . "\r\n";
}

function vsu_ics( $ctx ) {
	$f     = vsu_calendar_fields( $ctx );
	$host  = wp_parse_url( home_url(), PHP_URL_HOST );
	$lines = array(
		'BEGIN:VCALENDAR',
		'VERSION:2.0',
		'PRODID:-//Volunteer Signup//EN',
		'CALSCALE:GREGORIAN',
		'METHOD:PUBLISH',
		'BEGIN:VEVENT',
		'UID:vsu-signup-' . (int) $ctx['signup']->id . '@' . $host,
		'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
		'DTSTART:' . $f['start'],
		'DTEND:' . $f['end'],
		'SUMMARY:' . vsu_ics_text( $f['title'] ),
		'DESCRIPTION:' . vsu_ics_text( $f['notes'] ),
	);
	if ( '' !== $f['location'] ) {
		$lines[] = 'LOCATION:' . vsu_ics_text( $f['location'] );
	}
	$lines = array_merge(
		$lines,
		array(
			'BEGIN:VALARM',
			'ACTION:DISPLAY',
			'DESCRIPTION:' . vsu_ics_text( $f['title'] ),
			'TRIGGER:-PT2H',
			'END:VALARM',
			'END:VEVENT',
			'END:VCALENDAR',
		)
	);
	return implode( '', array_map( 'vsu_ics_fold', $lines ) );
}

/** Serve the .ics for ?vsu=ics&t=<token>, then exit. */
function vsu_serve_ics( $ctx ) {
	$name = sanitize_file_name( 'volunteer-' . substr( $ctx['shift']->start_at, 0, 10 ) . '.ics' );
	header( 'Content-Type: text/calendar; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $name . '"' );
	echo vsu_ics( $ctx ); // phpcs:ignore -- iCalendar text, escaped per RFC 5545.
	exit;
}

/** The two links, as HTML (for the email and the pages). */
function vsu_calendar_links_html( $ctx, $for_email = false ) {
	$ics    = vsu_link( 'ics', $ctx['signup'] );
	$google = vsu_google_calendar_url( $ctx );
	if ( $for_email ) {
		$btn = 'display:inline-block;border:1px solid #1d4ed8;color:#1d4ed8;text-decoration:none;font-weight:bold;padding:8px 14px;border-radius:6px;margin:0 8px 8px 0';
		return '<p style="margin:16px 0 4px"><strong>' . esc_html__( 'Add it to your calendar:', 'volunteer-signup' ) . '</strong></p><p style="margin:0 0 16px">'
			. '<a href="' . esc_url( $google ) . '" style="' . $btn . '">' . esc_html__( 'Google Calendar', 'volunteer-signup' ) . '</a>'
			. '<a href="' . esc_url( $ics ) . '" style="' . $btn . '">' . esc_html__( 'Apple / Outlook / other', 'volunteer-signup' ) . '</a></p>';
	}
	return '<div class="vsu-cal"><p><strong>' . esc_html__( 'Add it to your calendar:', 'volunteer-signup' ) . '</strong></p><p>'
		. '<a class="vsu-button vsu-button-outline" href="' . esc_url( $google ) . '" target="_blank" rel="noopener">' . esc_html__( 'Google Calendar', 'volunteer-signup' ) . '</a> '
		. '<a class="vsu-button vsu-button-outline" href="' . esc_url( $ics ) . '">' . esc_html__( 'Apple / Outlook / other', 'volunteer-signup' ) . '</a></p></div>';
}
