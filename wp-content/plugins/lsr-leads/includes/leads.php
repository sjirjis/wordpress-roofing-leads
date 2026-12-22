<?php
/** The quote pipeline: save, check for duplicates, send to HubSpot, alert, record consent. */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function lsr_services() {
	return array( 'Roof replacement', 'Leak or storm repair', 'Siding, windows or gutters', 'Kitchen or bath remodel', 'Not sure yet' );
}

function lsr_consent_text() {
	return 'Yes, Larkspur & Slate Roofing may text me about my quote and scheduling at the phone number above. '
		. 'Message frequency varies. Message and data rates may apply. Reply STOP to opt out or HELP for help. '
		. 'Optional: you can get a quote without agreeing.';
}

function lsr_ip_hash() {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	return hash_hmac( 'sha256', $ip, wp_salt() );
}

/** Addresses on the domains reserved for examples; no real person can own one. */
function lsr_reserved_email( $email ) {
	return (bool) preg_match( '/@example\.(com|net|org)$/', $email );
}

/** Ten digits, or '' when nothing was typed, or null when it is not a phone number. */
function lsr_normalize_phone( $raw ) {
	if ( '' === trim( $raw ) ) {
		return '';
	}
	$d = preg_replace( '/\D+/', '', $raw );
	if ( 11 === strlen( $d ) && '1' === $d[0] ) {
		$d = substr( $d, 1 );
	}
	return 10 === strlen( $d ) ? $d : null;
}

function lsr_format_phone( $d ) {
	return 10 === strlen( $d ) ? sprintf( '(%s) %s-%s', substr( $d, 0, 3 ), substr( $d, 3, 3 ), substr( $d, 6 ) ) : $d;
}

/** @return array|WP_Error Clean data. */
function lsr_validate( array $in ) {
	$text = function ( $key, $max ) use ( $in ) {
		$v = isset( $in[ $key ] ) && is_string( $in[ $key ] ) ? sanitize_text_field( $in[ $key ] ) : '';
		return mb_substr( $v, 0, $max );
	};
	$data = array(
		'name'    => $text( 'name', 80 ),
		'email'   => strtolower( sanitize_email( $text( 'email', 160 ) ) ),
		'address' => $text( 'address', 160 ),
		'service' => $text( 'service', 60 ),
		'message' => isset( $in['message'] ) && is_string( $in['message'] ) ? mb_substr( sanitize_textarea_field( $in['message'] ), 0, 500 ) : '',
		'consent' => ! empty( $in['consent'] ) && 'false' !== $in['consent'],
	);
	$errors = array();
	if ( mb_strlen( $data['name'] ) < 2 ) {
		$errors['name'] = 'Please enter a name.';
	}
	if ( ! is_email( $data['email'] ) ) {
		$errors['email'] = 'Please enter an email address.';
	} elseif ( lsr_demo_mode() && ! lsr_reserved_email( $data['email'] ) ) {
		$errors['email'] = 'This is a demo, so use a made-up email ending in @example.com.';
	}
	foreach ( array( 'name', 'address' ) as $key ) {
		// Keeps a typed email address from reaching HubSpot through another box.
		if ( lsr_demo_mode() && false !== strpos( $data[ $key ], '@' ) ) {
			$errors[ $key ] = 'Please leave email addresses out of this box.';
		}
	}
	$phone = lsr_normalize_phone( $text( 'phone', 30 ) );
	if ( null === $phone ) {
		$errors['phone'] = 'Please enter a 10-digit phone number, or leave it empty.';
	} elseif ( lsr_demo_mode() && '' !== $phone && '55501' !== substr( $phone, 3, 5 ) ) {
		$errors['phone'] = 'This is a demo, so use a made-up number like (208) 555-0123.';
	}
	$data['phone'] = (string) $phone;
	if ( ! in_array( $data['service'], lsr_services(), true ) ) {
		$data['service'] = 'Not sure yet';
	}
	return $errors ? new WP_Error( 'lsr_invalid', 'Please check the form.', array( 'status' => 422, 'fields' => $errors ) ) : $data;
}

function lsr_rate_ok( $visitor ) {
	global $wpdb;
	$table = lsr_table( 'rate' );
	$ip    = lsr_ip_hash();
	$since = lsr_now_ms() - HOUR_IN_SECONDS * 1000;
	$wpdb->insert( $table, array( 'visitor' => $visitor, 'ip_hash' => $ip, 'at_ms' => lsr_now_ms() ) );
	$mine  = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE visitor = %s AND at_ms > %d", $visitor, $since ) );
	$by_ip = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $table WHERE ip_hash = %s AND at_ms > %d", $ip, $since ) );
	return $mine <= ( defined( 'LSR_LIMIT_VISITOR' ) ? (int) LSR_LIMIT_VISITOR : 10 )
		&& $by_ip <= ( defined( 'LSR_LIMIT_IP' ) ? (int) LSR_LIMIT_IP : 60 );
}

function lsr_event( $visitor, $batch, $step, $status, $label, $detail = '' ) {
	global $wpdb;
	$wpdb->insert( lsr_table( 'events' ), array(
		'visitor' => $visitor,
		'batch'   => $batch,
		'step'    => $step,
		'status'  => $status,
		'label'   => mb_substr( $label, 0, 160 ),
		'detail'  => mb_substr( $detail, 0, 255 ),
		'at_ms'   => lsr_now_ms(),
	) );
}

function lsr_text( $visitor, $lead_id, $recipient, $to, $body ) {
	global $wpdb;
	// Stand-in for a texting service: nothing leaves this server.
	$wpdb->insert( lsr_table( 'outbox' ), array(
		'visitor'   => $visitor,
		'lead_id'   => $lead_id,
		'recipient' => $recipient,
		'to_number' => $to,
		'body'      => $body,
		'at_ms'     => lsr_now_ms(),
	) );
}

function lsr_fail_switch_on( $visitor ) {
	global $wpdb;
	$table = lsr_table( 'flags' );
	return (bool) $wpdb->get_var( $wpdb->prepare( "SELECT fail_hubspot FROM $table WHERE visitor = %s", $visitor ) );
}

/** Send one stored lead to HubSpot: 'sent', 'failed' or 'kept'. Caller holds the lead's lock. */
function lsr_sync_lead( $lead_id, $visitor, $batch ) {
	global $wpdb;
	$table = lsr_table( 'leads' );
	$lead  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $table WHERE id = %d", $lead_id ) );
	$label = lsr_hubspot_mode_label();
	$name  = explode( ' ', $lead->name, 2 );

	if ( lsr_demo_mode() && lsr_fail_switch_on( $visitor ) ) {
		$result = new WP_Error( 'lsr_forced', 'HubSpot did not respond (you turned on the failure switch).' );
	} else {
		$result = lsr_hubspot_upsert( array(
			'email'     => $lead->email_norm,
			'firstname' => $name[0],
			'lastname'  => $name[1] ?? '',
			'phone'     => $lead->phone_norm ? '+1' . $lead->phone_norm : '',
			'address'   => $lead->address,
		), 'real' === $lead->crm_mode ? $lead->hubspot_id : '', $visitor );
	}

	if ( is_wp_error( $result ) ) {
		$wpdb->update( $table, array( 'crm_status' => 'failed', 'crm_error' => $result->get_error_message(), 'updated_ms' => lsr_now_ms() ), array( 'id' => $lead_id ) );
		lsr_event( $visitor, $batch, 'hubspot', 'fail', 'HubSpot did not take it. Kept in the failed list.', $result->get_error_message() );
		return 'failed';
	}
	if ( 'kept' === $result['action'] ) {
		$wpdb->update( $table, array( 'crm_status' => 'kept', 'crm_error' => '', 'updated_ms' => lsr_now_ms() ), array( 'id' => $lead_id ) );
		lsr_event( $visitor, $batch, 'hubspot', 'skip', 'Already in HubSpot. Left unchanged.', 'This demo did not create that record, so it will not edit or delete it.' );
		return 'kept';
	}
	$wpdb->update( $table, array(
		'crm_status' => 'sent',
		'crm_error'  => '',
		'hubspot_id' => $result['id'],
		'crm_mode'   => lsr_hubspot_is_real() ? 'real' : 'sim',
		'updated_ms' => lsr_now_ms(),
	), array( 'id' => $lead_id ) );
	lsr_event( $visitor, $batch, 'hubspot', 'ok', 'created' === $result['action'] ? 'Added to HubSpot' : 'Updated in HubSpot', $label );
	return 'sent';
}

function lsr_lock_names( $scope, array $data ) {
	$names = array( "email|$scope|" . $data['email'] );
	if ( $data['phone'] ) {
		$names[] = "phone|$scope|" . $data['phone'];
	}
	sort( $names );
	return $names;
}

/**
 * Run a validated quote request through every step.
 *
 * @return array|WP_Error
 */
function lsr_process( $visitor, array $data, $token, $source_url ) {
	global $wpdb;
	$scope = lsr_demo_mode() ? $visitor : 'site';
	$subs  = lsr_table( 'submissions' );
	$leads = lsr_table( 'leads' );
	$batch = hash( 'sha256', $visitor . '|' . $token );

	// 1. Claim this exact form send. A double click sends the same token twice; only the first one does the work.
	$claimed = $wpdb->query( $wpdb->prepare(
		"INSERT IGNORE INTO $subs (token, visitor, status, lead_id, result, created_ms) VALUES (%s, %s, 'processing', 0, '', %d)",
		$batch, $visitor, lsr_now_ms()
	) );
	if ( 1 !== (int) $claimed ) {
		for ( $i = 0; $i < 130; $i++ ) {
			$row = $wpdb->get_row( $wpdb->prepare( "SELECT status, result FROM $subs WHERE token = %s", $batch ) );
			if ( $row && 'done' === $row->status ) {
				lsr_event( $visitor, $batch, 'repeat', 'skip', 'Same form sent twice. The second copy was ignored.' );
				return array_merge( json_decode( $row->result, true ), array( 'repeat_click' => true ) );
			}
			usleep( 150000 );
		}
		return new WP_Error( 'lsr_busy', 'That request is still being handled. Give it a moment.', array( 'status' => 409 ) );
	}
	lsr_event( $visitor, $batch, 'saved', 'ok', 'Request saved on the website' );

	$locks = lsr_lock_names( $scope, $data );
	$held  = array();
	try {
		foreach ( $locks as $lock ) {
			if ( ! lsr_lock( $lock ) ) {
				$wpdb->delete( $subs, array( 'token' => $batch ) );
				return new WP_Error( 'lsr_busy', 'The site is busy. Please send it again.', array( 'status' => 503 ) );
			}
			$held[] = $lock;
		}

		// 2. Duplicate check: same email first, then same phone.
		$matched = 'email';
		$lead    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $leads WHERE scope = %s AND email_norm = %s", $scope, $data['email'] ) );
		if ( ! $lead && $data['phone'] ) {
			$matched = 'phone number';
			$lead    = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $leads WHERE scope = %s AND phone_norm = %s ORDER BY id LIMIT 1", $scope, $data['phone'] ) );
		}
		$row = array(
			'visitor'     => $visitor,
			'name'        => $data['name'],
			'email_norm'  => $data['email'],
			'phone_norm'  => $data['phone'],
			'address'     => $data['address'],
			'service'     => $data['service'],
			'message'     => $data['message'],
			'crm_status'  => 'pending',
			'updated_ms'  => lsr_now_ms(),
		);
		if ( $lead ) {
			// An unticked box on a repeat request does not erase a permission given earlier.
			$row['consent_sms']  = ( $data['consent'] || $lead->consent_sms ) ? 1 : 0;
			$row['submit_count'] = (int) $lead->submit_count + 1;
			if ( ! $data['phone'] ) {
				$row['phone_norm'] = $lead->phone_norm;
			}
			$wpdb->update( $leads, $row, array( 'id' => $lead->id ) );
			$lead_id = (int) $lead->id;
			$outcome = 'updated';
			lsr_event( $visitor, $batch, 'dedupe', 'ok', 'Already a customer, updated', "Matched by $matched. No second record." );
		} else {
			$row['scope']        = $scope;
			$row['consent_sms']  = $data['consent'] ? 1 : 0;
			$row['submit_count'] = 1;
			$row['created_ms']   = lsr_now_ms();
			if ( ! $wpdb->insert( $leads, $row ) ) {
				$wpdb->delete( $subs, array( 'token' => $batch ) );
				return new WP_Error( 'lsr_save', 'The request could not be saved. Please try again.', array( 'status' => 500 ) );
			}
			$lead_id = (int) $wpdb->insert_id;
			$outcome = 'new';
			lsr_event( $visitor, $batch, 'dedupe', 'ok', 'Checked for duplicates: new customer' );
		}
		$wpdb->update( $subs, array( 'lead_id' => $lead_id ), array( 'token' => $batch ) );

		// 3. HubSpot. A failure does not stop the steps below.
		$synced = lsr_sync_lead( $lead_id, $visitor, $batch );

		// 4. Alert the owner.
		$owner = sprintf(
			'%s: %s, %s. %s',
			'new' === $outcome ? 'New quote request' : 'Repeat request',
			$data['name'],
			$data['service'],
			$data['phone'] ? 'Call ' . lsr_format_phone( $data['phone'] ) : 'Email ' . $data['email']
		);
		lsr_text( $visitor, $lead_id, 'owner', '2085550100', $owner );
		lsr_event( $visitor, $batch, 'owner_text', 'sim', 'Owner texted', 'Simulated. See the on-screen phone.' );

		// 5. Write down the permission answer, yes or no, before any text to the customer.
		$wpdb->insert( lsr_table( 'consent' ), array(
			'visitor'    => $visitor,
			'lead_id'    => $lead_id,
			'consented'  => $data['consent'] ? 1 : 0,
			'phone'      => $data['phone'],
			'wording'    => lsr_consent_text(),
			'version'    => LSR_CONSENT_VERSION,
			'source_url' => mb_substr( $source_url, 0, 255 ),
			'ip_hash'    => lsr_ip_hash(),
			'user_agent' => mb_substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ?? '' ) ), 0, 255 ),
			'at_ms'      => lsr_now_ms(),
		) );
		lsr_event( $visitor, $batch, 'consent', 'ok', 'Texting permission recorded: ' . ( $data['consent'] ? 'yes' : 'no' ) );

		// 6. Text the customer only with permission given on this request.
		if ( $data['consent'] && $data['phone'] ) {
			$first = strtok( $data['name'], ' ' );
			lsr_text( $visitor, $lead_id, 'customer', $data['phone'], "Larkspur & Slate: Thanks $first, we got your request and will call to set up a visit. Msg frequency varies. Msg & data rates may apply. Reply STOP to opt out, HELP for help." );
			lsr_event( $visitor, $batch, 'customer_text', 'sim', 'Confirmation texted to the customer', 'Simulated' );
		} else {
			lsr_event( $visitor, $batch, 'customer_text', 'skip', 'No text to the customer', $data['consent'] ? 'No phone number given.' : 'The permission box was not ticked.' );
		}

		$result = array( 'outcome' => $outcome, 'hubspot' => $synced, 'batch' => $batch );
		$wpdb->update( $subs, array( 'status' => 'done', 'result' => wp_json_encode( $result ) ), array( 'token' => $batch ) );
		return $result;
	} finally {
		foreach ( $held as $lock ) {
			lsr_unlock( $lock );
		}
	}
}

/** Try HubSpot again for a lead in the failed list. */
function lsr_resend( $visitor, $lead_id ) {
	global $wpdb;
	$leads = lsr_table( 'leads' );
	$lead  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $leads WHERE id = %d AND visitor = %s", $lead_id, $visitor ) );
	if ( ! $lead ) {
		return new WP_Error( 'lsr_missing', 'That lead was not found.', array( 'status' => 404 ) );
	}
	$lock = 'email|' . $lead->scope . '|' . $lead->email_norm;
	if ( ! lsr_lock( $lock ) ) {
		return new WP_Error( 'lsr_busy', 'That lead is being sent right now.', array( 'status' => 409 ) );
	}
	try {
		$status = $wpdb->get_var( $wpdb->prepare( "SELECT crm_status FROM $leads WHERE id = %d", $lead_id ) );
		if ( 'sent' === $status ) {
			return array( 'hubspot' => 'sent' );
		}
		$batch = hash( 'sha256', $visitor . '|resend|' . $lead_id . '|' . lsr_now_ms() );
		lsr_event( $visitor, $batch, 'resend', 'ok', 'Resend pressed for ' . $lead->name );
		return array( 'hubspot' => lsr_sync_lead( $lead_id, $visitor, $batch ) );
	} finally {
		lsr_unlock( $lock );
	}
}
