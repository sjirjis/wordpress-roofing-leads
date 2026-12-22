<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="lsr<?php echo lsr_demo_mode() ? ' lsr-demo' : ''; ?>">
	<div class="lsr-formcol">
		<form class="lsr-form" id="lsr-form" novalidate>
			<?php if ( lsr_demo_mode() ) : ?>
				<p class="lsr-hint">Filled in with a made-up person. Just press <strong>Send my request</strong>.
					<button type="button" class="lsr-link" id="lsr-another">Use a different person</button></p>
			<?php endif; ?>
			<div class="lsr-field"><label for="lsr-name">Your name</label><input id="lsr-name" name="name" autocomplete="name" maxlength="80" required></div>
			<div class="lsr-row">
				<div class="lsr-field"><label for="lsr-email">Email</label><input id="lsr-email" name="email" type="email" autocomplete="email" maxlength="160" required></div>
				<div class="lsr-field"><label for="lsr-phone">Phone <span>(optional)</span></label><input id="lsr-phone" name="phone" type="tel" autocomplete="tel" maxlength="30"></div>
			</div>
			<div class="lsr-field"><label for="lsr-address">Property address</label><input id="lsr-address" name="address" autocomplete="street-address" maxlength="160"></div>
			<div class="lsr-field"><label for="lsr-service">What do you need?</label>
				<select id="lsr-service" name="service">
					<?php foreach ( lsr_services() as $service ) : ?>
						<option><?php echo esc_html( $service ); ?></option>
					<?php endforeach; ?>
				</select></div>
			<div class="lsr-field"><label for="lsr-message">Anything we should know?</label><textarea id="lsr-message" name="message" rows="3" maxlength="500"></textarea></div>
			<div class="lsr-hp" aria-hidden="true"><label for="lsr-website">Leave this empty</label><input id="lsr-website" name="website" tabindex="-1" autocomplete="off"></div>
			<div class="lsr-consent">
				<input type="checkbox" id="lsr-consent" name="consent" value="1">
				<label for="lsr-consent"><?php echo esc_html( lsr_consent_text() ); ?></label>
			</div>
			<p class="lsr-legal"><a href="<?php echo esc_url( home_url( '/texting-terms/' ) ); ?>">Texting terms</a> &middot; <a href="<?php echo esc_url( home_url( '/privacy/' ) ); ?>">Privacy</a></p>
			<?php if ( lsr_turnstile_on() ) : ?>
				<div class="cf-turnstile" data-sitekey="<?php echo esc_attr( LSR_TURNSTILE_SITE_KEY ); ?>"></div>
			<?php endif; ?>
			<button type="submit" class="btn lsr-send">Send my request</button>
			<p class="lsr-msg" id="lsr-msg" role="status" aria-live="polite"></p>
			<noscript><p>This form needs JavaScript. Please call (208) 555-0142.</p></noscript>
		</form>
	</div>

	<?php if ( lsr_demo_mode() ) : ?>
	<section class="lsr-panel" id="lsr-panel" aria-labelledby="lsr-panel-title">
		<header>
			<h2 id="lsr-panel-title">Behind the scenes</h2>
			<p>What the business owner gets, step by step. Only you can see what you send.</p>
		</header>

		<label class="lsr-switch">
			<input type="checkbox" role="switch" id="lsr-fail">
			<span class="lsr-knob" aria-hidden="true"></span>
			<span><strong>Make HubSpot fail</strong><small>Pretend the customer system is down, to see that no lead is lost.</small></span>
		</label>

		<div class="lsr-block">
			<h3>Steps <span class="lsr-badge" id="lsr-mode">HubSpot</span></h3>
			<ol class="lsr-steps" id="lsr-steps" aria-live="polite"><li class="lsr-empty">Send the form and watch each step appear here.</li></ol>
		</div>

		<div class="lsr-block lsr-failed" id="lsr-failed-block" hidden>
			<h3>Waiting to reach HubSpot</h3>
			<ul id="lsr-failed"></ul>
		</div>

		<div class="lsr-block">
			<h3>Text messages <span class="tag">Simulated</span></h3>
			<div class="lsr-phone"><div class="lsr-screen" id="lsr-texts"><p class="lsr-empty">No texts yet.</p></div></div>
		</div>

		<div class="lsr-block">
			<h3>Customer records</h3>
			<div id="lsr-leads"><p class="lsr-empty">No customers yet.</p></div>
		</div>

		<div class="lsr-block">
			<h3>Texting permission log</h3>
			<div id="lsr-consent-log"><p class="lsr-empty">Nothing recorded yet.</p></div>
		</div>

		<div class="lsr-foot">
			<button type="button" class="btn ghost small" id="lsr-reset">Reset my demo</button>
			<p id="lsr-next"></p>
		</div>
	</section>
	<?php endif; ?>
</div>
