/* AdPro 1.2.0 - BoredSkull, ISC licence. Live preview on the buy, edit and admin campaign forms. */
(function () {
	'use strict';
	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
		});
	}
	function host(url) {
		try { return new URL(url).host; } catch (e) { return ''; }
	}

	function preview(form) {
		var box = form.querySelector('[data-adp-preview]');
		if (!box)
			return;
		var txt = window.adp_txt || {};
		var imageUrl = '';
		var current = form.querySelector('[data-adp-current-image]');
		if (current)
			imageUrl = current.getAttribute('src');
		var place = form.querySelector('[data-adp-place]');

		function val(name) {
			var el = form.querySelector('[name="' + name + '"]');
			if (!el)
				return '';
			if (el.type === 'radio') {
				var c = form.querySelector('[name="' + name + '"]:checked');
				return c ? c.value : '';
			}
			return el.value || '';
		}
		function dims() {
			if (place && place.selectedOptions && place.selectedOptions[0]) {
				var o = place.selectedOptions[0];
				return { w: +o.getAttribute('data-w') || 0, h: +o.getAttribute('data-h') || 0, kind: o.getAttribute('data-kind') || '' };
			}
			return { w: +box.getAttribute('data-w') || 0, h: +box.getAttribute('data-h') || 0, kind: '' };
		}
		function type() {
			var t = val('type');
			if (dims().kind === 'links')
				t = 'links';
			return t;
		}
		// Show only the fields that the chosen ad type uses.
		function fields() {
			var t = type();
			form.querySelectorAll('[data-adp-show]').forEach(function (el) {
				el.hidden = t !== '' && el.getAttribute('data-adp-show').split(' ').indexOf(t) === -1;
			});
		}
		function render() {
			fields();
			var t = type(), title = val('title'), body = val('body'), url = val('url'), d = dims(), html = '';
			var label = '<span class="adp_label">' + esc(txt.label || 'Advertisement') + '</span>';
			if (t === 'banner') {
				if (imageUrl)
					html = '<div class="adp_ad adp_banner"><a href="#" onclick="return false"><img src="' + esc(imageUrl) + '" alt="' + esc(title) + '"'
						+ (d.w ? ' style="max-width:min(100%,' + d.w + 'px)"' : '') + '></a></div>';
			}
			else if (t === 'text') {
				if (title || body)
					html = '<div class="adp_ad adp_text"><a class="adp_text_title" href="#" onclick="return false">' + esc(title) + '</a><span class="adp_text_body">' + esc(body)
						+ '</span><span class="adp_text_url">' + esc(host(url)) + '</span></div>';
			}
			else if (t === 'sponsored') {
				if (title || body || imageUrl)
					html = '<div class="adp_ad adp_sponsored"><div class="adp_sponsored_head"><span class="adp_badge">' + esc(txt.sponsored || 'Sponsored') + '</span> <strong>' + esc(title) + '</strong></div>'
						+ (imageUrl ? '<img class="adp_sponsored_img" src="' + esc(imageUrl) + '" alt="">' : '')
						+ '<p>' + esc(body).replace(/\n/g, '<br>') + '</p><span class="button">' + esc(txt.learn_more || 'Learn more') + '</span></div>';
			}
			else if (t === 'links') {
				var words = val('keywords').split(',').map(function (w) { return w.trim(); }).filter(Boolean);
				if (words.length)
					html = '<p style="text-align:left">' + esc(txt.links_sample || '').replace('%s', '<a class="adp_linkword" href="#" onclick="return false">' + esc(words[0]) + '</a>') + '</p>';
			}
			else if (t === 'html') {
				var code = val('html');
				if (code.trim()) {
					// Shown in a sandbox with scripts off, so nothing in the code can run here.
					box.innerHTML = '';
					var f = document.createElement('iframe');
					f.setAttribute('sandbox', '');
					f.setAttribute('title', 'preview');
					f.srcdoc = code;
					if (d.h)
						f.style.height = Math.min(d.h, 600) + 'px';
					box.appendChild(f);
					var note = document.createElement('p');
					note.className = 'adp_help';
					note.textContent = txt.html_note || '';
					box.appendChild(note);
					return;
				}
			}
			box.innerHTML = html ? '<div class="adp_place' + (box.getAttribute('data-style') === 'post' ? ' adp_style_post' : '') + '">' + label + html + '</div>'
				: '<div class="adp_preview_empty">' + esc(txt.empty || '') + '</div>';
		}

		var file = form.querySelector('input[type="file"][name="image"]');
		if (file)
			file.addEventListener('change', function () {
				var f = file.files && file.files[0];
				if (!f || !/^image\//.test(f.type)) {
					render();
					return;
				}
				var reader = new FileReader();
				reader.onload = function () { imageUrl = reader.result; render(); };
				reader.readAsDataURL(f);
			});
		form.addEventListener('input', render);
		form.addEventListener('change', render);
		render();
	}

	function init() {
		document.querySelectorAll('form[data-adp-form]').forEach(preview);
	}
	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', init);
	else
		init();
})();
