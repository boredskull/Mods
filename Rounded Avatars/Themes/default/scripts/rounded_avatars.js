/**
 * Rounded Avatars for SMF 2.1
 * The live preview on the settings page: keeps the slider, the settings and
 * the samples in step.
 *
 * @package RoundedAvatars
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 *
 * @version 1.0.1
 */
(function () {
	'use strict';

	var box = document.getElementById('rounded_avatars_preview'),
		field = function (name) { return document.getElementById('rounded_avatars_' + name); },
		enabled = field('enabled'), unit = field('unit'), size = field('size'), square = field('square');

	if (!box || !enabled || !unit || !size || !square)
		return;

	var slider = document.getElementById('ra_slider'),
		value = document.getElementById('ra_value'),
		wide = document.getElementById('ra_wide'),
		off = document.getElementById('ra_off'),
		presets = box.querySelectorAll('.ra_presets button'),
		postSize = Number(box.dataset.postSize),
		wideWidth = wide.width,
		lastUnit = unit.value;

	function max()
	{
		return Number(unit.value === 'percent' ? box.dataset.maxPercent : box.dataset.maxPx);
	}

	function clamp(number)
	{
		return Math.max(0, Math.min(max(), Math.round(Number(number)) || 0));
	}

	function draw()
	{
		var now = clamp(size.value),
			css = now + (unit.value === 'percent' ? '%' : 'px');

		size.max = max();

		// In pixels, stop the slider where avatars in posts turn into circles.
		// The box still takes more.
		slider.max = unit.value === 'percent' ? max() : Math.max(now, Math.ceil(postSize / 2));
		slider.value = now;
		value.textContent = css;

		box.style.setProperty('--ra-radius', enabled.checked ? css : '0');
		box.classList.toggle('ra_square', enabled.checked && square.checked);
		wide.width = enabled.checked && square.checked ? postSize : wideWidth;
		off.hidden = enabled.checked;

		presets.forEach(function (button) {
			var on = button.dataset.unit === unit.value && Number(button.dataset.size) === now;
			button.classList.toggle('active', on);
			button.setAttribute('aria-pressed', on);
		});
	}

	// Changing the unit keeps the avatars in posts looking the same.
	unit.addEventListener('change', function () {
		if (unit.value !== lastUnit)
			size.value = clamp(unit.value === 'percent' ? size.value / postSize * 100 : size.value * postSize / 100);

		lastUnit = unit.value;
		draw();
	});

	slider.addEventListener('input', function () {
		size.value = slider.value;
		draw();
	});

	size.addEventListener('input', draw);
	size.addEventListener('change', function () {
		size.value = clamp(size.value);
		draw();
	});

	enabled.addEventListener('change', draw);
	square.addEventListener('change', draw);

	presets.forEach(function (button) {
		button.addEventListener('click', function () {
			enabled.checked = true;
			unit.value = lastUnit = button.dataset.unit;
			size.value = button.dataset.size;
			draw();
		});
	});

	box.style.setProperty('--ra-size', postSize + 'px');
	box.hidden = false;
	draw();
})();
