<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
</main>
<aside class="upwork"><div class="wrap">
	<p><strong>Want a site that does this for your business?</strong> This demo shows a website that catches every lead and follows up on its own.</p>
	<a class="btn" href="<?php echo esc_url( lsr_upwork_url() ); ?>" rel="noopener">Message me on Upwork</a>
</div></aside>
<footer class="site-foot"><div class="wrap">
	<div class="cols">
		<div>
			<h2>Larkspur &amp; Slate Roofing &amp; Remodeling</h2>
			<p>A made-up company in the made-up town of Alder Hollow.<br>(208) 555-0142. Monday to Friday, 7 to 5.</p>
		</div>
		<ul>
			<li><a href="<?php echo esc_url( lsr_page_url( 'services' ) ); ?>">Services</a></li>
			<li><a href="<?php echo esc_url( lsr_page_url( 'projects' ) ); ?>">Past projects</a></li>
			<li><a href="<?php echo esc_url( lsr_page_url( 'get-a-quote' ) ); ?>">Get a quote</a></li>
		</ul>
		<ul>
			<li><a href="<?php echo esc_url( lsr_page_url( 'how-it-works' ) ); ?>">How it works</a></li>
			<li><a href="<?php echo esc_url( lsr_page_url( 'privacy' ) ); ?>">Privacy</a></li>
			<li><a href="<?php echo esc_url( lsr_page_url( 'texting-terms' ) ); ?>">Texting terms</a></li>
		</ul>
	</div>
	<p class="fine">Demo site. The business, people, addresses, projects and reviews are invented.</p>
</div></footer>
<?php wp_footer(); ?>
</body>
</html>
