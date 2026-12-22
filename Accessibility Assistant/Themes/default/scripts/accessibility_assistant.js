/* BoredSkull Accessibility Assistant 1.5.0 - ISC License.
 * On every page: the reader's own preferences, the options button, the skip link and reading mode.
 * The options panel, still images and reading aloud are in accessibility_reader.js, which loads when it's needed.
 * The checker and the preferences page are in accessibility_tools.js.
 */
(function () {
  'use strict';
  var cfg = window.boredAccessibility || {}, root = document.documentElement;
  var KEY = 'boredAccessibilityPrefs.v1', rules = [], place = null, timer = null, waiting = null;
  // The script in the page's head has already read the saved preferences and put them on.
  var state = cfg.state || {};

  function getPrefs() { return Object.assign({}, cfg.defaults, state); }
  function store() {
    if (cfg.apply) cfg.apply(getPrefs());
    if (place) place();
    var saved = true;
    try { window.localStorage.setItem(KEY, JSON.stringify(state)); } catch (_) { saved = false; }
    document.dispatchEvent(new CustomEvent('boredAccessibilityChange', { detail: { saved: saved } }));
    return saved;
  }
  // Members' choices also go to their account, a moment after the last change.
  function upload() {
    window.clearTimeout(timer);
    timer = null;
    if (!cfg.account || state._sync === false || !window.fetch) return;
    var sent = {}, body = new FormData();
    Object.keys(state).forEach(function (name) { if (name.charAt(0) !== '_' && name !== 'buttonPosition') sent[name] = state[name]; });
    sent = JSON.stringify(sent);
    body.append('baa_prefs', sent);
    body.append(window.smf_session_var, window.smf_session_id);
    waiting = sent;
    window.fetch(cfg.actionUrl + ';sa=save', { method: 'POST', body: body, credentials: 'same-origin', keepalive: true }).then(function (reply) {
      return reply.ok ? reply.json() : null;
    }).then(function (reply) {
      if (!reply || !reply.saved || timer || waiting !== sent) return;
      delete state._unsent;
      try { window.localStorage.setItem(KEY, JSON.stringify(state)); } catch (_) { /* It's on the account now anyway. */ }
    }).catch(function () { /* Still marked as unsent, so the next page tries again. */ });
  }
  function changed(account) {
    if (account && cfg.account && state._sync !== false) {
      state._unsent = true;
      window.clearTimeout(timer);
      timer = window.setTimeout(upload, 700);
    }
    return store();
  }
  // Every place that changes a preference comes through here, so they can't undo each other.
  function setPrefs(changes) {
    changes = Object.assign({}, changes);
    // Before 1.5.0, larger text was a single on or off choice.
    if ('largeText' in changes) {
      if (!('textSize' in changes)) changes.textSize = changes.largeText === true ? 115 : 100;
      delete changes.largeText;
    }
    if (changes.readableFont === true) changes.serifText = false;
    else if (changes.serifText === true) changes.readableFont = false;
    state = Object.assign({}, state, changes);
    if (changes._sync === true) return changed(true);
    return changed(Object.keys(changes).some(function (name) { return name.charAt(0) !== '_' && name !== 'buttonPosition'; }));
  }
  // Back to the forum's own defaults. "Check as you write" isn't a reading preference, so it stays as it is.
  function resetPrefs() {
    var kept = {};
    ['liveComposer', '_sync', '_who'].forEach(function (name) { if (name in state) kept[name] = state[name]; });
    state = kept;
    return changed(true);
  }
  // Integration API. Other mods can register local advisory rules; no network calls.
  window.BoredAccessibilityAPI = Object.freeze({
    version: '1.5.0',
    rules: rules,
    addRule: function (id, title, detail, reference, test) {
      if (!/^[a-z][a-z0-9_]{0,63}$/.test(id) || typeof test !== 'function' ||
          typeof title !== 'string' || typeof detail !== 'string' ||
          title.length > 160 || detail.length > 1200 || rules.length >= 30 ||
          rules.some(function (rule) { return rule.id === id; })) return false;
      rules.push({id:id, title:title, detail:detail, reference:String(reference || '').slice(0, 160), test:test});
      return true;
    },
    getPreferences: getPrefs,
    setPreferences: setPrefs,
    resetPreferences: resetPrefs
  });
  function el(name, cls, text) {
    var node = document.createElement(name);
    if (cls) node.className = cls;
    if (typeof text === 'string') node.textContent = text;
    return node;
  }
  var reader = null;
  function loadReader() {
    if (!reader) {
      reader = new Promise(function (done, failed) {
        var script = el('script');
        script.src = cfg.readerUrl;
        script.onload = function () { if (window.baaReader) done(window.baaReader); else failed(); };
        script.onerror = failed;
        document.head.appendChild(script);
      });
      // A failed download can be tried again.
      reader.catch(function () { reader = null; });
    }
    return reader;
  }
  function skipLink() {
    if (!cfg.skipLabel) return;
    var target = document.querySelector('#main_content_section, #content_section, main[role="main"], main');
    if (!target || !target.id) return; // Never link to an absent or moving target.
    var link = el('a', 'baa-skip', cfg.skipLabel);
    link.href = '#' + target.id;
    link.addEventListener('click', function () {
      target.setAttribute('tabindex', '-1');
      target.focus({ preventScroll: true });
    });
    document.body.insertBefore(link, document.body.firstChild);
  }
  function initQuickPanel() {
    if (!cfg.quickTitle) return;
    var button = el('button', 'baa-quick-button', cfg.quickTitle), panel = null, dragged = false;
    button.type = 'button'; button.setAttribute('aria-expanded', 'false');
    // A position is how far across and down the free space it is, from 0 to 1, so it stays on screen at any window size.
    function at(x, y) {
      root.style.setProperty('--baa-x', x);
      root.style.setProperty('--baa-y', y);
    }
    // The panel opens on whichever side of the button has more room.
    function fit() {
      if (!panel || panel.hidden) return;
      var box = button.getBoundingClientRect(), below = root.clientHeight - box.bottom, up = box.top >= below;
      panel.style.setProperty('--baa-top', up ? 'auto' : box.bottom + 12 + 'px');
      panel.style.setProperty('--baa-bottom', up ? root.clientHeight - box.top + 12 + 'px' : 'auto');
      panel.style.setProperty('--baa-room', Math.max(box.top, below) - 24 + 'px');
    }
    function put(spot) {
      var valid = Array.isArray(spot) && spot.length === 2 && spot.every(function (n) { return typeof n === 'number' && n >= 0 && n <= 1; });
      if (!valid) spot = cfg.corner || [0, 1];
      at(spot[0], spot[1]);
      if (panel) panel.querySelectorAll('[data-baa-corner]').forEach(function (node) {
        node.setAttribute('aria-pressed', String(node.getAttribute('data-baa-corner') === spot.join()));
      });
      fit();
    }
    place = function () { put(state.buttonPosition); };
    button.addEventListener('pointerdown', function (event) {
      if (event.button !== 0 || !event.isPrimary) return;
      var id = event.pointerId, startX = event.clientX, startY = event.clientY, from = null, min, max, spot;
      function clamp(n) { return Math.min(1, Math.max(0, n)); }
      function move(e) {
        if (e.pointerId !== id) return;
        var dx = e.clientX - startX, dy = e.clientY - startY;
        if (!from) {
          // A small wobble is still a click.
          if (Math.abs(dx) < 8 && Math.abs(dy) < 8) return;
          from = button.getBoundingClientRect();
          at(0, 0); min = button.getBoundingClientRect();
          at(1, 1); max = button.getBoundingClientRect();
          dragged = true;
          button.classList.add('baa-dragging');
          try { button.setPointerCapture(id); } catch (_) { /* The pointer has already gone. */ }
        }
        spot = [clamp((from.left + dx - min.left) / Math.max(1, max.left - min.left)), clamp((from.top + dy - min.top) / Math.max(1, max.top - min.top))];
        put(spot);
      }
      function end(e) {
        if (e.pointerId !== id) return;
        window.removeEventListener('pointermove', move);
        window.removeEventListener('pointerup', end);
        window.removeEventListener('pointercancel', end);
        if (!from) return;
        button.classList.remove('baa-dragging');
        if (e.type === 'pointerup') setPrefs({ buttonPosition: spot });
        else place();
        // The click that follows a drag isn't a request to open the panel.
        window.setTimeout(function () { dragged = false; }, 0);
      }
      window.addEventListener('pointermove', move);
      window.addEventListener('pointerup', end);
      window.addEventListener('pointercancel', end);
    });
    function show(open) {
      panel.hidden = !open;
      fit();
      button.setAttribute('aria-expanded', String(open));
      if (open) panel.querySelector('select, input').focus();
    }
    button.addEventListener('click', function () {
      if (dragged) return;
      if (panel) { show(panel.hidden); return; }
      // Most visits never open it, so it's made the first time.
      loadReader().then(function (tools) {
        if (panel) return;
        panel = tools.panel();
        panel.id = 'baa-quick-panel'; panel.hidden = true;
        button.setAttribute('aria-controls', panel.id);
        document.addEventListener('keydown', function (event) {
          if (event.key === 'Escape' && !panel.hidden) { show(false); button.focus(); }
        });
        window.addEventListener('resize', fit);
        document.body.appendChild(panel);
        place();
        show(true);
      }).catch(function () { window.location.href = cfg.actionUrl; });
    });
    place();
    document.body.appendChild(button);
  }
  function initReadingMode() {
    if (!cfg.readingTitle) return;
    var article = document.getElementById('forumposts');
    if (!article) return;
    var button = el('button','button baa-reading-toggle',cfg.readingTitle);
    button.type = 'button'; button.setAttribute('aria-pressed','false');
    button.addEventListener('click', function () {
      var enabled = document.documentElement.classList.toggle('baa-reading');
      button.setAttribute('aria-pressed', String(enabled));
    });
    article.parentNode.insertBefore(button, article);
  }
  // Extensions listen for this event and register their rules.
  try { document.dispatchEvent(new Event('boredAccessibilityReady')); } catch (_) { /* Older clients keep built-in checks. */ }
  function start() {
    var prefs = getPrefs();
    skipLink(); initQuickPanel(); initReadingMode();
    if (prefs.stopImages || (prefs.listen && cfg.words && cfg.words.listen) || document.getElementById('baa-preferences')) loadReader().catch(function () { /* The page still works without it. */ });
    if (state._unsent) upload();
  }
  window.addEventListener('pagehide', function () { if (timer) upload(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
