/* Newsletter Studio for SMF 2.1 - BoredSkull - ISC */
(function () {
	'use strict';

	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

	var form = document.getElementById('nl_editor_form');

	/* ---------- editor access ---------- */

	function editorInstance() {
		var ta = document.getElementById('nl_body');
		if (!ta || typeof sceditor === 'undefined')
			return null;
		try { return sceditor.instance(ta) || null; } catch (e) { return null; }
	}

	function insertText(text) {
		var ed = editorInstance();
		if (ed) {
			ed.insert(text);
			ed.focus();
			return;
		}
		var ta = document.getElementById('nl_body_html') || document.getElementById('nl_body');
		if (!ta)
			return;
		var s = ta.selectionStart || 0, e = ta.selectionEnd || 0;
		ta.value = ta.value.slice(0, s) + text + ta.value.slice(e);
		ta.selectionStart = ta.selectionEnd = s + text.length;
		ta.focus();
	}

	function getBody() {
		var ed = editorInstance();
		if (ed)
			return ed.val();
		var ta = document.getElementById('nl_body_html') || document.getElementById('nl_body');
		return ta ? ta.value : '';
	}

	function setBody(text) {
		var ed = editorInstance();
		if (ed) {
			ed.val(text);
			return;
		}
		var ta = document.getElementById('nl_body_html') || document.getElementById('nl_body');
		if (ta)
			ta.value = text;
	}

	$$('[data-nl-insert]').forEach(function (b) {
		b.addEventListener('click', function () { insertText(b.getAttribute('data-nl-insert')); });
	});

	/* ---------- counters ---------- */

	$$('[data-nl-count]').forEach(function (input) {
		var max = parseInt(input.getAttribute('data-nl-count'), 10);
		var out = $('.nl_counter[data-for="' + input.id + '"]');
		function update() {
			if (!out) return;
			var n = input.value.length;
			out.textContent = n + ' / ' + max;
			out.classList.toggle('over', n > max);
		}
		input.addEventListener('input', update);
		update();
	});

	/* ---------- toggles ---------- */

	var ab = document.getElementById('nl_ab_toggle');
	if (ab)
		ab.addEventListener('change', function () { document.getElementById('nl_ab_fields').hidden = !ab.checked; });

	var members = document.getElementById('nl_aud_members');
	if (members)
		members.addEventListener('change', function () { document.getElementById('nl_member_filters').classList.toggle('nl_dim', !members.checked); });

	$$('[data-nl-toggle]').forEach(function (b) {
		b.addEventListener('click', function () {
			var t = document.getElementById(b.getAttribute('data-nl-toggle'));
			if (t) t.hidden = !t.hidden;
		});
	});

	$$('[data-nl-toggle-check]').forEach(function (c) {
		c.addEventListener('change', function () {
			var t = document.getElementById(c.getAttribute('data-nl-toggle-check'));
			if (t) t.hidden = !c.checked;
		});
	});

	$$('[data-nl-check-all]').forEach(function (c) {
		c.addEventListener('change', function () {
			$$('input[name="' + c.getAttribute('data-nl-check-all') + '"]').forEach(function (x) { x.checked = c.checked; });
		});
	});

	$$('[data-nl-confirm]').forEach(function (el) {
		el.addEventListener('click', function (e) {
			if (!window.confirm(el.getAttribute('data-nl-confirm')))
				e.preventDefault();
		});
	});

	$$('[data-nl-copy]').forEach(function (b) {
		b.addEventListener('click', function () {
			var t = document.getElementById(b.getAttribute('data-nl-copy'));
			if (!t) return;
			t.select();
			var done = function () { var old = b.textContent; b.textContent = '✓'; setTimeout(function () { b.textContent = old; }, 1200); };
			if (navigator.clipboard)
				navigator.clipboard.writeText(t.value).then(done, function () { document.execCommand('copy'); done(); });
			else { document.execCommand('copy'); done(); }
		});
	});

	/* ---------- preview ---------- */

	var frame = document.getElementById('nl_preview_frame');
	$$('[data-nl-device]').forEach(function (b) {
		b.addEventListener('click', function () {
			$$('[data-nl-device]').forEach(function (x) { x.classList.toggle('active', x === b); });
			var mobile = b.getAttribute('data-nl-device') === 'mobile';
			if (frame) frame.classList.toggle('mobile', mobile);
			var line = $('.nl_inbox_line');
			if (line) line.classList.toggle('mobile', mobile);
		});
	});
	$$('[data-nl-variant]').forEach(function (b) {
		b.addEventListener('click', function () {
			$$('[data-nl-variant]').forEach(function (x) { x.classList.toggle('active', x === b); });
			if (frame) frame.src = frame.getAttribute('data-base') + ';v=' + b.getAttribute('data-nl-variant');
		});
	});

	if (!form)
		return;

	function post(url, data) {
		data.append(form.getAttribute('data-session-var'), form.getAttribute('data-session-id'));
		return fetch(url, { method: 'POST', body: data, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (r) { return r.json(); });
	}

	/* ---------- audience estimate ---------- */

	var est = document.getElementById('nl_estimate');
	var timer = null;
	function estimate() {
		if (!est) return;
		var fd = new FormData();
		$$('[data-nl-aud]', form).forEach(function (el) {
			if (el.type === 'checkbox' && !el.checked) return;
			if (el.multiple) {
				Array.prototype.forEach.call(el.selectedOptions, function (o) { fd.append(el.name, o.value); });
				return;
			}
			fd.append(el.name, el.value);
		});
		est.textContent = '…';
		post(form.getAttribute('data-estimate-url'), fd).then(function (j) {
			est.textContent = j && j.ok ? Number(j.count).toLocaleString() : '–';
		}, function () { est.textContent = '–'; });
	}
	$$('[data-nl-aud]', form).forEach(function (el) {
		el.addEventListener(el.tagName === 'INPUT' && el.type !== 'checkbox' ? 'input' : 'change', function () {
			clearTimeout(timer);
			timer = setTimeout(estimate, 450);
		});
	});

	/* ---------- AI ---------- */

	var draftToggle = $('[data-nl-ai-draft]');
	if (draftToggle)
		draftToggle.addEventListener('click', function () { var box = document.getElementById('nl_ai_draft_box'); box.hidden = !box.hidden; });

	$$('[data-nl-ai]').forEach(function (b) {
		b.addEventListener('click', function () {
			var task = b.getAttribute('data-nl-ai');
			var target = b.getAttribute('data-target');
			var out = $('.nl_ai_out[data-for="' + target + '"]');
			var fd = new FormData();
			fd.append('task', task);
			fd.append('subject', (document.getElementById('nl_subject') || {}).value || '');
			fd.append('body', getBody());
			var brief = document.getElementById('nl_ai_brief');
			if (brief) fd.append('brief', brief.value);

			var label = b.textContent;
			b.disabled = true;
			b.textContent = '…';
			post(form.getAttribute('data-ai-url'), fd).then(function (j) {
				b.disabled = false;
				b.textContent = label;
				if (!out) return;
				out.innerHTML = '';
				if (!j || !j.ok) {
					out.textContent = (j && j.error) || 'Error';
					return;
				}
				j.items.forEach(function (item) {
					if (target === 'body') {
						var pre = document.createElement('pre');
						pre.textContent = item;
						var use = document.createElement('button');
						use.type = 'button';
						use.textContent = out.getAttribute('data-use') || '→ Use this';
						use.addEventListener('click', function () { setBody(item); out.innerHTML = ''; });
						out.appendChild(pre);
						out.appendChild(use);
						return;
					}
					var opt = document.createElement('button');
					opt.type = 'button';
					opt.textContent = item;
					opt.addEventListener('click', function () {
						var input = document.getElementById(target);
						input.value = item;
						input.dispatchEvent(new Event('input'));
						out.innerHTML = '';
					});
					out.appendChild(opt);
				});
			}, function () {
				b.disabled = false;
				b.textContent = label;
			});
		});
	});
})();
