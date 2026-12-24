<?php
/**
 * Bot Insights - the part every request needs: is this a crawler? The rest is only loaded if it is.
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */

if (!defined('SMF'))
	die('No direct access...');

define('BI_VERSION', '1.4.1');

/** Something from here is in every user agent that BotInsights-Track.php knows. Browsers have none of it. */
const BI_HINT = '~bot|crawl|spider|slurp|scrapy|fetcher|google(?:other|-)|-google|yeti|-ai\b|-user\b|-agent\b|-index\b|meta-|facebookexternal|barkrowler|bingpreview|bluesky|whatsapp|mastodon|curl/|wget/|python|aiohttp|go-http|java/|libwww|http-?client|okhttp|axios|node-fetch|headless~i';

/** Load one of the other files. */
function bi_load($part)
{
	global $sourcedir;
	require_once($sourcedir . '/BotInsights-' . $part . '.php');
}

/**
 * Crawler categories, in display order.
 *
 * @return array
 */
function bi_types()
{
	return array('search', 'training', 'ai_search', 'ai_user', 'seo', 'social', 'other');
}

/** Category of a crawler name, also for names no longer in the list. Skull SEO uses this too. */
function bi_type($bot)
{
	bi_load('Track');
	$bots = bi_bots();
	return isset($bots[$bot]) ? $bots[$bot][0] : 'other';
}

/** Hook: integrate_user_info. Runs once SMF knows who is asking, before anything else is loaded. */
function bi_user_info()
{
	global $modSettings, $user_info, $sourcedir, $maintenance;

	// If the admin has to give their password again, SMF writes everything that was posted into that page. Not this.
	if (isset($_POST['bi_cf_token']))
	{
		$GLOBALS['bi_cf_typed'] = $_POST['bi_cf_token'];
		if ($_POST['bi_cf_token'] !== '')
			$_POST['bi_cf_lost'] = '1';
		unset($_POST['bi_cf_token'], $_REQUEST['bi_cf_token']);
	}

	if (empty($user_info['is_guest']) || !empty($modSettings['bi_disabled']) || SMF !== 1 || !in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true))
		return;
	$ua = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 1024);
	if (trim($ua) !== '' && !preg_match(BI_HINT, $ua) && empty($modSettings['integrate_bi_bots']) && (empty($modSettings['bi_custom']) || $modSettings['bi_custom'] === '[]'))
		return;

	bi_load('Track');
	$bot = bi_identify($ua);
	if ($bot === '')
		return;
	$GLOBALS['bi_bot'] = $bot;
	// SMF sends attachments without loading the theme.
	if (($_REQUEST['action'] ?? '') === 'dlattach' && empty($maintenance))
		bi_request();
	else
		// First in line, so that it also counts visits which other mods answer early.
		$modSettings['integrate_pre_load_theme'] = '$sourcedir/BotInsights-Track.php|bi_request' . (empty($modSettings['integrate_pre_load_theme']) ? '' : ',' . $modSettings['integrate_pre_load_theme']);
}
