<?php
if (!defined('SMF'))
	die('No direct access.');

function menuProAdmin()
{
	global $context, $txt, $smcFunc, $scripturl, $settings;
	isAllowedTo('admin_forum');
	loadLanguage('MenuPro', '', false);
	// A theme or translation may supply only part of the current language pack.
	$txt += require $settings['default_theme_dir'] . '/languages/MenuProDefaults.english.php';
	loadTemplate('MenuPro');
	loadCSSFile('menupro-admin.css', array('default_theme' => true), 'menupro_admin');
	$context['sub_template'] = 'menupro';
	$context['mp_base'] = $scripturl . '?action=admin;area=modsettings;sa=general';
	$request = $smcFunc['db_query']('', 'SELECT draft, live, previous, revision FROM {db_prefix}menupro WHERE id = 1', array());
	$state = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if (!$state || !is_array($items = json_decode($state['draft'], true)))
		fatal_lang_error('mp_storage', false);
	$items = MenuPro::normalise($items);

	$rules = isset($items['_rules']) ? $items['_rules'] : array();
	unset($items['_rules']);
	$groups = array(0 => $txt['mp_regular']);
	$request = $smcFunc['db_query']('', 'SELECT id_group, group_name FROM {db_prefix}membergroups ORDER BY group_name', array());
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$groups[(int) $row['id_group']] = html_entity_decode($row['group_name'], ENT_QUOTES, 'UTF-8');
	$smcFunc['db_free_result']($request);

	// Draft preview on the forum (administrators only, this session only).
	if (isset($_GET['mp_preview']))
	{
		checkSession('get');
		if ($_GET['mp_preview'])
			$_SESSION['mp_preview'] = true;
		else
			unset($_SESSION['mp_preview']);
		redirectexit($_GET['mp_preview'] ? '' : 'action=admin;area=modsettings;sa=general');
	}
	// Download the draft as JSON, for backups and moving a menu to another forum.
	if (isset($_GET['mp_export']))
	{
		checkSession('get');
		menuProSend($state['draft']);
	}

	$id = isset($_GET['edit']) && is_string($_GET['edit']) ? $_GET['edit'] : '';
	if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['mp_write']))
	{
		checkSession('post');
		validateToken('mp-edit');
		$id = menuProField('item_id');
		$operation = menuProField('operation');
		if ((string) $state['revision'] !== menuProField('revision'))
			fatal_lang_error('mp_conflict', false);
		if ($id !== '' && !isset($items[$id]))
			fatal_lang_error('mp_missing', false);
		$params = array('revision' => (int) $state['revision']);
		// Save as new copies the form into a fresh link and leaves the original untouched.
		if ($operation === 'saveas')
		{
			$operation = 'save';
			$id = '';
		}
		if (in_array($operation, array('save', 'delete', 'hide', 'show', 'remove', 'reset', 'move', 'import'), true))
		{
			if ($operation === 'import')
				list ($items, $rules) = menuProReadImport($groups);
			elseif ($operation === 'save')
			{
				$item = menuProReadItem($groups);
				if ($id === '')
					$id = 'mp_' . substr(hash('sha256', uniqid('', true) . $smcFunc['random_int']()), 0, 16);
				$items[$id] = $item;
			}
			elseif ($operation === 'delete')
				unset($items[$id]);
			else
				menuProEditExisting($rules, $operation);
			if (!MenuPro::validTree($items))
				fatal_lang_error('mp_tree_error', false);
			menuProValidateLayout($items, $rules);
			if ($rules)
				$items['_rules'] = $rules;
			$params['draft'] = json_encode((object) $items, JSON_UNESCAPED_UNICODE);
			if ($params['draft'] === false || strlen($params['draft']) > 60000)
				fatal_lang_error('mp_size_error', false);
			$update = 'draft = {string:draft}';
		}
		elseif ($operation === 'publish' && $state['draft'] !== $state['live'])
		{
			$params['previous'] = $state['live'];
			$params['live'] = $state['draft'];
			$update = 'previous = {string:previous}, live = {string:live}';
		}
		elseif ($operation === 'restore' && $state['previous'] !== '')
		{
			$params['draft'] = $state['previous'];
			$update = 'draft = {string:draft}';
		}
		elseif ($operation === 'discard')
		{
			$params['draft'] = $state['live'];
			$update = 'draft = {string:draft}';
		}
		else
			fatal_lang_error('mp_invalid', false);

		$smcFunc['db_query']('', 'UPDATE {db_prefix}menupro SET ' . $update . ',
			revision = revision + 1 WHERE id = 1 AND revision = {int:revision}', $params);
		if ($smcFunc['db_affected_rows']() !== 1)
			fatal_lang_error('mp_conflict', false);
		MenuPro::clearCache();
		redirectexit('action=admin;area=modsettings;sa=general');
	}
	createToken('mp-edit');
	$context['mp_rules'] = $rules;
	$context['mp_items'] = MenuPro::ordered($items);
	$context['mp_groups'] = $groups;
	$context['mp_edit'] = isset($items[$id]) ? $id : '';
	// A link cannot sit under itself or its own descendants, so leave those out of the parent list.
	$context['mp_descendants'] = array();
	if ($context['mp_edit'] !== '')
	{
		$context['mp_descendants'][$id] = true;
		do
		{
			$added = false;
			foreach ($items as $key => $row)
				if (isset($context['mp_descendants'][$row['parent']]) && !isset($context['mp_descendants'][$key]))
					$added = $context['mp_descendants'][$key] = true;
		}
		while ($added);
	}
	$context['mp_item'] = isset($items[$id]) ? $items[$id] : MenuPro::blank();
	$context['mp_revision'] = $state['revision'];
	$context['mp_changed'] = $state['live'] !== $state['draft'];
	$context['mp_previous'] = $state['previous'] !== '';
	$context['mp_previewing'] = !empty($_SESSION['mp_preview']);
	$context['mp_session'] = $context['session_var'] . '=' . $context['session_id'];
	// Only offer the membergroup list when "Selected membergroups" is chosen. Without JavaScript both stay visible.
	addInlineJavaScript('
	(function () {
		var a = document.getElementById("mp-audience"), g = document.getElementById("mp-groups");
		if (!a || !g) return;
		var rows = [g.closest("dd"), g.closest("dd").previousElementSibling];
		function sync() { rows.forEach(function (r) { r.hidden = a.value !== "groups"; }); g.required = a.value === "groups"; }
		a.addEventListener("change", sync); sync();
	})();', true);
}

function menuProSend($json)
{
	$data = json_decode($json, true);
	$out = json_encode(array('menupro' => MenuPro::VERSION, 'exported' => gmdate('c'), 'draft' => is_array($data) ? (object) $data : new stdClass),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	while (ob_get_level() > 0)
		@ob_end_clean();
	header('Content-Type: application/json; charset=UTF-8');
	header('Content-Disposition: attachment; filename="menupro-draft-' . gmdate('Y-m-d') . '.json"');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: no-store');
	echo $out;
	exit;
}

/** Validates an uploaded export. Every link is checked exactly as if it had been typed into the editor. */
function menuProReadImport($groups)
{
	$file = isset($_FILES['mp_file']) && is_array($_FILES['mp_file']) ? $_FILES['mp_file'] : null;
	if (!$file || !is_string($file['tmp_name'] ?? null) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] > 200000)
		fatal_lang_error('mp_import_error', false);
	$data = json_decode((string) file_get_contents($file['tmp_name']), true);
	if (!is_array($data) || !isset($data['draft']) || !is_array($data['draft']))
		fatal_lang_error('mp_import_error', false);
	$raw = $data['draft'];
	$rules = array();
	if (isset($raw['_rules']))
	{
		if (!is_array($raw['_rules']))
			fatal_lang_error('mp_import_error', false);
		foreach ($raw['_rules'] as $source => $rule)
		{
			$clean = array();
			if (!is_string($source) || $source === '' || strlen($source) > 300 || !is_array($rule))
				fatal_lang_error('mp_import_error', false);
			if (isset($rule['state']))
			{
				if (!in_array($rule['state'], array('hidden', 'deleted'), true))
					fatal_lang_error('mp_import_error', false);
				$clean['state'] = $rule['state'];
			}
			if (isset($rule['move']))
			{
				if (!in_array($rule['move'], array('before', 'after', 'inside'), true) || !isset($rule['target']) || !is_string($rule['target']) || $rule['target'] === '' || strlen($rule['target']) > 300)
					fatal_lang_error('mp_import_error', false);
				$clean['move'] = $rule['move'];
				$clean['target'] = $rule['target'];
			}
			if ($clean)
				$rules[$source] = $clean;
		}
		unset($raw['_rules']);
	}
	$items = array();
	foreach ($raw as $id => $item)
	{
		if (!is_string($id) || !preg_match('~^[A-Za-z0-9_]{1,40}$~D', $id) || !is_array($item))
			fatal_lang_error('mp_import_error', false);
		$typed = MenuPro::blank();
		foreach (array('title', 'url', 'parent', 'before', 'audience', 'start', 'end', 'icon') as $field)
			$typed[$field] = isset($item[$field]) && is_scalar($item[$field]) ? trim((string) $item[$field]) : $typed[$field];
		// Missing fields (menus saved by older versions) take the editor's defaults.
		$typed['rank'] = isset($item['rank']) && is_scalar($item['rank']) ? (string) $item['rank'] : (string) $typed['rank'];
		$typed['enabled'] = !array_key_exists('enabled', $item) || !empty($item['enabled']);
		$typed['newtab'] = !empty($item['newtab']);
		$typed['groups'] = isset($item['groups']) && is_array($item['groups']) ? $item['groups'] : array();
		// Groups that don't exist on this forum are dropped; if none are left the link is refused.
		$items[$id] = menuProCheckItem($typed, $groups);
	}
	return array($items, $rules);
}

function menuProField($key)
{
	return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
}

function menuProReadItem($groups)
{
	$item = MenuPro::blank();
	foreach (array('title', 'url', 'parent', 'before', 'audience', 'start', 'end', 'icon') as $field)
		$item[$field] = menuProField($field);
	$item['rank'] = menuProField('rank');
	$item['enabled'] = isset($_POST['enabled']);
	$item['newtab'] = isset($_POST['newtab']);
	$item['groups'] = isset($_POST['groups']) && is_array($_POST['groups']) ? $_POST['groups'] : array();
	return menuProCheckItem($item, $groups);
}

/** One link, from the editor or an import: every field is checked and typed. */
function menuProCheckItem($item, $groups)
{
	if ($item['title'] === '' || strlen($item['title']) > 320 || !MenuPro::validUrl($item['url']))
		fatal_lang_error('mp_link_error', false);
	$rank = (string) $item['rank'];
	if (!preg_match('/^[0-9]{1,4}$/D', $rank)
		|| !in_array($item['icon'], MenuPro::ICONS, true)
		|| strpos($item['before'], '/') !== false
		|| (!in_array($item['before'], array_merge(array(''), MenuPro::NATIVE), true) && !MenuPro::externalKey($item['before']))
		|| !in_array($item['audience'], array('all', 'members', 'guests', 'groups'), true))
		fatal_lang_error('mp_invalid', false);
	$item['rank'] = (int) $rank;
	$item['enabled'] = !empty($item['enabled']);
	$item['newtab'] = !empty($item['newtab']);
	if ($item['parent'] !== '')
		$item['before'] = '';
	$chosen = array();
	if ($item['audience'] === 'groups')
	{
		// Preserve IDs of real groups only. Never broaden an empty selection.
		foreach ($item['groups'] as $group)
			if ((is_int($group) || (is_string($group) && ctype_digit($group))) && isset($groups[(int) $group]))
				$chosen[(int) $group] = (int) $group;
		if (!$chosen)
			fatal_lang_error('mp_group_error', false);
	}
	$item['groups'] = array_values($chosen);
	foreach (array('start', 'end') as $field)
	{
		if ($item[$field] === '')
			continue;
		if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/D', $item[$field]))
			fatal_lang_error('mp_date_error', false);
		$date = DateTime::createFromFormat('!Y-m-d\TH:i', $item[$field], new DateTimeZone('UTC'));
		if (!$date || $date->format('Y-m-d\TH:i') !== $item[$field])
			fatal_lang_error('mp_date_error', false);
	}
	if ($item['start'] !== '' && $item['end'] !== '' && $item['start'] >= $item['end'])
		fatal_lang_error('mp_date_error', false);
	return $item;
}

function menuProEditExisting(&$rules, $operation)
{
	$sources = isset($_POST['source']) ? (array) $_POST['source'] : array();
	if (!$sources)
		fatal_lang_error('mp_select_items', false);
	$known = isset($_SESSION['mp_existing_paths']) ? $_SESSION['mp_existing_paths'] : array();
	foreach ($sources as $source)
		if (!is_string($source) || (!isset($known[$source]) && !isset($rules[$source])))
			fatal_lang_error('mp_missing', false);
	$sources = array_unique($sources);

	if ($operation === 'move')
	{
		$target = menuProField('target');
		$move = menuProField('placement');
		if (in_array($target, $sources, true) || !isset($known[$target]) || !in_array($move, array('before', 'after', 'inside'), true))
			fatal_lang_error('mp_move_error', false);
		// Each insertion after the same anchor goes first, so replay that batch backwards.
		if ($move === 'after')
			$sources = array_reverse($sources);
	}
	foreach ($sources as $source)
	{
		$rule = isset($rules[$source]) ? $rules[$source] : array();
		if ($operation === 'reset')
			$rule = array();
		elseif ($operation === 'move')
		{
			$rule['move'] = $move;
			$rule['target'] = $target;
			unset($rules[$source]);
		}
		elseif ($operation === 'show')
			unset($rule['state']);
		else
			$rule['state'] = $operation === 'hide' ? 'hidden' : 'deleted';
		if ($rule)
			$rules[$source] = $rule;
		else
			unset($rules[$source]);
	}
}

function menuProValidateLayout($items, $rules)
{
	if (!$rules)
		return;
	$tree = array();
	$paths = isset($_SESSION['mp_existing_paths']) ? $_SESSION['mp_existing_paths'] : array();
	foreach ($rules as $source => $rule)
	{
		$paths[$source] = true;
		if (isset($rule['target']))
			$paths[$rule['target']] = true;
	}
	foreach ($paths as $path => $unused)
	{
		$branch = &$tree;
		foreach (array_map('rawurldecode', explode('/', $path)) as $key)
		{
			if (!isset($branch[$key]))
				$branch[$key] = array('title' => $key, 'sub_buttons' => array());
			$branch = &$branch[$key]['sub_buttons'];
		}
		unset($branch);
	}
	// Account for scheduled and disabled draft links when checking subtree depth.
	foreach ($items as &$item)
	{
		$item['audience'] = 'all';
		$item['enabled'] = true;
		$item['start'] = $item['end'] = '';
	}
	unset($item);
	MenuPro::apply($tree, $items, array(), '', '');
	$action = '';
	if (!MenuProLayout::arrange($tree, $rules, $action, true))
		fatal_lang_error('mp_move_error', false);
}
