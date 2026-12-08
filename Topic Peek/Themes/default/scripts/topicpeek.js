/**
 * Topic Peek for SMF 2.1
 *
 * Adds a Peek button to each topic in a topic list and shows the topic in
 * the #topicpeek sheet. This file holds no text: every word comes from the
 * sheet's markup (TopicPeek.template.php) or from the server.
 *
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.2
 */
(function () {
	'use strict';

	var sheet = document.getElementById('topicpeek');

	if (!sheet || typeof sheet.showModal !== 'function' || typeof window.fetch !== 'function')
		return;

	var q = function (sel) { return sheet.querySelector(sel); };
	var el = {
		board: q('.topicpeek_board'),
		subject: q('.topicpeek_subject'),
		stats: q('.topicpeek_stats'),
		tabs: q('.topicpeek_tabs'),
		scroll: q('.topicpeek_scroll'),
		author: q('.topicpeek_author'),
		avatar: q('.topicpeek_avatar'),
		name: q('.topicpeek_name'),
		group: q('.topicpeek_group'),
		time: q('.topicpeek_time'),
		unapproved: q('.topicpeek_flag_unapproved'),
		locked: q('.topicpeek_flag_locked'),
		loading: q('.topicpeek_loading'),
		error: q('.topicpeek_error'),
		ignored: q('.topicpeek_ignored'),
		reveal: q('.topicpeek_reveal'),
		post: q('.topicpeek_post'),
		body: q('.topicpeek_body'),
		modified: q('.topicpeek_modified'),
		attachments: q('.topicpeek_attachments'),
		attachList: q('.topicpeek_attachments ul'),
		open: q('.topicpeek_open'),
		latest: q('.topicpeek_latest'),
		unread: q('.topicpeek_unread'),
		prev: q('.topicpeek_prev'),
		next: q('.topicpeek_next'),
		close: q('.topicpeek_close')
	};

	var allowed = (sheet.getAttribute('data-allowed') || '').split(',').filter(Boolean);
	var buttons = [];
	var state = { index: -1, which: 'first', controller: null, trigger: null, request: 0, openedAt: 0 };

	// Move the sheet to the end of <body> so no theme container clips or transforms it.
	document.body.appendChild(sheet);

	// Native theme classes supply the palette. Keep explicit legacy colour overrides opt-in.
	function syncPalette() {
		var palette = window.getComputedStyle(sheet);
		['bg', 'fg', 'soft'].forEach(function (key) {
			sheet.toggleAttribute('data-custom-' + key, !!palette.getPropertyValue('--topicpeek-' + key).trim());
		});
	}

	if (sheet.getAttribute('data-button') === 'hover')
		document.documentElement.classList.add('topicpeek_hover');

	/* ---------- Buttons in the topic list ---------- */

	function addButtons() {
		var scope = document.getElementById('topic_container') || document.getElementById('messageindex') || document;
		var spans = scope.querySelectorAll('span[id^="msg_"]');

		Array.prototype.forEach.call(spans, function (span) {
			var id = parseInt(span.id.slice(4), 10);

			if (!id || allowed.indexOf(String(id)) === -1 || !span.querySelector('a[href]') || span.parentNode.querySelector('.topicpeek_btn'))
				return;

			var row = span.closest('.windowbg, .approvebg, [class*="windowbg"], tr, li') || span.parentNode;

			var btn = document.createElement('button');
			btn.type = 'button';
			btn.className = 'button topicpeek_btn';
			btn.setAttribute('aria-haspopup', 'dialog');
			btn.setAttribute('aria-controls', 'topicpeek');
			btn.title = sheet.getAttribute('data-title');
			btn.textContent = sheet.getAttribute('data-label');
			btn.setAttribute('data-msg', id);

			span.parentNode.insertBefore(btn, span.nextSibling);
			row.classList.add('topicpeek_row');
			buttons.push(btn);
		});
	}

	addButtons();

	if (!buttons.length)
		return;

	document.addEventListener('click', function (e) {
		var btn = e.target.closest ? e.target.closest('.topicpeek_btn') : null;

		if (!btn || buttons.indexOf(btn) === -1)
			return;

		e.preventDefault();
		e.stopPropagation();
		state.trigger = btn;
		show(buttons.indexOf(btn), 'first');
	});

	/* ---------- Loading ---------- */

	function url(msg, which, reveal) {
		var base = typeof smf_scripturl === 'string' ? smf_scripturl : 'index.php';
		return base + (base.indexOf('?') === -1 ? '?' : ';') + 'action=topicpeek;m=' + encodeURIComponent(msg) + ';which=' + which + (reveal ? ';reveal=1' : '');
	}

	function load(msg, which, reveal) {
		if (state.controller)
			state.controller.abort();
		var opts = { credentials: 'same-origin', cache: 'no-store', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } };
		state.controller = window.AbortController ? new AbortController() : null;
		if (state.controller)
			opts.signal = state.controller.signal;
		return fetch(url(msg, which, reveal), opts).then(function (r) {
			if (!r.ok)
				throw new Error(r.status);
			return r.json();
		}).then(function (data) {
			if (!data || data.error || !data.poster || !Array.isArray(data.attachments))
				throw new Error('peek');
			return data;
		});
	}

	/* ---------- The sheet ---------- */

	function setHidden(node, hidden) {
		if (node)
			node.hidden = hidden;
	}

	function reset() {
		[el.author, el.unapproved, el.locked, el.error, el.ignored, el.post, el.modified, el.attachments, el.latest, el.unread].forEach(function (n) { setHidden(n, true); });
		setHidden(el.loading, false);
		el.body.textContent = '';
		el.attachList.textContent = '';
		el.avatar.removeAttribute('src');
		el.modified.textContent = '';
		el.scroll.scrollTop = 0;
		sheet.setAttribute('aria-busy', 'true');
	}

	function safeUrl(value) {
		try { return !!value && /^(https?):$/.test(new URL(value, document.baseURI).protocol); }
		catch (e) { return false; }
	}

	function render(data) {
		// Metadata is plain text; only the server-rendered BBC body is HTML.
		el.board.textContent = data.board;
		el.subject.textContent = data.subject;
		el.stats.textContent = data.stats;

		el.name.textContent = '';
		if (safeUrl(data.poster.href)) {
			var a = document.createElement('a');
			a.href = data.poster.href;
			a.textContent = data.poster.name;
			el.name.appendChild(a);
		}
		else
			el.name.textContent = data.poster.name;

		el.group.textContent = data.poster.group || '';
		el.time.textContent = data.time;

		if (safeUrl(data.poster.avatar)) {
			el.avatar.src = data.poster.avatar;
			setHidden(el.avatar, false);
		}
		else
			setHidden(el.avatar, true);

		el.body.innerHTML = data.body;

		el.modified.textContent = data.modified || '';
		setHidden(el.modified, !data.modified || data.ignored);

		data.attachments.forEach(function (att) {
			var li = document.createElement('li');
			var link = document.createElement('a');
			link.href = att.href;
			link.textContent = att.name;
			li.appendChild(link);
			li.appendChild(document.createTextNode(' (' + att.size + ')'));
			el.attachList.appendChild(li);
		});
		setHidden(el.attachments, !data.attachments.length || data.ignored);

		setHidden(el.loading, true);
		setHidden(el.author, false);
		setHidden(el.unapproved, !data.unapproved);
		setHidden(el.locked, !data.locked);
		setHidden(el.ignored, !data.ignored);
		setHidden(el.post, !!data.ignored);

		el.open.href = data.which === 'last' ? data.msg_href : data.href;
		if (data.has_last) {
			el.latest.href = data.last_href;
			setHidden(el.latest, false);
		}

		var unreadLink = document.getElementById('newicon' + buttons[state.index].getAttribute('data-msg'));
		if (el.unread && unreadLink && unreadLink.href) {
			el.unread.href = unreadLink.href;
			setHidden(el.unread, false);
		}
		state.which = data.which;
		if (el.tabs) {
			setHidden(el.tabs, !data.has_last);
			Array.prototype.forEach.call(el.tabs.querySelectorAll('.topicpeek_tab'), function (tab) {
				var active = tab.getAttribute('data-which') === data.which;
				tab.setAttribute('aria-pressed', active ? 'true' : 'false');
				tab.classList.toggle('active', active);
			});
		}

		el.scroll.scrollTop = 0;
		sheet.removeAttribute('aria-busy');
	}

	function fail() {
		setHidden(el.loading, true);
		setHidden(el.error, false);
		sheet.removeAttribute('aria-busy');
	}

	function show(index, which, reveal) {
		if (index < 0 || index >= buttons.length)
			return;

		var btn = buttons[index];
		var msg = btn.getAttribute('data-msg');
		var link = btn.parentNode.querySelector('span[id^="msg_"] a');

		state.index = index;
		state.which = which;
		var request = ++state.request;

		buttons.forEach(function (b) { b.closest('.topicpeek_row') && b.closest('.topicpeek_row').classList.remove('topicpeek_current'); });
		btn.closest('.topicpeek_row') && btn.closest('.topicpeek_row').classList.add('topicpeek_current');

		el.prev.disabled = index === 0;
		el.next.disabled = index === buttons.length - 1;

		// Until the post arrives, show what the list already knows.
		if (which === 'first' && !reveal) {
			el.subject.textContent = link ? link.textContent : '';
			el.board.textContent = '';
			el.stats.textContent = '';
			if (el.tabs)
				setHidden(el.tabs, true);
			if (link)
				el.open.href = link.href;
		}

		reset();

		if (!sheet.open) {
			syncPalette();
			state.openedAt = Date.now();
			sheet.showModal();
		}

		load(msg, which, reveal).then(function (data) {
			if (sheet.open && state.request === request) {
				try { render(data); } catch (err) { reset(); fail(); }
			}
		}, function (err) {
			if (err && err.name === 'AbortError')
				return;
			if (sheet.open && state.request === request)
				fail();
		});

	}

	function step(dir) {
		var target = state.index + dir;

		if (target >= 0 && target < buttons.length) {
			state.trigger = buttons[target];
			show(target, 'first');
		}
	}

	el.prev.addEventListener('click', function () { step(-1); });
	el.next.addEventListener('click', function () { step(1); });
	el.close.addEventListener('click', function () { sheet.close(); });

	if (el.tabs)
		el.tabs.addEventListener('click', function (e) {
			var tab = e.target.closest('.topicpeek_tab');
			if (tab && (tab.getAttribute('data-which') !== state.which || !el.error.hidden))
				show(state.index, tab.getAttribute('data-which'));
		});

	el.reveal.addEventListener('click', function () {
		show(state.index, state.which, true);
	});

	// A click on the backdrop closes the sheet. The press and the release must both be
	// on the backdrop (so selecting text and letting go outside the sheet doesn't close
	// it), and not straight after opening (so double-clicking Peek doesn't close it).
	var backdropDown = false;

	function onBackdrop(e) {
		if (e.target !== sheet)
			return false;
		var r = sheet.getBoundingClientRect();
		return e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom;
	}

	sheet.addEventListener('pointerdown', function (e) {
		backdropDown = onBackdrop(e);
	});

	sheet.addEventListener('click', function (e) {
		var close = backdropDown && onBackdrop(e) && Date.now() - state.openedAt > 400;
		backdropDown = false;
		if (close)
			sheet.close();
	});

	sheet.addEventListener('keydown', function (e) {
		if (e.altKey || e.ctrlKey || e.metaKey || e.shiftKey || e.target.closest('input, textarea, select, [contenteditable], .topicpeek_body'))
			return;

		if (e.key === 'ArrowLeft' || e.key === '[') {
			e.preventDefault();
			step(-1);
		}
		else if (e.key === 'ArrowRight' || e.key === ']') {
			e.preventDefault();
			step(1);
		}
	});

	sheet.addEventListener('close', function () {
		if (sheet.open)
			return;
		++state.request;
		if (state.controller)
			state.controller.abort();
		state.controller = null;
		reset();
		sheet.removeAttribute('aria-busy');

		buttons.forEach(function (b) { b.closest('.topicpeek_row') && b.closest('.topicpeek_row').classList.remove('topicpeek_current'); });

		if (state.trigger && document.contains(state.trigger))
			state.trigger.focus();
	});
})();
