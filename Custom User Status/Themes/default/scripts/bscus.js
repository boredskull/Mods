/* Custom User Status 1.2.1 - BoredSkull. Emoji chooser, live preview and characters left. Loaded only where a status is set. */
(function () {
	'use strict';
	var c = window.bscus_config || {};
	var sets = [
		'😀 😃 😄 😁 😆 😅 🤣 😂 🙂 🙃 😉 😊 😇 🥰 😍 🤩 😘 😋 😛 😜 🤪 😝 🤑 🤗 🤭 🤫 🤔 🤐 🤨 😐 😑 😶 😏 😒 🙄 😬 😌 😔 😪 🤤 😴 😷 🤒 🤕 🤢 🤮 🤧 🥵 🥶 🥴 😵 🤯 🤠 🥳 😎 🤓 🧐 😕 😟 🙁 😮 😯 😲 😳 🥺 😧 😨 😰 😥 😢 😭 😱 😖 😣 😞 😓 😩 😫 🥱 😤 😡 😠 🤬 😈 💀 💩 🤡 👻 👽 🤖',
		'👋 👌 ✌️ 🤞 🤘 🤙 👍 👎 👊 👏 🙌 🙏 💪 🧠 👀 ❤️ 🧡 💛 💚 💙 💜 🖤 🤍 💔 💖 💤 💥 💯 ✨ 🔥 ⭐ 🌟 💬',
		'🐶 🐱 🐭 🐰 🦊 🐻 🐼 🐨 🦁 🐸 🐵 🐔 🐧 🦉 🦄 🐝 🦋 🐢 🐙 🐬 🐳 🌵 🌲 🌴 🍀 🍂 🌸 🌻 🌙 ☀️ ⛅ 🌧️ ⛈️ ❄️ ☃️ 🌈 🌊',
		'☕ 🍵 🍺 🍷 🥂 🥤 🍎 🍌 🍓 🍕 🍔 🍟 🌮 🍜 🍣 🍞 🧀 🍪 🎂 🍰 🍫 🍿',
		'⚽ 🏀 🏈 🎾 🏃 🚴 🏊 🏋️ 🧘 🎮 🎲 🧩 🎯 🎨 🎬 🎤 🎧 🎸 🎹 📷 🎉 🎁 🏆 🎣 🏕️ 🏖️ ✈️ 🚗 🚲 🚆 🗺️ 🏠',
		'💼 📅 📚 📝 💻 📱 ☎️ 🔕 🔔 ⏰ ⏳ 🔒 🔑 🛠️ 🔧 💡 🧪 🩺 💊 🛒 💰 📦 🚧 ⛔ ✅ ❌ ❓ ❗ 🆘 🎓'
	];

	/* Emoji chooser: a button next to every emoji box. */
	var box, target;
	function close() { if (box) box.hidden = true; if (target) target.nextElementSibling.setAttribute('aria-expanded', 'false'); }
	function build() {
		box = document.createElement('div');
		box.className = 'bscus-chooser';
		box.setAttribute('role', 'dialog');
		box.setAttribute('aria-label', c.pick);
		sets.forEach(function (set, i) {
			var h = document.createElement('strong'), g = document.createElement('div');
			h.textContent = (c.groups || [])[i] || '';
			set.split(' ').forEach(function (e) {
				var b = document.createElement('button');
				b.type = 'button';
				b.textContent = e;
				g.appendChild(b);
			});
			box.appendChild(h);
			box.appendChild(g);
		});
		box.addEventListener('click', function (ev) {
			if (ev.target.tagName !== 'BUTTON') return;
			target.value = ev.target.textContent;
			target.dispatchEvent(new Event('input', {bubbles: true}));
			close();
			target.focus();
		});
		document.addEventListener('keydown', function (ev) { if (ev.key === 'Escape' && !box.hidden) { close(); target.nextElementSibling.focus(); } });
		document.addEventListener('click', function (ev) { if (!box.hidden && !box.contains(ev.target) && !ev.target.classList.contains('bscus-open')) close(); });
		document.body.appendChild(box);
		box.hidden = true;
	}
	document.querySelectorAll('[data-bscus-emoji]').forEach(function (input) {
		var b = document.createElement('button');
		b.type = 'button';
		b.className = 'button bscus-open';
		b.textContent = '☺';
		b.title = c.pick;
		b.setAttribute('aria-label', c.pick);
		b.setAttribute('aria-expanded', 'false');
		b.addEventListener('click', function () {
			if (!box) build();
			if (!box.hidden && target === input) { close(); return; }
			close();
			target = input;
			box.hidden = false;
			b.setAttribute('aria-expanded', 'true');
			var r = b.getBoundingClientRect(), page = document.documentElement;
			box.style.left = Math.max(8, Math.min(r.left, page.clientWidth - box.offsetWidth - 8)) + window.pageXOffset + 'px';
			box.style.top = r.bottom + window.pageYOffset + 4 + 'px';
			box.querySelector('button').focus({preventScroll: true});
		});
		input.insertAdjacentElement('afterend', b);
	});

	/* The editor. */
	var f = document.getElementById('bscus_form');
	if (!f) return;
	var $ = function (id) { return document.getElementById(id); };
	var emoji = $('bscus_emoji'), text = $('bscus_text'), clear = $('bscus_clear_after'), date = $('bscus_date'), away = $('bscus_away'), count = $('bscus_count'), prev = $('bscus_preview');
	function add(to, tag, cls, value) { var e = document.createElement(tag); e.className = cls; e.textContent = value; to.appendChild(e); return e; }
	function paint(e, color) {
		var m = /^#(..)(..)(..)$/.exec(color), l = 0;
		if (!m) return;
		[0.2126, 0.7152, 0.0722].forEach(function (w, i) { var v = parseInt(m[i + 1], 16) / 255; l += w * (v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4)); });
		e.style.background = e.style.borderColor = color;
		e.style.color = l > 0.179 ? '#000' : '#fff';
	}
	function update() {
		var left = c.max - Array.from(text.value.trim().replace(/\s+/g, ' ')).length;
		count.textContent = c.left.replace('%d', left);
		count.className = left < 0 ? 'bscus-count bscus-over' : 'bscus-count';
		date.hidden = clear.value !== 'date';
		date.required = clear.value === 'date';
		var line = (emoji.value.trim() + ' ' + text.value.trim()).trim(), isAway = away && away.checked;
		var mood = f.querySelector('[name=mood]:checked'), color = f.querySelector('[name=color]:checked');
		prev.textContent = '';
		if (line === '' && !isAway && !(mood && mood.dataset.label)) { add(prev, 'em', '', c.empty); return; }
		var status = add(prev, 'div', 'bscus-status' + (isAway ? ' bscus-is-away' : ''), '');
		if (c.label) add(status, 'strong', '', c.label);
		if (mood && mood.dataset.label)
			paint(add(status, 'span', 'bscus-mood', mood.dataset.label), (color && (color.value === 'own' ? f.elements.own_color.value : color.value)) || mood.dataset.color);
		if (line !== '' || isAway) {
			var t = add(status, 'div', 'bscus-status-text', line);
			if (isAway) { if (line !== '') t.appendChild(document.createTextNode(' ')); add(t, 'span', 'bscus-away', c.away); }
		}
	}
	if (f.elements.own_color)
		f.elements.own_color.addEventListener('input', function () { f.querySelector('[name=color][value=own]').checked = true; });
	['input', 'change'].forEach(function (ev) { f.addEventListener(ev, update); });
	update();
})();
