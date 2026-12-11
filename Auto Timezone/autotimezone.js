/**
 * Auto Timezone 1.0.0 - BoredSkull - ISC
 * Reports the browser time zone to the forum in a first-party cookie and
 * keeps the clocks on the Auto Timezone profile page ticking.
 */
(function () {
	'use strict';

	var zone = '';

	try {
		zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
	} catch (e) {
		zone = '';
	}

	var valid = /^[A-Za-z][A-Za-z0-9_+\-]*(?:\/[A-Za-z0-9_+\-]+){0,2}$/.test(zone) && zone.length <= 64;
	var name = typeof atz_cookie === 'string' && atz_cookie ? atz_cookie : 'SMFCookie_atz';
	var path = typeof atz_path === 'string' && atz_path ? atz_path : '/';

	if (valid) {
		var current = null;
		document.cookie.split(';').forEach(function (c) {
			c = c.replace(/^\s+/, '');
			if (c.indexOf(name + '=') === 0)
				current = decodeURIComponent(c.substring(name.length + 1));
		});

		// Refresh only when it changed (travel, OS change) or is missing.
		if (current !== zone)
			document.cookie = name + '=' + encodeURIComponent(zone) + '; Path=' + path + '; Max-Age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
	}

	function ready(fn) {
		if (document.readyState !== 'loading')
			fn();
		else
			document.addEventListener('DOMContentLoaded', fn);
	}

	ready(function () {
		// Profile page: fill in the detected zone if the server had not seen it yet.
		var label = document.getElementById('atz_detected_name');
		var clock = document.getElementById('atz_detected_clock');
		if (label && clock && valid && !clock.getAttribute('data-atz-clock')) {
			label.textContent = zone;
			clock.setAttribute('data-atz-clock', zone);
		}

		var clocks = document.querySelectorAll('[data-atz-clock]');
		if (!clocks.length || typeof Intl === 'undefined')
			return;

		function tick() {
			var now = new Date();
			for (var i = 0; i < clocks.length; i++) {
				try {
					clocks[i].textContent = now.toLocaleString(undefined, {
						timeZone: clocks[i].getAttribute('data-atz-clock'),
						weekday: 'short', day: 'numeric', month: 'short',
						hour: '2-digit', minute: '2-digit', second: '2-digit'
					});
				} catch (e) { /* Unknown to this browser: keep the server's text. */ }
			}
		}

		tick();
		setInterval(tick, 1000);
	});
}());
