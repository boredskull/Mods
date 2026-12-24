<?php
/**
 * Bot Insights - recognising, counting, verifying, blocking and limiting crawlers
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Known crawlers: name => array(category, user-agent token (null = name), rDNS suffixes for verification).
 * Custom crawlers from the settings page are appended; 'unknown' is always last.
 *
 * @param bool $again Build the list again, after the custom crawlers change.
 * @return array
 */
function bi_bots($again = false)
{
	global $modSettings;
	static $bots = null;

	if ($bots !== null && !$again)
		return $bots;

	$bots = array(
		// Search engines
		'Googlebot' => array('search', null, array('googlebot.com')),
		'bingbot' => array('search', null, array('search.msn.com')),
		'Google-InspectionTool' => array('search', null, array('googlebot.com', 'google.com')),
		'Storebot-Google' => array('search', null, array('googlebot.com', 'google.com')),
		'BingPreview' => array('search', null, array('search.msn.com')),
		'Applebot' => array('search', null, array('applebot.apple.com')),
		'DuckDuckBot' => array('search', null, array()),
		'YandexBot' => array('search', null, array('yandex.ru', 'yandex.net', 'yandex.com')),
		'Baiduspider' => array('search', null, array('baidu.com', 'baidu.jp')),
		'SeznamBot' => array('search', null, array('seznam.cz')),
		'PetalBot' => array('search', null, array('petalsearch.com', 'aspiegel.com')),
		'Qwantbot' => array('search', null, array()),
		'Bravebot' => array('search', null, array()),
		'Yeti' => array('search', null, array('naver.com')),
		// AI model training
		'GPTBot' => array('training', null, array()),
		'ClaudeBot' => array('training', null, array()),
		'anthropic-ai' => array('training', null, array()),
		'CCBot' => array('training', null, array()),
		'Bytespider' => array('training', null, array()),
		'Meta-ExternalAgent' => array('training', null, array()),
		'Amazonbot' => array('training', null, array('crawl.amazonbot.amazon')),
		'Diffbot' => array('training', null, array()),
		'Google-CloudVertexBot' => array('training', null, array('googlebot.com')),
		'FacebookBot' => array('training', null, array()),
		'TikTokSpider' => array('training', null, array()),
		'cohere-ai' => array('training', null, array()),
		'ImagesiftBot' => array('training', null, array()),
		'Timpibot' => array('training', null, array()),
		'AI2Bot' => array('training', null, array()),
		'PanguBot' => array('training', null, array()),
		// AI search indexes
		'OAI-SearchBot' => array('ai_search', null, array()),
		'Claude-SearchBot' => array('ai_search', null, array()),
		'PerplexityBot' => array('ai_search', null, array()),
		'Meta-WebIndexer' => array('ai_search', null, array()),
		'MistralAI-Index' => array('ai_search', null, array()),
		'Amzn-SearchBot' => array('ai_search', null, array()),
		'YouBot' => array('ai_search', null, array()),
		'DuckAssistBot' => array('ai_search', null, array()),
		// Fetches made for a person using an AI assistant
		'ChatGPT-User' => array('ai_user', null, array()),
		'Claude-User' => array('ai_user', null, array()),
		'Perplexity-User' => array('ai_user', null, array()),
		'Meta-ExternalFetcher' => array('ai_user', null, array()),
		'Google-Agent' => array('ai_user', null, array()),
		'Amzn-User' => array('ai_user', null, array()),
		'MistralAI-User' => array('ai_user', null, array()),
		// SEO tools
		'AhrefsBot' => array('seo', null, array()),
		'SemrushBot' => array('seo', null, array()),
		'MJ12bot' => array('seo', null, array()),
		'DotBot' => array('seo', null, array()),
		'BLEXBot' => array('seo', null, array()),
		'DataForSeoBot' => array('seo', null, array()),
		'SerpstatBot' => array('seo', null, array()),
		'Barkrowler' => array('seo', null, array()),
		'rogerbot' => array('seo', null, array()),
		// Link previews
		'facebookexternalhit' => array('social', null, array()),
		'Twitterbot' => array('social', null, array()),
		'Discordbot' => array('social', null, array()),
		'Slackbot' => array('social', null, array()),
		'LinkedInBot' => array('social', null, array()),
		'TelegramBot' => array('social', null, array()),
		'Pinterestbot' => array('social', null, array()),
		'WhatsApp' => array('social', null, array()),
		'Mastodon' => array('social', null, array()),
		'Bluesky' => array('social', null, array()),
		// Other Google crawlers
		'GoogleOther' => array('other', null, array('googlebot.com', 'google.com')),
		'AdsBot-Google' => array('other', null, array('google.com', 'googlebot.com')),
		'Mediapartners-Google' => array('other', null, array('google.com', 'googlebot.com')),
		'Feedfetcher-Google' => array('other', null, array()),
	);

	foreach (bi_custom_bots() as $custom)
		if (!isset($bots[$custom['name']]))
			$bots[$custom['name']] = array($custom['type'], $custom['match'], array());

	// Other mods can add their own: name => array(category, text to look for or null, DNS names).
	call_integration_hook('integrate_bi_bots', array(&$bots));
	$bots['unknown'] = array('other', null, array());

	return $bots;
}

/**
 * Crawlers defined by the admin.
 *
 * @return array List of array(name, match, type).
 */
function bi_custom_bots()
{
	global $modSettings;

	$list = !empty($modSettings['bi_custom']) ? json_decode($modSettings['bi_custom'], true) : array();
	$out = array();
	foreach ((array) $list as $row)
		if (is_array($row) && !empty($row['name']) && !empty($row['match']) && in_array($row['type'] ?? '', bi_types(), true))
			$out[] = array('name' => (string) $row['name'], 'match' => (string) $row['match'], 'type' => $row['type']);

	return $out;
}

/**
 * Name the crawler a user agent claims to be, 'unknown' for unlisted automation,
 * or '' for an ordinary browser.
 *
 * @param string $ua
 * @return string
 */
function bi_identify($ua)
{
	$ua = (string) $ua;
	if (trim($ua) === '')
		return 'unknown';

	// The longest match wins, so a custom "Googlebot-Image" isn't taken for Googlebot.
	$found = '';
	$length = 0;
	foreach (bi_bots() as $name => $info)
	{
		$token = $info[1] === null ? $name : $info[1];
		if ($name !== 'unknown' && strlen($token) > $length && stripos($ua, $token) !== false && preg_match('/(?<![a-z0-9])' . preg_quote($token, '/') . '(?![a-z0-9])/i', $ua))
		{
			$found = (string) $name;
			$length = strlen($token);
		}
	}
	if ($found !== '')
		return $found;

	return preg_match('~(?<!cu)bot\b|crawl|spider|scrapy|curl/|wget/|python-requests|python-urllib|aiohttp|go-http-client|java/|libwww|httpclient|okhttp|axios/|node-fetch|headlesschrome~i', $ua) ? 'unknown' : '';
}

/**
 * A comma-separated setting as a list.
 *
 * @param string $key
 * @return array
 */
function bi_list($key)
{
	global $modSettings;

	return empty($modSettings[$key]) ? array() : array_values(array_filter(array_map('trim', explode(',', (string) $modSettings[$key]))));
}

/**
 * Keyed hash so stored identities can't be reversed by brute-forcing IPs.
 *
 * @param string $value
 * @return string
 */
function bi_hash($value)
{
	global $modSettings;

	$secret = !empty($modSettings['bi_salt']) ? $modSettings['bi_salt'] : (function_exists('get_auth_secret') ? get_auth_secret() : 'bi');
	return hash_hmac('sha256', $value, $secret);
}

/**
 * The visitor's IP as SMF sees it (respects SMF's reverse-proxy settings).
 *
 * @return string
 */
function bi_client_ip()
{
	global $user_info;

	$ip = !empty($user_info['ip']) ? $user_info['ip'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
	return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : '';
}

/** Cloudflare's addresses, from https://www.cloudflare.com/ips/ */
const BI_CF_RANGES = array('173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
	'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
	'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32');

/** Is this address one of Cloudflare's? If a visitor seems to have one, SMF hasn't been told about the proxy. */
function bi_cf_ip($ip)
{
	$raw = @inet_pton((string) $ip);
	if ($raw === false)
		return false;
	foreach (BI_CF_RANGES as $range)
	{
		list ($net, $bits) = explode('/', $range);
		$net = inet_pton($net);
		if (strlen($net) !== strlen($raw))
			continue;
		$bytes = intdiv((int) $bits, 8);
		$mask = 0xFF << (8 - $bits % 8) & 0xFF;
		if (substr($raw, 0, $bytes) === substr($net, 0, $bytes) && ($bits % 8 === 0 || (ord($raw[$bytes]) & $mask) === (ord($net[$bytes]) & $mask)))
			return true;
	}
	return false;
}

/**
 * Block or limit this crawler, or let it through and count it once the page is done.
 * Runs before the theme is loaded, so a refused request costs very little.
 */
function bi_request()
{
	global $modSettings, $board, $topic, $board_info;
	static $done = false;

	if ($done)
		return;
	$done = true;

	// Board and topic as SMF loaded them; pages a guest can't see are counted as "other pages".
	$id_board = $id_topic = 0;
	if (!empty($board) && empty($board_info['error']))
	{
		$id_board = (int) $board;
		$id_topic = (int) $topic;
	}

	$bot = $GLOBALS['bi_bot'];
	$ip = bi_client_ip();
	// Cloudflare's own address says nothing about who is behind it. Real search engines would fail the check, and be blocked.
	$verified = !empty($modSettings['bi_verify']) && !empty(bi_bots()[$bot][2]) && $ip !== '' && !bi_cf_ip($ip) ? bi_verify($bot, $ip) : null;
	$blocked = in_array($bot, bi_list('bi_blocked'), true) || ($verified === 0 && !empty($modSettings['bi_block_spoofed']));
	// Other mods can have a say.
	call_integration_hook('integrate_bi_request', array($bot, $verified, &$blocked));
	$limited = !$blocked && $ip !== '' && bi_limit($bot, $ip);

	$row = array('day' => (int) gmdate('Ymd'), 'bot' => substr($bot, 0, 40), 'board' => $id_board, 'topic' => $id_topic,
		'hits' => 1, 'verified' => $verified === 1 ? 1 : 0, 'failed' => $verified === 0 ? 1 : 0);
	if ($blocked || $limited)
	{
		// Nothing was read, so it doesn't matter which topic it was after. That keeps this to one row a day.
		$row = array('board' => 0, 'topic' => 0, $blocked ? 'blocked' : 'limited' => 1) + $row;
		if (!bi_tally($row))
			bi_add('bi_daily', array($row));
		bi_deny($blocked ? 403 : 429);
	}
	register_shutdown_function('bi_after', $row, bi_wasted() ? 1 : 0, bi_page());
}

/** After the page: how it went, what it took, and any DNS check that was put off until the crawler had its answer. */
function bi_after($row, $wasted, $page)
{
	global $modSettings;

	$ms = (int) round((microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true))) * 1000);
	$status = (int) http_response_code();
	$row[$status === 304 ? 'unchanged' : ($status >= 400 ? 'errors' : 'ok')] = 1;
	$row['wasted'] = $wasted;

	$pending = $GLOBALS['bi_pending'] ?? null;
	if ($pending)
	{
		$finish = bi_finisher();
		if ($finish !== '')
			$finish();
		$verified = bi_look_up($pending[0], $pending[1], $pending[2]);
		if ($verified !== null)
			$row[$verified ? 'verified' : 'failed'] = 1;
	}
	bi_add('bi_daily', array($row));

	$sample = (int) ($modSettings['bi_sample'] ?? 0);
	if ($sample > 0 && mt_rand(1, 100) <= $sample)
	{
		$kb = (int) round(memory_get_peak_usage() / 1024);
		bi_add('bi_usage', array(array('day' => $row['day'], 'bot' => $row['bot'], 'page' => $page, 'samples' => 1, 'ms' => $ms, 'kb' => $kb, 'ms_max' => $ms, 'kb_max' => $kb)));
	}
}

/** The function that ends the response but lets PHP carry on, or '' where the server has none. */
function bi_finisher()
{
	return function_exists('fastcgi_finish_request') ? 'fastcgi_finish_request' : (function_exists('litespeed_finish_request') ? 'litespeed_finish_request' : '');
}

/** The action asked for, as plain text. */
function bi_action()
{
	return isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
}

/** What each kind of rate limit covers: browse, search, files or print. */
function bi_kinds()
{
	return array('browse', 'search', 'files', 'print');
}
function bi_kind()
{
	$kinds = array('search' => 'search', 'search2' => 'search', 'dlattach' => 'files', 'printpage' => 'print');
	return $kinds[bi_action()] ?? 'browse';
}

/** The kind of page, for the resource use report. A short list, so that made-up actions can't fill the table. */
function bi_page()
{
	global $board, $topic;

	$action = bi_action();
	if ($action === '')
		return !empty($topic) ? 'topic' : (!empty($board) ? 'board' : 'front');
	$pages = array('search' => 'search', 'search2' => 'search', 'dlattach' => 'files', 'printpage' => 'print', 'profile' => 'profile', '.xml' => 'feed', 'sitemap' => 'sitemap',
		'recent' => 'lists', 'unread' => 'lists', 'stats' => 'lists', 'mlist' => 'lists', 'who' => 'lists', 'calendar' => 'lists', 'login' => 'login', 'signup' => 'login', 'reminder' => 'login');
	return $pages[$action] ?? 'other';
}

/**
 * Is this an address no search engine needs? Forms, lists and profiles; the same topic by way of one of its
 * posts; a board in another order. With Skull SEO, whatever it keeps out of search results as well.
 */
function bi_wasted()
{
	global $modSettings, $topic, $board;

	$action = bi_action();
	if ($action !== '')
		return in_array($action, array('activate', 'admin', 'agreement', 'calendar', 'coppa', 'emailuser', 'findmember', 'groups', 'help', 'helpadmin', 'likes', 'login', 'login2', 'logout', 'markasread', 'mlist', 'moderate',
				'notify', 'notifyboard', 'notifytopic', 'pm', 'post', 'post2', 'printpage', 'profile', 'quotefast', 'recent', 'reminder', 'reporttm', 'search', 'search2', 'signup', 'signup2', 'stats', 'theme', 'unread', 'unreadreplies', 'verificationcode', 'who'), true)
			|| (!empty($modSettings['skseo_noindex']) && in_array($action, explode(',', $modSettings['skseo_noindex_actions'] ?? ''), true));
	if (!empty($topic))
		return isset($_GET['prev_next']) || !is_numeric($_REQUEST['start'] ?? 0);
	return !empty($board) && (isset($_GET['sort']) || isset($_GET['desc']) || isset($_GET['asc']));
}

/**
 * Add to counters, making the rows that aren't there yet. One statement, so requests at the same moment can't lose each other's.
 *
 * @param string $table bi_daily or bi_usage
 * @param array $rows Columns that are left out count as 0.
 */
function bi_add($table, array $rows)
{
	global $smcFunc, $db_type;

	$usage = $table === 'bi_usage';
	$keys = $usage ? array('day' => 'int', 'bot' => 'string', 'page' => 'string') : array('day' => 'int', 'bot' => 'string', 'board' => 'int', 'topic' => 'int');
	$add = $usage ? array('samples', 'ms', 'kb') : array('hits', 'verified', 'failed', 'blocked', 'limited', 'ok', 'unchanged', 'errors', 'wasted');
	$most = $usage ? array('ms_max', 'kb_max') : array();

	$values = $params = array();
	foreach ($rows as $i => $row)
	{
		$line = array();
		foreach ($keys + array_fill_keys(array_merge($add, $most), 'int') as $column => $type)
		{
			$line[] = '{' . $type . ':' . $column . '_' . $i . '}';
			$params[$column . '_' . $i] = $row[$column] ?? 0;
		}
		$values[] = '(' . implode(', ', $line) . ')';
	}
	if (!$values)
		return;

	$postgre = $db_type === 'postgresql';
	$set = array();
	foreach ($add as $column)
		$set[] = $column . ' = ' . ($postgre ? 'cur.' . $column . ' + EXCLUDED.' . $column : $column . ' + VALUES(' . $column . ')');
	foreach ($most as $column)
		$set[] = $column . ' = GREATEST(' . ($postgre ? 'cur.' . $column . ', EXCLUDED.' . $column : $column . ', VALUES(' . $column . ')') . ')';
	$smcFunc['db_query']('', '
		INSERT INTO {db_prefix}' . $table . ($postgre ? ' AS cur' : '') . '
			(' . implode(', ', array_merge(array_keys($keys), $add, $most)) . ')
		VALUES ' . implode(', ', $values) . ($postgre ? '
		ON CONFLICT (' . implode(', ', array_keys($keys)) . ') DO UPDATE SET ' : '
		ON DUPLICATE KEY UPDATE ') . implode(', ', $set),
		$params
	);
}

/**
 * Refused requests are added up in a small file in SMF's cache folder, and only go to the database once there are
 * 50 of them or a minute has passed. A crawler that keeps knocking then costs the database next to nothing.
 *
 * @param array|null $row What to add, or null to send on whatever is there.
 * @return bool False when the file can't be used.
 */
function bi_tally($row = null)
{
	global $cachedir;

	$guard = '<' . '?php die; ?' . '>';
	$file = $cachedir . '/bi_refused.php';
	if ($row === null && !is_file($file))
		return true;
	$handle = @fopen($file, 'c+b');
	if (!$handle)
		return false;
	// One at a time, so nothing is counted twice or lost.
	if (!flock($handle, LOCK_EX))
	{
		fclose($handle);
		return false;
	}
	$data = json_decode(substr((string) stream_get_contents($handle), strlen($guard)), true);
	if (!is_array($data) || !isset($data['since'], $data['n'], $data['rows']))
		$data = array('since' => time(), 'n' => 0, 'rows' => array());
	if ($row !== null)
	{
		$key = $row['day'] . '|' . $row['bot'];
		$have = $data['rows'][$key] ?? array('day' => $row['day'], 'bot' => $row['bot'], 'board' => 0, 'topic' => 0);
		foreach (array('hits', 'verified', 'failed', 'blocked', 'limited') as $column)
			$have[$column] = ($have[$column] ?? 0) + ($row[$column] ?? 0);
		$data['rows'][$key] = $have;
		$data['n']++;
	}
	$send = $row === null || $data['n'] >= 50 || $data['since'] < time() - 60 ? $data['rows'] : array();
	$text = $send ? '' : $guard . json_encode($data);
	rewind($handle);
	$saved = ftruncate($handle, 0) && fwrite($handle, $text) === strlen($text) && fflush($handle);
	flock($handle, LOCK_UN);
	fclose($handle);

	if ($send)
	{
		// Always in the same order, so two of these at once can't end up waiting for each other.
		ksort($send);
		bi_add('bi_daily', array_values($send));
	}
	return $saved;
}

/**
 * Stop the request with a short plain-text response.
 *
 * @param int $code 403 or 429
 */
function bi_deny($code)
{
	while (ob_get_level() > 0)
		@ob_end_clean();

	if (!headers_sent())
	{
		http_response_code($code);
		header('Content-Type: text/plain; charset=UTF-8');
		header('Cache-Control: no-store');
		header('X-Robots-Tag: noindex');
		if ($code === 429)
			header('Retry-After: ' . (60 - time() % 60));
	}

	echo $code === 429 ? 'Too many requests. Please slow down.' : 'Forbidden.';
	exit;
}

/**
 * Forward-confirmed reverse DNS for crawlers that publish their hostnames. Results are kept in the database
 * (and SMF's cache if enabled) for a day. A new address is looked up once the crawler has its page, where the
 * server allows that; and only so many are looked up in a minute, however many turn up.
 *
 * @param string $bot
 * @param string $ip
 * @return int|null 1 verified, 0 failed, null not verifiable, or not yet
 */
function bi_verify($bot, $ip)
{
	global $smcFunc, $modSettings;

	if (empty(bi_bots()[$bot][2]) || !filter_var($ip, FILTER_VALIDATE_IP))
		return null;

	$ident = bi_hash('dns|' . $bot . '|' . $ip);
	$cached = cache_get_data('bi_dns_' . $ident, 3600);
	if ($cached !== null)
		return (int) $cached === 2 ? null : (int) $cached;

	$now = time();
	$request = $smcFunc['db_query']('', '
		SELECT ok, expires
		FROM {db_prefix}bi_dns
		WHERE ident = {string:ident}',
		array('ident' => $ident)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if ($row && (int) $row['expires'] > $now)
	{
		if ((int) $row['ok'] !== 2)
			cache_put_data('bi_dns_' . $ident, (int) $row['ok'], min(3600, (int) $row['expires'] - $now));
		return (int) $row['ok'] === 2 ? null : (int) $row['ok'];
	}

	// Whoever gets to write this down does the looking up. The rest carry on. 2 = not known.
	if ($row)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bi_dns
			SET ok = 2, expires = {int:soon}
			WHERE ident = {string:ident} AND expires = {int:was}',
			array('ident' => $ident, 'soon' => $now + 60, 'was' => (int) $row['expires'])
		);
	else
		$smcFunc['db_insert']('ignore', '{db_prefix}bi_dns', array('ident' => 'string-64', 'ok' => 'int', 'expires' => 'int'), array($ident, 2, $now + 60), array('ident'));
	if ($smcFunc['db_affected_rows']() < 1 || bi_count((int) floor($now / 60), bi_hash('dns-lookups')) > max(1, (int) ($modSettings['bi_dns_max'] ?? 30)))
		return null;

	if (!empty($modSettings['bi_dns_later'] ?? 1) && bi_finisher() !== '')
	{
		$GLOBALS['bi_pending'] = array($bot, $ip, $ident);
		return null;
	}
	return bi_look_up($bot, $ip, $ident);
}

/** Do the DNS check and keep the answer. */
function bi_look_up($bot, $ip, $ident)
{
	global $smcFunc;

	// Name servers that don't answer are given two seconds, once, instead of the usual five, twice.
	$before = getenv('RES_OPTIONS');
	if (function_exists('putenv'))
		@putenv('RES_OPTIONS=timeout:2 attempts:1');
	$check = bi_dns_check($ip, bi_bots()[$bot][2]);
	if (function_exists('putenv'))
		@putenv($before === false ? 'RES_OPTIONS' : 'RES_OPTIONS=' . $before);

	// No answer says nothing about the crawler, so ask again soon.
	$ok = $check === null ? 2 : (int) $check;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bi_dns
		SET ok = {int:ok}, expires = {int:expires}
		WHERE ident = {string:ident}',
		array('ident' => $ident, 'ok' => $ok, 'expires' => time() + ($ok === 1 ? 86400 : ($ok === 2 ? 300 : 21600)))
	);
	cache_put_data('bi_dns_' . $ident, $ok, $ok === 2 ? 300 : 3600);
	return $ok === 2 ? null : $ok;
}

/**
 * Reverse lookup, compare the name, then look the name up to see that it leads back to the same address.
 *
 * @return bool|null Null when the name servers didn't answer.
 */
function bi_dns_check($ip, array $suffixes)
{
	$raw = @inet_pton($ip);
	if ($raw === false)
		return null;
	$name = strlen($raw) === 4 ? implode('.', array_reverse(explode('.', $ip))) . '.in-addr.arpa' : implode('.', str_split(strrev(bin2hex($raw)))) . '.ip6.arpa';
	// An empty list means the address has no name; false means nobody answered.
	$names = @dns_get_record($name, DNS_PTR);
	if ($names === false)
		return null;

	foreach ($names as $record)
	{
		$host = strtolower(rtrim($record['target'] ?? '', '.'));
		$match = false;
		foreach ($suffixes as $suffix)
			$match = $match || $host === $suffix || substr($host, -strlen($suffix) - 1) === '.' . $suffix;
		if (!$match)
			continue;
		$found = @dns_get_record($host, strlen($raw) === 4 ? DNS_A : DNS_AAAA);
		if ($found === false)
			return null;
		foreach ($found as $address)
			if (@inet_pton($address['ip'] ?? ($address['ipv6'] ?? '')) === $raw)
				return true;
	}
	return false;
}

/**
 * The rate limits: crawler => array(kind => requests a minute). '*' is for crawlers without their own.
 * Before 1.3.0 there was one number for each crawler, for everything.
 */
function bi_limits()
{
	global $modSettings;

	$limits = !empty($modSettings['bi_limits']) ? json_decode($modSettings['bi_limits'], true) : array();
	$out = array();
	foreach (is_array($limits) ? $limits : array() as $bot => $limit)
		$out[$bot] = array_map('intval', is_array($limit) ? $limit : array('browse' => $limit));
	return $out;
}

/**
 * The limit for one crawler and kind of request.
 * Searches, attachments and print pages without a limit of their own count towards browsing.
 * Search engines never get the general limit: slowing them down has to be a choice.
 *
 * @return array array(requests a minute or 0, the kind they are counted as)
 */
function bi_limit_for($bot, $kind)
{
	$limits = bi_limits();
	foreach ((bi_bots()[$bot][0] ?? 'other') === 'search' ? array($bot) : array($bot, '*') as $who)
		if (isset($limits[$who][$kind]))
			return array($limits[$who][$kind], $kind);
	return $kind === 'browse' ? array(0, 'browse') : bi_limit_for($bot, 'browse');
}

/**
 * Requests allowed per minute, for each address or for the crawler as a whole.
 *
 * @return bool True when over the limit.
 */
function bi_limit($bot, $ip)
{
	global $modSettings, $smcFunc;

	list ($limit, $kind) = bi_limit_for($bot, bi_kind());
	if ($limit <= 0)
		return false;

	// One machine usually has a whole /64 of IPv6 addresses to itself.
	$raw = inet_pton($ip);
	$who = !empty($modSettings['bi_limit_together']) ? '*' : (strlen($raw) === 16 ? bin2hex(substr($raw, 0, 8)) : $ip);
	$bucket = (int) floor(time() / 60);
	$ident = bi_hash('rate|' . $bot . '|' . $kind . '|' . $who);

	// Already over? Then there is nothing to write.
	$request = $smcFunc['db_query']('', '
		SELECT hits
		FROM {db_prefix}bi_rate
		WHERE bucket = {int:bucket} AND identity = {string:ident}',
		array('bucket' => $bucket, 'ident' => $ident)
	);
	$found = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	// Otherwise count first and look at the number that came back. No two requests can get the same one.
	return ($found && (int) $found[0] >= $limit) || bi_count($bucket, $ident) > $limit;
}

/** Add one to a counter for this minute, and return what it is now, in a single step. */
function bi_count($bucket, $ident)
{
	global $smcFunc, $db_type;

	$postgre = $db_type === 'postgresql';
	$request = $smcFunc['db_query']('', '
		INSERT INTO {db_prefix}bi_rate' . ($postgre ? ' AS cur' : '') . ' (bucket, identity, hits)
		VALUES ({int:bucket}, {string:ident}, 1)' . ($postgre ? '
		ON CONFLICT (bucket, identity) DO UPDATE SET hits = cur.hits + 1
		RETURNING hits' : '
		ON DUPLICATE KEY UPDATE hits = LAST_INSERT_ID(hits + 1)'),
		array('bucket' => $bucket, 'ident' => $ident)
	);
	if (!$postgre)
		return $smcFunc['db_affected_rows']() === 1 ? 1 : (int) $smcFunc['db_insert_id']('{db_prefix}bi_rate');
	list ($hits) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	return (int) $hits;
}

/**
 * Scheduled task, hourly: add up the days that are over, so reports don't have to, and remove what has expired.
 */
function bi_prune()
{
	global $smcFunc, $modSettings;

	bi_tally();

	// Five minutes' grace, for requests that began before midnight.
	$today = (int) gmdate('Ymd', time() - 300);
	$rolled = (int) ($modSettings['bi_rolled'] ?? 0);
	if ($rolled < (int) gmdate('Ymd', time() - 300 - 86400))
	{
		$range = array('rolled' => $rolled, 'today' => $today);
		$smcFunc['db_transaction']('begin');
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bi_totals
			WHERE day > {int:rolled}',
			$range
		);
		$smcFunc['db_query']('', '
			INSERT INTO {db_prefix}bi_totals (day, bot, hits, verified, failed, blocked, limited, ok, unchanged, errors, wasted)
			SELECT day, bot, SUM(hits), SUM(verified), SUM(failed), SUM(blocked), SUM(limited), SUM(ok), SUM(unchanged), SUM(errors), SUM(wasted)
			FROM {db_prefix}bi_daily
			WHERE day > {int:rolled} AND day < {int:today}
			GROUP BY day, bot',
			$range
		);
		$smcFunc['db_transaction']('commit');
		updateSettings(array('bi_rolled' => (int) gmdate('Ymd', time() - 300 - 86400)));
	}

	$days = max(7, min(730, (int) ($modSettings['bi_retention'] ?? 90)));
	$totals = max($days, min(1830, (int) ($modSettings['bi_keep_totals'] ?? 730)));
	foreach (array('bi_daily' => $days, 'bi_usage' => $days, 'bi_totals' => $totals) as $table => $keep)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE day < {int:day}',
			array('day' => (int) gmdate('Ymd', time() - ($keep - 1) * 86400))
		);
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bi_rate
		WHERE bucket < {int:bucket}',
		array('bucket' => (int) floor(time() / 60) - 2)
	);
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bi_dns
		WHERE expires < {int:now}',
		array('now' => time())
	);
	return true;
}
