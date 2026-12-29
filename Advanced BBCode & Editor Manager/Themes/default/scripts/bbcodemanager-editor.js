/**
 * Advanced BBCode & Editor Manager: editor enhancements
 * BoredSkull https://boredskull.net (c) 2026, ISC licence
 *
 * - Makes custom tags round-trip in WYSIWYG mode
 * - Keyboard shortcuts for custom buttons
 * - Searchable command palette (Alt+/)
 * - Mobile-friendly toolbar
 * - Icons, shortcuts, palette and / commands in Skull Composer
 */
(function () {
	'use strict';

	var cfg = {};
	var configReady = false;
	var formatsDone = false;
	var found = false;

	function readConfig() {
		if (configReady)
			return true;
		if (!window.bbmConfig)
			return false;
		cfg = window.bbmConfig;
		cfg.formats = Array.isArray(cfg.formats) ? cfg.formats : [];
		cfg.shortcuts = Array.isArray(cfg.shortcuts) ? cfg.shortcuts : [];
		cfg.icons = cfg.icons || {};
		cfg.commands = Array.isArray(cfg.commands) ? cfg.commands : [];
		cfg.txt = cfg.txt || {};
		configReady = true;
		return true;
	}

	function esc(s) {
		return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
	}

	/* WYSIWYG formats ------------------------------------------------- */

	function registerFormats() {
		// Do not mark the registry complete before the inline configuration arrives.
		if (!readConfig())
			return false;
		if (formatsDone)
			return true;
		if (!window.sceditor || !sceditor.formats || !sceditor.formats.bbcode)
			return false;

		cfg.formats.forEach(function (f) {
			var el = f.block ? 'div' : 'span';
			var def = {
				tags: {},
				isInline: !f.block,
				allowsEmpty: true,
				format: function (element, content) {
					var opt = element.getAttribute('data-bbm-option') || '';
					if (opt && /[\s\]]/.test(opt))
						opt = '"' + opt.replace(/"/g, '') + '"';

					return '[' + f.tag + (opt ? '=' + opt : '') + ']' + (f.closed ? '' : content + '[/' + f.tag + ']');
				},
				html: function (token, attrs, content) {
					var opt = attrs && attrs.defaultattr ? String(attrs.defaultattr) : '';

					return '<' + el + ' class="bbm-wysiwyg' + (f.block ? ' bbm-wysiwyg-block' : '') + '" data-bbm-tag="' + esc(f.tag) +
						'" data-bbm-option="' + esc(opt) + '" data-bbm-label="' + esc(f.label + (opt ? ': ' + opt : '')) + '">' +
						(f.closed ? '[' + esc(f.tag) + ']' : content) + '</' + el + '>';
				}
			};
			def.tags[el] = { 'data-bbm-tag': [f.tag] };
			if (f.closed)
				def.isSelfClosing = true;

			try {
				sceditor.formats.bbcode.set(f.tag, def);
			} catch (e) {}
		});

		formatsDone = true;
		return true;
	}

	/* Shortcuts --------------------------------------------------------- */

	function comboFromEvent(e) {
		var key = '';
		if (/^Key[A-Z]$/.test(e.code))
			key = e.code.slice(3).toLowerCase();
		else if (/^Digit[0-9]$/.test(e.code))
			key = e.code.slice(5);
		else if (/^Numpad[0-9]$/.test(e.code))
			key = e.code.slice(6);
		else if (/^F([1-9]|1[0-2])$/.test(e.code))
			key = e.code.toLowerCase();
		else if (e.code === 'Slash')
			key = '/';
		else
			return '';

		var mods = [];
		if (e.ctrlKey) mods.push('ctrl');
		if (e.altKey) mods.push('alt');
		if (e.shiftKey) mods.push('shift');
		if (e.metaKey) mods.push('meta');

		return mods.length ? mods.join('+') + '+' + key : '';
	}

	function clickButton(container, code) {
		var button = container.querySelector('.sceditor-button-' + code);
		if (!button || button.classList.contains('disabled'))
			return false;

		button.dispatchEvent(new MouseEvent('mousedown', { bubbles: true, cancelable: true }));
		button.click();
		return true;
	}

	/* Command palette --------------------------------------------------- */

	function openPalette(container, instance) {
		var toolbar = container.querySelector('.sceditor-toolbar');
		if (!toolbar)
			return;

		var commands = [];
		Array.prototype.forEach.call(toolbar.querySelectorAll('a.sceditor-button'), function (a) {
			var match = /sceditor-button-([\w-]+)/.exec(a.className);
			if (!match || match[1] === 'bbm_palette')
				return;
			commands.push({ code: match[1], label: a.getAttribute('title') || a.getAttribute('aria-label') || match[1] });
		});

		showPalette(commands, function () { instance.focus(); }, function (code) { clickButton(container, code); });
	}

	function showPalette(commands, focusEditor, runCommand) {
		if (document.querySelector('.bbm-palette'))
			return;

		var overlay = document.createElement('div');
		overlay.className = 'bbm-palette';
		overlay.setAttribute('role', 'dialog');
		overlay.setAttribute('aria-modal', 'true');
		overlay.setAttribute('aria-label', cfg.txt.palette || 'Commands');
		overlay.innerHTML = '<div class="bbm-palette-box"><input type="search" class="bbm-palette-input" autocomplete="off" placeholder="' +
			esc(cfg.txt.search || 'Search commands') + '" aria-controls="bbm-palette-list"><ul class="bbm-palette-list" id="bbm-palette-list" role="listbox"></ul>' +
			'<div class="bbm-palette-hint">' + esc(cfg.txt.hint || '') + '</div></div>';
		document.body.appendChild(overlay);

		var input = overlay.querySelector('input');
		var list = overlay.querySelector('ul');
		var shown = [];
		var active = 0;

		function render() {
			var q = input.value.trim().toLowerCase();
			shown = commands.filter(function (c) {
				return !q || c.label.toLowerCase().indexOf(q) !== -1 || c.code.toLowerCase().indexOf(q) !== -1;
			});
			active = Math.min(active, Math.max(0, shown.length - 1));
			list.innerHTML = shown.length ? shown.map(function (c, i) {
				return '<li role="option" data-i="' + i + '"' + (i === active ? ' class="active" aria-selected="true"' : '') + '>' + esc(c.label) + '<small>' + esc(c.code.replace(/^bbm_/, '')) + '</small></li>';
			}).join('') : '<li class="bbm-palette-empty">' + esc(cfg.txt.none || 'No matches') + '</li>';
			var el = list.querySelector('.active');
			if (el && el.scrollIntoView)
				el.scrollIntoView({ block: 'nearest' });
		}

		function close() {
			overlay.remove();
			try { focusEditor(); } catch (e) {}
		}

		function run(i) {
			var c = shown[i];
			close();
			if (c)
				setTimeout(function () { runCommand(c.code); }, 0);
		}

		input.addEventListener('input', function () { active = 0; render(); });
		input.addEventListener('keydown', function (e) {
			if (e.key === 'ArrowDown') { active = Math.min(shown.length - 1, active + 1); render(); e.preventDefault(); }
			else if (e.key === 'ArrowUp') { active = Math.max(0, active - 1); render(); e.preventDefault(); }
			else if (e.key === 'Enter') { run(active); e.preventDefault(); }
			else if (e.key === 'Escape') { close(); e.preventDefault(); }
		});
		list.addEventListener('mousedown', function (e) {
			var li = e.target.closest('li[data-i]');
			if (li) { e.preventDefault(); run(+li.getAttribute('data-i')); }
		});
		overlay.addEventListener('mousedown', function (e) {
			if (e.target === overlay) close();
		});

		render();
		input.focus();
	}

	function addPaletteButton(container, instance) {
		var toolbar = container.querySelector('.sceditor-toolbar');
		if (!toolbar || toolbar.querySelector('.sceditor-button-bbm_palette'))
			return;

		var group = document.createElement('div');
		group.className = 'sceditor-group bbm-palette-group';
		var a = document.createElement('a');
		a.className = 'sceditor-button sceditor-button-bbm_palette';
		a.href = '#';
		a.setAttribute('role', 'button');
		a.setAttribute('title', (cfg.txt.palette || 'Commands') + ' (Alt+/)');
		a.innerHTML = '<div>&#8984;</div>';
		a.addEventListener('mousedown', function (e) { e.preventDefault(); });
		a.addEventListener('click', function (e) {
			e.preventDefault();
			openPalette(container, instance);
		});
		group.appendChild(a);

		var rows = toolbar.querySelectorAll('.sceditor-row, .sceditor-toolbar-row');
		(rows.length ? rows[rows.length - 1] : toolbar).appendChild(group);
	}

	/* Per-editor setup --------------------------------------------------- */

	function getContainer(instance, textarea) {
		// SMF's SCEditor wrapper is not necessarily a descendant of the textarea's
		// parent. Use the editor's own content area first, as SMF itself does.
		try {
			var content = instance.getContentAreaContainer();
			if (content && content.closest)
				return content.closest('.sceditor-container');
		} catch (e) {}
		return textarea.parentNode && textarea.parentNode.querySelector('.sceditor-container');
	}

	function labelCustomButtons(container) {
		// SCEditor hides the inner div's text for sprite icons. A custom tag
		// without an uploaded icon otherwise looks like an empty grey button.
		var buttons = container.querySelectorAll('a.sceditor-button');
		Array.prototype.forEach.call(buttons, function (button) {
			var match = /(?:^|\s)sceditor-button-(bbm_[a-z0-9_]+)(?:\s|$)/i.exec(button.className);
			if (!match || match[1] === 'bbm_palette')
				return;
			var code = match[1];
			if (cfg.icons && cfg.icons[code])
				return;
			var div = button.querySelector('div');
			if (!div)
				return;
			var shortLabel = code.slice(4, 6).toUpperCase();
			div.textContent = shortLabel;
			div.style.setProperty('background', 'none', 'important');
			div.style.setProperty('text-indent', '0', 'important');
			div.style.setProperty('font', 'bold 10px/16px sans-serif', 'important');
			div.style.setProperty('text-align', 'center', 'important');
			div.style.setProperty('color', '#333', 'important');
			button.classList.add('bbm-button-labelled');
			if (!button.getAttribute('aria-label'))
				button.setAttribute('aria-label', button.getAttribute('title') || code.slice(4));
		});
	}

	function setup(instance, textarea) {
		var container = getContainer(instance, textarea);
		if (!container)
			return false;

		labelCustomButtons(container);

		if (cfg.mobile)
			container.classList.add('bbm-mobile');

		if (cfg.palette)
			addPaletteButton(container, instance);

		var map = {};
		cfg.shortcuts.forEach(function (s) { map[s.keys] = s.code; });

		instance.bind('keydown', function (e) {
			var combo = comboFromEvent(e);
			if (!combo)
				return;

			if (cfg.palette && combo === 'alt+/') {
				e.preventDefault();
				openPalette(container, instance);
				return false;
			}

			if (map[combo] && clickButton(container, map[combo])) {
				e.preventDefault();
				return false;
			}
		});
		return true;
	}

	/* Skull Composer ----------------------------------------------------- */

	function svg(inner) {
		return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + inner + '</svg>';
	}

	// Line icons for the BBCodes in the library, to match the composer's own.
	var ICONS = {
		alert: svg('<circle cx="12" cy="12" r="9"/><path d="M12 7.5v5.5"/><path d="M12 16.5h.01"/>'),
		info: svg('<circle cx="12" cy="12" r="9"/><path d="M12 11v5.5"/><path d="M12 7.5h.01"/>'),
		warning: svg('<path d="M12 4 2.5 20h19z"/><path d="M12 10v4.5"/><path d="M12 17.3h.01"/>'),
		success: svg('<circle cx="12" cy="12" r="9"/><path d="m8 12.5 2.8 2.8L16 9.5"/>'),
		modnote: svg('<path d="M12 3 4.5 6v5.5c0 4.6 3.1 8 7.5 9.5 4.4-1.5 7.5-4.9 7.5-9.5V6z"/><path d="M9 10.5h6"/><path d="M9 14h4"/>'),
		announce: svg('<path d="M3 10v4h3.5L17 19V5L6.5 10z"/><path d="M7 14.2 8.5 20H11l-1.2-4.4"/><path d="M20 10v4"/>'),
		panel: svg('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="m9.5 13 2.5 2.5 2.5-2.5"/>'),
		spoiler: svg('<path d="M10 5.2A10 10 0 0 1 12 5c6.5 0 10 7 10 7a17 17 0 0 1-2.6 3.5"/><path d="M6.5 6.8A17 17 0 0 0 2 12s3.5 7 10 7a10 10 0 0 0 5-1.4"/><path d="m3 3 18 18"/>'),
		progress: svg('<rect x="2" y="8" width="20" height="8" rx="4"/><path d="M6 12h6" stroke-width="3"/>'),
		box: svg('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 9h18"/><path d="M7 13.5h10"/><path d="M7 16.5h6"/>'),
		card: svg('<rect x="2" y="5" width="20" height="14" rx="2"/><rect x="5" y="8.5" width="6" height="7" rx="1"/><path d="M14 10h5"/><path d="M14 14h3.5"/>'),
		highlight: svg('<path d="m9 13 7.5-9L21 8l-8 8z"/><path d="m9 13-1.5 4.5L13 16"/><path d="M3 21h18"/>'),
		kbd: svg('<rect x="2" y="6" width="20" height="12" rx="2"/><path d="M6 10h.01"/><path d="M10 10h.01"/><path d="M14 10h.01"/><path d="M18 10h.01"/><path d="M8 14h8"/>'),
		badge: svg('<path d="M3 4h8.5l9 9-7.5 7.5-10-9.5z"/><path d="M7.5 8.5h.01"/>'),
		columns: svg('<rect x="3" y="4" width="18" height="16" rx="2"/><path d="M12 4v16"/>')
	};

	/**
	 * The composer draws a button with no image as the start of its code, which
	 * is "bbm_" for all of ours. Its "More icons" menu copies what is in the
	 * button, so putting the icon there covers both.
	 */
	function composerIcons(composer) {
		var changed = false;
		Array.prototype.forEach.call(composer.toolbar.querySelectorAll('.skc-btn[data-code^="bbm_"]'), function (button) {
			var code = button.getAttribute('data-code');
			var tag = code.slice(4);
			var own = cfg.icons[code];
			if (own && /^[a-z0-9_.-]+$/i.test(own))
				button.innerHTML = '<img src="' + esc(cfg.iconUrl + own) + '" alt="" width="16" height="16">';
			else if (Object.prototype.hasOwnProperty.call(ICONS, tag))
				button.innerHTML = ICONS[tag];
			else
				button.innerHTML = '<span class="skc-btn-text">' + esc(tag.slice(0, 2).toUpperCase()) + '</span>';
			changed = true;
		});
		// The buttons are a different width now, so let it work out again what fits.
		if (changed && typeof composer.layoutToolbar === 'function')
			composer.layoutToolbar();
	}

	var commandsAdded = false;

	function composerCommands() {
		if (commandsAdded || typeof window.SkullComposer.registerCommand !== 'function')
			return;
		commandsAdded = true;
		cfg.commands.forEach(function (c) {
			// The composer already has a /spoiler of its own.
			if (c.tag === 'spoiler')
				return;
			window.SkullComposer.registerCommand({ name: c.tag, desc: c.label, tag: c.tag, block: !!c.block, insert: c.open + '{sel}{cursor}' + c.close });
		});
	}

	function setupComposer(composer) {
		var ta = composer && composer.ta;
		if (!ta || !composer.toolbar || ta.bbmReady || !readConfig())
			return;
		ta.bbmReady = found = true;

		composerIcons(composer);
		composerCommands();

		function buttons() {
			return Array.prototype.filter.call(composer.toolbar.querySelectorAll('.skc-btn[data-code]'), function (b) { return b.__skcDef; });
		}

		function run(code) {
			var button = buttons().filter(function (b) { return b.getAttribute('data-code') === code; })[0];
			if (!button)
				return false;
			// One that's in the More menu isn't on screen, so its pop-up would have nowhere to go.
			composer.runButton(button.__skcDef, button.offsetWidth ? button : composer.moreBtn);
			return true;
		}

		var map = {};
		cfg.shortcuts.forEach(function (s) { map[s.keys] = s.code; });

		ta.addEventListener('keydown', function (e) {
			var combo = comboFromEvent(e);
			if (!combo || composer.previewing)
				return;

			if (cfg.palette && combo === 'alt+/') {
				showPalette(buttons().map(function (b) {
					return { code: b.getAttribute('data-code'), label: b.getAttribute('aria-label') || b.getAttribute('data-code') };
				}), function () { ta.focus(); }, run);
			} else if (!Object.prototype.hasOwnProperty.call(map, combo) || !run(map[combo]))
				return;

			e.preventDefault();
			e.stopImmediatePropagation();
		}, true);
	}

	// Sent by every composer as it starts, including the ones for quick edit.
	document.addEventListener('skc:ready', function (e) {
		if (e.detail && e.detail.composer)
			setupComposer(e.detail.composer);
	});

	function scan() {
		if (window.SkullComposer && typeof window.SkullComposer.instances === 'function')
			window.SkullComposer.instances().forEach(setupComposer);

		if (!window.sceditor || typeof sceditor.instance !== 'function')
			return;

		Array.prototype.forEach.call(document.querySelectorAll('textarea'), function (ta) {
			if (ta.bbmReady || ta.__skc)
				return;

			var instance = null;
			try { instance = sceditor.instance(ta); } catch (e) {}

			if (instance) {
				// Even if configuration is late, a scan should not leave blank
				// custom controls on-screen.
				var container = getContainer(instance, ta);
				if (container)
					labelCustomButtons(container);
				if (readConfig() && setup(instance, ta))
					ta.bbmReady = found = true;
			}
		});
	}

	// Formats must be registered before the editor converts its content.
	// The configuration may arrive later, so don't finalise an empty registry.
	registerFormats();

	function start() {
		readConfig();
		registerFormats();
		// Wait for the editor to appear. Once it has, look a few more times in case there's
		// another, then stop.
		var tries = 0, extra = 0;
		var timer = setInterval(function () {
			readConfig();
			registerFormats();
			scan();
			if (++tries > 60 || (formatsDone && found && ++extra > 4))
				clearInterval(timer);
		}, 250);
		scan();
	}

	if (document.readyState === 'loading')
		document.addEventListener('DOMContentLoaded', start);
	else
		start();
})();
