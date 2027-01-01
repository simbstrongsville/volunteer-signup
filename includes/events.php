<?php
/**
 * Event post type (vsu_event) and signup groups (vsu_group).
 *
 * An event is one date: title, description (post content, shown on the
 * signup page and in emails), and meta:
 *   _vsu_date          'Y-m-d'
 *   _vsu_location      free text
 *   _vsu_release_mode  auto (default) | now | hold
 *   _vsu_called_off    set while the event is called off: the release mode to put back
 *   _vsu_released_at   local datetime the signups went public; '' = not yet
 * Shifts are rows in the vsu_shifts table (see data.php).
 *
 * Groups let one shortcode show only, say, concessions events:
 * [volunteer_signups group="concessions"].
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', 'vsu_register_types' );
function vsu_register_types() {
	$caps = array();
	foreach ( array( 'edit_post', 'read_post', 'delete_post', 'edit_posts', 'edit_others_posts', 'publish_posts', 'read_private_posts', 'delete_posts', 'delete_private_posts', 'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'edit_published_posts', 'create_posts' ) as $c ) {
		$caps[ $c ] = VSU_CAP_MANAGE;
	}
	// Meta caps are mapped by WordPress when map_meta_cap is on.
	unset( $caps['edit_post'], $caps['read_post'], $caps['delete_post'] );

	register_post_type(
		'vsu_event',
		array(
			'labels'          => array(
				'name'               => __( 'Volunteer events', 'volunteer-signup' ),
				'singular_name'      => __( 'Volunteer event', 'volunteer-signup' ),
				'menu_name'          => __( 'Events', 'volunteer-signup' ),
				'all_items'          => __( 'Events', 'volunteer-signup' ),
				'add_new'            => __( 'Add event', 'volunteer-signup' ),
				'add_new_item'       => __( 'Add volunteer event', 'volunteer-signup' ),
				'edit_item'          => __( 'Edit volunteer event', 'volunteer-signup' ),
				'new_item'           => __( 'New volunteer event', 'volunteer-signup' ),
				'search_items'       => __( 'Search events', 'volunteer-signup' ),
				'not_found'          => __( 'No events yet.', 'volunteer-signup' ),
				'not_found_in_trash' => __( 'No events in the trash.', 'volunteer-signup' ),
			),
			'public'          => false,
			'show_ui'         => true,
			'show_in_menu'    => 'vsu-rosters',
			'show_in_rest'    => false,
			'supports'        => array( 'title', 'editor' ),
			'capability_type' => 'vsu_event',
			'capabilities'    => $caps,
			'map_meta_cap'    => true,
			'rewrite'         => false,
			'query_var'       => false,
		)
	);

	register_taxonomy(
		'vsu_group',
		'vsu_event',
		array(
			'labels'            => array(
				'name'          => __( 'Sign up groups', 'volunteer-signup' ),
				'singular_name' => __( 'Sign up group', 'volunteer-signup' ),
				'menu_name'     => __( 'Sign up groups', 'volunteer-signup' ),
				'add_new_item'  => __( 'Add sign up group', 'volunteer-signup' ),
				'edit_item'     => __( 'Edit sign up group', 'volunteer-signup' ),
				'search_items'  => __( 'Search groups', 'volunteer-signup' ),
				'not_found'     => __( 'No groups yet.', 'volunteer-signup' ),
			),
			'description'       => __( 'Use groups to show different events on different pages, e.g. Concessions on the concessions page.', 'volunteer-signup' ),
			'public'            => false,
			'show_ui'           => true,
			'show_in_menu'      => false,
			'show_admin_column' => true,
			'hierarchical'      => true,
			'rewrite'           => false,
			'capabilities'      => array(
				'manage_terms' => VSU_CAP_MANAGE,
				'edit_terms'   => VSU_CAP_MANAGE,
				'delete_terms' => VSU_CAP_MANAGE,
				'assign_terms' => VSU_CAP_MANAGE,
			),
		)
	);
}

function vsu_event_date( $event_id ) {
	return (string) get_post_meta( $event_id, '_vsu_date', true );
}

function vsu_event_location( $event_id ) {
	return (string) get_post_meta( $event_id, '_vsu_location', true );
}

function vsu_event_release_mode( $event_id ) {
	$m = (string) get_post_meta( $event_id, '_vsu_release_mode', true );
	return in_array( $m, array( 'auto', 'now', 'hold' ), true ) ? $m : 'auto';
}

function vsu_event_released_at( $event_id ) {
	return (string) get_post_meta( $event_id, '_vsu_released_at', true );
}

/** Today's local date 'Y-m-d'. */
function vsu_today() {
	return substr( vsu_now(), 0, 10 );
}

/**
 * Is the event's signup list public right now? Published, released, not on
 * hold and not over.
 */
function vsu_event_is_visible( $event_id ) {
	return 'publish' === get_post_status( $event_id )
		&& 'hold' !== vsu_event_release_mode( $event_id )
		&& '' !== vsu_event_released_at( $event_id )
		&& vsu_event_date( $event_id ) >= vsu_today();
}

/**
 * Plain-language state for admin screens:
 * draft | past | held | live | scheduled (with the date it will show) | waiting.
 *
 * @return array { state, label }
 */
function vsu_event_state( $event_id ) {
	$date = vsu_event_date( $event_id );
	if ( 'publish' !== get_post_status( $event_id ) ) {
		return array( 'state' => 'draft', 'label' => __( 'Not published', 'volunteer-signup' ) );
	}
	if ( ! $date ) {
		return array( 'state' => 'draft', 'label' => __( 'No date set', 'volunteer-signup' ) );
	}
	if ( vsu_event_called_off( $event_id ) ) {
		return array( 'state' => 'held', 'label' => __( 'Called off (not shown)', 'volunteer-signup' ) );
	}
	if ( $date < vsu_today() ) {
		return array( 'state' => 'past', 'label' => __( 'Over', 'volunteer-signup' ) );
	}
	if ( 'hold' === vsu_event_release_mode( $event_id ) ) {
		return array( 'state' => 'held', 'label' => __( 'Held back (not shown)', 'volunteer-signup' ) );
	}
	if ( vsu_event_released_at( $event_id ) ) {
		return array( 'state' => 'live', 'label' => __( 'Showing on the sign up page', 'volunteer-signup' ) );
	}
	$when = vsu_release_date_for( $date );
	if ( $when ) {
		/* translators: %s: date */
		return array( 'state' => 'scheduled', 'label' => sprintf( __( 'Shows on %s', 'volunteer-signup' ), wp_date( 'M j, g:i A', vsu_ts( $when ) ) ) );
	}
	return array( 'state' => 'waiting', 'label' => __( 'Waiting (automatic release is off)', 'volunteer-signup' ) );
}

/**
 * Visible events, soonest first.
 *
 * @param string $group Group slug(s), comma separated; '' = all.
 * @return int[]
 */
function vsu_visible_events( $group = '' ) {
	$args = array(
		'post_type'      => 'vsu_event',
		'post_status'    => 'publish',
		'posts_per_page' => 200,
		'fields'         => 'ids',
		'meta_key'       => '_vsu_date',
		'orderby'        => 'meta_value',
		'order'          => 'ASC',
		'meta_query'     => array(
			array( 'key' => '_vsu_date', 'value' => vsu_today(), 'compare' => '>=' ),
			array( 'key' => '_vsu_released_at', 'value' => '', 'compare' => '!=' ),
		),
		'no_found_rows'  => true,
	);
	$group = trim( (string) $group );
	if ( '' !== $group ) {
		$args['tax_query'] = array(
			array(
				'taxonomy' => 'vsu_group',
				'field'    => 'slug',
				'terms'    => array_map( 'sanitize_title', explode( ',', $group ) ),
			),
		);
	}
	$ids = get_posts( $args );
	return array_values( array_filter( $ids, 'vsu_event_is_visible' ) );
}
