<?php
/**
 * Settings (option vsu_settings) and small helpers used everywhere.
 *
 * All dates and times are stored as local site time ('Y-m-d H:i:s' in the
 * time zone set under Settings > General), since every event happens at the
 * school and nobody thinks in UTC.
 */

defined( 'ABSPATH' ) || exit;

function vsu_settings_defaults() {
	return array(
		'org_name'           => get_bloginfo( 'name' ),
		'signup_page_url'    => '',        // Page with the [volunteer_signups] shortcode; used in emails.
		'from_name'          => '',        // '' = whatever WP Mail SMTP / WordPress uses.
		'reply_to'           => '',
		'hold_minutes'       => 120,       // Unconfirmed signups hold a spot this long.
		'close_hours'        => 0,         // Stop taking signups this many hours before a shift.
		'reminder_days'      => '3,1',     // Reminder emails this many days before the shift.
		'affiliations'       => "SIMB Member\nKey Club Member\nTri-M Member\nParent of Student\nStudent\nOther", // Affiliation pulldown, one per line (0.13.0, replaces phone).
		'max_spots'          => 4,         // Most spots one signup (one email) can take in a shift; 1 = off.
		'ask_comment'        => 1,         // Optional comment box on the form.
		'show_names'         => 1,         // Names + comments of confirmed volunteers under each shift (0.6.0).
		'multi_shift'        => 1,         // Tick several shifts, one form (includes/multi.php).
		'blocked_domains'    => '',        // One per line; signups from these email domains are refused.
		'auto_release'       => 1,
		'release_every_days' => 14,
		'lookahead_days'     => 28,
		'next_release'       => '',        // 'Y-m-d H:i' local; '' = not scheduled yet.
		'blast_on_release'   => 1,
		'blast_subject'      => '',        // '' = "New volunteer signups are open".
		'blast_intro'        => "New volunteer shifts just opened. Grab a spot before they fill up!",
		'blast_batch'        => 40,        // Emails sent per minute by the blast queue.
	);
}

function vsu_settings() {
	$s = get_option( 'vsu_settings', array() );
	return wp_parse_args( is_array( $s ) ? $s : array(), vsu_settings_defaults() );
}

function vsu_setting( $key ) {
	$s = vsu_settings();
	return $s[ $key ] ?? null;
}

function vsu_update_settings( array $changes ) {
	update_option( 'vsu_settings', array_merge( vsu_settings(), $changes ) );
}

/** Current local time as 'Y-m-d H:i:s'. Filterable so tests can travel in time. */
function vsu_now() {
	return apply_filters( 'vsu_now', current_time( 'mysql' ) );
}

function vsu_ts( $local ) {
	if ( ! $local ) {
		return 0;
	}
	try {
		$d = new DateTimeImmutable( $local, wp_timezone() );
		return $d->getTimestamp();
	} catch ( Exception $e ) {
		return 0;
	}
}

/** Local 'Y-m-d H:i:s' for a unix time. */
function vsu_local( $ts ) {
	return wp_date( 'Y-m-d H:i:s', $ts );
}

function vsu_add_days( $local, $days ) {
	return vsu_local( vsu_ts( $local ) + (int) round( $days * DAY_IN_SECONDS ) );
}

/** "Saturday, October 3" style date. */
function vsu_fmt_date( $local ) {
	return wp_date( 'l, F j, Y', vsu_ts( $local ) );
}

/** "6:30 PM". */
function vsu_fmt_time( $local ) {
	return wp_date( 'g:i A', vsu_ts( $local ) );
}

/** "6:30 PM – 9:00 PM". */
function vsu_fmt_span( $start, $end ) {
	return vsu_fmt_time( $start ) . ' – ' . vsu_fmt_time( $end );
}

function vsu_fmt_hours( $h ) {
	$h = round( (float) $h, 2 );
	return rtrim( rtrim( number_format( $h, 2, '.', '' ), '0' ), '.' );
}

/** Reminder days as a sorted (largest first) list of positive numbers, max 4. */
function vsu_reminder_days() {
	$out = array();
	foreach ( explode( ',', (string) vsu_setting( 'reminder_days' ) ) as $d ) {
		$d = (float) trim( $d );
		if ( $d > 0 ) {
			$out[] = $d;
		}
	}
	$out = array_values( array_unique( $out ) );
	rsort( $out );
	return array_slice( $out, 0, 4 );
}

/** Where people sign up; falls back to the home page. */
function vsu_signup_url( $group_id = 0 ) {
	$u = $group_id ? (string) get_term_meta( (int) $group_id, 'vsu_signup_url', true ) : '';
	$u = $u ? $u : (string) vsu_setting( 'signup_page_url' );
	return $u ? $u : home_url( '/' );
}

/** Affiliation choices from Settings (0.13.0), in order. */
function vsu_affiliations() {
	$out = array();
	foreach ( preg_split( '/\r\n|\r|\n/', (string) vsu_setting( 'affiliations' ) ) as $a ) {
		$a = trim( $a );
		if ( '' !== $a && ! in_array( $a, $out, true ) ) {
			$out[] = $a;
		}
	}
	return $out;
}

/** A posted affiliation if it's one of the choices (or the one already stored), else ''. */
function vsu_clean_affiliation( $value, $keep = '' ) {
	$value = trim( sanitize_text_field( (string) $value ) );
	return ( in_array( $value, vsu_affiliations(), true ) || ( '' !== $keep && $value === $keep ) ) ? $value : '';
}

/**
 * The Affiliation pulldown. Required and nothing picked at first (Bob): a
 * "Choose…" line with an empty value, so the browser and the server refuse a blank one.
 */
function vsu_affiliation_select( $attrs = '', $selected = '', $required = true ) {
	$choices = vsu_affiliations();
	if ( ! $choices && '' === $selected ) {
		return ''; // No choices set in Settings: no pulldown, nothing required.
	}
	if ( '' !== $selected && ! in_array( $selected, $choices, true ) ) {
		$choices[] = $selected; // Keep an old value that was taken off the list.
	}
	$out = '<select name="affiliation"' . ( $required ? ' required' : '' ) . ( $attrs ? ' ' . $attrs : '' ) . '>'
		. '<option value=""' . ( '' === $selected ? ' selected' : '' ) . '>' . esc_html__( 'Choose…', 'volunteer-signup' ) . '</option>';
	foreach ( $choices as $c ) {
		$out .= '<option value="' . esc_attr( $c ) . '"' . selected( $selected, $c, false ) . '>' . esc_html( $c ) . '</option>';
	}
	return $out . '</select>';
}

/** Blocked email domains from Settings, lowercase, without "@" or "*.". */
function vsu_blocked_domains() {
	$out = array();
	foreach ( preg_split( '/[\s,;]+/', strtolower( (string) vsu_setting( 'blocked_domains' ) ) ) as $d ) {
		$d = trim( preg_replace( '/^[*.@]+/', '', trim( $d ) ), '.' );
		if ( '' !== $d ) {
			$out[] = $d;
		}
	}
	return array_values( array_unique( $out ) );
}

/**
 * The blocked entry an email matches, or ''. "school.org" also blocks
 * "students.school.org", but not "myschool.org".
 */
function vsu_email_blocked( $email ) {
	$at = strrpos( (string) $email, '@' );
	if ( false === $at ) {
		return '';
	}
	$domain = strtolower( substr( $email, $at + 1 ) );
	foreach ( vsu_blocked_domains() as $d ) {
		if ( $domain === $d || substr( $domain, -strlen( '.' . $d ) ) === '.' . $d ) {
			return $d;
		}
	}
	return '';
}
