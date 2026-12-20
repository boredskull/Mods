(function () {
    'use strict';
    function init() {
        document.querySelectorAll('[data-sp-collapse]').forEach(function (button) {
            var body = document.getElementById(button.getAttribute('aria-controls'));
            if (!body) return;
            var key = 'skullportal:' + location.pathname + ':' + button.dataset.spMember + ':' + button.dataset.spSurface + ':' + button.dataset.spCollapse;
            var closed = button.dataset.default === 'closed';
            try { var saved = localStorage.getItem(key); if (saved !== null) closed = saved === 'closed'; } catch (e) {}
            function render() {
                body.hidden = closed;
                button.setAttribute('aria-expanded', String(!closed));
                button.setAttribute('aria-label', closed ? 'Expand block' : 'Collapse block');
                button.textContent = closed ? '+' : '−';
            }
            button.hidden = false; render();
            button.addEventListener('click', function () {
                closed = !closed; render();
                try { localStorage.setItem(key, closed ? 'closed' : 'open'); } catch (e) {}
            });
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
