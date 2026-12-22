<?php
/** Erasing demo data: one visitor on request, everyone every night. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lsr_schedule_reset() {
	if ( lsr_demo_mode() && ! wp_next_scheduled( 'lsr_nightly_reset' ) ) {
		$next = new DateTime( 'tomorrow 03:00', wp_timezone() );
		wp_schedule_event( $next->getTimestamp(), 'daily', 'lsr_nightly_reset' );
	}
}
add_action( 'init', 'lsr_schedule_reset' );
add_action( 'lsr_nightly_reset', 'lsr_reset_all' );
add_action( 'lsr_delete_retry', 'lsr_run_hubspot_deletes' );

/** Remember which real HubSpot contacts still need deleting, so a failed delete is retried. */
function lsr_queue_hubspot_deletes( $visitor = null ) {
	global $wpdb;
	$created = lsr_table( 'hs_created' );
	$queue   = lsr_table( 'hs_deletes' );
	// Only contacts this site created are ever listed for deletion.
	$ids = null === $visitor
		? $wpdb->get_col( "SELECT hubspot_id FROM $created" )
		: $wpdb->get_col( $wpdb->prepare( "SELECT hubspot_id FROM $created WHERE visitor = %s", $visitor ) );
	foreach ( $ids as $id ) {
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $queue (hubspot_id, added_ms) VALUES (%s, %d)", $id, lsr_now_ms() ) );
	}
}

function lsr_run_hubspot_deletes() {
	global $wpdb;
	if ( ! lsr_hubspot_is_real() ) {
		return;
	}
	$queue = lsr_table( 'hs_deletes' );
	$failed = false;
	foreach ( $wpdb->get_col( "SELECT hubspot_id FROM $queue ORDER BY added_ms LIMIT 100" ) as $id ) {
		if ( true === lsr_hubspot_delete( $id ) ) {
			lsr_hubspot_forget( $id );
		} else {
			$failed = true;
			break;
		}
	}
	$left = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $queue" );
	if ( $left && ! wp_next_scheduled( 'lsr_delete_retry' ) ) {
		wp_schedule_single_event( time() + ( $failed ? HOUR_IN_SECONDS : MINUTE_IN_SECONDS ), 'lsr_delete_retry' );
	}
}

function lsr_reset_visitor( $visitor ) {
	global $wpdb;
	lsr_queue_hubspot_deletes( $visitor );
	// The rate counter stays, so reset cannot be used to get around the limit.
	foreach ( array( 'leads', 'submissions', 'events', 'consent', 'outbox', 'sim_contacts', 'flags' ) as $name ) {
		$wpdb->delete( lsr_table( $name ), array( 'visitor' => $visitor ) );
	}
	lsr_run_hubspot_deletes();
}

function lsr_reset_all() {
	global $wpdb;
	if ( ! lsr_demo_mode() ) {
		return;
	}
	lsr_queue_hubspot_deletes();
	foreach ( array( 'leads', 'submissions', 'events', 'consent', 'outbox', 'sim_contacts', 'flags', 'locks', 'rate' ) as $name ) {
		$table = lsr_table( $name );
		$wpdb->query( "DELETE FROM $table" ); // phpcs:ignore -- table name is built from a fixed list.
	}
	lsr_run_hubspot_deletes();
	do_action( 'lsr_after_reset_all' );
}
