<?php
/**
 * Bot Insights - admin pages (Admin > Maintenance > Bot Insights)
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Hook: integrate_admin_areas
 *
 * @param array $admin_areas
 */
function bi_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('BotInsights');

	$admin_areas['maintenance']['areas']['botinsights'] = array(
		'label' => $txt['bi_title'],
		'file' => 'BotInsights-Admin.php',
		'function' => 'bi_admin',
		'icon' => 'scheduled',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'overview' => array($txt['bi_overview']),
			'content' => array($txt['bi_content']),
			'load' => array($txt['bi_load']),
			'money' => array($txt['bi_money']),
			'robots' => array($txt['bi_robots']),
			'cloud' => array($txt['bi_cloud']),
			'settings' => array($txt['bi_settings']),
		),
	);
}

/**
 * Hook: integrate_credits
 */
function bi_credits()
{
	global $context, $txt;

	loadLanguage('BotInsights');
	$context['credits_modifications'][] = sprintf($txt['bi_credits'], BI_VERSION, $txt['by']);
}

/**
 * Entry point.
 */
function bi_admin()
{
	global $context, $txt, $scripturl;

	isAllowedTo('admin_forum');
	loadLanguage('BotInsights');
	loadTemplate('BotInsights');
	loadCSSFile('bot-insights.css', array('default_theme' => true), 'bi_css');
	bi_load('Track');
	// Refused requests are added up elsewhere first. Reports should have them all.
	bi_tally();

	$subactions = array(
		'overview' => 'bi_admin_overview',
		'content' => 'bi_admin_content',
		'load' => 'bi_admin_load',
		'money' => 'bi_admin_money',
		'robots' => 'bi_admin_robots',
		'cloud' => 'bi_admin_cloud',
		'settings' => 'bi_admin_settings',
	);
	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subactions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'overview';

	$context['page_title'] = $txt['bi_title'];
	$context['sub_action'] = $sa;
	$context['bi_url'] = $scripturl . '?action=admin;area=botinsights';
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['bi_title'],
		'description' => $txt['bi_desc'],
		'tabs' => array(
			'overview' => array('description' => $txt['bi_desc']),
			'content' => array('description' => $txt['bi_content_desc']),
			'load' => array('description' => $txt['bi_load_desc']),
			'money' => array('description' => $txt['bi_money_desc']),
			'robots' => array('description' => $txt['bi_robots_desc']),
			'cloud' => array('description' => $txt['bi_cloud_desc']),
			'settings' => array('description' => $txt['bi_settings_desc']),
		),
	);

	call_user_func($subactions[$sa]);
}

/**
 * Selected period (days) and filters shared by the report pages.
 */
function bi_admin_filters($detail = false)
{
	global $context, $modSettings;

	// Topics and boards are only kept for so long, so longer periods would say nothing new.
	$kept = $detail ? max(7, (int) ($modSettings['bi_retention'] ?? 90)) : 366;
	$context['bi_periods'] = array_filter(array(1, 7, 30, 90, 365), function ($n) use ($kept) { return $n <= $kept; });
	$days = isset($_REQUEST['days']) ? (int) $_REQUEST['days'] : 30;
	if (!in_array($days, $context['bi_periods'], true))
		$days = min(30, max($context['bi_periods']));

	$type = isset($_REQUEST['type']) && is_string($_REQUEST['type']) && in_array($_REQUEST['type'], bi_types(), true) ? $_REQUEST['type'] : '';
	$bot = isset($_REQUEST['bot']) && is_string($_REQUEST['bot']) && preg_match('~^[A-Za-z0-9._-]{2,40}$~', $_REQUEST['bot']) ? $_REQUEST['bot'] : '';

	$context['bi_days'] = $days;
	$context['bi_type'] = $type;
	$context['bi_bot'] = $bot;
	$context['bi_from'] = (int) gmdate('Ymd', time() - ($days - 1) * 86400);
	$context['bi_prev_from'] = (int) gmdate('Ymd', time() - (2 * $days - 1) * 86400);
}

/**
 * SQL condition and parameters for the current type/bot filter.
 *
 * @param string $alias Table alias with dot, e.g. 'd.'
 * @return array array(sql, params)
 */
function bi_admin_where($alias = '')
{
	global $context;

	if ($context['bi_bot'] !== '')
		return array(' AND ' . $alias . 'bot = {string:f_bot}', array('f_bot' => $context['bi_bot']));

	if ($context['bi_type'] !== '')
	{
		$names = array();
		foreach (bi_bots() as $name => $info)
			if ($info[0] === $context['bi_type'])
				$names[] = $name;
		return array(' AND ' . $alias . 'bot IN ({array_string:f_bots})', array('f_bots' => $names ?: array('-')));
	}

	return array('', array());
}

/**
 * Overview: summary cards, daily trend, categories and crawler table, CSV export.
 */
function bi_admin_overview()
{
	global $context, $smcFunc, $txt;

	if (isset($_POST['bi_do']) && is_string($_POST['bi_do']))
	{
		checkSession('post');
		$_SESSION['bi_done'] = bi_advice_act($_POST['bi_do'], !empty($_POST['bi_no']));
		redirectexit('action=admin;area=botinsights;sa=overview');
	}

	bi_load('Cloud');
	bi_admin_filters();
	if (isset($_GET['export']))
	{
		list ($where, $params) = bi_admin_where();
		bi_admin_export($where, $params + array('from' => $context['bi_from']));
	}

	$rows = array();
	$totals = array('hits' => 0, 'verified' => 0, 'failed' => 0, 'blocked' => 0, 'limited' => 0);
	$types = array_fill_keys(bi_types(), 0);
	$daily = array();
	for ($i = $context['bi_days'] - 1; $i >= 0; $i--)
		$daily[(int) gmdate('Ymd', time() - $i * 86400)] = $types;
	$previous = 0;
	$shown = array();
	foreach (bi_admin_days($context['bi_prev_from']) as $row)
	{
		$type = bi_type($row['bot']);
		if ($context['bi_bot'] !== '' ? $context['bi_bot'] !== $row['bot'] : ($context['bi_type'] !== '' && $context['bi_type'] !== $type))
			continue;
		if ((int) $row['day'] < $context['bi_from'])
		{
			$previous += (int) $row['hits'];
			continue;
		}
		$shown[] = $row;
		if (!isset($rows[$row['bot']]))
			$rows[$row['bot']] = array('bot' => $row['bot'], 'type' => $type, 'last_day' => 0) + array_fill_keys(array_keys($totals), 0);
		foreach ($totals as $k => $v)
		{
			$totals[$k] += (int) $row[$k];
			$rows[$row['bot']][$k] += (int) $row[$k];
		}
		$rows[$row['bot']]['last_day'] = max($rows[$row['bot']]['last_day'], (int) $row['day']);
		$types[$type] += (int) $row['hits'];
		if (isset($daily[(int) $row['day']]))
			$daily[(int) $row['day']][$type] += (int) $row['hits'];
	}
	usort($rows, function ($a, $b) { return $b['hits'] - $a['hits'] ?: strcmp($a['bot'], $b['bot']); });

	// Only compare with a period that was counted from start to end. Today isn't over, so it can't be compared with yesterday.
	if ($context['bi_days'] === 1 || bi_admin_first_day() > $context['bi_prev_from'])
		$previous = 0;

	// Crawlers that robots.txt sends away, but that have come since.
	$robots = bi_robots_file();
	foreach ($rows as $i => $row)
		$rows[$i]['ignores'] = in_array($row['bot'], $robots['away'], true) && $row['last_day'] >= $robots['since'];

	$ai = $types['training'] + $types['ai_search'] + $types['ai_user'];
	$verifiable = $totals['verified'] + $totals['failed'];

	$context['bi_overview'] = array(
		'rows' => $rows,
		'totals' => $totals,
		'types' => $types,
		'daily' => $daily,
		'max_day' => max(1, max(array_map('array_sum', $daily))),
		'change' => (int) $previous > 0 ? round(($totals['hits'] - $previous) / $previous * 100) : null,
		'ai_share' => $totals['hits'] > 0 ? round($ai / $totals['hits'] * 100, 1) : 0,
		'ai' => $ai,
		'verified_share' => $verifiable > 0 ? round($totals['verified'] / $verifiable * 100, 1) : null,
		'crawlers' => count($rows),
		'top' => !empty($rows) ? $rows[0]['bot'] : '',
		'results' => bi_results($shown),
		'spikes' => bi_spikes(),
		'advice' => bi_advice(),
		'done' => $_SESSION['bi_done'] ?? '',
		'proxy' => bi_cf_proxy(),
	);
	unset($_SESSION['bi_done']);

	$context['sub_template'] = 'bi_overview';
}

/**
 * Requests per day and crawler. Skull SEO reads its figures with this too. Days that are over have been added up already; only the rest are counted here.
 *
 * @param int $from YYYYMMDD
 * @return array
 */
function bi_admin_days($from)
{
	global $smcFunc, $modSettings;

	$rolled = (int) ($modSettings['bi_rolled'] ?? 0);
	$request = $smcFunc['db_query']('', '
		SELECT day, bot, hits, verified, failed, blocked, limited, ok, unchanged, errors, wasted
		FROM {db_prefix}bi_totals
		WHERE day >= {int:from} AND day <= {int:rolled}
		UNION ALL
		SELECT day, bot, SUM(hits) AS hits, SUM(verified) AS verified, SUM(failed) AS failed, SUM(blocked) AS blocked, SUM(limited) AS limited,
			SUM(ok) AS ok, SUM(unchanged) AS unchanged, SUM(errors) AS errors, SUM(wasted) AS wasted
		FROM {db_prefix}bi_daily
		WHERE day >= {int:from} AND day > {int:rolled}
		GROUP BY day, bot',
		array('from' => $from, 'rolled' => $rolled)
	);
	$rows = $smcFunc['db_fetch_all']($request);
	$smcFunc['db_free_result']($request);
	return $rows;
}

/** The first day there are figures for. */
function bi_admin_first_day()
{
	global $smcFunc;
	$request = $smcFunc['db_query']('', '
		SELECT MIN(day)
		FROM {db_prefix}bi_totals',
		array());
	list ($day) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	return $day === null ? 99999999 : (int) $day;
}

/**
 * Where robots.txt is, and where it should be. Crawlers only ever ask for it at the root of the domain,
 * so a copy in the forum's own folder does nothing when that is somewhere else.
 *
 * @return array state: ok, misplaced (only in the forum's folder), both, missing, or unknown (can't look there);
 *	file: the one crawlers get, or ''; url: the address they ask for; root and forum: the two folders
 */
function bi_robots_place()
{
	global $boarddir, $boardurl;

	$parts = parse_url($boardurl);
	$path = rtrim($parts['path'] ?? '', '/');
	$forum = rtrim(str_replace('\\', '/', $boarddir), '/');
	if ($path === '')
		$root = $forum;
	elseif (substr($forum, -strlen($path)) === $path)
		$root = substr($forum, 0, -strlen($path));
	else
		$root = rtrim(str_replace('\\', '/', (string) ($_SERVER['DOCUMENT_ROOT'] ?? '')), '/');

	$here = $root !== $forum && @is_file($forum . '/robots.txt');
	if ($root === '' || !@is_dir($root))
		$state = 'unknown';
	elseif (@is_file($root . '/robots.txt'))
		$state = $here ? 'both' : 'ok';
	else
		$state = $here ? 'misplaced' : 'missing';
	return array('state' => $state, 'root' => $root, 'forum' => $forum, 'file' => $state === 'ok' || $state === 'both' ? $root . '/robots.txt' : '',
		'url' => ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '') . '/robots.txt');
}

/**
 * Which crawlers the site's robots.txt keeps out altogether, if this server can read it.
 *
 * @return array away: crawler names; since: the day (YYYYMMDD) by which they should have noticed.
 */
function bi_robots_file()
{
	$file = bi_robots_place()['file'];
	if ($file === '' || !@is_readable($file))
		return array('away' => array(), 'since' => 0);

	$groups = array();
	$agents = array();
	$rules = false;
	foreach (preg_split('~\R~', (string) @file_get_contents($file, false, null, 0, 512000)) as $line)
	{
		if (!preg_match('~^\s*([a-z-]+)\s*:\s*([^#]*)~i', $line, $m))
			continue;
		$key = strtolower($m[1]);
		$value = trim($m[2]);
		if ($key === 'user-agent')
		{
			if ($rules)
				$agents = array();
			$rules = false;
			$agents[] = strtolower($value);
			$groups += array(strtolower($value) => array());
		}
		elseif ($key === 'disallow' || $key === 'allow')
		{
			$rules = true;
			foreach ($agents as $agent)
				if ($value !== '')
					$groups[$agent][] = $key . ' ' . $value;
		}
	}
	$away = array();
	foreach (bi_bots() as $name => $info)
	{
		$group = $groups[strtolower(bi_robots_token($name, $info))] ?? ($groups['*'] ?? array());
		if ($name !== 'unknown' && array_unique($group) === array('disallow /'))
			$away[] = (string) $name;
	}
	// Crawlers may keep a copy of robots.txt for a day.
	return array('away' => $away, 'since' => (int) gmdate('Ymd', filemtime($file) + 2 * 86400));
}

/** The name to use in robots.txt: no version number. */
function bi_robots_token($name, $info)
{
	return preg_match('~^[A-Za-z_-]*[A-Za-z][A-Za-z_-]*~', $info[1] === null ? $name : $info[1], $m) ? ($info[1] === null ? $name : $m[0]) : $name;
}

/**
 * CSV of daily rows for the selected period and filter. Days whose board and topic details have expired have one row for each crawler, without them.
 *
 * @param string $where
 * @param array $params
 */
function bi_admin_export($where, $params)
{
	global $smcFunc;

	checkSession('get');

	$request = $smcFunc['db_query']('', '
		SELECT MIN(day)
		FROM {db_prefix}bi_daily',
		array());
	list ($detail) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$params['detail'] = $detail === null ? 99999999 : (int) $detail;

	$request = $smcFunc['db_query']('', '
		SELECT day, bot, -1 AS board, -1 AS topic, hits, verified, failed, blocked, limited, ok, unchanged, errors, wasted
		FROM {db_prefix}bi_totals
		WHERE day >= {int:from} AND day < {int:detail}' . $where . '
		UNION ALL
		SELECT day, bot, board, topic, hits, verified, failed, blocked, limited, ok, unchanged, errors, wasted
		FROM {db_prefix}bi_daily
		WHERE day >= {int:from}' . $where . '
		ORDER BY day, bot, board, topic',
		$params
	);

	while (ob_get_level() > 0)
		@ob_end_clean();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="bot-insights-' . gmdate('Y-m-d') . '.csv"');
	header('Cache-Control: no-store');

	$out = fopen('php://output', 'w');
	$put = function ($line) use ($out) { fputcsv($out, $line, ',', '"', ''); };
	$put(array('date', 'crawler', 'category', 'board_id', 'topic_id', 'requests', 'dns_verified', 'dns_failed', 'blocked', 'rate_limited', 'answered', 'not_modified', 'errors', 'low_value'));
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$d = (string) $row['day'];
		$put(array(
			substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2),
			bi_csv_safe($row['bot']), bi_type($row['bot']), $row['board'] < 0 ? '' : (int) $row['board'], $row['topic'] < 0 ? '' : (int) $row['topic'],
			(int) $row['hits'], (int) $row['verified'], (int) $row['failed'], (int) $row['blocked'], (int) $row['limited'],
			(int) $row['ok'], (int) $row['unchanged'], (int) $row['errors'], (int) $row['wasted'],
		));
	}
	$smcFunc['db_free_result']($request);
	fclose($out);
	exit;
}

/**
 * Stop spreadsheet formula injection through crawler names.
 *
 * @param string $value
 * @return string
 */
function bi_csv_safe($value)
{
	return preg_match('~^[=+\-@\t\r]~', (string) $value) ? "'" . $value : (string) $value;
}

/**
 * Content: most crawled topics and boards, with names.
 */
function bi_admin_content()
{
	global $context, $smcFunc;

	bi_admin_filters(true);
	list ($where, $params) = bi_admin_where('d.');
	$params['from'] = $context['bi_from'];
	$params['ai'] = array();
	foreach (bi_bots() as $name => $info)
		if (in_array($info[0], array('training', 'ai_search', 'ai_user'), true))
			$params['ai'][] = $name;

	$request = $smcFunc['db_query']('', '
		SELECT d.topic, SUM(d.hits - d.blocked - d.limited) AS hits,
			SUM(CASE WHEN d.bot IN ({array_string:ai}) THEN d.hits - d.blocked - d.limited ELSE 0 END) AS ai_hits,
			COUNT(DISTINCT d.bot) AS crawlers
		FROM {db_prefix}bi_daily AS d
		WHERE d.day >= {int:from} AND d.topic > 0' . $where . '
		GROUP BY d.topic
		ORDER BY hits DESC
		LIMIT 50',
		$params
	);
	$topics = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$topics[(int) $row['topic']] = $row;
	$smcFunc['db_free_result']($request);

	$request = $smcFunc['db_query']('', '
		SELECT d.board, SUM(d.hits - d.blocked - d.limited) AS hits,
			SUM(CASE WHEN d.bot IN ({array_string:ai}) THEN d.hits - d.blocked - d.limited ELSE 0 END) AS ai_hits
		FROM {db_prefix}bi_daily AS d
		WHERE d.day >= {int:from}' . $where . '
		GROUP BY d.board
		ORDER BY hits DESC',
		$params
	);
	$boards = array();
	$split = array('other' => 0, 'total' => 0);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$split['total'] += (int) $row['hits'];
		if ((int) $row['board'] === 0)
			$split['other'] = (int) $row['hits'];
		elseif (count($boards) < 25)
			$boards[(int) $row['board']] = $row;
	}
	$smcFunc['db_free_result']($request);

	// Topics that are still there. A topic may have moved since it was read, so its board comes from the topic.
	$subjects = array();
	if (!empty($topics))
	{
		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, t.id_board, m.subject, t.num_replies
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE t.id_topic IN ({array_int:ids})',
			array('ids' => array_keys($topics))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			censorText($row['subject']);
			$subjects[(int) $row['id_topic']] = $row;
		}
		$smcFunc['db_free_result']($request);
	}

	// Names for the listed topics and boards.
	$board_ids = array_unique(array_merge(array_keys($boards), array_map('intval', array_column($subjects, 'id_board'))));
	$names = array();
	if (!empty($board_ids))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_board, name
			FROM {db_prefix}boards
			WHERE id_board IN ({array_int:ids})',
			array('ids' => $board_ids)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$names[(int) $row['id_board']] = $row['name'];
		$smcFunc['db_free_result']($request);
	}

	foreach ($topics as $id => &$row)
	{
		$row['subject'] = isset($subjects[$id]) ? $subjects[$id]['subject'] : '';
		$row['replies'] = isset($subjects[$id]) ? (int) $subjects[$id]['num_replies'] : 0;
		$row['board_name'] = isset($subjects[$id]) ? ($names[(int) $subjects[$id]['id_board']] ?? '') : '';
	}
	unset($row);
	foreach ($boards as $id => &$row)
		$row['name'] = isset($names[$id]) ? $names[$id] : '';
	unset($row);

	$context['bi_content'] = array(
		'topics' => $topics,
		'boards' => $boards,
		'max_topic' => !empty($topics) ? max(1, (int) reset($topics)['hits']) : 1,
		'max_board' => !empty($boards) ? max(1, (int) reset($boards)['hits']) : 1,
		'other' => (int) $split['other'],
		'total' => (int) $split['total'],
	);
	$context['sub_template'] = 'bi_content';
}

/**
 * Monetisation estimate (illustrative only).
 */
function bi_admin_money()
{
	global $context, $modSettings;

	bi_admin_filters();

	$paid_types = bi_list('bi_paid_types') ?: array('training');
	$price = isset($modSettings['bi_price']) ? (float) $modSettings['bi_price'] : 0.001;
	$percent = isset($modSettings['bi_percent']) ? (float) $modSettings['bi_percent'] : 0;

	$rows = array();
	foreach (bi_admin_days($context['bi_from']) as $row)
		if (in_array(bi_type($row['bot']), $paid_types, true))
			$rows[$row['bot']] = ($rows[$row['bot']] ?? 0) + (int) $row['hits'];
	arsort($rows);
	$total = 0;
	foreach ($rows as $bot => $hits)
	{
		$rows[$bot] = array('bot' => (string) $bot, 'hits' => $hits, 'value' => $hits * $price * $percent / 100);
		$total += $rows[$bot]['value'];
	}

	$context['bi_money'] = array(
		'rows' => $rows,
		'total' => $total,
		'monthly' => $context['bi_days'] > 0 ? $total / $context['bi_days'] * 30 : 0,
		'price' => $price,
		'percent' => $percent,
		'currency' => !empty($modSettings['bi_currency']) ? $modSettings['bi_currency'] : '£',
		'types' => $paid_types,
	);
	$context['sub_template'] = 'bi_money';
}

/**
 * Robots.txt generator. Uses GET, so it changes nothing and can be bookmarked.
 */
function bi_admin_robots()
{
	global $context;

	$bots = bi_bots();
	$submitted = isset($_GET['gen']);

	$chosen = array();
	if ($submitted && !empty($_GET['bots']) && is_array($_GET['bots']))
	{
		foreach ($_GET['bots'] as $bot)
			if (is_string($bot) && isset($bots[$bot]) && $bot !== 'unknown')
				$chosen[] = $bot;
	}
	elseif (!$submitted)
		$chosen = array_values(array_diff(bi_list('bi_blocked'), array('unknown')));

	$tokens = array();
	foreach (array('Google-Extended', 'Applebot-Extended') as $token)
		if ($submitted ? !empty($_GET['tok'][$token]) : false)
			$tokens[] = $token;

	// Rules are read from the root of the domain, wherever the forum is.
	$folder = rtrim((string) parse_url($GLOBALS['boardurl'], PHP_URL_PATH), '/');
	$mode = isset($_GET['mode']) && $_GET['mode'] === 'paths' ? 'paths' : 'all';
	$paths = array();
	if ($mode === 'paths' && isset($_GET['paths']) && is_string($_GET['paths']))
		foreach (preg_split('~\R~', $_GET['paths']) as $path)
		{
			$path = trim($path);
			if ($path !== '' && $path[0] === '/' && !preg_match('~[\s#]~', $path))
				$paths[] = $path;
		}
	if ($mode === 'paths' && empty($paths))
		$paths = array($folder . '/index.php?action=');

	$delay = isset($_GET['delay']) ? max(0, min(60, (int) $_GET['delay'])) : 0;

	$text = '';
	foreach (array_merge($chosen, $tokens) as $agent)
	{
		$token = isset($bots[$agent]) ? bi_robots_token($agent, $bots[$agent]) : $agent;
		$text .= 'User-agent: ' . $token . "\n";
		foreach ($mode === 'all' ? array('/') : $paths as $path)
			$text .= 'Disallow: ' . $path . "\n";
		if ($delay > 0)
			$text .= 'Crawl-delay: ' . $delay . "\n";
		$text .= "\n";
	}
	$text = rtrim($text) . "\n";

	if (isset($_GET['download']))
	{
		while (ob_get_level() > 0)
			@ob_end_clean();
		header('Content-Type: text/plain; charset=UTF-8');
		header('Content-Disposition: attachment; filename="robots-additions.txt"');
		echo $text;
		exit;
	}

	$context['bi_robots'] = array(
		'chosen' => $chosen,
		'tokens' => $tokens,
		'mode' => $mode,
		'paths' => implode("\n", $paths),
		'delay' => $delay,
		'text' => trim($text) === '' ? '' : $text,
		'query' => $_SERVER['QUERY_STRING'] ?? '',
		'folder' => $folder,
		'place' => bi_robots_place(),
	);
	$context['sub_template'] = 'bi_robots';
}

/**
 * Cloudflare: credentials, crawlers there and here, and requests by hostname (read-only, cached for 10 minutes).
 */
function bi_admin_cloud()
{
	global $context, $modSettings;

	bi_load('Cloud');
	$credentials = bi_cf_credentials();
	$zone = (string) ($modSettings['bi_zone'] ?? '');
	$is_post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
	$notice = $_SESSION['bi_cloud_notice'] ?? '';
	unset($_SESSION['bi_cloud_notice']);
	if ($is_post && (isset($_POST['bi_cf_save']) || isset($_POST['bi_cf_remove'])))
	{
		// BotInsights.php has taken it out of the posted data already. If it's gone, SMF asked for the password in between.
		$submitted = $GLOBALS['bi_cf_typed'] ?? '';
		$lost = !empty($_POST['bi_cf_lost']) && !isset($GLOBALS['bi_cf_typed']);
		$new_zone = $_POST['bi_cf_zone'] ?? '';
		// Never put the raw secret into the template, session, DB or URLs.
		unset($GLOBALS['bi_cf_typed']);
		checkSession('post');
		validateToken('bi-cloud', 'post');

		$notice = '';
		if (!bi_cf_https())
			$notice = 'bi_cf_err_https';
		elseif (isset($_POST['bi_cf_remove']))
		{
			if (!bi_cf_remove_token())
				$notice = 'bi_cf_err_remove';
			else
			{
				$notice = 'bi_cf_removed';
				if ($credentials['source'] === 'saved' && bi_cf_valid_zone($zone))
					cache_put_data(bi_cf_cache_key($zone, $credentials['token']), null, 600);
			}
		}
		elseif ($lost)
			$notice = 'bi_cf_err_lost';
		elseif (!is_string($submitted) || !is_string($new_zone))
			$notice = 'bi_cf_err_format';
		else
		{
			$submitted = trim($submitted);
			$new_zone = strtolower(trim($new_zone));
			$new_token = $submitted !== '' ? $submitted : $credentials['token'];
			if (!bi_cf_valid_zone($new_zone))
				$notice = 'bi_cloud_err_zone';
			elseif ($submitted !== '' && $credentials['source'] === 'environment')
				$notice = 'bi_cf_err_environment';
			elseif (!bi_cf_valid_token($new_token))
				$notice = $new_token === '' && $credentials['source'] !== 'environment' ? 'bi_cloud_err_token' : 'bi_cf_err_format';
			elseif ($submitted !== '' && !bi_cf_storage_available())
				$notice = 'bi_cf_err_storage';
			else
			{
				// Verify against the exact zone before persisting anything.
				$error = '';
				$result = bi_cloud_fetch($error, $new_token, $new_zone);
				if ($result === null)
					$notice = $error === '' ? 'bi_cloud_error' : $error;
				elseif ($submitted !== '' && !bi_cf_save_token($new_token))
					$notice = 'bi_cf_err_storage';
				else
				{
					if (bi_cf_valid_zone($zone) && bi_cf_valid_token($credentials['token']))
						cache_put_data(bi_cf_cache_key($zone, $credentials['token']), null, 600);
					updateSettings(array('bi_zone' => $new_zone));
					cache_put_data(bi_cf_cache_key($new_zone, $new_token), $result, 600);
					$notice = 'bi_cf_verified';
				}
			}
			unset($submitted, $new_token);
		}
		$_SESSION['bi_cloud_notice'] = $notice;
		redirectexit('action=admin;area=botinsights;sa=cloud');
		return;
	}

	$context['bi_cloud'] = array(
		'has_token' => $credentials['token'] !== '',
		'has_zone' => bi_cf_valid_zone($zone),
		'has_curl' => function_exists('curl_init'),
		'zone' => bi_cf_valid_zone($zone) ? $zone : '',
		'source' => $credentials['source'],
		'has_saved' => bi_cf_has_saved_file(),
		'storage' => bi_cf_storage_available(),
		'https' => bi_cf_https(),
		'notice' => $notice,
		'result' => null,
		'error' => '',
		'fetched' => false,
		'proxy' => bi_cf_proxy(),
		'day' => isset($_POST['bi_day']) && $_POST['bi_day'] === 'today' ? 'today' : 'yesterday',
		'crawlers' => null,
		'crawlers_error' => '',
	);

	if ($is_post && isset($_POST['bi_fetch']))
	{
		checkSession('post');
		validateToken('bi-cloud', 'post');
		$context['bi_cloud']['fetched'] = true;
		$token = $credentials['token'];
		if (!bi_cf_valid_token($token))
			$context['bi_cloud']['error'] = 'bi_cloud_err_token';
		elseif (!bi_cf_valid_zone($zone))
			$context['bi_cloud']['error'] = 'bi_cloud_err_zone';
		else
		{
			$key = bi_cf_cache_key($zone, $token);
			$cached = empty($_POST['bi_refresh']) ? cache_get_data($key, 600) : null;
			if (is_array($cached))
				$context['bi_cloud']['result'] = $cached;
			else
			{
				$error = '';
				$result = bi_cloud_fetch($error, $token, $zone);
				$context['bi_cloud']['result'] = $result;
				$context['bi_cloud']['error'] = $error;
				if (is_array($result))
					cache_put_data($key, $result, 600);
			}

			// Then the crawlers, if that worked. Not every plan may have this, so the rest doesn't depend on it.
			if (is_array($context['bi_cloud']['result']))
			{
				$day = (int) gmdate('Ymd', time() - ($context['bi_cloud']['day'] === 'today' ? 0 : 86400));
				$key = bi_cf_cache_key($zone, $token, '|' . $day);
				$crawlers = empty($_POST['bi_refresh']) ? cache_get_data($key, 600) : null;
				if (!is_array($crawlers))
				{
					$error = '';
					$crawlers = bi_cloud_crawlers($error, $token, $zone, $day);
					$context['bi_cloud']['crawlers_error'] = $error;
					if (is_array($crawlers))
						cache_put_data($key, $crawlers, 600);
				}
				if (is_array($crawlers))
					$context['bi_cloud']['crawlers'] = bi_cloud_compare($crawlers, $day);
			}
		}
	}
	unset($credentials);
	createToken('bi-cloud', 'post');
	$context['sub_template'] = 'bi_cloud';
}

/**
 * All requests to the zone in the last 24 hours, by hostname. Also used to try out new credentials.
 *
 * @return array|null List of array(host, count), or null with the reason in $error.
 */
function bi_cloud_fetch(&$error, $token = null, $zone = null)
{
	global $modSettings;

	bi_load('Cloud');
	if ($token === null)
		$token = bi_cf_credentials()['token'];
	if ($zone === null)
		$zone = (string) ($modSettings['bi_zone'] ?? '');

	// Some plans allow a day at most, so both ends have to come from the same second.
	$now = time();
	$groups = bi_cloud_query($error, $token, $zone, $now - 86400, $now, '', 100, 'count dimensions { clientRequestHTTPHost }');
	if ($groups === null)
		return null;
	$rows = array();
	foreach ($groups as $row)
		$rows[] = array('host' => (string) ($row['dimensions']['clientRequestHTTPHost'] ?? ''), 'count' => (int) ($row['count'] ?? 0));
	return $rows;
}

/**
 * What each crawler asked Cloudflare for, on the forum's own address, in one UTC day. The forum counts in UTC days as well.
 *
 * @param int $day YYYYMMDD
 * @return array|null crawler => array(count, refused, bytes), or null with the reason in $error.
 */
function bi_cloud_crawlers(&$error, $token, $zone, $day)
{
	global $boardurl;

	$parts = parse_url($boardurl);
	$filter = ', requestSource: "eyeball", clientRequestHTTPHost: ' . json_encode(strtolower($parts['host'] ?? ''), JSON_UNESCAPED_SLASHES);
	$path = rtrim($parts['path'] ?? '', '/');
	if ($path !== '')
		$filter .= ', clientRequestPath_like: ' . json_encode($path . '/%', JSON_UNESCAPED_SLASHES);
	$from = gmmktime(0, 0, 0, (int) substr($day, 4, 2), (int) substr($day, 6, 2), (int) substr($day, 0, 4));
	$groups = bi_cloud_query($error, $token, $zone, $from, min(time(), $from + 86400), $filter, 5000, 'count sum { edgeResponseBytes } dimensions { userAgent edgeResponseStatus }');
	if ($groups === null)
		return null;

	// User agents are only looked at here. What's kept is the crawler's name.
	$rows = array();
	foreach ($groups as $row)
	{
		$bot = bi_identify(substr((string) ($row['dimensions']['userAgent'] ?? ''), 0, 1024));
		if ($bot === '')
			continue;
		if (!isset($rows[$bot]))
			$rows[$bot] = array('count' => 0, 'refused' => 0, 'bytes' => 0);
		$count = (int) ($row['count'] ?? 0);
		$rows[$bot]['count'] += $count;
		$rows[$bot]['refused'] += in_array((int) ($row['dimensions']['edgeResponseStatus'] ?? 0), array(401, 402, 403, 429), true) ? $count : 0;
		$rows[$bot]['bytes'] += (int) ($row['sum']['edgeResponseBytes'] ?? 0);
	}
	return $rows;
}

/**
 * Put Cloudflare's figures for a day next to the forum's.
 *
 * @param array $cloud From bi_cloud_crawlers().
 * @param int $day YYYYMMDD
 * @return array rows and totals
 */
function bi_cloud_compare($cloud, $day)
{
	$here = array();
	foreach (bi_admin_days($day) as $row)
		if ((int) $row['day'] === $day)
			$here[$row['bot']] = ($here[$row['bot']] ?? 0) + (int) $row['hits'];

	$rows = array();
	$total = array('cloud' => 0, 'here' => 0);
	foreach (array_keys($cloud + $here) as $bot)
	{
		$row = ($cloud[$bot] ?? array('count' => 0, 'refused' => 0, 'bytes' => 0)) + array('bot' => (string) $bot, 'type' => bi_type((string) $bot), 'here' => $here[$bot] ?? 0);
		// Cloudflare's figures are estimates and a few minutes behind, so only a clear difference on a day that's over counts.
		$row['around'] = $day < (int) gmdate('Ymd') && $row['here'] >= 50 && $row['here'] > $row['count'] * 1.5;
		$rows[] = $row;
		$total['cloud'] += $row['count'];
		$total['here'] += $row['here'];
	}
	usort($rows, function ($a, $b) { return $b['count'] - $a['count'] ?: $b['here'] - $a['here'] ?: strcmp($a['bot'], $b['bot']); });
	return array('rows' => $rows, 'total' => $total);
}

/**
 * Ask Cloudflare's GraphQL API for groups of requests.
 * Response bodies, authorization headers and tokens are never shown to admins.
 *
 * @param string $filter More conditions, starting with a comma.
 * @param string $fields What to ask for in each group.
 * @return array|null The groups, or null with the reason in $error.
 */
function bi_cloud_query(&$error, $token, $zone, $from, $to, $filter, $limit, $fields)
{
	if (!bi_cf_valid_token($token))
		return bi_fail($error, 'bi_cloud_err_token');
	if (!bi_cf_valid_zone($zone))
		return bi_fail($error, 'bi_cloud_err_zone');
	if (!function_exists('curl_init'))
		return bi_fail($error, 'bi_cloud_err_curl');

	$query = 'query($zone: string, $from: Time, $to: Time) { viewer { zones(filter: {zoneTag: $zone}) { httpRequestsAdaptiveGroups(limit: ' . (int) $limit
		. ', filter: {datetime_geq: $from, datetime_lt: $to' . $filter . '}, orderBy: [count_DESC]) { ' . $fields . ' } } } }';

	$ch = curl_init('https://api.cloudflare.com/client/v4/graphql');
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $token, 'Content-Type: application/json'),
		CURLOPT_POSTFIELDS => json_encode(array(
			'query' => $query,
			'variables' => array('zone' => $zone, 'from' => gmdate('Y-m-d\TH:i:s\Z', $from), 'to' => gmdate('Y-m-d\TH:i:s\Z', $to)),
		)),
	));
	$raw = curl_exec($ch);
	$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	unset($ch);

	if ($raw === false || $status === 0)
		return bi_fail($error, 'bi_cloud_err_connect');
	if ($status === 401 || $status === 403)
		return bi_fail($error, 'bi_cloud_err_auth');
	if ($status === 429)
		return bi_fail($error, 'bi_cloud_err_rate');
	$data = json_decode((string) $raw, true);
	// GraphQL can report authorization errors in an HTTP 200 response.
	if (isset($data['errors']) && is_array($data['errors']))
		foreach ($data['errors'] as $item)
			if (is_array($item) && isset($item['message']) && is_string($item['message']))
			{
				// The token is fine, but the plan doesn't include this.
				if (preg_match('/does not have access to the (?:path|field)/i', $item['message']))
					return bi_fail($error, 'bi_cloud_err_api');
				if (preg_match('/unauthori[sz]ed|forbidden|access denied|permission|authentication|not authorized|does not have access/i', $item['message']))
					return bi_fail($error, 'bi_cloud_err_auth');
			}
	if ($status === 200 && empty($data['errors']) && isset($data['data']['viewer']['zones']) && $data['data']['viewer']['zones'] === array())
		return bi_fail($error, 'bi_cloud_err_nozone');
	if ($status !== 200 || !empty($data['errors']) || !is_array($data['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups'] ?? null))
		return bi_fail($error, 'bi_cloud_err_api');
	return $data['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups'];
}

/**
 * @param string $error
 * @param string $key
 * @return null
 */
function bi_fail(&$error, $key)
{
	$error = $key;
	return null;
}

/**
 * Settings: tracking, verification, per-crawler controls, custom crawlers, money, Cloudflare.
 */
function bi_admin_settings()
{
	global $context, $smcFunc, $modSettings, $txt;

	if (isset($_POST['bi_save']))
	{
		checkSession('post');
		$_SESSION['bi_skipped'] = bi_admin_save();
		$_SESSION['bi_saved'] = true;
		redirectexit('action=admin;area=botinsights;sa=settings');
	}

	if (isset($_POST['bi_reset']))
	{
		checkSession('post');
		$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}bi_daily', array());
		$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}bi_totals', array());
		$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}bi_rate', array());
		$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}bi_usage', array());
		$_SESSION['bi_saved'] = true;
		redirectexit('action=admin;area=botinsights;sa=settings');
	}

	$context['bi_saved'] = !empty($_SESSION['bi_saved']);
	$context['bi_skipped'] = $_SESSION['bi_skipped'] ?? array();
	unset($_SESSION['bi_saved'], $_SESSION['bi_skipped']);

	bi_load('Cloud');
	$custom = array();
	foreach (bi_custom_bots() as $row)
		$custom[] = $row['name'] . ' | ' . $row['match'] . ' | ' . $row['type'];

	// How busy each one has been, to help decide.
	$seen = array();
	foreach (bi_admin_days((int) gmdate('Ymd', time() - 29 * 86400)) as $row)
		$seen[$row['bot']] = ($seen[$row['bot']] ?? 0) + (int) $row['hits'];

	$context['bi_settings'] = array(
		'seen' => $seen,
		'blocked' => bi_list('bi_blocked'),
		'limits' => bi_limits(),
		'later' => bi_finisher() !== '',
		'proxy' => bi_cf_proxy(),
		'custom' => implode("\n", $custom),
		'paid_types' => bi_list('bi_paid_types') ?: array('training'),
	);
	$context['sub_template'] = 'bi_settings';
}

/**
 * Validate and store the settings form.
 */
function bi_admin_save()
{
	global $modSettings;

	// Custom crawlers first, so their names can be blocked and limited in the same save.
	$custom = $skipped = array();
	$mine = array_column(bi_custom_bots(), 'name');
	$builtin = bi_bots();
	if (isset($_POST['bi_custom']) && is_string($_POST['bi_custom']))
	{
		foreach (preg_split('~\R~', $_POST['bi_custom']) as $line)
		{
			if (trim($line) === '')
				continue;
			$parts = array_map('trim', explode('|', $line));
			$name = substr(preg_replace('~[^A-Za-z0-9._-]~', '', $parts[0]), 0, 40);
			$match = mb_substr($parts[1] ?? '', 0, 60, 'UTF-8');
			$type = isset($parts[2]) && in_array($parts[2], bi_types(), true) ? $parts[2] : 'other';
			// Too short, or already the name of another crawler.
			if (strlen($name) < 2 || strlen($match) < 3 || $name === 'unknown' || (isset($builtin[$name]) && !in_array($name, $mine, true)) || count($custom) >= 50)
				$skipped[] = $line;
			else
				$custom[$name] = array('name' => $name, 'match' => $match, 'type' => $type);
		}
	}
	$before = $modSettings['bi_custom'] ?? '[]';
	$modSettings['bi_custom'] = json_encode(array_values($custom), JSON_UNESCAPED_SLASHES) ?: '[]';

	// Rebuild the list with the new custom crawlers.
	$names = array_keys(bi_bots(true));
	// SMF only saves what differs from the settings in memory.
	$custom = $modSettings['bi_custom'];
	$modSettings['bi_custom'] = $before;

	$blocked = array();
	if (!empty($_POST['bi_blocked']) && is_array($_POST['bi_blocked']))
		foreach ($_POST['bi_blocked'] as $bot)
			if (is_string($bot) && in_array($bot, $names, true))
				$blocked[] = $bot;

	// An empty box is "no limit of its own". A 0 is "never limit".
	$limits = array();
	if (!empty($_POST['bi_limits']) && is_array($_POST['bi_limits']))
		foreach ($_POST['bi_limits'] as $bot => $values)
			if (is_array($values) && ((string) $bot === '*' || in_array((string) $bot, $names, true)))
				foreach (bi_kinds() as $kind)
					if (isset($values[$kind]) && is_string($values[$kind]) && ctype_digit(trim($values[$kind])))
						$limits[$bot][$kind] = min(10000, (int) $values[$kind]);

	$paid = array();
	if (!empty($_POST['bi_paid_types']) && is_array($_POST['bi_paid_types']))
		foreach ($_POST['bi_paid_types'] as $type)
			if (is_string($type) && in_array($type, bi_types(), true))
				$paid[] = $type;

	$currency = isset($_POST['bi_currency']) ? trim((string) $_POST['bi_currency']) : '£';
	$currency = $currency === '' ? '£' : mb_substr(strip_tags($currency), 0, 4);

	$retention = isset($_POST['bi_retention']) ? max(7, min(730, (int) $_POST['bi_retention'])) : 90;

	updateSettings(array(
		'bi_disabled' => empty($_POST['bi_disabled']) ? 0 : 1,
		// Impostors can only be told apart by the DNS check.
		'bi_verify' => empty($_POST['bi_verify']) && empty($_POST['bi_block_spoofed']) ? 0 : 1,
		'bi_limit_together' => empty($_POST['bi_limit_together']) ? 0 : 1,
		'bi_keep_totals' => max($retention, min(1830, (int) ($_POST['bi_keep_totals'] ?? 730))),
		'bi_dns_later' => empty($_POST['bi_dns_later']) ? 0 : 1,
		'bi_dns_max' => max(1, min(600, (int) ($_POST['bi_dns_max'] ?? 30))),
		'bi_sample' => max(0, min(100, (int) ($_POST['bi_sample'] ?? 0))),
		'bi_spike' => max(0, min(100, round((float) ($_POST['bi_spike'] ?? 3), 1))),
		'bi_block_spoofed' => empty($_POST['bi_block_spoofed']) ? 0 : 1,
		'bi_blocked' => implode(',', array_unique($blocked)),
		'bi_limits' => $limits ? json_encode($limits) : '{}',
		'bi_custom' => $custom,
		'bi_paid_types' => implode(',', $paid ?: array('training')),
		'bi_price' => isset($_POST['bi_price']) ? max(0, min(10, round((float) $_POST['bi_price'], 6))) : 0.001,
		'bi_percent' => isset($_POST['bi_percent']) ? max(0, min(100, round((float) $_POST['bi_percent'], 2))) : 0,
		'bi_currency' => $currency,
		'bi_retention' => $retention,
	));

	bi_prune();
	return array_slice($skipped, 0, 10);
}


/**
 * How requests went: handed over, "not modified", errors, blocked and limited, and how many were for pages worth reading.
 * Days from before 1.3.0 didn't keep this, so they are left out.
 *
 * @param array $rows From bi_admin_days().
 * @return array|null Null when there is nothing to go by yet.
 */
function bi_results($rows)
{
	$known = array();
	foreach ($rows as $row)
		$known[$row['day']] = ($known[$row['day']] ?? 0) + $row['ok'] + $row['unchanged'] + $row['errors'];
	$sum = array('ok' => 0, 'unchanged' => 0, 'errors' => 0, 'blocked' => 0, 'limited' => 0);
	$wasted = 0;
	foreach ($rows as $row)
		if ($known[$row['day']] > 0)
		{
			foreach ($sum as $k => $n)
				$sum[$k] += (int) $row[$k];
			$wasted += (int) $row['wasted'];
		}
	$served = $sum['ok'] + $sum['unchanged'] + $sum['errors'];
	return $served ? array('sum' => $sum, 'total' => array_sum($sum), 'served' => $served, 'wasted' => $wasted, 'useful' => round(($served - $wasted) / $served * 100, 1)) : null;
}

/**
 * Crawlers far busier today, or yesterday, than on an average day of the two weeks before.
 * Today isn't over, so if it's already past the mark, it really is.
 *
 * @return array List of array(bot, day, hits, average)
 */
function bi_spikes()
{
	global $modSettings;
	static $spikes = null;

	if ($spikes !== null)
		return $spikes;
	$spikes = array();
	$times = (float) ($modSettings['bi_spike'] ?? 3);
	$start = max(bi_admin_first_day(), (int) gmdate('Ymd', time() - 15 * 86400));
	$today = (int) gmdate('Ymd');
	$yesterday = (int) gmdate('Ymd', time() - 86400);
	$days = 0;
	for ($i = 2; $i <= 15; $i++)
		$days += (int) gmdate('Ymd', time() - $i * 86400) >= $start ? 1 : 0;
	// Three whole days, or there is no telling what's usual.
	if ($times <= 0 || $days < 3)
		return $spikes;

	$before = $now = array();
	foreach (bi_admin_days($start) as $row)
		if ((int) $row['day'] >= $yesterday)
			$now[$row['bot']][(int) $row['day']] = (int) $row['hits'];
		else
			$before[$row['bot']] = ($before[$row['bot']] ?? 0) + (int) $row['hits'];
	foreach ($now as $bot => $hits)
		foreach (array($today, $yesterday) as $day)
			if (($hits[$day] ?? 0) >= max(100, $times * ($before[$bot] ?? 0) / $days))
			{
				$spikes[] = array('bot' => (string) $bot, 'day' => $day, 'hits' => $hits[$day], 'average' => ($before[$bot] ?? 0) / $days);
				break;
			}
	usort($spikes, function ($a, $b) { return $b['hits'] - $a['hits']; });
	return $spikes;
}

/**
 * Suggestions from what crawlers did over the last seven whole days. Nothing changes until one is applied.
 *
 * @return array key => array(do, bot, value, text, urgent)
 */
function bi_advice()
{
	global $modSettings, $txt;

	$today = (int) gmdate('Ymd');
	$from = max(bi_admin_first_day(), (int) gmdate('Ymd', time() - 7 * 86400));
	$days = 0;
	for ($i = 1; $i <= 7; $i++)
		$days += (int) gmdate('Ymd', time() - $i * 86400) >= $from ? 1 : 0;
	if (!$days)
		return array();

	$bots = array();
	$all = 0;
	foreach (bi_admin_days($from) as $row)
	{
		if (!isset($bots[$row['bot']]))
			$bots[$row['bot']] = array('hits' => 0, 'refused' => 0, 'limited' => 0, 'failed' => 0, 'last' => 0);
		$b = &$bots[$row['bot']];
		$b['last'] = max($b['last'], (int) $row['day']);
		if ((int) $row['day'] < $today)
		{
			$b['hits'] += (int) $row['hits'];
			$b['refused'] += $row['blocked'] + $row['limited'];
			$b['limited'] += (int) $row['limited'];
			$b['failed'] += (int) $row['failed'];
			$all += (int) $row['hits'];
		}
		unset($b);
	}
	$spiking = array_column(bi_spikes(), 'hits', 'bot');
	$blocked = bi_list('bi_blocked');
	$robots = bi_robots_file();
	$advice = array();
	$failed = 0;
	foreach ($bots as $bot => $b)
	{
		$bot = (string) $bot;
		$name = '<strong>' . htmlspecialchars($bot, ENT_QUOTES, 'UTF-8') . '</strong>';
		$type = bi_type($bot);
		$failed += $b['failed'];
		$a_day = (int) round($b['hits'] / $days);
		list ($limit) = bi_limit_for($bot, 'browse');
		$is_blocked = in_array($bot, $blocked, true);

		// Search engines bring people in. Warn when they are being turned away, and never suggest it.
		if ($type === 'search')
		{
			if ($is_blocked)
				$advice['unblock-' . $bot] = array('do' => 'unblock', 'bot' => $bot, 'value' => 0, 'urgent' => true, 'text' => sprintf($txt['bi_adv_unblock'], $name));
			elseif ($b['limited'] > 0)
				$advice['unlimit-' . $bot] = array('do' => 'unlimit', 'bot' => $bot, 'value' => 0, 'urgent' => true, 'text' => sprintf($txt['bi_adv_unlimit'], $name, comma_format($b['limited'])));
			continue;
		}
		if ($is_blocked)
			continue;
		// Somebody is waiting for these, and they come one page at a time.
		$people = $type === 'ai_user' || $type === 'social';
		if (in_array($bot, $robots['away'], true) && $b['last'] >= $robots['since'] && $b['hits'] > 0)
			$advice['block-' . $bot] = array('do' => 'block', 'bot' => $bot, 'value' => 0, 'urgent' => false, 'text' => sprintf($txt['bi_adv_robots'], $name));
		elseif (!$people && $bot !== 'unknown' && $a_day >= 500 && $b['limited'] > $b['hits'] / 2)
			$advice['block-' . $bot] = array('do' => 'block', 'bot' => $bot, 'value' => 0, 'urgent' => false, 'text' => sprintf($txt['bi_adv_stubborn'], $name, (int) round($b['limited'] / $b['hits'] * 100)));
		elseif (!$people && !$limit && (($spike = $spiking[$bot] ?? 0) || $a_day >= 1000 || ($a_day >= 300 && $b['hits'] >= $all / 4)))
		{
			// About its usual pace, spread evenly. That takes the peaks off without shutting it out.
			$value = max(5, min(60, (int) ceil($a_day / 1440)));
			$advice['limit-' . $bot] = array('do' => 'limit', 'bot' => $bot, 'value' => $value, 'urgent' => (bool) $spike,
				'text' => $spike ? sprintf($txt['bi_adv_spike'], $name, comma_format($spike), $value) : sprintf($txt['bi_adv_busy'], $name, comma_format($a_day), (int) round($b['hits'] / max(1, $all) * 100), $value));
		}
	}
	if ($failed >= 20 && empty($modSettings['bi_block_spoofed']))
		$advice['spoofed'] = array('do' => 'spoofed', 'bot' => '', 'value' => 0, 'urgent' => false, 'text' => sprintf($txt['bi_adv_spoofed'], comma_format($failed)));

	$dismissed = json_decode($modSettings['bi_dismissed'] ?? '{}', true) ?: array();
	foreach ($advice as $key => $item)
		if (($dismissed[$key] ?? 0) > time() - 30 * 86400)
			unset($advice[$key]);
	uasort($advice, function ($a, $b) { return (int) $b['urgent'] - (int) $a['urgent']; });
	return array_slice($advice, 0, 8, true);
}

/** Apply a suggestion, or put it away for 30 days. Only ones that still stand. */
function bi_advice_act($key, $dismiss)
{
	global $modSettings;

	$item = bi_advice()[$key] ?? null;
	if (!$item)
		return 'bi_adv_gone';
	if ($dismiss)
	{
		$dismissed = array_filter(json_decode($modSettings['bi_dismissed'] ?? '{}', true) ?: array(), function ($t) { return $t > time() - 30 * 86400; });
		updateSettings(array('bi_dismissed' => json_encode(array($key => time()) + $dismissed)));
		return 'bi_adv_dismissed';
	}
	$limits = bi_limits();
	switch ($item['do'])
	{
		case 'block':
			updateSettings(array('bi_blocked' => implode(',', array_merge(bi_list('bi_blocked'), array($item['bot'])))));
			break;
		case 'unblock':
			updateSettings(array('bi_blocked' => implode(',', array_diff(bi_list('bi_blocked'), array($item['bot'])))));
			break;
		case 'limit':
			$limits[$item['bot']]['browse'] = $item['value'];
			updateSettings(array('bi_limits' => json_encode($limits)));
			break;
		case 'unlimit':
			unset($limits[$item['bot']]);
			updateSettings(array('bi_limits' => $limits ? json_encode($limits) : '{}'));
			break;
		case 'spoofed':
			updateSettings(array('bi_verify' => 1, 'bi_block_spoofed' => 1));
	}
	return 'bi_adv_applied';
}

/**
 * Resource use: time and memory by crawler and by kind of page, from the sampled requests.
 */
function bi_admin_load()
{
	global $context, $smcFunc, $modSettings;

	bi_admin_filters(true);
	list ($where, $params) = bi_admin_where();
	$context['bi_usage'] = array('sample' => (int) ($modSettings['bi_sample'] ?? 0), 'bot' => array(), 'page' => array());
	foreach (array('bot', 'page') as $by)
	{
		$request = $smcFunc['db_query']('', '
			SELECT ' . $by . ' AS name, SUM(samples) AS samples, SUM(ms) AS ms, MAX(ms_max) AS ms_max, SUM(kb) AS kb, MAX(kb_max) AS kb_max
			FROM {db_prefix}bi_usage
			WHERE day >= {int:from}' . $where . '
			GROUP BY ' . $by . '
			ORDER BY ms DESC
			LIMIT 50',
			$params + array('from' => $context['bi_from'])
		);
		$rows = $smcFunc['db_fetch_all']($request);
		$smcFunc['db_free_result']($request);
		$total = max(1, array_sum(array_column($rows, 'ms')));
		foreach ($rows as $row)
			$context['bi_usage'][$by][] = array('name' => $row['name'], 'samples' => (int) $row['samples'], 'ms' => $row['ms'] / $row['samples'], 'ms_max' => (int) $row['ms_max'],
				'mb' => $row['kb'] / $row['samples'] / 1024, 'mb_max' => $row['kb_max'] / 1024, 'share' => round($row['ms'] / $total * 100, 1));
	}
	$context['sub_template'] = 'bi_load';
}
