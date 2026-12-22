/* BoredSkull Accessibility Assistant 1.5.0 - ISC License.
 * The options panel, still images and reading aloud. Loads the first time one of them is used.
 */
(function () {
  'use strict';
  var cfg = window.boredAccessibility || {}, api = window.BoredAccessibilityAPI, words = cfg.words || {};
  var speech = window.speechSynthesis && window.SpeechSynthesisUtterance ? window.speechSynthesis : null;
  function el(name, cls, text) {
    var node = document.createElement(name);
    if (cls) node.className = cls;
    if (typeof text === 'string') node.textContent = text;
    return node;
  }

  /* Controls: anything with data-baa-pref, in the panel or on the preferences page. */
  function refresh() {
    var prefs = api.getPreferences();
    document.querySelectorAll('[data-baa-pref]').forEach(function (input) {
      var name = input.getAttribute('data-baa-pref');
      if (name === '_sync') input.checked = prefs._sync !== false;
      else if (input.type === 'checkbox') input.checked = prefs[name] === true;
      else if (name === 'textSize') {
        input.value = prefs.textSize || 100;
        input.setAttribute('aria-valuetext', input.value + '%');
        var output = input.parentNode.querySelector('output');
        if (output) output.textContent = input.value + '%';
      } else input.value = prefs[name] || 'theme';
    });
  }
  // One listener for all of them, whenever they were added.
  function change(event) {
    var input = event.target, name = input.getAttribute && input.getAttribute('data-baa-pref'), data = {};
    if (!name || (event.type === 'input') !== (input.type === 'range')) return;
    data[name] = input.type === 'checkbox' ? input.checked : (input.type === 'range' ? Number(input.value) : input.value);
    api.setPreferences(data);
  }
  document.addEventListener('change', change);
  document.addEventListener('input', change);

  function panel() {
    var box = el('div', 'baa-quick-panel');
    function checkbox(name, text) {
      var label = el('label', 'baa-checkbox'), input = el('input');
      input.type = 'checkbox'; input.setAttribute('data-baa-pref', name);
      label.appendChild(input); label.appendChild(el('span', '', text)); box.appendChild(label);
    }
    var colours = el('label', 'baa-field', words.colours), select = el('select');
    select.setAttribute('data-baa-pref', 'colours');
    ['theme', 'dark', 'contrast', 'light'].forEach(function (name, index) {
      var option = el('option', '', words.colourNames[index]); option.value = name; select.appendChild(option);
    });
    colours.appendChild(select); box.appendChild(colours);
    var size = el('label', 'baa-field', words.size + ' '), slider = el('input');
    slider.type = 'range'; slider.min = 100; slider.max = 200; slider.step = 5; slider.setAttribute('data-baa-pref', 'textSize');
    size.appendChild(el('output')); size.appendChild(slider); box.appendChild(size);
    ['underlineLinks', 'spacedText', 'letterSpacing', 'readableFont', 'reduceMotion', 'stopImages', 'focusVisible'].forEach(function (name, index) { checkbox(name, words.options[index]); });
    if (words.listen && speech) checkbox('listen', words.listenOption);
    if (cfg.account) checkbox('_sync', words.sync);
    // Dragging isn't possible for everyone, so the corners are buttons too.
    var group = el('div', 'baa-move'), title = el('p', '', words.move[0]);
    title.id = 'baa-move-title';
    group.setAttribute('role', 'group'); group.setAttribute('aria-labelledby', title.id);
    group.appendChild(title);
    [[0, 0], [1, 0], [0, 1], [1, 1]].forEach(function (spot, index) {
      var node = el('button', '', words.move[index + 1]);
      node.type = 'button'; node.setAttribute('data-baa-corner', spot.join());
      node.addEventListener('click', function () { api.setPreferences({ buttonPosition: spot }); });
      group.appendChild(node);
    });
    box.appendChild(group);
    var reset = el('button', 'baa-reset', words.reset);
    reset.type = 'button';
    reset.addEventListener('click', function () { api.resetPreferences(); });
    box.appendChild(reset);
    var page = el('a', '', words.page);
    page.href = cfg.actionUrl; box.appendChild(page);
    window.setTimeout(refresh, 0);
    return box;
  }

  /* Still images: a picture of the first frame goes in front, and the moving one is hidden. */
  var still = false, watcher = null;
  function freeze(img) {
    if (!still || img.baaStill || !img.naturalWidth || !img.parentNode) return;
    var canvas = el('canvas', img.className + ' baa-still'), box = img.getBoundingClientRect(), style = window.getComputedStyle(img);
    if (!box.width || !box.height) return;
    canvas.width = img.naturalWidth; canvas.height = img.naturalHeight;
    try { canvas.getContext('2d').drawImage(img, 0, 0); } catch (_) { return; }
    canvas.style.width = style.width; canvas.style.height = 'auto'; canvas.style.maxWidth = '100%';
    canvas.style.aspectRatio = box.width + ' / ' + box.height;
    if (img.alt) { canvas.setAttribute('role', 'img'); canvas.setAttribute('aria-label', img.alt); }
    else canvas.setAttribute('aria-hidden', 'true');
    // Whatever clicking the image does still happens.
    canvas.addEventListener('click', function () { if (!canvas.closest('a')) img.click(); });
    img.parentNode.insertBefore(canvas, img);
    img.classList.add('baa-moving');
    var parts = [canvas];
    // Small ones, such as smileys and avatars, don't get a button.
    if (img.classList.contains('bbc_img') && box.width >= 80) {
      var play = el('button', 'button baa-play', words.play), holder = img.closest('a') || img;
      play.type = 'button'; play.setAttribute('aria-pressed', 'false');
      if (img.alt) play.setAttribute('aria-label', words.play + ': ' + img.alt);
      play.addEventListener('click', function () {
        var playing = img.classList.toggle('baa-moving') === false;
        canvas.hidden = playing;
        play.setAttribute('aria-pressed', String(playing));
      });
      holder.insertAdjacentElement('afterend', play);
      parts.push(play);
    }
    img.baaStill = parts;
  }
  // The address doesn't always say what kind of image it is, so those are checked by their first bytes.
  function inspect(img) {
    if (!still || img.baaStill || img.baaSeen === img.currentSrc) return;
    var src = img.currentSrc || img.src;
    img.baaSeen = img.currentSrc;
    if (/\.a?gif(?:$|[?#;&])/i.test(src) || /^data:image\/gif/i.test(src)) { freeze(img); return; }
    if (!/\.(?:webp|a?png)(?:$|[?#;&])|action=dlattach|proxy\.php/i.test(src) || img.closest('.sceditor-container')) return;
    if (/^https?:/i.test(src) && src.indexOf(window.location.origin + '/') !== 0) return;
    window.fetch(src, { cache: 'force-cache', credentials: 'same-origin' }).then(function (reply) { return reply.blob(); }).then(function (blob) {
      return blob.slice(0, 512).arrayBuffer();
    }).then(function (bytes) {
      var start = String.fromCharCode.apply(null, new Uint8Array(bytes));
      if (/^GIF8/.test(start) || (/^RIFF/.test(start) && start.indexOf('ANIM') > 0) || start.indexOf('acTL') > 0) freeze(img);
    }).catch(function () { /* Left as it is. */ });
  }
  function loaded(event) { if (event.target.tagName === 'IMG') inspect(event.target); }
  function look(node) {
    if (node.nodeType !== 1) return;
    [].concat(node.matches('img, marquee') ? [node] : [], Array.prototype.slice.call(node.querySelectorAll('img, marquee'))).forEach(function (item) {
      if (item.tagName === 'MARQUEE') { if (item.stop) item.stop(); }
      else if (item.complete) inspect(item);
    });
  }
  function setStill(on) {
    if (on === still) return;
    still = on;
    if (on) {
      document.addEventListener('load', loaded, true);
      look(document.body);
      watcher = new MutationObserver(function (changes) { changes.forEach(function (item) { item.addedNodes.forEach(look); }); });
      watcher.observe(document.body, { childList: true, subtree: true });
    } else {
      document.removeEventListener('load', loaded, true);
      watcher.disconnect();
      document.querySelectorAll('img, marquee').forEach(function (item) {
        if (item.tagName === 'MARQUEE') { if (item.start) item.start(); return; }
        item.baaSeen = null;
        if (!item.baaStill) return;
        item.baaStill.forEach(function (part) { part.remove(); });
        item.classList.remove('baa-moving');
        item.baaStill = null;
      });
    }
  }

  /* Reading aloud, with the voices the browser or device already has. */
  var speaking = null, run = 0;
  function postText(post) {
    var copy = post.cloneNode(true);
    copy.querySelectorAll('script, style, audio, video, iframe, .codeheader, .baa-play, [aria-hidden="true"]').forEach(function (node) { node.remove(); });
    copy.querySelectorAll('img, canvas[aria-label]').forEach(function (img) {
      var text = img.tagName === 'IMG' ? (copy.contains(img) && !img.classList.contains('baa-moving') ? img.alt : '') : img.getAttribute('aria-label');
      img.replaceWith(document.createTextNode(text ? ' ' + text + '. ' : ' '));
    });
    // Line and block ends become pauses.
    copy.querySelectorAll('br, p, div, li, td, th, code, blockquote, cite').forEach(function (node) { node.insertAdjacentText(node.tagName === 'BR' ? 'beforebegin' : 'beforeend', '\n'); });
    return copy.textContent;
  }
  // Long passages are cut off by some browsers, so it's read a sentence or so at a time.
  function pieces(text) {
    var out = [];
    text.split(/\n+/).forEach(function (line) {
      line = line.replace(/\s+/g, ' ').trim();
      while (line.length > 180) {
        var cut = Math.max(line.lastIndexOf('. ', 180), line.lastIndexOf('? ', 180), line.lastIndexOf('! ', 180)) + 1;
        if (cut < 40) cut = line.lastIndexOf(' ', 180);
        if (cut < 1) cut = 180;
        out.push(line.slice(0, cut).trim());
        line = line.slice(cut).trim();
      }
      if (/[^\s.,;:!?-]/.test(line)) out.push(line);
    });
    return out;
  }
  function voice(lang) {
    var all = speech.getVoices().filter(function (item) { return item.lang.replace('_', '-').slice(0, 2).toLowerCase() === lang.slice(0, 2).toLowerCase(); });
    // A voice on the device keeps the post on the device.
    var own = all.filter(function (item) { return item.localService; });
    if (own.length) all = own;
    return all.filter(function (item) { return item.lang.replace('_', '-').toLowerCase() === lang.toLowerCase(); })[0] || all[0] || null;
  }
  function stop() {
    run++;
    speech.cancel();
    if (speaking) { speaking.textContent = words.listen; speaking = null; }
  }
  function speak(button, post) {
    var again = speaking === button;
    stop();
    if (again) return;
    var parts = pieces(postText(post)), mine = run, holder = post.closest('[lang]');
    var lang = holder ? holder.getAttribute('lang') : 'en', chosen = voice(lang);
    if (!parts.length) return;
    speaking = button; button.textContent = words.stop;
    (function next() {
      if (mine !== run) return;
      if (!parts.length) { stop(); return; }
      var line = new window.SpeechSynthesisUtterance(parts.shift());
      line.lang = chosen ? chosen.lang : lang;
      if (chosen) line.voice = chosen;
      line.onend = next;
      line.onerror = function () { if (mine === run) stop(); };
      speech.speak(line);
    }());
  }
  function setListen(on) {
    if (!speech || !words.listen) return;
    if (!on) {
      if (speaking) stop();
      document.querySelectorAll('.baa-listen').forEach(function (button) { button.remove(); });
      return;
    }
    speech.getVoices(); // Some browsers only fetch the list once it's been asked for.
    document.querySelectorAll('#forumposts .inner[id^="msg_"]').forEach(function (post) {
      var before = post.previousElementSibling;
      if (before && before.classList.contains('baa-listen')) return;
      var button = el('button', 'button baa-listen', words.listen);
      button.type = 'button';
      button.addEventListener('click', function () { speak(button, post); });
      post.parentNode.insertBefore(button, post);
    });
  }
  if (speech) window.addEventListener('pagehide', function () { if (speaking) stop(); });

  function update() {
    var prefs = api.getPreferences();
    refresh(); setStill(prefs.stopImages === true); setListen(prefs.listen === true);
  }
  document.addEventListener('boredAccessibilityChange', update);
  window.baaReader = { panel: panel };
  update();
}());
