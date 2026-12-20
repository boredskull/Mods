/* Package Manager Enhancements 1.1.0 - searching and sorting Browse Packages. No automated installation. */
(function () {
  'use strict';
  var tr = window.bspm.tr, make = window.bspm.make;
  // SMF GenericList prints its package name in the mod_name{type} column.
  // Sorting on the whole row begins with the numeric package ID and makes
  // the A-Z/Z-A controls appear broken on Browse Packages.
  function nativePackageName(row) {
    var cells = row.querySelectorAll('td');
    for (var i = 0; i < cells.length; i++) {
      if (/(?:^|\s)mod_name(?:modification|avatar|language|theme|smiley|[a-z_]*)?(?:\s|$)/i.test(cells[i].className || ''))
        return cells[i].textContent.trim().toLocaleLowerCase();
    }
    // Fallback for a third-party table template retaining SMF column order.
    return cells.length > 1 ? cells[1].textContent.trim().toLocaleLowerCase() : row.textContent.trim().toLocaleLowerCase();
  }
  function compareNativePackages(a, b, mode) {
    if (mode === 'original') return a.index - b.index;
    var delta = a.name.localeCompare(b.name, undefined, {numeric: true, sensitivity: 'base'});
    return (mode === 'reverse' ? -delta : delta) || (a.index - b.index);
  }
  function enhanceNativeBrowse() {
    if (/(?:[?;])bspm_classic=1(?:[;&#]|$)/.test(window.location.href)) return;
    if (!/(?:[?;])area=packages(?:[;&]|$)/.test(window.location.href)) return;
    if (/(?:[?;])sa=(?!browse(?:[;&]|$))/.test(window.location.href)) return;
    // Enhance SMF's existing tables in place. Never replace links, forms, buttons,
    // hidden fields, session tokens, or the package manager's action handlers.
    var tables = Array.prototype.slice.call(document.querySelectorAll('table.table_grid')).filter(function (t) {
      return /^packages_lists_/.test(t.id || '') && t.querySelector('tbody tr');
    });
    if (!tables.length || document.getElementById('bspm-native-browse')) return;
    var rows = [];
    tables.forEach(function (table) {
      table.classList.add('bspm-native-list');
      Array.prototype.forEach.call(table.querySelectorAll('tbody tr'), function (tr) {
        if (!tr.querySelector('td')) return;
        tr.classList.add('bspm-native-row');
        rows.push({row:tr, text:tr.textContent.toLocaleLowerCase(), name:nativePackageName(tr), table:table});
      });
    });
    var panel = make('section','bspm-native-panel windowbg');
    panel.id = 'bspm-native-browse';
    panel.appendChild(make('h3','', tr('browse')));
    panel.appendChild(make('p','', tr('browse_desc')));
    var stats = make('div','bspm-native-stats');
    var total = make('strong','',String(rows.length));
    stats.appendChild(total);
    stats.appendChild(make('span','', tr('rows_displayed')));
    panel.appendChild(stats);
    var controls = make('div','bspm-native-controls');
    var searchLabel = make('label','', tr('search'));
    var search = make('input'); search.type = 'search'; search.placeholder = tr('browse_placeholder');
    search.id = 'bspm-native-search'; searchLabel.htmlFor = search.id;
    var searchGroup = make('div','bspm-native-field');searchGroup.appendChild(searchLabel);searchGroup.appendChild(search);
    controls.appendChild(searchGroup);
    var sortLabel = make('label','', tr('sort_packages'));
    var sort = make('select');sort.id='bspm-native-sort';sortLabel.htmlFor=sort.id;
    [['original',tr('default_order')],['name',tr('name_asc')],['reverse',tr('name_desc')]].forEach(function (option) {
      var el=make('option','',option[1]);el.value=option[0];sort.appendChild(el);
    });
    var sortGroup=make('div','bspm-native-field');sortGroup.appendChild(sortLabel);sortGroup.appendChild(sort);
    controls.appendChild(sortGroup);panel.appendChild(controls);
    var empty=make('p','bspm-native-empty',tr('search_empty'));empty.hidden=true;panel.appendChild(empty);
    var first=tables[0];
    var headings = tables.map(function (table) {
      var heading = table.previousElementSibling;
      return heading && heading.matches('.cat_bar, .title_bar, h3, h4') ? heading : null;
    });
    // insertBefore requires its reference node to be a direct child. The
    // admin form wrapper is an ancestor on stock SMF, not a sibling.
    first.parentNode.insertBefore(panel, headings[0] || first);
    // Keep rows inside their original tables, preserving SMF grouping and form structure.
    rows.forEach(function (entry,i) {entry.index=i;});
    function update() {
      var query=search.value.trim().toLocaleLowerCase(),shown=0;
      tables.forEach(function(table) {
        var entries=rows.filter(function(e){return e.table===table;});
        entries.sort(function(a,b){return compareNativePackages(a,b,sort.value);});
        var groupVisible = 0;
        entries.forEach(function(e){
          e.row.hidden=!!query && e.text.indexOf(query)===-1;
          if(!e.row.hidden){shown++;groupVisible++;}
          e.row.parentNode.appendChild(e.row);
        });
        table.hidden = groupVisible === 0;
        var heading = headings[tables.indexOf(table)];
        if (heading) heading.hidden = table.hidden;
      });
      total.textContent=String(shown);empty.hidden=shown!==0;
    }
    search.addEventListener('input',update);sort.addEventListener('change',update);
    update();
  }
  function run() { enhanceNativeBrowse(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
}());
