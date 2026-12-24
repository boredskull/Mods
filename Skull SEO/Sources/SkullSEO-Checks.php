<?php
/**
 * Skull SEO - do robots.txt, the sitemap, noindex and canonical addresses agree with each other?
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/SkullSEO.php');

/**
 * Where robots.txt is, and where it should be. Crawlers only ask for it at the root of the domain,
 * so a copy in the forum's own folder does nothing when that is somewhere else.
 *
 * @return array state: ok, misplaced, both, missing or unknown; file: the one crawlers get, or ''; url, root, forum
 */
function skseo_robots_place()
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

/** The robots.txt crawlers get, if this server can read it. */
function skseo_read_robots()
{
	$file = skseo_robots_place()['file'];
	return $file !== '' && @is_readable($file) ? (string) @file_get_contents($file, false, null, 0, 512000) : null;
}

/**
 * robots.txt taken apart: array(groups, sitemaps). Groups are crawler name => list of array(allow, pattern).
 */
function skseo_robots_parse($text)
{
	$groups = $agents = $sitemaps = array();
	$in_rules = false;
	foreach (preg_split('~\R~', (string) $text) as $line)
	{
		$line = trim(preg_replace('~#.*$~', '', $line));
		if (strpos($line, ':') === false)
			continue;
		list ($field, $value) = array_map('trim', explode(':', $line, 2));
		$field = strtolower(ltrim($field, "\xEF\xBB\xBF"));
		if ($field === 'user-agent')
		{
			if ($in_rules)
				$agents = array();
			$in_rules = false;
			$agents[] = strtolower($value);
			$groups += array(strtolower($value) => array());
		}
		elseif ($field === 'disallow' || $field === 'allow')
		{
			$in_rules = true;
			// An empty rule means no rule.
			if ($value !== '')
				foreach ($agents as $agent)
					$groups[$agent][] = array($field === 'allow', $value);
		}
		elseif ($field === 'sitemap')
			$sitemaps[] = $value;
	}
	return array($groups, $sitemaps);
}

/**
 * May this crawler fetch this address? The crawler's own group counts, or else the one for everybody.
 * The longest rule that fits wins, and "allow" wins a draw, which is how Google and Bing read it.
 */
function skseo_robots_allows($groups, $bot, $url)
{
	$rules = $groups[strtolower($bot)] ?? ($groups['*'] ?? array());
	$parts = parse_url($url);
	$path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
	$best = -1;
	$allowed = true;
	foreach ($rules as $rule)
	{
		$pattern = str_replace('\*', '.*', preg_quote($rule[1], '~'));
		if (substr($pattern, -2) === '\$')
			$pattern = substr($pattern, 0, -2) . '$';
		$length = strlen($rule[1]);
		if (($length > $best || ($length === $best && $rule[0])) && preg_match('~^' . $pattern . '~', $path))
		{
			$best = $length;
			$allowed = $rule[0];
		}
	}
	return $allowed;
}

/** What the sitemap lists: a fair sample, with every public board, the newest topics and the pages of other mods. */
function skseo_sample_urls()
{
	global $scripturl, $smcFunc;

	$urls = array($scripturl);
	$boards = skseo_public_boards();
	foreach (array_slice($boards, 0, 200, true) as $id => $board)
		$urls[] = skseo_url('board', $id, $board['name']);
	if ($boards)
	{
		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, m.subject
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE t.id_board IN ({array_int:boards}) AND t.approved = 1 AND t.id_redirect_topic = 0
			ORDER BY t.id_last_msg DESC
			LIMIT 100', array('boards' => array_keys($boards)));
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$urls[] = skseo_url('topic', $row['id_topic'], $row['subject']);
		$smcFunc['db_free_result']($request);
	}
	foreach (array_slice(skseo_more_urls(), 0, 100) as $item)
		$urls[] = $item['url'];
	return $urls;
}

/**
 * Everything that can be worked out from the settings and files alone.
 *
 * @return array List of array(status, text, help)
 */
function skseo_consistency()
{
	global $modSettings, $scripturl, $txt;

	$out = array();
	$say = function ($status, $key, $args = array(), $help = true) use (&$out, $txt) {
		$out[] = array($status, vsprintf($txt['skseo_con_' . $key], $args), $status !== 'ok' && $help && isset($txt['skseo_con_' . $key . '_help']) ? vsprintf($txt['skseo_con_' . $key . '_help'], $args) : '');
	};
	$code = function ($text) { return '<code>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</code>'; };

	$place = skseo_robots_place();
	$say($place['state'] === 'ok' ? 'ok' : ($place['state'] === 'misplaced' ? 'bad' : 'warn'), 'place_' . $place['state'], array($code($place['url']), $code($place['forum']), $code($place['root'])));

	$friendly = class_exists('BsfUrls', false) && (!empty($modSettings['bsf_topic']) || !empty($modSettings['bsf_board']));
	$robots = skseo_read_robots();
	if ($robots !== null)
	{
		list ($groups, $sitemaps) = skseo_robots_parse($robots);
		$engines = array('Googlebot' => 'Google', 'bingbot' => 'Bing');

		$shut = array();
		foreach ($engines as $bot => $name)
			if (!skseo_robots_allows($groups, $bot, $scripturl . '?action=sitemap'))
				$shut[] = $name;
		$shut ? $say('bad', 'sitemap_blocked', array(implode(', ', $shut))) : $say('ok', 'sitemap_open');

		$wrong = array();
		foreach ($sitemaps as $url)
			if (stripos($url, 'action=sitemap') !== false && $url !== $scripturl . '?action=sitemap')
				$wrong[] = $url;
		if ($wrong)
			$say('warn', 'sitemap_line', array($code($wrong[0]), $code($scripturl . '?action=sitemap')));

		$urls = skseo_sample_urls();
		$blocked = array();
		foreach ($urls as $url)
			foreach ($engines as $bot => $name)
				if (!skseo_robots_allows($groups, $bot, $url))
				{
					$blocked[] = $url;
					break;
				}
		$blocked ? $say('bad', 'listed_blocked', array(count($blocked), count($urls), $code($blocked[0]))) : $say('ok', 'listed_open', array(count($urls)));

		// A page has to be read for its noindex to be seen.
		$hidden = array();
		if (!empty(skseo_opt('skseo_noindex')))
			foreach (array_filter(explode(',', skseo_opt('skseo_noindex_actions'))) as $action)
				if (!skseo_robots_allows($groups, 'Googlebot', $scripturl . '?action=' . $action))
					$hidden[] = $action;
		$hidden ? $say('warn', 'noindex_hidden', array(implode(', ', array_slice($hidden, 0, 8)) . (count($hidden) > 8 ? '…' : ''))) : $say('ok', 'noindex_seen');

		if ($friendly && !skseo_robots_allows($groups, 'Googlebot', $scripturl . '?topic=1.0'))
			$say('warn', 'old_blocked');
	}

	// More than one thing deciding what addresses look like.
	$makers = array();
	if ($friendly)
		$makers[] = 'Friendly URLs';
	if (!empty($modSettings['pretty_enable_filters']))
		$makers[] = 'Pretty URLs';
	if (!empty($modSettings['queryless_urls']))
		$makers[] = $txt['skseo_con_queryless'];
	if (count($makers) > 1)
		$say('bad', 'two_makers', array(implode(' + ', $makers)));
	elseif ($makers === array('Pretty URLs'))
		$say('warn', 'pretty_alone');
	else
		$say('ok', 'one_maker', array($makers ? $makers[0] : 'SMF'));

	$off = array_filter(skseo_ecosystem_mods());
	foreach ($off as $key => $yes)
	{
		$action = array('skseo_eco_kb' => 'knowledgebase', 'skseo_eco_downloads' => 'boarddownloads', 'skseo_eco_qa' => 'questions')[$key];
		if (!empty(skseo_opt($key)) && !empty(skseo_opt('skseo_noindex')) && in_array($action, explode(',', skseo_opt('skseo_noindex_actions')), true))
			$say('warn', 'eco_noindex', array($code($action)));
	}
	return $out;
}

/** Get one of the forum's own pages the way a guest would. No redirects are followed: where they lead is part of the answer. */
function skseo_fetch($url)
{
	global $boardurl;

	$out = array('status' => 0, 'to' => '', 'canonical' => '', 'noindex' => false, 'body' => '', 'error' => '', 'ms' => 0);
	// Never anywhere but this forum.
	if (!function_exists('curl_init') || strpos($url, $boardurl) !== 0)
		return $out;
	$ch = curl_init($url);
	$head = array();
	curl_setopt_array($ch, array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_TIMEOUT => 8,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_ENCODING => '',
		CURLOPT_USERAGENT => 'Mozilla/5.0 (Skull SEO self-check)',
		CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$head) {
			if (strpos($line, ':'))
			{
				list ($name, $value) = explode(':', $line, 2);
				$head[strtolower(trim($name))] = trim($value);
			}
			return strlen($line);
		},
	));
	$out['body'] = (string) curl_exec($ch);
	$out['error'] = curl_error($ch);
	$out['status'] = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$out['ms'] = (int) round(curl_getinfo($ch, CURLINFO_TOTAL_TIME) * 1000);
	unset($ch);
	$out['to'] = html_entity_decode($head['location'] ?? '', ENT_QUOTES, 'UTF-8');
	if (preg_match('~<link\b[^>]*rel="canonical"[^>]*>~i', $out['body'], $m) && preg_match('~href="([^"]*)"~i', $m[0], $m))
		$out['canonical'] = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
	$out['noindex'] = stripos($head['x-robots-tag'] ?? '', 'noindex') !== false || (bool) preg_match('~<meta\b[^>]*name="robots"[^>]*content="[^"]*noindex~i', $out['body']);
	return $out;
}

/**
 * Visit a few of the forum's own pages and see what they tell search engines about themselves.
 *
 * @return array List of array(what, url, status, text, ms)
 */
function skseo_visit()
{
	global $scripturl, $smcFunc, $modSettings, $txt;

	$boards = skseo_public_boards();
	$per_topic = max(1, (int) ($modSettings['defaultMaxMessages'] ?? 15));
	$per_board = max(1, (int) ($modSettings['defaultMaxTopics'] ?? 20));
	$plain = function ($kind, $id, $start) use ($scripturl) { return $scripturl . '?' . $kind . '=' . (int) $id . '.' . $start; };

	$cases = array(array('front', $scripturl, $scripturl));
	if ($boards)
	{
		// The busiest board and the newest long topic, so that there are later pages to look at.
		$request = $smcFunc['db_query']('', '
			SELECT id_board, name, num_topics
			FROM {db_prefix}boards
			WHERE id_board IN ({array_int:boards})
			ORDER BY num_topics DESC
			LIMIT 1', array('boards' => array_keys($boards)));
		$board = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, t.id_last_msg, t.num_replies, m.subject
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE t.id_board IN ({array_int:boards}) AND t.approved = 1 AND t.id_redirect_topic = 0
			ORDER BY CASE WHEN t.num_replies >= {int:per} THEN 0 ELSE 1 END, t.id_last_msg DESC
			LIMIT 1', array('boards' => array_keys($boards), 'per' => $per_topic));
		$topic = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		$url = skseo_url('board', $board['id_board'], $board['name']);
		$cases[] = array('board', $url, $url);
		if ($board['num_topics'] > $per_board)
			$cases[] = array('board_2', $url = skseo_url('board', $board['id_board'], $board['name'], $per_board), $url);
		if ($topic)
		{
			$first = skseo_url('topic', $topic['id_topic'], $topic['subject']);
			$cases[] = array('topic', $first, $first);
			if ($topic['num_replies'] >= $per_topic)
				$cases[] = array('topic_2', $url = skseo_url('topic', $topic['id_topic'], $topic['subject'], $per_topic), $url);
			$cases[] = array('post', $plain('topic', $topic['id_topic'], 'msg' . $topic['id_last_msg']), '');
			// Other ways to write the same address should lead to the one above.
			if ($first !== $plain('topic', $topic['id_topic'], 0))
				$cases[] = array('old', $plain('topic', $topic['id_topic'], 0), $first);
		}
	}
	$cases[] = array('sitemap', $scripturl . '?action=sitemap', '');

	$out = array();
	foreach ($cases as list ($what, $url, $want))
	{
		$page = skseo_fetch($url);
		$status = 'bad';
		$args = array();
		$moved = in_array($page['status'], array(301, 302, 303, 307, 308), true);
		if (!$page['status'])
		{
			$key = 'none';
			$args = array($page['error'] !== '' ? $page['error'] : '-');
		}
		elseif ($what === 'old' && $moved)
		{
			$status = $page['to'] !== $want ? 'bad' : ($page['status'] === 301 || $page['status'] === 308 ? 'ok' : 'warn');
			$key = $page['to'] !== $want ? 'moved_wrong' : ($status === 'ok' ? 'moved' : 'moved_soft');
			$args = array($page['to'] !== $want ? $page['to'] : $page['status']);
		}
		elseif ($moved)
		{
			// A link to one post may well lead to a page of the topic. Anything the sitemap lists shouldn't lead anywhere.
			$status = $what === 'post' ? 'ok' : 'bad';
			$key = $what === 'post' ? 'post_moved' : 'listed_moved';
			$args = array($page['to']);
		}
		elseif ($page['status'] !== 200)
		{
			$key = 'status';
			$args = array($page['status']);
		}
		elseif ($what === 'sitemap')
		{
			$status = strpos($page['body'], '<sitemapindex') !== false ? 'ok' : 'bad';
			$key = $status === 'ok' ? 'sitemap_ok' : 'sitemap_wrong';
		}
		elseif ($what === 'post')
		{
			// Fine if it's kept out, or says which page it belongs to.
			$status = $page['noindex'] || ($page['canonical'] !== '' && strpos($page['canonical'], 'msg') === false) ? 'ok' : 'warn';
			$key = $page['noindex'] ? 'post_noindex' : ($status === 'ok' ? 'post_canonical' : 'post_loose');
			$args = array($page['canonical']);
		}
		elseif ($page['noindex'])
			$key = 'noindex';
		elseif ($page['canonical'] === '')
		{
			$status = 'warn';
			$key = 'no_canonical';
		}
		elseif ($page['canonical'] !== $want)
		{
			$status = $what === 'old' ? 'warn' : 'bad';
			$key = substr($what, -2) === '_2' ? 'canonical_page' : 'canonical_other';
			$args = array($page['canonical']);
		}
		else
		{
			$status = $what === 'old' ? 'warn' : 'ok';
			$key = $what === 'old' ? 'same' : 'canonical_ok';
		}
		$out[] = array($what, $url, $status, vsprintf($txt['skseo_vis_' . $key], array_map(function ($a) { return htmlspecialchars($a, ENT_QUOTES, 'UTF-8'); }, $args)), $page['ms']);
		// If the server can't reach itself there's no point in waiting for all of them.
		if (!$page['status'])
			break;
	}
	return $out;
}

/** Bot Insights, if it's a version with everything needed here. */
function skseo_bot_insights()
{
	return defined('BI_VERSION') && version_compare(BI_VERSION, '1.3.0', '>=');
}

/** Search engines that are told by IndexNow, by the names of their crawlers. */
const SKSEO_INDEXNOW_BOTS = array('bingbot', 'YandexBot', 'SeznamBot', 'Yeti');

/**
 * What search crawlers did in the last $days days, with Bot Insights.
 *
 * @return array days: day => array(all, told, sent); results: see bi_results(); held: warnings
 */
function skseo_crawl_report($days = 14)
{
	global $modSettings, $txt;

	bi_load('Track');
	bi_load('Admin');
	bi_tally();
	$from = (int) gmdate('Ymd', time() - ($days - 1) * 86400);
	$week = (int) gmdate('Ymd', time() - 6 * 86400);
	$sent = json_decode($modSettings['skseo_indexnow_days'] ?? '{}', true) ?: array();
	$out = array('days' => array(), 'by_bot' => array());
	for ($i = $days - 1; $i >= 0; $i--)
	{
		$day = gmdate('Ymd', time() - $i * 86400);
		$out['days'][(int) $day] = array('all' => 0, 'told' => 0, 'sent' => (int) ($sent[$day] ?? 0));
	}
	$rows = $limited = array();
	foreach (bi_admin_days($from) as $row)
	{
		if (!in_array(bi_type($row['bot']), array('search', 'ai_search'), true))
			continue;
		$rows[] = $row;
		if (isset($out['days'][(int) $row['day']]))
		{
			$out['days'][(int) $row['day']]['all'] += (int) $row['hits'];
			if (in_array($row['bot'], SKSEO_INDEXNOW_BOTS, true))
				$out['days'][(int) $row['day']]['told'] += (int) $row['hits'];
		}
		$out['by_bot'][$row['bot']][] = $row;
		if ((int) $row['day'] >= $week)
			$limited[$row['bot']] = ($limited[$row['bot']] ?? 0) + (int) $row['limited'];
	}
	$out['results'] = bi_results($rows);
	foreach ($out['by_bot'] as $bot => $list)
		$out['by_bot'][$bot] = array('hits' => array_sum(array_column($list, 'hits')), 'results' => bi_results($list));
	uasort($out['by_bot'], function ($a, $b) { return $b['hits'] - $a['hits']; });

	// Blocking and limits are set in Bot Insights. Here is what they do to the ones that bring people in.
	$out['held'] = array();
	if (empty($modSettings['bi_disabled']))
		foreach (bi_bots() as $bot => $info)
		{
			if (!in_array($info[0], array('search', 'ai_search'), true))
				continue;
			$name = htmlspecialchars($bot, ENT_QUOTES, 'UTF-8');
			list ($limit) = bi_limit_for($bot, 'browse');
			if (in_array($bot, bi_list('bi_blocked'), true))
			{
				// Keeping AI search out is a fair choice. Google and Bing are another matter.
				if ($info[0] === 'search')
					$out['held'][$bot] = array(in_array($bot, array('Googlebot', 'bingbot'), true) ? 'bad' : 'warn', sprintf($txt['skseo_held_blocked'], $name));
			}
			elseif (!empty($limited[$bot]))
				$out['held'][$bot] = array('warn', sprintf($txt['skseo_held_limited'], $name, comma_format($limited[$bot])));
			elseif ($info[0] === 'search' && $limit > 0 && $limit < 10)
				$out['held'][$bot] = array('warn', sprintf($txt['skseo_held_tight'], $name, $limit));
		}
	return $out;
}
