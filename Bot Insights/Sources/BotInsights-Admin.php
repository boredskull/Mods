<?php
/**
 * Bot Insights - admin pages (Admin > Maintenance > Bot Insights)
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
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

	$subactions = array(
		'overview' => 'bi_admin_overview',
		'content' => 'bi_admin_content',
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
	);

	$context['sub_template'] = 'bi_overview';
}

/**
 * Requests per day and crawler. Days that are over have been added up already; only the rest are counted here.
 *
 * @param int $from YYYYMMDD
 * @return array
 */
function bi_admin_days($from)
{
	global $smcFunc, $modSettings;

	$rolled = (int) ($modSettings['bi_rolled'] ?? 0);
	$request = $smcFunc['db_query']('', '
		SELECT day, bot, hits, verified, failed, blocked, limited
		FROM {db_prefix}bi_totals
		WHERE day >= {int:from} AND day <= {int:rolled}
		UNION ALL
		SELECT day, bot, SUM(hits) AS hits, SUM(verified) AS verified, SUM(failed) AS failed, SUM(blocked) AS blocked, SUM(limited) AS limited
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
 * Which crawlers the forum's robots.txt keeps out altogether, if this server can read it.
 *
 * @return array away: crawler names; since: the day (YYYYMMDD) by which they should have noticed.
 */
function bi_robots_file()
{
	global $boarddir;

	$none = array('away' => array(), 'since' => 0);
	$file = '';
	foreach (array(rtrim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''), '/\\'), $boarddir) as $dir)
		if ($file === '' && $dir !== '' && @is_readable($dir . '/robots.txt'))
			$file = $dir . '/robots.txt';
	if ($file === '')
		return $none;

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
 * CSV of daily rows for the selected period and filter.
 *
 * @param string $where
 * @param array $params
 */
function bi_admin_export($where, $params)
{
	global $smcFunc;

	checkSession('get');

	$request = $smcFunc['db_query']('', '
		SELECT day, bot, board, topic, hits, verified, failed, blocked, limited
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
	$put(array('date', 'crawler', 'category', 'board_id', 'topic_id', 'requests', 'dns_verified', 'dns_failed', 'blocked', 'rate_limited'));
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$d = (string) $row['day'];
		$put(array(
			substr($d, 0, 4) . '-' . substr($d, 4, 2) . '-' . substr($d, 6, 2),
			bi_csv_safe($row['bot']), bi_type($row['bot']), (int) $row['board'], (int) $row['topic'],
			(int) $row['hits'], (int) $row['verified'], (int) $row['failed'], (int) $row['blocked'], (int) $row['limited'],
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
		SELECT d.topic, SUM(d.hits) AS hits,
			SUM(CASE WHEN d.bot IN ({array_string:ai}) THEN d.hits ELSE 0 END) AS ai_hits,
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
		SELECT d.board, SUM(d.hits) AS hits,
			SUM(CASE WHEN d.bot IN ({array_string:ai}) THEN d.hits ELSE 0 END) AS ai_hits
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
		$paths = array('/index.php?action=');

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
	);
	$context['sub_template'] = 'bi_robots';
}

/**
 * Cloudflare zone analytics (read-only, zone-wide, cached for 10 minutes).
 */
function bi_admin_cloud()
{
	global $context, $modSettings;

	$context['bi_cloud'] = array(
		'has_token' => (string) getenv('BOT_INSIGHTS_CF_TOKEN') !== '',
		'has_zone' => !empty($modSettings['bi_zone']),
		'has_curl' => function_exists('curl_init'),
		'result' => null,
		'error' => '',
		'fetched' => false,
	);

	if (isset($_POST['bi_fetch']))
	{
		checkSession('post');
		$context['bi_cloud']['fetched'] = true;
		$cached = cache_get_data('bi_cloud_' . md5((string) ($modSettings['bi_zone'] ?? '')), 600);
		if (is_array($cached) && empty($_POST['bi_refresh']))
			$context['bi_cloud']['result'] = $cached;
		else
		{
			$error = '';
			$result = bi_cloud_fetch($error);
			$context['bi_cloud']['result'] = $result;
			$context['bi_cloud']['error'] = $error;
			if (is_array($result))
				cache_put_data('bi_cloud_' . md5((string) ($modSettings['bi_zone'] ?? '')), $result, 600);
		}
	}

	$context['sub_template'] = 'bi_cloud';
}

/**
 * Query Cloudflare's GraphQL API. The token comes from the environment only.
 *
 * @param string $error Set to a language key on failure.
 * @return array|null
 */
function bi_cloud_fetch(&$error)
{
	global $modSettings;

	$token = (string) getenv('BOT_INSIGHTS_CF_TOKEN');
	$zone = isset($modSettings['bi_zone']) ? (string) $modSettings['bi_zone'] : '';

	if ($token === '')
		return bi_fail($error, 'bi_cloud_err_token');
	if (!preg_match('/^[a-f0-9]{32}$/i', $zone))
		return bi_fail($error, 'bi_cloud_err_zone');
	if (!function_exists('curl_init'))
		return bi_fail($error, 'bi_cloud_err_curl');

	$query = 'query($zone: string, $from: Time, $to: Time) { viewer { zones(filter: {zoneTag: $zone}) { httpRequestsAdaptiveGroups(limit: 100, filter: {datetime_geq: $from, datetime_lt: $to}, orderBy: [count_DESC]) { count dimensions { clientRequestHTTPHost } } } } }';

	$ch = curl_init('https://api.cloudflare.com/client/v4/graphql');
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_TIMEOUT => 15,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_HTTPHEADER => array('Authorization: Bearer ' . $token, 'Content-Type: application/json'),
		CURLOPT_POSTFIELDS => json_encode(array(
			'query' => $query,
			'variables' => array('zone' => $zone, 'from' => gmdate('Y-m-d\TH:i:s\Z', time() - 86400), 'to' => gmdate('Y-m-d\TH:i:s\Z')),
		)),
	));
	$raw = curl_exec($ch);
	$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	unset($ch);

	if ($raw === false || $status === 0)
		return bi_fail($error, 'bi_cloud_err_connect');
	if ($status === 401 || $status === 403)
		return bi_fail($error, 'bi_cloud_err_auth');

	$data = json_decode((string) $raw, true);
	if ($status !== 200 || !empty($data['errors']) || !isset($data['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups']))
		return bi_fail($error, 'bi_cloud_err_api');

	$rows = array();
	foreach ($data['data']['viewer']['zones'][0]['httpRequestsAdaptiveGroups'] as $row)
		$rows[] = array(
			'host' => isset($row['dimensions']['clientRequestHTTPHost']) ? (string) $row['dimensions']['clientRequestHTTPHost'] : '',
			'count' => isset($row['count']) ? (int) $row['count'] : 0,
		);

	return $rows;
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
		$_SESSION['bi_saved'] = true;
		redirectexit('action=admin;area=botinsights;sa=settings');
	}

	$context['bi_saved'] = !empty($_SESSION['bi_saved']);
	$context['bi_skipped'] = $_SESSION['bi_skipped'] ?? array();
	unset($_SESSION['bi_saved'], $_SESSION['bi_skipped']);

	$limits = !empty($modSettings['bi_limits']) ? json_decode($modSettings['bi_limits'], true) : array();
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
		'limits' => is_array($limits) ? $limits : array(),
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

	$limits = array();
	if (!empty($_POST['bi_limits']) && is_array($_POST['bi_limits']))
		foreach ($_POST['bi_limits'] as $bot => $value)
			if (is_string($bot) && in_array($bot, $names, true) && (int) $value > 0)
				$limits[$bot] = min(10000, (int) $value);

	$paid = array();
	if (!empty($_POST['bi_paid_types']) && is_array($_POST['bi_paid_types']))
		foreach ($_POST['bi_paid_types'] as $type)
			if (is_string($type) && in_array($type, bi_types(), true))
				$paid[] = $type;

	$zone = isset($_POST['bi_zone']) ? trim((string) $_POST['bi_zone']) : '';
	if (!preg_match('/^[a-f0-9]{32}$/i', $zone))
		$zone = '';

	$currency = isset($_POST['bi_currency']) ? trim((string) $_POST['bi_currency']) : '£';
	$currency = $currency === '' ? '£' : mb_substr(strip_tags($currency), 0, 4);

	$retention = isset($_POST['bi_retention']) ? max(7, min(730, (int) $_POST['bi_retention'])) : 90;

	updateSettings(array(
		'bi_disabled' => empty($_POST['bi_disabled']) ? 0 : 1,
		// Impostors can only be told apart by the DNS check.
		'bi_verify' => empty($_POST['bi_verify']) && empty($_POST['bi_block_spoofed']) ? 0 : 1,
		'bi_limit_together' => empty($_POST['bi_limit_together']) ? 0 : 1,
		'bi_keep_totals' => max($retention, min(1830, (int) ($_POST['bi_keep_totals'] ?? 730))),
		'bi_block_spoofed' => empty($_POST['bi_block_spoofed']) ? 0 : 1,
		'bi_blocked' => implode(',', array_unique($blocked)),
		'bi_limits' => json_encode($limits),
		'bi_custom' => $custom,
		'bi_paid_types' => implode(',', $paid ?: array('training')),
		'bi_price' => isset($_POST['bi_price']) ? max(0, min(10, round((float) $_POST['bi_price'], 6))) : 0.001,
		'bi_percent' => isset($_POST['bi_percent']) ? max(0, min(100, round((float) $_POST['bi_percent'], 2))) : 0,
		'bi_currency' => $currency,
		'bi_retention' => $retention,
		'bi_zone' => $zone,
	));

	bi_prune();
	return array_slice($skipped, 0, 10);
}
