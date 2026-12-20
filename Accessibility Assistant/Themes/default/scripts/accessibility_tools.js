/* BoredSkull Accessibility Assistant 1.4.0 - ISC License.
 * The checker on the posting page, and the preferences page. Loads on those pages only.
 * Not a WCAG compliance checker; never blocks submitting a post.
 */
(function () {
  'use strict';
  var cfg = window.boredAccessibility || {}, api = null;
  function el(name, cls, text) {
    var node = document.createElement(name);
    if (cls) node.className = cls;
    if (typeof text === 'string') node.textContent = text;
    return node;
  }
  function contrast(hex, bg) {
    function luminance(color) {
      var s = color.replace(/^#/, '');
      if (/^[0-9a-f]{3}$/i.test(s)) s = s.replace(/./g, '$&$&');
      if (!/^[0-9a-f]{6}$/i.test(s)) return null;
      var rgb = [0, 2, 4].map(function (i) {
        var c = parseInt(s.slice(i, i + 2), 16) / 255;
        return c <= .04045 ? c / 12.92 : Math.pow((c + .055) / 1.055, 2.4);
      });
      return .2126 * rgb[0] + .7152 * rgb[1] + .0722 * rgb[2];
    }
    var a = luminance(hex), b = luminance(bg || '#ffffff');
    if (a === null || b === null) return null;
    return (Math.max(a, b) + .05) / (Math.min(a, b) + .05);
  }
  function check(text) {
    // Limited BBCode heuristics, not a WCAG conformance test.
    text = String(text || '');
    var limit = cfg.inputLimit || 200000;
    var truncated = text.length > limit;
    if (truncated) text = text.slice(0, limit);
    var findings = [], seen = Object.create(null);
    function add(id, example) {
      if (!seen[id]) {
        seen[id] = true;
        findings.push({ id: id, example: example || '' });
      }
    }
    if (truncated) add('input_truncated');
    // A single forward scan avoids repeatedly retrying unclosed [url] tags.
    var tags = /\[(\/?)\b(img|url)(?=[\]\s=])([^\]]{0,4096})\]/gi;
    var urls = [], match;
    while ((match = tags.exec(text)) !== null) {
      var type = match[2].toLowerCase(), closing = match[1] === '/';
      if (type === 'img' && !closing) {
        // SMF takes everything up to the next parameter as the description, quotes included.
        var alt = /\salt=([\s\S]*?)(?=\s(?:alt|title|width|height)=|$)/i.exec(match[3]);
        alt = alt ? alt[1].trim() : '';
        var quoted = /^(["'])([\s\S]*)\1$/.exec(alt);
        if (!alt) add('image_alt');
        else if (quoted) { add('image_quotes'); alt = quoted[2].trim(); }
        if (/^(?:image|picture|photo|screenshot|file|img[0-9_.-]*)$/i.test(alt)) add('image_generic');
      } else if (type === 'url') {
        if (!closing) {
          if (urls.length < 64) urls.push(tags.lastIndex);
        } else if (urls.length) {
          var start = urls.pop(), length = match.index - start;
          if (length >= 0 && length <= 512) {
            var caption = text.slice(start, match.index).replace(/\[[^\]]{0,256}\]/g, '').trim();
            if (/^(?:here|click here|read more|link|more|this)$/i.test(caption)) add('link_generic');
          }
        }
      }
    }
    var colors = /\[color\s*=\s*#([0-9a-f]{3}|[0-9a-f]{6})\]/ig;
    while ((match = colors.exec(text)) !== null) {
      var ratio = contrast('#' + match[1]);
      if (ratio !== null && ratio < 4.5) add('color_contrast', '#' + match[1] + ' ' + (cfg.onWhite || 'on white') + ' ≈ ' + ratio.toFixed(2) + ':1');
    }
    if (/\[size\s*=\s*(?:xx-small|x-small|(?:[1-8](?:\.[0-9]+)?)\s*(?:pt|px))\]/i.test(text)) add('text_size');
    if (/\[(?:youtube|video|audio|flash)(?:[=\s\]])/i.test(text)) add('media_captions');
    if (/\[table(?:[=\s\]])/i.test(text)) add('table_structure');
    if (/\[(?:attach|attachimg)(?:[=\s\]])/i.test(text)) add('attachment_alt');
    if (/\[(?:move|marquee|flash)(?:[=\s\]])/i.test(text)) add('motion');
    (window.BoredAccessibilityAPI ? window.BoredAccessibilityAPI.rules : []).forEach(function (rule) {
      try {
        if (rule.test(text) === true) {
          if (!cfg.checks) cfg.checks = {};
          cfg.checks[rule.id] = { title:rule.title, detail:rule.detail, wcag:rule.reference };
          add(rule.id);
        }
      } catch (_) { /* Third-party rules must never interrupt posting. */ }
    });
    return findings;
  }
  function initPrefs() {
    var form = document.getElementById('baa-preferences');
    if (!form || !api) return;
    var feedback = document.getElementById('baa-settings-feedback'), presets = document.getElementById('baa-presets');
    var inputs = Array.prototype.slice.call(form.querySelectorAll('[data-baa-pref]')), current = api.getPreferences();
    function save(data) {
      feedback.textContent = api.setPreferences(data) ? cfg.settingsSaved : cfg.settingsBlocked;
    }
    // Turns on the names given and turns the rest off.
    function only(names) {
      var data = {};
      inputs.forEach(function (input) { var name = input.getAttribute('data-baa-pref'); data[name] = names.indexOf(name) !== -1; });
      save(data);
    }
    inputs.forEach(function (input) {
      var name = input.getAttribute('data-baa-pref');
      input.checked = current[name] === true;
      input.addEventListener('change', function () { var data = {}; data[name] = input.checked; save(data); });
    });
    presets.addEventListener('change', function () {
      if (presets.value === 'reading') only(['largeText', 'lineHeight', 'wideSpacing', 'narrowReading', 'underlineLinks']);
      if (presets.value === 'visibility') only(['largeText', 'focusVisible', 'underlineLinks', 'spacedText']);
      if (presets.value === 'motion') only(['reduceMotion', 'focusVisible']);
    });
    document.getElementById('baa-reset-prefs').addEventListener('click', function () {
      presets.value = 'custom';
      only([]);
    });
  }
  function initContrast() {
    var button = document.getElementById('baa-contrast-button');
    var fg = document.getElementById('baa-fg');
    var bg = document.getElementById('baa-bg');
    var output = document.getElementById('baa-contrast-result');
    if (!button || !fg || !bg || !output) return;
    button.addEventListener('click', function () {
      var ratio = contrast(fg.value.trim(), bg.value.trim());
      var preview = document.getElementById('baa-contrast-preview');
      if (preview) {
        preview.style.color = ratio === null ? '' : fg.value.trim();
        preview.style.backgroundColor = ratio === null ? '' : bg.value.trim();
      }
      if (ratio === null) {
        output.textContent = (cfg.invalidColours || 'Enter two valid hex colours, for example #333333 and #ffffff.');
        return;
      }
      var message = cfg.contrastOutput || '{ratio}:1 contrast ratio. WCAG 2.2 AA: {normal}, {large}. AAA normal text: {aaa}. {note}';
      output.textContent = message
        .replace('{ratio}', ratio.toFixed(2))
        .replace('{normal}', ratio >= 4.5 ? (cfg.contrastNormalPass || 'normal text threshold met') : (cfg.contrastNormalFail || 'below normal-text threshold'))
        .replace('{large}', ratio >= 3 ? (cfg.contrastLargePass || 'large text threshold met') : (cfg.contrastLargeFail || 'below large-text threshold'))
        .replace('{aaa}', ratio >= 7 ? (cfg.contrastAAAPass || 'threshold met') : (cfg.contrastAAAFail || 'below threshold'))
        .replace('{note}', cfg.contrastCaution || 'Actual page styling and exceptions still need manual verification.');
    });
  }
  function getEditor(textarea) {
    try { return window.sceditor.instance(textarea) || null; } catch (_) { return null; }
  }
  function getPostText(textarea) {
    // SCEditor can store the most recent changes outside of the textarea.
    var instance = getEditor(textarea);
    return instance && typeof instance.val === 'function' ? instance.val() : textarea.value;
  }
  function renderResults(target, findings) {
    target.textContent = '';
    var title = el('h3', '', cfg.resultTitle || 'Review suggestions');
    target.appendChild(title);
    if (findings.length === 0) {
      target.appendChild(el('p', '', cfg.noFindings || 'No concerns detected by limited checks.'));
      return;
    }
    var list = el('ul', 'baa-issues');
    findings.forEach(function (finding) {
      var definition = cfg.checks && cfg.checks[finding.id];
      if (!definition) return;
      var item = el('li');
      var heading = el('strong', '', definition.title);
      item.appendChild(heading);
      item.appendChild(el('span', 'smalltext', ' (' + definition.wcag + ')'));
      item.appendChild(el('p', '', definition.detail));
      if (finding.example) item.appendChild(el('p', 'smalltext', finding.example));
      list.appendChild(item);
    });
    target.appendChild(list);
  }
  function initComposer() {
    if (!cfg.checks) return;
    var input = document.querySelector('textarea[name="message"]');
    if (!input || input.closest('.baa-post-check')) return;
    // Insert after the textarea's enclosing area rather than altering native posting buttons.
    var host = input.closest('.editor_wrapper') || input.closest('.editor_container') || input.parentElement;
    if (!host || document.getElementById('baa-post-check')) return;
    var pane = el('section', 'baa-post-check');
    pane.id = 'baa-post-check';
    pane.setAttribute('aria-label', cfg.composerLabel || 'Accessibility posting assistant');
    var button = el('button', 'button', cfg.label || 'Check accessibility');
    button.type = 'button';
    var result = el('div', 'baa-composer-results');
    result.id = 'baa-post-results';
    result.setAttribute('role', 'status');
    result.setAttribute('aria-live', 'polite');
    result.setAttribute('aria-atomic', 'true');
    button.setAttribute('aria-controls', result.id);
    button.addEventListener('click', function () {
      renderResults(result, check(getPostText(input)));
    });
    var liveLabel = el('label', 'baa-checkbox');
    var liveCheckbox = el('input'); liveCheckbox.type = 'checkbox';
    liveCheckbox.checked = !!cfg.liveEnabled && (!api || api.getPreferences().liveComposer !== false);
    liveLabel.appendChild(liveCheckbox);
    liveLabel.appendChild(el('span','',cfg.liveLabel || 'Check as you write (optional)'));
    var timeoutId = null;
    function refreshLive() {
      if (!liveCheckbox.checked) return;
      if (timeoutId !== null) window.clearTimeout(timeoutId);
      timeoutId = window.setTimeout(function () { renderResults(result, check(getPostText(input))); }, 650);
    }
    input.addEventListener('input', refreshLive);
    input.addEventListener('change', refreshLive);
    // With SMF's editor in use, typing happens in the editor's own box. It's made after the page has loaded.
    function watchEditor(tries) {
      var instance = getEditor(input);
      if (instance && typeof instance.bind === 'function') instance.bind('keyup blur valuechanged', refreshLive);
      else if (tries > 0) window.setTimeout(function () { watchEditor(tries - 1); }, 500);
    }
    if (cfg.liveEnabled) watchEditor(20);
    liveCheckbox.addEventListener('change', function () {
      if (api) api.setPreferences({ liveComposer: liveCheckbox.checked });
      if (liveCheckbox.checked) refreshLive(); else result.textContent = '';
    });
    pane.appendChild(button);
    if (cfg.liveEnabled) pane.appendChild(liveLabel);
    pane.appendChild(el('p','smalltext',cfg.altHelp || 'Use meaningful image descriptions where supported.'));
    pane.appendChild(el('p', 'smalltext', cfg.composerHelp || 'Suggestions only. Posting is never blocked.'));
    pane.appendChild(result);
    host.insertAdjacentElement('afterend', pane);
  }
  function start() { api = window.BoredAccessibilityAPI; initPrefs(); initContrast(); initComposer(); }
  // SMF may put this file before the main one, so wait until both have run.
  if (document.readyState === 'complete') start();
  else document.addEventListener('DOMContentLoaded', start);
  // Deterministic hook for small isolated tests, not a public API guarantee.
  window.baaAccessibilityCheck = check;
}());
