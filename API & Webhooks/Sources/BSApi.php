<?php
/**
 * BoredSkull API & Webhooks 1.0.0
 * ISC licence. SMF 2.1.x, PHP 7.0+.
 *
 * REST API with per-key scopes (keys always act as a real member and can never
 * exceed that member's forum permissions), signed outgoing webhooks, a module
 * registry for BoredSkull ecosystem mods, and bridges to Federation and
 * Automation Rules.
 */
if (!defined('SMF')) die('No direct access');

define('BSAPI_VERSION', '1.0.0');

/* ------------------------------------------------------------------------
 * Registry: scopes, events, modules
 * --------------------------------------------------------------------- */

/** Core scopes => array(label key, available to member keys). */
function BSAPI_core_scopes()
{
	return array(
		'read' => true,
		'read:members' => true,
		'write:posts' => true,
		'read:pm' => true,
		'write:pm' => true,
		'federation' => true,
		'automation' => false,
	);
}

/** Core events (raised by this mod). */
function BSAPI_core_events()
{
	return array('topic.created', 'post.created', 'post.edited', 'post.deleted', 'topic.deleted', 'member.registered');
}

/**
 * Reserved ecosystem events. They appear in the webhook event picker straight away
 * and are raised by each BoredSkull mod through BSAPI_event().
 */
function BSAPI_ecosystem_events()
{
	return array(
		'federation' => array('federation.follow', 'federation.unfollow', 'federation.inbound_post', 'federation.boost', 'federation.delivery_failed'),
		'qa' => array('qa.question_asked', 'qa.answer_accepted'),
		'solved' => array('solved.topic_solved'),
		'trust' => array('trust.level_changed'),
		'clubs' => array('clubs.member_joined', 'clubs.club_created'),
		'events' => array('events.rsvp'),
		'gallery' => array('gallery.item_added'),
		'downloads' => array('downloads.file_added'),
		'classifieds' => array('classifieds.listing_created'),
		'blogs' => array('blogs.entry_published'),
		'reactions' => array('reactions.received'),
		'forms' => array('forms.submitted'),
		'automation' => array('automation.rule_done'),
	);
}

/**
 * Modules registered by other mods through integrate_bsapi_modules(&$modules):
 *   $modules['qa'] = array(
 *     'name' => 'Q&A', 'version' => '1.2.0',
 *     'scopes' => array('qa:read' => array('label' => 'Read questions', 'member' => true)),
 *     'routes' => array(array('GET', 'v1/qa/questions/{id}', 'QA_api_question', 'qa:read')),
 *     'events' => array('qa.answer_accepted' => 'Answer accepted'),
 *   );
 */
function BSAPI_modules($include_disabled = false)
{
	global $modSettings;
	static $cache = null;
	if ($cache === null)
	{
		$modules = array();
		if (function_exists('call_integration_hook'))
		{
			try
			{
				call_integration_hook('integrate_bsapi_modules', array(&$modules));
			}
			catch (Throwable $e)
			{
				log_error('BoredSkull API: module registration failed', 'general');
			}
		}
		$clean = array();
		foreach (is_array($modules) ? $modules : array() as $id => $m)
		{
			if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,31}$/', $id) || !is_array($m) || $id === 'core')
				continue;
			$mod = array(
				'id' => $id,
				'name' => isset($m['name']) ? mb_substr((string) $m['name'], 0, 60) : $id,
				'version' => isset($m['version']) ? substr((string) $m['version'], 0, 20) : '',
				'scopes' => array(),
				'routes' => array(),
				'events' => array(),
			);
			foreach (isset($m['scopes']) && is_array($m['scopes']) ? $m['scopes'] : array() as $s => $info)
				if (is_string($s) && preg_match('/^' . $id . ':[a-z_]{1,24}$/', $s))
					$mod['scopes'][$s] = array('label' => is_array($info) && isset($info['label']) ? mb_substr((string) $info['label'], 0, 80) : $s, 'member' => is_array($info) && !empty($info['member']));
			foreach (isset($m['routes']) && is_array($m['routes']) ? $m['routes'] : array() as $r)
				if (is_array($r) && count($r) >= 4 && in_array($r[0], array('GET', 'POST', 'PUT', 'PATCH', 'DELETE'), true)
					&& preg_match('~^v1/' . $id . '(/[a-z0-9_{}-]+)*$~', (string) $r[1]) && is_callable($r[2]) && isset($mod['scopes'][$r[3]]))
					$mod['routes'][] = array($r[0], (string) $r[1], $r[2], (string) $r[3]);
			// A module may only raise events under its own prefix (qa.*), so it can't shadow core or other modules' events.
			foreach (isset($m['events']) && is_array($m['events']) ? $m['events'] : array() as $ev => $label)
				if (is_string($ev) && preg_match('/^' . $id . '\.[a-z_]{1,31}$/', $ev))
					$mod['events'][$ev] = mb_substr((string) $label, 0, 80);
			$clean[$id] = $mod;
		}
		$cache = $clean;
	}
	if ($include_disabled)
		return $cache;
	$off = array_filter(explode(',', isset($modSettings['bsapi_disabled_modules']) ? $modSettings['bsapi_disabled_modules'] : ''));
	return array_diff_key($cache, array_flip($off));
}

/** Every scope => array(label, member). */
function BSAPI_all_scopes()
{
	global $txt;
	loadLanguage('BSApi');
	$out = array();
	foreach (BSAPI_core_scopes() as $s => $member)
		$out[$s] = array('label' => $txt['bsapi_scope_' . str_replace(':', '_', $s)], 'member' => $member, 'module' => 'core');
	foreach (BSAPI_modules() as $id => $m)
		foreach ($m['scopes'] as $s => $info)
			$out[$s] = array('label' => $info['label'], 'member' => $info['member'], 'module' => $id);
	return $out;
}

/** Every event => label, grouped by module id. */
function BSAPI_all_events()
{
	global $txt;
	loadLanguage('BSApi');
	$out = array('core' => array());
	foreach (BSAPI_core_events() as $e)
		$out['core'][$e] = $txt['bsapi_ev_' . str_replace('.', '_', $e)];
	foreach (BSAPI_ecosystem_events() as $mod => $list)
		foreach ($list as $e)
			$out[$mod][$e] = isset($txt['bsapi_ev_' . str_replace('.', '_', $e)]) ? $txt['bsapi_ev_' . str_replace('.', '_', $e)] : $e;
	foreach (BSAPI_modules() as $id => $m)
		foreach ($m['events'] as $e => $label)
			if (!isset($out[strtok($e, '.')][$e]))
				$out[$id][$e] = $label;
	return $out;
}

function BSAPI_event_known($event)
{
	foreach (BSAPI_all_events() as $list)
		if (isset($list[$event]))
			return true;
	return false;
}

/* ------------------------------------------------------------------------
 * Authentication
 * --------------------------------------------------------------------- */

function BSAPI_is_api_request()
{
	return isset($_REQUEST['action']) && $_REQUEST['action'] === 'api';
}

/** Token from Authorization: Bearer or X-API-Key. Never from the query string. */
function BSAPI_bearer()
{
	$h = '';
	foreach (array('HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION') as $k)
		if (!empty($_SERVER[$k]))
		{
			$h = (string) $_SERVER[$k];
			break;
		}
	if ($h === '' && function_exists('apache_request_headers'))
		foreach ((array) apache_request_headers() as $name => $v)
			if (strtolower($name) === 'authorization')
				$h = (string) $v;
	if (preg_match('/^Bearer\s+(bsk_[a-f0-9]{48})$/i', trim($h), $m))
		return strtolower($m[1]);
	if (!empty($_SERVER['HTTP_X_API_KEY']) && preg_match('/^bsk_[a-f0-9]{48}$/i', trim($_SERVER['HTTP_X_API_KEY'])))
		return strtolower(trim($_SERVER['HTTP_X_API_KEY']));
	return '';
}

function BSAPI_new_token()
{
	return 'bsk_' . bin2hex(random_bytes(24));
}

function BSAPI_hash($token)
{
	return hash('sha256', $token);
}

function BSAPI_ip_allowed($ip, $list)
{
	$list = trim((string) $list);
	if ($list === '')
		return true;
	foreach (preg_split('/[\s,]+/', $list) as $rule)
	{
		if ($rule === '')
			continue;
		if (strpos($rule, '/') === false)
		{
			if ($rule === $ip)
				return true;
			continue;
		}
		list($net, $bits) = explode('/', $rule, 2);
		$bits = (int) $bits;
		if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && filter_var($net, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $bits >= 0 && $bits <= 32)
		{
			$mask = $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;
			if ((ip2long($ip) & $mask) === (ip2long($net) & $mask))
				return true;
		}
	}
	return false;
}

/**
 * integrate_verify_user: authenticates API requests by key. SMF then loads the key
 * owner's settings and permissions, so every permission check applies to them.
 * Requests without a valid key never fall back to cookie sessions (see dispatch).
 */
function BSAPI_verify_user()
{
	global $smcFunc;
	if (!BSAPI_is_api_request())
		return 0;
	BSAPI_start_guard();
	BSAPI_ignore_login_cookie();
	$token = BSAPI_bearer();
	if ($token === '')
		return 0;
	$GLOBALS['bsapi_key'] = null;
	$GLOBALS['bsapi_auth_error'] = 'invalid_key';
	try
	{
		$r = $smcFunc['db_query']('', '
			SELECT k.*, m.is_activated
			FROM {db_prefix}bsapi_keys AS k
				INNER JOIN {db_prefix}members AS m ON (m.id_member = k.id_member)
			WHERE k.token_hash = {string:hash}
			LIMIT 1',
			array('hash' => BSAPI_hash($token))
		);
		$key = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
	}
	catch (Throwable $e)
	{
		return 0;
	}
	if (!$key || !hash_equals((string) $key['token_hash'], BSAPI_hash($token)) || (int) $key['revoked'])
		return 0;
	if ((int) $key['expires_at'] && (int) $key['expires_at'] < time())
	{
		$GLOBALS['bsapi_auth_error'] = 'key_expired';
		return 0;
	}
	if ((int) $key['is_activated'] !== 1)
	{
		$GLOBALS['bsapi_auth_error'] = 'owner_inactive';
		return 0;
	}
	$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	if (!BSAPI_ip_allowed($ip, $key['ip_allow']))
	{
		$GLOBALS['bsapi_auth_error'] = 'ip_not_allowed';
		return 0;
	}
	$key['scope_list'] = BSAPI_key_scopes($key);
	$GLOBALS['bsapi_key'] = $key;
	$GLOBALS['bsapi_auth_error'] = '';
	return (int) $key['id_member'];
}

/**
 * integrate_verify_tfa: a valid API key is the second factor for its own owner, so
 * members with two-factor login can still use keys (without this SMF quietly
 * dropped them to a guest).
 */
function BSAPI_verify_tfa($id_member, $user_settings = array())
{
	return BSAPI_is_api_request() && !empty($GLOBALS['bsapi_key']) && (int) $GLOBALS['bsapi_key']['id_member'] === (int) $id_member;
}

/** integrate_force_tfasetup: never redirect an API call to the 2FA setup page. */
function BSAPI_force_tfasetup(&$force)
{
	if (BSAPI_is_api_request())
		$force = false;
}

/**
 * Keyless or bad-key API calls must never run as the browser's logged-in member.
 * SMF would fall back to the login cookie (or the session copy of it), so hand it
 * an empty cookie that names no member. Only $_COOKIE for this request changes:
 * nothing is sent back to the browser, so nobody is logged out.
 */
function BSAPI_ignore_login_cookie()
{
	global $cookiename, $modSettings;
	if (empty($cookiename) || !function_exists('url_parts'))
		return;
	list($domain, $path) = url_parts(!empty($modSettings['localCookies']), !empty($modSettings['globalCookies']));
	$_COOKIE[$cookiename] = json_encode(array(0, '', 0, $domain, $path));
}

/**
 * Anything SMF prints instead of our JSON (ban screen, maintenance, guest access
 * off, a fatal error deep inside SMF) is turned into a JSON error, so clients
 * never have to parse an HTML page.
 */
function BSAPI_start_guard()
{
	static $started = false;
	if ($started)
		return;
	$started = true;
	$GLOBALS['bsapi_responded'] = false;
	ob_start('BSAPI_guard');
}

function BSAPI_guard($buffer, $phase = PHP_OUTPUT_HANDLER_FINAL)
{
	global $context;
	static $kept = '';
	if (!empty($GLOBALS['bsapi_responded']))
		return $buffer;
	$kept .= $buffer;
	if (!($phase & PHP_OUTPUT_HANDLER_FINAL) && !($phase & PHP_OUTPUT_HANDLER_END))
		return '';
	$tpl = isset($context['sub_template']) ? $context['sub_template'] : '';
	$current = (int) http_response_code();
	if ($tpl === 'kick_guest')
		list($status, $code, $msg) = array(401, 'key_required', 'An API key is required');
	elseif ($tpl === 'maintenance')
		list($status, $code, $msg) = array(503, 'maintenance', 'The forum is in maintenance mode');
	elseif ($tpl === 'fatal_error')
	{
		$status = $current >= 400 ? $current : 403;
		$code = $status === 404 ? 'not_found' : ($status === 403 ? 'forbidden' : 'forum_error');
		$msg = isset($context['error_message']) ? BSAPI_plain((string) $context['error_message']) : 'Forum error';
	}
	else
		list($status, $code, $msg) = array(500, 'server_error', 'Unexpected response');
	$kept = '';
	if (!empty($GLOBALS['bsapi_req']))
	{
		try
		{
			list($key_id, $method, $path) = $GLOBALS['bsapi_req'];
			if (!empty($GLOBALS['bsapi_idem_open']))
				BSAPI_idem_finish($key_id, $GLOBALS['bsapi_idem_open']);
			BSAPI_log_request($key_id, $method, $path, $status);
		}
		catch (Throwable $e)
		{
		}
	}
	if (!headers_sent())
	{
		header_remove('Location');
		header_remove('Content-Encoding');
		http_response_code($status);
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store');
		BSAPI_cors_headers();
	}
	return json_encode(BSAPI_error_body($code, mb_substr($msg, 0, 300)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
}

function BSAPI_key_scopes($key)
{
	$list = json_decode((string) $key['scopes'], true);
	$list = is_array($list) ? $list : array();
	$all = BSAPI_all_scopes();
	$out = array();
	foreach ($list as $s)
		if (isset($all[$s]) && ($key['kind'] === 'app' || $all[$s]['member']))
			$out[] = $s;
	return $out;
}

/* ------------------------------------------------------------------------
 * Dispatch
 * --------------------------------------------------------------------- */

class BSAPI_Error extends Exception
{
	public $status;
	public $codeName;
	public function __construct($status, $code, $message = '')
	{
		parent::__construct($message !== '' ? $message : $code);
		$this->status = (int) $status;
		$this->codeName = $code;
	}
}

function BSAPI_out($status, $data, $headers = array())
{
	global $context;
	$GLOBALS['bsapi_responded'] = true;
	$context['template_layers'] = array();
	while (ob_get_level() > 0)
		@ob_end_clean();
	if (!headers_sent())
	{
		http_response_code((int) $status);
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');
		BSAPI_cors_headers();
		foreach ($headers as $k => $v)
			header($k . ': ' . $v);
	}
	if ((int) $status !== 204)
		echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR);
	if (empty($GLOBALS['bsapi_no_exit']))
	{
		if (function_exists('obExit'))
			obExit(false, false);
		exit;
	}
}

/** The request's Origin, if the admin allowed it (Settings > Browser apps). Keys never travel in cookies, so reflecting it is safe. */
function BSAPI_cors_origin()
{
	global $modSettings;
	$origin = isset($_SERVER['HTTP_ORIGIN']) ? trim((string) $_SERVER['HTTP_ORIGIN']) : '';
	$list = isset($modSettings['bsapi_cors']) ? trim((string) $modSettings['bsapi_cors']) : '';
	if ($origin === '' || $list === '' || !preg_match('~^https?://[a-z0-9.-]+(:\d{1,5})?$~i', $origin))
		return '';
	foreach (preg_split('/[\s,]+/', $list) as $allowed)
		if ($allowed === '*' || ($allowed !== '' && strcasecmp(rtrim($allowed, '/'), $origin) === 0))
			return $origin;
	return '';
}

function BSAPI_cors_headers($preflight = false)
{
	$origin = BSAPI_cors_origin();
	if ($origin === '' || headers_sent())
		return false;
	header('Access-Control-Allow-Origin: ' . $origin);
	header('Vary: Origin');
	header('Access-Control-Expose-Headers: X-RateLimit-Limit, X-RateLimit-Remaining, Retry-After, Idempotency-Replayed');
	if ($preflight)
	{
		header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
		header('Access-Control-Allow-Headers: Authorization, X-API-Key, Content-Type, Idempotency-Key');
		header('Access-Control-Max-Age: 600');
	}
	return true;
}

function BSAPI_error_body($code, $message)
{
	return array('error' => array('code' => $code, 'message' => $message));
}

/** Core routes: method, pattern, handler, scope (null = public read allowed). */
function BSAPI_core_routes()
{
	return array(
		array('GET', 'v1', 'BSAPI_r_index', null),
		array('GET', 'v1/openapi.json', 'BSAPI_r_openapi', null),
		array('GET', 'v1/me', 'BSAPI_r_me', 'read'),
		array('GET', 'v1/recent', 'BSAPI_r_recent', 'read'),
		array('GET', 'v1/boards', 'BSAPI_r_boards', 'read'),
		array('GET', 'v1/boards/{id}/topics', 'BSAPI_r_board_topics', 'read'),
		array('POST', 'v1/boards/{id}/topics', 'BSAPI_r_new_topic', 'write:posts'),
		array('GET', 'v1/topics/{id}', 'BSAPI_r_topic', 'read'),
		array('GET', 'v1/topics/{id}/posts', 'BSAPI_r_topic_posts', 'read'),
		array('POST', 'v1/topics/{id}/replies', 'BSAPI_r_reply', 'write:posts'),
		array('GET', 'v1/posts/{id}', 'BSAPI_r_post', 'read'),
		array('PATCH', 'v1/posts/{id}', 'BSAPI_r_edit_post', 'write:posts'),
		array('DELETE', 'v1/posts/{id}', 'BSAPI_r_delete_post', 'write:posts'),
		array('GET', 'v1/members/{id}', 'BSAPI_r_member', 'read:members'),
		array('GET', 'v1/pm', 'BSAPI_r_pm_list', 'read:pm'),
		array('POST', 'v1/pm', 'BSAPI_r_pm_send', 'write:pm'),
		array('GET', 'v1/federation', 'BSAPI_r_federation', 'federation'),
		array('POST', 'v1/automation/events', 'BSAPI_r_automation', 'automation'),
	);
}

/** Routes that a guest (no key) may call when public read is on. */
function BSAPI_public_routes()
{
	return array('v1', 'v1/openapi.json', 'v1/recent', 'v1/boards', 'v1/boards/{id}/topics', 'v1/topics/{id}', 'v1/topics/{id}/posts', 'v1/posts/{id}');
}

function BSAPI_match($method, $path)
{
	$routes = BSAPI_core_routes();
	foreach (BSAPI_modules() as $m)
		foreach ($m['routes'] as $r)
			$routes[] = $r;
	$allowed = array();
	foreach ($routes as $r)
	{
		$regex = '~^' . preg_replace('~\\\\\{([a-z_]+)\\\\\}~', '(?P<$1>[0-9]{1,10})', preg_quote($r[1], '~')) . '$~';
		if (!preg_match($regex, $path, $m))
			continue;
		if ($r[0] !== $method)
		{
			$allowed[] = $r[0];
			continue;
		}
		$params = array();
		foreach ($m as $k => $v)
			if (is_string($k))
				$params[$k] = (int) $v;
		return array('route' => $r, 'params' => $params);
	}
	return $allowed ? array('allowed' => array_unique($allowed)) : null;
}

/** Fixed-window per-minute limit. Returns array(limit, remaining). */
function BSAPI_rate($bucket, $limit)
{
	global $smcFunc;
	$window = (int) floor(time() / 60);
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_rate
		SET hits = CASE WHEN win = {int:win} THEN hits + 1 ELSE 1 END, win = {int:win}
		WHERE rkey = {string:key}',
		array('win' => $window, 'key' => $bucket)
	);
	if (!$smcFunc['db_affected_rows']())
		$smcFunc['db_insert']('ignore', '{db_prefix}bsapi_rate', array('rkey' => 'string-64', 'win' => 'int', 'hits' => 'int'), array($bucket, $window, 1), array('rkey'));
	$r = $smcFunc['db_query']('', 'SELECT hits FROM {db_prefix}bsapi_rate WHERE rkey = {string:key}', array('key' => $bucket));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	$hits = $row ? (int) $row['hits'] : 1;
	return array($limit, max(0, $limit - $hits), $hits > $limit);
}

function BSAPI_log_request($key_id, $method, $route, $status)
{
	global $smcFunc;
	try
	{
		$smcFunc['db_insert']('', '{db_prefix}bsapi_log',
			array('id_key' => 'int', 'method' => 'string-8', 'route' => 'string-120', 'status' => 'int', 'logged_at' => 'int', 'ip' => 'string-45'),
			array((int) $key_id, $method, substr($route, 0, 120), (int) $status, time(), isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : ''),
			array('id_log')
		);
	}
	catch (Throwable $e)
	{
	}
}

function BSAPI_body()
{
	$raw = file_get_contents('php://input', false, null, 0, 65537);
	if ($raw === false || $raw === '')
		return array();
	if (strlen($raw) > 65536)
		throw new BSAPI_Error(413, 'payload_too_large', 'Request body over 64 KB');
	$d = json_decode($raw, true);
	if (!is_array($d))
		throw new BSAPI_Error(400, 'invalid_json', 'Body must be a JSON object');
	return $d;
}

/**
 * Idempotency-Key support for POST/PUT/PATCH/DELETE: a retried request with the same
 * key and the same body gets the first (successful) response back instead of
 * creating a second post or PM. Kept for 24 hours, per API key.
 */
function BSAPI_idem_begin($key_id, $header, $fingerprint)
{
	global $smcFunc;
	if (!preg_match('/^[A-Za-z0-9_.:-]{1,80}$/', $header))
		throw new BSAPI_Error(400, 'invalid_idempotency_key', 'Idempotency-Key must be 1-80 characters: letters, numbers, _ . : -');
	$hash = hash('sha256', $header);
	$smcFunc['db_insert']('ignore', '{db_prefix}bsapi_idem',
		array('id_key' => 'int', 'ikey' => 'string-64', 'fingerprint' => 'string-64', 'status' => 'int', 'response' => 'string', 'created_at' => 'int'),
		array((int) $key_id, $hash, $fingerprint, 0, '', time()),
		array('id_key', 'ikey'));
	if ($smcFunc['db_affected_rows']())
		return array('hash' => $hash);
	$r = $smcFunc['db_query']('', 'SELECT fingerprint, status, response, created_at FROM {db_prefix}bsapi_idem WHERE id_key = {int:k} AND ikey = {string:h}', array('k' => (int) $key_id, 'h' => $hash));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row)
		return array('hash' => $hash);
	if ($row['fingerprint'] !== $fingerprint)
		throw new BSAPI_Error(422, 'idempotency_mismatch', 'This Idempotency-Key was already used for a different request');
	if (!(int) $row['status'])
		throw new BSAPI_Error(409, 'in_progress', 'A request with this Idempotency-Key is still running');
	return array('replay' => array((int) $row['status'], json_decode((string) $row['response'], true)));
}

function BSAPI_idem_finish($key_id, $idem, $status = 0, $data = null)
{
	global $smcFunc;
	$GLOBALS['bsapi_idem_open'] = null;
	if (empty($idem['hash']))
		return;
	// Stored as ASCII JSON (\u escapes): databases without utf8mb4 would otherwise turn emoji into &#…; entities.
	$json = $status >= 200 && $status < 300 ? json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) : '';
	if ($json !== '' && strlen($json) <= 65535)
		$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_idem SET status = {int:s}, response = {string:r} WHERE id_key = {int:k} AND ikey = {string:h}',
			array('s' => (int) $status, 'r' => $json, 'k' => (int) $key_id, 'h' => $idem['hash']));
	else
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_idem WHERE id_key = {int:k} AND ikey = {string:h}', array('k' => (int) $key_id, 'h' => $idem['hash']));
}

/** action=api */
function BSAPI_dispatch()
{
	global $modSettings, $txt, $user_info;
	loadLanguage('BSApi');
	BSAPI_start_guard();
	$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
	$path = trim(preg_replace('~[^a-z0-9/_{}.-]~i', '', isset($_GET['r']) ? (string) $_GET['r'] : 'v1'), '/');
	$path = $path === '' ? 'v1' : strtolower($path);
	$key = isset($GLOBALS['bsapi_key']) ? $GLOBALS['bsapi_key'] : null;
	$key_id = $key ? (int) $key['id_key'] : 0;
	$status = 200;
	$headers = array();
	$idem = null;
	$GLOBALS['bsapi_req'] = array($key_id, $method, $path);
	try
	{
		if (empty($modSettings['bsapi_enabled']))
			throw new BSAPI_Error(503, 'api_disabled', 'The API is switched off');

		if (BSAPI_bearer() !== '' && !$key)
			throw new BSAPI_Error(401, isset($GLOBALS['bsapi_auth_error']) && $GLOBALS['bsapi_auth_error'] !== '' ? $GLOBALS['bsapi_auth_error'] : 'invalid_key', 'Invalid, revoked or expired API key');
		// Belt and braces: SMF must have signed in exactly the key's owner.
		if ($key && (int) $user_info['id'] !== (int) $key['id_member'])
			throw new BSAPI_Error(401, 'owner_unavailable', 'The key owner could not be signed in');

		// Without a key, requests run as a guest (the login cookie is ignored), so no CSRF.
		$public = !$key;
		$GLOBALS['bsapi_public'] = $public;

		if ($public)
			list($limit, $remaining, $over) = BSAPI_rate('ip:' . sha1(isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : ''), max(1, (int) (isset($modSettings['bsapi_rate_public']) ? $modSettings['bsapi_rate_public'] : 30)));
		else
		{
			$limit = (int) $key['rate_limit'] ? (int) $key['rate_limit'] : max(1, (int) (isset($modSettings['bsapi_rate_default']) ? $modSettings['bsapi_rate_default'] : 60));
			list($limit, $remaining, $over) = BSAPI_rate('key:' . $key_id, $limit);
		}
		$headers = array('X-RateLimit-Limit' => $limit, 'X-RateLimit-Remaining' => $remaining);
		if ($over)
		{
			$headers['Retry-After'] = 60 - time() % 60;
			throw new BSAPI_Error(429, 'rate_limited', 'Too many requests');
		}

		$match = BSAPI_match($method, $path);
		if (!$match)
			throw new BSAPI_Error(404, 'not_found', 'No such endpoint');
		if (isset($match['allowed']))
		{
			$headers['Allow'] = implode(', ', $match['allowed']);
			throw new BSAPI_Error(405, 'method_not_allowed', 'Method not allowed');
		}
		$route = $match['route'];
		if ($public)
		{
			// The API description (openapi.json) is always public; everything else needs public read.
			if ($route[1] !== 'v1/openapi.json' && (empty($modSettings['bsapi_public_read']) || $method !== 'GET' || !in_array($route[1], BSAPI_public_routes(), true)))
				throw new BSAPI_Error(401, 'key_required', 'An API key is required');
		}
		elseif ($route[3] !== null && !in_array($route[3], $key['scope_list'], true))
			throw new BSAPI_Error(403, 'missing_scope', 'This key lacks the scope: ' . $route[3]);

		$body = $method === 'GET' ? array() : BSAPI_body();

		if (!$public && $method !== 'GET' && !empty($_SERVER['HTTP_IDEMPOTENCY_KEY']))
		{
			$idem = BSAPI_idem_begin($key_id, trim((string) $_SERVER['HTTP_IDEMPOTENCY_KEY']), hash('sha256', $method . ' ' . $path . ' ' . json_encode($body)));
			$GLOBALS['bsapi_idem_open'] = $idem;
			if (isset($idem['replay']))
			{
				$headers['Idempotency-Replayed'] = 'true';
				BSAPI_log_request($key_id, $method, $path, $idem['replay'][0]);
				BSAPI_out($idem['replay'][0], $idem['replay'][1], $headers);
			}
		}

		$ctx = array('key' => $key, 'public' => $public, 'query' => $_GET);
		$result = call_user_func($route[2], $match['params'], $body, $ctx);
		if (!is_array($result) || !isset($result[0]))
			throw new BSAPI_Error(500, 'module_error', 'Module returned an invalid response');
		$status = (int) $result[0];
		$data = isset($result[1]) ? $result[1] : null;
		if ($idem)
			BSAPI_idem_finish($key_id, $idem, $status, $data);
		if (!$public)
			BSAPI_touch_key($key_id);
		BSAPI_log_request($key_id, $method, $path, $status);
		BSAPI_out($status, $data, $headers);
	}
	catch (BSAPI_Error $e)
	{
		if ($idem)
			BSAPI_idem_finish($key_id, $idem);
		BSAPI_log_request($key_id, $method, $path, $e->status);
		BSAPI_out($e->status, BSAPI_error_body($e->codeName, $e->getMessage()), $headers);
	}
	catch (Throwable $e)
	{
		if ($idem)
			BSAPI_idem_finish($key_id, $idem);
		log_error('BoredSkull API error on ' . $path . ': ' . $e->getMessage(), 'general');
		BSAPI_log_request($key_id, $method, $path, 500);
		BSAPI_out(500, BSAPI_error_body('server_error', 'Internal error'), $headers);
	}
}

function BSAPI_touch_key($id)
{
	global $smcFunc;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_keys
		SET last_used = {int:now}, last_ip = {string:ip}
		WHERE id_key = {int:id}',
		array('now' => time(), 'ip' => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '', 'id' => (int) $id)
	);
}

/* ------------------------------------------------------------------------
 * Helpers for handlers (also used by module routes)
 * --------------------------------------------------------------------- */

/** Board visibility: the key owner's {query_see_board}, or guest-visible boards. */
function BSAPI_see_board_sql()
{
	if (!empty($GLOBALS['bsapi_public']))
		return '(FIND_IN_SET(-1, b.member_groups) != 0 AND FIND_IN_SET(-1, b.deny_member_groups) = 0)';
	return '{query_see_board}';
}

function BSAPI_paging($q, $max = 50)
{
	$limit = max(1, min($max, (int) (isset($q['limit']) ? $q['limit'] : 20)));
	$page = max(1, (int) (isset($q['page']) ? $q['page'] : 1));
	return array($limit, ($page - 1) * $limit, $page);
}

function BSAPI_url($kind, $id)
{
	global $scripturl;
	switch ($kind)
	{
		case 'topic':
			return $scripturl . '?topic=' . (int) $id . '.0';
		case 'post':
			return $scripturl . '?msg=' . (int) $id;
		case 'board':
			return $scripturl . '?board=' . (int) $id . '.0';
		case 'member':
			return $scripturl . '?action=profile;u=' . (int) $id;
	}
	return $scripturl;
}

/**
 * Stored forum text back to plain text: numeric entities first (SMF stores emoji and
 * other 4-byte characters as &#128640;), then SMF's own &amp; &lt; &gt; &quot; &#039;.
 * A member who literally typed "&#128640;" has it stored as "&amp;#128640;", so that stays as typed.
 */
function BSAPI_unhtml($s)
{
	$s = preg_replace_callback('~&#(\d{2,7});~', function ($m) {
		$c = (int) $m[1];
		return ($c >= 32 && $c <= 0x10FFFF && ($c < 0xD800 || $c > 0xDFFF)) ? html_entity_decode('&#' . $c . ';', ENT_QUOTES | ENT_HTML5, 'UTF-8') : $m[0];
	}, (string) $s);
	return un_htmlspecialchars($s);
}

/** HTML from SMF (error messages, PM failure reasons) as one line of plain text. */
function BSAPI_plain($html)
{
	$t = preg_replace('~<br\s*/?>|</(p|div|li|h[1-6]|span|strong|em)>~i', ' ', (string) $html);
	$t = html_entity_decode(strip_tags($t), ENT_QUOTES, 'UTF-8');
	return trim(preg_replace('~\s+~u', ' ', $t));
}

function BSAPI_text($s)
{
	$s = (string) $s;
	if (function_exists('censorText'))
		censorText($s);
	return BSAPI_unhtml($s);
}

function BSAPI_post_out($row)
{
	$subject = (string) $row['subject'];
	$body = (string) $row['body'];
	if (function_exists('censorText'))
	{
		censorText($subject);
		censorText($body);
	}
	return array(
		'id' => (int) $row['id_msg'],
		'topic' => (int) $row['id_topic'],
		'board' => (int) $row['id_board'],
		'subject' => BSAPI_unhtml($subject),
		'author' => array('id' => (int) $row['id_member'], 'name' => BSAPI_unhtml((string) $row['poster_name'])),
		'time' => (int) $row['poster_time'],
		'modified' => (int) (isset($row['modified_time']) ? $row['modified_time'] : 0),
		'body' => BSAPI_unhtml(str_replace('<br>', "\n", $body)),
		'body_html' => function_exists('parse_bbc') ? parse_bbc($body, !empty($row['smileys_enabled']), (int) $row['id_msg']) : '',
		'url' => BSAPI_url('post', $row['id_msg']),
	);
}

/** Loads a topic the caller may see, or throws 404. */
function BSAPI_visible_topic($id)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.id_last_msg, t.num_replies, t.num_views, t.locked, t.is_sticky, t.approved,
			m.subject, m.poster_time, m.poster_name, ml.poster_time AS last_time, b.count_posts
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
		WHERE t.id_topic = {int:id}
			AND t.approved = {int:yes}
			AND t.id_redirect_topic = {int:no}
			AND ' . BSAPI_see_board_sql() . '
		LIMIT 1',
		array('id' => (int) $id, 'yes' => 1, 'no' => 0)
	);
	$t = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$t)
		throw new BSAPI_Error(404, 'not_found', 'Topic not found');
	return $t;
}

function BSAPI_topic_out($t)
{
	return array(
		'id' => (int) $t['id_topic'],
		'board' => (int) $t['id_board'],
		'subject' => BSAPI_text($t['subject']),
		'starter' => array('id' => (int) $t['id_member_started'], 'name' => BSAPI_unhtml((string) $t['poster_name'])),
		'created' => (int) $t['poster_time'],
		'last_post' => (int) $t['last_time'],
		'replies' => (int) $t['num_replies'],
		'views' => (int) $t['num_views'],
		'locked' => (bool) $t['locked'],
		'sticky' => (bool) $t['is_sticky'],
		'url' => BSAPI_url('topic', $t['id_topic']),
	);
}

/* ------------------------------------------------------------------------
 * Core handlers. Each returns array(status, data).
 * --------------------------------------------------------------------- */

function BSAPI_r_index($p, $b, $ctx)
{
	global $mbname, $boardurl, $modSettings;
	$routes = array();
	foreach (BSAPI_core_routes() as $r)
		$routes[] = array('method' => $r[0], 'path' => '/' . $r[1], 'scope' => $r[3], 'module' => 'core');
	$mods = array();
	foreach (BSAPI_modules() as $id => $m)
	{
		$mods[] = array('id' => $id, 'name' => $m['name'], 'version' => $m['version'], 'scopes' => array_keys($m['scopes']), 'events' => array_keys($m['events']));
		foreach ($m['routes'] as $r)
			$routes[] = array('method' => $r[0], 'path' => '/' . $r[1], 'scope' => $r[3], 'module' => $id);
	}
	return array(200, array(
		'api' => 'BoredSkull API',
		'version' => BSAPI_VERSION,
		'forum' => array('name' => BSAPI_unhtml($mbname), 'url' => $boardurl),
		'authenticated' => !$ctx['public'],
		'scopes' => $ctx['key'] ? $ctx['key']['scope_list'] : array(),
		'public_read' => !empty($modSettings['bsapi_public_read']),
		'federation' => BSAPI_federation_available(),
		'automation_rules' => function_exists('BSAR_emit'),
		'modules' => $mods,
		'routes' => $ctx['public'] ? array_values(array_filter($routes, function ($r) { return $r['scope'] === null || in_array(ltrim($r['path'], '/'), BSAPI_public_routes(), true); })) : $routes,
	));
}

/** Base URL shown to developers (short address if the admin set one). */
function BSAPI_base_url()
{
	global $modSettings, $scripturl;
	return !empty($modSettings['bsapi_pretty_base']) ? rtrim($modSettings['bsapi_pretty_base'], '/') . '/' : $scripturl . '?action=api;r=';
}

/** GET /v1/openapi.json: an OpenAPI 3.1 description of every endpoint, including modules, for Postman, Insomnia, code generators… */
function BSAPI_r_openapi($p, $b, $ctx)
{
	global $mbname;
	$summaries = array(
		'GET v1' => 'API information and the routes your key can use',
		'GET v1/openapi.json' => 'This document',
		'GET v1/me' => 'The key and its owner',
		'GET v1/recent' => 'Latest posts across visible boards (?since=post ID)',
		'GET v1/boards' => 'Boards you can see',
		'GET v1/boards/{id}/topics' => 'Topics in a board',
		'POST v1/boards/{id}/topics' => 'Start a topic',
		'GET v1/topics/{id}' => 'A topic and its first post',
		'GET v1/topics/{id}/posts' => 'Posts in a topic',
		'POST v1/topics/{id}/replies' => 'Reply to a topic',
		'GET v1/posts/{id}' => 'A post',
		'PATCH v1/posts/{id}' => 'Edit a post',
		'DELETE v1/posts/{id}' => 'Delete a post',
		'GET v1/members/{id}' => 'A public member profile',
		'GET v1/pm' => 'Your personal messages (?unread=1)',
		'POST v1/pm' => 'Send a personal message',
		'GET v1/federation' => 'Federation status',
		'POST v1/automation/events' => 'Start Automation Rules (app keys)',
	);
	$bodies = array(
		'POST v1/boards/{id}/topics' => array('subject' => 'string', 'body' => 'string', 'federate' => 'boolean'),
		'POST v1/topics/{id}/replies' => array('body' => 'string', 'federate' => 'boolean'),
		'PATCH v1/posts/{id}' => array('subject' => 'string', 'body' => 'string', 'reason' => 'string'),
		'POST v1/pm' => array('to' => 'array', 'subject' => 'string', 'body' => 'string'),
		'POST v1/automation/events' => array('event_key' => 'string', 'member' => 'integer', 'topic' => 'integer', 'board' => 'integer', 'message' => 'integer', 'value' => 'integer'),
	);
	$routes = array();
	foreach (BSAPI_core_routes() as $r)
		$routes[] = array($r, 'core');
	foreach (BSAPI_modules() as $id => $m)
		foreach ($m['routes'] as $r)
			$routes[] = array($r, $id);
	$paths = array();
	foreach ($routes as $item)
	{
		list($r, $module) = $item;
		$sig = $r[0] . ' ' . $r[1];
		$op = array(
			'summary' => isset($summaries[$sig]) ? $summaries[$sig] : $sig,
			'tags' => array($module),
			'responses' => array('200' => array('description' => 'OK'), '4XX' => array('description' => 'Error: {"error":{"code","message"}}')),
		);
		$op['security'] = $r[3] === null ? array(new stdClass()) : array(array('bearer' => array($r[3])), array('apiKey' => array($r[3])));
		if ($r[3] !== null)
			$op['x-scope'] = $r[3];
		if (preg_match_all('~\{([a-z_]+)\}~', $r[1], $mm))
			foreach ($mm[1] as $name)
				$op['parameters'][] = array('name' => $name, 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'));
		if ($r[0] === 'GET' && in_array($r[1], array('v1/recent', 'v1/boards/{id}/topics', 'v1/topics/{id}/posts', 'v1/pm'), true))
		{
			$op['parameters'][] = array('name' => 'page', 'in' => 'query', 'schema' => array('type' => 'integer', 'minimum' => 1));
			$op['parameters'][] = array('name' => 'limit', 'in' => 'query', 'schema' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50));
		}
		if ($r[0] !== 'GET' && $r[0] !== 'DELETE')
		{
			$props = array();
			foreach (isset($bodies[$sig]) ? $bodies[$sig] : array() as $k => $type)
				$props[$k] = $type === 'array' ? array('type' => 'array', 'items' => array('type' => 'integer')) : array('type' => $type);
			$op['requestBody'] = array('content' => array('application/json' => array('schema' => array('type' => 'object', 'properties' => $props ? $props : new stdClass()))));
			$op['parameters'][] = array('name' => 'Idempotency-Key', 'in' => 'header', 'schema' => array('type' => 'string', 'maxLength' => 80));
		}
		$paths['/' . $r[1]][strtolower($r[0])] = $op;
	}
	$scopes = array();
	foreach (BSAPI_all_scopes() as $sc => $info)
		$scopes[$sc] = $info['label'];
	$webhooks = array();
	foreach (BSAPI_all_events() as $list)
		foreach ($list as $ev => $label)
			$webhooks[$ev] = array('post' => array('summary' => $label, 'responses' => array('200' => array('description' => 'Any 2xx marks the delivery as done'))));
	return array(200, array(
		'openapi' => '3.1.0',
		'info' => array('title' => BSAPI_unhtml($mbname) . ' API', 'version' => BSAPI_VERSION, 'description' => 'BoredSkull API & Webhooks. Every key acts as a real member and can never do more than that member is allowed to.'),
		'servers' => array(array('url' => rtrim(BSAPI_base_url(), '/'))),
		'components' => array('securitySchemes' => array(
			'bearer' => array('type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'bsk_ + 48 hex'),
			'apiKey' => array('type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'),
		)),
		'x-scopes' => $scopes,
		'paths' => $paths,
		'webhooks' => $webhooks,
	));
}

function BSAPI_r_me($p, $b, $ctx)
{
	global $user_info;
	return array(200, array(
		'id' => (int) $user_info['id'],
		'name' => BSAPI_unhtml($user_info['name']),
		'groups' => array_values(array_map('intval', $user_info['groups'])),
		'posts' => (int) $user_info['posts'],
		'key' => array('id' => (int) $ctx['key']['id_key'], 'name' => $ctx['key']['name'], 'kind' => $ctx['key']['kind'], 'scopes' => $ctx['key']['scope_list'], 'expires' => (int) $ctx['key']['expires_at']),
		'url' => BSAPI_url('member', $user_info['id']),
	));
}

function BSAPI_r_boards($p, $b, $ctx)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT b.id_board, b.name, b.description, b.id_cat, c.name AS cat_name, b.num_topics, b.num_posts, b.id_parent
		FROM {db_prefix}boards AS b
			INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		WHERE ' . BSAPI_see_board_sql() . '
		ORDER BY c.cat_order, b.board_order',
		array()
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out[] = array('id' => (int) $row['id_board'], 'name' => BSAPI_unhtml($row['name']), 'description' => BSAPI_unhtml($row['description']), 'parent' => (int) $row['id_parent'],
			'category' => array('id' => (int) $row['id_cat'], 'name' => BSAPI_unhtml($row['cat_name'])), 'topics' => (int) $row['num_topics'], 'posts' => (int) $row['num_posts'], 'url' => BSAPI_url('board', $row['id_board']));
	$smcFunc['db_free_result']($r);
	return array(200, array('boards' => $out));
}

function BSAPI_r_board_topics($p, $b, $ctx)
{
	global $smcFunc;
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$r = $smcFunc['db_query']('', 'SELECT b.id_board FROM {db_prefix}boards AS b WHERE b.id_board = {int:id} AND ' . BSAPI_see_board_sql(), array('id' => $p['id']));
	$ok = $smcFunc['db_num_rows']($r);
	$smcFunc['db_free_result']($r);
	if (!$ok)
		throw new BSAPI_Error(404, 'not_found', 'Board not found');
	$r = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_member_started, t.num_replies, t.num_views, t.locked, t.is_sticky,
			m.subject, m.poster_time, m.poster_name, ml.poster_time AS last_time
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
		WHERE t.id_board = {int:id}
			AND t.approved = {int:yes}
			AND t.id_redirect_topic = {int:no}
		ORDER BY t.is_sticky DESC, t.id_last_msg DESC
		LIMIT {int:offset}, {int:limit}',
		array('id' => $p['id'], 'yes' => 1, 'no' => 0, 'offset' => $offset, 'limit' => $limit)
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out[] = BSAPI_topic_out($row);
	$smcFunc['db_free_result']($r);
	return array(200, array('board' => $p['id'], 'page' => $page, 'limit' => $limit, 'topics' => $out));
}

function BSAPI_r_topic($p, $b, $ctx)
{
	global $smcFunc;
	$t = BSAPI_visible_topic($p['id']);
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}messages WHERE id_msg = {int:id}', array('id' => (int) $t['id_first_msg']));
	$first = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	$out = BSAPI_topic_out($t);
	$out['first_post'] = $first ? BSAPI_post_out($first) : null;
	return array(200, $out);
}

function BSAPI_r_topic_posts($p, $b, $ctx)
{
	global $smcFunc;
	$t = BSAPI_visible_topic($p['id']);
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$r = $smcFunc['db_query']('', '
		SELECT *
		FROM {db_prefix}messages
		WHERE id_topic = {int:id}
			AND approved = {int:yes}
		ORDER BY id_msg
		LIMIT {int:offset}, {int:limit}',
		array('id' => (int) $t['id_topic'], 'yes' => 1, 'offset' => $offset, 'limit' => $limit)
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out[] = BSAPI_post_out($row);
	$smcFunc['db_free_result']($r);
	return array(200, array('topic' => (int) $t['id_topic'], 'page' => $page, 'limit' => $limit, 'posts' => $out));
}

function BSAPI_r_post($p, $b, $ctx)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT m.*
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
		WHERE m.id_msg = {int:id}
			AND m.approved = {int:yes}
			AND t.approved = {int:yes}
			AND ' . BSAPI_see_board_sql() . '
		LIMIT 1',
		array('id' => $p['id'], 'yes' => 1)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row)
		throw new BSAPI_Error(404, 'not_found', 'Post not found');
	return array(200, BSAPI_post_out($row));
}

/** Flood control for personal keys. App keys are integrations an admin set up, so they skip it. */
function BSAPI_flood($type, $ctx)
{
	global $sourcedir;
	if (empty($ctx['key']) || $ctx['key']['kind'] === 'app')
		return;
	require_once($sourcedir . '/Security.php');
	if (spamProtection($type, true))
		throw new BSAPI_Error(429, 'flood_control', 'Please wait a few seconds before posting again');
}

/** Throws 403 unless the member has one of the permissions on the board. */
function BSAPI_need($perms, $board_id, $message = 'You are not allowed to do that')
{
	foreach ((array) $perms as $perm)
		if (allowedTo($perm, $board_id))
			return;
	throw new BSAPI_Error(403, 'forbidden', $message);
}

/** Cleans a BBCode body the way SMF's post form does. */
function BSAPI_clean_body($body)
{
	global $smcFunc, $modSettings, $sourcedir;
	require_once($sourcedir . '/Subs-Post.php');
	$body = trim(str_replace("\r", '', (string) $body));
	if ($body === '')
		throw new BSAPI_Error(422, 'invalid_body', 'body is required');
	if (!empty($modSettings['max_messageLength']) && $smcFunc['strlen']($body) > (int) $modSettings['max_messageLength'])
		throw new BSAPI_Error(422, 'invalid_body', 'body is too long (up to ' . (int) $modSettings['max_messageLength'] . ' characters)');
	$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
	preparsecode($body);
	if (trim(strip_tags(parse_bbc($body, false), '<img><iframe><video><audio>')) === '')
		throw new BSAPI_Error(422, 'invalid_body', 'body is empty after formatting');
	return $body;
}

function BSAPI_clean_subject($subject)
{
	global $smcFunc;
	$subject = trim(strtr((string) $subject, array("\r" => '', "\n" => ' ', "\t" => ' ')));
	if ($subject === '' || $smcFunc['strlen']($subject) > 80)
		throw new BSAPI_Error(422, 'invalid_subject', 'subject is required (up to 80 characters)');
	return $smcFunc['htmlspecialchars']($subject, ENT_QUOTES);
}

/** Validates and creates a post as the key owner, with their own permissions. */
function BSAPI_create($board_id, $topic, $subject, $body, $federate, $ctx = array())
{
	global $smcFunc, $sourcedir, $user_info, $txt;
	require_once($sourcedir . '/Subs-Post.php');

	$r = $smcFunc['db_query']('', '
		SELECT b.id_board, b.count_posts, b.redirect
		FROM {db_prefix}boards AS b
		WHERE b.id_board = {int:id}
			AND {query_see_board}',
		array('id' => (int) $board_id)
	);
	$board = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$board)
		throw new BSAPI_Error(404, 'not_found', 'Board not found');
	if ((string) $board['redirect'] !== '')
		throw new BSAPI_Error(422, 'redirect_board', 'This board is a link to another site and cannot hold posts');

	if ($topic)
	{
		if ($topic['locked'] && !allowedTo('moderate_board', $board_id))
			throw new BSAPI_Error(403, 'topic_locked', 'Topic is locked');
		$own = (int) $topic['id_member_started'] === (int) $user_info['id'];
		if (allowedTo('post_reply_any', $board_id) || ($own && allowedTo('post_reply_own', $board_id)))
			$approved = true;
		elseif (allowedTo('post_unapproved_replies_any', $board_id) || ($own && allowedTo('post_unapproved_replies_own', $board_id)))
			$approved = false;
		else
			throw new BSAPI_Error(403, 'forbidden', 'You cannot reply in this topic');
		$prefix = isset($txt['response_prefix']) ? $txt['response_prefix'] : 'Re: ';
		$subject = $smcFunc['htmlspecialchars']($smcFunc['substr']($prefix . BSAPI_unhtml((string) $topic['subject']), 0, 80 + $smcFunc['strlen']($prefix)), ENT_QUOTES);
	}
	else
	{
		if (allowedTo('post_new', $board_id))
			$approved = true;
		elseif (allowedTo('post_unapproved_topics', $board_id))
			$approved = false;
		else
			throw new BSAPI_Error(403, 'forbidden', 'You cannot start topics in this board');
		$subject = BSAPI_clean_subject($subject);
	}

	$body = BSAPI_clean_body($body);
	BSAPI_flood('post', $ctx);

	$msgOptions = array('id' => 0, 'subject' => $subject, 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => $approved);
	$topicOptions = array('id' => $topic ? (int) $topic['id_topic'] : 0, 'board' => (int) $board_id, 'mark_as_read' => true, 'is_approved' => $topic ? !empty($topic['approved']) : $approved, 'lock_mode' => null, 'sticky_mode' => null, 'poll' => null);
	$posterOptions = array('id' => (int) $user_info['id'], 'name' => $user_info['name'], 'email' => $user_info['email'], 'update_post_count' => !$user_info['is_guest'] && (int) $board['count_posts'] === 0);
	if (!createPost($msgOptions, $topicOptions, $posterOptions) || empty($msgOptions['id']))
		throw new BSAPI_Error(500, 'post_failed', 'The post could not be created');

	// "federate" needs the federation scope too, and only approved posts go out.
	$federated = false;
	if ($federate && $approved && !empty($ctx['key']) && in_array('federation', $ctx['key']['scope_list'], true))
		$federated = BSAPI_federate((int) $msgOptions['id'], (int) $topicOptions['id'], (int) $board_id);

	return array(201, array(
		'id' => (int) $msgOptions['id'],
		'topic' => (int) $topicOptions['id'],
		'board' => (int) $board_id,
		'approved' => $approved,
		'federated' => $federated,
		'url' => BSAPI_url('post', $msgOptions['id']),
	));
}

function BSAPI_r_new_topic($p, $b, $ctx)
{
	return BSAPI_create($p['id'], null, isset($b['subject']) ? $b['subject'] : '', isset($b['body']) ? $b['body'] : '', !empty($b['federate']), $ctx);
}

function BSAPI_r_reply($p, $b, $ctx)
{
	$t = BSAPI_visible_topic($p['id']);
	return BSAPI_create((int) $t['id_board'], $t, '', isset($b['body']) ? $b['body'] : '', !empty($b['federate']), $ctx);
}

/** Latest posts across every board the caller can see (bots, feeds, dashboards). */
function BSAPI_r_recent($p, $b, $ctx)
{
	global $smcFunc, $modSettings;
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$since = isset($ctx['query']['since']) ? max(0, (int) $ctx['query']['since']) : 0;
	$r = $smcFunc['db_query']('', '
		SELECT m.*
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE m.approved = {int:yes}
			AND t.approved = {int:yes}
			AND m.id_msg > {int:since}' . (!empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? '
			AND b.id_board != {int:recycle}' : '') . '
			AND ' . BSAPI_see_board_sql() . '
		ORDER BY m.id_msg DESC
		LIMIT {int:offset}, {int:limit}',
		array('yes' => 1, 'since' => $since, 'recycle' => isset($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0, 'offset' => $offset, 'limit' => $limit)
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out[] = BSAPI_post_out($row);
	$smcFunc['db_free_result']($r);
	return array(200, array('page' => $page, 'limit' => $limit, 'since' => $since, 'posts' => $out));
}

/** A post the key owner can see, including their own unapproved posts. */
function BSAPI_post_for_change($id)
{
	global $smcFunc, $user_info;
	$r = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_member, m.poster_name, m.poster_email, m.poster_time, m.approved, m.subject,
			t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.id_last_msg, t.num_replies, t.locked, t.approved AS topic_approved
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE m.id_msg = {int:id}
			AND {query_see_board}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row || (!(int) $row['approved'] && (int) $row['id_member'] !== (int) $user_info['id'] && !allowedTo('approve_posts', $row['id_board'])))
		throw new BSAPI_Error(404, 'not_found', 'Post not found');
	return $row;
}

/** PATCH /v1/posts/{id} {"subject","body","reason"}: same rules as SMF's own edit form. */
function BSAPI_r_edit_post($p, $b, $ctx)
{
	global $smcFunc, $sourcedir, $user_info, $modSettings;
	require_once($sourcedir . '/Subs-Post.php');
	$row = BSAPI_post_for_change($p['id']);
	$bid = (int) $row['id_board'];
	$mine = (int) $row['id_member'] === (int) $user_info['id'] && !$user_info['is_guest'];
	$my_topic = (int) $row['id_member_started'] === (int) $user_info['id'];

	if ($row['locked'] && !allowedTo('moderate_board', $bid))
		throw new BSAPI_Error(403, 'topic_locked', 'Topic is locked');
	if ($mine && !allowedTo('modify_any', $bid))
	{
		if ((empty($modSettings['postmod_active']) || $row['approved']) && !empty($modSettings['edit_disable_time']) && $row['poster_time'] + ($modSettings['edit_disable_time'] + 5) * 60 < time())
			throw new BSAPI_Error(403, 'edit_time_passed', 'The time limit for editing this post has passed');
		BSAPI_need($my_topic ? array('modify_own', 'modify_replies') : array('modify_own'), $bid, 'You cannot edit this post');
	}
	else
		BSAPI_need($my_topic ? array('modify_any', 'modify_replies') : array('modify_any'), $bid, 'You cannot edit this post');

	if (!isset($b['subject']) && !isset($b['body']))
		throw new BSAPI_Error(422, 'nothing_to_change', 'Send subject and/or body');
	$msgOptions = array('id' => (int) $row['id_msg']);
	if (isset($b['subject']))
		$msgOptions['subject'] = BSAPI_clean_subject($b['subject']);
	if (isset($b['body']))
		$msgOptions['body'] = BSAPI_clean_body($b['body']);
	$reason = isset($b['reason']) ? $smcFunc['htmlspecialchars'](strtr(trim((string) $b['reason']), array("\r" => '', "\n" => ' ', "\t" => ' '))) : '';
	if (time() - $row['poster_time'] > (isset($modSettings['edit_wait_time']) ? (int) $modSettings['edit_wait_time'] : 90) || !$mine)
	{
		$msgOptions['modify_time'] = time();
		$msgOptions['modify_name'] = $user_info['name'];
		$msgOptions['modify_reason'] = $smcFunc['substr']($reason, 0, 100);
		$msgOptions['poster_time'] = (int) $row['poster_time'];
	}
	$topicOptions = array('id' => (int) $row['id_topic'], 'board' => $bid, 'mark_as_read' => true, 'lock_mode' => null, 'sticky_mode' => null, 'poll' => null,
		'is_approved' => (bool) $row['topic_approved'], 'first_msg' => (int) $row['id_first_msg'], 'last_msg' => (int) $row['id_last_msg']);
	$posterOptions = array('id' => (int) $row['id_member'], 'name' => $row['poster_name'], 'email' => $row['poster_email'], 'update_post_count' => false);
	modifyPost($msgOptions, $topicOptions, $posterOptions);

	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}messages WHERE id_msg = {int:id}', array('id' => (int) $row['id_msg']));
	$fresh = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return array(200, BSAPI_post_out($fresh));
}

/**
 * DELETE /v1/posts/{id}: delete_own / delete_any / delete_replies like the forum.
 * The first post can only go when it is the only post, and then the topic goes with it
 * (needs remove_own / remove_any). Recycle bin settings are respected.
 */
function BSAPI_r_delete_post($p, $b, $ctx)
{
	global $sourcedir, $user_info, $modSettings, $smcFunc;
	$row = BSAPI_post_for_change($p['id']);
	$bid = (int) $row['id_board'];
	$mine = (int) $row['id_member'] === (int) $user_info['id'] && !$user_info['is_guest'];
	$my_topic = (int) $row['id_member_started'] === (int) $user_info['id'] && !$user_info['is_guest'];
	$first = (int) $row['id_first_msg'] === (int) $row['id_msg'];

	if (!allowedTo('delete_any', $bid))
	{
		if ($mine)
		{
			BSAPI_need($my_topic ? array('delete_own', 'delete_replies') : array('delete_own'), $bid, 'You cannot delete this post');
			if (!($my_topic && allowedTo('delete_replies', $bid)) && !empty($modSettings['edit_disable_time']) && $row['poster_time'] + $modSettings['edit_disable_time'] * 60 < time())
				throw new BSAPI_Error(403, 'edit_time_passed', 'The time limit for deleting this post has passed');
		}
		else
			BSAPI_need($my_topic ? array('delete_replies') : array(), $bid, 'You cannot delete this post');
	}
	if ($first)
	{
		if ((int) $row['num_replies'] > 0)
			throw new BSAPI_Error(409, 'first_post', 'This is the first post of a topic with replies. Delete the replies first, or remove the topic on the forum.');
		BSAPI_need($my_topic ? array('remove_any', 'remove_own') : array('remove_any'), $bid, 'You cannot remove this topic');
	}

	require_once($sourcedir . '/RemoveTopic.php');
	// removeMessage()'s return value doesn't say whether it worked (a removed reply returns false), so look.
	removeMessage((int) $row['id_msg']);
	$r = $smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}messages WHERE id_msg = {int:id}', array('id' => (int) $row['id_msg']));
	$left = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if ($left && (int) $left['id_board'] === $bid)
		throw new BSAPI_Error(500, 'delete_failed', 'The post could not be deleted');
	return array(200, array('deleted' => true, 'id' => (int) $row['id_msg'], 'topic' => (int) $row['id_topic'], 'topic_deleted' => $first, 'recycled' => (bool) $left));
}

function BSAPI_r_member($p, $b, $ctx)
{
	global $smcFunc;
	if (!allowedTo('profile_view'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot view profiles');
	$r = $smcFunc['db_query']('', '
		SELECT mem.id_member, mem.real_name, mem.posts, mem.date_registered, mem.last_login, mem.id_group, mem.id_post_group, mem.is_activated, mem.show_online,
			mg.group_name, pg.group_name AS post_group
		FROM {db_prefix}members AS mem
			LEFT JOIN {db_prefix}membergroups AS mg ON (mg.id_group = mem.id_group)
			LEFT JOIN {db_prefix}membergroups AS pg ON (pg.id_group = mem.id_post_group)
		WHERE mem.id_member = {int:id}
		LIMIT 1',
		array('id' => $p['id'])
	);
	$m = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$m || (int) $m['is_activated'] !== 1)
		throw new BSAPI_Error(404, 'not_found', 'Member not found');
	$out = array(
		'id' => (int) $m['id_member'],
		'name' => BSAPI_unhtml($m['real_name']),
		'posts' => (int) $m['posts'],
		'registered' => (int) $m['date_registered'],
		'group' => BSAPI_unhtml((string) ($m['group_name'] !== null && $m['group_name'] !== '' ? $m['group_name'] : $m['post_group'])),
		'url' => BSAPI_url('member', $m['id_member']),
	);
	// Last active only when the member shows their online status (or the caller moderates).
	if (!empty($m['show_online']) || allowedTo('moderate_forum'))
		$out['last_active'] = (int) $m['last_login'];
	return array(200, $out);
}

function BSAPI_r_pm_list($p, $b, $ctx)
{
	global $smcFunc, $user_info;
	if (!allowedTo('pm_read'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot read personal messages');
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$unread = !empty($ctx['query']['unread']);
	$r = $smcFunc['db_query']('', '
		SELECT pm.id_pm, pm.id_member_from, pm.from_name, pm.msgtime, pm.subject, pm.body, pm.id_pm_head, pmr.is_read
		FROM {db_prefix}pm_recipients AS pmr
			INNER JOIN {db_prefix}personal_messages AS pm ON (pm.id_pm = pmr.id_pm)
		WHERE pmr.id_member = {int:me}
			AND pmr.deleted = {int:no}' . ($unread ? '
			AND (pmr.is_read & 1) = 0' : '') . '
		ORDER BY pm.id_pm DESC
		LIMIT {int:offset}, {int:limit}',
		array('me' => (int) $user_info['id'], 'no' => 0, 'offset' => $offset, 'limit' => $limit)
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$body = (string) $row['body'];
		censorText($body);
		$out[] = array('id' => (int) $row['id_pm'], 'conversation' => (int) $row['id_pm_head'], 'from' => array('id' => (int) $row['id_member_from'], 'name' => BSAPI_unhtml($row['from_name'])), 'time' => (int) $row['msgtime'],
			'subject' => BSAPI_text($row['subject']), 'body' => BSAPI_unhtml(str_replace('<br>', "\n", $body)), 'body_html' => parse_bbc($body, true, 'pm' . (int) $row['id_pm']), 'read' => (bool) ((int) $row['is_read'] & 1));
	}
	$smcFunc['db_free_result']($r);
	return array(200, array('page' => $page, 'limit' => $limit, 'unread_only' => $unread, 'messages' => $out));
}

function BSAPI_r_pm_send($p, $b, $ctx)
{
	global $sourcedir, $smcFunc, $user_info, $modSettings;
	if (!allowedTo('pm_send'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot send personal messages');
	$to = array_slice(array_values(array_unique(array_filter(array_map('intval', isset($b['to']) && is_array($b['to']) ? $b['to'] : array())))), 0, 10);
	$subject = trim(isset($b['subject']) ? (string) $b['subject'] : '');
	$body = trim(str_replace("\r", '', isset($b['body']) ? (string) $b['body'] : ''));
	if (!$to || $subject === '' || $smcFunc['strlen']($subject) > 100 || $body === '' || $smcFunc['strlen']($body) > (!empty($modSettings['max_pm_length']) ? (int) $modSettings['max_pm_length'] : 10000))
		throw new BSAPI_Error(422, 'invalid_pm', 'to (up to 10 member IDs), subject (up to 100) and body are required');

	// Same hourly limit as the forum's PM form (Admin > Personal messages), for personal keys.
	if (!empty($ctx['key']) && $ctx['key']['kind'] !== 'app' && !allowedTo(array('admin_forum', 'moderate_forum', 'send_mail')) && !empty($modSettings['pm_spam_settings']))
	{
		list($max_recipients, , $per_hour) = array_pad(explode(',', $modSettings['pm_spam_settings']), 3, 0);
		if ((int) $max_recipients && count($to) > (int) $max_recipients)
			throw new BSAPI_Error(422, 'too_many_recipients', 'Too many recipients');
		if ((int) $per_hour)
		{
			$r = $smcFunc['db_query']('', '
				SELECT COUNT(pr.id_member) AS c
				FROM {db_prefix}personal_messages AS pm
					INNER JOIN {db_prefix}pm_recipients AS pr ON (pr.id_pm = pm.id_pm)
				WHERE pm.id_member_from = {int:me}
					AND pm.msgtime > {int:since}',
				array('me' => (int) $user_info['id'], 'since' => time() - 3600)
			);
			list($sent_hour) = $smcFunc['db_fetch_row']($r);
			$smcFunc['db_free_result']($r);
			if ((int) $sent_hour + count($to) > (int) $per_hour)
				throw new BSAPI_Error(429, 'pm_hourly_limit', 'You have sent too many personal messages in the last hour');
		}
	}
	BSAPI_flood('pm', $ctx);

	require_once($sourcedir . '/Subs-Post.php');
	// sendpm() escapes and pre-parses the subject and body itself. Keep a copy in the sender's outbox, as the forum does.
	$result = sendpm(array('to' => $to, 'bcc' => array()), $subject, $body, true);
	$sent = is_array($result) && !empty($result['sent']) ? array_values(array_map('intval', array_keys((array) $result['sent']))) : array();
	$failed = array();
	if (is_array($result) && !empty($result['failed']))
		foreach ((array) $result['failed'] as $id => $why)
			$failed[] = array('id' => (int) $id, 'reason' => BSAPI_plain($why));
	return array($sent ? 201 : 422, array('sent' => $sent, 'failed' => $failed));
}

/* ------------------------------------------------------------------------
 * Federation bridge
 * --------------------------------------------------------------------- */

/** True when the Federation mod has registered itself with the API. */
function BSAPI_federation_available()
{
	$m = BSAPI_modules();
	return isset($m['federation']);
}

/**
 * Asks Federation to publish a post. Federation answers through
 * integrate_bsapi_federate(&$done, $msg, $topic, $board, $member).
 */
function BSAPI_federate($msg, $topic, $board)
{
	global $user_info;
	$done = false;
	if (function_exists('call_integration_hook'))
	{
		try
		{
			call_integration_hook('integrate_bsapi_federate', array(&$done, $msg, $topic, $board, (int) $user_info['id']));
		}
		catch (Throwable $e)
		{
			log_error('BoredSkull API: Federation bridge failed for msg ' . (int) $msg, 'general');
			$done = false;
		}
	}
	return (bool) $done;
}

function BSAPI_r_federation($p, $b, $ctx)
{
	$mods = BSAPI_modules();
	$status = array();
	if (function_exists('call_integration_hook'))
		call_integration_hook('integrate_bsapi_federation_status', array(&$status));
	return array(200, array(
		'available' => isset($mods['federation']),
		'version' => isset($mods['federation']) ? $mods['federation']['version'] : null,
		'status' => is_array($status) ? $status : array(),
		'events' => BSAPI_ecosystem_events()['federation'],
	));
}

/* ------------------------------------------------------------------------
 * Automation Rules bridge
 * --------------------------------------------------------------------- */

/** integrate_bsar_triggers: lets API callers start Automation Rules. */
function BSAPI_bsar_triggers(&$types)
{
	global $txt;
	loadLanguage('BSApi');
	$types['bsapi_external'] = $txt['bsapi_bsar_trigger'];
}

function BSAPI_r_automation($p, $b, $ctx)
{
	global $user_info;
	if (!function_exists('BSAR_emit'))
		throw new BSAPI_Error(501, 'automation_unavailable', 'Automation Rules is not installed');
	$event = isset($b['event_key']) ? (string) $b['event_key'] : '';
	if (!preg_match('/^[A-Za-z0-9:_-]{1,90}$/', $event))
		throw new BSAPI_Error(422, 'invalid_event_key', 'event_key must be 1-90 characters: letters, numbers, : _ -');
	$payload = array('member' => isset($b['member']) ? (int) $b['member'] : (int) $user_info['id']);
	foreach (array('topic', 'board', 'message', 'value') as $k)
		if (isset($b[$k]))
			$payload[$k] = (int) $b[$k];
	BSAR_emit('bsapi_external', 'api:' . (int) $ctx['key']['id_key'] . ':' . $event, $payload);
	return array(202, array('queued' => true, 'event_key' => $event));
}

/* ------------------------------------------------------------------------
 * Events and webhooks
 * --------------------------------------------------------------------- */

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

/**
 * Public API for every mod: queue an event for subscribed webhooks.
 *   BSAPI_event('qa.answer_accepted', array('board' => 3, 'topic' => 10, 'post' => 55, 'member' => 7, ...));
 * 'board' (if any) is used for board filters and the private-board rule.
 * Data must be JSON-safe and is capped at 16 KB.
 */
function BSAPI_event($event, $data = array())
{
	global $smcFunc, $modSettings;
	static $count = 0;
	if (empty($modSettings['bsapi_webhooks']) || !is_string($event) || !preg_match('/^[a-z][a-z0-9_]{0,31}\.[a-z_]{1,31}$/', $event) || !is_array($data) || ++$count > 100)
		return false;
	try
	{
		$r = $smcFunc['db_query']('', 'SELECT id_hook, events, boards, include_private FROM {db_prefix}bsapi_hooks WHERE enabled = {int:yes}', array('yes' => 1));
		$hooks = array();
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$hooks[] = $row;
		$smcFunc['db_free_result']($r);
		if (!$hooks)
			return false;
		$board = isset($data['board']) ? (int) $data['board'] : 0;
		// ASCII JSON (\u escapes) so the queued payload survives databases without utf8mb4 unchanged.
		$payload = json_encode(array('event' => $event, 'time' => time(), 'data' => $data), JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
		if (strlen($payload) > 16384)
			$payload = json_encode(array('event' => $event, 'time' => time(), 'data' => array('truncated' => true)));
		$rows = array();
		foreach ($hooks as $h)
		{
			$events = json_decode((string) $h['events'], true);
			if (!is_array($events) || !in_array($event, $events, true))
				continue;
			$boards = array_filter(array_map('intval', explode(',', (string) $h['boards'])));
			if ($board && $boards && !in_array($board, $boards, true))
				continue;
			if ($board && !(int) $h['include_private'] && !BSAPI_board_public($board))
				continue;
			$rows[] = array((int) $h['id_hook'], $event, $payload, 'pending', 0, time(), 0, time(), 0);
		}
		if ($rows)
			$smcFunc['db_insert']('', '{db_prefix}bsapi_deliveries',
				array('id_hook' => 'int', 'event' => 'string-64', 'payload' => 'string', 'status' => 'string-12', 'attempts' => 'int', 'next_try' => 'int', 'response_code' => 'int', 'created_at' => 'int', 'sent_at' => 'int'),
				$rows, array('id_delivery'));
		return (bool) $rows;
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull API: event queue failed', 'general');
		return false;
	}
}

function BSAPI_post_event_data($msg_id)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.poster_name, m.subject, m.body, m.poster_time, m.smileys_enabled, m.modified_time, m.approved,
			t.id_first_msg, t.approved AS topic_approved, b.name AS board_name
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE m.id_msg = {int:id}
		LIMIT 1',
		array('id' => (int) $msg_id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	// Posts waiting for approval are never sent anywhere; they are sent once approved.
	if (!$row || !(int) $row['approved'] || !(int) $row['topic_approved'])
		return null;
	$post = BSAPI_post_out($row);
	unset($post['body_html']);
	return array(
		'board' => (int) $row['id_board'],
		'board_name' => BSAPI_unhtml($row['board_name']),
		'topic' => (int) $row['id_topic'],
		'is_first_post' => (int) $row['id_first_msg'] === (int) $row['id_msg'],
		'post' => $post,
	);
}

/**
 * integrate_after_create_post: replies. For a new topic SMF calls this before the
 * topic row exists, so new topics are announced from integrate_create_topic.
 */
function BSAPI_after_post($msg, $topic, $poster, $columns = null, $params = null)
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']) || empty($msg['id']) || empty($msg['approved']) || empty($topic['id']))
		return;
	$d = BSAPI_post_event_data($msg['id']);
	if ($d)
		BSAPI_event('post.created', $d);
}

/** integrate_create_topic: the topic and its first post now both exist. */
function BSAPI_create_topic(&$msgOptions, &$topicOptions, &$posterOptions)
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']) || empty($msgOptions['id']) || empty($msgOptions['approved']))
		return;
	$d = BSAPI_post_event_data($msgOptions['id']);
	if (!$d)
		return;
	BSAPI_event('topic.created', $d);
	BSAPI_event('post.created', $d);
}

/** integrate_after_approve_posts: posts held for moderation are announced when a moderator approves them. */
function BSAPI_after_approve($approve, $msgs, $topic_changes = array(), $member_post_changes = array())
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']) || !$approve)
		return;
	foreach (array_slice(array_map('intval', (array) $msgs), 0, 50) as $id)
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

/** integrate_modify_post. Queued before the change is saved, so the payload carries the new subject/body from $msgOptions. */
function BSAPI_modify_post(&$columns = null, &$params = null, &$msgOptions = null, &$topicOptions = null, &$posterOptions = null)
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']) || !is_array($msgOptions) || empty($msgOptions['id']))
		return;
	$d = BSAPI_post_event_data($msgOptions['id']);
	if (!$d)
		return;
	if (isset($msgOptions['subject']))
		$d['post']['subject'] = BSAPI_unhtml((string) $msgOptions['subject']);
	if (isset($msgOptions['body']))
		$d['post']['body'] = BSAPI_unhtml(str_replace('<br>', "\n", (string) $msgOptions['body']));
	if (!empty($msgOptions['modify_reason']))
		$d['reason'] = BSAPI_unhtml((string) $msgOptions['modify_reason']);
	BSAPI_event('post.edited', $d);
}

/** integrate_remove_message: a single reply removed (or moved to the recycle bin). */
function BSAPI_remove_message($message, $row = array(), $recycle = false)
{
	global $modSettings, $user_info;
	if (empty($modSettings['bsapi_webhooks']) || !is_array($row) || empty($row['id_board']) || (isset($row['approved']) && !(int) $row['approved']))
		return;
	if (!empty($modSettings['recycle_enable']) && (int) $row['id_board'] === (int) $modSettings['recycle_board'])
		return;
	BSAPI_event('post.deleted', array(
		'board' => (int) $row['id_board'],
		'topic' => (int) $row['id_topic'],
		'post' => array('id' => (int) $message, 'subject' => BSAPI_text(isset($row['subject']) ? $row['subject'] : ''), 'author' => array('id' => (int) (isset($row['id_member']) ? $row['id_member'] : 0))),
		'recycled' => (bool) $recycle,
		'by' => array('id' => (int) $user_info['id'], 'name' => BSAPI_unhtml((string) $user_info['name'])),
	));
}

/** integrate_remove_topics_before: whole topics removed (or moved to the recycle bin). */
function BSAPI_remove_topics($topics, $recycle_board = 0)
{
	global $modSettings, $smcFunc, $user_info;
	if (empty($modSettings['bsapi_webhooks']) || empty($topics))
		return;
	$r = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_member_started, m.subject
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
		WHERE t.id_topic IN ({array_int:topics})
			AND t.approved = {int:yes}
		LIMIT 100',
		array('topics' => array_map('intval', (array) $topics), 'yes' => 1)
	);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$rows[] = $row;
	$smcFunc['db_free_result']($r);
	foreach ($rows as $row)
	{
		if ($recycle_board && (int) $row['id_board'] === (int) $recycle_board)
			continue;
		BSAPI_event('topic.deleted', array(
			'board' => (int) $row['id_board'],
			'topic' => (int) $row['id_topic'],
			'subject' => BSAPI_text($row['subject']),
			'starter' => array('id' => (int) $row['id_member_started']),
			'recycled' => (bool) $recycle_board,
			'by' => array('id' => (int) $user_info['id'], 'name' => BSAPI_unhtml((string) $user_info['name'])),
		));
	}
}

/** integrate_register_after. Sends the display name only: the login name is half of a member's credentials. */
function BSAPI_after_register($options, $member_id)
{
	global $modSettings;
	if (empty($modSettings['bsapi_webhooks']) || !$member_id)
		return;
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
			'color' => in_array($event, array('post.deleted', 'topic.deleted'), true) ? 0x9CA3AF : 0xF97316,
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

/**
 * Sends one delivery. Returns the HTTP code (0 = network failure / refused).
 * Signature: X-BSAPI-Signature: sha256=HMAC(secret, timestamp + "." + body).
 */
function BSAPI_send($hook, $delivery_id, $event, $payload)
{
	if (!function_exists('curl_init'))
		return 0;
	$target = BSAPI_target($hook['url']);
	if (!$target)
		return 0;
	$body = BSAPI_format_payload($hook['format'], $event, $payload);
	$ts = time();
	$headers = array(
		'Content-Type: application/json',
		'User-Agent: BoredSkull-API/' . BSAPI_VERSION,
		'X-BSAPI-Event: ' . $event,
		'X-BSAPI-Delivery: ' . (int) $delivery_id,
		'X-BSAPI-Timestamp: ' . $ts,
		'X-BSAPI-Signature: sha256=' . hash_hmac('sha256', $ts . '.' . $body, (string) $hook['secret']),
	);
	$ch = curl_init($hook['url']);
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $body,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_TIMEOUT => 6,
		CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
		CURLOPT_RESOLVE => array($target['host'] . ':443:' . $target['ip']),
	));
	if (defined('CURLOPT_PROTOCOLS'))
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
	curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	return $code;
}

/** Retry schedule after a failed attempt (seconds). Five attempts in all. */
function BSAPI_backoff($attempts)
{
	$steps = array(60, 300, 1800, 7200);
	return isset($steps[$attempts - 1]) ? $steps[$attempts - 1] : null;
}

/** Delivers due webhooks. Called by the scheduled task (and "Send now" in admin). */
function BSAPI_deliver($limit = 50, $only_id = 0)
{
	global $smcFunc;
	$deadline = microtime(true) + 20;
	$r = $smcFunc['db_query']('', '
		SELECT d.id_delivery, d.id_hook, d.event, d.payload, d.attempts, h.url, h.secret, h.format, h.enabled, h.fail_count
		FROM {db_prefix}bsapi_deliveries AS d
			INNER JOIN {db_prefix}bsapi_hooks AS h ON (h.id_hook = d.id_hook)
		WHERE d.status = {string:pending}
			AND d.next_try <= {int:now}
			AND h.enabled = {int:yes}' . ($only_id ? '
			AND d.id_delivery = {int:only}' : '') . '
		ORDER BY d.id_delivery
		LIMIT {int:limit}',
		array('pending' => 'pending', 'now' => time(), 'yes' => 1, 'limit' => max(1, min(200, (int) $limit)), 'only' => (int) $only_id)
	);
	$jobs = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$jobs[] = $row;
	$smcFunc['db_free_result']($r);
	$sent = 0;
	foreach ($jobs as $j)
	{
		if (microtime(true) > $deadline)
			break;
		// Claim: only one runner sends a given delivery.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsapi_deliveries
			SET status = {string:sending}, attempts = attempts + 1
			WHERE id_delivery = {int:id} AND status = {string:pending}',
			array('sending' => 'sending', 'pending' => 'pending', 'id' => (int) $j['id_delivery'])
		);
		if (!$smcFunc['db_affected_rows']())
			continue;
		$attempts = (int) $j['attempts'] + 1;
		$code = BSAPI_send($j, (int) $j['id_delivery'], $j['event'], $j['payload']);
		$ok = $code >= 200 && $code < 300;
		$retry = $ok ? null : BSAPI_backoff($attempts);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsapi_deliveries
			SET status = {string:status}, response_code = {int:code}, sent_at = {int:now}, next_try = {int:next}
			WHERE id_delivery = {int:id}',
			array('status' => $ok ? 'sent' : ($retry ? 'pending' : 'failed'), 'code' => $code, 'now' => time(), 'next' => $retry ? time() + $retry : 0, 'id' => (int) $j['id_delivery'])
		);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsapi_hooks
			SET last_status = {int:code}, last_sent = {int:now}, fail_count = ' . ($ok ? '0' : 'fail_count + 1') . '
			WHERE id_hook = {int:id}',
			array('code' => $code, 'now' => time(), 'id' => (int) $j['id_hook'])
		);
		// Switch off endpoints that keep failing, so a dead URL can't fill the queue.
		if (!$ok)
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsapi_hooks
				SET enabled = {int:no}
				WHERE id_hook = {int:id} AND fail_count >= {int:max}',
				array('no' => 0, 'id' => (int) $j['id_hook'], 'max' => 25)
			);
		$sent += $ok ? 1 : 0;
	}
	return $sent;
}

/** A "sending" row older than 10 minutes was interrupted: retry it (receivers dedupe on X-BSAPI-Delivery). */
function BSAPI_recover()
{
	global $smcFunc;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_deliveries
		SET status = {string:pending}, next_try = {int:now}
		WHERE status = {string:sending} AND sent_at < {int:cutoff} AND attempts < {int:max}',
		array('pending' => 'pending', 'sending' => 'sending', 'now' => time(), 'cutoff' => time() - 600, 'max' => 5)
	);
}

function BSAPI_scheduled()
{
	BSAPI_recover();
	BSAPI_deliver(100);
	return true;
}

function BSAPI_maintenance()
{
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_log WHERE logged_at < {int:cutoff}', array('cutoff' => time() - 14 * 86400));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_deliveries WHERE created_at < {int:cutoff} AND status IN ({array_string:done})', array('cutoff' => time() - 30 * 86400, 'done' => array('sent', 'failed')));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_rate WHERE win < {int:old}', array('old' => (int) floor(time() / 60) - 10));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_idem WHERE created_at < {int:cutoff}', array('cutoff' => time() - 86400));
	BSAPI_recover();
}

/* ------------------------------------------------------------------------
 * SMF integration glue
 * --------------------------------------------------------------------- */

function BSAPI_actions(&$actions)
{
	$actions['api'] = array('BSApi.php', 'BSAPI_dispatch');
}

function BSAPI_credits()
{
	global $context, $txt;
	loadLanguage('BSApi');
	$context['credits_modifications'][] = sprintf($txt['bsapi_credits'], BSAPI_VERSION);
}

/**
 * integrate_pre_load: SMF answers every OPTIONS (CORS preflight) request with an
 * empty 204 before any other hook runs, so add the API's CORS headers here.
 */
function BSAPI_pre_load()
{
	global $modSettings;
	// SMF has not split ;-style query strings into $_GET yet at this point, so read the raw query string.
	$qs = isset($_SERVER['QUERY_STRING']) ? (string) $_SERVER['QUERY_STRING'] : '';
	if (isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] === 'OPTIONS' && preg_match('~(?:^|[;&])action=api(?:[;&]|$)~', $qs) && !empty($modSettings['bsapi_enabled']))
		BSAPI_cors_headers(true);
}

/** integrate_pre_log_stats: API calls are not page views (no Who's Online entry, no hit counting). */
function BSAPI_pre_log_stats(&$no_stat_actions)
{
	$no_stat_actions['api'] = true;
}

/** integrate_manage_scheduled_tasks: so the delivery task shows its name in Admin > Scheduled Tasks. */
function BSAPI_scheduled_tasks_lang(&$subActions)
{
	loadLanguage('BSApi');
}
