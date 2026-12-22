(function () {
	'use strict';
	var form = document.getElementById('lsr-form');
	if (!form || !window.LSR) return;
	var $ = function (id) { return document.getElementById(id); };
	var msg = $('lsr-msg');
	var send = form.querySelector('.lsr-send');
	var token = newToken();
	var sending = false;

	function newToken() {
		var a = new Uint8Array(16);
		window.crypto.getRandomValues(a);
		return Array.from(a, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
	}

	function api(path, body) {
		var opts = { credentials: 'same-origin', headers: LSR.nonce ? { 'X-WP-Nonce': LSR.nonce } : {} };
		if (body !== undefined) {
			opts.method = 'POST';
			opts.headers['Content-Type'] = 'application/json';
			opts.body = JSON.stringify(body);
		}
		return fetch(LSR.api + path, opts).then(function (res) {
			return res.json().catch(function () { return {}; }).then(function (json) {
				if (!res.ok) {
					var err = new Error(json.message || 'Something went wrong. Please try again.');
					err.fields = json.data && json.data.fields;
					throw err;
				}
				return json;
			});
		});
	}

	// All text goes in through textContent, so nothing a visitor types can run as code.
	function el(tag, cls, text) {
		var n = document.createElement(tag);
		if (cls) n.className = cls;
		if (text !== undefined) n.textContent = text;
		return n;
	}
	function time(ms) {
		return new Date(Number(ms)).toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' });
	}
	function phone(d) {
		return d && d.length === 10 ? '(' + d.slice(0, 3) + ') ' + d.slice(3, 6) + '-' + d.slice(6) : (d || '');
	}
	function fill(box, items, emptyText, render) {
		box.textContent = '';
		if (!items.length) { box.appendChild(el(box.tagName === 'OL' ? 'li' : 'p', 'lsr-empty', emptyText)); return; }
		items.forEach(function (item, i) { box.appendChild(render(item, i)); });
	}

	var marks = { ok: '\u2713', fail: '!', skip: '\u2013', sim: '\u2713' };

	function draw(state) {
		if (!state || !LSR.demo) return;
		$('lsr-mode').textContent = 'HubSpot: ' + state.hubspot;
		$('lsr-fail').checked = !!state.fail;

		// Show the latest send (plus a note if the same form arrived twice).
		var events = state.events;
		var batch = events.length ? events[events.length - 1].batch : null;
		fill($('lsr-steps'), events.filter(function (e) { return e.batch === batch; }), 'Send the form and watch each step appear here.', function (e, i) {
			var li = el('li', e.status);
			li.style.animationDelay = (i * 0.12) + 's';
			li.dataset.step = e.step;
			var dot = el('span', 'lsr-dot', marks[e.status] || '');
			dot.setAttribute('aria-hidden', 'true');
			var body = el('span');
			body.appendChild(el('strong', '', e.label));
			if (e.detail) body.appendChild(el('small', '', e.detail));
			li.append(dot, body, el('time', '', time(e.at_ms)));
			return li;
		});

		var failed = state.leads.filter(function (l) { return l.crm_status === 'failed'; });
		$('lsr-failed-block').hidden = !failed.length;
		fill($('lsr-failed'), failed, '', function (l) {
			var li = el('li');
			var who = el('span');
			who.appendChild(el('strong', '', l.name));
			who.appendChild(el('small', '', l.crm_error));
			var b = el('button', 'btn small', 'Resend');
			b.type = 'button';
			b.addEventListener('click', function () {
				b.disabled = true;
				api('resend', { id: l.id }).then(function (r) {
					draw(r.state);
					say(r.result.hubspot === 'sent' ? 'Sent. The lead is now in HubSpot.' : 'Still not through. Turn off "Make HubSpot fail", then press Resend.', r.result.hubspot === 'sent');
				}).catch(function (e) { b.disabled = false; say(e.message, false); });
			});
			li.append(who, b);
			return li;
		});

		fill($('lsr-texts'), state.texts.slice().reverse(), 'No texts yet.', function (t) {
			var d = el('div', 'lsr-text ' + t.recipient);
			d.appendChild(el('b', '', (t.recipient === 'owner' ? "To the owner's phone" : 'To the customer ' + phone(t.to_number)) + ' \u00b7 ' + time(t.at_ms)));
			d.appendChild(el('p', '', t.body));
			return d;
		});
		$('lsr-texts').scrollTop = $('lsr-texts').scrollHeight;

		fill($('lsr-leads'), state.leads, 'No customers yet.', function (l) {
			var d = el('div', 'lsr-record');
			d.appendChild(el('strong', '', l.name));
			d.appendChild(el('div', '', [l.email, phone(l.phone), l.service].filter(Boolean).join(' \u00b7 ')));
			var crm = { sent: ['', 'In HubSpot'], kept: [' plain', 'Already in HubSpot, left as is'] }[l.crm_status] || [' bad', 'Not in HubSpot yet'];
			d.appendChild(el('span', 'lsr-pill' + crm[0], crm[1]));
			d.appendChild(el('span', 'lsr-pill plain', 'Asked ' + l.submit_count + (Number(l.submit_count) === 1 ? ' time' : ' times')));
			return d;
		});

		fill($('lsr-consent-log'), state.consent, 'Nothing recorded yet.', function (c) {
			var d = el('div', 'lsr-record');
			var yes = Number(c.consented) === 1;
			d.appendChild(el('span', 'lsr-pill' + (yes ? '' : ' plain'), yes ? 'Agreed to texts' : 'Did not agree'));
			d.appendChild(el('span', '', [phone(c.phone), time(c.at_ms)].filter(Boolean).join(' \u00b7 ')));
			var more = el('details');
			more.appendChild(el('summary', '', 'Wording they saw (version ' + c.version + ')'));
			more.appendChild(el('p', '', c.wording));
			d.appendChild(more);
			return d;
		});

		$('lsr-next').textContent = state.next_reset
			? 'Everything here is erased every night. Next: ' + new Date(state.next_reset * 1000).toLocaleString([], { weekday: 'short', hour: 'numeric', minute: '2-digit' }) + '.'
			: '';
	}

	function say(text, ok) {
		msg.textContent = text;
		msg.className = 'lsr-msg ' + (ok ? 'ok' : 'bad');
	}

	function setSample(s) {
		Object.keys(s).forEach(function (k) { if (form.elements[k]) form.elements[k].value = s[k]; });
	}

	function clearErrors() {
		form.querySelectorAll('.lsr-error').forEach(function (n) { n.remove(); });
		form.querySelectorAll('[aria-invalid]').forEach(function (n) { n.removeAttribute('aria-invalid'); n.removeAttribute('aria-describedby'); });
	}

	form.addEventListener('submit', function (e) {
		e.preventDefault();
		if (sending) return;
		sending = true;
		send.disabled = true;
		clearErrors();
		say('Sending\u2026', true);
		var data = { token: token };
		new FormData(form).forEach(function (v, k) { data[k] = v; });
		api('quote', data).then(function (r) {
			token = newToken();
			draw(r.state);
			var res = r.result;
			var text = res.outcome === 'new' ? 'Thanks! Your request is in.' : 'You are already a customer, so we updated your record.';
			if (res.hubspot === 'kept') text += ' HubSpot already had this email from somewhere else, so it was left unchanged.';
			if (res.hubspot === 'failed') text += ' HubSpot was down, so it is waiting in the failed list.';
			say(text, true);
			if (LSR.demo && window.matchMedia('(max-width: 900px)').matches) {
				var b = el('button', 'lsr-link', 'See what happened');
				b.type = 'button';
				b.addEventListener('click', function () { $('lsr-panel').scrollIntoView(); });
				msg.appendChild(document.createTextNode(' '));
				msg.appendChild(b);
				$('lsr-panel').scrollIntoView();
			}
		}).catch(function (err) {
			say(err.message, false);
			Object.keys(err.fields || {}).forEach(function (name, i) {
				var input = form.elements[name];
				if (!input) return;
				var note = el('span', 'lsr-error', err.fields[name]);
				note.id = 'lsr-err-' + name;
				input.setAttribute('aria-invalid', 'true');
				input.setAttribute('aria-describedby', note.id);
				input.parentNode.appendChild(note);
				if (i === 0) input.focus();
			});
		}).finally(function () {
			sending = false;
			send.disabled = false;
		});
	});

	if (LSR.demo) {
		$('lsr-fail').addEventListener('change', function () {
			var box = this;
			api('fail-switch', { on: box.checked }).then(function (r) { draw(r.state); }).catch(function (e) { box.checked = !box.checked; say(e.message, false); });
		});
		$('lsr-reset').addEventListener('click', function () {
			api('reset', {}).then(function (r) { draw(r.state); token = newToken(); say('Your demo data is erased.', true); }).catch(function (e) { say(e.message, false); });
		});
		$('lsr-another').addEventListener('click', function () {
			var names = ['Dana Whitfield', 'Marcus Tran', 'Priya Shah', 'Helen Brandt', 'Sam Okoye', 'Luis Alvarez', 'Nora Kessler', 'Owen Park'];
			var name = names[Math.floor(Math.random() * names.length)];
			var n = 1000 + Math.floor(Math.random() * 9000);
			setSample({
				name: name,
				email: name.toLowerCase().replace(' ', '.') + '.' + n + '@example.com',
				phone: '(' + (300 + Math.floor(Math.random() * 600)) + ') 555-01' + String(n % 100).padStart(2, '0'),
				address: (n % 900 + 100) + ' Alder Court, Alder Hollow'
			});
			token = newToken();
		});
	}

	send.disabled = true;
	// Hosts may serve a saved copy of this page whose security code has expired, so ask again without it.
	api('session').catch(function () { LSR.nonce = ''; return api('session'); }).then(function (r) {
		LSR.nonce = r.nonce;
		if (LSR.demo) setSample(r.sample);
		draw(r.state);
		send.disabled = false;
	}).catch(function (e) { say(e.message, false); });
})();
