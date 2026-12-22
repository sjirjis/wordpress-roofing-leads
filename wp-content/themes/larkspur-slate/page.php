<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
while ( have_posts() ) :
	the_post();
	?>
	<div class="wrap page-title"><h1><?php the_title(); ?></h1></div>
	<div class="wrap prose"><?php the_content(); ?></div>
	<?php
endwhile;
get_footer();
