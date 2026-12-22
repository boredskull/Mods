/* Who's Replying 2.1.0 - BoredSkull - ISC */
(function () {
    'use strict';
    var MINUTE = 60000, started = false;
    function init() {
        var c = window.BSWR_CONFIG;
        // Themes or caching plugins may print the config late: try again once the page has loaded.
        if (!c) { if (document.readyState !== 'complete') window.addEventListener('load', init, {once: true}); return; }
        if (started || !c.topic || !window.fetch || !window.URLSearchParams) return;
        started = true;
        var live = c.live ? makeLive(c) : null, reader = watchReader();

        // One request helper for presence and live. While polling, a presence heartbeat also
        // carries the live check, so a sharing member makes one request instead of two.
        function post(params, keepalive, again) {
            var body = new URLSearchParams();
            Object.keys(params).forEach(function (k) { body.set(k, params[k]); });
            if (live && params.t && params.state !== 'off' && live.piggyback()) live.addParams(body);
            if (reader.fresh()) body.set('here', '1');
            body.set(c.csrfName, c.csrfToken);
            return fetch(c.url, {method: 'POST', credentials: 'same-origin', body: body, keepalive: !!keepalive, headers: {'Accept': 'application/json'}})
                .then(function (r) {
                    return r.json().then(function (j) {
                        if (r.ok) return j;
                        // The session ran out while the page was open. Carry on with the new one.
                        if (j && j.csrf && !again) { c.csrfName = j.csrf[0]; c.csrfToken = j.csrf[1]; return post(params, keepalive, true); }
                        throw new Error('HTTP');
                    });
                })
                .then(function (j) { if (live && j && j.live) { var s = j.live; delete j.live; live.handle(s); } return j; });
        }
        if (c.presence) presence(c, c.presence, post, live, reader);
        if (live) live.start(post, reader);
    }

    /* Is anybody actually here? An open page that nobody has touched for a while asks less often, then stops. */
    function watchReader() {
        var last = Date.now(), told = 0, back = [];
        function touch() {
            var now = Date.now(), away = now - last;
            last = now;
            if (away > MINUTE) back.forEach(function (f) { f(away); });
        }
        ['pointermove', 'pointerdown', 'keydown', 'scroll', 'touchstart'].forEach(function (e) { document.addEventListener(e, touch, {passive: true, capture: true}); });
        return {
            touch: touch,
            idle: function () { return Date.now() - last; },
            fresh: function () { if (last > told) { told = Date.now(); return true; } return false; },
            onReturn: function (f) { back.push(f); }
        };
    }

    /* ------------------------------------------------------------------
     * Presence: who's viewing and who's replying
     * ---------------------------------------------------------------- */
    function presence(c, P, post, live, reader) {
        var T = P.texts;
        // Typing area: the full post form on the reply page, otherwise the topic's quick reply.
        var quick = c.editorPage
            ? document.getElementById('postmodify')
            : (document.getElementById('quickreply') || document.getElementById('quickreply_options') || document.getElementById('quickReply') || document.getElementById('quick_reply'));
        var anchor = quick || document.getElementById('forumposts') || document.getElementById('topic_container');
        if (!anchor || !anchor.parentNode || document.getElementById('bswr-presence')) return;
        var key = 'bswr:' + c.member + ':' + c.topic;
        var active = false, observing = false, typing = false, lastTyped = 0, lastFast = 0, timer = null, leaving = null, busy = false, pending = false, withdraw = false, registered = false, empty = true, errors = 0, ended = false, shown = '';
        // A per-tab choice for this topic ('1' or '0') overrides the member's "always share" preference.
        var stored = null;
        try { stored = sessionStorage.getItem(key); } catch (e) {}
        active = stored === '1' || (stored === null && P.always === 1);
        function remember() { try { sessionStorage.setItem(key, active ? '1' : '0'); } catch (e) {} }
        var box = document.createElement('section'); box.id = 'bswr-presence'; box.className = 'roundframe';
        var title = document.createElement('strong'); title.textContent = T.label; box.appendChild(title);
        var info = document.createElement('p'); info.id = 'bswr-users'; info.setAttribute('aria-live', 'polite'); box.appendChild(info);
        var controls = document.createElement('div'); controls.className = 'bswr-controls'; box.appendChild(controls);
        function button() { var b = document.createElement('button'); b.type = 'button'; b.className = 'button'; controls.appendChild(b); return b; }
        var toggle = button(), observe = button(), always = null;
        if (P.always !== -1) {
            var label = document.createElement('label'); label.className = 'bswr-always';
            always = document.createElement('input'); always.type = 'checkbox'; always.checked = P.always === 1;
            label.appendChild(always); label.appendChild(document.createTextNode(' ' + T.always)); controls.appendChild(label);
        }
        function say(text) { shown = ''; info.textContent = text; }
        function labels() { toggle.textContent = active ? T.optOut : T.optIn; toggle.setAttribute('aria-pressed', String(active)); observe.textContent = observing ? T.stopObserve : T.observe; observe.hidden = active; }
        labels(); say(T.idle); anchor.parentNode.insertBefore(box, anchor);

        function on() { return !ended && !document.hidden && (active || observing); }
        function cancel() { if (timer !== null) { clearTimeout(timer); timer = null; } }
        function schedule() {
            cancel();
            if (!on()) return;
            // Nobody has touched the page for half an hour: they aren't viewing it any more.
            if (reader.idle() > 30 * MINUTE) { say(T.idle); stop(); return; }
            // Keep sharing heartbeats comfortably inside the server's timeout, even at the longest interval.
            var delay = active ? Math.min(P.ttl * .6, P.poll * (empty || errors ? 2 : 1)) : (empty || errors ? 3 * MINUTE : 2 * MINUTE);
            timer = setTimeout(ping, delay);
        }
        function render(j) {
            // Only touch the page when something is different, so screen readers don't repeat it.
            var now = JSON.stringify([j.members, j.more]);
            if (now === shown) return;
            empty = true; info.textContent = '';
            ['replying', 'viewing'].forEach(function (kind) {
                var people = (j.members && j.members[kind]) || [];
                if (!people.length) return;
                empty = false;
                var line = document.createElement('span'); line.className = 'bswr-line bswr-' + kind;
                line.appendChild(document.createTextNode(T[kind] + ': '));
                people.forEach(function (p, i) {
                    if (i) line.appendChild(document.createTextNode(', '));
                    if (P.profileUrl && p.id) { var a = document.createElement('a'); a.href = P.profileUrl + encodeURIComponent(p.id); a.textContent = p.name; line.appendChild(a); }
                    else line.appendChild(document.createTextNode(p.name));
                });
                var more = j.more && j.more[kind] ? j.more[kind] : 0;
                if (more > 0) line.appendChild(document.createTextNode(' ' + T.more.replace('%d', String(more))));
                info.appendChild(line);
            });
            if (empty) info.textContent = T.none;
            shown = now;
        }
        function ping() {
            cancel(); if (busy) { pending = true; return; }
            if (withdraw) { withdraw = false; request('off'); return; }
            if (!on()) return;
            if (typing && Date.now() - lastTyped > 12000) typing = false;
            request(active ? (typing ? 'replying' : 'viewing') : 'read');
        }
        function request(state) {
            busy = true;
            // A request in flight may have created a row even if its response is lost.
            if (state === 'replying' || state === 'viewing') registered = true;
            post({t: String(c.topic), state: state}).then(function (j) {
                if (!j || !j.ok) throw new Error('response');
                errors = 0;
                if (state === 'off') { registered = false; return; }
                if (state !== 'read' && !j.sharing) { registered = false; active = false; remember(); labels(); say(T.idle); return; }
                if (on()) render(j);
            }).catch(function () { errors++; if (on()) say(T.unavailable); })
            .then(function () { busy = false; if (withdraw || pending) { pending = false; ping(); } else schedule(); });
        }
        function stop() { cancel(); typing = false; if (registered) { withdraw = true; ping(); } }
        toggle.addEventListener('click', function () { active = !active; observing = false; remember(); labels(); if (active) { withdraw = false; ping(); } else { say(T.idle); stop(); } });
        observe.addEventListener('click', function () { observing = !observing; labels(); if (observing) ping(); else { cancel(); say(T.idle); } });
        if (always) always.addEventListener('change', function () {
            var ticked = always.checked;
            post({always: ticked ? '1' : '0'}).then(function (j) { if (!j || !j.ok) throw new Error('response'); if (ticked && !active) { active = true; observing = false; remember(); labels(); ping(); } })
                .catch(function () { always.checked = !ticked; say(T.unavailable); });
        });
        if (quick) {
            // Start reporting "Replying" straight away (at most every 5 s) instead of at the next heartbeat.
            var typed = function () { reader.touch(); if (!active) return; var was = typing; typing = true; lastTyped = Date.now(); if (!was && Date.now() - lastFast > 5000) { lastFast = Date.now(); ping(); } };
            var stopTyping = function () { typing = false; };
            quick.addEventListener('input', typed, true);
            quick.addEventListener('focusout', function (e) { if (e.target && e.target.tagName === 'TEXTAREA') stopTyping(); }, true);
            // SCEditor builds its WYSIWYG iframe after page load, so bind iframes whenever they appear.
            var bindFrames = function () { Array.prototype.forEach.call(quick.querySelectorAll('iframe'), function (frame) {
                function bind() { try { var d = frame.contentDocument; if (d && !d.bswrBound) { d.bswrBound = true; d.addEventListener('input', typed); d.addEventListener('focusout', stopTyping); } } catch (e) {} }
                if (!frame.bswrLoadBound) { frame.bswrLoadBound = true; frame.addEventListener('load', bind); }
                bind();
            }); };
            bindFrames();
            if (window.MutationObserver) new MutationObserver(bindFrames).observe(quick, {childList: true, subtree: true});
            quick.addEventListener('focusin', bindFrames, true);
        }
        if (live) live.presenceActive = on;
        reader.onReturn(function (away) { if (away > 30 * MINUTE) ping(); });
        document.addEventListener('visibilitychange', function () {
            if (leaving !== null) { clearTimeout(leaving); leaving = null; }
            // Popping over to another tab for a moment isn't leaving.
            if (document.hidden) { cancel(); leaving = setTimeout(function () { leaving = null; if (!active && !observing) return; say(T.idle); stop(); }, 15000); }
            else if (registered && !withdraw && !busy) schedule();
            else { withdraw = false; ping(); }
        });
        window.addEventListener('pagehide', function () { ended = true; cancel(); if (registered) { post({t: String(c.topic), state: 'off'}, true).catch(function () {}); registered = false; } });
        window.addEventListener('pageshow', function (e) { if (e.persisted) { ended = false; ping(); } });
        if (active) ping();
    }

    /* ------------------------------------------------------------------
     * Live topics: new replies, likes, reactions, edits and deletions
     * ---------------------------------------------------------------- */
    function makeLive(c) {
        var L = c.live, T = L.texts;
        var container = document.getElementById('quickModForm') || document.getElementById('forumposts');
        if (!container) return null;
        var post = null, reader = null, timer = null, busy = false, errors = 0, ended = false, closed = false, asked = Date.now();
        var sigs = (L.posts && L.posts.sigs) || {}, hash = (L.posts && L.posts.h) || '';
        var stale = {}, pending = null, inserting = false, refreshing = false, locked = L.locked, pageTitle = document.title;
        var es = null, esData = false, esFailures = 0;
        var last = Math.max(L.last, maxShown());

        var bar = strip('bswr-live'), barText = document.createElement('span'), barAction = document.createElement('a');
        barAction.className = 'button bswr-live-action'; barAction.href = '#';
        bar.appendChild(barText); bar.appendChild(barAction);
        var note = strip('bswr-note'), noteText = document.createElement('span'); note.appendChild(noteText);

        function strip(id) {
            var s = document.createElement('div');
            s.id = id; s.className = 'roundframe bswr-live'; s.hidden = true;
            s.setAttribute('role', 'status'); s.setAttribute('aria-live', 'polite');
            return s;
        }
        function postEls(root) {
            return Array.prototype.filter.call((root || container).querySelectorAll('[id^="msg"]'), function (el) { return /^msg\d+$/.test(el.id); });
        }
        function idOf(el) { return parseInt(el.id.slice(3), 10); }
        function ids() { var all = postEls().map(idOf).sort(function (a, b) { return a - b; }); return all.slice(-100); }
        function maxShown() { return postEls().reduce(function (m, el) { return Math.max(m, idOf(el)); }, 0); }
        function place(s) {
            if (s.parentNode) return;
            var posts = postEls();
            if (L.newestFirst && posts.length) posts[0].parentNode.insertBefore(s, posts[0]);
            else container.appendChild(s);
        }
        function plural(n) { return (n === 1 ? T.one : T.many).replace('%d', String(n)); }
        function setTitle() { document.title = (pending ? '(' + pending.count + ') ' : '') + pageTitle; }
        function say(text) { place(note); noteText.textContent = text; note.hidden = !text; }

        function params() { var p = {live: '1', last: String(last), ids: ids().join(','), h: hash}; if (L.skipIgnored) p.skip = '1'; return p; }
        function addParams(body) { var p = params(); asked = Date.now(); Object.keys(p).forEach(function (k) { body.set(k, p[k]); }); }

        // Handle an answer, from a poll, a presence heartbeat or the stream.
        function handle(s) {
            if (!s || ended) return;
            errors = 0;
            if (s.closed) { closed = true; cancel(); closeStream(); pending = null; bar.hidden = true; setTitle(); say(T.closed); return; }
            if (s.locked !== undefined && s.locked !== locked) { locked = s.locked; say(locked ? T.locked : ''); }
            if (s.sigs) {
                var gone = (s.gone || []).concat(L.seesWaiting ? [] : s.waiting || []);
                Object.keys(s.sigs).forEach(function (id) {
                    if (sigs[id] === undefined) sigs[id] = s.sigs[id];
                    else if (sigs[id] !== s.sigs[id] && gone.indexOf(+id) < 0) stale[id] = s.sigs[id];
                    else delete stale[id];
                });
                hash = s.h;
                if (gone.length) removePosts(gone);
            }
            refreshPosts();
            if (s.count > 0 && s.latest > last) newReplies(s);
            else if (pending && !inserting && s.locked !== undefined) { pending = null; bar.hidden = true; setTitle(); }
        }

        function newReplies(s) {
            pending = s;
            setTitle();
            if (inserting) return;
            place(bar);
            bar.hidden = false;
            bar.classList.remove('bswr-live-error');
            barAction.href = L.topicUrl + 'msg' + s.first + '#msg' + s.first;
            if (!L.canInsert) {
                // Not on the page where they'd appear: offer to go there.
                barText.textContent = plural(s.count) + ' ' + T.elsewhere;
                barAction.textContent = T.go;
                barAction.onclick = null;
                return;
            }
            barText.textContent = plural(s.count);
            barAction.textContent = T.show;
            barAction.onclick = function (e) { e.preventDefault(); insertNew(); };
            // Adding them marks them as read, so not while nobody is looking.
            if (L.mode === 'auto' && !document.hidden) insertNew();
        }

        // Fetch some posts, drawn by the forum's own theme: "12,15" or "n15" for everything after 15.
        function fetchPosts(near, which) {
            return fetch(L.topicUrl + 'msg' + near + ';bswr=' + which, {credentials: 'same-origin', headers: {'Accept': 'text/html'}})
                .then(function (r) { if (!r.ok) throw new Error('HTTP'); return r.text(); })
                .then(function (html) { return postEls(new DOMParser().parseFromString(html, 'text/html')); });
        }
        function adopt(el) {
            var node = document.importNode(el, true);
            Array.prototype.forEach.call(node.querySelectorAll('a#new'), function (a) { a.parentNode.removeChild(a); });
            return node;
        }

        function insertNew() {
            if (!pending || inserting) return;
            inserting = true;
            var s = pending, before = maxShown(), had = document.activeElement === barAction;
            barText.textContent = T.loading;
            fetchPosts(s.first, 'n' + before).then(function (found) {
                found = found.filter(function (el) { return idOf(el) > before && !document.getElementById(el.id); })
                    .sort(function (a, b) { return idOf(a) - idOf(b); });
                if (!found.length) throw new Error('empty');
                var added = found.map(function (el) {
                    var node = adopt(el), posts = postEls();
                    node.classList.add('bswr-new');
                    if (!posts.length) container.insertBefore(node, bar);
                    else if (L.newestFirst) posts[0].parentNode.insertBefore(node, posts[0]);
                    else { var end = posts[posts.length - 1]; end.parentNode.insertBefore(node, end.nextSibling); }
                    return node;
                });
                var newest = added.reduce(function (m, el) { return Math.max(m, idOf(el)); }, before);
                // Quick reply warns about replies posted while typing; these ones have now been seen.
                Array.prototype.forEach.call(document.querySelectorAll('input[name="last_msg"]'), function (input) {
                    if (parseInt(input.value, 10) < newest) input.value = String(newest);
                });
                wire(added);
                setTimeout(function () { added.forEach(function (n) { n.classList.remove('bswr-new'); }); }, 4000);
                // Keyboard and screen reader users carry on from the first new post.
                if (had) { added[0].tabIndex = -1; added[0].focus({preventScroll: true}); }
                last = Math.max(last, newest);
                if (pending.latest > newest) {
                    // More than fitted on one page.
                    last = pending.latest;
                    barText.textContent = T.more;
                    barAction.textContent = T.go;
                    barAction.href = L.topicUrl + 'msg' + (newest + 1) + '#msg' + (newest + 1);
                    barAction.onclick = null;
                } else bar.hidden = true;
                pending = null;
                setTitle();
                restartStream();
            }).catch(function () {
                bar.classList.add('bswr-live-error');
                barText.textContent = T.failed;
                barAction.textContent = T.retry;
            }).then(function () { inserting = false; });
        }

        // A post somebody is working on is left alone, and tried again at the next check.
        function inUse(el) { return el.querySelector('textarea, #quick_edit_body_container, input[type="checkbox"]:checked') || el.contains(document.activeElement); }

        // Redraw only the posts that have changed.
        function refreshPosts() {
            if (refreshing || document.hidden) return;
            var list = Object.keys(stale).filter(function (id) {
                var el = document.getElementById('msg' + id);
                if (!el) { delete stale[id]; return false; }
                return !inUse(el);
            });
            if (!list.length) return;
            refreshing = true;
            var wanted = {}; list.forEach(function (id) { wanted[id] = stale[id]; });
            var progress = false;
            fetchPosts(list[0], list.join(',')).then(function (found) {
                var nodes = [];
                found.forEach(function (fresh) {
                    var id = String(idOf(fresh)), el = document.getElementById('msg' + id);
                    if (!el || !wanted[id] || inUse(el)) return;
                    var node = adopt(fresh);
                    el.parentNode.replaceChild(node, el);
                    sigs[id] = wanted[id];
                    if (stale[id] === wanted[id]) delete stale[id];
                    nodes.push(node);
                    progress = true;
                });
                wire(nodes);
            }).catch(function () {}).then(function () {
                refreshing = false;
                // Some of them may be on another page of the topic.
                if (progress) refreshPosts();
            });
        }

        function removePosts(list) {
            list.forEach(function (id) {
                delete sigs[id]; delete stale[id];
                var el = document.getElementById('msg' + id);
                if (!el || el.querySelector('textarea, #quick_edit_body_container')) return;
                el.classList.add('bswr-gone');
                setTimeout(function () { if (el.parentNode) el.parentNode.removeChild(el); restartStream(); }, 700);
            });
        }

        // Added posts need what SMF sets up when a page loads. Likes, "are you sure" and quick edit work by themselves.
        function wire(nodes) {
            if (!nodes.length) return;
            var $ = window.jQuery, newIds = nodes.map(idOf);
            nodes.forEach(function (n) {
                var all = function (sel, f) { Array.prototype.forEach.call(n.querySelectorAll(sel), f); };
                if ($ && $.fn.superfish) $(n).find('ul.quickbuttons').superfish({delay: 250, speed: 100, sensitivity: 8, interval: 50, timeout: 1});
                if ($ && $.fn.SMFtooltip) $(n).find('.preview').SMFtooltip();
                all('.smf_select_text', function (a) { a.addEventListener('click', function (e) {
                    e.preventDefault();
                    var on = a.getAttribute('data-actonelement');
                    if (window.smfSelectText) { if (on) window.smfSelectText(on, true); else window.smfSelectText(a); }
                }); });
                all('.bbc_code', function (code) {
                    var max = parseInt(getComputedStyle(code).maxHeight, 10), head = code.previousElementSibling, a = head && head.querySelector('.smf_expand_code');
                    if (!a) return;
                    if (max && code.scrollHeight > max) a.classList.remove('hidden');
                    a.addEventListener('click', function (e) {
                        e.preventDefault();
                        a.innerHTML = a.getAttribute(code.classList.toggle('expand_code') ? 'data-shrink-txt' : 'data-expand-txt');
                    });
                });
                all('.postarea .bbc_img.resized', function (img) { img.addEventListener('click', function () { img.classList.toggle('original_size'); }); });
                all('a.bbc_link img', function (img) { img.parentNode.style.border = '0'; });
            });
            // Posts by members the reader ignores stay folded, with SMF's own link to open them.
            var folded = newIds.filter(function (id) { return document.getElementById('msg_' + id + '_ignored_prompt'); });
            if (folded.length && window.ignore_toggles) window.ignore_toggles(folded, document.getElementById('msg_' + folded[0] + '_ignored_link').textContent);
            // The tick boxes moderators use to pick posts.
            var tickable = newIds.filter(function (id) { return document.getElementById('in_topic_mod_check_' + id); });
            if (tickable.length) ['oInTopicModeration', 'oInTopicModerationMobile'].forEach(function (name) {
                var m = window[name], old;
                if (!m || !m.init || !m.opt) return;
                old = m.opt.aMessageIds;
                try { m.opt.aMessageIds = tickable; m.init(); } catch (e) {}
                m.opt.aMessageIds = old.concat(tickable.filter(function (id) { return old.indexOf(String(id)) < 0; }).map(String));
            });
            // For other mods and themes that set something up on posts.
            try { document.dispatchEvent(new CustomEvent('bswr:posts', {detail: {nodes: nodes}})); } catch (e) {}
        }

        /* Delivery: the stream when it's enabled and working, otherwise polling. */
        function cancel() { if (timer !== null) { clearTimeout(timer); timer = null; } }
        function resting() { return ended || closed || (document.hidden && !L.background) || reader.idle() > 60 * MINUTE; }
        function wait() {
            var idle = reader.idle();
            var ms = L.poll * (idle < 5 * MINUTE ? 1 : idle < 15 * MINUTE ? 2 : 4) * Math.min(8, Math.pow(2, errors));
            // Background tabs: every two minutes at most.
            return Math.max(document.hidden ? 2 * MINUTE : 0, Math.min(ms, Math.max(L.poll, 5 * MINUTE)));
        }
        function schedule() {
            cancel();
            if (es || resting() || errors > 8) return;
            timer = setTimeout(sync, Math.max(500, asked + wait() - Date.now()));
        }
        function sync() {
            cancel();
            if (busy || es || resting()) return;
            // A heartbeat may have asked in the meantime.
            if (Date.now() - asked < wait() - 1000) { schedule(); return; }
            busy = true;
            post({t: String(c.topic), state: 'none'}).catch(function () { errors++; })
                .then(function () { busy = false; schedule(); });
        }
        function openStream() {
            if (!L.sse || es || !window.EventSource || esFailures > 2 || resting() || document.hidden || reader.idle() > 10 * MINUTE) return false;
            var p = params(), url = L.sse + ';t=' + c.topic;
            Object.keys(p).forEach(function (k) { if (k !== 'live') url += ';' + k + '=' + p[k]; });
            url += ';' + encodeURIComponent(c.csrfName) + '=' + encodeURIComponent(c.csrfToken);
            cancel();
            esData = false;
            es = new EventSource(url);
            es.addEventListener('live', function (e) {
                esData = true; esFailures = 0; asked = Date.now();
                // Each stream holds a PHP process, so let go when nobody is reading.
                if (reader.idle() > 10 * MINUTE) { closeStream(); schedule(); }
                try { handle(JSON.parse(e.data)); } catch (err) {}
            });
            es.onerror = function () {
                // Streams end by themselves after a while. Open the next one with what the page has now.
                // If nothing arrived, or the server refused, the host may be blocking it: poll instead after three tries.
                if (!esData) esFailures++;
                closeStream();
                if (esFailures > 2) schedule();
                else timer = setTimeout(function () { if (!openStream()) schedule(); }, 1000 * (1 + esFailures * 2));
            };
            return true;
        }
        function closeStream() { if (es) { es.close(); es = null; } }
        function restartStream() { if (es) { closeStream(); openStream(); } }
        // Somebody is back at the page: catch up, but not every time they switch tabs.
        function resume() {
            if (closed) return;
            errors = Math.min(errors, 2);
            if (pending && L.canInsert && L.mode === 'auto') insertNew();
            refreshPosts();
            if (!es && !openStream()) schedule();
        }

        var api = {
            presenceActive: null,
            piggyback: function () { return !es && !ended && !closed; },
            addParams: addParams,
            handle: function (s) { handle(s); if (!busy) schedule(); },
            start: function (poster, r) {
                post = poster; reader = r;
                if (!openStream()) schedule();
                reader.onReturn(function (away) { if (away > 5 * MINUTE) resume(); });
                document.addEventListener('visibilitychange', function () {
                    if (!document.hidden) { reader.touch(); resume(); }
                    else { closeStream(); schedule(); }
                });
                window.addEventListener('pagehide', function () { ended = true; cancel(); closeStream(); });
                window.addEventListener('pageshow', function (e) { if (e.persisted) { ended = false; asked = 0; resume(); } });
            }
        };
        return api;
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
