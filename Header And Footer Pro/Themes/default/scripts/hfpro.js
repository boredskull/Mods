/* Header And Footer Pro - BoredSkull - ISC */
(function () {
	'use strict';

	// Keep page content clear of fixed top/bottom bars.
	function makeRoom() {
		var top = 0, bottom = 0;

		Array.prototype.forEach.call(document.querySelectorAll('.hfpro_mode_bar_top, .hfpro_mode_bar_bottom'), function (bar) {
			if (getComputedStyle(bar).display === 'none')
				return;
			if (bar.classList.contains('hfpro_mode_bar_top'))
				top += bar.offsetHeight;
			else
				bottom += bar.offsetHeight;
		});

		document.body.style.paddingTop = top ? top + 'px' : '';
		document.body.style.paddingBottom = bottom ? bottom + 'px' : '';
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('.hfpro_dismissible .hfpro_close'), function (btn) {
			btn.addEventListener('click', function () {
				var block = btn.closest('.hfpro_dismissible');
				if (!block)
					return;

				var key = block.getAttribute('data-hfpro-key');
				try {
					if (key)
						window.localStorage.setItem('hfpro_' + key, '1');
				} catch (e) {}

				block.classList.add('hfpro_gone');
				makeRoom();
			});
		});

		if (document.querySelector('.hfpro_mode_bar_top, .hfpro_mode_bar_bottom')) {
			makeRoom();
			window.addEventListener('resize', makeRoom);
			window.addEventListener('load', makeRoom);
		}
	}

	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', init);
	else
		init();
})();
