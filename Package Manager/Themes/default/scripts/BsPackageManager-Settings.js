/* Package Manager Enhancements 1.1.0 - Options and File Permissions. No automated installation. */
(function () {
  'use strict';
  var tr = window.bspm.tr, make = window.bspm.make;
  function enhanceNativeSettings() {
    if (!/(?:[?;])area=packages(?:[;&]|$)/.test(location.href)) return;
    var match = location.href.match(/(?:[?;])sa=([^;&]+)/);
    var action = match ? decodeURIComponent(match[1]) : '';
    if (action !== 'options' && action !== 'perms' && action !== 'permissions') return;
    var content = document.querySelector('#admin_content') || document.querySelector('#admin_form_wrapper');
    if (!content || document.getElementById('bspm-settings-intro')) return;
    var isPermissions = action !== 'options';
    var intro = make('section', 'bspm-settings-intro windowbg');
    intro.id = 'bspm-settings-intro';
    intro.appendChild(make('h3', '', isPermissions ? tr('file_permissions') : tr('options')));
    intro.appendChild(make('p', '', isPermissions
      ? tr('permissions_desc')
      : tr('options_desc')));
    if (isPermissions) {
      var note = make('p', 'bspm-settings-warning', tr('permissions_warning'));
      intro.appendChild(note);
    }
    content.insertBefore(intro, content.firstChild);
    content.classList.add('bspm-settings-page');
    Array.prototype.forEach.call(content.querySelectorAll('fieldset, .cat_bar, .title_bar, .information, table.table_grid'), function(el) {
      if (el.closest('#bspm-settings-intro')) return;
      el.classList.add('bspm-settings-section');
    });
    Array.prototype.forEach.call(content.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]):not([type=submit]):not([type=button]), select, textarea'), function(el) {
      el.classList.add('bspm-settings-control');
    });
    // Only add a client-side filter to permission tables. Never hide form fields
    // or rows containing controls, as that can confuse bulk permission actions.
    if (isPermissions) {
      var tables = Array.prototype.slice.call(content.querySelectorAll('table.table_grid'));
      tables.forEach(function(table) {
        // Never filter a permissions table containing any interactive controls.
        if (table.querySelector('input, select, textarea, button')) return;
        var rows = Array.prototype.slice.call(table.querySelectorAll('tbody tr')).filter(function(tr) {return tr.querySelector('td');});
        if (rows.length < 5) return;
        var label = make('label', 'bspm-perms-filter-label', tr('find_file'));
        var input = make('input', 'bspm-settings-control');input.type='search';input.placeholder=tr('filter_paths');
        input.id = 'bspm-perms-filter-' + Array.prototype.indexOf.call(tables, table);
        label.htmlFor = input.id;
        table.parentNode.insertBefore(label,table);
        table.parentNode.insertBefore(input,table);
        input.addEventListener('input',function(){
          var query=input.value.toLocaleLowerCase().trim();
          rows.forEach(function(tr){tr.hidden=!!query && tr.textContent.toLocaleLowerCase().indexOf(query)===-1;});
        });
      });
    }
  }
  function run() { enhanceNativeSettings(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
}());
