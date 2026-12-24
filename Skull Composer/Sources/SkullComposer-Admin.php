<?php
/**
 * Skull Composer - admin settings (Admin > Configuration > Skull Composer)
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.5
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Admin entry point.
 */
function skc_admin()
{
	global $context, $txt, $sourcedir, $modSettings;

	isAllowedTo('admin_forum');

	loadLanguage('SkullComposer');
	loadTemplate('SkullComposer');
	loadCSSFile('skull-composer.css', array('minimize' => false), 'skc_css');
	require_once($sourcedir . '/ManageServer.php');

	// Show defaults for anything not saved yet.
	foreach (skc_defaults() as $key => $value)
		if (!isset($modSettings[$key]))
			$modSettings[$key] = $value;

	$subactions = array(
		'general' => 'skc_admin_general',
		'features' => 'skc_admin_features',
		'history' => 'skc_admin_history',
	);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subactions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'general';

	$context['page_title'] = $txt['skc_admin_title'];
	$context['sub_action'] = $sa;
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['skc_admin_title'],
		'description' => $txt['skc_admin_desc'],
		'tabs' => array(
			'general' => array('description' => $txt['skc_admin_rollout_desc']),
			'features' => array('description' => $txt['skc_admin_features_desc']),
			'history' => array('description' => $txt['skc_admin_history_desc']),
		),
	);

	call_user_func($subactions[$sa]);
}

/**
 * Rollout: phases, boards, classic editor.
 *
 * @param bool $return_config
 * @return array|void
 */
function skc_admin_general($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;

	$config_vars = array(
		array('check', 'skc_enabled'),
		'',
		array('title', 'skc_phases'),
		array('check', 'skc_scope_topics', 'subtext' => $txt['skc_scope_topics_sub']),
		array('check', 'skc_scope_quickedit', 'subtext' => $txt['skc_scope_quickedit_sub']),
		array('check', 'skc_scope_pm', 'subtext' => $txt['skc_scope_pm_sub']),
		array('check', 'skc_scope_other', 'subtext' => $txt['skc_scope_other_sub']),
		'',
		array('check', 'skc_allow_classic', 'subtext' => $txt['skc_allow_classic_sub']),
		array('check', 'skc_sceditor_update', 'subtext' => sprintf($txt['skc_sceditor_update_sub'], SKC_SCEDITOR_VERSION, skc_core_sceditor_version() !== '' ? skc_core_sceditor_version() : '?')),
		array('callback', 'skc_boards'),
	);

	// TinyPortal's switch only shows where TinyPortal is installed.
	if (skc_has_tp())
		array_splice($config_vars, 6, 0, array(array('check', 'skc_scope_tp', 'subtext' => $txt['skc_scope_tp_sub'])));

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $scripturl . '?action=admin;area=skcomposer;sa=general;save';
	$context['settings_title'] = $txt['skc_admin_rollout'];

	if (isset($_GET['save']))
	{
		checkSession();

		$boards = array();
		if (!empty($_POST['skc_boards_off']) && is_array($_POST['skc_boards_off']))
			foreach ($_POST['skc_boards_off'] as $id_board)
				if ((int) $id_board > 0)
					$boards[(int) $id_board] = (int) $id_board;
		sort($boards);

		saveDBSettings($config_vars);
		updateSettings(array('skc_boards_off' => implode(',', $boards)));

		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=skcomposer;sa=general');
	}

	require_once($sourcedir . '/Subs-MessageIndex.php');
	$context['skc_board_list'] = getBoardList(array('not_redirection' => true));
	$context['skc_boards_off'] = array_filter(array_map('intval', explode(',', (string) skc_opt('skc_boards_off'))));

	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

/**
 * Features: preview, shortcuts, uploads, autosave, docked reply, quotes.
 *
 * @param bool $return_config
 * @return array|void
 */
function skc_admin_features($return_config = false)
{
	global $context, $txt, $scripturl;

	$config_vars = array(
		array('title', 'skc_writing'),
		array('select', 'skc_preview', array(
			'side' => $txt['skc_preview_side'],
			'tab' => $txt['skc_preview_tab'],
			'off' => $txt['skc_preview_off'],
		)),
		array('select', 'skc_preview_button', array(
			'buttons' => $txt['skc_preview_button_buttons'],
			'toolbar' => $txt['skc_preview_button_toolbar'],
		), 'subtext' => $txt['skc_preview_button_sub']),
		array('check', 'skc_modern_layout', 'subtext' => $txt['skc_modern_layout_sub']),
		array('check', 'skc_markdown', 'subtext' => $txt['skc_markdown_sub']),
		array('check', 'skc_slash', 'subtext' => $txt['skc_slash_sub']),
		array('check', 'skc_mentions', 'subtext' => $txt['skc_mentions_sub']),
		array('check', 'skc_emoji'),
		array('check', 'skc_smiley_row', 'subtext' => $txt['skc_smiley_row_sub']),
		array('check', 'skc_paste_upload', 'subtext' => $txt['skc_paste_upload_sub']),
		'',
		array('title', 'skc_safety'),
		array('check', 'skc_autosave', 'subtext' => $txt['skc_autosave_sub']),
		array('int', 'skc_autosave_days', 'postinput' => $txt['skc_days'], 'min' => 1, 'max' => 365),
		'',
		array('title', 'skc_topic_tools'),
		array('check', 'skc_dock', 'subtext' => $txt['skc_dock_sub']),
		array('check', 'skc_selquote', 'subtext' => $txt['skc_selquote_sub']),
		array('check', 'skc_multiquote', 'subtext' => $txt['skc_multiquote_sub']),
		array('check', 'skc_newreplies', 'subtext' => $txt['skc_newreplies_sub']),
		array('int', 'skc_newreplies_interval', 'postinput' => $txt['skc_seconds'], 'min' => 15, 'max' => 600),
	);

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $scripturl . '?action=admin;area=skcomposer;sa=features;save';
	$context['settings_title'] = $txt['skc_admin_features'];

	if (isset($_GET['save']))
	{
		checkSession();

		if (isset($_POST['skc_autosave_days']))
			$_POST['skc_autosave_days'] = min(365, max(1, (int) $_POST['skc_autosave_days']));
		if (isset($_POST['skc_newreplies_interval']))
			$_POST['skc_newreplies_interval'] = min(600, max(15, (int) $_POST['skc_newreplies_interval']));
		if (!isset($_POST['skc_preview']) || !in_array($_POST['skc_preview'], array('side', 'tab', 'off'), true))
			$_POST['skc_preview'] = 'tab';
		if (!isset($_POST['skc_preview_button']) || !in_array($_POST['skc_preview_button'], array('buttons', 'toolbar'), true))
			$_POST['skc_preview_button'] = 'buttons';

		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=skcomposer;sa=features');
	}

	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

/**
 * Edit history settings and maintenance.
 *
 * @param bool $return_config
 * @return array|void
 */
function skc_admin_history($return_config = false)
{
	global $context, $txt, $scripturl, $smcFunc;

	$config_vars = array(
		array('check', 'skc_history', 'subtext' => $txt['skc_history_sub']),
		array('select', 'skc_history_view', array(
			'mods' => $txt['skc_history_view_mods'],
			'authors' => $txt['skc_history_view_authors'],
			'all' => $txt['skc_history_view_all'],
		)),
		array('check', 'skc_history_restore', 'subtext' => $txt['skc_history_restore_sub']),
		array('int', 'skc_history_max', 'subtext' => $txt['skc_history_max_sub'], 'min' => 0),
		array('int', 'skc_history_days', 'subtext' => $txt['skc_history_days_sub'], 'postinput' => $txt['skc_days'], 'min' => 0),
		array('callback', 'skc_history_stats'),
	);

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $scripturl . '?action=admin;area=skcomposer;sa=history;save';
	$context['settings_title'] = $txt['skc_admin_history'];

	if (isset($_GET['save']))
	{
		checkSession();

		foreach (array('skc_history_max', 'skc_history_days') as $key)
			if (isset($_POST[$key]))
				$_POST[$key] = max(0, (int) $_POST[$key]);
		if (!isset($_POST['skc_history_view']) || !in_array($_POST['skc_history_view'], array('mods', 'authors', 'all'), true))
			$_POST['skc_history_view'] = 'authors';

		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=skcomposer;sa=history');
	}

	if (isset($_GET['prune']) || isset($_GET['clearall']))
	{
		checkSession('get');
		$deleted = isset($_GET['clearall']) ? skc_history_clear() : skc_history_prune();
		redirectexit('action=admin;area=skcomposer;sa=history;pruned=' . $deleted);
	}

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), COUNT(DISTINCT id_msg), COALESCE(SUM(LENGTH(body)), 0)
		FROM {db_prefix}skc_history',
		array()
	);
	list ($revisions, $posts, $bytes) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$context['skc_stats'] = array(
		'revisions' => comma_format((int) $revisions),
		'posts' => comma_format((int) $posts),
		'size' => skc_format_bytes((float) $bytes),
		'pruned' => isset($_GET['pruned']) ? (int) $_GET['pruned'] : null,
		'prune_href' => $scripturl . '?action=admin;area=skcomposer;sa=history;prune;' . $context['session_var'] . '=' . $context['session_id'],
		'clear_href' => $scripturl . '?action=admin;area=skcomposer;sa=history;clearall;' . $context['session_var'] . '=' . $context['session_id'],
	);

	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

/**
 * Apply the retention rules to the whole table and drop history of deleted posts.
 *
 * @return int Rows deleted.
 */
function skc_history_prune()
{
	global $smcFunc;

	$deleted = 0;

	$days = (int) skc_opt('skc_history_days');
	if ($days > 0)
	{
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}skc_history
			WHERE rev_time < {int:cutoff}',
			array('cutoff' => time() - $days * 86400)
		);
		$deleted += (int) $smcFunc['db_affected_rows']();
	}

	// History of posts that no longer exist.
	do
	{
		$request = $smcFunc['db_query']('', '
			SELECT DISTINCT h.id_msg
			FROM {db_prefix}skc_history AS h
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = h.id_msg)
			WHERE m.id_msg IS NULL
			LIMIT 500',
			array()
		);
		$orphans = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$orphans[] = (int) $row['id_msg'];
		$smcFunc['db_free_result']($request);

		if (!empty($orphans))
		{
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}skc_history
				WHERE id_msg IN ({array_int:orphans})',
				array('orphans' => $orphans)
			);
			$deleted += (int) $smcFunc['db_affected_rows']();
		}
	}
	while (count($orphans) === 500);

	// Posts over the per-post limit.
	$max = (int) skc_opt('skc_history_max');
	if ($max > 0)
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_msg
			FROM {db_prefix}skc_history
			GROUP BY id_msg
			HAVING COUNT(*) > {int:max}',
			array('max' => $max)
		);
		$over = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$over[] = (int) $row['id_msg'];
		$smcFunc['db_free_result']($request);

		foreach ($over as $id_msg)
			$deleted += skc_history_trim($id_msg);
	}

	return $deleted;
}

/**
 * Delete every stored revision.
 *
 * @return int Rows deleted.
 */
function skc_history_clear()
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}skc_history', array());
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}skc_history', array());

	return (int) $count;
}

/**
 * Human-readable byte count.
 *
 * @param float $bytes
 * @return string
 */
function skc_format_bytes($bytes)
{
	$units = array('B', 'KB', 'MB', 'GB');
	$i = 0;
	while ($bytes >= 1024 && $i < count($units) - 1)
	{
		$bytes /= 1024;
		$i++;
	}
	return ($i === 0 ? (int) $bytes : number_format($bytes, 1)) . ' ' . $units[$i];
}
