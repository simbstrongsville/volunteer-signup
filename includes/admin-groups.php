<?php
/**
 * Signup groups (vsu_group terms): sender name and email per group (0.4.0,
 * Bob's request). Term meta vsu_from_name / vsu_from_email. Every email
 * about an event in the group (confirm, signed up, reminders, cancel,
 * switch, the coordinator's note) goes out with that sender; see
 * vsu_mail_sender() in mail.php. Blank = the Settings values.
 */

defined( 'ABSPATH' ) || exit;

add_action( 'vsu_group_add_form_fields', function () {
	echo '<div class="form-field"><label for="vsu_from_name">' . esc_html__( 'Sender name', 'volunteer-signup' ) . '</label>'
		. '<input type="text" name="vsu_from_name" id="vsu_from_name" maxlength="100">'
		. '<p>' . esc_html__( 'Who volunteer emails for this group\'s events come from, e.g. "Concessions Volunteers". Leave blank to use Settings.', 'volunteer-signup' ) . '</p></div>';
	echo '<div class="form-field"><label for="vsu_from_email">' . esc_html__( 'Sender email', 'volunteer-signup' ) . '</label>'
		. '<input type="email" name="vsu_from_email" id="vsu_from_email" maxlength="190">'
		. '<p>' . esc_html( vsu_group_email_help() ) . '</p></div>';
	echo '<div class="form-field"><label for="vsu_signup_url">' . esc_html__( 'Sign up page link', 'volunteer-signup' ) . '</label>'
		. '<input type="url" name="vsu_signup_url" id="vsu_signup_url" maxlength="300" placeholder="https://">'
		. '<p>' . esc_html( vsu_group_url_help() ) . '</p></div>';
} );

add_action( 'vsu_group_edit_form_fields', function ( $term ) {
	$name  = get_term_meta( $term->term_id, 'vsu_from_name', true );
	$email = get_term_meta( $term->term_id, 'vsu_from_email', true );
	echo '<tr class="form-field"><th scope="row"><label for="vsu_from_name">' . esc_html__( 'Sender name', 'volunteer-signup' ) . '</label></th><td>'
		. '<input type="text" name="vsu_from_name" id="vsu_from_name" maxlength="100" value="' . esc_attr( $name ) . '">'
		. '<p class="description">' . esc_html__( 'Who volunteer emails for this group\'s events come from, e.g. "Concessions Volunteers". Leave blank to use Settings.', 'volunteer-signup' ) . '</p></td></tr>';
	echo '<tr class="form-field"><th scope="row"><label for="vsu_from_email">' . esc_html__( 'Sender email', 'volunteer-signup' ) . '</label></th><td>'
		. '<input type="email" name="vsu_from_email" id="vsu_from_email" maxlength="190" value="' . esc_attr( $email ) . '">'
		. '<p class="description">' . esc_html( vsu_group_email_help() ) . '</p></td></tr>';
	echo '<tr class="form-field"><th scope="row"><label for="vsu_signup_url">' . esc_html__( 'Sign up page link', 'volunteer-signup' ) . '</label></th><td>'
		. '<input type="url" name="vsu_signup_url" id="vsu_signup_url" maxlength="300" placeholder="https://" value="' . esc_attr( get_term_meta( $term->term_id, 'vsu_signup_url', true ) ) . '">'
		. '<p class="description">' . esc_html( vsu_group_url_help() ) . '</p></td></tr>';
} );

function vsu_group_url_help() {
	return __( 'The page with this group\'s sign ups (the page with its [volunteer_signups] shortcode). The "Sign up to volunteer" button in this group\'s email blasts opens it. Leave blank to use the sign up page in Settings.', 'volunteer-signup' );
}

function vsu_group_email_help() {
	return __( 'Replies go here too, and this address is told when someone cancels or switches a shift in this group (no Sender email = no notices). Leave blank to use the site\'s normal sender (WP Mail SMTP). Your mail service must allow this address: add it as a "Send mail as" address in the Gmail account WP Mail SMTP uses (Gmail > Settings > Accounts) and confirm it, and untick "Force From Email" in WP Mail SMTP. Otherwise emails go out from the main address of that account.', 'volunteer-signup' );
}

function vsu_save_group_sender( $term_id ) {
	if ( ! current_user_can( VSU_CAP_MANAGE ) || ! isset( $_POST['vsu_from_name'], $_POST['vsu_from_email'] ) ) {
		return;
	}
	// The term screens check their own nonce before these hooks run.
	$name  = mb_substr( sanitize_text_field( wp_unslash( $_POST['vsu_from_name'] ) ), 0, 100 );
	$email = sanitize_email( wp_unslash( $_POST['vsu_from_email'] ) );
	update_term_meta( $term_id, 'vsu_from_name', $name );
	update_term_meta( $term_id, 'vsu_from_email', is_email( $email ) ? strtolower( $email ) : '' );
	if ( isset( $_POST['vsu_signup_url'] ) ) {
		update_term_meta( $term_id, 'vsu_signup_url', esc_url_raw( trim( wp_unslash( $_POST['vsu_signup_url'] ) ), array( 'http', 'https' ) ) );
	}
}
add_action( 'created_vsu_group', 'vsu_save_group_sender' );
add_action( 'edited_vsu_group', 'vsu_save_group_sender' );

add_filter( 'manage_edit-vsu_group_columns', function ( $cols ) {
	$out = array();
	foreach ( $cols as $k => $v ) {
		if ( 'posts' === $k ) {
			$out['vsu_sender'] = __( 'Emails come from / sign up page', 'volunteer-signup' );
		}
		$out[ $k ] = $v;
	}
	return $out;
} );
add_filter( 'manage_vsu_group_custom_column', function ( $html, $col, $term_id ) {
	if ( 'vsu_sender' !== $col ) {
		return $html;
	}
	$name  = get_term_meta( $term_id, 'vsu_from_name', true );
	$email = get_term_meta( $term_id, 'vsu_from_email', true );
	$url   = get_term_meta( $term_id, 'vsu_signup_url', true );
	$out   = ( ! $name && ! $email ) ? '<span style="color:#888">' . esc_html__( 'Settings default', 'volunteer-signup' ) . '</span>' : esc_html( trim( $name . ( $email ? ' <' . $email . '>' : '' ) ) );
	if ( $url ) {
		$out .= '<br><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html( preg_replace( '#^https?://#', '', $url ) ) . '</a>';
	}
	return $out;
}, 10, 3 );
