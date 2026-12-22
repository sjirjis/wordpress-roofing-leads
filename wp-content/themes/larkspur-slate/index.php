<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<div class="wrap page-title"><h1><?php echo is_404() ? 'Page not found' : 'Larkspur &amp; Slate'; ?></h1>
<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>">Back to the home page</a></p></div>
<div style="height:200px"></div>
<?php
get_footer();
