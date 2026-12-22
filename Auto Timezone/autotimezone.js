/**
 * Auto Timezone 1.1.0 - BoredSkull - ISC
 * Tells the forum the browser's time zone in a first-party cookie, and keeps the clocks on the profile page ticking.
 */
(function () {
	'use strict';

	var data = window.atz_data, zone = '';
	try {
		zone = Intl.DateTimeFormat().resolvedOptions().timeZone || '';
	} catch (e) { /* Too old to know. */ }
	if (!data || zone.length > 64 || !/^[A-Za-z][A-Za-z0-9_+\-]*(?:\/[A-Za-z0-9_+\-]+){0,2}$/.test(zone))
		return;

	function setCookie(name, days) {
		document.cookie = name + '=' + encodeURIComponent(zone) + '; Path=' + data.path + '; Max-Age=' + days * 86400 + '; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
	}
	// The clock in a zone on a given day, to see whether two zones agree.
	function wall(tz, when) {
		return new Date(when).toLocaleString('en-GB', { timeZone: tz });
	}
	function same(a, b, days) {
		try {
			return days.every(function (d) { return wall(a, d) === wall(b, d); });
		} catch (e) {
			return false;
		}
	}
	var now = Date.now(), year = new Date().getFullYear();

	// Written on every page, so it doesn't run out while somebody keeps visiting.
	setCookie(data.cookie, 60);

	// Automatic mode is on, but the forum didn't know this device's zone yet: load the page again, once.
	if (data.shown && data.shown !== zone && !same(data.shown, zone, [now]) && document.cookie.indexOf(data.cookie + '=') !== -1) {
		try {
			if (sessionStorage.getItem('atz_reload') !== zone) {
				sessionStorage.setItem('atz_reload', zone);
				location.reload();
				return;
			}
		} catch (e) { /* No storage: the next page is right. */ }
	}

	function ready() {
		// Registration form: choose the right zone, unless somebody already did.
		var select = data.signup && document.querySelector('select[name="timezone"]');
		if (select && select.value === data.signup && zone !== data.signup) {
			var days = [now, Date.UTC(year, 0, 15), Date.UTC(year, 6, 15), Date.UTC(year + 1, 0, 15)], best = '';
			Array.prototype.forEach.call(select.options, function (o) {
				if (o.disabled || !o.value || best === zone)
					return;
				if (o.value === zone || (o.value.indexOf('/') !== -1 && (!best || (best.split('/')[0] !== zone.split('/')[0] && o.value.split('/')[0] === zone.split('/')[0])) && same(o.value, zone, days)))
					best = o.value;
			});
			if (best)
				select.value = best;
		}

		var dismiss = document.getElementById('atz_dismiss');
		if (dismiss)
			dismiss.addEventListener('click', function (e) {
				e.preventDefault();
				setCookie(data.cookie + 'd', 30);
				document.getElementById('atz_notice').hidden = true;
			});

		// Profile page: fill in the zone if the server had not seen it yet.
		var clock = document.getElementById('atz_detected_clock');
		if (clock && !clock.getAttribute('data-atz-clock')) {
			document.getElementById('atz_detected_name').textContent = zone.replace(/_/g, ' ');
			clock.setAttribute('data-atz-clock', zone);
		}
		var clocks = document.querySelectorAll('[data-atz-clock]');
		if (!clocks.length)
			return;
		function tick() {
			var d = new Date();
			Array.prototype.forEach.call(clocks, function (c) {
				try {
					c.textContent = d.toLocaleString(document.documentElement.lang || undefined, { timeZone: c.getAttribute('data-atz-clock'), weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit', second: '2-digit' });
				} catch (e) { /* Unknown to this browser: keep the server's text. */ }
			});
		}
		tick();
		setInterval(tick, 1000);
	}
	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', ready);
	else
		ready();
}());
