/* BoredSkull Accessibility Assistant 1.5.0 - ISC License.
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
  /* The colours this theme really shows posts on, without the reader's own colour choice on top. */
  var backgrounds = null, namedColours = Object.create(null);
  function toHex(colour) {
    var part = /^rgba?\(\s*(\d+)[\s,]+(\d+)[\s,]+(\d+)/.exec(colour);
    return part ? '#' + part.slice(1, 4).map(function (n) { return ('0' + Number(n).toString(16)).slice(-2); }).join('') : null;
  }
  function themeBackgrounds() {
    if (backgrounds) return backgrounds;
    backgrounds = ['#ffffff'];
    var root = document.documentElement, place = document.querySelector && document.querySelector('#main_content_section, #content_section, main');
    if (!place) return backgrounds;
    var classes = root.className, holder = el('div');
    if (!document.getElementById('forumposts')) holder.id = 'forumposts';
    holder.style.cssText = 'position:absolute;visibility:hidden;pointer-events:none';
    // Many themes shade every other post, so both are looked at.
    [0, 1].forEach(function () {
      var row = el('div', 'windowbg'), wrap = el('div', 'post_wrapper'), area = el('div', 'postarea'), post = el('div', 'post');
      post.appendChild(el('div', 'inner', 'x')); area.appendChild(post); wrap.appendChild(area); row.appendChild(wrap); holder.appendChild(row);
    });
    root.className = classes.replace(/(^|\s)baa-\S+/g, ' ');
    place.appendChild(holder);
    var seen = Array.prototype.map.call(holder.querySelectorAll('.inner'), function (node) {
      var layers = [], colour = [255, 255, 255];
      for (; node && node.nodeType === 1; node = node.parentNode) {
        var part = (window.getComputedStyle(node).backgroundColor.match(/[\d.]+/g) || []).map(Number);
        if (part.length < 3) continue;
        if (part.length === 3) part.push(1);
        if (part[3] > 0) layers.push(part);
        if (part[3] === 1) break;
      }
      // See-through layers are mixed with whatever is behind them.
      layers.reverse().forEach(function (layer) { colour = colour.map(function (n, i) { return layer[i] * layer[3] + n * (1 - layer[3]); }); });
      return toHex('rgb(' + colour.map(Math.round).join(', ') + ')');
    });
    holder.remove();
    root.className = classes;
    backgrounds = seen.filter(function (item, index) { return item && seen.indexOf(item) === index; });
    if (!backgrounds.length) backgrounds = ['#ffffff'];
    return backgrounds;
  }
  function colourHex(colour) {
    colour = colour.toLowerCase();
    if (colour.charAt(0) === '#') return colour;
    if (!(colour in namedColours)) {
      namedColours[colour] = null;
      if (document.body && window.CSS && window.CSS.supports('color', colour)) {
        var probe = el('span');
        probe.style.cssText = 'display:none;color:' + colour + ' !important';
        document.body.appendChild(probe);
        namedColours[colour] = toHex(window.getComputedStyle(probe).color);
        probe.remove();
      }
    }
    return namedColours[colour];
  }
  var ALT = /\salt=([\s\S]*?)(?=\s(?:alt|title|width|height|id|type|display|name)=|$)/i;
  function check(text) {
    // Limited BBCode heuristics, not a WCAG conformance test.
    text = String(text || '');
    var limit = cfg.inputLimit || 200000;
    var truncated = text.length > limit;
    if (truncated) text = text.slice(0, limit);
    var findings = [], seen = Object.create(null), counts = Object.create(null);
    // Each finding is listed once, with every place it applies to.
    function add(id, example, spot) {
      if (!seen[id]) findings.push(seen[id] = { id: id, example: example || '', spots: [] });
      if (spot && seen[id].spots.length < 50) seen[id].spots.push(spot);
    }
    // The same code can be in a post more than once, so a place is its text and which one of them it is.
    function spot(kind, start, end, more) {
      var part = text.slice(start, end), key = kind + part;
      counts[key] = (counts[key] || 0) + 1;
      return Object.assign({ kind: kind, text: part, nth: counts[key] - 1 }, more);
    }
    if (truncated) add('input_truncated');
    // A single forward scan avoids repeatedly retrying unclosed [url] tags.
    var tags = /\[(\/?)(img|url|attach|attachimg)(?=[\]\s=])([^\]]{0,4096})\]/gi;
    var urls = [], match, order = { img: 0, url: 0 };
    while ((match = tags.exec(text)) !== null) {
      var type = match[2].toLowerCase(), closing = match[1] === '/', image = type !== 'url';
      if (image && !closing) {
        // SMF takes everything up to the next parameter as the description, quotes included.
        var alt = ALT.exec(match[3]), isImg = type === 'img', id = /\sid=(\d+)/i.exec(match[3]);
        alt = alt ? alt[1].trim() : '';
        var after = text.slice(tags.lastIndex, tags.lastIndex + 300), content = after.slice(0, Math.max(0, after.search(/\[\//))).trim();
        var place = spot(isImg ? 'img' : 'attach', match.index, tags.lastIndex, { order: isImg ? order.img++ : 0, attach: id ? id[1] : '', name: content.replace(/^.*\/(?=[^\/]+$)/, '').slice(0, 80), src: isImg && /^https?:\/\/\S+$/i.test(content) ? content : '' });
        if (!isImg) {
          var file = id && Array.isArray(window.current_attachments) ? window.current_attachments.filter(function (item) { return String(item.attachID) === id[1]; })[0] : null;
          if (!alt && !/\sdisplay=link\b/i.test(match[3]) && !(file && file.type && String(file.type).indexOf('image') !== 0)) add('attachment_alt', '', place);
          continue;
        }
        var quoted = /^(["'])([\s\S]*)\1$/.exec(alt);
        if (!alt) add('image_alt', '', place);
        else if (quoted) { alt = quoted[2].trim(); place.value = alt; add('image_quotes', '', place); }
        if (/^(?:image|picture|photo|screenshot|file|img[0-9_.-]*)$/i.test(alt)) add('image_generic', '', place);
      } else if (type === 'url') {
        if (!closing) {
          order.url++;
          if (urls.length < 64) urls.push([match.index, tags.lastIndex, order.url - 1]);
        } else if (urls.length) {
          var start = urls.pop(), length = match.index - start[1];
          if (length >= 0 && length <= 512) {
            var caption = text.slice(start[1], match.index).replace(/\[[^\]]{0,256}\]/g, '').trim();
            if (/^(?:here|click here|read more|link|more|this)$/i.test(caption)) add('link_generic', '', spot('url', start[0], tags.lastIndex, { order: start[2], name: caption, open: start[1] - start[0], close: match.index - start[0] }));
          }
        }
      }
    }
    var colors = /\[color\s*=\s*(#[0-9a-f]{3}|#[0-9a-f]{6}|[a-z]{1,20}|rgb\([\d\s,]{5,20}\))\]/ig;
    while ((match = colors.exec(text)) !== null) {
      var hex = colourHex(match[1]), worst = null;
      if (hex) themeBackgrounds().forEach(function (background) {
        var ratio = contrast(hex, background);
        if (ratio !== null && ratio < 4.5 && (!worst || ratio < worst[0])) worst = [ratio, background];
      });
      if (worst) {
        var shown = match[1] + ' ' + (cfg.on || 'on') + ' ' + worst[1] + ' ≈ ' + worst[0].toFixed(2) + ':1';
        add('color_contrast', '', spot('color', match.index, colors.lastIndex, { name: shown, hex: hex }));
      }
    }
    if (/\[size\s*=\s*(?:xx-small|x-small|(?:[1-8](?:\.[0-9]+)?)\s*(?:pt|px))\]/i.test(text)) add('text_size');
    if (/\[(?:youtube|video|audio|flash)(?:[=\s\]])/i.test(text)) add('media_captions');
    if (/\[table(?:[=\s\]])/i.test(text)) add('table_structure');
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
    // The controls themselves are looked after by accessibility_reader.js, as in the options panel.
    var names = Array.prototype.slice.call(form.querySelectorAll('input[type="checkbox"][data-baa-pref]')).map(function (input) { return input.getAttribute('data-baa-pref'); })
      .filter(function (name) { return name.charAt(0) !== '_' && name !== 'listen'; });
    var speech = form.querySelector('[data-baa-pref="listen"]');
    if (speech && !window.speechSynthesis) speech.closest('label').hidden = true;
    document.addEventListener('boredAccessibilityChange', function (event) {
      feedback.textContent = event.detail.saved ? cfg.settingsSaved : cfg.settingsBlocked;
    });
    // Turns on the names given and turns the rest off.
    function only(on, size) {
      var data = { textSize: size };
      names.forEach(function (name) { data[name] = on.indexOf(name) !== -1; });
      api.setPreferences(data);
    }
    presets.addEventListener('change', function () {
      if (presets.value === 'reading') only(['lineHeight', 'wideSpacing', 'narrowReading', 'underlineLinks'], 115);
      if (presets.value === 'visibility') only(['focusVisible', 'underlineLinks', 'spacedText'], 130);
      if (presets.value === 'motion') only(['reduceMotion', 'stopImages', 'focusVisible'], 100);
    });
    document.getElementById('baa-reset-prefs').addEventListener('click', function () {
      presets.value = 'custom';
      api.resetPreferences();
    });
  }
  function initContrast() {
    var button = document.getElementById('baa-contrast-button');
    var fg = document.getElementById('baa-fg');
    var bg = document.getElementById('baa-bg');
    var output = document.getElementById('baa-contrast-result');
    if (!button || !fg || !bg || !output) return;
    bg.value = themeBackgrounds()[0];
    var sent = document.getElementById('baa-backgrounds');
    if (sent) sent.value = themeBackgrounds().join();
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
  function setPostText(textarea, text) {
    var instance = getEditor(textarea);
    if (instance && typeof instance.val === 'function') {
      instance.val(text);
      if (typeof instance.updateOriginal === 'function') instance.updateOriginal();
    } else {
      textarea.value = text;
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }
  function find(text, spot) {
    var at = -1;
    for (var i = 0; i <= spot.nth; i++) {
      at = text.indexOf(spot.text, at + 1);
      if (at === -1) return -1;
    }
    return at;
  }
  /* Take the writer to the place itself, in whichever mode the editor is in. */
  function showSpot(textarea, spot) {
    var instance = getEditor(textarea);
    if (instance && instance.sourceMode && !instance.sourceMode()) {
      var body = instance.getBody(), nodes, node = null;
      if (body.jquery) body = body[0];
      if (spot.kind === 'img') node = body.querySelectorAll('img:not([data-sceditor-emoticon]):not([data-attachment])')[spot.order];
      else if (spot.kind === 'attach') node = body.querySelectorAll('[data-attachment="' + spot.attach + '"]')[spot.nth];
      else {
        nodes = Array.prototype.filter.call(body.querySelectorAll(spot.kind === 'url' ? 'a' : 'font[color], [style*="color"]'), function (item) {
          return spot.kind === 'url' ? item.textContent.trim() === spot.name : toHex(item.ownerDocument.defaultView.getComputedStyle(item).color) === (spot.hex.length === 4 ? spot.hex.replace(/[0-9a-f]/gi, '$&$&') : spot.hex);
        });
        node = nodes[spot.nth] || nodes[0];
      }
      if (!node) return false;
      instance.focus();
      var range = body.ownerDocument.createRange(), selection = body.ownerDocument.defaultView.getSelection();
      range.selectNode(node); selection.removeAllRanges(); selection.addRange(range);
      node.scrollIntoView({ block: 'center' });
      textarea.parentNode.scrollIntoView({ block: 'nearest' });
      return true;
    }
    var box = textarea, at;
    if (instance) box = textarea.parentNode.querySelector('.sceditor-container textarea') || textarea;
    at = find(box.value, spot);
    if (at === -1) return false;
    // Browsers scroll to the cursor when a box gets focus, not when the selection changes.
    box.blur(); box.setSelectionRange(at, at); box.focus();
    box.setSelectionRange(at, at + spot.text.length);
    box.scrollIntoView({ block: 'nearest' });
    return true;
  }
  function fixed(spot, value) {
    // Brackets and quotes would end the description early, and so would the name of another parameter.
    value = value.replace(/[\[\]<>"]/g, '').replace(/\s+/g, ' ').replace(/(^|\s)(alt|title|width|height|id|type|display|name)=/gi, '$1$2 ').trim();
    if (!value) return null;
    if (spot.kind === 'url') return spot.text.slice(0, spot.open) + value + spot.text.slice(spot.close);
    return spot.text.slice(0, -1).replace(ALT, '') + ' alt=' + value + ']';
  }
  function renderResults(target, findings, input, status, message) {
    // Anything typed but not added yet is kept.
    var drafts = {}, focused = document.activeElement && target.contains(document.activeElement) ? document.activeElement.getAttribute('data-baa-key') : null;
    target.querySelectorAll('input[data-baa-key]').forEach(function (box) { drafts[box.getAttribute('data-baa-key')] = box.value; });
    target.textContent = '';
    target.appendChild(el('h3', '', cfg.resultTitle || 'Review suggestions'));
    status.textContent = (message ? message + ' ' : '') + (findings.length ? (cfg.found || '{count}').replace('{count}', findings.length) : (cfg.noFindings || 'No concerns detected by limited checks.'));
    if (!findings.length) return;
    var list = el('ul', 'baa-issues');
    findings.forEach(function (finding) {
      var definition = cfg.checks && cfg.checks[finding.id];
      if (!definition) return;
      var item = el('li');
      item.appendChild(el('strong', '', definition.title));
      item.appendChild(el('span', 'smalltext', ' (' + definition.wcag + ')'));
      item.appendChild(el('p', '', definition.detail));
      if (finding.example) item.appendChild(el('p', 'smalltext', finding.example));
      var places = el('ul', 'baa-spots');
      finding.spots.forEach(function (spot) {
        var row = el('li', 'baa-spot'), key = finding.id + '|' + spot.nth + '|' + spot.text, picture = spot.src;
        if (spot.attach && window.smf_scripturl) picture = window.smf_scripturl + '?action=dlattach;attach=' + spot.attach + ';preview;image';
        if (picture) {
          var thumb = el('img'); thumb.alt = ''; thumb.loading = 'lazy'; thumb.referrerPolicy = 'no-referrer'; thumb.src = picture;
          thumb.addEventListener('error', function () { thumb.remove(); });
          row.appendChild(thumb);
        }
        var controls = el('div', 'baa-spot-controls');
        controls.appendChild(el('span', 'baa-spot-name', spot.name));
        function refresh(text) { renderResults(target, check(getPostText(input)), input, status, text); }
        if (spot.kind !== 'color') {
          var label = el('label', '', (spot.kind === 'url' ? cfg.relabel : cfg.describe) || 'Description'), box = el('input'), apply = el('button', 'button', cfg.fix || 'Add to post');
          box.type = 'text'; box.maxLength = 250; box.setAttribute('data-baa-key', key);
          box.value = key in drafts ? drafts[key] : (spot.value || '');
          apply.type = 'button';
          var save = function () {
            var better = fixed(spot, box.value), text = getPostText(input), at = find(text, spot);
            if (!better) { box.focus(); return; }
            if (at === -1) { refresh(cfg.moved); return; }
            setPostText(input, text.slice(0, at) + better + text.slice(at + spot.text.length));
            refresh(cfg.fixed);
            // On to the next one, or back to the button when there are none left.
            (target.querySelector('input[data-baa-key]') || target.parentNode.querySelector('button')).focus();
          };
          apply.addEventListener('click', save);
          // Enter would otherwise send the post.
          box.addEventListener('keydown', function (event) { if (event.key === 'Enter') { event.preventDefault(); save(); } });
          label.appendChild(box); controls.appendChild(label); controls.appendChild(apply);
        }
        var go = el('button', 'button', cfg.show || 'Show in post');
        go.type = 'button';
        go.addEventListener('click', function () { if (!showSpot(input, spot)) refresh(cfg.moved); });
        controls.appendChild(go); row.appendChild(controls); places.appendChild(row);
      });
      if (finding.spots.length) item.appendChild(places);
      list.appendChild(item);
    });
    target.appendChild(list);
    if (focused) target.querySelectorAll('input[data-baa-key]').forEach(function (box) { if (box.getAttribute('data-baa-key') === focused) box.focus(); });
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
    // Only the summary is announced. The list has boxes to type in, so reading all of it out each time would get in the way.
    var status = el('p', 'baa-status'), last = null;
    status.setAttribute('role', 'status');
    function run(force) {
      var text = getPostText(input);
      if (!force && text === last) return;
      last = text;
      renderResults(result, check(text), input, status);
    }
    button.setAttribute('aria-controls', result.id);
    button.addEventListener('click', function () {
      run(true);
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
      timeoutId = window.setTimeout(function () { run(false); }, 650);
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
      last = null;
      if (liveCheckbox.checked) refreshLive(); else { result.textContent = ''; status.textContent = ''; }
    });
    pane.appendChild(button);
    if (cfg.liveEnabled) pane.appendChild(liveLabel);
    pane.appendChild(el('p','smalltext',cfg.altHelp || 'Use meaningful image descriptions where supported.'));
    pane.appendChild(el('p', 'smalltext', cfg.composerHelp || 'Suggestions only. Posting is never blocked.'));
    pane.appendChild(status);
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
