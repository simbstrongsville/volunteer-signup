<?php
/**
 * Plugin Name:       Volunteer Sign Up
 * Description:       Volunteer signups for events: shifts with spot limits, email-confirmed signups, reminders with cancel and swap links, scheduled release of signups, email blasts to past volunteers, rosters with check-in and hours history.
 * Version:           0.14.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * License:           GPL-2.0-or-later
 * Update URI:        https://github.com/simbstrongsville/volunteer-signup
 * Plugin URI:        https://github.com/simbstrongsville/volunteer-signup
 * Text Domain:       volunteer-signup
 */

defined( 'ABSPATH' ) || exit;

define( 'VSU_VERSION', '0.14.0' );
define( 'VSU_DB_VERSION', '4' ); // 4 = volunteers.affiliation (0.13.2)
define( 'VSU_FILE', __FILE__ );
define( 'VSU_DIR', plugin_dir_path( __FILE__ ) );
define( 'VSU_URL', plugin_dir_url( __FILE__ ) );

// Capabilities.
define( 'VSU_CAP_MANAGE', 'vsu_manage' );   // Events, shifts, blasts, settings, history.
define( 'VSU_CAP_CHECKIN', 'vsu_checkin' ); // Rosters and check-in.

require_once VSU_DIR . 'includes/install.php';
require_once VSU_DIR . 'includes/settings.php';
require_once VSU_DIR . 'includes/events.php';
require_once VSU_DIR . 'includes/data.php';
require_once VSU_DIR . 'includes/mail.php';
require_once VSU_DIR . 'includes/calendar.php';
require_once VSU_DIR . 'includes/release.php';
require_once VSU_DIR . 'includes/event-tools.php';
require_once VSU_DIR . 'includes/blast.php';
require_once VSU_DIR . 'includes/public.php';
require_once VSU_DIR . 'includes/multi.php';
require_once VSU_DIR . 'includes/checkin.php';
require_once VSU_DIR . 'includes/cron.php';
require_once VSU_DIR . 'includes/updater.php';

if ( is_admin() ) {
	require_once VSU_DIR . 'includes/admin.php';
	require_once VSU_DIR . 'includes/admin-groups.php';
	require_once VSU_DIR . 'includes/admin-event.php';
	require_once VSU_DIR . 'includes/admin-roster.php';
	require_once VSU_DIR . 'includes/admin-volunteers.php';
	require_once VSU_DIR . 'includes/admin-blast.php';
	require_once VSU_DIR . 'includes/admin-settings.php';
}

register_activation_hook( __FILE__, 'vsu_activate' );
register_deactivation_hook( __FILE__, 'vsu_deactivate' );

function vsu_activate() {
	vsu_install_tables();
	vsu_install_roles();
	vsu_register_types();
	flush_rewrite_rules();
	vsu_schedule_cron();
}

function vsu_deactivate() {
	vsu_unschedule_cron();
	flush_rewrite_rules();
}
