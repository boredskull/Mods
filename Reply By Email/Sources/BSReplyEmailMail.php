<?php
/**
 * Reply by Email 1.2.0: reply addresses, receiving mail, and publishing it.
 *
 * Mail comes in through bs-reply-inbound.php, either from Mailgun (a signed web request) or from the forum's own
 * mail server (piped to the script). Both end up in BSRBE_receive().
 *
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once(__DIR__ . '/BSReplyEmail.php');

/* =========================================================================
 * Settings and helpers
 * ====================================================================== */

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
		'bsrbe_count_posts' => 1,
		'bsrbe_notify' => 1,
		'bsrbe_retention' => 0,
		'bsrbe_reject_autoreply' => 1,
		'bsrbe_source' => 'mailgun',
		'bsrbe_local' => 'reply-',
		'bsrbe_boards' => 0,
		'bsrbe_authserv' => '',
		'bsrbe_tell' => 1,
		'bsrbe_alert_staff' => 1,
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
		'source' => BSRBE_setting('bsrbe_source') === 'pipe' ? 'pipe' : 'mailgun',
		// What comes before the secret: reply- on a domain of its own, or mailbox+ to use one mailbox for everything.
		'local' => BSRBE_valid_local(BSRBE_setting('bsrbe_local')) ? BSRBE_setting('bsrbe_local') : 'reply-',
		// 0: only boards that guests can see. 1: every board that the member can see.
		'boards' => (int) BSRBE_setting('bsrbe_boards') === 1 ? 1 : 0,
		'authserv' => strtolower(trim((string) BSRBE_setting('bsrbe_authserv'))),
		'tell' => !empty(BSRBE_setting('bsrbe_tell')),
		'alert_staff' => !empty(BSRBE_setting('bsrbe_alert_staff')),
	);
}

function BSRBE_ready($cfg)
{
	return $cfg['enabled'] && BSRBE_valid_domain($cfg['domain']) && ($cfg['source'] === 'pipe' || strlen($cfg['signing_key']) >= 32);
}

function BSRBE_valid_local($s)
{
	return is_string($s) && preg_match('/^[a-z0-9][a-z0-9._-]{0,13}[+-]$/D', $s) === 1;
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

/** How versions before 1.2.0 derived the secret of a notification address. Those addresses keep working. */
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

/** The secret of a notification address is derived, never stored: a database leak alone does not reveal it. */
function BSRBE_token($member, $topic, $email, $created)
{
	return substr(hash_hmac('sha256', 'bsrbe-route-v2|' . (int) $member . '|' . (int) $topic . '|' . $email . '|' . (int) $created, get_auth_secret()), 0, 48);
}

/** Text as this database can hold it, cut to fit a column without breaking a character. */
function BSRBE_fit($text, $limit)
{
	global $smcFunc;
	$fix = isset($smcFunc['fix_utf8mb4']) ? $smcFunc['fix_utf8mb4'] : 'strval';
	$text = BSRBE_emoji($text);
	while (preg_match_all('/./us', $fix($text)) > $limit)
		$text = preg_replace('/.$/us', '', $text);
	return $text;
}

/** Keeps the number of waiting replies with the settings, so that no menu has to count. */
function BSRBE_count_pending()
{
	global $modSettings;
	$row = BSRBE_one('SELECT COUNT(*) AS n FROM {db_prefix}bsrbe_submissions WHERE status = {string:p}', array('p' => 'pending'));
	if ((int) $row['n'] !== (int) ($modSettings['bsrbe_pending'] ?? 0))
		updateSettings(array('bsrbe_pending' => (int) $row['n']));
}

function BSRBE_log($event, $details, $id = 0)
{
	global $smcFunc, $user_info;
	$smcFunc['db_insert']('', '{db_prefix}bsrbe_audit',
		array('event' => 'string-32', 'details' => 'string-255', 'id_submission' => 'int', 'id_actor' => 'int', 'created_at' => 'int'),
		array($event, BSRBE_fit($details, 255), (int) $id, (int) ($user_info['id'] ?? 0), time()),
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

/** Can the topic take replies by email? Whether the member may post there is checked separately, and again when publishing. */
function BSRBE_open_topic($topic, $boards = null)
{
	return is_array($topic)
		&& (int) ($topic['locked'] ?? 1) === 0
		&& (int) ($topic['approved'] ?? 0) === 1
		&& (string) ($topic['redirect'] ?? '') === ''
		&& (($boards ?? BSRBE_config()['boards']) === 1
			|| (in_array(-1, array_map('intval', explode(',', (string) ($topic['member_groups'] ?? ''))), true)
				&& !in_array(-1, array_map('intval', explode(',', (string) ($topic['deny_member_groups'] ?? ''))), true)));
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
 * Reply text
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
	if (preg_match('/^\s*-{2,}\s*(?:Original Message|Forwarded message|Urspr.{1,2}ngliche Nachricht|Message d.origine|Mensaje original|Messaggio originale|Oorspronkelijk bericht|Mensagem original)\s*-{2,}/iu', $line) || preg_match('/^\s*_{20,}\s*$/', $line))
		return true;
	if (preg_match('/^\s*\*?(?:From|Von|De|Da|Van|Fra|Från):\*?\s/u', $line))
		for ($j = $i + 1; $j <= $i + 4 && isset($lines[$j]); $j++)
			if (preg_match('/^\s*\*?(?:Sent|Date|To|Subject|Gesendet|Datum|An|Betreff|Envoyé|À|Objet|Enviado|Para|Asunto|Inviato|A|Oggetto|Verzonden|Aan|Onderwerp|Assunto):\*?\s/u', $lines[$j]))
				return true;
	return false;
}

function BSRBE_is_signature($line)
{
	$line = rtrim($line);
	return $line === '--' || preg_match('/^\s*(?:Sent from my\s|Get Outlook for\s|Sent from Mail for\s|Von meinem \S+ gesendet|Envoyé de mon\s|Enviado desde mi\s|Inviato da(?:l mio)?\s|Verzonden vanaf mijn\s)/iu', $line);
}

function BSRBE_trim_body($body)
{
	if (!is_string($body) || strlen($body) > 131072 || !preg_match('//u', $body))
		return '';
	$body = str_replace(array("\r\n", "\r"), "\n", $body);
	$body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\xE2\x80[\x8B\x8C\x8E\x8F\xAA-\xAE]|\xE2\x81[\xA6-\xA9]/', '', $body);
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
	$text = BSRBE_unwrap($text);
	return preg_match_all('/[\s\S]/u', $text) <= 12000 ? $text : '';
}

/** Mail programs break long lines at some 75 characters. Puts such a paragraph back together. */
function BSRBE_unwrap($text)
{
	$out = array();
	$long = false;
	foreach (explode("\n", $text) as $line)
	{
		if ($long && preg_match('/^[\p{Ll}\p{N}(\'"]/u', $line))
			$out[count($out) - 1] = rtrim(end($out)) . ' ' . $line;
		else
			$out[] = $line;
		$length = preg_match_all('/./us', $line);
		$long = $length >= 60 && $length <= 80;
	}
	return implode("\n", $out);
}

/** The text of an email that only came as HTML. */
function BSRBE_html_text($html)
{
	if (!is_string($html) || strlen($html) > 524288 || !preg_match('//u', $html))
		return '';
	$html = preg_replace('~<(style|script|head|title)\b[^>]*>.*?</\1>~is', '', $html);
	// What was quoted by the mail program.
	$html = preg_replace('~<(?:blockquote|div[^>]*(?:gmail_quote|yahoo_quoted|appendonsend|divRplyFwdMsg|moz-cite-prefix))\b.*$~is', '', $html);
	$html = preg_replace('~\s+~u', ' ', $html);
	$html = preg_replace('~<br\b[^>]*>~i', "\n", $html);
	$html = preg_replace('~<li\b[^>]*>~i', "\n- ", $html);
	$html = preg_replace('~</(?:p|h[1-6]|table|ul|ol)>~i', "\n\n", $html);
	$html = preg_replace('~</(?:div|tr)>~i', "\n", $html);
	$text = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
	return trim(preg_replace(array('~[ \t\x{A0}]*\n[ \t\x{A0}]*~u', "~\n{3,}~"), array("\n", "\n\n"), $text));
}

/* =========================================================================
 * What Mailgun, or a mail server, says about the sender
 * ====================================================================== */

/** Every header, lower-cased name => list of values, from the list that Mailgun sends along. */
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

/**
 * The same from a mail server of your own: its Authentication-Results header. A sender can add one too, so it only
 * counts when it carries the name that your server signs with, and is the first of that name (servers add theirs on top).
 */
function BSRBE_auth_results($headers, $authserv)
{
	$out = array('spf' => 'none', 'dkim' => 'none', 'spam' => 'none', 'dmarc' => 'none');
	foreach (array_merge($headers['x-spam-flag'] ?? array(), $headers['x-spam-status'] ?? array()) as $value)
		if (stripos($value, 'yes') === 0)
			$out['spam'] = 'yes';
	if ($authserv === '')
		return $out;
	foreach ($headers['authentication-results'] ?? array() as $value)
	{
		$value = strtolower(preg_replace('/\([^()]*\)/', '', $value));
		if (!preg_match('/^\s*([^;\s]+)/', $value, $name) || $name[1] !== $authserv)
			continue;
		foreach (array('spf', 'dkim', 'dmarc') as $method)
			if (preg_match('/;\s*' . $method . '\s*=\s*([a-z]{1,12})\b/', $value, $m))
				$out[$method] = $m[1];
		if ($out['spam'] === 'none')
			$out['spam'] = 'no';
		break;
	}
	return $out;
}

/**
 * Out-of-office and other automatic replies (RFC 3834 and the common vendor headers).
 * A forged header can only get mail rejected, never accepted, so no trust is needed here.
 */
function BSRBE_is_auto_reply($h, $subject)
{
	foreach ($h['auto-submitted'] ?? array() as $v)
		if (strtolower($v) !== 'no')
			return true;
	foreach (array('x-autoreply', 'x-autorespond', 'x-autoresponder') as $name)
		if (!empty($h[$name]))
			return true;
	foreach (array_merge($h['precedence'] ?? array(), $h['x-precedence'] ?? array()) as $v)
		if (in_array(strtolower($v), array('bulk', 'junk', 'list', 'auto_reply'), true))
			return true;
	return (bool) preg_match('/^\s*(?:auto(?:matic)?[ -]?reply|auto:|out of (?:the )?office|abwesenheit|réponse automatique|respuesta automática|risposta automatica|automatisch antwoord|autosvar)/iu', $subject);
}

function BSRBE_auth_string(array $a)
{
	return 'spf=' . $a['spf'] . ';dkim=' . $a['dkim'] . ';spam=' . $a['spam'] . (isset($a['dmarc']) ? ';dmarc=' . $a['dmarc'] : '');
}

function BSRBE_auth_parse($s)
{
	$out = array('spf' => 'none', 'dkim' => 'none', 'spam' => 'none');
	foreach (explode(';', (string) $s) as $part)
		if (preg_match('/^(spf|dkim|spam|dmarc)=([a-z]{1,12})$/D', $part, $m))
			$out[$m[1]] = $m[2];
	return $out;
}

/** Did everything check out? Through your own server the From address counts, and it is DMARC that vouches for that. */
function BSRBE_auth_trusted(array $a)
{
	return $a['spf'] === 'pass' && $a['dkim'] === 'pass' && $a['spam'] === 'no' && ($a['dmarc'] ?? 'pass') === 'pass';
}

/* =========================================================================
 * Who may post what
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

/** @param bool $approved A person has read it, so whatever only needs approval is fine. */
function BSRBE_publication_allowed($m, $t, $approved = false)
{
	global $modSettings, $user_info, $sourcedir;
	if (!$m || !BSRBE_open_topic($t) || (int) $m['is_activated'] !== 1)
		return false;
	foreach ($approved ? array('warning_mute') : array('warning_mute', 'warning_moderate') as $setting)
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
		$also = $approved && !empty($modSettings['postmod_active']);
		$allowed = boardsAllowedTo('post_reply_any', true);
		if ($also)
			$allowed = array_merge($allowed, boardsAllowedTo('post_unapproved_replies_any', true));
		if ((int) $t['id_member_started'] === (int) $m['id_member'])
			$allowed = array_merge($allowed, boardsAllowedTo('post_reply_own', true), $also ? boardsAllowedTo('post_unapproved_replies_own', true) : array());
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
 * Receiving
 * ====================================================================== */

/** A request from Mailgun. Returns the HTTP status and a word on why: 406 tells Mailgun not to try again. */
function BSRBE_ingest($post, $cfg)
{
	$cfg += BSRBE_config();
	if (!BSRBE_ready($cfg) || $cfg['source'] !== 'mailgun' || !BSRBE_validate_webhook($post, $cfg['signing_key']))
		return array(406, 'rejected');
	$text = function ($key) use ($post) { return isset($post[$key]) && is_string($post[$key]) ? $post[$key] : ''; };
	$headers = BSRBE_headers($post);
	foreach ($post as $field => $v)
		if (is_string($field) && is_string($v) && preg_match('/^(?:auto-submitted|x-autoreply|x-autorespond|x-autoresponder|precedence|x-precedence|message-id)$/i', $field))
			$headers[strtolower($field)][] = trim($v);
	return BSRBE_receive(array(
		'recipients' => array($text('recipient')),
		'sender' => $text('sender'),
		'from' => $text('from') !== '' ? $text('from') : ($headers['from'][0] ?? ''),
		'subject' => $text('subject'),
		'bodies' => array(BSRBE_trim_body($text('stripped-text')), BSRBE_trim_body($text('body-plain')), BSRBE_trim_body(BSRBE_html_text($text('stripped-html'))), BSRBE_trim_body(BSRBE_html_text($text('body-html')))),
		'attachments' => max((int) $text('attachment-count'), $text('attachments') !== '' ? 1 : 0),
		'headers' => $headers,
		'auth' => BSRBE_auth_signals($post),
		'once' => hash('sha256', $post['token']),
	), $cfg);
}

/** An email as the mail server hands it over. */
function BSRBE_pipe($raw, $cfg)
{
	$cfg += BSRBE_config();
	if (!BSRBE_ready($cfg) || $cfg['source'] !== 'pipe' || !is_string($raw) || trim($raw) === '')
		return array(406, 'rejected');
	$mail = BSRBE_mime($raw);
	$h = $mail['headers'];
	$recipients = array();
	foreach (array('delivered-to', 'x-original-to', 'envelope-to', 'x-envelope-to', 'to', 'cc') as $name)
		foreach ($h[$name] ?? array() as $value)
			if (preg_match_all('/[^\s<>,;:"]+@[^\s<>,;:"]+/', $value, $m))
				$recipients = array_merge($recipients, $m[0]);
	foreach (array('ORIGINAL_RECIPIENT', 'RECIPIENT') as $name)
		if (is_string(getenv($name)))
			$recipients[] = getenv($name);
	return BSRBE_receive(array(
		'recipients' => $recipients,
		'sender' => '',
		'from' => $h['from'][0] ?? '',
		'subject' => $mail['subject'],
		'bodies' => array(BSRBE_trim_body($mail['text']), BSRBE_trim_body(BSRBE_html_text($mail['html']))),
		'attachments' => $mail['attachments'],
		'headers' => $h,
		'auth' => BSRBE_auth_results($h, $cfg['authserv']),
		'once' => hash('sha256', $raw),
	), $cfg);
}

/** Takes an email apart: headers, the first plain and HTML text in it, and how many files came along. */
function BSRBE_mime($raw, $depth = 0)
{
	$raw = str_replace(array("\r\n", "\r"), "\n", $raw);
	$parts = explode("\n\n", ltrim($raw, "\n"), 2);
	$out = array('headers' => array(), 'subject' => '', 'text' => '', 'html' => '', 'attachments' => 0);
	foreach (explode("\n", preg_replace('/\n[ \t]+/', ' ', $parts[0])) as $line)
		if (preg_match('/^([!-9;-~]{1,100}):\s*(.*)$/', $line, $m))
			$out['headers'][strtolower($m[1])][] = trim($m[2]);
	$h = $out['headers'];
	$body = $parts[1] ?? '';
	$subject = $h['subject'][0] ?? '';
	$decoded = function_exists('iconv_mime_decode') ? @iconv_mime_decode($subject, 2, 'UTF-8') : $subject;
	$out['subject'] = is_string($decoded) && preg_match('//u', $decoded) ? $decoded : '';

	$type = $h['content-type'][0] ?? 'text/plain';
	$param = function ($name) use ($type) { return preg_match('/;\s*' . $name . '\s*=\s*(?:"([^"]*)"|([^\s;]+))/i', $type, $m) ? ($m[1] !== '' ? $m[1] : $m[2] ?? '') : ''; };
	if (stripos($type, 'multipart/') === 0)
	{
		$boundary = $param('boundary');
		if ($boundary === '' || $depth > 5)
			return $out;
		$pieces = preg_split('/^--' . preg_quote($boundary, '/') . '(--)?[ \t]*$/m', $body);
		foreach (array_slice($pieces, 1, 50) as $piece)
		{
			if (trim($piece) === '')
				continue;
			// Each piece starts right after the boundary's line break; without headers of its own the next line is empty.
			$inner = BSRBE_mime(substr($piece, 1, 1) === "\n" ? "content-type: text/plain" . $piece : $piece, $depth + 1);
			foreach (array('text', 'html') as $kind)
				if ($out[$kind] === '')
					$out[$kind] = $inner[$kind];
			$out['attachments'] += $inner['attachments'];
		}
		return $out;
	}
	$plain = stripos($type, 'text/plain') === 0;
	if (stripos($h['content-disposition'][0] ?? '', 'attachment') === 0 || (!$plain && stripos($type, 'text/html') !== 0))
	{
		$out['attachments'] = 1;
		return $out;
	}
	$encoding = strtolower($h['content-transfer-encoding'][0] ?? '');
	if ($encoding === 'base64')
		$body = (string) base64_decode($body);
	elseif ($encoding === 'quoted-printable')
		$body = quoted_printable_decode($body);
	$charset = $param('charset');
	if ($charset !== '' && !preg_match('/^(?:utf-?8|us-ascii)$/i', $charset))
	{
		$converted = function_exists('iconv') && preg_match('/^[\w.:-]{1,40}$/D', $charset) ? @iconv($charset, 'UTF-8//IGNORE', $body) : false;
		$body = is_string($converted) ? $converted : $body;
	}
	if (!preg_match('//u', $body))
		$body = function_exists('iconv') ? (string) @iconv('WINDOWS-1252', 'UTF-8//IGNORE', $body) : '';
	// Flowed text marks the line breaks that it added with a space before them.
	if ($plain && strtolower($param('format')) === 'flowed')
		$body = preg_replace('/(?<!^--)(?<=\S) \n(?=[^\s>])/m', ' ', $body);
	$out[$plain ? 'text' : 'html'] = $body;
	return $out;
}

/** Notes why an email was turned away, and tells its sender if that is any use to them. */
function BSRBE_refuse($code, $route, $member, $topic, $cfg)
{
	global $sourcedir, $txt, $scripturl;
	try
	{
		BSRBE_lang();
		$why = $txt['bsrbe_refused_' . $code];
		BSRBE_log('refused', $why . ' (' . $txt['bsrbe_address'] . ' ' . (int) $route['id_route'] . ')');
		// Only to the member the address belongs to, only for what they can do something about, and at most once an hour.
		if ($cfg['tell'] && $member && in_array($code, array('expired', 'topic', 'empty', 'rate', 'not_allowed'), true) && (int) $route['told_at'] < time() - 3600)
		{
			require_once($sourcedir . '/Subs-Post.php');
			BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET told_at = {int:now} WHERE id_route = {int:id}', array('now' => time(), 'id' => (int) $route['id_route']));
			$title = $topic ? BSRBE_emoji(un_htmlspecialchars($topic['subject'])) : '';
			sendmail($member['email_address'], $txt['bsrbe_told_subject'], sprintf($txt['bsrbe_told_body'], BSRBE_emoji(un_htmlspecialchars($member['real_name'])), $title, $why) . "\n\n" . $scripturl . '?topic=' . (int) $route['id_topic'] . '.new#new', null, 'bsrbe' . (int) $route['id_route'], false, 3);
		}
	}
	catch (Throwable $e)
	{
		BSRBE_error('could not note a refused email');
	}
	return array(406, str_replace('_', ' ', $code));
}

/** Notes when the last email came in and what became of it, for the settings page. */
function BSRBE_receive($mail, $cfg)
{
	$result = BSRBE_accept($mail, $cfg);
	updateSettings(array('bsrbe_last' => time() . '|' . $result[1]));
	return $result;
}

function BSRBE_accept($mail, $cfg)
{
	global $smcFunc;
	$token = '';
	foreach ($mail['recipients'] as $address)
		if (preg_match('/^' . preg_quote($cfg['local'], '/') . '([a-f0-9]{48})@' . preg_quote($cfg['domain'], '/') . '$/Di', (string) BSRBE_email(trim((string) $address)), $m)
			// Addresses given out before the first part was changed.
			|| preg_match('/^reply-([a-f0-9]{48})@' . preg_quote($cfg['domain'], '/') . '$/Di', (string) BSRBE_email(trim((string) $address)), $m))
		{
			$token = strtolower($m[1]);
			break;
		}
	if ($token === '')
		return array(406, 'invalid address');
	$route = BSRBE_one('SELECT id_route, id_topic, id_member, sender_email, expires_at, active, told_at FROM {db_prefix}bsrbe_routes WHERE token_hash = {string:hash} LIMIT 1', array('hash' => hash('sha256', $token)));
	if (!$route)
		return array(406, 'unknown address');

	$auth = $mail['auth'];
	$from = preg_match('/([^\s<>,;:"]+@[^\s<>,;:"]+)>?[^@]*$/', $mail['from'], $m) ? BSRBE_email($m[1]) : '';
	$sender = BSRBE_email(trim($mail['sender']));
	$owner = strtolower($route['sender_email']);
	if ($sender !== $owner && $from === $owner && $sender !== '')
		// Some services send from an address of their own on the member's behalf. SPF then says nothing about the member.
		$auth['spf'] = 'none';
	elseif ($sender !== $owner && $from !== $owner)
		return BSRBE_refuse('sender', $route, false, false, $cfg);
	if ($cfg['reject_spam'] && $auth['spam'] === 'yes')
		return BSRBE_refuse('spam', $route, false, false, $cfg);
	if ($cfg['reject_autoreply'] && BSRBE_is_auto_reply($mail['headers'], $mail['subject']))
		return BSRBE_refuse('automatic', $route, false, false, $cfg);
	if ($cfg['require_auth'] && $auth['spf'] !== 'pass' && $auth['dkim'] !== 'pass')
		return BSRBE_refuse('unverified', $route, false, false, $cfg);

	$member = BSRBE_member((int) $route['id_member']);
	if (!$member || (int) $member['is_activated'] !== 1 || strtolower($member['email_address']) !== $owner)
		return BSRBE_refuse('account', $route, false, false, $cfg);
	$topic = BSRBE_topic((int) $route['id_topic']);
	if (!BSRBE_live_route($route))
		return BSRBE_refuse('expired', $route, $member, $topic, $cfg);
	if (!BSRBE_open_topic($topic, $cfg['boards']))
		return BSRBE_refuse('topic', $route, $member, $topic, $cfg);
	$body = '';
	foreach ($mail['bodies'] as $body)
		if ($body !== '')
			break;
	if ($body === '')
		return BSRBE_refuse('empty', $route, $member, $topic, $cfg);
	if (!BSRBE_publication_allowed($member, $topic, true))
		return BSRBE_refuse('not_allowed', $route, $member, $topic, $cfg);
	$subject = BSRBE_fit(BSRBE_unicode_prefix($mail['subject'], 200), 255);

	// Mailgun signs every retry afresh, so duplicates are recognised by the email's own Message-ID (per address).
	// What came with this delivery is recorded too, so that a signed request can't be replayed.
	$message_id = strtolower(trim($mail['headers']['message-id'][0] ?? '', " \t<>"));
	$delivery = preg_match('/^[^\s<>]{3,250}$/D', $message_id) ? hash('sha256', 'msgid|' . (int) $route['id_route'] . '|' . $message_id) : $mail['once'];
	$open = false;
	try
	{
		if (!$smcFunc['db_transaction']('begin'))
			return array(503, 'retry later');
		$open = true;
		$locked = BSRBE_one('SELECT active, expires_at FROM {db_prefix}bsrbe_routes WHERE id_route = {int:id} FOR UPDATE', array('id' => (int) $route['id_route']));
		$known = BSRBE_one('SELECT id_submission FROM {db_prefix}bsrbe_submissions WHERE delivery_hash = {string:hash} OR webhook_token = {string:token} LIMIT 1', array('hash' => $delivery, 'token' => $mail['once']));
		$recent = BSRBE_one('SELECT COUNT(*) AS total FROM {db_prefix}bsrbe_submissions WHERE id_route = {int:route} AND created_at > {int:cutoff}', array('route' => (int) $route['id_route'], 'cutoff' => time() - 3600));
		if ($known || !BSRBE_live_route($locked) || (int) $recent['total'] >= $cfg['rate'])
		{
			$smcFunc['db_transaction']('rollback');
			$open = false;
			return $known ? array(200, 'accepted') : BSRBE_refuse(BSRBE_live_route($locked) ? 'rate' : 'expired', $route, $member, $topic, $cfg);
		}
		// PostgreSQL needs the column that is unique here, and it has to be one of those filled in.
		$smcFunc['db_insert']('ignore', '{db_prefix}bsrbe_submissions',
			array('id_route' => 'int', 'delivery_hash' => 'string-64', 'subject' => 'string-255', 'body' => 'string', 'status' => 'string-16', 'created_at' => 'int', 'id_message' => 'int', 'claimed_at' => 'int', 'auth' => 'string-64', 'webhook_token' => 'string-64', 'attachments' => 'int'),
			array((int) $route['id_route'], $delivery, $subject, $body, 'pending', time(), 0, 0, BSRBE_auth_string($auth), $mail['once'], min(200, (int) $mail['attachments'])),
			array('delivery_hash'));
		$saved = BSRBE_one('SELECT id_submission FROM {db_prefix}bsrbe_submissions WHERE delivery_hash = {string:hash} LIMIT 1', array('hash' => $delivery));
		if (!$saved)
			throw new RuntimeException('Submission missing');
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

	$new = (int) $saved['id_submission'];
	$published = false;
	try
	{
		BSRBE_log('received', BSRBE_auth_string($auth), $new);
		$event = array('id_submission' => $new, 'id_topic' => (int) $route['id_topic']);
		BSRBE_hook('integrate_bsrbe_received', $event);
		BSRBE_ecosystem('reply_email.received', array('submission' => $new, 'topic' => (int) $route['id_topic'], 'member' => (int) $route['id_member']));
		// Optional: straight into the topic, when everything about the sender checks out and they are in a chosen group.
		if ($cfg['autopublish_groups'] && BSRBE_auth_trusted($auth) && array_intersect(BSRBE_member_groups($member), $cfg['autopublish_groups']))
		{
			$result = BSRBE_publish($new, null, true);
			$published = $result[0];
			if (!$published)
				BSRBE_log('auto_skipped', $result[1], $new);
		}
	}
	catch (Throwable $e)
	{
		BSRBE_error('follow-up failed, submission ' . $new);
	}
	BSRBE_count_pending();
	if (!$published && $cfg['alert_staff'])
		BSRBE_alert_staff((int) $route['id_member']);
	return array(200, 'accepted');
}

/** One alert for each reviewer until they have looked, however many replies come in. */
function BSRBE_alert_staff($sender)
{
	global $smcFunc, $sourcedir;
	try
	{
		require_once($sourcedir . '/Subs-Members.php');
		$staff = array_map('intval', membersAllowedTo('bsrbe_review'));
		if (!$staff)
			return;
		$told = array();
		foreach (BSRBE_all('SELECT id_member FROM {db_prefix}user_alerts WHERE id_member IN ({array_int:staff}) AND is_read = 0 AND content_type = {string:type} AND content_action = {string:waiting}', array('staff' => $staff, 'type' => 'bsrbe', 'waiting' => 'waiting')) as $row)
			$told[] = (int) $row['id_member'];
		foreach (array_diff($staff, $told, array($sender)) as $id)
			BSRBE_alert($id, 0, 'waiting', '');
	}
	catch (Throwable $e)
	{
		BSRBE_error('staff alert failed');
	}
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
	$s = BSRBE_one('SELECT s.*, r.id_topic, r.id_member, r.sender_email
		FROM {db_prefix}bsrbe_submissions AS s JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
		WHERE s.id_submission = {int:id}', array('id' => (int) $id));
	if (!$s || $s['status'] !== 'pending')
		return array(false, 'bsrbe_error_15');
	if (!$cfg['enabled'])
		return array(false, 'bsrbe_error_16');
	$t = BSRBE_topic((int) $s['id_topic']);
	$m = BSRBE_member((int) $s['id_member']);
	if (!BSRBE_open_topic($t) || !$m || (int) $m['is_activated'] !== 1 || !hash_equals(strtolower($m['email_address']), strtolower($s['sender_email'])))
		return array(false, 'bsrbe_error_18');
	if (!BSRBE_publication_allowed($m, $t, !$auto))
		return array(false, 'bsrbe_error_19');

	$raw = $edited === null ? $s['body'] : $edited;
	if (!is_string($raw) || strlen($raw) > 131072 || !preg_match('//u', $raw))
		return array(false, 'bsrbe_error_20');
	$raw = trim(str_replace(array("\r\n", "\r"), "\n", BSRBE_emoji($raw)));
	if ($raw === '')
		return array(false, 'bsrbe_error_empty');
	$was_edited = $edited !== null && $raw !== trim(BSRBE_emoji($s['body']));

	require_once($sourcedir . '/Subs-Post.php');
	$body = $smcFunc['htmlspecialchars']($raw, ENT_QUOTES);
	// Plain email text: neutralise BBCode so nothing embeds unexpectedly.
	$body = str_replace(array('[', ']'), array('&#91;', '&#93;'), $body);
	preparsecode($body);
	$limit = (int) ($modSettings['max_messageLength'] ?? 0);
	if ($body === '' || ($limit && $limit <= 65535 && strlen($body) > 65534) || (!empty($modSettings['max_messageLength']) && $smcFunc['strlen']($body) > (int) $modSettings['max_messageLength']))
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
		BSRBE_log($auto ? 'auto_published' : 'published', ($was_edited ? 'edited, ' : '') . 'message ' . (int) $msg['id'], $id);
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
	BSRBE_count_pending();
	return array(true, (int) $msg['id']);
}

function BSRBE_reject($id, $reason = '')
{
	global $smcFunc, $user_info;
	$reason = BSRBE_fit(BSRBE_unicode_prefix(trim(str_replace(array("\r", "\n"), ' ', (string) $reason)), 200), 255);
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
	BSRBE_log('rejected', $reason, $id);
	if (BSRBE_config()['alert'] && $s['topic_subject'] !== null)
		BSRBE_alert((int) $s['id_member'], (int) $s['id_topic'], 'rejected', $s['topic_subject'], 0, $reason);
	BSRBE_count_pending();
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
			json_encode(array('subject' => BSRBE_emoji(un_htmlspecialchars((string) $subject)), 'topic' => $topic, 'msg' => $msg, 'reason' => $reason))),
		array('id_alert'));
	updateMemberData($member, array('alerts' => '+'));
}

/* =========================================================================
 * Reply addresses in notification emails
 * ====================================================================== */

/** What a topic notification is about, and whether that topic takes replies. Worked out once for all of its recipients. */
function BSRBE_mail_topic($kind, $number, $message)
{
	static $known = array();
	$key = $kind . $number;
	if (isset($known[$key]))
		return $known[$key];
	$topic = $number;
	// SMF puts the topic in its notifications; quotes and mentions name the message.
	if ($kind !== 'm' && $kind !== 't')
		$topic = (int) (BSRBE_one('SELECT id_topic FROM {db_prefix}messages WHERE id_msg = {int:msg}', array('msg' => $number))['id_topic'] ?? 0);
	elseif (preg_match_all('/[?;&]topic=([0-9]{1,10})/', $message, $links) && !in_array((string) $number, $links[1], true))
		$topic = 0;
	return $known[$key] = $topic && BSRBE_open_topic(BSRBE_topic($topic)) ? $topic : 0;
}

/** Adds a private Reply-To to a notification for one member about one topic. */
function BSRBE_add_address($kind, $number, &$message, &$headers, $to_array)
{
	global $txt, $smcFunc;
	try
	{
		$cfg = BSRBE_config();
		if (!BSRBE_ready($cfg) || !is_array($to_array) || count($to_array) !== 1 || !is_string($message) || !($topic = BSRBE_mail_topic($kind, $number, $message)))
			return;
		$address = trim((string) reset($to_array));
		if (($email = BSRBE_email($address)) === '')
			return;
		$now = time();
		// The member, their choice and the address they already have for this topic, all at once.
		$rows = BSRBE_all('SELECT m.id_member, m.is_activated, th.value AS optout, r.id_route, r.token_hash, r.created_at
			FROM {db_prefix}members AS m
				LEFT JOIN {db_prefix}themes AS th ON (th.id_member = m.id_member AND th.id_theme = 1 AND th.variable = {string:optout})
				LEFT JOIN {db_prefix}bsrbe_routes AS r ON (r.id_member = m.id_member AND r.id_topic = {int:topic} AND r.origin = {string:auto} AND r.active = 1 AND r.expires_at > {int:soon} AND r.sender_email = {string:lower})
			WHERE m.email_address = {string:email}
			ORDER BY r.expires_at DESC LIMIT 5', array('optout' => 'bsrbe_optout', 'topic' => $topic, 'auto' => 'auto', 'soon' => $now + 3 * 86400, 'lower' => $email, 'email' => $address));
		if (!$rows || count(array_unique(array_column($rows, 'id_member'))) !== 1 || (int) $rows[0]['is_activated'] !== 1 || !empty($rows[0]['optout']))
			return;
		$member = (int) $rows[0]['id_member'];
		$token = '';
		foreach ($rows as $row)
			if ($row['id_route'] !== null)
				foreach (array(BSRBE_token($member, $topic, $email, $row['created_at']), BSRBE_auto_token($row['id_route'])) as $try)
					if ($token === '' && hash_equals(trim($row['token_hash']), hash('sha256', $try)))
						$token = $try;
		if ($token === '')
		{
			$token = BSRBE_token($member, $topic, $email, $now);
			$smcFunc['db_insert']('ignore', '{db_prefix}bsrbe_routes',
				array('id_member' => 'int', 'id_topic' => 'int', 'sender_email' => 'string-254', 'token_hash' => 'string-64', 'expires_at' => 'int', 'active' => 'int', 'created_at' => 'int', 'origin' => 'string-8', 'uses' => 'int', 'last_used' => 'int'),
				array($member, $topic, $email, hash('sha256', $token), $now + $cfg['lifetime'] * 86400, 1, $now, 'auto', 0, 0),
				array('token_hash'));
		}

		$eol = strpos($headers, "\r\n") !== false ? "\r\n" : "\n";
		$headers = rtrim(preg_replace('/^Reply-To:[^\n]*\n?/mi', '', $headers), "\r\n") . $eol . 'Reply-To: <' . $cfg['local'] . $token . '@' . $cfg['domain'] . '>' . $eol;

		// A line that quoted copies can be cut off at.
		BSRBE_lang();
		$html = preg_match('/<(?:html|body|br|p|div|table)\b/i', $message);
		$beol = strpos($message, "\r\n") !== false ? "\r\n" : "\n";
		$message = '##- ' . $txt['bsrbe_mail_marker'] . ' -##' . ($html ? '<br><br>' : '') . $beol . $beol . $message;
	}
	catch (Throwable $e)
	{
		BSRBE_error('reply address could not be added');
	}
}

/* =========================================================================
 * Upkeep
 * ====================================================================== */

function BSRBE_tidy()
{
	$cfg = BSRBE_config();
	// Addresses for topics that are gone, and those that expired over 30 days ago without ever being used, are just clutter.
	BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE active = 1 AND id_topic NOT IN (SELECT id_topic FROM {db_prefix}topics)');
	BSRBE_query('DELETE FROM {db_prefix}bsrbe_routes WHERE (expires_at < {int:cutoff} OR active = 0) AND created_at < {int:cutoff} AND uses = 0
		AND id_route NOT IN (SELECT id_route FROM {db_prefix}bsrbe_submissions)', array('cutoff' => time() - 30 * 86400));
	BSRBE_query('DELETE FROM {db_prefix}bsrbe_audit WHERE created_at < {int:cutoff}', array('cutoff' => time() - 365 * 86400));
	if ($cfg['retention'] > 0)
		BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET body = {string:empty} WHERE status IN ({array_string:done}) AND created_at < {int:cutoff} AND body != {string:empty}',
			array('empty' => '', 'done' => array('published', 'rejected', 'failed'), 'cutoff' => time() - $cfg['retention'] * 86400));
	BSRBE_count_pending();
}

function BSRBE_forget($members)
{
	if (!$members)
		return;
	$params = array('members' => $members, 'empty' => '', 'pending' => 'pending', 'rejected' => 'rejected');
	BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET status = CASE WHEN status = {string:pending} THEN {string:rejected} ELSE status END, subject = {string:empty}, body = {string:empty}
		WHERE id_route IN (SELECT id_route FROM {db_prefix}bsrbe_routes WHERE id_member IN ({array_int:members}))', $params);
	BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET sender_email = {string:empty}, active = 0 WHERE id_member IN ({array_int:members})', $params);
	BSRBE_count_pending();
}
