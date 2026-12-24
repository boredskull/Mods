<?php
/**
 * Spiders Pro - keeping categories up to date, and working with Bot Insights and Skull SEO
 *
 * @package SpidersPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/SpidersPro.php');

/**
 * Every spider this mod knows about.
 *
 * @return array Text in small letters => array(token, category, name, operator, url, group, ours). Group: part of its category here. Ours: may be removed with it.
 */
function spiderspro_catalog()
{
	static $catalog = null;

	if ($catalog !== null)
		return $catalog;
	$catalog = array();
	foreach (require(__DIR__ . '/SpidersPro-List.php') as $type => $spiders)
		if ($type !== '-')
			foreach ($spiders as $token => $info)
				$catalog[strtolower($token)] = array('token' => (string) $token, 'type' => $type === '+' ? $info[3] : $type, 'name' => $info[0], 'operator' => $info[1], 'url' => $info[2],
					'group' => $type !== '+',
					// SMF has these from the start, so they aren't ours to take away.
					'ours' => $type !== '+' && !in_array($token, array('BingPreview', 'adidxbot', 'Slurp'), true));
	return $catalog;
}

/** Spiders that no longer exist, in small letters. */
function spiderspro_gone()
{
	return array_map('strtolower', (require(__DIR__ . '/SpidersPro-List.php'))['-']);
}

/**
 * Give spiders without a category theirs, and note what tells spiders from browsers where the usual words don't.
 * Also covers spiders that were added on SMF's own page.
 */
function spiderspro_sync()
{
	global $smcFunc, $modSettings;

	$catalog = spiderspro_catalog();
	$request = $smcFunc['db_query']('', '
		SELECT id_spider, user_agent, spiderspro_type
		FROM {db_prefix}spiders',
		array()
	);
	$types = $hints = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$agent = trim($row['user_agent']);
		if ($row['spiderspro_type'] === '' && isset($catalog[strtolower($agent)]))
			$types[$catalog[strtolower($agent)]['type']][] = (int) $row['id_spider'];
		if (strlen($agent) > 2 && !preg_match(SPIDERSPRO_HINT, $agent))
			$hints[] = preg_quote(strtolower($agent), '~');
	}
	$smcFunc['db_free_result']($request);
	foreach ($types as $type => $ids)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}spiders
			SET spiderspro_type = {string:type}
			WHERE id_spider IN ({array_int:ids})',
			array('type' => $type, 'ids' => $ids)
		);
	sort($hints);
	$hint = implode('|', array_unique($hints));
	if (($modSettings['spiderspro_hint'] ?? '') !== $hint)
		updateSettings(array('spiderspro_hint' => $hint));
}

/** After adding or removing spiders: SMF keeps its own copies of the list. */
function spiderspro_changed()
{
	global $sourcedir;

	require_once($sourcedir . '/ManageSearchEngines.php');
	recacheSpiderNames();
	cache_put_data('spider_search', null);
	spiderspro_sync();
}

/** Is Bot Insights 1.3.0 or newer here? */
function spiderspro_has_bi()
{
	return function_exists('bi_user_info') && defined('BI_VERSION') && version_compare(BI_VERSION, '1.3.0', '>=');
}

/** Is Skull SEO 1.2.0 or newer here? */
function spiderspro_has_seo()
{
	return function_exists('skseo_opt') && defined('SKSEO_VERSION') && version_compare(SKSEO_VERSION, '1.2.0', '>=');
}

/** The name a spider goes by in Bot Insights, where names are short and plain. */
function spiderspro_bi_name($token)
{
	return trim(substr(preg_replace('~[^A-Za-z0-9._-]+~', '-', trim($token)), 0, 40), '-');
}

/** The category in Bot Insights. It tells apart what AI crawlers come for. */
function spiderspro_bi_type($type, $token)
{
	if ($type === 'ai')
		return preg_match('~-user$|fetcher~i', $token) ? 'ai_user' : (preg_match('~search|perplexity|youbot|iask|duckassist~i', $token) ? 'ai_search' : 'training');
	return in_array($type, array('search', 'seo', 'social'), true) ? $type : 'other';
}

/**
 * When Bot Insights blocks or limits crawlers it doesn't know, giving them a name would let them in again.
 */
function spiderspro_bi_strict()
{
	global $modSettings;

	$limits = json_decode($modSettings['bi_limits'] ?? '{}', true);
	return in_array('unknown', array_map('trim', explode(',', $modSettings['bi_blocked'] ?? '')), true) || !empty($limits['unknown']);
}

/**
 * Hook: integrate_bi_bots. Names for crawlers that Bot Insights would count as unknown.
 * A visit only gets the ones that fit it. The admin pages get the ones that have been here.
 */
function spiderspro_bi_bots(&$bots)
{
	global $smcFunc, $modSettings;

	$admin = strpos($_SERVER['QUERY_STRING'] ?? '', 'action=admin') !== false;
	if (!$admin && spiderspro_bi_strict())
		return;

	// Whatever has been given a limit or blocked comes first: it must never drop off the settings page.
	$wanted = array();
	if ($admin)
	{
		foreach (explode(',', $modSettings['bi_blocked'] ?? '') as $name)
			$wanted[strtolower(trim($name))] = true;
		foreach (array_keys(json_decode($modSettings['bi_limits'] ?? '{}', true) ?: array()) as $name)
			$wanted[strtolower($name)] = true;
		// Finished days have been added up already, but not on a forum that has only just started.
		$request = $smcFunc['db_query']('', '
			SELECT bot, SUM(hits) AS hits
			FROM (
				SELECT bot, hits FROM {db_prefix}bi_totals
				UNION ALL
				SELECT bot, hits FROM {db_prefix}bi_daily WHERE day >= {int:recent}
			) AS seen
			GROUP BY bot
			ORDER BY hits DESC',
			array('recent' => (int) gmdate('Ymd', time() - 2 * 86400))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$wanted[strtolower($row['bot'])] = true;
		$smcFunc['db_free_result']($request);
	}

	$request = $smcFunc['db_query']('', '
		SELECT user_agent, spiderspro_type
		FROM {db_prefix}spiders' . ($admin ? '
		WHERE user_agent != {string:empty}' : '
		WHERE ' . spiderspro_match_sql()) . '
		ORDER BY LENGTH(user_agent) DESC',
		array('empty' => '', 'agent' => strtolower(spiderspro_agent()))
	);
	$have = array_change_key_case(array_fill_keys(array_keys($bots), true));
	$found = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$token = rtrim(trim($row['user_agent']), '/ ');
		$name = spiderspro_bi_name($token);
		$key = strtolower($name);
		if (strlen($name) < 2 || $key === 'unknown' || isset($have[$key]) || ($admin && !isset($wanted[$key])))
			continue;
		// "Googlebot-News" is Googlebot to Bot Insights, with its DNS check and any limit. It has to stay that way.
		foreach ($bots as $bot => $info)
			if (preg_match('/(?<![a-z0-9])' . preg_quote($info[1] === null ? (string) $bot : $info[1], '/') . '(?![a-z0-9])/i', $token))
				continue 2;
		$have[$key] = true;
		$found[$key] = array($name, array(spiderspro_bi_type($row['spiderspro_type'], $token), $token === $name ? null : $token, array()));
	}
	$smcFunc['db_free_result']($request);

	if ($admin)
	{
		// Its settings page has five fields for each crawler, and PHP drops whatever is over its limit without a word.
		$room = max(0, (int) floor(((int) ini_get('max_input_vars') ?: 1000) * 0.9 / 5) - 20 - count($bots));
		$found = array_slice(array_intersect_key(array_replace(array_intersect_key($wanted, $found), $found), $found), 0, $room, true);
	}
	foreach ($found as $item)
		$bots[$item[0]] = $item[1];
}

/**
 * New bots that are waiting for a name.
 *
 * @return array array(how many, their visits)
 */
function spiderspro_waiting()
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), COALESCE(SUM(hits), 0)
		FROM {db_prefix}spiderspro_unknown
		WHERE ignored = 0',
		array()
	);
	$row = array_map('intval', $smcFunc['db_fetch_row']($request));
	$smcFunc['db_free_result']($request);
	return $row;
}

/** A line on the pages of Bot Insights and Skull SEO, when there are new bots to name. */
function spiderspro_pointer($area)
{
	global $context, $txt, $scripturl;

	list ($count) = spiderspro_waiting();
	if (!$count)
		return;
	loadTemplate('SpidersPro');
	loadCSSFile('spiders-pro.css', array('default_theme' => true, 'minimize' => true), 'spiderspro');
	$context['spiderspro_pointer'] = sprintf($txt[$area === 'skullseo' ? 'spiderspro_pointer_seo' : 'spiderspro_pointer_bi'], comma_format($count), $scripturl . '?action=admin;area=spiderspro');
	$context['template_layers'][] = 'spiderspro_pointer';
}
