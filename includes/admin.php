<?php
/**
 * wp-admin menu "Volunteers":
 *   Rosters & check-in   (vsu_checkin)  admin-roster.php
 *   Events / Add event   (vsu_manage)   the vsu_event post type, admin-event.php
 *   Signup groups        (vsu_manage)   the vsu_group taxonomy
 *   Volunteer hours      (vsu_manage)   admin-volunteers.php
 *   Email blast          (vsu_manage)   admin-blast.php
 *   Settings             (vsu_manage)   admin-settings.php
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'vsu_admin_menu' );
function vsu_admin_menu() {
	add_menu_page( __( 'Volunteers', 'volunteer-signup' ), __( 'Volunteers', 'volunteer-signup' ), VSU_CAP_CHECKIN, 'vsu-rosters', 'vsu_roster_page', 'dashicons-groups', 26 );
	add_submenu_page( 'vsu-rosters', __( 'Rosters & check-in', 'volunteer-signup' ), __( 'Rosters & check-in', 'volunteer-signup' ), VSU_CAP_CHECKIN, 'vsu-rosters', 'vsu_roster_page' );
	add_submenu_page( 'vsu-rosters', __( 'Phone check-in', 'volunteer-signup' ), __( 'Phone check-in ↗', 'volunteer-signup' ), VSU_CAP_CHECKIN, vsu_checkin_url() );
	// The post type adds "Events" itself (show_in_menu = vsu-rosters).
	add_submenu_page( 'vsu-rosters', __( 'Add event', 'volunteer-signup' ), __( 'Add event', 'volunteer-signup' ), VSU_CAP_MANAGE, 'post-new.php?post_type=vsu_event' );
	add_submenu_page( 'vsu-rosters', __( 'Sign up groups', 'volunteer-signup' ), __( 'Sign up groups', 'volunteer-signup' ), VSU_CAP_MANAGE, 'edit-tags.php?taxonomy=vsu_group&post_type=vsu_event' );
	add_submenu_page( 'vsu-rosters', __( 'Volunteer hours', 'volunteer-signup' ), __( 'Volunteer hours', 'volunteer-signup' ), VSU_CAP_MANAGE, 'vsu-volunteers', 'vsu_volunteers_page' );
	add_submenu_page( 'vsu-rosters', __( 'Email blast', 'volunteer-signup' ), __( 'Email blast', 'volunteer-signup' ), VSU_CAP_MANAGE, 'vsu-blast', 'vsu_blast_page' );
	add_submenu_page( 'vsu-rosters', __( 'Volunteer settings', 'volunteer-signup' ), __( 'Settings', 'volunteer-signup' ), VSU_CAP_MANAGE, 'vsu-settings', 'vsu_settings_page' );
}

// Keep "Volunteers" open on the groups screen.
add_filter( 'parent_file', function ( $parent ) {
	$screen = get_current_screen();
	if ( $screen && 'vsu_group' === $screen->taxonomy ) {
		return 'vsu-rosters';
	}
	return $parent;
} );
add_filter( 'submenu_file', function ( $file ) {
	$screen = get_current_screen();
	if ( $screen && 'vsu_group' === $screen->taxonomy ) {
		return 'edit-tags.php?taxonomy=vsu_group&post_type=vsu_event';
	}
	return $file;
} );

add_action( 'admin_enqueue_scripts', function ( $hook ) {
	$screen = get_current_screen();
	$ours   = ( $screen && 'vsu_event' === $screen->post_type ) || false !== strpos( (string) $hook, 'vsu-' );
	if ( $ours ) {
		wp_enqueue_style( 'vsu-admin', VSU_URL . 'assets/admin.css', array(), VSU_VERSION );
		wp_enqueue_script( 'vsu-admin', VSU_URL . 'assets/admin.js', array(), VSU_VERSION, true );
	}
} );

/** Redirect back to an admin page with a notice code. */
function vsu_admin_back( $url, $notice = '' ) {
	if ( $notice ) {
		$url = add_query_arg( 'vsu_notice', rawurlencode( $notice ), $url );
	}
	wp_safe_redirect( $url );
	exit;
}

/** Show ?vsu_notice=... once. */
add_action( 'admin_notices', function () {
	if ( empty( $_GET['vsu_notice'] ) ) {
		return;
	}
	$text = sanitize_text_field( wp_unslash( $_GET['vsu_notice'] ) );
	$type = 0 === strpos( $text, '!' ) ? 'error' : 'success';
	echo '<div class="notice notice-' . esc_attr( $type ) . ' is-dismissible"><p>' . esc_html( ltrim( $text, '!' ) ) . '</p></div>';
} );

/** Warn when automatic release is on but has no date. */
add_action( 'admin_notices', function () {
	$screen = get_current_screen();
	if ( ! $screen || ! current_user_can( VSU_CAP_MANAGE ) || ( 'vsu_event' !== $screen->post_type && false === strpos( $screen->id, 'vsu-' ) ) ) {
		return;
	}
	if ( vsu_setting( 'auto_release' ) && ! vsu_setting( 'next_release' ) ) {
		echo '<div class="notice notice-warning"><p>' . wp_kses_post(
			sprintf(
				/* translators: %s: settings link */
				__( 'Automatic release is on, but no release date is set, so new events won\'t show on the sign up page. Set "Next release" in <a href="%s">Volunteer settings</a>.', 'volunteer-signup' ),
				esc_url( admin_url( 'admin.php?page=vsu-settings' ) )
			)
		) . '</p></div>';
	}
} );

/* ---------- Events list ---------- */

add_filter( 'manage_vsu_event_posts_columns', function ( $cols ) {
	$new = array();
	foreach ( $cols as $k => $v ) {
		if ( 'date' === $k ) {
			continue;
		}
		$new[ $k ] = $v;
		if ( 'title' === $k ) {
			$new['vsu_date']    = __( 'Event date', 'volunteer-signup' );
			$new['vsu_filled']  = __( 'Filled', 'volunteer-signup' );
			$new['vsu_release'] = __( 'Sign up page', 'volunteer-signup' );
		}
	}
	return $new;
} );

add_action( 'manage_vsu_event_posts_custom_column', function ( $col, $id ) {
	if ( 'vsu_date' === $col ) {
		$d = vsu_event_date( $id );
		echo $d ? esc_html( wp_date( 'D M j, Y', vsu_ts( $d ) ) ) : '—';
	} elseif ( 'vsu_filled' === $col ) {
		$taken = 0;
		$spots = 0;
		$shifts = vsu_event_shifts( $id );
		foreach ( $shifts as $sh ) {
			$taken += min( $sh->taken, $sh->spots );
			$spots += $sh->spots;
		}
		/* translators: 1: taken, 2: spots, 3: shifts */
		echo esc_html( sprintf( __( '%1$d / %2$d in %3$d shifts', 'volunteer-signup' ), $taken, $spots, count( $shifts ) ) );
		echo '<br><a href="' . esc_url( admin_url( 'admin.php?page=vsu-rosters&event=' . (int) $id ) ) . '">' . esc_html__( 'Roster', 'volunteer-signup' ) . '</a>';
	} elseif ( 'vsu_release' === $col ) {
		$st = vsu_event_state( $id );
		echo '<span class="vsu-state vsu-state-' . esc_attr( $st['state'] ) . '">' . esc_html( $st['label'] ) . '</span>';
	}
}, 10, 2 );

add_filter( 'manage_edit-vsu_event_sortable_columns', function ( $cols ) {
	$cols['vsu_date'] = 'vsu_date';
	return $cols;
} );

// Upcoming first by event date unless the user sorts otherwise.
add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'vsu_event' !== $q->get( 'post_type' ) ) {
		return;
	}
	$orderby = $q->get( 'orderby' );
	if ( ! $orderby || 'vsu_date' === $orderby ) {
		$q->set( 'meta_key', '_vsu_date' );
		$q->set( 'orderby', 'meta_value' );
		if ( ! $q->get( 'order' ) || ! isset( $_GET['order'] ) ) {
			$q->set( 'order', 'ASC' );
		}
	}
} );

/* ---------- Duplicate an event (same shifts, new date) ---------- */

add_filter( 'post_row_actions', function ( $actions, $post ) {
	if ( 'vsu_event' === $post->post_type && current_user_can( VSU_CAP_MANAGE ) ) {
		$url                     = wp_nonce_url( admin_url( 'admin-post.php?action=vsu_duplicate&event=' . $post->ID ), 'vsu_duplicate_' . $post->ID );
		$actions['vsu_dup']      = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Copy with shifts', 'volunteer-signup' ) . '</a>';
		$actions['vsu_roster']   = '<a href="' . esc_url( admin_url( 'admin.php?page=vsu-rosters&event=' . $post->ID ) ) . '">' . esc_html__( 'Roster', 'volunteer-signup' ) . '</a>';
	}
	return $actions;
}, 10, 2 );

add_action( 'admin_post_vsu_duplicate', function () {
	$id = absint( $_GET['event'] ?? 0 );
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! check_admin_referer( 'vsu_duplicate_' . $id ) ) {
		wp_die( esc_html__( 'Not allowed.', 'volunteer-signup' ) );
	}
	$new = vsu_duplicate_event( $id );
	vsu_admin_back( admin_url( 'post.php?action=edit&post=' . $new ), __( 'Copied. Set the new date and publish.', 'volunteer-signup' ) );
} );

/** Copy an event and its shifts as a draft with no date. Returns the new id. */
function vsu_duplicate_event( $id ) {
	global $wpdb;
	$src = get_post( $id );
	$new = wp_insert_post(
		array(
			'post_type'    => 'vsu_event',
			'post_status'  => 'draft',
			'post_title'   => $src->post_title,
			'post_content' => $src->post_content,
		)
	);
	update_post_meta( $new, '_vsu_location', vsu_event_location( $id ) );
	update_post_meta( $new, '_vsu_release_mode', vsu_event_release_mode( $id ) );
	wp_set_object_terms( $new, wp_get_object_terms( $id, 'vsu_group', array( 'fields' => 'ids' ) ), 'vsu_group' );
	foreach ( vsu_event_shifts( $id ) as $sh ) {
		$wpdb->insert(
			vsu_table( 'shifts' ),
			array(
				'event_id'    => $new,
				'name'        => $sh->name,
				'description' => $sh->description,
				'start_at'    => $sh->start_at, // Re-dated when the copy is saved with its date.
				'end_at'      => $sh->end_at,
				'spots'       => $sh->spots,
				'sort'        => $sh->sort,
			)
		);
	}
	return $new;
}

// Deleting an event keeps its shifts and signups, so volunteers' hours
// history stays complete; the history shows "(deleted event)".
