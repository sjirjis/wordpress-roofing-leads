<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<div class="wrap page-title"><h1>Past projects</h1><p>Sample projects for a made-up company. The pictures are original illustrations, not photos of real homes.</p></div>
<section class="wrap" style="padding:20px 0 76px"><div class="gallery">
	<?php foreach ( lsr_projects() as $p ) { lsr_figure( $p ); } ?>
</div></section>
<section class="cta-band"><div class="wrap"><h2>Want yours next?</h2><a class="btn" href="<?php echo esc_url( lsr_page_url( 'get-a-quote' ) ); ?>">Get a free quote</a></div></section>
<?php
get_footer();
