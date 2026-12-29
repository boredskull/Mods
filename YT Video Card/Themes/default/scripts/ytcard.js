/**
 * YouTube Video Card for SMF 2.1
 *
 * Only loaded on pages that show a video or have an editor. The details of the
 * videos on the page normally arrive with it (ytcard_cfg.videos). Any that don't
 * are requested from the forum together, when the first of them comes into view.
 * Everything from YouTube is inserted as text, never as HTML.
 */
(function ()
{
	'use strict';

	var cfg = window.ytcard_cfg;
	if (!cfg || !cfg.url || !window.fetch)
		return;

	var txt = cfg.txt || {};
	var videos = cfg.videos || {};

	function t(key)
	{
		return Object.prototype.hasOwnProperty.call(txt, key) ? txt[key] : '';
	}

	function make(tag, className, text)
	{
		var node = document.createElement(tag);
		if (className)
			node.className = className;
		if (text !== undefined && text !== null)
			node.textContent = text;
		return node;
	}

	function number(n)
	{
		var v = Number(n);
		return isFinite(v) ? v.toLocaleString() : '';
	}

	function count(key, n)
	{
		return t(key).replace('%s', number(n));
	}

	function date(iso)
	{
		var d = new Date(iso);
		return isNaN(d.getTime()) ? '' : d.toLocaleDateString(undefined, {year: 'numeric', month: 'short', day: 'numeric'});
	}

	function link(href, text, className)
	{
		var a = make('a', className, text);
		a.href = href;
		a.target = '_blank';
		a.rel = 'nofollow noopener noreferrer ugc';
		return a;
	}

	// Plain text in, text nodes and anchors out.
	function linkify(parent, text)
	{
		var re = /https?:\/\/[^\s<>"']+/g;
		var last = 0;
		var m;

		while ((m = re.exec(text)) !== null)
		{
			var url = m[0];
			var trail = '';
			var punctuation = url.match(/[.,;:!?)\]]+$/);

			if (punctuation)
			{
				trail = punctuation[0];
				url = url.slice(0, url.length - trail.length);
			}

			if (m.index > last)
				parent.appendChild(document.createTextNode(text.slice(last, m.index)));

			if (url.length > 8)
				parent.appendChild(link(url, url));
			else
				parent.appendChild(document.createTextNode(url));

			if (trail)
				parent.appendChild(document.createTextNode(trail));

			last = m.index + m[0].length;
		}

		if (last < text.length)
			parent.appendChild(document.createTextNode(text.slice(last)));
	}

	function note(body, text)
	{
		body.appendChild(make('span', 'ytcard_note', text));
	}

	function renderComment(c)
	{
		var li = make('li', 'ytcard_comment');

		if (c.avatar && /^https:\/\//.test(c.avatar))
		{
			var img = make('img', 'ytcard_avatar');
			img.src = c.avatar;
			img.alt = '';
			img.width = 32;
			img.height = 32;
			img.loading = 'lazy';
			img.referrerPolicy = 'no-referrer';
			li.appendChild(img);
		}

		var main = make('div', 'ytcard_comment_main');
		var head = make('div', 'ytcard_comment_head');

		head.appendChild(c.author_url ? link(c.author_url, c.author, 'ytcard_author') : make('span', 'ytcard_author', c.author));

		var bits = [];
		if (c.published && date(c.published))
			bits.push(date(c.published));
		if (c.likes)
			bits.push(count('likes', c.likes));
		if (c.replies)
			bits.push(count('replies', c.replies));

		if (bits.length)
			head.appendChild(document.createTextNode(' · ' + bits.join(' · ')));

		main.appendChild(head);
		main.appendChild(make('div', 'ytcard_comment_text', c.text));
		li.appendChild(main);

		return li;
	}

	function render(card, d)
	{
		var body = card.querySelector('.ytcard_body');
		if (!body)
			return;

		var id = card.getAttribute('data-ytcard');
		// The original link, which includes the start time if there is one.
		var watch = card.getAttribute('data-ytcard-watch') || 'https://www.youtube.com/watch?v=' + encodeURIComponent(id);
		var v = d && d.video;

		body.textContent = '';

		// Nothing usable came back: keep a plain link to the video.
		if (!v)
		{
			body.appendChild(link(watch, t('watch_on_youtube'), 'ytcard_fallback bbc_link'));
			return;
		}

		body.appendChild(link(watch, v.title || t('watch_on_youtube'), 'ytcard_title'));

		var meta = make('div', 'ytcard_meta');
		var bits = [];

		if (v.channel)
			bits.push(v.channel_url ? link(v.channel_url, v.channel) : make('span', '', v.channel));
		if (v.published && date(v.published))
			bits.push(make('span', '', date(v.published)));
		if (typeof v.views === 'number')
			bits.push(make('span', '', count('views', v.views)));
		if (typeof v.likes === 'number')
			bits.push(make('span', '', count('likes', v.likes)));

		bits.forEach(function (bit, i)
		{
			if (i)
				meta.appendChild(document.createTextNode(' · '));
			meta.appendChild(bit);
		});

		if (bits.length)
			body.appendChild(meta);

		if (v.description)
		{
			var desc = make('div', 'ytcard_desc');
			var text = make('div', 'ytcard_desc_text ytcard_collapsed');
			var toggle = make('button', 'ytcard_toggle', t('show_more'));

			toggle.type = 'button';
			toggle.hidden = true;
			toggle.setAttribute('aria-expanded', 'false');
			linkify(text, v.description);

			toggle.addEventListener('click', function ()
			{
				var collapsed = text.classList.toggle('ytcard_collapsed');
				toggle.textContent = collapsed ? t('show_more') : t('show_less');
				toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
			});

			desc.appendChild(text);
			desc.appendChild(toggle);
			body.appendChild(desc);

			// Only offer "Show more" when something is actually cut off.
			if (!text.clientHeight || text.scrollHeight > text.clientHeight + 2)
				toggle.hidden = false;
		}

		// No API key configured: send people to YouTube for the rest.
		if (!d.has_api)
			body.appendChild(link(watch, t('more_on_youtube'), 'ytcard_more'));
		else if (cfg.comments !== 'off')
			commentsFor(card, body, watch, v.comment_count);
	}

	function commentsFor(card, body, watch, total)
	{
		if (total === 0)
		{
			note(body, t('no_comments'));
			return;
		}

		var section = make('div', 'ytcard_comments');
		var title = typeof total === 'number' ? ' (' + number(total) + ')' : '';
		body.appendChild(section);

		function show()
		{
			section.textContent = '';
			note(section, t('loading'));

			get('c', [card]).then(function (d)
			{
				section.textContent = '';

				if (!d || !d.ok || d.status !== 'ok')
				{
					var status = d && d.ok ? d.status : 'error';
					note(section, t(status === 'none' ? 'no_comments' : (status === 'disabled' ? 'comments_disabled' : 'comments_error')));
					return;
				}

				var list = make('ul', 'ytcard_comments_list');
				d.comments.forEach(function (c)
				{
					list.appendChild(renderComment(c));
				});
				section.appendChild(make('div', 'ytcard_comments_title', t('comments') + title));
				section.appendChild(list);
				section.appendChild(link(watch, t('all_comments'), 'ytcard_more'));
			});
		}

		if (cfg.comments === 'click')
		{
			var button = make('button', 'ytcard_toggle', t('show_comments') + title);
			button.type = 'button';
			button.addEventListener('click', show);
			section.appendChild(button);
		}
		else
			whenNear(section, show);
	}

	function get(what, cards)
	{
		var list = cards.map(function (card)
		{
			return card.getAttribute('data-ytcard') + '.' + card.getAttribute('data-sig');
		});

		return fetch(cfg.url + ';' + what + '=' + list.join(','), {credentials: 'same-origin', headers: {Accept: 'application/json'}})
			.then(function (response)
			{
				return response.json();
			})
			.catch(function ()
			{
				return null;
			});
	}

	// Cards still without details. YouTube charges the same for one video as for all
	// of them, so the first to come into view brings the others with it.
	var waiting = [];
	function load()
	{
		var cards = waiting;
		var unique = {};
		waiting = [];

		// The same video may be on the page more than once.
		cards.forEach(function (card)
		{
			unique[card.getAttribute('data-ytcard')] = card;
		});

		var ids = Object.keys(unique);
		for (var i = 0; i < ids.length; i += 10)
			fetchGroup(ids.slice(i, i + 10), unique, cards);
	}

	function fetchGroup(ids, unique, cards)
	{
		get('v', ids.map(function (id)
		{
			return unique[id];
		})).then(function (d)
		{
			var found = d && d.ok ? d.videos : {};
			ids.forEach(function (id)
			{
				if (found[id])
					videos[id] = found[id];
			});
			cards.forEach(function (card)
			{
				var id = card.getAttribute('data-ytcard');
				if (ids.indexOf(id) !== -1)
					render(card, videos[id]);
			});
		});
	}

	// Call back once, when something is about to be scrolled into view.
	function whenNear(node, callback)
	{
		if (!('IntersectionObserver' in window))
		{
			callback();
			return;
		}

		var observer = new IntersectionObserver(function (entries)
		{
			if (entries[entries.length - 1].isIntersecting)
			{
				observer.disconnect();
				callback();
			}
		}, {rootMargin: '400px 0px'});
		observer.observe(node);
	}

	// Swap the picture for the player. Ctrl-click and friends still open YouTube.
	document.addEventListener('click', function (e)
	{
		var play = e.target.closest ? e.target.closest('a.ytcard_play') : null;
		if (!play || e.button || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey)
			return;

		e.preventDefault();
		var frame = make('iframe');
		frame.title = play.getAttribute('aria-label');
		frame.referrerPolicy = 'strict-origin-when-cross-origin';
		frame.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
		frame.allowFullscreen = true;
		frame.src = play.getAttribute('data-embed') + '&autoplay=1&playsinline=1';
		play.parentNode.replaceChild(frame, play);
		frame.focus();
	});

	function scan()
	{
		var cards = document.querySelectorAll('.ytcard[data-ytcard]:not([data-ytcard-ready])');

		Array.prototype.forEach.call(cards, function (card)
		{
			var body = card.querySelector('.ytcard_body');

			card.setAttribute('data-ytcard-ready', '1');
			if (!body)
				return;

			var original = body.querySelector('a.ytcard_fallback');
			if (original)
				card.setAttribute('data-ytcard-watch', original.href);

			if (videos[card.getAttribute('data-ytcard')])
			{
				render(card, videos[card.getAttribute('data-ytcard')]);
				return;
			}

			body.textContent = '';
			note(body, t('loading'));
			waiting.push(card);
			whenNear(card, load);
		});
	}

	// Posts also arrive after page load (previews, quick edit, loaded pages).
	var timer = null;
	function schedule()
	{
		if (timer)
			return;

		timer = setTimeout(function ()
		{
			timer = null;
			scan();
		}, 250);
	}

	if ('MutationObserver' in window)
		new MutationObserver(schedule).observe(document.getElementById('content_section') || document.body, {childList: true, subtree: true});

	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', scan);
	else
		scan();
}());
