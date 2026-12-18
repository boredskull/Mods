<?php

/**
 * Event Manager: what every page needs.
 *
 * The rest is in EventManager.php, loaded when there's an event to show or change.
 *
 * @package EventManager
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

spl_autoload_register(function ($class)
{
	if ($class === 'EM')
		require_once(__DIR__ . '/EventManager.php');
});

class EM_Hooks
{
	const VERSION = '1.3.0';

	public static function enabled()
	{
		global $modSettings;

		return !empty($modSettings['em_enabled']) && !empty($modSettings['cal_enabled']);
	}

	public static function setting($key, $default = 0)
	{
		global $modSettings;

		return isset($modSettings['em_' . $key]) ? $modSettings['em_' . $key] : $default;
	}

	public static function actions(&$actionArray)
	{
		$actionArray['events'] = array('EventManager-Pages.php', 'EM_Pages::action');
	}

	public static function menuButtons(&$buttons)
	{
		global $txt, $scripturl, $user_info, $settings;

		if (!self::enabled() || !self::setting('show_menu', 1) || !allowedTo('calendar_view'))
			return;

		// Every page needs this one word, so it's in a file of its own. Translations without one use the full file.
		$language = isset($user_info['language']) ? $user_info['language'] : 'english';
		loadLanguage(is_file($settings['default_theme_dir'] . '/languages/EventManagerMenu.' . $language . '.php') ? 'EventManagerMenu' : 'EventManager');

		$button = array('events' => array(
			'title' => $txt['em_menu'],
			'href' => $scripturl . '?action=events',
			'show' => true,
			'icon' => 'calendar',
		));

		// Next to the calendar button when there is one.
		$keys = array_keys($buttons);
		$after = in_array('calendar', $keys, true) ? 'calendar' : 'home';
		$pos = array_search($after, $keys, true);
		$buttons = $pos === false ? $button + $buttons : array_slice($buttons, 0, $pos + 1, true) + $button + array_slice($buttons, $pos + 1, null, true);
	}

	/**
	 * integrate_display_message_list: RSVP panel above topics that have events.
	 */
	public static function displayMessageList(&$messages, &$posters)
	{
		global $context, $modSettings;

		if (!self::enabled() || !self::setting('topic_panel', 1) || isset($_REQUEST['xml']) || !allowedTo('calendar_view'))
			return;

		// SMF has already looked for events, unless it's been told not to show them in topics.
		if (!empty($modSettings['cal_showInTopic']) && empty($context['linked_calendar_events']))
			return;

		EM::topicPanels((int) $context['current_topic']);
	}

	/**
	 * Only for the pages that use them. They're separate from SMF's combined files, which
	 * would otherwise be different on these pages and have to be downloaded again.
	 */
	public static function loadAssets()
	{
		loadCSSFile('eventmanager.css', array('minimize' => false, 'seed' => self::VERSION), 'smf_eventmanager');
		loadJavaScriptFile('eventmanager.js', array('minimize' => false, 'defer' => true, 'seed' => self::VERSION), 'smf_eventmanager');
	}

	/**
	 * integrate_fetch_alerts: the text of our alerts is in our language file.
	 */
	public static function fetchAlerts(&$alerts, &$formats = array())
	{
		loadLanguage('EventManager');
	}

	/**
	 * integrate_remove_event: a calendar event was deleted, so its registrations go too.
	 */
	public static function removeEvent($id_event)
	{
		global $smcFunc;

		foreach (array('em_registrations', 'em_events', 'em_reminders') as $table)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE id_event = {int:event}', array('event' => (int) $id_event));
	}
}
