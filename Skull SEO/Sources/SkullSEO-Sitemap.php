<?php
/**
 * Skull SEO - XML sitemaps
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

// Scheduled tasks and other background jobs don't load this first.
require_once(__DIR__ . '/SkullSEO.php');

/**
 * action=sitemap: a list of sitemaps, then boards, topics, the latest changes and anything other mods add.
 * Each is kept as a file in SMF's cache folder for an hour (the latest changes for ten minutes), whether or not SMF's cache is on.
 * With $ready, only answer if that file is there.
 */
function skseo_sitemap($ready = false)
{
	global $cachedir;

	$sa = isset($_GET['sa']) && is_string($_GET['sa']) && in_array($_GET['sa'], array('boards', 'topics', 'latest', 'more'), true) ? $_GET['sa'] : 'index';
	$page = $sa === 'topics' && isset($_GET['p']) ? min(100000, max(0, (int) $_GET['p'])) : 0;
	if (empty(skseo_opt('skseo_sitemap')))
	{
		if ($ready)
			return;
		skseo_send('text/plain', 'Not found', 404);
	}

	$file = $cachedir . '/skseo_' . $sa . $page . '_' . skseo_sitemap_scope() . '.map';
	$age = $sa === 'latest' ? 600 : 3600;
	if (skseo_sitemap_fresh($file, $age))
		skseo_sitemap_serve($file);

	// One request makes the new one. The others get the last one, or wait if there isn't any.
	$lock = @fopen($cachedir . '/skseo_' . $sa . $page . '.lock', 'c');
	$mine = $lock && flock($lock, LOCK_EX | LOCK_NB);
	if ($lock && !$mine)
	{
		if (is_file($file))
			skseo_sitemap_serve($file);
		if ($ready)
			return;
		for ($i = 0; $i < 100 && !$mine; $i++)
		{
			usleep(100000);
			$mine = flock($lock, LOCK_EX | LOCK_NB);
		}
		if (!$mine)
		{
			header('Retry-After: 60');
			skseo_send('text/plain', 'Busy', 503);
		}
	}
	// Somebody may have finished it in the meantime.
	if (skseo_sitemap_fresh($file, $age))
		skseo_sitemap_serve($file);
	if ($ready)
	{
		if ($lock)
			fclose($lock);
		return;
	}

	$started = time();
	$makers = array('index' => 'skseo_sitemap_index', 'boards' => 'skseo_sitemap_boards', 'latest' => 'skseo_sitemap_latest', 'more' => 'skseo_sitemap_more');
	$xml = $sa === 'topics' ? skseo_sitemap_topics($page) : $makers[$sa]();
	if ($xml === null)
		skseo_send('text/plain', 'Not found', 404);
	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $xml;

	// If it reads the same as last time, it hasn't changed since then either.
	$tag = substr(md5($xml), 0, 20);
	$old = skseo_sitemap_read($file);
	$gz = function_exists('gzencode') && function_exists('gzdecode');
	$info = array('tag' => $tag, 'since' => $old && $old[0]['tag'] === $tag ? $old[0]['since'] : $started, 'gz' => $gz);
	$text = json_encode($info) . "\n" . ($gz ? gzencode($xml, 6) : $xml);
	// Written beside it first, so nobody is ever sent half a file. If topics were taken away while this was being made, it isn't kept.
	$part = $file . '.' . bin2hex(random_bytes(4));
	clearstatcache();
	if ((int) @filemtime($cachedir . '/skseo_forgotten') < $started && @file_put_contents($part, $text) === strlen($text) && @rename($part, $file))
	{
		// The ones for who could see what before are no use to anybody.
		foreach (glob($cachedir . '/skseo_' . $sa . $page . '_*.map') ?: array() as $other)
			if ($other !== $file)
				@unlink($other);
	}
	else
		@unlink($part);
	if ($lock)
		fclose($lock);
	skseo_sitemap_answer($info, $gz ? null : $xml, $gz ? substr($text, strpos($text, "\n") + 1) : null);
}

/**
 * What guests can see, in short. It's part of the name of every file, so the moment a board's permissions change, a board is
 * added or removed, or a topic is moved somewhere private, the old files stop being used, whichever page or mod did it.
 */
function skseo_sitemap_scope()
{
	global $smcFunc, $modSettings, $scripturl;

	$public = skseo_public_boards();
	$request = $smcFunc['db_query']('', '
		SELECT SUM(num_topics)
		FROM {db_prefix}boards' . ($public ? '
		WHERE id_board NOT IN ({array_int:public})' : ''),
		array('public' => array_keys($public)));
	list ($hidden) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$parts = array($public, (int) $hidden, $scripturl, $modSettings['queryless_urls'] ?? 0, $modSettings['skseo_changed'] ?? 0, $modSettings['pretty_enable_filters'] ?? 0, SKSEO_VERSION);
	foreach ($modSettings as $key => $value)
		if (strpos($key, 'bsf_') === 0)
			$parts[] = $key . '=' . $value;
	return substr(md5(json_encode($parts)), 0, 12);
}

function skseo_sitemap_fresh($file, $age)
{
	clearstatcache();
	return is_file($file) && filemtime($file) > time() - $age;
}

/** A kept file: array(info, contents), or null. */
function skseo_sitemap_read($file)
{
	$text = is_file($file) ? (string) @file_get_contents($file) : '';
	$end = strpos($text, "\n");
	$info = $end ? json_decode(substr($text, 0, $end), true) : null;
	return isset($info['tag'], $info['since'], $info['gz']) ? array($info, substr($text, $end + 1)) : null;
}

function skseo_sitemap_serve($file)
{
	if ($kept = skseo_sitemap_read($file))
		skseo_sitemap_answer($kept[0], $kept[0]['gz'] ? null : $kept[1], $kept[0]['gz'] ? $kept[1] : null);
}

/** Send a sitemap, or say that it hasn't changed. Compressed for those who can read that. */
function skseo_sitemap_answer($info, $xml, $gz)
{
	// "no-cache" means ask first, which costs next to nothing. A copy somewhere else could go on listing what has since been hidden.
	header('Cache-Control: public, no-cache');
	header_remove('Expires');
	header_remove('Pragma');
	header('Vary: Accept-Encoding');
	header('X-Robots-Tag: noindex');
	if (skseo_has_version($info['tag'], $info['since']))
		skseo_not_modified($info['tag'], $info['since']);
	while (ob_get_level() > 0)
		@ob_end_clean();
	http_response_code(200);
	skseo_version_headers($info['tag'], $info['since']);
	header('Content-Type: application/xml; charset=UTF-8');
	if ($gz !== null && !ini_get('zlib.output_compression') && strpos($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') !== false)
	{
		header('Content-Encoding: gzip');
		header('Content-Length: ' . strlen($gz));
		echo $gz;
	}
	else
		echo $gz !== null ? gzdecode($gz) : $xml;
	exit;
}

/** Have sitemaps made again: all of them, or those with these topics. */
function skseo_sitemap_forget($topics = null)
{
	global $cachedir;

	@touch($cachedir . '/skseo_forgotten');
	$names = array('*');
	if ($topics !== null)
	{
		$names = array('index0', 'latest0', 'more0');
		foreach ((array) $topics as $topic)
			$names[] = 'topics' . (int) floor((int) $topic / skseo_per_file());
	}
	foreach (array_unique($names) as $name)
		foreach (glob($cachedir . '/skseo_' . $name . '_*.map') ?: array() as $file)
			@unlink($file);
}

function skseo_xml($s)
{
	return htmlspecialchars((string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}
function skseo_sitemap_line($tag, $url, $changed)
{
	return "\t<" . $tag . '><loc>' . skseo_xml($url) . '</loc>' . ($changed ? '<lastmod>' . skseo_iso($changed) . '</lastmod>' : '') . '</' . $tag . ">\n";
}
function skseo_urlset($lines)
{
	return '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $lines . '</urlset>' . "\n";
}
function skseo_per_file()
{
	return max(1000, min(50000, (int) skseo_opt('skseo_sitemap_per')));
}

/** Topics that belong in a sitemap: public, approved, not a "moved" notice, and not kept out for being short. */
function skseo_topic_where()
{
	return 't.id_board IN ({array_int:boards}) AND t.approved = {int:yes} AND t.id_redirect_topic = {int:none}'
		. ((int) skseo_opt('skseo_noindex_thin') ? ' AND (t.num_replies >= {int:thin} OR LENGTH(mf.body) >= {int:short})' : '');
}
function skseo_topic_vars()
{
	return array('boards' => array_keys(skseo_public_boards()), 'yes' => 1, 'none' => 0, 'thin' => (int) skseo_opt('skseo_noindex_thin'), 'short' => 200, 'per' => skseo_per_file());
}

/** Topic files by number: topics, and the latest change. File 3 holds IDs 3 x per file and up, so nothing has to be counted past. */
function skseo_topic_files()
{
	global $smcFunc;
	if (!skseo_public_boards())
		return array();
	$request = $smcFunc['db_query']('', '
		SELECT FLOOR(t.id_topic / {int:per}) AS part, COUNT(*) AS topics, MAX(ml.poster_time) AS posted, MAX(ml.modified_time) AS edited, MAX(e.edited) AS edited_inside
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
			LEFT JOIN {db_prefix}skseo_edits AS e ON (e.id_topic = t.id_topic)' . ((int) skseo_opt('skseo_noindex_thin') ? '
			INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = t.id_first_msg)' : '') . '
		WHERE ' . skseo_topic_where() . '
		GROUP BY FLOOR(t.id_topic / {int:per})
		ORDER BY part',
		skseo_topic_vars());
	$files = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$files[(int) $row['part']] = array('topics' => (int) $row['topics'], 'changed' => max((int) $row['posted'], (int) $row['edited'], (int) $row['edited_inside']));
	$smcFunc['db_free_result']($request);
	return $files;
}

function skseo_sitemap_index()
{
	global $scripturl;
	$files = skseo_topic_files();
	$lines = skseo_sitemap_line('sitemap', $scripturl . '?action=sitemap;sa=boards', $files ? max(array_column($files, 'changed')) : 0);
	if ($files)
		$lines .= skseo_sitemap_line('sitemap', $scripturl . '?action=sitemap;sa=latest', max(array_column($files, 'changed')));
	foreach ($files as $part => $file)
		$lines .= skseo_sitemap_line('sitemap', $scripturl . '?action=sitemap;sa=topics;p=' . $part, $file['changed']);
	if ($more = skseo_more_urls())
		$lines .= skseo_sitemap_line('sitemap', $scripturl . '?action=sitemap;sa=more', max(array_column($more, 'changed')));
	return '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n" . $lines . '</sitemapindex>' . "\n";
}

function skseo_sitemap_boards()
{
	global $smcFunc, $scripturl;
	$boards = skseo_public_boards();
	$changed = array();
	if ($boards)
	{
		$request = $smcFunc['db_query']('', '
			SELECT b.id_board, m.poster_time
			FROM {db_prefix}boards AS b
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = b.id_last_msg)
			WHERE b.id_board IN ({array_int:boards})',
			array('boards' => array_keys($boards)));
		while ($row = $smcFunc['db_fetch_row']($request))
			$changed[(int) $row[0]] = (int) $row[1];
		$smcFunc['db_free_result']($request);
	}
	$lines = skseo_sitemap_line('url', $scripturl, $changed ? max($changed) : 0);
	$urls = array();
	foreach ($boards as $id => $board)
		$urls[$id] = skseo_url('board', $id, $board['name']);
	foreach (skseo_pretty($urls) as $id => $url)
		$lines .= skseo_sitemap_line('url', $url, $changed[$id] ?? 0);
	return skseo_urlset($lines);
}

function skseo_sitemap_topics($part)
{
	return skseo_topic_urls('t.id_topic >= {int:from} AND t.id_topic < {int:to}', 't.id_topic',
		array('from' => $part * skseo_per_file(), 'to' => ($part + 1) * skseo_per_file()));
}

/** Topics that changed in the last two days, newest first. A small file that is quick to fetch often. */
function skseo_sitemap_latest()
{
	return skseo_topic_urls('', 't.id_last_msg DESC', array(), time() - 2 * 86400);
}

/** A topic's last change is its latest post or edit, wherever in the topic that is. */
function skseo_topic_urls($where, $order, $vars, $since = 0)
{
	global $smcFunc;
	if (!skseo_public_boards())
		return null;
	$found = array();
	// The latest ones are by last post, and then by last edit: an old topic can have been edited too.
	foreach ($since ? array('', 'e.edited > {int:since}') : array('') as $also)
	{
		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, mf.subject, ml.poster_time, ml.modified_time, mf.modified_time AS first_edited, COALESCE(e.edited, 0) AS edited
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
				INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = t.id_first_msg)
				' . ($also ? 'INNER' : 'LEFT') . ' JOIN {db_prefix}skseo_edits AS e ON (e.id_topic = t.id_topic)
			WHERE ' . implode(' AND ', array_filter(array($where, $also, skseo_topic_where()))) . '
			ORDER BY ' . $order . ($since ? '
			LIMIT 500' : ''),
			$vars + array('since' => $since) + skseo_topic_vars());
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$changed = max((int) $row['poster_time'], (int) $row['modified_time'], (int) $row['first_edited'], (int) $row['edited']);
			// On a quiet forum there are always ten, as an empty sitemap is an error.
			if ($changed > $since || count($found) < 10)
				$found[(int) $row['id_topic']] = array($changed, $row['subject']);
		}
		$smcFunc['db_free_result']($request);
	}
	if ($since)
		uasort($found, function ($a, $b) { return $b[0] - $a[0]; });
	$lines = '';
	$urls = array();
	foreach ($found as $id => $topic)
	{
		censorText($topic[1]);
		$urls[$id] = skseo_url('topic', $id, $topic[1]);
	}
	foreach (skseo_pretty($urls) as $id => $url)
		$lines .= skseo_sitemap_line('url', $url, $found[$id][0]);
	return $lines === '' ? null : skseo_urlset($lines);
}

/** Pages from other mods: each array('url' => full address, 'changed' => time or 0). Only what guests can see. */
function skseo_more_urls()
{
	global $boardurl;
	static $more = null;
	if ($more === null)
	{
		$found = array();
		call_integration_hook('integrate_skseo_sitemap', array(&$found));
		$more = array();
		// Nothing goes in that is kept out of search results at the same time.
		$hidden = !empty(skseo_opt('skseo_noindex')) ? explode(',', skseo_opt('skseo_noindex_actions')) : array();
		foreach (array_slice($found, 0, 50000) as $item)
			if (!empty($item['url']) && strpos($item['url'], $boardurl) === 0 && !(preg_match('~[?;&]action=([a-z0-9_.]+)~i', $item['url'], $m) && in_array($m[1], $hidden, true)))
				$more[] = array('url' => $item['url'], 'changed' => (int) ($item['changed'] ?? 0));
	}
	return $more;
}
function skseo_sitemap_more()
{
	$lines = '';
	foreach (skseo_more_urls() as $item)
		$lines .= skseo_sitemap_line('url', $item['url'], $item['changed']);
	return $lines === '' ? null : skseo_urlset($lines);
}
