/* Enhanced Reactions 1.1.1, BoredSkull. ISC licence.
   One picker, one pop-up and one click listener serve every post, including posts added to the page later. */
(function () {
  'use strict';
  var cfg = window.bsr_cfg || {txt: {}, reactions: [], session: []}, txt = cfg.txt;
  var picker, dialog;

  async function readResponse(response) {
    var raw = await response.text(), result;
    try { result = JSON.parse(raw); }
    catch (_) { throw new Error('HTTP ' + response.status + '. Check SMF error log.'); }
    if (!response.ok || !result || !result.ok) throw new Error((result && result.error) || ('HTTP ' + response.status));
    return result;
  }
  function send(url, values, session) {
    var post = new URLSearchParams(values);
    post.set(session[0], session[1]);
    return fetch(url, {method: 'POST', credentials: 'same-origin', headers: {'Accept': 'application/json'}, body: post}).then(readResponse);
  }
  function make(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (text) node.textContent = text;
    if (tag === 'button') node.type = 'button';
    return node;
  }
  function say(widget, text) {
    var status = widget.querySelector('.bsr-status');
    if (!status) {
      status = make('span', 'bsr-status');
      status.setAttribute('role', 'status');
      status.setAttribute('aria-live', 'polite');
      widget.appendChild(status);
    }
    status.textContent = text;
  }

  // Put the reactions where SMF shows its Likes.
  function place(root) {
    root.querySelectorAll('.under_message .quickbuttons > .bsr-list-item').forEach(function (item) {
      var bar = item.closest('.under_message'), list = bar.querySelector('ul.floatleft');
      if (!list) {
        list = make('ul', 'floatleft bsr-reaction-row');
        bar.insertBefore(list, bar.firstChild);
      }
      list.appendChild(item);
    });
  }

  function closePicker() {
    if (!picker || !picker.parentNode) return;
    picker.parentNode.querySelector('.bsr-open').setAttribute('aria-expanded', 'false');
    picker.remove();
  }
  function openPicker(widget, opener) {
    if (!picker) {
      picker = make('span', 'bsr-picker');
      picker.setAttribute('role', 'group');
      picker.setAttribute('aria-label', txt.choose);
      cfg.reactions.concat([['', txt.remove, '']]).forEach(function (reaction) {
        var button = make('button', '', reaction[1]);
        button.dataset.reaction = reaction[0];
        if (reaction[2]) button.title = reaction[2];
        picker.appendChild(button);
      });
    }
    closePicker();
    picker.querySelectorAll('button').forEach(function (button) {
      button.setAttribute('aria-pressed', String(button.dataset.reaction !== '' && button.dataset.reaction === widget.dataset.mine));
    });
    opener.after(picker);
    opener.setAttribute('aria-expanded', 'true');
  }

  async function react(widget, reaction) {
    if (widget.dataset.busy) return;
    widget.dataset.busy = '1';
    say(widget, txt.saving);
    try {
      var data = await send(cfg.url + ';do=react', {msg: widget.dataset.msg, reaction: reaction}, cfg.session);
      var opener = widget.querySelector('.bsr-open');
      widget.dataset.mine = data.mine;
      opener.textContent = data.mine ? data.mine_label : txt.react;
      widget.querySelector('.bsr-summary').textContent = data.summary;
      if (widget.contains(picker)) { closePicker(); opener.focus(); }
      say(widget, data.mine ? txt.saved : txt.removed);
    } catch (error) { say(widget, error.message || txt.failed); }
    finally { delete widget.dataset.busy; }
  }

  async function view(widget) {
    if (!dialog) {
      dialog = make('dialog', 'bsr-dialog');
      dialog.setAttribute('aria-label', txt.members);
      dialog.append(make('h3', '', txt.members), make('div', 'bsr-dialog-content'), make('button', 'bsr-close', txt.close));
      document.body.appendChild(dialog);
    }
    if (typeof dialog.showModal !== 'function') return;
    var content = dialog.querySelector('.bsr-dialog-content'), id = widget.dataset.msg;
    content.textContent = txt.loading;
    dialog.dataset.msg = id;
    dialog.showModal();
    try {
      var data = await readResponse(await fetch(cfg.url + ';do=view;msg=' + id, {credentials: 'same-origin', headers: {'Accept': 'application/json'}}));
      // Closed and opened again for another post while this was on its way?
      if (dialog.dataset.msg !== id) return;
      content.textContent = data.members.length ? '' : txt.none_yet;
      data.members.forEach(function (m) {
        var line = make('p'), link = make('a', '', m.name);
        link.href = m.url;
        line.append(link, ' · ' + m.reaction_label);
        content.appendChild(line);
      });
    } catch (_) { content.textContent = txt.load_failed; }
  }

  // Other mods can show a picker for their own content.
  async function reactToTarget(widget, reaction) {
    if (widget.dataset.busy) return;
    widget.dataset.busy = '1';
    try {
      var data = await send(widget.dataset.endpoint, {target_type: widget.dataset.type, target_id: widget.dataset.targetId, reaction: reaction},
        [widget.dataset.sessionVar, widget.dataset.sessionId]);
      widget.querySelector('.bsr-summary').textContent = data.summary;
      widget.querySelectorAll('[data-reaction]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.reaction === data.mine)); });
      say(widget, data.mine ? txt.saved : txt.removed);
    } catch (error) { say(widget, error.message || txt.failed); }
    finally { delete widget.dataset.busy; }
  }

  document.addEventListener('click', function (e) {
    var button = e.target.closest('button');
    if (!button) return;
    if (button.classList.contains('bsr-close')) { dialog.close(); return; }
    var widget = button.closest('.bsr-reactions, .bsr-target-reactions');
    if (!widget) return;
    if (button.classList.contains('bsr-open')) {
      if (button.getAttribute('aria-expanded') === 'true') closePicker();
      else openPicker(widget, button);
    }
    else if (button.classList.contains('bsr-view')) view(widget);
    else if (button.dataset.reaction !== undefined)
      (widget.classList.contains('bsr-reactions') ? react : reactToTarget)(widget, button.dataset.reaction);
  });

  place(document);
  // Posts can also arrive while the page is open, for example from Who's Replying.
  var posts = document.getElementById('forumposts');
  if (posts) new MutationObserver(function () { place(posts); }).observe(posts, {childList: true, subtree: true});
})();
