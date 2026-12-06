<?php
/**
 * Yuletide - admin panel
 *
 * @package Yuletide
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.1
 */

if (!defined('SMF'))
	die('No direct access...');

function yuletide_admin()
{
	global $context, $txt, $sourcedir;

	isAllowedTo('admin_forum');
	require_once($sourcedir . '/Yuletide.php');
	yuletide_lang();
	loadTemplate('Yuletide');
	loadCSSFile('yuletide.css', array('minimize' => true), 'smf_yuletide');
	require_once($sourcedir . '/ManageServer.php');
	require_once($sourcedir . '/Yuletide.php');

	$subActions = array(
		'settings' => 'yuletide_admin_settings',
		'advent' => 'yuletide_admin_advent',
		'santa' => 'yuletide_admin_santa',
		'hunt' => 'yuletide_admin_hunt',
	);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'settings';
	$context['sub_action'] = $sa;
	$context['page_title'] = $txt['yuletide_admin'];

	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['yuletide_admin'],
		'description' => $txt['yuletide_admin_desc'],
		'tabs' => array(
			'settings' => array('description' => $txt['yuletide_admin_settings_desc']),
			'advent' => array('description' => $txt['yuletide_admin_advent_desc']),
			'santa' => array('description' => $txt['yuletide_admin_santa_desc']),
			'hunt' => array('description' => $txt['yuletide_admin_hunt_desc']),
		),
	);

	call_user_func($subActions[$sa]);
}

/* ---------------- Settings ---------------- */

function yuletide_admin_settings($return_config = false)
{
	global $context, $txt, $scripturl;

	$config_vars = array(
		array('title', 'yuletide_settings_general'),
		array('select', 'yuletide_mode', array(
			'auto' => $txt['yuletide_mode_auto'],
			'on' => $txt['yuletide_mode_on'],
			'off' => $txt['yuletide_mode_off'],
		)),
		array('text', 'yuletide_season_start', 6),
		array('text', 'yuletide_season_end', 6),
		array('check', 'yuletide_menu', 'text_label' => $txt['yuletide_set_menu']),
		'',
		array('check', 'yuletide_banner'),
		array('select', 'yuletide_banner_where', array(
			'all' => $txt['yuletide_banner_where_all'],
			'index' => $txt['yuletide_banner_where_index'],
		)),
		array('large_text', 'yuletide_banner_text', 3),
		array('large_text', 'yuletide_banner_xmas', 3),
		array('check', 'yuletide_countdown'),
		array('check', 'yuletide_banner_dismiss', 'text_label' => $txt['yuletide_set_banner_dismiss']),

		array('title', 'yuletide_settings_effects'),
		array('check', 'yuletide_snow'),
		array('int', 'yuletide_snow_density', 'min' => 10, 'max' => 400),
		array('select', 'yuletide_snow_style', array(
			'soft' => $txt['yuletide_snow_style_soft'],
			'flakes' => $txt['yuletide_snow_style_flakes'],
			'mixed' => $txt['yuletide_snow_style_mixed'],
		)),
		array('check', 'yuletide_snow_wind'),
		'',
		array('check', 'yuletide_lights'),
		array('select', 'yuletide_lights_style', array(
			'multi' => $txt['yuletide_lights_style_multi'],
			'warm' => $txt['yuletide_lights_style_warm'],
			'icy' => $txt['yuletide_lights_style_icy'],
		)),
		array('check', 'yuletide_sleigh'),
		array('int', 'yuletide_sleigh_interval', 'min' => 20, 'max' => 3600),
		array('check', 'yuletide_hats'),
		array('check', 'yuletide_caps'),
		'',
		array('check', 'yuletide_toggle'),
		array('check', 'yuletide_reduced_motion'),

		array('title', 'yuletide_settings_features'),
		array('check', 'yuletide_advent', 'text_label' => $txt['yuletide_set_advent']),
		array('check', 'yuletide_advent_25'),
		'',
		array('check', 'yuletide_santa', 'text_label' => $txt['yuletide_set_santa']),
		array('text', 'yuletide_santa_budget', 30, 'text_label' => $txt['yuletide_set_santa_budget']),
		array('text', 'yuletide_santa_signup_by', 30, 'text_label' => $txt['yuletide_set_santa_signup_by']),
		array('text', 'yuletide_santa_send_by', 30, 'text_label' => $txt['yuletide_set_santa_send_by']),
		'',
		array('check', 'yuletide_hunt', 'text_label' => $txt['yuletide_set_hunt']),
		array('int', 'yuletide_hunt_chance', 'min' => 0, 'max' => 100),
		array('int', 'yuletide_hunt_cap', 'min' => 1, 'max' => 1000),
	);

	if ($return_config)
		return $config_vars;

	if (isset($_GET['save']))
	{
		checkSession();

		foreach (array('yuletide_season_start' => '12-01', 'yuletide_season_end' => '01-06') as $key => $default)
		{
			$value = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
			$_POST[$key] = yuletide_md_valid($value) ? $value : $default;
		}

		$ranges = array(
			'yuletide_snow_density' => array(10, 400, 90),
			'yuletide_sleigh_interval' => array(20, 3600, 90),
			'yuletide_hunt_chance' => array(0, 100, 8),
			'yuletide_hunt_cap' => array(1, 1000, 10),
		);
		foreach ($ranges as $key => $range)
		{
			$value = isset($_POST[$key]) && is_numeric($_POST[$key]) ? (int) $_POST[$key] : $range[2];
			$_POST[$key] = max($range[0], min($range[1], $value));
		}

		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=yuletide;sa=settings');
	}

	$context['post_url'] = $scripturl . '?action=admin;area=yuletide;sa=settings;save';
	$context['settings_title'] = $txt['yuletide_admin_settings'];
	$context['sub_template'] = 'show_settings';
	prepareDBSettingContext($config_vars);
}

/* ---------------- Advent calendar editor ---------------- */

function yuletide_admin_advent()
{
	global $context, $txt, $scripturl, $smcFunc, $sourcedir;

	require_once($sourcedir . '/Subs-Post.php');

	if (isset($_GET['save']))
	{
		checkSession();

		$rows = array();
		for ($day = 1; $day <= 25; $day++)
		{
			$title = isset($_POST['yt_title'][$day]) && is_string($_POST['yt_title'][$day]) ? trim($_POST['yt_title'][$day]) : '';
			$title = $smcFunc['htmlspecialchars']($smcFunc['substr']($title, 0, 120), ENT_QUOTES);

			$body = isset($_POST['yt_body'][$day]) && is_string($_POST['yt_body'][$day]) ? $_POST['yt_body'][$day] : '';
			$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
			preparsecode($body);

			$rows[] = array($day, $title, $body);
		}

		$smcFunc['db_insert']('replace',
			'{db_prefix}yuletide_advent',
			array('day' => 'int', 'title' => 'string', 'body' => 'string'),
			$rows,
			array('day')
		);

		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=yuletide;sa=advent');
	}

	$state = yuletide_advent_state();

	$doors = array();
	for ($day = 1; $day <= 25; $day++)
		$doors[$day] = array('title' => '', 'body' => '', 'opens' => 0);

	$request = $smcFunc['db_query']('', '
		SELECT day, title, body
		FROM {db_prefix}yuletide_advent',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$day = (int) $row['day'];
		if (!isset($doors[$day]))
			continue;
		$doors[$day]['title'] = $row['title'];
		$doors[$day]['body'] = un_preparsecode($row['body']);
	}
	$smcFunc['db_free_result']($request);

	$request = $smcFunc['db_query']('', '
		SELECT day, COUNT(*) AS opens
		FROM {db_prefix}yuletide_advent_open
		WHERE year = {int:year}
		GROUP BY day',
		array('year' => $state['year'])
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		if (isset($doors[(int) $row['day']]))
			$doors[(int) $row['day']]['opens'] = (int) $row['opens'];
	$smcFunc['db_free_result']($request);

	$context['yuletide_admin_doors'] = $doors;
	$context['yuletide_admin_year'] = $state['year'];
	$context['yuletide_saved'] = !empty($_SESSION['adm-save']);
	unset($_SESSION['adm-save']);
	$context['post_url'] = $scripturl . '?action=admin;area=yuletide;sa=advent;save';
	$context['sub_template'] = 'yuletide_admin_advent';
}

/* ---------------- Secret Santa management ---------------- */

function yuletide_admin_santa()
{
	global $context, $txt, $scripturl, $smcFunc, $modSettings, $sourcedir, $user_info;

	$status = isset($modSettings['yuletide_santa_status']) ? $modSettings['yuletide_santa_status'] : 'closed';
	$context['yuletide_notice'] = '';

	if (isset($_POST['yt_do']) && is_string($_POST['yt_do']))
	{
		checkSession();
		$do = $_POST['yt_do'];

		if ($do === 'open' && $status !== 'drawn')
			updateSettings(array('yuletide_santa_status' => 'signup'));
		elseif ($do === 'close' && $status === 'signup')
			updateSettings(array('yuletide_santa_status' => 'closed'));
		elseif ($do === 'remove' && $status !== 'drawn' && !empty($_POST['member']))
		{
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}yuletide_santa
				WHERE id_member = {int:member}',
				array('member' => (int) $_POST['member'])
			);
		}
		elseif ($do === 'draw' && $status !== 'drawn')
		{
			$result = yuletide_santa_draw();
			if ($result !== true)
			{
				$_SESSION['yuletide_notice'] = $result;
				redirectexit('action=admin;area=yuletide;sa=santa');
			}
		}
		elseif ($do === 'reset')
		{
			$smcFunc['db_query']('truncate_table', '
				TRUNCATE {db_prefix}yuletide_santa_pairs',
				array()
			);
			$smcFunc['db_query']('truncate_table', '
				TRUNCATE {db_prefix}yuletide_santa',
				array()
			);
			updateSettings(array('yuletide_santa_status' => 'closed'));
		}

		redirectexit('action=admin;area=yuletide;sa=santa');
	}

	if (!empty($_SESSION['yuletide_notice']))
	{
		$context['yuletide_notice'] = $_SESSION['yuletide_notice'];
		unset($_SESSION['yuletide_notice']);
	}

	$people = array();
	$request = $smcFunc['db_query']('', '
		SELECT s.id_member, s.wishlist, s.joined, mem.real_name,
			p.id_receiver, p.sent, p.received, rec.real_name AS receiver_name
		FROM {db_prefix}yuletide_santa AS s
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = s.id_member)
			LEFT JOIN {db_prefix}yuletide_santa_pairs AS p ON (p.id_giver = s.id_member)
			LEFT JOIN {db_prefix}members AS rec ON (rec.id_member = p.id_receiver)
		ORDER BY s.joined ASC',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$people[] = array(
			'id' => (int) $row['id_member'],
			'name' => $row['real_name'] !== null ? '<a href="' . $scripturl . '?action=profile;u=' . $row['id_member'] . '">' . $row['real_name'] . '</a>' : $txt['yuletide_deleted_member'],
			'wishlist' => yuletide_format_text($row['wishlist']),
			'joined' => timeformat($row['joined']),
			'receiver' => $row['id_receiver'] === null ? '' : ($row['receiver_name'] !== null ? '<a href="' . $scripturl . '?action=profile;u=' . $row['id_receiver'] . '">' . $row['receiver_name'] . '</a>' : $txt['yuletide_deleted_member']),
			'sent' => !empty($row['sent']),
			'received' => !empty($row['received']),
		);
	$smcFunc['db_free_result']($request);

	$context['yuletide_admin_santa'] = array(
		'status' => $status,
		'people' => $people,
		'enabled' => !empty($modSettings['yuletide_santa']),
	);
	$context['post_url'] = $scripturl . '?action=admin;area=yuletide;sa=santa';
	$context['sub_template'] = 'yuletide_admin_santa';
}

/**
 * Pair everyone up in one big loop (so nobody draws themselves) and PM the Santas.
 *
 * @return true|string True on success, or an error message.
 */
function yuletide_santa_draw()
{
	global $smcFunc, $txt, $scripturl, $sourcedir, $user_info, $context;

	$members = array();
	$request = $smcFunc['db_query']('', '
		SELECT s.id_member, mem.real_name
		FROM {db_prefix}yuletide_santa AS s
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = s.id_member)',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$members[(int) $row['id_member']] = $row['real_name'];
	$smcFunc['db_free_result']($request);

	if (count($members) < 3)
		return $txt['yuletide_santa_need_more'];

	// Fisher-Yates with a CSPRNG.
	$ids = array_keys($members);
	for ($i = count($ids) - 1; $i > 0; $i--)
	{
		$j = random_int(0, $i);
		$tmp = $ids[$i];
		$ids[$i] = $ids[$j];
		$ids[$j] = $tmp;
	}

	$pairs = array();
	$n = count($ids);
	for ($i = 0; $i < $n; $i++)
		$pairs[] = array($ids[$i], $ids[($i + 1) % $n], 0, 0, '', '');

	$smcFunc['db_query']('truncate_table', '
		TRUNCATE {db_prefix}yuletide_santa_pairs',
		array()
	);
	$smcFunc['db_insert']('insert',
		'{db_prefix}yuletide_santa_pairs',
		array('id_giver' => 'int', 'id_receiver' => 'int', 'sent' => 'int', 'received' => 'int', 'santa_note' => 'string', 'giftee_note' => 'string'),
		$pairs,
		array('id_giver')
	);

	updateSettings(array('yuletide_santa_status' => 'drawn'));

	// Tell every Santa who they're buying for.
	require_once($sourcedir . '/Subs-Post.php');
	$subject = $smcFunc['htmlspecialchars']($txt['yuletide_santa_pm_subject'], ENT_QUOTES);
	$body_template = $smcFunc['htmlspecialchars']($txt['yuletide_santa_pm_body'], ENT_QUOTES);
	$from = array(
		'id' => $user_info['id'],
		'name' => $user_info['name'],
		'username' => $user_info['username'],
	);

	foreach ($pairs as $pair)
	{
		$body = sprintf($body_template, $members[$pair[1]], $scripturl . '?action=yuletide;sa=santa', $context['forum_name']);
		sendpm(array('to' => array($pair[0]), 'bcc' => array()), $subject, $body, false, $from);
	}

	return true;
}

/* ---------------- Present hunt ---------------- */

function yuletide_admin_hunt()
{
	global $context, $scripturl, $smcFunc;

	if (isset($_POST['yt_do']) && $_POST['yt_do'] === 'reset')
	{
		checkSession();
		$smcFunc['db_query']('truncate_table', '
			TRUNCATE {db_prefix}yuletide_hunt',
			array()
		);
		redirectexit('action=admin;area=yuletide;sa=hunt');
	}

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), COALESCE(SUM(found), 0)
		FROM {db_prefix}yuletide_hunt',
		array()
	);
	list ($players, $total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$context['yuletide_admin_hunt'] = array(
		'leaders' => yuletide_hunt_leaders(100),
		'players' => (int) $players,
		'total' => (int) $total,
	);
	$context['post_url'] = $scripturl . '?action=admin;area=yuletide;sa=hunt';
	$context['sub_template'] = 'yuletide_admin_hunt';
}
