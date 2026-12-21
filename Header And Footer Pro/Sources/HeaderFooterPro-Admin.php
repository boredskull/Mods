<?php
/**
 * Header And Footer Pro - admin area
 *
 * @package HeaderFooterPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

function hfpro_admin()
{
	global $context, $txt, $sourcedir;

	isAllowedTo('admin_forum');

	require_once($sourcedir . '/HeaderFooterPro.php');
	loadLanguage('HeaderFooterPro');
	loadTemplate('HeaderFooterProAdmin');
	loadCSSFile('hfpro.css', array('minimize' => true), 'smf_hfpro');
	loadJavaScriptFile('hfpro_admin.js', array('defer' => true, 'minimize' => true), 'smf_hfpro_admin');

	$subActions = array(
		'list' => 'hfpro_admin_list',
		'edit' => 'hfpro_admin_edit',
		'delete' => 'hfpro_admin_delete',
		'toggle' => 'hfpro_admin_toggle',
		'duplicate' => 'hfpro_admin_duplicate',
		'order' => 'hfpro_admin_order',
		'settings' => 'hfpro_admin_settings',
		'transfer' => 'hfpro_admin_transfer',
	);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'list';

	$context['page_title'] = $txt['hfpro_admin_title'];
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['hfpro_admin_title'],
		'description' => $txt['hfpro_admin_desc'],
		'tabs' => array(
			'list' => array('description' => $txt['hfpro_admin_desc']),
			'edit' => array('description' => $txt['hfpro_edit_desc']),
			'settings' => array('description' => $txt['hfpro_settings_desc']),
			'transfer' => array('description' => $txt['hfpro_transfer_desc']),
		),
	);

	call_user_func($subActions[$sa]);
}

/**
 * Column => insert type, shared by insert, update and import.
 */
function hfpro_columns()
{
	return array(
		'title' => 'string-255',
		'content' => 'string',
		'content_type' => 'string-10',
		'position' => 'string-20',
		'sort_order' => 'int',
		'enabled' => 'int',
		'box_style' => 'string-20',
		'css_class' => 'string-255',
		'dismissible' => 'int',
		'device' => 'string-10',
		'groups_allow' => 'string',
		'groups_deny' => 'string',
		'pages_include' => 'string',
		'pages_exclude' => 'string',
		'boards_include' => 'string',
		'boards_exclude' => 'string',
		'themes' => 'string',
		'languages' => 'string',
		'start_time' => 'int',
		'end_time' => 'int',
		'use_vars' => 'int',
		'show_admin' => 'int',
		'updated' => 'int',
		'style' => 'string',
	);
}

function hfpro_default_block()
{
	return array(
		'id_block' => 0,
		'title' => '',
		'content' => '',
		'content_type' => 'html',
		'position' => 'before_content',
		'sort_order' => 0,
		'enabled' => 1,
		'box_style' => 'none',
		'css_class' => '',
		'dismissible' => 0,
		'device' => 'all',
		'groups_allow' => '',
		'groups_deny' => '',
		'pages_include' => '',
		'pages_exclude' => '',
		'boards_include' => '',
		'boards_exclude' => '',
		'themes' => '',
		'languages' => '',
		'start_time' => 0,
		'end_time' => 0,
		'use_vars' => 0,
		'show_admin' => 0,
		'updated' => 0,
		'style' => '',
	);
}

/**
 * Cleans a block array (from the form or an import file) into storable values.
 */
function hfpro_normalize_block($in, &$errors)
{
	global $smcFunc;

	$b = hfpro_default_block();

	$title = isset($in['title']) ? trim((string) $in['title']) : '';
	$b['title'] = $smcFunc['substr']($smcFunc['htmlspecialchars'](un_htmlspecialchars(strip_tags($title))), 0, 200);

	$b['content'] = isset($in['content']) ? str_replace("\r\n", "\n", (string) $in['content']) : '';

	$b['content_type'] = isset($in['content_type']) && in_array($in['content_type'], hfpro_content_types(), true) ? $in['content_type'] : 'html';
	$b['position'] = isset($in['position']) && in_array($in['position'], hfpro_positions(), true) ? $in['position'] : 'before_content';
	$b['box_style'] = isset($in['box_style']) && array_key_exists($in['box_style'], hfpro_box_styles()) ? $in['box_style'] : 'none';
	$b['device'] = isset($in['device']) && in_array($in['device'], hfpro_devices(), true) ? $in['device'] : 'all';
	$b['css_class'] = isset($in['css_class']) ? substr(trim(preg_replace('~[^A-Za-z0-9_\- ]~', '', (string) $in['css_class'])), 0, 255) : '';
	$b['sort_order'] = isset($in['sort_order']) ? (int) $in['sort_order'] : 0;

	foreach (array('enabled', 'dismissible', 'use_vars', 'show_admin') as $flag)
		$b[$flag] = !empty($in[$flag]) ? 1 : 0;

	foreach (array('groups_allow', 'groups_deny', 'boards_include', 'boards_exclude', 'themes') as $list)
		$b[$list] = isset($in[$list]) ? implode(',', hfpro_csv_ints($in[$list])) : '';

	foreach (array('pages_include', 'pages_exclude', 'languages') as $list)
		$b[$list] = isset($in[$list]) ? implode(',', hfpro_csv_tokens($in[$list])) : '';

	$b['style'] = json_encode(hfpro_normalize_style(isset($in['style']) ? $in['style'] : array()), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

	$b['start_time'] = isset($in['start_time']) ? max(0, (int) $in['start_time']) : 0;
	$b['end_time'] = isset($in['end_time']) ? max(0, (int) $in['end_time']) : 0;

	if ($b['title'] === '')
		$errors[] = 'hfpro_err_title';

	if (trim($b['content']) === '')
		$errors[] = 'hfpro_err_content';

	if ($b['position'] === 'head' && in_array($b['content_type'], array('bbc', 'text'), true))
		$errors[] = 'hfpro_err_head_type';

	if (!empty($b['start_time']) && !empty($b['end_time']) && $b['end_time'] <= $b['start_time'])
		$errors[] = 'hfpro_err_schedule';

	// Box styles and dismissing only make sense for visible blocks.
	if ($b['position'] === 'head' || in_array($b['content_type'], array('css', 'js'), true))
	{
		$b['box_style'] = 'none';
		$b['dismissible'] = 0;
		$b['device'] = 'all';
	}

	return $b;
}

function hfpro_save_block($b, $id = 0)
{
	global $smcFunc;

	$cols = hfpro_columns();
	$b['updated'] = time();

	$values = array();
	foreach ($cols as $col => $type)
		$values[$col] = $b[$col];

	if (empty($id))
	{
		$smcFunc['db_insert']('insert',
			'{db_prefix}hfpro_blocks',
			$cols,
			array(array_values($values)),
			array('id_block')
		);
		$id = $smcFunc['db_insert_id']('{db_prefix}hfpro_blocks', 'id_block');
	}
	else
	{
		$set = array();
		foreach ($cols as $col => $type)
			$set[] = $col . ' = {' . ($type === 'int' ? 'int' : 'string') . ':' . $col . '}';

		$values['id_block'] = (int) $id;
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}hfpro_blocks
			SET ' . implode(', ', $set) . '
			WHERE id_block = {int:id_block}',
			$values
		);
	}

	hfpro_flush_cache();

	return (int) $id;
}

function hfpro_load_block($id)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT *
		FROM {db_prefix}hfpro_blocks
		WHERE id_block = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	return $row ?: null;
}

function hfpro_tz()
{
	$tz = function_exists('getUserTimezone') ? getUserTimezone() : date_default_timezone_get();

	try
	{
		return new DateTimeZone($tz);
	}
	catch (Exception $e)
	{
		return new DateTimeZone('UTC');
	}
}

function hfpro_to_ts($value)
{
	$value = trim((string) $value);
	if ($value === '')
		return 0;

	$dt = DateTime::createFromFormat('Y-m-d\TH:i', substr($value, 0, 16), hfpro_tz());

	return $dt ? $dt->getTimestamp() : 0;
}

function hfpro_from_ts($ts)
{
	if (empty($ts))
		return '';

	$dt = new DateTime('@' . (int) $ts);
	$dt->setTimezone(hfpro_tz());

	return $dt->format('Y-m-d\TH:i');
}

/**
 * Block list, grouped by position.
 */
function hfpro_admin_list()
{
	global $context, $smcFunc, $txt;

	$context['hfpro_blocks'] = array_fill_keys(hfpro_positions(), array());
	$now = time();

	$request = $smcFunc['db_query']('', '
		SELECT id_block, title, content_type, position, sort_order, enabled, box_style, dismissible, device,
			groups_allow, groups_deny, pages_include, pages_exclude, boards_include, boards_exclude,
			themes, languages, start_time, end_time, show_admin
		FROM {db_prefix}hfpro_blocks
		ORDER BY sort_order, id_block',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if (!$row['enabled'])
			$row['status'] = 'off';
		elseif (!empty($row['end_time']) && $now >= $row['end_time'])
			$row['status'] = 'expired';
		elseif (!empty($row['start_time']) && $now < $row['start_time'])
			$row['status'] = 'scheduled';
		else
			$row['status'] = 'live';

		$rules = array();
		if ($row['groups_allow'] !== '' || $row['groups_deny'] !== '')
			$rules[] = $txt['hfpro_rule_groups'];
		if ($row['pages_include'] !== '' || $row['pages_exclude'] !== '')
			$rules[] = $txt['hfpro_rule_pages'];
		if ($row['boards_include'] !== '' || $row['boards_exclude'] !== '')
			$rules[] = $txt['hfpro_rule_boards'];
		if ($row['themes'] !== '')
			$rules[] = $txt['hfpro_rule_themes'];
		if ($row['languages'] !== '')
			$rules[] = $txt['hfpro_rule_languages'];
		if ($row['device'] !== 'all')
			$rules[] = $txt['hfpro_device_' . $row['device']];
		if (!empty($row['dismissible']))
			$rules[] = $txt['hfpro_rule_dismissible'];
		if (!empty($row['show_admin']))
			$rules[] = $txt['hfpro_rule_admin'];
		$row['rules'] = $rules;

		$row['start_text'] = !empty($row['start_time']) ? timeformat($row['start_time']) : '';
		$row['end_text'] = !empty($row['end_time']) ? timeformat($row['end_time']) : '';

		$pos = in_array($row['position'], hfpro_positions(), true) ? $row['position'] : 'before_content';
		$context['hfpro_blocks'][$pos][] = $row;
	}
	$smcFunc['db_free_result']($request);

	$context['hfpro_message'] = '';
	foreach (array('saved', 'deleted', 'ordered', 'imported') as $msg)
		if (isset($_GET[$msg]))
			$context['hfpro_message'] = $msg === 'imported' ? sprintf($txt['hfpro_msg_imported'], (int) $_GET['imported']) : $txt['hfpro_msg_' . $msg];

	$context['sub_template'] = 'hfpro_list';
}

/**
 * Add / edit form with server-side preview.
 */
function hfpro_admin_edit()
{
	global $context, $txt, $smcFunc;

	$id = isset($_REQUEST['id']) ? (int) $_REQUEST['id'] : 0;
	$block = hfpro_default_block();

	if ($id > 0)
	{
		$block = hfpro_load_block($id);
		if ($block === null)
			fatal_lang_error('hfpro_err_not_found', false);
	}

	$errors = array();
	$context['hfpro_preview'] = null;

	if (isset($_POST['save']) || isset($_POST['preview']))
	{
		checkSession('post');

		$in = array();
		foreach (array('title', 'content', 'content_type', 'position', 'box_style', 'device', 'css_class', 'sort_order', 'pages_include', 'pages_exclude') as $k)
			$in[$k] = isset($_POST[$k]) && is_string($_POST[$k]) ? $_POST[$k] : '';
		foreach (array('enabled', 'dismissible', 'use_vars', 'show_admin') as $k)
			$in[$k] = !empty($_POST[$k]);
		foreach (array('groups_allow', 'groups_deny', 'boards_include', 'boards_exclude', 'themes', 'languages') as $k)
			$in[$k] = isset($_POST[$k]) && is_array($_POST[$k]) ? $_POST[$k] : array();
		$in['style'] = isset($_POST['style']) && is_array($_POST['style']) ? $_POST['style'] : array();
		$in['start_time'] = hfpro_to_ts(isset($_POST['start_time']) && is_string($_POST['start_time']) ? $_POST['start_time'] : '');
		$in['end_time'] = hfpro_to_ts(isset($_POST['end_time']) && is_string($_POST['end_time']) ? $_POST['end_time'] : '');

		$block = hfpro_normalize_block($in, $errors);
		$block['id_block'] = $id;

		if (isset($_POST['preview']))
		{
			$errors = array_diff($errors, array('hfpro_err_title'));
			$preview = $block;
			$preview['dismissible'] = 0;
			$preview['updated'] = time();

			if ($block['position'] === 'head' || in_array($block['content_type'], array('css', 'js'), true))
				$context['hfpro_preview'] = array('code' => true, 'html' => $smcFunc['htmlspecialchars'](hfpro_render_block($preview)));
			else
				$context['hfpro_preview'] = array('code' => false, 'html' => hfpro_render_block($preview));
		}
		elseif (empty($errors))
		{
			hfpro_save_block($block, $id);
			redirectexit('action=admin;area=hfpro;sa=list;saved');
		}
	}

	$context['hfpro_block'] = $block;
	$context['hfpro_style'] = hfpro_normalize_style($block['style']);
	$context['hfpro_style_options'] = hfpro_style_options();
	$context['hfpro_block']['start_input'] = hfpro_from_ts($block['start_time']);
	$context['hfpro_block']['end_input'] = hfpro_from_ts($block['end_time']);
	$context['hfpro_errors'] = array();
	foreach (array_unique($errors) as $e)
		$context['hfpro_errors'][] = $txt[$e];

	hfpro_load_form_options();

	$context['page_title'] = $id ? $txt['hfpro_edit_block'] : $txt['hfpro_add_block'];
	$context['sub_template'] = 'hfpro_edit';
}

/**
 * Membergroups, boards, themes and languages for the targeting fields.
 */
function hfpro_load_form_options()
{
	global $context, $smcFunc, $txt;

	$context['hfpro_groups'] = array(
		-1 => $txt['hfpro_guests'],
		0 => $txt['hfpro_regular_members'],
	);
	$request = $smcFunc['db_query']('', '
		SELECT id_group, group_name, min_posts
		FROM {db_prefix}membergroups
		ORDER BY min_posts, CASE WHEN id_group < 4 THEN id_group ELSE 4 END, group_name',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$context['hfpro_groups'][(int) $row['id_group']] = $row['group_name'] . ($row['min_posts'] != -1 ? ' (' . $txt['hfpro_post_group'] . ')' : '');
	$smcFunc['db_free_result']($request);

	$context['hfpro_boards'] = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_board, b.name, b.child_level, c.id_cat, c.name AS cat_name
		FROM {db_prefix}boards AS b
			INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		ORDER BY c.cat_order, b.board_order',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if (!isset($context['hfpro_boards'][$row['id_cat']]))
			$context['hfpro_boards'][$row['id_cat']] = array('name' => $row['cat_name'], 'boards' => array());
		$context['hfpro_boards'][$row['id_cat']]['boards'][(int) $row['id_board']] = array(
			'name' => $row['name'],
			'level' => (int) $row['child_level'],
		);
	}
	$smcFunc['db_free_result']($request);

	$context['hfpro_themes'] = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_theme, value
		FROM {db_prefix}themes
		WHERE variable = {string:name}
			AND id_member = {int:zero}
		ORDER BY id_theme',
		array('name' => 'name', 'zero' => 0)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$context['hfpro_themes'][(int) $row['id_theme']] = $row['value'];
	$smcFunc['db_free_result']($request);

	$context['hfpro_languages'] = array();
	foreach (getLanguages() as $key => $lang)
		$context['hfpro_languages'][$key] = !empty($lang['name']) ? $lang['name'] : $key;

	$context['hfpro_vars'] = array('{username}', '{user_id}', '{forum_name}', '{scripturl}', '{boardurl}', '{theme_url}',
		'{images_url}', '{default_theme_url}', '{language}', '{year}', '{datetime}', '{board_id}', '{board_name}',
		'{topic_id}', '{total_members}', '{total_posts}', '{total_topics}', '{latest_member}');
}

function hfpro_admin_delete()
{
	global $smcFunc;

	checkSession('get');

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}hfpro_blocks
		WHERE id_block = {int:id}',
		array('id' => isset($_GET['id']) ? (int) $_GET['id'] : 0)
	);

	hfpro_flush_cache();
	redirectexit('action=admin;area=hfpro;sa=list;deleted');
}

function hfpro_admin_toggle()
{
	global $smcFunc;

	checkSession('get');

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}hfpro_blocks
		SET enabled = 1 - enabled
		WHERE id_block = {int:id}',
		array('id' => isset($_GET['id']) ? (int) $_GET['id'] : 0)
	);

	hfpro_flush_cache();
	redirectexit('action=admin;area=hfpro;sa=list');
}

function hfpro_admin_duplicate()
{
	global $txt;

	checkSession('get');

	$block = hfpro_load_block(isset($_GET['id']) ? (int) $_GET['id'] : 0);
	if ($block === null)
		fatal_lang_error('hfpro_err_not_found', false);

	$block['title'] = sprintf($txt['hfpro_copy_of'], $block['title']);
	$block['enabled'] = 0;
	$new = hfpro_save_block($block);

	redirectexit('action=admin;area=hfpro;sa=edit;id=' . $new);
}

function hfpro_admin_order()
{
	global $smcFunc;

	checkSession('post');

	if (!empty($_POST['order']) && is_array($_POST['order']))
	{
		// One query for the whole list. Ids and positions are cast to integers.
		$cases = array();
		foreach ($_POST['order'] as $id => $order)
			if ((int) $id > 0)
				$cases[(int) $id] = 'WHEN ' . (int) $id . ' THEN ' . (int) $order;

		foreach (array_chunk($cases, 500, true) as $chunk)
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}hfpro_blocks
				SET sort_order = CASE id_block ' . implode(' ', $chunk) . ' ELSE sort_order END
				WHERE id_block IN ({array_int:ids})',
				array('ids' => array_keys($chunk))
			);
		hfpro_flush_cache();
	}

	redirectexit('action=admin;area=hfpro;sa=list;ordered');
}

function hfpro_admin_settings()
{
	global $context, $txt, $scripturl, $sourcedir;

	require_once($sourcedir . '/ManageServer.php');

	$config_vars = array(
		array('check', 'hfpro_enabled'),
		array('int', 'hfpro_cache_ttl', 'postinput' => $txt['hfpro_seconds'], 'min' => 0),
		array('int', 'hfpro_forum_width', 'postinput' => 'px', 'min' => 400, 'subtext' => $txt['hfpro_forum_width_sub']),
		array('text', 'hfpro_skip_actions', 'size' => 60, 'subtext' => $txt['hfpro_skip_actions_sub']),
	);

	if (isset($_GET['save']))
	{
		checkSession();
		if (isset($_POST['hfpro_cache_ttl']))
			$_POST['hfpro_cache_ttl'] = max(0, (int) $_POST['hfpro_cache_ttl']);
		if (isset($_POST['hfpro_forum_width']))
			$_POST['hfpro_forum_width'] = max(400, min(4000, (int) $_POST['hfpro_forum_width']));
		if (isset($_POST['hfpro_skip_actions']))
			$_POST['hfpro_skip_actions'] = implode(', ', hfpro_csv_tokens($_POST['hfpro_skip_actions']));

		saveDBSettings($config_vars);
		hfpro_flush_cache();
		redirectexit('action=admin;area=hfpro;sa=settings');
	}

	$context['post_url'] = $scripturl . '?action=admin;area=hfpro;sa=settings;save';
	$context['settings_title'] = $txt['hfpro_tab_settings'];
	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

/**
 * Export to / import from JSON.
 */
function hfpro_admin_transfer()
{
	global $context, $smcFunc, $txt;

	$context['hfpro_errors'] = array();

	if (isset($_GET['export']))
	{
		checkSession('get');

		$blocks = array();
		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}hfpro_blocks
			ORDER BY position, sort_order, id_block',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			unset($row['id_block'], $row['updated']);
			$blocks[] = $row;
		}
		$smcFunc['db_free_result']($request);

		$json = json_encode(array(
			'format' => 'header-footer-pro',
			'version' => HFPRO_VERSION,
			'exported' => gmdate('c'),
			'blocks' => $blocks,
		), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		while (ob_get_level() > 0)
			@ob_end_clean();

		header('Content-Type: application/json; charset=UTF-8');
		header('Content-Disposition: attachment; filename="header-footer-pro-' . date('Y-m-d') . '.json"');
		header('Content-Length: ' . strlen($json));
		echo $json;
		obExit(false);
	}

	if (isset($_POST['import']))
	{
		checkSession('post');

		$raw = '';
		if (!empty($_FILES['import_file']['tmp_name']) && is_uploaded_file($_FILES['import_file']['tmp_name']))
			$raw = (string) file_get_contents($_FILES['import_file']['tmp_name']);
		elseif (!empty($_POST['import_json']) && is_string($_POST['import_json']))
			$raw = $_POST['import_json'];

		$data = $raw !== '' ? json_decode($raw, true) : null;

		if (!is_array($data) || !isset($data['format']) || $data['format'] !== 'header-footer-pro' || empty($data['blocks']) || !is_array($data['blocks']))
			$context['hfpro_errors'][] = $txt['hfpro_err_import'];
		else
		{
			$count = 0;
			foreach ($data['blocks'] as $in)
			{
				if (!is_array($in))
					continue;

				$errs = array();
				$block = hfpro_normalize_block($in, $errs);
				if (in_array('hfpro_err_content', $errs, true) || in_array('hfpro_err_head_type', $errs, true))
					continue;

				if ($block['title'] === '')
					$block['title'] = $txt['hfpro_imported_block'];

				if (!empty($_POST['import_disabled']))
					$block['enabled'] = 0;

				if (empty($_POST['import_keep_targets']))
				{
					// Board, group and theme IDs rarely match between forums.
					foreach (array('groups_allow', 'groups_deny', 'boards_include', 'boards_exclude', 'themes') as $k)
						$block[$k] = '';
				}

				hfpro_save_block($block);
				$count++;
			}

			redirectexit('action=admin;area=hfpro;sa=list;imported=' . $count);
		}
	}

	$context['sub_template'] = 'hfpro_transfer';
}
