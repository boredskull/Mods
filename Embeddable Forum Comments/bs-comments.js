/* Embeddable Forum Comments 1.2.0 - BoredSkull - ISC */
(function () {
  'use strict';
  var script = document.currentScript;
  if (!script || !script.src) return;
  var api = new URL('bs-comments-api.php', script.src);
  if (!document.querySelector('link[data-bsec-styles]')) {
    var css = document.createElement('link');
    css.rel = 'stylesheet';
    css.href = new URL('bs-comments.css', script.src).href;
    css.setAttribute('data-bsec-styles', '1');
    document.head.appendChild(css);
  }
  // Used until the forum answers with its own wording. A data-label-... attribute beats both.
  var defaults = {
    region: 'Forum comments', heading: 'Discussion', join: 'Join the discussion on the forum', more: 'Load more comments',
    empty: 'No replies yet. Join the discussion!', end: 'No more comments.', unavailable: 'Comments are unavailable right now.',
    mismatch: 'Comment embed URL must belong to this website.', count: '%d comments', count_one: '1 comment', view: 'View on the forum',
    loading: 'Loading comments...', retry: 'Try again', preparing: 'The discussion for this page is being set up. Please come back soon.',
    rest: 'Read the rest on the forum', closed: 'This discussion is closed.'
  };
  // The only HTML a comment can have. Everything is rebuilt from this list, whatever the forum sends.
  var allowed = {STRONG: 1, EM: 1, U: 1, S: 1, UL: 1, LI: 1, BLOCKQUOTE: 1, CITE: 1, PRE: 1, CODE: 1, SUB: 1, SUP: 1, A: 1};

  function el(tag, cls, text) {
    var e = document.createElement(tag);
    if (cls) e.className = cls;
    if (text !== undefined) e.textContent = text;
    return e;
  }
  function web(url) {
    try { var u = new URL(url); return u.protocol === 'https:' || u.protocol === 'http:' ? u.href : ''; } catch (e) { return ''; }
  }
  function rebuild(from, to) {
    Array.prototype.forEach.call(from.childNodes, function (n) {
      if (n.nodeType === 3) { to.appendChild(document.createTextNode(n.nodeValue)); return; }
      if (n.nodeType !== 1 || /^(SCRIPT|STYLE|TEMPLATE)$/.test(n.tagName)) return;
      if (!allowed[n.tagName]) { rebuild(n, to); return; }
      var e = document.createElement(n.tagName);
      if (n.tagName === 'A') {
        var href = web(n.getAttribute('href') || '');
        if (!href) { rebuild(n, to); return; }
        e.href = href; e.target = '_blank'; e.rel = 'nofollow ugc noopener noreferrer';
      }
      rebuild(n, e);
      to.appendChild(e);
    });
  }
  function get(params) {
    var u = new URL(api.href);
    params.forEach(function (p) { u.searchParams.append(p[0], p[1]); });
    return fetch(u.href, {credentials: 'omit', mode: 'cors', cache: 'no-store'});
  }
  /* The address of this page: what data-page-url says, or else the page's own canonical address. */
  function address(host) {
    var set = host.getAttribute('data-page-url'), here = new URL(location.href), u;
    here.hash = '';
    if (set) {
      u = new URL(set, location.href);
      if (u.origin !== location.origin || u.username || u.password) throw new Error('origin');
      u.hash = '';
      return [u.href, ''];
    }
    var link = document.querySelector('link[rel="canonical"][href]');
    if (link) {
      try { u = new URL(link.getAttribute('href'), location.href); u.hash = ''; if (u.origin === location.origin && u.href !== here.href) return [u.href, here.href]; } catch (e) {}
    }
    return [here.href, ''];
  }

  function setup(host) {
    if (host.getAttribute('data-bsec-loaded')) return;
    host.setAttribute('data-bsec-loaded', '1');
    var words = {};
    function label(key) {
      var own = host.getAttribute('data-label-' + key.replace('_', '-'));
      return own !== null ? own : (words[key] || defaults[key]);
    }
    var page;
    try { page = address(host); } catch (e) { host.textContent = label('mismatch'); return; }
    host.setAttribute('role', 'region');
    host.setAttribute('aria-label', label('region'));
    var title = el('h3', 'bsec-heading'), titleText = el('span', '', label('heading')), count = el('span', 'bsec-count');
    title.appendChild(titleText); title.appendChild(count); host.appendChild(title);
    var list = el('div', 'bsec-comment-list'); host.appendChild(list);
    var status = el('p', 'bsec-status'); status.setAttribute('role', 'status'); host.appendChild(status);
    var actions = el('div', 'bsec-actions'); host.appendChild(actions);
    var more = el('button', 'bsec-more', label('more')); more.type = 'button'; more.hidden = true; actions.appendChild(more);
    var join = el('a', 'bsec-join', label('join')); join.target = '_blank'; join.rel = 'noopener noreferrer'; join.hidden = true; actions.appendChild(join);
    var newest = host.getAttribute('data-order') === 'newest', limit = parseInt(host.getAttribute('data-limit'), 10) || 0;
    var after = 0, busy = false;

    function show(c) {
      var item = el('article', 'bsec-comment'), face = el('span', 'bsec-avatar', (Array.from ? Array.from(c.author || '?')[0] : (c.author || '?').charAt(0)).toUpperCase());
      face.setAttribute('aria-hidden', 'true');
      var src = web(c.avatar || '');
      if (src) {
        var img = el('img'); img.alt = ''; img.loading = 'lazy'; img.referrerPolicy = 'no-referrer';
        img.onload = function () { face.textContent = ''; face.appendChild(img); };
        img.src = src;
      }
      item.appendChild(face);
      var main = el('div', 'bsec-main'), head = el('p', 'bsec-by'), time = el('time', '', new Date(c.posted_at).toLocaleString([], {dateStyle: 'medium', timeStyle: 'short'}));
      time.dateTime = c.posted_at;
      head.appendChild(el('strong', '', c.author)); head.appendChild(document.createTextNode(' \u00b7 '));
      var url = web(c.url || ''), ours = url && new URL(url).origin === api.origin;
      function link(node) { var a = el('a'); a.href = url; a.target = '_blank'; a.rel = 'noopener noreferrer'; a.title = label('view'); a.appendChild(node); return a; }
      head.appendChild(ours ? link(time) : time);
      main.appendChild(head);
      var body = el('div', 'bsec-comment-body');
      if (typeof c.html === 'string') rebuild(new DOMParser().parseFromString('<body>' + c.html, 'text/html').body, body);
      else body.textContent = c.text;
      main.appendChild(body);
      if (c.cut && ours) { var p = el('p', 'bsec-rest'); p.appendChild(link(document.createTextNode(label('rest')))); main.appendChild(p); }
      item.appendChild(main);
      list.appendChild(item);
    }
    function wording(data) {
      if (data && data.labels) Object.keys(defaults).forEach(function (k) { if (typeof data.labels[k] === 'string' && data.labels[k]) words[k] = data.labels[k]; });
      host.setAttribute('aria-label', label('region'));
      titleText.textContent = label('heading'); join.textContent = label('join'); more.textContent = label('more');
    }
    function load() {
      if (busy) return;
      busy = true; more.disabled = true; status.textContent = label('loading');
      var ask = [['url', page[0]], ['after', String(after)], ['format', 'html']], gone = false;
      if (page[1]) ask.push(['alt', page[1]]);
      if (newest) ask.push(['order', 'newest']);
      if (limit) ask.push(['limit', String(limit)]);
      get(ask).then(function (res) {
        return res.json().then(function (data) { gone = res.status === 403 || res.status === 404; if (res.ok || gone) wording(data); if (!res.ok) throw data; return data; });
      }).then(function (data) {
        count.textContent = data.total ? ' (' + (data.total === 1 ? label('count_one') : label('count').replace('%d', data.total)) + ')' : '';
        var topic = web(data.topic_url || '');
        if (topic && new URL(topic).origin === api.origin) { join.href = topic; join.hidden = !!data.locked; }
        data.comments.forEach(show);
        status.textContent = data.locked ? label('closed') : (list.firstChild ? '' : label('empty'));
        after = data.next_after; more.hidden = !data.has_more;
      }).catch(function (data) {
        if (gone) {
          // The topic is private or gone, so what is on the page shouldn't stay either.
          list.textContent = ''; count.textContent = ''; join.hidden = true; more.hidden = true; after = 0;
          status.textContent = label(data && data.preparing ? 'preparing' : 'unavailable');
          return;
        }
        // Only a bad connection: keep what is there and offer another go.
        status.textContent = label('unavailable'); more.textContent = label('retry'); more.hidden = false;
      }).then(function () { busy = false; more.disabled = false; });
    }
    more.addEventListener('click', load);
    // Nothing is asked of the forum until somebody scrolls near the comments.
    if ('IntersectionObserver' in window && host.getAttribute('data-load') !== 'now') {
      status.textContent = label('loading');
      var watch = new IntersectionObserver(function (seen) { if (seen.some(function (s) { return s.isIntersecting; })) { watch.disconnect(); load(); } }, {rootMargin: '600px'});
      watch.observe(host);
    } else load();
  }

  /* <a href="/article" data-bsec-count></a> shows how many comments that page has. */
  function counts(root) {
    var found = {};
    Array.prototype.forEach.call(root.querySelectorAll('[data-bsec-count]:not([data-bsec-counted])'), function (e) {
      e.setAttribute('data-bsec-counted', '1');
      try {
        var u = new URL(e.getAttribute('data-bsec-count') || e.getAttribute('href') || location.href, location.href);
        u.hash = '';
        if (u.origin === location.origin) (found[u.href] = found[u.href] || []).push(e);
      } catch (x) {}
    });
    var pages = Object.keys(found);
    for (var i = 0; i < pages.length; i += 50) (function (some) {
      get(some.map(function (p) { return ['count[]', p]; })).then(function (r) { return r.json(); }).then(function (data) {
        some.forEach(function (p) {
          var n = (data.counts || {})[p] || 0;
          found[p].forEach(function (e) {
            var one = e.getAttribute('data-label-count-one') || defaults.count_one, many = e.getAttribute('data-label-count') || defaults.count;
            e.textContent = n === 1 ? one : many.replace('%d', n);
          });
        });
      }).catch(function () {});
    })(pages.slice(i, i + 50));
  }
  function scan(root) {
    root = root || document;
    Array.prototype.forEach.call(root.querySelectorAll('.bsec-comments'), setup);
    counts(root);
  }
  // Single-page sites can call BSECComments.load() after adding something new.
  window.BSECComments = {load: scan};
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { scan(document); });
  else scan(document);
}());
