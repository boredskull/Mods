(function () {
    'use strict';
    function init() {
        var form = document.getElementById('skullportal-sort-form');
        if (!form) return;
        var dragged = null;
        function refresh() {
            form.querySelectorAll('.skullportal-sort-list').forEach(function (list) {
                list.querySelectorAll('li input[type=hidden]').forEach(function (input) { input.name = 'ids[' + list.dataset.position + '][]'; });
                list.querySelectorAll('[data-target]').forEach(function (select) { select.value = ''; });
            });
        }
        form.addEventListener('dragstart', function (e) {
            var li = e.target.closest('.skullportal-sort-item');
            if (li && e.dataTransfer) { dragged = li; e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData('text/plain', 'skullportal'); }
        });
        form.addEventListener('dragend', function () { dragged = null; });
        form.addEventListener('dragover', function (e) { if (dragged && e.target.closest('.skullportal-sort-list')) e.preventDefault(); });
        form.addEventListener('drop', function (e) {
            var list = e.target.closest('.skullportal-sort-list');
            if (!list || !dragged) return;
            e.preventDefault(); var item = e.target.closest('.skullportal-sort-item');
            if (item === dragged) return;
            if (item) list.insertBefore(dragged, item); else list.appendChild(dragged);
            dragged = null; refresh();
        });
        form.addEventListener('change', function (e) {
            if (!e.target.matches('[data-target]')) return;
            var li = e.target.closest('li');
            var list = Array.prototype.find.call(form.querySelectorAll('.skullportal-sort-list'), function (el) { return el.dataset.position === e.target.value; });
            if (li && list) { list.appendChild(li); refresh(); e.target.focus(); }
        });
        form.addEventListener('click', function (e) {
            var btn = e.target.closest('[data-move]'); if (!btn) return;
            var li = btn.closest('li'), list = li.parentNode;
            if (btn.dataset.move === 'up' && li.previousElementSibling) list.insertBefore(li, li.previousElementSibling);
            if (btn.dataset.move === 'down' && li.nextElementSibling) list.insertBefore(li.nextElementSibling, li);
            refresh(); btn.focus();
        });
        form.addEventListener('submit', refresh);
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
