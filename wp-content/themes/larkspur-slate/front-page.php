<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<section class="hero">
	<img class="art" src="<?php echo lsr_art( 'hero' ); // phpcs:ignore ?>" alt="A house with a new slate-grey roof at dusk" width="1200" height="800">
	<div class="wrap">
		<p class="kicker">Serving Alder Hollow and nearby</p>
		<h1>A roof you can stop thinking about.</h1>
		<p>Roof replacement, repairs and remodeling, with a written quote and a crew that cleans up after itself.</p>
		<div class="actions">
			<a class="btn" href="<?php echo esc_url( lsr_page_url( 'get-a-quote' ) ); ?>">Get a free quote</a>
			<a class="btn ghost on-dark" href="<?php echo esc_url( lsr_page_url( 'projects' ) ); ?>">See our work</a>
		</div>
	</div>
</section>
<div class="trust"><ul class="wrap">
	<li><strong>Written quotes</strong><span>You see the price and the materials before we start.</span></li>
	<li><strong>One point of contact</strong><span>The same person from first visit to last nail.</span></li>
	<li><strong>Daily cleanup</strong><span>Magnet sweep of the yard and driveway every evening.</span></li>
</ul></div>

<section class="section"><div class="wrap">
	<div class="section-head"><h2>What we do</h2><a href="<?php echo esc_url( lsr_page_url( 'services' ) ); ?>">All services</a></div>
	<div class="services">
		<div class="service"><h3>Roof replacement</h3><p>Shingle, standing seam metal, slate and cedar shake.</p></div>
		<div class="service"><h3>Leak and storm repair</h3><p>Photos of the problem, then a fix. Tarps the same day when we can.</p></div>
		<div class="service"><h3>Siding, windows and gutters</h3><p>The rest of what keeps water out, done by one crew.</p></div>
		<div class="service"><h3>Kitchen and bath remodels</h3><p>Layout, cabinets, tile and finish work with a schedule you can read.</p></div>
	</div>
</div></section>

<section class="section sand"><div class="wrap">
	<div class="section-head"><h2>Recent projects</h2><a href="<?php echo esc_url( lsr_page_url( 'projects' ) ); ?>">All projects</a></div>
	<div class="gallery feature">
		<?php foreach ( array_slice( lsr_projects(), 1, 3 ) as $p ) { lsr_figure( $p ); } ?>
	</div>
</div></section>

<section class="section"><div class="wrap">
	<div class="section-head"><h2>What neighbors say</h2><a href="<?php echo esc_url( lsr_page_url( 'reviews' ) ); ?>">More sample reviews</a></div>
	<?php lsr_review_cards( 3 ); ?>
</div></section>

<section class="cta-band"><div class="wrap">
	<h2>Roof on your mind?</h2>
	<a class="btn" href="<?php echo esc_url( lsr_page_url( 'get-a-quote' ) ); ?>">Get a free quote</a>
</div></section>
<?php
get_footer();
