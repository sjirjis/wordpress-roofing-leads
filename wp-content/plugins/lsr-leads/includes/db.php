<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lsr_table( $name ) {
	global $wpdb;
	return $wpdb->prefix . 'lsr_' . $name;
}

function lsr_tables() {
	return array( 'leads', 'submissions', 'events', 'consent', 'outbox', 'sim_contacts', 'flags', 'locks', 'rate', 'hs_created', 'hs_deletes' );
}

function lsr_now_ms() {
	return (int) round( microtime( true ) * 1000 );
}

function lsr_install_tables() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$c = $wpdb->get_charset_collate();
	$p = $wpdb->prefix . 'lsr_';

	dbDelta( "CREATE TABLE {$p}leads (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  scope varchar(64) NOT NULL,
  visitor varchar(64) NOT NULL,
  name varchar(80) NOT NULL,
  email_norm varchar(160) NOT NULL,
  phone_norm varchar(20) NOT NULL DEFAULT '',
  address varchar(160) NOT NULL DEFAULT '',
  service varchar(60) NOT NULL DEFAULT '',
  message text NOT NULL,
  hubspot_id varchar(32) NOT NULL DEFAULT '',
  crm_mode varchar(8) NOT NULL DEFAULT '',
  crm_status varchar(8) NOT NULL DEFAULT 'pending',
  crm_error varchar(255) NOT NULL DEFAULT '',
  consent_sms tinyint(1) NOT NULL DEFAULT 0,
  submit_count int(11) NOT NULL DEFAULT 1,
  created_ms bigint(20) NOT NULL,
  updated_ms bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY scope_email (scope,email_norm),
  KEY scope_phone (scope,phone_norm),
  KEY visitor (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}submissions (
  token varchar(64) NOT NULL,
  visitor varchar(64) NOT NULL,
  status varchar(12) NOT NULL,
  lead_id bigint(20) NOT NULL DEFAULT 0,
  result text NOT NULL,
  created_ms bigint(20) NOT NULL,
  PRIMARY KEY  (token),
  KEY visitor (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}events (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor varchar(64) NOT NULL,
  batch varchar(64) NOT NULL,
  step varchar(20) NOT NULL,
  status varchar(8) NOT NULL,
  label varchar(160) NOT NULL,
  detail varchar(255) NOT NULL DEFAULT '',
  at_ms bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  KEY visitor (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}consent (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor varchar(64) NOT NULL,
  lead_id bigint(20) NOT NULL,
  consented tinyint(1) NOT NULL,
  phone varchar(20) NOT NULL DEFAULT '',
  wording text NOT NULL,
  version varchar(20) NOT NULL,
  source_url varchar(255) NOT NULL,
  ip_hash varchar(64) NOT NULL,
  user_agent varchar(255) NOT NULL DEFAULT '',
  at_ms bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  KEY visitor (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}outbox (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor varchar(64) NOT NULL,
  lead_id bigint(20) NOT NULL,
  recipient varchar(10) NOT NULL,
  to_number varchar(20) NOT NULL,
  body text NOT NULL,
  at_ms bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  KEY visitor (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}sim_contacts (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor varchar(64) NOT NULL,
  email varchar(160) NOT NULL,
  props text NOT NULL,
  updated_ms bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  UNIQUE KEY visitor_email (visitor,email)
) $c;" );

	dbDelta( "CREATE TABLE {$p}flags (
  visitor varchar(64) NOT NULL,
  fail_hubspot tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}locks (
  name varchar(64) NOT NULL,
  expires bigint(20) NOT NULL,
  PRIMARY KEY  (name)
) $c;" );

	dbDelta( "CREATE TABLE {$p}rate (
  id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  visitor varchar(64) NOT NULL,
  ip_hash varchar(64) NOT NULL,
  at_ms bigint(20) NOT NULL,
  PRIMARY KEY  (id),
  KEY visitor (visitor),
  KEY ip_hash (ip_hash)
) $c;" );

	// Every real HubSpot contact this site created. Only these may ever be edited or deleted.
	dbDelta( "CREATE TABLE {$p}hs_created (
  hubspot_id varchar(32) NOT NULL,
  visitor varchar(64) NOT NULL,
  added_ms bigint(20) NOT NULL,
  PRIMARY KEY  (hubspot_id),
  KEY visitor (visitor)
) $c;" );

	dbDelta( "CREATE TABLE {$p}hs_deletes (
  hubspot_id varchar(32) NOT NULL,
  added_ms bigint(20) NOT NULL,
  PRIMARY KEY  (hubspot_id)
) $c;" );
}

/**
 * Named lock shared by every PHP worker. INSERT on a primary key is atomic on MySQL,
 * so only one request can hold a name. Stale locks expire after a minute.
 */
function lsr_lock( $name, $wait_seconds = 20 ) {
	global $wpdb;
	$table = lsr_table( 'locks' );
	$key   = hash( 'sha256', $name );
	$until = microtime( true ) + $wait_seconds;
	do {
		$wpdb->query( $wpdb->prepare( "DELETE FROM $table WHERE name = %s AND expires < %d", $key, time() ) );
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO $table (name, expires) VALUES (%s, %d)", $key, time() + 60 ) ) ) {
			return true;
		}
		usleep( 150000 );
	} while ( microtime( true ) < $until );
	return false;
}

function lsr_unlock( $name ) {
	global $wpdb;
	$wpdb->delete( lsr_table( 'locks' ), array( 'name' => hash( 'sha256', $name ) ) );
}
