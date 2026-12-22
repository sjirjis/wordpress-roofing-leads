<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
$services = array(
	array( 'Roof replacement', 'A new roof with the old one hauled away.', array( 'Architectural shingle', 'Standing seam metal', 'Slate and cedar shake', 'Ventilation and flashing' ) ),
	array( 'Leak and storm repair', 'We find the source, show you photos and fix it.', array( 'Missing or cracked shingles', 'Chimney and skylight leaks', 'Emergency tarping', 'Insurance photo report' ) ),
	array( 'Siding, windows and gutters', 'The other half of keeping water out.', array( 'Lap and board-and-batten siding', 'Window replacement', 'Seamless gutters', 'Trim and soffit repair' ) ),
	array( 'Kitchen and bath remodels', 'One contact and a schedule you can read.', array( 'Cabinets and counters', 'Tile work', 'Layout changes', 'Finish carpentry' ) ),
);
?>
<div class="wrap page-title"><h1>Services</h1><p>Roofing first, plus the remodeling work our customers kept asking about.</p></div>
<section class="wrap" style="padding:20px 0 70px">
	<div class="services">
		<?php foreach ( $services as $s ) : ?>
			<div class="service"><h2 style="font-size:1.35rem"><?php echo esc_html( $s[0] ); ?></h2><p><?php echo esc_html( $s[1] ); ?></p>
				<ul><?php foreach ( $s[2] as $item ) { echo '<li>' . esc_html( $item ) . '</li>'; } ?></ul></div>
		<?php endforeach; ?>
	</div>
</section>
<section class="section sand"><div class="wrap">
	<h2>How a job goes</h2>
	<ol class="steps">
		<li><strong>Ask</strong>Send the quote form. It takes a minute.</li>
		<li><strong>Visit</strong>We look, measure and photograph.</li>
		<li><strong>Quote</strong>You get the price and materials in writing.</li>
		<li><strong>Build</strong>Work, daily cleanup, final walkthrough.</li>
	</ol>
</div></section>
<section class="cta-band"><div class="wrap"><h2>Tell us about your roof.</h2><a class="btn" href="<?php echo esc_url( lsr_page_url( 'get-a-quote' ) ); ?>">Get a free quote</a></div></section>
<?php
get_footer();
