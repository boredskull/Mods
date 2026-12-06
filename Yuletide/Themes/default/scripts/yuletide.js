/**
 * Yuletide - Christmas for SMF 2.1
 * BoredSkull https://boredskull.net - ISC licence
 */
(function () {
	'use strict';

	var cfg = window.yuletide || {
		snow: false, lights: false, sleigh: false, toggle: false, present: null,
		txt: {}
	};
	var T = cfg.txt || {};
	var root = document.documentElement;
	var reduce = !!cfg.reduced && !!window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

	function effectsOff() {
		return root.classList.contains('yt_effects_off');
	}

	function el(tag, cls, html) {
		var n = document.createElement(tag);
		if (cls)
			n.className = cls;
		if (html !== undefined)
			n.innerHTML = html;
		return n;
	}

	function esc(s) {
		return String(s).replace(/[&<>"']/g, function (c) {
			return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[c];
		});
	}

	/* ------------------------------------------------------------
	 * Countdown
	 * ---------------------------------------------------------- */

	function seg(n, label) {
		return '<span class="yt_cd_seg"><b>' + n + '</b><small>' + esc(label) + '</small></span>';
	}

	function renderCountdown(node, big) {
		var now = new Date();
		var y = now.getFullYear();
		var m = now.getMonth();
		var d = now.getDate();
		var target, label;

		if (m === 11 && d === 25) {
			node.innerHTML = '<span class="yt_cd_done">' + esc(T.xmas || '') + '</span>';
			return;
		}
		if (m === 0 && d === 1) {
			node.innerHTML = '<span class="yt_cd_done">' + esc(T.newYear || '') + '</span>';
			return;
		}
		if (m === 11 && d > 25) {
			target = new Date(y + 1, 0, 1);
			label = T.untilNewYear;
		}
		else if (m === 0) {
			node.innerHTML = '<span class="yt_cd_done">' + esc(T.season || '') + '</span>';
			return;
		}
		else {
			target = new Date(y, 11, 25);
			label = T.untilXmas;
		}

		var diff = Math.max(0, Math.floor((target - now) / 1000));
		var days = Math.floor(diff / 86400);
		var hrs = Math.floor(diff % 86400 / 3600);
		var mins = Math.floor(diff % 3600 / 60);
		var secs = diff % 60;
		var html = seg(days, T.days || 'days') + seg(hrs, T.hours || 'hrs') + seg(mins, T.mins || 'mins');

		if (big)
			html += seg(secs < 10 ? '0' + secs : secs, T.secs || 'secs');

		node.innerHTML = html + '<span class="yt_cd_label">' + esc(label || '') + '</span>';
	}

	function startCountdowns() {
		var nodes = document.querySelectorAll('[data-yt-countdown]');
		if (!nodes.length)
			return;

		function tick() {
			for (var i = 0; i < nodes.length; i++)
				renderCountdown(nodes[i], nodes[i].getAttribute('data-yt-countdown') === 'big');
		}
		tick();
		setInterval(tick, 1000);
	}

	/* ------------------------------------------------------------
	 * Banner dismiss
	 * ---------------------------------------------------------- */

	function setupBanner() {
		var banner = document.getElementById('yt_banner');
		if (!banner || !banner.hasAttribute('data-yt-dismiss'))
			return;

		try {
			if (window.sessionStorage && sessionStorage.getItem('yuletide_banner') === '1') {
				banner.classList.add('yt_banner_hidden');
				return;
			}
		} catch (e) {}

		var btn = el('button', 'yt_banner_close', '&times;');
		btn.type = 'button';
		btn.title = T.dismiss || '';
		btn.setAttribute('aria-label', T.dismiss || 'Close');
		btn.addEventListener('click', function () {
			banner.classList.add('yt_banner_hidden');
			try { sessionStorage.setItem('yuletide_banner', '1'); } catch (e) {}
		});
		banner.appendChild(btn);
	}

	/* ------------------------------------------------------------
	 * Fairy lights
	 * ---------------------------------------------------------- */

	var lights = null;

	function buildLights() {
		if (!cfg.lights)
			return;

		if (!lights) {
			lights = el('div', 'yt_lights yt_lights_' + (cfg.lightsStyle || 'multi'));
			lights.setAttribute('aria-hidden', 'true');
			document.body.insertBefore(lights, document.body.firstChild);
		}

		var want = Math.ceil(document.documentElement.clientWidth / 46);
		while (lights.children.length < want) {
			var b = el('i');
			b.style.animationDelay = (Math.random() * 2.4).toFixed(2) + 's';
			lights.appendChild(b);
		}
		while (lights.children.length > want)
			lights.removeChild(lights.lastChild);
	}

	/* ------------------------------------------------------------
	 * Snow
	 * ---------------------------------------------------------- */

	var snow = { canvas: null, ctx: null, flakes: [], raf: 0, running: false, w: 0, h: 0, last: 0, phase: 0, dpr: 1 };

	function snowResize() {
		if (!snow.canvas)
			return;
		snow.dpr = Math.min(2, window.devicePixelRatio || 1);
		snow.w = window.innerWidth;
		snow.h = window.innerHeight;
		snow.canvas.width = Math.round(snow.w * snow.dpr);
		snow.canvas.height = Math.round(snow.h * snow.dpr);
		snow.ctx.setTransform(snow.dpr, 0, 0, snow.dpr, 0, 0);
	}

	function makeFlake(anywhere) {
		var style = cfg.snowStyle || 'soft';
		var glyph = style === 'flakes' || (style === 'mixed' && Math.random() < 0.3);
		var r = Math.random() * 2.4 + (glyph ? 1.6 : 0.9);
		return {
			x: Math.random() * snow.w,
			y: anywhere ? Math.random() * snow.h : -12 - Math.random() * 40,
			r: r,
			vy: (r * 0.28 + 0.35) * (reduce ? 0.45 : 1),
			sway: Math.random() * Math.PI * 2,
			swaySpeed: Math.random() * 0.018 + 0.006,
			o: Math.random() * 0.45 + 0.5,
			glyph: glyph,
			spin: Math.random() * Math.PI,
			spinSpeed: (Math.random() - 0.5) * 0.02
		};
	}

	function snowTick(t) {
		if (!snow.running)
			return;

		var dt = Math.min(48, t - snow.last) / 16.67;
		snow.last = t;
		snow.phase += 0.0016 * dt;

		var ctx = snow.ctx;
		var wind = cfg.wind ? Math.sin(snow.phase) * 0.7 + Math.sin(snow.phase * 2.7) * 0.25 : 0;

		ctx.clearRect(0, 0, snow.w, snow.h);

		for (var i = 0; i < snow.flakes.length; i++) {
			var f = snow.flakes[i];
			f.sway += f.swaySpeed * dt;
			f.y += f.vy * dt;
			f.x += (Math.sin(f.sway) * 0.45 + wind * (f.r / 2.5)) * dt;

			if (f.y > snow.h + 14) {
				snow.flakes[i] = f = makeFlake(false);
			}
			if (f.x > snow.w + 14)
				f.x = -12;
			else if (f.x < -14)
				f.x = snow.w + 12;

			if (f.glyph) {
				f.spin += f.spinSpeed * dt;
				ctx.save();
				ctx.translate(f.x, f.y);
				ctx.rotate(f.spin);
				ctx.globalAlpha = f.o;
				ctx.fillStyle = '#cfe6ff';
				ctx.strokeStyle = 'rgba(90, 130, 180, 0.55)';
				ctx.lineWidth = 0.6;
				ctx.font = Math.round(f.r * 5) + 'px sans-serif';
				ctx.textAlign = 'center';
				ctx.textBaseline = 'middle';
				ctx.strokeText('❄', 0, 0);
				ctx.fillText('❄', 0, 0);
				ctx.restore();
			}
			else {
				ctx.globalAlpha = f.o;
				ctx.beginPath();
				ctx.arc(f.x, f.y, f.r, 0, Math.PI * 2);
				ctx.fillStyle = '#ffffff';
				ctx.fill();
				ctx.lineWidth = 0.7;
				ctx.strokeStyle = 'rgba(120, 150, 190, 0.45)';
				ctx.stroke();
			}
		}
		ctx.globalAlpha = 1;
		snow.raf = requestAnimationFrame(snowTick);
	}

	function snowStart() {
		if (!cfg.snow || snow.running || effectsOff())
			return;

		if (!snow.canvas) {
			snow.canvas = el('canvas', 'yt_snow');
			snow.canvas.setAttribute('aria-hidden', 'true');
			document.body.appendChild(snow.canvas);
			snow.ctx = snow.canvas.getContext('2d');
			if (!snow.ctx)
				return;
		}

		snow.canvas.style.display = 'block';
		snowResize();

		var count = Math.round((cfg.density || 90) * Math.max(0.35, Math.min(1.6, snow.w / 1280)));
		if (reduce)
			count = Math.round(count / 4);

		snow.flakes = [];
		for (var i = 0; i < count; i++)
			snow.flakes.push(makeFlake(true));

		snow.running = true;
		snow.last = performance.now();
		snow.raf = requestAnimationFrame(snowTick);
	}

	function snowStop() {
		snow.running = false;
		cancelAnimationFrame(snow.raf);
		if (snow.canvas) {
			snow.ctx.clearRect(0, 0, snow.w, snow.h);
			snow.canvas.style.display = 'none';
		}
	}

	document.addEventListener('visibilitychange', function () {
		if (document.hidden)
			snowStop();
		else
			snowStart();
	});

	/* ------------------------------------------------------------
	 * Santa's sleigh
	 * ---------------------------------------------------------- */

	var sleighTimer = 0;
	var SLEIGH_SVG = '<svg viewBox="0 0 260 80" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">' +
		'<defs><g id="yt-deer">' +
			'<ellipse cx="0" cy="0" rx="17" ry="7.5" fill="#8a5a3b"/>' +
			'<path d="M-15 2l-6 13M-10 4l-2 14M10 4l5 13M14 2l9 11" stroke="#6b432b" stroke-width="2.6" stroke-linecap="round" fill="none"/>' +
			'<path d="M13 -4q6-10 12-13l5 2q-4 6-9 14z" fill="#8a5a3b"/>' +
			'<ellipse cx="29" cy="-15" rx="6.5" ry="4.2" fill="#8a5a3b"/>' +
			'<path d="M25 -19l-3-9m0 0l-4-3m4 3l2-5M29 -19l2-10m0 0l4-3m-4 3l-2-4" stroke="#5b3a24" stroke-width="1.6" stroke-linecap="round" fill="none"/>' +
			'<path d="M-17 -2q-6-3-6 3" stroke="#f3e7d7" stroke-width="3" stroke-linecap="round" fill="none"/>' +
		'</g></defs>' +
		'<path d="M50 40Q110 50 170 38" stroke="#c9a44a" stroke-width="1.4" fill="none"/>' +
		'<path d="M106 40Q140 46 170 40" stroke="#c9a44a" stroke-width="1.4" fill="none"/>' +
		'<use href="#yt-deer" x="40" y="42"/>' +
		'<use href="#yt-deer" x="96" y="40"/>' +
		'<circle cx="41" cy="25" r="2.8" fill="#ff2d3d"><animate attributeName="opacity" values="1;.4;1" dur="1s" repeatCount="indefinite"/></circle>' +
		'<path d="M178 61h58q14 0 16-12" stroke="#e8b64c" stroke-width="3.2" stroke-linecap="round" fill="none"/>' +
		'<path d="M190 52v9M226 52v9" stroke="#e8b64c" stroke-width="2.4"/>' +
		'<circle cx="214" cy="21" r="10" fill="#7a4a2a"/>' +
		'<path d="M207 17q7-6 14 0" stroke="#5e3820" stroke-width="2" fill="none"/>' +
		'<circle cx="196" cy="19" r="6" fill="#f2cba8"/>' +
		'<path d="M189 17q6-12 15-6l-2 4z" fill="#d32f2f"/>' +
		'<rect x="188" y="15" width="15" height="4" rx="2" fill="#fff"/>' +
		'<circle cx="205" cy="11" r="2.6" fill="#fff"/>' +
		'<path d="M191 21q5 9 10 0" fill="#fff"/>' +
		'<rect x="188" y="25" width="17" height="15" rx="4" fill="#d32f2f"/>' +
		'<path d="M174 34h56q12 0 16-14l6 1q-2 31-30 31h-40q-8 0-8-9z" fill="#c0182f"/>' +
		'<path d="M174 34h56q12 0 16-14" stroke="#e8b64c" stroke-width="2" fill="none"/>' +
		'</svg>';

	function flySleigh() {
		if (!cfg.sleigh || effectsOff() || reduce || document.hidden)
			return scheduleSleigh();

		var s = el('div', 'yt_sleigh' + (Math.random() < 0.5 ? ' yt_sleigh_rtl' : ''), SLEIGH_SVG);
		s.setAttribute('aria-hidden', 'true');
		s.style.top = (8 + Math.random() * 22).toFixed(1) + 'vh';
		s.addEventListener('animationend', function (e) {
			if (e.target === s && s.parentNode)
				s.parentNode.removeChild(s);
		});
		document.body.appendChild(s);
		scheduleSleigh();
	}

	function scheduleSleigh(first) {
		clearTimeout(sleighTimer);
		if (!cfg.sleigh)
			return;
		var base = (cfg.sleighInterval || 90) * 1000;
		var wait = first ? 6000 + Math.random() * 8000 : base * (0.7 + Math.random() * 0.6);
		sleighTimer = setTimeout(flySleigh, wait);
	}

	/* ------------------------------------------------------------
	 * Effects on/off toggle
	 * ---------------------------------------------------------- */

	function setupToggle() {
		if (!cfg.toggle || (!cfg.snow && !cfg.sleigh && !cfg.lights))
			return;

		var btn = el('button', 'yt_toggle', '❄');
		btn.type = 'button';

		function sync() {
			var off = effectsOff();
			btn.title = off ? T.toggleOn : T.toggleOff;
			btn.setAttribute('aria-label', btn.title);
			btn.setAttribute('aria-pressed', off ? 'false' : 'true');
		}

		btn.addEventListener('click', function () {
			var off = !effectsOff();
			root.classList.toggle('yt_effects_off', off);

			try { localStorage.setItem('yuletide_off', off ? '1' : '0'); } catch (e) {}

			if (cfg.member && typeof window.smf_setThemeOption === 'function')
				window.smf_setThemeOption('yuletide_effects_off', off ? 1 : 0, 1, cfg.sessId, cfg.sessVar, '');

			if (off) {
				snowStop();
				var sl = document.querySelectorAll('.yt_sleigh');
				for (var i = 0; i < sl.length; i++)
					sl[i].parentNode.removeChild(sl[i]);
			}
			else
				snowStart();

			sync();
		});

		sync();
		document.body.appendChild(btn);
	}

	/* ------------------------------------------------------------
	 * Toasts & sparkles
	 * ---------------------------------------------------------- */

	function toast(msg, isError) {
		var t = el('div', 'yt_toast' + (isError ? ' yt_toast_error' : ''));
		t.setAttribute('role', 'status');
		t.textContent = msg;
		document.body.appendChild(t);
		requestAnimationFrame(function () {
			t.classList.add('yt_toast_show');
		});
		setTimeout(function () {
			t.classList.remove('yt_toast_show');
			setTimeout(function () {
				if (t.parentNode)
					t.parentNode.removeChild(t);
			}, 400);
		}, 4200);
	}

	function sparkle(x, y) {
		if (reduce)
			return;
		var colours = ['#e63946', '#f2c14e', '#2ee6a6', '#4cc9f0', '#ffffff', '#ff7ad9'];
		for (var i = 0; i < 18; i++) {
			var s = el('span', 'yt_spark');
			var a = Math.random() * Math.PI * 2;
			var dist = 40 + Math.random() * 70;
			s.style.left = x + 'px';
			s.style.top = y + 'px';
			s.style.background = colours[i % colours.length];
			s.style.setProperty('--dx', (Math.cos(a) * dist).toFixed(0) + 'px');
			s.style.setProperty('--dy', (Math.sin(a) * dist).toFixed(0) + 'px');
			document.body.appendChild(s);
			setTimeout((function (n) {
				return function () {
					if (n.parentNode)
						n.parentNode.removeChild(n);
				};
			})(s), 1000);
		}
	}

	/* ------------------------------------------------------------
	 * Present hunt
	 * ---------------------------------------------------------- */

	function spawnPresent() {
		if (!cfg.present)
			return;

		setTimeout(function () {
			var p = el('button', 'yt_present');
			p.type = 'button';
			p.title = T.present || '';
			p.setAttribute('aria-label', T.present || 'Present');

			var vw = window.innerWidth;
			var vh = window.innerHeight;
			p.style.left = Math.round(vw * 0.05 + Math.random() * (vw * 0.88 - 54)) + 'px';
			p.style.top = Math.round(vh * 0.22 + Math.random() * (vh * 0.6 - 54)) + 'px';

			var busy = false;
			p.addEventListener('click', function () {
				if (busy)
					return;
				busy = true;

				var rect = p.getBoundingClientRect();
				var body = new URLSearchParams();
				body.append('token', cfg.present);
				body.append(cfg.sessVar, cfg.sessId);

				fetch(cfg.collectUrl, {
					method: 'POST',
					credentials: 'same-origin',
					headers: { 'X-Requested-With': 'XMLHttpRequest' },
					body: body
				}).then(function (r) {
					return r.json();
				}).then(function (data) {
					if (data && data.ok) {
						sparkle(rect.left + rect.width / 2, rect.top + rect.height / 2);
						p.classList.add('yt_present_pop');
						toast(data.message, false);
					}
					else {
						p.classList.add('yt_present_fade');
						toast(data && data.error ? data.error : (T.presentError || ''), true);
					}
				}).catch(function () {
					p.classList.add('yt_present_fade');
					toast(T.presentError || '', true);
				}).then(function () {
					cfg.present = null;
					setTimeout(function () {
						if (p.parentNode)
							p.parentNode.removeChild(p);
					}, 900);
				});
			});

			document.body.appendChild(p);

			// Presents don't hang around forever.
			setTimeout(function () {
				if (!busy && p.parentNode) {
					p.classList.add('yt_present_fade');
					setTimeout(function () {
						if (p.parentNode)
							p.parentNode.removeChild(p);
					}, 900);
				}
			}, 90000);
		}, 1500 + Math.random() * 7000);
	}

	/* ------------------------------------------------------------
	 * Advent calendar doors
	 * ---------------------------------------------------------- */

	var modal = null;

	function closeModal() {
		if (modal && modal.parentNode)
			modal.parentNode.removeChild(modal);
		modal = null;
		document.removeEventListener('keydown', escClose);
	}

	function escClose(e) {
		if (e.key === 'Escape')
			closeModal();
	}

	function openModal(day, title, html, returnFocus) {
		closeModal();
		modal = el('div', 'yt_modal');
		modal.setAttribute('role', 'dialog');
		modal.setAttribute('aria-modal', 'true');

		var box = el('div', 'yt_modal_box');
		var h = el('h3', '', '<span class="yt_modal_day">' + day + '</span>' + title);
		h.id = 'yt_modal_title';
		modal.setAttribute('aria-labelledby', 'yt_modal_title');

		var close = el('button', 'yt_modal_close', '&times;');
		close.type = 'button';
		close.setAttribute('aria-label', T.close || 'Close');
		close.addEventListener('click', function () {
			closeModal();
			if (returnFocus)
				returnFocus.focus();
		});

		box.appendChild(close);
		box.appendChild(h);
		box.appendChild(el('div', 'yt_modal_body', html));
		modal.appendChild(box);
		modal.addEventListener('click', function (e) {
			if (e.target === modal)
				closeModal();
		});

		document.body.appendChild(modal);
		document.addEventListener('keydown', escClose);
		close.focus();
	}

	function setupAdvent() {
		var cal = document.querySelector('[data-yt-advent]');
		if (!cal || !window.fetch)
			return;

		cal.addEventListener('click', function (e) {
			var door = e.target.closest ? e.target.closest('a[data-yt-door]') : null;
			if (!door)
				return;

			e.preventDefault();
			var day = door.getAttribute('data-yt-door');
			door.classList.add('yt_door_opening');

			fetch(door.href + ';json', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
				.then(function (r) {
					return r.json();
				})
				.then(function (data) {
					if (!data || !data.ok)
						throw new Error(data && data.error ? data.error : '');

					setTimeout(function () {
						door.classList.remove('yt_door_ready', 'yt_door_opening');
						door.classList.add('yt_door_opened');

						var back = door.querySelector('.yt_door_back');
						if (back && !back.textContent)
							back.innerHTML = '<span class="yt_door_title">' + data.title + '</span>';

						var r = door.getBoundingClientRect();
						sparkle(r.left + r.width / 2, r.top + r.height / 2);
						openModal(day, data.title, data.html, door);
					}, reduce ? 0 : 550);
				})
				.catch(function (err) {
					door.classList.remove('yt_door_opening');
					toast(err && err.message ? err.message : (T.doorError || ''), true);
				});
		});
	}

	/* ------------------------------------------------------------
	 * Go
	 * ---------------------------------------------------------- */

	function init() {
		startCountdowns();
		setupBanner();
		setupAdvent();

		if (!window.yuletide)
			return;

		buildLights();
		snowStart();
		scheduleSleigh(true);
		setupToggle();
		spawnPresent();

		var resizeTimer = 0;
		var lastW = window.innerWidth;
		window.addEventListener('resize', function () {
			clearTimeout(resizeTimer);
			resizeTimer = setTimeout(function () {
				snowResize();
				if (window.innerWidth !== lastW) {
					lastW = window.innerWidth;
					buildLights();
				}
			}, 200);
		});
	}

	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', init);
	else
		init();
})();
