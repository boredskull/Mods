<?php
/**
 * Bot Insights - recognising, counting, verifying, blocking and limiting crawlers
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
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

/**
 * Count this crawler, then block or limit it. Runs before the theme is loaded, so a refused request costs very little.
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
	$verified = !empty($modSettings['bi_verify']) && !empty(bi_bots()[$bot][2]) && $ip !== '' ? bi_verify($bot, $ip) : null;
	$blocked = in_array($bot, bi_list('bi_blocked'), true) || ($verified === 0 && !empty($modSettings['bi_block_spoofed']));
	// Other mods can have a say.
	call_integration_hook('integrate_bi_request', array($bot, $verified, &$blocked));
	$limited = !$blocked && $ip !== '' && bi_limit($bot, $ip);

	bi_record($bot, $id_board, $id_topic, $verified, $blocked, $limited);
	if ($blocked || $limited)
		bi_deny($blocked ? 403 : 429);
}

/** Add one request to today's figures. */
function bi_record($bot, $id_board, $id_topic, $verified, $blocked, $limited)
{
	global $smcFunc;

	$row = array('day' => (int) gmdate('Ymd'), 'bot' => substr($bot, 0, 40), 'board' => $id_board, 'topic' => $id_topic);
	for ($try = 0; $try < 2; $try++)
	{
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bi_daily
			SET hits = hits + 1, verified = verified + {int:v}, failed = failed + {int:f},
				blocked = blocked + {int:bl}, limited = limited + {int:li}
			WHERE day = {int:day} AND bot = {string:bot} AND board = {int:board} AND topic = {int:topic}',
			$row + array('v' => $verified === 1 ? 1 : 0, 'f' => $verified === 0 ? 1 : 0, 'bl' => $blocked ? 1 : 0, 'li' => $limited ? 1 : 0)
		);
		if ($try || $smcFunc['db_affected_rows']() > 0)
			return;
		// The first one today.
		$smcFunc['db_insert']('ignore', '{db_prefix}bi_daily', array('day' => 'int', 'bot' => 'string-40', 'board' => 'int', 'topic' => 'int'), array_values($row), array('day', 'bot', 'board', 'topic'));
	}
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
 * Forward-confirmed reverse DNS for crawlers that publish their hostnames.
 * Results are cached in the database (and SMF's cache if enabled), so a
 * lookup happens at most once a day per crawler and IP.
 *
 * @param string $bot
 * @param string $ip
 * @return int|null 1 verified, 0 failed, null not verifiable
 */
function bi_verify($bot, $ip)
{
	global $smcFunc;

	$bots = bi_bots();
	if (empty($bots[$bot][2]) || !filter_var($ip, FILTER_VALIDATE_IP))
		return null;

	$ident = bi_hash('dns|' . $bot . '|' . $ip);
	$cached = cache_get_data('bi_dns_' . $ident, 3600);
	if ($cached !== null)
		return (int) $cached === 2 ? null : (int) $cached;

	$request = $smcFunc['db_query']('', '
		SELECT ok
		FROM {db_prefix}bi_dns
		WHERE ident = {string:ident}
			AND expires > {int:now}
		LIMIT 1',
		array('ident' => $ident, 'now' => time())
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (!empty($row))
		$ok = (int) $row['ok'];
	else
	{
		// 2 = the name servers didn't answer. That says nothing about the crawler, so ask again soon.
		$check = bi_dns_check($ip, $bots[$bot][2]);
		$ok = $check === null ? 2 : (int) $check;
		$smcFunc['db_insert']('replace',
			'{db_prefix}bi_dns',
			array('ident' => 'string-64', 'ok' => 'int', 'expires' => 'int'),
			array($ident, $ok, time() + ($ok === 1 ? 86400 : ($ok === 2 ? 300 : 21600))),
			array('ident')
		);
	}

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
 * Requests allowed per minute, for each address or for the crawler as a whole.
 *
 * @return bool True when over the limit.
 */
function bi_limit($bot, $ip)
{
	global $modSettings, $smcFunc;

	$limits = !empty($modSettings['bi_limits']) ? json_decode($modSettings['bi_limits'], true) : array();
	$limit = is_array($limits) && isset($limits[$bot]) ? (int) $limits[$bot] : 0;
	if ($limit <= 0)
		return false;

	// One machine usually has a whole /64 of IPv6 addresses to itself.
	$raw = inet_pton($ip);
	$who = !empty($modSettings['bi_limit_together']) ? '*' : (strlen($raw) === 16 ? bin2hex(substr($raw, 0, 8)) : $ip);
	$row = array('bucket' => (int) floor(time() / 60), 'ident' => bi_hash('rate|' . $bot . '|' . $who));

	$request = $smcFunc['db_query']('', '
		SELECT hits
		FROM {db_prefix}bi_rate
		WHERE bucket = {int:bucket} AND identity = {string:ident}',
		$row
	);
	$found = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	if ($found && (int) $found[0] >= $limit)
		return true;

	if (!$found)
		$smcFunc['db_insert']('ignore', '{db_prefix}bi_rate', array('bucket' => 'int', 'identity' => 'string-64'), array_values($row), array('bucket', 'identity'));
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bi_rate
		SET hits = hits + 1
		WHERE bucket = {int:bucket} AND identity = {string:ident}',
		$row
	);
	return false;
}

/**
 * Scheduled task, hourly: add up the days that are over, so reports don't have to, and remove what has expired.
 */
function bi_prune()
{
	global $smcFunc, $modSettings;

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
			INSERT INTO {db_prefix}bi_totals (day, bot, hits, verified, failed, blocked, limited)
			SELECT day, bot, SUM(hits), SUM(verified), SUM(failed), SUM(blocked), SUM(limited)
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
	foreach (array('bi_daily' => $days, 'bi_totals' => $totals) as $table => $keep)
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
