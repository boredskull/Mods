/**
 * Colorize Boards - colour pickers, presets, preview and contrast check on the
 * edit board and edit category pages
 *
 * @package Colorize Boards
 * @version 1.2.1
 * @license ISC - Bryan "BoredSkull" Deakin
 */

(function ()
{
	'use strict';

	// Name and description, background, accent border
	var presets = {
		ocean: ['#163f5c', '#dcecf8', '#3982b7'],
		forest: ['#153723', '#e2f1e5', '#287b48'],
		sunset: ['#602c18', '#fff0df', '#e47739'],
		midnight: ['#f0f5ff', '#25314b', '#809ee0'],
		pastel: ['#553e65', '#faefff', '#c19bdb']
	};

	function setValue(field, value)
	{
		field.value = value;
		field.dispatchEvent(new Event('input'));
	}

	// Always 6 digits, or nothing if it isn't a hexadecimal colour.
	function hex(value)
	{
		if (/^#[0-9a-f]{3}$/i.test(value))
			return '#' + value[1] + value[1] + value[2] + value[2] + value[3] + value[3];

		return /^#[0-9a-f]{6}$/i.test(value) ? value : '';
	}

	// Relative luminance and contrast ratio, as defined by WCAG.
	function luminance(colour)
	{
		var parts = [1, 3, 5].map(function (start)
		{
			var value = parseInt(colour.slice(start, start + 2), 16) / 255;

			return value <= 0.04045 ? value / 12.92 : Math.pow((value + 0.055) / 1.055, 2.4);
		});

		return 0.2126 * parts[0] + 0.7152 * parts[1] + 0.0722 * parts[2];
	}

	function contrast(first, second)
	{
		var a = luminance(first);
		var b = luminance(second);

		return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
	}

	function describe(text, background, colour)
	{
		var ratio = contrast(background, colour);
		var result = ratio >= 4.5 ? colorize_boards_txt.pass : colorize_boards_txt.fail;

		return text.replace('%1$s', ratio.toFixed(2)).replace('%2$s', result);
	}

	function setUpPickers()
	{
		document.querySelectorAll('.colorize_text').forEach(function (field)
		{
			field.addEventListener('input', function ()
			{
				var colour = hex(this.value);

				if (colour)
					document.getElementById(this.id + '_picker').value = colour;
			});
		});

		document.querySelectorAll('.colorize_picker').forEach(function (picker)
		{
			picker.addEventListener('input', function ()
			{
				setValue(document.getElementById(this.getAttribute('data-field')), this.value);
			});
		});

		document.querySelectorAll('.colorize_clear').forEach(function (link)
		{
			link.addEventListener('click', function (event)
			{
				event.preventDefault();
				setValue(document.getElementById(this.getAttribute('data-field')), '');
			});
		});
	}

	function setUpPreview()
	{
		var preset = document.getElementById('cb110_preset');
		var background = document.getElementById('cb110_bg');
		var edge = document.getElementById('cb110_edge');
		var name = document.getElementById('colorize_name_color');
		var desc = document.getElementById('colorize_desc_color');

		if (!preset || !background || !edge || !name || !desc)
			return;

		var preview = document.getElementById('cb110_preview');
		var previewName = document.getElementById('cb110_name');
		var previewDesc = document.getElementById('cb110_desc');
		var status = document.getElementById('cb110_contrast');
		var fields = [name, desc, background, edge];

		function update()
		{
			var colours = {
				background: hex(background.value),
				edge: hex(edge.value),
				name: hex(name.value),
				desc: hex(desc.value)
			};
			var results = [];

			preview.style.backgroundColor = colours.background;
			preview.style.borderInlineStart = colours.edge ? '4px solid ' + colours.edge : '';
			previewName.style.color = colours.name;
			previewDesc.style.color = colours.desc;

			if (colours.background && colours.name)
				results.push(describe(colorize_boards_txt.name, colours.background, colours.name));
			if (colours.background && colours.desc)
				results.push(describe(colorize_boards_txt.desc, colours.background, colours.desc));

			status.textContent = results.join(' | ') || colorize_boards_txt.none;
		}

		preset.addEventListener('change', function ()
		{
			var colours = presets[this.value];

			if (!colours)
				return;

			background.value = colours[1];
			edge.value = colours[2];
			setValue(name, colours[0]);
			setValue(desc, colours[0]);
		});

		document.getElementById('cb110_reset').addEventListener('click', function ()
		{
			fields.forEach(function (field)
			{
				field.value = '';
			});
			preset.value = '';
			update();
		});

		fields.forEach(function (field)
		{
			field.addEventListener('input', update);
		});

		update();
	}

	setUpPickers();
	setUpPreview();
})();
