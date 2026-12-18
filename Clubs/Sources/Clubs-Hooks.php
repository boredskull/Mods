<?php

/**
 * Clubs: the part that runs on every page.
 *
 * Adds the menu button, hides the Clubs category on the board index, and spots club boards.
 * Kept small so that the rest of the forum doesn't have to load the whole of Clubs.
 *
 * @package Clubs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (!defined('SMF'))
	die('No direct access...');

// Anything that uses the main class, including other mods, gets it when it's first needed.
spl_autoload_register(function ($class)
{
	if ($class === 'Clubs')
		require_once(__DIR__ . '/Clubs.php');
	elseif ($class === 'Clubs_Pages')
		require_once(__DIR__ . '/Clubs-Pages.php');
});

class Clubs_Hooks
{
	const VERSION = '1.2.0';

	public static function actions(&$actionArray)
	{
		$actionArray['clubs'] = array('Clubs-Pages.php', 'Clubs_Pages::action');
	}

	public static function menuButtons(&$buttons)
	{
		global $modSettings, $txt, $scripturl;

		if (empty($modSettings['clubs_enabled']) || (isset($modSettings['clubs_show_menu']) && empty($modSettings['clubs_show_menu'])))
			return;

		loadLanguage('Clubs');

		$button = array('clubs' => array(
			'title' => $txt['clubs_menu'],
			'href' => $scripturl . '?action=clubs',
			'show' => allowedTo('clubs_view'),
			'icon' => 'members',
		));

		$keys = array_keys($buttons);
		$after = in_array('activity', $keys, true) ? 'activity' : 'home';
		$pos = array_search($after, $keys, true);
		$buttons = $pos === false ? $button + $buttons : array_slice($buttons, 0, $pos + 1, true) + $button + array_slice($buttons, $pos + 1, null, true);
	}

	/**
	 * integrate_load_theme: show the club header above club boards and topics.
	 */
	public static function loadTheme()
	{
		global $board, $modSettings, $user_info;

		// Finish an upgrade the package manager couldn't run (see Clubs::runUpgrades()).
		if (!empty($user_info['is_admin']) && (!isset($modSettings['clubs_upgraded']) || $modSettings['clubs_upgraded'] !== self::VERSION))
			Clubs::runUpgrades();

		if (empty($modSettings['clubs_enabled']) || empty($board) || isset($_REQUEST['xml']) || isset($_REQUEST['api']))
			return;

		$action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
		if ($action !== '' && $action !== 'post')
			return;

		// The list of club boards is kept with SMF's settings, so other boards cost nothing.
		$map = empty($modSettings['clubs_board_map']) ? Clubs::boardMap() : json_decode($modSettings['clubs_board_map'], true);
		if (isset($map[(int) $board]))
			Clubs::boardHeader((int) $map[(int) $board]);
	}

	/**
	 * integrate_mark_read_button runs on the board index after the
	 * categories are built; use it to hide the Clubs category there.
	 */
	public static function boardIndex()
	{
		global $context, $modSettings;

		if (empty($modSettings['clubs_enabled']) || (isset($modSettings['clubs_hide_index']) && empty($modSettings['clubs_hide_index'])))
			return;

		$cat = isset($modSettings['clubs_category']) ? (int) $modSettings['clubs_category'] : 0;
		if ($cat > 0 && isset($context['categories'][$cat]))
			unset($context['categories'][$cat]);
	}
}
