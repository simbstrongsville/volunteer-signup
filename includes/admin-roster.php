<?php
/**
 * Rosters & check-in (Volunteers > Rosters & check-in).
 *
 * Without ?event= it lists events coming up and recent ones. With an event
 * it shows each shift's volunteers with a big Check in button (works on a
 * phone at the stand), the check-in time and who did it, Undo, an hours
 * override, Cancel, and an "add a volunteer" row for walk-ins. Print and CSV
 * download are at the top. Check-in Helpers can check in and add walk-ins;
 * cancelling and changing hours need the coordinator capability.
 */

defined( 'ABSPATH' ) || exit;

function vsu_roster_url( $event_id, $shift_id = 0 ) {
	$u = admin_url( 'admin.php?page=vsu-rosters&event=' . (int) $event_id );
	return $shift_id ? $u . '#vsu-shift-' . (int) $shift_id : $u;
}

function vsu_roster_page() {
	if ( ! current_user_can( VSU_CAP_CHECKIN ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$event_id = absint( $_GET['event'] ?? 0 );
	echo '<div class="wrap">';
	if ( $event_id && 'vsu_event' === get_post_type( $event_id ) ) {
		vsu_roster_event( $event_id );
	} else {
		vsu_roster_index();
	}
	echo '</div>';
}

function vsu_roster_index() {
	echo '<h1>' . esc_html__( 'Rosters & check-in', 'volunteer-signup' ) . '</h1>';
	vsu_checkin_promo();
	$from = vsu_add_days( vsu_now(), -14 );
	$ids  = get_posts(
		array(
			'post_type'      => 'vsu_event',
			'post_status'    => array( 'publish', 'draft', 'pending', 'private', 'future' ),
			'posts_per_page' => 60,
			'fields'         => 'ids',
			'meta_key'       => '_vsu_date',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array( array( 'key' => '_vsu_date', 'value' => substr( $from, 0, 10 ), 'compare' => '>=' ) ),
		)
	);
	if ( ! $ids ) {
		echo '<p>' . esc_html__( 'No events in the last two weeks or coming up.', 'volunteer-signup' ) . '</p>';
	} else {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Event', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Signed up', 'volunteer-signup' ) . '</th><th class="vsu-hide-sm">' . esc_html__( 'Sign up page', 'volunteer-signup' ) . '</th></tr></thead><tbody>';
		$today = vsu_today();
		foreach ( $ids as $id ) {
			$d      = vsu_event_date( $id );
			$taken  = 0;
			$spots  = 0;
			foreach ( vsu_event_shifts( $id ) as $sh ) {
				$taken += min( $sh->taken, $sh->spots );
				$spots += $sh->spots;
			}
			$st    = vsu_event_state( $id );
			$style = $d === $today ? ' style="font-weight:700"' : '';
			echo '<tr' . $style . '><td>' . esc_html( wp_date( 'D M j', vsu_ts( $d ) ) ) . ( $d === $today ? ' (' . esc_html__( 'today', 'volunteer-signup' ) . ')' : '' ) . '</td>'
				. '<td><a href="' . esc_url( vsu_roster_url( $id ) ) . '">' . esc_html( get_the_title( $id ) ) . '</a></td>'
				. '<td>' . (int) $taken . ' / ' . (int) $spots . '</td>'
				. '<td class="vsu-hide-sm"><span class="vsu-state vsu-state-' . esc_attr( $st['state'] ) . '">' . esc_html( $st['label'] ) . '</span></td></tr>';
		}
		echo '</tbody></table>';
	}
	if ( current_user_can( VSU_CAP_MANAGE ) ) {
		echo '<p><a href="' . esc_url( admin_url( 'edit.php?post_type=vsu_event' ) ) . '">' . esc_html__( 'All events, including older ones →', 'volunteer-signup' ) . '</a></p>';
	}
}

/** Box at the top of the rosters list: the phone check-in address. */
function vsu_checkin_promo() {
	$url = vsu_checkin_url();
	echo '<div class="vsu-promo"><p><strong>' . esc_html__( 'Checking people in at the stand?', 'volunteer-signup' ) . '</strong> '
		. esc_html__( 'Open this on a phone or tablet and add it to the home screen. It asks the helper to sign in once, then goes straight to today\'s roster.', 'volunteer-signup' ) . '</p>'
		. '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Open phone check-in', 'volunteer-signup' ) . '</a> <code>' . esc_html( $url ) . '</code></p></div>';
}

function vsu_roster_event( $event_id ) {
	$shifts = vsu_event_shifts( $event_id );
	$loc    = vsu_event_location( $event_id );
	$now    = vsu_ts( vsu_now() );
	$manage = current_user_can( VSU_CAP_MANAGE );

	$total = 0;
	$spots = 0;
	$in    = 0;
	$data  = array();
	foreach ( $shifts as $sh ) {
		$list            = vsu_shift_signups( $sh->id );
		$data[ $sh->id ] = $list;
		$spots          += $sh->spots;
		foreach ( $list as $s ) {
			if ( 'confirmed' === $s->status ) {
				$total += vsu_signup_spots( $s );
				if ( $s->checked_in_at ) {
					$in += vsu_signup_spots( $s );
				}
			}
		}
	}

	echo '<p class="vsu-noprint"><a href="' . esc_url( admin_url( 'admin.php?page=vsu-rosters' ) ) . '">← ' . esc_html__( 'All rosters', 'volunteer-signup' ) . '</a></p>';
	echo '<div class="vsu-roster-head"><h1>' . esc_html( get_the_title( $event_id ) ) . '</h1><strong>' . esc_html( vsu_fmt_date( vsu_event_date( $event_id ) ) ) . '</strong>' . ( $loc ? '<span>' . esc_html( $loc ) . '</span>' : '' ) . '</div>';
	echo '<div class="vsu-cards">'
		. '<div class="vsu-cardx"><span class="vsu-num">' . (int) $total . ' / ' . (int) $spots . '</span>' . esc_html__( 'signed up', 'volunteer-signup' ) . '</div>'
		. '<div class="vsu-cardx"><span class="vsu-num">' . (int) $in . '</span>' . esc_html__( 'checked in', 'volunteer-signup' ) . '</div>'
		. '<div class="vsu-cardx"><span class="vsu-num">' . (int) max( 0, $spots - $total ) . '</span>' . esc_html__( 'open spots', 'volunteer-signup' ) . '</div></div>';

	echo '<div class="vsu-roster-tools">'
		. '<input type="search" id="vsu-roster-filter" placeholder="' . esc_attr__( 'Find a name…', 'volunteer-signup' ) . '">'
		. '<a class="button button-primary" href="' . esc_url( vsu_checkin_url( $event_id ) ) . '">' . esc_html__( 'Open phone check-in', 'volunteer-signup' ) . '</a>'
		. '<button type="button" class="button" onclick="window.print()">' . esc_html__( 'Print', 'volunteer-signup' ) . '</button>'
		. '<a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=vsu_roster_csv&event=' . $event_id ), 'vsu_roster_csv' ) ) . '">' . esc_html__( 'Download CSV', 'volunteer-signup' ) . '</a>';
	if ( $manage ) {
		echo '<a class="button" href="' . esc_url( get_edit_post_link( $event_id ) ) . '">' . esc_html__( 'Edit event and shifts', 'volunteer-signup' ) . '</a>';
	}
	if ( $shifts ) {
		echo '<a class="button" href="#vsu-add">' . esc_html__( '+ Add a volunteer', 'volunteer-signup' ) . '</a>';
	}
	echo '</div>';

	if ( ! $shifts ) {
		echo '<p>' . esc_html__( 'This event has no shifts yet.', 'volunteer-signup' ) . '</p>';
	}

	foreach ( $shifts as $sh ) {
		$ended = vsu_ts( $sh->end_at ) < $now;
		echo '<div class="vsu-shift-block" id="vsu-shift-' . (int) $sh->id . '">';
		echo '<h3>' . esc_html( $sh->name ) . ' <span style="font-weight:normal">' . esc_html( vsu_fmt_span( $sh->start_at, $sh->end_at ) ) . '</span></h3>';
		/* translators: 1: taken, 2: spots, 3: hours */
		echo '<p class="vsu-meta">' . esc_html( sprintf( __( '%1$d of %2$d spots filled · %3$s hours', 'volunteer-signup' ), min( $sh->taken, $sh->spots ), $sh->spots, vsu_fmt_hours( vsu_shift_length( $sh ) ) ) ) . '</p>';

		$list = $data[ $sh->id ];
		if ( $list ) {
			echo '<table class="vsu-roster"><thead><tr><th>' . esc_html__( 'Name', 'volunteer-signup' ) . '</th><th class="vsu-hide-sm">' . esc_html__( 'Contact', 'volunteer-signup' ) . '</th><th>' . esc_html__( 'Check-in', 'volunteer-signup' ) . '</th><th class="vsu-hide-sm">' . esc_html__( 'Hours', 'volunteer-signup' ) . '</th><th class="vsu-noprint"></th></tr></thead><tbody>';
			foreach ( $list as $s ) {
				vsu_roster_row( $s, $sh, $ended, $manage );
			}
			echo '</tbody></table>';
		} else {
			echo '<p>' . esc_html__( 'Nobody yet.', 'volunteer-signup' ) . '</p>';
		}

		echo '</div>';
	}
	if ( $shifts ) {
		vsu_roster_add_form( $event_id, $shifts, $now );
	}
}

/**
 * One "Add a volunteer" form per event (0.7.2, Bob's request): name, email,
 * affiliation, spots and comment once, tick one or more shifts. "Check in" only
 * applies to shifts that have already started, so adding someone ahead of
 * time never checks them in.
 */
function vsu_roster_add_form( $event_id, $shifts, $now ) {
	$max = max( 1, (int) vsu_setting( 'max_spots' ) );
	echo '<div class="vsu-shift-block vsu-add-block vsu-noprint" id="vsu-add"><h3>' . esc_html__( 'Add a volunteer', 'volunteer-signup' ) . '</h3>'
		. '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="vsu-add-form2">';
	wp_nonce_field( 'vsu_roster', 'vsu_nonce', false );
	echo '<input type="hidden" name="action" value="vsu_roster"><input type="hidden" name="do" value="add_multi"><input type="hidden" name="event" value="' . (int) $event_id . '">';
	echo '<div class="vsu-add-fields">'
		. '<label>' . esc_html__( 'Name', 'volunteer-signup' ) . '<input type="text" name="name" required></label>'
		. '<label>' . esc_html__( 'Email', 'volunteer-signup' ) . '<input type="email" name="email" required></label>'
		. ( vsu_affiliations() ? '<label>' . esc_html__( 'Affiliation', 'volunteer-signup' ) . vsu_affiliation_select() . '</label>' : '' );
	echo '<label class="vsu-add-comment">' . esc_html__( 'Note (shows on the sign up page)', 'volunteer-signup' ) . '<input type="text" name="comment" maxlength="300"></label></div>';
	echo '<fieldset class="vsu-add-shifts"><legend>' . esc_html__( 'Shifts', 'volunteer-signup' ) . '</legend>';
	foreach ( $shifts as $sh ) {
		/* translators: %d: open spots */
		$left = $sh->left > 0 ? sprintf( _n( '%d spot open', '%d spots open', $sh->left, 'volunteer-signup' ), $sh->left ) : __( 'full', 'volunteer-signup' );
		echo '<div class="vsu-add-shift"><label><input type="checkbox" name="shifts[]" value="' . (int) $sh->id . '"' . checked( 1 === count( $shifts ), true, false ) . '> <strong>' . esc_html( $sh->name ) . '</strong> ' . esc_html( vsu_fmt_span( $sh->start_at, $sh->end_at ) ) . ' <span class="vsu-meta">(' . esc_html( $left ) . ')</span></label>';
		if ( $max > 1 ) {
			echo ' <select name="spots[' . (int) $sh->id . ']" aria-label="' . esc_attr__( 'Spots', 'volunteer-signup' ) . '">';
			for ( $n = 1; $n <= $max; $n++ ) {
				/* translators: %d: spots */
				echo '<option value="' . $n . '">' . esc_html( sprintf( _n( '%d spot', '%d spots', $n, 'volunteer-signup' ), $n ) ) . '</option>';
			}
			echo '</select>';
		}
		echo '</div>';
	}
	echo '</fieldset>';
	$started = false;
	foreach ( $shifts as $sh ) {
		$started = $started || vsu_ts( $sh->start_at ) <= $now;
	}
	echo '<p><label><input type="checkbox" name="checkin" value="1"' . checked( $started, true, false ) . '> ' . esc_html__( 'Check them in (only for ticked shifts that have already started)', 'volunteer-signup' ) . '</label></p>'
		. '<p><button class="button button-primary">' . esc_html__( 'Add volunteer', 'volunteer-signup' ) . '</button></p></form></div>';
}

function vsu_roster_hidden( $do, $signup_id, $shift ) {
	wp_nonce_field( 'vsu_roster', 'vsu_nonce', false );
	echo '<input type="hidden" name="action" value="vsu_roster"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">'
		. '<input type="hidden" name="signup" value="' . (int) $signup_id . '"><input type="hidden" name="shift" value="' . (int) $shift->id . '">';
}

function vsu_roster_row( $s, $sh, $ended, $manage ) {
	$pending = 'confirmed' !== $s->status;
	$post    = esc_url( admin_url( 'admin-post.php' ) );
	echo '<tr class="' . ( $pending ? 'vsu-pending' : '' ) . '" data-name="' . esc_attr( strtolower( $s->name . ' ' . $s->email ) ) . '">';
	$sp = vsu_signup_spots( $s );
	echo '<td><strong>' . esc_html( $s->name ) . '</strong>' . ( $sp > 1 ? ' <span class="vsu-x">(' . esc_html( sprintf( /* translators: %d: spots */ __( '%d spots', 'volunteer-signup' ), $sp ) ) . ')</span>' : '' ) . ( $pending ? ' <em>(' . esc_html__( 'not confirmed yet', 'volunteer-signup' ) . ')</em>' : '' )
		. ( 'admin' === $s->source ? ' <span class="description">(' . esc_html__( 'added by staff', 'volunteer-signup' ) . ')</span>' : '' )
		. ( '' !== trim( (string) $s->comment ) ? '<br><span class="vsu-comment">' . esc_html( $s->comment ) . '</span>' : '' );
	if ( $manage ) { // Change spots and note (0.7.2).
		$max = max( (int) vsu_setting( 'max_spots' ), $sp, 1 );
		echo '<details class="vsu-edit vsu-noprint"><summary>' . esc_html__( 'Edit spots / note', 'volunteer-signup' ) . '</summary><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		vsu_roster_hidden( 'edit', $s->id, $sh );
		echo '<label>' . esc_html__( 'Spots', 'volunteer-signup' ) . ' <select name="spots">';
		for ( $n = 1; $n <= $max; $n++ ) {
			echo '<option value="' . $n . '"' . selected( $sp, $n, false ) . '>' . $n . '</option>';
		}
		echo '</select></label> <label>' . esc_html__( 'Note', 'volunteer-signup' ) . ' <input type="text" name="comment" maxlength="300" value="' . esc_attr( $s->comment ) . '"></label> <button class="button button-small">' . esc_html__( 'Save', 'volunteer-signup' ) . '</button></form></details>';
	}
	echo '</td>';
	echo '<td class="vsu-hide-sm"><a href="mailto:' . esc_attr( $s->email ) . '">' . esc_html( $s->email ) . '</a>' . ( '' !== (string) $s->affiliation ? '<br><span class="vsu-aff">' . esc_html( $s->affiliation ) . '</span>' : '' ) . '</td>';

	echo '<td>';
	if ( $pending ) {
		echo '—';
	} elseif ( $s->checked_in_at ) {
		$by = $s->checked_in_by ? get_userdata( $s->checked_in_by ) : null;
		echo '<span class="vsu-in">✓ ' . esc_html( wp_date( 'g:i A', vsu_ts( $s->checked_in_at ) ) ) . '</span>';
		if ( substr( $s->checked_in_at, 0, 10 ) !== substr( $sh->start_at, 0, 10 ) ) {
			echo ' <span class="description">' . esc_html( wp_date( 'M j', vsu_ts( $s->checked_in_at ) ) ) . '</span>';
		}
		if ( $by ) {
			/* translators: %s: user */
			echo '<br><span class="description">' . esc_html( sprintf( __( 'by %s', 'volunteer-signup' ), $by->display_name ) ) . '</span>';
		}
		echo ' <form method="post" action="' . $post . '" class="vsu-noprint">';
		vsu_roster_hidden( 'undo', $s->id, $sh );
		echo '<button class="button-link">' . esc_html__( 'Undo', 'volunteer-signup' ) . '</button></form>';
	} else {
		echo '<form method="post" action="' . $post . '">';
		vsu_roster_hidden( 'checkin', $s->id, $sh );
		echo '<button class="button button-primary vsu-checkin">' . esc_html__( 'Check in', 'volunteer-signup' ) . '</button></form>';
		if ( $ended && ! vsu_event_called_off( $sh->event_id ) ) {
			echo ' <span class="vsu-noshow">' . esc_html__( 'No-show', 'volunteer-signup' ) . '</span>';
		}
	}
	echo '</td>';

	echo '<td class="vsu-hide-sm">';
	if ( ! $pending && $s->checked_in_at ) {
		$h = vsu_signup_hours( $s, $sh );
		if ( $manage ) {
			echo '<form method="post" action="' . $post . '">';
			vsu_roster_hidden( 'hours', $s->id, $sh );
			echo '<input type="number" step="0.25" min="0" max="24" name="hours" class="vsu-hours-input" value="' . esc_attr( vsu_fmt_hours( $h ) ) . '"> <button class="button-link">' . esc_html__( 'Save', 'volunteer-signup' ) . '</button></form>';
		} else {
			echo esc_html( vsu_fmt_hours( $h ) );
		}
	}
	echo '</td>';

	echo '<td class="vsu-noprint">';
	if ( $pending && $manage ) {
		echo '<form method="post" action="' . $post . '">';
		vsu_roster_hidden( 'confirm', $s->id, $sh );
		echo '<button class="button-link">' . esc_html__( 'Confirm', 'volunteer-signup' ) . '</button></form> ';
	}
	if ( $manage ) {
		echo '<form method="post" action="' . $post . '">';
		vsu_roster_hidden( 'cancel', $s->id, $sh );
		echo '<button class="button-link" style="color:#b32d2e" data-vsu-confirm="' . esc_attr( sprintf( /* translators: %s: name */ __( 'Remove %s from this shift? They won\'t be emailed.', 'volunteer-signup' ), $s->name ) ) . '">' . esc_html__( 'Remove', 'volunteer-signup' ) . '</button></form>';
	}
	echo '</td></tr>';
}

add_action( 'admin_post_vsu_roster', 'vsu_roster_action' );
function vsu_roster_action() {
	global $wpdb;
	if ( ! current_user_can( VSU_CAP_CHECKIN ) || ! check_admin_referer( 'vsu_roster', 'vsu_nonce' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$do     = sanitize_key( wp_unslash( $_POST['do'] ?? '' ) );
	if ( 'add_multi' === $do ) {
		vsu_roster_add_multi(); // Exits.
	}
	$shift  = vsu_get_shift( absint( $_POST['shift'] ?? 0 ) );
	$signup = vsu_get_signup( absint( $_POST['signup'] ?? 0 ) );
	if ( ! $shift ) {
		wp_die( esc_html__( 'Shift not found.', 'volunteer-signup' ) );
	}
	$back   = vsu_roster_url( $shift->event_id, $shift->id );
	$manage = current_user_can( VSU_CAP_MANAGE );
	if ( 'add' !== $do && ( ! $signup || (int) $signup->shift_id !== $shift->id ) ) {
		vsu_admin_back( $back, '!' . __( 'That sign up was not found. Someone may have changed it; the roster is refreshed.', 'volunteer-signup' ) );
	}

	switch ( $do ) {
		case 'checkin':
			if ( 'confirmed' === $signup->status && ! $signup->checked_in_at ) {
				vsu_check_in( $signup->id, get_current_user_id() );
			}
			break;
		case 'undo':
			vsu_undo_check_in( $signup->id );
			break;
		case 'hours':
			if ( $manage ) {
				$h = (float) ( $_POST['hours'] ?? 0 );
				$h = max( 0, min( 24, $h ) );
				// Same as the shift length = no override.
				if ( abs( $h - vsu_shift_length( $shift ) * vsu_signup_spots( $signup ) ) < 0.001 ) {
					$wpdb->query( $wpdb->prepare( 'UPDATE ' . vsu_table( 'signups' ) . ' SET hours = NULL WHERE id = %d', $signup->id ) );
				} else {
					$wpdb->update( vsu_table( 'signups' ), array( 'hours' => $h ), array( 'id' => $signup->id ), array( '%f' ), array( '%d' ) );
				}
			}
			break;
		case 'confirm':
			if ( $manage ) {
				$wpdb->update( vsu_table( 'signups' ), array( 'status' => 'confirmed', 'confirmed_at' => vsu_now(), 'reminded' => vsu_reminders_already_due( $shift, vsu_now() ) ), array( 'id' => $signup->id ) );
			}
			break;
		case 'edit':
			if ( $manage ) {
				$sp = max( 1, min( 50, absint( $_POST['spots'] ?? 1 ) ) );
				$wpdb->update( vsu_table( 'signups' ), array( 'spots' => $sp, 'comment' => mb_substr( sanitize_text_field( wp_unslash( $_POST['comment'] ?? '' ) ), 0, 300 ) ), array( 'id' => $signup->id ) );
				/* translators: %s: name */
				$v = vsu_get_volunteer( $signup->volunteer_id );
				vsu_admin_back( $back, sprintf( __( 'Saved %s.', 'volunteer-signup' ), $v ? $v->name : '' ) );
			}
			break;
		case 'cancel':
			if ( $manage ) {
				vsu_cancel_signup( $signup->id );
			}
			break;
		case 'add':
			$name  = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
			$email = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
			if ( '' === $name || ! is_email( $email ) ) {
				vsu_admin_back( $back, '!' . __( 'Enter a name and a valid email.', 'volunteer-signup' ) );
			}
			vsu_add_walkin( $shift, $name, $email, '', ! empty( $_POST['checkin'] ), 1, '', vsu_clean_affiliation( wp_unslash( $_POST['affiliation'] ?? '' ) ) );
			/* translators: %s: name */
			vsu_admin_back( $back, sprintf( __( 'Added %s.', 'volunteer-signup' ), $name ) );
	}
	vsu_admin_back( $back );
}

/** "Add a volunteer" for one or more shifts of an event. Exits. */
function vsu_roster_add_multi() {
	$event_id = absint( $_POST['event'] ?? 0 );
	$back     = vsu_roster_url( $event_id ) . '#vsu-add';
	$name     = sanitize_text_field( wp_unslash( $_POST['name'] ?? '' ) );
	$email    = sanitize_email( wp_unslash( $_POST['email'] ?? '' ) );
	$affil    = vsu_clean_affiliation( wp_unslash( $_POST['affiliation'] ?? '' ) );
	$counts   = (array) ( $_POST['spots'] ?? array() );
	$max      = max( 1, (int) vsu_setting( 'max_spots' ) );
	$comment  = mb_substr( sanitize_text_field( wp_unslash( $_POST['comment'] ?? '' ) ), 0, 300 );
	$checkin  = ! empty( $_POST['checkin'] );
	$ids      = array_unique( array_filter( array_map( 'absint', (array) ( $_POST['shifts'] ?? array() ) ) ) );
	if ( '' === $name || ! is_email( $email ) ) {
		vsu_admin_back( $back, '!' . __( 'Enter a name and a valid email.', 'volunteer-signup' ) );
	}
	if ( '' === $affil && vsu_affiliations() ) {
		vsu_admin_back( $back, '!' . __( 'Choose an affiliation.', 'volunteer-signup' ) );
	}
	if ( ! $ids ) {
		vsu_admin_back( $back, '!' . __( 'Tick at least one shift.', 'volunteer-signup' ) );
	}
	$now   = vsu_ts( vsu_now() );
	$added = array();
	foreach ( $ids as $id ) {
		$sh = vsu_get_shift( $id );
		if ( ! $sh || (int) $sh->event_id !== $event_id ) {
			continue;
		}
		$spots = max( 1, min( $max, absint( $counts[ $id ] ?? 1 ) ) );
		$s     = vsu_add_walkin( $sh, $name, $email, '', $checkin && vsu_ts( $sh->start_at ) <= $now, $spots, $comment, $affil );
		if ( ! is_wp_error( $s ) ) {
			$added[] = $sh->name;
		}
	}
	/* translators: 1: name, 2: shift names */
	vsu_admin_back( vsu_roster_url( $event_id ), sprintf( __( 'Added %1$s to: %2$s.', 'volunteer-signup' ), $name, implode( ', ', $added ) ) );
}

add_action( 'admin_post_vsu_roster_csv', function () {
	if ( ! current_user_can( VSU_CAP_CHECKIN ) || ! check_admin_referer( 'vsu_roster_csv' ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$event_id = absint( $_GET['event'] ?? 0 );
	$rows     = array( array( 'Event', 'Date', 'Shift', 'Start', 'End', 'Name', 'Email', 'Affiliation', 'Spots', 'Comment', 'Status', 'Signed up', 'Checked in', 'Hours' ) );
	foreach ( vsu_event_shifts( $event_id ) as $sh ) {
		foreach ( vsu_shift_signups( $sh->id ) as $s ) {
			$rows[] = array(
				get_the_title( $event_id ),
				vsu_event_date( $event_id ),
				$sh->name,
				substr( $sh->start_at, 11, 5 ),
				substr( $sh->end_at, 11, 5 ),
				$s->name,
				$s->email,
				$s->affiliation,
				vsu_signup_spots( $s ),
				$s->comment,
				$s->status,
				(string) $s->created_at,
				(string) $s->checked_in_at,
				$s->checked_in_at ? vsu_fmt_hours( vsu_signup_hours( $s, $sh ) ) : '',
			);
		}
	}
	vsu_send_csv( sanitize_file_name( 'roster-' . vsu_event_date( $event_id ) . '-' . get_post_field( 'post_name', $event_id ) . '.csv' ), $rows );
} );

/** Download a CSV and exit. Cells starting with = + - @ are prefixed so spreadsheets don't run them. */
function vsu_send_csv( $filename, array $rows ) {
	nocache_headers();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
	$out = fopen( 'php://output', 'w' );
	fwrite( $out, "\xEF\xBB\xBF" ); // Excel: UTF-8.
	foreach ( $rows as $r ) {
		foreach ( $r as &$c ) {
			$c = (string) $c;
			if ( '' !== $c && in_array( $c[0], array( '=', '+', '-', '@' ), true ) && ! is_numeric( $c ) ) {
				$c = "'" . $c;
			}
		}
		unset( $c );
		fputcsv( $out, $r );
	}
	fclose( $out );
	exit;
}
