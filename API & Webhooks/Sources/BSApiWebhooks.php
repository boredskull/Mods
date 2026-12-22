<?php
/**
 * BoredSkull API & Webhooks 1.1.0: events and webhook delivery.
 * ISC licence.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSApi.php');
require_once(__DIR__ . '/BSApiServer.php');

/** Is a board visible to guests? Webhooks skip other boards unless allowed. */
function BSAPI_board_public($board)
{
	global $smcFunc;
	static $cache = array();
	$board = (int) $board;
	if (!$board)
		return true;
	if (!isset($cache[$board]))
	{
		$r = $smcFunc['db_query']('', 'SELECT member_groups, deny_member_groups FROM {db_prefix}boards WHERE id_board = {int:id}', array('id' => $board));
		$row = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		$cache[$board] = $row && in_array(-1, array_map('intval', explode(',', (string) $row['member_groups'])), true) && !in_array(-1, array_map('intval', explode(',', (string) $row['deny_member_groups'])), true);
	}
	return $cache[$board];
}

/** The switched-on webhooks, read once per request. */
function BSAPI_active_hooks()
{
	static $hooks = null;
	if ($hooks === null)
	{
		$hooks = BSAPI_rows('SELECT id_hook, events, boards, include_private FROM {db_prefix}bsapi_hooks WHERE enabled = {int:yes}', array('yes' => 1));
		foreach ($hooks as $i => $h)
		{
			$hooks[$i]['events'] = json_decode((string) $h['events'], true) ?: array();
			$hooks[$i]['boards'] = array_filter(array_map('intval', explode(',', (string) $h['boards'])));
		}
	}
	return $hooks;
}

/** Keeps the list of wanted events in SMF's settings, for BSAPI_listening(). Call after any change to the webhooks. */
function BSAPI_refresh_listen()
{
	$events = array();
	foreach (BSAPI_rows('SELECT events FROM {db_prefix}bsapi_hooks WHERE enabled = {int:yes}', array('yes' => 1)) as $h)
		foreach (json_decode((string) $h['events'], true) ?: array() as $e)
			$events[(string) $e] = true;
	// SMF doesn't store a new setting that is empty, so "nothing" is a dash.
	updateSettings(array('bsapi_listen' => $events ? implode(',', array_keys($events)) : '-'));
}

/**
 * An event as JSON that fits the queue. ASCII JSON (\u escapes), so it survives
 * databases without utf8mb4 unchanged. A very long post is shortened rather than lost.
 */
function BSAPI_encode_event($event, $data)
{
	$flags = JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR;
	$e = array('event' => $event, 'time' => time(), 'data' => $data);
	$json = json_encode($e, $flags);
	if (strlen($json) <= 60000)
		return $json;
	if (isset($data['post']['body']) && is_string($data['post']['body']))
		for ($keep = 20000; $keep >= 1000; $keep = (int) ($keep / 2))
		{
			$e['data']['post']['body'] = mb_substr($data['post']['body'], 0, $keep, 'UTF-8');
			$e['data']['post']['body_truncated'] = true;
			$json = json_encode($e, $flags);
			if (strlen($json) <= 60000)
				return $json;
		}
	return json_encode(array('event' => $event, 'time' => time(), 'data' => array_filter($data, 'is_scalar') + array('truncated' => true)), $flags);
}

/** Queues an event for every webhook that wants it. */
function BSAPI_queue($event, $data)
{
	global $smcFunc;
	static $count = 0;
	if (!preg_match('/^[a-z][a-z0-9_]{0,31}\.[a-z_]{1,31}$/', $event) || ++$count > 1000)
		return false;
	try
	{
		$board = isset($data['board']) ? (int) $data['board'] : 0;
		// Something still waiting for approval isn't public, whatever board it's in.
		$private = $event === 'post.pending';
		$payload = null;
		$rows = array();
		foreach (BSAPI_active_hooks() as $h)
		{
			if (!in_array($event, $h['events'], true) || ($board && $h['boards'] && !in_array($board, $h['boards'], true)))
				continue;
			if (!(int) $h['include_private'] && ($private || ($board && !BSAPI_board_public($board))))
				continue;
			if ($payload === null)
				$payload = BSAPI_encode_event($event, $data);
			$rows[] = array((int) $h['id_hook'], $event, $payload, 'pending', 0, time(), 0, time(), 0);
		}
		if ($rows)
		{
			$smcFunc['db_insert']('', '{db_prefix}bsapi_deliveries',
				array('id_hook' => 'int', 'event' => 'string-64', 'payload' => 'string', 'status' => 'string-12', 'attempts' => 'int', 'next_try' => 'int', 'response_code' => 'int', 'created_at' => 'int', 'sent_at' => 'int'),
				$rows, array('id_delivery'));
			BSAPI_wake();
		}
		return (bool) $rows;
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull API: event queue failed', 'general');
		return false;
	}
}

/** Has SMF run the delivery task on the next page view, rather than up to two minutes later. */
function BSAPI_wake()
{
	global $smcFunc, $modSettings;
	static $done = false;
	if ($done)
		return;
	$done = true;
	$now = time() - 1;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}scheduled_tasks
		SET next_time = {int:now}
		WHERE task = {string:task}
			AND disabled = {int:no}
			AND next_time > {int:now}',
		array('now' => $now, 'task' => 'bsapi_deliver', 'no' => 0)
	);
	if (!empty($modSettings['next_task_time']) && (int) $modSettings['next_task_time'] > $now && $smcFunc['db_affected_rows']())
		updateSettings(array('next_task_time' => $now));
}

/** What a webhook is told about a post. The word censor always applies here, whoever is posting. */
function BSAPI_post_event_data($msg_id, $pending = false)
{
	$row = BSAPI_row(str_replace('AS poster_name', 'AS poster_name, t.id_first_msg, t.approved AS topic_approved, b.name AS board_name', BSAPI_posts_sql()) . '
		WHERE m.id_msg = {int:id}', array('id' => (int) $msg_id));
	if (!$row || (!$pending && (!(int) $row['approved'] || !(int) $row['topic_approved'])))
		return null;
	return array(
		'board' => (int) $row['id_board'],
		'board_name' => BSAPI_unhtml($row['board_name']),
		'topic' => (int) $row['id_topic'],
		'is_first_post' => (int) $row['id_first_msg'] === (int) $row['id_msg'],
		'post' => array_diff_key(BSAPI_post_out($row, false, true), array('likes' => 0)),
	);
}

function BSAPI_actor()
{
	global $user_info;
	return array('id' => isset($user_info['id']) ? (int) $user_info['id'] : 0, 'name' => isset($user_info['name']) ? BSAPI_unhtml((string) $user_info['name']) : '');
}

function BSAPI_on_post($id, $new_topic, $approved)
{
	$d = BSAPI_post_event_data($id, !$approved);
	if (!$d)
		return;
	if (!$approved)
	{
		BSAPI_event('post.pending', $d);
		return;
	}
	if ($new_topic)
		BSAPI_event('topic.created', $d);
	BSAPI_event('post.created', $d);
}

function BSAPI_on_approve($msgs)
{
	foreach (array_slice(array_map('intval', $msgs), 0, 400) as $id)
	{
		$d = BSAPI_post_event_data($id);
		if (!$d)
			continue;
		$d['approved_later'] = true;
		if ($d['is_first_post'])
			BSAPI_event('topic.created', $d);
		BSAPI_event('post.created', $d);
	}
}

/** Queued before the change is saved, so the new subject and body come from $msgOptions. */
function BSAPI_on_edit($msgOptions)
{
	$d = BSAPI_post_event_data($msgOptions['id']);
	if (!$d)
		return;
	if (isset($msgOptions['subject']))
		$d['post']['subject'] = BSAPI_text($msgOptions['subject'], true);
	if (isset($msgOptions['body']))
		$d['post']['body'] = BSAPI_text(str_replace('<br>', "\n", (string) $msgOptions['body']), true);
	if (!empty($msgOptions['modify_reason']))
		$d['reason'] = BSAPI_text($msgOptions['modify_reason'], true);
	$d['by'] = BSAPI_actor();
	BSAPI_event('post.edited', $d);
}

function BSAPI_on_remove_message($message, $row, $recycle)
{
	global $modSettings;
	if (!is_array($row) || empty($row['id_board']) || (isset($row['approved']) && !(int) $row['approved']))
		return;
	if (!empty($modSettings['recycle_enable']) && (int) $row['id_board'] === (int) $modSettings['recycle_board'])
		return;
	BSAPI_event('post.deleted', array(
		'board' => (int) $row['id_board'],
		'topic' => (int) $row['id_topic'],
		'post' => array('id' => (int) $message, 'subject' => BSAPI_text(isset($row['subject']) ? $row['subject'] : '', true), 'author' => array('id' => (int) (isset($row['id_member']) ? $row['id_member'] : 0))),
		'recycled' => (bool) $recycle,
		'by' => BSAPI_actor(),
	));
}

function BSAPI_on_remove_topics($topics, $recycle_board)
{
	$rows = BSAPI_rows('
		SELECT t.id_topic, t.id_board, t.id_member_started, m.subject
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
		WHERE t.id_topic IN ({array_int:topics})
			AND t.approved = {int:yes}
		LIMIT 900',
		array('topics' => array_map('intval', $topics), 'yes' => 1)
	);
	foreach ($rows as $row)
		if (!$recycle_board || (int) $row['id_board'] !== (int) $recycle_board)
			BSAPI_event('topic.deleted', array(
				'board' => (int) $row['id_board'],
				'topic' => (int) $row['id_topic'],
				'subject' => BSAPI_text($row['subject'], true),
				'starter' => array('id' => (int) $row['id_member_started']),
				'recycled' => (bool) $recycle_board,
				'by' => BSAPI_actor(),
			));
}

/** Only new likes on posts: taking one back isn't news. */
function BSAPI_on_like($likes)
{
	if (!is_object($likes) || $likes->get('type') !== 'msg' || $likes->get('alreadyLiked'))
		return;
	$d = BSAPI_post_event_data((int) $likes->get('content'));
	if (!$d)
		return;
	unset($d['post']['body']);
	$d['likes'] = (int) $likes->get('numLikes');
	$d['by'] = BSAPI_actor();
	BSAPI_event('post.liked', $d);
}

/** Sends the display name only: the login name is half of a member's credentials. */
function BSAPI_on_register($options, $member_id)
{
	$name = isset($options['register_vars']['real_name']) ? (string) $options['register_vars']['real_name'] : '';
	if ($name === '' && isset($options['username']))
		$name = (string) $options['username'];
	BSAPI_event('member.registered', array('member' => array(
		'id' => (int) $member_id,
		'name' => BSAPI_unhtml($name),
		'url' => BSAPI_url('member', $member_id),
		'needs_activation' => isset($options['require']) && $options['require'] !== 'nothing',
	)));
}

function BSAPI_on_delete_members($users)
{
	global $smcFunc;
	$users = array_values(array_filter(array_map('intval', $users)));
	if (!$users)
		return;
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_keys SET revoked = {int:yes} WHERE id_member IN ({array_int:users})', array('yes' => 1, 'users' => $users));
	foreach (array_slice($users, 0, 500) as $id)
		BSAPI_event('member.deleted', array('member' => array('id' => $id), 'by' => BSAPI_actor()));
}

/* ------------------------------------------------------------------------
 * Delivery
 * --------------------------------------------------------------------- */

/** Address ranges webhooks may never reach, on top of PHP's private and reserved lists. */
function BSAPI_blocked_ranges()
{
	return '0.0.0.0/8, 10.0.0.0/8, 100.64.0.0/10, 127.0.0.0/8, 169.254.0.0/16, 172.16.0.0/12, 192.0.0.0/24, 192.0.2.0/24, 192.168.0.0/16, 198.18.0.0/15, 198.51.100.0/24, 203.0.113.0/24, 224.0.0.0/3';
}

/** Validates a webhook URL and returns a public IPv4 address to pin the connection to. */
function BSAPI_target($url)
{
	$p = parse_url($url);
	if (!$p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && (int) $p['port'] !== 443))
		return false;
	$host = strtolower($p['host']);
	$ips = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : @gethostbynamel($host);
	if (!$ips)
		return false;
	foreach ($ips as $ip)
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || BSAPI_ip_allowed($ip, BSAPI_blocked_ranges()))
			return false;
	return array('host' => $host, 'ip' => $ips[0]);
}

/** Plain-text excerpt of a BBCode body for chat messages. */
function BSAPI_excerpt($body, $len = 280)
{
	$t = preg_replace('~\[(quote|code)[^\]]*\].*?\[/\1\]~is', ' … ', (string) $body);
	$t = preg_replace('~\[/?[a-z*][^\]]*\]~i', '', $t);
	$t = trim(preg_replace('~\s+~u', ' ', $t));
	return mb_strlen($t) > $len ? rtrim(mb_substr($t, 0, $len - 1)) . '…' : $t;
}

/** Human title for an event: "New topic", "Post edited"… */
function BSAPI_event_title($event)
{
	global $txt;
	if (empty($txt['bsapi_ev_topic_created']) && function_exists('loadLanguage'))
		loadLanguage('BSApi');
	$k = 'bsapi_ev_' . str_replace('.', '_', $event);
	return isset($txt[$k]) ? $txt[$k] : $event;
}

/** Short human line (also the fallback text for Discord and Slack). */
function BSAPI_event_line($event, $data)
{
	global $mbname;
	$bits = array('[' . BSAPI_unhtml($mbname) . '] ' . BSAPI_event_title($event));
	if (!empty($data['post']['subject']))
		$bits[] = $data['post']['subject'];
	elseif (!empty($data['subject']))
		$bits[] = $data['subject'];
	if (!empty($data['post']['author']['name']))
		$bits[] = 'by ' . $data['post']['author']['name'];
	if (!empty($data['member']['name']))
		$bits[] = $data['member']['name'];
	if (!empty($data['post']['url']))
		$bits[] = $data['post']['url'];
	elseif (!empty($data['member']['url']))
		$bits[] = $data['member']['url'];
	elseif (!empty($data['url']))
		$bits[] = $data['url'];
	return implode(' · ', $bits);
}

/** Builds the request body for a webhook's format: JSON (full event), a Discord embed or Slack blocks. */
function BSAPI_format_payload($format, $event, $payload)
{
	global $mbname;
	if ($format === 'json')
		return $payload;
	$d = json_decode($payload, true);
	$data = isset($d['data']) && is_array($d['data']) ? $d['data'] : array();
	$line = BSAPI_event_line($event, $data);
	$forum = BSAPI_unhtml($mbname);
	$title = !empty($data['post']['subject']) ? $data['post']['subject'] : (!empty($data['subject']) ? $data['subject'] : (!empty($data['member']['name']) ? $data['member']['name'] : BSAPI_event_title($event)));
	$url = !empty($data['post']['url']) ? $data['post']['url'] : (!empty($data['member']['url']) ? $data['member']['url'] : (!empty($data['url']) ? $data['url'] : ''));
	$text = !empty($data['post']['body']) && !in_array($event, array('post.deleted', 'topic.deleted'), true) ? BSAPI_excerpt($data['post']['body']) : (!empty($data['message']) ? (string) $data['message'] : '');
	$author = !empty($data['post']['author']['name']) ? $data['post']['author']['name'] : (!empty($data['by']['name']) ? $data['by']['name'] : '');
	$where = !empty($data['board_name']) ? $data['board_name'] : '';

	if ($format === 'discord')
	{
		$embed = array(
			'title' => mb_substr($title, 0, 250),
			'description' => mb_substr($text, 0, 1000),
			'color' => in_array($event, array('post.deleted', 'topic.deleted', 'member.deleted'), true) ? 0x9CA3AF : 0xF97316,
			'footer' => array('text' => mb_substr($forum . ' · ' . BSAPI_event_title($event) . ($where !== '' ? ' · ' . $where : ''), 0, 200)),
			'timestamp' => gmdate('c', isset($d['time']) ? (int) $d['time'] : time()),
		);
		if ($url !== '')
			$embed['url'] = $url;
		if ($author !== '')
			$embed['author'] = array('name' => mb_substr($author, 0, 250));
		if ($embed['description'] === '')
			unset($embed['description']);
		return json_encode(array('content' => '', 'embeds' => array($embed), 'allowed_mentions' => array('parse' => array())), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	$esc = function ($s) { return strtr((string) $s, array('&' => '&amp;', '<' => '&lt;', '>' => '&gt;')); };
	$head = $url !== '' ? '*<' . $url . '|' . $esc($title) . '>*' : '*' . $esc($title) . '*';
	$blocks = array(array('type' => 'section', 'text' => array('type' => 'mrkdwn', 'text' => mb_substr($head . ($text !== '' ? "\n" . $esc($text) : ''), 0, 2900))));
	$blocks[] = array('type' => 'context', 'elements' => array(array('type' => 'mrkdwn', 'text' => mb_substr($esc($forum . ' · ' . BSAPI_event_title($event) . ($where !== '' ? ' · ' . $where : '') . ($author !== '' ? ' · ' . $author : '')), 0, 2900))));
	return json_encode(array('text' => mb_substr($line, 0, 3000), 'blocks' => $blocks), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

/** Prepares one delivery. Returns a cURL handle, or false if the address is refused. */
function BSAPI_request($hook, $delivery_id, $event, $payload)
{
	static $targets = array();
	if (!function_exists('curl_init'))
		return false;
	if (!isset($targets[$hook['url']]))
		$targets[$hook['url']] = BSAPI_target($hook['url']);
	$target = $targets[$hook['url']];
	if (!$target)
		return false;
	$body = BSAPI_format_payload($hook['format'], $event, $payload);
	$ts = time();
	$ch = curl_init($hook['url']);
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $body,
		CURLOPT_HTTPHEADER => array(
			'Content-Type: application/json',
			'User-Agent: BoredSkull-API/' . BSAPI_VERSION,
			'X-BSAPI-Event: ' . $event,
			'X-BSAPI-Delivery: ' . (int) $delivery_id,
			'X-BSAPI-Timestamp: ' . $ts,
			'X-BSAPI-Signature: sha256=' . hash_hmac('sha256', $ts . '.' . $body, (string) $hook['secret']),
		),
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_HEADER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_TIMEOUT => 6,
		CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
		CURLOPT_RESOLVE => array($target['host'] . ':443:' . $target['ip']),
		CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
	));
	return $ch;
}

/** Sends several prepared requests at once. Returns key => array(HTTP code, what the other side said, Retry-After). */
function BSAPI_send_all($handles)
{
	$out = array();
	$multi = curl_multi_init();
	foreach ($handles as $k => $ch)
		if ($ch)
			curl_multi_add_handle($multi, $ch);
		else
			$out[$k] = array(0, 'The address is not allowed, or could not be found', 0);
	do
	{
		$state = curl_multi_exec($multi, $running);
		if ($running)
			curl_multi_select($multi, 0.5);
	}
	while ($running && $state === CURLM_OK);
	foreach ($handles as $k => $ch)
	{
		if (!$ch)
			continue;
		$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
		$raw = (string) curl_multi_getcontent($ch);
		$size = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
		$wait = preg_match('~^retry-after:\s*(\d+)~im', substr($raw, 0, $size), $m) ? (int) $m[1] : 0;
		$said = $code ? trim(preg_replace('~\s+~', ' ', strip_tags(substr($raw, $size, 2000)))) : curl_error($ch);
		if (!preg_match('//u', $said))
			$said = '';
		$out[$k] = array($code, mb_substr($said, 0, 200, 'UTF-8'), $wait);
		curl_multi_remove_handle($multi, $ch);
		// Not needed since PHP 8.0, and deprecated in 8.5.
		if (PHP_VERSION_ID < 80000)
			curl_close($ch);
	}
	curl_multi_close($multi);
	return $out;
}

/** Retry schedule after a failed attempt (seconds). Five attempts in all. */
function BSAPI_backoff($attempts)
{
	$steps = array(60, 300, 1800, 7200);
	return isset($steps[$attempts - 1]) ? $steps[$attempts - 1] : null;
}

/**
 * Delivers due webhooks. Called by the scheduled task, and for one delivery from
 * the admin's test and redeliver buttons (which work on a switched-off webhook too).
 *
 * Each webhook gets its events one at a time and in order, but up to eight
 * webhooks are served at once, so a slow one doesn't hold up the others.
 */
function BSAPI_deliver($limit = 50, $only_id = 0)
{
	global $smcFunc;
	$deadline = microtime(true) + 20;
	$jobs = array();
	foreach (BSAPI_rows('
		SELECT d.id_delivery, d.id_hook, d.event, d.payload, d.attempts, h.name, h.url, h.secret, h.format
		FROM {db_prefix}bsapi_deliveries AS d
			INNER JOIN {db_prefix}bsapi_hooks AS h ON (h.id_hook = d.id_hook)
		WHERE d.status = {string:pending}
			AND d.next_try <= {int:now}' . ($only_id ? '
			AND d.id_delivery = {int:only}' : '
			AND h.enabled = {int:yes}') . '
		ORDER BY d.id_delivery
		LIMIT {int:limit}',
		array('pending' => 'pending', 'now' => time(), 'yes' => 1, 'limit' => max(1, min(200, (int) $limit)), 'only' => (int) $only_id)) as $row)
		$jobs[(int) $row['id_hook']][] = $row;

	$sent = 0;
	while ($jobs && microtime(true) < $deadline)
	{
		$batch = array();
		$handles = array();
		foreach (array_slice($jobs, 0, 8, true) as $id => $list)
		{
			$j = array_shift($jobs[$id]);
			if (!$jobs[$id])
				unset($jobs[$id]);
			// Claim it, so only one runner sends a given delivery.
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsapi_deliveries
				SET status = {string:sending}, attempts = attempts + 1, sent_at = {int:now}
				WHERE id_delivery = {int:id} AND status = {string:pending}',
				array('sending' => 'sending', 'pending' => 'pending', 'now' => time(), 'id' => (int) $j['id_delivery'])
			);
			if (!$smcFunc['db_affected_rows']())
				continue;
			$batch[$id] = $j;
			$handles[$id] = BSAPI_request($j, $j['id_delivery'], $j['event'], $j['payload']);
		}
		if (!$batch)
			continue;
		foreach (BSAPI_send_all($handles) as $id => $result)
		{
			$ok = BSAPI_delivery_result($batch[$id], $result, (bool) $only_id);
			$sent += $ok ? 1 : 0;
			// Leave a webhook that isn't answering until next time.
			if (!$ok)
				unset($jobs[$id]);
		}
	}
	return $sent;
}

/** Records how a delivery went. */
function BSAPI_delivery_result($j, $result, $by_hand)
{
	global $smcFunc;
	list($code, $said, $wait) = $result;
	$attempts = (int) $j['attempts'] + 1;
	$ok = $code >= 200 && $code < 300;
	$limited = $code === 429;
	$next = 0;
	if ($limited)
	{
		// "Slow down" isn't a failure. Wait as long as we're asked to, without using up an attempt.
		$next = time() + max(5, min(3600, $wait ?: 60));
		$attempts--;
	}
	// A test is sent once: nobody wants it turning up again two hours later.
	elseif (!$ok && $j['event'] !== 'ping' && ($retry = BSAPI_backoff($attempts)))
		$next = time() + $retry;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_deliveries
		SET status = {string:status}, attempts = {int:attempts}, response_code = {int:code}, response = {string:said}, sent_at = {int:now}, next_try = {int:next}
		WHERE id_delivery = {int:id}',
		array('status' => $ok ? 'sent' : ($next ? 'pending' : 'failed'), 'attempts' => $attempts, 'code' => $code, 'said' => $ok ? '' : $said, 'now' => time(), 'next' => $next, 'id' => (int) $j['id_delivery'])
	);
	if ($limited)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsapi_deliveries
			SET next_try = {int:next}
			WHERE id_hook = {int:hook} AND status = {string:pending} AND next_try < {int:next}',
			array('next' => $next, 'hook' => (int) $j['id_hook'], 'pending' => 'pending')
		);
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_hooks
		SET last_status = {int:code}, last_sent = {int:now}' . ($ok ? ', fail_count = 0' : ($limited || $by_hand ? '' : ', fail_count = fail_count + 1')) . '
		WHERE id_hook = {int:id}',
		array('code' => $code, 'now' => time(), 'id' => (int) $j['id_hook'])
	);
	if ($ok || $limited || $by_hand)
		return $ok;

	// Switch off webhooks that keep failing, so a dead address can't fill the queue.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_hooks
		SET enabled = {int:no}
		WHERE id_hook = {int:id} AND fail_count >= {int:max} AND enabled = {int:yes}',
		array('no' => 0, 'yes' => 1, 'id' => (int) $j['id_hook'], 'max' => 25)
	);
	if ($smcFunc['db_affected_rows']())
	{
		BSAPI_refresh_listen();
		log_error('API & Webhooks: the webhook "' . trim(preg_replace('~[\x{10000}-\x{10FFFF}]~u', '', BSAPI_unhtml($j['name']))) . '" failed 25 times in a row and was switched off. Last answer: ' . ($code ? 'HTTP ' . $code : $said), 'general');
	}
	return false;
}

/** A delivery left on "sending" for 10 minutes was interrupted: try it again (receivers dedupe on X-BSAPI-Delivery). */
function BSAPI_recover()
{
	global $smcFunc;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_deliveries
		SET status = CASE WHEN attempts < {int:max} THEN {string:pending} ELSE {string:failed} END, next_try = {int:now}
		WHERE status = {string:sending} AND sent_at < {int:cutoff}',
		array('pending' => 'pending', 'failed' => 'failed', 'sending' => 'sending', 'now' => time(), 'cutoff' => time() - 600, 'max' => 5)
	);
}

/** Daily: old logs, old deliveries, and keys nobody can use any more. */
function BSAPI_tidy()
{
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_log WHERE logged_at < {int:cutoff}', array('cutoff' => time() - 14 * 86400));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_deliveries WHERE created_at < {int:cutoff} AND status IN ({array_string:done})', array('cutoff' => time() - 30 * 86400, 'done' => array('sent', 'failed')));
	// News that has waited a week for a switched-off webhook isn't news any more.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_deliveries
		SET status = {string:failed}
		WHERE status = {string:pending} AND created_at < {int:cutoff}',
		array('failed' => 'failed', 'pending' => 'pending', 'cutoff' => time() - 7 * 86400)
	);
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_rate WHERE win < {int:old}', array('old' => (int) floor(time() / 60) - 10));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_idem WHERE created_at < {int:cutoff}', array('cutoff' => time() - 86400));
	// Personal keys a member has revoked, or that ran out, go after 30 days without use.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsapi_keys
		WHERE kind = {string:member}
			AND last_used < {int:cutoff}
			AND created_at < {int:cutoff}
			AND (revoked = {int:yes} OR (expires_at > {int:never} AND expires_at < {int:cutoff}))',
		array('member' => 'member', 'cutoff' => time() - 30 * 86400, 'yes' => 1, 'never' => 0)
	);
	BSAPI_recover();
}
