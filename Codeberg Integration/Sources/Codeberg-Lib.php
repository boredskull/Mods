<?php
/**
 * Codeberg Integration: repositories, servers and the webhook secret.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

// The scheduled task comes straight here, without SMF having loaded it.
require_once(__DIR__ . '/Codeberg.php');

define('BSCB_MAX_REPOS', 30);

/**
 * Turn what an admin typed, or an address from a webhook, into one form: https://server/owner/repository.
 * owner/repository on its own means Codeberg. Anything else names its server, which can be any Forgejo or
 * Gitea site, in a subfolder or on its own port.
 */
function bscb_parse_repo($value)
{
	$value = trim((string) $value);
	$name = '[A-Za-z0-9_][A-Za-z0-9_.-]{0,99}';
	// A page inside the repository, such as its issues, is as good as the repository itself.
	$value = preg_replace('~^((?:https://)?[^/]+/.+?/.+?)/(?:issues|pulls|releases|src|commits|wiki|settings|tags|branches|actions|activity)(?:[/?#].*)?$~iD', '$1', $value);
	$value = preg_replace('~(?:\.git)?/*$~iD', '', $value);

	if (preg_match('~^' . $name . '/' . $name . '$~D', $value))
		return 'https://codeberg.org/' . $value;

	if (!preg_match('~^(?:https://)?([a-z0-9](?:[a-z0-9.-]{0,251}[a-z0-9])?(?::\d{1,5})?)((?:/[A-Za-z0-9_.-]{1,60}){0,3})/(' . $name . '/' . $name . ')$~iD', $value, $match))
		return false;

	// A server needs a dot in its name or a port, so "a/b/c" isn't mistaken for one.
	if (strpos($match[1], '..') !== false || strpos($match[2], '..') !== false || !preg_match('~\.|:~', $match[1]))
		return false;

	return 'https://' . strtolower($match[1]) . $match[2] . '/' . $match[3];
}

/** Everything the mod needs to know about one repository address. */
function bscb_repo($url)
{
	preg_match('~^(https://([^/]+).*)/([^/]+/[^/]+)$~D', $url, $match);

	return array(
		'key' => md5(strtolower($url)),
		'url' => $url,
		'base' => $match[1],
		'host' => $match[2],
		'path' => $match[3],
		// Codeberg repositories go by owner/repository, others have their server in front.
		'name' => $match[2] === 'codeberg.org' ? $match[3] : substr($url, 8),
		'server' => $match[2] === 'codeberg.org' ? 'Codeberg' : $match[2],
	);
}

/** The configured repositories, by key. */
function bscb_repos()
{
	global $modSettings;
	static $repos = array(), $from = null;

	$setting = $modSettings['bscb_repos'] ?? '';
	if ($from !== $setting)
	{
		$from = $setting;
		$repos = array();
		foreach ((array) json_decode($setting, true) as $url)
			if (is_string($url) && ($url = bscb_parse_repo($url)) !== false)
			{
				$repo = bscb_repo($url);
				$repos[$repo['key']] = $repo;
			}
	}

	return $repos;
}

/** What is fetched for each repository. */
function bscb_resources()
{
	global $modSettings;

	$resources = array('release');
	if (!empty($modSettings['bscb_issues']))
		$resources[] = 'issues';
	if (!empty($modSettings['bscb_pulls']))
		$resources[] = 'pulls';

	return $resources;
}

/** An address on the repository's own server. Built here, never taken from what the server sent. */
function bscb_link($repo, $kind, $id, $file = '')
{
	$id = implode('/', array_map('rawurlencode', explode('/', (string) $id)));

	if ($kind === 'asset')
		return $repo['url'] . '/releases/download/' . $id . '/' . rawurlencode($file);

	$paths = array('release' => '/releases/tag/', 'issues' => '/issues/', 'pulls' => '/pulls/', 'commit' => '/commit/', 'branch' => '/src/branch/');
	return $repo['url'] . $paths[$kind] . $id;
}

/**
 * For other mods: the last saved copy of a repository's 'release', 'issues' or 'pulls'.
 * Null when there isn't one. Never contacts the server.
 */
function bscb_fetch($repository, $resource)
{
	$url = bscb_parse_repo($repository);
	$key = $url === false ? '' : md5(strtolower($url));
	if (!isset(bscb_repos()[$key]) || !in_array($resource, bscb_resources(), true))
		return null;

	$saved = bscb_saved($key);
	return $saved[$resource]['data'] ?? null;
}

/** The saved copies for one repository. One query, whatever is switched on. */
function bscb_saved($key)
{
	global $smcFunc;

	$saved = array();
	$request = $smcFunc['db_query']('', '
		SELECT resource, payload, fetched, http
		FROM {db_prefix}bscb_snapshots
		WHERE repo_key = {string:key}',
		array(
			'key' => $key,
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$saved[$row['resource']] = array(
			'data' => $row['payload'] === '' ? null : json_decode($row['payload'], true),
			'fetched' => (int) $row['fetched'],
			'http' => (int) $row['http'],
		);
	$smcFunc['db_free_result']($request);

	return $saved;
}

function bscb_secret_key()
{
	global $auth_secret, $image_proxy_secret, $db_name, $db_passwd;

	$secret = !empty($auth_secret) ? $auth_secret : (!empty($image_proxy_secret) ? $image_proxy_secret : $db_name . '|' . $db_passwd);
	return hash('sha256', 'bscb|' . $secret, true);
}

/** The webhook secret is stored encrypted, so a copy of the database doesn't give it away. */
function bscb_encrypt($plain)
{
	if (!function_exists('openssl_encrypt'))
		return false;

	$iv = random_bytes(12);
	$tag = '';
	$cipher = openssl_encrypt($plain, 'aes-256-gcm', bscb_secret_key(), OPENSSL_RAW_DATA, $iv, $tag);
	return $cipher === false ? false : base64_encode($iv . $tag . $cipher);
}

function bscb_secret()
{
	global $modSettings;

	$raw = base64_decode($modSettings['bscb_secret'] ?? '', true);
	if ($raw === false || strlen($raw) < 29 || !function_exists('openssl_decrypt'))
		return '';

	$plain = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', bscb_secret_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
	return $plain === false ? '' : $plain;
}
