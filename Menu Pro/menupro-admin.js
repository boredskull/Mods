/* MenuPro 1.3.0: drag an entry before, after or into another one. Its arrow buttons do the same without a mouse. */
(function () {
	'use strict';
	var form = document.getElementById('mp-form'), tree = form && form.querySelector('.mp-tree'), moving = null, over = null, where = '';
	if (!tree) return;

	function clear() {
		if (over) over.classList.remove('mp-before', 'mp-after', 'mp-inside');
		over = null;
	}
	function field(name, value) {
		var f = document.createElement('input');
		f.type = 'hidden'; f.name = name; f.value = value;
		form.appendChild(f);
	}
	tree.addEventListener('dragstart', function (e) {
		moving = e.target.closest('.mp-row');
		if (!moving) return;
		e.dataTransfer.effectAllowed = 'move';
		e.dataTransfer.setData('text/plain', moving.dataset.id);
		setTimeout(function () { if (moving) moving.classList.add('mp-moving'); }, 0);
	});
	tree.addEventListener('dragover', function (e) {
		var row = e.target.closest('.mp-row');
		if (!moving || !row) return;
		clear();
		// Never into its own branch.
		if (moving.parentNode.contains(row)) return;
		e.preventDefault();
		var box = row.getBoundingClientRect(), y = (e.clientY - box.top) / box.height;
		where = y < .3 ? 'before' : y > .7 ? 'after' : 'inside';
		over = row;
		row.classList.add('mp-' + where);
	});
	tree.addEventListener('drop', function (e) {
		if (!moving || !over) return;
		e.preventDefault();
		var target = over.dataset.id, id = moving.dataset.id;
		form.querySelector('[name=target]').disabled = true;
		field('target', target);
		field('do', where + ' ' + id);
		form.submit();
	});
	tree.addEventListener('dragend', function () {
		if (moving) moving.classList.remove('mp-moving');
		moving = null;
		clear();
	});
})();
