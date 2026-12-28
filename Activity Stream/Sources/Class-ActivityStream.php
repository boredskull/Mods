<?php

/**
 * Activity Stream for SMF 2.1
 *
 * A forum-wide timeline: new topics, replies, likes and new members, with
 * member following, ready-made tabs (All, Following, Popular, My activity)
 * and custom streams members can build and save. Everything respects board
 * access, approval, ignored boards and ignored members.
 *
 * Other mods can add their own item types with these hooks:
 *   integrate_activity_stream_types (&$types)   key => label
 *   integrate_activity_stream_fetch (&$items, $config, $before, $limit)
 *     Append items as: array('type' => key, 'time' => int,
 *     'key' => unique string, 'actor' => id_member, 'html' => safe HTML line,
 *     'snippet' => safe HTML (optional))
 *
 * This file is loaded on every page, so it only has what every page needs. The
 * streams are in Class-ActivityStreamPages.php and the settings in
 * Class-ActivityStreamAdmin.php.
 *
 * @package ActivityStream
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

// While the Package Manager upgrades from an older version, that version's
// class is already loaded.
if (class_exists('ActivityStream', false))
	return;

class ActivityStream
{
	const VERSION = '1.2.1';
	const MAX_FOLLOWS = 500;

	public static function enabled()
	{
		global $modSettings;

		return !empty($modSettings['as_enabled']);
	}

	public static function canView()
	{
		return self::enabled() && allowedTo('as_view');
	}

	public static function canCustomise()
	{
		global $user_info;

		return self::enabled() && empty($user_info['is_guest']) && allowedTo('as_follow');
	}

	/**
	 * Board IDs from a stored setting, whatever form it was saved in:
	 * a JSON array (what this mod writes), a JSON object, a comma list,
	 * or an array.
	 */
	public static function idList($raw)
	{
		if (is_array($raw))
			$list = $raw;
		elseif (!is_string($raw) || trim($raw) === '')
			$list = array();
		else
		{
			$list = json_decode($raw, true);
			if (!is_array($list))
				$list = preg_split('~\s*,\s*~', trim($raw, " \t\n\r[]{}"));
		}

		$out = array();
		foreach ($list as $v)
			if (is_scalar($v) && (int) $v > 0)
				$out[(int) $v] = (int) $v;

		return array_values($out);
	}

	/**
	 * Boards the admin excluded (not counting the recycle bin).
	 */
	public static function adminExcludedBoards()
	{
		global $modSettings;

		return self::idList(isset($modSettings['as_exclude_boards']) ? $modSettings['as_exclude_boards'] : '');
	}

	public static function excludedBoards()
	{
		global $modSettings;

		$boards = self::adminExcludedBoards();

		if (!empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']))
			$boards[] = (int) $modSettings['recycle_board'];

		return array_values(array_unique(array_filter($boards)));
	}

	public static function following($id_member)
	{
		global $smcFunc;

		static $cache = array();

		$id_member = (int) $id_member;
		if (isset($cache[$id_member]))
			return $cache[$id_member];

		$ids = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_followed
			FROM {db_prefix}as_follows
			WHERE id_member = {int:me}',
			array('me' => $id_member)
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		return $cache[$id_member] = $ids;
	}

	public static function actions(&$actionArray)
	{
		$actionArray['activity'] = array('Class-ActivityStreamPages.php', 'ActivityStream_Pages::action');
	}

	public static function menuButtons(&$buttons)
	{
		global $txt, $scripturl, $modSettings, $smcFunc;

		if (!self::enabled() || empty($modSettings['as_show_menu']) || !allowedTo('as_view'))
			return;

		self::loadLabels();

		$button = array(
			'activity' => array(
				'title' => !empty($modSettings['as_menu_label']) ? $smcFunc['htmlspecialchars']($modSettings['as_menu_label'], ENT_QUOTES) : $txt['as_menu'],
				'href' => $scripturl . '?action=activity',
				'show' => true,
				'icon' => 'posts',
			),
		);

		$pos = array_search('home', array_keys($buttons), true);
		$buttons = $pos === false
			? $button + $buttons
			: array_slice($buttons, 0, $pos + 1, true) + $button + array_slice($buttons, $pos + 1, null, true);
	}

	/**
	 * The words needed outside our own pages are in a small file of their own.
	 * Translations that don't have one use the full file.
	 */
	protected static function loadLabels()
	{
		global $user_info, $settings;

		$language = isset($user_info['language']) ? $user_info['language'] : 'english';
		loadLanguage(is_file($settings['default_theme_dir'] . '/languages/ActivityStreamMenu.' . $language . '.php') ? 'ActivityStreamMenu' : 'ActivityStream');
	}

	public static function profileAreas(&$profile_areas)
	{
		global $txt;

		if (!self::enabled())
			return;

		self::loadLabels();

		$profile_areas['info']['areas']['activity'] = array(
			'label' => $txt['as_profile_label'],
			'file' => 'Class-ActivityStreamPages.php',
			'function' => 'ActivityStream_Pages::profileArea',
			'icon' => 'members',
			// SMF lets people in if they have any of the permissions listed,
			// so ours can't go with profile_view. They need both.
			'enabled' => allowedTo('as_view'),
			'permission' => array(
				'own' => 'is_not_guest',
				'any' => 'profile_view',
			),
		);
	}

	/**
	 * Who's Online: "Viewing the Activity Stream".
	 */
	public static function whosOnline($actions)
	{
		global $txt, $scripturl;

		if (empty($actions['action']) || $actions['action'] !== 'activity' || !allowedTo('as_view'))
			return '';

		self::loadLabels();

		return sprintf($txt['as_whos_online'], $scripturl . '?action=activity');
	}

	/**
	 * Everything else is in Class-ActivityStreamPages.php, loaded when it's
	 * needed.
	 */
	public static function __callStatic($name, $arguments)
	{
		require_once(__DIR__ . '/Class-ActivityStreamPages.php');

		if (static::class === 'ActivityStream_Pages' || !is_callable(array('ActivityStream_Pages', $name)) || !method_exists('ActivityStream_Pages', $name))
			throw new BadMethodCallException('ActivityStream::' . $name . '() does not exist');

		return call_user_func_array(array('ActivityStream_Pages', $name), $arguments);
	}
}
