/*!
 * Skull Composer 1.1.9 for SMF 2.1
 * (c) 2026 BoredSkull - https://boredskull.net
 * ISC License
 *
 * Takes over sceditor.create() for editors the server has enabled and mounts a
 * source-mode composer on the original textarea instead. The textarea stays the
 * single source of truth, so the form, drafts, previews and quick reply all keep
 * working, and an SCEditor-compatible shim covers code that talks to the editor.
 */
(function () {
	'use strict';

	if (window.SkullComposer)
		return;

	var CFG = window.skcConfig || {};
	var TXT = window.skcTxt || {};
	var instances = [];
	var extraCommands = [];
	var uploadSeq = 0;
	var topicToolsDone = false;

	/* ------------------------------------------------------------------ *
	 * Small helpers
	 * ------------------------------------------------------------------ */

	function t(key) {
		var s = Object.prototype.hasOwnProperty.call(TXT, key) ? String(TXT[key]) : key;
		for (var i = 1; i < arguments.length; i++)
			s = s.split('{' + (i - 1) + '}').join(String(arguments[i]));
		return s;
	}

	function el(tag, attrs, kids) {
		var e = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				var v = attrs[k];
				if (v == null || v === false)
					return;
				if (k === 'class')
					e.className = v;
				else if (k === 'text')
					e.textContent = v;
				else if (k === 'svg')
					e.innerHTML = v; // static icon markup only
				else if (k.slice(0, 2) === 'on' && typeof v === 'function')
					e.addEventListener(k.slice(2), v);
				else
					e.setAttribute(k, v === true ? '' : v);
			});
		}
		(kids || []).forEach(function (c) {
			if (c != null)
				e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
		});
		return e;
	}

	function debounce(fn, ms) {
		var h;
		return function () {
			var a = arguments, s = this;
			clearTimeout(h);
			h = setTimeout(function () { fn.apply(s, a); }, ms);
		};
	}

	function mkStore(type) {
		var s = null;
		try {
			s = window[type];
			s.setItem('__skc', '1');
			s.removeItem('__skc');
		} catch (e) {
			s = null;
		}
		return {
			get: function (k) { if (!s) return null; try { var v = s.getItem(k); return v == null ? null : JSON.parse(v); } catch (e) { return null; } },
			set: function (k, v) { if (!s) return; try { s.setItem(k, JSON.stringify(v)); } catch (e) { /* quota */ } },
			del: function (k) { if (!s) return; try { s.removeItem(k); } catch (e) { /* ignore */ } },
			keys: function () { var out = []; if (!s) return out; try { for (var i = 0; i < s.length; i++) out.push(s.key(i)); } catch (e) { /* ignore */ } return out; }
		};
	}
	var store = mkStore('localStorage');
	var sstore = mkStore('sessionStorage');

	function endpoint(sa, params) {
		var u = CFG.url + ';sa=' + sa;
		if (params)
			Object.keys(params).forEach(function (k) { u += ';' + k + '=' + encodeURIComponent(params[k]); });
		return u;
	}

	function parseJSON(r) {
		return r.text().then(function (body) {
			var j = null;
			try { j = JSON.parse(body); } catch (e) { throw new Error(t('err_server')); }
			if (!r.ok || (j && j.error))
				throw new Error((j && j.message) || t('err_server'));
			return j;
		});
	}

	function getJSON(sa, params) {
		return fetch(endpoint(sa, params), {
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
		}).then(parseJSON);
	}

	function postJSON(sa, data) {
		var body = new URLSearchParams();
		Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
		body.append(CFG.sessVar, CFG.sessId);
		return fetch(endpoint(sa), {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' },
			body: body
		}).then(parseJSON);
	}

	function hasTag(tag) {
		return !CFG.tags || !CFG.tags.length || CFG.tags.indexOf(tag) >= 0;
	}

	function timeAgo(ts) {
		var s = Math.max(0, Math.round((Date.now() - ts) / 1000));
		if (s < 60) return t('ago_s');
		if (s < 3600) return t('ago_m', Math.round(s / 60));
		if (s < 86400) return t('ago_h', Math.round(s / 3600));
		return t('ago_d', Math.round(s / 86400));
	}

	function htmlToText(html) {
		try {
			return new DOMParser().parseFromString(String(html), 'text/html').body.textContent || '';
		} catch (e) {
			return String(html).replace(/<[^>]*>/g, '');
		}
	}

	function isTransparent(c) {
		return !c || c === 'transparent' || /^rgba\(.*,\s*0\)$/.test(c);
	}

	function sceCommand(code) {
		try {
			var sc = window.sceditor || (window.jQuery && window.jQuery.sceditor);
			if (sc && sc.command && typeof sc.command.get === 'function')
				return sc.command.get(code);
		} catch (e) { /* ignore */ }
		return null;
	}

	/**
	 * The 11-character video ID from any YouTube address (watch, youtu.be,
	 * shorts, live, embed), a bare ID or a [youtube] tag. '' if there isn't one.
	 */
	function youtubeId(v) {
		v = String(v || '').trim().replace(/^\[youtube\]|\[\/youtube\]$/gi, '').trim();
		if (/^[\w-]{11}$/.test(v))
			return v;
		if (!/^(?:https?:)?(?:\/\/)?(?:[\w-]+\.)*(?:youtube(?:-nocookie)?\.com|youtu\.be)\//i.test(v))
			return '';
		var m = /(?:youtu\.be\/|\/(?:embed|shorts|live|v|e)\/|[?&](?:amp;)?v=)([\w-]{11})(?![\w-])/i.exec(v);
		return m ? m[1] : '';
	}

	function primary() {
		for (var i = 0; i < instances.length; i++)
			if (!instances[i].lite && instances[i].mode === 'full')
				return instances[i];
		return null;
	}

	/** Storage key shared by the composer, the classic editor and quick reply. */
	function keyFor(ta, lite, qeMsg) {
		var p = ['skc:d', CFG.scope, CFG.topic || 0, CFG.board || 0, CFG.msg || 0];
		if (lite)
			p.push('qe', qeMsg || 0);
		else if (CFG.scope !== 'topics')
			p.push(ta.id || ta.name || 'x');
		if (!lite && CFG.item)
			p.push(CFG.item);
		return p.join(':');
	}

	function guestClassic() {
		return !!CFG.isGuest && store.get('skc:classic') === '1';
	}

	/* ------------------------------------------------------------------ *
	 * Icons (24x24, stroke = currentColor)
	 * ------------------------------------------------------------------ */

	function svg(inner) {
		return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + inner + '</svg>';
	}

	var ICONS = {
		bold: svg('<path d="M7 5h6a3.5 3.5 0 0 1 0 7H7z"/><path d="M7 12h7a3.5 3.5 0 0 1 0 7H7z"/>'),
		italic: svg('<line x1="19" y1="4" x2="10" y2="4"/><line x1="14" y1="20" x2="5" y2="20"/><line x1="15" y1="4" x2="9" y2="20"/>'),
		underline: svg('<path d="M6 4v6a6 6 0 0 0 12 0V4"/><line x1="4" y1="20" x2="20" y2="20"/>'),
		strike: svg('<path d="M16 5H10a3 3 0 0 0 0 6h4"/><line x1="4" y1="12" x2="20" y2="12"/><path d="M15 12a3 3 0 0 1 0 6H8"/>'),
		superscript: svg('<path d="m4 19 8-8"/><path d="m12 19-8-8"/><path d="M20 12h-4c0-1.5.44-2 1.5-2.5S20 8.33 20 7.3c0-.8-.6-1.3-1.5-1.3-.7 0-1.3.3-1.8.9"/>'),
		subscript: svg('<path d="m4 5 8 8"/><path d="m12 5-8 8"/><path d="M20 19h-4c0-1.5.44-2 1.5-2.5S20 15.33 20 14.3c0-.8-.6-1.3-1.5-1.3-.7 0-1.3.3-1.8.9"/>'),
		font: svg('<polyline points="3 19 8 5 13 19"/><line x1="4.8" y1="14" x2="11.2" y2="14"/><circle cx="17.5" cy="16" r="3"/><line x1="20.5" y1="13" x2="20.5" y2="19"/>'),
		pre: svg('<polyline points="4 17 10 11 4 5"/><line x1="12" y1="19" x2="20" y2="19"/>'),
		left: svg('<line x1="17" y1="10" x2="3" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="17" y1="18" x2="3" y2="18"/>'),
		center: svg('<line x1="18" y1="10" x2="6" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="18" y1="18" x2="6" y2="18"/>'),
		right: svg('<line x1="21" y1="10" x2="7" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="21" y1="18" x2="7" y2="18"/>'),
		justify: svg('<line x1="21" y1="10" x2="3" y2="10"/><line x1="21" y1="6" x2="3" y2="6"/><line x1="21" y1="14" x2="3" y2="14"/><line x1="21" y1="18" x2="3" y2="18"/>'),
		size: svg('<polyline points="4 7 4 4 20 4 20 7"/><line x1="9" y1="20" x2="15" y2="20"/><line x1="12" y1="4" x2="12" y2="20"/>'),
		color: svg('<path d="M12 2.69l5.66 5.66a8 8 0 1 1-11.31 0z"/>'),
		floatleft: svg('<rect x="3" y="5" width="8" height="8" rx="1"/><line x1="14" y1="6" x2="21" y2="6"/><line x1="14" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>'),
		floatright: svg('<rect x="13" y="5" width="8" height="8" rx="1"/><line x1="3" y1="6" x2="10" y2="6"/><line x1="3" y1="12" x2="10" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>'),
		youtube: svg('<rect x="2" y="5" width="20" height="14" rx="4"/><polygon class="skc-fill" points="10 9 15 12 10 15 10 9"/>'),
		image: svg('<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>'),
		link: svg('<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'),
		email: svg('<rect x="2" y="4" width="20" height="16" rx="2"/><polyline points="22,6 12,13 2,6"/>'),
		bulletlist: svg('<line x1="9" y1="6" x2="20" y2="6"/><line x1="9" y1="12" x2="20" y2="12"/><line x1="9" y1="18" x2="20" y2="18"/><circle cx="4.5" cy="6" r="1"/><circle cx="4.5" cy="12" r="1"/><circle cx="4.5" cy="18" r="1"/>'),
		orderedlist: svg('<line x1="10" y1="6" x2="21" y2="6"/><line x1="10" y1="12" x2="21" y2="12"/><line x1="10" y1="18" x2="21" y2="18"/><path d="M4 6h1v4"/><path d="M4 10h2"/><path d="M6 18H4c0-1 2-2 2-3s-1-1.5-2-1"/>'),
		horizontalrule: svg('<line x1="3" y1="12" x2="21" y2="12"/>'),
		table: svg('<rect x="3" y="3" width="18" height="18" rx="2"/><line x1="3" y1="9" x2="21" y2="9"/><line x1="3" y1="15" x2="21" y2="15"/><line x1="12" y1="3" x2="12" y2="21"/>'),
		code: svg('<polyline points="16 18 22 12 16 6"/><polyline points="8 6 2 12 8 18"/>'),
		quote: svg('<path d="M10 11H6a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v6c0 2.5-1.5 4-4 4"/><path d="M19 11h-4a1 1 0 0 1-1-1V7a1 1 0 0 1 1-1h3a1 1 0 0 1 1 1v6c0 2.5-1.5 4-4 4"/>'),
		removeformat: svg('<path d="M4 7V4h16v3"/><path d="M5 20h6"/><path d="M13 4 8 20"/><line x1="15" y1="15" x2="20" y2="20"/><line x1="20" y1="15" x2="15" y2="20"/>'),
		emoticon: svg('<circle cx="12" cy="12" r="10"/><path d="M8 14s1.5 2 4 2 4-2 4-2"/><line x1="9" y1="9" x2="9.01" y2="9"/><line x1="15" y1="9" x2="15.01" y2="9"/>'),
		eye: svg('<path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>'),
		more: svg('<circle class="skc-fill" cx="5" cy="12" r="1.6"/><circle class="skc-fill" cx="12" cy="12" r="1.6"/><circle class="skc-fill" cx="19" cy="12" r="1.6"/>'),
		plus: svg('<line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/>'),
		check: svg('<polyline points="20 6 9 17 4 12"/>'),
		pen: svg('<path d="M12 20h9"/><path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>'),
		chevron: svg('<polyline points="18 15 12 9 6 15"/>'),
		spoiler: svg('<path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/>')
	};

	var EMOJI = ('😀 😃 😄 😁 😆 😅 😂 🤣 😊 😇 🙂 🙃 😉 😌 😍 🥰 😘 😋 😛 😜 🤪 🤨 🧐 🤓 😎 🥳 😏 😒 😞 😔 😟 😕 🙁 😣 ' +
		'😖 😫 😩 🥺 😢 😭 😤 😠 😡 🤯 😳 🥵 🥶 😱 😨 😰 🤔 🤭 🤫 😶 😐 😑 😬 🙄 😯 😴 🤤 😵 🤐 🤢 🤮 🤧 😷 🤒 🤕 💀 👻 ' +
		'👽 🤖 💩 👍 👎 👏 🙌 🙏 💪 👀 👋 🤝 ✌️ 🤞 🔥 ✨ 🎉 ❤️ 💔 💯 ✅ ❌ ⚠️ ❓ 💡 📌 🎮 🎵 ☕ 🍺 🍕 🎂 🏆 🚀').split(' ');

	var TABLE_TPL = '[table]\n[tr]\n[td]{sel}{cursor}[/td]\n[td][/td]\n[/tr]\n[tr]\n[td][/td]\n[td][/td]\n[/tr]\n[/table]';

	/* ------------------------------------------------------------------ *
	 * Toolbar actions. "this" is the Composer.
	 * ------------------------------------------------------------------ */

	function wrapper(open, close) {
		return function () { this.wrap(open, close); };
	}

	var ACTIONS = {
		bold: wrapper('[b]', '[/b]'),
		italic: wrapper('[i]', '[/i]'),
		underline: wrapper('[u]', '[/u]'),
		strike: wrapper('[s]', '[/s]'),
		superscript: wrapper('[sup]', '[/sup]'),
		subscript: wrapper('[sub]', '[/sub]'),
		left: wrapper('[left]', '[/left]'),
		center: wrapper('[center]', '[/center]'),
		right: wrapper('[right]', '[/right]'),
		quote: function () { this.wrapBlock('[quote]', '[/quote]'); },
		code: function () { this.wrapBlock('[code]\n', '\n[/code]'); },
		horizontalrule: function () { this.insertTemplate('[hr]\n{cursor}', true); },
		table: function () { this.insertTemplate(TABLE_TPL, true); },
		bulletlist: function () { this.makeList(false); },
		orderedlist: function () { this.makeList(true); },
		emoticon: function (anchor) { this.openEmoji(anchor); },
		removeformat: function () {
			var s = this.sel();
			if (!s.text) { this.flash(t('select_first')); return; }
			var clean = s.text.replace(/\[\/?(?:b|i|u|s|sup|sub|font|size|color|left|center|right|pre|tt|glow|shadow|move)(?:[= ][^\]]*)?\]/gi, '');
			this.replace(s.start, s.end, clean, 0, clean.length);
		},
		font: function (anchor) {
			var fonts = ['Arial', 'Arial Black', 'Comic Sans MS', 'Courier New', 'Georgia', 'Impact', 'Sans-serif', 'Serif', 'Times New Roman', 'Trebuchet MS', 'Verdana'];
			var self = this;
			this.showMenu('list', fonts.map(function (f) { return { label: f, style: 'font-family:' + f, value: f }; }), anchor, function (it) {
				self.wrap('[font=' + it.value + ']', '[/font]');
			});
		},
		size: function (anchor) {
			var sizes = ['8pt', '10pt', '12pt', '14pt', '18pt', '24pt', '36pt'];
			var self = this;
			this.showMenu('list', sizes.map(function (s, i) { return { label: t('size_' + (i + 1)) + ' (' + s + ')', style: 'font-size:' + Math.min(22, parseInt(s, 10)) + 'pt', value: s }; }), anchor, function (it) {
				self.wrap('[size=' + it.value + ']', '[/size]');
			});
		},
		color: function (anchor) {
			var self = this;
			var colors = CFG.colors && CFG.colors.length ? CFG.colors : ['black', 'red', 'yellow', 'pink', 'green', 'orange', 'purple', 'blue', 'beige', 'brown', 'teal', 'navy', 'maroon', 'limegreen', 'white'];
			var grid = el('div', { class: 'skc-colors', role: 'listbox', 'aria-label': t('btn_color') });
			colors.forEach(function (c) {
				grid.appendChild(el('button', {
					type: 'button', class: 'skc-swatch', title: c, 'aria-label': c, style: 'background:' + c,
					onmousedown: function (e) { e.preventDefault(); },
					onclick: function () { self.closePop(); self.wrap('[color=' + c + ']', '[/color]'); }
				}));
			});
			this.openPop(grid, anchor);
		},
		link: function (anchor) {
			var self = this, s = this.sel();
			var isUrl = /^(?:https?|ftps?):\/\//i.test(s.text.trim());
			this.formPop(anchor, [
				{ name: 'url', label: t('f_url'), value: isUrl ? s.text.trim() : '', placeholder: 'https://' },
				{ name: 'text', label: t('f_text'), value: isUrl ? '' : s.text }
			]).then(function (v) {
				if (!v || !v.url)
					return;
				var url = v.url.replace(/\]/g, '%5D');
				self.replaceSel(v.text ? '[url=' + url + ']' + v.text + '[/url]' : '[url]' + url + '[/url]');
			});
		},
		email: function (anchor) {
			var self = this, s = this.sel();
			var isMail = /^[^\s@]+@[^\s@]+$/.test(s.text.trim());
			this.formPop(anchor, [
				{ name: 'addr', label: t('f_email'), value: isMail ? s.text.trim() : '', type: 'email' },
				{ name: 'text', label: t('f_text'), value: isMail ? '' : s.text }
			]).then(function (v) {
				if (!v || !v.addr)
					return;
				self.replaceSel(v.text ? '[email=' + v.addr + ']' + v.text + '[/email]' : '[email]' + v.addr + '[/email]');
			});
		},
		image: function (anchor) {
			var self = this, s = this.sel();
			this.formPop(anchor, [
				{ name: 'url', label: t('f_image'), value: /^https?:\/\//i.test(s.text.trim()) ? s.text.trim() : '', placeholder: 'https://' },
				{ name: 'width', label: t('f_width'), placeholder: t('f_optional'), type: 'number' }
			]).then(function (v) {
				if (!v || !v.url)
					return;
				var w = parseInt(v.width, 10);
				self.replaceSel('[img' + (w > 0 ? ' width=' + w : '') + ']' + v.url + '[/img]');
			});
		},
		youtube: function (anchor) {
			var self = this;
			this.formPop(anchor, [{ name: 'url', label: t('f_youtube'), placeholder: 'https://www.youtube.com/watch?v=' }]).then(function (v) {
				if (!v || !v.url)
					return;
				var id = youtubeId(v.url);
				if (!id) {
					self.flash(t('yt_invalid'));
					return;
				}
				// SMF's [youtube] tag takes the video ID, not the address.
				if (hasTag('youtube'))
					self.replaceSel('[youtube]' + id + '[/youtube]');
				else
					self.insertTemplate(v.url + '\n{cursor}', true);
			});
		}
	};

	/* ------------------------------------------------------------------ *
	 * SCEditor-compatible shim
	 * ------------------------------------------------------------------ */

	var EVENT_MAP = { valuechanged: 'input', keyup: 'keyup', keydown: 'keydown', keypress: 'keypress', blur: 'blur', focus: 'focus', paste: 'paste', contextmenu: 'contextmenu', input: 'input' };

	function makeShim(c) {
		var ta = c.ta;
		var dummy = document.createElement('div');
		var bound = [];
		var P;

		function self() { return P; }
		function on(events, fn) {
			if (typeof fn !== 'function')
				return;
			String(events).split(/[\s,]+/).forEach(function (ev) {
				var name = EVENT_MAP[ev];
				if (!name)
					return;
				ta.addEventListener(name, fn);
				bound.push([name, fn]);
			});
		}
		function off(events, fn) {
			String(events).split(/[\s,]+/).forEach(function (ev) {
				var name = EVENT_MAP[ev];
				bound = bound.filter(function (b) {
					if (b[0] === name && (!fn || b[1] === fn)) {
						ta.removeEventListener(b[0], b[1]);
						return false;
					}
					return true;
				});
			});
		}
		function evOrAct(name, act) {
			return function (fn) {
				if (typeof fn === 'function')
					on(name, fn);
				else
					act();
				return P;
			};
		}
		function insert(a, b) {
			c.reveal();
			c.insertAtCursor(a == null ? '' : String(a), b == null ? null : String(b));
			return P;
		}
		function wrapJq(node) {
			return window.jQuery ? window.jQuery(node) : node;
		}
		function Dummy() {}

		var api = {
			constructor: Dummy,
			opts: c.options || {},
			skc: c,
			val: function (v) { if (v === undefined) return ta.value; c.setValue(String(v)); return P; },
			getText: function () { return ta.value; },
			setText: function (v) { c.setValue(String(v)); return P; },
			getSourceEditorValue: function () { return ta.value; },
			setSourceEditorValue: function (v) { c.setValue(String(v)); return P; },
			getWysiwygEditorValue: function () { return ta.value; },
			insert: insert,
			insertText: insert,
			sourceEditorInsertText: insert,
			InsertText: function (text, clear) {
				c.reveal();
				if (clear)
					c.setValue(text == null ? '' : String(text));
				else
					c.insertAtCursor(text == null ? '' : String(text));
				return P;
			},
			wysiwygEditorInsertHtml: function (h, end) { return insert(htmlToText(h), end == null ? null : htmlToText(end)); },
			wysiwygEditorInsertText: insert,
			insertQuoteFast: function (id) { c.quoteMessages([parseInt(id, 10)]); return P; },
			inSourceMode: function () { return true; },
			sourceMode: function (v) { return v === undefined ? true : P; },
			toggleSourceMode: self,
			setTextMode: self,
			storeLastState: self,
			focus: evOrAct('focus', function () { ta.focus(); c.reveal(); }),
			blur: evOrAct('blur', function () { ta.blur(); }),
			keyUp: function (fn) { on('keyup', fn); return P; },
			keyDown: function (fn) { on('keydown', fn); return P; },
			keyPress: function (fn) { on('keypress', fn); return P; },
			nodeChanged: self,
			bind: function (events, fn) { on(events, fn); return P; },
			unbind: function (events, fn) { off(events, fn); return P; },
			addShortcut: self,
			removeShortcut: self,
			updateOriginal: self,
			getContentAreaContainer: function () { return wrapJq(dummy); },
			getBody: function () { return wrapJq(dummy); },
			width: function (w) { return w === undefined ? ta.offsetWidth : P; },
			height: function (h) { return h === undefined ? ta.offsetHeight : P; },
			readOnly: function (v) { if (v === undefined) return ta.readOnly; ta.readOnly = !!v; return P; },
			rtl: function (v) { if (v === undefined) return getComputedStyle(ta).direction === 'rtl'; ta.dir = v ? 'rtl' : 'ltr'; return P; },
			destroy: function () { c.destroy(); },
			expandToContent: self,
			emoticons: self,
			appendEmoticon: self,
			createPermanentDropDown: self,
			css: function () { return ''; },
			currentNode: function () { return null; },
			currentBlockNode: function () { return null; },
			closeDropDown: function () { c.closePop(); return P; },
			// Buttons from other mods open their own little forms with these.
			createDropDown: function (caller, name, content) {
				var box = el('div', { class: 'skc-form skc-form--mod sceditor-' + String(name || '').replace(/[^\w-]/g, '') });
				if (content && content.jquery)
					content = content.get(0);
				if (content && content.nodeType)
					box.appendChild(content);
				else if (content != null)
					box.innerHTML = String(content);
				var at = caller && caller.jquery ? caller.get(0) : caller;
				c.openPop(box, at && at.nodeType === 1 ? at : ta);
				var first = box.querySelector('input:not([type=hidden]), textarea, select');
				if (first)
					setTimeout(function () { first.focus(); }, 0);
				return P;
			},
			commands: new Proxy({}, { get: function (o, name) { return typeof name === 'string' ? sceCommand(name) || undefined : undefined; } }),
			_: function (s) {
				var args = arguments;
				return String(s).replace(/\{(\d+)\}/g, function (m, n) { return args[+n + 1] === undefined ? m : args[+n + 1]; });
			},
			isWysiwygMode: function () { return false; }
		};

		// Anything we don't implement becomes a harmless, chainable no-op.
		P = new Proxy(api, {
			get: function (target, prop) {
				if (prop in target)
					return target[prop];
				if (typeof prop === 'symbol' || prop === 'then' || prop === 'toJSON')
					return undefined;
				return self;
			}
		});
		return P;
	}

	/* ------------------------------------------------------------------ *
	 * The composer
	 * ------------------------------------------------------------------ */

	function Composer(ta, opts) {
		opts = opts || {};
		this.ta = ta;
		this.options = opts.options || {};
		this.cfg = (this.options && this.options.skComposer) || {};
		this.mode = opts.mode || this.cfg.mode || 'full';
		this.lite = !!opts.lite;
		this.busy = false;
		this.menu = null;
		this.pvReq = 0;
		this.mentionReq = 0;
		this.lastPreview = null;
		this.tab = 'write';
		this.initial = ta.value;
		this.qeMsg = 0;

		if (this.lite) {
			var host = ta.closest('[id^="msg_"]');
			this.qeMsg = host ? parseInt(host.id.replace('msg_', ''), 10) || 0 : 0;
		}

		ta.__skc = this;
		this.shim = makeShim(this);
		instances.push(this);

		if (window.jQuery) {
			try { window.jQuery(ta).data('sceditor', this.shim); } catch (e) { /* ignore */ }
		}

		this.build();
		this.bind();
		this.handoffIn();
		this.placePreviewButton();
		this.applyLayout();
		this.initAutosave();
		this.initDock();
		this.initNewReplies();
		this.applyPreviewMode();
		this.changed(true);

		if (!this.lite && this.mode === 'full' && CFG.topic)
			initTopicTools();

		try { ta.dispatchEvent(new CustomEvent('skc:ready', { bubbles: true, detail: { composer: this } })); } catch (e) { /* ignore */ }
	}

	Composer.prototype.build = function () {
		var self = this, ta = this.ta;

		var root = this.root = el('div', {
			class: 'skc skc--' + this.mode + (this.lite ? ' skc--lite' : ''),
			'data-preview': 'off'
		});
		this.inheritTheme(root);
		ta.parentNode.insertBefore(root, ta);

		this.banners = el('div', { class: 'skc-banners' });
		this.toolbar = el('div', { class: 'skc-toolbar', role: 'toolbar', 'aria-label': t('toolbar') });

		this.tabWrite = el('button', { type: 'button', class: 'skc-tab is-active', role: 'tab', 'aria-selected': 'true', text: t('write'), onclick: function () { self.showTab('write'); } });
		this.tabPreview = el('button', { type: 'button', class: 'skc-tab', role: 'tab', 'aria-selected': 'false', text: t('preview'), onclick: function () { self.showTab('preview'); } });
		this.tabs = el('div', { class: 'skc-tabs', role: 'tablist' }, [this.tabWrite, this.tabPreview]);

		this.write = el('div', { class: 'skc-write' });
		this.previewInner = el('div', { class: 'inner skc-preview-inner' });
		this.previewBox = el('div', { class: 'skc-preview', 'aria-live': 'polite', 'aria-label': t('preview') }, [
			el('div', { class: 'skc-preview-label', text: t('preview') }),
			el('div', { class: 'post' }, [this.previewInner])
		]);
		this.body = el('div', { class: 'skc-body' }, [this.write, this.previewBox]);

		this.statusMsg = el('span', { class: 'skc-status-msg', 'aria-live': 'polite' });
		this.counter = el('span', { class: 'skc-count' });
		var statusKids = [this.statusMsg, el('span', { class: 'skc-spacer' }), this.counter];
		if (CFG.allowClassic && !this.lite) {
			statusKids.push(el('button', { type: 'button', class: 'skc-linkbtn', text: t('classic'), title: t('classic_title'), onclick: function () { self.switchClassic(true); } }));
		}
		this.status = el('div', { class: 'skc-status' }, statusKids);

		this.pop = el('div', { class: 'skc-pop', hidden: true });

		root.appendChild(this.banners);
		root.appendChild(this.toolbar);
		this.smileyRow = this.buildSmileyRow();
		if (this.smileyRow)
			root.appendChild(this.smileyRow);
		root.appendChild(this.tabs);
		root.appendChild(this.body);
		root.appendChild(this.status);
		root.appendChild(this.pop);

		this.write.appendChild(ta);
		ta.classList.add('skc-input');
		ta.style.width = '';
		ta.style.height = '';
		ta.style.flexBasis = '';
		ta.style.display = '';
		ta.setAttribute('spellcheck', 'true');
		if (!ta.getAttribute('placeholder'))
			ta.setAttribute('placeholder', t(this.lite ? 'ph_lite' : 'ph'));

		this.defaultHint = [
			CFG.markdown ? t('hint_md') : null,
			CFG.slash ? t('hint_slash') : null,
			this.mentionsOn() ? t('hint_mention') : null
		].filter(Boolean).join(' · ');
		this.statusMsg.textContent = this.defaultHint;

		this.renderToolbar();
		this.applyTheme(root);

		if (typeof ResizeObserver !== 'undefined')
			new ResizeObserver(function () {
				self.checkNarrow();
				self.layoutToolbar();
				// Shown or resized since the last look (TinyPortal opens some editors hidden).
				if (root.clientWidth !== self.lastWidth) {
					self.lastWidth = root.clientWidth;
					self.autoGrow();
				}
			}).observe(root);
		this.checkNarrow();
	};

	/** SMF-style row of the forum's post-form smileys under the toolbar. */
	Composer.prototype.buildSmileyRow = function () {
		var self = this;
		if (!CFG.smileyRow || this.lite)
			return null;
		var list = (CFG.smileys || []).filter(function (sm) { return sm.p; });
		if (!list.length)
			return null;
		function button(sm) {
			return el('button', {
				type: 'button', class: 'skc-smiley', title: (sm.d ? sm.d + ' ' : '') + sm.c, 'aria-label': sm.d || sm.c,
				onmousedown: function (e) { e.preventDefault(); },
				onclick: function () {
					var s = self.sel(), v = self.ta.value;
					var text = (s.start > 0 && !/\s/.test(v[s.start - 1]) ? ' ' : '') + sm.c + ' ';
					self.replace(s.start, s.end, text, text.length);
				}
			}, [el('img', { src: sm.u, alt: sm.c, loading: 'lazy' })]);
		}
		var row = el('div', { class: 'skc-smileys', role: 'group', 'aria-label': t('smileys') });
		list.forEach(function (sm) { row.appendChild(button(sm)); });

		// "More": only the smileys whose location is Popup, like SMF's editor.
		var popup = (CFG.smileys || []).filter(function (sm) { return !sm.p; });
		if (popup.length) {
			var more = el('button', {
				type: 'button', class: 'skc-smiley-more', text: t('smileys_more'), title: t('smileys_more_title'), 'aria-haspopup': 'true',
				onmousedown: function (e) { e.preventDefault(); },
				onclick: function () {
					var grid = el('div', { class: 'skc-smiley-pop', role: 'group', 'aria-label': t('smileys_more_title') });
					popup.forEach(function (sm) { grid.appendChild(button(sm)); });
					self.openPop(grid, more);
				}
			});
			row.appendChild(more);
		}
		return row;
	};

	/**
	 * Take the look of the editor from the theme: the textarea's own border,
	 * radius, background, text colour and font, and the theme's link colour.
	 */
	Composer.prototype.inheritTheme = function (root) {
		var cs = getComputedStyle(this.ta);
		var set = function (k, v) { if (v) root.style.setProperty(k, v); };
		if (cs.borderTopStyle && cs.borderTopStyle !== 'none' && parseFloat(cs.borderTopWidth) > 0) {
			set('--skc-border-color', cs.borderTopColor);
			set('--skc-border-width', cs.borderTopWidth);
		}
		set('--skc-radius', cs.borderTopLeftRadius !== '0px' ? cs.borderTopLeftRadius : '');
		if (!isTransparent(cs.backgroundColor))
			set('--skc-field-bg', cs.backgroundColor);
		set('--skc-field-fg', cs.color);
		set('--skc-font', cs.fontFamily);
		set('--skc-font-size', cs.fontSize);
		var link = document.querySelector('#content_section a[href], #main_content_section a[href], #upper_section a[href], a[href]');
		if (link)
			set('--skc-accent', getComputedStyle(link).color);
		set('--skc-bar-bg', themeToolbarBg());
	};

	/**
	 * Background of the theme's own editor toolbar (jquery.sceditor.theme.css or
	 * the theme's rules), read from a hidden probe so the composer's toolbar band
	 * matches what the theme intends. Flat colour only; gradients are dropped.
	 */
	/** Background of the theme's highlighted button (.button.active), flat colour only. */
	function themeActiveButtonBg() {
		if (themeActiveButtonBg.v !== undefined)
			return themeActiveButtonBg.v;
		var v = '';
		try {
			var probe = el('a', { class: 'button active', style: 'position:absolute;left:-9999px;top:0;visibility:hidden', text: 'x' });
			document.body.appendChild(probe);
			var cs = getComputedStyle(probe);
			v = !isTransparent(cs.backgroundColor) ? cs.backgroundColor : '';
			probe.remove();
		} catch (e) { /* ignore */ }
		themeActiveButtonBg.v = v;
		return v;
	}

	function themeToolbarBg() {
		if (themeToolbarBg.v !== undefined)
			return themeToolbarBg.v;
		var v = '';
		try {
			var probe = el('div', { class: 'sceditor-container', style: 'position:absolute;left:-9999px;top:0;width:200px;visibility:hidden' }, [el('div', { class: 'sceditor-toolbar' })]);
			document.body.appendChild(probe);
			var c = getComputedStyle(probe.firstChild).backgroundColor;
			probe.remove();
			if (!isTransparent(c))
				v = c;
		} catch (e) { /* ignore */ }
		themeToolbarBg.v = v;
		return v;
	}

	Composer.prototype.applyTheme = function (target) {
		var n = target.parentElement, bg = '';
		while (n && n !== document.documentElement) {
			var c = getComputedStyle(n).backgroundColor;
			if (!isTransparent(c)) { bg = c; break; }
			n = n.parentElement;
		}
		if (!bg)
			bg = getComputedStyle(document.body).backgroundColor;
		if (isTransparent(bg))
			bg = '#fff';
		target.style.setProperty('--skc-bg', bg);
		target.style.setProperty('--skc-fg', getComputedStyle(target).color);
	};

	Composer.prototype.checkNarrow = function () {
		var narrow = this.root.clientWidth > 0 && this.root.clientWidth < 700;
		if (narrow !== this.narrow) {
			this.narrow = narrow;
			this.root.classList.toggle('skc--narrow', narrow);
			this.applyPreviewMode();
		}
	};

	Composer.prototype.renderToolbar = function () {
		var self = this, tb = this.toolbar;
		tb.textContent = '';

		var list = ((this.cfg.toolbar && this.cfg.toolbar.length) ? this.cfg.toolbar : (CFG.buttons || [])).slice();
		// Buttons that another mod added to the editor after our list was built.
		var known = { source: 1, maximize: 1 }, late = [];
		list.concat(CFG.buttons || []).forEach(function (b) { if (b) known[b.code] = 1; });
		String(this.options.toolbar || '').split(/[|,]+/).forEach(function (code) {
			code = code.trim();
			if (!code || known[code])
				return;
			known[code] = 1;
			var cmd = sceCommand(code);
			late.push({ code: code, desc: cmd && typeof cmd.tooltip === 'string' ? cmd.tooltip : null });
		});
		if (late.length)
			list = list.concat([null], late);
		var group = el('div', { class: 'skc-group' });
		function flush() {
			if (group.childNodes.length)
				tb.appendChild(group);
			group = el('div', { class: 'skc-group' });
		}
		list.forEach(function (b) {
			if (!b) { flush(); return; }
			var btn = self.makeButton(b);
			if (btn) group.appendChild(btn);
		});
		flush();

		var end = el('div', { class: 'skc-group skc-group--end' });
		this.moreBtn = el('button', {
			type: 'button', class: 'skc-btn skc-btn--more', hidden: true, title: t('more'), 'aria-label': t('more'), 'aria-haspopup': 'true', svg: ICONS.more,
			onmousedown: function (e) { e.preventDefault(); },
			onclick: function () { self.openMore(); }
		});
		this.moreBtn.appendChild(el('span', { class: 'skc-more-text', text: t('more_icons') }));
		end.appendChild(this.moreBtn);
		var hasEmoji = list.some(function (b) { return b && b.code === 'emoticon'; });
		if (CFG.emoji && !hasEmoji)
			end.appendChild(this.makeButton({ code: 'emoticon', desc: t('btn_emoticon') }));

		this.mqChip = el('button', { type: 'button', class: 'skc-chip', hidden: true, onmousedown: function (e) { e.preventDefault(); }, onclick: function () { self.insertMultiQuotes(); } });
		end.appendChild(this.mqChip);

		this.previewBtn = el('button', {
			type: 'button', class: 'skc-btn skc-btn--preview', 'aria-pressed': 'false',
			title: t('toggle_preview') + ' (Ctrl+Shift+P)', 'aria-label': t('toggle_preview'), svg: ICONS.eye,
			onmousedown: function (e) { e.preventDefault(); },
			onclick: function () { self.togglePreview(); }
		});
		end.appendChild(this.previewBtn);
		tb.appendChild(end);
		this.toolbarEnd = end;

		this.updateMqChip();
		requestAnimationFrame(function () { self.layoutToolbar(); });
	};

	/** Keep the toolbar to one row; buttons that don't fit move into "More". */
	Composer.prototype.layoutToolbar = function () {
		var tb = this.toolbar;
		if (!tb || !tb.clientWidth)
			return;
		var btns = Array.prototype.slice.call(tb.querySelectorAll('.skc-group:not(.skc-group--end) > .skc-btn'));
		var groups = Array.prototype.slice.call(tb.querySelectorAll('.skc-group:not(.skc-group--end)'));
		btns.forEach(function (b) { b.classList.remove('is-overflow'); });
		groups.forEach(function (g) { g.classList.remove('is-empty'); });
		this.moreBtn.hidden = true;
		this.overflow = [];

		tb.scrollLeft = 0;
		if (tb.scrollWidth <= tb.clientWidth + 1)
			return;

		this.moreBtn.hidden = false;
		var padRight = parseFloat(getComputedStyle(tb).paddingRight) || 0;
		var limit = tb.clientWidth - padRight - this.toolbarEnd.offsetWidth - 6;
		var cut = false, self = this;
		btns.forEach(function (b) {
			if (!cut && b.offsetLeft + b.offsetWidth > limit)
				cut = true;
			if (cut) {
				b.classList.add('is-overflow');
				self.overflow.push(b);
			}
		});
		groups.forEach(function (g) {
			if (!g.querySelector('.skc-btn:not(.is-overflow)'))
				g.classList.add('is-empty');
		});
		// Separators of emptied groups can still push past the edge; trim until it fits.
		for (var guard = 0; guard < 6 && tb.scrollWidth > tb.clientWidth + 1; guard++) {
			var visible = btns.filter(function (b) { return !b.classList.contains('is-overflow'); });
			var last = visible[visible.length - 1];
			if (last) {
				last.classList.add('is-overflow');
				this.overflow.unshift(last);
				if (!last.parentNode.querySelector('.skc-btn:not(.is-overflow)'))
					last.parentNode.classList.add('is-empty');
			}
		}
		tb.scrollLeft = 0;
	};

	Composer.prototype.openMore = function () {
		var self = this;
		if (!this.pop.hidden && this.pop.querySelector('.skc-more-grid')) {
			this.closePop();
			return;
		}
		var grid = el('div', { class: 'skc-more-grid', role: 'menu' });
		(this.overflow || []).forEach(function (b) {
			var def = b.__skcDef;
			if (!def)
				return;
			var icon = el('span', { class: 'skc-more-icon' });
			icon.innerHTML = b.innerHTML;
			var name = b.getAttribute('aria-label') || def.code;
			grid.appendChild(el('button', {
				type: 'button', class: 'skc-more-item', role: 'menuitem', title: name,
				onmousedown: function (e) { e.preventDefault(); },
				onclick: function () { self.closePop(); self.runButton(def, self.moreBtn); }
			}, [icon, el('span', { class: 'skc-more-label', text: name })]));
		});
		this.openPop(grid, this.moreBtn);
	};

	Composer.prototype.makeButton = function (b) {
		var self = this, code = b.code;
		var label = b.desc || (Object.prototype.hasOwnProperty.call(TXT, 'btn_' + code) ? t('btn_' + code) : code);
		var btn = el('button', { type: 'button', class: 'skc-btn', 'data-code': code, title: label, 'aria-label': label });

		// The forum's smileys are in their own row, so this button is emoji only.
		if (code === 'emoticon' && this.smileyRow) {
			label = t('emoji');
			btn.title = label;
			btn.setAttribute('aria-label', label);
		}

		if (ICONS[code])
			btn.innerHTML = ICONS[code];
		else if (b.image)
			btn.appendChild(el('img', { src: b.image, alt: '', width: 16, height: 16 }));
		else
			btn.appendChild(el('span', { class: 'skc-btn-text', text: code.length > 5 ? code.slice(0, 4) : code }));

		btn.__skcDef = b;
		btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
		btn.addEventListener('click', function () { self.runButton(b, btn); });
		return btn;
	};

	Composer.prototype.toolbarButton = function (code) {
		return this.toolbar.querySelector('[data-code="' + code + '"]');
	};

	Composer.prototype.runButton = function (b, anchor) {
		var code = b.code;
		if (ACTIONS[code])
			return ACTIONS[code].call(this, anchor || this.ta, b);

		var cmd = sceCommand(code);
		if (cmd && cmd.txtExec) {
			if (Array.isArray(cmd.txtExec))
				return this.wrap(cmd.txtExec[0] || '', cmd.txtExec[1] || '');
			if (typeof cmd.txtExec === 'function') {
				try { cmd.txtExec.call(this.shim, anchor || this.ta, this.sel().text); } catch (e) { if (window.console) console.warn('[Skull Composer]', code, e); }
				return;
			}
		}
		if (b.before != null || b.after != null)
			return this.wrap(b.before || '', b.after || '');
		if (/^[a-z0-9]+$/i.test(code) && hasTag(code))
			return this.wrap('[' + code + ']', '[/' + code + ']');

		// Last resort: a button that only has an action for the visual editor.
		if (cmd && typeof cmd.exec === 'function') {
			var before = this.ta.value;
			try { cmd.exec.call(this.shim, anchor || this.ta); } catch (e) { if (window.console) console.warn('[Skull Composer]', code, e); }
			if (this.ta.value !== before || !this.pop.hidden)
				return;
		}

		this.flash(t('btn_unsupported', code));
	};

	/* ---------- text editing primitives ---------- */

	Composer.prototype.sel = function () {
		var ta = this.ta;
		return { start: ta.selectionStart, end: ta.selectionEnd, text: ta.value.slice(ta.selectionStart, ta.selectionEnd) };
	};

	/**
	 * Replace [start, end) with text, keeping the browser's undo history.
	 * selA/selB are offsets inside the new text for the resulting selection.
	 */
	Composer.prototype.replace = function (start, end, text, selA, selB) {
		var ta = this.ta;
		if (start === end && text === '')
			return;
		// Quotes, uploads and other mods can insert while the preview is open.
		if (this.previewing) {
			this.tab = 'write';
			this.applyPreviewMode();
		}

		this.busy = true;
		var scrollY = window.pageYOffset;
		ta.focus({ preventScroll: true });
		ta.setSelectionRange(start, end);

		var ok = false;
		try {
			ok = text === '' ? document.execCommand('delete', false) : document.execCommand('insertText', false, text);
		} catch (e) {
			ok = false;
		}
		if (!ok) {
			ta.setRangeText(text, start, end, 'end');
			ta.dispatchEvent(new Event('input', { bubbles: true }));
		}

		if (selA != null)
			ta.setSelectionRange(start + selA, start + (selB != null ? selB : selA));
		this.busy = false;

		if (Math.abs(window.pageYOffset - scrollY) > 2 && !this.docked)
			window.scrollTo(window.pageXOffset, scrollY);
	};

	/** Replace without focusing (for async results such as finished uploads). */
	Composer.prototype.replaceQuiet = function (start, end, text) {
		var ta = this.ta;
		var a = ta.selectionStart, b = ta.selectionEnd, delta = text.length - (end - start);
		ta.setRangeText(text, start, end, 'preserve');
		if (a >= end) { a += delta; b += delta; }
		try { ta.setSelectionRange(a, b); } catch (e) { /* not focused */ }
		ta.dispatchEvent(new Event('input', { bubbles: true }));
	};

	Composer.prototype.setValue = function (v) {
		this.replace(0, this.ta.value.length, v, v.length);
		if (v === '')
			this.changed();
	};

	Composer.prototype.replaceSel = function (text) {
		var s = this.sel();
		this.replace(s.start, s.end, text, text.length);
	};

	Composer.prototype.insertAtCursor = function (text, after) {
		if (after != null)
			return this.wrap(text, after);
		var s = this.sel();
		this.replace(s.start, s.end, text, text.length);
	};

	Composer.prototype.wrap = function (open, close, placeholder) {
		var ta = this.ta, s = this.sel(), v = ta.value;

		// Clicking the same button again removes the tags.
		if (s.text && open && v.slice(s.start - open.length, s.start) === open && v.slice(s.end, s.end + close.length) === close) {
			this.replace(s.start - open.length, s.end + close.length, s.text, 0, s.text.length);
			return;
		}
		var inner = s.text || placeholder || '';
		this.replace(s.start, s.end, open + inner + close, open.length, open.length + inner.length);
	};

	Composer.prototype.wrapBlock = function (open, close) {
		var s = this.sel(), v = this.ta.value;
		var pre = s.start > 0 && v[s.start - 1] !== '\n' ? '\n' : '';
		var post = s.end < v.length && v[s.end] !== '\n' ? '\n' : '';
		var text = pre + open + s.text + close + post;
		this.replace(s.start, s.end, text, pre.length + open.length, pre.length + open.length + s.text.length);
	};

	/** {sel} = current selection, {cursor} = where the caret ends up. */
	Composer.prototype.insertTemplate = function (tpl, block) {
		var s = this.sel(), v = this.ta.value;
		var text = tpl.split('{sel}').join(s.text);
		var caret = text.indexOf('{cursor}');
		if (caret >= 0)
			text = text.replace('{cursor}', '');
		else
			caret = text.length;
		var pre = '', post = '';
		if (block) {
			if (s.start > 0 && v[s.start - 1] !== '\n') pre = '\n';
			if (s.end < v.length && v[s.end] !== '\n') post = '\n';
		}
		this.replace(s.start, s.end, pre + text + post, pre.length + caret);
	};

	Composer.prototype.insertBlockText = function (text) {
		this.insertTemplate(text + '\n{cursor}', true);
	};

	Composer.prototype.makeList = function (ordered) {
		var s = this.sel();
		var open = ordered ? '[list type=decimal]' : '[list]';
		if (s.text) {
			var items = s.text.split('\n').map(function (l) { return l.replace(/^\s*(?:[-*+]|\d+[.)])\s+/, '').trim(); }).filter(Boolean);
			this.insertTemplate(open + '\n' + items.map(function (i) { return '[li]' + i + '[/li]'; }).join('\n') + '\n[/list]', true);
		} else {
			this.insertTemplate(open + '\n[li]{cursor}[/li]\n[/list]', true);
		}
	};

	Composer.prototype.insideCode = function (pos) {
		var before = this.ta.value.slice(0, pos);
		var open = (before.match(/\[code(?:=[^\]]*)?\]/gi) || []).length;
		var close = (before.match(/\[\/code\]/gi) || []).length;
		return open > close;
	};

	/* ---------- events ---------- */

	Composer.prototype.bind = function () {
		var self = this, ta = this.ta;

		ta.addEventListener('input', function (e) { self.onInput(e); });
		ta.addEventListener('keydown', function (e) { self.onKeyDown(e); });
		ta.addEventListener('click', function () { if (self.menu) self.checkTriggers(); });
		ta.addEventListener('blur', function () {
			setTimeout(function () {
				if (self.menu && document.activeElement !== ta && !self.pop.contains(document.activeElement))
					self.closePop();
			}, 150);
		});

		if (!this.lite && (CFG.tpUpload || (CFG.pasteUpload && this.mode === 'full'))) {
			ta.addEventListener('paste', function (e) {
				var files = [];
				var items = (e.clipboardData && e.clipboardData.items) || [];
				for (var i = 0; i < items.length; i++) {
					if (items[i].kind === 'file' && /^image\//.test(items[i].type)) {
						var f = items[i].getAsFile();
						if (f) files.push(f);
					}
				}
				if (files.length) {
					e.preventDefault();
					self.upload(files);
				}
			});
			ta.addEventListener('dragover', function (e) {
				if (e.dataTransfer && Array.prototype.indexOf.call(e.dataTransfer.types || [], 'Files') >= 0) {
					e.preventDefault();
					self.root.classList.add('is-drop');
				}
			});
			ta.addEventListener('dragleave', function () { self.root.classList.remove('is-drop'); });
			ta.addEventListener('drop', function (e) {
				self.root.classList.remove('is-drop');
				var files = e.dataTransfer ? Array.prototype.slice.call(e.dataTransfer.files || []) : [];
				if (files.length) {
					e.preventDefault();
					self.upload(files);
				}
			});
		}

		window.addEventListener('resize', debounce(function () { self.autoGrow(); }, 150));
	};

	Composer.prototype.onInput = function (e) {
		this.changed();
		if (this.busy)
			return;
		if (CFG.markdown && e && e.inputType === 'insertText' && e.data && '*_~`'.indexOf(e.data.slice(-1)) >= 0)
			this.inlineMarkdown();
		this.checkTriggers();
	};

	// The letter a Ctrl/Cmd shortcut stands for, whatever the keyboard language.
	// Latin layouts (QWERTY, AZERTY, Dvorak...) go by the letter typed; Cyrillic,
	// Greek, Arabic, Hebrew, Thai and so on by the key's position.
	var otherScript = false;
	function noteScript(key) {
		if (/^[a-z]$/i.test(key))
			otherScript = false;
		else if (/^[\u0370-\u1dff\u2c00-\u2dff\u3040-\udbff]/.test(key))
			otherScript = true;
	}
	function shortcutKey(e) {
		var key = e.key || '';
		if (/^[a-z]$/i.test(key) || (/^[\x00-\x7f]{2,}$/.test(key) && !/^(Dead|Process|Unidentified)$/.test(key)))
			return key.toLowerCase();
		if (e.isComposing)
			return '';
		// Accents and symbols (Persian types [ for Shift+P) are only a letter if
		// the system says so, or if this keyboard is typing another script. The
		// dotless i is the I key on Turkish keyboards.
		if (key !== '\u0131' && !otherScript && !/^(Process|Unidentified|)$/.test(key))
			return e.keyCode >= 65 && e.keyCode <= 90 ? String.fromCharCode(e.keyCode).toLowerCase() : key.toLowerCase();
		var m = /^Key([A-Z])$/.exec(e.code || '');
		return m ? m[1].toLowerCase() : '';
	}

	// Alt+S (post), Alt+P (preview) and Alt+D (save draft) are SMF access keys.
	// Browsers match those against the letter typed, so they never fire on a
	// Bulgarian, Russian or Greek keyboard. Step in only when a key isn't giving
	// a plain letter; cancelling it here stops the browser matching it as well.
	// Firefox already allows for other layouts, so it's left alone.
	var isMac = /Mac|iP(hone|ad|od)/.test(navigator.platform || '');
	var nativeAccessKeys = /Gecko\/\d/.test(navigator.userAgent || '');
	function onAccessKey(e) {
		if (nativeAccessKeys || e.defaultPrevented || !e.altKey || e.metaKey || e.ctrlKey !== isMac)
			return;
		if (!isMac && e.getModifierState && e.getModifierState('AltGraph'))
			return;
		if (/^[a-z]$/i.test(e.key || ''))
			return;
		noteScript(e.key || '');
		var k = shortcutKey(e);
		if (!/^[a-z]$/.test(k))
			return;
		var found = Array.prototype.filter.call(document.querySelectorAll('[accesskey]'), function (n) {
			return !n.disabled && n.getAttribute('accesskey').toLowerCase() === k;
		});
		if (!found.length)
			return;
		e.preventDefault();
		if (e.repeat)
			return;
		// With several on the page, prefer the form being typed in.
		var form = document.activeElement && document.activeElement.form;
		var target = found.filter(function (n) { return form && n.form === form; })[0] || found[0];
		if (/^(TEXTAREA|SELECT)$/.test(target.tagName) || (target.tagName === 'INPUT' && !/^(submit|button|reset|image|checkbox|radio|file)$/.test(target.type)))
			target.focus();
		else
			target.click();
	}

	Composer.prototype.onKeyDown = function (e) {
		noteScript(e.key || '');
		if (this.menu) {
			if (e.key === 'ArrowDown') { e.preventDefault(); this.moveMenu(1); return; }
			if (e.key === 'ArrowUp') { e.preventDefault(); this.moveMenu(-1); return; }
			if ((e.key === 'Enter' || e.key === 'Tab') && !e.shiftKey) { e.preventDefault(); this.pickMenu(); return; }
			if (e.key === 'Escape') { e.preventDefault(); this.closePop(); return; }
		} else if (e.key === 'Escape' && !this.pop.hidden) {
			e.preventDefault();
			this.closePop();
			return;
		}

		var mod = e.ctrlKey || e.metaKey;
		if (mod && !e.altKey) {
			var k = shortcutKey(e);
			if (k === 'enter') { e.preventDefault(); this.submit(); return; }
			if (e.shiftKey && k === 'p') { e.preventDefault(); this.togglePreview(); return; }
			if (!e.shiftKey && k === 'b') { e.preventDefault(); ACTIONS.bold.call(this); return; }
			if (!e.shiftKey && k === 'i') { e.preventDefault(); ACTIONS.italic.call(this); return; }
			if (!e.shiftKey && k === 'u') { e.preventDefault(); ACTIONS.underline.call(this); return; }
			if (!e.shiftKey && k === 'k') { e.preventDefault(); ACTIONS.link.call(this, this.toolbarButton('link') || this.ta); return; }
		}

		if (e.key === 'Escape' && this.docked && !this.collapsed) {
			e.preventDefault();
			this.setCollapsed(true);
			return;
		}

		if (e.key === 'Enter' && !e.shiftKey && !mod && !e.altKey && !e.isComposing && CFG.markdown) {
			if (this.handleEnter())
				e.preventDefault();
		}
	};

	Composer.prototype.changed = function (initial) {
		this.updateCount();
		this.autoGrow();
		if (!initial && this._save)
			this._save();
		this.schedulePreview();
		if (this.docked && this.collapsed)
			this.updateDockSnippet();
	};

	Composer.prototype.updateCount = function () {
		var max = CFG.maxLength, n = this.ta.value.length;
		this.counter.textContent = max ? n + ' / ' + max : (n ? String(n) : '');
		this.counter.classList.toggle('is-over', !!max && n > max);
	};

	Composer.prototype.autoGrow = function () {
		var ta = this.ta;
		if (!ta.isConnected || ta.offsetParent === null)
			return;
		var vh = window.innerHeight || 800;
		if (this.docked && this.dockBox) {
			// The dock is as tall as the member set it; the textarea fills what's
			// left after the bar, toolbar and buttons, so there's no empty band.
			var chrome = this.dockBox.offsetHeight - ta.offsetHeight;
			var fill = Math.max(110, Math.round((this.dockH || vh * 0.5) - chrome));
			ta.style.height = fill + 'px';
			ta.style.overflowY = 'auto';
			return;
		}
		var max = Math.round(vh * 0.7);
		var min = this.lite ? 120 : (this.docked ? 110 : 200);
		var y = window.pageYOffset;
		ta.style.height = 'auto';
		var want = ta.scrollHeight + 2;
		ta.style.height = Math.min(max, Math.max(min, want)) + 'px';
		ta.style.overflowY = want > max ? 'auto' : 'hidden';
		if (!this.docked && window.pageYOffset !== y)
			window.scrollTo(window.pageXOffset, y);
	};

	Composer.prototype.setStatus = function (msg, ms) {
		var self = this;
		clearTimeout(this._statusT);
		this.statusMsg.classList.remove('is-alert');
		this.statusMsg.textContent = msg;
		this._statusT = setTimeout(function () { self.statusMsg.textContent = self.defaultHint; }, ms || 2500);
	};

	Composer.prototype.flash = function (msg) {
		this.setStatus(msg, 6000);
		this.statusMsg.classList.add('is-alert');
	};

	Composer.prototype.submit = function () {
		var box = this.lite ? (this.root.closest('#quick_edit_body_container') || this.ta.form || document) : this.ta.form;
		if (!box)
			return;
		var btn = box.querySelector('[name="post"]:not([disabled]), input[type="submit"]:not([name="preview"]):not([disabled]), button[type="submit"]:not([name="preview"]):not([disabled])');
		if (btn)
			btn.click();
		else if (this.ta.form && this.ta.form.requestSubmit)
			this.ta.form.requestSubmit();
	};

	/* ---------- popups and menus ---------- */

	Composer.prototype.openPop = function (content, at, onClose) {
		var self = this, p = this.pop;
		var anchor = at && at.nodeType === 1 && at !== this.ta ? at : null;
		// Clicking the button that opened a popup closes it again.
		var toggle = anchor && !p.hidden && this.popAnchor === anchor;
		this.closePop();
		if (toggle)
			return;
		this.popAnchor = anchor;
		p.textContent = '';
		p.appendChild(content);
		p.classList.toggle('skc-pop--more', content.classList.contains('skc-more-grid'));
		p.hidden = false;
		this.applyTheme(p);

		var rr = this.root.getBoundingClientRect();
		var left, top, flipTop = null;
		if (at && at.nodeType === 1) {
			var a = at.getBoundingClientRect();
			left = a.left - rr.left;
			top = a.bottom - rr.top + 4;
			flipTop = a.top - rr.top - 4;
		} else {
			left = at ? at.left : 0;
			top = at ? at.top : 0;
			flipTop = at && at.lineTop != null ? at.lineTop - 4 : null;
		}
		p.style.left = '0px';
		p.style.top = '0px';
		var pw = p.offsetWidth, ph = p.offsetHeight;
		left = Math.max(0, Math.min(left, this.root.clientWidth - pw));
		var spaceBelow = (window.innerHeight || 800) - (rr.top + top);
		p.style.maxHeight = '';
		ph = p.offsetHeight;
		if (anchor) {
			// Popups opened from a button always open downwards, inside the post
			// window. A short window gets a shorter popup that scrolls. The docked
			// reply cuts off anything outside it, so it can go shorter still.
			var cap = parseFloat(window.getComputedStyle(p).maxHeight) || 320;
			p.style.maxHeight = Math.max(this.docked ? 100 : 160, Math.min(cap, this.root.clientHeight - top - 8)) + 'px';
			p.style.left = left + 'px';
			p.style.top = top + 'px';
			p.scrollIntoView({ block: 'nearest' });
		} else if (flipTop != null && spaceBelow < ph + 8 && flipTop - ph > -rr.top)
			top = flipTop - ph;
		p.style.left = left + 'px';
		p.style.top = top + 'px';

		this.popClose = onClose || null;
		this._outside = function (e) {
			if (!p.contains(e.target) && e.target !== self.ta && !(self.popAnchor && self.popAnchor.contains(e.target)))
				self.closePop();
		};
		setTimeout(function () { document.addEventListener('mousedown', self._outside); }, 0);
	};

	Composer.prototype.closePop = function () {
		if (this.pop.hidden)
			return;
		this.pop.hidden = true;
		this.pop.textContent = '';
		this.popAnchor = null;
		this.menu = null;
		if (this._outside)
			document.removeEventListener('mousedown', this._outside);
		var cb = this.popClose;
		this.popClose = null;
		if (cb)
			cb();
	};

	Composer.prototype.showMenu = function (type, items, at, onPick) {
		var self = this;
		if (!items.length) {
			this.closePop();
			return;
		}
		var list = el('div', { class: 'skc-menu skc-menu--' + type, role: 'listbox' });
		items.forEach(function (it, i) {
			var row = el('div', { class: 'skc-menu-item' + (i === 0 ? ' is-active' : ''), role: 'option', 'aria-selected': i === 0 ? 'true' : 'false' }, [
				it.icon ? el('img', { src: it.icon, alt: '', class: 'skc-menu-icon' }) : null,
				el('span', { class: 'skc-menu-label', text: it.label, style: it.style || null }),
				it.desc ? el('span', { class: 'skc-menu-desc', text: it.desc }) : null
			]);
			row.addEventListener('mousedown', function (e) { e.preventDefault(); self.pickMenu(i); });
			row.addEventListener('mousemove', function () { if (self.menu && self.menu.index !== i) self.setMenuIndex(i); });
			list.appendChild(row);
		});
		this.openPop(list, at);
		this.menu = { type: type, items: items, index: 0, onPick: onPick, list: list };
	};

	Composer.prototype.setMenuIndex = function (i) {
		var m = this.menu;
		if (!m)
			return;
		m.index = (i + m.items.length) % m.items.length;
		Array.prototype.forEach.call(m.list.children, function (row, j) {
			row.classList.toggle('is-active', j === m.index);
			row.setAttribute('aria-selected', j === m.index ? 'true' : 'false');
		});
		var active = m.list.children[m.index];
		if (active && active.scrollIntoView)
			active.scrollIntoView({ block: 'nearest' });
	};

	Composer.prototype.moveMenu = function (d) {
		if (this.menu)
			this.setMenuIndex(this.menu.index + d);
	};

	Composer.prototype.pickMenu = function (i) {
		var m = this.menu;
		if (!m)
			return;
		var it = m.items[i == null ? m.index : i];
		this.closePop();
		if (it)
			m.onPick(it);
	};

	/** A small inline form. Resolves to {name: value} or null if cancelled. */
	Composer.prototype.formPop = function (anchor, fields, okLabel) {
		var self = this, ta = this.ta;
		var s = this.sel();
		return new Promise(function (resolve) {
			var done = false;
			var inputs = {};
			var box = el('div', { class: 'skc-form', role: 'dialog' });

			function finish() {
				var v = {};
				Object.keys(inputs).forEach(function (k) { v[k] = inputs[k].value.trim(); });
				done = true;
				self.closePop();
				ta.focus({ preventScroll: true });
				ta.setSelectionRange(s.start, s.end);
				resolve(v);
			}

			fields.forEach(function (f) {
				var inp = el('input', { type: f.type || 'text', class: 'input_text', placeholder: f.placeholder || '', 'aria-label': f.label });
				inp.value = f.value || '';
				inp.addEventListener('keydown', function (e) {
					if (e.key === 'Enter') { e.preventDefault(); e.stopPropagation(); finish(); }
					else if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); self.closePop(); }
				});
				inputs[f.name] = inp;
				box.appendChild(el('label', { class: 'skc-field' }, [el('span', { text: f.label }), inp]));
			});
			box.appendChild(el('div', { class: 'skc-form-actions' }, [
				el('button', { type: 'button', class: 'button', text: okLabel || t('insert'), onclick: finish }),
				el('button', { type: 'button', class: 'button', text: t('cancel'), onclick: function () { self.closePop(); } })
			]));

			self.openPop(box, anchor, function () {
				if (!done) {
					ta.focus({ preventScroll: true });
					ta.setSelectionRange(s.start, s.end);
					resolve(null);
				}
			});
			setTimeout(function () {
				var first = box.querySelector('input');
				if (first) { first.focus(); first.select(); }
			}, 0);
		});
	};

	/** Pixel position of a caret offset, relative to the composer root. */
	Composer.prototype.caretCoords = function (pos) {
		var ta = this.ta, cs = getComputedStyle(ta);
		var mirror = document.createElement('div');
		['boxSizing', 'width', 'borderTopWidth', 'borderRightWidth', 'borderBottomWidth', 'borderLeftWidth', 'paddingTop', 'paddingRight', 'paddingBottom', 'paddingLeft',
			'fontStyle', 'fontVariant', 'fontWeight', 'fontStretch', 'fontSize', 'lineHeight', 'fontFamily', 'textAlign', 'textTransform', 'textIndent', 'letterSpacing', 'wordSpacing', 'tabSize'
		].forEach(function (p) { mirror.style[p] = cs[p]; });
		mirror.style.position = 'absolute';
		mirror.style.visibility = 'hidden';
		mirror.style.whiteSpace = 'pre-wrap';
		mirror.style.overflowWrap = 'break-word';
		mirror.style.top = '0';
		mirror.style.left = '-9999px';
		mirror.textContent = ta.value.slice(0, pos);
		var span = document.createElement('span');
		span.textContent = ta.value.slice(pos) || '.';
		mirror.appendChild(span);
		document.body.appendChild(mirror);
		var top = span.offsetTop - ta.scrollTop;
		var left = span.offsetLeft - ta.scrollLeft;
		document.body.removeChild(mirror);

		var lh = parseFloat(cs.lineHeight) || parseFloat(cs.fontSize) * 1.4;
		var tr = ta.getBoundingClientRect(), rr = this.root.getBoundingClientRect();
		var baseTop = tr.top - rr.top + top;
		return { left: tr.left - rr.left + left, top: baseTop + lh + 2, lineTop: baseTop };
	};

	/* ---------- markdown shortcuts ---------- */

	Composer.prototype.inlineMarkdown = function () {
		var ta = this.ta, pos = ta.selectionStart;
		if (pos !== ta.selectionEnd || this.insideCode(pos))
			return;

		var from = Math.max(0, pos - 400);
		var before = ta.value.slice(from, pos);
		var B = '(^|[\\s(>\\]])';
		var rules = [
			[new RegExp(B + '\\*\\*([^*\\n]+?)\\*\\*$'), 'b'],
			[new RegExp(B + '__([^_\\n]+?)__$'), 'u'],
			[new RegExp(B + '~~([^~\\n]+?)~~$'), 's'],
			[new RegExp(B + '\\*([^*\\s](?:[^*\\n]*?[^*\\s])?)\\*$'), 'i'],
			[new RegExp(B + '_([^_\\s](?:[^_\\n]*?[^_\\s])?)_$'), 'i'],
			[new RegExp(B + '`([^`\\n]+?)`$'), 'tt']
		];

		for (var r = 0; r < rules.length; r++) {
			var m = rules[r][0].exec(before);
			if (!m)
				continue;
			var tag = rules[r][1], open, close;
			if (tag === 'tt') {
				if (hasTag('tt')) { open = '[tt]'; close = '[/tt]'; }
				else if (hasTag('font')) { open = '[font=monospace]'; close = '[/font]'; }
				else return;
			} else {
				if (!hasTag(tag)) return;
				open = '[' + tag + ']';
				close = '[/' + tag + ']';
			}
			var start = from + m.index + m[1].length;
			var out = open + m[2] + close;
			this.replace(start, pos, out, out.length);
			this.setStatus(t('md_done'));
			return;
		}
	};

	/** Line-level shortcuts on Enter. Returns true when it handled the key. */
	Composer.prototype.handleEnter = function () {
		var ta = this.ta, v = ta.value, pos = ta.selectionStart;
		if (pos !== ta.selectionEnd)
			return false;

		var ls = v.lastIndexOf('\n', pos - 1) + 1;
		var le = v.indexOf('\n', pos);
		if (le < 0) le = v.length;
		if (le !== pos)
			return false;

		var line = v.slice(ls, pos), m;
		if (this.insideCode(ls))
			return false;

		if ((m = /^```\s*([\w+#.-]*)\s*$/.exec(line)) && hasTag('code')) {
			var openCode = m[1] ? '[code=' + m[1] + ']' : '[code]';
			this.replace(ls, pos, openCode + '\n\n[/code]', openCode.length + 1);
			return true;
		}

		if ((m = /^(#{1,3})\s+(.+)$/.exec(line))) {
			var lvl = m[1].length, h = m[2].trim();
			var out = lvl === 1 && hasTag('size') ? '[size=18pt][b]' + h + '[/b][/size]'
				: lvl === 2 && hasTag('size') ? '[size=14pt][b]' + h + '[/b][/size]'
				: '[b]' + h + '[/b]';
			this.replace(ls, pos, out + '\n', out.length + 1);
			return true;
		}

		if (/^(?:-{3,}|\*{3,}|_{3,})$/.test(line) && hasTag('hr')) {
			this.replace(ls, pos, '[hr]\n', 5);
			return true;
		}

		m = /^(\s*)([-*+]|\d{1,3}[.)]|>)\s(.*)$/.exec(line);
		if (!m)
			return false;

		var kind = m[2] === '>' ? 'quote' : /\d/.test(m[2]) ? 'ol' : 'ul';
		if ((kind === 'quote' && !hasTag('quote')) || (kind !== 'quote' && !hasTag('list')))
			return false;

		// Non-empty item: continue the list on the next line.
		if (m[3].trim() !== '') {
			var marker = m[2];
			if (kind === 'ol')
				marker = (parseInt(marker, 10) + 1) + marker.slice(-1);
			var ins = '\n' + m[1] + marker + ' ';
			this.replace(pos, pos, ins, ins.length);
			if (!this._listHinted) {
				this._listHinted = true;
				this.setStatus(t('md_list_hint'), 4000);
			}
			return true;
		}

		// Empty item: turn the block above into BBCode.
		var re = kind === 'quote' ? /^\s*>\s?(.*)$/ : kind === 'ol' ? /^\s*\d{1,3}[.)]\s(.*)$/ : /^\s*[-*+]\s(.*)$/;
		var lines = v.slice(0, ls).split('\n');
		lines.pop();
		var items = [], consumed = 0;
		for (var i = lines.length - 1; i >= 0; i--) {
			var mm = re.exec(lines[i]);
			if (!mm)
				break;
			items.unshift(mm[1]);
			consumed += lines[i].length + 1;
		}
		if (!items.length) {
			this.replace(ls, pos, '', 0);
			return true;
		}

		var bbc = kind === 'quote'
			? '[quote]' + items.join('\n') + '[/quote]'
			: (kind === 'ol' ? '[list type=decimal]' : '[list]') + '\n' + items.map(function (x) { return '[li]' + x + '[/li]'; }).join('\n') + '\n[/list]';
		this.replace(ls - consumed, pos, bbc + '\n', bbc.length + 1);
		return true;
	};

	/* ---------- slash commands and @mentions ---------- */

	Composer.prototype.mentionsOn = function () {
		return !!CFG.mentions && this.mode === 'full';
	};

	Composer.prototype.checkTriggers = function () {
		var ta = this.ta, pos = ta.selectionStart;
		if (pos !== ta.selectionEnd) {
			if (this.menu && this.menu.type !== 'list') this.closePop();
			return;
		}
		var ls = ta.value.lastIndexOf('\n', pos - 1) + 1;
		var line = ta.value.slice(ls, pos), m;

		if (CFG.slash && !this.insideCode(pos) && (m = /^\/([a-z0-9_-]{0,24})$/i.exec(line))) {
			this.openSlash(m[1], ls);
			return;
		}
		if (this.mentionsOn() && (m = /(^|[\s(])@([^\s@[\]]{1,40})$/.exec(line))) {
			this.openMention(m[2], pos - m[2].length - 1);
			return;
		}
		if (this.menu && (this.menu.type === 'slash' || this.menu.type === 'mention'))
			this.closePop();
	};

	Composer.prototype.commands = function () {
		var self = this;
		var list = [
			{ name: 'quote', desc: t('cmd_quote'), tpl: '[quote]{sel}{cursor}[/quote]', block: true, tag: 'quote' },
			{ name: 'code', desc: t('cmd_code'), tpl: '[code]\n{sel}{cursor}\n[/code]', block: true, tag: 'code' },
			{ name: 'spoiler', desc: t('cmd_spoiler'), tpl: '[spoiler]{sel}{cursor}[/spoiler]', block: true, tag: 'spoiler' },
			{ name: 'list', desc: t('cmd_list'), tpl: '[list]\n[li]{sel}{cursor}[/li]\n[/list]', block: true, tag: 'list' },
			{ name: 'numbered', desc: t('cmd_numbered'), tpl: '[list type=decimal]\n[li]{sel}{cursor}[/li]\n[/list]', block: true, tag: 'list' },
			{ name: 'table', desc: t('cmd_table'), tpl: TABLE_TPL, block: true, tag: 'table' },
			{ name: 'hr', desc: t('cmd_hr'), tpl: '[hr]\n{cursor}', block: true, tag: 'hr' },
			{ name: 'center', desc: t('cmd_center'), tpl: '[center]{sel}{cursor}[/center]', tag: 'center' },
			{ name: 'image', desc: t('cmd_image'), tag: 'img', run: function (c) { ACTIONS.image.call(c, c.ta); } },
			{ name: 'link', desc: t('cmd_link'), tag: 'url', run: function (c) { ACTIONS.link.call(c, c.ta); } },
			{ name: 'youtube', desc: t('cmd_youtube'), run: function (c) { ACTIONS.youtube.call(c, c.ta); } },
			{ name: 'emoji', desc: t('cmd_emoji'), when: function () { return CFG.emoji; }, run: function (c) { c.openEmoji(c.ta); } },
			{ name: 'mention', desc: t('cmd_mention'), when: function (c) { return c.mentionsOn(); }, run: function (c) { c.insertTemplate('@{cursor}'); } },
			{ name: 'poll', desc: t('cmd_poll'), when: function () { return !!(CFG.pollUrl || document.querySelector('#poll_main, input[name="question"]')); }, run: function (c) { c.poll(); } },
			{ name: 'quotes', desc: t('cmd_quotes'), when: function () { return CFG.multiQuote && mqGet().length > 0; }, run: function (c) { c.insertMultiQuotes(); } },
			{ name: 'preview', desc: t('cmd_preview'), run: function (c) { c.togglePreview(); } }
		];

		(CFG.commands || []).concat(extraCommands).forEach(function (x) {
			if (!x || !x.name)
				return;
			list.push({
				name: String(x.name).toLowerCase(),
				desc: x.desc || x.label || '',
				tpl: x.insert || x.tpl || null,
				prompt: x.prompt || null,
				block: !!x.block,
				tag: x.tag || null,
				action: x.action || null,
				run: typeof x.run === 'function' ? x.run : null
			});
		});

		return list.filter(function (c) {
			return (!c.tag || hasTag(c.tag)) && (!c.when || c.when(self));
		});
	};

	Composer.prototype.openSlash = function (q, lineStart) {
		var self = this;
		q = q.toLowerCase();
		var cmds = this.commands().filter(function (c) {
			return c.name.indexOf(q) === 0 || (q.length > 1 && c.desc && c.desc.toLowerCase().indexOf(q) >= 0);
		});
		var items = cmds.slice(0, 12).map(function (c) { return { label: '/' + c.name, desc: c.desc, cmd: c }; });
		this.showMenu('slash', items, this.caretCoords(this.ta.selectionStart), function (it) {
			var cur = self.ta.selectionStart;
			if (self.ta.value.charAt(lineStart) === '/')
				self.replace(lineStart, cur, '', 0);
			self.runCommand(it.cmd);
		});
	};

	Composer.prototype.runCommand = function (c) {
		var self = this;
		if (c.run)
			return c.run(this);
		if (c.action && typeof window[c.action] === 'function')
			return window[c.action](this.shim, this);
		if (c.prompt && c.tpl) {
			this.formPop(this.ta, [{ name: 'v', label: c.prompt }]).then(function (v) {
				if (v && v.v)
					self.insertTemplate(c.tpl.split('{input}').join(v.v), c.block);
			});
			return;
		}
		if (c.tpl)
			this.insertTemplate(c.tpl, c.block);
	};

	Composer.prototype.openMention = function (q, start) {
		var self = this;
		// SMF's own @mention popup would insert the name a second time.
		var jq = window.jQuery;
		if (jq && jq.fn.atwho && jq(this.ta).data('atwho'))
			jq(this.ta).atwho('destroy');
		var id = ++this.mentionReq;
		var lq = q.toLowerCase();
		var extras = (CFG.mentionExtras || []).filter(function (x) {
			return x && x.name && String(x.name).toLowerCase().indexOf(lq) === 0;
		}).map(function (x) {
			return { label: '@' + x.name, desc: x.desc || x.label || '', insert: x.insert || ('@' + x.name) };
		});

		clearTimeout(this._mentionT);
		this._mentionT = setTimeout(function () {
			getJSON('members', { q: q }).then(function (j) {
				if (id !== self.mentionReq)
					return;
				var items = extras.concat((j.members || []).map(function (m) {
					return { label: m.name, desc: m.desc || '', icon: m.avatar || null, insert: m.insert || ('@' + m.name) };
				})).slice(0, 10);
				self.showMenu('mention', items, self.caretCoords(self.ta.selectionStart), function (it) {
					var cur = self.ta.selectionStart;
					if (self.ta.value.charAt(start) !== '@')
						return;
					self.replace(start, cur, it.insert + ' ', it.insert.length + 1);
				});
			}).catch(function () { /* suggestions are optional */ });
		}, 180);
	};

	/* ---------- emoji and smileys ---------- */

	Composer.prototype.openEmoji = function (anchor) {
		var self = this;
		var wrap = el('div', { class: 'skc-emoji' });
		var smileys = this.smileyRow ? [] : (CFG.smileys || []);
		var gridSmileys = el('div', { class: 'skc-emoji-grid' });
		var gridEmoji = el('div', { class: 'skc-emoji-grid skc-emoji-grid--uni' });

		function insert(code, spaced) {
			var s = self.sel(), v = self.ta.value;
			var pre = spaced && s.start > 0 && !/\s/.test(v[s.start - 1]) ? ' ' : '';
			var text = pre + code + (spaced ? ' ' : '');
			self.replace(s.start, s.end, text, text.length);
		}

		smileys.forEach(function (sm) {
			gridSmileys.appendChild(el('button', {
				type: 'button', class: 'skc-emoji-btn', title: sm.d + ' ' + sm.c, 'aria-label': sm.d || sm.c,
				onmousedown: function (e) { e.preventDefault(); },
				onclick: function () { insert(sm.c, true); }
			}, [el('img', { src: sm.u, alt: sm.c, loading: 'lazy' })]));
		});
		EMOJI.forEach(function (em) {
			gridEmoji.appendChild(el('button', {
				type: 'button', class: 'skc-emoji-btn', text: em, 'aria-label': em,
				onmousedown: function (e) { e.preventDefault(); },
				onclick: function () { insert(em, false); }
			}));
		});

		if (smileys.length) {
			var tabS = el('button', { type: 'button', class: 'skc-tab is-active', text: t('smileys') });
			var tabE = el('button', { type: 'button', class: 'skc-tab', text: t('emoji') });
			gridEmoji.hidden = true;
			tabS.addEventListener('click', function () { tabS.classList.add('is-active'); tabE.classList.remove('is-active'); gridSmileys.hidden = false; gridEmoji.hidden = true; });
			tabE.addEventListener('click', function () { tabE.classList.add('is-active'); tabS.classList.remove('is-active'); gridSmileys.hidden = true; gridEmoji.hidden = false; });
			[tabS, tabE].forEach(function (b) { b.addEventListener('mousedown', function (e) { e.preventDefault(); }); });
			wrap.appendChild(el('div', { class: 'skc-tabs skc-tabs--small' }, [tabS, tabE]));
			wrap.appendChild(gridSmileys);
		}
		wrap.appendChild(gridEmoji);
		this.openPop(wrap, anchor && anchor.nodeType === 1 && anchor !== this.ta ? anchor : this.caretCoords(this.ta.selectionStart));
	};

	/* ---------- preview ---------- */

	Composer.prototype.previewPrefKey = function () {
		return 'skc:pv:' + (this.lite ? 'lite' : this.mode);
	};

	Composer.prototype.applyPreviewMode = function () {
		if (this.pref == null) {
			var saved = store.get(this.previewPrefKey());
			this.pref = saved || (this.lite ? 'off' : (CFG.preview || 'side'));
		}
		var mode = this.pref;
		var tabbed = mode !== 'off' && (mode === 'tab' || this.narrow);
		this.root.setAttribute('data-preview', mode === 'off' ? 'off' : (tabbed ? 'tab' : 'side'));
		if (!tabbed)
			this.tab = 'write';
		this.root.setAttribute('data-tab', this.tab);
		this.tabWrite.classList.toggle('is-active', this.tab === 'write');
		this.tabPreview.classList.toggle('is-active', this.tab === 'preview');
		this.tabWrite.setAttribute('aria-selected', String(this.tab === 'write'));
		this.tabPreview.setAttribute('aria-selected', String(this.tab === 'preview'));
		this.setPreviewing(tabbed && this.tab === 'preview');
		this.previewBtn.setAttribute('aria-pressed', String(mode !== 'off'));
		this.previewBtn.classList.toggle('is-on', mode !== 'off');
		if (this.formPreviewBtn) {
			var label = tabbed ? (this.tab === 'preview' ? t('back_to_edit') : t('preview'))
				: (mode === 'off' ? t('show_preview') : t('hide_preview'));
			if (this.formPreviewBtn.tagName === 'INPUT')
				this.formPreviewBtn.value = label;
			else
				this.formPreviewBtn.textContent = label;
			this.formPreviewBtn.setAttribute('aria-pressed', String(this.previewVisible()));
		}
		if (this.previewVisible())
			this.requestPreview(false);
	};

	/**
	 * Optionally move the preview switch from the toolbar to the form buttons,
	 * taking the place of SMF's own Preview button (and its Alt+P shortcut).
	 */
	Composer.prototype.placePreviewButton = function () {
		var self = this;
		if (CFG.previewButton !== 'buttons' || this.lite)
			return;
		var form = this.ta.form || this.ta.closest('form');
		var scope = form || document;
		var smf = scope.querySelector('input[name="preview"], button[name="preview"]') || document.querySelector('#post_confirm_buttons [name="preview"], .post_button_container [name="preview"]');
		var post = scope.querySelector('input[name="post"], button[name="post"]') || document.querySelector('#post_confirm_buttons [name="post"], .post_button_container [name="post"]');
		var ref = smf || post;
		if (!ref)
			return;

		var btn = el('input', { type: 'button', class: 'button skc-preview-toggle', accesskey: 'p', value: t('preview') });
		btn.addEventListener('click', function () { self.togglePreview(); });
		ref.parentNode.insertBefore(btn, ref);
		if (smf) {
			smf.removeAttribute('accesskey');
			smf.style.display = 'none';
			smf.setAttribute('aria-hidden', 'true');
			smf.tabIndex = -1;
		}
		this.formPreviewBtn = btn;
		this.root.setAttribute('data-pvbtn', 'buttons');
	};

	/** Modern layout for the whole posting form (layout only; colours stay the theme's). */
	Composer.prototype.applyLayout = function () {
		if (!CFG.modernLayout || this.lite || this.docked)
			return;
		var form = this.ta.form;
		if (form && form.id === 'postmodify' && !CFG.isDisplay) {
			form.classList.add('skc-modern');
			document.documentElement.classList.add('skc-modern-page');

			// Fields and buttons outside the composer use the same accent; the
			// Post button takes the theme's "active" button colour (Reply).
			var accent = this.root.style.getPropertyValue('--skc-accent');
			if (accent)
				form.style.setProperty('--skc-accent', accent);
			form.style.setProperty('--skc-accent-btn', themeActiveButtonBg() || accent || '#3b82c4');

			// Attachments become the composer's footer, the way SMF's editor
			// joins its drop zone, instead of floating loose under it.
			var attach = document.getElementById('post_attachments_area');
			if (attach && form.contains(attach) && !this.root.contains(attach)) {
				attach.classList.add('skc-attach');
				this.root.classList.add('skc--attach');
				this.root.insertBefore(attach, this.pop);
			}
		}
	};

	/** The text is hidden behind the Preview tab: formatting buttons are off. */
	Composer.prototype.setPreviewing = function (on) {
		if (on === !!this.previewing)
			return;
		this.previewing = on;
		this.root.classList.toggle('is-previewing', on);
		if (on)
			this.closePop();
		Array.prototype.forEach.call(this.root.querySelectorAll('.skc-toolbar .skc-btn:not(.skc-btn--preview), .skc-smileys button'), function (b) {
			b.disabled = on;
		});
	};

	Composer.prototype.previewVisible = function () {
		var mode = this.root.getAttribute('data-preview');
		return mode === 'side' || (mode === 'tab' && this.tab === 'preview');
	};

	Composer.prototype.togglePreview = function () {
		var mode = this.root.getAttribute('data-preview');
		if (mode === 'tab' && this.pref !== 'off') {
			this.showTab(this.tab === 'preview' ? 'write' : 'preview');
			return;
		}
		this.pref = this.pref === 'off' ? (CFG.preview === 'tab' ? 'tab' : 'side') : 'off';
		store.set(this.previewPrefKey(), this.pref);
		this.applyPreviewMode();
	};

	Composer.prototype.showTab = function (tab) {
		this.tab = tab;
		this.applyPreviewMode();
		if (tab === 'write')
			this.ta.focus();
	};

	Composer.prototype.schedulePreview = function () {
		var self = this;
		clearTimeout(this._pvT);
		if (!this.previewVisible())
			return;
		this._pvT = setTimeout(function () { self.requestPreview(false); }, 400);
	};

	Composer.prototype.requestPreview = function (force) {
		var self = this, v = this.ta.value;
		if (!force && v === this.lastPreview)
			return;
		if (!v.trim()) {
			this.lastPreview = v;
			this.previewInner.textContent = '';
			this.previewInner.appendChild(el('p', { class: 'skc-muted', text: t('preview_empty') }));
			return;
		}
		var id = ++this.pvReq;
		this.previewBox.classList.add('is-loading');
		postJSON('preview', { message: v }).then(function (j) {
			if (id !== self.pvReq)
				return;
			self.previewInner.innerHTML = j.html || '';
			self.lastPreview = v;
			try { self.ta.dispatchEvent(new CustomEvent('skc:preview', { bubbles: true, detail: { composer: self, element: self.previewInner } })); } catch (e) { /* ignore */ }
		}).catch(function (err) {
			if (id !== self.pvReq)
				return;
			self.previewInner.textContent = '';
			self.previewInner.appendChild(el('p', { class: 'skc-muted', text: err.message }));
		}).then(function () {
			if (id === self.pvReq)
				self.previewBox.classList.remove('is-loading');
		});
	};

	/* ---------- autosave and classic hand-off ---------- */

	Composer.prototype.draftKey = function () {
		return keyFor(this.ta, this.lite, this.qeMsg);
	};

	Composer.prototype.subjectField = function () {
		var f = this.ta.form;
		return f && f.elements && f.elements.subject && f.elements.subject.tagName === 'INPUT' ? f.elements.subject : null;
	};

	Composer.prototype.initAutosave = function () {
		var self = this;
		if (!CFG.autosave)
			return;
		purgeDrafts();

		var d = store.get(this.draftKey());
		if (d && d.v && d.v.trim() !== this.ta.value.trim() && Date.now() - d.t < CFG.autosaveDays * 864e5)
			this.showRestore(d);

		this._save = debounce(function () { self.saveDraft(); }, 800);

		var form = this.ta.form;
		if (form && !this.lite) {
			form.addEventListener('submit', function (e) {
				setTimeout(function () {
					if (!e.defaultPrevented) {
						self.submitting = true;
						store.del(self.draftKey());
					}
				}, 0);
			});
		}
		if (this.lite) {
			var box = this.root.closest('#quick_edit_body_container') || form;
			var save = box && box.querySelector('[name="post"]');
			if (save)
				save.addEventListener('click', function () { self.submitting = true; store.del(self.draftKey()); });
		}
	};

	Composer.prototype.saveDraft = function () {
		if (this.submitting || !CFG.autosave)
			return;
		var v = this.ta.value, k = this.draftKey();
		if (!v.trim() || v === this.initial) {
			store.del(k);
			return;
		}
		var subj = this.subjectField();
		store.set(k, { v: v, s: subj ? subj.value : '', t: Date.now() });
		this.setStatus(t('saved_locally'), 1500);
	};

	Composer.prototype.showRestore = function (d) {
		var self = this;
		this.hasRestore = true;
		var b = el('div', { class: 'skc-banner', role: 'status' });
		b.appendChild(el('span', { class: 'skc-banner-text', text: t('restore_q', timeAgo(d.t)) }));
		b.appendChild(el('button', {
			type: 'button', class: 'button', text: t('restore'),
			onclick: function () {
				self.setValue(d.v);
				var s = self.subjectField();
				if (s && !s.value && d.s)
					s.value = d.s;
				b.remove();
				self.reveal();
			}
		}));
		b.appendChild(el('button', {
			type: 'button', class: 'button', text: t('discard'),
			onclick: function () { store.del(self.draftKey()); b.remove(); }
		}));
		this.banners.appendChild(b);
	};

	Composer.prototype.handoffIn = function () {
		if (this.lite)
			return;
		var h = store.get('skc:handoff');
		if (h && h.k === this.draftKey() && Date.now() - h.t < 120000) {
			if (!this.ta.value.trim() && h.v)
				this.ta.value = h.v;
			store.del('skc:handoff');
		}
	};

	Composer.prototype.switchClassic = function (on) {
		var self = this;
		store.set('skc:handoff', { k: this.draftKey(), v: this.ta.value, t: Date.now() });
		setClassic(on).catch(function (e) { self.flash(e.message); });
	};

	function setClassic(on) {
		if (CFG.isGuest) {
			store.set('skc:classic', on ? '1' : '0');
			location.reload();
			return Promise.resolve();
		}
		return postJSON('prefer', { classic: on ? 1 : 0 }).then(function () { location.reload(); });
	}

	function purgeDrafts() {
		if (purgeDrafts.done)
			return;
		purgeDrafts.done = true;
		var limit = (CFG.autosaveDays || 7) * 864e5;
		store.keys().forEach(function (k) {
			if (k && k.indexOf('skc:d:') === 0) {
				var d = store.get(k);
				if (!d || !d.t || Date.now() - d.t > limit)
					store.del(k);
			}
		});
	}

	/* ---------- docked reply (topic pages) ---------- */

	Composer.prototype.initDock = function () {
		var self = this;
		if (!(CFG.dock && CFG.isDisplay && this.mode === 'full' && !this.lite))
			return;

		var box = this.ta.closest('#quickreply') || this.ta.closest('form');
		if (!box || box.__skcDock)
			return;
		box.__skcDock = true;
		this.docked = true;
		this.dockBox = box;

		var options = document.getElementById('quickreply_options');
		if (options && box.contains(options))
			options.style.display = '';

		var anchor = el('div', { class: 'skc-dock-anchor' }, [
			el('a', { href: '#', text: t('dock_open'), onclick: function (e) { e.preventDefault(); self.setCollapsed(false); self.ta.focus(); } })
		]);
		box.parentNode.insertBefore(anchor, box);
		this.dockAnchor = anchor;

		this.dockSnippet = el('span', { class: 'skc-dock-snippet' });
		this.dockToggle = el('button', { type: 'button', class: 'skc-dock-toggle', 'aria-label': t('dock_toggle'), svg: ICONS.chevron, onclick: function () { self.setCollapsed(!self.collapsed); } });
		var grip = el('div', { class: 'skc-dock-grip', title: t('dock_resize'), 'aria-hidden': 'true' });
		this.dockTitle = el('button', { type: 'button', class: 'skc-dock-title', onclick: function () { self.setCollapsed(!self.collapsed); } }, [
			el('span', { class: 'skc-dock-icon', svg: ICONS.pen }),
			el('span', { class: 'skc-dock-label', text: t('dock_title') }),
			this.dockSnippet
		]);
		var bar = el('div', { class: 'skc-dockbar' }, [grip, this.dockTitle, this.dockToggle]);
		box.insertBefore(bar, box.firstChild);
		box.classList.add('skc-docked');
		this.applyTheme(box);
		var accent = this.root.style.getPropertyValue('--skc-accent');
		if (accent)
			box.style.setProperty('--skc-accent', accent);
		box.style.setProperty('--skc-accent-btn', themeActiveButtonBg() || accent || '#3b82c4');

		this.dockH = Math.max(220, Math.min(store.get('skc:dockh') || Math.round((window.innerHeight || 800) * 0.5), (window.innerHeight || 800) - 60));
		box.style.setProperty('--skc-dock-h', this.dockH + 'px');

		grip.addEventListener('pointerdown', function (e) {
			e.preventDefault();
			grip.setPointerCapture && grip.setPointerCapture(e.pointerId);
			function move(ev) {
				var vh = window.innerHeight || 800;
				self.dockH = Math.max(200, Math.min(vh - 40, vh - ev.clientY));
				box.style.setProperty('--skc-dock-h', self.dockH + 'px');
				self.autoGrow();
				self.padBody();
			}
			function up() {
				document.removeEventListener('pointermove', move);
				document.removeEventListener('pointerup', up);
				store.set('skc:dockh', self.dockH);
			}
			document.addEventListener('pointermove', move);
			document.addEventListener('pointerup', up);
		});

		window.addEventListener('resize', debounce(function () { self.padBody(); }, 150));
		this.setCollapsed(!this.ta.value.trim() && !this.hasRestore);
	};

	Composer.prototype.setCollapsed = function (c) {
		if (!this.docked)
			return;
		this.collapsed = c;
		this.dockBox.classList.toggle('skc-collapsed', c);
		this.dockTitle.setAttribute('aria-expanded', String(!c));
		this.dockToggle.setAttribute('aria-expanded', String(!c));
		this.updateDockSnippet();
		if (!c) {
			this.autoGrow();
			this.checkNarrow();
		}
		this.padBody();
	};

	Composer.prototype.padBody = function () {
		var self = this;
		requestAnimationFrame(function () {
			if (self.dockBox)
				document.body.style.paddingBottom = (self.dockBox.offsetHeight + 8) + 'px';
		});
	};

	Composer.prototype.updateDockSnippet = function () {
		if (!this.dockSnippet)
			return;
		var v = this.ta.value.replace(/\s+/g, ' ').trim();
		this.dockSnippet.textContent = this.collapsed && v ? '— ' + (v.length > 70 ? v.slice(0, 67) + '…' : v) : '';
	};

	Composer.prototype.reveal = function () {
		if (this.docked) {
			if (this.collapsed)
				this.setCollapsed(false);
		} else {
			var r = this.root.getBoundingClientRect();
			if (r.top < 0 || r.top > (window.innerHeight || 800) - 80)
				this.root.scrollIntoView({ block: 'center', behavior: 'smooth' });
		}
		this.ta.focus({ preventScroll: this.docked });
	};

	/* ---------- quotes ---------- */

	Composer.prototype.quoteMessages = function (ids) {
		var self = this;
		ids = (ids || []).filter(function (x) { return x > 0; });
		if (!ids.length)
			return Promise.resolve();
		this.setStatus(t('quoting'));
		return getJSON('quote', { msgs: ids.join(',') }).then(function (j) {
			var quotes = (j.quotes || []).map(function (q) { return q.bbc; });
			if (!quotes.length)
				throw new Error(t('err_quote'));
			self.reveal();
			self.insertTemplate(quotes.join('\n') + '\n{cursor}', true);
		}).catch(function (e) { self.flash(e.message); });
	};

	Composer.prototype.quoteSelection = function (id, text) {
		var self = this;
		return getJSON('quote', { msgs: id }).then(function (j) {
			var q = (j.quotes || [])[0];
			var header = q ? q.header : '[quote]';
			self.reveal();
			self.insertTemplate(header + '\n' + text + '\n[/quote]\n{cursor}', true);
		}).catch(function (e) { self.flash(e.message); });
	};

	Composer.prototype.updateMqChip = function () {
		if (!this.mqChip)
			return;
		var n = CFG.multiQuote && !this.lite ? mqGet().length : 0;
		this.mqChip.hidden = n === 0;
		this.mqChip.textContent = t('mq_insert', n);
	};

	Composer.prototype.insertMultiQuotes = function () {
		var ids = mqGet().slice().sort(function (a, b) { return a - b; });
		if (!ids.length) {
			this.flash(t('mq_none'));
			return;
		}
		this.quoteMessages(ids).then(function () { mqSet([]); });
	};

	Composer.prototype.poll = function () {
		var q = document.querySelector('#poll_main input, input[name="question"]');
		if (q) {
			q.scrollIntoView({ block: 'center', behavior: 'smooth' });
			q.focus();
			return;
		}
		if (CFG.pollUrl && window.confirm(t('poll_confirm'))) {
			this.saveDraft();
			location.href = CFG.pollUrl;
		}
	};

	/* ---------- new replies while writing ---------- */

	Composer.prototype.initNewReplies = function () {
		var self = this;
		if (!(CFG.newReplies && CFG.topic && CFG.lastMsg && this.mode === 'full' && !this.lite))
			return;
		this.nrBase = CFG.lastMsg;
		this.nrTimer = setInterval(function () { self.pollReplies(); }, Math.max(15, CFG.newRepliesInterval || 30) * 1000);
	};

	Composer.prototype.pollReplies = function () {
		var self = this;
		if (document.hidden || this.nrBusy || this.submitting || !this.ta.isConnected || !this.ta.value.trim())
			return;
		this.nrBusy = true;
		getJSON('newreplies', { topic: CFG.topic, after: this.nrBase }).then(function (j) {
			if (j && j.count > 0)
				self.showNewReplies(j);
		}).catch(function () { /* try again next tick */ }).then(function () { self.nrBusy = false; });
	};

	Composer.prototype.showNewReplies = function (j) {
		var self = this;
		if (!this.nrBanner) {
			this.nrBanner = el('div', { class: 'skc-banner skc-banner--info', role: 'status' });
			this.banners.appendChild(this.nrBanner);
		}
		var b = this.nrBanner;
		b.textContent = '';
		b.appendChild(el('span', { class: 'skc-banner-text', text: j.count === 1 ? t('nr_one') : t('nr_many', j.count) }));
		var show = el('button', { type: 'button', class: 'button', text: t('nr_show') });
		show.addEventListener('click', function () { self.showReplyList(j, show); });
		b.appendChild(show);
		b.appendChild(el('button', {
			type: 'button', class: 'button', text: t('dismiss'),
			onclick: function () { self.nrBase = j.latest; b.remove(); self.nrBanner = null; }
		}));
		if (this.docked && this.collapsed)
			this.dockSnippet.textContent = '— ' + (j.count === 1 ? t('nr_one') : t('nr_many', j.count));
	};

	Composer.prototype.showReplyList = function (j, anchor) {
		var self = this;
		var list = el('div', { class: 'skc-replies' });
		(j.items || []).forEach(function (it) {
			list.appendChild(el('div', { class: 'skc-reply' }, [
				el('div', { class: 'skc-reply-head' }, [el('strong', { text: it.author }), el('span', { class: 'skc-muted', text: ' · ' + it.time })]),
				el('div', { class: 'skc-reply-body', text: it.excerpt }),
				el('div', { class: 'skc-reply-actions' }, [
					el('a', { href: it.href, target: '_blank', rel: 'noopener', text: t('open') }),
					el('button', { type: 'button', class: 'button', text: t('quote'), onclick: function () { self.closePop(); self.quoteMessages([it.id]); } })
				])
			]));
		});
		if (j.count > (j.items || []).length)
			list.appendChild(el('p', { class: 'skc-muted', text: t('nr_more', j.count - (j.items || []).length) }));
		this.openPop(list, anchor);
	};

	/* ---------- uploads (paste / drop) ---------- */

	function findDropzone() {
		var node = document.querySelector('#attachment_upload, .dropzone, #drop_zone_ui');
		if (node && node.dropzone)
			return node.dropzone;
		if (window.Dropzone && window.Dropzone.instances && window.Dropzone.instances.length)
			return window.Dropzone.instances[0];
		return null;
	}

	function pickAttach(resp, file) {
		if (typeof resp === 'string') {
			try { resp = JSON.parse(resp); } catch (e) { return null; }
		}
		if (!resp || typeof resp !== 'object')
			return null;
		var files = resp.files;
		var list = [];
		if (Array.isArray(files))
			list = files;
		else if (files && typeof files === 'object')
			list = Object.keys(files).map(function (k) { return files[k]; });
		else if (resp.attachID)
			list = [resp];
		list = list.filter(function (f) { return f && typeof f === 'object'; });

		var match = null;
		list.forEach(function (f) {
			var name = '';
			try { name = decodeURIComponent(String(f.name || '').replace(/\+/g, ' ')); } catch (e) { name = String(f.name || ''); }
			if (!match && name === file.name)
				match = f;
		});
		var chosen = match || list[0] || null;
		if (!chosen)
			return null;
		var errors = chosen.errors;
		if (errors && typeof errors === 'object' && !Array.isArray(errors))
			errors = Object.keys(errors).map(function (k) { return errors[k]; });
		var cname = '';
		try { cname = decodeURIComponent(String(chosen.name || '').replace(/\+/g, ' ')); } catch (e) { cname = String(chosen.name || ''); }
		return { attachID: chosen.attachID || chosen.attach_id || null, name: cname, errors: Array.isArray(errors) ? errors.filter(Boolean) : [] };
	}

	function hookDropzone(dz) {
		if (dz.__skc)
			return;
		dz.__skc = true;
		dz.on('success', function (file, resp) {
			var c = file.__skcC;
			if (!c)
				return;
			var info = pickAttach(resp, file);
			if (info && info.errors.length) {
				c.replacePlaceholder(file.__skcPh, '');
				c.flash(htmlToText(info.errors.join(' ')));
			} else if (info && info.attachID) {
				c.replacePlaceholder(file.__skcPh, '[attach id=' + info.attachID + ']' + (info.name || file.name || '').replace(/\[/g, '(').replace(/\]/g, ')') + '[/attach]');
				c.setStatus(t('upload_done'));
			} else {
				c.replacePlaceholder(file.__skcPh, '');
				c.flash(t('upload_noid'));
			}
		});
		dz.on('error', function (file, msg) {
			var c = file.__skcC;
			if (!c)
				return;
			c.replacePlaceholder(file.__skcPh, '');
			c.flash(typeof msg === 'string' ? htmlToText(msg) : t('upload_failed'));
		});
		dz.on('removedfile', function (file) {
			if (file.__skcC)
				file.__skcC.replacePlaceholder(file.__skcPh, '');
		});
	}

	/** Send images to TinyPortal's own uploader; it answers with the image address. */
	Composer.prototype.uploadTp = function (files) {
		var self = this;
		files.forEach(function (f) {
			if (!/^image\//.test(f.type)) {
				self.flash(t('upload_images'));
				return;
			}
			var n = ++uploadSeq;
			var ph = '[' + t('uploading', (f.name || '').replace(/[\[\]]/g, '') || ('#' + n)) + ' #' + n + ']';
			self.insertBlockText(ph);
			var form = new FormData();
			form.append('image', f, f.name || 'pasted.png');
			form.append(CFG.sessVar, CFG.sessId);
			fetch(CFG.tpUpload, { method: 'POST', credentials: 'same-origin', body: form }).then(function (r) { return r.text(); }).then(function (body) {
				var j = null;
				try { j = JSON.parse(body); } catch (e) { /* TinyPortal answers errors with a page */ }
				if (!j || !j.success || !j.data) {
					var err = new DOMParser().parseFromString(body, 'text/html').querySelector('#fatal_error .windowbg, #fatal_error .errorbox, #fatal_error .padding');
					throw new Error(err ? err.textContent.trim().slice(0, 200) : t('upload_failed'));
				}
				self.replacePlaceholder(ph, '[img]' + String(j.data).replace(/ /g, '%20') + '[/img]');
				self.setStatus(t('upload_done'));
			}).catch(function (e) {
				self.replacePlaceholder(ph, '');
				self.flash(e.message || t('upload_failed'));
			});
		});
	};

	Composer.prototype.upload = function (files) {
		var self = this;
		if (CFG.tpUpload)
			return this.uploadTp(files);
		var dz = findDropzone();
		if (!dz) {
			this.flash(t(CFG.fullReplyUrl ? 'upload_qr' : 'upload_off'));
			if (CFG.fullReplyUrl)
				this.offerFullEditor();
			return;
		}
		hookDropzone(dz);

		files.forEach(function (f) {
			var n = ++uploadSeq;
			var file = f;
			if (/^image\//.test(f.type) && (!f.name || /^image\.\w+$/i.test(f.name))) {
				var ext = (f.type.split('/')[1] || 'png').replace('jpeg', 'jpg').replace(/[^a-z0-9]/gi, '');
				try { file = new File([f], 'pasted-' + Date.now() + '-' + n + '.' + ext, { type: f.type }); } catch (e) { file = f; }
			}
			var ph = '[' + t('uploading', file.name || ('#' + n)) + ' #' + n + ']';
			file.__skcPh = ph;
			file.__skcC = self;
			self.insertBlockText(ph);
			try {
				dz.addFile(file);
			} catch (e) {
				self.replacePlaceholder(ph, '');
				self.flash(t('upload_failed'));
				return;
			}
			setTimeout(function () {
				if (dz.options && dz.options.autoProcessQueue === false && file.status === 'queued' && typeof dz.processFile === 'function')
					dz.processFile(file);
			}, 80);
		});
	};

	Composer.prototype.replacePlaceholder = function (ph, text) {
		if (!ph)
			return;
		var i = this.ta.value.indexOf(ph);
		if (i < 0)
			return;
		var end = i + ph.length;
		if (!text && this.ta.value.charAt(end) === '\n')
			end++;
		this.replaceQuiet(i, end, text);
	};

	Composer.prototype.offerFullEditor = function () {
		var self = this;
		if (this._fullOffered)
			return;
		this._fullOffered = true;
		var b = el('div', { class: 'skc-banner', role: 'status' }, [
			el('span', { class: 'skc-banner-text', text: t('upload_full_q') }),
			el('a', {
				class: 'button', href: CFG.fullReplyUrl, text: t('open_full'),
				onclick: function () { self.saveDraft(); store.set('skc:handoff', { k: self.draftKey(), v: self.ta.value, t: Date.now() }); }
			})
		]);
		this.banners.appendChild(b);
	};

	/* ---------- teardown ---------- */

	Composer.prototype.destroy = function () {
		clearInterval(this.nrTimer);
		this.closePop();
		var ta = this.ta;
		if (this.root.parentNode) {
			this.root.parentNode.insertBefore(ta, this.root);
			this.root.parentNode.removeChild(this.root);
		}
		ta.classList.remove('skc-input');
		ta.style.height = '';
		delete ta.__skc;
		instances = instances.filter(function (c) { return c !== this; }, this);
	};

	/* ------------------------------------------------------------------ *
	 * Topic tools: select-to-quote and multi-quote
	 * ------------------------------------------------------------------ */

	function mqKey() { return 'skc:mq:' + (CFG.topic || 0); }
	function mqGet() { return sstore.get(mqKey()) || []; }
	function mqSet(list) {
		sstore.set(mqKey(), list);
		instances.forEach(function (c) { c.updateMqChip(); });
		refreshMqButtons();
	}

	function refreshMqButtons() {
		var list = mqGet();
		Array.prototype.forEach.call(document.querySelectorAll('.skc-mq-toggle'), function (a) {
			var on = list.indexOf(parseInt(a.getAttribute('data-msg'), 10)) >= 0;
			a.classList.toggle('is-on', on);
			a.setAttribute('aria-pressed', String(on));
			a.innerHTML = '';
			a.appendChild(el('span', { class: 'skc-mq-icon', svg: on ? ICONS.check : ICONS.plus }));
			a.appendChild(document.createTextNode(on ? t('mq_on') : t('mq_off')));
		});
	}

	function initMultiQuote() {
		Array.prototype.forEach.call(document.querySelectorAll('div[id^="msg"]'), function (post) {
			if (!/^msg\d+$/.test(post.id) || post.querySelector('.skc-mq-toggle'))
				return;
			var id = parseInt(post.id.slice(3), 10);
			var qb = post.querySelector('ul.quickbuttons');
			if (!qb)
				return;
			var a = el('a', { href: '#', class: 'skc-mq-toggle', 'data-msg': id, role: 'button' });
			a.addEventListener('click', function (e) {
				e.preventDefault();
				var list = mqGet(), i = list.indexOf(id);
				if (i >= 0) list.splice(i, 1);
				else list.push(id);
				mqSet(list);
			});
			var li = el('li', { class: 'skc-mq-li' }, [a]);
			qb.insertBefore(li, qb.children[1] || null);
		});
		refreshMqButtons();
	}

	function initSelQuote() {
		var btn = el('button', { type: 'button', class: 'skc-selquote', hidden: true });
		btn.innerHTML = ICONS.quote;
		btn.appendChild(el('span', { text: t('quote_sel') }));
		document.body.appendChild(btn);
		var state = null;

		function hide() {
			btn.hidden = true;
			state = null;
		}
		function check() {
			var c = primary();
			var sel = window.getSelection();
			if (!c || !sel || sel.isCollapsed || !sel.rangeCount)
				return hide();
			var range = sel.getRangeAt(0);
			var node = range.commonAncestorContainer;
			var host = (node.nodeType === 1 ? node : node.parentElement);
			host = host && host.closest('[id^="msg_"]');
			if (!host || c.root.contains(host) || (c.dockBox && c.dockBox.contains(host)) || host.querySelector('textarea'))
				return hide();
			var id = parseInt(host.id.replace('msg_', ''), 10);
			var text = sel.toString().replace(/ /g, ' ').trim();
			if (!id || !text)
				return hide();

			state = { id: id, text: text };
			var r = range.getBoundingClientRect();
			btn.hidden = false;
			var bw = btn.offsetWidth, bh = btn.offsetHeight;
			var top = r.top - bh - 8;
			if (top < 8) top = r.bottom + 8;
			btn.style.top = top + 'px';
			btn.style.left = Math.max(8, Math.min((window.innerWidth || 800) - bw - 8, r.left + r.width / 2 - bw / 2)) + 'px';
		}

		document.addEventListener('selectionchange', debounce(check, 150));
		window.addEventListener('scroll', function () { if (!btn.hidden) hide(); }, { passive: true });
		btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
		btn.addEventListener('click', function () {
			var s = state, c = primary();
			hide();
			if (!s || !c)
				return;
			try { window.getSelection().removeAllRanges(); } catch (e) { /* ignore */ }
			c.quoteSelection(s.id, s.text);
		});
	}

	function initTopicTools() {
		if (topicToolsDone)
			return;
		topicToolsDone = true;
		var go = function () {
			if (CFG.multiQuote)
				initMultiQuote();
			if (CFG.selQuote)
				initSelQuote();
		};
		if (document.readyState === 'loading')
			document.addEventListener('DOMContentLoaded', go);
		else
			go();
	}

	/* ------------------------------------------------------------------ *
	 * Quick edit (lite composer on the inline edit box)
	 * ------------------------------------------------------------------ */

	function initQuickEdit() {
		if (!CFG.quickEdit || !CFG.takeover || guestClassic())
			return;
		var scan = function () {
			Array.prototype.forEach.call(document.querySelectorAll('#quick_edit_body_container textarea, textarea.quickedit'), function (ta) {
				if (!ta.__skc && ta.offsetParent !== null)
					new Composer(ta, { mode: 'full', lite: true });
			});
		};
		new MutationObserver(debounce(scan, 60)).observe(document.body, { childList: true, subtree: true });
		scan();
	}

	/* ------------------------------------------------------------------ *
	 * Taking over SCEditor
	 * ------------------------------------------------------------------ */

	function shouldTakeOver(ta, options) {
		if (!CFG.takeover || guestClassic())
			return false;
		if (!ta || ta.tagName !== 'TEXTAREA' || ta.__skc)
			return false;
		if (!options || !options.skComposer)
			return false;
		return true;
	}

	function mount(ta, options) {
		if (ta.__skc)
			return ta.__skc;
		try {
			return new Composer(ta, { options: options || {} });
		} catch (e) {
			if (window.console)
				console.error('[Skull Composer] could not start, using the classic editor', e);
			delete ta.__skc;
			return null;
		}
	}

	/** Classic editor in use: offer the way back and carry text over. */
	function afterClassicCreate(ta, options) {
		// The classic editor's visual mode is an iframe, so its keys don't reach
		// this page's own listener.
		try {
			window.sceditor.instance(ta).getBody().ownerDocument.addEventListener('keydown', onAccessKey);
		} catch (e) { /* no visual mode here */ }

		if (!options || !options.skComposer || !CFG.allowClassic)
			return;
		if (!(CFG.classicPref || guestClassic()))
			return;
		setTimeout(function () {
			var inst = null;
			try { inst = window.sceditor.instance(ta); } catch (e) { inst = null; }

			var h = store.get('skc:handoff');
			if (inst && h && h.k === keyFor(ta, false) && Date.now() - h.t < 120000) {
				try { if (!String(inst.val() || '').trim() && h.v) inst.val(h.v); } catch (e) { /* ignore */ }
				store.del('skc:handoff');
			}

			var link = el('button', { type: 'button', class: 'skc-linkbtn', text: t('try_new') });
			link.addEventListener('click', function () {
				var v = ta.value;
				try { if (inst) v = inst.val(); } catch (e) { /* ignore */ }
				store.set('skc:handoff', { k: keyFor(ta, false), v: v, t: Date.now() });
				setClassic(false).catch(function () { /* ignore */ });
			});
			var container = ta.parentNode && ta.parentNode.querySelector('.sceditor-container');
			(container || ta).insertAdjacentElement('afterend', el('div', { class: 'skc-try' }, [link]));
		}, 0);
	}

	function wrapSce(sc) {
		if (!sc || sc.__skcWrapped || typeof sc.create !== 'function')
			return;
		sc.__skcWrapped = true;
		var origCreate = sc.create;
		var origInstance = sc.instance;

		sc.create = function (ta, options) {
			if (shouldTakeOver(ta, options) && mount(ta, options))
				return;
			var r = origCreate.apply(this, arguments);
			afterClassicCreate(ta, options);
			return r;
		};
		sc.instance = function (node) {
			if (node && node.__skc)
				return node.__skc.shim;
			return origInstance ? origInstance.apply(this, arguments) : undefined;
		};
	}

	function wrapJqPlugin($) {
		if (!$ || !$.fn || typeof $.fn.sceditor !== 'function' || $.fn.sceditor.__skc)
			return false;
		var orig = $.fn.sceditor;
		var wrapped = function (options) {
			if (typeof options === 'string') {
				var first = this[0];
				if (first && first.__skc) {
					if (options === 'instance') return first.__skc.shim;
					if (options === 'state') return true;
					return this;
				}
				return orig.apply(this, arguments);
			}
			var rest = [];
			this.each(function () {
				if (!(shouldTakeOver(this, options) && mount(this, options)))
					rest.push(this);
			});
			if (rest.length)
				orig.apply($(rest), arguments);
			return this;
		};
		wrapped.__skc = true;
		Object.keys(orig).forEach(function (k) { wrapped[k] = orig[k]; });
		$.fn.sceditor = wrapped;
		return true;
	}

	/** Wait for a global (or property) to be assigned, then call back. */
	function whenAssigned(obj, name, cb) {
		try {
			var desc = Object.getOwnPropertyDescriptor(obj, name);
			if (desc && !desc.configurable)
				return;
			var value;
			Object.defineProperty(obj, name, {
				configurable: true,
				enumerable: true,
				get: function () { return value; },
				set: function (v) {
					value = v;
					try {
						Object.defineProperty(obj, name, { value: v, writable: true, configurable: true, enumerable: true });
					} catch (e) { /* keep accessor */ }
					cb(v);
				}
			});
		} catch (e) { /* not possible here */ }
	}

	function install() {
		document.addEventListener('keydown', onAccessKey);

		if (window.sceditor)
			wrapSce(window.sceditor);
		else
			whenAssigned(window, 'sceditor', wrapSce);

		var $ = window.jQuery;
		if ($) {
			if ($.sceditor)
				wrapSce($.sceditor);
			if (!wrapJqPlugin($) && $.fn)
				whenAssigned($.fn, 'sceditor', function () { wrapJqPlugin($); });
		}

		if (document.readyState === 'loading')
			document.addEventListener('DOMContentLoaded', initQuickEdit);
		else
			initQuickEdit();
	}

	/* ------------------------------------------------------------------ *
	 * Public API for other mods
	 * ------------------------------------------------------------------ */

	window.SkullComposer = {
		version: CFG.v || '1.1.9',
		/** All mounted composers. */
		instances: function () { return instances.slice(); },
		/** The composer attached to a textarea (or its id). */
		get: function (ta) {
			if (typeof ta === 'string') ta = document.getElementById(ta);
			return ta && ta.__skc ? ta.__skc : null;
		},
		/** Insert text into the main composer at the caret. */
		insert: function (text) {
			var c = primary() || instances[0];
			if (c) { c.insertAtCursor(String(text)); c.reveal(); }
		},
		/**
		 * Add a slash command: { name, desc, insert: 'template with {sel} {cursor} {input}',
		 * prompt: 'label for {input}', block: bool, tag: 'bbc tag it needs', run: function (composer) {} }
		 */
		registerCommand: function (cmd) {
			if (cmd && cmd.name)
				extraCommands.push(cmd);
		},
		/** Add a toolbar action for a button code: fn(anchor) with this = composer. */
		registerAction: function (code, fn) {
			if (code && typeof fn === 'function')
				ACTIONS[code] = fn;
		},
		Composer: Composer,
		_test: { keyFor: keyFor, pickAttach: pickAttach, makeShim: makeShim, wrapSce: wrapSce, hasTag: hasTag }
	};

	install();
})();
