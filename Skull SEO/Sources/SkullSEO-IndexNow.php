<?php
/**
 * Skull SEO - IndexNow: telling search engines about new, changed and deleted topics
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
			$rows['t' . $row['id_topic']] = array('topic', (int) $row['id_topic'], $now);
			$rows['b' . $row['id_board']] = array('board', (int) $row['id_board'], $now);
		}
	$smcFunc['db_free_result']($request);
	if ($rows)
		$smcFunc['db_insert']('replace', '{db_prefix}skseo_queue', array('kind' => 'string-5', 'id' => 'int', 'added' => 'int'), array_values($rows), array('kind', 'id'));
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
	if (isset($msgOptions['body']) || isset($msgOptions['subject']))
		skseo_queue($topicOptions['id'] ?? 0);
}
function skseo_after_approve_posts($approve, $msgs, $topic_changes)
{
	if ($approve)
		skseo_queue(array_keys($topic_changes));
}
function skseo_remove_topics($topics)
{
	// Search engines drop a page sooner when they're told it has gone.
	skseo_queue($topics);
}

/**
 * Send queued URLs to IndexNow (shared endpoint: Bing, Yandex, Seznam, Naver and others).
 *
 * @param array|null $urls Send these instead of the queue (used by the admin test).
 * @return array array(status code, message, count)
 */
function skseo_indexnow_send($urls = null)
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
			SELECT q.kind, q.id, COALESCE(b.name, m.subject, {string:none}) AS title
			FROM {db_prefix}skseo_queue AS q
				LEFT JOIN {db_prefix}boards AS b ON (q.kind = {string:board} AND b.id_board = q.id)
				LEFT JOIN {db_prefix}topics AS t ON (q.kind = {string:topic} AND t.id_topic = q.id)
				LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			ORDER BY q.added
			LIMIT 1000',
			array('board' => 'board', 'topic' => 'topic', 'none' => '')
		);
		$urls = $sent = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$sent[$row['kind']][] = (int) $row['id'];
			censorText($row['title']);
			$urls[] = skseo_url($row['kind'], $row['id'], $row['title']);
		}
		$smcFunc['db_free_result']($request);
	}
	if (empty($urls))
		return array(0, 'empty', 0);

	$payload = json_encode(array(
		'host' => parse_url($boardurl, PHP_URL_HOST),
		'key' => $key,
		'keyLocation' => skseo_key_location(),
		'urlList' => array_values($urls),
	), JSON_UNESCAPED_SLASHES);

	$status = 0;
	$body = '';
	if (function_exists('curl_init'))
	{
		$ch = curl_init('https://api.indexnow.org/indexnow');
		curl_setopt_array($ch, array(
			CURLOPT_POST => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT => 15,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json; charset=utf-8'),
			CURLOPT_POSTFIELDS => $payload,
		));
		$body = (string) curl_exec($ch);
		$status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		unset($ch);
	}
	else
	{
		$ctx = stream_context_create(array('http' => array('method' => 'POST', 'header' => "Content-Type: application/json; charset=utf-8\r\n", 'content' => $payload, 'timeout' => 15, 'ignore_errors' => true)));
		$body = (string) @file_get_contents('https://api.indexnow.org/indexnow', false, $ctx);
		if (!empty($http_response_header[0]) && preg_match('~\s(\d{3})\s~', $http_response_header[0], $m))
			$status = (int) $m[1];
	}

	$ok = $status === 200 || $status === 202;
	if ($from_queue && ($ok || $status === 422 || $status === 400))
		// Anything that changed again while this was being sent stays for next time.
		foreach ($sent as $kind => $ids)
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}skseo_queue
				WHERE kind = {string:kind} AND id IN ({array_int:ids}) AND added <= {int:started}',
				array('kind' => $kind, 'ids' => $ids, 'started' => $started)
			);

	$log = json_decode(isset($modSettings['skseo_indexnow_log']) ? $modSettings['skseo_indexnow_log'] : '[]', true);
	if (!is_array($log))
		$log = array();
	array_unshift($log, array('t' => time(), 's' => $status, 'n' => count($urls), 'm' => substr(trim(strip_tags($body)), 0, 160)));
	updateSettings(array('skseo_indexnow_log' => json_encode(array_slice($log, 0, 20))));

	return array($status, $body, count($urls));
}

/** Scheduled task: send what's waiting, and drop anything that has been stuck for a day. */
function skseo_task()
{
	global $smcFunc;
	if (!empty(skseo_opt('skseo_indexnow')))
	{
		skseo_indexnow_send();
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}skseo_queue WHERE added < {int:old}', array('old' => time() - 86400));
	}
	return true;
}
