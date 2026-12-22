<?php
/**
 * Plugin Name: LSR Lead Capture
 * Description: Quote form, duplicate check, HubSpot sync, failed list and resend, text alerts (simulated) and consent log.
 * Version: 1.0.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 *
 * Settings (wp-config.php constants, all optional):
 *   LSR_HUBSPOT_KEY       HubSpot Service Key. Also read from the LSR_HUBSPOT_KEY environment variable. None = simulated.
 *   LSR_HUBSPOT_BASE      API address. Default https://api.hubapi.com (override only for testing).
 *   LSR_DEMO_MODE         Default true: made-up details only, on-screen panel, nightly erase. Set false for a real business.
 *   LSR_TURNSTILE_SITE_KEY / LSR_TURNSTILE_SECRET   Turns on the Cloudflare Turnstile bot check.
 *   LSR_LIMIT_VISITOR / LSR_LIMIT_IP                Quote requests allowed per hour (default 10 and 60).
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSR_LEADS_FILE', __FILE__ );
define( 'LSR_LEADS_DIR', __DIR__ );
define( 'LSR_CONSENT_VERSION', '2026-12-v1' );

require LSR_LEADS_DIR . '/includes/db.php';
require LSR_LEADS_DIR . '/includes/hubspot.php';
require LSR_LEADS_DIR . '/includes/botcheck.php';
require LSR_LEADS_DIR . '/includes/leads.php';
require LSR_LEADS_DIR . '/includes/reset.php';
require LSR_LEADS_DIR . '/includes/rest.php';
require LSR_LEADS_DIR . '/includes/page.php';

function lsr_demo_mode() {
	return ! defined( 'LSR_DEMO_MODE' ) || (bool) LSR_DEMO_MODE;
}

register_activation_hook( __FILE__, function () {
	lsr_install_tables();
	lsr_create_legal_pages();
	lsr_schedule_reset();
} );

register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'lsr_nightly_reset' );
} );
