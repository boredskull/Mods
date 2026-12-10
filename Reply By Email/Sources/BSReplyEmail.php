<?php
/**
 * Reply by Email 1.1.1 - BoredSkull
 *
 * Mailgun inbound bridge: members reply to forum topics by email. Replies are
 * queued for staff review (optional trusted auto-publish), and notification
 * emails can carry a private per-member, per-topic reply address.
 * Hooks only, no core edits.
 *
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('BSRBE_VERSION'))
	define('BSRBE_VERSION', '1.1.1');

class BSRBE_AdminException extends RuntimeException {}

/* =========================================================================
 * Settings and helpers
 * ====================================================================== */

function BSRBE_lang()
{
	static $done = false;
	if (!$done)
	{
		loadLanguage('BSReplyEmail');
		$done = true;
	}
}

function BSRBE_defaults()
{
	return array(
		'bsrbe_lifetime' => 30,
		'bsrbe_rate' => 20,
		'bsrbe_auto' => 0,
		'bsrbe_reject_spam' => 1,
		'bsrbe_require_auth' => 0,
		'bsrbe_autopublish_groups' => '',
		'bsrbe_alert' => 1,
		'bsrbe_count_posts' => 0,
		'bsrbe_notify' => 0,
		'bsrbe_retention' => 0,
		'bsrbe_reject_autoreply' => 1,
	);
}

function BSRBE_setting($key)
{
	global $modSettings;
	$defaults = BSRBE_defaults();
	return isset($modSettings[$key]) ? $modSettings[$key] : ($defaults[$key] ?? null);
}

function BSRBE_config()
{
	global $modSettings;
	return array(
		'enabled' => !empty($modSettings['bsrbe_enabled']),
		'domain' => strtolower(trim((string) ($modSettings['bsrbe_domain'] ?? ''))),
		'signing_key' => BSRBE_secret(),
		'lifetime' => max(1, min(365, (int) BSRBE_setting('bsrbe_lifetime'))),
		'rate' => max(1, min(200, (int) BSRBE_setting('bsrbe_rate'))),
		'auto' => !empty(BSRBE_setting('bsrbe_auto')),
		'reject_spam' => !empty(BSRBE_setting('bsrbe_reject_spam')),
		'require_auth' => !empty(BSRBE_setting('bsrbe_require_auth')),
		'autopublish_groups' => BSRBE_int_list(BSRBE_setting('bsrbe_autopublish_groups')),
		'alert' => !empty(BSRBE_setting('bsrbe_alert')),
		'count_posts' => !empty(BSRBE_setting('bsrbe_count_posts')),
		'notify' => !empty(BSRBE_setting('bsrbe_notify')),
		'retention' => max(0, min(3650, (int) BSRBE_setting('bsrbe_retention'))),
		'reject_autoreply' => !empty(BSRBE_setting('bsrbe_reject_autoreply')),
	);
}

function BSRBE_ready($cfg)
{
	return $cfg['enabled'] && BSRBE_valid_domain($cfg['domain']) && strlen($cfg['signing_key']) >= 32;
}

function BSRBE_int_list($value)
{
	$out = array();
	foreach (explode(',', (string) $value) as $v)
		if (preg_match('/^-?[0-9]{1,9}$/D', trim($v)))
			$out[] = (int) trim($v);
	return array_values(array_unique($out));
}

/** Removes settings rows outright (updateSettings() cannot store null). */
function BSRBE_drop_settings(array $keys)
{
	global $smcFunc, $modSettings;
	if (!$keys)
		return;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys' => array_values($keys)));
	foreach ($keys as $k)
		unset($modSettings[$k]);
	updateSettings(array('settings_updated' => time()));
}

function BSRBE_crypto_key()
{
	return hash_hmac('sha256', 'bsrbe-signing-key-v1', get_auth_secret(), true);
}

function BSRBE_encrypt($key)
{
	if (!function_exists('openssl_encrypt'))
		throw new RuntimeException('OpenSSL unavailable');
	$iv = random_bytes(12);
	$tag = '';
	$cipher = openssl_encrypt($key, 'aes-256-gcm', BSRBE_crypto_key(), OPENSSL_RAW_DATA, $iv, $tag, 'bsrbe-v1');
	if ($cipher === false || strlen($tag) !== 16)
		throw new RuntimeException('Encryption failed');
	return 'g1:' . base64_encode($iv . $tag . $cipher);
}

function BSRBE_secret()
{
	global $modSettings;
	$stored = (string) ($modSettings['bsrbe_signing_encrypted'] ?? '');
	if (strpos($stored, 'g1:') !== 0 || !function_exists('openssl_decrypt'))
		return '';
	$raw = base64_decode(substr($stored, 3), true);
	if ($raw === false || strlen($raw) < 29)
		return '';
	$key = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', BSRBE_crypto_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'bsrbe-v1');
	return is_string($key) ? $key : '';
}

/** Automatic route tokens are derived, never stored: a database leak alone does not reveal them. */
function BSRBE_auto_token($id_route)
{
	return substr(hash_hmac('sha256', 'bsrbe-auto-route|' . (int) $id_route, get_auth_secret()), 0, 48);
}

function BSRBE_error($code)
{
	if (function_exists('log_error'))
		log_error('Reply by Email: ' . $code, 'general');
}

function BSRBE_query($sql, $params = array())
{
	global $smcFunc;
	return $smcFunc['db_query']('', $sql, $params);
}

function BSRBE_one($sql, $params = array())
{
	global $smcFunc;
	$r = BSRBE_query($sql, $params);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ?: false;
}

function BSRBE_all($sql, $params = array())
{
	global $smcFunc;
	$r = BSRBE_query($sql, $params);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$rows[] = $row;
	$smcFunc['db_free_result']($r);
	return $rows;
}

function BSRBE_log($event, $details, $id = 0)
{
	global $smcFunc, $user_info;
	$smcFunc['db_insert']('', '{db_prefix}bsrbe_audit',
		array('event' => 'string-32', 'details' => 'string-255', 'id_submission' => 'int', 'id_actor' => 'int', 'created_at' => 'int'),
		array(substr($event, 0, 32), substr($details, 0, 255), (int) $id, (int) ($user_info['id'] ?? 0), time()),
		array('id_audit'));
	return true;
}

function BSRBE_hook($name, &$data)
{
	try
	{
		call_integration_hook($name, array(&$data));
	}
	catch (Throwable $e)
	{
		BSRBE_error('integration callback failed');
	}
}

/** BoredSkull ecosystem events (Auto Reactions / API), only when those mods are installed. */
function BSRBE_ecosystem($event, array $data, $bsar = null)
{
	try
	{
		if ($bsar !== null && function_exists('BSAR_emit'))
			BSAR_emit($bsar[0], $bsar[1], $bsar[2]);
		if (function_exists('BSAPI_event'))
			BSAPI_event($event, $data);
	}
	catch (Throwable $e)
	{
		BSRBE_error('ecosystem event failed');
	}
}

function BSRBE_email($value)
{
	return is_string($value) && strlen($value) <= 254 && filter_var($value, FILTER_VALIDATE_EMAIL) !== false ? strtolower($value) : '';
}

function BSRBE_integer($value)
{
	return (is_int($value) && $value > 0) || (is_string($value) && preg_match('/^[1-9][0-9]{0,9}$/D', $value)) ? (int) $value : 0;
}

function BSRBE_live_route($route, $now = null)
{
	return is_array($route) && (int) ($route['active'] ?? 0) === 1 && (int) ($route['expires_at'] ?? 0) > ($now ?? time());
}

function BSRBE_public_board($topic)
{
	return is_array($topic)
		&& (int) ($topic['locked'] ?? 1) === 0
		&& (int) ($topic['approved'] ?? 0) === 1
		&& (string) ($topic['redirect'] ?? $topic['board_redirect'] ?? '') === ''
		&& in_array(-1, array_map('intval', explode(',', (string) ($topic['member_groups'] ?? ''))), true)
		&& !in_array(-1, array_map('intval', explode(',', (string) ($topic['deny_member_groups'] ?? ''))), true);
}

function BSRBE_valid_domain($s)
{
	return is_string($s) && strlen($s) < 254 && preg_match('/^(?=.{1,253}$)[a-z0-9]+(?:[a-z0-9.-]*[a-z0-9])?\.[a-z]{2,}$/D', $s) && strpos($s, '..') === false;
}

function BSRBE_validate_webhook($post, $key, $now = null)
{
	if (!is_array($post) || !is_string($key) || strlen($key) < 32 || strlen($key) > 512)
		return false;
	foreach (array('timestamp', 'token', 'signature') as $f)
		if (!isset($post[$f]) || !is_string($post[$f]))
			return false;
	if (!preg_match('/^[0-9]{10}$/D', $post['timestamp']) || !preg_match('/^[a-f0-9]{64}$/Di', $post['signature']) || !preg_match('/^[a-zA-Z0-9._~+\/-]{12,128}$/D', $post['token']))
		return false;
	$now = $now ?? time();
	if (abs($now - (int) $post['timestamp']) > 300)
		return false;
	return hash_equals(hash_hmac('sha256', $post['timestamp'] . $post['token'], $key), strtolower($post['signature']));
}

function BSRBE_unicode_prefix($s, $limit)
{
	if (!is_string($s) || !preg_match('//u', $s) || strlen($s) > 8192)
		return '';
	preg_match('/^.{0,' . (int) $limit . '}/us', $s, $m);
	return $m[0] ?? '';
}

/* =========================================================================
 * Reply text extraction
 * ====================================================================== */

/** Attribution / separator lines that start the quoted original. */
function BSRBE_cut_line(array $lines, $i)
{
	$line = rtrim($lines[$i]);
	$next = rtrim($lines[$i + 1] ?? '');
	if (preg_match('/^\s*##-.*-##\s*$/u', $line))
		return true;
	if (preg_match('/^\s*(?:On|Le|Am|El|Op|Il|Em)\s.{4,200}(?:wrote|a écrit|schrieb|escribió|schreef|ha scritto|escreveu)[^:]{0,120}:\s*$/iu', $line))
		return true;
	// Gmail wraps long attributions: "On Mon, ... Alice <" / "alice@example.com> wrote:"
	if (preg_match('/^\s*On\s.{4,200}$/u', $line) && preg_match('/^.{0,160}\bwrote:\s*$/u', $next))
		return true;
	if (preg_match('/^\s*-{2,}\s*(?:Original Message|Forwarded message)\s*-{2,}/iu', $line) || preg_match('/^\s*_{20,}\s*$/', $line))
		return true;
	if (preg_match('/^\s*\*?From:\*?\s/u', $line))
		for ($j = $i + 1; $j <= $i + 4 && isset($lines[$j]); $j++)
			if (preg_match('/^\s*\*?(?:Sent|Date|To|Subject):\*?\s/u', $lines[$j]))
				return true;
	return false;
}

function BSRBE_is_signature($line)
{
	$line = rtrim($line);
	return $line === '--' || preg_match('/^\s*(?:Sent from my\s|Get Outlook for\s|Sent from Mail for\s)/iu', $line);
}

function BSRBE_trim_body($body)
{
	if (!is_string($body) || strlen($body) > 131072 || !preg_match('//u', $body))
		return '';
	$body = str_replace(array("\r\n", "\r"), "\n", $body);
	$body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\xE2\x80[\x8B-\x8F\xAA-\xAE]|\xE2\x81[\xA6-\xA9]/', '', $body);
	$lines = explode("\n", $body);

	// Top-posted reply: everything above the first attribution/separator/signature.
	$out = array();
	foreach ($lines as $i => $line)
	{
		if (BSRBE_cut_line($lines, $i) || BSRBE_is_signature($line))
			break;
		if (!preg_match('/^\s*>/', $line))
			$out[] = $line;
	}
	$text = trim(implode("\n", $out));

	// Bottom-posted or inline reply: drop attributions and quoted lines, keep the rest.
	if ($text === '')
	{
		$out = array();
		foreach ($lines as $i => $line)
		{
			if (BSRBE_is_signature($line))
				break;
			if (BSRBE_cut_line($lines, $i) || preg_match('/^\s*>/', $line))
				continue;
			$out[] = $line;
		}
		$text = trim(preg_replace("/\n{3,}/", "\n\n", implode("\n", $out)));
	}
	return preg_match_all('/[\s\S]/u', $text) <= 12000 ? $text : '';
}

/**
 * Mailgun authentication results. Only trusted when Mailgun's own header appears
 * exactly once (a sender could add a forged copy of the header to their mail).
 */
function BSRBE_auth_signals($post)
{
	$names = array('spf' => 'x-mailgun-spf', 'dkim' => 'x-mailgun-dkim-check-result', 'spam' => 'x-mailgun-sflag');
	$seen = array();
	if (isset($post['message-headers']) && is_string($post['message-headers']) && strlen($post['message-headers']) < 262144)
	{
		$json = json_decode($post['message-headers'], true);
		if (is_array($json))
			foreach ($json as $h)
				if (is_array($h) && count($h) === 2 && is_string($h[0] ?? null) && is_string($h[1] ?? null))
					$seen[strtolower(trim($h[0]))][] = strtolower(trim($h[1]));
	}
	$out = array();
	foreach ($names as $k => $name)
	{
		$value = 'none';
		if (isset($seen[$name]) && count($seen[$name]) === 1 && preg_match('/^[a-z]{1,12}$/D', $seen[$name][0]))
		{
			$value = $seen[$name][0];
			// A separately posted field must agree with the header list.
			foreach ($post as $field => $v)
				if (is_string($field) && strtolower($field) === $name && (!is_string($v) || strtolower(trim($v)) !== $value))
					$value = 'none';
		}
		$out[$k] = $value;
	}
	return $out;
}

/** Every header Mailgun reported, lower-cased name => list of values (raw case). */
function BSRBE_headers($post)
{
	$out = array();
	if (isset($post['message-headers']) && is_string($post['message-headers']) && strlen($post['message-headers']) < 262144)
	{
		$json = json_decode($post['message-headers'], true);
		if (is_array($json))
			foreach ($json as $h)
				if (is_array($h) && count($h) === 2 && is_string($h[0] ?? null) && is_string($h[1] ?? null))
					$out[strtolower(trim($h[0]))][] = trim($h[1]);
	}
	return $out;
}

/** The email's own Message-ID (the same on every Mailgun retry, unlike the webhook token). */
function BSRBE_message_id($post)
{
	$id = '';
	foreach ($post as $field => $v)
		if (is_string($field) && strtolower($field) === 'message-id' && is_string($v))
		{
			$id = $v;
			break;
		}
	if ($id === '')
	{
		$h = BSRBE_headers($post);
		$id = $h['message-id'][0] ?? '';
	}
	$id = trim($id);
	return preg_match('/^<?([^\s<>]{3,250})>?$/D', $id, $m) ? strtolower($m[1]) : '';
}

/**
 * Out-of-office and other automatic replies (RFC 3834 and the common vendor headers).
 * A forged header can only get mail rejected, never accepted, so no trust is needed here.
 */
function BSRBE_is_auto_reply($post)
{
	$h = BSRBE_headers($post);
	foreach ($post as $field => $v)
		if (is_string($field) && is_string($v) && preg_match('/^(?:auto-submitted|x-autoreply|x-autorespond|x-autoresponder|precedence|x-precedence)$/i', $field))
			$h[strtolower($field)][] = trim($v);
	foreach ($h['auto-submitted'] ?? array() as $v)
		if (strtolower($v) !== 'no')
			return true;
	foreach (array('x-autoreply', 'x-autorespond', 'x-autoresponder') as $name)
		if (!empty($h[$name]))
			return true;
	foreach (array_merge($h['precedence'] ?? array(), $h['x-precedence'] ?? array()) as $v)
		if (in_array(strtolower($v), array('bulk', 'junk', 'list', 'auto_reply'), true))
			return true;
	$subject = isset($post['subject']) && is_string($post['subject']) ? $post['subject'] : '';
	return (bool) preg_match('/^\s*(?:auto(?:matic)?[ -]?reply|auto:|out of (?:the )?office|abwesenheit|réponse automatique|respuesta automática|risposta automatica|automatisch antwoord|autosvar)/iu', $subject);
}

function BSRBE_auth_string(array $a)
{
	return 'spf=' . $a['spf'] . ';dkim=' . $a['dkim'] . ';spam=' . $a['spam'];
}

function BSRBE_auth_parse($s)
{
	$out = array('spf' => 'none', 'dkim' => 'none', 'spam' => 'none');
	foreach (explode(';', (string) $s) as $part)
		if (preg_match('/^(spf|dkim|spam)=([a-z]{1,12})$/D', $part, $m))
			$out[$m[1]] = $m[2];
	return $out;
}

function BSRBE_auth_trusted(array $a)
{
	return $a['spf'] === 'pass' && $a['dkim'] === 'pass' && $a['spam'] === 'no';
}

/* =========================================================================
 * Eligibility
 * ====================================================================== */

function BSRBE_member($id)
{
	return BSRBE_one('SELECT id_member, real_name, email_address, is_activated, id_group, id_post_group, additional_groups, warning, member_ip, member_ip2 FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => (int) $id));
}

function BSRBE_member_groups($m)
{
	$extra = empty($m['additional_groups']) ? array() : array_map('intval', explode(',', (string) $m['additional_groups']));
	return array_values(array_unique(array_diff(array_merge(array((int) $m['id_group'], (int) $m['id_post_group']), $extra), array(-1, 3))));
}

function BSRBE_topic($id)
{
	return BSRBE_one('SELECT t.id_topic, t.id_board, t.id_member_started, t.locked, t.approved, b.redirect, b.member_groups, b.deny_member_groups, b.count_posts, f.subject
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			INNER JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		WHERE t.id_topic = {int:id}', array('id' => (int) $id));
}

function BSRBE_publication_allowed($m, $t)
{
	global $modSettings, $user_info, $sourcedir;
	if (!$m || !BSRBE_public_board($t) || (int) $m['is_activated'] !== 1)
		return false;
	foreach (array('warning_mute', 'warning_moderate') as $setting)
		if (!empty($modSettings[$setting]) && (int) $m['warning'] >= (int) $modSettings[$setting])
			return false;
	$conditions = array('bi.id_member = m.id_member', 'm.email_address LIKE bi.email_address', 'm.member_ip BETWEEN bi.ip_low AND bi.ip_high', 'm.member_ip2 BETWEEN bi.ip_low AND bi.ip_high');
	$params = array('member' => (int) $m['id_member'], 'now' => time());
	if (empty($modSettings['disableHostnameLookup']))
		foreach (array('member_ip', 'member_ip2') as $k)
		{
			$ip = inet_dtop($m[$k]);
			if (filter_var($ip, FILTER_VALIDATE_IP))
			{
				$host = host_from_ip($ip);
				if (is_string($host) && $host !== '')
				{
					$conditions[] = '{string:' . $k . '} LIKE bi.hostname';
					$params[$k] = $host;
				}
			}
		}
	$ban = BSRBE_one('SELECT bi.id_ban FROM {db_prefix}ban_items AS bi
			JOIN {db_prefix}ban_groups AS bg ON (bg.id_ban_group = bi.id_ban_group)
			JOIN {db_prefix}members AS m ON (m.id_member = {int:member})
		WHERE (bg.expire_time IS NULL OR bg.expire_time > {int:now})
			AND (bg.cannot_access = 1 OR bg.cannot_login = 1 OR bg.cannot_post = 1)
			AND (' . implode(' OR ', $conditions) . ') LIMIT 1', $params);
	if ($ban)
		return false;
	$groups = BSRBE_member_groups($m);
	require_once($sourcedir . '/Security.php');
	$saved = $user_info;
	try
	{
		$visibility = build_query_board((int) $m['id_member']);
		$user_info = array_merge($visibility, array('id' => (int) $m['id_member'], 'groups' => $groups, 'is_admin' => in_array(1, $groups, true), 'is_guest' => false, 'permissions' => array()));
		$allowed = boardsAllowedTo('post_reply_any', true);
		if ((int) $t['id_member_started'] === (int) $m['id_member'])
			$allowed = array_merge($allowed, boardsAllowedTo('post_reply_own', true));
		$allowed = array_map('intval', $allowed);
		return in_array(0, $allowed, true) || in_array((int) $t['id_board'], $allowed, true);
	}
	finally
	{
		$user_info = $saved;
	}
}

function BSRBE_reply_subject($stored)
{
	global $smcFunc;
	// Topic subject is already escaped; use SMF entity-aware character handling.
	$subject = 'Re: ' . preg_replace('/^(?:Re:\s*)+/i', '', (string) $stored);
	$subject = str_replace(array("\r", "\n", "\t"), '', $subject);
	$limit = 100;
	do
		$result = $smcFunc['substr']($subject, 0, $limit--);
	while (preg_match_all('/./us', $result) > 255 && $limit > 0);
	return $result;
}

/* =========================================================================
 * Inbound webhook
 * ====================================================================== */

function BSRBE_ingest($post, $cfg)
{
	global $smcFunc;
	if (empty($cfg['enabled']) || !BSRBE_valid_domain($cfg['domain']) || !BSRBE_validate_webhook($post, $cfg['signing_key']))
		return array(406, 'rejected');
	$cfg += BSRBE_config();

	$recipient = BSRBE_email($post['recipient'] ?? null);
	$sender = BSRBE_email($post['sender'] ?? null);
	if (!$recipient || !$sender)
		return array(406, 'invalid address');
	$at = explode('@', $recipient);
	if (count($at) !== 2 || $at[1] !== $cfg['domain'] || !preg_match('/^reply-([a-f0-9]{48})$/D', $at[0], $m))
		return array(406, 'invalid route');

	$auth = BSRBE_auth_signals($post);
	if ($cfg['reject_spam'] && $auth['spam'] === 'yes')
		return array(406, 'spam rejected');
	if ($cfg['reject_autoreply'] && BSRBE_is_auto_reply($post))
		return array(406, 'automatic reply ignored');
	if ($cfg['require_auth'] && $auth['spf'] !== 'pass' && $auth['dkim'] !== 'pass')
		return array(406, 'sender authentication failed');

	$body = '';
	if (isset($post['stripped-text']) && is_string($post['stripped-text']))
		$body = BSRBE_trim_body($post['stripped-text']);
	if ($body === '' && isset($post['body-plain']))
		$body = BSRBE_trim_body($post['body-plain']);
	$subject = isset($post['subject']) && is_string($post['subject']) && preg_match('//u', $post['subject']) ? BSRBE_unicode_prefix($post['subject'], 200) : 'Email reply';
	if ($body === '')
		return array(406, 'empty or oversized reply');
	if (!empty($post['attachment-count']) || !empty($post['Attachments']))
		return array(406, 'attachments unsupported');

	$route = BSRBE_one('SELECT id_route, id_topic, id_member, sender_email, expires_at, active FROM {db_prefix}bsrbe_routes WHERE token_hash = {string:hash} LIMIT 1', array('hash' => hash('sha256', $m[1])));
	if (!BSRBE_live_route($route) || !hash_equals(strtolower($route['sender_email']), $sender))
		return array(406, 'route unavailable');
	$member = BSRBE_member((int) $route['id_member']);
	if (!$member || (int) $member['is_activated'] !== 1 || !hash_equals(strtolower($member['email_address']), $sender))
		return array(406, 'account mismatch');
	$topic = BSRBE_one('SELECT t.id_topic, t.locked, t.approved, b.redirect AS board_redirect, b.member_groups, b.deny_member_groups FROM {db_prefix}topics AS t INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board) WHERE t.id_topic = {int:id} LIMIT 1', array('id' => (int) $route['id_topic']));
	if (!BSRBE_public_board($topic))
		return array(406, 'topic unavailable');

	// A signed webhook confirms Mailgun delivery, not the human sender's identity.
	// Mailgun signs every retry afresh, so duplicates are recognised by the email's Message-ID
	// (per address); the webhook token is still recorded so a signed request can't be replayed.
	$token_hash = hash('sha256', $post['token']);
	$message_id = BSRBE_message_id($post);
	$delivery = $message_id !== '' ? hash('sha256', 'msgid|' . (int) $route['id_route'] . '|' . $message_id) : $token_hash;
	$open = false;
	$new = 0;
	try
	{
		if (!$smcFunc['db_transaction']('begin'))
			return array(503, 'retry later');
		$open = true;
		$locked = BSRBE_one('SELECT active, expires_at, sender_email FROM {db_prefix}bsrbe_routes WHERE id_route = {int:id} FOR UPDATE', array('id' => (int) $route['id_route']));
		if (!BSRBE_live_route($locked) || !hash_equals(strtolower($locked['sender_email']), $sender))
		{
			$smcFunc['db_transaction']('rollback');
			$open = false;
			return array(406, 'route unavailable');
		}
		if (BSRBE_one('SELECT id_submission FROM {db_prefix}bsrbe_submissions WHERE delivery_hash = {string:hash} OR webhook_token = {string:token} LIMIT 1', array('hash' => $delivery, 'token' => $token_hash)))
		{
			$smcFunc['db_transaction']('rollback');
			$open = false;
			return array(200, 'accepted');
		}
		$count = BSRBE_one('SELECT COUNT(*) AS total FROM {db_prefix}bsrbe_submissions WHERE id_route = {int:route} AND created_at > {int:cutoff}', array('route' => (int) $route['id_route'], 'cutoff' => time() - 3600));
		if (!$count)
			throw new RuntimeException('Rate count failed');
		if ((int) $count['total'] >= $cfg['rate'])
		{
			$smcFunc['db_transaction']('rollback');
			$open = false;
			return array(406, 'route rate limit');
		}
		$smcFunc['db_insert']('ignore', '{db_prefix}bsrbe_submissions',
			array('id_route' => 'int', 'delivery_hash' => 'string-64', 'subject' => 'string-255', 'body' => 'string', 'status' => 'string-16', 'created_at' => 'int', 'id_message' => 'int', 'claimed_at' => 'int', 'auth' => 'string-64', 'webhook_token' => 'string-64'),
			array((int) $route['id_route'], $delivery, $subject, $body, 'pending', time(), 0, 0, BSRBE_auth_string($auth), $token_hash),
			array('id_submission'));
		$inserted = (int) $smcFunc['db_affected_rows']();
		$saved = BSRBE_one('SELECT id_submission FROM {db_prefix}bsrbe_submissions WHERE delivery_hash = {string:hash} LIMIT 1', array('hash' => $delivery));
		if (!$saved)
			throw new RuntimeException('Submission missing');
		if ($inserted > 0)
			BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET uses = uses + 1, last_used = {int:now} WHERE id_route = {int:id}', array('now' => time(), 'id' => (int) $route['id_route']));
		if (!$smcFunc['db_transaction']('commit'))
			throw new RuntimeException('Commit failed');
		$open = false;
	}
	catch (Throwable $e)
	{
		if ($open)
			$smcFunc['db_transaction']('rollback');
		BSRBE_error('ingest database failure');
		return array(503, 'retry later');
	}

	if ($inserted > 0)
	{
		$new = (int) $saved['id_submission'];
		try
		{
			BSRBE_log('received', 'Mailgun signed inbound delivery (' . BSRBE_auth_string($auth) . ')', $new);
		}
		catch (Throwable $e)
		{
			BSRBE_error('audit logging failure');
		}
		$event = array('id_submission' => $new, 'id_topic' => (int) $route['id_topic']);
		BSRBE_hook('integrate_bsrbe_received', $event);
		BSRBE_ecosystem('reply_email.received', array('submission' => $new, 'topic' => (int) $route['id_topic'], 'member' => (int) $route['id_member']));

		// Optional trusted auto-publish: SPF + DKIM pass, not spam, member in a chosen group.
		if ($cfg['autopublish_groups'] && BSRBE_auth_trusted($auth) && array_intersect(BSRBE_member_groups($member), $cfg['autopublish_groups']))
		{
			try
			{
				$result = BSRBE_publish($new, null, true);
				if (!$result[0])
					BSRBE_log('auto_skipped', 'Auto-publish not possible: ' . $result[1], $new);
			}
			catch (Throwable $e)
			{
				BSRBE_error('auto-publish failed, submission ' . $new);
			}
		}
	}
	return array(200, 'accepted');
}

/* =========================================================================
 * Publishing and rejecting
 * ====================================================================== */

/**
 * Publishes a pending submission. Returns array(true, id_msg) or array(false, txt key).
 * A failure after the claim leaves the submission in "publishing" for manual reconciliation.
 */
function BSRBE_publish($id, $edited = null, $auto = false)
{
	global $smcFunc, $modSettings, $sourcedir, $user_info;
	$cfg = BSRBE_config();
	$s = BSRBE_one('SELECT s.*, r.id_topic, r.id_member, r.sender_email, r.active AS route_active, r.expires_at AS route_expires
		FROM {db_prefix}bsrbe_submissions AS s JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
		WHERE s.id_submission = {int:id}', array('id' => (int) $id));
	if (!$s || $s['status'] !== 'pending')
		return array(false, 'bsrbe_error_15');
	if (!$cfg['enabled'])
		return array(false, 'bsrbe_error_16');
	$t = BSRBE_topic((int) $s['id_topic']);
	$m = BSRBE_member((int) $s['id_member']);
	if (!BSRBE_live_route(array('active' => $s['route_active'], 'expires_at' => $s['route_expires'])) || !BSRBE_public_board($t) || !$m || (int) $m['is_activated'] !== 1 || !hash_equals(strtolower($m['email_address']), strtolower($s['sender_email'])))
		return array(false, 'bsrbe_error_18');
	if (!BSRBE_publication_allowed($m, $t))
		return array(false, 'bsrbe_error_19');

	$raw = $edited === null ? $s['body'] : $edited;
	if (!is_string($raw) || strlen($raw) > 131072 || !preg_match('//u', $raw))
		return array(false, 'bsrbe_error_20');
	$raw = trim(str_replace(array("\r\n", "\r"), "\n", $raw));
	if ($raw === '')
		return array(false, 'bsrbe_error_empty');
	$was_edited = $edited !== null && $raw !== trim($s['body']);

	require_once($sourcedir . '/Subs-Post.php');
	$body = $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
	// Plain email text: neutralise BBCode so nothing embeds unexpectedly.
	$body = str_replace(array('[', ']'), array('&#91;', '&#93;'), $body);
	preparsecode($body);
	if ($body === '' || strlen($body) > 65534 || (!empty($modSettings['max_messageLength']) && $smcFunc['strlen']($body) > (int) $modSettings['max_messageLength']))
		return array(false, 'bsrbe_error_20');
	$reply_subject = BSRBE_reply_subject($t['subject']);

	// Claim before createPost to avoid duplicate publication on concurrent requests.
	BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET status = {string:claim}, claimed_at = {int:now}, reviewed_by = {int:actor}, reviewed_at = {int:now} WHERE id_submission = {int:id} AND status = {string:pending}',
		array('claim' => 'publishing', 'id' => (int) $id, 'pending' => 'pending', 'now' => time(), 'actor' => $auto ? 0 : (int) ($user_info['id'] ?? 0)));
	if (!$smcFunc['db_affected_rows']())
		return array(false, 'bsrbe_error_21');

	try
	{
		$msg = array('subject' => $reply_subject, 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => false, 'approved' => 1, 'send_notifications' => $cfg['notify']);
		$topic = array('id' => (int) $t['id_topic'], 'board' => (int) $t['id_board'], 'mark_as_read' => false);
		$poster = array('id' => (int) $m['id_member'], 'name' => $m['real_name'], 'email' => $smcFunc['htmlspecialchars']($m['email_address'], ENT_QUOTES), 'ip' => '0.0.0.0',
			'update_post_count' => $cfg['count_posts'] && empty($t['count_posts']));
		if (!createPost($msg, $topic, $poster) || empty($msg['id']))
			throw new RuntimeException('Post creation failed');
		BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET status = {string:status}, id_message = {int:msg} WHERE id_submission = {int:id} AND status = {string:old}',
			array('status' => 'published', 'msg' => (int) $msg['id'], 'id' => (int) $id, 'old' => 'publishing'));
		if (!$smcFunc['db_affected_rows']())
			throw new RuntimeException('Publication status not recorded');
	}
	catch (Throwable $e)
	{
		BSRBE_error('publication uncertain, submission ' . (int) $id);
		return array(false, 'bsrbe_notice_6');
	}

	try
	{
		BSRBE_log($auto ? 'auto_published' : 'published', ($auto ? 'Trusted sender auto-published' : 'Staff published email reply') . ($was_edited ? ' with staff edits' : '') . ' as message ' . (int) $msg['id'], $id);
		if ($cfg['alert'] && !$auto)
			BSRBE_alert((int) $m['id_member'], (int) $t['id_topic'], 'published', $t['subject'], (int) $msg['id']);
		$event = array('id_submission' => (int) $id, 'id_topic' => (int) $t['id_topic'], 'id_msg' => (int) $msg['id'], 'id_member' => (int) $m['id_member'], 'auto' => (bool) $auto);
		BSRBE_hook('integrate_bsrbe_published', $event);
		BSRBE_ecosystem('reply_email.published',
			array('board' => (int) $t['id_board'], 'topic' => (int) $t['id_topic'], 'message' => (int) $msg['id'], 'member' => (int) $m['id_member'], 'auto' => (bool) $auto),
			array('bsrbe_published', 'bsrbe:' . (int) $id, array('member' => (int) $m['id_member'], 'topic' => (int) $t['id_topic'], 'board' => (int) $t['id_board'], 'message' => (int) $msg['id'], 'value' => 1)));
	}
	catch (Throwable $e)
	{
		BSRBE_error('post-publication follow-up failed, submission ' . (int) $id);
	}
	return array(true, (int) $msg['id']);
}

function BSRBE_reject($id, $reason = '')
{
	global $smcFunc, $user_info;
	$reason = BSRBE_unicode_prefix(trim(str_replace(array("\r", "\n"), ' ', (string) $reason)), 200);
	$s = BSRBE_one('SELECT s.id_submission, s.status, r.id_member, r.id_topic, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_submissions AS s
			JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		WHERE s.id_submission = {int:id}', array('id' => (int) $id));
	if (!$s || $s['status'] !== 'pending')
		return false;
	BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET status = {string:status}, note = {string:note}, reviewed_by = {int:actor}, reviewed_at = {int:now} WHERE id_submission = {int:id} AND status = {string:pending}',
		array('status' => 'rejected', 'note' => $reason, 'actor' => (int) ($user_info['id'] ?? 0), 'now' => time(), 'id' => (int) $id, 'pending' => 'pending'));
	if (!$smcFunc['db_affected_rows']())
		return false;
	BSRBE_log('rejected', 'Staff rejected inbound email' . ($reason !== '' ? ': ' . $reason : ''), $id);
	if (BSRBE_config()['alert'] && $s['topic_subject'] !== null)
		BSRBE_alert((int) $s['id_member'], (int) $s['id_topic'], 'rejected', $s['topic_subject'], 0, $reason);
	return true;
}

function BSRBE_alert($member, $topic, $action, $subject, $msg = 0, $reason = '')
{
	global $smcFunc, $user_info;
	if ($member <= 0)
		return;
	$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
		array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
		array(time(), $member, (int) ($user_info['id'] ?? 0), (string) ($user_info['name'] ?? ''), 'bsrbe', $topic, $action, 0,
			json_encode(array('subject' => un_htmlspecialchars((string) $subject), 'topic' => $topic, 'msg' => $msg, 'reason' => $reason))),
		array('id_alert'));
	updateMemberData($member, array('alerts' => '+'));
}

/* =========================================================================
 * Automatic reply addresses in topic notification emails
 * ====================================================================== */

/** Returns an existing (or new) automatic route token for this member and topic. */
function BSRBE_auto_route($member, $topic, $email, $lifetime)
{
	global $smcFunc;
	$now = time();
	$existing = BSRBE_one('SELECT id_route FROM {db_prefix}bsrbe_routes
		WHERE id_member = {int:m} AND id_topic = {int:t} AND origin = {string:auto} AND active = 1 AND sender_email = {string:email} AND expires_at > {int:soon}
		ORDER BY expires_at DESC LIMIT 1', array('m' => $member, 't' => $topic, 'auto' => 'auto', 'email' => $email, 'soon' => $now + 3 * 86400));
	if ($existing)
		return BSRBE_auto_token((int) $existing['id_route']);

	$smcFunc['db_insert']('', '{db_prefix}bsrbe_routes',
		array('id_member' => 'int', 'id_topic' => 'int', 'sender_email' => 'string-254', 'token_hash' => 'string-64', 'expires_at' => 'int', 'active' => 'int', 'created_at' => 'int', 'origin' => 'string-8', 'uses' => 'int', 'last_used' => 'int'),
		array($member, $topic, $email, hash('sha256', 'pending|' . bin2hex(random_bytes(16))), $now + $lifetime * 86400, 1, $now, 'auto', 0, 0),
		array('id_route'));
	$id = (int) $smcFunc['db_insert_id']('{db_prefix}bsrbe_routes', 'id_route');
	if ($id <= 0)
		return '';
	$token = BSRBE_auto_token($id);
	BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET token_hash = {string:hash} WHERE id_route = {int:id}', array('hash' => hash('sha256', $token), 'id' => $id));
	return $token;
}

/**
 * integrate_outgoing_email: adds a private Reply-To to single-recipient topic
 * notifications. Always returns true; it never blocks mail.
 */
function BSRBE_outgoing_email(&$subject, &$message, &$headers, &$to_array)
{
	global $txt;
	try
	{
		$cfg = BSRBE_config();
		if (!$cfg['auto'] || !BSRBE_ready($cfg) || !is_array($to_array) || count($to_array) !== 1 || !is_string($headers) || !is_string($message))
			return true;
		// SMF topic notifications carry Message-ID <md5-m123@...> or <md5-t123@...>.
		if (!preg_match('/^Message-ID:\s*<[0-9a-f]{32}-([mt])([0-9]{1,10})@/mi', $headers, $mid))
			return true;
		// The notification must link exactly one topic.
		preg_match_all('/[?;&]topic=([0-9]{1,10})/', $message, $links);
		$topics = array_values(array_unique(array_map('intval', $links[1])));
		if (count($topics) !== 1)
			return true;
		$topic = $topics[0];
		$number = (int) $mid[2];
		if ($number !== $topic && ($mid[1] !== 'm' || !BSRBE_one('SELECT id_msg FROM {db_prefix}messages WHERE id_msg = {int:msg} AND id_topic = {int:t}', array('msg' => $number, 't' => $topic))))
			return true;
		$email = BSRBE_email(trim((string) reset($to_array)));
		if ($email === '')
			return true;
		// LOWER() so mixed-case addresses match on PostgreSQL too (MySQL compares case-insensitively anyway).
		$members = BSRBE_all('SELECT id_member, email_address, is_activated FROM {db_prefix}members WHERE LOWER(email_address) = {string:e} LIMIT 2', array('e' => $email));
		$member = count($members) === 1 ? $members[0] : false;
		if (!$member || (int) $member['is_activated'] !== 1 || strtolower($member['email_address']) !== $email || BSRBE_opted_out((int) $member['id_member']))
			return true;
		$t = BSRBE_one('SELECT t.id_topic, t.locked, t.approved, b.redirect, b.member_groups, b.deny_member_groups FROM {db_prefix}topics AS t INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board) WHERE t.id_topic = {int:id}', array('id' => $topic));
		if (!BSRBE_public_board($t))
			return true;
		$token = BSRBE_auto_route((int) $member['id_member'], $topic, $email, $cfg['lifetime']);
		if ($token === '')
			return true;

		$eol = strpos($headers, "\r\n") !== false ? "\r\n" : "\n";
		$headers = preg_replace('/^Reply-To:[^\n]*\n?/mi', '', $headers);
		if ($headers !== '' && substr($headers, -1) !== "\n")
			$headers .= $eol;
		$headers .= 'Reply-To: <reply-' . $token . '@' . $cfg['domain'] . '>' . $eol;

		// Plain-text notifications get a cut marker so quoted copies are trimmed.
		if (!preg_match('/<(?:html|body|br|p|div|table)\b/i', $message))
		{
			BSRBE_lang();
			$beol = strpos($message, "\r\n") !== false ? "\r\n" : "\n";
			$message = '##- ' . ($txt['bsrbe_mail_marker'] ?? 'Reply above this line to post in the topic (staff review may apply)') . ' -##' . $beol . $beol . $message;
		}
	}
	catch (Throwable $e)
	{
		BSRBE_error('reply address could not be added');
	}
	return true;
}

/* =========================================================================
 * SMF hooks
 * ====================================================================== */

function BSRBE_actions(&$actions)
{
	$actions['bsreplyemail'] = array('BSReplyEmail.php', 'BSRBE_action');
}

/**
 * ?action=bsreplyemail: admins go to the admin page; reviewers get the queue here, because the
 * Moderation Center refuses members who only have "Review emailed replies".
 */
function BSRBE_action()
{
	global $scripturl, $context, $txt;
	isAllowedTo(array('admin_forum', 'bsrbe_review'));
	if (allowedTo('admin_forum'))
		redirectexit('action=admin;area=modsettings;sa=bsreplyemail');
	BSRBE_review_page($scripturl . '?action=bsreplyemail');
	$context['linktree'][] = array('url' => $scripturl . '?action=bsreplyemail', 'name' => $txt['bsrbe_mod_label']);
}

/** integrate_menu_buttons: reviewers who can't open the Moderation Center get a menu link to the queue. */
function BSRBE_menu_buttons(&$buttons)
{
	global $context, $txt, $scripturl, $modSettings;
	if (empty($modSettings['bsrbe_enabled']) || !empty($context['user']['is_guest']) || !empty($context['allow_moderation_center']) || allowedTo('admin_forum') || !allowedTo('bsrbe_review'))
		return;
	BSRBE_lang();
	$button = array('bsreplyemail' => array('title' => $txt['bsrbe_mod_label'], 'href' => $scripturl . '?action=bsreplyemail', 'show' => true,
		'icon' => 'mail', 'sub_buttons' => array()));
	$out = array();
	foreach ($buttons as $key => $b)
	{
		if ($key === 'mlist')
			$out += $button;
		$out[$key] = $b;
	}
	$buttons = $out + $button;
}

/* =========================================================================
 * Members: their own reply addresses
 * ====================================================================== */

function BSRBE_opted_out($member)
{
	return (bool) BSRBE_one('SELECT value FROM {db_prefix}themes WHERE id_member = {int:m} AND id_theme = {int:theme} AND variable = {string:v} AND value = {string:on}',
		array('m' => (int) $member, 'theme' => 1, 'v' => 'bsrbe_optout', 'on' => '1'));
}

/** integrate_profile_areas */
function BSRBE_profile_areas(&$areas)
{
	global $txt, $modSettings;
	if (empty($modSettings['bsrbe_enabled']) || !isset($areas['edit_profile']))
		return;
	BSRBE_lang();
	$areas['edit_profile']['areas']['bsreplyemail'] = array('label' => $txt['bsrbe_name'], 'file' => 'BSReplyEmail.php', 'function' => 'BSRBE_profile',
		'icon' => 'mail', 'permission' => array('own' => array('is_not_guest'), 'any' => array('admin_forum')));
}

/** Profile › Modify Profile › Reply by Email: a member's live addresses, recent emailed replies and opt-out. */
function BSRBE_profile($memID)
{
	global $context, $txt, $user_info, $scripturl, $smcFunc;
	$memID = (int) $memID;
	if (!empty($user_info['is_guest']) || ($memID !== (int) $user_info['id'] && !allowedTo('admin_forum')))
		fatal_lang_error('no_access', false);
	BSRBE_lang();
	loadTemplate('BSReplyEmail');
	loadCSSFile('bsreplyemail.css', array('minimize' => true, 'default_theme' => true), 'smf_bsreplyemail');
	$context['bsrbe_url'] = $scripturl . '?action=profile;u=' . $memID . ';area=bsreplyemail';
	$context['bsrbe_notice'] = '';
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['bsrbe_do']) && is_string($_POST['bsrbe_do']))
	{
		checkSession('post');
		$do = $_POST['bsrbe_do'];
		if ($do === 'revoke' || $do === 'revoke_all')
		{
			$params = array('m' => $memID, 'id' => BSRBE_integer($_POST['route'] ?? null));
			// Only ever the member's own addresses.
			BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_member = {int:m} AND active = 1' . ($do === 'revoke' ? ' AND id_route = {int:id}' : ''), $params);
			$n = (int) $smcFunc['db_affected_rows']();
			BSRBE_log('route_revoked', 'Profile of member ' . $memID . ': ' . ($do === 'revoke' ? 'address ' . $params['id'] : 'all addresses') . ' (' . $n . ')');
			$context['bsrbe_notice'] = sprintf($txt['bsrbe_notice_3'], $n);
		}
		elseif ($do === 'optout')
		{
			$out = !empty($_POST['optout']);
			BSRBE_query('DELETE FROM {db_prefix}themes WHERE id_member = {int:m} AND id_theme = {int:theme} AND variable = {string:v}', array('m' => $memID, 'theme' => 1, 'v' => 'bsrbe_optout'));
			if ($out)
			{
				$smcFunc['db_insert']('replace', '{db_prefix}themes', array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string'),
					array($memID, 1, 'bsrbe_optout', '1'), array('id_member', 'id_theme', 'variable'));
				// Opting out also switches off the notification addresses already sent.
				BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_member = {int:m} AND origin = {string:auto} AND active = 1', array('m' => $memID, 'auto' => 'auto'));
			}
			BSRBE_log('member_optout', 'Member ' . $memID . ($out ? ' turned off' : ' turned on') . ' reply addresses in notifications');
			$context['bsrbe_notice'] = $txt['bsrbe_notice_1'];
		}
	}
	$context['bsrbe_member'] = $memID;
	$context['bsrbe_cfg'] = BSRBE_config();
	$context['bsrbe_optout'] = BSRBE_opted_out($memID);
	$context['bsrbe_routes'] = BSRBE_all('SELECT r.id_route, r.id_topic, r.expires_at, r.origin, r.uses, r.last_used, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_routes AS r
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		WHERE r.id_member = {int:m} AND r.active = 1 AND r.expires_at > {int:now}
		ORDER BY r.expires_at DESC LIMIT 100', array('m' => $memID, 'now' => time()));
	$context['bsrbe_recent'] = BSRBE_all('SELECT s.id_submission, s.status, s.created_at, s.id_message, s.note, r.id_topic, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_submissions AS s
			JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		WHERE r.id_member = {int:m} ORDER BY s.id_submission DESC LIMIT 10', array('m' => $memID));
	$context['page_title'] = $txt['bsrbe_name'];
	$context['sub_template'] = 'bsrbe_profile';
}


function BSRBE_admin_tab(&$sub_actions)
{
	$sub_actions['bsreplyemail'] = 'BSRBE_admin';
}

function BSRBE_admin_areas(&$areas)
{
	global $txt;
	BSRBE_lang();
	if (isset($areas['config']['areas']['modsettings']))
		$areas['config']['areas']['modsettings']['subsections']['bsreplyemail'] = array($txt['bsrbe_name']);
}

function BSRBE_credits()
{
	global $context, $txt;
	BSRBE_lang();
	$context['credits_modifications'][] = sprintf($txt['bsrbe_credits'], BSRBE_VERSION);
}

/** integrate_load_permissions */
function BSRBE_permissions(&$permissionGroups, &$permissionList)
{
	BSRBE_lang();
	$permissionList['membergroup']['bsrbe_review'] = array(false, 'maintenance');
}

/** integrate_moderate_areas */
function BSRBE_moderate_areas(&$areas)
{
	global $txt, $modSettings;
	if (empty($modSettings['bsrbe_enabled']))
		return;
	BSRBE_lang();
	$label = $txt['bsrbe_mod_label'];
	if (allowedTo(array('admin_forum', 'bsrbe_review')))
	{
		$row = BSRBE_one('SELECT COUNT(*) AS n FROM {db_prefix}bsrbe_submissions WHERE status = {string:p}', array('p' => 'pending'));
		if ($row && (int) $row['n'] > 0)
			$label .= ' (' . (int) $row['n'] . ')';
	}
	$section = isset($areas['posts']) ? 'posts' : 'main';
	$areas[$section]['areas']['bsreplyemail'] = array('label' => $label, 'file' => 'BSReplyEmail.php', 'function' => 'BSRBE_moderate', 'icon' => 'posts', 'permission' => array('admin_forum', 'bsrbe_review'));
}

/** integrate_fetch_alerts */
function BSRBE_fetch_alerts(&$alerts, &$formats)
{
	global $scripturl;
	$found = false;
	foreach ($alerts as $id => $a)
		if (($a['content_type'] ?? '') === 'bsrbe')
		{
			$found = true;
			$msg = (int) ($a['extra']['msg'] ?? 0);
			$url = $scripturl . '?topic=' . (int) $a['content_id'] . ($msg ? '.msg' . $msg . '#msg' . $msg : '.0');
			$alerts[$id]['extra']['content_link'] = '<a href="' . $url . '">' . htmlspecialchars((string) ($a['extra']['subject'] ?? ''), ENT_QUOTES, 'UTF-8') . '</a>';
			$alerts[$id]['extra']['content_url'] = $url;
			$reason = (string) ($a['extra']['reason'] ?? '');
			$alerts[$id]['extra']['reason'] = $reason === '' ? '' : ' (' . htmlspecialchars($reason, ENT_QUOTES, 'UTF-8') . ')';
		}
	if ($found)
		BSRBE_lang();
}

/** integrate_bsar_triggers */
function BSRBE_bsar_triggers(&$types)
{
	global $txt;
	BSRBE_lang();
	if (!isset($types['bsrbe_published']))
		$types['bsrbe_published'] = $txt['bsrbe_bsar_published'];
}

/** integrate_daily_maintenance: purge reviewed email bodies after the retention period. */
function BSRBE_daily()
{
	$cfg = BSRBE_config();
	// Addresses that expired over 30 days ago and never received anything are just clutter.
	BSRBE_query('DELETE FROM {db_prefix}bsrbe_routes WHERE expires_at < {int:cutoff} AND uses = 0
		AND id_route NOT IN (SELECT id_route FROM {db_prefix}bsrbe_submissions)', array('cutoff' => time() - 30 * 86400));
	if ($cfg['retention'] <= 0)
		return;
	BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET body = {string:empty} WHERE status IN ({array_string:done}) AND created_at < {int:cutoff} AND body != {string:empty}',
		array('empty' => '', 'done' => array('published', 'rejected', 'failed'), 'cutoff' => time() - $cfg['retention'] * 86400));
}

/* =========================================================================
 * Admin and moderation pages
 * ====================================================================== */

function BSRBE_page_setup($url, $admin)
{
	global $context, $txt;
	BSRBE_lang();
	loadTemplate('BSReplyEmail');
	loadCSSFile('bsreplyemail.css', array('minimize' => true, 'default_theme' => true), 'smf_bsreplyemail');
	$context['page_title'] = $txt['bsrbe_name'];
	$context['bsrbe_url'] = $url;
	$context['bsrbe_is_admin'] = $admin;
	$context['bsrbe_notice'] = '';
	$context['bsrbe_address'] = '';
}

function BSRBE_moderate()
{
	global $scripturl;
	BSRBE_review_page($scripturl . '?action=moderate;area=bsreplyemail');
}

function BSRBE_review_page($url)
{
	global $context;
	isAllowedTo(array('admin_forum', 'bsrbe_review'));
	BSRBE_page_setup($url, false);
	$sa = isset($_POST['bsrbe_do']) && is_string($_POST['bsrbe_do']) ? $_POST['bsrbe_do'] : '';
	if ($sa !== '')
		BSRBE_handle_post($sa, false);
	$context['bsrbe_view'] = 'queue';
	BSRBE_load_queue();
	$context['sub_template'] = 'bsrbe_main';
}

function BSRBE_admin()
{
	global $context, $scripturl;
	isAllowedTo('admin_forum');
	BSRBE_page_setup($scripturl . '?action=admin;area=modsettings;sa=bsreplyemail', true);
	$sa = isset($_POST['bsrbe_do']) && is_string($_POST['bsrbe_do']) ? $_POST['bsrbe_do'] : '';
	if ($sa !== '')
		BSRBE_handle_post($sa, true);
	$view = isset($_GET['view']) && is_string($_GET['view']) ? $_GET['view'] : '';
	if ($sa === 'settings')
		$view = 'settings';
	elseif (in_array($sa, array('newroute', 'revoke', 'revoke_member', 'revoke_auto'), true))
		$view = 'routes';
	$context['bsrbe_view'] = in_array($view, array('queue', 'routes', 'audit', 'settings'), true) ? $view : 'queue';
	$context['bsrbe_config'] = BSRBE_config();
	unset($context['bsrbe_config']['signing_key']);
	$context['bsrbe_has_key'] = BSRBE_secret() !== '';
	if ($context['bsrbe_view'] === 'queue')
		BSRBE_load_queue();
	elseif ($context['bsrbe_view'] === 'routes')
		BSRBE_load_routes();
	elseif ($context['bsrbe_view'] === 'audit')
		BSRBE_load_audit();
	else
		$context['bsrbe_groups'] = BSRBE_all('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE min_posts = -1 AND id_group != 3 ORDER BY id_group');
	$context['sub_template'] = 'bsrbe_main';
}

function BSRBE_handle_post($sa, $admin)
{
	global $context, $txt;
	checkSession('post');
	$staff_actions = array('approve', 'reject', 'bulk_reject');
	try
	{
		if (!$admin && !in_array($sa, $staff_actions, true))
			throw new BSRBE_AdminException($txt['bsrbe_error_permission']);
		switch ($sa)
		{
			case 'settings': BSRBE_save_settings(); break;
			case 'newroute': BSRBE_create_route(); break;
			case 'revoke': BSRBE_revoke('route'); break;
			case 'revoke_member': BSRBE_revoke('member'); break;
			case 'revoke_auto': BSRBE_revoke('auto'); break;
			case 'mark_published':
			case 'mark_failed': BSRBE_reconcile($sa); break;
			case 'approve':
				if (($_POST['confirm_sender_risk'] ?? '') !== '1')
					throw new BSRBE_AdminException($txt['bsrbe_error_17']);
				$edited = isset($_POST['body']) && is_string($_POST['body']) ? $_POST['body'] : null;
				$result = BSRBE_publish(BSRBE_integer($_POST['submission'] ?? null), $edited);
				$context['bsrbe_notice'] = $result[0] ? sprintf($txt['bsrbe_published_notice'], $result[1]) : $txt[$result[1]];
				break;
			case 'reject':
				if (!BSRBE_reject(BSRBE_integer($_POST['submission'] ?? null), is_string($_POST['reason'] ?? null) ? $_POST['reason'] : ''))
					throw new BSRBE_AdminException($txt['bsrbe_error_already']);
				$context['bsrbe_notice'] = $txt['bsrbe_notice_5'];
				break;
			case 'bulk_reject':
				$ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_slice(array_filter(array_map('BSRBE_integer', $_POST['ids'])), 0, 200) : array();
				if (!$ids)
					throw new BSRBE_AdminException($txt['bsrbe_error_none_selected']);
				$done = 0;
				foreach (array_unique($ids) as $id)
					$done += BSRBE_reject($id, is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '') ? 1 : 0;
				$context['bsrbe_notice'] = sprintf($txt['bsrbe_bulk_notice'], $done);
				break;
			default:
				throw new BSRBE_AdminException($txt['bsrbe_error_1']);
		}
	}
	catch (BSRBE_AdminException $e)
	{
		$context['bsrbe_notice'] = $e->getMessage();
	}
	catch (Throwable $e)
	{
		BSRBE_error('administration operation failed');
		$context['bsrbe_notice'] = $txt['bsrbe_unexpected_error'];
	}
}

function BSRBE_save_settings()
{
	global $context, $txt;
	if (!is_string($_POST['domain'] ?? null) || !is_string($_POST['signing_key'] ?? null))
		throw new BSRBE_AdminException($txt['bsrbe_error_1']);
	$domain = strtolower(trim($_POST['domain']));
	$key = trim($_POST['signing_key']);
	if ($domain !== '' && !BSRBE_valid_domain($domain))
		throw new BSRBE_AdminException($txt['bsrbe_error_2']);
	if ($key !== '' && (strlen($key) < 32 || strlen($key) > 512))
		throw new BSRBE_AdminException($txt['bsrbe_error_3']);
	if (!empty($_POST['enabled']) && (!$domain || strlen($key !== '' ? $key : BSRBE_secret()) < 32))
		throw new BSRBE_AdminException($txt['bsrbe_error_4']);
	$num = function ($k, $min, $max) use ($txt) {
		$v = $_POST[$k] ?? '';
		if (!is_string($v) || !preg_match('/^[0-9]{1,5}$/D', $v) || (int) $v < $min || (int) $v > $max)
			throw new BSRBE_AdminException(sprintf($txt['bsrbe_error_range'], $txt['bsrbe_set_' . $k], $min, $max));
		return (string) (int) $v;
	};
	$groups = array();
	if (isset($_POST['autopublish_groups']) && is_array($_POST['autopublish_groups']))
		foreach ($_POST['autopublish_groups'] as $g)
			if (is_string($g) && preg_match('/^[0-9]{1,6}$/D', $g) && (int) $g !== 3)
				$groups[] = (int) $g;
	$values = array(
		'bsrbe_enabled' => !empty($_POST['enabled']) ? '1' : '0',
		'bsrbe_domain' => $domain,
		'bsrbe_lifetime' => $num('lifetime', 1, 365),
		'bsrbe_rate' => $num('rate', 1, 200),
		'bsrbe_retention' => $num('retention', 0, 3650),
		'bsrbe_autopublish_groups' => implode(',', array_unique($groups)),
	);
	foreach (array('auto', 'reject_spam', 'require_auth', 'reject_autoreply', 'alert', 'count_posts', 'notify') as $flag)
		$values['bsrbe_' . $flag] = !empty($_POST[$flag]) ? '1' : '0';
	if ($key !== '')
		$values['bsrbe_signing_encrypted'] = BSRBE_encrypt($key);
	updateSettings($values);
	BSRBE_drop_settings(array('bsrbe_signing_key'));
	BSRBE_log('settings', 'Settings saved' . ($key !== '' ? ' (signing key replaced)' : ''));
	$context['bsrbe_notice'] = $txt['bsrbe_notice_1'];
}

/** Member by ID, exact username or exact display name (must be unique). */
function BSRBE_find_member($input)
{
	global $smcFunc;
	$input = is_string($input) ? trim($input) : '';
	if ($input === '')
		return 0;
	if ($id = BSRBE_integer($input))
		return $id;
	$rows = BSRBE_all('SELECT id_member FROM {db_prefix}members WHERE member_name = {string:raw} OR real_name = {string:name} LIMIT 2',
		array('raw' => $input, 'name' => $smcFunc['htmlspecialchars']($input, ENT_QUOTES)));
	return count($rows) === 1 ? (int) $rows[0]['id_member'] : 0;
}

/** Topic by ID or by a forum URL containing topic=N. */
function BSRBE_find_topic($input)
{
	$input = is_string($input) ? trim($input) : '';
	if ($id = BSRBE_integer($input))
		return $id;
	return preg_match('/[?;&]topic=([1-9][0-9]{0,9})/', $input, $m) ? (int) $m[1] : 0;
}

function BSRBE_create_route()
{
	global $context, $txt, $smcFunc;
	$cfg = BSRBE_config();
	if (!BSRBE_ready($cfg))
		throw new BSRBE_AdminException($txt['bsrbe_error_5']);
	$member = BSRBE_find_member($_POST['member'] ?? null);
	$topic = BSRBE_find_topic($_POST['topic'] ?? null);
	if (!$member)
		throw new BSRBE_AdminException($txt['bsrbe_error_member']);
	$m = BSRBE_one('SELECT id_member, email_address, is_activated FROM {db_prefix}members WHERE id_member = {int:id} LIMIT 1', array('id' => $member));
	$t = BSRBE_one('SELECT t.id_topic, t.locked, t.approved, b.redirect, b.member_groups, b.deny_member_groups FROM {db_prefix}topics AS t INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board) WHERE t.id_topic = {int:id} LIMIT 1', array('id' => $topic));
	if (!$m || (int) $m['is_activated'] !== 1 || !BSRBE_email($m['email_address']) || !BSRBE_public_board($t))
		throw new BSRBE_AdminException($txt['bsrbe_error_6']);
	$token = bin2hex(random_bytes(24));
	$smcFunc['db_insert']('', '{db_prefix}bsrbe_routes',
		array('id_member' => 'int', 'id_topic' => 'int', 'sender_email' => 'string-254', 'token_hash' => 'string-64', 'expires_at' => 'int', 'active' => 'int', 'created_at' => 'int', 'origin' => 'string-8', 'uses' => 'int', 'last_used' => 'int'),
		array($member, $topic, strtolower($m['email_address']), hash('sha256', $token), time() + $cfg['lifetime'] * 86400, 1, time(), 'manual', 0, 0),
		array('id_route'));
	$context['bsrbe_address'] = 'reply-' . $token . '@' . $cfg['domain'];
	BSRBE_log('route_created', 'For member ' . $member . ' topic ' . $topic);
	$context['bsrbe_notice'] = $txt['bsrbe_notice_2'];
}

function BSRBE_revoke($scope)
{
	global $context, $txt, $smcFunc;
	if ($scope === 'route')
	{
		$id = BSRBE_integer($_POST['route'] ?? null);
		if (!$id)
			throw new BSRBE_AdminException($txt['bsrbe_error_1']);
		BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_route = {int:id} AND active = 1', array('id' => $id));
		$label = 'Route ' . $id;
	}
	elseif ($scope === 'member')
	{
		$id = BSRBE_find_member($_POST['member'] ?? null);
		if (!$id)
			throw new BSRBE_AdminException($txt['bsrbe_error_member']);
		BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_member = {int:id} AND active = 1', array('id' => $id));
		$label = 'All routes for member ' . $id;
	}
	else
	{
		BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE origin = {string:auto} AND active = 1', array('auto' => 'auto'));
		$label = 'All automatic routes';
	}
	$n = (int) $smcFunc['db_affected_rows']();
	BSRBE_log('route_revoked', $label . ' (' . $n . ')');
	$context['bsrbe_notice'] = sprintf($txt['bsrbe_notice_3'], $n);
}

function BSRBE_reconcile($sa)
{
	global $context, $txt, $smcFunc;
	$id = BSRBE_integer($_POST['submission'] ?? null);
	if (($_POST['confirm_recovery'] ?? '') !== '1')
		throw new BSRBE_AdminException($txt['bsrbe_error_7']);
	if (!$smcFunc['db_transaction']('begin'))
		throw new BSRBE_AdminException($txt['bsrbe_error_8']);
	try
	{
		$sub = BSRBE_one('SELECT s.*, r.id_topic, r.id_member FROM {db_prefix}bsrbe_submissions AS s JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route) WHERE s.id_submission = {int:id} FOR UPDATE', array('id' => $id));
		if (!$sub || $sub['status'] !== 'publishing')
			throw new BSRBE_AdminException($txt['bsrbe_error_9']);
		$start = (int) $sub['claimed_at'] ?: (int) $sub['created_at'];
		if (time() - $start < 900)
			throw new BSRBE_AdminException($txt['bsrbe_error_10']);
		$params = array('topic' => (int) $sub['id_topic'], 'member' => (int) $sub['id_member'], 'start' => $start);
		$msg = 0;
		if ($sa === 'mark_published')
		{
			$msg = BSRBE_integer($_POST['message'] ?? null);
			$params['msg'] = $msg;
			$match = BSRBE_one('SELECT id_msg FROM {db_prefix}messages WHERE id_msg = {int:msg} AND id_topic = {int:topic} AND id_member = {int:member} AND poster_time >= {int:start} FOR UPDATE', $params);
			if (!$match || BSRBE_one('SELECT id_submission FROM {db_prefix}bsrbe_submissions WHERE id_message = {int:msg} AND id_submission != {int:id}', array('msg' => $msg, 'id' => $id)))
				throw new BSRBE_AdminException($txt['bsrbe_error_11']);
		}
		elseif (BSRBE_one('SELECT id_msg FROM {db_prefix}messages WHERE id_topic = {int:topic} AND id_member = {int:member} AND poster_time >= {int:start} LIMIT 1', $params))
			throw new BSRBE_AdminException($txt['bsrbe_error_12']);
		$status = $sa === 'mark_published' ? 'published' : 'failed';
		BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET status = {string:status}, id_message = {int:msg} WHERE id_submission = {int:id} AND status = {string:old}', array('status' => $status, 'msg' => $msg, 'id' => $id, 'old' => 'publishing'));
		if (!$smcFunc['db_affected_rows']())
			throw new BSRBE_AdminException($txt['bsrbe_error_13']);
		BSRBE_log('reconciled_' . $status, 'Staff manually verified publication outcome', $id);
		if (!$smcFunc['db_transaction']('commit'))
			throw new BSRBE_AdminException($txt['bsrbe_error_14']);
		$context['bsrbe_notice'] = $txt['bsrbe_notice_4'];
	}
	catch (Throwable $e)
	{
		$smcFunc['db_transaction']('rollback');
		throw $e;
	}
}

function BSRBE_load_queue()
{
	global $context;
	$statuses = array('pending', 'publishing', 'published', 'rejected', 'failed');
	$context['bsrbe_counts'] = array_fill_keys($statuses, 0);
	foreach (BSRBE_all('SELECT status, COUNT(*) AS n FROM {db_prefix}bsrbe_submissions GROUP BY status') as $row)
		if (isset($context['bsrbe_counts'][$row['status']]))
			$context['bsrbe_counts'][$row['status']] = (int) $row['n'];
	$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : 'pending';
	$context['bsrbe_status'] = in_array($status, $statuses, true) || $status === 'all' ? $status : 'pending';
	$context['bsrbe_start'] = max(0, min(1000000, (int) ($_GET['start'] ?? 0)));
	$where = $context['bsrbe_status'] === 'all' ? '' : 'WHERE s.status = {string:status}';
	$context['bsrbe_submissions'] = BSRBE_all('SELECT s.id_submission, s.id_route, s.status, s.subject, s.body, s.created_at, s.id_message, s.auth, s.note, s.reviewed_by, s.reviewed_at,
			r.id_topic, r.id_member, r.origin, m.real_name, f.subject AS topic_subject, rv.real_name AS reviewer_name
		FROM {db_prefix}bsrbe_submissions AS s
			JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_member)
			LEFT JOIN {db_prefix}members AS rv ON (rv.id_member = s.reviewed_by)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		' . $where . '
		ORDER BY s.id_submission DESC LIMIT {int:limit} OFFSET {int:start}', array('status' => $context['bsrbe_status'], 'limit' => 30, 'start' => $context['bsrbe_start']));
	foreach ($context['bsrbe_submissions'] as $k => $row)
		$context['bsrbe_submissions'][$k]['auth_parts'] = BSRBE_auth_parse($row['auth']);
	$context['bsrbe_per_page'] = 30;
}

function BSRBE_load_routes()
{
	global $context;
	$context['bsrbe_start'] = max(0, min(1000000, (int) ($_GET['start'] ?? 0)));
	$context['bsrbe_show_all'] = !empty($_GET['all']);
	$where = $context['bsrbe_show_all'] ? '' : 'WHERE r.active = 1 AND r.expires_at > {int:now}';
	$context['bsrbe_routes'] = BSRBE_all('SELECT r.id_route, r.id_member, r.id_topic, r.sender_email, r.expires_at, r.active, r.origin, r.uses, r.last_used, m.real_name, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_routes AS r
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_member)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		' . $where . '
		ORDER BY r.id_route DESC LIMIT {int:limit} OFFSET {int:start}', array('now' => time(), 'limit' => 40, 'start' => $context['bsrbe_start']));
	$context['bsrbe_per_page'] = 40;
}

function BSRBE_load_audit()
{
	global $context;
	$context['bsrbe_start'] = max(0, min(1000000, (int) ($_GET['start'] ?? 0)));
	$context['bsrbe_audit'] = BSRBE_all('SELECT a.id_audit, a.event, a.details, a.id_submission, a.id_actor, a.created_at, m.real_name
		FROM {db_prefix}bsrbe_audit AS a LEFT JOIN {db_prefix}members AS m ON (m.id_member = a.id_actor)
		ORDER BY a.id_audit DESC LIMIT {int:limit} OFFSET {int:start}', array('limit' => 50, 'start' => $context['bsrbe_start']));
	$context['bsrbe_per_page'] = 50;
}
