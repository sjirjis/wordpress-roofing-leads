<?php
/** The [lsr_quote] shortcode and the privacy / texting terms pages. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_shortcode( 'lsr_quote', function () {
	$url = plugin_dir_url( LSR_LEADS_FILE ) . 'assets/';
	wp_enqueue_style( 'lsr-quote', $url . 'quote.css', array(), filemtime( LSR_LEADS_DIR . '/assets/quote.css' ) );
	wp_enqueue_script( 'lsr-quote', $url . 'quote.js', array(), filemtime( LSR_LEADS_DIR . '/assets/quote.js' ), true );
	wp_localize_script( 'lsr-quote', 'LSR', array(
		'api'   => esc_url_raw( rest_url( 'lsr/v1/' ) ),
		'nonce' => wp_create_nonce( 'wp_rest' ),
		'demo'  => lsr_demo_mode() ? '1' : '',
	) );
	if ( lsr_turnstile_on() ) {
		wp_enqueue_script( 'cf-turnstile', 'https://challenges.cloudflare.com/turnstile/v0/api.js', array(), null, true ); // phpcs:ignore
	}

	ob_start();
	include LSR_LEADS_DIR . '/includes/quote-template.php';
	return ob_get_clean();
} );

function lsr_create_legal_pages() {
	$demo    = lsr_demo_mode() ? '<p><strong>Demo notice:</strong> Larkspur &amp; Slate is a made-up business. No real text messages or emails are sent, the form accepts made-up contact details only, and everything entered is erased every night.</p>' . "\n" : '';
	$privacy = $demo . <<<'HTML'
<p>Last updated December 2026.</p>
<h2>What we collect</h2>
<p>When you ask for a quote we collect your name, email address, phone number if you give one, property address, the service you want and your message. We also record whether you agreed to text messages, the exact wording you saw, the date and time, the page, a scrambled form of your internet address and your browser type.</p>
<h2>How we use it</h2>
<p>To answer your request, schedule a visit and keep our customer list, which may be held in HubSpot. We use one cookie to keep your request separate from other visitors'.</p>
<h2>Text messages and your phone number</h2>
<p>We do not sell, rent or share your mobile number or your texting consent with third parties or affiliates for marketing or promotional purposes. Companies that deliver our messages receive the number only to deliver them. If you agree to texts, message frequency varies and message and data rates may apply. Reply STOP to opt out or HELP for help. See our <a href="/texting-terms/">texting terms</a>.</p>
<h2>How long we keep it</h2>
<p>As long as we need it for your project and legal records. You can ask us to correct or delete it by calling (208) 555-0142.</p>
HTML;
	$terms = $demo . <<<'HTML'
<p>Last updated December 2026.</p>
<h2>Program</h2>
<p>Larkspur &amp; Slate Roofing &amp; Remodeling texting: messages about your quote request, visit scheduling and your project.</p>
<h2>How you join</h2>
<p>By ticking the texting box on our quote form. The box starts empty, is optional, and is not a condition of getting a quote or buying anything.</p>
<h2>How often, and what it costs</h2>
<p>Message frequency varies with your project. Message and data rates may apply.</p>
<h2>Stopping and getting help</h2>
<p>Reply STOP at any time to stop all texts. Reply HELP for help, or call (208) 555-0142.</p>
<h2>Carriers</h2>
<p>Mobile carriers are not liable for delayed or undelivered messages.</p>
<h2>Privacy</h2>
<p>Your mobile number and consent are not shared with third parties for marketing. See our <a href="/privacy/">privacy page</a>.</p>
HTML;

	foreach ( array( 'privacy' => array( 'Privacy', $privacy ), 'texting-terms' => array( 'Texting terms', $terms ) ) as $slug => $page ) {
		if ( ! get_page_by_path( $slug ) ) {
			$id = wp_insert_post( array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_name'      => $slug,
				'post_title'     => $page[0],
				'post_content'   => str_replace( 'href="/', 'href="' . esc_url( home_url( '/' ) ), $page[1] ),
				'comment_status' => 'closed',
			) );
			if ( 'privacy' === $slug && $id ) {
				update_option( 'wp_page_for_privacy_policy', $id );
			}
		}
	}
}
