<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?><!doctype html>
<html <?php language_attributes(); ?> class="js-off">
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>document.documentElement.classList.remove('js-off')</script>
<link rel="icon" href="<?php echo lsr_art( 'mark' ); // phpcs:ignore ?>" type="image/svg+xml">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<?php wp_body_open(); ?>
<a class="skip" href="#main">Skip to content</a>
<div class="demo-banner"><div class="wrap">
	<span><strong>Demo site.</strong> The business is made up.</span>
	<a class="tourlink" href="<?php echo esc_url( get_stylesheet_directory_uri() . '/assets/tour/tour.mp4' ); ?>">&#9654; Watch the tour (2:08)</a>
	<a href="<?php echo esc_url( lsr_portfolio_url() ); ?>">Back to portfolio</a>
</div></div>
<?php if ( is_front_page() ) : ?>
<section class="tourband" aria-labelledby="tourTitle" style="--t-ink:#1e2a36;--t-accent:#a54e27">
  <div class="tourwrap">
    <a class="tourplay" href="<?php echo esc_url( get_stylesheet_directory_uri() . '/assets/tour/' ); ?>tour.mp4" aria-label="Watch the video, 2:08"><img src="<?php echo esc_url( get_stylesheet_directory_uri() . '/assets/tour/' ); ?>tour.jpg" alt="" width="1280" height="720"><span class="tourbtn"><span aria-hidden="true">&#9654;</span> Watch the video <small>2:08</small></span></a>
    <div class="tourtext">
      <h2 id="tourTitle">What this could do for a business</h2>
      <ul><li>You hear about a new job right away</li><li>One record for each customer</li><li>A glitch doesn’t lose the lead</li></ul>
    </div>
  </div>
</section>
<?php endif; ?>
<header class="site-head"><div class="wrap">
	<a class="brand" href="<?php echo esc_url( home_url( '/' ) ); ?>">
		<img src="<?php echo lsr_art( 'mark' ); // phpcs:ignore ?>" alt="" width="46" height="46">
		<span>Larkspur &amp; Slate<small>Roofing &amp; Remodeling</small></span>
	</a>
	<button class="menu-btn" type="button" aria-expanded="false" aria-controls="site-nav">Menu</button>
	<nav class="nav" id="site-nav" aria-label="Main"><ul>
		<?php
		$items = array(
			''            => 'Home',
			'services'    => 'Services',
			'projects'    => 'Past projects',
			'reviews'     => 'Reviews',
			'site-care'   => 'Site care',
			'get-a-quote' => 'Get a quote',
		);
		foreach ( $items as $slug => $label ) {
			$current = ( '' === $slug ) ? is_front_page() : is_page( $slug );
			printf(
				'<li%s><a href="%s"%s>%s</a></li>',
				'get-a-quote' === $slug ? ' class="nav-cta"' : '',
				esc_url( '' === $slug ? home_url( '/' ) : lsr_page_url( $slug ) ),
				$current ? ' aria-current="page"' : '',
				esc_html( $label )
			);
		}
		?>
	</ul></nav>
</div></header>
<main id="main">
