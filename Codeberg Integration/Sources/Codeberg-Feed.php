<?php
/**
 * Codeberg Integration: posting updates to the chosen board.
 *
 * Each issue, pull request and branch has one topic. What happens to it later is added there as a reply.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Codeberg-Lib.php');

/** Post what a scheduled check found, if it's newer than the moment posting was switched on for that repository. */
function bscb_feed_fetched($repo, $resource, $data, $since)
{
	// Oldest first, so the topics end up in the right order.
	$items = $resource === 'release' ? array($data) : array_reverse($data);
	foreach ($items as $item)
	{
		if ($item['time'] < $since)
			continue;
		if ($resource === 'release')
			bscb_post_release($repo, $item);
		else
			bscb_post_item($repo, $resource, 'opened', $item);
	}
}

function bscb_post_release($repo, $release)
{
	global $txt;

	bscb_feed_lang();
	bscb_post(
		$repo,
		'release|' . $release['tag'],
		'release|' . $release['tag'],
		sprintf($txt['bscb_post_release'], $release['title']),
		($release['notes'] !== '' ? bscb_plain($release['notes']) . '<br><br>' : '') . bscb_bbc_link(bscb_link($repo, 'release', $release['tag']), $txt['bscb_view_release'])
	);
}

/** $what is opened, closed, merged or reopened. $when keeps a second closing apart from the first. */
function bscb_post_item($repo, $resource, $what, $item, $when = '')
{
	global $txt;

	bscb_feed_lang();
	$line = sprintf($txt['bscb_post_' . $resource . '_' . $what], '#' . $item['number']);
	if ($what === 'opened' && $item['by'] !== '')
		$line .= ' ' . sprintf($txt['bscb_post_by'], bscb_plain($item['by']));

	bscb_post(
		$repo,
		$resource . '|' . $item['number'],
		$resource . '|' . $item['number'] . '|' . $what . '|' . $when,
		sprintf($txt['bscb_subject_' . $resource], $item['number'], $item['title']),
		'[b]' . $line . '[/b]<br>' . bscb_plain($item['title']) . '<br><br>' . bscb_bbc_link(bscb_link($repo, $resource, $item['number']), sprintf($txt['bscb_view_on'], $repo['server']))
	);
}

/** One topic for each branch, and a reply for each push to it. */
function bscb_post_push($repo, $branch, $after, $commits, $total)
{
	global $txt;

	bscb_feed_lang();
	$lines = array();
	foreach (array_slice($commits, 0, 10) as $commit)
		$lines[] = bscb_bbc_link(bscb_link($repo, 'commit', $commit['id']), substr($commit['id'], 0, 8)) . ' ' . bscb_plain($commit['title']) . ($commit['by'] !== '' ? ' - [i]' . bscb_plain($commit['by']) . '[/i]' : '');
	if ($total > count($lines))
		$lines[] = sprintf($txt['bscb_post_more'], $total - count($lines));

	bscb_post(
		$repo,
		'branch|' . $branch,
		'push|' . $branch . '|' . $after,
		sprintf($txt['bscb_subject_push'], $branch),
		'[b]' . sprintf($txt['bscb_post_push'], max(1, $total), bscb_plain($branch)) . '[/b]<br>' . implode('<br>', $lines)
	);
}

/** Post once: $event is remembered, so the scheduled check and the webhook never both post the same thing. */
function bscb_post($repo, $thread, $event, $subject, $body)
{
	global $modSettings, $smcFunc, $sourcedir;

	$event = hash('sha256', $repo['key'] . '|' . $event);
	$thread = hash('sha256', 'topic|' . $repo['key'] . '|' . $thread);

	if (!bscb_remember($event, 'p'))
		return;

	// The board, and the topic if there's one already. Someone may have deleted either.
	$board = (int) $modSettings['bscb_board'];
	$request = $smcFunc['db_query']('', '
		SELECT b.id_board, t.id_topic
		FROM {db_prefix}boards AS b
			LEFT JOIN {db_prefix}bscb_seen AS s ON (s.seen_key = {string:thread})
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = s.id_topic AND t.id_board = b.id_board AND t.locked = 0)
		WHERE b.id_board = {int:board}
			AND b.redirect = {string:empty}',
		array(
			'thread' => $thread,
			'board' => $board,
			'empty' => '',
		)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	$done = false;
	if ($row)
	{
		// SMF's posting code counts the post with a function that isn't loaded when a scheduled task runs.
		require_once($sourcedir . '/Logging.php');
		require_once($sourcedir . '/Subs-Post.php');
		$subject = $smcFunc['htmlspecialchars']($repo['name'] . ': ' . $subject, ENT_QUOTES);
		$message = array('subject' => $smcFunc['substr']($subject, 0, 100), 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => false, 'approved' => true);
		$topic = array('id' => (int) $row['id_topic'], 'board' => $board, 'is_approved' => true, 'mark_as_read' => false);
		$poster = array('id' => 0, 'name' => $smcFunc['htmlspecialchars']($repo['server'], ENT_QUOTES), 'email' => '', 'ip' => '127.0.0.1', 'update_post_count' => false);
		$done = createPost($message, $topic, $poster);

		if ($done && empty($row['id_topic']) && !empty($topic['id']))
			$smcFunc['db_insert']('replace', '{db_prefix}bscb_seen',
				array('seen_key' => 'string-64', 'kind' => 'string-1', 'id_topic' => 'int', 'added' => 'int'),
				array($thread, 't', (int) $topic['id'], time()),
				array('seen_key')
			);
	}

	// Not posted, so let it be tried again.
	if (!$done)
		bscb_forget($event);
}

/** True the first time a key is seen. */
function bscb_remember($key, $kind)
{
	global $smcFunc;

	$smcFunc['db_insert']('ignore', '{db_prefix}bscb_seen',
		array('seen_key' => 'string-64', 'kind' => 'string-1', 'id_topic' => 'int', 'added' => 'int'),
		array($key, $kind, 0, time()),
		array('seen_key')
	);
	return (int) $smcFunc['db_affected_rows']() === 1;
}

function bscb_forget($key)
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bscb_seen
		WHERE seen_key = {string:key}',
		array(
			'key' => $key,
		)
	);
}

/** Posts are written in the forum's language, not the language of whoever set the task off. */
function bscb_feed_lang()
{
	global $language;
	static $loaded = false;

	if (!$loaded)
		loadLanguage('Codeberg', $language, false);
	$loaded = true;
}

/** Text from outside, ready to be stored in a post: no HTML and no BBCode. */
function bscb_plain($text)
{
	global $smcFunc;

	$text = $smcFunc['htmlspecialchars'](str_replace(array("\r\n", "\r"), "\n", $text), ENT_QUOTES);
	return strtr($text, array('[' => '&#91;', ']' => '&#93;', '@' => '&#64;', "\n" => '<br>'));
}

function bscb_bbc_link($url, $text)
{
	// Every part of the address was encoded when it was built, so it can't end the tag.
	return '[url=' . $url . ']' . $text . '[/url]';
}
