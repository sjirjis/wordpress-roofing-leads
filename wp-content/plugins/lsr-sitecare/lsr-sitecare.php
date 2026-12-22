<?php
/**
 * Plugin Name: LSR Site Care
 * Description: Nightly cleanup of disposable clutter, plus a Site care page showing disk use, the last cleanup and the next run.
 * Version: 1.0.1
 * Requires at least: 6.4
 * Requires PHP: 7.4
 *
 * Removes only: post revisions older than 30 days, expired transients, posts and comments that have sat in the
 * trash or spam for 7 days, and this demo's own temporary files.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LSR_CARE_FILE', __FILE__ );
define( 'LSR_CARE_TMP', 'lsr-demo-temp' );
define( 'LSR_CARE_MARK', '_lsr_demo_clutter' );

function lsr_care_demo() {
	return ! defined( 'LSR_DEMO_MODE' ) || (bool) LSR_DEMO_MODE;
}

function lsr_care_tmp_dir() {
	$up = wp_upload_dir();
	return trailingslashit( $up['basedir'] ) . LSR_CARE_TMP;
}

function lsr_care_schedule() {
	if ( ! wp_next_scheduled( 'lsr_care_cleanup' ) ) {
		$next = new DateTime( 'tomorrow 03:30', wp_timezone() );
		wp_schedule_event( $next->getTimestamp(), 'daily', 'lsr_care_cleanup' );
	}
}
add_action( 'init', 'lsr_care_schedule' );
add_action( 'lsr_care_cleanup', 'lsr_care_run' );
// After the nightly erase, put fresh sample clutter back so the next visitor has something to clean.
add_action( 'lsr_after_reset_all', 'lsr_care_seed' );

register_activation_hook( __FILE__, function () {
	if ( ! get_page_by_path( 'site-care' ) ) {
		wp_insert_post( array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'post_name'      => 'site-care',
			'post_title'     => 'Site care',
			'post_content'   => '[lsr_site_care]',
			'comment_status' => 'closed',
		) );
	}
	lsr_care_schedule();
	if ( lsr_care_demo() ) {
		lsr_care_seed();
	}
} );
register_deactivation_hook( __FILE__, function () {
	wp_clear_scheduled_hook( 'lsr_care_cleanup' );
} );

/** Do one cleanup and remember what was removed. */
function lsr_care_run() {
	global $wpdb;
	$removed = array( 'revisions' => 0, 'transients' => 0, 'trashed' => 0, 'comments' => 0, 'files' => 0, 'bytes' => 0 );
	$names   = array();
	$old_rev = gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS );
	$old_bin = time() - 7 * DAY_IN_SECONDS;

	$revisions = $wpdb->get_results( $wpdb->prepare(
		"SELECT ID, post_parent, post_name FROM $wpdb->posts WHERE post_type = 'revision' AND post_modified_gmt < %s AND post_name NOT LIKE %s LIMIT 500",
		$old_rev, '%' . $wpdb->esc_like( 'autosave' ) . '%'
	) );
	foreach ( $revisions as $rev ) {
		$demo = (bool) get_post_meta( $rev->post_parent, LSR_CARE_MARK, true );
		if ( wp_delete_post_revision( $rev->ID ) ) {
			++$removed['revisions'];
			if ( $demo ) {
				$names[] = 'Old revision of the demo draft page (#' . (int) $rev->ID . ')';
			}
		}
	}

	$expired = (int) $wpdb->get_var( $wpdb->prepare(
		"SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE %s AND option_value < %d",
		$wpdb->esc_like( '_transient_timeout_' ) . '%', time()
	) );
	delete_expired_transients( true );
	$removed['transients'] = $expired;

	$trashed = get_posts( array(
		'post_type'   => 'any',
		'post_status' => 'trash',
		'numberposts' => 200,
		'fields'      => 'ids',
		'meta_query'  => array( array( 'key' => '_wp_trash_meta_time', 'value' => $old_bin, 'compare' => '<', 'type' => 'NUMERIC' ) ),
	) );
	foreach ( $trashed as $id ) {
		$title = get_post_meta( $id, LSR_CARE_MARK, true ) ? get_the_title( $id ) : '';
		if ( wp_delete_post( $id, true ) ) {
			++$removed['trashed'];
			if ( $title ) {
				$names[] = 'Trashed page: ' . $title;
			}
		}
	}

	foreach ( array( 'spam', 'trash' ) as $status ) {
		$comments = get_comments( array( 'status' => $status, 'number' => 500, 'date_query' => array( array( 'column' => 'comment_date_gmt', 'before' => gmdate( 'Y-m-d H:i:s', $old_bin ) ) ) ) );
		foreach ( $comments as $c ) {
			if ( wp_delete_comment( $c->comment_ID, true ) ) {
				++$removed['comments'];
			}
		}
	}

	// Only files this plugin created: fixed folder, fixed name pattern, no links.
	foreach ( (array) glob( lsr_care_tmp_dir() . '/lsr-demo-*.tmp' ) as $file ) {
		if ( is_file( $file ) && ! is_link( $file ) ) {
			$size = (int) filesize( $file );
			wp_delete_file( $file );
			if ( ! file_exists( $file ) ) {
				++$removed['files'];
				$removed['bytes'] += $size;
				$names[]           = 'Temporary file ' . basename( $file ) . ' (' . size_format( $size ) . ')';
			}
		}
	}

	update_option( 'lsr_care_last', array( 'at' => time(), 'removed' => $removed, 'names' => array_slice( $names, 0, 30 ) ), false );
	delete_transient( 'lsr_care_disk' );
	return $removed;
}

/** Make harmless, clearly labeled clutter so the cleanup has something to show. */
function lsr_care_seed() {
	global $wpdb;
	if ( ! lsr_care_demo() ) {
		return;
	}
	$past = gmdate( 'Y-m-d H:i:s', time() - 45 * DAY_IN_SECONDS );

	$parent = get_posts( array( 'post_type' => 'page', 'post_status' => 'draft', 'meta_key' => LSR_CARE_MARK, 'meta_value' => 'parent', 'numberposts' => 1 ) );
	$parent = $parent ? $parent[0]->ID : wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => 'Demo draft (sample clutter)', 'meta_input' => array( LSR_CARE_MARK => 'parent' ) ) );
	$have   = count( wp_get_post_revisions( $parent ) );
	for ( $i = $have; $i < 3; $i++ ) {
		wp_update_post( array( 'ID' => $parent, 'post_content' => 'Sample edit ' . wp_generate_password( 8, false ) ) );
	}
	$wpdb->query( $wpdb->prepare( "UPDATE $wpdb->posts SET post_date = %s, post_date_gmt = %s, post_modified = %s, post_modified_gmt = %s WHERE post_type = 'revision' AND post_parent = %d", $past, $past, $past, $past, $parent ) );
	clean_post_cache( $parent );

	$trash = get_posts( array( 'post_type' => 'page', 'post_status' => 'trash', 'meta_key' => LSR_CARE_MARK, 'meta_value' => 'trash', 'numberposts' => 5 ) );
	for ( $i = count( $trash ); $i < 2; $i++ ) {
		$id = wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'draft', 'post_title' => $i ? 'Old spring offer' : 'Unused contact page', 'meta_input' => array( LSR_CARE_MARK => 'trash' ) ) );
		wp_trash_post( $id );
		update_post_meta( $id, '_wp_trash_meta_time', time() - 20 * DAY_IN_SECONDS );
	}

	for ( $i = 0; $i < 3; $i++ ) {
		$cid = wp_insert_comment( array( 'comment_post_ID' => $parent, 'comment_content' => 'Sample spam comment', 'comment_author' => 'Sample spammer', 'comment_date' => $past, 'comment_date_gmt' => $past ) );
		wp_spam_comment( $cid );
	}

	foreach ( array( 'lsr_demo_old_a', 'lsr_demo_old_b' ) as $key ) {
		set_transient( $key, str_repeat( 'x', 200 ), HOUR_IN_SECONDS );
		update_option( '_transient_timeout_' . $key, time() - HOUR_IN_SECONDS );
	}

	$dir = lsr_care_tmp_dir();
	wp_mkdir_p( $dir );
	foreach ( array( 'export' => 420, 'resize' => 260, 'backup' => 900 ) as $name => $kb ) {
		file_put_contents( "$dir/lsr-demo-$name.tmp", str_repeat( '0', $kb * 1024 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	}
	delete_transient( 'lsr_care_disk' );
}

function lsr_care_dir_size( $dir ) {
	if ( ! is_dir( $dir ) ) {
		return 0;
	}
	$total = 0;
	try {
		$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD );
		foreach ( $it as $f ) {
			if ( $f->isFile() && ! $f->isLink() ) {
				$total += $f->getSize();
			}
		}
	} catch ( Exception $e ) {
		return $total;
	}
	return $total;
}

/** Sizes of the WordPress folders, remembered for five minutes. */
function lsr_care_disk() {
	$cached = get_transient( 'lsr_care_disk' );
	if ( is_array( $cached ) ) {
		return $cached;
	}
	$up   = wp_upload_dir();
	$disk = array(
		'WordPress itself'      => lsr_care_dir_size( ABSPATH . 'wp-admin' ) + lsr_care_dir_size( ABSPATH . WPINC ),
		'Themes'                => lsr_care_dir_size( get_theme_root() ),
		'Plugins'               => lsr_care_dir_size( WP_PLUGIN_DIR ),
		'Uploads and pictures'  => lsr_care_dir_size( $up['basedir'] ),
	);
	set_transient( 'lsr_care_disk', $disk, 5 * MINUTE_IN_SECONDS );
	return $disk;
}

add_action( 'rest_api_init', function () {
	// Demo visitors may press the buttons; on a real site only administrators can.
	$permission = function ( WP_REST_Request $request ) {
		if ( ! lsr_care_demo() ) {
			return current_user_can( 'manage_options' );
		}
		return (bool) wp_verify_nonce( (string) $request->get_header( 'x_wp_nonce' ), 'wp_rest' );
	};
	// The page asks for this when it opens, because many hosts serve a saved copy of the page itself.
	register_rest_route( 'lsr-care/v1', '/report', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => 'lsr_care_reply',
	) );
	foreach ( array( 'run' => 'lsr_care_run', 'clutter' => 'lsr_care_seed' ) as $route => $fn ) {
		register_rest_route( 'lsr-care/v1', '/' . $route, array(
			'methods'             => 'POST',
			'permission_callback' => $permission,
			'callback'            => function () use ( $fn ) {
				if ( get_transient( 'lsr_care_busy' ) ) {
					return new WP_Error( 'lsr_busy', 'Someone just pressed that. Wait a few seconds.', array( 'status' => 429 ) );
				}
				set_transient( 'lsr_care_busy', 1, 5 );
				call_user_func( $fn );
				return lsr_care_reply();
			},
		) );
	}
} );

/** The current report and a fresh security code, never stored by a cache. */
function lsr_care_reply() {
	$res = rest_ensure_response( array( 'ok' => true, 'html' => lsr_care_html(), 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
	$res->header( 'Cache-Control', 'no-store, private' );
	return $res;
}

add_shortcode( 'lsr_site_care', function () {
	$url = plugin_dir_url( LSR_CARE_FILE ) . 'assets/';
	wp_enqueue_style( 'lsr-care', $url . 'sitecare.css', array(), filemtime( __DIR__ . '/assets/sitecare.css' ) );
	wp_enqueue_script( 'lsr-care', $url . 'sitecare.js', array(), filemtime( __DIR__ . '/assets/sitecare.js' ), true );
	wp_localize_script( 'lsr-care', 'LSRCare', array( 'api' => esc_url_raw( rest_url( 'lsr-care/v1/' ) ), 'nonce' => wp_create_nonce( 'wp_rest' ) ) );
	return '<div class="care">' . lsr_care_html() . '</div>';
} );

function lsr_care_html() {
	$disk  = lsr_care_disk();
	$total = max( 1, array_sum( $disk ) );
	$last  = get_option( 'lsr_care_last' );
	$next  = wp_next_scheduled( 'lsr_care_cleanup' );
	$fmt   = get_option( 'date_format' ) . ', g:i a';

	ob_start();
	?>
		<p>Websites collect clutter and slow down or run out of space. This one tidies itself every night and shows you what it did.</p>
		<div class="care-grid">
			<section class="care-card">
				<h2>Disk space used</h2>
				<p class="care-big"><?php echo esc_html( size_format( array_sum( $disk ), 1 ) ); ?></p>
				<ul>
					<?php foreach ( $disk as $label => $bytes ) : ?>
						<li><span><?php echo esc_html( $label ); ?></span><span><?php echo esc_html( size_format( $bytes, 1 ) ?: '0 B' ); ?></span>
							<i style="width:<?php echo esc_attr( max( 1, round( 100 * $bytes / $total ) ) ); ?>%"></i></li>
					<?php endforeach; ?>
				</ul>
			</section>
			<section class="care-card">
				<h2>Last cleanup removed</h2>
				<?php if ( ! $last ) : ?>
					<p>No cleanup has run yet. Press <strong>Run cleanup now</strong>.</p>
				<?php else : $r = $last['removed']; ?>
					<p class="care-when"><?php echo esc_html( wp_date( $fmt, $last['at'] ) ); ?></p>
					<ul class="care-counts">
						<li><span>Old page revisions</span><b><?php echo (int) $r['revisions']; ?></b></li>
						<li><span>Expired temporary database entries</span><b><?php echo (int) $r['transients']; ?></b></li>
						<li><span>Items sitting in the trash</span><b><?php echo (int) $r['trashed']; ?></b></li>
						<li><span>Spam and trashed comments</span><b><?php echo (int) $r['comments']; ?></b></li>
						<li><span>Temporary files</span><b><?php echo (int) $r['files']; ?></b></li>
						<li><span>File space freed</span><b><?php echo esc_html( $r['bytes'] ? size_format( $r['bytes'], 1 ) : '0 B' ); ?></b></li>
					</ul>
					<?php if ( $last['names'] ) : ?>
						<details><summary>Show the sample items removed</summary><ul>
							<?php foreach ( $last['names'] as $name ) { echo '<li>' . esc_html( $name ) . '</li>'; } ?>
						</ul></details>
					<?php endif; ?>
				<?php endif; ?>
			</section>
			<section class="care-card">
				<h2>Next cleanup</h2>
				<p class="care-next"><?php echo $next ? esc_html( wp_date( $fmt, $next ) ) : 'Not scheduled'; ?></p>
				<p>Runs every night. It only removes things that are clearly disposable: old revisions, expired entries, week-old trash and spam, and its own temporary files.</p>
				<?php if ( lsr_care_demo() || current_user_can( 'manage_options' ) ) : ?>
					<div class="care-actions">
						<button type="button" class="btn small" data-care="run">Run cleanup now</button>
						<?php if ( lsr_care_demo() ) : ?>
							<button type="button" class="btn ghost small" data-care="clutter">Add sample clutter</button>
						<?php endif; ?>
					</div>
					<p id="care-msg" role="status" aria-live="polite"></p>
				<?php endif; ?>
			</section>
		</div>
	<?php
	return ob_get_clean();
}
