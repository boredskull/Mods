<?php
/**
 * Community Insights for SMF 2.1.x - the small file that loads on every page.
 * Everything else is loaded when it's needed.
 *
 * @package CommunityInsights
 * @author BoredSkull (https://boredskull.net)
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * No longer registered (the language file is now loaded only where needed).
 * Kept as a harmless stub in case an older install left the hook behind.
 */
function ci_load_theme()
{
}

/**
 * The menu word and Who's Online text have a small language file of their own.
 * A translation without one uses its full file.
 */
function ci_load_labels()
{
	global $txt, $user_info, $settings;

	if (isset($txt['ci_title']))
		return;
	$language = isset($user_info['language']) ? $user_info['language'] : 'english';
	if ($language !== 'english' && !is_file($settings['default_theme_dir'] . '/languages/CommunityInsightsMenu.' . $language . '.php')
		&& is_file($settings['default_theme_dir'] . '/languages/CommunityInsights.' . $language . '.php'))
		loadLanguage('CommunityInsights');
	else
		loadLanguage('CommunityInsightsMenu');
}

function ci_actions(&$actionArray)
{
	$actionArray['communityinsights'] = array('CommunityInsights.php', 'CommunityInsightsMain');
}

function ci_menu_buttons(&$buttons)
{
	global $txt, $scripturl, $modSettings, $context;
	if (empty($modSettings['ci_enabled']) || !(allowedTo('admin_forum') || allowedTo('ci_view')))
		return;
	ci_load_labels();

	$button = array(
		'title' => $txt['ci_title'],
		'href' => $scripturl . '?action=communityinsights',
		'show' => true,
		'icon' => 'stats',
		'is_selected' => isset($context['current_action']) && $context['current_action'] === 'communityinsights',
	);

	// Place it after Members (or Search) rather than after Logout.
	$after = isset($buttons['mlist']) ? 'mlist' : (isset($buttons['search']) ? 'search' : null);
	if ($after === null)
	{
		$buttons['communityinsights'] = $button;
		return;
	}

	$new = array();
	foreach ($buttons as $key => $value)
	{
		$new[$key] = $value;
		if ($key === $after)
			$new['communityinsights'] = $button;
	}
	$buttons = $new;
}

function ci_whos_online($actions)
{
	global $txt;
	if (isset($actions['action']) && $actions['action'] === 'communityinsights')
	{
		ci_load_labels();
		return $txt['ci_whoall'];
	}
	return '';
}
