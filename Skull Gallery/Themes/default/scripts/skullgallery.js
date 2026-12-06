/*!
 * Skull Gallery for SMF 2.1
 * Uploader, lightbox, slideshow, area tagging and the small interactive bits.
 *
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
(function () {
	'use strict';

	var cfg = window.mg_config || {};
	if (typeof cfg === 'string') {
		try { cfg = JSON.parse(cfg); } catch (e) { cfg = {}; }
	}
	var T = cfg.txt || {};

	function $(sel, root) { return (root || document).querySelector(sel); }
	function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
	function el(tag, attrs, html) {
		var e = document.createElement(tag);
		if (attrs) Object.keys(attrs).forEach(function (k) {
			if (k === 'class') e.className = attrs[k];
			else if (k === 'text') e.textContent = attrs[k];
			else e.setAttribute(k, attrs[k]);
		});
		if (html !== undefined) e.innerHTML = html;
		return e;
	}
	function url(params) { return cfg.url + (params ? ';' + params : ''); }
	function decode(s) { var t = document.createElement('textarea'); t.innerHTML = s || ''; return t.value; }

	function post(sa, data, onProgress) {
		var fd = data instanceof FormData ? data : new FormData();
		if (!(data instanceof FormData) && data) Object.keys(data).forEach(function (k) { fd.append(k, data[k]); });
		fd.append(cfg.session_var, cfg.session_id);
		fd.append('xml', '1');

		return new Promise(function (resolve, reject) {
			var x = new XMLHttpRequest();
			x.open('POST', url('sa=' + sa + ';xml'));
			x.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
			if (onProgress && x.upload) x.upload.onprogress = function (e) { if (e.lengthComputable) onProgress(e.loaded / e.total); };
			x.onload = function () {
				var r = null;
				try { r = JSON.parse(x.responseText); } catch (e) { /* not JSON */ }
				if (r && r.ok) resolve(r);
				else reject(r && r.error ? r : { error: x.status === 413 ? T.too_big : T.error });
			};
			x.onerror = function () { reject({ error: T.error }); };
			x.send(fd);
		});
	}

	function getJSON(u) {
		return fetch(u + (u.indexOf('?') > -1 ? ';' : '?') + 'xml', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function (r) { return r.json(); });
	}

	/* ------------------------------------------------------------------
	 * Confirmations
	 * ---------------------------------------------------------------- */

	document.addEventListener('click', function (e) {
		var a = e.target.closest('a[data-confirm], button[data-confirm]');
		if (a && !confirm(a.getAttribute('data-confirm'))) e.preventDefault();
	});
	document.addEventListener('submit', function (e) {
		var f = e.target;
		if (f.hasAttribute('data-confirm') && !confirm(f.getAttribute('data-confirm'))) e.preventDefault();
	});

	/* ------------------------------------------------------------------
	 * NSFW
	 * ---------------------------------------------------------------- */

	if (!cfg.nsfw_blur) document.documentElement.classList.add('mg_no_blur');

	document.addEventListener('click', function (e) {
		var item = e.target.closest('.mg_nsfw:not(.mg_revealed)');
		if (!item || !cfg.nsfw_blur || e.target.closest('.mg_select')) return;
		e.preventDefault();
		e.stopPropagation();
		item.classList.add('mg_revealed');
	}, true);

	/* ------------------------------------------------------------------
	 * Load more
	 * ---------------------------------------------------------------- */

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mg-more]');
		if (!b) return;
		e.preventDefault();
		var grid = b.parentNode.previousElementSibling;
		b.disabled = true;
		b.textContent = T.loading;
		getJSON(b.getAttribute('data-mg-more')).then(function (r) {
			if (!r.ok) throw r;
			grid.insertAdjacentHTML('beforeend', r.html);
			if (r.next) {
				b.setAttribute('data-mg-more', r.next);
				b.disabled = false;
				b.textContent = b.getAttribute('data-label') || b.dataset.label || 'More';
			} else b.parentNode.remove();
		}).catch(function () { b.textContent = T.error; });
	});
	$$('[data-mg-more]').forEach(function (b) { b.setAttribute('data-label', b.textContent); });

	/* ------------------------------------------------------------------
	 * Lightbox and slideshow
	 * ---------------------------------------------------------------- */

	var LB = null;

	function buildLightbox() {
		if (LB) return LB;
		var box = el('div', { 'class': 'mg_lb', role: 'dialog', 'aria-modal': 'true', 'aria-label': 'Media viewer', hidden: '' });
		box.innerHTML =
			'<div class="mg_lb_bar">' +
				'<span class="mg_lb_count"></span>' +
				'<span class="mg_lb_title"></span>' +
				'<span class="mg_lb_btns">' +
					'<button type="button" data-lb="play" title="' + T.play + '">&#9654;</button>' +
					'<button type="button" data-lb="fs" title="' + T.fullscreen + '">&#x26F6;</button>' +
					'<a data-lb="open" title="' + T.open + '">&#8599;</a>' +
					'<button type="button" data-lb="close" title="' + T.close + '">&times;</button>' +
				'</span>' +
			'</div>' +
			'<div class="mg_lb_stage"></div>' +
			'<button type="button" class="mg_lb_nav mg_lb_prev" data-lb="prev" title="' + T.prev + '">&#8249;</button>' +
			'<button type="button" class="mg_lb_nav mg_lb_next" data-lb="next" title="' + T.next + '">&#8250;</button>' +
			'<div class="mg_lb_progress"><span></span></div>';
		document.body.appendChild(box);

		LB = { box: box, stage: $('.mg_lb_stage', box), items: [], i: 0, timer: null, playing: false, lastFocus: null };

		box.addEventListener('click', function (e) {
			var b = e.target.closest('[data-lb]');
			if (!b) {
				if (e.target === LB.stage) closeLB();
				return;
			}
			var a = b.getAttribute('data-lb');
			if (a === 'close') closeLB();
			else if (a === 'prev') go(-1, true);
			else if (a === 'next') go(1, true);
			else if (a === 'play') togglePlay();
			else if (a === 'fs') {
				if (document.fullscreenElement) document.exitFullscreen();
				else if (box.requestFullscreen) box.requestFullscreen();
			}
		});

		var sx = null;
		box.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; }, { passive: true });
		box.addEventListener('touchend', function (e) {
			if (sx === null) return;
			var dx = e.changedTouches[0].clientX - sx;
			if (Math.abs(dx) > 50) go(dx < 0 ? 1 : -1, true);
			sx = null;
		});

		document.addEventListener('keydown', function (e) {
			if (box.hidden) return;
			if (e.key === 'Escape') closeLB();
			else if (e.key === 'ArrowLeft') go(-1, true);
			else if (e.key === 'ArrowRight') go(1, true);
			else if (e.key === ' ' && e.target.tagName !== 'VIDEO') { e.preventDefault(); togglePlay(); }
		});

		return LB;
	}

	function render() {
		var it = LB.items[LB.i];
		if (!it) return;
		LB.stage.innerHTML = '';
		var node;
		if (it.type === 'video' && it.src) {
			node = el('video', { controls: '', playsinline: '', src: it.src });
			if (it.poster) node.setAttribute('poster', it.poster);
			if (LB.playing) { node.autoplay = true; node.addEventListener('ended', function () { go(1); }); }
		} else if (it.type === 'audio' && it.src) {
			node = el('audio', { controls: '', src: it.src });
		} else if (it.type === 'embed') {
			node = el('a', { href: it.href, 'class': 'mg_lb_embed' });
			node.appendChild(el('img', { src: it.poster || it.src, alt: '' }));
			node.appendChild(el('span', { 'class': 'mg_play' }));
		} else {
			node = el('img', { src: it.src || it.poster, alt: it.title || '' });
		}
		if (it.nsfw && cfg.nsfw_blur) {
			var wrap = el('div', { 'class': 'mg_nsfw' });
			wrap.appendChild(node);
			node = wrap;
		}
		LB.stage.appendChild(node);
		$('.mg_lb_title', LB.box).textContent = it.title || '';
		$('.mg_lb_count', LB.box).textContent = (LB.i + 1) + ' ' + T.of + ' ' + LB.items.length;
		var open = $('[data-lb="open"]', LB.box);
		open.href = it.href || '#';
		open.hidden = !it.href;
		$('.mg_lb_prev', LB.box).hidden = $('.mg_lb_next', LB.box).hidden = LB.items.length < 2;

		// Preload neighbours.
		[1, -1].forEach(function (d) {
			var n = LB.items[(LB.i + d + LB.items.length) % LB.items.length];
			if (n && n.type === 'image' && n.src) (new Image()).src = n.src;
		});
		restartProgress();
	}

	function go(d, manual) {
		if (!LB.items.length) return;
		LB.i = (LB.i + d + LB.items.length) % LB.items.length;
		render();
		if (manual && LB.playing) schedule();
	}

	function schedule() {
		clearTimeout(LB.timer);
		if (!LB.playing) return;
		var it = LB.items[LB.i];
		if (it && it.type === 'video') return; // advances when the video ends
		LB.timer = setTimeout(function () { go(1); schedule(); }, (cfg.interval || 5) * 1000);
	}

	function restartProgress() {
		var bar = $('.mg_lb_progress span', LB.box);
		bar.style.transition = 'none';
		bar.style.width = '0';
		if (!LB.playing) return;
		void bar.offsetWidth;
		bar.style.transition = 'width ' + (cfg.interval || 5) + 's linear';
		bar.style.width = '100%';
	}

	function togglePlay() {
		LB.playing = !LB.playing;
		var b = $('[data-lb="play"]', LB.box);
		b.innerHTML = LB.playing ? '&#10074;&#10074;' : '&#9654;';
		b.title = LB.playing ? T.pause : T.play;
		LB.box.classList.toggle('mg_lb_playing', LB.playing);
		render();
		schedule();
	}

	function openLB(items, index, play) {
		buildLightbox();
		LB.items = items;
		LB.i = index || 0;
		LB.lastFocus = document.activeElement;
		LB.box.hidden = false;
		document.documentElement.classList.add('mg_lb_open');
		LB.playing = !play;
		togglePlay(); // sets playing = play and renders
		$('[data-lb="close"]', LB.box).focus();
	}

	function closeLB() {
		if (!LB) return;
		LB.playing = false;
		clearTimeout(LB.timer);
		LB.box.hidden = true;
		LB.stage.innerHTML = '';
		document.documentElement.classList.remove('mg_lb_open');
		if (document.fullscreenElement) document.exitFullscreen();
		if (LB.lastFocus) LB.lastFocus.focus();
	}

	function gridItems(grid) {
		return $$('[data-mg-item]', grid).map(function (f) {
			var type = f.getAttribute('data-type');
			return {
				id: f.getAttribute('data-id'),
				type: type,
				title: f.getAttribute('data-title'),
				href: f.getAttribute('data-href'),
				src: type === 'image' ? f.getAttribute('data-medium') : (f.getAttribute('data-src') || f.getAttribute('data-medium')),
				poster: f.getAttribute('data-medium'),
				nsfw: f.classList.contains('mg_nsfw') && !f.classList.contains('mg_revealed')
			};
		});
	}

	document.addEventListener('click', function (e) {
		var thumb = e.target.closest('[data-mg-grid] .mg_thumb');
		if (!thumb || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;
		var fig = thumb.closest('[data-mg-item]');
		var grid = fig.closest('[data-mg-grid]');
		if (grid.classList.contains('mg_selectable') && e.target.closest('.mg_select')) return;
		e.preventDefault();
		var items = gridItems(grid);
		openLB(items, $$('[data-mg-item]', grid).indexOf(fig), false);
	});

	document.addEventListener('click', function (e) {
		var img = e.target.closest('[data-mg-open-lightbox]');
		if (!img || document.querySelector('.mg_tagging')) return;
		var full = img.getAttribute('data-full') || img.src;
		openLB([{ type: 'image', src: full, title: img.alt, href: '' }], 0, false);
	});

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mg-slideshow]');
		if (!b) return;
		b.disabled = true;
		getJSON(b.getAttribute('data-mg-slideshow')).then(function (r) {
			b.disabled = false;
			if (!r.ok || !r.items.length) return;
			openLB(r.items.map(function (i) { return { id: i.id, type: i.type, title: decode(i.title), href: i.href, src: i.src, poster: i.poster, nsfw: i.nsfw }; }), 0, true);
		}).catch(function () { b.disabled = false; });
	});

	/* ------------------------------------------------------------------
	 * Hero carousel
	 * ---------------------------------------------------------------- */

	$$('[data-mg-hero]').forEach(function (hero) {
		var slides = $$('.mg_hero_slide', hero), dots = $$('.mg_hero_dots button', hero), i = 0, t;
		if (slides.length < 2) return;
		function show(n) {
			slides[i].classList.remove('active'); dots[i].classList.remove('active');
			i = (n + slides.length) % slides.length;
			slides[i].classList.add('active'); dots[i].classList.add('active');
		}
		function auto() { clearInterval(t); t = setInterval(function () { show(i + 1); }, 6000); }
		dots.forEach(function (d, n) { d.addEventListener('click', function () { show(n); auto(); }); });
		hero.addEventListener('mouseenter', function () { clearInterval(t); });
		hero.addEventListener('mouseleave', auto);
		auto();
	});

	/* ------------------------------------------------------------------
	 * Follow, favourite, like, rating, collections, copy
	 * ---------------------------------------------------------------- */

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mg-follow]');
		if (!b) return;
		b.disabled = true;
		post('follow', { type: b.getAttribute('data-mg-follow'), target: b.getAttribute('data-target') }).then(function (r) {
			b.disabled = false;
			b.textContent = r.following ? b.getAttribute('data-on') : b.getAttribute('data-off');
			b.classList.toggle('active', r.following);
		}).catch(function (r) { b.disabled = false; alert(r.error); });
	});

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mg-fav]');
		if (!b) return;
		b.disabled = true;
		post('favorite', { id: b.getAttribute('data-mg-fav') }).then(function (r) {
			b.disabled = false;
			b.classList.toggle('on', r.favorite);
			$('[data-count]', b).textContent = r.count;
		}).catch(function (r) { b.disabled = false; alert(r.error); });
	});

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mg-like]');
		if (!b || b.disabled) return;
		b.disabled = true;
		var id = b.getAttribute('data-mg-like');
		fetch(b.getAttribute('data-like-url'), { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } })
			.then(function () { return getJSON(url('sa=likeinfo;id=' + id)); })
			.then(function (r) {
				b.disabled = false;
				if (!r.ok) return;
				b.classList.toggle('on', r.liked);
				$('[data-count]', b).textContent = r.count;
			}).catch(function () { b.disabled = false; });
	});

	$$('[data-mg-rate]').forEach(function (box) {
		if (!box.hasAttribute('data-can-rate')) return;
		var stars = $$('[data-star]', box), wrap = $('.mg_stars', box);
		function mark(n) { stars.forEach(function (s) { s.classList.toggle('hover', +s.getAttribute('data-star') <= n); }); }
		var mine = +box.getAttribute('data-mine');
		if (mine) wrap.classList.add('mine'), mark(mine);
		stars.forEach(function (s) {
			s.addEventListener('mouseenter', function () { mark(+s.getAttribute('data-star')); });
			s.addEventListener('click', function () {
				var n = +s.getAttribute('data-star');
				if (n === mine) n = 0; // clicking your rating again removes it
				post('rate', { id: box.getAttribute('data-mg-rate'), rating: n }).then(function (r) {
					mine = r.mine;
					wrap.style.setProperty('--v', r.average);
					wrap.classList.toggle('mine', !!mine);
					mark(mine);
					$('[data-rating-text]', box).textContent = r.count ? r.average + ' / 5 (' + r.count + ')' : '';
				}).catch(function (r) { alert(r.error); });
			});
		});
		wrap.addEventListener('mouseleave', function () { mark(mine); });
	});

	$$('[data-mg-collect]').forEach(function (box) {
		var id = box.getAttribute('data-mg-collect');
		box.addEventListener('change', function (e) {
			var cb = e.target;
			if (cb.type !== 'checkbox') return;
			cb.disabled = true;
			post('collectionadd', { id: id, collection: cb.value }).then(function (r) { cb.disabled = false; cb.checked = r.added; })
				.catch(function (r) { cb.disabled = false; cb.checked = !cb.checked; alert(r.error); });
		});
		var add = $('.mg_collect_new button', box), input = $('.mg_collect_new input', box);
		if (add) add.addEventListener('click', function () {
			if (!input.value.trim()) return;
			post('collectionadd', { id: id, collection: 0, new_title: input.value.trim() }).then(function (r) {
				var label = el('label');
				var cb = el('input', { type: 'checkbox', value: r.collection });
				cb.checked = true;
				label.appendChild(cb);
				label.appendChild(document.createTextNode(' ' + decode(r.title)));
				box.insertBefore(label, $('.mg_collect_new', box));
				input.value = '';
			}).catch(function (r) { alert(r.error); });
		});
	});

	document.addEventListener('focusin', function (e) {
		if (e.target.matches && e.target.matches('[data-mg-copy]')) {
			e.target.select();
			if (navigator.clipboard) navigator.clipboard.writeText(e.target.value).catch(function () {});
		}
	});

	$$('[data-mg-reveal]').forEach(function (b) {
		b.addEventListener('click', function () { b.closest('.mg_nsfw').classList.add('mg_revealed'); b.remove(); });
	});

	// Keyboard navigation on the media page.
	if ($('[data-mg-view]')) {
		document.addEventListener('keydown', function (e) {
			if (LB && !LB.box.hidden) return;
			if (/INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName) || document.activeElement.isContentEditable) return;
			if (e.altKey || e.ctrlKey || e.metaKey) return;
			var a = $('[data-mg-key="' + e.key + '"]');
			if (a) location.href = a.href;
		});
	}

	/* ------------------------------------------------------------------
	 * Area tagging
	 * ---------------------------------------------------------------- */

	$$('[data-mg-photo][data-can-tag]').forEach(function (photo) {
		var btn = $('[data-mg-tag-mode]');
		var id = photo.closest('[data-mg-view]').getAttribute('data-mg-view');
		var active = false, start = null, box = null, form = null;

		if (btn) btn.addEventListener('click', function () {
			active = !active;
			photo.classList.toggle('mg_tagging', active);
			btn.classList.toggle('active', active);
			btn.textContent = active ? T.tag_mode : btn.getAttribute('data-label') || btn.textContent;
			if (!btn.getAttribute('data-label')) btn.setAttribute('data-label', btn.textContent);
		});
		if (btn) btn.setAttribute('data-label', btn.textContent);

		function pct(e) {
			var r = photo.getBoundingClientRect();
			var p = e.touches ? e.touches[0] : e;
			return { x: Math.max(0, Math.min(100, (p.clientX - r.left) / r.width * 100)), y: Math.max(0, Math.min(100, (p.clientY - r.top) / r.height * 100)) };
		}

		function down(e) {
			if (!active || form) return;
			e.preventDefault();
			start = pct(e);
			box = el('span', { 'class': 'mg_note mg_note_draft' });
			photo.appendChild(box);
		}
		function move(e) {
			if (!start) return;
			var p = pct(e);
			var x = Math.min(start.x, p.x), y = Math.min(start.y, p.y);
			box.style.left = x + '%'; box.style.top = y + '%';
			box.style.width = Math.abs(p.x - start.x) + '%'; box.style.height = Math.abs(p.y - start.y) + '%';
		}
		function up() {
			if (!start) return;
			start = null;
			var w = parseFloat(box.style.width) || 0, h = parseFloat(box.style.height) || 0;
			if (w < 2 || h < 2) {
				// A click: make a default-sized box around it.
				var x = parseFloat(box.style.left) || 0, y = parseFloat(box.style.top) || 0;
				box.style.width = '14%'; box.style.height = '18%';
				box.style.left = Math.max(0, Math.min(86, x - 7)) + '%';
				box.style.top = Math.max(0, Math.min(82, y - 9)) + '%';
			}
			askName();
		}
		function askName() {
			form = el('form', { 'class': 'mg_note_form' });
			form.innerHTML = '<input type="text" maxlength="80" placeholder="' + T.tag_prompt + '" required><button type="submit" class="button">OK</button><button type="button" class="button" data-cancel>&times;</button>';
			box.appendChild(form);
			var input = $('input', form);
			input.focus();
			form.addEventListener('mousedown', function (e) { e.stopPropagation(); });
			$('[data-cancel]', form).addEventListener('click', function () { box.remove(); box = form = null; });
			form.addEventListener('submit', function (e) {
				e.preventDefault();
				post('note', {
					id: id, name: input.value.trim(),
					x: parseFloat(box.style.left), y: parseFloat(box.style.top), w: parseFloat(box.style.width), h: parseFloat(box.style.height)
				}).then(function (r) {
					box.classList.remove('mg_note_draft');
					box.setAttribute('data-note', r.note.id);
					box.innerHTML = '<span class="mg_note_label"></span>';
					$('.mg_note_label', box).textContent = decode(r.note.label);
					box = form = null;
				}).catch(function (r) { alert(r.error); });
			});
		}

		photo.addEventListener('mousedown', down);
		photo.addEventListener('touchstart', down, { passive: false });
		document.addEventListener('mousemove', move);
		document.addEventListener('touchmove', move, { passive: true });
		document.addEventListener('mouseup', up);
		document.addEventListener('touchend', up);
	});

	document.addEventListener('click', function (e) {
		var b = e.target.closest('[data-mg-note-delete]');
		if (!b || !confirm(T.confirm)) return;
		var nid = b.getAttribute('data-mg-note-delete');
		post('notedelete', { note: nid }).then(function () {
			$$('[data-note="' + nid + '"]').forEach(function (n) { n.remove(); });
		}).catch(function (r) { alert(r.error); });
	});

	document.addEventListener('mouseover', function (e) {
		var ref = e.target.closest('.mg_note_ref');
		$$('.mg_note.hl').forEach(function (n) { n.classList.remove('hl'); });
		if (ref) $$('.mg_note[data-note="' + ref.getAttribute('data-note') + '"]').forEach(function (n) { n.classList.add('hl'); });
	});

	/* ------------------------------------------------------------------
	 * Batch tools and forms
	 * ---------------------------------------------------------------- */

	$$('[data-mg-select-all]').forEach(function (cb) {
		cb.addEventListener('change', function () {
			$$('input[name="items[]"][form="mg_batch_form"]').forEach(function (i) { i.checked = cb.checked; });
		});
	});
	$$('[data-mg-select-all-queue]').forEach(function (cb) {
		cb.addEventListener('change', function () {
			$$('input[name="media[]"], input[name="comments[]"]', cb.form).forEach(function (i) { i.checked = cb.checked; });
		});
	});
	$$('[data-mg-batch-do]').forEach(function (s) {
		var target = $('[data-mg-batch-target]', s.form);
		s.addEventListener('change', function () { target.hidden = s.value !== 'move'; });
		s.form.addEventListener('submit', function (e) {
			if (!s.value) { e.preventDefault(); return; }
			if (s.value === 'delete' && !confirm($('[data-confirm-delete]', s.form).getAttribute('data-confirm-delete'))) e.preventDefault();
		});
	});

	$$('[data-mg-privacy]').forEach(function (s) {
		var g = $('[data-mg-privacy-groups]'), p = $('[data-mg-privacy-password]');
		s.addEventListener('change', function () {
			if (g) g.hidden = s.value !== '4';
			if (p) p.hidden = s.value !== '5';
		});
	});

	// AI suggestions on the edit form.
	$$('[data-mg-ai-suggest]').forEach(function (b) {
		var f = b.form;
		b.addEventListener('click', function () {
			b.disabled = true;
			var old = b.innerHTML;
			b.textContent = T.loading;
			post('ai', { id: f.getAttribute('data-id'), title: $('[data-ai-title]', f).value, description: $('[data-ai-desc]', f).value, tags: $('[data-ai-tags]', f).value })
				.then(function (r) {
					if (r.title) $('[data-ai-title]', f).value = r.title;
					if (r.description) $('[data-ai-desc]', f).value = r.description;
					if (r.tags && r.tags.length) $('[data-ai-tags]', f).value = r.tags.join(', ');
				}).catch(function (r) { alert(r.error); })
				.then(function () { b.disabled = false; b.innerHTML = old; });
		});
	});

	/* ------------------------------------------------------------------
	 * Uploader
	 * ---------------------------------------------------------------- */

	var up = $('[data-mg-uploader]');
	if (up) initUploader(up);

	function initUploader(root) {
		var input = $('[data-mg-input]', root), drop = $('[data-mg-drop]', root), list = $('[data-mg-queue]', root);
		var foot = $('[data-mg-foot]', root), summary = $('[data-mg-summary]', root), startBtn = $('[data-mg-start]', root);
		var albumSel = $('[data-mg-album]', root), nsfwAll = $('[data-mg-nsfw]', root), tagsAll = $('[data-mg-tags-all]', root);
		var batch = root.getAttribute('data-batch'), ai = root.getAttribute('data-ai') === '1';
		var accept = (root.getAttribute('data-accept') || '').toLowerCase().split(',');
		var files = [], running = false;
		var startLabel = startBtn.textContent;

		var embedAlbum = $('[data-mg-embed-album]');
		albumSel.addEventListener('change', function () { if (embedAlbum) embedAlbum.value = albumSel.value; });

		drop.addEventListener('click', function () { input.click(); });
		drop.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); } });
		input.addEventListener('change', function () { add(input.files); input.value = ''; });
		['dragenter', 'dragover'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.add('over'); }); });
		['dragleave', 'drop'].forEach(function (t) { drop.addEventListener(t, function (e) { e.preventDefault(); drop.classList.remove('over'); }); });
		drop.addEventListener('drop', function (e) { add(e.dataTransfer.files); });
		document.addEventListener('paste', function (e) {
			if (!e.clipboardData || !e.clipboardData.files.length) return;
			add(e.clipboardData.files);
		});

		$('[data-mg-clear]', root).addEventListener('click', function () {
			if (running) return;
			files = [];
			list.innerHTML = '';
			refresh();
		});
		startBtn.addEventListener('click', start);

		function kind(f) {
			if (/^image\//.test(f.type)) return 'image';
			if (/^video\//.test(f.type)) return 'video';
			if (/^audio\//.test(f.type)) return 'audio';
			return '';
		}

		function add(list_) {
			Array.prototype.forEach.call(list_, function (f) {
				if (files.length >= (cfg.per_batch || 50)) return;
				var ext = '.' + (f.name.split('.').pop() || '').toLowerCase();
				var item = { file: f, kind: kind(f), state: 'ready' };
				if (accept.indexOf(ext) < 0 && !(ext === '.jpeg' && accept.indexOf('.jpg') > -1)) item.error = T.bad_type;
				else if (item.kind === 'image' && cfg.max_size && f.size > cfg.max_size) item.error = T.too_big;
				else if (item.kind !== 'image' && cfg.max_video && f.size > cfg.max_video) item.error = T.too_big;
				files.push(item);
				row(item);
			});
			refresh();
		}

		function row(item) {
			var li = el('li', { 'class': 'mg_q' + (item.error ? ' mg_q_error' : '') });
			var title = item.file.name.replace(/\.[^.]+$/, '').replace(/[_]+/g, ' ');
			if (/^(img|dsc|dscn|pxl|mvimg|vid|photo|image)?[\s_-]*\d[\d\s_-]*$/i.test(title)) title = '';
			li.innerHTML =
				'<span class="mg_q_thumb"></span>' +
				'<span class="mg_q_fields">' +
					'<input type="text" class="mg_q_title" maxlength="255">' +
					'<textarea class="mg_q_desc" rows="1"></textarea>' +
					(item.kind === 'image' ? '<input type="text" class="mg_q_alt" maxlength="255">' : '') +
					'<input type="text" class="mg_q_tags">' +
					'<span class="mg_q_status smalltext"></span>' +
					'<span class="mg_q_bar"><span></span></span>' +
				'</span>' +
				'<span class="mg_q_tools">' +
					(ai && item.kind ? '<button type="button" class="button mg_small" data-q-ai>&#10024;</button>' : '') +
					'<button type="button" class="mg_x" data-q-remove title="' + T.remove + '">&times;</button>' +
				'</span>';
			item.li = li;
			$('.mg_q_title', li).value = title;
			$('.mg_q_title', li).placeholder = item.file.name;
			var alt = $('.mg_q_alt', li);
			if (alt) {
				alt.placeholder = T.alt;
				alt.setAttribute('aria-label', T.alt);
			}
			$('.mg_q_desc', li).placeholder = (T.desc || '');
			$('.mg_q_tags', li).placeholder = (T.tags || '');
			$('.mg_q_status', li).textContent = item.error || (Math.round(item.file.size / 1024) + ' KB');

			var thumb = $('.mg_q_thumb', li);
			if (item.kind === 'image' && !item.error) {
				var img = el('img', { alt: '' });
				img.src = URL.createObjectURL(item.file);
				img.onload = function () { URL.revokeObjectURL(img.src); };
				thumb.appendChild(img);
			} else if (item.kind === 'video' && !item.error) {
				thumb.classList.add('mg_q_video');
				videoInfo(item).then(function () {
					if (item.poster) {
						var i2 = el('img', { alt: '' });
						i2.src = URL.createObjectURL(item.poster);
						thumb.appendChild(i2);
					}
				});
			} else thumb.classList.add('mg_q_' + (item.kind || 'file'));

			$('[data-q-remove]', li).addEventListener('click', function () {
				if (running) return;
				files.splice(files.indexOf(item), 1);
				li.remove();
				refresh();
			});
			var aiBtn = $('[data-q-ai]', li);
			if (aiBtn) aiBtn.addEventListener('click', function () {
				aiBtn.disabled = true;
				post('ai', { filename: item.file.name, album: albumSel.value, type: item.kind, title: $('.mg_q_title', li).value, description: $('.mg_q_desc', li).value, tags: $('.mg_q_tags', li).value })
					.then(function (r) {
						if (r.title) $('.mg_q_title', li).value = r.title;
						if (r.description) $('.mg_q_desc', li).value = r.description;
						if (r.tags && r.tags.length) $('.mg_q_tags', li).value = r.tags.join(', ');
					}).catch(function (r) { alert(r.error); })
					.then(function () { aiBtn.disabled = false; });
			});
			list.appendChild(li);
		}

		// Read a video's size and duration, and grab a frame as its poster.
		function videoInfo(item) {
			return new Promise(function (resolve) {
				var v = document.createElement('video');
				var src = URL.createObjectURL(item.file);
				var done = function () { URL.revokeObjectURL(src); resolve(); };
				v.preload = 'metadata';
				v.muted = true;
				v.playsInline = true;
				v.src = src;
				v.onerror = done;
				v.onloadedmetadata = function () {
					item.width = v.videoWidth; item.height = v.videoHeight; item.duration = v.duration;
					v.currentTime = Math.min(1, (v.duration || 2) / 4);
				};
				v.onseeked = function () {
					try {
						var c = document.createElement('canvas');
						var scale = Math.min(1, 1600 / Math.max(v.videoWidth, v.videoHeight));
						c.width = Math.round(v.videoWidth * scale); c.height = Math.round(v.videoHeight * scale);
						c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
						c.toBlob(function (b) { item.poster = b; done(); }, 'image/jpeg', 0.85);
					} catch (e) { done(); }
				};
				setTimeout(done, 8000);
			});
		}

		function refresh() {
			var ok = files.filter(canSend).length;
			startBtn.textContent = ok && !files.some(function (f) { return !f.error && f.state === 'ready'; }) ? T.retry : startLabel;
			albumSel.disabled = running;
			foot.hidden = files.length === 0;
			summary.textContent = ok + ' / ' + files.length;
			startBtn.disabled = ok === 0 || running;
		}

		function canSend(item) {
			return !item.error && (item.state === 'ready' || item.state === 'failed');
		}

		function start() {
			if (running) return;
			running = true;
			refresh();
			var queue = files.filter(canSend);
			var pending = queue.slice(), active = 0, uploaded = 0;

			function next() {
				if (!pending.length) {
					if (active === 0) finish(uploaded);
					return;
				}
				var item = pending.shift();
				active++;
				send(item).then(function () { uploaded++; }, function () {}).then(function () { active--; next(); });
			}
			next(); next(); next();
		}

		function send(item) {
			var li = item.li, bar = $('.mg_q_bar span', li), status = $('.mg_q_status', li);
			var fd = new FormData();
			fd.append('file', item.file, item.file.name);
			fd.append('album', albumSel.value);
			fd.append('batch', batch);
			fd.append('title', $('.mg_q_title', li).value);
			fd.append('description', $('.mg_q_desc', li).value);
			var alt = $('.mg_q_alt', li);
			if (alt) fd.append('alt', alt.value);
			var tags = [$('.mg_q_tags', li).value, tagsAll ? tagsAll.value : ''].filter(Boolean).join(',');
			fd.append('tags', tags);
			if (nsfwAll && nsfwAll.checked) fd.append('nsfw', '1');
			if (item.poster) fd.append('poster', item.poster, 'poster.jpg');
			if (item.width) { fd.append('width', item.width); fd.append('height', item.height); fd.append('duration', item.duration || 0); }

			item.state = 'uploading';
			li.classList.remove('mg_q_error');
			li.classList.add('mg_q_busy');
			bar.style.width = '0%';
			status.textContent = T.uploading;
			$$('input, textarea', li).forEach(function (i) { i.disabled = true; });

			return post('upload2', fd, function (p) { bar.style.width = Math.round(p * 100) + '%'; }).then(function (r) {
				item.state = 'done';
				li.classList.remove('mg_q_busy');
				li.classList.add('mg_q_done');
				bar.style.width = '100%';
				status.innerHTML = '<a href="' + r.href + '" target="_blank">' + T.done + '</a>' + (r.approved ? '' : ' &middot; ' + (T.pending || '')) + (r.duplicate ? ' &middot; <a href="' + r.duplicate + '" target="_blank">' + (T.dup || '') + '</a>' : '');
			}, function (r) {
				item.state = 'failed';
				$$('input, textarea', li).forEach(function (i) { i.disabled = false; });
				li.classList.remove('mg_q_busy');
				li.classList.add('mg_q_error');
				status.innerHTML = '';
				status.appendChild(document.createTextNode(T.failed + ': ' + (r.error || '')));
				if (r.duplicate) status.insertAdjacentHTML('beforeend', ' <a href="' + r.duplicate + '" target="_blank">&#8599;</a>');
				throw r;
			});
		}

		function finish(n) {
			if (!n) { running = false; refresh(); return; }
			post('finishbatch', { batch: batch }).then(function (r) {
				var box = el('div', { 'class': 'infobox mg_upload_done' });
				var previous = $('.mg_upload_done', root);
				if (previous) previous.remove();
				box.innerHTML = (files.some(function (f) { return f.state !== 'done'; }) ? T.partial : T.all_done) + ' <a class="button" href="' + r.redirect + '">' + T.view_uploads + '</a>';
				root.insertBefore(box, root.firstChild);
				box.scrollIntoView({ behavior: 'smooth', block: 'center' });
				// New batch id for anything added afterwards.
				batch = Math.random().toString(16).slice(2, 10) + Math.random().toString(16).slice(2, 10);
				batch = (batch + '0000000000000000').slice(0, 16);
				running = false;
				refresh();
			}).catch(function () { running = false; refresh(); });
		}
	}
})();
