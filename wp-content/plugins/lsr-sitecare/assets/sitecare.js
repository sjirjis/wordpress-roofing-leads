(function () {
	'use strict';
	var box = document.querySelector('.care');
	if (!box || !window.LSRCare) return;

	function call(path, method) {
		return fetch(LSRCare.api + path, { method: method, credentials: 'same-origin', headers: LSRCare.nonce ? { 'X-WP-Nonce': LSRCare.nonce } : {} })
			.then(function (res) { return res.json().then(function (j) { if (!res.ok) throw new Error(j.message); return j; }); });
	}
	/** Replace the report with the current one. The server builds and escapes this HTML. */
	function show(j) {
		LSRCare.nonce = j.nonce;
		box.innerHTML = j.html;
		box.dataset.fresh = '1';
	}
	function say(text) {
		var msg = document.getElementById('care-msg');
		if (msg) msg.textContent = text;
	}
	function busy(on) {
		box.querySelectorAll('[data-care]').forEach(function (b) { b.disabled = on; });
	}

	box.addEventListener('click', function (e) {
		var button = e.target.closest('[data-care]');
		if (!button) return;
		var what = button.dataset.care;
		busy(true);
		say(what === 'run' ? 'Cleaning\u2026' : 'Adding sample clutter\u2026');
		call(what, 'POST').then(function (j) {
			show(j);
			var again = box.querySelector('[data-care="' + what + '"]');
			if (again) again.focus();
			say(what === 'run' ? 'Done. The results are updated.' : 'Added some old revisions, trash, spam and temporary files. Wait a few seconds, then run the cleanup.');
		}).catch(function (err) {
			busy(false);
			say(err.message || 'That did not work. Reload and try again.');
		});
	});

	// The page itself may be a saved copy, so fetch the current report. If its security code has expired, ask again without it.
	busy(true);
	call('report', 'GET').catch(function () { LSRCare.nonce = ''; return call('report', 'GET'); }).then(show).catch(function () { busy(false); });
})();
