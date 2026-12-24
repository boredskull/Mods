<?php
/**
 * Spiders Pro - the little that every request needs: catching new bots, labels, and names for Bot Insights.
 *
 * @package SpidersPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

define('SPIDERSPRO_VERSION', '1.1.0');

/** Automated visitors nearly always have one of these in their user agent. Cubot is a make of phone. */
const SPIDERSPRO_HINT = '~(?<!cu)bot|crawl|spider|spyder|slurp|scrap[ey]|fetch|archiv|scanner|monitor|validator|(?:url|link)[ _-]?(?:preview|check)|http-?client|okhttp|python|\bperl|\bruby\b|php/|curl|wget|java/|headless|-(?:ai|agent|user)\b|https?://|\bwww\.~i';

/** Categories, in the order they are shown. 'other' is for bots the administrator adds. */
function spiderspro_types()
{
	return array('search', 'ai', 'seo', 'social', 'feeds', 'monitor', 'archive', 'validators', 'scanners', 'tools', 'other');
}

/** SQL: is the spider's text in this user agent? The same test as SMF's own. */
function spiderspro_match_sql()
{
	return 'user_agent != {string:empty} AND POSITION(LOWER(user_agent) IN {string:agent}) > 0';
}

/** The visitor's user agent, in plain characters. */
function spiderspro_agent()
{
	return substr(trim(preg_replace('~[^\x20-\x7e]+~', ' ', (string) ($_SERVER['HTTP_USER_AGENT'] ?? ''))), 0, 255);
}

/**
 * Hook: integrate_pre_load. Bot Insights names crawlers before SMF has finished loading, so the names have to be offered
 * by now. Only when there may be something to name: ordinary browsers don't notice.
 */
function spiderspro_pre_load()
{
	global $modSettings;

	if (SMF !== 1 || empty($modSettings['spiderspro_share']) || strpos($modSettings['integrate_user_info'] ?? '', 'bi_user_info') === false)
		return;
	$agent = spiderspro_agent();
	if (strpos($_SERVER['QUERY_STRING'] ?? '', 'action=admin') !== false || preg_match(SPIDERSPRO_HINT, $agent)
		|| (!empty($modSettings['spiderspro_hint']) && preg_match('~' . $modSettings['spiderspro_hint'] . '~i', $agent)))
		add_integration_function('integrate_bi_bots', 'spiderspro_bi_bots', false, '$sourcedir/SpidersPro-Share.php');
}

/** Hook: integrate_user_info. Note down guests that look like bots but aren't in the list. */
function spiderspro_user_info()
{
	global $modSettings, $user_info, $smcFunc;

	if (empty($user_info['is_guest']) || SMF !== 1 || empty($modSettings['spiderspro_catch']))
		return;
	// SMF has already recognised it.
	if (!empty($modSettings['spider_mode']) && !empty($user_info['possibly_robot']))
		return;
	$agent = spiderspro_agent();
	if ($agent === '' || !preg_match(SPIDERSPRO_HINT, $agent))
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_spider
		FROM {db_prefix}spiders
		WHERE ' . spiderspro_match_sql() . '
		LIMIT 1',
		array('empty' => '', 'agent' => strtolower($agent))
	);
	$known = $smcFunc['db_num_rows']($request) > 0;
	$smcFunc['db_free_result']($request);
	if ($known)
		return;

	$name = spiderspro_name($agent);
	if ($name === '')
		return;
	$now = time();
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}spiderspro_unknown
		SET hits = hits + 1, last_seen = {int:now}, user_agent = {string:agent}
		WHERE token = {string:token}
			AND ignored = 0',
		array('now' => $now, 'agent' => $agent, 'token' => strtolower($name))
	);
	if ($smcFunc['db_affected_rows']() > 0)
		return;

	// A new one, or one that is ignored. Made-up names can't fill the table.
	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}spiderspro_unknown',
		array()
	);
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	if ($count < 500)
		$smcFunc['db_insert']('ignore',
			'{db_prefix}spiderspro_unknown',
			array('token' => 'string-60', 'name' => 'string-60', 'user_agent' => 'string-255', 'hits' => 'int', 'first_seen' => 'int', 'last_seen' => 'int', 'ignored' => 'int'),
			array(strtolower($name), $name, $agent, 1, $now, $now, 0),
			array('token')
		);
}

/**
 * What a bot calls itself: "FooBot" in "Mozilla/5.0 (compatible; FooBot/2.1; +https://foo.example/bot)".
 * The result is always part of the user agent, so it can be used to recognise the bot next time.
 *
 * @param string $agent
 * @return string Up to 60 characters, or '' when there is nothing to go by.
 */
function spiderspro_name($agent)
{
	// Addresses often say "bot" too, but they aren't the name.
	$text = preg_replace('~\+?(?:https?://|www\.)[^\s;,)]*|[^\s;,(]+@[^\s;,)]+~i', ';', $agent);
	$browser = '~^(?:mozilla|compatible|applewebkit|khtml|like|gecko|chrome|chromium|safari|version|mobile|firefox|edge?|edga|opr|opera|msie|trident|windows|linux|android|macintosh|x11|cros|intel|the|by|a|for|from|and|using|with)$~i';
	$plain = '~^(?:web|site|url|link|http|https|www|simple|test|php|java)?[-_ ]?(?:ro)?(?:bots?|crawl(?:er|ing)?|spider|spyder|scrap(?:er|y|ing)|fetch(?:er)?|archiv(?:er|e|ing)|scanner|monitor(?:ing)?|validator|headless|client)$~i';

	$name = '';
	preg_match_all('~[a-z0-9][a-z0-9._!-]*~i', $text, $words, PREG_OFFSET_CAPTURE);
	foreach ($words[0] as $i => $word)
	{
		if (!preg_match(SPIDERSPRO_HINT, $word[0] . '/'))
			continue;
		$found = preg_replace('~[-_.!]?v?\d+(?:\.\d+)*$|[-_.!]+$~i', '', $word[0]);
		if ($found === '')
			$found = $word[0];
		if (preg_match($plain, $found))
		{
			// "Foo Crawler/1.0"
			$before = $words[0][$i - 1] ?? null;
			if (!$before || substr($text, $before[1] + strlen($before[0]), $word[1] - $before[1] - strlen($before[0])) !== ' ' || preg_match($browser, $before[0]) || !preg_match('~[a-z]{2}~i', $before[0]))
				continue;
			$found = $before[0] . ' ' . $found;
		}
		$name = $found;
		break;
	}
	// "Foo/1.0 (+https://foo.example)": only the address gave it away.
	if ($name === '' && preg_match_all('~([a-z][a-z0-9 ._-]*[a-z0-9])/v?\d~i', $text, $products))
		foreach ($products[1] as $product)
			if (!preg_match($browser, $product) && !preg_match($plain, $product) && preg_match('~[a-z]{3}~i', $product))
			{
				$name = $product;
				break;
			}
	// No name at all, but an address.
	if ($name === '' && preg_match('~(?:https?://|www\.)([a-z0-9.-]+\.[a-z]{2,})~i', $agent, $host))
		$name = preg_replace('~^www\.~i', '', $host[1]);

	$name = trim(substr($name, 0, 60), ' .-_');
	return strlen($name) >= 3 ? $name : '';
}

/**
 * Which category each of these spiders is in.
 *
 * @param array $names Spider names, or their numbers.
 * @return array name or number => category
 */
function spiderspro_lookup(array $names)
{
	global $smcFunc;

	if (!$names)
		return array();
	$column = is_int(reset($names)) ? 'id_spider' : 'spider_name';
	$request = $smcFunc['db_query']('', '
		SELECT ' . $column . ', spiderspro_type
		FROM {db_prefix}spiders
		WHERE ' . $column . ' IN ({array_' . ($column === 'id_spider' ? 'int' : 'string') . ':names})
			AND spiderspro_type != {string:empty}',
		array('names' => array_values(array_unique($names)), 'empty' => '')
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_row']($request))
		$out[$row[0]] = $row[1];
	$smcFunc['db_free_result']($request);
	return $out;
}

/** The label: a small badge with the category. */
function spiderspro_badge($type)
{
	global $txt;

	return in_array($type, spiderspro_types(), true) ? '<span class="spiderspro_badge spiderspro_' . $type . '">' . $txt['spiderspro_short_' . $type] . '</span>' : '';
}

/** Hook: integrate_online_stats. Labels in the list on the front page. */
function spiderspro_online_stats(&$stats)
{
	global $modSettings;

	if (empty($modSettings['spiderspro_labels']) || SMF !== 1)
		return;
	$spiders = array();
	foreach ($stats['users_online'] as $key => $user)
		if ($user['id'] === 0)
			$spiders[$key] = $user['username'];
	if (!($types = spiderspro_lookup($spiders)))
		return;
	loadLanguage('SpidersPro');
	loadCSSFile('spiders-pro.css', array('default_theme' => true, 'minimize' => true), 'spiderspro');
	foreach ($spiders as $key => $name)
		if (isset($types[$name]))
		{
			$stats['users_online'][$key]['link'] .= ' ' . spiderspro_badge($types[$name]);
			$stats['list_users_online'][$key] .= ' ' . spiderspro_badge($types[$name]);
		}
}

/** Hook: integrate_theme_context. Labels in Who's Online, once SMF has put its list together. */
function spiderspro_theme_context()
{
	global $context, $modSettings;

	if (empty($modSettings['spiderspro_labels']) || ($_REQUEST['action'] ?? '') !== 'who' || empty($context['members']) || !is_array($context['members']))
		return;
	$spiders = array();
	foreach ($context['members'] as $key => $member)
		// Visitors who can't see spiders get "Guest", and no label either.
		if (empty($member['id']) && !empty($member['id_spider']) && isset($member['name'], $member['group']) && $member['name'] !== $member['group'])
			$spiders[$key] = (int) $member['id_spider'];
	if (!($types = spiderspro_lookup($spiders)))
		return;
	loadLanguage('SpidersPro');
	loadCSSFile('spiders-pro.css', array('default_theme' => true, 'minimize' => true), 'spiderspro');
	foreach ($spiders as $key => $id)
		if (isset($types[$id]))
			foreach (array('name', 'link') as $part)
				$context['members'][$key][$part] .= ' ' . spiderspro_badge($types[$id]);
}

/** Hook: integrate_daily_maintenance. Forget new bots that haven't been back, and keep the rest up to date. */
function spiderspro_daily()
{
	global $smcFunc, $modSettings, $sourcedir;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}spiderspro_unknown
		WHERE ignored = 0
			AND last_seen < {int:before}',
		array('before' => time() - 86400 * max(7, (int) ($modSettings['spiderspro_keep'] ?? 60)))
	);
	require_once($sourcedir . '/SpidersPro-Share.php');
	spiderspro_sync();
}

/** Hook: integrate_admin_areas. Next to SMF's own Search Engines. */
function spiderspro_admin_areas(&$areas)
{
	global $txt;

	loadLanguage('SpidersPro');
	$new = array('spiderspro' => array(
		'label' => $txt['spiderspro'],
		'file' => 'SpidersPro-Admin.php',
		'function' => 'spiderspro_admin',
		'icon' => 'engines',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'overview' => array($txt['spiderspro_overview']),
			'spiders' => array($txt['spiderspro_spiders']),
			'engines' => array($txt['spiderspro_engines']),
			'cleanup' => array($txt['spiderspro_cleanup']),
			'settings' => array($txt['settings']),
		),
	));
	$section = isset($areas['layout']) ? 'layout' : 'config';
	$at = array_search('sengines', array_keys($areas[$section]['areas']), true);
	$at = $at === false ? count($areas[$section]['areas']) : $at + 1;
	$areas[$section]['areas'] = array_slice($areas[$section]['areas'], 0, $at, true) + $new + array_slice($areas[$section]['areas'], $at, null, true);

	// A pointer on the pages of Bot Insights and Skull SEO that show crawlers.
	$area = $_REQUEST['area'] ?? '';
	if (allowedTo('admin_forum') && !isset($_REQUEST['xml']) && !isset($_REQUEST['export']) && (($area === 'botinsights' && in_array($_REQUEST['sa'] ?? 'overview', array('overview', 'settings'), true)) || ($area === 'skullseo' && ($_REQUEST['sa'] ?? '') === 'crawlers')))
	{
		require_once($GLOBALS['sourcedir'] . '/SpidersPro-Share.php');
		spiderspro_pointer($area);
	}
}

/** Hook: integrate_credits */
function spiderspro_credits()
{
	global $context, $txt;

	loadLanguage('SpidersPro');
	$context['credits_modifications'][] = sprintf($txt['spiderspro_credits'], $txt['by'] ?? 'by');
}
