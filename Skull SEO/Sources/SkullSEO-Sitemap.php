<?php
/**
 * Skull SEO - XML sitemaps
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

// Scheduled tasks and other background jobs don't load this first.
require_once(__DIR__ . '/SkullSEO.php');

/**
 * action=sitemap: a list of sitemaps, then boards, topics and anything other mods add.
 * Each is kept as a file in SMF's cache folder for an hour, whether or not SMF's cache is switched on.
 * With $ready, only answer if that file is there.
 */
function skseo_sitemap($ready = false)
{
	global $cachedir;

	$sa = isset($_GET['sa']) && is_string($_GET['sa']) && in_array($_GET['sa'], array('boards', 'topics', 'more'), true) ? $_GET['sa'] : 'index';
	$page = $sa === 'topics' && isset($_GET['p']) ? min(100000, max(0, (int) $_GET['p'])) : 0;
	$file = $cachedir . '/skseo_' . $sa . $page . '.xml';
	$on = !empty(skseo_opt('skseo_sitemap'));
	if ($on && is_file($file) && filemtime($file) > time() - 3600)
		skseo_send('application/xml', file_get_contents($file));
	if ($ready)
		return;

	$xml = !$on ? null : ($sa === 'boards' ? skseo_sitemap_boards() : ($sa === 'topics' ? skseo_sitemap_topics($page) : ($sa === 'more' ? skseo_sitemap_more() : skseo_sitemap_index())));
	if ($xml === null)
		skseo_send('text/plain', 'Not found', 404);
	$xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . $xml;
	// Written beside it first, so nobody is ever sent half a file.
	$part = $file . '.' . bin2hex(random_bytes(4));
	if (@file_put_contents($part, $xml) === strlen($xml))
		@rename($part, $file);
	else
		@unlink($part);
	skseo_send('application/xml', $xml);
}

function skseo_sitemap_forget()
{
	global $cachedir;
	foreach (glob($cachedir . '/skseo_*.xml*') ?: array() as $file)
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
		SELECT FLOOR(t.id_topic / {int:per}) AS part, COUNT(*) AS topics, MAX(ml.poster_time) AS posted, MAX(ml.modified_time) AS edited
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)' . ((int) skseo_opt('skseo_noindex_thin') ? '
			INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = t.id_first_msg)' : '') . '
		WHERE ' . skseo_topic_where() . '
		GROUP BY FLOOR(t.id_topic / {int:per})
		ORDER BY part',
		skseo_topic_vars());
	$files = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$files[(int) $row['part']] = array('topics' => (int) $row['topics'], 'changed' => max((int) $row['posted'], (int) $row['edited']));
	$smcFunc['db_free_result']($request);
	return $files;
}

function skseo_sitemap_index()
{
	global $scripturl;
	$files = skseo_topic_files();
	$lines = skseo_sitemap_line('sitemap', $scripturl . '?action=sitemap;sa=boards', $files ? max(array_column($files, 'changed')) : 0);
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
	foreach ($boards as $id => $board)
		$lines .= skseo_sitemap_line('url', skseo_url('board', $id, $board['name']), $changed[$id] ?? 0);
	return skseo_urlset($lines);
}

function skseo_sitemap_topics($part)
{
	global $smcFunc;
	if (!skseo_public_boards())
		return null;
	$request = $smcFunc['db_query']('', '
		SELECT t.id_topic, mf.subject, ml.poster_time, ml.modified_time, mf.modified_time AS first_edited
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
			INNER JOIN {db_prefix}messages AS mf ON (mf.id_msg = t.id_first_msg)
		WHERE t.id_topic >= {int:from} AND t.id_topic < {int:to}
			AND ' . skseo_topic_where() . '
		ORDER BY t.id_topic',
		array('from' => $part * skseo_per_file(), 'to' => ($part + 1) * skseo_per_file()) + skseo_topic_vars());
	$lines = '';
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		censorText($row['subject']);
		$lines .= skseo_sitemap_line('url', skseo_url('topic', $row['id_topic'], $row['subject']), max((int) $row['poster_time'], (int) $row['modified_time'], (int) $row['first_edited']));
	}
	$smcFunc['db_free_result']($request);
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
		foreach (array_slice($found, 0, 50000) as $item)
			if (!empty($item['url']) && strpos($item['url'], $boardurl) === 0)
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
