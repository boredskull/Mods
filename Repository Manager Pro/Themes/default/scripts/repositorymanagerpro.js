/* Repository Manager Pro 1.1.1 - BoredSkull, ISC licence. Busy buttons and the filter of a repository's list. */
(function () {
	'use strict';
	document.addEventListener('submit', function (e) {
		var b = e.target.querySelector('button[data-rmp-busy], button[data-rmp-sure]');
		if (!b)
			return;
		if (b.dataset.rmpSure && !confirm(b.dataset.rmpSure)) {
			e.preventDefault();
			return;
		}
		if (b.dataset.rmpBusy) {
			// Reading a repository takes a moment. One click is enough.
			if (b.dataset.rmpWait) {
				e.preventDefault();
				return;
			}
			b.dataset.rmpWait = b.textContent;
			b.textContent = b.dataset.rmpBusy;
		}
	});
	// Back button: the page comes back as it was left.
	window.addEventListener('pageshow', function () {
		document.querySelectorAll('button[data-rmp-wait]').forEach(function (b) {
			b.textContent = b.dataset.rmpWait;
			delete b.dataset.rmpWait;
		});
	});
	function ready() {
		var find = document.getElementById('rmp_filter'), show = document.getElementById('rmp_show');
		if (!find)
			return;
		var rows = [].slice.call(document.querySelectorAll('#rmp_list tr'));
		find.parentNode.hidden = false;
		function filter() {
			var words = find.value.toLowerCase().split(/\s+/).filter(Boolean), n = 0;
			rows.forEach(function (r) {
				var text = r.cells[0].textContent.toLowerCase();
				r.hidden = !(words.every(function (w) { return text.indexOf(w) !== -1; }) && (!show.value || r.dataset.tags.split(' ').indexOf(show.value) !== -1));
				n += r.hidden ? 0 : 1;
			});
			document.getElementById('rmp_empty').hidden = n > 0;
		}
		find.addEventListener('input', filter);
		show.addEventListener('change', filter);
		filter();
	}
	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', ready);
	else
		ready();
})();
