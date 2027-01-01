<?php
/**
 * Event edit screen: "When and where" box (date, location, release) and the
 * "Shifts" box (name, start, end, spots, description; add, remove, reorder).
 *
 * Shift times are entered as times of day; start_at / end_at are stored as
 * full local datetimes on the event's date (an end time at or before the
 * start means the shift runs past midnight). Changing the event date moves
 * every shift. A shift with confirmed volunteers can't be deleted; cancel
 * them on the roster first.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'add_meta_boxes_vsu_event', function () {
	add_meta_box( 'vsu_event_details', __( 'When and where', 'volunteer-signup' ), 'vsu_event_details_box', 'vsu_event', 'normal', 'high' );
	add_meta_box( 'vsu_event_shifts', __( 'Shifts', 'volunteer-signup' ), 'vsu_event_shifts_box', 'vsu_event', 'normal', 'high' );
	add_meta_box( 'vsu_event_release', __( 'Sign up page', 'volunteer-signup' ), 'vsu_event_release_box', 'vsu_event', 'side', 'high' );
} );

// The description editor is optional; say what it's for.
add_action( 'edit_form_after_title', function ( $post ) {
	if ( 'vsu_event' === $post->post_type ) {
		echo '<p class="description" style="margin:12px 0 4px">' . esc_html__( 'Description (optional): shown above the shifts on the sign up page and in the confirmation and reminder emails. Good for where to park, what to wear, who to ask for.', 'volunteer-signup' ) . '</p>';
	}
} );

function vsu_event_details_box( $post ) {
	wp_nonce_field( 'vsu_save_event', 'vsu_event_nonce' );
	$date = vsu_event_date( $post->ID );
	echo '<table class="form-table" role="presentation"><tr><th><label for="vsu_date">' . esc_html__( 'Date', 'volunteer-signup' ) . '</label></th><td>'
		. '<input type="date" id="vsu_date" name="vsu_date" value="' . esc_attr( $date ) . '" required></td></tr>'
		. '<tr><th><label for="vsu_location">' . esc_html__( 'Location', 'volunteer-signup' ) . '</label></th><td>'
		. '<input type="text" class="regular-text" id="vsu_location" name="vsu_location" value="' . esc_attr( vsu_event_location( $post->ID ) ) . '" placeholder="' . esc_attr__( 'e.g. Pat Catan Stadium concession stand', 'volunteer-signup' ) . '"></td></tr></table>';
}

function vsu_event_release_box( $post ) {
	$mode = vsu_event_release_mode( $post->ID );
	$opts = array(
		'auto' => __( 'Automatic: show with the regular release', 'volunteer-signup' ),
		'now'  => __( 'Show now (as soon as it\'s published)', 'volunteer-signup' ),
		'hold' => __( 'Hold back: don\'t show yet', 'volunteer-signup' ),
	);
	foreach ( $opts as $k => $label ) {
		echo '<p><label><input type="radio" name="vsu_release_mode" value="' . esc_attr( $k ) . '"' . checked( $mode, $k, false ) . '> ' . esc_html( $label ) . '</label></p>';
	}
	if ( 'auto-draft' !== $post->post_status ) {
		$st = vsu_event_state( $post->ID );
		echo '<p><strong>' . esc_html__( 'Now:', 'volunteer-signup' ) . '</strong> <span class="vsu-state vsu-state-' . esc_attr( $st['state'] ) . '">' . esc_html( $st['label'] ) . '</span></p>';
		if ( vsu_event_released_at( $post->ID ) ) {
			echo '<p><label><input type="checkbox" name="vsu_unrelease" value="1"> ' . esc_html__( 'Take it off the sign up page again (it will show at the next release)', 'volunteer-signup' ) . '</label></p>';
		}
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=vsu-rosters&event=' . (int) $post->ID ) ) . '">' . esc_html__( 'Open roster', 'volunteer-signup' ) . '</a></p>';
	}
	echo '<p class="description">' . esc_html__( 'Use a sign up group (below) to choose which volunteer page the event shows on.', 'volunteer-signup' ) . '</p>';
}

function vsu_event_shifts_box( $post ) {
	$shifts = vsu_event_shifts( $post->ID );
	echo '<p class="description">' . esc_html__( 'Each shift shows on the sign up page with its own Sign up button. If the end time is earlier than the start, the shift ends the next day.', 'volunteer-signup' ) . '</p>';
	echo '<div id="vsu-shift-rows">';
	$i = 0;
	foreach ( $shifts as $sh ) {
		vsu_shift_row( $i++, $sh );
	}
	if ( ! $shifts ) {
		vsu_shift_row( $i++, null );
	}
	echo '</div>';
	echo '<p><button type="button" class="button" id="vsu-add-shift">' . esc_html__( '+ Add a shift', 'volunteer-signup' ) . '</button></p>';
	echo '<script type="text/html" id="vsu-shift-template">';
	vsu_shift_row( '__i__', null );
	echo '</script>';
	echo '<input type="hidden" id="vsu-shift-next" value="' . (int) $i . '">';
}

function vsu_shift_row( $i, $sh ) {
	$n     = 'vsu_shifts[' . $i . ']';
	$start = $sh && $sh->start_at ? substr( $sh->start_at, 11, 5 ) : '';
	$end   = $sh && $sh->end_at ? substr( $sh->end_at, 11, 5 ) : '';
	$taken = $sh ? $sh->taken : 0;
	echo '<div class="vsu-shift-row">';
	echo '<input type="hidden" name="' . esc_attr( $n ) . '[id]" value="' . ( $sh ? (int) $sh->id : 0 ) . '">';
	echo '<div class="vsu-shift-fields">';
	echo '<label class="vsu-f-name">' . esc_html__( 'Shift name', 'volunteer-signup' ) . '<input type="text" name="' . esc_attr( $n ) . '[name]" value="' . esc_attr( $sh ? $sh->name : '' ) . '" placeholder="' . esc_attr__( 'e.g. First half', 'volunteer-signup' ) . '"></label>';
	echo '<label>' . esc_html__( 'Start', 'volunteer-signup' ) . '<input type="time" name="' . esc_attr( $n ) . '[start]" value="' . esc_attr( $start ) . '"></label>';
	echo '<label>' . esc_html__( 'End', 'volunteer-signup' ) . '<input type="time" name="' . esc_attr( $n ) . '[end]" value="' . esc_attr( $end ) . '"></label>';
	echo '<label class="vsu-f-spots">' . esc_html__( 'Spots', 'volunteer-signup' ) . '<input type="number" min="1" max="999" name="' . esc_attr( $n ) . '[spots]" value="' . esc_attr( $sh ? $sh->spots : 4 ) . '"></label>';
	echo '</div>';
	echo '<label class="vsu-f-desc">' . esc_html__( 'Description (optional)', 'volunteer-signup' ) . '<textarea rows="2" name="' . esc_attr( $n ) . '[desc]" placeholder="' . esc_attr__( 'e.g. Setup, grill and register. Arrive 15 minutes early.', 'volunteer-signup' ) . '">' . esc_textarea( $sh ? (string) $sh->description : '' ) . '</textarea></label>';
	echo '<div class="vsu-shift-actions">';
	if ( $sh ) {
		/* translators: %d: count */
		echo '<span class="vsu-taken">' . esc_html( sprintf( _n( '%d signed up', '%d signed up', $taken, 'volunteer-signup' ), $taken ) ) . '</span> ';
	}
	echo '<button type="button" class="button-link vsu-move" data-dir="-1" aria-label="' . esc_attr__( 'Move up', 'volunteer-signup' ) . '">↑</button> ';
	echo '<button type="button" class="button-link vsu-move" data-dir="1" aria-label="' . esc_attr__( 'Move down', 'volunteer-signup' ) . '">↓</button> ';
	echo '<label class="vsu-remove"><input type="checkbox" name="' . esc_attr( $n ) . '[remove]" value="1"> ' . esc_html__( 'Delete this shift', 'volunteer-signup' ) . '</label>';
	echo '</div></div>';
}

add_action( 'save_post_vsu_event', 'vsu_save_event', 10, 2 );
function vsu_save_event( $post_id, $post ) {
	if ( wp_is_post_revision( $post_id ) || ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) ) {
		return;
	}
	if ( isset( $_POST['vsu_event_nonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['vsu_event_nonce'] ) ), 'vsu_save_event' ) && current_user_can( 'edit_post', $post_id ) ) {
		$date = sanitize_text_field( wp_unslash( $_POST['vsu_date'] ?? '' ) );
		$date = preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '';
		update_post_meta( $post_id, '_vsu_date', $date );
		update_post_meta( $post_id, '_vsu_location', sanitize_text_field( wp_unslash( $_POST['vsu_location'] ?? '' ) ) );
		$mode = sanitize_key( wp_unslash( $_POST['vsu_release_mode'] ?? 'auto' ) );
		update_post_meta( $post_id, '_vsu_release_mode', in_array( $mode, array( 'auto', 'now', 'hold' ), true ) ? $mode : 'auto' );
		if ( 'hold' !== $mode ) {
			delete_post_meta( $post_id, '_vsu_called_off' ); // Someone put it back on by hand.
		}
		if ( ! empty( $_POST['vsu_unrelease'] ) ) {
			delete_post_meta( $post_id, '_vsu_released_at' );
		}
		$rows = isset( $_POST['vsu_shifts'] ) && is_array( $_POST['vsu_shifts'] ) ? wp_unslash( $_POST['vsu_shifts'] ) : array(); // phpcs:ignore -- sanitized per field.
		$kept = vsu_save_shift_rows( $post_id, $date, $rows );
		if ( $kept ) {
			set_transient( 'vsu_kept_' . get_current_user_id(), $kept, 60 );
		}
	}
	vsu_release_on_save( $post_id );
}

/**
 * Write the shifts box rows. Returns names of shifts that couldn't be
 * deleted because people are signed up.
 */
function vsu_save_shift_rows( $event_id, $date, array $rows ) {
	global $wpdb;
	$t     = vsu_table( 'shifts' );
	$kept  = array();
	$sort  = 0;
	$valid = array();
	foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t WHERE event_id = %d", $event_id ) ) as $id ) {
		$valid[ (int) $id ] = true;
	}
	foreach ( $rows as $row ) {
		if ( ! is_array( $row ) ) {
			continue;
		}
		$id   = absint( $row['id'] ?? 0 );
		$name = sanitize_text_field( $row['name'] ?? '' );
		if ( $id && ! isset( $valid[ $id ] ) ) {
			continue; // Not this event's shift.
		}
		if ( ! empty( $row['remove'] ) || ( ! $id && '' === $name ) ) {
			if ( $id ) {
				$people = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . vsu_table( 'signups' ) . " WHERE shift_id = %d AND status = 'confirmed'", $id ) );
				if ( $people ) {
					$kept[] = $name;
				} else {
					$wpdb->delete( $t, array( 'id' => $id ) );
					$wpdb->delete( vsu_table( 'signups' ), array( 'shift_id' => $id ) );
					continue;
				}
			} else {
				continue;
			}
		}
		$start = preg_match( '/^\d{2}:\d{2}$/', $row['start'] ?? '' ) ? $row['start'] : '00:00';
		$end   = preg_match( '/^\d{2}:\d{2}$/', $row['end'] ?? '' ) ? $row['end'] : $start;
		$day   = $date ? $date : vsu_today();
		$s_at  = $day . ' ' . $start . ':00';
		$e_at  = $day . ' ' . $end . ':00';
		if ( $e_at <= $s_at && $end !== $start ) {
			$e_at = vsu_add_days( $e_at, 1 );
		}
		$data = array(
			'event_id'    => $event_id,
			'name'        => '' === $name ? __( 'Shift', 'volunteer-signup' ) : $name,
			'description' => sanitize_textarea_field( $row['desc'] ?? '' ),
			'start_at'    => $s_at,
			'end_at'      => $e_at,
			'spots'       => max( 1, min( 999, absint( $row['spots'] ?? 1 ) ) ),
			'sort'        => $sort++,
		);
		if ( $id ) {
			$wpdb->update( $t, $data, array( 'id' => $id ) );
		} else {
			$wpdb->insert( $t, $data );
		}
	}
	return $kept;
}

add_action( 'admin_notices', function () {
	$key  = 'vsu_kept_' . get_current_user_id();
	$kept = get_transient( $key );
	if ( $kept ) {
		delete_transient( $key );
		/* translators: %s: shift names */
		echo '<div class="notice notice-warning"><p>' . esc_html( sprintf( __( 'These shifts were not deleted because volunteers are signed up: %s. Cancel those sign ups on the roster first.', 'volunteer-signup' ), implode( ', ', $kept ) ) ) . '</p></div>';
	}
} );
