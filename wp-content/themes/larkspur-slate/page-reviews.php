<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<div class="wrap page-title"><h1>Reviews</h1><p>Every review here is a sample written for this demo. No real customer said these things.</p></div>
<section class="wrap" style="padding:20px 0 76px"><?php lsr_review_cards( 6 ); ?></section>
<?php
get_footer();
