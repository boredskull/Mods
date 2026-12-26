<?php
/**
 * Codeberg Integration: signed webhooks from Forgejo and Gitea.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Codeberg-Feed.php');
require_once(__DIR__ . '/Codeberg-Task.php');

function bscb_webhook()
{
	global $modSettings;

	if ($_SERVER['REQUEST_METHOD'] !== 'POST')
		bscb_reply(405, 'Codeberg Integration webhook. Deliveries are sent here with POST.');
	if (empty($modSettings['bscb_enabled']))
		bscb_reply(503, 'Codeberg Integration is switched off.');

	$body = file_get_contents('php://input', false, null, 0, 2097153);
	if (!is_string($body) || strlen($body) > 2097152)
		bscb_reply(413, 'The delivery is too large.');

	// Forgejo sends its own headers and Gitea's. Gitea only sends its own.
	$secret = bscb_secret();
	$signature = $_SERVER['HTTP_X_FORGEJO_SIGNATURE'] ?? $_SERVER['HTTP_X_GITEA_SIGNATURE'] ?? '';
	if ($secret === '' || !is_string($signature) || !hash_equals(hash_hmac('sha256', $body, $secret), strtolower($signature)))
		bscb_reply(403, 'The signature is missing or wrong. Check that the secret is the same on both sides.');

	$payload = json_decode($body, true);
	if (!is_array($payload))
		bscb_reply(415, 'Set the webhook\'s content type to application/json.');

	$event = $_SERVER['HTTP_X_FORGEJO_EVENT'] ?? $_SERVER['HTTP_X_GITEA_EVENT'] ?? '';
	$delivery = $_SERVER['HTTP_X_FORGEJO_DELIVERY'] ?? $_SERVER['HTTP_X_GITEA_DELIVERY'] ?? '';
	if (!preg_match('~^[a-z_]{1,40}$~D', $event) || !preg_match('~^[A-Za-z0-9-]{1,80}$~D', $delivery))
		bscb_reply(400, 'The event or delivery header is missing.');

	$address = bscb_parse_repo($payload['repository']['html_url'] ?? '');
	$repo = $address === false ? null : (bscb_repos()[md5(strtolower($address))] ?? null);
	if ($repo === null)
		bscb_reply(404, 'This repository isn\'t in the forum\'s list.');
	if (!empty($payload['repository']['private']))
		bscb_reply(200, 'Private repositories are ignored.');

	$delivery = hash('sha256', 'delivery|' . $delivery);
	if (!bscb_remember($delivery, 'd'))
		bscb_reply(200, 'Already received.');

	try
	{
		bscb_webhook_event($repo, $event, $payload);

		// For other mods. Throw, or return false, to have the sender told it failed.
		$action = is_string($payload['action'] ?? null) ? $payload['action'] : '';
		if (in_array(false, (array) call_integration_hook('integrate_bscb_event', array($repo['url'], $event, $action, $payload)), true))
			throw new RuntimeException('A mod could not use this delivery');
	}
	catch (Throwable $e)
	{
		bscb_forget($delivery);
		log_error('Codeberg Integration: ' . $e->getMessage(), 'general', $e->getFile(), $e->getLine());
		bscb_reply(500, 'The forum could not use this delivery. Try again from the webhook\'s page.');
	}

	bscb_reply(200, 'Accepted.');
}

function bscb_webhook_event($repo, $event, $payload)
{
	global $modSettings, $smcFunc;

	$action = is_string($payload['action'] ?? null) ? $payload['action'] : '';
	$resource = array('release' => 'release', 'issues' => 'issues', 'pull_request' => 'pulls')[$event] ?? '';

	// The saved copy is out of date: fetch it on the next run.
	if ($resource !== '')
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bscb_snapshots
			SET next_try = 0
			WHERE repo_key = {string:key}
				AND resource = {string:resource}
				AND next_try <= {int:soon}',
			array(
				// Further off than this and the server has asked to be left alone.
				'soon' => time() + 900,
				'key' => $repo['key'],
				'resource' => $resource,
			)
		);

	if (empty($modSettings['bscb_board']))
		return;

	if ($event === 'push')
	{
		$ref = bscb_string($payload['ref'] ?? '');
		$after = bscb_string($payload['after'] ?? '');

		// Not a tag, not a deleted branch, and not the Test Delivery button, which sends a push that changes nothing.
		if (empty($modSettings['bscb_pushes']) || strpos($ref, 'refs/heads/') !== 0 || !preg_match('~^(?!0+$)[0-9a-f]{40,64}$~D', $after) || $after === ($payload['before'] ?? ''))
			return;

		$commits = array();
		foreach (is_array($payload['commits'] ?? null) ? $payload['commits'] : array() as $commit)
			if (is_array($commit) && preg_match('~^[0-9a-f]{40,64}$~D', bscb_string($commit['id'] ?? '')))
				$commits[] = array(
					'id' => $commit['id'],
					'title' => bscb_string(strtok(bscb_string($commit['message'] ?? '', 4000), "\n")),
					'by' => bscb_string($commit['author']['name'] ?? ''),
				);
		if ($commits)
			bscb_post_push($repo, substr($ref, 11), $after, $commits, max(count($commits), (int) ($payload['total_commits'] ?? 0)));
	}
	elseif ($event === 'release')
	{
		$release = $payload['release'] ?? null;
		if (!in_array($action, array('published', 'updated'), true) || !is_array($release) || empty($release['tag_name']) || !is_string($release['tag_name']) || !empty($release['draft']))
			return;

		// Editing the notes of an old release isn't news.
		$release = bscb_tidy_release($release);
		if ($action === 'published' || $release['time'] > time() - 86400)
			bscb_post_release($repo, $release);
	}
	elseif ($resource !== '' && in_array($resource, bscb_resources(), true) && in_array($action, array('opened', 'closed', 'reopened'), true))
	{
		$item = $payload[$event === 'issues' ? 'issue' : 'pull_request'] ?? null;
		if (!is_array($item) || empty($item['number']))
			return;

		$what = $action === 'closed' && $resource === 'pulls' && !empty($item['merged']) ? 'merged' : $action;
		$when = $action === 'opened' ? '' : bscb_string($item[$action === 'closed' ? 'closed_at' : 'updated_at'] ?? '');
		bscb_post_item($repo, $resource, $what, bscb_tidy_item($item), $when);
	}
}

/** Shown to the repository's owner in the webhook's delivery list, so it says what to do. */
function bscb_reply($status, $message)
{
	while (ob_get_level() > 0)
		@ob_end_clean();
	http_response_code($status);
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: no-store');
	echo $message;
	exit;
}
