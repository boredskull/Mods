/* AdPro 1.1.1 - BoredSkull, ISC licence.
 * 1. Viewable impressions: tells the forum which ads were at least half in view for one second.
 * 2. Live preview on the buy, edit and admin campaign forms.
 */
(function () {
	'use strict';

	/* ---------------------------------------------------------------
	 * 1. Viewable impressions
	 * ------------------------------------------------------------ */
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

	/* ---------------------------------------------------------------
	 * 2. Live preview
	 * ------------------------------------------------------------ */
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
		viewable();
		document.querySelectorAll('form[data-adp-form]').forEach(preview);
	}
	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', init);
	else
		init();
})();
