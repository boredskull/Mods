<?php
/**
 * Skull SEO - admin pages (Admin > Configuration > Skull SEO)
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

// Scheduled tasks and other background jobs don't load this first.
require_once(__DIR__ . '/SkullSEO.php');

/**
 * Hook: integrate_admin_areas
 *
 * @param array $admin_areas
 */
function skseo_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('SkullSEO');

	$admin_areas['config']['areas']['skullseo'] = array(
		'label' => $txt['skseo_title'],
		'file' => 'SkullSEO-Admin.php',
		'function' => 'skseo_admin',
		'icon' => 'server',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'overview' => array($txt['skseo_overview']),
			'settings' => array($txt['skseo_settings']),
			'preview' => array($txt['skseo_preview_tab']),
			'indexnow' => array($txt['skseo_indexnow_tab']),
			'checks' => array($txt['skseo_checks_tab']),
			'crawlers' => array($txt['skseo_crawlers_tab']),
		),
	);
}

/**
 * Hook: integrate_credits
 */
function skseo_credits()
{
	global $context, $txt;

	loadLanguage('SkullSEO');
	$context['credits_modifications'][] = sprintf($txt['skseo_credits'], SKSEO_VERSION, $txt['by']);
}

/**
 * Entry point.
 */
function skseo_admin()
{
	global $context, $txt, $scripturl, $modSettings;

	isAllowedTo('admin_forum');
	loadLanguage('SkullSEO');
	loadTemplate('SkullSEO');
	loadCSSFile('skull-seo.css', array('default_theme' => true), 'skseo_css');
	foreach (array('Pages', 'Sitemap', 'IndexNow', 'Ecosystem', 'Checks') as $part)
		skseo_load($part);

	foreach (skseo_defaults() as $key => $value)
		if (!isset($modSettings[$key]))
			$modSettings[$key] = $value;

	$subactions = array(
		'overview' => 'skseo_admin_overview',
		'settings' => 'skseo_admin_settings',
		'preview' => 'skseo_admin_preview',
		'indexnow' => 'skseo_admin_indexnow',
		'checks' => 'skseo_admin_checks',
		'crawlers' => 'skseo_admin_crawlers',
	);
	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subactions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'overview';

	$context['page_title'] = $txt['skseo_title'];
	$context['sub_action'] = $sa;
	$context['skseo_url'] = $scripturl . '?action=admin;area=skullseo';
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['skseo_title'],
		'description' => $txt['skseo_desc'],
		'tabs' => array(
			'overview' => array('description' => $txt['skseo_desc']),
			'settings' => array('description' => $txt['skseo_settings_desc']),
			'preview' => array('description' => $txt['skseo_preview_desc']),
			'indexnow' => array('description' => $txt['skseo_indexnow_desc']),
			'checks' => array('description' => $txt['skseo_checks_desc']),
			'crawlers' => array('description' => $txt['skseo_crawlers_desc']),
		),
	);

	call_user_func($subactions[$sa]);
}

/**
 * Overview: health checks, coverage and crawler activity.
 */
function skseo_admin_overview()
{
	global $context, $smcFunc, $modSettings, $scripturl, $boardurl, $maintenance, $txt;

	$sitemap_url = $scripturl . '?action=sitemap';
	$boards = skseo_public_boards();

	$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}boards WHERE redirect = {string:empty}', array('empty' => ''));
	list ($all_boards) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$files = skseo_topic_files();
	$topics = array_sum(array_column($files, 'topics'));

	$checks = array();
	$add = function ($status, $key, $args = array()) use (&$checks, $txt) {
		$checks[] = array('status' => $status, 'text' => vsprintf($txt['skseo_chk_' . $key . '_' . $status], $args), 'help' => isset($txt['skseo_chk_' . $key . '_help']) && $status !== 'ok' ? $txt['skseo_chk_' . $key . '_help'] : '');
	};

	$add(!empty($modSettings['allow_guestAccess']) ? 'ok' : 'bad', 'guest');
	$add(empty($maintenance) ? 'ok' : 'bad', 'maint');
	$add(count($boards) > 0 ? 'ok' : 'bad', 'boards', array(count($boards), (int) $all_boards));
	$add(stripos($boardurl, 'https://') === 0 ? 'ok' : 'warn', 'https');
	// SMF asks the name servers about every visitor without a cookie, before the page. Crawlers never have one.
	$add(!empty($modSettings['disableHostnameLookup']) ? 'ok' : 'warn', 'hostname');
	$add(!empty(skseo_opt('skseo_sitemap')) ? 'ok' : 'warn', 'sitemap', array(comma_format($topics)));

	// robots.txt at the web root.
	$robots = skseo_read_robots();
	if ($robots === null)
		$add('warn', 'robots_missing');
	else
	{
		list ($groups) = skseo_robots_parse($robots);
		$add(skseo_robots_allows($groups, 'Googlebot', $scripturl) && skseo_robots_allows($groups, '*', $scripturl) ? 'ok' : 'bad', 'robots_block');
		$add(stripos($robots, 'action=sitemap') !== false ? 'ok' : 'warn', 'robots_sitemap');
	}

	if (!empty(skseo_opt('skseo_indexnow')))
	{
		list ($path) = skseo_key_file();
		$add(is_file($path) ? 'ok' : 'warn', 'indexnow');
	}
	else
		$add('warn', 'indexnow_off');

	// The rest of the checks have a page of their own. Say so here if they found something.
	$found = array_count_values(array_column(skseo_consistency(), 0));
	$found = ($found['bad'] ?? 0) + ($found['warn'] ?? 0);
	$add($found ? 'warn' : 'ok', 'agree', array($found));

	$verified = array();
	foreach (array('google' => 'Google', 'bing' => 'Bing', 'yandex' => 'Yandex') as $k => $name)
		if (trim((string) skseo_opt('skseo_verify_' . $k)) !== '')
			$verified[] = $name;
	$add(!empty($verified) ? 'ok' : 'warn', 'verify', array(implode(', ', $verified)));

	// Search crawler activity from Bot Insights, if installed.
	$activity = null;
	if (function_exists('bi_types') && function_exists('bi_type'))
	{
		$activity = array('days' => array(), 'this' => 0, 'prev' => 0, 'verified' => 0, 'checked' => 0, 'by_bot' => array());
		for ($i = 13; $i >= 0; $i--)
			$activity['days'][(int) gmdate('Ymd', time() - $i * 86400)] = 0;
		$cut = (int) gmdate('Ymd', time() - 6 * 86400);
		$request = $smcFunc['db_query']('', '
			SELECT day, bot, SUM(hits) AS hits, SUM(verified) AS verified, SUM(failed) AS failed
			FROM {db_prefix}bi_daily
			WHERE day >= {int:from}
			GROUP BY day, bot',
			array('from' => (int) gmdate('Ymd', time() - 13 * 86400))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			if (!in_array(bi_type($row['bot']), array('search', 'ai_search'), true))
				continue;
			$day = (int) $row['day'];
			if (isset($activity['days'][$day]))
				$activity['days'][$day] += (int) $row['hits'];
			if ($day >= $cut)
			{
				$activity['this'] += (int) $row['hits'];
				$activity['verified'] += (int) $row['verified'];
				$activity['checked'] += (int) $row['verified'] + (int) $row['failed'];
				$activity['by_bot'][$row['bot']] = (isset($activity['by_bot'][$row['bot']]) ? $activity['by_bot'][$row['bot']] : 0) + (int) $row['hits'];
			}
			else
				$activity['prev'] += (int) $row['hits'];
		}
		$smcFunc['db_free_result']($request);
		arsort($activity['by_bot']);
		$activity['by_bot'] = array_slice($activity['by_bot'], 0, 6, true);
		$activity['max'] = max(1, max($activity['days']));
		$add($activity['this'] > 0 ? 'ok' : 'warn', 'crawlers', array(comma_format($activity['this'])));
	}

	if (skseo_bot_insights())
	{
		$held = skseo_crawl_report()['held'];
		if ($held)
			$add(in_array('bad', array_column($held, 0), true) ? 'bad' : 'warn', 'held', array(implode(', ', array_keys($held))));
	}

	list ($queued, $failed) = skseo_queue_counts();
	if ($failed)
		$add('warn', 'failed', array(comma_format($failed)));

	$log = json_decode(isset($modSettings['skseo_indexnow_log']) ? $modSettings['skseo_indexnow_log'] : '[]', true);

	$score = 0;
	foreach ($checks as $check)
		$score += $check['status'] === 'ok' ? 2 : ($check['status'] === 'warn' ? 1 : 0);

	$context['skseo_overview'] = array(
		'checks' => $checks,
		'score' => (int) round($score / max(1, count($checks) * 2) * 100),
		'sitemap_url' => $sitemap_url,
		'boards' => count($boards),
		'topics' => $topics,
		'files' => 1 + ($files ? 1 : 0) + count($files) + (skseo_more_urls() ? 1 : 0),
		'queued' => (int) $queued,
		'last' => is_array($log) && !empty($log) ? $log[0] : null,
		'activity' => $activity,
		'robots_snippet' => 'Sitemap: ' . $sitemap_url,
	);
	$context['sub_template'] = 'skseo_overview';
}

/**
 * Settings (standard SMF settings form).
 *
 * @param bool $return_config
 * @return array|void
 */
function skseo_admin_settings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;

	require_once($sourcedir . '/ManageServer.php');

	$config_vars = array(
		array('title', 'skseo_h_sitemap'),
		array('check', 'skseo_sitemap', 'subtext' => $txt['skseo_sitemap_sub']),
		array('int', 'skseo_sitemap_per', 'subtext' => $txt['skseo_sitemap_per_sub'], 'min' => 1000, 'max' => 50000),
		array('callback', 'skseo_boards'),
		array('callback', 'skseo_eco'),
		'',
		array('title', 'skseo_h_meta'),
		array('check', 'skseo_titles', 'subtext' => $txt['skseo_titles_sub']),
		array('check', 'skseo_meta', 'subtext' => $txt['skseo_meta_sub']),
		array('large_text', 'skseo_index_desc', 'subtext' => $txt['skseo_index_desc_sub'], 'rows' => 3),
		array('check', 'skseo_og', 'subtext' => $txt['skseo_og_sub']),
		array('text', 'skseo_og_image', 'subtext' => $txt['skseo_og_image_sub'], 'size' => 60),
		array('text', 'skseo_twitter_site', 'subtext' => $txt['skseo_twitter_site_sub'], 'size' => 20),
		'',
		array('title', 'skseo_h_data'),
		array('check', 'skseo_jsonld', 'subtext' => $txt['skseo_jsonld_sub']),
		array('int', 'skseo_jsonld_comments', 'subtext' => $txt['skseo_jsonld_comments_sub'], 'min' => 0, 'max' => 100),
		'',
		array('title', 'skseo_h_crawl'),
		array('check', 'skseo_lastmod', 'subtext' => $txt['skseo_lastmod_sub']),
		array('check', 'skseo_noindex', 'subtext' => $txt['skseo_noindex_sub']),
		array('text', 'skseo_noindex_actions', 'subtext' => $txt['skseo_noindex_actions_sub'], 'size' => 60),
		array('int', 'skseo_noindex_thin', 'subtext' => $txt['skseo_noindex_thin_sub'], 'min' => 0, 'max' => 100),
		array('check', 'skseo_indexnow', 'subtext' => $txt['skseo_indexnow_sub']),
		'',
		array('title', 'skseo_h_verify'),
		array('text', 'skseo_verify_google', 'subtext' => $txt['skseo_verify_sub'], 'size' => 50),
		array('text', 'skseo_verify_bing', 'size' => 50),
		array('text', 'skseo_verify_yandex', 'size' => 50),
	);

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $scripturl . '?action=admin;area=skullseo;sa=settings;save';
	$context['settings_title'] = $txt['skseo_settings'];

	if (isset($_GET['save']))
	{
		checkSession();

		foreach (array('skseo_verify_google', 'skseo_verify_bing', 'skseo_verify_yandex') as $key)
			if (isset($_POST[$key]))
				$_POST[$key] = skseo_clean_verification((string) $_POST[$key]);
		if (isset($_POST['skseo_og_image']) && !preg_match('~^https?://~i', trim((string) $_POST['skseo_og_image'])))
			$_POST['skseo_og_image'] = '';
		if (isset($_POST['skseo_twitter_site']))
			$_POST['skseo_twitter_site'] = substr(preg_replace('~[^A-Za-z0-9_]~', '', (string) $_POST['skseo_twitter_site']), 0, 15);
		if (isset($_POST['skseo_noindex_actions']))
			$_POST['skseo_noindex_actions'] = implode(',', array_filter(array_map(function ($a) { return preg_replace('~[^a-z0-9_]~', '', strtolower(trim($a))); }, explode(',', (string) $_POST['skseo_noindex_actions']))));
		if (isset($_POST['skseo_index_desc']))
			$_POST['skseo_index_desc'] = trim(preg_replace('~\s+~', ' ', strip_tags((string) $_POST['skseo_index_desc'])));
		foreach (array('skseo_sitemap_per' => array(1000, 50000), 'skseo_jsonld_comments' => array(0, 100), 'skseo_noindex_thin' => array(0, 100)) as $key => $range)
			if (isset($_POST[$key]))
				$_POST[$key] = min($range[1], max($range[0], (int) $_POST[$key]));

		$off = array();
		if (!empty($_POST['skseo_boards_off']) && is_array($_POST['skseo_boards_off']))
			foreach ($_POST['skseo_boards_off'] as $id)
				if ((int) $id > 0)
					$off[(int) $id] = (int) $id;
		sort($off);

		$eco = array();
		foreach (array_filter(skseo_ecosystem_mods()) as $key => $yes)
			$eco[$key] = empty($_POST[$key]) ? 0 : 1;

		saveDBSettings($config_vars);
		updateSettings($eco);
		updateSettings(array('skseo_sitemap_boards_off' => implode(',', $off)));
		// Pages may read differently now, so crawlers should fetch them again.
		updateSettings(array('skseo_changed' => time()));
		skseo_sitemap_forget();

		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=skullseo;sa=settings');
	}

	require_once($sourcedir . '/Subs-MessageIndex.php');
	$context['skseo_board_list'] = getBoardList(array('not_redirection' => true));
	$context['skseo_boards_off'] = array_filter(array_map('intval', explode(',', (string) skseo_opt('skseo_sitemap_boards_off'))));

	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

/**
 * Accept either the bare code or the whole <meta> tag the engine gives you.
 *
 * @param string $value
 * @return string
 */
function skseo_clean_verification($value)
{
	if (preg_match('~content\s*=\s*["\']([^"\']+)["\']~i', $value, $m))
		$value = $m[1];
	$value = trim($value);
	return preg_match('~^[A-Za-z0-9_\-]{6,100}$~', $value) ? $value : '';
}

/**
 * IndexNow: key, key file, queue, log and test submissions.
 */
function skseo_admin_indexnow()
{
	global $context, $smcFunc, $modSettings, $scripturl, $txt;

	if (isset($_POST['skseo_do']) && is_string($_POST['skseo_do']))
	{
		checkSession('post');
		$message = '';
		switch ($_POST['skseo_do'])
		{
			case 'retry':
				$smcFunc['db_query']('', 'UPDATE {db_prefix}skseo_queue SET tries = 0, due = 0 WHERE tries >= {int:tries}', array('tries' => SKSEO_TRIES));
				$message = 'skseo_msg_retry';
				break;
			case 'clear':
				$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skseo_queue WHERE tries >= {int:tries}', array('tries' => SKSEO_TRIES));
				$message = 'skseo_msg_clear';
				break;
			case 'keyfile':
				$message = skseo_write_key_file() ? 'skseo_msg_keyfile_ok' : 'skseo_msg_keyfile_fail';
				break;
			case 'regenerate':
				list ($old_path) = skseo_key_file();
				if (is_file($old_path))
					@unlink($old_path);
				updateSettings(array('skseo_indexnow_key' => bin2hex(random_bytes(16))));
				skseo_write_key_file();
				$message = 'skseo_msg_regenerated';
				break;
			case 'test':
				list ($status) = skseo_indexnow_send(array($scripturl));
				$message = $status === 200 || $status === 202 ? 'skseo_msg_test_ok' : 'skseo_msg_test_fail';
				break;
			case 'flush':
				list ($status, , $count) = skseo_indexnow_send(null, true);
				$message = $count === 0 ? 'skseo_msg_queue_empty' : ($status === 200 || $status === 202 ? 'skseo_msg_flush_ok' : 'skseo_msg_test_fail');
				break;
		}
		$_SESSION['skseo_msg'] = $message;
		redirectexit('action=admin;area=skullseo;sa=indexnow');
	}

	$queue = $failures = array();
	foreach (array('<', '>=') as $which)
	{
		$request = $smcFunc['db_query']('', '
			SELECT q.kind, q.id, q.added, q.tries, q.status, q.due, q.tried, COALESCE(b.name, m.subject, {string:none}) AS title
			FROM {db_prefix}skseo_queue AS q
				LEFT JOIN {db_prefix}boards AS b ON (q.kind = {string:board} AND b.id_board = q.id)
				LEFT JOIN {db_prefix}topics AS t ON (q.kind = {string:topic} AND t.id_topic = q.id)
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE q.tries ' . $which . ' {int:tries}
			ORDER BY q.added DESC
			LIMIT 25',
			array('board' => 'board', 'topic' => 'topic', 'none' => '', 'tries' => SKSEO_TRIES)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$item = array('url' => skseo_url($row['kind'], $row['id'], $row['title']), 'title' => $row['title'] !== '' ? skseo_text($row['title']) : $txt['skseo_deleted'],
				'added' => (int) $row['added'], 'tries' => (int) $row['tries'], 'status' => (int) $row['status'], 'due' => (int) $row['due'], 'tried' => (int) $row['tried']);
			if ($which === '<')
				$queue[] = $item;
			else
				$failures[] = $item;
		}
		$smcFunc['db_free_result']($request);
	}
	list ($queued, $failed) = skseo_queue_counts();

	list ($path, $url) = skseo_key_file();
	$log = json_decode(isset($modSettings['skseo_indexnow_log']) ? $modSettings['skseo_indexnow_log'] : '[]', true);

	$context['skseo_indexnow'] = array(
		'enabled' => !empty(skseo_opt('skseo_indexnow')),
		'key' => isset($modSettings['skseo_indexnow_key']) ? $modSettings['skseo_indexnow_key'] : '',
		'file_ok' => is_file($path),
		'file_url' => $url,
		'location' => skseo_key_location(),
		'queue' => $queue,
		'queued' => $queued,
		'failures' => $failures,
		'failed' => $failed,
		'log' => is_array($log) ? $log : array(),
		'message' => !empty($_SESSION['skseo_msg']) ? $_SESSION['skseo_msg'] : '',
	);
	unset($_SESSION['skseo_msg']);

	$context['sub_template'] = 'skseo_indexnow';
}

/**
 * Preview: what search engines and link previews are told about a topic.
 */
function skseo_admin_preview()
{
	global $context, $smcFunc, $txt, $modSettings, $scripturl;

	$asked = isset($_GET['topic_id']) && is_string($_GET['topic_id']) ? trim($_GET['topic_id']) : '';
	// A number, or any address with a topic in it.
	$id = ctype_digit($asked) ? (int) $asked : (preg_match('~(?:topic[=,]|/' . (class_exists('BsfUrls', false) ? preg_quote(BsfUrls::name('topic'), '~') : 'topics') . '/)([0-9]{1,10})~u', $asked, $m) ? (int) $m[1] : 0);
	$context['skseo_preview'] = array('asked' => $asked, 'found' => null);
	$context['sub_template'] = 'skseo_preview';

	// Something to look at straight away: the busiest recent topic.
	$boards = array_keys(skseo_public_boards());
	if ($asked === '' && $boards)
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_topic
			FROM {db_prefix}topics
			WHERE id_board IN ({array_int:boards}) AND approved = {int:yes} AND id_redirect_topic = {int:none}
			ORDER BY id_last_msg DESC
			LIMIT 1', array('boards' => $boards, 'yes' => 1, 'none' => 0));
		list($id) = $smcFunc['db_fetch_row']($request) ?: array(0);
		$smcFunc['db_free_result']($request);
	}
	if (!$id)
		return;
	$request = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.num_replies, t.approved, t.id_redirect_topic, b.name AS board_name, b.id_profile, m.id_msg, m.subject, m.body, m.poster_time, m.modified_time
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
		WHERE t.id_topic = {int:topic}', array('topic' => (int) $id));
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if (!$row)
		return;
	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}board_permissions
		WHERE id_group = {int:guests} AND id_profile = {int:profile} AND permission = {string:see} AND add_deny = {int:yes}',
		array('guests' => -1, 'profile' => (int) $row['id_profile'], 'see' => 'view_attachments', 'yes' => 1));
	list($pictures) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$about = skseo_about_topic(array('id' => (int) $id, 'board' => (int) $row['id_board'], 'board_name' => $row['board_name'], 'replies' => (int) $row['num_replies'], 'start' => 0, 'page' => 1, 'pages' => 1, 'first' => $row, 'attachments' => $pictures && !empty($modSettings['attachmentEnable'])));
	$boards = skseo_public_boards();
	$why = empty($modSettings['allow_guestAccess']) ? 'guests' : (skseo_board_left_out($row['id_board']) ? 'left_out' : (!isset($boards[(int) $row['id_board']]) ? 'private' : (empty($row['approved']) ? 'waiting' : (!empty($row['id_redirect_topic']) ? 'moved' : $about['why']))));
	$desc_on = !empty(skseo_opt('skseo_meta'));

	$notes = array();
	$length = $smcFunc['strlen']($about['title']);
	$notes[] = $why === '' ? array('ok', $txt['skseo_pv_indexed']) : array('bad', $txt['skseo_pv_' . $why]);
	$notes[] = $length > 60 ? array('warn', sprintf($txt['skseo_pv_title_long'], $length)) : ($length < 15 ? array('warn', $txt['skseo_pv_title_short']) : array('ok', $txt['skseo_pv_title_ok']));
	$notes[] = !$desc_on ? array('warn', $txt['skseo_pv_desc_off']) : ($smcFunc['strlen']($about['description']) < 50 ? array('warn', $txt['skseo_pv_desc_short']) : array('ok', $txt['skseo_pv_desc_ok']));
	$default = trim(skseo_opt('skseo_og_image'));
	$notes[] = $about['image'] !== '' ? array('ok', $txt['skseo_pv_image_ok']) : ($default !== '' ? array('ok', $txt['skseo_pv_image_default']) : array('warn', $txt['skseo_pv_image_none']));
	$notes[] = !empty(skseo_opt('skseo_jsonld')) ? array('ok', sprintf($txt['skseo_pv_data_ok'], comma_format($row['num_replies']))) : array('warn', $txt['skseo_pv_data_off']);

	$context['skseo_preview']['found'] = array('id' => (int) $id, 'title' => $about['title'], 'url' => $about['canonical'], 'host' => preg_replace('~^www\.~', '', (string) parse_url($scripturl, PHP_URL_HOST)), 'forum' => skseo_text($context['forum_name']),
		'board' => skseo_text($row['board_name']), 'description' => $desc_on ? $about['description'] : $about['title'], 'image' => $about['image'] !== '' ? $about['image'] : $default, 'date' => (int) $row['poster_time'], 'replies' => (int) $row['num_replies'], 'notes' => $notes);
}


/** Addresses waiting for IndexNow, and ones that were given up on. */
function skseo_queue_counts()
{
	global $smcFunc;
	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), SUM(CASE WHEN tries >= {int:tries} THEN 1 ELSE 0 END)
		FROM {db_prefix}skseo_queue', array('tries' => SKSEO_TRIES));
	list ($all, $failed) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	return array((int) $all - (int) $failed, (int) $failed);
}

/**
 * Checks: do robots.txt, the sitemap, noindex and canonical addresses agree?
 */
function skseo_admin_checks()
{
	global $context;

	$visit = null;
	if (isset($_POST['skseo_visit']))
	{
		checkSession('post');
		$visit = skseo_visit();
	}
	$context['skseo_checks'] = array('rules' => skseo_consistency(), 'visit' => $visit, 'curl' => function_exists('curl_init'));
	$context['sub_template'] = 'skseo_checks';
}

/**
 * Search crawlers, from Bot Insights.
 */
function skseo_admin_crawlers()
{
	global $context;

	$context['skseo_crawl'] = skseo_bot_insights() ? skseo_crawl_report() : null;
	$context['skseo_old_bi'] = function_exists('bi_types');
	$context['sub_template'] = 'skseo_crawlers';
}
