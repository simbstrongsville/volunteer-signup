<?php
/**
 * Volunteer hours (Volunteers > Volunteer hours).
 *
 * One row per person: shifts signed up, showed up (checked in), no-shows
 * (confirmed, shift over, never checked in), hours, last shift. Filter by a
 * date range (school year presets), search, sort; download as CSV, or every
 * signup as a second CSV. Click a name for that person's full history and
 * to edit their name/affiliation or blast subscription.
 */

defined( 'ABSPATH' ) || exit;

/** School year containing $date (July 1 – June 30). Returns [from, to]. */
function vsu_school_year( $date, $offset = 0 ) {
	$y = (int) substr( $date, 0, 4 );
	if ( (int) substr( $date, 5, 2 ) < 7 ) {
		$y--;
	}
	$y += $offset;
	return array( $y . '-07-01', ( $y + 1 ) . '-06-30' );
}

/** Date filter from the request: [from, to] ('' = open). */
function vsu_volunteer_range() {
	$from = sanitize_text_field( wp_unslash( $_GET['from'] ?? '' ) );
	$to   = sanitize_text_field( wp_unslash( $_GET['to'] ?? '' ) );
	$ok   = function ( $d ) {
		return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ? $d : '';
	};
	return array( $ok( $from ), $ok( $to ) );
}

/**
 * All signups (not pending/expired) in the range with shift and event info.
 * Hours are worked out in PHP so the math is the same everywhere.
 */
function vsu_history_rows( $from = '', $to = '', $volunteer_id = 0 ) {
	global $wpdb;
	$where = array( "s.status IN ('confirmed','cancelled')" );
	$args  = array();
	if ( $from ) {
		$where[] = 'sh.start_at >= %s';
		$args[]  = $from . ' 00:00:00';
	}
	if ( $to ) {
		$where[] = 'sh.start_at <= %s';
		$args[]  = $to . ' 23:59:59';
	}
	if ( $volunteer_id ) {
		$where[] = 's.volunteer_id = %d';
		$args[]  = $volunteer_id;
	}
	$sql = 'SELECT s.*, sh.name AS shift_name, sh.start_at, sh.end_at, sh.event_id AS shift_event, p.post_title AS event_title,
			v.name, v.email, v.affiliation, v.subscribed
		FROM ' . vsu_table( 'signups' ) . ' s
		JOIN ' . vsu_table( 'shifts' ) . ' sh ON sh.id = s.shift_id
		JOIN ' . vsu_table( 'volunteers' ) . ' v ON v.id = s.volunteer_id
		LEFT JOIN ' . $wpdb->posts . ' p ON p.ID = sh.event_id
		WHERE ' . implode( ' AND ', $where ) . ' ORDER BY sh.start_at DESC';
	$rows = $args ? $wpdb->get_results( $wpdb->prepare( $sql, $args ) ) : $wpdb->get_results( $sql ); // phpcs:ignore
	$now  = vsu_ts( vsu_now() );
	foreach ( $rows as $r ) {
		$shift          = (object) array( 'start_at' => $r->start_at, 'end_at' => $r->end_at );
		$r->worked      = 'confirmed' === $r->status ? vsu_signup_hours( $r, $shift ) : 0;
		$r->noshow      = 'confirmed' === $r->status && ! $r->checked_in_at && vsu_ts( $r->end_at ) < $now && ! vsu_event_called_off( $r->shift_event );
		$r->event_title = null === $r->event_title ? __( '(deleted event)', 'volunteer-signup' ) : $r->event_title;
	}
	return $rows;
}

/** Per-volunteer totals. */
function vsu_history_totals( $rows ) {
	$out = array();
	foreach ( $rows as $r ) {
		$id = (int) $r->volunteer_id;
		if ( ! isset( $out[ $id ] ) ) {
			$out[ $id ] = (object) array(
				'id' => $id, 'name' => $r->name, 'email' => $r->email, 'affiliation' => $r->affiliation, 'subscribed' => (int) $r->subscribed,
				'signed' => 0, 'attended' => 0, 'noshows' => 0, 'cancelled' => 0, 'hours' => 0.0, 'last' => '',
			);
		}
		$t = $out[ $id ];
		if ( 'cancelled' === $r->status ) {
			$t->cancelled++;
			continue;
		}
		$t->signed++;
		if ( $r->checked_in_at ) {
			$t->attended++;
			$t->hours += $r->worked;
			if ( $r->start_at > $t->last ) {
				$t->last = $r->start_at;
			}
		} elseif ( $r->noshow ) {
			$t->noshows++;
		}
	}
	return $out;
}

function vsu_volunteers_page() {
	if ( ! current_user_can( VSU_CAP_MANAGE ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$vid = absint( $_GET['volunteer'] ?? 0 );
	if ( $vid ) {
		vsu_volunteer_detail( $vid );
		return;
	}
	list( $from, $to ) = vsu_volunteer_range();
	$search            = sanitize_text_field( wp_unslash( $_GET['s'] ?? '' ) );
	$sort              = sanitize_key( wp_unslash( $_GET['sort'] ?? 'hours' ) );

	$totals = vsu_history_totals( vsu_history_rows( $from, $to ) );
	if ( '' !== $search ) {
		$q      = strtolower( $search );
		$totals = array_filter( $totals, function ( $t ) use ( $q ) {
			return false !== strpos( strtolower( $t->name . ' ' . $t->email ), $q );
		} );
	}
	usort( $totals, function ( $a, $b ) use ( $sort ) {
		switch ( $sort ) {
			case 'name':
				return strcasecmp( $a->name, $b->name );
			case 'noshows':
				return $b->noshows <=> $a->noshows ?: strcasecmp( $a->name, $b->name );
			case 'last':
				return strcmp( $b->last, $a->last );
			default:
				return $b->hours <=> $a->hours ?: strcasecmp( $a->name, $b->name );
		}
	} );

	$base  = admin_url( 'admin.php?page=vsu-volunteers' );
	$today = vsu_today();
	$sy    = vsu_school_year( $today );
	$ly    = vsu_school_year( $today, -1 );

	echo '<div class="wrap"><h1>' . esc_html__( 'Volunteer hours', 'volunteer-signup' ) . '</h1>';
	echo '<p>' . esc_html__( 'Hours count only for shifts where the volunteer was checked in on the roster. No-shows are confirmed sign ups for shifts that are over with no check-in.', 'volunteer-signup' ) . '</p>';

	echo '<form method="get" class="vsu-roster-tools"><input type="hidden" name="page" value="vsu-volunteers">'
		. '<label>' . esc_html__( 'From', 'volunteer-signup' ) . ' <input type="date" name="from" value="' . esc_attr( $from ) . '"></label>'
		. '<label>' . esc_html__( 'To', 'volunteer-signup' ) . ' <input type="date" name="to" value="' . esc_attr( $to ) . '"></label>'
		. '<input type="search" name="s" value="' . esc_attr( $search ) . '" placeholder="' . esc_attr__( 'Name or email', 'volunteer-signup' ) . '">'
		. '<input type="hidden" name="sort" value="' . esc_attr( $sort ) . '">'
		. '<button class="button">' . esc_html__( 'Show', 'volunteer-signup' ) . '</button>'
		. ' <a href="' . esc_url( add_query_arg( array( 'from' => $sy[0], 'to' => $sy[1] ), $base ) ) . '">' . esc_html__( 'This school year', 'volunteer-signup' ) . '</a>'
		. ' · <a href="' . esc_url( add_query_arg( array( 'from' => $ly[0], 'to' => $ly[1] ), $base ) ) . '">' . esc_html__( 'Last school year', 'volunteer-signup' ) . '</a>'
		. ' · <a href="' . esc_url( $base ) . '">' . esc_html__( 'All time', 'volunteer-signup' ) . '</a>'
		. '</form>';

	$csv_args = array( 'from' => $from, 'to' => $to );
	echo '<p><a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( $csv_args + array( 'action' => 'vsu_hours_csv' ), admin_url( 'admin-post.php' ) ), 'vsu_hours_csv' ) ) . '">' . esc_html__( 'Download hours (CSV)', 'volunteer-signup' ) . '</a> '
		. '<a class="button" href="' . esc_url( wp_nonce_url( add_query_arg( $csv_args + array( 'action' => 'vsu_signups_csv' ), admin_url( 'admin-post.php' ) ), 'vsu_hours_csv' ) ) . '">' . esc_html__( 'Download every sign up (CSV)', 'volunteer-signup' ) . '</a></p>';

	$sum_hours = 0;
	foreach ( $totals as $t ) {
		$sum_hours += $t->hours;
	}
	echo '<div class="vsu-cards"><div class="vsu-cardx"><span class="vsu-num">' . count( $totals ) . '</span>' . esc_html__( 'volunteers', 'volunteer-signup' ) . '</div>'
		. '<div class="vsu-cardx"><span class="vsu-num">' . esc_html( vsu_fmt_hours( $sum_hours ) ) . '</span>' . esc_html__( 'hours', 'volunteer-signup' ) . '</div></div>';

	$col = function ( $key, $label ) use ( $sort ) {
		$url = add_query_arg( 'sort', $key );
		return '<th><a href="' . esc_url( $url ) . '"' . ( $sort === $key ? ' style="font-weight:700"' : '' ) . '>' . esc_html( $label ) . '</a></th>';
	};
	echo '<table class="widefat striped"><thead><tr>' . $col( 'name', __( 'Name', 'volunteer-signup' ) )
		. '<th class="vsu-hide-sm">' . esc_html__( 'Email', 'volunteer-signup' ) . '</th>'
		. '<th>' . esc_html__( 'Signed up', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Showed up', 'volunteer-signup' ) . '</th>'
		. $col( 'noshows', __( 'No-shows', 'volunteer-signup' ) ) . $col( 'hours', __( 'Hours', 'volunteer-signup' ) ) . $col( 'last', __( 'Last shift', 'volunteer-signup' ) )
		. '</tr></thead><tbody>';
	if ( ! $totals ) {
		echo '<tr><td colspan="7">' . esc_html__( 'No volunteers in this range yet.', 'volunteer-signup' ) . '</td></tr>';
	}
	foreach ( $totals as $t ) {
		echo '<tr><td><a href="' . esc_url( add_query_arg( 'volunteer', $t->id, $base ) ) . '"><strong>' . esc_html( $t->name ) . '</strong></a></td>'
			. '<td class="vsu-hide-sm">' . esc_html( $t->email ) . ( $t->subscribed ? '' : ' <span class="description">(' . esc_html__( 'no blasts', 'volunteer-signup' ) . ')</span>' ) . '</td>'
			. '<td>' . (int) $t->signed . '</td><td>' . (int) $t->attended . '</td>'
			. '<td>' . ( $t->noshows ? '<span class="vsu-noshow" style="color:#b32d2e;font-weight:600">' . (int) $t->noshows . '</span>' : '0' ) . '</td>'
			. '<td><strong>' . esc_html( vsu_fmt_hours( $t->hours ) ) . '</strong></td>'
			. '<td>' . ( $t->last ? esc_html( wp_date( 'M j, Y', vsu_ts( $t->last ) ) ) : '—' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

function vsu_volunteer_detail( $vid ) {
	$v = vsu_get_volunteer( $vid );
	echo '<div class="wrap"><p><a href="' . esc_url( admin_url( 'admin.php?page=vsu-volunteers' ) ) . '">← ' . esc_html__( 'Volunteer hours', 'volunteer-signup' ) . '</a></p>';
	if ( ! $v ) {
		echo '<p>' . esc_html__( 'Volunteer not found.', 'volunteer-signup' ) . '</p></div>';
		return;
	}
	$rows   = vsu_history_rows( '', '', $vid );
	$totals = vsu_history_totals( $rows );
	$t      = $totals[ $vid ] ?? (object) array( 'signed' => 0, 'attended' => 0, 'noshows' => 0, 'hours' => 0 );

	echo '<h1>' . esc_html( $v->name ) . '</h1>';
	echo '<div class="vsu-cards">'
		. '<div class="vsu-cardx"><span class="vsu-num">' . esc_html( vsu_fmt_hours( $t->hours ) ) . '</span>' . esc_html__( 'hours', 'volunteer-signup' ) . '</div>'
		. '<div class="vsu-cardx"><span class="vsu-num">' . (int) $t->attended . '</span>' . esc_html__( 'shifts worked', 'volunteer-signup' ) . '</div>'
		. '<div class="vsu-cardx"><span class="vsu-num">' . (int) $t->noshows . '</span>' . esc_html__( 'no-shows', 'volunteer-signup' ) . '</div></div>';

	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
	wp_nonce_field( 'vsu_volunteer_' . $vid );
	echo '<input type="hidden" name="action" value="vsu_volunteer_save"><input type="hidden" name="volunteer" value="' . (int) $vid . '">'
		. '<table class="form-table" role="presentation">'
		. '<tr><th>' . esc_html__( 'Name', 'volunteer-signup' ) . '</th><td><input type="text" class="regular-text" name="name" value="' . esc_attr( $v->name ) . '"></td></tr>'
		. '<tr><th>' . esc_html__( 'Email', 'volunteer-signup' ) . '</th><td><a href="mailto:' . esc_attr( $v->email ) . '">' . esc_html( $v->email ) . '</a></td></tr>'
		. '<tr><th>' . esc_html__( 'Affiliation', 'volunteer-signup' ) . '</th><td>' . vsu_affiliation_select( '', (string) $v->affiliation, false ) . '</td></tr>'
		. '<tr><th>' . esc_html__( 'Email blasts', 'volunteer-signup' ) . '</th><td><label><input type="checkbox" name="subscribed" value="1"' . checked( (int) $v->subscribed, 1, false ) . '> ' . esc_html__( 'Gets "new sign ups" emails', 'volunteer-signup' ) . '</label></td></tr>'
		. '<tr><th>' . esc_html__( 'First signed up', 'volunteer-signup' ) . '</th><td>' . esc_html( $v->created_at ? wp_date( 'M j, Y', vsu_ts( $v->created_at ) ) : '—' ) . '</td></tr>'
		. '</table><p><button class="button button-primary">' . esc_html__( 'Save', 'volunteer-signup' ) . '</button></p></form>';

	echo '<h2>' . esc_html__( 'History', 'volunteer-signup' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Event', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Shift', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Result', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Hours', 'volunteer-signup' ) . '</th></tr></thead><tbody>';
	if ( ! $rows ) {
		echo '<tr><td colspan="5">' . esc_html__( 'No shifts yet.', 'volunteer-signup' ) . '</td></tr>';
	}
	foreach ( $rows as $r ) {
		if ( 'cancelled' === $r->status ) {
			$result = __( 'Cancelled', 'volunteer-signup' );
		} elseif ( $r->checked_in_at ) {
			/* translators: %s: time */
			$result = sprintf( __( 'Checked in %s', 'volunteer-signup' ), wp_date( 'g:i A', vsu_ts( $r->checked_in_at ) ) );
		} elseif ( $r->noshow ) {
			$result = __( 'No-show', 'volunteer-signup' );
		} else {
			$result = __( 'Signed up', 'volunteer-signup' );
		}
		$event = get_post( $r->shift_event ) ? '<a href="' . esc_url( vsu_roster_url( $r->shift_event, $r->shift_id ) ) . '">' . esc_html( $r->event_title ) . '</a>' : esc_html( $r->event_title );
		echo '<tr><td>' . esc_html( wp_date( 'M j, Y', vsu_ts( $r->start_at ) ) ) . '</td><td>' . $event . '</td><td>' . esc_html( $r->shift_name . ' (' . vsu_fmt_span( $r->start_at, $r->end_at ) . ')' ) . '</td><td>' . esc_html( $result ) . '</td><td>' . ( $r->worked ? esc_html( vsu_fmt_hours( $r->worked ) ) : '' ) . '</td></tr>';
	}
	echo '</tbody></table></div>';
}

add_action( 'admin_post_vsu_volunteer_save', function () {
	global $wpdb;
	$vid = absint( $_POST['volunteer'] ?? 0 );
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_volunteer_' . $vid ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$v = vsu_get_volunteer( $vid );
	if ( ! $v ) {
		wp_die( esc_html__( 'Not found.', 'volunteer-signup' ) );
	}
	$wpdb->update(
		vsu_table( 'volunteers' ),
		array(
			'name'       => sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) ),
			'affiliation' => vsu_clean_affiliation( wp_unslash( $_POST['affiliation'] ?? '' ), (string) $v->affiliation ),
			'subscribed' => empty( $_POST['subscribed'] ) ? 0 : 1,
		),
		array( 'id' => $vid )
	);
	vsu_admin_back( admin_url( 'admin.php?page=vsu-volunteers&volunteer=' . $vid ), __( 'Saved.', 'volunteer-signup' ) );
} );

add_action( 'admin_post_vsu_hours_csv', function () {
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_hours_csv' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	list( $from, $to ) = vsu_volunteer_range();
	$totals            = vsu_history_totals( vsu_history_rows( $from, $to ) );
	usort( $totals, function ( $a, $b ) {
		return strcasecmp( $a->name, $b->name );
	} );
	$rows = array( array( 'Name', 'Email', 'Affiliation', 'Shifts signed up', 'Shifts worked', 'No-shows', 'Cancelled', 'Hours', 'Last shift', 'Gets blasts' ) );
	foreach ( $totals as $t ) {
		$rows[] = array( $t->name, $t->email, $t->affiliation, $t->signed, $t->attended, $t->noshows, $t->cancelled, vsu_fmt_hours( $t->hours ), $t->last ? substr( $t->last, 0, 10 ) : '', $t->subscribed ? 'yes' : 'no' );
	}
	vsu_send_csv( 'volunteer-hours' . ( $from ? '-' . $from : '' ) . ( $to ? '-to-' . $to : '' ) . '.csv', $rows );
} );

add_action( 'admin_post_vsu_signups_csv', function () {
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_hours_csv' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	list( $from, $to ) = vsu_volunteer_range();
	$rows              = array( array( 'Date', 'Event', 'Shift', 'Start', 'End', 'Name', 'Email', 'Affiliation', 'Spots', 'Comment', 'Status', 'Signed up', 'Confirmed', 'Checked in', 'No-show', 'Hours' ) );
	foreach ( array_reverse( vsu_history_rows( $from, $to ) ) as $r ) {
		$rows[] = array(
			substr( $r->start_at, 0, 10 ), $r->event_title, $r->shift_name, substr( $r->start_at, 11, 5 ), substr( $r->end_at, 11, 5 ),
			$r->name, $r->email, $r->affiliation, vsu_signup_spots( $r ), $r->comment, $r->status, (string) $r->created_at, (string) $r->confirmed_at, (string) $r->checked_in_at,
			$r->noshow ? 'yes' : '', $r->worked ? vsu_fmt_hours( $r->worked ) : '',
		);
	}
	vsu_send_csv( 'volunteer-signups' . ( $from ? '-' . $from : '' ) . ( $to ? '-to-' . $to : '' ) . '.csv', $rows );
} );
