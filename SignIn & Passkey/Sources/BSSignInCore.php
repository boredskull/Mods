<?php
/**
 * BoredSkull Sign-in & Passkeys 1.1.0: signing in, linking, signing up and passkeys.
 * ISC licence.
 *
 * Sign-ins finish through SMF's own DoLogin(), so bans, maintenance mode,
 * two-factor authentication and the "remember me" cookie all work as normal.
 * Accounts are never linked automatically by matching email addresses.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSSignIn.php');
require_once(__DIR__ . '/BSWebAuthn.php');

/* ------------------------------------------------------------------------
 * Providers
 * --------------------------------------------------------------------- */

function BSSL_providers()
{
	global $modSettings;
	$all = array(
		'google' => array(
			'name' => 'Google',
			'authorize' => 'https://accounts.google.com/o/oauth2/v2/auth',
			'token' => 'https://oauth2.googleapis.com/token',
			'userinfo' => 'https://openidconnect.googleapis.com/v1/userinfo',
			'scope' => 'openid email profile',
			'pkce' => true,
			'setup' => 'https://console.cloud.google.com/apis/credentials',
		),
		'microsoft' => array(
			'name' => 'Microsoft',
			'authorize' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize',
			'token' => 'https://login.microsoftonline.com/common/oauth2/v2.0/token',
			'userinfo' => 'https://graph.microsoft.com/oidc/userinfo',
			'scope' => 'openid email profile',
			'pkce' => true,
			'clean_callback' => true,
			'setup' => 'https://entra.microsoft.com/#view/Microsoft_AAD_RegisteredApps/ApplicationsListBlade',
		),
		'discord' => array(
			'name' => 'Discord',
			'authorize' => 'https://discord.com/oauth2/authorize',
			'token' => 'https://discord.com/api/oauth2/token',
			'userinfo' => 'https://discord.com/api/users/@me',
			'scope' => 'identify email',
			'pkce' => false,
			'setup' => 'https://discord.com/developers/applications',
		),
		'github' => array(
			'name' => 'GitHub',
			'authorize' => 'https://github.com/login/oauth/authorize',
			'token' => 'https://github.com/login/oauth/access_token',
			'userinfo' => 'https://api.github.com/user',
			'scope' => 'read:user user:email',
			'pkce' => false,
			'setup' => 'https://github.com/settings/developers',
		),
		'facebook' => array(
			'name' => 'Facebook',
			'authorize' => 'https://www.facebook.com/dialog/oauth',
			'token' => 'https://graph.facebook.com/oauth/access_token',
			'userinfo' => 'https://graph.facebook.com/me?fields=id,name,email',
			'scope' => 'public_profile,email',
			'pkce' => false,
			'token_get' => true,
			'setup' => 'https://developers.facebook.com/apps',
		),
		'x' => array(
			'name' => 'X',
			'authorize' => 'https://x.com/i/oauth2/authorize',
			'token' => 'https://api.x.com/2/oauth2/token',
			'userinfo' => 'https://api.x.com/2/users/me',
			'scope' => 'users.read tweet.read',
			'pkce' => true,
			'basic_auth' => true,
			'setup' => 'https://developer.x.com/en/portal/dashboard',
		),
		'tiktok' => array(
			'name' => 'TikTok',
			'authorize' => 'https://www.tiktok.com/v2/auth/authorize/',
			'token' => 'https://open.tiktokapis.com/v2/oauth/token/',
			'userinfo' => 'https://open.tiktokapis.com/v2/user/info/?fields=open_id,union_id,display_name',
			'scope' => 'user.info.basic',
			'pkce' => false,
			'client_key' => true,
			'clean_callback' => true,
			'setup' => 'https://developers.tiktok.com/apps/',
		),
		'twitch' => array(
			'name' => 'Twitch',
			'authorize' => 'https://id.twitch.tv/oauth2/authorize',
			'token' => 'https://id.twitch.tv/oauth2/token',
			'userinfo' => 'https://api.twitch.tv/helix/users',
			'scope' => 'user:read:email',
			'pkce' => false,
			'clean_callback' => true,
			'setup' => 'https://dev.twitch.tv/console/apps',
		),
		'linkedin' => array(
			'name' => 'LinkedIn',
			'authorize' => 'https://www.linkedin.com/oauth/v2/authorization',
			'token' => 'https://www.linkedin.com/oauth/v2/accessToken',
			'userinfo' => 'https://api.linkedin.com/v2/userinfo',
			'scope' => 'openid profile email',
			'pkce' => false,
			'clean_callback' => true,
			'setup' => 'https://www.linkedin.com/developers/apps',
		),
		'gitlab' => array(
			'name' => 'GitLab',
			'authorize' => 'https://gitlab.com/oauth/authorize',
			'token' => 'https://gitlab.com/oauth/token',
			'userinfo' => 'https://gitlab.com/oauth/userinfo',
			'scope' => 'openid profile email',
			'pkce' => true,
			'clean_callback' => true,
			'setup' => 'https://gitlab.com/-/user_settings/applications',
		),
		'mastodon' => array(
			'name' => 'Mastodon',
			'dynamic' => true,
			'scope' => 'read:accounts',
			'pkce' => false,
		),
		'oidc' => array(
			'name' => !empty($modSettings['bssl_oidc_name']) ? BSSL_label($modSettings['bssl_oidc_name']) : 'OpenID Connect',
			'custom' => true,
			'authorize' => '',
			'token' => '',
			'userinfo' => '',
			'scope' => 'openid profile email',
			'pkce' => true,
			'clean_callback' => true,
			'setup' => '',
		),
	);
	// Any OpenID Connect server the admin added. Its addresses were looked up when it was saved.
	$meta = !empty($modSettings['bssl_oidc_meta']) ? json_decode($modSettings['bssl_oidc_meta'], true) : null;
	if (is_array($meta))
		$all['oidc'] = $meta + $all['oidc'];
	return $all;
}

function BSSL_provider_enabled($p)
{
	global $modSettings;
	$all = BSSL_providers();
	if (empty($modSettings['bssl_enabled']) || !isset($all[$p]) || empty($modSettings['bssl_' . $p . '_enabled']))
		return false;
	return !empty($all[$p]['dynamic']) || ($all[$p]['authorize'] !== '' && !empty($modSettings['bssl_' . $p . '_id']) && !empty($modSettings['bssl_' . $p . '_secret']));
}

function BSSL_enabled_providers()
{
	$out = array();
	foreach (BSSL_providers() as $id => $p)
		if (BSSL_provider_enabled($id))
			$out[$id] = $p;
	return $out;
}

function BSSL_provider_name($p)
{
	$all = BSSL_providers();
	return isset($all[$p]) ? $all[$p]['name'] : $p;
}

/** The exact address to register with each provider. */
function BSSL_callback_url($p)
{
	global $scripturl, $boardurl;
	$all = BSSL_providers();
	// Microsoft and TikTok refuse query strings in the return address, so they use a plain file
	// (bssl-callback.php in the forum folder) that passes the response on to the forum.
	if (!empty($all[$p]['clean_callback']))
		return $boardurl . '/bssl-callback.php';
	return $scripturl . '?action=sociallogin&cb=' . $p;
}

/** A brand icon. The pictures are in bssignin.css. */
function BSSL_icon($id)
{
	return '<span class="bssl_icon bssl_icon_' . $id . '" aria-hidden="true"></span>';
}

/** What the script needs to know. Nothing here is private: every visitor gets the same. */
function BSSL_config($member = false)
{
	global $modSettings, $scripturl, $txt, $context;
	loadLanguage('BSSignIn');
	$cfg = array('txt' => array('unsupported' => $txt['bssl_js_unsupported'], 'cancelled' => $txt['bssl_js_cancelled'], 'added' => $txt['bssl_js_added'], 'failed' => $txt['bssl_js_failed']));
	if ($member)
	{
		$session = $context['session_var'] . '=' . $context['session_id'];
		$cfg['txt']['already'] = $txt['bssl_js_already'];
		$cfg['urls'] = array('regOptions' => $scripturl . '?action=passkey;sa=register_options;' . $session, 'register' => $scripturl . '?action=passkey;sa=register;' . $session);
		return $cfg;
	}
	$providers = array();
	foreach (BSSL_enabled_providers() as $id => $p)
		if ($id !== 'mastodon')
			$providers[] = array($id, $p['name']);
	return array(
		'guest' => true,
		'providers' => $providers,
		'fediverse' => BSSL_provider_enabled('mastodon'),
		'passkeys' => !empty($modSettings['bssl_passkeys']),
		'autofill' => !empty($modSettings['bssl_passkeys']) && !empty($modSettings['bssl_autofill']),
		'signup' => BSSL_signup_open(),
		'urls' => array(
			'chooser' => $scripturl . '?action=sociallogin',
			'loginOptions' => $scripturl . '?action=passkey;sa=login_options',
			'login' => $scripturl . '?action=passkey;sa=login',
		),
		'txt' => $cfg['txt'] + array('or' => $txt['bssl_js_or'], 'signupWith' => $txt['bssl_js_signup_with'], 'continueWith' => $txt['bssl_js_continue_with'], 'passkey' => $txt['bssl_js_passkey'], 'fediverse' => $txt['bssl_js_fediverse']),
	);
}

function BSSL_config_script($member = false)
{
	return 'window.bsslConfig = ' . json_encode(BSSL_config($member), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . ';';
}

/** Styles and script for a page that shows sign-in buttons. */
function BSSL_assets($member = false)
{
	loadCSSFile('bssignin.css', array('default_theme' => true, 'minimize' => false), 'bssl_css');
	loadJavaScriptFile('bssignin.js', array('default_theme' => true, 'defer' => true, 'minimize' => false), 'bssl_js');
	addInlineJavaScript(BSSL_config_script($member));
}

/** ?action=sociallogin;sa=js: the same settings as a script, for the login box on other pages. */
function BSSL_js()
{
	global $modSettings, $user_info;
	while (ob_get_level() > 0)
		@ob_end_clean();
	header('Content-Type: application/javascript; charset=UTF-8');
	header('X-Content-Type-Options: nosniff');
	// The address changes whenever the settings do, so a visitor's browser can keep it for a while.
	header('Cache-Control: private, max-age=3600');
	header_remove('Pragma');
	header_remove('Expires');
	echo empty($modSettings['bssl_enabled']) || !$user_info['is_guest'] ? '' : BSSL_config_script();
	exit;
}

/* ------------------------------------------------------------------------
 * HTTP
 * --------------------------------------------------------------------- */

/** A host is acceptable for server-side requests only if every address is public. Returns a pinned IPv4 address. */
function BSSL_public_ip($host)
{
	$ips = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : @gethostbynamel($host);
	if (!$ips)
		return false;
	foreach ($ips as $ip)
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || BSSL_in_ranges($ip, BSSL_blocked_ranges()))
			return false;
	return $ips[0];
}

/** Address ranges server-side requests may never reach, on top of PHP's private and reserved lists. */
function BSSL_blocked_ranges()
{
	return array('0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3');
}

function BSSL_in_ranges($ip, $ranges)
{
	$long = ip2long($ip);
	if ($long === false)
		return true;
	foreach ($ranges as $range)
	{
		list($net, $bits) = explode('/', $range);
		$mask = (int) $bits === 0 ? 0 : (~0 << (32 - (int) $bits)) & 0xFFFFFFFF;
		if (($long & $mask) === (ip2long($net) & $mask))
			return true;
	}
	return false;
}

/**
 * Small HTTPS client. $pin_host = true checks and pins the host to a public IP
 * (used for fediverse servers named by visitors).
 * Returns array(code, decoded json|null, what went wrong). An answer over 256 KB is cut off.
 */
function BSSL_http($method, $url, $fields = null, $headers = array(), $pin_host = false)
{
	if (!function_exists('curl_init'))
		throw new Exception('bssl_err_curl');
	$p = parse_url($url);
	if (!$p || empty($p['scheme']) || strtolower($p['scheme']) !== 'https' || empty($p['host']))
		throw new Exception('bssl_err_provider');
	$body = '';
	$big = false;
	$opts = array(
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT => 10,
		CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
		CURLOPT_HTTPHEADER => array_merge(array('Accept: application/json', 'User-Agent: BoredSkull-SignIn/' . BSSL_VERSION), $headers),
		// A server a visitor named could send anything, for as long as we listened.
		CURLOPT_WRITEFUNCTION => function ($ch, $chunk) use (&$body, &$big) {
			if (strlen($body) + strlen($chunk) > 262144)
			{
				$big = true;
				return 0;
			}
			$body .= $chunk;
			return strlen($chunk);
		},
	);
	if ($method === 'POST')
	{
		$opts[CURLOPT_POST] = true;
		$opts[CURLOPT_POSTFIELDS] = is_array($fields) ? http_build_query($fields, '', '&') : (string) $fields;
	}
	if ($pin_host)
	{
		$ip = BSSL_public_ip(strtolower($p['host']));
		if (!$ip || (isset($p['port']) && (int) $p['port'] !== 443))
			throw new Exception('bssl_err_instance');
		$opts[CURLOPT_RESOLVE] = array(strtolower($p['host']) . ':443:' . $ip);
		$opts[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
	}
	$ch = curl_init($url);
	curl_setopt_array($ch, $opts);
	$ok = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$why = $big ? 'the answer was over 256 KB' : ($ok === false ? curl_error($ch) : '');
	// Not needed since PHP 8.0, and deprecated in 8.5.
	if (PHP_VERSION_ID < 80000)
		curl_close($ch);
	$json = $ok === false ? null : json_decode($body, true);
	return array($ok === false ? 0 : $code, is_array($json) ? $json : null, $why);
}

/* ------------------------------------------------------------------------
 * Fediverse (Mastodon-compatible) servers
 * --------------------------------------------------------------------- */

function BSSL_clean_instance($s)
{
	$s = strtolower(trim((string) $s));
	$s = preg_replace('~^https?://~', '', $s);
	$s = preg_replace('~^@?[^@/]+@~', '', $s);
	$s = rtrim(preg_replace('~/.*$~', '', $s), '.');
	if (strlen($s) > 190 || !preg_match('/^(?=.{4,190}$)([a-z0-9](-?[a-z0-9])*\.)+[a-z]{2,63}$/', $s))
		return '';
	return $s;
}

function BSSL_instance_allowed($domain)
{
	global $modSettings;
	$list = array_filter(array_map('trim', explode("\n", strtolower(isset($modSettings['bssl_mastodon_allow']) ? $modSettings['bssl_mastodon_allow'] : ''))));
	return !$list || in_array($domain, $list, true);
}

function BSSL_forget_instance($domain)
{
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_instances WHERE domain = {string:d}', array('d' => $domain));
}

/** Registers this forum as an app on a fediverse server (once) and returns array(client_id, client_secret). */
function BSSL_instance_app($domain)
{
	global $smcFunc, $mbname, $boardurl;
	$callback = BSSL_callback_url('mastodon');
	$r = $smcFunc['db_query']('', 'SELECT client_id, client_secret, callback FROM {db_prefix}bssl_instances WHERE domain = {string:d}', array('d' => $domain));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	// A forum that has moved to a new address has to register again.
	if ($row && ($row['callback'] === '' || $row['callback'] === $callback))
		return array($row['client_id'], $row['client_secret']);
	// Registering with a new server makes this forum send a request to an address a visitor typed in,
	// so each IP address only gets a few tries an hour, whether they work or not.
	$r = $smcFunc['db_query']('', '
		SELECT COUNT(*) AS c
		FROM {db_prefix}bssl_log
		WHERE event IN ({array_string:ev})
			AND ip = {string:ip}
			AND logged_at > {int:since}',
		array('ev' => array('instance_add', 'instance_fail'), 'ip' => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '', 'since' => time() - 3600));
	$recent = (int) $smcFunc['db_fetch_assoc']($r)['c'];
	$smcFunc['db_free_result']($r);
	if ($recent >= 5)
		throw new Exception('bssl_err_instance_flood');
	$json = null;
	$code = 0;
	$why = '';
	try
	{
		list($code, $json, $why) = BSSL_http('POST', 'https://' . $domain . '/api/v1/apps', array(
			'client_name' => un_htmlspecialchars($mbname),
			'redirect_uris' => $callback,
			'scopes' => 'read:accounts',
			'website' => $boardurl,
		), array(), true);
	}
	catch (Exception $e)
	{
		$why = 'not found, or not a public address';
	}
	if ($code !== 200 || empty($json['client_id']) || empty($json['client_secret']) || strlen((string) $json['client_id']) > 255 || strlen((string) $json['client_secret']) > 255)
	{
		BSSL_log(0, 'instance_fail', $domain . ': ' . ($why !== '' ? $why : 'HTTP ' . $code));
		throw new Exception('bssl_err_instance');
	}
	$smcFunc['db_insert']('replace', '{db_prefix}bssl_instances',
		array('domain' => 'string-190', 'client_id' => 'string-255', 'client_secret' => 'string-255', 'callback' => 'string-255', 'created_at' => 'int'),
		array($domain, (string) $json['client_id'], (string) $json['client_secret'], $callback, time()),
		array('domain'));
	BSSL_log(0, 'instance_add', $domain);
	return array((string) $json['client_id'], (string) $json['client_secret']);
}

/* ------------------------------------------------------------------------
 * Logging
 * --------------------------------------------------------------------- */

function BSSL_log($member, $event, $detail = '')
{
	global $smcFunc;
	try
	{
		$smcFunc['db_insert']('', '{db_prefix}bssl_log',
			array('id_member' => 'int', 'event' => 'string-30', 'detail' => 'string-255', 'ip' => 'string-45', 'logged_at' => 'int'),
			array((int) $member, $event, BSSL_clean_label($detail, 255), isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '', time()),
			array('id_log'));
	}
	catch (Throwable $e)
	{
	}
}

/* ------------------------------------------------------------------------
 * OAuth flow
 * --------------------------------------------------------------------- */

/** Starts sign-in or linking: stores state (and PKCE verifier) in the session, then redirects to the provider. */
function BSSL_start($provider, $mode, $instance = '')
{
	global $modSettings, $user_info;
	$all = BSSL_providers();
	if (!BSSL_provider_enabled($provider))
		throw new Exception('bssl_err_provider_off');
	$cfg = $all[$provider];
	if ($provider === 'mastodon')
	{
		$instance = BSSL_clean_instance($instance);
		if ($instance === '')
			throw new Exception('bssl_err_instance_name');
		if (!BSSL_instance_allowed($instance))
			throw new Exception('bssl_err_instance_blocked');
		list($client_id) = BSSL_instance_app($instance);
		$authorize = 'https://' . $instance . '/oauth/authorize';
	}
	else
	{
		$client_id = $modSettings['bssl_' . $provider . '_id'];
		$authorize = $cfg['authorize'];
	}

	$state = bin2hex(random_bytes(24));
	$verifier = BSWA_b64u_encode(random_bytes(48));
	if (!isset($_SESSION['bssl_oauth']) || !is_array($_SESSION['bssl_oauth']))
		$_SESSION['bssl_oauth'] = array();
	// Keep only the latest few attempts.
	$_SESSION['bssl_oauth'] = array_slice($_SESSION['bssl_oauth'], -4, 4, true);
	$_SESSION['bssl_oauth'][$state] = array(
		'provider' => $provider,
		'mode' => $mode,
		'member' => $mode === 'login' ? 0 : (int) $user_info['id'],
		'verifier' => $verifier,
		'instance' => $instance,
		'time' => time(),
	);

	$params = array(
		'response_type' => 'code',
		(!empty($cfg['client_key']) ? 'client_key' : 'client_id') => $client_id,
		'redirect_uri' => BSSL_callback_url($provider),
		'scope' => $cfg['scope'],
		'state' => $state,
	);
	if (!empty($cfg['pkce']))
	{
		$params['code_challenge'] = BSWA_b64u_encode(hash('sha256', $verifier, true));
		$params['code_challenge_method'] = 'S256';
	}
	if ($provider === 'google' || $provider === 'microsoft')
		$params['prompt'] = 'select_account';
	return $authorize . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/** Exchanges the code and returns a normalised identity: uid, name, email, verified. */
function BSSL_fetch_identity($provider, $code, $st)
{
	global $modSettings;
	$all = BSSL_providers();
	$cfg = $all[$provider];
	if ($provider === 'mastodon')
	{
		list($client_id, $secret) = BSSL_instance_app($st['instance']);
		$cfg['token'] = 'https://' . $st['instance'] . '/oauth/token';
		$cfg['userinfo'] = 'https://' . $st['instance'] . '/api/v1/accounts/verify_credentials';
	}
	else
	{
		$client_id = $modSettings['bssl_' . $provider . '_id'];
		$secret = $modSettings['bssl_' . $provider . '_secret'];
	}
	$pin = $provider === 'mastodon';

	$issuer = !empty($cfg['issuer']) ? $cfg['issuer'] : '';
	$fields = array('grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => BSSL_callback_url($provider));
	$fields[!empty($cfg['client_key']) ? 'client_key' : 'client_id'] = $client_id;
	$headers = array();
	if (!empty($cfg['basic_auth']))
		$headers[] = 'Authorization: Basic ' . base64_encode(rawurlencode($client_id) . ':' . rawurlencode($secret));
	else
		$fields['client_secret'] = $secret;
	if (!empty($cfg['pkce']))
		$fields['code_verifier'] = $st['verifier'];
	if (!empty($cfg['token_get']))
		list($status, $tok, $why) = BSSL_http('GET', $cfg['token'] . '?' . http_build_query($fields, '', '&'), null, array(), $pin);
	else
		list($status, $tok, $why) = BSSL_http('POST', $cfg['token'], $fields, $headers, $pin);
	if ($status !== 200 || empty($tok['access_token']) || !is_string($tok['access_token']))
	{
		// The fediverse server may have forgotten this forum. Register again on the next try.
		if ($provider === 'mastodon' && ($status === 400 || $status === 401) && isset($tok['error']) && $tok['error'] === 'invalid_client')
			BSSL_forget_instance($st['instance']);
		BSSL_provider_problem($provider, 'token', $status, $tok, $why);
		throw new Exception('bssl_err_token');
	}
	$auth = array('Authorization: Bearer ' . $tok['access_token']);

	if ($provider === 'twitch')
		$auth[] = 'Client-Id: ' . $client_id;

	list($status, $u, $why) = BSSL_http('GET', $cfg['userinfo'], null, $auth, $pin);
	if ($status !== 200 || !is_array($u))
	{
		BSSL_provider_problem($provider, 'profile', $status, $u, $why);
		throw new Exception('bssl_err_profile');
	}

	$id = array('uid' => '', 'name' => '', 'email' => '', 'verified' => false);
	switch ($provider)
	{
		case 'google':
		case 'microsoft':
			$id['uid'] = isset($u['sub']) ? (string) $u['sub'] : '';
			$id['name'] = isset($u['name']) ? (string) $u['name'] : '';
			$id['email'] = isset($u['email']) ? (string) $u['email'] : '';
			$id['verified'] = $provider === 'google' && BSSL_true($u, 'email_verified');
			break;
		case 'discord':
			$id['uid'] = isset($u['id']) ? (string) $u['id'] : '';
			$id['name'] = !empty($u['global_name']) ? (string) $u['global_name'] : (isset($u['username']) ? (string) $u['username'] : '');
			$id['email'] = isset($u['email']) ? (string) $u['email'] : '';
			$id['verified'] = BSSL_true($u, 'verified');
			break;
		case 'github':
			$id['uid'] = isset($u['id']) ? (string) $u['id'] : '';
			$id['name'] = !empty($u['name']) ? (string) $u['name'] : (isset($u['login']) ? (string) $u['login'] : '');
			list($s2, $emails) = BSSL_http('GET', 'https://api.github.com/user/emails', null, $auth);
			if ($s2 === 200 && is_array($emails))
				foreach ($emails as $e)
					if (!empty($e['primary']) && !empty($e['verified']) && !empty($e['email']))
					{
						$id['email'] = (string) $e['email'];
						$id['verified'] = true;
					}
			break;
		case 'facebook':
			$id['uid'] = isset($u['id']) ? (string) $u['id'] : '';
			$id['name'] = isset($u['name']) ? (string) $u['name'] : '';
			$id['email'] = isset($u['email']) ? (string) $u['email'] : '';
			break;
		case 'x':
			$d = isset($u['data']) && is_array($u['data']) ? $u['data'] : array();
			$id['uid'] = isset($d['id']) ? (string) $d['id'] : '';
			$id['name'] = !empty($d['name']) ? (string) $d['name'] : (isset($d['username']) ? (string) $d['username'] : '');
			break;
		case 'tiktok':
			// TikTok wraps the profile: {"data": {"user": {...}}, "error": {"code": "ok"}}. It never shares an email address.
			$d = isset($u['data']['user']) && is_array($u['data']['user']) ? $u['data']['user'] : array();
			$id['uid'] = isset($d['open_id']) ? (string) $d['open_id'] : '';
			$id['name'] = isset($d['display_name']) ? (string) $d['display_name'] : '';
			break;
		case 'linkedin':
		case 'gitlab':
		case 'oidc':
			$id['uid'] = isset($u['sub']) && is_scalar($u['sub']) ? (string) $u['sub'] : '';
			// Another server can use the same IDs for other people, so the server is part of the ID.
			if ($provider === 'oidc' && $id['uid'] !== '')
				$id['uid'] = substr(sha1($issuer), 0, 12) . ':' . $id['uid'];
			$id['name'] = !empty($u['name']) ? (string) $u['name'] : (isset($u['preferred_username']) ? (string) $u['preferred_username'] : (isset($u['nickname']) ? (string) $u['nickname'] : ''));
			$id['email'] = isset($u['email']) ? (string) $u['email'] : '';
			$id['verified'] = BSSL_true($u, 'email_verified');
			break;
		case 'twitch':
			// Twitch doesn't say whether the email address was confirmed, so it isn't taken as confirmed.
			$d = isset($u['data'][0]) && is_array($u['data'][0]) ? $u['data'][0] : array();
			$id['uid'] = isset($d['id']) ? (string) $d['id'] : '';
			$id['name'] = !empty($d['display_name']) ? (string) $d['display_name'] : (isset($d['login']) ? (string) $d['login'] : '');
			$id['email'] = isset($d['email']) ? (string) $d['email'] : '';
			break;
		case 'mastodon':
			$id['uid'] = isset($u['id']) ? $u['id'] . '@' . $st['instance'] : '';
			$id['name'] = !empty($u['display_name']) ? (string) $u['display_name'] : (isset($u['username']) ? (string) $u['username'] : '');
			$id['handle'] = isset($u['acct']) ? '@' . $u['acct'] . '@' . $st['instance'] : '';
			break;
	}
	if ($id['uid'] === '' || strlen($id['uid']) > 190 || !preg_match('/^[\x21-\x7e]+$/', $id['uid']))
	{
		BSSL_provider_problem($provider, 'profile', $status, null, 'no usable account ID in the answer');
		throw new Exception('bssl_err_profile');
	}
	$id['name'] = mb_substr(trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $id['name'])), 0, 100, 'UTF-8');
	if (!filter_var($id['email'], FILTER_VALIDATE_EMAIL))
	{
		$id['email'] = '';
		$id['verified'] = false;
	}
	$id['provider'] = $provider;
	return $id;
}

/** A yes from a provider: true, or the word for it. */
function BSSL_true($a, $key)
{
	return isset($a[$key]) && ($a[$key] === true || $a[$key] === 1 || $a[$key] === 'true' || $a[$key] === '1');
}

/** Notes why a provider said no, in the mod's log, so an administrator can put it right. */
function BSSL_provider_problem($provider, $step, $status, $json, $why)
{
	$said = array();
	foreach (array('error', 'error_description', 'message') as $k)
	{
		$v = isset($json[$k]) ? $json[$k] : '';
		if (is_array($v))
			$v = isset($v['message']) ? $v['message'] : (isset($v['code']) ? $v['code'] : '');
		if (is_scalar($v) && (string) $v !== '')
			$said[] = (string) $v;
	}
	if ($why !== '')
		$said[] = $why;
	BSSL_log(0, 'provider_fail', $provider . ', ' . $step . ($status ? ', HTTP ' . $status : '') . ($said ? ': ' . implode(' - ', array_unique($said)) : ''));
}

/** Back to the admin page with the result of a test sign-in. Does not return. */
function BSSL_test_done($provider, $identity)
{
	$_SESSION['bssl_test'] = array('provider' => $provider, 'identity' => $identity);
	redirectexit('action=admin;area=modsettings;sa=bssl;tab=providers;tested');
}

/** Looks up the addresses of an OpenID Connect server. Returns what BSSL_providers() needs. */
function BSSL_discover($issuer)
{
	$issuer = rtrim(trim((string) $issuer), '/');
	$issuer = preg_replace('~/\.well-known/openid-configuration$~', '', $issuer);
	if (!preg_match('~^https://[^\s"\'<>?#]+$~i', $issuer))
		throw new Exception('bssl_err_issuer');
	list($code, $j) = BSSL_http('GET', $issuer . '/.well-known/openid-configuration');
	if ($code !== 200 || !is_array($j) || !isset($j['issuer']) || rtrim((string) $j['issuer'], '/') !== $issuer)
		throw new Exception('bssl_err_discovery');
	foreach (array('authorization_endpoint', 'token_endpoint', 'userinfo_endpoint') as $k)
		if (empty($j[$k]) || !is_string($j[$k]) || stripos($j[$k], 'https://') !== 0)
			throw new Exception('bssl_err_discovery');
	$ways = isset($j['token_endpoint_auth_methods_supported']) && is_array($j['token_endpoint_auth_methods_supported']) ? $j['token_endpoint_auth_methods_supported'] : array('client_secret_basic');
	return array('issuer' => $issuer, 'authorize' => $j['authorization_endpoint'], 'token' => $j['token_endpoint'], 'userinfo' => $j['userinfo_endpoint'], 'basic_auth' => !in_array('client_secret_post', $ways, true));
}

/** Does this member already have an account from this provider linked? */
function BSSL_has_provider($member, $provider)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT id_link FROM {db_prefix}bssl_links WHERE id_member = {int:m} AND provider = {string:p}', array('m' => (int) $member, 'p' => $provider));
	$has = (bool) $smcFunc['db_num_rows']($r);
	$smcFunc['db_free_result']($r);
	return $has;
}

function BSSL_email_used($email)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}members WHERE LOWER(email_address) = {string:e} LIMIT 1', array('e' => strtolower($email)));
	$used = (bool) $smcFunc['db_num_rows']($r);
	$smcFunc['db_free_result']($r);
	return $used;
}

/** A username like the name on the social account, that nobody has yet. */
function BSSL_suggest_name($name)
{
	$name = trim((string) preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $name));
	$name = trim(mb_substr($name, 0, 25, 'UTF-8'));
	if ($name === '')
		return '';
	$try = $name;
	for ($i = 2; $i < 12 && isReservedName($try, 0, false, false); $i++)
		$try = trim(mb_substr($name, 0, 22, 'UTF-8')) . $i;
	return $try;
}

/** The profile fields the forum shows on its own registration form. */
function BSSL_signup_fields()
{
	global $sourcedir;
	require_once($sourcedir . '/Profile.php');
	loadCustomFields(0, 'register');
}

/** The same checks as SMF's registration form makes on them. */
function BSSL_signup_field_errors()
{
	global $smcFunc, $txt;
	loadLanguage('Errors');
	$errors = array();
	$r = $smcFunc['db_query']('', '
		SELECT col_name, field_name, field_type, field_length, mask, show_reg
		FROM {db_prefix}custom_fields
		WHERE active = {int:yes} AND show_reg != {int:no}
		ORDER BY field_order',
		array('yes' => 1, 'no' => 0));
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$value = isset($_POST['customfield'][$row['col_name']]) && is_scalar($_POST['customfield'][$row['col_name']]) ? trim((string) $_POST['customfield'][$row['col_name']]) : '';
		$name = array($row['field_name'], $row['field_length']);
		if ($value === '')
		{
			if ((int) $row['show_reg'] > 1)
				$errors[] = vsprintf($txt['error_custom_field_empty'], $name);
			continue;
		}
		if (in_array($row['field_type'], array('check', 'select', 'radio'), true))
			continue;
		if ((int) $row['field_length'] && (int) $row['field_length'] < $smcFunc['strlen']($value))
			$errors[] = vsprintf($txt['error_custom_field_too_long'], $name);
		if ($row['field_type'] !== 'text')
			continue;
		if ($row['mask'] === 'email' && (!filter_var($value, FILTER_VALIDATE_EMAIL) || strlen($value) > 255))
			$errors[] = vsprintf($txt['error_custom_field_invalid_email'], $name);
		elseif ($row['mask'] === 'number' && preg_match('~[^\d]~', $value))
			$errors[] = vsprintf($txt['error_custom_field_not_number'], $name);
		elseif (substr($row['mask'], 0, 5) === 'regex' && preg_match(substr($row['mask'], 5), $value) === 0)
			$errors[] = vsprintf($txt['error_custom_field_inproper_format'], $name);
	}
	$smcFunc['db_free_result']($r);
	return $errors;
}

/** A name to store: one line, and short enough once emoji have become codes (databases without utf8mb4). */
function BSSL_clean_label($s, $max)
{
	global $smcFunc;
	$s = is_scalar($s) ? trim((string) preg_replace('/[\x00-\x1f\x7f]+/u', ' ', (string) $s)) : '';
	$codes = empty($smcFunc['db_mb4']);
	$out = '';
	foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) ?: array() as $c)
	{
		if ($codes && strlen($c) === 4)
			$c = '&#' . hexdec(bin2hex(mb_convert_encoding($c, 'UTF-32BE', 'UTF-8'))) . ';';
		if (mb_strlen($out . $c, 'UTF-8') > $max)
			break;
		$out .= $c;
	}
	return trim($out);
}

/** A stored name as plain text. */
function BSSL_label($s)
{
	return preg_replace_callback('~&#(\d{5,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }, (string) $s);
}

/** Tells API & Webhooks, if it's installed and somebody is listening. */
function BSSL_tell($event, $member, $data)
{
	if (function_exists('BSAPI_event'))
		BSAPI_event($event, array('member' => array('id' => (int) $member)) + $data);
}

/** Member linked to an identity, or 0. */
function BSSL_linked_member($provider, $uid)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bssl_links WHERE provider = {string:p} AND provider_uid = {string:u}', array('p' => $provider, 'u' => $uid));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? (int) $row['id_member'] : 0;
}

/** Links an identity. Throws if it belongs to someone else or the member already has this provider. */
function BSSL_link($member, $identity, $notify = true)
{
	global $smcFunc;
	$owner = BSSL_linked_member($identity['provider'], $identity['uid']);
	if ($owner && $owner !== (int) $member)
		throw new Exception('bssl_err_linked_other');
	if ($owner === (int) $member)
		return;
	$r = $smcFunc['db_query']('', 'SELECT id_link FROM {db_prefix}bssl_links WHERE id_member = {int:m} AND provider = {string:p}', array('m' => (int) $member, 'p' => $identity['provider']));
	$has = $smcFunc['db_num_rows']($r);
	$smcFunc['db_free_result']($r);
	if ($has)
		throw new Exception('bssl_err_one_per_provider');
	$label = BSSL_clean_label(!empty($identity['handle']) ? $identity['handle'] : $identity['name'], 100);
	// Two clicks can arrive together. The database only takes one, so look at what it kept.
	$smcFunc['db_insert']('ignore', '{db_prefix}bssl_links',
		array('id_member' => 'int', 'provider' => 'string-20', 'provider_uid' => 'string-190', 'display_name' => 'string-100', 'linked_at' => 'int', 'last_login' => 'int'),
		array((int) $member, $identity['provider'], $identity['uid'], $label, time(), 0),
		array('provider', 'provider_uid'));
	if (BSSL_linked_member($identity['provider'], $identity['uid']) !== (int) $member)
		throw new Exception('bssl_err_linked_other');
	BSSL_log($member, 'link', $identity['provider'] . ': ' . BSSL_label($label));
	BSSL_tell('signin.linked', $member, array('provider' => $identity['provider']));
	if ($notify)
		BSSL_notify($member, 'link', array(BSSL_provider_name($identity['provider']), BSSL_label($label)));
}

/**
 * Emails a member when a way into their account is added or removed, so a takeover
 * attempt doesn't go unnoticed. In their own language. Admin setting, on by default.
 */
function BSSL_notify($member, $what, $args)
{
	global $modSettings, $smcFunc, $sourcedir, $txt, $mbname, $scripturl, $language, $user_info;
	if (empty($modSettings['bssl_notify']))
		return;
	$r = $smcFunc['db_query']('', 'SELECT email_address, real_name, lngfile FROM {db_prefix}members WHERE id_member = {int:m} LIMIT 1', array('m' => (int) $member));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row || $row['email_address'] === '')
		return;
	$lang = $row['lngfile'] === '' || empty($modSettings['userLanguage']) ? $language : $row['lngfile'];
	$other = !isset($user_info['language']) || $lang !== $user_info['language'];
	loadLanguage('BSSignIn', $lang, false, $other);
	require_once($sourcedir . '/Subs-Post.php');
	$forum = un_htmlspecialchars($mbname);
	$removed = substr($what, -8) === '_removed';
	$body = sprintf($txt[$removed ? 'bssl_mail_body_removed' : 'bssl_mail_body'], un_htmlspecialchars($row['real_name']), vsprintf($txt['bssl_mail_what_' . $what], $args), isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '', $scripturl . '?action=profile;area=bssl_methods', $forum);
	try
	{
		sendmail($row['email_address'], sprintf($txt[$removed ? 'bssl_mail_subject_removed' : 'bssl_mail_subject'], $forum), $body, null, 'bssl_' . (int) $member . '_' . time(), false, 1);
	}
	catch (Throwable $e)
	{
	}
	if ($other)
		loadLanguage('BSSignIn', '', true, true);
}

/**
 * Signs a member in through SMF's own login routine (sets the cookie, checks bans,
 * honours maintenance mode and two-factor authentication). Does not return.
 */
function BSSL_login_member($member, $method)
{
	global $smcFunc, $user_settings, $sourcedir, $modSettings, $scripturl;
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}members WHERE id_member = {int:id} LIMIT 1', array('id' => (int) $member));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row)
		throw new Exception('bssl_err_no_member');
	$act = (int) $row['is_activated'];
	if ($act !== 1)
		throw new Exception($act === 3 || $act === 4 ? 'bssl_err_awaiting_approval' : ($act >= 10 ? 'bssl_err_banned' : 'bssl_err_not_activated'));
	BSSL_log($member, 'login', $method);
	if (strpos($method, 'social:') === 0)
		$smcFunc['db_query']('', 'UPDATE {db_prefix}bssl_links SET last_login = {int:now} WHERE id_member = {int:m} AND provider = {string:p}',
			array('now' => time(), 'm' => (int) $member, 'p' => substr($method, 7)));
	// They came to link a new account, and signed in with a passkey or another account to do it: ask them now.
	$pending = BSSL_pending();
	if ($pending && !BSSL_has_provider($member, $pending['provider']))
		$_SESSION['login_url'] = $scripturl . '?action=sociallogin;sa=confirm';
	else
	{
		unset($_SESSION['bssl_pending']);
		if (isset($_SESSION['login_url']) && strpos((string) $_SESSION['login_url'], 'action=sociallogin') !== false)
			unset($_SESSION['login_url']);
	}
	$user_settings = $row;
	require_once($sourcedir . '/LogInOut.php');
	DoLogin();
}

/* ------------------------------------------------------------------------
 * Actions: ?action=sociallogin
 * --------------------------------------------------------------------- */

function BSSL_main()
{
	global $context, $txt, $user_info, $modSettings, $scripturl;
	loadLanguage('BSSignIn');
	if (isset($_REQUEST['sa']) && $_REQUEST['sa'] === 'js')
		return BSSL_js();
	loadTemplate('BSSignIn');
	$context['bssl_error'] = '';
	$context['page_title'] = $txt['bssl_signin_title'];
	$context['linktree'][] = array('url' => $scripturl . '?action=sociallogin', 'name' => $txt['bssl_signin_title']);
	if (empty($modSettings['bssl_enabled']))
		fatal_lang_error('bssl_err_off', false);
	BSSL_assets();

	try
	{
		if (isset($_GET['cb']))
			return BSSL_callback((string) $_GET['cb']);

		$sa = isset($_REQUEST['sa']) ? (string) $_REQUEST['sa'] : '';
		switch ($sa)
		{
			case 'go':
				if (!$user_info['is_guest'])
					redirectexit('action=profile;area=bssl_methods');
				// SMF doesn't save the session of a visitor who has no cookies yet, so the sign-in state would be lost.
				// Come back once to pick up the session cookie; if there are still none, cookies are blocked.
				if (empty($_COOKIE))
				{
					if (!empty($_GET['c']))
						throw new Exception('bssl_err_cookies');
					redirectexit('action=sociallogin;sa=go;c=1;provider=' . urlencode(isset($_REQUEST['provider']) ? (string) $_REQUEST['provider'] : '') . (isset($_REQUEST['instance']) ? ';instance=' . urlencode((string) $_REQUEST['instance']) : ''));
				}
				redirectexit(BSSL_start(isset($_REQUEST['provider']) ? (string) $_REQUEST['provider'] : '', 'login', isset($_REQUEST['instance']) ? (string) $_REQUEST['instance'] : ''));
				break;
			case 'link':
				is_not_guest();
				checkSession('post');
				redirectexit(BSSL_start(isset($_POST['provider']) ? (string) $_POST['provider'] : '', 'link', isset($_POST['instance']) ? (string) $_POST['instance'] : ''));
				break;
			case 'test':
				// An administrator trying out a provider's settings. Nothing is linked and nobody is signed in.
				isAllowedTo('admin_forum');
				checkSession('get');
				redirectexit(BSSL_start(isset($_GET['provider']) ? (string) $_GET['provider'] : '', 'test', isset($_GET['instance']) ? (string) $_GET['instance'] : ''));
				break;
			case 'signup':
				return BSSL_signup();
			case 'confirm':
				return BSSL_confirm_pending();
			case 'pending':
				return BSSL_show_pending();
		}
		if (!$user_info['is_guest'])
			redirectexit('action=profile;area=bssl_methods');
		$context['sub_template'] = 'bssl_chooser';
		$context['bssl_providers'] = BSSL_enabled_providers();
		$context['bssl_passkeys'] = !empty($modSettings['bssl_passkeys']);
	}
	catch (Exception $e)
	{
		BSSL_fail($e);
	}
}

function BSSL_fail($e)
{
	global $context, $txt;
	$msg = $e->getMessage();
	$context['sub_template'] = 'bssl_message';
	$context['bssl_message'] = isset($txt[$msg]) ? $txt[$msg] : $txt['bssl_err_generic'];
	$context['bssl_message_error'] = true;
}

/** Return from a provider. */
function BSSL_callback($provider)
{
	global $context, $user_info, $txt;
	$state = isset($_GET['state']) ? (string) $_GET['state'] : '';
	$st = isset($_SESSION['bssl_oauth'][$state]) ? $_SESSION['bssl_oauth'][$state] : null;
	unset($_SESSION['bssl_oauth'][$state]);
	// Arrived through bssl-callback.php: the provider is the one this sign-in attempt started with.
	if ($provider === 'auto' && $st)
		$provider = (string) $st['provider'];
	if (!$st || $st['provider'] !== $provider || time() - (int) $st['time'] > 600 || !BSSL_provider_enabled($provider))
		throw new Exception('bssl_err_state');
	if (isset($_GET['error']) || empty($_GET['code']) || !is_string($_GET['code']))
	{
		$why = isset($_GET['error']) && is_string($_GET['error']) ? un_htmlspecialchars($_GET['error']) : 'no code';
		// Saying no is nobody's fault. Anything else is worth a line in the log.
		if (!in_array($why, array('access_denied', 'user_cancelled_login', 'user_cancelled_authorize', 'user_denied'), true))
			BSSL_provider_problem($provider, 'sign-in page', 0, null, $why . (isset($_GET['error_description']) && is_string($_GET['error_description']) ? ': ' . un_htmlspecialchars($_GET['error_description']) : ''));
		else
			$why = '';
		if ($st['mode'] === 'test')
			BSSL_test_done($provider, null);
		throw new Exception($why === '' ? 'bssl_err_cancelled' : 'bssl_err_token');
	}
	if ($st['mode'] === 'test')
	{
		if ($user_info['is_guest'] || (int) $user_info['id'] !== (int) $st['member'] || !allowedTo('admin_forum'))
			throw new Exception('bssl_err_state');
		try
		{
			$identity = BSSL_fetch_identity($provider, $_GET['code'], $st);
		}
		catch (Exception $e)
		{
			$identity = null;
		}
		BSSL_test_done($provider, $identity);
	}
	$identity = BSSL_fetch_identity($provider, $_GET['code'], $st);

	if ($st['mode'] === 'link')
	{
		if ($user_info['is_guest'] || (int) $user_info['id'] !== (int) $st['member'])
			throw new Exception('bssl_err_state');
		BSSL_link((int) $user_info['id'], $identity);
		redirectexit('action=profile;area=bssl_methods;linked=' . $provider);
	}

	$member = BSSL_linked_member($provider, $identity['uid']);
	if ($member)
		return BSSL_login_member($member, 'social:' . $provider);

	// Not linked yet: offer "sign in to link" and, if allowed, "create an account".
	$_SESSION['bssl_pending'] = $identity + array('time' => time());
	redirectexit('action=sociallogin;sa=pending');
}

function BSSL_pending()
{
	$p = isset($_SESSION['bssl_pending']) ? $_SESSION['bssl_pending'] : null;
	if (!$p || time() - (int) $p['time'] > 900)
	{
		unset($_SESSION['bssl_pending']);
		return null;
	}
	return $p;
}

/** True when a new account must use the email the provider confirmed (admin setting, on by default). */
function BSSL_email_locked($p)
{
	global $modSettings;
	if (isset($modSettings['bssl_lock_email']) && empty($modSettings['bssl_lock_email']))
		return false;
	return !empty($p['verified']) && $p['email'] !== '';
}

function BSSL_signup_open()
{
	global $modSettings;
	return !empty($modSettings['bssl_signup']) && (!isset($modSettings['registration_method']) || (int) $modSettings['registration_method'] !== 3);
}

function BSSL_show_pending()
{
	global $context, $scripturl, $user_info;
	$p = BSSL_pending();
	if (!$p)
		throw new Exception('bssl_err_state');
	if (!$user_info['is_guest'])
		redirectexit('action=sociallogin;sa=confirm');
	// After a normal password sign-in, SMF returns here to confirm the link.
	$_SESSION['login_url'] = $scripturl . '?action=sociallogin;sa=confirm';
	$context['sub_template'] = 'bssl_pending';
	$context['bssl_pending'] = $p;
	// They have shown that this address is theirs, so it's safe to say that it's already in use here.
	$context['bssl_email_used'] = $p['verified'] && $p['email'] !== '' && BSSL_email_used($p['email']);
	$context['bssl_signup_open'] = BSSL_signup_open() && !($context['bssl_email_used'] && BSSL_email_locked($p));
}

/** Signed-in member confirms linking the identity they just used. */
function BSSL_confirm_pending()
{
	global $context, $user_info;
	is_not_guest();
	if (isset($_SESSION['login_url']) && strpos((string) $_SESSION['login_url'], 'action=sociallogin') !== false)
		unset($_SESSION['login_url']);
	$p = BSSL_pending();
	// Nothing waiting to be linked (already done, or it expired): just show their sign-in methods.
	if (!$p)
		redirectexit('action=profile;area=bssl_methods');
	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		unset($_SESSION['bssl_pending']);
		if (!empty($_POST['link']))
		{
			BSSL_link((int) $user_info['id'], $p);
			redirectexit('action=profile;area=bssl_methods;linked=' . $p['provider']);
		}
		redirectexit('action=profile;area=bssl_methods');
	}
	$context['sub_template'] = 'bssl_confirm';
	$context['bssl_pending'] = $p;
}

/** New account from a social identity, through SMF's own registerMember(). */
function BSSL_signup()
{
	global $context, $txt, $modSettings, $sourcedir, $smcFunc, $user_info;
	if (!$user_info['is_guest'])
		redirectexit();
	$p = BSSL_pending();
	if (!$p)
		throw new Exception('bssl_err_state');
	if (!BSSL_signup_open())
		throw new Exception('bssl_err_signup_closed');

	$context['sub_template'] = 'bssl_signup';
	$context['bssl_pending'] = $p;
	$context['bssl_errors'] = array();
	$context['bssl_coppa'] = !empty($modSettings['coppaAge']) ? (int) $modSettings['coppaAge'] : 0;
	$context['bssl_policy'] = !empty($modSettings['requirePolicyAgreement']);
	$context['bssl_agreement'] = !empty($modSettings['requireAgreement']);
	require_once($sourcedir . '/Subs-Members.php');
	$context['bssl_form'] = array('username' => $_SERVER['REQUEST_METHOD'] === 'POST' ? '' : BSSL_suggest_name($p['name']), 'email' => $p['email']);
	BSSL_signup_fields();
	$context['bssl_email_locked'] = BSSL_email_locked($p);

	if ($_SERVER['REQUEST_METHOD'] !== 'POST')
		return;
	checkSession('post');
	$username = trim(isset($_POST['username']) ? (string) $_POST['username'] : '');
	// A confirmed provider email can't be swapped for another address: whatever the form sends is ignored.
	if ($context['bssl_email_locked'])
		$email = $p['email'];
	else
		$email = trim(isset($_POST['email']) ? (string) $_POST['email'] : '');
	$context['bssl_form'] = array('username' => $username, 'email' => $email);
	if ($context['bssl_agreement'] && empty($_POST['agree']))
		$context['bssl_errors'][] = $txt['bssl_err_agree'];
	if (!empty($modSettings['requirePolicyAgreement']) && empty($_POST['policy']))
		$context['bssl_errors'][] = $txt['bssl_err_policy'];
	if ($context['bssl_coppa'] && empty($_POST['age']))
		$context['bssl_errors'][] = sprintf($txt['bssl_err_age'], $context['bssl_coppa']);
	foreach (BSSL_signup_field_errors() as $err)
		$context['bssl_errors'][] = $err;
	if (BSSL_linked_member($p['provider'], $p['uid']))
		$context['bssl_errors'][] = $txt['bssl_err_linked_other'];
	if ($context['bssl_errors'])
		return;

	// Provider-verified email, unchanged, can skip email activation. Admin approval still applies.
	$verified = $p['verified'] && strcasecmp($email, $p['email']) === 0;
	$method = isset($modSettings['registration_method']) ? (int) $modSettings['registration_method'] : 0;
	$require = 'nothing';
	if ($method === 2 || !empty($modSettings['bssl_signup_approval']))
		$require = 'approval';
	elseif ($method === 1 && !$verified)
		$require = 'activation';

	loadLanguage('Errors+Login');
	$password = BSWA_b64u_encode(random_bytes(24));
	$regOptions = array(
		'interface' => 'guest',
		'username' => $username,
		'email' => $email,
		'password' => $password,
		'password_check' => $password,
		'check_reserved_name' => true,
		'check_password_strength' => false,
		'check_email_ban' => true,
		'send_welcome_email' => !empty($modSettings['send_welcomeEmail']),
		'require' => $require,
		'extra_register_vars' => array(),
		'theme_vars' => array(),
	);
	// Record when the agreement and privacy policy were accepted, exactly as SMF's own form does.
	if (!empty($modSettings['requireAgreement']))
		$regOptions['theme_vars']['agreement_accepted'] = time();
	if (!empty($modSettings['requirePolicyAgreement']))
		$regOptions['theme_vars']['policy_accepted'] = time();
	$id = registerMember($regOptions, true);
	if (!is_numeric($id) || (int) $id < 1)
	{
		foreach ((array) $id as $err)
		{
			if (is_array($err))
				$err = isset($err[1]) && isset($txt[$err[1]]) ? $txt[$err[1]] : (isset($err[1]) ? (string) $err[1] : '');
			elseif (isset($txt[$err]))
				$err = $txt[$err];
			if ($err !== '')
				$context['bssl_errors'][] = $err;
		}
		if (!$context['bssl_errors'])
			$context['bssl_errors'][] = $txt['bssl_err_generic'];
		return;
	}
	$id = (int) $id;
	spamProtection('register');
	if (!empty($_POST['customfield']) && is_array($_POST['customfield']))
	{
		require_once($sourcedir . '/Profile.php');
		require_once($sourcedir . '/Profile-Modify.php');
		makeCustomFieldChanges($id, 'register');
	}
	BSSL_link($id, $p, false);
	$smcFunc['db_insert']('replace', '{db_prefix}bssl_social_members', array('id_member' => 'int', 'provider' => 'string-20', 'created_at' => 'int'), array($id, $p['provider'], time()), array('id_member'));
	BSSL_log($id, 'signup', $p['provider']);
	BSSL_tell('signin.signed_up', $id, array('provider' => $p['provider']));
	unset($_SESSION['bssl_pending']);
	if ($require === 'nothing')
		return BSSL_login_member($id, 'social:' . $p['provider']);
	$context['sub_template'] = 'bssl_message';
	$context['bssl_message'] = $require === 'approval' ? $txt['bssl_signup_approval'] : $txt['bssl_signup_activation'];
	$context['bssl_message_error'] = false;
}

/* ------------------------------------------------------------------------
 * Passkeys: ?action=passkey
 * --------------------------------------------------------------------- */

/** The site's passkey origin and relying-party ID (host of the forum address, or the admin's override). */
function BSSL_rp()
{
	global $boardurl, $modSettings;
	$p = parse_url($boardurl);
	$origins = array(strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . (int) $p['port'] : ''));
	// Other addresses of the same forum, from SMF's own setting (www and no www, say).
	foreach (array_filter(array_map('trim', explode(',', isset($modSettings['forum_alias_urls']) ? $modSettings['forum_alias_urls'] : ''))) as $alias)
	{
		$a = parse_url(strpos($alias, '://') === false ? 'https://' . $alias : $alias);
		if (!empty($a['host']) && !empty($a['scheme']))
			$origins[] = strtolower($a['scheme']) . '://' . strtolower($a['host']) . (isset($a['port']) ? ':' . (int) $a['port'] : '');
	}
	$rp = !empty($modSettings['bssl_rp_id']) ? strtolower($modSettings['bssl_rp_id']) : strtolower($p['host']);
	return array(array_values(array_unique($origins)), $rp);
}

function BSSL_json($data, $code = 200)
{
	global $context;
	$context['template_layers'] = array();
	while (ob_get_level() > 0)
		@ob_end_clean();
	if (!headers_sent())
	{
		http_response_code($code);
		header('Content-Type: application/json; charset=UTF-8');
		header('Cache-Control: no-store');
	}
	echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	if (function_exists('obExit'))
		obExit(false, false);
	exit;
}

function BSSL_user_handle($member, $create = true)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT user_handle FROM {db_prefix}bssl_handles WHERE id_member = {int:m}', array('m' => (int) $member));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if ($row)
		return $row['user_handle'];
	if (!$create)
		return '';
	$h = BSWA_b64u_encode(random_bytes(32));
	$smcFunc['db_insert']('ignore', '{db_prefix}bssl_handles', array('id_member' => 'int', 'user_handle' => 'string-64'), array((int) $member, $h), array('id_member'));
	return BSSL_user_handle($member, false);
}

function BSSL_passkey()
{
	global $context, $txt, $user_info, $modSettings, $smcFunc, $mbname, $scripturl;
	loadLanguage('BSSignIn');
	if (empty($modSettings['bssl_enabled']) || empty($modSettings['bssl_passkeys']))
		fatal_lang_error('bssl_err_off', false);
	list($origins, $rp) = BSSL_rp();
	$sa = isset($_REQUEST['sa']) ? (string) $_REQUEST['sa'] : '';

	// Sign-in: options (discoverable credentials, so no username needed).
	if ($sa === 'login_options')
	{
		$challenge = random_bytes(32);
		// The username box and the button each ask for one, as does every open tab.
		$open = isset($_SESSION['bssl_wa_login']) && is_array($_SESSION['bssl_wa_login']) ? array_filter($_SESSION['bssl_wa_login'], 'is_int') : array();
		$_SESSION['bssl_wa_login'] = array_slice($open, -5, 5, true) + array('c' . BSWA_b64u_encode($challenge) => time());
		return BSSL_json(array('challenge' => BSWA_b64u_encode($challenge), 'rpId' => $rp, 'timeout' => 120000, 'userVerification' => 'required', 'allowCredentials' => array()));
	}

	// Sign-in: a normal form post, so SMF's login redirect and cookies work as usual.
	if ($sa === 'login')
	{
		loadTemplate('BSSignIn');
		try
		{
			// Which of our challenges is this the answer to? Each works once.
			$answered = BSWA_challenge_of(isset($_POST['clientDataJSON']) ? $_POST['clientDataJSON'] : '');
			$when = isset($_SESSION['bssl_wa_login']['c' . $answered]) ? (int) $_SESSION['bssl_wa_login']['c' . $answered] : 0;
			unset($_SESSION['bssl_wa_login']['c' . $answered]);
			if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$when || time() - $when > 600)
				throw new Exception('bssl_err_passkey_expired');
			$cred = isset($_POST['id']) && is_string($_POST['id']) ? $_POST['id'] : '';
			if (!preg_match('/^[A-Za-z0-9_-]{16,1400}$/', $cred))
				throw new Exception('bssl_err_passkey');
			$r = $smcFunc['db_query']('', '
				SELECT p.*, h.user_handle
				FROM {db_prefix}bssl_passkeys AS p
					LEFT JOIN {db_prefix}bssl_handles AS h ON (h.id_member = p.id_member)
				WHERE p.credential_id = {string:c}
				LIMIT 1',
				array('c' => $cred));
			$pk = $smcFunc['db_fetch_assoc']($r);
			$smcFunc['db_free_result']($r);
			if (!$pk)
				throw new Exception('bssl_err_passkey_unknown');
			if (!empty($_POST['userHandle']) && is_string($_POST['userHandle']) && !hash_equals((string) $pk['user_handle'], (string) $_POST['userHandle']))
				throw new Exception('bssl_err_passkey');
			try
			{
				$count = BSWA_verify_assertion($_POST, BSWA_b64u_decode($answered), $origins, $rp, $pk);
			}
			catch (BSWA_Error $e)
			{
				BSSL_log($pk['id_member'], 'passkey_fail', $e->getMessage());
				throw new Exception('bssl_err_passkey');
			}
			$smcFunc['db_query']('', 'UPDATE {db_prefix}bssl_passkeys SET sign_count = {int:c}, last_used = {int:now} WHERE id_passkey = {int:id}',
				array('c' => $count, 'now' => time(), 'id' => (int) $pk['id_passkey']));
			return BSSL_login_member((int) $pk['id_member'], 'passkey:' . $pk['name']);
		}
		catch (Exception $e)
		{
			$context['page_title'] = $txt['bssl_signin_title'];
			return BSSL_fail($e);
		}
	}

	// Adding a passkey (signed-in members, own account). JSON with session check in the URL.
	if ($sa === 'register_options' || $sa === 'register')
	{
		if ($user_info['is_guest'])
			return BSSL_json(array('error' => $txt['bssl_err_guest']), 403);
		if (checkSession('get', '', false) !== '')
			return BSSL_json(array('error' => $txt['bssl_err_session']), 403);
		$r = $smcFunc['db_query']('', 'SELECT credential_id FROM {db_prefix}bssl_passkeys WHERE id_member = {int:m}', array('m' => (int) $user_info['id']));
		$existing = array();
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$existing[] = $row['credential_id'];
		$smcFunc['db_free_result']($r);
		if (count($existing) >= max(1, (int) (isset($modSettings['bssl_max_passkeys']) ? $modSettings['bssl_max_passkeys'] : 10)))
			return BSSL_json(array('error' => $txt['bssl_err_passkey_max']), 422);

		if ($sa === 'register_options')
		{
			$challenge = random_bytes(32);
			$_SESSION['bssl_wa_reg'] = array('c' => BSWA_b64u_encode($challenge), 't' => time(), 'm' => (int) $user_info['id']);
			$exclude = array();
			foreach ($existing as $c)
				$exclude[] = array('type' => 'public-key', 'id' => $c);
			return BSSL_json(array(
				'challenge' => BSWA_b64u_encode($challenge),
				'rp' => array('id' => $rp, 'name' => un_htmlspecialchars($mbname)),
				'user' => array('id' => BSSL_user_handle($user_info['id']), 'name' => un_htmlspecialchars($user_info['username']), 'displayName' => un_htmlspecialchars($user_info['name'])),
				'pubKeyCredParams' => array(array('type' => 'public-key', 'alg' => -7), array('type' => 'public-key', 'alg' => -257)),
				'authenticatorSelection' => array('residentKey' => 'required', 'requireResidentKey' => true, 'userVerification' => 'required'),
				'attestation' => 'none',
				'timeout' => 120000,
				'excludeCredentials' => $exclude,
			));
		}

		$st = isset($_SESSION['bssl_wa_reg']) ? $_SESSION['bssl_wa_reg'] : null;
		unset($_SESSION['bssl_wa_reg']);
		$in = json_decode(file_get_contents('php://input', false, null, 0, 65536), true);
		if (!$st || (int) $st['m'] !== (int) $user_info['id'] || time() - (int) $st['t'] > 300 || !is_array($in))
			return BSSL_json(array('error' => $txt['bssl_err_passkey_expired']), 422);
		try
		{
			$cred = BSWA_verify_registration($in, BSWA_b64u_decode($st['c']), $origins, $rp);
		}
		catch (BSWA_Error $e)
		{
			return BSSL_json(array('error' => $txt['bssl_err_passkey_add'] . ' (' . $e->getMessage() . ')'), 422);
		}
		if (strlen($cred['credential_id']) > 255)
			return BSSL_json(array('error' => $txt['bssl_err_passkey_add']), 422);
		// The same passkey can't be registered twice (the database would refuse it with an SMF error page).
		$r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}bssl_passkeys WHERE credential_id = {string:c} LIMIT 1', array('c' => $cred['credential_id']));
		$dupe = $smcFunc['db_num_rows']($r);
		$smcFunc['db_free_result']($r);
		if ($dupe)
			return BSSL_json(array('error' => $txt['bssl_err_passkey_dupe']), 422);
		$name = BSSL_clean_label(isset($in['name']) ? $in['name'] : '', 60);
		$known = BSWA_authenticator_name($cred['aaguid']);
		if ($name === '')
			$name = $known !== '' ? $known : $txt['bssl_passkey_default_name'];
		$transports = array_intersect(isset($in['transports']) && is_array($in['transports']) ? array_filter($in['transports'], 'is_string') : array(), array('usb', 'nfc', 'ble', 'internal', 'hybrid', 'smart-card'));
		try
		{
			$smcFunc['db_insert']('', '{db_prefix}bssl_passkeys',
				array('id_member' => 'int', 'credential_id' => 'string-255', 'public_key' => 'string', 'alg' => 'int', 'sign_count' => 'int', 'transports' => 'string-100', 'name' => 'string-60', 'aaguid' => 'string-36', 'created_at' => 'int', 'last_used' => 'int'),
				array((int) $user_info['id'], $cred['credential_id'], $cred['public_key'], $cred['alg'], $cred['sign_count'], implode(',', $transports), $name, $cred['aaguid'], time(), 0),
				array('id_passkey'));
		}
		catch (Throwable $e)
		{
			return BSSL_json(array('error' => $txt['bssl_err_passkey_add']), 422);
		}
		BSSL_log($user_info['id'], 'passkey_add', $name);
		BSSL_notify($user_info['id'], 'passkey', array(BSSL_label($name)));
		BSSL_tell('signin.passkey_added', $user_info['id'], array());
		return BSSL_json(array('ok' => true));
	}
	redirectexit('action=sociallogin');
}

/** Daily: old log entries, and fediverse servers registered over 30 days ago that nobody has linked an account from. */
function BSSL_tidy()
{
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_log WHERE logged_at < {int:cutoff}', array('cutoff' => time() - 90 * 86400));
	$r = $smcFunc['db_query']('', 'SELECT domain FROM {db_prefix}bssl_instances WHERE created_at < {int:cutoff}', array('cutoff' => time() - 30 * 86400));
	$old = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$old[$row['domain']] = true;
	$smcFunc['db_free_result']($r);
	if (!$old)
		return;
	$r = $smcFunc['db_query']('', 'SELECT provider_uid FROM {db_prefix}bssl_links WHERE provider = {string:p}', array('p' => 'mastodon'));
	while ($row = $smcFunc['db_fetch_assoc']($r))
		unset($old[substr(strrchr($row['provider_uid'], '@'), 1)]);
	$smcFunc['db_free_result']($r);
	foreach (array_chunk(array_keys($old), 100) as $some)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_instances WHERE domain IN ({array_string:d})', array('d' => $some));
}
