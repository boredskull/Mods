<?php
/**
 * Codeberg Integration: the public dashboard.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Codeberg-Lib.php');

function bscb_page()
{
	global $context, $modSettings, $scripturl, $txt;

	$repos = empty($modSettings['bscb_enabled']) ? array() : bscb_repos();
	if (!$repos)
		fatal_lang_error('no_access', false);

	loadLanguage('Codeberg');
	$wanted = isset($_GET['repo']) && is_string($_GET['repo']) ? $_GET['repo'] : '';
	$chosen = $wanted === '' ? reset($repos) : null;
	foreach ($repos as $repo)
		if (strcasecmp($repo['name'], $wanted) === 0)
			$chosen = $repo;

	if ($chosen === null)
		fatal_lang_error('bscb_no_repo', false, array(), 404);

	$context['bscb'] = array(
		'repos' => $repos,
		'repo' => $chosen,
		'saved' => bscb_saved($chosen['key']),
		'resources' => bscb_resources(),
	);
	$context['page_title'] = $chosen['name'] . ' - ' . $txt['bscb_dashboard'];
	$context['canonical_url'] = $scripturl . '?action=codeberg;repo=' . rawurlencode($chosen['name']);
	$context['linktree'][] = array('url' => $scripturl . '?action=codeberg', 'name' => $txt['bscb_dashboard']);
	$context['linktree'][] = array('url' => $context['canonical_url'], 'name' => $chosen['name']);

	loadTemplate('Codeberg');
	loadCSSFile('codeberg.css', array('default_theme' => true, 'minimize' => false, 'seed' => BSCB_VERSION), 'bscb');
	$context['sub_template'] = 'bscb_page';
}
