<?php
/**
 * Database tables, roles and upgrade steps.
 *
 * Shifts, volunteers and signups live in their own tables (events are a
 * post type). Upgrade-only work runs off version checks on every load, not
 * on activation, because updating a plugin does not re-run activation:
 * tables when vsu_db_version != VSU_DB_VERSION, roles when
 * vsu_roles_version != VSU_VERSION.
 */

defined( 'ABSPATH' ) || exit;

/** Table names. */
function vsu_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'vsu_' . $name;
}

function vsu_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$charset = $wpdb->get_charset_collate();

	dbDelta(
		'CREATE TABLE ' . vsu_table( 'shifts' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  event_id bigint(20) unsigned NOT NULL DEFAULT 0,
  name varchar(190) NOT NULL DEFAULT '',
  description text NULL,
  start_at datetime NULL,
  end_at datetime NULL,
  spots int(11) NOT NULL DEFAULT 1,
  sort int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  KEY event_id (event_id),
  KEY start_at (start_at)
) $charset;"
	);

	dbDelta(
		'CREATE TABLE ' . vsu_table( 'volunteers' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  email varchar(190) NOT NULL DEFAULT '',
  name varchar(190) NOT NULL DEFAULT '',
  phone varchar(40) NOT NULL DEFAULT '',
  affiliation varchar(100) NOT NULL DEFAULT '',
  created_at datetime NULL,
  subscribed tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY  (id),
  UNIQUE KEY email (email)
) $charset;"
	);

	dbDelta(
		'CREATE TABLE ' . vsu_table( 'signups' ) . " (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  shift_id bigint(20) unsigned NOT NULL DEFAULT 0,
  event_id bigint(20) unsigned NOT NULL DEFAULT 0,
  volunteer_id bigint(20) unsigned NOT NULL DEFAULT 0,
  status varchar(20) NOT NULL DEFAULT 'pending',
  source varchar(20) NOT NULL DEFAULT 'web',
  created_at datetime NULL,
  confirmed_at datetime NULL,
  cancelled_at datetime NULL,
  checked_in_at datetime NULL,
  checked_in_by bigint(20) unsigned NOT NULL DEFAULT 0,
  reminded tinyint(3) unsigned NOT NULL DEFAULT 0,
  spots smallint(5) unsigned NOT NULL DEFAULT 1,
  comment varchar(500) NOT NULL DEFAULT '',
  batch varchar(24) NOT NULL DEFAULT '',
  hours decimal(6,2) NULL,
  PRIMARY KEY  (id),
  KEY shift_id (shift_id),
  KEY event_id (event_id),
  KEY volunteer_id (volunteer_id),
  KEY status (status),
  KEY batch (batch)
) $charset;"
	);

	update_option( 'vsu_db_version', VSU_DB_VERSION );
}

/**
 * Volunteer Coordinator: everything in this plugin, nothing else in wp-admin
 * beyond the dashboard. Check-in Helper: rosters and check-in only.
 * Administrators get both capabilities.
 */
function vsu_install_roles() {
	add_role( 'vsu_coordinator', __( 'Volunteer Coordinator', 'volunteer-signup' ), array( 'read' => true ) );
	add_role( 'vsu_checkin_helper', __( 'Volunteer Check-in Helper', 'volunteer-signup' ), array( 'read' => true ) );

	foreach ( array( 'administrator', 'vsu_coordinator' ) as $r ) {
		$role = get_role( $r );
		if ( $role ) {
			$role->add_cap( VSU_CAP_MANAGE );
			$role->add_cap( VSU_CAP_CHECKIN );
		}
	}
	$helper = get_role( 'vsu_checkin_helper' );
	if ( $helper ) {
		$helper->add_cap( VSU_CAP_CHECKIN );
	}
	update_option( 'vsu_roles_version', VSU_VERSION );
}

add_action( 'init', 'vsu_maybe_upgrade', 1 );
function vsu_maybe_upgrade() {
	if ( get_option( 'vsu_db_version' ) !== VSU_DB_VERSION ) {
		vsu_install_tables();
	}
	if ( get_option( 'vsu_roles_version' ) !== VSU_VERSION ) {
		vsu_install_roles();
	}
}

/** Check-in Helpers (no edit_posts) land on the phone check-in page instead of the empty dashboard. */
add_filter( 'login_redirect', function ( $to, $requested, $user ) {
	if ( $user instanceof WP_User && ! $user->has_cap( 'edit_posts' ) && ! $user->has_cap( 'cmb_edit_menu' ) && $user->has_cap( VSU_CAP_CHECKIN ) && ( ! $requested || admin_url() === $requested ) ) {
		return vsu_checkin_url();
	}
	return $to;
}, 10, 3 );

/*
 * Menu Editors (concession-menu-board role cmb_menu_editor) can use the
 * check-in page and rosters (0.6.0, Bob's request). Granted through a filter,
 * not by adding the cap to the role, because the menu board plugin re-creates
 * its role on every update. They still land on the menu board after login.
 */
add_filter( 'user_has_cap', function ( $allcaps, $caps, $args, $user ) {
	if ( empty( $allcaps[ VSU_CAP_CHECKIN ] ) && $user instanceof WP_User && in_array( 'cmb_menu_editor', (array) $user->roles, true ) ) {
		$allcaps[ VSU_CAP_CHECKIN ] = true;
	}
	return $allcaps;
}, 10, 4 );
