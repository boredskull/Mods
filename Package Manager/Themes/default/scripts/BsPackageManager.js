/* Package Manager Enhancements 1.1.0 - shared by SMF's own package pages. No automated installation. */
(function () {
  'use strict';
  function tr(key) { return (window.bspmStrings || {})['bspm_' + key] || key; }
  function fmt(key) { var args = Array.prototype.slice.call(arguments, 1); return tr(key).replace(/%[sd]/g, function () { return String(args.shift()); }); }
  function make(tag, className, text) {
    var node = document.createElement(tag);
    if (className) node.className = className;
    if (typeof text === 'string') node.textContent = text;
    return node;
  }
  function presentNotice(message, parent) {
    var node = make('p', 'bspm-notice', message);
    parent.insertBefore(node, parent.firstChild);
  }
  window.bspm = {tr: tr, fmt: fmt, make: make, notice: presentNotice};
  function addClassicLink() {
    if (!window.bspmClassicUrl) return;
    var host = document.querySelector('#admin_content, #admin_form_wrapper');
    if (!host) return;
    var link = make('a', 'button bspm-classic-link', tr('classic'));
    link.href = window.bspmClassicUrl;
    host.insertBefore(link, host.firstChild);
  }
  function addSafetyNotice() {
    var onTest = /(?:[?;])sa=(?:install|uninstall)(?:[;&]|$)/.test(window.location.href);
    if (!onTest || document.querySelector('.bspm-notice')) return;
    var main = document.querySelector('#admin_content, #admin_form_wrapper');
    if (main) presentNotice(tr('safety_notice'),main);
  }
  function run() { addClassicLink(); addSafetyNotice(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
}());
