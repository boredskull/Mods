/* AdPro 1.2.0 - BoredSkull, ISC licence. Viewable impressions: tells the forum which ads were at least half in view for one second. */
(function () {
	'use strict';
	function viewable() {
		var els = document.querySelectorAll('[data-adp]');
		if (!els.length || typeof smf_scripturl === 'undefined')
			return;
		var url = smf_scripturl + (smf_scripturl.indexOf('?') === -1 ? '?' : ';') + 'action=adpro;sa=seen';
		var queue = {}, timers = new Map(), sent = new WeakSet();

		function flush() {
			Object.keys(queue).forEach(function (token) {
				var ids = queue[token];
				if (!ids.length)
					return;
				var body = new FormData();
				body.append('t', token);
				body.append('i', ids.join(','));
				queue[token] = [];
				if (!(navigator.sendBeacon && navigator.sendBeacon(url, body)))
					fetch(url, { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).catch(function () {});
			});
		}
		var flushTimer = null;
		function seen(el) {
			if (sent.has(el))
				return;
			sent.add(el);
			var parts = (el.getAttribute('data-adp') || '').split('.');
			if (parts.length !== 2)
				return;
			(queue[parts[0]] = queue[parts[0]] || []).push(parts[1]);
			clearTimeout(flushTimer);
			flushTimer = setTimeout(flush, 400);
		}

		if (!('IntersectionObserver' in window)) {
			// Old browsers: count what was rendered, as before.
			els.forEach(seen);
			return;
		}
		var io = new IntersectionObserver(function (entries) {
			entries.forEach(function (e) {
				if (e.isIntersecting && e.intersectionRatio >= 0.5) {
					if (!timers.has(e.target))
						timers.set(e.target, setTimeout(function () { seen(e.target); io.unobserve(e.target); timers.delete(e.target); }, 1000));
				}
				else if (timers.has(e.target)) {
					clearTimeout(timers.get(e.target));
					timers.delete(e.target);
				}
			});
		}, { threshold: [0, 0.5, 1] });
		els.forEach(function (el) {
			// Inline link words are small: count them once any part is visible.
			io.observe(el);
		});
		document.addEventListener('visibilitychange', function () {
			if (document.visibilityState === 'hidden')
				flush();
		});
	}

	function init() {
		viewable();
	}
	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', init);
	else
		init();
})();
