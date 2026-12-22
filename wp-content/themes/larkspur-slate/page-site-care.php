<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<div class="wrap page-title"><h1>Site care</h1></div>
<div class="wrap" style="padding:0 0 70px">
	<?php while ( have_posts() ) { the_post(); the_content(); } ?>
</div>
<?php
get_footer();
