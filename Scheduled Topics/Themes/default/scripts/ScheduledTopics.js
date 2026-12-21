/* Scheduled Topics 1.1.0 by BoredSkull. ISC. */
(function () {
	'use strict';
	const start = performance.now();

	function init() {
		const clock = document.querySelector('[data-bst-clock]');
		if (!clock) return;
		const base = Number(clock.dataset.bstClock);
		const formats = JSON.parse(clock.dataset.formats);
		const count = document.querySelector('[data-bst-overdue-count]');
		const unit = (name, value) => formats[name].replace(/\{n\}/g, () => String(value));
		const rows = Array.from(document.querySelectorAll('[data-bst-due]'), el => ({
			el, due: Number(el.dataset.bstDue), badge: el.closest('tr').querySelector('.bst-status')
		}));
		let timer = 0;

		function tick() {
			const now = base + Math.floor((performance.now() - start) / 1000);
			const iso = new Date(now * 1000).toISOString();
			const parts = {year: iso.slice(0, 4), month: formats.months[Number(iso.slice(5, 7))], day: iso.slice(8, 10), time: iso.slice(11, 19)};
			const date = formats.date.replace(/\{(year|month|day|time)\}/g, (_, key) => parts[key]);
			clock.textContent = formats.utc.replace(/\{date\}/g, () => date);
			let overdue = 0;
			rows.forEach(row => {
				const delta = row.due - now, n = Math.abs(delta);
				const d = Math.floor(n / 86400), h = Math.floor(n % 86400 / 3600), m = Math.floor(n % 3600 / 60), sec = n % 60;
				row.el.textContent = (delta <= 0 ? clock.dataset.overdueBy : clock.dataset.dueIn) + [d && unit('day', d), h && unit('hour', h), unit('minute', m), unit('second', sec)].filter(Boolean).join(' ');
				if (delta > 0) return;
				overdue++;
				if (!row.late) {
					row.late = true;
					row.badge.textContent = clock.dataset.overdue;
					row.badge.classList.add('bst-overdue');
				}
			});
			if (count) count.textContent = overdue;
		}
		// No point counting down in a tab nobody is looking at.
		function run() {
			clearInterval(timer);
			if (document.hidden) return;
			tick();
			timer = setInterval(tick, 1000);
		}
		document.addEventListener('visibilitychange', run);
		run();
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
