<?php
/**
 * Spiders Pro - admin pages (Admin > Forum > Spiders Pro)
 *
 * @package SpidersPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/SpidersPro-Share.php');

/** Ordinary visitors. Text that is in one of these would turn real people into spiders. */
const SPIDERSPRO_BROWSERS = array(
	'mozilla/5.0 (windows nt 10.0; win64; x64) applewebkit/537.36 (khtml, like gecko) chrome/143.0.0.0 safari/537.36 edg/143.0.0.0 opr/115.0.0.0 vivaldi/7.0 brave',
	'mozilla/5.0 (macintosh; intel mac os x 10_15_7) applewebkit/605.1.15 (khtml, like gecko) version/18.1 safari/605.1.15 duckduckgo/7',
	'mozilla/5.0 (x11; linux x86_64; ubuntu; cros; rv:133.0) gecko/20100101 firefox/133.0 thunderbird/128.5.0',
	'mozilla/5.0 (iphone; ipad; cpu iphone os 18_1 like mac os x) applewebkit/605.1.15 (khtml, like gecko) version/18.1 mobile/15e148 safari/604.1 crios/131 fxios/133 gsa/343.0 edgios/131',
	'mozilla/5.0 (linux; u; android 14; pixel 8 build/ap2a; tablet; wv) applewebkit/537.36 (khtml, like gecko) version/4.0 chrome/131.0 mobile safari/537.36 edga/131.0 yabrowser/24.10.0 yowser/2.5',
	'mozilla/5.0 (linux; android 14; sm-s918b; cubot; huawei; xiaomi; redmi; oneplus; nokia; motorola) applewebkit/537.36 samsungbrowser/26.0 ucbrowser/13.0 miuibrowser/14.0 huaweibrowser/14.0 silk/131.3.1 like chrome',
	'mozilla/5.0 [fb_iab/fb4a;fbav/490.0.0.39.71;] instagram 357.0.0.25.101 [linkedinapp]/9.30 line/14.19.0 snapchat/13.20.0.40 pinterest/android telegram-android/11.4.2 discord/1.0.9175 electron/32.2.7 slack/4.41.105 twitter for iphone/10.70 reddit/version 2024.48.0 mastodon whatsapp tiktok musical_ly bytedancewebview trill_ micromessenger',
	'mozilla/5.0 (compatible; msie 10.0; windows nt 6.1; wow64; trident/7.0; .net clr 3.5; .net4.0e; rv:11.0) like gecko opera/9.80 presto/2.12 playstation nintendo smart-tv tizen webos',
);

/** Entry point. */
function spiderspro_admin()
{
	global $context, $txt, $scripturl, $modSettings, $sourcedir;

	isAllowedTo('admin_forum');
	loadLanguage('SpidersPro+SpidersProInfo');
	loadTemplate('SpidersPro');
	loadCSSFile('spiders-pro.css', array('default_theme' => true, 'minimize' => true), 'spiderspro');

	$actions = array('overview', 'spiders', 'engines', 'cleanup', 'settings');
	$sa = in_array($_REQUEST['sa'] ?? '', $actions, true) ? $_REQUEST['sa'] : 'overview';
	$context['page_title'] = $txt['spiderspro'];
	$context['sub_action'] = $sa;
	$context['spiderspro_url'] = $scripturl . '?action=admin;area=spiderspro';
	$tabs = array();
	foreach ($actions as $action)
		$tabs[$action] = array('description' => $txt['spiderspro_desc_' . $action]);
	$context[$context['admin_menu_name']]['tab_data'] = array('title' => $txt['spiderspro'], 'description' => $txt['spiderspro_desc_overview'], 'tabs' => $tabs);

	// SMF adds its visits up now and then. Like its own pages, do it no more than once a minute.
	if (!empty($modSettings['spider_mode']) && (!isset($_SESSION['spider_stat']) || $_SESSION['spider_stat'] < time() - 60))
	{
		require_once($sourcedir . '/ManageSearchEngines.php');
		consolidateSpiderStats();
		$_SESSION['spider_stat'] = time();
	}

	$context['spiderspro_done'] = $_SESSION['spiderspro_done'] ?? null;
	unset($_SESSION['spiderspro_done']);
	$context['spiderspro_off'] = empty($modSettings['spider_mode']);
	$context['sub_template'] = 'spiderspro_' . $sa;
	call_user_func('spiderspro_admin_' . $sa);
}

/** Go back to a page with a message. */
function spiderspro_done($sa, $text, $good = true, $extra = '')
{
	$_SESSION['spiderspro_done'] = array($text, $good);
	redirectexit('action=admin;area=spiderspro;sa=' . $sa . $extra);
}

/**
 * All spiders in SMF's list, with their visits in the last 30 days and ever.
 *
 * @return array number => array(id, name, agent, type, month, hits, last)
 */
function spiderspro_all()
{
	global $smcFunc;
	static $all = null;

	if ($all !== null)
		return $all;
	$request = $smcFunc['db_query']('', '
		SELECT s.id_spider, s.spider_name, s.user_agent, s.spiderspro_type, COALESCE(SUM(st.page_hits), 0) AS hits, COALESCE(MAX(st.last_seen), 0) AS last_seen,
			COALESCE(SUM(CASE WHEN st.stat_date >= {date:month} THEN st.page_hits ELSE 0 END), 0) AS month_hits
		FROM {db_prefix}spiders AS s
			LEFT JOIN {db_prefix}log_spider_stats AS st ON (st.id_spider = s.id_spider)
		GROUP BY s.id_spider, s.spider_name, s.user_agent, s.spiderspro_type
		ORDER BY s.spider_name',
		array('month' => smf_strftime('%Y-%m-%d', time() - 29 * 86400))
	);
	$all = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$all[(int) $row['id_spider']] = array('id' => (int) $row['id_spider'], 'name' => $row['spider_name'], 'agent' => trim($row['user_agent']), 'type' => $row['spiderspro_type'] ?: 'other',
			'month' => (int) $row['month_hits'], 'hits' => (int) $row['hits'], 'last' => (int) $row['last_seen']);
	$smcFunc['db_free_result']($request);
	return $all;
}

/** Remove spiders, along with what SMF kept about them. */
function spiderspro_remove(array $ids)
{
	global $smcFunc;

	if (!$ids)
		return;
	foreach (array('spiders', 'log_spider_hits', 'log_spider_stats') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_spider IN ({array_int:ids})',
			array('ids' => $ids)
		);
	spiderspro_changed();
}

/** Add spiders: a list of array(name, text, category). */
function spiderspro_add(array $rows)
{
	global $smcFunc;

	if (!$rows)
		return;
	foreach ($rows as $i => $row)
		$rows[$i] = array($row[0], $row[1], '', $row[2]);
	$smcFunc['db_insert']('insert',
		'{db_prefix}spiders',
		array('spider_name' => 'string-255', 'user_agent' => 'string-255', 'ip_info' => 'string-255', 'spiderspro_type' => 'string-12'),
		$rows,
		array('id_spider')
	);
	spiderspro_changed();
}

/**
 * Why this text can't be used to recognise a spider.
 *
 * @return string Which message, or '' if it's fine.
 */
function spiderspro_problem($token)
{
	$token = strtolower($token);
	if (strlen($token) < 4 || !preg_match('~[a-z]{2}~', $token) || in_array($token, array('compatible', 'robot', 'http', 'https', 'http://', 'https://', 'like gecko'), true))
		return 'short';
	foreach (SPIDERSPRO_BROWSERS as $browser)
		if (strpos($browser, $token) !== false)
			return 'browser';
	foreach (spiderspro_all() as $spider)
		if (strtolower($spider['agent']) === $token)
			return 'have';
	return '';
}

/** A first guess at what a new bot is for. */
function spiderspro_guess($agent)
{
	foreach (array('ai' => '\bai\b|-ai\b|ai-|\bgpt|gpt\b|\bllm', 'seo' => 'seo|backlink|marketing', 'feeds' => 'feed|rss|podcast', 'monitor' => 'monitor|uptime|status|ping\b', 'archive' => 'archiv', 'validators' => 'validat|link[ -]?check',
		'scanners' => 'scan|security|survey', 'social' => 'preview|activitypub|fediverse', 'search' => 'search', 'tools' => 'python|curl|wget|java/|http-?client|okhttp|perl|ruby|php/|headless|scrap') as $type => $words)
		if (preg_match('~' . $words . '~i', $agent))
			return $type;
	return 'other';
}

/** Figures, and the bots that were caught. */
function spiderspro_admin_overview()
{
	global $context, $smcFunc, $txt;

	if (isset($_POST['token']) && is_string($_POST['token']))
		spiderspro_unknown_act($_POST['token']);

	$request = $smcFunc['db_query']('', '
		SELECT token, name, user_agent, hits, first_seen, last_seen, ignored
		FROM {db_prefix}spiderspro_unknown
		ORDER BY hits DESC, last_seen DESC',
		array()
	);
	$new = $ignored = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$row['type'] = spiderspro_guess($row['user_agent']);
		if ($row['ignored'])
			$ignored[] = $row;
		else
			$new[] = $row;
	}
	$smcFunc['db_free_result']($request);

	$types = array_fill_keys(spiderspro_types(), 0);
	$active = 0;
	$all = spiderspro_all();
	foreach ($all as $spider)
	{
		$types[isset($types[$spider['type']]) ? $spider['type'] : 'other'] += $spider['month'];
		$active += $spider['month'] > 0 ? 1 : 0;
	}
	arsort($types);
	$context['spiderspro'] = array('new' => array_slice($new, 0, 50), 'more' => max(0, count($new) - 50), 'ignored' => $ignored, 'types' => array_filter($types), 'visits' => array_sum($types), 'spiders' => count($all), 'active' => $active, 'waiting' => count($new));
}

/** Add, ignore or forget a new bot. */
function spiderspro_unknown_act($token)
{
	global $smcFunc, $txt;

	checkSession();
	$request = $smcFunc['db_query']('', '
		SELECT token, name, user_agent
		FROM {db_prefix}spiderspro_unknown
		WHERE token = {string:token}',
		array('token' => $token)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if (!$row)
		spiderspro_done('overview', $txt['spiderspro_not_found'], false);
	$shown = '<strong>' . spiderspro_e($row['name']) . '</strong>';

	if (isset($_POST['ignore']) || isset($_POST['unignore']))
	{
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}spiderspro_unknown
			SET ignored = {int:ignored}
			WHERE token = {string:token}',
			array('ignored' => isset($_POST['ignore']) ? 1 : 0, 'token' => $token)
		);
		spiderspro_done('overview', sprintf($txt[isset($_POST['ignore']) ? 'spiderspro_ignored' : 'spiderspro_unignored'], $shown));
	}

	// SMF shows spider names as they are, so only plain characters go in.
	$name = trim(substr(preg_replace('~[^\p{L}\p{N} ._()/!+:-]+~u', '', is_string($_POST['name'] ?? '') ? $_POST['name'] : ''), 0, 100));
	$text = trim(substr(preg_replace('~[^\x20-\x7e]+~', '', is_string($_POST['match'] ?? '') ? un_htmlspecialchars($_POST['match']) : ''), 0, 255));
	$type = in_array($_POST['type'] ?? '', spiderspro_types(), true) ? $_POST['type'] : 'other';
	if ($name === '')
		$name = trim(preg_replace('~[^A-Za-z0-9 ._()/!+:-]+~', '', $row['name']));
	$problem = stripos($row['user_agent'], $text) === false ? 'match' : spiderspro_problem($text);
	if ($problem !== '')
		spiderspro_done('overview', sprintf($txt['spiderspro_no_' . $problem], '<strong>' . spiderspro_e($text) . '</strong>'), false);

	spiderspro_add(array(array($name, $text, $type)));
	// Whatever else it covers is known now as well.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}spiderspro_unknown
		WHERE POSITION({string:text} IN LOWER(user_agent)) > 0',
		array('text' => strtolower($text))
	);
	spiderspro_done('overview', sprintf($txt['spiderspro_added'], '<strong>' . spiderspro_e($name) . '</strong>', $txt['spiderspro_type_' . $type]));
}

/** The list by category, with what each spider is, and whole categories to add or remove. */
function spiderspro_admin_spiders()
{
	global $context, $txt, $modSettings;

	$catalog = spiderspro_catalog();
	$all = spiderspro_all();
	$have = array();
	foreach ($all as $spider)
		$have[strtolower($spider['agent'])] = $spider;

	if (isset($_POST['add']) || isset($_POST['remove']))
	{
		checkSession();
		$types = array_values(array_intersect(spiderspro_types(), is_array($_POST['types'] ?? '') ? $_POST['types'] : array()));
		if (!$types)
			spiderspro_done('spiders', $txt['spiderspro_none_ticked'], false);
		$off = array_filter(explode(',', $modSettings['spiderspro_off'] ?? ''));
		if (isset($_POST['add']))
		{
			$rows = array();
			foreach ($catalog as $key => $item)
				if ($item['group'] && in_array($item['type'], $types, true) && !isset($have[$key]))
					$rows[] = array($item['name'], $item['token'], $item['type']);
			spiderspro_add($rows);
			updateSettings(array('spiderspro_off' => implode(',', array_diff($off, $types))));
			spiderspro_done('spiders', sprintf($txt['spiderspro_added_n'], comma_format(count($rows))));
		}
		$ids = array();
		$kept = 0;
		foreach ($have as $key => $spider)
			if (isset($catalog[$key]) && $catalog[$key]['ours'] && in_array($catalog[$key]['type'], $types, true))
			{
				if ($spider['hits'] && empty($_POST['with_visits']))
					$kept++;
				else
					$ids[] = $spider['id'];
			}
		spiderspro_remove($ids);
		// Later versions won't bring these categories back.
		updateSettings(array('spiderspro_off' => implode(',', array_unique(array_merge($off, $types)))));
		spiderspro_done('spiders', sprintf($txt['spiderspro_removed_n'], comma_format(count($ids))) . ($kept ? ' ' . sprintf($txt['spiderspro_kept_n'], comma_format($kept)) : ''));
	}

	// Categories can be added on SMF's page too, where they aren't known.
	spiderspro_sync();

	$types = array();
	foreach (spiderspro_types() as $type)
		$types[$type] = array('total' => 0, 'have' => 0, 'month' => 0, 'shown' => 0);
	foreach ($catalog as $key => $item)
		if ($item['group'])
		{
			$types[$item['type']]['total']++;
			$types[$item['type']]['have'] += isset($have[$key]) ? 1 : 0;
		}
	foreach ($all as $spider)
	{
		$types[$spider['type']]['month'] += $spider['month'];
		$types[$spider['type']]['shown']++;
	}

	$type = in_array($_GET['type'] ?? '', spiderspro_types(), true) ? $_GET['type'] : 'search';
	$rows = array();
	foreach ($all as $spider)
		if ($spider['type'] === $type)
		{
			$item = $catalog[strtolower($spider['agent'])] ?? array('operator' => '', 'url' => '');
			$rows[] = $spider + array('operator' => $item['operator'], 'url' => $item['url'], 'info' => $txt['spiderspro_info'][strtolower($spider['agent'])] ?? $txt['spiderspro_gone'][strtolower($spider['agent'])] ?? '', 'bi' => spiderspro_bi_known($spider['agent']));
		}
	usort($rows, function ($a, $b) { return $b['month'] - $a['month'] ?: strcasecmp($a['name'], $b['name']); });
	$context['spiderspro'] = array('types' => $types, 'type' => $type, 'rows' => $rows);
}

/** What Bot Insights calls this spider, if it has seen it, or ''. */
function spiderspro_bi_known($agent)
{
	static $seen = null;

	if (!spiderspro_has_bi())
		return '';
	if ($seen === null)
	{
		bi_load('Track');
		bi_load('Admin');
		$seen = array();
		foreach (bi_admin_days((int) gmdate('Ymd', time() - 29 * 86400)) as $row)
			$seen[strtolower($row['bot'])] = $row['bot'];
	}
	return $seen[strtolower(spiderspro_bi_name(rtrim($agent, '/ ')))] ?? '';
}

/** Which search engines and AI search tools have been here, and whether anything is in their way. */
function spiderspro_admin_engines()
{
	global $context, $scripturl, $modSettings;

	$bi = spiderspro_has_bi();
	$seo = spiderspro_has_seo();
	$engines = array(
		'search' => array('googlebot' => 'Google', 'bingbot' => 'Bing', 'DuckDuckBot' => 'DuckDuckGo', 'Applebot' => 'Apple', 'Slurp' => 'Yahoo!', 'YandexBot' => 'Yandex', 'Baiduspider' => 'Baidu', 'SeznamBot' => 'Seznam', 'Yeti' => 'Naver', 'PetalBot' => 'Petal Search', 'Qwantbot' => 'Qwant', 'MojeekBot' => 'Mojeek', 'coccocbot' => 'Coc Coc'),
		'ai' => array('OAI-SearchBot' => 'ChatGPT', 'PerplexityBot' => 'Perplexity', 'Claude-SearchBot' => 'Claude', 'DuckAssistBot' => 'DuckAssist', 'Amazonbot' => 'Amazon'),
	);

	// By SMF's own counting, with "yandex" standing in for YandexBot where that is the one that caught it.
	$visits = array();
	foreach (spiderspro_all() as $spider)
		$visits[rtrim(strtolower($spider['agent']), '/')] = array($spider['month'], $spider['last']);

	$counted = $blocked = array();
	if ($bi)
	{
		bi_load('Track');
		bi_load('Admin');
		bi_tally();
		foreach (bi_admin_days((int) gmdate('Ymd', time() - 29 * 86400)) as $row)
		{
			$key = strtolower($row['bot']);
			$counted[$key] = array('hits' => ($counted[$key]['hits'] ?? 0) + $row['hits'], 'day' => max($counted[$key]['day'] ?? 0, (int) $row['day']), 'verified' => ($counted[$key]['verified'] ?? 0) + $row['verified'], 'bot' => $row['bot']);
		}
		$blocked = empty($modSettings['bi_disabled']) ? array_map('strtolower', bi_list('bi_blocked')) : array();
	}
	$groups = null;
	$told = array();
	if ($seo)
	{
		skseo_load('Checks');
		// Without a robots.txt, or with one where crawlers never look, everything is open.
		$robots = in_array(skseo_robots_place()['state'], array('missing', 'misplaced'), true) ? '' : skseo_read_robots();
		if ($robots !== null)
			list ($groups) = skseo_robots_parse($robots);
		if (!empty(skseo_opt('skseo_indexnow')))
			$told = array_map('strtolower', SKSEO_INDEXNOW_BOTS);
	}

	$rows = array();
	foreach ($engines as $type => $list)
		foreach ($list as $token => $name)
		{
			$key = strtolower($token);
			$row = array('name' => $name, 'token' => $token, 'type' => $type, 'hits' => $visits[$key][0] ?? 0, 'last' => $visits[$key][1] ?? 0, 'day' => 0, 'verified' => 0, 'bot' => '');
			// Bot Insights sees every request. SMF misses some, depending on its tracking level. So the larger one is nearer the truth.
			if (isset($counted[$key]))
			{
				$row['hits'] = max($row['hits'], $counted[$key]['hits']);
				$row['day'] = $counted[$key]['day'];
				$row['verified'] = $counted[$key]['verified'];
				$row['bot'] = $counted[$key]['bot'];
			}
			$row['blocked'] = in_array($key, $blocked, true);
			$row['robots'] = $groups === null ? null : skseo_robots_allows($groups, $token, $scripturl);
			$row['told'] = $seo ? in_array($key, $told, true) : null;
			$rows[$type][] = $row;
		}
	foreach ($rows as $type => $list)
		usort($rows[$type], function ($a, $b) { return $b['hits'] - $a['hits']; });
	$context['spiderspro'] = array('rows' => $rows, 'bi' => $bi, 'seo' => $seo, 'robots' => $groups !== null, 'sitemap' => $seo && !empty(skseo_opt('skseo_sitemap')));
}

/** Spiders that no longer exist. */
function spiderspro_admin_cleanup()
{
	global $context, $txt;

	$gone = array_flip(spiderspro_gone());
	$rows = array();
	foreach (spiderspro_all() as $spider)
		if (isset($gone[strtolower($spider['agent'])]))
			$rows[$spider['id']] = $spider + array('why' => $txt['spiderspro_gone'][strtolower($spider['agent'])] ?? '');

	if (isset($_POST['clean']))
	{
		checkSession();
		$ids = array_values(array_intersect(array_keys($rows), array_map('intval', is_array($_POST['ids'] ?? '') ? $_POST['ids'] : array())));
		if (!$ids)
			spiderspro_done('cleanup', $txt['spiderspro_none_ticked'], false);
		spiderspro_remove($ids);
		spiderspro_done('cleanup', sprintf($txt['spiderspro_removed_n'], comma_format(count($ids))));
	}
	usort($rows, function ($a, $b) { return $b['hits'] - $a['hits'] ?: strcasecmp($a['name'], $b['name']); });
	$context['spiderspro'] = array('rows' => $rows);
}

/** Settings. */
function spiderspro_admin_settings()
{
	global $context, $txt;

	loadLanguage('ManageSettings');
	if (isset($_POST['save']))
	{
		checkSession();
		$new = array('spiderspro_keep' => max(7, min(365, (int) ($_POST['spiderspro_keep'] ?? 60))));
		foreach (array('spiderspro_catch', 'spiderspro_labels', 'spiderspro_share') as $key)
			$new[$key] = empty($_POST[$key]) ? 0 : 1;
		updateSettings($new);
		spiderspro_done('settings', $txt['spiderspro_saved']);
	}
	$context['spiderspro'] = array('bi' => spiderspro_has_bi(), 'seo' => spiderspro_has_seo(), 'strict' => spiderspro_has_bi() && spiderspro_bi_strict());
}

/** For HTML. */
function spiderspro_e($text)
{
	return htmlspecialchars((string) $text, ENT_QUOTES, 'UTF-8');
}
