<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
get_header();
?>
<div class="wrap page-title"><h1>How it works</h1><p>What happens after someone asks for a quote, in plain words.</p></div>
<div class="wrap narrow prose">
	<ol>
		<li><strong>Saved.</strong> The request is stored on the website first, so it cannot get lost.</li>
		<li><strong>Checked for duplicates.</strong> If the email or phone number is already on file, the record is updated instead of added twice.</li>
		<li><strong>Sent to the customer list.</strong> It goes to HubSpot, a popular customer tracking system. If HubSpot is down, the lead waits in a failed list until it is sent again.</li>
		<li><strong>Owner texted.</strong> The owner gets an alert right away.</li>
		<li><strong>Permission recorded.</strong> Whether the customer agreed to texts is written down with the exact words they saw. No agreement, no text to the customer.</li>
	</ol>
	<h2>What is real and what is simulated</h2>
	<div class="table-scroll"><table>
		<tr><th>Part</th><th>In this demo</th></tr>
		<tr><td>Website, quote form, duplicate check, failed list, permission log, cleanup</td><td>Real, running on WordPress</td></tr>
		<tr><td>HubSpot</td><td><?php echo esc_html( function_exists( 'lsr_hubspot_mode_label' ) ? lsr_hubspot_mode_label() : 'Simulated' ); ?></td></tr>
		<tr><td>Text messages</td><td>Simulated. They appear on an on-screen phone. Nothing is sent.</td></tr>
	</table></div>
	<h2>Your privacy here</h2>
	<p>You only see what you sent. The form accepts made-up contact details only, and everything is erased every night. <a href="<?php echo esc_url( lsr_page_url( 'privacy' ) ); ?>">Privacy page</a>.</p>
	<p><a class="btn" href="<?php echo esc_url( lsr_page_url( 'get-a-quote' ) ); ?>">Try it</a></p>
</div>
<?php
get_footer();
