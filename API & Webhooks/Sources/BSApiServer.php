<?php
/**
 * BoredSkull API & Webhooks 1.1.1: keys, the registry, dispatch and the helpers route handlers use.
 * ISC licence.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSApi.php');
require_once(__DIR__ . '/BSApiRoutes.php');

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
		'alerts' => true,
		'moderate' => true,
		'federation' => true,
		'automation' => false,
	);
}

/** Core events (raised by this mod). */
function BSAPI_core_events()
{
	return array('topic.created', 'post.created', 'post.edited', 'post.deleted', 'topic.deleted', 'post.pending', 'post.liked', 'member.registered', 'member.deleted');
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
		'wiki' => array('wiki.edited'),
		'status' => array('member.status_changed'),
		'reply_email' => array('reply_email.received', 'reply_email.published'),
		'store' => array('store.order_created', 'store.order_paid', 'store.order_fulfilled', 'store.order_cancelled', 'store.order_refunded'),
		'ads' => array('ads.order_created', 'ads.order_paid', 'ads.order_cancelled', 'ads.order_refunded', 'ads.campaign_review', 'ads.campaign_live', 'ads.campaign_rejected', 'ads.campaign_expiring', 'ads.campaign_expired', 'ads.share_review'),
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

/* ------------------------------------------------------------------------
 * Authentication
 * --------------------------------------------------------------------- */

/** Token from Authorization: Bearer or X-API-Key. Never from the query string. 'invalid' if there is one that can't be right. */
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
	if (!empty($_SERVER['HTTP_X_API_KEY']))
		return preg_match('/^bsk_[a-f0-9]{48}$/i', trim($_SERVER['HTTP_X_API_KEY'])) ? strtolower(trim($_SERVER['HTTP_X_API_KEY'])) : 'invalid';
	// A mistyped key is an error, not a visitor. (Basic logins on a test site are none of our business.)
	return preg_match('/^Bearer\b/i', trim($h)) ? 'invalid' : '';
}

function BSAPI_new_token()
{
	return 'bsk_' . bin2hex(random_bytes(24));
}

function BSAPI_hash($token)
{
	return hash('sha256', $token);
}

/** A session that is never stored: a key identifies each request, so there is nothing to keep between them. */
class BSAPI_NullSession implements SessionHandlerInterface
{
	#[\ReturnTypeWillChange]
	public function open($path, $name) { return true; }
	#[\ReturnTypeWillChange]
	public function close() { return true; }
	#[\ReturnTypeWillChange]
	public function read($id) { return ''; }
	#[\ReturnTypeWillChange]
	public function write($id, $data) { return true; }
	#[\ReturnTypeWillChange]
	public function destroy($id) { return true; }
	#[\ReturnTypeWillChange]
	public function gc($max) { return 0; }
}

/**
 * API clients don't keep cookies, so SMF would store a new session for every
 * single request. Use one that goes nowhere, and send no cookie.
 */
function BSAPI_no_session()
{
	global $modSettings;
	if (session_id() !== '')
		return;
	$modSettings['databaseSession_enable'] = 0;
	@ini_set('session.use_cookies', '0');
	@ini_set('session.use_only_cookies', '1');
	@session_set_save_handler(new BSAPI_NullSession(), true);
}

/** The address an IP is counted under: an IPv6 customer has a whole /64, so the last half is ignored. */
function BSAPI_ip_bucket()
{
	$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';
	$bin = @inet_pton($ip);
	return sha1($bin !== false && strlen($bin) === 16 ? substr($bin, 0, 8) : $ip);
}

/** Is an IPv4 or IPv6 address in a list of addresses and ranges? */
function BSAPI_ip_allowed($ip, $list)
{
	$list = trim((string) $list);
	if ($list === '')
		return true;
	$addr = @inet_pton((string) $ip);
	if ($addr === false)
		return false;
	foreach (preg_split('/[\s,]+/', $list) as $rule)
	{
		list($net, $bits) = array_pad(explode('/', $rule, 2), 2, null);
		$net = $rule === '' ? false : @inet_pton($net);
		if ($net === false || strlen($net) !== strlen($addr))
			continue;
		$bits = $bits === null ? strlen($net) * 8 : max(0, min(strlen($net) * 8, (int) $bits));
		$bytes = $bits >> 3;
		$rest = $bits & 7;
		if (substr($net, 0, $bytes) !== substr($addr, 0, $bytes))
			continue;
		if (!$rest || ((ord($net[$bytes]) ^ ord($addr[$bytes])) & (0xFF << (8 - $rest)) & 0xFF) === 0)
			return true;
	}
	return false;
}

/**
 * Looks up the key in the request. Returns the owner's member ID, or 0 for a guest.
 * Requests without a valid key never fall back to cookie sessions.
 */
function BSAPI_authenticate()
{
	global $smcFunc, $modSettings;
	BSAPI_start_guard();
	BSAPI_ignore_login_cookie();
	$token = BSAPI_bearer();
	if ($token === '' || empty($modSettings['bsapi_enabled']))
		return 0;
	$GLOBALS['bsapi_key'] = null;
	$GLOBALS['bsapi_auth_error'] = 'invalid_key';
	if ($token === 'invalid')
		return 0;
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
	if (!$key || (int) $key['revoked'])
		return 0;
	if ((int) $key['expires_at'] && (int) $key['expires_at'] < time())
		$GLOBALS['bsapi_auth_error'] = 'key_expired';
	elseif ((int) $key['is_activated'] !== 1)
		$GLOBALS['bsapi_auth_error'] = 'owner_inactive';
	elseif (!BSAPI_ip_allowed(isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '', $key['ip_allow']))
		$GLOBALS['bsapi_auth_error'] = 'ip_not_allowed';
	else
	{
		$GLOBALS['bsapi_key'] = $key;
		$GLOBALS['bsapi_auth_error'] = '';
		// SMF takes a request without a session for a new visit, and moves the member's "last visit"
		// on. An app checking for news would keep emptying its owner's unread list.
		$_SESSION['id_msg_last_visit'] = 1;
		return (int) $key['id_member'];
	}
	return 0;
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

/** A file for a route to send back instead of JSON. */
class BSAPI_File
{
	public $path;
	public $name;
	public $type;
	public function __construct($path, $name, $type)
	{
		$this->path = $path;
		$this->name = $name;
		$this->type = $type;
	}
}

function BSAPI_out($status, $data, $headers = array())
{
	global $context, $modSettings;
	$file = $data instanceof BSAPI_File ? $data : null;
	$GLOBALS['bsapi_responded'] = true;
	$context['template_layers'] = array();
	while (ob_get_level() > 0)
		@ob_end_clean();
	if (!$file && !empty($modSettings['enableCompressedOutput']))
		@ob_start('ob_gzhandler');
	else
		ob_start();
	if (!headers_sent())
	{
		http_response_code((int) $status);
		if ($file)
		{
			// Always a download, never something a browser would open here: an uploaded page or SVG could hold a script.
			header('Content-Type: ' . (preg_match('~^(image/(png|jpe?g|gif|webp|bmp)|audio/[a-z0-9.+-]+|video/[a-z0-9.+-]+|application/pdf|text/plain)$~i', $file->type) ? $file->type : 'application/octet-stream'));
			header('Content-Length: ' . filesize($file->path));
			header("Content-Disposition: attachment; filename*=UTF-8''" . rawurlencode($file->name));
		}
		else
			header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store');
		header('X-Content-Type-Options: nosniff');
		BSAPI_cors_headers();
		foreach ($headers as $k => $v)
			header($k . ': ' . $v);
	}
	if ($file)
	{
		ob_end_clean();
		if (!isset($_SERVER['REQUEST_METHOD']) || $_SERVER['REQUEST_METHOD'] !== 'HEAD')
			readfile($file->path);
		exit;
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

/** Fixed-window per-minute limit. Returns array(limit, remaining, over the limit?, hits). */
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
	return array($limit, max(0, $limit - $hits), $hits > $limit, $hits);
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
	$raw = file_get_contents('php://input', false, null, 0, 262145);
	if ($raw === false || $raw === '')
		return array();
	if (strlen($raw) > 262144)
		throw new BSAPI_Error(413, 'payload_too_large', 'Request body over 256 KB');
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
	if (!(int) $row['status'] && (int) $row['created_at'] < time() - 600)
	{
		// Whatever was running ten minutes ago has died. Let one retry take over.
		$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_idem SET created_at = {int:now} WHERE id_key = {int:k} AND ikey = {string:h} AND created_at = {int:then}',
			array('now' => time(), 'k' => (int) $key_id, 'h' => $hash, 'then' => (int) $row['created_at']));
		if ($smcFunc['db_affected_rows']())
			return array('hash' => $hash);
	}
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
	global $modSettings, $user_info, $user_settings;
	BSAPI_start_guard();
	$method = isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET';
	// HEAD is a GET without the body, which PHP leaves out by itself.
	if ($method === 'HEAD')
		$method = 'GET';
	$path = isset($_GET['r']) && is_string($_GET['r']) ? trim(preg_replace('~[^a-z0-9/_{}.-]~i', '', $_GET['r']), '/') : '';
	$path = $path === '' ? 'v1' : strtolower($path);
	$key = isset($GLOBALS['bsapi_key']) ? $GLOBALS['bsapi_key'] : null;
	$key_id = $key ? (int) $key['id_key'] : 0;
	$headers = array();
	$idem = null;
	$log = true;
	$GLOBALS['bsapi_req'] = array($key_id, $method, $path);
	try
	{
		if (empty($modSettings['bsapi_enabled']))
		{
			$log = false;
			throw new BSAPI_Error(503, 'api_disabled', 'The API is switched off');
		}
		loadLanguage('BSApi');

		if (BSAPI_bearer() !== '' && !$key)
		{
			// Guessing keys is hopeless, but it shouldn't be free either.
			list(, , $over, $hits) = BSAPI_rate('bad:' . BSAPI_ip_bucket(), 20);
			$log = $hits <= 21;
			if ($over)
			{
				$headers['Retry-After'] = 60 - time() % 60;
				throw new BSAPI_Error(429, 'rate_limited', 'Too many requests with a bad key');
			}
			throw new BSAPI_Error(401, !empty($GLOBALS['bsapi_auth_error']) ? $GLOBALS['bsapi_auth_error'] : 'invalid_key', 'Invalid, revoked or expired API key');
		}
		// Belt and braces: SMF must have signed in exactly the key's owner.
		if ($key && (int) $user_info['id'] !== (int) $key['id_member'])
			throw new BSAPI_Error(401, 'owner_unavailable', 'The key owner could not be signed in');
		if ($key)
			$_SESSION['id_msg_last_visit'] = (int) $user_settings['id_msg_last_visit'];

		// Without a key, requests run as a guest (the login cookie is ignored), so no CSRF.
		$public = !$key;
		$GLOBALS['bsapi_public'] = $public;
		if ($public)
			$limit = isset($modSettings['bsapi_rate_public']) ? (int) $modSettings['bsapi_rate_public'] : 30;
		else
			$limit = (int) $key['rate_limit'] ?: (isset($modSettings['bsapi_rate_default']) ? (int) $modSettings['bsapi_rate_default'] : 60);
		list($limit, $remaining, $over, $hits) = BSAPI_rate($public ? 'ip:' . BSAPI_ip_bucket() : 'key:' . $key_id, max(1, $limit));
		$headers = array('X-RateLimit-Limit' => $limit, 'X-RateLimit-Remaining' => $remaining);
		if ($over)
		{
			// One line in the log says it all; a runaway script shouldn't fill it.
			$log = $hits === $limit + 1;
			$headers['Retry-After'] = 60 - time() % 60;
			throw new BSAPI_Error(429, 'rate_limited', 'Too many requests');
		}

		if ($key && $key['kind'] !== 'app' && !BSAPI_member_can_have_keys())
			throw new BSAPI_Error(403, 'personal_keys_off', 'Personal keys are switched off for this member');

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
		else
		{
			$key['scope_list'] = BSAPI_key_scopes($key);
			$GLOBALS['bsapi_key'] = $key;
			if ($route[3] !== null && !in_array($route[3], $key['scope_list'], true))
				throw new BSAPI_Error(403, 'missing_scope', 'This key lacks the scope: ' . $route[3]);
			// Likes stay possible, as they do on the forum.
			if ($method !== 'GET' && in_array($route[3], array('write:posts', 'moderate'), true) && substr($route[1], -5) !== '/like' && BSAPI_posting_banned())
				throw new BSAPI_Error(403, 'posting_banned', 'The key owner is banned from posting');
		}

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
			BSAPI_touch_key($key);
		BSAPI_log_request($key_id, $method, $path, $status);
		BSAPI_out($status, $data, $headers);
	}
	catch (BSAPI_Error $e)
	{
		if ($idem)
			BSAPI_idem_finish($key_id, $idem);
		if ($log)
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

/** Notes when a key was last used, at most once a minute unless the address changes. */
function BSAPI_touch_key($key)
{
	global $smcFunc;
	$ip = isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '';
	if ((int) $key['last_used'] > time() - 60 && $key['last_ip'] === $ip)
		return;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_keys
		SET last_used = {int:now}, last_ip = {string:ip}
		WHERE id_key = {int:id}',
		array('now' => time(), 'ip' => $ip, 'id' => (int) $key['id_key'])
	);
}

/* ------------------------------------------------------------------------
 * Helpers for handlers (also used by module routes)
 * --------------------------------------------------------------------- */

/** A text field from a JSON body. Lists and objects are refused rather than posted as the word "Array". */
function BSAPI_str($b, $field)
{
	if (!isset($b[$field]))
		return '';
	if (!is_string($b[$field]) && !is_int($b[$field]) && !is_float($b[$field]))
		throw new BSAPI_Error(422, 'invalid_field', $field . ' must be text');
	return (string) $b[$field];
}

/** Text the way SMF stores it, for searching: escaped, and with emoji as codes where the database can't hold them. */
function BSAPI_stored($s)
{
	global $smcFunc;
	$s = $smcFunc['htmlspecialchars']($s, ENT_QUOTES);
	if (!empty($smcFunc['db_mb4']))
		return $s;
	return preg_replace_callback('~[\x{10000}-\x{10FFFF}]~u', function ($m) { return '&#' . hexdec(bin2hex(mb_convert_encoding($m[0], 'UTF-32BE', 'UTF-8'))) . ';'; }, $s);
}

/** Kept for modules. SMF works out what guests can see by itself. */
function BSAPI_see_board_sql()
{
	return '{query_see_board}';
}

function BSAPI_paging($q, $max = 50)
{
	$n = function ($k, $d) use ($q) { return isset($q[$k]) && is_scalar($q[$k]) ? (int) $q[$k] : $d; };
	$limit = max(1, min($max, $n('limit', 20)));
	$page = max(1, min(1000000, $n('page', 1)));
	return array($limit, ($page - 1) * $limit, $page);
}

/** A number from the query string, within what a database ID can hold. */
function BSAPI_qint($q, $name, $default = 0)
{
	return isset($q[$name]) && is_scalar($q[$name]) && $q[$name] !== '' ? max(0, min(2147483647, (int) $q[$name])) : $default;
}

/** Tables and columns for reading posts. Names are the member's current one, as on the forum. */
function BSAPI_posts_sql()
{
	return '
		SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.subject, m.body, m.poster_time, m.modified_time, m.modified_name,
			m.smileys_enabled, m.likes, m.approved, COALESCE(mem.real_name, m.poster_name) AS poster_name
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)';
}

/** Runs a query and returns every row. */
function BSAPI_rows($sql, $params = array())
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', $sql, $params);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$rows[] = $row;
	$smcFunc['db_free_result']($r);
	return $rows;
}

function BSAPI_row($sql, $params = array())
{
	$rows = BSAPI_rows($sql, $params);
	return $rows ? $rows[0] : null;
}

/** Posts for a response, with their attachments. ?html=0 leaves out body_html, which is the slow part. */
function BSAPI_posts_out($rows, $ctx)
{
	$html = !isset($ctx['query']['html']) || $ctx['query']['html'] !== '0';
	$out = array();
	foreach ($rows as $row)
		$out[] = BSAPI_post_out($row, $html) + array('attachments' => array());
	foreach (BSAPI_attachments($rows) as $id => $list)
		foreach ($out as $i => $post)
			if ($post['id'] === $id)
				$out[$i]['attachments'] = $list;
	return $out;
}

/** Attachments of these posts that the caller may see: post ID => list. */
function BSAPI_attachments($posts)
{
	global $modSettings, $scripturl;
	if (!$posts || empty($modSettings['attachmentEnable']))
		return array();
	$boards = array();
	foreach ($posts as $p)
		$boards[(int) $p['id_msg']] = (int) $p['id_board'];
	$rows = BSAPI_rows('
		SELECT id_attach, id_msg, filename, size, width, height, downloads, mime_type
		FROM {db_prefix}attachments
		WHERE id_msg IN ({array_int:msgs})
			AND attachment_type = {int:file}
			AND approved = {int:yes}
		ORDER BY id_attach',
		array('msgs' => array_keys($boards), 'file' => 0, 'yes' => 1)
	);
	$allowed = $rows ? boardsAllowedTo('view_attachments') : array();
	$out = array();
	foreach ($rows as $a)
		if (in_array(0, $allowed) || in_array($boards[(int) $a['id_msg']], $allowed))
			$out[(int) $a['id_msg']][] = array(
				'id' => (int) $a['id_attach'],
				'name' => BSAPI_unhtml($a['filename']),
				'type' => (string) $a['mime_type'],
				'size' => (int) $a['size'],
				'width' => (int) $a['width'],
				'height' => (int) $a['height'],
				'downloads' => (int) $a['downloads'],
				'url' => BSAPI_base_url() . 'v1/attachments/' . (int) $a['id_attach'],
			);
	return $out;
}

/** Base URL shown to developers (short address if the admin set one). */
function BSAPI_base_url()
{
	global $modSettings, $scripturl;
	return !empty($modSettings['bsapi_pretty_base']) ? rtrim($modSettings['bsapi_pretty_base'], '/') . '/' : $scripturl . '?action=api;r=';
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

/** Stored text, censored, as plain text. $always ignores a member's own "don't censor" setting. */
function BSAPI_text($s, $always = false)
{
	$s = (string) $s;
	if (function_exists('censorText'))
		censorText($s, $always);
	return BSAPI_unhtml($s);
}

function BSAPI_post_out($row, $html = true, $always = false)
{
	$subject = (string) $row['subject'];
	$body = (string) $row['body'];
	if (function_exists('censorText'))
	{
		censorText($subject, $always);
		censorText($body, $always);
	}
	$out = array(
		'id' => (int) $row['id_msg'],
		'topic' => (int) $row['id_topic'],
		'board' => (int) $row['id_board'],
		'subject' => BSAPI_unhtml($subject),
		'author' => array('id' => (int) $row['id_member'], 'name' => BSAPI_unhtml((string) $row['poster_name'])),
		'time' => (int) $row['poster_time'],
		'modified' => (int) (isset($row['modified_time']) ? $row['modified_time'] : 0),
		'body' => BSAPI_unhtml(str_replace('<br>', "\n", $body)),
		'likes' => (int) (isset($row['likes']) ? $row['likes'] : 0),
		'url' => BSAPI_url('post', $row['id_msg']),
	);
	if ($html)
		$out['body_html'] = parse_bbc($body, !empty($row['smileys_enabled']), (int) $row['id_msg']);
	return $out;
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

/**
 * Banned from posting, or muted by a warning. SMF takes the posting permissions away for the page's own
 * board only: allowedTo() with a board reads them from the database again, where they are still granted.
 */
function BSAPI_posting_banned()
{
	global $user_info, $modSettings;
	return empty($user_info['is_admin'])
		&& (isset($_SESSION['ban']['cannot_post']) || (!empty($modSettings['warning_mute']) && $modSettings['warning_mute'] <= $user_info['warning']));
}

/** Under moderation by a warning: SMF lets these members post, but only for approval. */
function BSAPI_posting_moderated()
{
	global $user_info, $modSettings;
	return empty($user_info['is_admin']) && !empty($modSettings['warning_moderate']) && $modSettings['warning_moderate'] <= $user_info['warning'];
}

/** Throws 403 unless the member has one of the permissions on the board. */
function BSAPI_need($perms, $board_id, $message = 'You are not allowed to do that')
{
	foreach ((array) $perms as $perm)
		if (allowedTo($perm, $board_id))
			return;
	throw new BSAPI_Error(403, 'forbidden', $message);
}
