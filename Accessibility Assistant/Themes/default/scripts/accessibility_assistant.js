/* BoredSkull Accessibility Assistant 1.4.0 - ISC License.
 * On every page: the reader's own preferences, the options button, the skip link and reading mode.
 * The checker and the preferences page are in accessibility_tools.js.
 */
(function () {
  'use strict';
  var cfg = window.boredAccessibility || {}, root = document.documentElement;
  var KEY = 'boredAccessibilityPrefs.v1', rules = [], state = null;

  function getPrefs() {
    if (!state) {
      try { state = JSON.parse(window.localStorage.getItem(KEY)); } catch (_) { state = null; }
      if (!state || typeof state !== 'object' || Array.isArray(state)) state = {};
    }
    return state;
  }
  // Every place that changes a preference comes through here, so they can't undo each other.
  function setPrefs(changes) {
    state = Object.assign({}, getPrefs(), changes);
    Object.keys(changes).forEach(function (name) {
      root.classList.toggle('baa-pref-' + name, state[name] === true);
      document.querySelectorAll('[data-baa-pref="' + name + '"]').forEach(function (input) { input.checked = state[name] === true; });
    });
    try { window.localStorage.setItem(KEY, JSON.stringify(state)); return true; } catch (_) { return false; }
  }
  // Integration API. Other mods can register local advisory rules; no network calls.
  window.BoredAccessibilityAPI = Object.freeze({
    version: '1.4.0',
    rules: rules,
    addRule: function (id, title, detail, reference, test) {
      if (!/^[a-z][a-z0-9_]{0,63}$/.test(id) || typeof test !== 'function' ||
          typeof title !== 'string' || typeof detail !== 'string' ||
          title.length > 160 || detail.length > 1200 || rules.length >= 30 ||
          rules.some(function (rule) { return rule.id === id; })) return false;
      rules.push({id:id, title:title, detail:detail, reference:String(reference || '').slice(0, 160), test:test});
      return true;
    },
    getPreferences: function () { return Object.assign({}, getPrefs()); },
    setPreferences: setPrefs
  });
  function el(name, cls, text) {
    var node = document.createElement(name);
    if (cls) node.className = cls;
    if (typeof text === 'string') node.textContent = text;
    return node;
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
    if (!cfg.quickOptions) return;
    var button = el('button', 'baa-quick-button', cfg.quickTitle), panel = null;
    button.type = 'button'; button.setAttribute('aria-expanded', 'false');
    function show(open) {
      panel.hidden = !open;
      button.setAttribute('aria-expanded', String(open));
    }
    // Most visits never open it, so it's made the first time.
    function build() {
      panel = el('div', 'baa-quick-panel'); panel.id = 'baa-quick-panel'; panel.hidden = true;
      button.setAttribute('aria-controls', panel.id);
      ['largeText', 'underlineLinks', 'spacedText', 'reduceMotion', 'focusVisible'].forEach(function (name, index) {
        var label = el('label', 'baa-checkbox'), input = el('input');
        input.type = 'checkbox'; input.checked = getPrefs()[name] === true;
        input.setAttribute('data-baa-pref', name);
        input.addEventListener('change', function () {
          var change = {}; change[name] = input.checked; setPrefs(change);
        });
        label.appendChild(input); label.appendChild(el('span', '', cfg.quickOptions[index])); panel.appendChild(label);
      });
      var page = el('a', '', cfg.quickTitle);
      page.href = cfg.actionUrl; panel.appendChild(page);
      document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !panel.hidden) { show(false); button.focus(); }
      });
      document.body.appendChild(panel);
    }
    button.addEventListener('click', function () {
      if (!panel) build();
      show(panel.hidden);
      if (!panel.hidden) panel.querySelector('input').focus();
    });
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
  function start() { skipLink(); initQuickPanel(); initReadingMode(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
}());
