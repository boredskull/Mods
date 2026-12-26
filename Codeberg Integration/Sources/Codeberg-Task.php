<?php
/**
 * Codeberg Integration: fetching from Codeberg and other servers. Only the scheduled task and the admin's
 * "Check now" button come here, never a page view.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Codeberg-Lib.php');

// Requests in one run. The task runs every ten minutes.
define('BSCB_BUDGET', 6);

function bscb_task()
{
	global $modSettings, $smcFunc;

	// Deliveries are remembered for a week so that one sent twice is only used once.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bscb_seen
		WHERE kind = {string:delivery}
			AND added < {int:week_ago}',
		array(
			'delivery' => 'd',
			'week_ago' => time() - 604800,
		)
	);

	if (!empty($modSettings['bscb_enabled']))
		bscb_refresh();

	return true;
}

/** Fetch whatever is due, oldest first. Returns how many requests were made. */
function bscb_refresh($budget = BSCB_BUDGET)
{
	global $modSettings, $smcFunc;

	$repos = bscb_repos();
	if (!$repos)
		return 0;

	$request = $smcFunc['db_query']('', '
		SELECT repo_key, resource, next_try, fetched, fails, since
		FROM {db_prefix}bscb_snapshots
		WHERE next_try <= {int:now}
		ORDER BY attempted
		LIMIT {int:budget}',
		array(
			'now' => time(),
			'budget' => $budget,
		)
	);
	$due = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$due[] = $row;
	$smcFunc['db_free_result']($request);

	$made = 0;
	$paused = array();
	foreach ($due as $row)
	{
		$repo = $repos[$row['repo_key']] ?? null;
		if ($repo === null || isset($paused[$repo['host']]))
			continue;

		$where = array('key' => $row['repo_key'], 'resource' => $row['resource']);

		// Claim it. If the task is already running somewhere else, only one of them gets it.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bscb_snapshots
			SET next_try = {int:later}, attempted = {int:now}
			WHERE repo_key = {string:key}
				AND resource = {string:resource}
				AND next_try = {int:was}',
			$where + array(
				'later' => time() + 600,
				'now' => time(),
				'was' => (int) $row['next_try'],
			)
		);
		if ((int) $smcFunc['db_affected_rows']() !== 1)
			continue;

		$made++;
		list ($http, $data, $retry) = bscb_request($repo, $row['resource']);
		$data = $http === 200 ? bscb_tidy($row['resource'], $data) : null;

		// A repository without releases says 404 for its latest one.
		if ($http === 404 && $row['resource'] === 'release')
			$data = array();

		if ($data !== null)
		{
			bscb_save($where, array(
				'payload' => json_encode($data),
				'fetched' => time(),
				'next_try' => time() + ($http === 404 ? 3600 : 900),
				'http' => $http,
				'fails' => 0,
			));

			if ($data && !empty($modSettings['bscb_board']))
			{
				require_once(__DIR__ . '/Codeberg-Feed.php');
				bscb_feed_fetched($repo, $row['resource'], $data, (int) $row['since']);
			}
			continue;
		}

		// Wait longer after each failure in a row, up to six hours.
		$fails = min(20, (int) $row['fails'] + 1);
		$next = time() + min(21600, 300 * pow(2, min(7, $fails)));
		$failed = array('next_try' => $next, 'http' => $http === 200 ? 1 : $http, 'fails' => $fails);

		// Gone or made private: stop showing what was public before. Otherwise the last good copy stays.
		if (in_array($http, array(401, 403, 404, 410, 451), true))
			$failed['payload'] = '';
		bscb_save($where, $failed);

		// The server asked for less: leave everything on it alone for as long as it says.
		if ($http === 429 || $http === 403 || $http === 503)
		{
			$paused[$repo['host']] = true;
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bscb_snapshots
				SET next_try = {int:until}
				WHERE host = {string:host}
					AND next_try < {int:until}',
				array(
					'until' => time() + max(600, min(21600, $retry ?: 3600)),
					'host' => $repo['host'],
				)
			);
		}
	}

	return $made;
}

function bscb_save($where, $values)
{
	global $smcFunc;

	$set = array();
	foreach ($values as $column => $value)
		$set[] = $column . ' = {' . (is_int($value) ? 'int' : 'string') . ':' . $column . '}';

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bscb_snapshots
		SET ' . implode(', ', $set) . '
		WHERE repo_key = {string:key}
			AND resource = {string:resource}',
		$where + $values
	);
}

/**
 * Ask a server for one thing. Returns the HTTP status, the decoded answer, and how many seconds the server
 * asked us to wait. Follows no redirects and reads at most 2 MB.
 */
function bscb_request($repo, $resource)
{
	global $boardurl;

	$paths = array(
		'release' => '/releases/latest',
		'issues' => '/issues?state=open&type=issues&limit=30',
		'pulls' => '/pulls?state=open&limit=15',
	);
	$url = $repo['base'] . '/api/v1/repos/' . implode('/', array_map('rawurlencode', explode('/', $repo['path']))) . $paths[$resource];
	$headers = array('Accept: application/json');
	$agent = 'CodebergIntegration/' . BSCB_VERSION . ' (SMF; +' . $boardurl . ')';
	$limit = 2097152;
	$body = '';
	$status = 0;
	$retry = 0;

	if (function_exists('curl_init'))
	{
		$curl = curl_init($url);
		curl_setopt_array($curl, array(
			CURLOPT_HTTPHEADER => $headers,
			CURLOPT_USERAGENT => $agent,
			CURLOPT_CONNECTTIMEOUT => 4,
			CURLOPT_TIMEOUT => 10,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
			CURLOPT_ENCODING => '',
			CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$retry)
			{
				if (preg_match('~^retry-after:\s*(\d+)~i', $line, $match))
					$retry = (int) $match[1];
				return strlen($line);
			},
			CURLOPT_WRITEFUNCTION => function ($curl, $part) use (&$body, $limit)
			{
				if (strlen($body) + strlen($part) > $limit)
					return 0;
				$body .= $part;
				return strlen($part);
			},
		));
		$done = curl_exec($curl);
		$status = $done === false ? 0 : (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);

		// Does nothing from PHP 8.0, and is deprecated in 8.5.
		if (PHP_VERSION_ID < 80000)
			curl_close($curl);
	}
	else
	{
		$stream = @fopen($url, 'rb', false, stream_context_create(array('http' => array(
			'header' => implode("\r\n", $headers),
			'user_agent' => $agent,
			'timeout' => 10,
			'follow_location' => 0,
			'ignore_errors' => true,
		))));
		$body = $stream ? stream_get_contents($stream, $limit + 1) : false;
		foreach ($stream ? stream_get_meta_data($stream)['wrapper_data'] ?? array() : array() as $line)
		{
			if (preg_match('~^HTTP/\S+\s+(\d{3})~', $line, $match))
				$status = (int) $match[1];
			elseif (preg_match('~^retry-after:\s*(\d+)~i', $line, $match))
				$retry = (int) $match[1];
		}
		if (!is_string($body) || strlen($body) > $limit)
			$status = 0;
	}

	return array($status, $status === 200 ? json_decode($body, true) : null, $retry);
}

/** Keep only what is shown. Null if the answer isn't what it should be. */
function bscb_tidy($resource, $data)
{
	if (!is_array($data))
		return null;

	if ($resource === 'release')
	{
		if (empty($data['tag_name']) || !is_string($data['tag_name']))
			return null;

		return bscb_tidy_release($data);
	}

	$items = array();
	foreach ($data as $item)
	{
		// Some servers list pull requests among the issues.
		if (!is_array($item) || empty($item['number']) || ($resource === 'issues' && !empty($item['pull_request'])))
			continue;
		$items[] = bscb_tidy_item($item);
	}

	// An error message is an object, not a list.
	return $items || $data === array() || isset($data[0]) ? $items : null;
}

function bscb_tidy_release($data)
{
	$assets = array();
	foreach (array_slice(is_array($data['assets'] ?? null) ? $data['assets'] : array(), 0, 50) as $asset)
		if (isset($asset['name']) && is_string($asset['name']) && $asset['name'] !== '')
			$assets[] = array('name' => $asset['name'], 'size' => (int) ($asset['size'] ?? 0));

	return array(
		'tag' => $data['tag_name'],
		'title' => bscb_string($data['name'] ?? '') ?: $data['tag_name'],
		'notes' => bscb_string($data['body'] ?? '', 4000),
		'time' => (int) strtotime(bscb_string($data['published_at'] ?? '') ?: bscb_string($data['created_at'] ?? '')),
		'assets' => $assets,
	);
}

function bscb_tidy_item($item)
{
	return array(
		'number' => (int) $item['number'],
		'title' => bscb_string($item['title'] ?? ''),
		'by' => bscb_string($item['user']['login'] ?? ''),
		'time' => (int) strtotime(bscb_string($item['created_at'] ?? '')),
		'comments' => (int) ($item['comments'] ?? 0),
	);
}

function bscb_string($value, $length = 255)
{
	global $smcFunc;

	$value = is_string($value) ? trim($value) : '';
	return strlen($value) > $length ? (function_exists('mb_substr') ? mb_substr($value, 0, $length, 'UTF-8') : $smcFunc['substr']($value, 0, $length)) : $value;
}
