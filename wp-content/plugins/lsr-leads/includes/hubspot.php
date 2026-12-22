<?php
/**
 * One HubSpot connector, two modes: real (a key is configured) or a local stand-in.
 * API reference: https://developers.hubspot.com/docs/api-reference/latest/crm/objects/contacts/guide
 * Keys: https://developers.hubspot.com/docs/apps/developer-platform/build-apps/authentication/account-service-keys
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSR_HUBSPOT_PATH', '/crm/objects/2026-09/contacts' );

function lsr_hubspot_key() {
	if ( defined( 'LSR_HUBSPOT_KEY' ) && LSR_HUBSPOT_KEY ) {
		return trim( LSR_HUBSPOT_KEY );
	}
	return trim( (string) getenv( 'LSR_HUBSPOT_KEY' ) );
}

function lsr_hubspot_base() {
	return rtrim( defined( 'LSR_HUBSPOT_BASE' ) && LSR_HUBSPOT_BASE ? LSR_HUBSPOT_BASE : 'https://api.hubapi.com', '/' );
}

function lsr_hubspot_is_real() {
	return '' !== lsr_hubspot_key();
}

function lsr_hubspot_mode_label() {
	if ( ! lsr_hubspot_is_real() ) {
		return 'Simulated';
	}
	return 'https://api.hubapi.com' === lsr_hubspot_base() ? 'Connected to HubSpot' : 'Simulated (local test server)';
}

function lsr_hubspot_request( $method, $path, $body = null ) {
	$args = array(
		'method'  => $method,
		'timeout' => 8,
		'headers' => array(
			'Authorization' => 'Bearer ' . lsr_hubspot_key(),
			'Content-Type'  => 'application/json',
		),
	);
	if ( null !== $body ) {
		$args['body'] = wp_json_encode( $body );
	}
	$res = wp_remote_request( lsr_hubspot_base() . $path, $args );
	if ( is_wp_error( $res ) ) {
		return new WP_Error( 'lsr_hubspot_down', 'HubSpot could not be reached.' );
	}
	return array(
		'code' => (int) wp_remote_retrieve_response_code( $res ),
		'body' => json_decode( wp_remote_retrieve_body( $res ), true ),
	);
}

function lsr_hubspot_error( $code ) {
	return new WP_Error( 'lsr_hubspot_http', sprintf( 'HubSpot answered with error %d.', $code ) );
}

/** Did this site create that contact (for this visitor, when one is given)? */
function lsr_hubspot_is_ours( $id, $visitor = null ) {
	global $wpdb;
	$table = lsr_table( 'hs_created' );
	$owner = $wpdb->get_var( $wpdb->prepare( "SELECT visitor FROM $table WHERE hubspot_id = %s", (string) $id ) );
	return null !== $owner && ( null === $visitor || $owner === $visitor );
}

function lsr_hubspot_forget( $id ) {
	global $wpdb;
	$wpdb->delete( lsr_table( 'hs_created' ), array( 'hubspot_id' => (string) $id ) );
	$wpdb->delete( lsr_table( 'hs_deletes' ), array( 'hubspot_id' => (string) $id ) );
}

/** Update a contact this site created. */
function lsr_hubspot_update( $id, array $props ) {
	global $wpdb;
	$res = lsr_hubspot_request( 'PATCH', LSR_HUBSPOT_PATH . '/' . rawurlencode( $id ), array( 'properties' => $props ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( 200 === $res['code'] ) {
		// It is in use again, so drop any delete still waiting from an earlier reset.
		$wpdb->delete( lsr_table( 'hs_deletes' ), array( 'hubspot_id' => (string) $id ) );
		return array( 'id' => (string) $id, 'action' => 'updated' );
	}
	// The new email belongs to another record: leave both alone.
	if ( 409 === $res['code'] ) {
		return array( 'id' => (string) $id, 'action' => 'kept' );
	}
	return 404 === $res['code'] ? null : lsr_hubspot_error( $res['code'] );
}

/**
 * Create the contact, or update one this site created earlier for the same visitor.
 * A contact somebody else put in the account is never edited, so there is no update-by-email.
 *
 * @return array|WP_Error array( 'id' => string, 'action' => 'created'|'updated'|'kept' )
 */
function lsr_hubspot_upsert( array $props, $known_id, $visitor ) {
	global $wpdb;
	if ( ! lsr_hubspot_is_real() ) {
		return lsr_sim_upsert( $props, $visitor );
	}
	// Second guard behind the form check: a demo only ever sends reserved example addresses.
	if ( lsr_demo_mode() && ! lsr_reserved_email( $props['email'] ) ) {
		return new WP_Error( 'lsr_not_demo_email', 'Only made-up example addresses are sent to HubSpot.' );
	}
	if ( $known_id && lsr_hubspot_is_ours( $known_id, $visitor ) ) {
		$done = lsr_hubspot_update( $known_id, $props );
		if ( null !== $done ) {
			return $done;
		}
		lsr_hubspot_forget( $known_id ); // Deleted inside HubSpot: create it again.
	}
	$res = lsr_hubspot_request( 'POST', LSR_HUBSPOT_PATH, array( 'properties' => $props ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	if ( 201 === $res['code'] && ! empty( $res['body']['id'] ) ) {
		$id = (string) $res['body']['id'];
		$wpdb->replace( lsr_table( 'hs_created' ), array( 'hubspot_id' => $id, 'visitor' => $visitor, 'added_ms' => lsr_now_ms() ) );
		return array( 'id' => $id, 'action' => 'created' );
	}
	// HubSpot already has this email and names the record.
	if ( 409 === $res['code'] ) {
		if ( preg_match( '/Existing ID:\s*(\d+)/', (string) ( $res['body']['message'] ?? '' ), $m ) && lsr_hubspot_is_ours( $m[1], $visitor ) ) {
			$done = lsr_hubspot_update( $m[1], $props );
			return null === $done ? lsr_hubspot_error( 404 ) : $done;
		}
		return array( 'id' => '', 'action' => 'kept' );
	}
	return lsr_hubspot_error( $res['code'] );
}

/**
 * Delete a real HubSpot contact (it goes to HubSpot's recycle bin). Already gone counts as done.
 * Refuses, without calling HubSpot, any contact this site did not create.
 */
function lsr_hubspot_delete( $id ) {
	if ( ! lsr_hubspot_is_ours( $id ) ) {
		return true;
	}
	$res = lsr_hubspot_request( 'DELETE', LSR_HUBSPOT_PATH . '/' . rawurlencode( $id ) );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	return in_array( $res['code'], array( 200, 204, 404 ), true ) ? true : lsr_hubspot_error( $res['code'] );
}

function lsr_sim_upsert( array $props, $visitor ) {
	global $wpdb;
	$table = lsr_table( 'sim_contacts' );
	$id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM $table WHERE visitor = %s AND email = %s", $visitor, $props['email'] ) );
	$row   = array(
		'visitor'    => $visitor,
		'email'      => $props['email'],
		'props'      => wp_json_encode( $props ),
		'updated_ms' => lsr_now_ms(),
	);
	if ( $id ) {
		$wpdb->update( $table, $row, array( 'id' => $id ) );
		return array( 'id' => 'sim-' . $id, 'action' => 'updated' );
	}
	if ( ! $wpdb->insert( $table, $row ) ) {
		return new WP_Error( 'lsr_sim', 'The stand-in could not save the contact.' );
	}
	return array( 'id' => 'sim-' . $wpdb->insert_id, 'action' => 'created' );
}
