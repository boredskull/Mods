<?php
/**
 * BoredSkull Sign-in & Passkeys 1.0.1
 * ISC licence. SMF 2.1.x, PHP 7.0+ (cURL and OpenSSL).
 *
 * Social sign-in (Google, Microsoft, Discord, GitHub, Facebook, X, Mastodon and
 * other fediverse servers), linking social accounts to existing forum accounts,
 * optional sign-up through a social account, and passwordless passkeys.
 *
 * Sign-ins finish through SMF's own DoLogin(), so bans, maintenance mode,
 * two-factor authentication and the "remember me" cookie all work as normal.
 * Accounts are never linked automatically by matching email addresses.
 */
if (!defined('SMF')) die('No direct access');

define('BSSL_VERSION', '1.0.2');
require_once(__DIR__ . '/BSWebAuthn.php');

/* ------------------------------------------------------------------------
 * Providers
 * --------------------------------------------------------------------- */

function BSSL_providers()
{
	return array(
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
		'mastodon' => array(
			'name' => 'Mastodon',
			'dynamic' => true,
			'scope' => 'read:accounts',
			'pkce' => false,
		),
	);
}

function BSSL_provider_enabled($p)
{
	global $modSettings;
	$all = BSSL_providers();
	if (empty($modSettings['bssl_enabled']) || !isset($all[$p]) || empty($modSettings['bssl_' . $p . '_enabled']))
		return false;
	return !empty($all[$p]['dynamic']) || (!empty($modSettings['bssl_' . $p . '_id']) && !empty($modSettings['bssl_' . $p . '_secret']));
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

/** Brand icons (Simple Icons, CC0; Microsoft's four squares drawn here) as inline SVG. */
function BSSL_icon($id)
{
	static $svg = array(
		'google' => '<path fill="#4285F4" d="M12.48 10.92v3.28h7.84c-.24 1.84-.853 3.187-1.787 4.133-1.147 1.147-2.933 2.4-6.053 2.4-4.827 0-8.6-3.893-8.6-8.72s3.773-8.72 8.6-8.72c2.6 0 4.507 1.027 5.907 2.347l2.307-2.307C18.747 1.44 16.133 0 12.48 0 5.867 0 .307 5.387.307 12s5.56 12 12.173 12c3.573 0 6.267-1.173 8.373-3.36 2.16-2.16 2.84-5.213 2.84-7.667 0-.76-.053-1.467-.173-2.053H12.48z"/>',
		'discord' => '<path fill="#5865F2" d="M20.317 4.3698a19.7913 19.7913 0 00-4.8851-1.5152.0741.0741 0 00-.0785.0371c-.211.3753-.4447.8648-.6083 1.2495-1.8447-.2762-3.68-.2762-5.4868 0-.1636-.3933-.4058-.8742-.6177-1.2495a.077.077 0 00-.0785-.037 19.7363 19.7363 0 00-4.8852 1.515.0699.0699 0 00-.0321.0277C.5334 9.0458-.319 13.5799.0992 18.0578a.0824.0824 0 00.0312.0561c2.0528 1.5076 4.0413 2.4228 5.9929 3.0294a.0777.0777 0 00.0842-.0276c.4616-.6304.8731-1.2952 1.226-1.9942a.076.076 0 00-.0416-.1057c-.6528-.2476-1.2743-.5495-1.8722-.8923a.077.077 0 01-.0076-.1277c.1258-.0943.2517-.1923.3718-.2914a.0743.0743 0 01.0776-.0105c3.9278 1.7933 8.18 1.7933 12.0614 0a.0739.0739 0 01.0785.0095c.1202.099.246.1981.3728.2924a.077.077 0 01-.0066.1276 12.2986 12.2986 0 01-1.873.8914.0766.0766 0 00-.0407.1067c.3604.698.7719 1.3628 1.225 1.9932a.076.076 0 00.0842.0286c1.961-.6067 3.9495-1.5219 6.0023-3.0294a.077.077 0 00.0313-.0552c.5004-5.177-.8382-9.6739-3.5485-13.6604a.061.061 0 00-.0312-.0286zM8.02 15.3312c-1.1825 0-2.1569-1.0857-2.1569-2.419 0-1.3332.9555-2.4189 2.157-2.4189 1.2108 0 2.1757 1.0952 2.1568 2.419 0 1.3332-.9555 2.4189-2.1569 2.4189zm7.9748 0c-1.1825 0-2.1569-1.0857-2.1569-2.419 0-1.3332.9554-2.4189 2.1569-2.4189 1.2108 0 2.1757 1.0952 2.1568 2.419 0 1.3332-.946 2.4189-2.1568 2.4189Z"/>',
		'github' => '<path fill="currentColor" d="M12 .297c-6.63 0-12 5.373-12 12 0 5.303 3.438 9.8 8.205 11.385.6.113.82-.258.82-.577 0-.285-.01-1.04-.015-2.04-3.338.724-4.042-1.61-4.042-1.61C4.422 18.07 3.633 17.7 3.633 17.7c-1.087-.744.084-.729.084-.729 1.205.084 1.838 1.236 1.838 1.236 1.07 1.835 2.809 1.305 3.495.998.108-.776.417-1.305.76-1.605-2.665-.3-5.466-1.332-5.466-5.93 0-1.31.465-2.38 1.235-3.22-.135-.303-.54-1.523.105-3.176 0 0 1.005-.322 3.3 1.23.96-.267 1.98-.399 3-.405 1.02.006 2.04.138 3 .405 2.28-1.552 3.285-1.23 3.285-1.23.645 1.653.24 2.873.12 3.176.765.84 1.23 1.91 1.23 3.22 0 4.61-2.805 5.625-5.475 5.92.42.36.81 1.096.81 2.22 0 1.606-.015 2.896-.015 3.286 0 .315.21.69.825.57C20.565 22.092 24 17.592 24 12.297c0-6.627-5.373-12-12-12"/>',
		'facebook' => '<path fill="#0866FF" d="M9.101 23.691v-7.98H6.627v-3.667h2.474v-1.58c0-4.085 1.848-5.978 5.858-5.978.401 0 .955.042 1.468.103a8.68 8.68 0 0 1 1.141.195v3.325a8.623 8.623 0 0 0-.653-.036 26.805 26.805 0 0 0-.733-.009c-.707 0-1.259.096-1.675.309a1.686 1.686 0 0 0-.679.622c-.258.42-.374.995-.374 1.752v1.297h3.919l-.386 2.103-.287 1.564h-3.246v8.245C19.396 23.238 24 18.179 24 12.044c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.628 3.874 10.35 9.101 11.647Z"/>',
		'x' => '<path fill="currentColor" d="M18.901 1.153h3.68l-8.04 9.19L24 22.846h-7.406l-5.8-7.584-6.638 7.584H.474l8.6-9.83L0 1.154h7.594l5.243 6.932ZM17.61 20.644h2.039L6.486 3.24H4.298Z"/>',
		'mastodon' => '<path fill="#6364FF" d="M23.268 5.313c-.35-2.578-2.617-4.61-5.304-5.004C17.51.242 15.792 0 11.813 0h-.03c-3.98 0-4.835.242-5.288.309C3.882.692 1.496 2.518.917 5.127.64 6.412.61 7.837.661 9.143c.074 1.874.088 3.745.26 5.611.118 1.24.325 2.47.62 3.68.55 2.237 2.777 4.098 4.96 4.857 2.336.792 4.849.923 7.256.38.265-.061.527-.132.786-.213.585-.184 1.27-.39 1.774-.753a.057.057 0 0 0 .023-.043v-1.809a.052.052 0 0 0-.02-.041.053.053 0 0 0-.046-.01 20.282 20.282 0 0 1-4.709.545c-2.73 0-3.463-1.284-3.674-1.818a5.593 5.593 0 0 1-.319-1.433.053.053 0 0 1 .066-.054c1.517.363 3.072.546 4.632.546.376 0 .75 0 1.125-.01 1.57-.044 3.224-.124 4.768-.422.038-.008.077-.015.11-.024 2.435-.464 4.753-1.92 4.989-5.604.008-.145.03-1.52.03-1.67.002-.512.167-3.63-.024-5.545zm-3.748 9.195h-2.561V8.29c0-1.309-.55-1.976-1.67-1.976-1.23 0-1.846.79-1.846 2.35v3.403h-2.546V8.663c0-1.56-.617-2.35-1.848-2.35-1.112 0-1.668.668-1.67 1.977v6.218H4.822V8.102c0-1.31.337-2.35 1.011-3.12.696-.77 1.608-1.164 2.74-1.164 1.311 0 2.302.5 2.962 1.498l.638 1.06.638-1.06c.66-.999 1.65-1.498 2.96-1.498 1.13 0 2.043.395 2.74 1.164.675.77 1.012 1.81 1.012 3.12z"/>',
		'tiktok' => '<path fill="currentColor" d="M12.525.02c1.31-.02 2.61-.01 3.91-.02.08 1.53.63 3.09 1.75 4.17 1.12 1.11 2.7 1.62 4.24 1.79v4.03c-1.44-.05-2.89-.35-4.2-.97-.57-.26-1.1-.59-1.62-.93-.01 2.92.01 5.84-.02 8.75-.08 1.4-.54 2.79-1.35 3.94-1.31 1.92-3.58 3.17-5.91 3.21-1.43.08-2.86-.31-4.08-1.03-2.02-1.19-3.44-3.37-3.65-5.71-.02-.5-.03-1-.01-1.49.18-1.9 1.12-3.72 2.58-4.96 1.66-1.44 3.98-2.13 6.15-1.72.02 1.48-.04 2.96-.04 4.44-.99-.32-2.15-.23-3.02.37-.63.41-1.11 1.04-1.36 1.75-.21.51-.15 1.07-.14 1.61.24 1.64 1.82 3.02 3.5 2.87 1.12-.01 2.19-.66 2.77-1.61.19-.33.4-.67.41-1.06.1-1.79.06-3.57.07-5.36.01-4.03-.01-8.05.02-12.07z"/>',
		'passkey' => '<g fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="7.5" cy="15.5" r="4.5"/><path d="m10.7 12.3 9.8-9.8M16 7l3 3"/></g>',
		'microsoft' => '<path fill="#F25022" d="M1 1h10v10H1z"/><path fill="#7FBA00" d="M13 1h10v10H13z"/><path fill="#00A4EF" d="M1 13h10v10H1z"/><path fill="#FFB900" d="M13 13h10v10H13z"/>',
	);
	if (!isset($svg[$id]))
		return '';
	return '<svg class="bssl_icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false">' . $svg[$id] . '</svg>';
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
 * (used for fediverse servers named by visitors). Returns array(code, decoded json|null).
 */
function BSSL_http($method, $url, $fields = null, $headers = array(), $pin_host = false)
{
	if (!function_exists('curl_init'))
		throw new Exception('bssl_err_curl');
	$p = parse_url($url);
	if (!$p || strtolower($p['scheme']) !== 'https' || empty($p['host']))
		throw new Exception('bssl_err_provider');
	$ch = curl_init($url);
	$opts = array(
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_CONNECTTIMEOUT => 5,
		CURLOPT_TIMEOUT => 10,
		CURLOPT_HTTPHEADER => array_merge(array('Accept: application/json', 'User-Agent: BoredSkull-SignIn/' . BSSL_VERSION), $headers),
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
	if (defined('CURLOPT_PROTOCOLS'))
		$opts[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
	curl_setopt_array($ch, $opts);
	$body = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	curl_close($ch);
	$json = is_string($body) && strlen($body) < 262144 ? json_decode($body, true) : null;
	return array($code, is_array($json) ? $json : null);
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

/** Registers this forum as an app on a fediverse server (once) and returns array(client_id, client_secret). */
function BSSL_instance_app($domain)
{
	global $smcFunc, $mbname, $boardurl;
	$r = $smcFunc['db_query']('', 'SELECT client_id, client_secret FROM {db_prefix}bssl_instances WHERE domain = {string:d}', array('d' => $domain));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if ($row)
		return array($row['client_id'], $row['client_secret']);
	// Registering with a new server makes this forum send a request to an address a visitor typed in,
	// so each IP address may only introduce a few new servers an hour.
	$r = $smcFunc['db_query']('', '
		SELECT COUNT(*) AS c
		FROM {db_prefix}bssl_log
		WHERE event = {string:ev}
			AND ip = {string:ip}
			AND logged_at > {int:since}',
		array('ev' => 'instance_add', 'ip' => isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '', 'since' => time() - 3600));
	$recent = (int) $smcFunc['db_fetch_assoc']($r)['c'];
	$smcFunc['db_free_result']($r);
	if ($recent >= 5)
		throw new Exception('bssl_err_instance_flood');
	list($code, $json) = BSSL_http('POST', 'https://' . $domain . '/api/v1/apps', array(
		'client_name' => un_htmlspecialchars($mbname),
		'redirect_uris' => BSSL_callback_url('mastodon'),
		'scopes' => 'read:accounts',
		'website' => $boardurl,
	), array(), true);
	if ($code !== 200 || empty($json['client_id']) || empty($json['client_secret']))
		throw new Exception('bssl_err_instance');
	$smcFunc['db_insert']('replace', '{db_prefix}bssl_instances',
		array('domain' => 'string-190', 'client_id' => 'string-255', 'client_secret' => 'string-255', 'created_at' => 'int'),
		array($domain, substr((string) $json['client_id'], 0, 255), substr((string) $json['client_secret'], 0, 255), time()),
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
			array((int) $member, $event, substr((string) $detail, 0, 255), isset($_SERVER['REMOTE_ADDR']) ? substr((string) $_SERVER['REMOTE_ADDR'], 0, 45) : '', time()),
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
		'member' => $mode === 'link' ? (int) $user_info['id'] : 0,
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
		list($status, $tok) = BSSL_http('GET', $cfg['token'] . '?' . http_build_query($fields, '', '&'), null, array(), $pin);
	else
		list($status, $tok) = BSSL_http('POST', $cfg['token'], $fields, $headers, $pin);
	if ($status !== 200 || empty($tok['access_token']))
		throw new Exception('bssl_err_token');
	$auth = array('Authorization: Bearer ' . $tok['access_token']);

	list($status, $u) = BSSL_http('GET', $cfg['userinfo'], null, $auth, $pin);
	if ($status !== 200 || !is_array($u))
		throw new Exception('bssl_err_profile');

	$id = array('uid' => '', 'name' => '', 'email' => '', 'verified' => false);
	switch ($provider)
	{
		case 'google':
		case 'microsoft':
			$id['uid'] = isset($u['sub']) ? (string) $u['sub'] : '';
			$id['name'] = isset($u['name']) ? (string) $u['name'] : '';
			$id['email'] = isset($u['email']) ? (string) $u['email'] : '';
			$id['verified'] = $provider === 'google' && !empty($u['email_verified']);
			break;
		case 'discord':
			$id['uid'] = isset($u['id']) ? (string) $u['id'] : '';
			$id['name'] = !empty($u['global_name']) ? (string) $u['global_name'] : (isset($u['username']) ? (string) $u['username'] : '');
			$id['email'] = isset($u['email']) ? (string) $u['email'] : '';
			$id['verified'] = !empty($u['verified']);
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
		case 'mastodon':
			$id['uid'] = isset($u['id']) ? $u['id'] . '@' . $st['instance'] : '';
			$id['name'] = !empty($u['display_name']) ? (string) $u['display_name'] : (isset($u['username']) ? (string) $u['username'] : '');
			$id['handle'] = isset($u['acct']) ? '@' . $u['acct'] . '@' . $st['instance'] : '';
			break;
	}
	if ($id['uid'] === '' || strlen($id['uid']) > 190 || !preg_match('/^[\x21-\x7e]+$/', $id['uid']))
		throw new Exception('bssl_err_profile');
	$id['name'] = trim(preg_replace('/[\x00-\x1f\x7f]+/u', ' ', $id['name']));
	if (!filter_var($id['email'], FILTER_VALIDATE_EMAIL))
	{
		$id['email'] = '';
		$id['verified'] = false;
	}
	$id['provider'] = $provider;
	return $id;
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
	$label = !empty($identity['handle']) ? $identity['handle'] : $identity['name'];
	$smcFunc['db_insert']('', '{db_prefix}bssl_links',
		array('id_member' => 'int', 'provider' => 'string-20', 'provider_uid' => 'string-190', 'display_name' => 'string-100', 'linked_at' => 'int', 'last_login' => 'int'),
		array((int) $member, $identity['provider'], $identity['uid'], mb_substr($label, 0, 100), time(), 0),
		array('id_link'));
	BSSL_log($member, 'link', $identity['provider'] . ': ' . $label);
	if ($notify)
		BSSL_notify($member, sprintf($GLOBALS['txt']['bssl_mail_what_link'], BSSL_provider_name($identity['provider']), $label));
}

/**
 * Emails a member when a new way into their account is added (linked account or
 * passkey), so a takeover attempt doesn't go unnoticed. Admin setting, on by default.
 */
function BSSL_notify($member, $what)
{
	global $modSettings, $smcFunc, $sourcedir, $txt, $mbname, $scripturl;
	if (empty($modSettings['bssl_notify']))
		return;
	$r = $smcFunc['db_query']('', 'SELECT email_address, real_name FROM {db_prefix}members WHERE id_member = {int:m} LIMIT 1', array('m' => (int) $member));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row || $row['email_address'] === '')
		return;
	loadLanguage('BSSignIn');
	require_once($sourcedir . '/Subs-Post.php');
	$forum = un_htmlspecialchars($mbname);
	$body = sprintf($txt['bssl_mail_body'], un_htmlspecialchars($row['real_name']), $what, isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '', $scripturl . '?action=profile;area=bssl_methods', $forum);
	try
	{
		sendmail($row['email_address'], sprintf($txt['bssl_mail_subject'], $forum), $body, null, 'bssl_' . (int) $member . '_' . time(), false, 1);
	}
	catch (Throwable $e)
	{
	}
}

/**
 * Signs a member in through SMF's own login routine (sets the cookie, checks bans,
 * honours maintenance mode and two-factor authentication). Does not return.
 */
function BSSL_login_member($member, $method)
{
	global $smcFunc, $user_settings, $sourcedir, $modSettings;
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
	unset($_SESSION['bssl_pending']);
	// Don't send them back to the "link this account?" page from an earlier attempt.
	if (isset($_SESSION['login_url']) && strpos((string) $_SESSION['login_url'], 'action=sociallogin') !== false)
		unset($_SESSION['login_url']);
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
	loadTemplate('BSSignIn');
	require_once(__DIR__ . '/BSWebAuthn.php');
	$context['bssl_error'] = '';
	$context['page_title'] = $txt['bssl_signin_title'];
	$context['linktree'][] = array('url' => $scripturl . '?action=sociallogin', 'name' => $txt['bssl_signin_title']);
	if (empty($modSettings['bssl_enabled']))
		fatal_lang_error('bssl_err_off', false);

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
	if (isset($_GET['error']) || empty($_GET['code']))
		throw new Exception('bssl_err_cancelled');
	$identity = BSSL_fetch_identity($provider, (string) $_GET['code'], $st);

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
	$context['bssl_signup_open'] = BSSL_signup_open();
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
	$suggest = preg_replace('/[^\p{L}\p{N} ._-]+/u', '', $p['name']);
	$context['bssl_form'] = array('username' => mb_substr(trim($suggest), 0, 25), 'email' => $p['email']);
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
	if (empty($_POST['agree']))
		$context['bssl_errors'][] = $txt['bssl_err_agree'];
	if (!empty($modSettings['requirePolicyAgreement']) && empty($_POST['policy']))
		$context['bssl_errors'][] = $txt['bssl_err_policy'];
	if ($context['bssl_coppa'] && empty($_POST['age']))
		$context['bssl_errors'][] = sprintf($txt['bssl_err_age'], $context['bssl_coppa']);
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

	require_once($sourcedir . '/Subs-Members.php');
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
	BSSL_link($id, $p, false);
	$smcFunc['db_insert']('replace', '{db_prefix}bssl_social_members', array('id_member' => 'int', 'provider' => 'string-20', 'created_at' => 'int'), array($id, $p['provider'], time()), array('id_member'));
	BSSL_log($id, 'signup', $p['provider']);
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
	$origin = strtolower($p['scheme']) . '://' . strtolower($p['host']) . (isset($p['port']) ? ':' . (int) $p['port'] : '');
	$rp = !empty($modSettings['bssl_rp_id']) ? strtolower($modSettings['bssl_rp_id']) : strtolower($p['host']);
	return array($origin, $rp);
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
	require_once(__DIR__ . '/BSWebAuthn.php');
	if (empty($modSettings['bssl_enabled']) || empty($modSettings['bssl_passkeys']))
		fatal_lang_error('bssl_err_off', false);
	list($origin, $rp) = BSSL_rp();
	$sa = isset($_REQUEST['sa']) ? (string) $_REQUEST['sa'] : '';

	// Sign-in: options (discoverable credentials, so no username needed).
	if ($sa === 'login_options')
	{
		$challenge = random_bytes(32);
		$_SESSION['bssl_wa_login'] = array('c' => BSWA_b64u_encode($challenge), 't' => time());
		return BSSL_json(array('challenge' => BSWA_b64u_encode($challenge), 'rpId' => $rp, 'timeout' => 120000, 'userVerification' => 'required', 'allowCredentials' => array()));
	}

	// Sign-in: a normal form post, so SMF's login redirect and cookies work as usual.
	if ($sa === 'login')
	{
		loadTemplate('BSSignIn');
		try
		{
			$st = isset($_SESSION['bssl_wa_login']) ? $_SESSION['bssl_wa_login'] : null;
			unset($_SESSION['bssl_wa_login']);
			if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$st || time() - (int) $st['t'] > 600)
				throw new Exception('bssl_err_passkey_expired');
			$cred = isset($_POST['id']) ? (string) $_POST['id'] : '';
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
			if (!empty($_POST['userHandle']) && !hash_equals((string) $pk['user_handle'], (string) $_POST['userHandle']))
				throw new Exception('bssl_err_passkey');
			try
			{
				$count = BSWA_verify_assertion($_POST, BSWA_b64u_decode($st['c']), $origin, $rp, $pk);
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
			$cred = BSWA_verify_registration($in, BSWA_b64u_decode($st['c']), $origin, $rp);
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
		$name = trim(preg_replace('/[\x00-\x1f\x7f]+/u', '', isset($in['name']) ? (string) $in['name'] : ''));
		$known = BSWA_authenticator_name($cred['aaguid']);
		$name = $name === '' ? ($known !== '' ? $known : $txt['bssl_passkey_default_name']) : mb_substr($name, 0, 60);
		$transports = array_intersect(isset($in['transports']) && is_array($in['transports']) ? $in['transports'] : array(), array('usb', 'nfc', 'ble', 'internal', 'hybrid', 'smart-card'));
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
		BSSL_notify($user_info['id'], sprintf($txt['bssl_mail_what_passkey'], $name));
		return BSSL_json(array('ok' => true));
	}
	redirectexit('action=sociallogin');
}

/* ------------------------------------------------------------------------
 * SMF hooks
 * --------------------------------------------------------------------- */

function BSSL_actions(&$actions)
{
	$actions['sociallogin'] = array('BSSignIn.php', 'BSSL_main');
	$actions['passkey'] = array('BSSignIn.php', 'BSSL_passkey');
}

/** integrate_load_theme: adds the sign-in buttons script for guests, and the passkey script on profiles. */
function BSSL_load_theme()
{
	global $modSettings, $user_info, $scripturl, $txt, $context;
	if (empty($modSettings['bssl_enabled']))
		return;
	$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : '';
	// With guest access off, SMF only lets guests reach its own login and registration pages.
	// Signing in with a provider or a passkey is part of logging in, so open those two actions to guests
	// for this request only. Nothing else changes: every page behind them still checks permissions.
	if ($user_info['is_guest'] && empty($modSettings['allow_guestAccess']) && in_array($action, array('sociallogin', 'passkey'), true))
		$modSettings['allow_guestAccess'] = 1;
	if (!$user_info['is_guest'] && $action !== 'profile')
		return;
	loadLanguage('BSSignIn');
	$providers = array();
	foreach (BSSL_enabled_providers() as $id => $p)
		if ($id !== 'mastodon')
			$providers[] = array('id' => $id, 'name' => $p['name'], 'icon' => BSSL_icon($id), 'url' => $scripturl . '?action=sociallogin;sa=go;provider=' . $id);
	$cfg = array(
		'guest' => (bool) $user_info['is_guest'],
		'providers' => $providers,
		'fediverse' => BSSL_provider_enabled('mastodon'),
		'icons' => array('mastodon' => BSSL_icon('mastodon'), 'passkey' => BSSL_icon('passkey')),
		'passkeys' => !empty($modSettings['bssl_passkeys']),
		'autofill' => !empty($modSettings['bssl_passkeys']) && !empty($modSettings['bssl_autofill']),
		'signup' => BSSL_signup_open(),
		'urls' => array(
			'chooser' => $scripturl . '?action=sociallogin',
			'loginOptions' => $scripturl . '?action=passkey;sa=login_options',
			'login' => $scripturl . '?action=passkey;sa=login',
			'regOptions' => $scripturl . '?action=passkey;sa=register_options;' . $context['session_var'] . '=' . $context['session_id'],
			'register' => $scripturl . '?action=passkey;sa=register;' . $context['session_var'] . '=' . $context['session_id'],
		),
		'txt' => array(
			'or' => $txt['bssl_js_or'],
			'signupWith' => $txt['bssl_js_signup_with'],
			'continueWith' => $txt['bssl_js_continue_with'],
			'passkey' => $txt['bssl_js_passkey'],
			'fediverse' => $txt['bssl_js_fediverse'],
			'unsupported' => $txt['bssl_js_unsupported'],
			'cancelled' => $txt['bssl_js_cancelled'],
			'added' => $txt['bssl_js_added'],
			'failed' => $txt['bssl_js_failed'],
		),
	);
	if (!$cfg['providers'] && !$cfg['fediverse'] && !$cfg['passkeys'])
		return;
	loadCSSFile('bssignin.css', array('default_theme' => true, 'minimize' => false), 'bssl_css');
	loadJavaScriptFile('bssignin.js', array('default_theme' => true, 'defer' => true, 'minimize' => false), 'bssl_js');
	addInlineJavaScript('window.bsslConfig = ' . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . ';');
}

/** integrate_delete_members: tidy up when members are deleted. */
function BSSL_delete_members($users)
{
	global $smcFunc;
	$users = array_filter(array_map('intval', (array) $users));
	if (!$users)
		return;
	foreach (array('bssl_links', 'bssl_passkeys', 'bssl_handles', 'bssl_social_members') as $t)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_member IN ({array_int:u})', array('u' => $users));
}

/** integrate_reset_pass: once a social-only member sets a password, they can unlink freely. */
function BSSL_reset_pass($old_user, $user, $password = null)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT id_member FROM {db_prefix}members WHERE member_name = {string:u} LIMIT 1', array('u' => (string) $user));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if ($row)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_social_members WHERE id_member = {int:m}', array('m' => (int) $row['id_member']));
}

function BSSL_maintenance()
{
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_log WHERE logged_at < {int:cutoff}', array('cutoff' => time() - 90 * 86400));
	// Forget fediverse servers registered more than 30 days ago that nobody has linked an account from.
	$r = $smcFunc['db_query']('', 'SELECT domain FROM {db_prefix}bssl_instances WHERE created_at < {int:cutoff} LIMIT 500', array('cutoff' => time() - 30 * 86400));
	$old = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$old[] = $row['domain'];
	$smcFunc['db_free_result']($r);
	foreach ($old as $domain)
	{
		$r = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}bssl_links WHERE provider = {string:p} AND provider_uid LIKE {string:u} LIMIT 1', array('p' => 'mastodon', 'u' => '%@' . strtr($domain, array('%' => '\\%', '_' => '\\_'))));
		$used = $smcFunc['db_num_rows']($r);
		$smcFunc['db_free_result']($r);
		if (!$used)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bssl_instances WHERE domain = {string:d}', array('d' => $domain));
	}
}

function BSSL_credits()
{
	global $context, $txt;
	loadLanguage('BSSignIn');
	$context['credits_modifications'][] = sprintf($txt['bssl_credits'], BSSL_VERSION);
}
