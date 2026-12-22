/* Alerts Pro 1.2.0 | BoredSkull | SPDX-License-Identifier: ISC */
(function () {
	'use strict';

	function svg(name) { return '<svg class="ap-ico" aria-hidden="true"><use href="#ap-i-' + name + '"/></svg>'; }
	var BELL = '<svg class="ap-ico" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16v-5a6 6 0 0 1 12 0v5l2 2H4z"/><path d="M10 20a2 2 0 0 0 4 0"/></svg>';

	function init() {
		var c = window.alertsProConfig;
		if (!c) { window.addEventListener('load', init, { once: true }); return; }
		var L = {};
		var sessVar = c.sessVar || window.smf_session_var || '';
		var sessId = c.sessId || window.smf_session_id || '';
		var menu = document.getElementById('alerts_menu');
		var centre = document.getElementById('alertspro');

		/* ---------- helpers ---------- */
		function closest(el, sel) { return el && el.closest ? el.closest(sel) : null; }
		// Texts come with the dropdown and the alert centre, so ordinary pages don't carry them.
		function learn(from) {
			var el = from && (from.matches('[data-ap-labels]') ? from : from.querySelector('[data-ap-labels]'));
			if (el) try { Object.assign(L, JSON.parse(el.getAttribute('data-ap-labels'))); } catch (e) {}
		}
		function keep(k, v) { try { if (v === undefined) return localStorage.getItem('alertspro:' + k + ':' + c.member); localStorage.setItem('alertspro:' + k + ':' + c.member, String(v)); } catch (e) {} return null; }
		function fmt(s, n) { return String(s || '').replace('%d', n); }

		// Rows float their action bar over the list; give it the real panel colour.
		function paintBg(el) {
			var node = el;
			while (node && node.nodeType === 1) {
				var bg = getComputedStyle(node).backgroundColor;
				if (bg && bg !== 'transparent' && !/rgba\(.*,\s*0\)$/.test(bg)) { el.style.setProperty('--ap-bg', bg); return; }
				node = node.parentElement;
			}
		}
		function post(data, again) {
			var body = new FormData();
			Object.keys(data).forEach(function (k) { body.append(k, data[k]); });
			body.append(sessVar, sessId);
			return fetch(c.url + ';sa=ajax', { method: 'POST', body: body, credentials: 'same-origin', headers: { Accept: 'application/json', 'X-SMF-AJAX': '1' } })
				.then(function (r) { return r.json(); })
				.then(function (j) {
					// The session ran out while the page was open. Carry on with the new one.
					if (j && j.csrf && !again) { sessVar = j.csrf[0]; sessId = j.csrf[1]; return post(data, true); }
					if (!j || !j.ok) throw new Error('fail');
					updateCounts(j); return j;
				});
		}

		function updateCounts(j) {
			if (typeof j.unread === 'number') {
				var top = document.getElementById('alerts_menu_top');
				if (top) {
					var amt = top.querySelector('.amt');
					if (j.unread > 0) {
						if (!amt) { amt = document.createElement('span'); amt.className = 'amt'; top.appendChild(amt); }
						if (amt.textContent !== String(j.unread)) {
							amt.textContent = j.unread;
							amt.classList.remove('ap-bump'); void amt.offsetWidth; amt.classList.add('ap-bump');
						}
					} else if (amt) amt.remove();
				}
				try { localStorage.setItem('alertsCounter', String(j.unread)); } catch (e) {}
				keep('unread', j.unread);
			}
			if (j.counts) {
				document.querySelectorAll('[data-ap-count]').forEach(function (el) {
					var n = j.counts[el.getAttribute('data-ap-count')];
					if (typeof n !== 'number') return;
					el.textContent = n;
					el.hidden = n === 0;
				});
			}
		}

		function closeMenus(except) {
			document.querySelectorAll('.ap-menu[open]').forEach(function (d) {
				if (d !== except) { d.open = false; }
			});
		}

		function removeItem(item) {
			var list = closest(item, '[data-ap-list]');
			item.classList.add('ap-leaving');
			setTimeout(function () {
				item.remove();
				// Drop date headings that no longer have rows under them.
				if (list) {
					list.querySelectorAll('.ap-day').forEach(function (d) {
						var n = d.nextElementSibling;
						if (!n || n.classList.contains('ap-day')) d.remove();
					});
					if (!list.querySelector('.ap-item')) {
						var pop = closest(list, '.ap-pop');
						if (pop) loadTab(pop, pop.getAttribute('data-ap-filter'));
					}
				}
			}, 200);
		}

		function setRead(item, read) {
			item.classList.toggle('ap-is-unread', !read);
			var b = item.querySelector('[data-ap-op="toggle-read"]');
			if (b) {
				b.setAttribute('data-ap-state', read ? 'read' : 'unread');
				b.innerHTML = svg(read ? 'circle' : 'check');
				var t = read ? (L.markUnread || b.title) : (L.markRead || b.title);
				b.title = t; b.setAttribute('aria-label', t);
			}
		}

		function fail() { window.alert(L.error || 'Error'); }

		/* ---------- dropdown ---------- */
		var loadedAt = 0;
		function loadTab(pop, filter) {
			var list = pop.querySelector('[data-ap-list]');
			pop.setAttribute('data-ap-filter', filter);
			pop.querySelectorAll('[data-ap-tab]').forEach(function (t) {
				t.setAttribute('aria-selected', t.getAttribute('data-ap-tab') === filter ? 'true' : 'false');
			});
			list.classList.add('ap-loading');
			fetch(c.url + ';sa=popup;filter=' + encodeURIComponent(filter), { credentials: 'same-origin', cache: 'no-store', headers: { 'X-SMF-AJAX': '1' } })
				.then(function (r) { if (!r.ok) throw new Error(r.status); return r.text(); })
				.then(function (html) { if (html.indexOf('ap-') < 0) throw new Error('page'); if (pop.getAttribute('data-ap-filter') !== filter) return; list.innerHTML = html; list.scrollTop = 0; loadedAt = Date.now(); })
				.catch(function () { list.innerHTML = ''; var m = document.createElement('div'); m.className = 'ap-empty'; m.textContent = L.retry || L.error || ''; list.appendChild(m); })
				.then(function () { list.classList.remove('ap-loading'); });
		}

		if (menu && c.dropdown) {
			// SMF would wrap the menu in its own scroller, at its own width, and cut ours off.
			menu.classList.remove('scrollable');
			menu.classList.add('ap-holder');
			var place = function () {
				menu.style.left = '';
				var box = menu.getBoundingClientRect(), over = box.right - document.documentElement.clientWidth + 8;
				if (box.width && over > 0) menu.style.left = -Math.min(over, box.left - 8) + 'px';
			};
			new MutationObserver(function () {
				var pop = menu.querySelector('.ap-pop');
				if (pop && !pop.hasAttribute('data-ap-ready')) {
					pop.setAttribute('data-ap-ready', '1');
					loadedAt = Date.now(); learn(pop); paintBg(pop);
				}
				place();
			}).observe(menu, { childList: true, attributes: true, attributeFilter: ['class'] });
			window.addEventListener('resize', place);
			// SMF loads the menu once a page. Opened again later, it should be up to date.
			var top = document.getElementById('alerts_menu_top');
			if (top) top.addEventListener('click', function () {
				var pop = menu.querySelector('.ap-pop');
				if (pop && !menu.classList.contains('visible') && Date.now() - loadedAt > 30000) loadTab(pop, pop.getAttribute('data-ap-filter'));
			}, true);
		}
		if (centre) {
			var main = centre.querySelector('.ap-main');
			if (main) paintBg(main);
			centre.querySelectorAll('.ap-bulk').forEach(paintBg);
			learn(centre);
			keep('desktop', centre.getAttribute('data-ap-desktop'));
			centre.querySelectorAll('form[data-ap-confirm]').forEach(function (f) { f.addEventListener('submit', function (e) { if (!window.confirm(L[f.getAttribute('data-ap-confirm')])) e.preventDefault(); }); });
		}

		/* ---------- shared click handling ---------- */
		document.addEventListener('click', function (e) {
			var t = e.target;

			var tab = closest(t, '.ap-pop [data-ap-tab]');
			if (tab) { e.preventDefault(); loadTab(closest(tab, '.ap-pop'), tab.getAttribute('data-ap-tab')); return; }

			// Opening a grouped row: mark the rest of the group read too.
			var link = closest(t, '.ap-item-link');
			if (link) {
				var it = closest(link, '.ap-item');
				var rest = (it.getAttribute('data-ap-ids') || '').split(',').slice(1).join(',');
				it.classList.remove('ap-is-unread');
				if (rest && navigator.sendBeacon) {
					var fd = new FormData(); fd.append('op', 'read'); fd.append('ids', rest); fd.append(sessVar, sessId);
					navigator.sendBeacon(c.url + ';sa=ajax', fd);
				}
				return;
			}

			if (!closest(t, '.ap-menu')) closeMenus(null);

			var btn = closest(t, '[data-ap-op]');
			if (!btn || !closest(btn, '.ap-pop, #alertspro')) return;
			e.preventDefault();
			var op = btn.getAttribute('data-ap-op');
			var item = closest(btn, '.ap-item');
			var ids = item ? item.getAttribute('data-ap-ids') : '';
			var view = closest(btn, '.ap-pop');
			var filter = view ? view.getAttribute('data-ap-filter') : (centre ? (new URLSearchParams(location.search.replace(/;/g, '&')).get('filter') || 'all') : 'all');

			if (op === 'toggle-read') op = btn.getAttribute('data-ap-state') === 'unread' ? 'read' : 'unread';
			if (op === 'toggle-save') op = btn.getAttribute('data-ap-state') === 'on' ? 'unsave' : 'save';
			if (op === 'delete' && !window.confirm(L.confirm)) return;

			var data = { op: op, ids: ids };
			if (btn.hasAttribute('data-ap-target')) data.target = btn.getAttribute('data-ap-target');
			btn.disabled = true;
			closeMenus(null);

			post(data).then(function (j) {
				if (op === 'readall') {
					document.querySelectorAll('.ap-item.ap-is-unread').forEach(function (i) { setRead(i, true); });
					if (view && filter === 'unread') loadTab(view, 'unread');
					return;
				}
				if (op === 'unmute_member' || op === 'unmute_topic') {
					var chip = closest(btn, '.ap-mchip');
					var key = op === 'unmute_member' ? 'muted_members' : 'muted_topics';
					var input = centre && centre.querySelector('input[name="' + key + '"]');
					if (input) input.value = input.value.split(/[\s,]+/).filter(function (v) { return v && v !== data.target; }).join(',');
					if (chip) chip.remove();
					return;
				}
				if (op === 'mute_member' || op === 'mute_topic') {
					if (view) loadTab(view, filter); else location.reload();
					return;
				}
				if (!item) return;
				if (op === 'read' || op === 'unread') {
					setRead(item, op === 'read');
					if (filter === 'unread' && op === 'read' && view) removeItem(item);
				} else if (op === 'save' || op === 'unsave') {
					var on = op === 'save';
					item.classList.toggle('ap-is-saved', on);
					btn.setAttribute('data-ap-state', on ? 'on' : 'off');
					btn.title = (on ? L.unsave : L.save) || btn.title; btn.setAttribute('aria-label', btn.title);
					if (!on && filter === 'saved') removeItem(item);
				} else if (op === 'priority' || op === 'unpriority') {
					location.reload();
				} else if (j.removed) {
					removeItem(item);
				}
			}).catch(fail).then(function () { btn.disabled = false; });
		});

		// Beside the button, wherever there is room on the screen: a short list would cut it off.
		function placeMenu(d) {
			var list = d.querySelector('.ap-menu-list'), at = d.getBoundingClientRect(), h = list.offsetHeight, w = list.offsetWidth, vh = window.innerHeight;
			list.style.left = Math.max(8, Math.min(at.right - w, document.documentElement.clientWidth - w - 8)) + 'px';
			list.style.top = (at.bottom + 5 + h <= vh - 8 ? at.bottom + 5 : at.top - h - 5 >= 8 ? at.top - h - 5 : Math.max(8, vh - h - 8)) + 'px';
		}
		// Keep the row's action bar visible while its menu is open, and keep the menu on the screen.
		document.addEventListener('toggle', function (e) {
			var d = e.target;
			if (!d.classList || !d.classList.contains('ap-menu')) return;
			var bar = closest(d, '.ap-actions');
			if (bar) bar.classList.toggle('ap-hold', d.open);
			if (!d.open) return;
			closeMenus(d);
			placeMenu(d);
		}, true);

		document.addEventListener('keydown', function (e) {
			if (e.key === 'Escape') closeMenus(null);
		});
		document.addEventListener('scroll', function (e) {
			var d = document.querySelector('.ap-menu[open]');
			if (!d || closest(e.target, '.ap-menu-list')) return;
			// Follow the button, until it's scrolled out of the list.
			var box = closest(d, '.ap-pop-list'), at = d.getBoundingClientRect(), view = box ? box.getBoundingClientRect() : { top: 0, bottom: window.innerHeight };
			if (at.bottom < view.top || at.top > view.bottom) closeMenus(null); else placeMenu(d);
		}, true);
		window.addEventListener('resize', function () { closeMenus(null); });

		/* ---------- alert centre ---------- */
		var form = document.getElementById('ap-bulk');
		if (form) {
			var all = document.getElementById('ap-select');
			var countEl = document.getElementById('ap-selcount');
			var bar = form.querySelector('.ap-bulk');
			var boxes = function () { return form.querySelectorAll('.ap-item input[name="ids[]"]'); };
			var defaultCount = countEl ? countEl.textContent : '';
			var sync = function () {
				var n = 0;
				boxes().forEach(function (b) { closest(b, '.ap-item').classList.toggle('ap-selected', b.checked); if (b.checked) n++; });
				if (countEl) countEl.textContent = n ? fmt(L.selected, n) : defaultCount;
				if (bar) bar.classList.toggle('ap-has-sel', n > 0);
				if (all) { all.checked = n > 0 && n === boxes().length; all.indeterminate = n > 0 && n < boxes().length; }
			};
			if (all) all.addEventListener('change', function () { boxes().forEach(function (b) { b.checked = all.checked; }); sync(); });
			form.addEventListener('change', function (e) { if (e.target.name === 'ids[]') sync(); });
			form.addEventListener('submit', function (e) {
				if (!form.querySelector('.ap-item input[name="ids[]"]:checked')) { e.preventDefault(); return; }
				if (document.getElementById('ap-op').value === 'delete' && !window.confirm(L.confirm)) e.preventDefault();
			});

			// Keyboard shortcuts: j/k move, x select, r read, s save, Enter open, / search.
			var focusIdx = -1;
			var items = function () { return Array.prototype.slice.call(form.querySelectorAll('.ap-item')); };
			var focusAt = function (i) {
				var list = items();
				if (!list.length) return;
				focusIdx = Math.max(0, Math.min(list.length - 1, i));
				list.forEach(function (el, n) { el.classList.toggle('ap-focus', n === focusIdx); });
				list[focusIdx].scrollIntoView({ block: 'nearest' });
			};
			document.addEventListener('keydown', function (e) {
				if (e.ctrlKey || e.metaKey || e.altKey || /^(INPUT|TEXTAREA|SELECT)$/.test(e.target.tagName) || e.target.isContentEditable) return;
				if (e.key === 'Enter' && /^(A|BUTTON|SUMMARY)$/.test(e.target.tagName)) return;
				var cur = items()[focusIdx];
				if (!cur && /^(x|r|s|Enter)$/.test(e.key)) return;
				switch (e.key) {
					case 'j': focusAt(focusIdx + 1); break;
					case 'k': focusAt(focusIdx - 1); break;
					case 'x': if (cur) { var b = cur.querySelector('input[name="ids[]"]'); b.checked = !b.checked; sync(); } break;
					case 'r': if (cur) cur.querySelector('[data-ap-op="toggle-read"]').click(); break;
					case 's': if (cur) cur.querySelector('[data-ap-op="toggle-save"]').click(); break;
					case 'Enter': if (cur) cur.querySelector('.ap-item-link').click(); break;
					case '/': var q = document.getElementById('ap-q'); if (q) q.focus(); break;
					default: return;
				}
				e.preventDefault();
			});
		}

		var desktop = document.getElementById('ap-desktop');
		if (desktop && 'Notification' in window) {
			if (Notification.permission === 'granted') desktop.hidden = true;
			desktop.addEventListener('click', function () {
				try { var r = Notification.requestPermission(function () {}); if (r && r.then) r.then(function (p) { if (p === 'granted') desktop.hidden = true; }).catch(function () {}); } catch (e) {}
			});
		} else if (desktop) desktop.hidden = true;

		/* ---------- live reminders ---------- */
		var audio = null;
		document.addEventListener('pointerdown', function () {
			try { var A = window.AudioContext || window.webkitAudioContext; if (A) { audio = audio || new A(); audio.resume().catch(function () {}); } } catch (e) {}
		}, { once: true });
		function chime() {
			if (!audio || audio.state !== 'running') return;
			[660, 880].forEach(function (f, i) {
				var o = audio.createOscillator(), g = audio.createGain(), t0 = audio.currentTime + i * 0.12;
				o.type = 'sine'; o.frequency.value = f;
				g.gain.setValueAtTime(0.0001, t0); g.gain.exponentialRampToValueAtTime(0.06, t0 + 0.02); g.gain.exponentialRampToValueAtTime(0.0001, t0 + 0.22);
				o.connect(g); g.connect(audio.destination); o.start(t0); o.stop(t0 + 0.25);
			});
		}
		var toastTimer = null;
		function toast() {
			var el = document.querySelector('.ap-toast');
			if (!el) {
				el = document.createElement('div');
				el.className = 'ap-toast'; el.setAttribute('role', 'status');
				el.innerHTML = BELL + '<span></span><a></a><button type="button">&times;</button>';
				el.querySelector('button').setAttribute('aria-label', L.close || '');
				el.querySelector('span').textContent = L.newOne || L.new;
				var a = el.querySelector('a'); a.textContent = L.view || 'View'; a.href = c.url + ';filter=unread';
				el.querySelector('button').addEventListener('click', function () { el.classList.remove('ap-show'); });
				document.body.appendChild(el);
			}
			requestAnimationFrame(function () { el.classList.add('ap-show'); });
			clearTimeout(toastTimer);
			toastTimer = setTimeout(function () { el.classList.remove('ap-show'); }, 8000);
		}

		var busy = false;
		function quiet(p) {
			var d = new Date(), m = d.getHours() * 60 + d.getMinutes(), s = p.start, e = p.end;
			return p.dnd > Date.now() / 1000 || (s >= 0 && e >= 0 && s !== e && (s < e ? m >= s && m < e : m >= s || m < e));
		}
		// One tab asks for all of them, and the others hear about it through localStorage.
		// A hidden tab only asks when this member wants desktop reminders and no visible tab is doing it.
		function due() {
			var ago = Date.now() - (Number(keep('asked')) || 0);
			if (!document.hidden) return c.poll - ago;
			return keep('desktop') === '1' ? c.poll * 1.5 - ago : Infinity;
		}
		var timer = null;
		function plan() {
			clearTimeout(timer);
			var wait = due();
			if (wait !== Infinity) timer = setTimeout(poll, Math.max(1000, wait));
		}
		function poll() {
			if (busy) return;
			if (due() > 500) { plan(); return; }
			busy = true;
			keep('asked', Date.now());
			var last = Number(keep('last')) || 0;
			fetch(c.url + ';sa=poll;last=' + last, { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } })
				.then(function (r) { return r.ok ? r.json() : null; })
				.then(function (p) {
					if (!p || !Number.isInteger(p.latest)) return;
					updateCounts({ unread: p.unread });
					keep('last', p.latest);
					if (!p.labels) return;
					Object.assign(L, p.labels);
					keep('desktop', p.desktop ? 1 : 0);
					// The first check in this browser only finds out where to start.
					if (!last || p.latest <= last) return;
					var pop = menu && menu.querySelector('.ap-pop');
					if (pop) loadTab(pop, pop.getAttribute('data-ap-filter') || 'all');
					if (quiet(p)) return;
					toast();
					if (p.sound) chime();
					if (p.desktop && 'Notification' in window && Notification.permission === 'granted') {
						var n = new Notification(L.centre, { body: L.new, tag: 'alertspro-' + c.member });
						n.onclick = function () { window.focus(); location.href = c.url; n.close(); };
					}
				})
				.catch(function () {})
				.then(function () { busy = false; plan(); });
		}
		if (c.live) {
			plan();
			document.addEventListener('visibilitychange', plan);
			window.addEventListener('storage', function (e) {
				if (e.key === 'alertspro:unread:' + c.member && e.newValue !== null && !isNaN(e.newValue)) updateCounts({ unread: Number(e.newValue) });
			});
		}
	}

	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
	else init();
}());
