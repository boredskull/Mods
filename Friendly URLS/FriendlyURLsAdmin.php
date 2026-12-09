<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;

function bsfAdminAreas(&$areas)
{
	global $txt;
	loadLanguage('FriendlyURLs');
	$areas['config']['areas']['modsettings']['subsections']['bsfurls'] = array($txt['bsf_title'], 'admin_forum');
}

function bsfAdminTabs(&$actions)
{
	global $context, $txt;
	loadLanguage('FriendlyURLs');
	$actions['bsfurls'] = 'bsfAdmin';
	$context[$context['admin_menu_name']]['tab_data']['tabs']['bsfurls'] = array('label' => $txt['bsf_title']);
}

// Kept for anything that called the 1.0.x helper directly.
function bsfLegacyPreview($settings, $boards, &$issues, &$hasSource)
{
	global $sourcedir;
	require_once($sourcedir . '/FriendlyURLsImport.php');
	return BsfImport::boardPreview($settings, $boards, $issues, $hasSource);
}

function bsfAdminBoards()
{
	global $smcFunc;
	$result = $smcFunc['db_query']('', 'SELECT id_board, name FROM {db_prefix}boards ORDER BY board_order, id_board', array());
	$boards = array();
	while ($row = $smcFunc['db_fetch_assoc']($result))
		$boards[(int) $row['id_board']] = $row['name'];
	$smcFunc['db_free_result']($result);
	return $boards;
}

function bsfImportStep($source, $offset)
{
	global $context, $txt;
	$sources = BsfImport::topicSources();
	if (!isset($sources[$source]))
		redirectexit('action=admin;area=modsettings;sa=bsfurls');
	if ($offset === 0)
		$_SESSION['bsf_import_run'] = array('read' => 0, 'imported' => 0, 'skipped' => 0);
	$run = &$_SESSION['bsf_import_run'];
	$started = microtime(true);
	do
	{
		list($read, $imported, $skipped) = BsfImport::topicBatch($source, $offset);
		$offset += $read;
		$run['read'] += $read;
		$run['imported'] += $imported;
		$run['skipped'] += $skipped;
	}
	while ($read === BsfImport::BATCH && microtime(true) - $started < 4);

	if ($read === BsfImport::BATCH)
	{
		loadTemplate('Admin');
		$context['sub_template'] = 'not_done';
		$context['page_title'] = $txt['bsf_import_topics'];
		$context['continue_get_data'] = '?action=admin;area=modsettings;sa=bsfurls;bsf_step=' . $source . ';offset=' . $offset . ';' . $context['session_var'] . '=' . $context['session_id'];
		$context['continue_post_data'] = '';
		$context['continue_countdown'] = 2;
		$context['substep_enabled'] = false;
		$context['continue_percent'] = min(99, (int) round(100 * $offset / max(1, $sources[$source])));
		return;
	}
	BsfImport::refreshCount();
	$_SESSION['bsf_notice'] = sprintf($txt['bsf_import_done'], comma_format($run['read']), comma_format($run['imported']), comma_format($run['skipped']));
	unset($_SESSION['bsf_import_run']);
	redirectexit('action=admin;area=modsettings;sa=bsfurls#bsf-import');
}

function bsfAdmin()
{
	global $context, $txt, $modSettings, $smcFunc, $boardurl, $sourcedir, $scripturl;
	isAllowedTo('admin_forum');
	loadLanguage('FriendlyURLs');
	require_once($sourcedir . '/FriendlyURLsImport.php');
	require_once($sourcedir . '/FriendlyURLsRewrite.php');
	if (empty($_SESSION['bsf_nonce']))
		$_SESSION['bsf_nonce'] = bin2hex(random_bytes(16));

	// Download every old address in the manual mapping format.
	if (isset($_GET['bsf_export']))
	{
		checkSession('get');
		$csv = BsfImport::export();
		while (ob_get_level() > 0)
			@ob_end_clean();
		header('Content-Type: text/plain; charset=UTF-8');
		header('Content-Disposition: attachment; filename="friendly-urls-old-addresses-' . gmdate('Ymd') . '.txt"');
		header('Cache-Control: private, no-store');
		header('X-Content-Type-Options: nosniff');
		echo $csv;
		exit;
	}

	// Continue a batched topic import.
	if (isset($_REQUEST['bsf_step']))
	{
		checkSession('request');
		bsfImportStep((string) $_REQUEST['bsf_step'], max(0, (int) ($_REQUEST['offset'] ?? 0)));
		return;
	}

	loadTemplate('FriendlyURLs');
	$context['sub_template'] = 'bsf_admin';
	$context['page_title'] = $txt['bsf_title'];
	$boards = bsfAdminBoards();
	$preview = BsfImport::boardPreview($modSettings, $boards, $issues, $hasSource);
	$legacyTable = BsfImport::tableExists('bsf_legacy_topics');

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		validateToken('bsf-admin');
		$anchor = '';
		if (isset($_POST['bsf_import']))
		{
			$aliases = BsfUrls::aliases();
			foreach ($preview as $row)
				if ($row['status'] === 'ready' && in_array($row['path'], (array) ($_POST['bsf_select'] ?? array()), true))
					$aliases[$row['path']] = (int) $row['id'];
			updateSettings(array('bsf_aliases' => json_encode($aliases)));
			$anchor = '#bsf-import';
		}
		elseif (isset($_POST['bsf_import_topics']) && $legacyTable)
			return bsfImportStep((string) ($_POST['bsf_source'] ?? ''), 0);
		elseif (isset($_POST['bsf_clear_topics']) && $legacyTable)
		{
			BsfImport::clearTopics();
			$_SESSION['bsf_notice'] = $txt['bsf_cleared'];
			$anchor = '#bsf-legacy';
		}
		elseif (isset($_POST['bsf_manual']) && $legacyTable)
		{
			list($aliases, $rows, $rejected, $actions) = BsfImport::parseManual((string) ($_POST['bsf_manual_text'] ?? ''), $boards);
			BsfImport::saveManual($aliases, $rows, $actions);
			$_SESSION['bsf_notice'] = sprintf($txt['bsf_manual_done'], count($aliases), count($rows), count($actions))
				. ($rejected ? ' ' . sprintf($txt['bsf_manual_rejected'], implode(', ', array_slice($rejected, 0, 30)) . (count($rejected) > 30 ? '…' : '')) : '');
			$anchor = '#bsf-import';
		}
		elseif (isset($_POST['bsf_import_extra']))
		{
			$sourceActions = BsfImport::actionSource();
			$keep = array_intersect($sourceActions, array_map('strval', (array) ($_POST['bsf_actions'] ?? array())));
			// Keep actions added by hand, replace the ones that came from Pretty URLs.
			$other = array_diff(array_keys(BsfUrls::legacyActions()), $sourceActions);
			BsfImport::saveActions(array_merge($other, $keep));
			updateSettings(array(
				'bsf_legacy_profiles' => isset($_POST['bsf_legacy_profiles']) ? 1 : 0,
				'bsf_legacy_numeric' => isset($_POST['bsf_legacy_numeric']) ? 1 : 0,
			));
			$anchor = '#bsf-import';
		}
		elseif (isset($_POST['bsf_retire']))
		{
			$_SESSION['bsf_notice'] = $txt['bsf_retire_' . bsfRetirePretty()];
			$anchor = '#bsf-import';
		}
		elseif (isset($_POST['bsf_remove_actions']))
		{
			BsfImport::saveActions(array());
			$anchor = '#bsf-legacy';
		}
		elseif (isset($_POST['bsf_remove_aliases']))
		{
			$aliases = BsfUrls::aliases();
			foreach ((array) ($_POST['bsf_remove'] ?? array()) as $path)
				unset($aliases[(string) $path]);
			updateSettings(array('bsf_aliases' => json_encode((object) $aliases)));
			$anchor = '#bsf-legacy';
		}
		elseif (isset($_POST['bsf_test_url']))
		{
			$_SESSION['bsf_test'] = array(mb_substr((string) $_POST['bsf_test_input'], 0, 1000), BsfImport::explain($_POST['bsf_test_input']));
			$anchor = '#bsf-legacy';
		}
		else
		{
			$new = array();
			foreach (array('bsf_board', 'bsf_topic', 'bsf_members', 'bsf_pages', 'bsf_extensions', 'bsf_resolve', 'bsf_force', 'bsf_feeds', 'bsf_slug_ascii') as $key)
				$new[$key] = isset($_POST[$key]) ? 1 : 0;
			// Words to leave out of links: letters and digits only, separated by commas or spaces.
			$words = preg_split('~[\s,;]+~u', (string) ($_POST['bsf_stopwords'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
			$words = array_filter($words, function ($w) { return (bool) preg_match('~^[\p{L}\p{N}\p{M}]{1,40}$~uD', $w); });
			$new['bsf_stopwords'] = implode(', ', array_slice(array_unique(array_map(function ($w) { return $GLOBALS['smcFunc']['strtolower']($w); }, $words)), 0, 200));
			$new['bsf_legacy_no_stats'] = isset($_POST['bsf_legacy_stats']) ? 0 : 1;
			$length = (int) ($_POST['bsf_slug_length'] ?? 72);
			$new['bsf_slug_length'] = $length >= 16 && $length <= 72 ? $length : 72;
			updateSettings($new);
		}
		updateSettings(array('bsf_rule_state' => bsfSyncRewrite()));
		if (!isset($_SESSION['bsf_notice']))
			$_SESSION['bsf_notice'] = $txt['bsf_saved'];
		redirectexit('action=admin;area=modsettings;sa=bsfurls' . $anchor);
	}

	$context['bsf_notice'] = $_SESSION['bsf_notice'] ?? '';
	unset($_SESSION['bsf_notice']);
	$context['bsf_test'] = $_SESSION['bsf_test'] ?? null;
	unset($_SESSION['bsf_test']);
	$context['bsf_issues'] = array_keys($issues);
	$context['bsf_has_board_source'] = $hasSource;
	$context['bsf_rule_state'] = $modSettings['bsf_rule_state'] ?? 'external';
	$context['bsf_rows'] = $preview;
	$context['bsf_legacy_table'] = $legacyTable;
	$context['bsf_topic_sources'] = BsfImport::topicSources();
	$context['bsf_stats'] = BsfImport::stats();
	$context['bsf_aliases'] = array();
	foreach (BsfUrls::aliases() as $path => $id)
		$context['bsf_aliases'][$path] = array('id' => (int) $id, 'name' => $boards[(int) $id] ?? '');
	$context['bsf_source_actions'] = BsfImport::actionSource($actionSourceFound);
	$context['bsf_has_action_source'] = $actionSourceFound;
	$context['bsf_profile_source'] = BsfImport::profileSource();
	$context['bsf_root_mismatch'] = BsfImport::rootMismatch();
	$context['bsf_pretty_block'] = bsfPrettyBlock();
	$context['bsf_pretty_on'] = !empty($modSettings['pretty_enable_filters']);
	$context['bsf_legacy_actions'] = array_keys(BsfUrls::legacyActions());
	$context['bsf_legacy'] = array(
		'bsf_legacy_profiles' => !empty($modSettings['bsf_legacy_profiles']),
		'bsf_legacy_numeric' => !empty($modSettings['bsf_legacy_numeric']),
	);
	$context['bsf_export_url'] = $scripturl . '?action=admin;area=modsettings;sa=bsfurls;bsf_export;' . $context['session_var'] . '=' . $context['session_id'];
	$context['bsf_options'] = array(
		'bsf_resolve' => !empty($modSettings['bsf_resolve']),
		'bsf_force' => !empty($modSettings['bsf_force']),
		'bsf_feeds' => !empty($modSettings['bsf_feeds']),
		'bsf_stopwords' => (string) ($modSettings['bsf_stopwords'] ?? ''),
		'bsf_slug_ascii' => !empty($modSettings['bsf_slug_ascii']),
		'bsf_slug_length' => (int) ($modSettings['bsf_slug_length'] ?? 72) ?: 72,
		'bsf_legacy_stats' => empty($modSettings['bsf_legacy_no_stats']),
	);
	$context['bsf_routes'] = array();
	foreach (BsfUrls::SETTINGS as $kind => $key)
		$context['bsf_routes'][$key] = array(
			'probe' => $boardurl . '/' . $kind . 's/0/' . $_SESSION['bsf_nonce'] . '/',
			'checked' => !empty($_SESSION['bsf_checked'][$kind]),
			'enabled' => !empty($modSettings[$key]),
		);
	$context['bsf_examples'] = array();
	if ($boards)
		$context['bsf_examples']['bsf_board'] = BsfUrls::url('board', key($boards), reset($boards));
	$result = $smcFunc['db_query']('', 'SELECT t.id_topic, m.subject FROM {db_prefix}topics AS t
		INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
		WHERE t.approved = {int:approved} ORDER BY t.id_topic LIMIT 1', array('approved' => 1));
	if ($row = $smcFunc['db_fetch_assoc']($result))
	{
		$context['bsf_examples']['bsf_topic'] = BsfUrls::url('topic', $row['id_topic'], $row['subject']);
		$context['bsf_slug_sample'] = array(html_entity_decode($row['subject'], ENT_QUOTES, 'UTF-8'), rawurldecode(BsfUrls::slug($row['subject'])));
	}
	$smcFunc['db_free_result']($result);
	$result = $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE is_activated = {int:active} ORDER BY id_member LIMIT 1', array('active' => 1));
	if ($row = $smcFunc['db_fetch_assoc']($result))
		$context['bsf_examples']['bsf_members'] = BsfUrls::url('member', $row['id_member'], $row['real_name']);
	$smcFunc['db_free_result']($result);
	$context['bsf_examples']['bsf_pages'] = $boardurl . '/pages/recent/';
	$prefix = rtrim((string) parse_url($boardurl, PHP_URL_PATH), '/');
	$context['bsf_nginx'] = implode("\n", array_merge(
		array('rewrite "^' . $prefix . '/(?:' . implode('|', BsfUrls::NAMESPACES) . ')/" ' . $prefix . '/index.php?bsf_route=1 last;'),
		bsfAliasRules('nginx', $prefix)
	));
	$context['bsf_apache'] = implode("\n", array_merge(
		array('RewriteEngine On', 'RewriteRule ^(?:' . implode('|', BsfUrls::NAMESPACES) . ')/ index.php?bsf_route=1 [QSA,L]'),
		bsfAliasRules('apache')
	));
	addInlineJavaScript(<<<'JS'
document.querySelectorAll('[data-bsf-probe]').forEach(function (link) {
	link.addEventListener('click', function (event) {
		if (!window.fetch || event.ctrlKey || event.metaKey || event.shiftKey) return;
		event.preventDefault();
		var status = document.getElementById('bsf-status');
		fetch(link.dataset.bsfProbe, {credentials: 'same-origin', cache: 'no-store', headers: {'X-BSF-Test': '1'}})
			.then(function (response) {
				if (response.headers.get('X-BSF-Route') !== 'verified') throw new Error();
				status.textContent = status.dataset.ok;
				if (link.hasAttribute('data-bsf-preview')) window.location.assign(link.href);
			})
			.catch(function () {
				status.textContent = status.dataset.fail;
				document.getElementById('bsf-setup').open = true;
			});
	});
});
document.querySelectorAll('[data-bsf-all]').forEach(function (box) {
	box.addEventListener('change', function () {
		document.querySelectorAll('input[name="' + box.dataset.bsfAll + '"]').forEach(function (item) { item.checked = box.checked; });
	});
});
document.querySelectorAll('[data-bsf-confirm]').forEach(function (button) {
	button.addEventListener('click', function (event) {
		if (!window.confirm(button.dataset.bsfConfirm)) event.preventDefault();
	});
});
JS
	, true);
	createToken('bsf-admin');
}
