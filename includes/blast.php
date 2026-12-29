<?php
/**
 * Email blasts to past volunteers.
 *
 * Recipients: every volunteer who has ever confirmed a signup (so the
 * address is proven to work) and hasn't clicked "Stop these emails".
 * Blasts are queued in option vsu_blast_queue and sent blast_batch at a
 * time by the vsu_blast_tick cron event, about once a minute, so a big list
 * doesn't time out a page load or trip the mail provider's rate limit.
 * The last 30 blasts are kept in option vsu_blast_log for the admin page.
 */

defined( 'ABSPATH' ) || exit;

/** Volunteer ids that get blasts; with a group, only people who volunteered at one of its events. */
function vsu_blast_recipients( $group = 0 ) {
	global $wpdb;
	if ( $group ) {
		return array_map(
			'intval',
			$wpdb->get_col(
				$wpdb->prepare(
					'SELECT DISTINCT v.id FROM ' . vsu_table( 'volunteers' ) . ' v JOIN ' . vsu_table( 'signups' ) . ' s ON s.volunteer_id = v.id
					 JOIN ' . $wpdb->term_relationships . ' tr ON tr.object_id = s.event_id
					 JOIN ' . $wpdb->term_taxonomy . ' tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
					 WHERE v.subscribed = 1 AND s.confirmed_at IS NOT NULL AND tt.taxonomy = %s AND tt.term_id = %d ORDER BY v.id',
					'vsu_group',
					(int) $group
				)
			)
		);
	}
	return array_map(
		'intval',
		$wpdb->get_col(
			'SELECT DISTINCT v.id FROM ' . vsu_table( 'volunteers' ) . ' v JOIN ' . vsu_table( 'signups' ) . ' s ON s.volunteer_id = v.id
			 WHERE v.subscribed = 1 AND s.confirmed_at IS NOT NULL ORDER BY v.id'
		)
	);
}

/**
 * HTML list of open shifts for the given events (or all visible events).
 *
 * @param int[]|null $event_ids
 */
function vsu_blast_event_list( $event_ids = null ) {
	$event_ids = null === $event_ids ? vsu_visible_events() : $event_ids;
	$html      = '';
	foreach ( $event_ids as $id ) {
		$shifts = vsu_event_shifts( $id );
		$open   = 0;
		foreach ( $shifts as $sh ) {
			$open += $sh->left;
		}
		$html .= '<li style="margin:0 0 8px"><strong>' . esc_html( get_the_title( $id ) ) . '</strong><br>'
			. esc_html( vsu_fmt_date( vsu_event_date( $id ) ) )
			/* translators: %d: open spots */
			. ' · ' . esc_html( $open ? sprintf( _n( '%d spot open', '%d spots open', $open, 'volunteer-signup' ), $open ) : __( 'full', 'volunteer-signup' ) )
			. '</li>';
	}
	return $html ? '<ul style="padding-left:20px;margin:16px 0">' . $html . '</ul>' : '';
}

/**
 * Queue a blast.
 *
 * @param string     $subject
 * @param string     $message     Plain text from the admin (paragraphs kept).
 * @param int[]|null $event_ids   Events to list; null = all open; false = none.
 * @param int[]|null $recipients  Volunteer ids; null = everyone eligible.
 * @param string     $kind        manual | release | test
 * @return array The job.
 */
function vsu_queue_blast( $subject, $message, $event_ids = null, $recipients = null, $kind = 'manual', $group = 0 ) {
	$job     = vsu_build_blast( $subject, $message, $event_ids, $recipients, $kind, $group );
	$queue   = (array) get_option( 'vsu_blast_queue', array() );
	$queue[] = $job;
	update_option( 'vsu_blast_queue', $queue, false );
	vsu_schedule_blast_tick( 5 );
	return $job;
}

/** The blast job array (not queued). Same arguments as vsu_queue_blast(). */
function vsu_build_blast( $subject, $message, $event_ids = null, $recipients = null, $kind = 'manual', $group = 0 ) {
	$group = (int) $group;
	$term  = $group ? get_term( $group, 'vsu_group' ) : null;
	$group = $term && ! is_wp_error( $term ) ? $group : 0;
	if ( null === $event_ids && $group ) {
		$event_ids = vsu_visible_events( $term->slug ); // Only the sending group's open events.
	}
	$body = wpautop( esc_html( $message ) );
	if ( false !== $event_ids ) {
		$body .= vsu_blast_event_list( $event_ids );
	}
	$body .= vsu_mail_button( vsu_signup_url( $group ), __( 'Sign up to volunteer', 'volunteer-signup' ) );

	$job   = array(
		'id'         => wp_generate_password( 10, false ),
		'kind'       => $kind,
		'subject'    => $subject,
		'html'       => $body,
		'events'     => is_array( $event_ids ) ? array_map( 'intval', $event_ids ) : array(), // Sender: one group's if they all share it.
		'group'      => $group, // Sending group (sender + button link); 0 = by events / Settings.
		'recipients' => null === $recipients ? vsu_blast_recipients( 'manual' === $kind ? $group : 0 ) : array_map( 'intval', (array) $recipients ), // Release emails: everyone.
		'pos'        => 0,
		'sent'       => 0,
		'failed'     => 0,
		'created'    => vsu_now(),
		'finished'   => '',
		'by'         => get_current_user_id(),
	);
	return $job;
}

function vsu_queue_release_blast( array $event_ids ) {
	$s = vsu_settings();
	return vsu_queue_blast(
		$s['blast_subject'] ? $s['blast_subject'] : __( 'New volunteer sign ups are open', 'volunteer-signup' ),
		$s['blast_intro'],
		$event_ids,
		null,
		'release',
		vsu_events_group( $event_ids ) // All from one group: its sender and link.
	);
}

function vsu_schedule_blast_tick( $delay = 60 ) {
	if ( ! wp_next_scheduled( 'vsu_blast_tick' ) ) {
		wp_schedule_single_event( time() + $delay, 'vsu_blast_tick' );
	}
}

/** Send the next batch. Returns how many emails it tried. */
add_action( 'vsu_blast_tick', 'vsu_blast_tick' );
function vsu_blast_tick() {
	if ( get_transient( 'vsu_blast_lock' ) ) {
		vsu_schedule_blast_tick();
		return 0;
	}
	set_transient( 'vsu_blast_lock', 1, 4 * MINUTE_IN_SECONDS );

	$queue = (array) get_option( 'vsu_blast_queue', array() );
	$batch = max( 1, (int) vsu_setting( 'blast_batch' ) );
	$tried = 0;

	while ( $queue && $tried < $batch ) {
		$job = &$queue[0];
		while ( $tried < $batch && $job['pos'] < count( $job['recipients'] ) ) {
			$vid = $job['recipients'][ $job['pos'] ];
			$job['pos']++;
			$v = vsu_get_volunteer( $vid );
			if ( ! $v || ( 'test' !== $job['kind'] && ! (int) $v->subscribed ) ) {
				continue;
			}
			$tried++;
			if ( vsu_blast_send_to( $job, $v ) ) {
				$job['sent']++;
			} else {
				$job['failed']++;
			}
		}
		if ( $job['pos'] >= count( $job['recipients'] ) ) {
			$job['finished'] = vsu_now();
			vsu_log_blast( $job );
			unset( $job );
			array_shift( $queue );
		} else {
			unset( $job );
		}
	}
	update_option( 'vsu_blast_queue', array_values( $queue ), false );
	delete_transient( 'vsu_blast_lock' );
	if ( $queue ) {
		vsu_schedule_blast_tick();
	}
	return $tried;
}

/** Send one blast email (personal greeting + unsubscribe link). */
function vsu_blast_send_to( $job, $v ) {
	$unsub = vsu_unsubscribe_link( $v->id );
	/* translators: %s: first name */
	$hello = '<p>' . esc_html( sprintf( __( 'Hi %s,', 'volunteer-signup' ), vsu_first_name( $v->name ) ) ) . '</p>';
	$html  = $hello . $job['html'] . '<p style="color:#666;font-size:13px">' . sprintf(
		/* translators: %s: link */
		esc_html__( 'You get these because you volunteered with us before. %s', 'volunteer-signup' ),
		'<a href="' . esc_url( $unsub ) . '" style="color:#666">' . esc_html__( 'Stop these emails', 'volunteer-signup' ) . '</a>'
	) . '</p>';
	return vsu_mail( $v->email, $job['subject'], $html, array( 'unsubscribe_url' => $unsub, 'events' => $job['events'] ?? array(), 'group' => $job['group'] ?? 0 ) );
}

function vsu_log_blast( $job ) {
	$entry = $job;
	$entry['count'] = count( $job['recipients'] );
	unset( $entry['recipients'], $entry['html'] );
	$log   = (array) get_option( 'vsu_blast_log', array() );
	$log[] = $entry;
	update_option( 'vsu_blast_log', array_slice( $log, -30 ), false );
}

/** Unsubscribe / resubscribe. */
function vsu_set_subscribed( $volunteer_id, $on ) {
	global $wpdb;
	$wpdb->update( vsu_table( 'volunteers' ), array( 'subscribed' => $on ? 1 : 0 ), array( 'id' => (int) $volunteer_id ) );
}
