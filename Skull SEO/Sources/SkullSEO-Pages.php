<?php
/**
 * Skull SEO - what guests and crawlers get on topic, board and front pages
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

/** Core BBCode that is safe to strip without asking the parser what it does. */
const SKSEO_TAGS = array('abbr', 'acronym', 'anchor', 'attach', 'b', 'bdo', 'black', 'blue', 'br', 'center', 'code', 'color', 'email', 'float', 'font', 'ftp', 'green', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'iurl', 'justify', 'left', 'li', 'list', 'ltr', 'me', 'member', 'move', 'nobbc', 'php', 'pre', 'quote', 'red', 'right', 'rtl', 's', 'size', 'sub', 'sup', 'table', 'td', 'time', 'tr', 'tt', 'u', 'url', 'white', 'youtube');

/** A stored name or subject as plain text. */
function skseo_text($s)
{
	return trim(html_entity_decode(strip_tags((string) $s), ENT_QUOTES, 'UTF-8'));
}

/**
 * A post as plain text. Ordinary posts only need their tags taken out, which is far quicker than
 * drawing them. If another mod's tag is in there, SMF draws it, so that whatever the tag hides
 * from guests stays hidden.
 */
function skseo_plain($body, $max = 300, $drop_quotes = true)
{
	global $smcFunc;

	if ($drop_quotes)
	{
		// From the inside out, for quotes within quotes.
		do
			$body = preg_replace('~\[quote(?:[ =][^\]]*)?\](?:(?!\[quote).)*?\[/quote\]~is', ' ', $body, -1, $n);
		while ($n && $body !== null);
	}
	censorText($body);
	preg_match_all('~\[/?([a-z][a-z0-9_]*)(?=[\]= ])~i', $body, $m);
	if (array_diff(array_unique(array_map('strtolower', $m[1])), SKSEO_TAGS))
		$body = parse_bbc($body, false, '');
	else
	{
		$body = preg_replace('~\[(img|attach|youtube)(?:[ =][^\]]*)?\].*?\[/\1\]~is', ' ', $body);
		$body = preg_replace('~\[/?(?:' . implode('|', SKSEO_TAGS) . '|\*)(?:[ =][^\]]*)?\]~i', ' ', $body);
	}
	$body = preg_replace('~<br\s*/?>|</(?:p|div|li|blockquote|tr|td)>~i', ' ', $body);
	$text = trim(preg_replace('~[\s\x{A0}]+~u', ' ', skseo_text($body)));
	$text = preg_replace('~ (?=[.,;:!?)])~', '', $text);

	if ($max > 0 && $smcFunc['strlen']($text) > $max)
	{
		$text = $smcFunc['substr']($text, 0, $max - 1);
		$cut = strrpos($text, ' ');
		if ($cut !== false && $cut > $max * 0.6)
			$text = substr($text, 0, $cut);
		$text = rtrim($text, " ,.;:-") . '…';
	}
	return $text;
}

/** Add a tag through SMF's own list. SMF prints values as they are, so they are escaped here. */
function skseo_meta_tag($attr, $key, $content)
{
	global $context;
	if ((string) $content === '')
		return;
	foreach ($context['meta_tags'] as $i => $tag)
		if (isset($tag[$attr]) && $tag[$attr] === $key)
			unset($context['meta_tags'][$i]);
	$context['meta_tags'][] = array($attr => $key, 'content' => htmlspecialchars($content, ENT_QUOTES, 'UTF-8'));
}

function skseo_jsonld($data)
{
	global $context;
	$json = json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
	if ($json !== false)
		$context['html_headers'] = ($context['html_headers'] ?? '') . "\n\t" . '<script type="application/ld+json">' . $json . '</script>';
}

/* Unchanged topics */

/**
 * What a page of a topic looks like now: array(last change, tag). Goes by the posts on that page and
 * the topic's last post, so it costs the same for any size of topic. The tag also changes when posts are removed.
 */
function skseo_page_version($topic, $start, $posts, $replies, $last_msg)
{
	global $modSettings;
	$changed = 0;
	$parts = array((int) $topic, (int) $start, (int) $replies, (int) $last_msg, $modSettings['theme_guests'] ?? 1, $modSettings['skseo_changed'] ?? 0, SKSEO_VERSION);
	ksort($posts);
	foreach ($posts as $id => $post)
	{
		$changed = max($changed, (int) $post['poster_time'], (int) $post['modified_time']);
		$parts[] = $id . ':' . $post['modified_time'] . ':' . $post['likes'];
	}
	return array($changed, substr(md5(json_encode($parts)), 0, 20));
}

/** Tell a crawler that already has this version so, and stop. Browsers never get this: theirs may be a page from before somebody logged out. */
function skseo_unchanged()
{
	global $topic, $smcFunc, $modSettings;

	$start = $_REQUEST['start'] ?? 0;
	if (isset($_REQUEST['all']) || !is_numeric($start) || $start < 0)
		return;
	$per_page = max(1, (int) ($modSettings['defaultMaxMessages'] ?? 15));
	$start = (int) $start - (int) $start % $per_page;
	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.poster_time, m.modified_time, m.likes, t.num_replies, t.id_last_msg, ml.poster_time AS last_time
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
		WHERE m.id_topic = {int:topic} AND m.approved = {int:yes}
		ORDER BY m.id_msg
		LIMIT {int:start}, {int:per_page}',
		array('topic' => (int) $topic, 'yes' => 1, 'start' => $start, 'per_page' => $per_page));
	$posts = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$posts[(int) $row['id_msg']] = $row;
		$last = $row;
	}
	$smcFunc['db_free_result']($request);
	if (!$posts)
		return;
	list($changed, $tag) = skseo_page_version($topic, $start, $posts, $last['num_replies'], $last['id_last_msg']);
	$changed = max($changed, (int) $last['last_time']);
	if (skseo_has_version($tag, $changed))
		skseo_not_modified($tag, $changed);
}

/**
 * The same for a page of a board (or, with 0, the front page): array(last change, tag), or null.
 * Goes by the totals SMF keeps for each board, so it never looks through the topics. What those totals
 * can't show, like a topic made sticky, is picked up within a week.
 */
function skseo_list_version($board, $start)
{
	global $smcFunc, $modSettings;

	$public = skseo_public_boards();
	if (!$public || ($board && !isset($public[$board])))
		return null;
	$request = $smcFunc['db_query']('', '
		SELECT b.id_board, b.id_last_msg, b.id_msg_updated, b.num_topics, b.num_posts, COALESCE(m.poster_time, 0) AS last_time, COALESCE(m.modified_time, 0) AS last_edited
		FROM {db_prefix}boards AS b
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = b.id_last_msg)
		WHERE b.id_board IN ({array_int:public})' . ($board ? ' AND (b.id_board = {int:board} OR b.id_parent = {int:board})' : '') . '
		ORDER BY b.id_board',
		array('public' => array_keys($public), 'board' => $board));
	$week = (int) floor(time() / 604800);
	$changed = max($week * 604800, (int) ($modSettings['skseo_changed'] ?? 0));
	$parts = array($board, $start, $week, $modSettings['theme_guests'] ?? 1, $modSettings['skseo_changed'] ?? 0, $modSettings['news'] ?? '', SKSEO_VERSION);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$changed = max($changed, (int) $row['last_time'], (int) $row['last_edited']);
		$parts[] = array_values($row);
		$parts[] = $public[(int) $row['id_board']];
	}
	$smcFunc['db_free_result']($request);
	return array($changed, substr(md5(json_encode($parts)), 0, 20));
}

/** The page of a board that was asked for, or null for one in another order. */
function skseo_list_start()
{
	$start = $_REQUEST['start'] ?? 0;
	// Not from $_REQUEST: SMF fills in the usual order there.
	return isset($_GET['sort']) || isset($_GET['desc']) || isset($_GET['asc']) || !is_numeric($start) || $start < 0 ? null : (int) $start;
}

function skseo_unchanged_list($board)
{
	$start = skseo_list_start();
	if ($start !== null && ($version = skseo_list_version($board, $start)) && skseo_has_version($version[1], $version[0]))
		skseo_not_modified($version[1], $version[0]);
}

/** Give a crawler the version of the board or front page it's about to get, to ask about next time. */
function skseo_list_headers($board)
{
	global $context;
	if (empty(skseo_opt('skseo_lastmod')) || headers_sent() || !skseo_is_crawler())
		return;
	$start = skseo_list_start();
	if ($start !== null && ($version = skseo_list_version($board, $start)))
	{
		skseo_version_headers($version[1], $version[0]);
		$context['no_last_modified'] = true;
	}
}

/* Topics */

/**
 * What a search engine is told about a topic. Used by the topic page and by the preview in the admin area.
 * $t: id, board, board_name, replies, start, page, pages, first (its first post), attachments (whether guests may see them).
 */
function skseo_about_topic($t)
{
	global $smcFunc;
	$first = $t['first'];
	$out = array('title' => $first['subject'], 'image' => '', 'why' => '');
	censorText($out['title']);
	$out['title'] = skseo_text($out['title']);
	$out['canonical'] = skseo_url('topic', $t['id'], $first['subject'], $t['start']);
	// Later pages are described as later pages, so they aren't taken for copies of the first.
	$out['description'] = skseo_plain($first['body'], $t['page'] > 1 ? 140 : 160);
	if ($t['page'] > 1 && $out['description'] !== '')
		$out['description'] .= ' ' . skseo_page_label($t['page'], $t['pages']);
	$thin = (int) skseo_opt('skseo_noindex_thin');
	if ($thin && $t['replies'] < $thin && strlen($first['body']) < 200)
		$out['why'] = 'thin';

	if ($t['attachments'])
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_attach
			FROM {db_prefix}attachments
			WHERE id_msg = {int:msg} AND attachment_type = {int:normal} AND width > {int:none} AND approved = {int:yes}
			ORDER BY id_attach
			LIMIT 1',
			array('msg' => $first['id_msg'], 'normal' => 0, 'none' => 0, 'yes' => 1));
		if ($row = $smcFunc['db_fetch_row']($request))
			$out['image'] = $GLOBALS['scripturl'] . '?action=dlattach;attach=' . (int) $row[0] . ';image';
		$smcFunc['db_free_result']($request);
	}
	if ($out['image'] === '' && preg_match('~\[img[^\]]*\]\s*(https?://[^\[\s"<>]+)\s*\[/img\]~i', $first['body'], $m))
		$out['image'] = html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
	return $out;
}

function skseo_page_label($page, $pages)
{
	global $txt;
	loadLanguage('SkullSEO');
	return sprintf($txt['skseo_page_of'], $page, $pages);
}

function skseo_topic_page()
{
	global $context, $topic, $board, $board_info, $smcFunc, $modSettings;

	if (empty($topic) || empty($context['skseo_messages']) || empty($context['topicinfo']['approved']) || skseo_board_left_out($board))
	{
		// Left out means left out of search results too.
		if (!empty($topic) && skseo_board_left_out($board))
			$context['robot_no_index'] = true;
		return;
	}
	$info = $context['topicinfo'];
	$start = (int) $context['start'];
	$all = isset($_REQUEST['all']);
	$per_page = max(1, (int) $context['messages_per_page']);

	// Everything needed from the posts, in one go: the first one and the ones on this page.
	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.subject, m.body, m.poster_time, m.modified_time, m.id_member, m.likes, m.approved,
			COALESCE(mem.real_name, m.poster_name) AS poster_name
		FROM {db_prefix}messages AS m
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE m.id_msg IN ({array_int:posts})',
		array('posts' => array_merge(array((int) $info['id_first_msg'], (int) $info['id_last_msg']), $context['skseo_messages'])));
	$posts = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$posts[(int) $row['id_msg']] = $row;
	$smcFunc['db_free_result']($request);
	if (!isset($posts[(int) $info['id_first_msg']]))
		return;
	$first = $posts[(int) $info['id_first_msg']];

	$t = array('id' => (int) $topic, 'board' => (int) $board, 'board_name' => $board_info['name'], 'replies' => (int) $info['num_replies'], 'start' => $start, 'page' => $all ? 1 : (int) floor($start / $per_page) + 1,
		'pages' => (int) ceil(($info['num_replies'] + 1) / $per_page), 'first' => $first, 'attachments' => !empty(skseo_opt('skseo_og')) && !empty($modSettings['attachmentEnable']) && allowedTo('view_attachments'));
	$about = skseo_about_topic($t);

	// With "show all" switched on, SMF names the show-all page as the main address and keeps that same page out of search engines.
	// Each page stands for itself instead.
	if (substr($context['canonical_url'] ?? '', -4) === ';all')
		$context['canonical_url'] = $GLOBALS['scripturl'] . '?topic=' . (int) $topic . '.' . $start;

	if (!empty(skseo_opt('skseo_lastmod')) && skseo_is_crawler() && !headers_sent())
	{
		list($changed, $tag) = skseo_page_version($topic, $start, array_intersect_key($posts, array_flip($context['skseo_messages'])), $info['num_replies'], $info['id_last_msg']);
		$changed = max($changed, (int) ($posts[(int) $info['id_last_msg']]['poster_time'] ?? 0));
		skseo_version_headers($tag, $changed);
		// SMF would put the time right now instead.
		$context['no_last_modified'] = true;
	}
	// SMF numbers most pages itself.
	if ($t['page'] > 1 && empty($context['current_page']) && !empty(skseo_opt('skseo_titles')))
		$context['page_title'] .= ' - ' . skseo_page_label($t['page'], $t['pages']);
	if (!empty(skseo_opt('skseo_meta')) && $about['description'] !== '')
		$context['meta_description'] = htmlspecialchars($about['description'], ENT_QUOTES, 'UTF-8');
	if ($about['why'] !== '')
		$context['robot_no_index'] = true;

	$edited = (int) $first['modified_time'];
	if (!empty(skseo_opt('skseo_og')))
	{
		skseo_meta_tag('property', 'og:type', 'article');
		skseo_meta_tag('property', 'article:published_time', skseo_iso($first['poster_time']));
		skseo_meta_tag('property', 'article:modified_time', skseo_iso(max($edited, (int) $first['poster_time'])));
		skseo_meta_tag('property', 'article:section', skseo_text($board_info['name']));
		skseo_social_image($about['image']);
	}

	// Nobody will read this on a page that is kept out of the results.
	if (empty(skseo_opt('skseo_jsonld')) || !empty($context['robot_no_index']))
		return;
	$url = skseo_url('topic', $topic, $first['subject']);
	$post = array('@context' => 'https://schema.org', '@type' => 'DiscussionForumPosting', '@id' => $url, 'url' => $url, 'headline' => $about['title'], 'author' => skseo_person($first), 'datePublished' => skseo_iso($first['poster_time']));
	if ($edited)
		$post['dateModified'] = skseo_iso($edited);
	$text = skseo_plain($first['body'], 5000, false);
	if ($text !== '')
		$post['text'] = $text;
	if ($about['image'] !== '')
		$post['image'] = $about['image'];
	$post['isPartOf'] = array('@type' => 'WebPage', 'name' => skseo_text($board_info['name']), 'url' => skseo_url('board', $board, $board_info['name']));
	$post['commentCount'] = $t['replies'];
	$post['interactionStatistic'] = array(skseo_counter('CommentAction', $t['replies']), skseo_counter('ViewAction', $info['num_views']));
	if (!empty($modSettings['enable_likes']))
		$post['interactionStatistic'][] = skseo_counter('LikeAction', $first['likes']);

	$limit = max(0, min(100, (int) skseo_opt('skseo_jsonld_comments')));
	foreach ($context['skseo_messages'] as $id)
	{
		if (!isset($posts[$id]) || $id === (int) $info['id_first_msg'] || empty($posts[$id]['approved']))
			continue;
		if ($limit-- <= 0)
			break;
		$text = skseo_plain($posts[$id]['body'], 1500, false);
		if ($text === '')
			continue;
		$comment = array('@type' => 'Comment', 'url' => skseo_url('topic', $topic, $first['subject'], 'msg' . $id) . '#msg' . $id, 'author' => skseo_person($posts[$id]), 'datePublished' => skseo_iso($posts[$id]['poster_time']), 'text' => $text);
		if (!empty($posts[$id]['modified_time']))
			$comment['dateModified'] = skseo_iso($posts[$id]['modified_time']);
		if (!empty($modSettings['enable_likes']) && $posts[$id]['likes'])
			$comment['interactionStatistic'] = skseo_counter('LikeAction', $posts[$id]['likes']);
		$post['comment'][] = $comment;
	}
	// Other mods can add to it, or empty it to describe the topic their own way.
	call_integration_hook('integrate_skseo_topic', array(&$post, $t));
	if ($post)
		skseo_jsonld($post);
	skseo_breadcrumbs();
}

function skseo_person($row)
{
	global $scripturl;
	$person = array('@type' => 'Person', 'name' => skseo_text($row['poster_name']));
	if (!empty($row['id_member']) && allowedTo('profile_view'))
		$person['url'] = $scripturl . '?action=profile;u=' . (int) $row['id_member'];
	return $person;
}
function skseo_counter($type, $n)
{
	return array('@type' => 'InteractionCounter', 'interactionType' => 'https://schema.org/' . $type, 'userInteractionCount' => (int) $n);
}

/** The picture shown when a page is shared. */
function skseo_social_image($image)
{
	global $settings;
	if ($image === '')
		$image = trim(skseo_opt('skseo_og_image'));
	if (preg_match('~^https?://~i', $image))
	{
		skseo_meta_tag('property', 'og:image', $image);
		// One picture is enough: SMF would add the theme's as well.
		unset($settings['og_image']);
	}
	else
		$image = $settings['og_image'] ?? '';
	skseo_meta_tag('name', 'twitter:card', $image !== '' ? 'summary_large_image' : 'summary');
	$site = ltrim(trim(skseo_opt('skseo_twitter_site')), '@');
	skseo_meta_tag('name', 'twitter:site', $site !== '' ? '@' . $site : '');
}

function skseo_breadcrumbs()
{
	global $context;
	$items = array();
	foreach ($context['linktree'] ?? array() as $crumb)
		if (!empty($crumb['url']) && !empty($crumb['name']))
			$items[] = array('@type' => 'ListItem', 'position' => count($items) + 1, 'name' => skseo_text($crumb['name']), 'item' => preg_replace('~#.*$~', '', $crumb['url']));
	if (count($items) > 1)
		skseo_jsonld(array('@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items));
}

/* Boards and the front page */

function skseo_board_page()
{
	global $context, $board, $board_info;

	if (empty($board))
		return;
	if (skseo_board_left_out($board))
	{
		$context['robot_no_index'] = true;
		return;
	}
	skseo_list_headers((int) $board);
	$page = (int) ($context['page_info']['current_page'] ?? 1);
	$pages = (int) ($context['page_info']['num_pages'] ?? 1);
	if ($page > 1 && empty($context['current_page']) && !empty(skseo_opt('skseo_titles')))
		$context['page_title'] .= ' - ' . skseo_page_label($page, $pages);
	if (!empty(skseo_opt('skseo_meta')))
	{
		$desc = skseo_plain($board_info['description'] ?? '', 150, false);
		if ($desc !== '')
			$context['meta_description'] = htmlspecialchars($desc . ($page > 1 ? ' ' . skseo_page_label($page, $pages) : ''), ENT_QUOTES, 'UTF-8');
	}
	if (!empty(skseo_opt('skseo_og')))
	{
		skseo_meta_tag('property', 'og:type', 'website');
		skseo_social_image('');
	}
	if (!empty(skseo_opt('skseo_jsonld')) && empty($context['robot_no_index']))
		skseo_breadcrumbs();
}

function skseo_front_page()
{
	global $context, $scripturl;

	skseo_list_headers(0);
	$desc = trim(skseo_text(skseo_opt('skseo_index_desc')));
	if (!empty(skseo_opt('skseo_meta')) && $desc !== '')
		$context['meta_description'] = htmlspecialchars($desc, ENT_QUOTES, 'UTF-8');
	if (!empty(skseo_opt('skseo_og')))
	{
		skseo_meta_tag('property', 'og:type', 'website');
		skseo_social_image('');
	}
	if (!empty(skseo_opt('skseo_jsonld')))
		skseo_jsonld(array('@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => skseo_text($context['forum_name']), 'url' => $scripturl) + ($desc !== '' ? array('description' => $desc) : array()));
}
