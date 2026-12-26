<?php
/**
 * Codeberg Integration: the settings page.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Codeberg-Lib.php');

function bscb_admin_page()
{
	global $context, $modSettings, $scripturl, $txt;

	isAllowedTo('admin_forum');
	loadLanguage('Codeberg');

	$address = 'action=admin;area=modsettings;sa=codeberg';
	if (isset($_POST['bscb_save']) || isset($_POST['bscb_check']))
	{
		checkSession('post');
		validateToken('bscb-admin');

		if (isset($_POST['bscb_check']))
		{
			require_once(__DIR__ . '/Codeberg-Task.php');
			$made = empty($modSettings['bscb_enabled']) ? 0 : bscb_refresh();
			redirectexit($address . ';checked=' . $made);
		}

		$error = bscb_admin_save();
		if ($error === '')
			redirectexit($address . ';saved');
		$context['bscb_error'] = $error;
	}

	$context['bscb_values'] = array();
	foreach (array('enabled', 'panel', 'issues', 'pulls', 'pushes', 'import') as $name)
		$context['bscb_values'][$name] = isset($context['bscb_error']) ? !empty($_POST['bscb_' . $name]) : !empty($modSettings['bscb_' . $name]);

	$names = array();
	foreach (bscb_repos() as $repo)
		$names[] = $repo['name'];
	$context['bscb_values']['repos'] = isset($context['bscb_error']) ? (string) $_POST['bscb_repos'] : implode("\n", $names);
	$context['bscb_values']['board'] = (int) (isset($context['bscb_error']) ? ($_POST['bscb_board'] ?? 0) : ($modSettings['bscb_board'] ?? 0));

	$context['bscb_boards'] = bscb_admin_boards();
	$context['bscb_state'] = bscb_admin_state();
	$context['bscb_has_secret'] = bscb_secret() !== '';
	$context['bscb_new_secret'] = $context['bscb_has_secret'] ? '' : bin2hex(random_bytes(20));
	$context['bscb_hook_url'] = $scripturl . '?action=codeberghook';
	$context['post_url'] = $scripturl . '?' . $address;
	$context['page_title'] = $txt['bscb_title'];
	if (!empty($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data']['tabs']['codeberg'] = array('label' => $txt['bscb_title'], 'description' => $txt['bscb_desc']);

	createToken('bscb-admin');
	loadTemplate('CodebergAdmin');
	loadCSSFile('codeberg.css', array('default_theme' => true, 'minimize' => false, 'seed' => BSCB_VERSION), 'bscb');
	$context['sub_template'] = 'bscb_admin';
}

/** Returns what's wrong, or nothing once it has been saved. */
function bscb_admin_save()
{
	global $modSettings, $txt;

	$repos = array();
	foreach (preg_split('~\R~', substr((string) ($_POST['bscb_repos'] ?? ''), 0, 20000)) as $line)
	{
		if (trim($line) === '')
			continue;
		$url = bscb_parse_repo($line);
		if ($url === false)
			return sprintf($txt['bscb_bad_repo'], htmlspecialchars(trim($line), ENT_QUOTES, 'UTF-8'));
		$repos[strtolower($url)] = $url;
	}
	if (count($repos) > BSCB_MAX_REPOS)
		return sprintf($txt['bscb_too_many'], BSCB_MAX_REPOS);

	$board = (int) ($_POST['bscb_board'] ?? 0);
	if ($board && !isset(bscb_admin_boards()[$board]))
		return $txt['bscb_bad_board'];

	$values = array(
		'bscb_repos' => json_encode(array_values($repos), JSON_UNESCAPED_SLASHES),
		'bscb_board' => (string) $board,
	);
	foreach (array('enabled', 'panel', 'issues', 'pulls', 'pushes', 'import') as $name)
		$values['bscb_' . $name] = empty($_POST['bscb_' . $name]) ? '0' : '1';

	$secret = trim((string) ($_POST['bscb_secret'] ?? ''));
	if (!empty($_POST['bscb_clear_secret']))
		$values['bscb_secret'] = '';
	elseif ($secret !== '')
	{
		if (strlen($secret) < 16 || strlen($secret) > 200)
			return $txt['bscb_bad_secret'];
		$values['bscb_secret'] = bscb_encrypt($secret);
		if ($values['bscb_secret'] === false)
			return $txt['bscb_no_openssl'];
	}

	// Posting starts from now for everything if the board has just been chosen.
	$restart = $board && (empty($modSettings['bscb_board']) || (!empty($values['bscb_import']) && empty($modSettings['bscb_import'])));
	updateSettings($values);
	bscb_admin_sync($restart);

	return '';
}

/** One row for each thing to fetch. Removed repositories are forgotten at once. */
function bscb_admin_sync($restart)
{
	global $modSettings, $smcFunc;

	$wanted = array();
	foreach (bscb_repos() as $repo)
		foreach (bscb_resources() as $resource)
			$wanted[$repo['key'] . $resource] = array($repo['key'], $resource, $repo['host'], '', 0, 0, 0, 0, 0, empty($modSettings['bscb_import']) ? time() : 0);

	$request = $smcFunc['db_query']('', '
		SELECT repo_key, resource
		FROM {db_prefix}bscb_snapshots',
		array()
	);
	$gone = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if (!isset($wanted[$row['repo_key'] . $row['resource']]))
			$gone[$row['resource']][] = $row['repo_key'];
		unset($wanted[$row['repo_key'] . $row['resource']]);
	}
	$smcFunc['db_free_result']($request);

	foreach ($gone as $resource => $keys)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bscb_snapshots
			WHERE resource = {string:resource}
				AND repo_key IN ({array_string:keys})',
			array(
				'resource' => $resource,
				'keys' => $keys,
			)
		);

	if ($wanted)
		$smcFunc['db_insert']('insert', '{db_prefix}bscb_snapshots',
			array('repo_key' => 'string-32', 'resource' => 'string-8', 'host' => 'string-190', 'payload' => 'string', 'fetched' => 'int', 'attempted' => 'int', 'next_try' => 'int', 'http' => 'int', 'fails' => 'int', 'since' => 'int'),
			array_values($wanted),
			array('repo_key', 'resource')
		);

	if ($restart)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bscb_snapshots
			SET since = {int:since}, next_try = CASE WHEN fails = 0 THEN 0 ELSE next_try END',
			array(
				'since' => empty($modSettings['bscb_import']) ? time() : 0,
			)
		);
}

function bscb_admin_boards()
{
	global $modSettings, $smcFunc;
	static $boards = null;

	if ($boards !== null)
		return $boards;

	$boards = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_board, b.name, c.name AS category
		FROM {db_prefix}boards AS b
			INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		WHERE b.redirect = {string:empty}
			AND b.id_board != {int:recycle}
		ORDER BY b.board_order',
		array(
			'empty' => '',
			'recycle' => empty($modSettings['recycle_enable']) ? 0 : (int) $modSettings['recycle_board'],
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$boards[(int) $row['id_board']] = $row;
	$smcFunc['db_free_result']($request);

	return $boards;
}

/** How the last check of each repository went, and when the last webhook came in. */
function bscb_admin_state()
{
	global $smcFunc;

	$state = array('checks' => array(), 'hook' => 0);
	$request = $smcFunc['db_query']('', '
		SELECT repo_key, resource, fetched, attempted, next_try, http, fails
		FROM {db_prefix}bscb_snapshots',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$state['checks'][$row['repo_key']][$row['resource']] = array_map('intval', array_diff_key($row, array('repo_key' => 1, 'resource' => 1)));
	$smcFunc['db_free_result']($request);

	$request = $smcFunc['db_query']('', '
		SELECT MAX(added)
		FROM {db_prefix}bscb_seen
		WHERE kind = {string:delivery}',
		array(
			'delivery' => 'd',
		)
	);
	list ($hook) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$state['hook'] = (int) $hook;

	return $state;
}
