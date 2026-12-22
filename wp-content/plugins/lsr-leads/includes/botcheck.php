<?php
/**
 * Pluggable bot check. Off unless something hooks the 'lsr_bot_check' filter.
 * Cloudflare Turnstile is built in and switches on when both keys are defined.
 * A hidden "website" field (honeypot) is always checked by the form handler.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lsr_turnstile_on() {
	return defined( 'LSR_TURNSTILE_SITE_KEY' ) && LSR_TURNSTILE_SITE_KEY && defined( 'LSR_TURNSTILE_SECRET' ) && LSR_TURNSTILE_SECRET;
}

add_filter( 'lsr_bot_check', function ( $ok, $params ) {
	if ( true !== $ok || ! lsr_turnstile_on() ) {
		return $ok;
	}
	$res  = wp_remote_post( 'https://challenges.cloudflare.com/turnstile/v0/siteverify', array(
		'timeout' => 8,
		'body'    => array(
			'secret'   => LSR_TURNSTILE_SECRET,
			'response' => sanitize_text_field( $params['cf-turnstile-response'] ?? '' ),
		),
	) );
	$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
	return ! empty( $body['success'] ) ? true : new WP_Error( 'lsr_bot', 'The "are you a person" check did not pass. Please try again.' );
}, 10, 2 );
