/* Package Manager Enhancements 1.1.0 - the dashboard. No automated installation. */
(function () {
  'use strict';
  function enhanceDashboard() {
    var root = document.getElementById('bspm');
    if (!root) return;
    var search = document.getElementById('bspm-search');
    var filter = document.getElementById('bspm-filter');
    var sort = document.getElementById('bspm-sort');
    var body = document.querySelector('#bspm-table tbody');
    if (!search || !filter || !body) return;
    var rows = Array.prototype.slice.call(body.querySelectorAll('tr'));
    var cards = Array.prototype.slice.call(root.querySelectorAll('.bspm-summary [data-bspm-filter]'));
    var shortcuts = Array.prototype.slice.call(root.querySelectorAll('.bspm-pending [data-bspm-filter]'));
    var reset = document.getElementById('bspm-reset-filter');
    var panel = document.getElementById('bspm-packages');
    function chooseFilter(value, moveToLibrary) {
      if (!Array.prototype.some.call(filter.options, function(o) {return o.value === value;})) value = 'all';
      filter.value = value;
      update();
      if (moveToLibrary && panel) {
        if (typeof panel.scrollIntoView === 'function') panel.scrollIntoView({block:'start', behavior:'smooth'});
      }
    }
    cards.concat(shortcuts).forEach(function(el) {
      el.addEventListener('click',function(event) {event.preventDefault();chooseFilter(el.dataset.bspmFilter,true);});
    });
    if (reset) reset.addEventListener('click',function() {search.value='';chooseFilter('all',false);});
    function update() {
      var q = search.value.trim().toLocaleLowerCase();
      var f = filter.value, visible = 0;
      cards.forEach(function(card){
        var active = card.dataset.bspmFilter === f;
        card.setAttribute('aria-pressed', active ? 'true' : 'false');
        card.classList.toggle('bspm-stat-active', active);
      });
      if (panel) panel.dataset.activeFilter = f;
      rows.sort(function (a,b) {
        if (sort.value === 'status') return a.dataset.bspmStatus.localeCompare(b.dataset.bspmStatus) || a.dataset.bspmName.localeCompare(b.dataset.bspmName);
        var d = a.dataset.bspmName.localeCompare(b.dataset.bspmName);
        return sort.value === 'name-desc' ? -d : d;
      });
      rows.forEach(function(row) {
        var matched = (!q || row.dataset.bspmName.includes(q)) && (f === 'all' || f === row.dataset.bspmStatus);
        row.hidden = !matched; if (matched) visible++;
        body.appendChild(row);
      });
      document.getElementById('bspm-empty').hidden = visible > 0;
    }
    search.addEventListener('input', update); filter.addEventListener('change', update); sort.addEventListener('change', update);
    update();
  }
  function run() { enhanceDashboard(); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
}());
