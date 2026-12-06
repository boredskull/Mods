/* Header And Footer Pro admin - BoredSkull - ISC */
(function () {
	'use strict';

	var each = function (list, fn) { Array.prototype.forEach.call(list, fn); };

	function insertAtCursor(field, text) {
		var start = field.selectionStart || 0, end = field.selectionEnd || 0;
		field.value = field.value.slice(0, start) + text + field.value.slice(end);
		field.selectionStart = field.selectionEnd = start + text.length;
		field.focus();
	}

	function escapeHtml(s) {
		return s.replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}

	/* ---------- Content editor ---------- */
	function initEditor() {
		var area = document.getElementById('hfpro_content');
		if (!area)
			return;

		// Tab inserts a tab instead of leaving the field (Esc then Tab still moves on).
		var escaped = false;
		area.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') {
				escaped = true;
				return;
			}
			if (e.key === 'Tab' && !e.shiftKey && !escaped) {
				e.preventDefault();
				insertAtCursor(area, '\t');
			}
			escaped = false;
		});

		each(document.querySelectorAll('[data-hfpro-insert]'), function (chip) {
			chip.addEventListener('click', function () {
				insertAtCursor(area, chip.getAttribute('data-hfpro-insert'));
				var vars = document.querySelector('input[name="use_vars"]');
				if (vars)
					vars.checked = true;
				livePreview();
			});
		});

		// Grey out visual options for head content and raw CSS/JS.
		var pos = document.getElementById('hfpro_position'),
			type = document.getElementById('hfpro_type'),
			help = document.getElementById('hfpro_position_help');

		function refresh() {
			var raw = pos.value === 'head' || type.value === 'css' || type.value === 'js';
			each(document.querySelectorAll('[data-hfpro-visual]'), function (el) {
				el.classList.toggle('hfpro_disabled_group', raw);
			});
			if (help && window.hfpro_pos_help && window.hfpro_pos_help[pos.value])
				help.textContent = window.hfpro_pos_help[pos.value];
		}

		if (pos && type) {
			pos.addEventListener('change', refresh);
			type.addEventListener('change', refresh);
			refresh();
		}
	}

	/* ---------- Style panel ---------- */
	var defaults = {
		box_style: 'none', bg: '', bg2: '', fg: '', accent: '', link: '', grad_dir: 'right',
		bg_image: '', bg_size: 'cover', bg_pos: 'center', overlay: 'none',
		border_w: 0, border_style: 'solid', radius: 0, padding: 'm', margin: 's', shadow: 'none',
		align: 'left', size: 'm', font: 'inherit', bold: 0,
		width: 'full', width_px: 960, place: 'center',
		icon: 'none', icon_text: '', show_title: 0, mode: 'normal', anim: 'none'
	};

	var presets = {
		announce: { box_style: 'banner', bg: '#3471ac', fg: '#ffffff', accent: '#ffd54a', icon: 'megaphone', align: 'center', size: 'l', bold: 1, anim: 'slide' },
		note: { box_style: 'callout', accent: '#3471ac', icon: 'info' },
		promo: { box_style: 'gradient', bg: '#7b2ff7', bg2: '#f107a3', fg: '#ffffff', accent: '#ffffff', icon: 'gift', align: 'center', size: 'l', bold: 1, radius: 14, shadow: 'strong', anim: 'pop', padding: 'l' },
		warning: { box_style: 'callout', bg: '#fff4e5', fg: '#663c00', accent: '#ed6c02', icon: 'warning', show_title: 1 },
		success: { box_style: 'callout', bg: '#edf7ed', fg: '#1e4620', accent: '#2e7d32', icon: 'check' },
		event: { box_style: 'ribbon', accent: '#c0392b', icon: 'calendar', show_title: 1, shadow: 'soft' },
		bottom_bar: { box_style: 'banner', bg: '#222831', fg: '#eeeeee', accent: '#00adb5', link: '#00adb5', mode: 'bar_bottom', align: 'center', padding: 's', anim: 'slide', _dismiss: true },
		corner: { box_style: 'card', accent: '#3471ac', icon: 'chat', mode: 'float_right', radius: 14, shadow: 'strong', anim: 'pop', show_title: 1, _dismiss: true },
		glass: { box_style: 'glass', accent: '#3471ac', icon: 'star', radius: 16, padding: 'l', show_title: 1 },
		reset: {}
	};

	var prefixes = { padding: 'pad', margin: 'mar', shadow: 'sh', align: 'al', size: 'sz', font: 'ff', width: 'w', place: 'pl', mode: 'mode', anim: 'anim', overlay: 'ov' };
	var colours = ['bg', 'bg2', 'fg', 'accent', 'link'];
	var colourRe = /^#(?:[0-9a-f]{3}|[0-9a-f]{6}|[0-9a-f]{8})$/i;

	function field(key) {
		return document.querySelector('[data-hfpro-field="' + key + '"]');
	}

	function val(key) {
		var f = field(key);
		if (!f)
			return defaults[key] !== undefined ? String(defaults[key]) : '';
		if (f.type === 'checkbox')
			return f.checked ? '1' : '';
		return f.value.trim();
	}

	function setVal(key, value) {
		var f = field(key);
		if (!f)
			return;
		if (f.type === 'checkbox')
			f.checked = !!value;
		else
			f.value = value;
		syncPicker(key);
	}

	function syncPicker(key) {
		var picker = document.querySelector('[data-hfpro-picker="' + key + '"]'), f = field(key);
		if (picker && f && colourRe.test(f.value) && f.value.length >= 7)
			picker.value = f.value.slice(0, 7);
		if (picker && f && /^#[0-9a-f]{3}$/i.test(f.value))
			picker.value = '#' + f.value[1] + f.value[1] + f.value[2] + f.value[2] + f.value[3] + f.value[3];
	}

	function bbcPreview(text) {
		var s = escapeHtml(text);
		s = s.replace(/\[b\]([\s\S]*?)\[\/b\]/gi, '<strong>$1</strong>')
			.replace(/\[i\]([\s\S]*?)\[\/i\]/gi, '<em>$1</em>')
			.replace(/\[u\]([\s\S]*?)\[\/u\]/gi, '<u>$1</u>')
			.replace(/\[url=([^\]]+)\]([\s\S]*?)\[\/url\]/gi, '<a href="#">$2</a>')
			.replace(/\[url\]([\s\S]*?)\[\/url\]/gi, '<a href="#">$1</a>')
			.replace(/\[color=([#a-z0-9]+)\]([\s\S]*?)\[\/color\]/gi, '<span style="color:$1">$2</span>')
			.replace(/\n/g, '<br>');
		return s;
	}

	function livePreview() {
		var el = document.getElementById('hfpro_live_block');
		if (!el)
			return;

		var type = (document.getElementById('hfpro_type') || {}).value || 'html',
			content = (document.getElementById('hfpro_content') || {}).value || '',
			title = (document.getElementById('hfpro_title') || {}).value || '',
			dismiss = (document.getElementById('hfpro_dismiss') || {}).checked,
			extra = ((document.getElementById('hfpro_class') || {}).value || '').replace(/[^A-Za-z0-9_\- ]/g, '').trim();

		var cls = ['hfpro_block', 'hfpro_type_' + type], vars = [];
		var box = window.hfpro_box_map ? window.hfpro_box_map[val('box_style')] : '';
		if (box)
			cls = cls.concat(box.split(' '));

		Object.keys(prefixes).forEach(function (k) { cls.push('hfpro_' + prefixes[k] + '_' + val(k)); });
		if (val('bold'))
			cls.push('hfpro_bold');

		colours.forEach(function (c) {
			var v = val(c);
			if (colourRe.test(v)) {
				vars.push('--hfpro-' + c + ':' + v);
				cls.push('hfpro_has_' + c);
			}
		});

		var dirs = { right: 'linear-gradient(90deg', down: 'linear-gradient(180deg', diagonal: 'linear-gradient(135deg', radial: 'radial-gradient(circle at top left' };
		vars.push('--hfpro-grad:' + (dirs[val('grad_dir')] || dirs.right) + ',var(--hfpro-bg,#3471ac),var(--hfpro-bg2,var(--hfpro-accent,#7b4fc4)))');

		var img = val('bg_image');
		if (/^(https?:\/\/|\/)[^\s"'()<>\\]+$/i.test(img)) {
			cls.push('hfpro_has_img', 'hfpro_bgs_' + val('bg_size'));
			vars.push("--hfpro-img:url('" + img + "')", '--hfpro-img-pos:' + val('bg_pos'));
		}

		var bw = parseInt(val('border_w'), 10) || 0;
		if (bw > 0) {
			cls.push('hfpro_has_border');
			vars.push('--hfpro-bw:' + Math.min(bw, 12) + 'px', '--hfpro-bs:' + val('border_style'));
		}

		var radius = parseInt(val('radius'), 10) || 0;
		if (radius > 0) {
			cls.push('hfpro_has_radius');
			vars.push('--hfpro-radius:' + radius + 'px');
		}
		var out = document.querySelector('[data-hfpro-out="radius"]');
		if (out)
			out.textContent = radius + 'px';

		if (val('width') === 'custom')
			vars.push('--hfpro-maxw:' + (parseInt(val('width_px'), 10) || 960) + 'px');

		if (extra)
			cls = cls.concat(extra.split(/\s+/));

		// Inner content
		var body;
		if (type === 'css' || type === 'js')
			body = '<em>' + escapeHtml(type.toUpperCase()) + '</em>';
		else if (type === 'html')
			body = content;
		else if (type === 'bbc')
			body = bbcPreview(content);
		else
			body = escapeHtml(content).replace(/\n/g, '<br>');

		if (!content.trim())
			body = '<em style="opacity:.6">&hellip;</em>';

		var icon = '', iconName = val('icon');
		if (iconName === 'custom' && val('icon_text'))
			icon = '<span class="hfpro_icon hfpro_icon_text">' + escapeHtml(val('icon_text')) + '</span>';
		else if (iconName !== 'none' && window.hfpro_icons && window.hfpro_icons[iconName])
			icon = '<span class="hfpro_icon">' + window.hfpro_icons[iconName] + '</span>';
		if (icon)
			cls.push('hfpro_with_icon');

		var heading = val('show_title') && title ? '<div class="hfpro_heading">' + escapeHtml(title) + '</div>' : '';

		if (dismiss)
			cls.push('hfpro_dismissible');

		el.className = cls.join(' ');
		el.style.cssText = vars.join(';');
		el.innerHTML = '<div class="hfpro_inner">' + icon + '<div class="hfpro_body">' + heading + '<div class="hfpro_content">' + body + '</div></div></div>' +
			(dismiss ? '<button type="button" class="hfpro_close" tabindex="-1">&times;</button>' : '');

		// Per-block CSS
		var css = val('custom_css'), tag = document.getElementById('hfpro_live_css');
		if (!tag) {
			tag = document.createElement('style');
			tag.id = 'hfpro_live_css';
			document.head.appendChild(tag);
		}
		tag.textContent = css.replace(/<\/style/gi, '').replace(/&/g, '#hfpro_live_block');
	}

	function replayAnimation() {
		var el = document.getElementById('hfpro_live_block');
		if (!el)
			return;
		el.style.animationName = 'none';
		void el.offsetWidth;
		el.style.animationName = '';
	}

	function initStyle() {
		var panel = document.getElementById('hfpro_style_fs');
		if (!panel)
			return;

		var form = document.getElementById('hfpro_form');

		// Colour picker <-> text field
		each(panel.querySelectorAll('[data-hfpro-picker]'), function (picker) {
			var key = picker.getAttribute('data-hfpro-picker');
			picker.addEventListener('input', function () {
				field(key).value = picker.value;
				livePreview();
			});
		});
		colours.forEach(function (c) {
			var f = field(c);
			if (f)
				f.addEventListener('input', function () { syncPicker(c); });
		});
		each(panel.querySelectorAll('[data-hfpro-clear]'), function (btn) {
			btn.addEventListener('click', function () {
				setVal(btn.getAttribute('data-hfpro-clear'), '');
				livePreview();
			});
		});

		// Presets
		each(panel.querySelectorAll('[data-hfpro-preset]'), function (btn) {
			btn.addEventListener('click', function () {
				var p = presets[btn.getAttribute('data-hfpro-preset')] || {};
				Object.keys(defaults).forEach(function (k) {
					setVal(k, p[k] !== undefined ? p[k] : defaults[k]);
				});
				var d = document.getElementById('hfpro_dismiss');
				if (d && p._dismiss)
					d.checked = true;
				livePreview();
				replayAnimation();
			});
		});

		// Preview backgrounds
		var stage = document.getElementById('hfpro_live_stage');
		each(panel.querySelectorAll('[data-hfpro-stage]'), function (btn) {
			btn.addEventListener('click', function () {
				each(panel.querySelectorAll('[data-hfpro-stage]'), function (b) { b.classList.remove('active'); });
				btn.classList.add('active');
				stage.classList.remove('hfpro_stage_light', 'hfpro_stage_dark');
				if (btn.getAttribute('data-hfpro-stage') !== 'theme')
					stage.classList.add('hfpro_stage_' + btn.getAttribute('data-hfpro-stage'));
			});
		});

		if (form) {
			form.addEventListener('input', livePreview);
			form.addEventListener('change', function (e) {
				livePreview();
				if (e.target && e.target.getAttribute('data-hfpro-field') === 'anim')
					replayAnimation();
			});
		}

		livePreview();
	}

	/* ---------- Block list ordering ---------- */
	function initSorting() {
		each(document.querySelectorAll('[data-hfpro-sortable] tbody'), function (tbody) {
			var dragging = null;

			function renumber() {
				each(tbody.querySelectorAll('.hfpro_order_input'), function (input, i) {
					input.value = (i + 1) * 10;
				});
			}

			tbody.addEventListener('dragstart', function (e) {
				dragging = e.target.closest('tr');
				if (!dragging)
					return;
				dragging.classList.add('hfpro_dragging');
				e.dataTransfer.effectAllowed = 'move';
				try { e.dataTransfer.setData('text/plain', ''); } catch (err) {}
			});

			tbody.addEventListener('dragover', function (e) {
				var row = e.target.closest('tr');
				if (!dragging || !row || row === dragging)
					return;
				e.preventDefault();
				each(tbody.querySelectorAll('.hfpro_over'), function (r) { r.classList.remove('hfpro_over'); });
				row.classList.add('hfpro_over');
			});

			tbody.addEventListener('drop', function (e) {
				var row = e.target.closest('tr');
				e.preventDefault();
				if (dragging && row && row !== dragging) {
					var rect = row.getBoundingClientRect();
					tbody.insertBefore(dragging, e.clientY > rect.top + rect.height / 2 ? row.nextSibling : row);
					renumber();
				}
			});

			tbody.addEventListener('dragend', function () {
				if (dragging)
					dragging.classList.remove('hfpro_dragging');
				each(tbody.querySelectorAll('.hfpro_over'), function (r) { r.classList.remove('hfpro_over'); });
				dragging = null;
			});
		});
	}

	function init() {
		initEditor();
		initStyle();
		initSorting();
	}

	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', init);
	else
		init();
})();
