<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<div class="wrap page-title" style="padding-top:36px"><h1>Get a free quote</h1><p>Tell us what is going on and we will set up a visit.</p></div>
<div class="wrap" style="padding:14px 0 64px">
	<?php while ( have_posts() ) { the_post(); the_content(); } ?>
</div>
<?php
get_footer();
