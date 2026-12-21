/**
 * AI Assistant for SMF 2.1
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
(function () {
	'use strict';

	var C = window.aiAssistConfig;
	if (!C)
		return;
	var T = C.txt;

	/* ---------- helpers ---------- */

	function el(tag, props, children) {
		var node = document.createElement(tag);
		if (props)
			for (var k in props) {
				if (!props.hasOwnProperty(k))
					continue;
				if (k === 'text')
					node.textContent = props[k];
				else if (k === 'className')
					node.className = props[k];
				else
					node.setAttribute(k, props[k]);
			}
		(children || []).forEach(function (c) {
			if (c)
				node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		});
		return node;
	}

	function htmlToText(html) {
		return new DOMParser().parseFromString(String(html), 'text/html').body.textContent;
	}

	function option(value, label) {
		return el('option', { value: value, text: label });
	}

	function request(sa, data) {
		var fd = new FormData();
		fd.append(C.sessionVar, C.sessionId);
		for (var k in data)
			if (data.hasOwnProperty(k) && data[k] !== undefined && data[k] !== null)
				fd.append(k, data[k]);

		return fetch(C.url + ';sa=' + sa, {
			method: 'POST',
			body: fd,
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest' }
		})
			.then(function (r) { return r.text(); })
			.then(function (t) {
				try { return JSON.parse(t); }
				catch (e) { return { ok: false, error: T.error }; }
			})
			.catch(function () { return { ok: false, error: T.error }; });
	}

	function copyText(text, btn) {
		var done = function () {
			var old = btn.textContent;
			btn.textContent = T.copied;
			setTimeout(function () { btn.textContent = old; }, 1500);
		};
		var fallback = function () {
			var tmp = el('textarea');
			tmp.value = text;
			document.body.appendChild(tmp);
			tmp.select();
			try { document.execCommand('copy'); done(); } catch (e) {}
			document.body.removeChild(tmp);
		};
		if (navigator.clipboard && window.isSecureContext)
			navigator.clipboard.writeText(text).then(done, fallback);
		else
			fallback();
	}

	function providerPicker() {
		var ids = Object.keys(C.providers || {});
		if (ids.length < 2)
			return null;
		var sel = el('select', { className: 'aiassist_provider_select', title: T.provider, 'aria-label': T.provider });
		sel.appendChild(option('', T.provider + ': ' + T.provider_default));
		ids.forEach(function (id) { sel.appendChild(option(id, C.providers[id])); });
		return sel;
	}

	/* Plain text from the AI -> safe DOM (paragraphs and "- " bullet lists). */
	function renderPlain(text) {
		var frag = document.createDocumentFragment();
		var list = null;
		text.split(/\n/).forEach(function (line) {
			var t = line.trim();
			if (!t) {
				list = null;
				return;
			}
			var m = t.match(/^(?:[-*•]|\d+[.)])\s+(.*)$/);
			if (m) {
				if (!list) {
					list = el('ul');
					frag.appendChild(list);
				}
				list.appendChild(el('li', { text: m[1].replace(/\*\*/g, '') }));
			}
			else {
				list = null;
				frag.appendChild(el('p', { text: t.replace(/\*\*/g, '') }));
			}
		});
		return frag;
	}

	/* ---------- editor integration (SCEditor or plain textarea) ---------- */

	function getEditor(ta) {
		try {
			if (window.sceditor && sceditor.instance) {
				var i = sceditor.instance(ta);
				if (i)
					return i;
			}
		} catch (e) {}
		try {
			if (window.jQuery) {
				var j = jQuery(ta).data('sceditor');
				if (j)
					return j;
			}
		} catch (e) {}
		return null;
	}

	function getText(ta) {
		var e = getEditor(ta);
		if (e)
			try { return e.val(); } catch (x) {}
		return ta.value;
	}

	function setText(ta, value) {
		var e = getEditor(ta);
		if (e)
			try { e.val(value); return; } catch (x) {}
		ta.value = value;
	}

	function insertText(ta, value) {
		var e = getEditor(ta);
		if (e)
			try { e.insert(value); return; } catch (x) {}
		var s = ta.selectionStart || 0, en = ta.selectionEnd || 0;
		ta.value = ta.value.slice(0, s) + value + ta.value.slice(en);
	}

	function buildEditorBar(ta) {
		if (ta.getAttribute('data-aiassist'))
			return;
		ta.setAttribute('data-aiassist', '1');

		var tasks = Object.assign({}, C.tasks || {});
		if (!Object.keys(tasks).length)
			return;

		var subjectInput = ta.form ? ta.form.querySelector('input[name="subject"]') : null;
		if (tasks.title && !subjectInput)
			delete tasks.title;

		var bar = el('div', { className: 'aiassist_bar' });
		var toggle = el('button', { type: 'button', className: 'button aiassist_toggle', 'aria-expanded': 'false' }, [el('span', { className: 'aiassist_spark', text: '✦' }), ' ' + T.assistant]);
		var panel = el('div', { className: 'aiassist_panel', hidden: 'hidden' });
		var actions = el('div', { className: 'aiassist_actions' });
		var status = el('div', { className: 'aiassist_status', role: 'status', 'aria-live': 'polite' });
		var result = el('div', { className: 'aiassist_result', hidden: 'hidden' });
		var picker = providerPicker();
		var buttons = [];

		toggle.addEventListener('click', function () {
			var open = panel.hasAttribute('hidden');
			if (open)
				panel.removeAttribute('hidden');
			else
				panel.setAttribute('hidden', 'hidden');
			toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
		});

		function setStatus(text, isError) {
			status.textContent = text || '';
			status.className = 'aiassist_status' + (isError ? ' aiassist_error' : '') + (text === T.working ? ' aiassist_busy' : '');
		}

		function busy(on) {
			buttons.forEach(function (b) { b.disabled = on; });
			setStatus(on ? T.working : '');
		}

		function showResult(res) {
			result.innerHTML = '';
			result.removeAttribute('hidden');

			if (res.titles && res.titles.length && subjectInput) {
				result.appendChild(el('div', { className: 'aiassist_result_label', text: T.use_title }));
				var chips = el('div', { className: 'aiassist_chips' });
				res.titles.forEach(function (title) {
					var chip = el('button', { type: 'button', className: 'aiassist_chip', text: title });
					chip.addEventListener('click', function () {
						subjectInput.value = title;
						subjectInput.dispatchEvent(new Event('input', { bubbles: true }));
						result.setAttribute('hidden', 'hidden');
					});
					chips.appendChild(chip);
				});
				result.appendChild(chips);
				result.appendChild(el('div', { className: 'aiassist_meta', text: res.provider }));
				return;
			}

			var output = el('textarea', { className: 'aiassist_output', rows: '8', 'aria-label': T.assistant });
			output.value = res.text;
			var replaceBtn = el('button', { type: 'button', className: 'button active', text: T.replace });
			var insertBtn = el('button', { type: 'button', className: 'button', text: T.insert });
			var copyBtn = el('button', { type: 'button', className: 'button', text: T.copy });
			var discardBtn = el('button', { type: 'button', className: 'button', text: T.discard });

			replaceBtn.addEventListener('click', function () { setText(ta, output.value); result.setAttribute('hidden', 'hidden'); });
			insertBtn.addEventListener('click', function () { insertText(ta, output.value); result.setAttribute('hidden', 'hidden'); });
			copyBtn.addEventListener('click', function () { copyText(output.value, copyBtn); });
			discardBtn.addEventListener('click', function () { result.setAttribute('hidden', 'hidden'); });
			output.addEventListener('keydown', function (e) {
				if (e.key === 'Escape') {
					e.preventDefault();
					result.setAttribute('hidden', 'hidden');
				}
			});

			result.appendChild(output);
			result.appendChild(el('div', { className: 'aiassist_result_buttons' }, [replaceBtn, insertBtn, copyBtn, discardBtn, el('span', { className: 'aiassist_meta', text: res.provider })]));
		}

		function run(task, extra) {
			var text = (getText(ta) || '').trim();
			if (!text && task !== 'reply') {
				setStatus(T.empty, true);
				return;
			}
			var data = { task: task, text: text, topic: C.topic, board: C.board, page: C.page, pageToken: C.pageToken };
			for (var k in extra || {})
				data[k] = extra[k];
			if (picker && picker.value)
				data.provider = picker.value;

			busy(true);
			request('run', data).then(function (res) {
				busy(false);
				if (!res.ok) {
					setStatus(res.error || T.error, true);
					return;
				}
				showResult(res);
			});
		}

		function simpleButton(task) {
			var b = el('button', { type: 'button', className: 'button aiassist_action', text: tasks[task] });
			b.addEventListener('click', function () { run(task); });
			buttons.push(b);
			return b;
		}

		['proofread', 'improve', 'shorten', 'expand', 'title', 'reply'].forEach(function (task) {
			if (tasks[task])
				actions.appendChild(simpleButton(task));
		});

		if (tasks.tone) {
			var toneSel = el('select', { 'aria-label': tasks.tone });
			Object.keys(C.tones).forEach(function (t) { toneSel.appendChild(option(t, C.tones[t])); });
			var toneBtn = el('button', { type: 'button', className: 'button', text: tasks.tone });
			toneBtn.addEventListener('click', function () { run('tone', { tone: toneSel.value }); });
			buttons.push(toneBtn);
			actions.appendChild(el('span', { className: 'aiassist_group' }, [toneSel, toneBtn]));
		}

		if (tasks.translate && C.languages.length) {
			var langSel = el('select', { 'aria-label': tasks.translate });
			C.languages.forEach(function (l) { langSel.appendChild(option(l, l)); });
			var langBtn = el('button', { type: 'button', className: 'button', text: tasks.translate });
			langBtn.addEventListener('click', function () { run('translate', { language: langSel.value }); });
			buttons.push(langBtn);
			actions.appendChild(el('span', { className: 'aiassist_group' }, [langSel, langBtn]));
		}

		panel.appendChild(actions);

		if (tasks.custom) {
			var input = el('input', { type: 'text', className: 'aiassist_custom_input', maxlength: '300', placeholder: T.custom_ph, 'aria-label': tasks.custom });
			var goBtn = el('button', { type: 'button', className: 'button', text: T.run });
			var go = function () {
				if (!input.value.trim()) {
					input.focus();
					return;
				}
				run('custom', { instruction: input.value });
			};
			goBtn.addEventListener('click', go);
			input.addEventListener('keydown', function (e) {
				if (e.key === 'Enter') {
					e.preventDefault();
					go();
				}
			});
			buttons.push(goBtn);
			panel.appendChild(el('div', { className: 'aiassist_custom' }, [el('label', { text: tasks.custom + ':' }), input, goBtn]));
		}

		if (picker)
			panel.appendChild(el('div', { className: 'aiassist_picker' }, [picker]));

		panel.appendChild(status);
		panel.appendChild(result);

		if (C.privacy)
			panel.appendChild(el('div', { className: 'aiassist_privacy' }, [
				C.privacy,
				C.privacyUrl ? ' ' : null,
				C.privacyUrl ? el('a', { href: C.privacyUrl, target: '_blank', rel: 'noopener', text: T.privacy_link }) : null
			]));

		bar.appendChild(toggle);
		bar.appendChild(panel);

		var container = ta.parentNode.querySelector('.sceditor-container');
		var anchor = container && container.parentNode === ta.parentNode ? container : ta;
		anchor.parentNode.insertBefore(bar, anchor);
	}

	/* ---------- topic summary ---------- */

	function buildSummary() {
		var posts = document.getElementById('forumposts');
		if (!posts)
			return;

		var box = el('div', { className: 'aiassist_summary' });
		var head = el('div', { className: 'aiassist_summary_head' });
		var btn = el('button', { type: 'button', className: 'button aiassist_summary_btn' }, [el('span', { className: 'aiassist_spark', text: '✦' }), ' ' + T.summary_button]);
		var body = el('div', { className: 'aiassist_summary_body', hidden: 'hidden' });
		var picker = providerPicker();

		head.appendChild(btn);
		if (picker)
			head.appendChild(picker);
		box.appendChild(head);
		box.appendChild(body);

		function load(regen) {
			btn.disabled = true;
			body.removeAttribute('hidden');
			body.innerHTML = '';
			body.appendChild(el('div', { className: 'aiassist_status aiassist_busy', text: T.working }));

			request('summary', { topic: C.topic, regen: regen ? 1 : 0, provider: picker ? picker.value : '' }).then(function (res) {
				btn.disabled = false;
				body.innerHTML = '';
				if (!res.ok) {
					body.appendChild(el('div', { className: 'aiassist_status aiassist_error', text: res.error || T.error }));
					return;
				}

				var title = el('h4', { className: 'aiassist_summary_title' }, [el('span', { className: 'aiassist_spark', text: '✦' }), ' ' + T.summary_title]);
				var hide = el('button', { type: 'button', className: 'aiassist_link', text: T.hide });
				hide.addEventListener('click', function () { body.setAttribute('hidden', 'hidden'); });
				title.appendChild(hide);
				body.appendChild(title);

				var content = el('div', { className: 'aiassist_summary_text' });
				content.appendChild(renderPlain(res.text));
				body.appendChild(content);

				var meta = el('div', { className: 'aiassist_meta', text: T.summary_by.replace('%1$s', res.provider).replace('%2$s', htmlToText(res.time)) });
				body.appendChild(meta);

				if (res.stale) {
					var regenBtn = el('button', { type: 'button', className: 'button', text: T.summary_regen });
					regenBtn.addEventListener('click', function () { load(true); });
					body.appendChild(el('div', { className: 'aiassist_stale' }, [el('span', { text: T.summary_stale + ' ' }), regenBtn]));
				}
			});
		}

		btn.addEventListener('click', function () { load(false); });
		posts.parentNode.insertBefore(box, posts);
	}

	/* ---------- moderation review buttons ---------- */

	function buildReview() {
		var nodes = document.querySelectorAll('[id^="msg"]');
		Array.prototype.forEach.call(nodes, function (node) {
			var m = node.id.match(/^msg(\d+)$/);
			if (!m)
				return;
			var msgId = m[1];

			var container = node, qb = null;
			for (var i = 0; i < 3 && container; i++) {
				qb = container.querySelector('ul.quickbuttons');
				if (qb)
					break;
				container = container.parentElement;
			}
			if (!qb || qb.querySelector('.aiassist_review_btn'))
				return;

			var link = el('a', { href: '#', className: 'aiassist_review_btn' }, [el('span', { className: 'aiassist_spark', text: '✦' }), ' ' + T.review_button]);
			qb.insertBefore(el('li', {}, [link]), qb.firstChild);

			link.addEventListener('click', function (e) {
				e.preventDefault();
				if (link.getAttribute('aria-busy') === 'true')
					return;
				link.setAttribute('aria-busy', 'true');
				var box = container.querySelector('.aiassist_verdict');
				if (!box) {
					box = el('div', { className: 'aiassist_verdict' });
					var target = container.querySelector('.postarea') || container.querySelector('.post') || container;
					target.appendChild(box);
				}
				box.className = 'aiassist_verdict';
				box.textContent = T.working;

				request('review', { msg: msgId }).then(function (res) {
					link.removeAttribute('aria-busy');
					box.innerHTML = '';
					if (!res.ok) {
						box.className = 'aiassist_verdict aiassist_error';
						box.textContent = res.error || T.error;
						return;
					}
					box.className = 'aiassist_verdict aiassist_verdict_' + res.verdict;
					var label = T['verdict_' + res.verdict] || res.verdict;
					box.appendChild(el('strong', { text: '✦ ' + label }));
					box.appendChild(document.createTextNode(' (' + res.confidence + '% ' + T.confidence + ')'));
					if (res.categories && res.categories.length) {
						var tags = el('span', { className: 'aiassist_tags' });
						res.categories.forEach(function (c) { tags.appendChild(el('span', { className: 'aiassist_tag', text: c.replace(/_/g, ' ') })); });
						box.appendChild(tags);
					}
					if (res.reason)
						box.appendChild(el('div', { text: res.reason }));
					var close = el('button', { type: 'button', className: 'aiassist_link', text: T.hide });
					close.addEventListener('click', function () { box.parentNode.removeChild(box); });
					box.appendChild(el('div', { className: 'aiassist_meta' }, [res.provider + ' · ', close]));
				});
			});
		});
	}

	/* ---------- boot ---------- */

	function scanEditors() {
		var areas = document.querySelectorAll('textarea[name="message"]');
		Array.prototype.forEach.call(areas, function (ta) {
			// Skip quick-edit boxes and anything inside our own UI.
			if (ta.closest('.aiassist_bar') || ta.closest('[id^="quick_edit_body"]'))
				return;
			buildEditorBar(ta);
		});
	}

	function boot() {
		if (Object.keys(C.tasks || {}).length)
			scanEditors();
		if (C.page === 'topic' && C.canSummarize)
			buildSummary();
		if (C.page === 'topic' && C.canReview)
			buildReview();
	}

	// SMF creates SCEditor on DOM ready; wait for the page to finish so the instance exists.
	if (document.readyState === 'complete')
		setTimeout(boot, 50);
	else
		window.addEventListener('load', function () { setTimeout(boot, 50); });
})();
