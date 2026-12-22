<?php
/** Endpoints used by the quote page. Everything returned is limited to the calling visitor. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSR_COOKIE', 'lsr_visitor' );

/** The visitor's private id (hashed for storage). Creates the cookie when asked to. */
function lsr_visitor( $create = false ) {
	$raw = isset( $_COOKIE[ LSR_COOKIE ] ) ? sanitize_key( wp_unslash( $_COOKIE[ LSR_COOKIE ] ) ) : '';
	if ( 32 !== strlen( $raw ) ) {
		if ( ! $create ) {
			return '';
		}
		$raw = bin2hex( random_bytes( 16 ) );
		setcookie( LSR_COOKIE, $raw, array(
			'expires'  => time() + DAY_IN_SECONDS,
			'path'     => COOKIEPATH ? COOKIEPATH : '/',
			'secure'   => is_ssl(),
			'httponly' => true,
			'samesite' => 'Lax',
		) );
		$_COOKIE[ LSR_COOKIE ] = $raw;
	}
	return hash( 'sha256', $raw );
}

/** Made-up contact details, steady for one visitor so sending twice shows the duplicate check. */
function lsr_sample( $visitor ) {
	$first = array( 'Jamie', 'Taylor', 'Morgan', 'Casey', 'Riley', 'Avery', 'Jordan', 'Quinn' );
	$last  = array( 'Rivera', 'Bennett', 'Okafor', 'Lindqvist', 'Moreno', 'Hartley', 'Nakamura', 'Ellis' );
	$f     = $first[ hexdec( substr( $visitor, 0, 2 ) ) % count( $first ) ];
	$l     = $last[ hexdec( substr( $visitor, 2, 2 ) ) % count( $last ) ];
	return array(
		'name'    => "$f $l",
		'email'   => strtolower( "$f.$l." . substr( $visitor, 4, 4 ) ) . '@example.com',
		'phone'   => sprintf( '(208) 555-01%02d', 1 + hexdec( substr( $visitor, 8, 4 ) ) % 99 ),
		'address' => ( 100 + hexdec( substr( $visitor, 12, 2 ) ) ) . ' Alder Court, Alder Hollow',
		'service' => 'Roof replacement',
		'message' => 'A few shingles came off in last week\'s wind and there is a stain on the ceiling.',
	);
}

function lsr_state( $visitor ) {
	global $wpdb;
	$q = function ( $sql ) use ( $wpdb, $visitor ) {
		return $wpdb->get_results( $wpdb->prepare( $sql, $visitor ), ARRAY_A ); // phpcs:ignore -- prepared here.
	};
	$t       = 'lsr_table';
	$leads   = $q( "SELECT id, name, email_norm AS email, phone_norm AS phone, service, crm_status, crm_error, submit_count, updated_ms FROM {$t('leads')} WHERE visitor = %s ORDER BY updated_ms DESC" );
	$events  = $q( "SELECT batch, step, status, label, detail, at_ms FROM {$t('events')} WHERE visitor = %s ORDER BY id DESC LIMIT 60" );
	$texts   = $q( "SELECT recipient, to_number, body, at_ms FROM {$t('outbox')} WHERE visitor = %s ORDER BY id DESC LIMIT 12" );
	$consent = $q( "SELECT consented, phone, version, wording, at_ms FROM {$t('consent')} WHERE visitor = %s ORDER BY id DESC LIMIT 12" );
	return array(
		'leads'       => $leads,
		'events'      => array_reverse( $events ),
		'texts'       => $texts,
		'consent'     => $consent,
		'fail'        => lsr_fail_switch_on( $visitor ),
		'hubspot'     => lsr_hubspot_mode_label(),
		'next_reset'  => (int) wp_next_scheduled( 'lsr_nightly_reset' ),
	);
}

function lsr_rest_guard( WP_REST_Request $request ) {
	if ( ! wp_verify_nonce( (string) $request->get_header( 'x_wp_nonce' ), 'wp_rest' ) ) {
		return new WP_Error( 'lsr_nonce', 'This page is out of date. Reload it and try again.', array( 'status' => 403 ) );
	}
	return true;
}

/** Visitor for a write request; the cookie must already exist. */
function lsr_require_visitor() {
	$v = lsr_visitor();
	return $v ? $v : new WP_Error( 'lsr_cookie', 'Please allow cookies and reload the page.', array( 'status' => 400 ) );
}

function lsr_reply( $data ) {
	$res = rest_ensure_response( $data );
	if ( ! is_wp_error( $res ) ) {
		$res->header( 'Cache-Control', 'no-store, private' );
	}
	return $res;
}

add_action( 'rest_api_init', function () {
	$route = function ( $path, $method, $callback, $permission = 'lsr_rest_guard' ) {
		register_rest_route( 'lsr/v1', $path, array( 'methods' => $method, 'callback' => $callback, 'permission_callback' => $permission ) );
	};

	$route( '/session', 'GET', function () {
		$v = lsr_visitor( true );
		return lsr_reply( array( 'nonce' => wp_create_nonce( 'wp_rest' ), 'sample' => lsr_sample( $v ), 'state' => lsr_demo_mode() ? lsr_state( $v ) : null ) );
	}, '__return_true' );

	$route( '/quote', 'POST', function ( WP_REST_Request $request ) {
		$v = lsr_require_visitor();
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$params = $request->get_params();
		if ( ! empty( $params['website'] ) ) {
			return new WP_Error( 'lsr_bot', 'The request was blocked as automated.', array( 'status' => 400 ) );
		}
		$token = sanitize_key( (string) ( $params['token'] ?? '' ) );
		if ( strlen( $token ) < 16 ) {
			return new WP_Error( 'lsr_token', 'Reload the page and try again.', array( 'status' => 400 ) );
		}
		$data = lsr_validate( $params );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$bot = apply_filters( 'lsr_bot_check', true, $params );
		if ( true !== $bot ) {
			return new WP_Error( 'lsr_bot', is_wp_error( $bot ) ? $bot->get_error_message() : 'The request was blocked.', array( 'status' => 400 ) );
		}
		if ( ! lsr_rate_ok( $v ) ) {
			return new WP_Error( 'lsr_rate', 'That is a lot of requests in one hour. Please try again later.', array( 'status' => 429 ) );
		}
		$source = esc_url_raw( (string) wp_get_referer() );
		$result = lsr_process( $v, $data, $token, $source ? $source : home_url( '/get-a-quote/' ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return lsr_reply( array( 'result' => $result, 'state' => lsr_demo_mode() ? lsr_state( $v ) : null ) );
	} );

	if ( ! lsr_demo_mode() ) {
		return;
	}

	$route( '/resend', 'POST', function ( WP_REST_Request $request ) {
		$v = lsr_require_visitor();
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$result = lsr_resend( $v, absint( $request['id'] ) );
		return is_wp_error( $result ) ? $result : lsr_reply( array( 'result' => $result, 'state' => lsr_state( $v ) ) );
	} );

	$route( '/fail-switch', 'POST', function ( WP_REST_Request $request ) {
		global $wpdb;
		$v = lsr_require_visitor();
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		$wpdb->replace( lsr_table( 'flags' ), array( 'visitor' => $v, 'fail_hubspot' => rest_sanitize_boolean( $request['on'] ) ? 1 : 0 ) );
		return lsr_reply( array( 'state' => lsr_state( $v ) ) );
	} );

	$route( '/reset', 'POST', function () {
		$v = lsr_require_visitor();
		if ( is_wp_error( $v ) ) {
			return $v;
		}
		lsr_reset_visitor( $v );
		return lsr_reply( array( 'state' => lsr_state( $v ) ) );
	} );

	// Runs the nightly erase now. Site administrators only.
	$route( '/reset-all', 'POST', function () {
		do_action( 'lsr_nightly_reset' );
		return lsr_reply( array( 'ok' => true ) );
	}, function () {
		return current_user_can( 'manage_options' );
	} );
} );
