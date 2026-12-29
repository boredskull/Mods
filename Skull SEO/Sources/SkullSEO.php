<?php
/**
 * Skull SEO - the little that every page needs. The rest is only loaded by pages that use it.
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

define('SKSEO_VERSION', '1.2.1');

/**
 * Defaults for every setting.
 *
 * @return array
 */
function skseo_defaults()
{
	return array(
		'skseo_sitemap' => 1,
		'skseo_sitemap_per' => 5000,
		'skseo_sitemap_boards_off' => '',
		'skseo_titles' => 1,
		'skseo_meta' => 1,
		'skseo_index_desc' => '',
		'skseo_og' => 1,
		'skseo_og_image' => '',
		'skseo_twitter_site' => '',
		'skseo_jsonld' => 1,
		'skseo_jsonld_comments' => 20,
		'skseo_noindex' => 1,
		'skseo_noindex_actions' => 'profile,search,search2,login,login2,signup,signup2,reminder,help,who,printpage,recent,unread,unreadreplies,stats,calendar,mlist,findmember',
		'skseo_noindex_thin' => 0,
		'skseo_lastmod' => 1,
		'skseo_eco_kb' => 1,
		'skseo_eco_downloads' => 1,
		'skseo_eco_qa' => 1,
		'skseo_indexnow' => 1,
		'skseo_verify_google' => '',
		'skseo_verify_bing' => '',
		'skseo_verify_yandex' => '',
	);
}

/**
 * Read a setting with its default.
 *
 * @param string $key
 * @return mixed
 */
function skseo_opt($key)
{
	global $modSettings;

	if (isset($modSettings[$key]))
		return $modSettings[$key];
	$d = skseo_defaults();
	return isset($d[$key]) ? $d[$key] : null;
}

/** Load one of the other files. */
function skseo_load($part)
{
	global $sourcedir;
	require_once($sourcedir . '/SkullSEO-' . $part . '.php');
}

/**
 * The address search engines should know a topic or board by: the same one the forum's own
 * pages use, with SMF's "search engine friendly URLs" or BoredSkull's Friendly URLs.
 */
function skseo_url($kind, $id, $title = '', $start = 0)
{
	global $scripturl, $modSettings, $context;

	if ($title !== '' && class_exists('BsfUrls', false))
	{
		try { return BsfUrls::link($kind, (int) $id, html_entity_decode($title, ENT_QUOTES, 'UTF-8'), (string) $start); }
		catch (\Throwable $e) {}
	}
	$server = isset($context['server']) ? $context['server'] : array();
	if (!empty($modSettings['queryless_urls']) && (empty($server['is_cgi']) || ini_get('cgi.fix_pathinfo') == 1) && (!empty($server['is_apache']) || !empty($server['is_lighttpd']) || !empty($server['is_litespeed'])))
		return $scripturl . '/' . $kind . ',' . (int) $id . '.' . $start . '.html';
	return $scripturl . '?' . $kind . '=' . (int) $id . '.' . $start;
}

/**
 * The addresses the Pretty URLs mod gives boards and topics, if it's on.
 * It normally changes links as a page goes out, which sitemaps and IndexNow
 * never see, so its own filters are asked here. Anything it leaves alone, or
 * can't do, stays as it was.
 *
 * @param array $urls
 * @return array The same keys
 */
function skseo_pretty($urls)
{
	global $context, $modSettings, $sourcedir, $boardurl;

	if (!$urls || empty($modSettings['pretty_enable_filters']) || class_exists('BsfUrls', false) || !is_file($sourcedir . '/PrettyUrls-Filters.php'))
		return $urls;
	$read = function ($key) use ($modSettings)
	{
		$text = (string) ($modSettings[$key] ?? '');
		$list = substr($text, 0, 2) === 'a:' ? @unserialize($text, array('allowed_classes' => false)) : json_decode($text, true);
		return is_array($list) ? $list : array();
	};
	try
	{
		require_once($sourcedir . '/PrettyUrls-Filters.php');
		// Scheduled tasks don't have these yet.
		$context['pretty'] = ($context['pretty'] ?? array()) + array('action_array' => $read('pretty_action_array'), 'board_urls' => $read('pretty_board_urls'), 'db_count' => 0);
		$root = rtrim((string) ($modSettings['pretty_root_url'] ?? $boardurl), '/') . '/';
		foreach (array_chunk($urls, 1000, true) as $part)
		{
			$list = array();
			foreach ($part as $key => $url)
				$list[$key] = array('url' => $url, 'url_id' => $url);
			foreach ($read('pretty_filter_callbacks') as $filter)
				if (is_string($filter) && is_callable($filter))
					$list = call_user_func($filter, $list);
			foreach ($part as $key => $url)
			{
				$new = str_replace(array("\x12", '"'), array("'", '%22'), (string) ($list[$key]['replacement'] ?? ''));
				$new = preg_replace('~[?;=]+$~', '', $new);
				if ($new !== '' && strpos($new, $root) === 0)
					$urls[$key] = $new;
			}
		}
	}
	catch (\Throwable $e) {}
	return $urls;
}

/** Crawlers, however they say so. SMF's own guess misses a good few. */
function skseo_is_crawler()
{
	global $user_info;
	return !empty($user_info['is_guest']) && (!empty($user_info['possibly_robot']) || preg_match('~bot\b|bot/|crawl|spider|slurp|archiver|facebookexternalhit|embedly~i', $_SERVER['HTTP_USER_AGENT'] ?? ''));
}

/**
 * Hook: integrate_pre_load_theme. Sitemaps that are ready, and crawlers asking about a page that
 * hasn't changed, are answered here: neither needs the theme, or the page to be put together.
 */
function skseo_pre_load_theme()
{
	global $user_info, $board_info, $topic, $board, $maintenance, $modSettings;

	// SMF can load the theme once before it knows who is asking.
	if (!isset($board_info) || empty($user_info['is_guest']) || !empty($maintenance) || empty($modSettings['allow_guestAccess']) || SMF === 'SSI' || !empty($_POST))
		return;
	$action = $_GET['action'] ?? '';
	if ($action === 'sitemap')
	{
		skseo_load('Sitemap');
		skseo_sitemap(true);
	}
	elseif ($action === '' && empty($board_info['error']) && (empty($topic) || !empty($board_info['cur_topic_approved'])) && !isset($_SESSION['ban']['cannot_access'])
		&& (!empty($_SERVER['HTTP_IF_NONE_MATCH']) || !empty($_SERVER['HTTP_IF_MODIFIED_SINCE'])) && !empty(skseo_opt('skseo_lastmod')) && skseo_is_crawler())
	{
		skseo_load('Pages');
		if (!empty($topic))
			skseo_unchanged();
		elseif (!empty($board) ? empty($board_info['redirect']) : empty($modSettings['integrate_default_action']))
			skseo_unchanged_list(!empty($board) ? (int) $board : 0);
	}
}

/** Hook: integrate_load_theme. Noindex for low-value pages, and verification tags on the front page. */
function skseo_load_theme()
{
	global $context, $user_info, $topic, $board;

	if (empty($user_info['is_guest']))
		return;
	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	if ($action !== '')
	{
		if (!empty(skseo_opt('skseo_noindex')) && in_array($action, explode(',', skseo_opt('skseo_noindex_actions')), true))
			$context['robot_no_index'] = true;
	}
	elseif (empty($topic) && empty($board))
		foreach (array('google' => 'google-site-verification', 'bing' => 'msvalidate.01', 'yandex' => 'yandex-verification') as $engine => $name)
			if (preg_match('~^[A-Za-z0-9_\-]{6,100}$~', skseo_opt('skseo_verify_' . $engine)))
				$context['meta_tags'][] = array('name' => $name, 'content' => skseo_opt('skseo_verify_' . $engine));
}

/** Hooks on topic, board and front pages. Only guests, which is what crawlers are, get anything. */
function skseo_message_list($messages)
{
	global $context, $user_info;
	if (!empty($user_info['is_guest']))
		$context['skseo_messages'] = array_map('intval', $messages);
}
function skseo_display()
{
	global $user_info;
	if (empty($user_info['is_guest']))
		return;
	skseo_load('Pages');
	skseo_topic_page();
}
function skseo_messageindex()
{
	global $user_info;
	if (empty($user_info['is_guest']))
		return;
	skseo_load('Pages');
	skseo_board_page();
}
function skseo_boardindex()
{
	global $user_info;
	if (empty($user_info['is_guest']))
		return;
	skseo_load('Pages');
	skseo_front_page();
}

/** Hook: integrate_actions */
function skseo_actions(&$actions)
{
	$actions['sitemap'] = array('SkullSEO-Sitemap.php', 'skseo_sitemap');
	$actions['indexnowkey'] = array('SkullSEO-IndexNow.php', 'skseo_key_action');
}

/** Boards search engines should leave alone: the recycling bin, and the ones the administrator picked. */
function skseo_board_left_out($id)
{
	global $modSettings;
	return (!empty($modSettings['recycle_enable']) && (int) $modSettings['recycle_board'] === (int) $id) || in_array((string) (int) $id, explode(',', skseo_opt('skseo_sitemap_boards_off')), true);
}

/** Every board a guest can read, worked out from the boards themselves, so it doesn't matter who asks. */
function skseo_public_boards()
{
	global $smcFunc, $modSettings;
	static $boards = null;

	// With guest access off for the whole forum, no board is public.
	if (empty($modSettings['allow_guestAccess']))
		return array();
	if ($boards !== null)
		return $boards;
	$request = $smcFunc['db_query']('', '
		SELECT id_board, name, description, member_groups, deny_member_groups, redirect
		FROM {db_prefix}boards
		ORDER BY id_board',
		array());
	$boards = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		if (in_array('-1', explode(',', $row['member_groups']), true) && $row['redirect'] === '' && !skseo_board_left_out($row['id_board'])
			&& (empty($modSettings['deny_boards_access']) || !in_array('-1', explode(',', $row['deny_member_groups']), true)))
			$boards[(int) $row['id_board']] = array('name' => $row['name'], 'description' => $row['description']);
	$smcFunc['db_free_result']($request);
	return $boards;
}

/**
 * ISO 8601 date for structured data and sitemaps.
 *
 * @param int $ts
 * @return string
 */
function skseo_iso($ts)
{
	return gmdate('Y-m-d\TH:i:s\Z', (int) $ts);
}

/**
 * Does the crawler already have this version? Servers that compress pages add to the tag, so only the part that is ours counts.
 *
 * @param string $tag The tag without quotes
 * @param int $changed
 * @return bool
 */
function skseo_has_version($tag, $changed)
{
	if (!empty($_SERVER['HTTP_IF_NONE_MATCH']))
		return strpos($_SERVER['HTTP_IF_NONE_MATCH'], $tag) !== false;
	if (empty($_SERVER['HTTP_IF_MODIFIED_SINCE']))
		return false;
	$since = strtotime(preg_replace('~;.*$~', '', $_SERVER['HTTP_IF_MODIFIED_SINCE']));
	return $since !== false && $since >= $changed;
}

function skseo_version_headers($tag, $changed)
{
	header('Last-Modified: ' . gmdate('D, d M Y H:i:s', $changed) . ' GMT');
	header('ETag: W/"' . $tag . '"');
}

/** Say that nothing has changed, and stop. */
function skseo_not_modified($tag, $changed)
{
	while (ob_get_level() > 0)
		@ob_end_clean();
	http_response_code(304);
	skseo_version_headers($tag, $changed);
	exit;
}

/** Output something other than a page, and stop. */
function skseo_send($type, $body, $status = 200)
{
	while (ob_get_level() > 0)
		@ob_end_clean();
	http_response_code($status);
	header('Content-Type: ' . $type . '; charset=UTF-8');
	header('X-Robots-Tag: noindex');
	header('Cache-Control: ' . ($status === 200 ? 'public, max-age=3600' : 'no-store'));
	header_remove('Expires');
	header_remove('Pragma');
	echo $body;
	exit;
}
