<?php
/**
 * Larkspur & Slate theme.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'after_setup_theme', function () {
	add_theme_support( 'title-tag' );
	add_theme_support( 'html5', array( 'style', 'script' ) );
} );

add_action( 'wp_enqueue_scripts', function () {
	$dir = get_stylesheet_directory();
	wp_enqueue_style( 'larkspur-slate', get_stylesheet_uri(), array(), filemtime( $dir . '/style.css' ) );
	wp_enqueue_script( 'larkspur-slate', get_stylesheet_directory_uri() . '/assets/site.js', array(), filemtime( $dir . '/assets/site.js' ), true );
	wp_enqueue_style( 'larkspur-tour', get_stylesheet_directory_uri() . '/assets/tour/tour.css', array(), filemtime( $dir . '/assets/tour/tour.css' ) );
	wp_enqueue_script( 'larkspur-tour', get_stylesheet_directory_uri() . '/assets/tour/tour.js', array(), filemtime( $dir . '/assets/tour/tour.js' ), true );
} );

/** Address of the portfolio homepage this demo links back to. */
function lsr_portfolio_url() {
	if ( is_multisite() && ! is_main_site() ) {
		return apply_filters( 'lsr_portfolio_url', network_home_url( '/' ) ); // The portfolio is the network's main site.
	}
	$url = defined( 'LSR_PORTFOLIO_URL' ) ? LSR_PORTFOLIO_URL : ( 'localhost' === wp_parse_url( home_url(), PHP_URL_HOST ) ? 'http://localhost:4310/' : 'https://steven-portfolio.steven-cc4.workers.dev/' );
	return apply_filters( 'lsr_portfolio_url', $url );
}

/** Upwork profile link used by the "Message me on Upwork" button. */
function lsr_upwork_url() {
	$url = defined( 'LSR_UPWORK_URL' ) ? LSR_UPWORK_URL : 'https://www.upwork.com/freelancers/~01fefd062f114e8558';
	return apply_filters( 'lsr_upwork_url', $url );
}

function lsr_page_url( $slug ) {
	return home_url( '/' . $slug . '/' );
}

function lsr_art( $name ) {
	return esc_url( get_stylesheet_directory_uri() . '/assets/img/' . $name . '.svg' );
}

function lsr_projects() {
	return array(
		array( 'project-architectural', 'Full replacement, Juniper Lane', 'Architectural shingles, new flashing and ridge vent. Three days.', 'House with a new brown shingle roof' ),
		array( 'project-metal', 'Standing seam metal, Orchard Road', 'A farmhouse roof built to shed heavy snow.', 'White farmhouse with a green metal roof' ),
		array( 'project-slate', 'Slate repair, Bell Street', 'Forty cracked slates replaced and color matched.', 'Close view of a blue-grey slate roof with a dormer' ),
		array( 'project-cedar', 'Cedar shake, Hollow Creek', 'Hand-split shakes and copper valleys.', 'Close view of a cedar shake roof with a dormer' ),
		array( 'project-siding', 'Siding and windows, Fern Court', 'New lap siding, trim and five windows.', 'Blue house with new siding and a yellow door' ),
		array( 'project-kitchen', 'Kitchen remodel, Alder Court', 'New cabinets, tile wall and island.', 'Remodeled kitchen with dark blue cabinets' ),
	);
}

function lsr_figure( $p ) {
	printf(
		'<figure><img src="%s" alt="%s" width="1200" height="800" loading="lazy"><figcaption><strong>%s</strong><span>%s</span></figcaption></figure>',
		lsr_art( $p[0] ), // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in lsr_art().
		esc_attr( $p[3] ),
		esc_html( $p[1] ),
		esc_html( $p[2] )
	);
}

function lsr_reviews() {
	return array(
		array( 'They found the leak two other people missed, showed me photos, and fixed it the same week.', 'Dana R., Juniper Lane' ),
		array( 'The crew cleaned up every evening. We never found a single nail in the driveway.', 'Marcus T., Orchard Road' ),
		array( 'The quote was clear, the price did not change, and someone always called me back.', 'Priya S., Fern Court' ),
		array( 'Our kitchen was done when they said it would be. That alone was worth it.', 'Luis and Kim A., Alder Court' ),
		array( 'Honest about what could wait. We repaired this year and will replace later.', 'Helen B., Bell Street' ),
		array( 'Good communication from the first visit to the final walkthrough.', 'Sam O., Hollow Creek' ),
	);
}

function lsr_review_cards( $limit ) {
	echo '<div class="reviews">';
	foreach ( array_slice( lsr_reviews(), 0, $limit ) as $r ) {
		echo '<blockquote class="review"><p><span class="tag">Sample review</span></p><p>' . esc_html( $r[0] ) . '</p><footer>' . esc_html( $r[1] ) . '</footer></blockquote>';
	}
	echo '</div>';
}

/** Create the marketing pages the first time the theme is switched on. */
add_action( 'after_switch_theme', function () {
	$pages = array(
		'home'         => array( 'Home', '' ),
		'services'     => array( 'Services', '' ),
		'projects'     => array( 'Past projects', '' ),
		'reviews'      => array( 'Reviews', '' ),
		'get-a-quote'  => array( 'Get a quote', '[lsr_quote]' ),
		'how-it-works' => array( 'How it works', '' ),
	);
	foreach ( $pages as $slug => $page ) {
		if ( ! get_page_by_path( $slug ) ) {
			wp_insert_post( array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'post_name'      => $slug,
				'post_title'     => $page[0],
				'post_content'   => $page[1],
				'comment_status' => 'closed',
			) );
		}
	}
	$home = get_page_by_path( 'home' );
	if ( $home ) {
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $home->ID );
	}
} );
