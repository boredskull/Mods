<?php

/**
 * Topic Peek for SMF 2.1
 *
 * The part every page loads: hooks, and the button on topic lists. The
 * preview itself is in TopicPeekView.php, the settings in TopicPeekAdmin.php.
 *
 * @package TopicPeek
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

define('TOPICPEEK_VERSION', '1.1.0');

// The mod ships English strings; keep them available even if forum-wide
// language fallback is disabled. A translated file can override them.
function topicpeek_load_language()
{
	static $loaded = false;
	if (!$loaded)
	{
		loadLanguage('TopicPeek', 'english', false);
		loadLanguage('TopicPeek', '', false);
		$loaded = true;
	}
}

/**
 * integrate_actions: registers ?action=topicpeek, the endpoint the sheet reads from.
 *
 * @param array $actionArray
 */
function topicpeek_actions(&$actionArray)
{
	$actionArray['topicpeek'] = array('TopicPeekView.php', 'topicpeek_endpoint');
}

/**
 * integrate_simple_actions: a peek is JSON, so SMF needn't load the theme's
 * templates or build the menu for it.
 *
 * @param array $simpleActions
 */
function topicpeek_simple_actions(&$simpleActions)
{
	$simpleActions[] = 'topicpeek';
}

/**
 * integrate_pre_log_stats: a peek is not a page view, so it doesn't move the
 * member in Who's Online or count towards the forum's hit stats.
 *
 * @param array $no_stat_actions
 */
function topicpeek_pre_log_stats(&$no_stat_actions)
{
	$no_stat_actions['topicpeek'] = true;
}

/**
 * Is Topic Peek switched on for the current visitor?
 *
 * @return bool
 */
function topicpeek_enabled_for_user()
{
	global $modSettings, $user_info, $options, $settings;

	if (empty($modSettings['topicpeek_enabled']))
		return false;

	if ($user_info['is_guest'] && empty($modSettings['topicpeek_guests']))
		return false;

	// Members can turn it off in Profile > Look and Layout.
	if (!$user_info['is_guest'] && !empty($options['topicpeek_disable']))
		return false;

	// Themes that ship their own topic peek (such as Lattice) keep theirs.
	if (!empty($settings['theme_dir']) && file_exists($settings['theme_dir'] . '/scripts/lattice.js'))
		return false;

	return true;
}

/**
 * Boards the admin excluded from Topic Peek.
 *
 * @return array
 */
function topicpeek_excluded_boards()
{
	global $modSettings;

	if (empty($modSettings['topicpeek_exclude_boards']))
		return array();

	return array_filter(array_map('intval', explode(',', $modSettings['topicpeek_exclude_boards'])));
}

/**
 * integrate_load_theme: loads the CSS, script and sheet template on topic lists.
 */
function topicpeek_load_theme()
{
	global $context, $modSettings, $board, $topic, $user_info;

	// Most pages aren't topic lists, so rule them out before anything else.
	if (empty($modSettings['topicpeek_enabled']) || !empty($topic) || isset($_REQUEST['xml']))
		return;

	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	$on_unread = $action === 'unread' || $action === 'unreadreplies';
	if ($on_unread ? empty($modSettings['topicpeek_unread']) : ($action !== '' || empty($board)))
		return;

	$excluded = topicpeek_excluded_boards();
	if (!$on_unread && in_array((int) $board, $excluded, true))
		return;

	// Only pages that use the normal html and body layers.
	if (empty($context['template_layers']) || !in_array('body', $context['template_layers']) || !topicpeek_enabled_for_user())
		return;

	topicpeek_load_language();
	loadTemplate('TopicPeek');
	loadCSSFile('topicpeek.css', array('minimize' => true), 'topicpeek');
	loadJavaScriptFile('topicpeek.js', array('defer' => true, 'minimize' => true), 'topicpeek');

	$context['template_layers'][] = 'topicpeek';
	$context['topicpeek'] = array(
		'button' => !empty($modSettings['topicpeek_button']) && $modSettings['topicpeek_button'] === 'always' ? 'always' : 'hover',
		'side' => !empty($modSettings['topicpeek_side']) && in_array($modSettings['topicpeek_side'], array('left', 'centre')) ? $modSettings['topicpeek_side'] : 'right',
		'last' => !empty($modSettings['topicpeek_last']),
		'start' => !$user_info['is_guest'] && !empty($modSettings['topicpeek_start']) && $modSettings['topicpeek_start'] === 'unread' ? 'unread' : 'first',
		'tools' => !empty($modSettings['topicpeek_tools']),
		'excluded' => $excluded,
		'unread' => $on_unread,
	);
}

// Decode SMF's escaped display strings for use with textContent.
function topicpeek_plain($value)
{
	return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
