<?php
/**
 * Skull SEO - IndexNow: telling search engines about new, changed and deleted topics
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

/** Tries before giving up on an address. The waits in between add up to about a day. */
const SKSEO_TRIES = 8;
defined('SKSEO_INDEXNOW') || define('SKSEO_INDEXNOW', 'https://api.indexnow.org/indexnow');

/**
 * The key file path and URL inside the forum folder.
 *
 * @return array array(path, url)
 */
function skseo_key_file()
{
	global $boarddir, $boardurl, $modSettings;

	$key = isset($modSettings['skseo_indexnow_key']) ? (string) $modSettings['skseo_indexnow_key'] : '';
	return array($boarddir . '/' . $key . '.txt', $boardurl . '/' . $key . '.txt');
}

/**
 * Write the key file to the forum folder if possible.
 *
 * @return bool
 */
function skseo_write_key_file()
{
	global $modSettings;

	$key = isset($modSettings['skseo_indexnow_key']) ? (string) $modSettings['skseo_indexnow_key'] : '';
	if (!preg_match('~^[a-f0-9]{32}$~', $key))
		return false;
	list ($path) = skseo_key_file();
	if (is_file($path) && trim((string) @file_get_contents($path)) === $key)
		return true;
	return @file_put_contents($path, $key) !== false;
}

/**
 * Where search engines should look for the key.
 *
 * @return string
 */
function skseo_key_location()
{
	global $scripturl, $modSettings;

	list ($path, $url) = skseo_key_file();
	if (is_file($path) && trim((string) @file_get_contents($path)) === (string) $modSettings['skseo_indexnow_key'])
		return $url;
	return $scripturl . '?action=indexnowkey';
}

/**
 * action=indexnowkey - serves the key as text, used when the key file can't be written.
 */
function skseo_key_action()
{
	global $modSettings;

	$key = isset($modSettings['skseo_indexnow_key']) ? (string) $modSettings['skseo_indexnow_key'] : '';
	if (empty(skseo_opt('skseo_indexnow')) || $key === '')
		skseo_send('text/plain', 'Not found', 404);
	skseo_send('text/plain', $key);
}

/**
 * Queue topics, and the boards they are in, if guests can read them.
 */
function skseo_queue($topics, $approved = true)
{
	global $smcFunc;

	$topics = array_values(array_unique(array_filter(array_map('intval', (array) $topics))));
	if (!$topics || empty(skseo_opt('skseo_indexnow')))
		return;
	$request = $smcFunc['db_query']('', '
		SELECT id_topic, id_board
		FROM {db_prefix}topics
		WHERE id_topic IN ({array_int:topics}) AND id_redirect_topic = {int:none}' . ($approved ? ' AND approved = {int:yes}' : ''),
		array('topics' => $topics, 'none' => 0, 'yes' => 1));
	$rows = array();
	$now = time();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		if (isset(skseo_public_boards()[(int) $row['id_board']]))
		{
			$rows['t' . $row['id_topic']] = array('topic', (int) $row['id_topic'], $now, 0, 0, 0);
			$rows['b' . $row['id_board']] = array('board', (int) $row['id_board'], $now, 0, 0, 0);
		}
	$smcFunc['db_free_result']($request);
	if ($rows)
		$smcFunc['db_insert']('replace', '{db_prefix}skseo_queue', array('kind' => 'string-5', 'id' => 'int', 'added' => 'int', 'tries' => 'int', 'status' => 'int', 'due' => 'int'), array_values($rows), array('kind', 'id'));
}

/** Remember when something inside a topic changed. The sitemap can't tell from its first and last posts. */
function skseo_note_edit($topics, $time)
{
	global $smcFunc;
	$rows = array();
	foreach (array_filter(array_map('intval', (array) $topics)) as $topic)
		$rows[$topic] = array($topic, (int) $time);
	if ($rows)
		$smcFunc['db_insert']('replace', '{db_prefix}skseo_edits', array('id_topic' => 'int', 'edited' => 'int'), array_values($rows), array('id_topic'));
}

/** Hooks: a new post, an edit, approval and deletion. */
function skseo_after_create_post($msgOptions, $topicOptions)
{
	if (!isset($msgOptions['approved']) || !empty($msgOptions['approved']))
		skseo_queue($topicOptions['id'] ?? 0);
}
/** SMF runs the hook above before a new topic exists, so those are caught here. */
function skseo_create_topic($msgOptions, $topicOptions)
{
	skseo_after_create_post($msgOptions, $topicOptions);
}
function skseo_modify_post($messages_columns, $update_parameters, $msgOptions, $topicOptions)
{
	if (!isset($msgOptions['body']) && !isset($msgOptions['subject']))
		return;
	// SMF leaves the time out for a change straight after posting.
	if (!empty($messages_columns['modified_time']))
		skseo_note_edit($topicOptions['id'] ?? 0, $messages_columns['modified_time']);
	skseo_queue($topicOptions['id'] ?? 0);
}
function skseo_after_approve_posts($approve, $msgs, $topic_changes)
{
	$topics = array_keys($topic_changes);
	if ($approve)
	{
		skseo_note_edit($topics, time());
		skseo_queue($topics);
	}
	elseif ($topics)
	{
		skseo_load('Sitemap');
		skseo_sitemap_forget($topics);
	}
}
function skseo_remove_topics($topics)
{
	// Search engines drop a page sooner when they're told it has gone.
	skseo_queue($topics);
}
/** And once they really have gone. */
function skseo_removed_topics($topics)
{
	global $smcFunc;
	$topics = array_filter(array_map('intval', (array) $topics));
	if (!$topics)
		return;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skseo_edits WHERE id_topic IN ({array_int:topics})', array('topics' => $topics));
	skseo_load('Sitemap');
	skseo_sitemap_forget($topics);
}

/**
 * How much of something in the queue may be told to search engines now.
 *
 * @param array $row From the queue, with what the topic is like at the moment
 * @return string 'full', 'bare' (only its number, no title) or '' (nothing)
 */
function skseo_queue_visible($row)
{
	global $modSettings;

	$public = skseo_public_boards();
	if ($row['kind'] === 'board')
		return isset($public[(int) $row['id']]) ? 'full' : '';
	if (empty($modSettings['allow_guestAccess']))
		return '';
	// Deleted or recycled: say that it's gone, but not what it was called.
	if (empty($row['id_topic']) || (!empty($modSettings['recycle_enable']) && (int) $modSettings['recycle_board'] === (int) $row['id_board']))
		return 'bare';
	return !empty($row['approved']) && empty($row['id_redirect_topic']) && isset($public[(int) $row['id_board']]) ? 'full' : '';
}

/**
 * Send queued URLs to IndexNow (shared endpoint: Bing, Yandex, Seznam, Naver and others).
 *
 * @param array|null $urls Send these instead of the queue (used by the admin test).
 * @param bool $all Also addresses that are waiting for their next try.
 * @return array array(status code, message, count)
 */
function skseo_indexnow_send($urls = null, $all = false)
{
	global $smcFunc, $modSettings, $boardurl;

	$key = isset($modSettings['skseo_indexnow_key']) ? (string) $modSettings['skseo_indexnow_key'] : '';
	if ($key === '')
		return array(0, 'no key', 0);

	$from_queue = $urls === null;
	$started = time();
	if ($from_queue)
	{
		$request = $smcFunc['db_query']('', '
			SELECT q.kind, q.id, COALESCE(b.name, m.subject, {string:none}) AS title,
				t.id_topic, t.id_board, t.approved, t.id_redirect_topic
			FROM {db_prefix}skseo_queue AS q
				LEFT JOIN {db_prefix}boards AS b ON (q.kind = {string:board} AND b.id_board = q.id)
				LEFT JOIN {db_prefix}topics AS t ON (q.kind = {string:topic} AND t.id_topic = q.id)
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE q.tries < {int:tries}' . ($all ? '' : ' AND q.due <= {int:now}') . '
			ORDER BY q.added
			LIMIT 1000',
			array('board' => 'board', 'topic' => 'topic', 'none' => '', 'tries' => SKSEO_TRIES, 'now' => $started)
		);
		$urls = $sent = $drop = $bare = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			// Things may have been hidden since this was queued, so look again.
			$show = skseo_queue_visible($row);
			if ($show === '')
			{
				$drop[$row['kind']][] = (int) $row['id'];
				continue;
			}
			$sent[$row['kind']][] = (int) $row['id'];
			if ($show === 'bare')
			{
				$bare[] = skseo_url($row['kind'], $row['id']);
				continue;
			}
			censorText($row['title']);
			$urls[] = skseo_url($row['kind'], $row['id'], $row['title']);
		}
		$smcFunc['db_free_result']($request);
		foreach ($drop as $kind => $ids)
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}skseo_queue
				WHERE kind = {string:kind} AND id IN ({array_int:ids}) AND added <= {int:started}',
				array('kind' => $kind, 'ids' => $ids, 'started' => $started));
		// Pretty URLs would put the title back in the bare ones.
		$urls = array_merge(skseo_pretty($urls), $bare);
	}
	if (empty($urls))
		return array(0, 'empty', 0);

	$payload = json_encode(array(
		'host' => parse_url($boardurl, PHP_URL_HOST),
		'key' => $key,
		'keyLocation' => skseo_key_location(),
		'urlList' => array_values($urls),
	), JSON_UNESCAPED_SLASHES);

	$status = $wait = 0;
	$body = '';
	if (function_exists('curl_init'))
	{
		$ch = curl_init(SKSEO_INDEXNOW);
		curl_setopt_array($ch, array(
			CURLOPT_POST => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 15,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json; charset=utf-8'),
			CURLOPT_POSTFIELDS => $payload,
			CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$wait) {
				if (preg_match('~^retry-after:\s*(\d+)~i', $line, $m))
					$wait = min(86400, (int) $m[1]);
				return strlen($line);
			},
		));
		$body = (string) curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		unset($ch);
	}
	else
	{
		$ctx = stream_context_create(array('http' => array('method' => 'POST', 'header' => "Content-Type: application/json; charset=utf-8\r\n", 'content' => $payload, 'timeout' => 15, 'ignore_errors' => true)));
		$body = (string) @file_get_contents(SKSEO_INDEXNOW, false, $ctx);
		foreach ($http_response_header ?? array() as $line)
			if (preg_match('~^retry-after:\s*(\d+)~i', $line, $m))
				$wait = min(86400, (int) $m[1]);
		if (!empty($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $m))
			$status = (int) $m[1];
	}

	$ok = $status === 200 || $status === 202;
	if ($from_queue)
		skseo_queue_result($sent, $started, $status, $wait);

	$log = json_decode(isset($modSettings['skseo_indexnow_log']) ? $modSettings['skseo_indexnow_log'] : '[]', true);
	if (!is_array($log))
		$log = array();
	array_unshift($log, array('t' => time(), 's' => $status, 'n' => count($urls), 'm' => substr(trim(strip_tags($body)), 0, 160)));
	$save = array('skseo_indexnow_log' => json_encode(array_slice($log, 0, 20)));
	// How many were taken each day, to set beside what crawlers did.
	if ($from_queue && $ok)
	{
		$days = json_decode($modSettings['skseo_indexnow_days'] ?? '{}', true) ?: array();
		$day = gmdate('Ymd');
		$days[$day] = ($days[$day] ?? 0) + count($urls);
		krsort($days);
		$save['skseo_indexnow_days'] = json_encode(array_slice($days, 0, 30, true));
	}
	updateSettings($save);

	return array($status, $body, count($urls));
}

/**
 * After sending: take out what was accepted. The rest is tried again after 10 minutes, then 20, 40 and so on.
 * What still fails at the end, or was turned down in a way that trying again won't help, is kept to look into.
 */
function skseo_queue_result($sent, $started, $status, $wait)
{
	global $smcFunc;

	foreach ($sent as $kind => $ids)
	{
		// Anything that changed again while this was being sent stays for next time.
		$which = '
			WHERE kind = {string:kind} AND id IN ({array_int:ids}) AND added <= {int:started}';
		$vars = array('kind' => $kind, 'ids' => $ids, 'started' => $started, 'status' => $status, 'now' => time(), 'tries' => SKSEO_TRIES);
		if ($status === 200 || $status === 202)
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}skseo_queue' . $which, $vars);
		elseif ($status === 400 || $status === 422)
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}skseo_queue
				SET tries = {int:tries}, status = {int:status}, tried = {int:now}' . $which, $vars);
		else
			// From the last one down, so that nothing is moved on twice.
			for ($n = SKSEO_TRIES - 1; $n >= 0; $n--)
				$smcFunc['db_query']('', '
					UPDATE {db_prefix}skseo_queue
					SET tries = {int:next}, status = {int:status}, tried = {int:now}, due = {int:due}' . $which . ' AND tries = {int:was}',
					$vars + array('was' => $n, 'next' => $n + 1, 'due' => time() + max($wait, 600 * 2 ** $n - 60)));
	}
}

/** Scheduled task: send what's waiting. Failed ones are kept for 30 days. */
function skseo_task()
{
	global $smcFunc;
	if (!empty(skseo_opt('skseo_indexnow')))
	{
		skseo_indexnow_send();
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skseo_queue WHERE tries >= {int:tries} AND tried < {int:old}', array('tries' => SKSEO_TRIES, 'old' => time() - 30 * 86400));
	}
	return true;
}
