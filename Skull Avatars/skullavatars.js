/* Skull Avatars 1.0.0, BoredSkull https://boredskull.net, ISC (see LICENSE.txt).
   Shows SMF's avatar gallery as pictures. It drives SMF's own two lists, so saving works exactly as before,
   and the lists are still there for anyone without JavaScript. */
(function () {
	var box = document.getElementById('avatar_server_stored'),
		cat = document.getElementById('cat'),
		file = document.getElementById('file'),
		radio = document.getElementById('avatar_choice_server_stored'),
		sets = [];

	if (!box || !cat || !file || typeof files === 'undefined' || typeof avatardir === 'undefined')
		return;

	function el(tag, cls, text) {
		var e = document.createElement(tag);
		if (cls)
			e.className = cls;
		if (text)
			e.textContent = text;
		return e;
	}
	function pretty(path) {
		return path.slice(path.lastIndexOf('/') + 1).replace(/\.[^.]*$/, '').replace(/_/g, ' ');
	}

	// One set per folder. Pictures that sit loose in the avatars folder go together at the end.
	var loose = { name: skav_txt.other, folder: '', files: [] };
	Array.prototype.forEach.call(cat.options, function (o) {
		if (o.value.slice(-1) === '/') {
			var inside = files.filter(function (f) { return f.indexOf(o.value) === 0; });
			if (inside.length)
				sets.push({ name: o.text.replace(/^\[|\]$/g, ''), folder: o.value, files: inside });
		}
		else if (o.value && o.value !== 'blank.png')
			loose.files.push(o.value);
	});
	if (loose.files.length)
		sets.push(loose);
	if (!sets.length)
		return;

	var picker = el('div', 'skav'),
		tabs = el('div', 'skav_tabs'),
		grid = el('div', 'skav_grid'),
		status = el('p', 'skav_status smalltext'),
		current = null;
	tabs.setAttribute('role', 'group');
	tabs.setAttribute('aria-label', skav_txt.sets);
	status.setAttribute('aria-live', 'polite');

	// What SMF's own lists have chosen right now.
	function chosen() {
		if (cat.selectedIndex < 0)
			return '';
		var c = cat.options[cat.selectedIndex].value;
		return c.slice(-1) === '/' ? file.value : (c === 'blank.png' ? '' : c);
	}
	function mark() {
		var now = radio && radio.checked ? chosen() : '';
		grid.querySelectorAll('button').forEach(function (b) {
			b.setAttribute('aria-pressed', b.value === now ? 'true' : 'false');
		});
		status.textContent = now ? skav_txt.chosen.replace('%1$s', pretty(now)) : '';
	}
	function choose(path) {
		var slash = path.indexOf('/');
		cat.value = slash > 0 ? path.slice(0, slash + 1) : path;
		changeSel(slash > 0 ? path.slice(slash + 1) : '');
		if (radio)
			radio.checked = true;
		mark();
	}
	function show(set) {
		current = set;
		tabs.querySelectorAll('button[data-set]').forEach(function (b, i) {
			b.setAttribute('aria-pressed', sets[i] === set ? 'true' : 'false');
		});
		grid.textContent = '';
		set.files.forEach(function (path) {
			var b = el('button', 'skav_pic'), img = el('img');
			b.type = 'button';
			b.value = path;
			b.title = pretty(path);
			img.loading = 'lazy';
			img.width = img.height = 64;
			img.alt = pretty(path);
			img.src = avatardir + path.split('/').map(encodeURIComponent).join('/');
			b.appendChild(img);
			b.addEventListener('click', function () { choose(path); });
			grid.appendChild(b);
		});
		grid.scrollTop = 0;
		mark();
	}

	sets.forEach(function (set) {
		var b = el('button', 'skav_tab', set.name);
		b.type = 'button';
		b.dataset.set = '';
		b.appendChild(el('span', 'skav_count', String(set.files.length)));
		b.addEventListener('click', function () { show(set); });
		tabs.appendChild(b);
	});
	var lucky = el('button', 'skav_tab skav_random', skav_txt.random);
	lucky.type = 'button';
	lucky.addEventListener('click', function () {
		var all = [].concat.apply([], sets.map(function (s) { return s.files; })),
			path = all[Math.floor(Math.random() * all.length)],
			set = sets.filter(function (s) { return s.files.indexOf(path) > -1; })[0];
		if (set !== current)
			show(set);
		choose(path);
		// Bring it into view inside the grid, without moving the page.
		var b = grid.querySelector('[aria-pressed="true"]');
		if (b)
			grid.scrollTop = b.offsetTop - grid.clientHeight / 2 + b.clientHeight / 2;
	});
	tabs.appendChild(lucky);

	picker.appendChild(tabs);
	picker.appendChild(grid);
	picker.appendChild(status);
	box.insertBefore(picker, box.firstChild);
	box.classList.add('skav_on');

	// Start on the set the member's avatar is in.
	var now = chosen();
	show(sets.filter(function (s) { return s.files.indexOf(now) > -1; })[0] || sets[0]);
	document.querySelectorAll('input[name="avatar_choice"]').forEach(function (r) {
		r.addEventListener('change', mark);
	});
})();
