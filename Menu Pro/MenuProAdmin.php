<?php
/** MenuPro: the editor, Admin » Configuration » Modification Settings » MenuPro. */
if (!defined('SMF'))
	die('No direct access.');

const MENUPRO_URL = 'action=admin;area=modsettings;sa=menupro';
const MENUPRO_ICONS = array('boards', 'home', 'calendar', 'members', 'people', 'mlist', 'membergroups', 'search', 'stats', 'features', 'posts', 'recent_posts', 'replies', 'poll', 'news', 'mail', 'personal_message',
	'help', 'support', 'like', 'smiley', 'sticky', 'attachment', 'folder', 'packages', 'paid', 'themes', 'languages', 'time_online', 'history', 'www', 'notify_button', 'security', 'settings', 'admin', 'moderate', 'login', 'regcenter', 'none');

function menuProAdmin($return_config = false)
{
	global $context, $txt, $smcFunc, $scripturl, $sourcedir, $user_info, $modSettings, $language;
	if ($return_config)
		return array();
	isAllowedTo('admin_forum');
	require_once $sourcedir . '/MenuProMenu.php';
	require_once $sourcedir . '/MenuProStore.php';
	loadTemplate('MenuPro');
	loadCSSFile('menupro-admin.css', array('default_theme' => true, 'minimize' => true), 'menupro_admin');
	$context['page_title'] = $txt['mp_name'];
	$context['sub_template'] = 'menupro';
	$context['mp_base'] = $scripturl . '?' . MENUPRO_URL;
	$context['mp_session'] = $context['session_var'] . '=' . $context['session_id'];
	// Have SMF build its menu afresh for this page, so that every button is seen even when the forum keeps its menu in the cache.
	$context['mp_page'] = true;
	$modSettings['settings_updated'] = time();

	$request = $smcFunc['db_query']('', 'SELECT draft, live, revision FROM {db_prefix}menupro WHERE id = 1', array());
	$state = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if (!$state)
		fatal_lang_error('mp_storage', false);
	// A draft that can't be read is no reason to lock anybody out: start from the published menu.
	$draft = json_decode((string) $state['draft'], true);
	$context['mp_broken'] = !is_array($draft);
	$live = MenuProStore::normalise(json_decode((string) $state['live'], true));
	$draft = $context['mp_broken'] ? $live : MenuProStore::normalise($draft);

	$groups = array(0 => $txt['mp_regular']);
	$request = $smcFunc['db_query']('', 'SELECT id_group, group_name FROM {db_prefix}membergroups ORDER BY min_posts, group_name', array());
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$groups[(int) $row['id_group']] = MenuProStore::emoji(html_entity_decode($row['group_name'], ENT_QUOTES, 'UTF-8'));
	$smcFunc['db_free_result']($request);

	// Draft preview on the forum (administrators only, this session only).
	if (isset($_GET['mp_preview']))
	{
		checkSession('get');
		if ($_GET['mp_preview'])
			$_SESSION['mp_preview'] = true;
		else
			unset($_SESSION['mp_preview']);
		redirectexit($_GET['mp_preview'] ? '' : MENUPRO_URL);
	}
	// Download the draft as JSON, for backups and moving a menu to another forum.
	if (isset($_GET['mp_export']))
	{
		checkSession('get');
		menuProSend($draft);
	}

	// Labels in the forum's other languages, if it has any.
	$context['mp_languages'] = array();
	foreach (getLanguages() as $key => $lang)
		if ($key !== $language)
			$context['mp_languages'][$key] = $lang['name'];

	if (isset($_POST['mp_write']))
	{
		checkSession('post');
		validateToken('mp-edit');
		if ((string) $state['revision'] !== menuProField('revision'))
			fatal_lang_error('mp_conflict', false);
		menuProWrite($draft, $live, (int) $state['revision'], $groups);
	}
	createToken('mp-edit');

	$context['mp_draft'] = $draft;
	$context['mp_items'] = MenuProStore::links($draft);
	$context['mp_rules'] = $draft['_rules'] ?? array();
	$context['mp_groups'] = $groups;
	$context['mp_revision'] = $state['revision'];
	$context['mp_changed'] = MenuProStore::encode($draft) !== MenuProStore::encode($live);
	$context['mp_previewing'] = MenuPro::previewing();
	$context['mp_last'] = isset($_GET['last']) && MenuProStore::isId($_GET['last']) ? $_GET['last'] : '';

	$edit = isset($_GET['edit']) && is_string($_GET['edit']) ? $_GET['edit'] : '';
	if (isset($context['mp_items'][$edit]))
	{
		$context['mp_edit'] = $edit;
		$context['mp_item'] = $context['mp_items'][$edit];
		$context['sub_template'] = 'menupro_link';
	}
	elseif (isset($_GET['add']))
	{
		$context['mp_edit'] = '';
		$context['mp_item'] = array('parent' => MenuProStore::isId($_GET['add']) ? $_GET['add'] : '') + MenuProStore::blank();
		$context['sub_template'] = 'menupro_link';
	}
	elseif ($edit !== '' && MenuProStore::isId($edit) && (isset(menuProKnown()[$edit]) || isset($context['mp_rules'][$edit])))
	{
		$context['mp_edit'] = $edit;
		$context['mp_item'] = $context['mp_rules'][$edit] ?? array();
		$context['sub_template'] = 'menupro_existing';
	}
	else
	{
		loadJavaScriptFile('menupro-admin.js', array('default_theme' => true, 'defer' => true, 'minimize' => true), 'menupro_admin');
		$context['mp_history'] = array();
		$request = $smcFunc['db_query']('', 'SELECT h.id_history, h.published_at, m.real_name FROM {db_prefix}menupro_history AS h LEFT JOIN {db_prefix}members AS m ON (m.id_member = h.id_member) ORDER BY h.id_history DESC', array());
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$context['mp_history'][] = $row;
		$smcFunc['db_free_result']($request);
	}
	if (isset($context['mp_item']['start']))
		foreach (array('start', 'end') as $field)
			$context['mp_item'][$field] = menuProTime($context['mp_item'][$field], false);
	if ($context['sub_template'] !== 'menupro')
		addInlineJavaScript('
	(function () {
		var a = document.getElementById("mp-audience"), g = document.getElementById("mp-groups"), i = document.getElementById("mp-icon"), s = document.getElementById("mp-icon-now"),
			e = document.querySelector("[name=emoji]");
		function groups() { g.hidden = a.value !== "groups"; g.previousElementSibling.hidden = g.hidden; }
		function icon() { s.className = "main_icons " + i.value; s.style.display = i.value === "none" || i.value === "" || e.value ? "none" : ""; }
		a.addEventListener("change", groups); groups();
		i.addEventListener("change", icon); e.addEventListener("input", icon); icon();
	})();', true);
}

/** Dates are kept in UTC, and shown and typed in the administrator's own time zone. */
function menuProTime($value, $toUtc)
{
	if ($value === '')
		return '';
	$utc = new DateTimeZone('UTC');
	$own = new DateTimeZone(getUserTimezone());
	$date = DateTime::createFromFormat('!Y-m-d\TH:i', $value, $toUtc ? $own : $utc);
	return $date ? $date->setTimezone($toUtc ? $utc : $own)->format('Y-m-d\TH:i') : '';
}

function menuProField($key)
{
	return isset($_POST[$key]) && is_string($_POST[$key]) ? trim(MenuProStore::emoji($_POST[$key])) : '';
}

/* ---------------------------------------------------------------- What there is to arrange */

/** Called once SMF and every mod have registered their buttons: remembers them, and prepares the tree for the template. */
function menuProCapture()
{
	global $context, $user_info;
	$registered = isset($context['mp_registered_buttons']) ? $context['mp_registered_buttons'] : array();
	unset($context['mp_registered_buttons']);
	$slim = function ($buttons, $depth) use (&$slim) {
		$list = array();
		foreach ($buttons as $key => $button)
			if ((string) $key !== '' && is_array($button))
			{
				$title = isset($button['title']) ? trim(MenuProStore::emoji(html_entity_decode(strip_tags($button['title']), ENT_QUOTES, 'UTF-8'))) : '';
				$list[$key] = array('title' => MenuProMenu::escape($title === '' ? $key : $title), 'sub_buttons' => $depth < 3 && !empty($button['sub_buttons']) ? $slim($button['sub_buttons'], $depth + 1) : array());
			}
		return $list;
	};
	$_SESSION['mp_buttons'] = array_replace_recursive($slim($context['menu_buttons'], 1), $slim($registered, 1));
	// Keep the order in which they were registered.
	$_SESSION['mp_buttons'] = array_replace(array_intersect_key($slim($registered, 1), $_SESSION['mp_buttons']), $_SESSION['mp_buttons']);
	// What this administrator has in the menu right now; a log in button, say, is only for guests.
	$context['mp_seen'] = (new MenuProMenu($context['menu_buttons'], array(), array('groups' => array()), ''))->nodes;
	if (isset($context['mp_draft']))
		$context['mp_menu'] = menuProBuild($context['mp_draft']);
}

/** The whole draft, hidden entries included. */
function menuProBuild($draft)
{
	return new MenuProMenu(isset($_SESSION['mp_buttons']) ? $_SESSION['mp_buttons'] : array(), MenuProStore::compile($draft), array('groups' => array(), 'language' => ''), '', true);
}

/** Every entry of SMF's and mods', by id. */
function menuProKnown()
{
	return menuProBuild(array())->nodes;
}

/** Notes the order of every parent whose entries are no longer where they would be of their own accord. */
function menuProLayout(&$draft, $menu)
{
	$plain = $draft;
	unset($plain['_moves'], $plain['_layout']);
	$before = menuProBuild($plain);
	$old = $draft['_layout'] ?? array();
	$layout = array();
	foreach (array_unique(array_merge(array_keys($menu->kids), array_keys($before->kids))) as $parent)
	{
		$now = $menu->kids[$parent] ?? array();
		if ($now !== ($before->kids[$parent] ?? array()) && $now)
			$layout[$parent] = $now;
	}
	// Places of entries that aren't here now, because their mod is switched off for a while, are kept.
	foreach ($old as $parent => $list)
	{
		$previous = null;
		foreach ($list as $id)
		{
			if (!isset($menu->nodes[$id]) && (isset($layout[$parent]) || !isset($menu->nodes[$parent])) && strpos($id, 'mp_') !== 0)
			{
				$mine = $layout[$parent] ?? array();
				$at = $previous === null ? 0 : array_search($previous, $mine, true) + 1;
				array_splice($mine, $at, 0, array($id));
				$layout[$parent] = $mine;
			}
			if (in_array($id, $layout[$parent] ?? array(), true))
				$previous = $id;
		}
	}
	unset($draft['_moves'], $draft['_layout']);
	if ($layout)
		$draft['_layout'] = $layout;
}

/** Back to where it belongs by itself. */
function menuProUnplace(&$draft, $id)
{
	// Moves from older versions first have to become an order, or taking one out would shift the others.
	if (!empty($draft['_moves']))
		menuProLayout($draft, menuProBuild($draft));
	foreach ($draft['_layout'] ?? array() as $parent => $list)
		if (!($draft['_layout'][$parent] = array_values(array_diff($list, array($id)))))
			unset($draft['_layout'][$parent]);
	if (empty($draft['_layout']))
		unset($draft['_layout']);
}

/* ---------------------------------------------------------------- Changing it */

function menuProWrite($draft, $live, $revision, $groups)
{
	global $smcFunc, $user_info;
	$parts = explode(' ', menuProField('do'), 2);
	$operation = $parts[0];
	$id = $parts[1] ?? '';
	$last = $id;
	$set = array();
	$params = array('revision' => $revision);
	// Ticked entries, or the one whose own button was pressed.
	$ids = $id !== '' ? array($id) : array_values(array_unique(array_filter((array) ($_POST['source'] ?? array()), 'is_string')));
	$links = MenuProStore::links($draft);

	if ($operation === 'publish')
	{
		$json = MenuProStore::encode($draft);
		$set = array('live' => $json, 'draft' => $json);
	}
	elseif ($operation === 'discard')
		$draft = $live;
	elseif ($operation === 'original')
		$draft = array_diff_key($draft, array('_layout' => 1, '_moves' => 1));
	elseif ($operation === 'restore')
	{
		$request = $smcFunc['db_query']('', 'SELECT menu FROM {db_prefix}menupro_history WHERE id_history = {int:id}', array('id' => (int) $id));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if (!$row || !is_array($old = json_decode($row[0], true)))
			fatal_lang_error('mp_missing', false);
		$draft = MenuProStore::normalise($old);
		$last = '';
	}
	elseif ($operation === 'import')
		$draft = menuProReadImport($groups);
	elseif ($operation === 'save' || $operation === 'saveas')
	{
		if ($id !== '' && !isset($links[$id]))
			fatal_lang_error('mp_missing', false);
		$item = menuProReadItem($groups);
		$old = $links[$id] ?? null;
		if ($operation === 'saveas' || $id === '')
		{
			$id = 'mp_' . bin2hex(random_bytes(8));
			$old = null;
		}
		$item['rank'] = $old ? $old['rank'] : 10 + max(array_merge(array(0), array_column($links, 'rank')));
		if ($old)
		{
			// Under the same entry as before it stays exactly where it is. Somewhere else it goes to the end.
			if (menuProBuild($draft)->parentOf($id) !== $item['parent'])
				menuProUnplace($draft, $id);
			elseif ($old['parent'] === $item['parent'])
				$item['before'] = $old['before'];
		}
		$draft = array($id => $item) + $draft;
		// Format marker and order are put right when it is read again.
		$draft = MenuProStore::normalise($draft);
		$menu = menuProBuild($draft);
		if (!isset($menu->nodes[$id]) || $menu->depth($id) + $menu->height($id) - 1 > MenuProMenu::DEPTH)
			fatal_lang_error('mp_tree_error', false);
		$last = $id;
	}
	elseif ($operation === 'change')
	{
		if (!isset(menuProKnown()[$id]) && !isset($draft['_rules'][$id]))
			fatal_lang_error('mp_missing', false);
		$rule = array_intersect_key($draft['_rules'][$id] ?? array(), array('hidden' => 1));
		if (menuProField('title') !== '')
			$rule['title'] = menuProLabel(menuProField('title'));
		if (($titles = menuProTitles()) && !isset($rule['title']))
			fatal_lang_error('mp_title_first', false);
		if ($titles)
			$rule['titles'] = $titles;
		if (($icon = menuProIcon(true)) !== '')
			$rule['icon'] = $icon;
		$who = menuProAudience(array('audience' => menuProField('audience'), 'groups' => $_POST['groups'] ?? array()), $groups);
		if ($who['audience'] !== 'all')
			$rule += $who;
		$draft['_rules'][$id] = $rule;
	}
	elseif (in_array($operation, array('hide', 'show', 'delete', 'reset'), true))
	{
		if (!$ids)
			fatal_lang_error('mp_select_items', false);
		$known = menuProKnown();
		foreach ($ids as $one)
		{
			$own = isset($links[$one]);
			if (!$own && !isset($known[$one]) && !isset($draft['_rules'][$one]))
				fatal_lang_error('mp_missing', false);
			if ($operation === 'delete')
			{
				// Only your own links can be deleted; the rest belongs to SMF or a mod, and is hidden instead.
				if (!$own)
				{
					$draft['_rules'][$one]['hidden'] = 1;
					continue;
				}
				foreach ($links as $key => $item)
					if ($item['parent'] === $one)
						fatal_lang_error('mp_has_children', false);
				if (count(menuProBuild($draft)->kids[$one] ?? array()))
					fatal_lang_error('mp_has_children', false);
				menuProUnplace($draft, $one);
				unset($draft[$one], $links[$one]);
				$last = '';
			}
			elseif ($operation === 'reset')
			{
				unset($draft['_rules'][$one]);
				menuProUnplace($draft, $one);
			}
			elseif ($own)
				$draft[$one]['enabled'] = $operation === 'show';
			elseif ($operation === 'hide')
				$draft['_rules'][$one]['hidden'] = 1;
			else
				unset($draft['_rules'][$one]['hidden']);
		}
	}
	elseif (in_array($operation, array('up', 'down', 'in', 'out', 'before', 'after', 'inside'), true))
	{
		if (!$ids)
			fatal_lang_error('mp_select_items', false);
		$menu = menuProBuild($draft);
		$target = menuProField('target');
		// Each goes straight after the same entry, so the last one goes first.
		foreach ($operation === 'after' ? array_reverse($ids) : $ids as $one)
		{
			if (!isset($menu->nodes[$one]))
				fatal_lang_error('mp_missing', false);
			$parent = $menu->parentOf($one);
			$row = $menu->kids[$parent];
			$at = array_search($one, $row, true);
			$moved = false;
			if ($operation === 'up')
				$moved = $at === 0 || $menu->move($one, 'before', $row[$at - 1]);
			elseif ($operation === 'down')
				$moved = $at === count($row) - 1 || $menu->move($one, 'after', $row[$at + 1]);
			elseif ($operation === 'in')
				$moved = $at > 0 && $menu->move($one, 'inside', $row[$at - 1]);
			elseif ($operation === 'out')
				$moved = $parent !== '' && $menu->move($one, 'after', $parent);
			else
				$moved = $menu->move($one, $operation, $target);
			if (!$moved)
				fatal_lang_error('mp_move_error', false);
			$last = $one;
		}
		menuProLayout($draft, $menu);
	}
	else
		fatal_lang_error('mp_invalid', false);

	if (isset($draft['_rules']) && !($draft['_rules'] = array_filter($draft['_rules'])))
		unset($draft['_rules']);
	if (!$set)
		$set = array('draft' => MenuProStore::encode(MenuProStore::normalise($draft)));
	$update = array();
	foreach ($set as $column => $json)
	{
		if (strlen($json) > 60000)
			fatal_lang_error('mp_size_error', false);
		$update[] = $column . ' = {string:' . $column . '}';
		$params[$column] = $json;
	}
	$smcFunc['db_query']('', 'UPDATE {db_prefix}menupro SET ' . implode(', ', $update) . ', revision = revision + 1 WHERE id = 1 AND revision = {int:revision}', $params);
	if ($smcFunc['db_affected_rows']() !== 1)
		fatal_lang_error('mp_conflict', false);
	if ($operation === 'publish')
	{
		MenuProStore::remember($set['live'], time(), $user_info['id']);
		updateSettings(array('mp_live' => MenuProStore::live($draft)));
	}
	redirectexit(MENUPRO_URL . ($last !== '' && MenuProStore::isId($last) ? ';last=' . $last . '#mp-' . strtr($last, '/%', '__') : ''));
}

/* ---------------------------------------------------------------- Reading what was typed */

function menuProLabel($title)
{
	global $smcFunc;
	if ($title === '' || $smcFunc['strlen']($title) > 80)
		fatal_lang_error('mp_label_error', false);
	return $title;
}

function menuProTitles($typed = null)
{
	global $context;
	$titles = array();
	foreach ($typed === null ? (array) ($_POST['titles'] ?? array()) : (array) $typed as $lang => $title)
		if (is_string($title) && ($title = trim(MenuProStore::emoji($title))) !== '' && ($typed !== null ? preg_match('~^[\w-]{1,40}$~D', (string) $lang) : isset($context['mp_languages'][$lang])))
			$titles[$lang] = menuProLabel($title);
	return $titles;
}

function menuProIcon($optional = false, $icon = null)
{
	global $smcFunc;
	if ($icon === null)
	{
		$emoji = menuProField('emoji');
		$icon = $emoji !== '' ? 'e:' . $emoji : menuProField('icon');
	}
	if (strpos($icon, 'e:') === 0 && $smcFunc['strlen'](substr($icon, 2)) <= 12 && !preg_match('~[<>&\w]~', substr($icon, 2)))
		return $icon;
	if (($optional && $icon === '') || in_array($icon, MENUPRO_ICONS, true) || in_array($icon, array('signup'), true))
		return $icon;
	fatal_lang_error('mp_icon_error', false);
}

function menuProAudience($item, $groups)
{
	if (!in_array($item['audience'], array('all', 'members', 'guests', 'groups'), true))
		fatal_lang_error('mp_invalid', false);
	$chosen = array();
	if ($item['audience'] === 'groups')
	{
		// Preserve IDs of real groups only. Never broaden an empty selection.
		foreach ((array) $item['groups'] as $group)
			if ((is_int($group) || (is_string($group) && ctype_digit($group))) && isset($groups[(int) $group]))
				$chosen[(int) $group] = (int) $group;
		if (!$chosen)
			fatal_lang_error('mp_group_error', false);
	}
	return array('audience' => $item['audience'], 'groups' => array_values($chosen));
}

function menuProReadItem($groups)
{
	$item = MenuProStore::blank();
	foreach (array('title', 'url', 'parent', 'audience', 'start', 'end') as $field)
		$item[$field] = menuProField($field);
	$item['icon'] = menuProIcon();
	$item['titles'] = menuProTitles();
	$item['enabled'] = isset($_POST['enabled']);
	$item['newtab'] = isset($_POST['newtab']);
	$item['groups'] = $_POST['groups'] ?? array();
	foreach (array('start', 'end') as $field)
		if ($item[$field] !== '')
		{
			menuProCheckDate($item[$field]);
			$item[$field] = menuProTime($item[$field], true);
		}
	return menuProCheckItem($item, $groups);
}

function menuProCheckDate($value)
{
	$date = DateTime::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
	if (!$date || $date->format('Y-m-d\TH:i') !== $value)
		fatal_lang_error('mp_date_error', false);
}

function menuProValidUrl($url)
{
	if (strlen($url) > 1500 || preg_match('~[\x00-\x20\x7f<>"\x27]|\\\\~', $url))
		return false;
	// Without a destination it is a heading.
	if ($url === '')
		return true;
	if ($url[0] === '?')
		return strlen($url) > 1;
	// Site-relative paths such as /gallery/ (but not //host, which would leave the site).
	if ($url[0] === '/')
		return !isset($url[1]) || $url[1] !== '/';
	return preg_match('~^https?://~i', $url) && filter_var(preg_replace_callback('~[^\x21-\x7e]+~', function ($m) { return rawurlencode($m[0]); }, $url), FILTER_VALIDATE_URL)
		&& !isset(parse_url($url)['user']);
}

/** One link, from the editor or an import: every field is checked and typed. */
function menuProCheckItem($item, $groups)
{
	$item['title'] = menuProLabel($item['title']);
	if (!menuProValidUrl($item['url']))
		fatal_lang_error('mp_link_error', false);
	foreach (array('parent', 'before') as $field)
		if ($item[$field] !== '' && !MenuProStore::isId($item[$field]))
			fatal_lang_error('mp_invalid', false);
	if ($item['parent'] !== '')
		$item['before'] = '';
	$item = menuProAudience($item, $groups) + $item;
	foreach (array('start', 'end') as $field)
		if ($item[$field] !== '')
			menuProCheckDate($item[$field]);
	if ($item['start'] !== '' && $item['end'] !== '' && $item['start'] >= $item['end'])
		fatal_lang_error('mp_date_error', false);
	return $item;
}

/* ---------------------------------------------------------------- Files */

function menuProSend($draft)
{
	$out = json_encode(array('menupro' => MenuPro::VERSION, 'exported' => gmdate('c'), 'draft' => (object) $draft), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	while (ob_get_level() > 0)
		@ob_end_clean();
	header('Content-Type: application/json; charset=UTF-8');
	header('Content-Disposition: attachment; filename="menupro-draft-' . gmdate('Y-m-d') . '.json"');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: no-store');
	echo $out;
	exit;
}

/** Validates an uploaded export, from this version or an older one. Every link is checked exactly as if it had been typed into the editor. */
function menuProReadImport($groups)
{
	$file = isset($_FILES['mp_file']) && is_array($_FILES['mp_file']) ? $_FILES['mp_file'] : null;
	if (!$file || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 200000)
		fatal_lang_error('mp_import_error', false);
	$data = json_decode((string) file_get_contents($file['tmp_name']), true);
	if (!is_array($data) || !isset($data['draft']) || !is_array($data['draft']))
		fatal_lang_error('mp_import_error', false);
	foreach ($data['draft'] as $id => $item)
		if (!is_array($item) && $id !== '_v' || !preg_match('~^[A-Za-z0-9_]{1,40}$~D', (string) $id) || (strpos((string) $id, '_') !== 0 && !isset($item['title'])))
			fatal_lang_error('mp_import_error', false);
	$draft = MenuProStore::normalise($data['draft']);
	foreach (MenuProStore::links($draft) as $id => $item)
	{
		$item['icon'] = menuProIcon(false, $item['icon']);
		$item['titles'] = menuProTitles($item['titles']);
		$draft[$id] = menuProCheckItem($item, $groups);
	}
	foreach ($draft['_rules'] ?? array() as $id => $rule)
	{
		if (!MenuProStore::isId($id))
			fatal_lang_error('mp_import_error', false);
		$clean = empty($rule['hidden']) ? array() : array('hidden' => 1);
		if (isset($rule['title']))
			$clean['title'] = menuProLabel(is_string($rule['title']) ? trim($rule['title']) : '');
		if (!empty($rule['titles']))
			$clean['titles'] = menuProTitles($rule['titles']);
		if (isset($rule['icon']))
			$clean['icon'] = menuProIcon(false, is_string($rule['icon']) ? $rule['icon'] : '');
		if (isset($rule['audience']))
			$clean += menuProAudience($rule + array('groups' => array()), $groups);
		$draft['_rules'][$id] = $clean;
	}
	foreach ($draft['_moves'] ?? array() as $move)
		if (!is_array($move) || count($move) !== 3 || !MenuProStore::isId($move[0] ?? '') || !MenuProStore::isId($move[2] ?? '') || !in_array($move[1] ?? '', array('before', 'after', 'inside'), true))
			fatal_lang_error('mp_import_error', false);
	foreach ($draft['_layout'] ?? array() as $parent => $list)
	{
		if (((string) $parent !== '' && !MenuProStore::isId((string) $parent)) || !is_array($list) || array_filter($list, function ($id) { return !MenuProStore::isId($id); }))
			fatal_lang_error('mp_import_error', false);
		$draft['_layout'][$parent] = array_values($list);
	}
	// Links in a circle, or deeper than three levels, never make it into the tree.
	$menu = menuProBuild($draft);
	foreach (MenuProStore::links($draft) as $id => $item)
	{
		$known = $item['parent'] === '' || isset($draft[$item['parent']]);
		if (($known && !isset($menu->nodes[$id])) || (isset($menu->nodes[$id]) && $menu->depth($id) > MenuProMenu::DEPTH))
			fatal_lang_error('mp_tree_error', false);
	}
	return $draft;
}
