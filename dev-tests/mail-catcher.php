<?php
/**
 * Must-use plugin for a local test site: stores every email in the option
 * vsu_dev_mails instead of sending it. Copy to wp-content/mu-plugins/.
 */
add_filter( 'pre_wp_mail', function ( $null, $atts ) {
	$all   = (array) get_option( 'vsu_dev_mails', array() );
	$all[] = array( 'to' => $atts['to'], 'subject' => $atts['subject'], 'message' => $atts['message'], 'headers' => $atts['headers'] );
	update_option( 'vsu_dev_mails', $all, false );
	return true;
}, 10, 2 );
