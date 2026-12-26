/* Board Downloads - arrows for the rows on the front page. Without this the rows still scroll by touch, wheel or keyboard. ISC licence. */
(function () {
	document.querySelectorAll('.bd-section').forEach(function (section) {
		var row = section.querySelector('.bd-row'), arrows = section.querySelector('.bd-arrows');
		if (!row || !arrows)
			return;
		var buttons = arrows.querySelectorAll('button');
		var rtl = getComputedStyle(row).direction === 'rtl' ? -1 : 1;
		var calm = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;

		function update() {
			var most = row.scrollWidth - row.clientWidth, at = Math.abs(row.scrollLeft);
			arrows.hidden = most < 4;
			buttons[0].disabled = at < 4;
			buttons[1].disabled = at > most - 4;
		}
		buttons.forEach(function (button) {
			button.addEventListener('click', function () {
				// Move by as many whole cards as fit.
				var card = row.firstElementChild, gap = parseFloat(getComputedStyle(row).columnGap) || 0;
				var step = card.offsetWidth + gap, count = Math.max(1, Math.floor((row.clientWidth + gap) / step));
				row.scrollBy({ left: step * count * button.dataset.bdMove * rtl, behavior: calm ? 'auto' : 'smooth' });
			});
		});
		row.addEventListener('scroll', function () { window.requestAnimationFrame(update); }, { passive: true });
		window.addEventListener('resize', update);
		update();
	});
})();
