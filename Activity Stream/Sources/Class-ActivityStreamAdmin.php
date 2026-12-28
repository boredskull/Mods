<?php

/**
 * Activity Stream: settings, permissions, deleted members and credits.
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
if (class_exists('ActivityStream_Admin', false))
	return;

require_once(__DIR__ . '/Class-ActivityStream.php');

class ActivityStream_Admin
{
	/**
	 * Admin > Configuration > Modification Settings > Activity Stream
	 */
	public static function adminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('ActivityStream');

		$admin_areas['config']['areas']['modsettings']['subsections']['activitystream'] = array($txt['as_title']);

		// The old page (1.1.1 and earlier): hidden, only sends old links on.
		$admin_areas['config']['areas']['activitystream'] = array(
			'label' => $txt['as_title'],
			'function' => 'ActivityStream_Admin::redirectOldAdmin',
			'permission' => array('admin_forum'),
			'hidden' => true,
		);
	}

	public static function modifyModifications(&$subActions)
	{
		$subActions['activitystream'] = 'ActivityStream_Admin::adminSettings';
	}

	/**
	 * Lets the admin search find these settings.
	 */
	public static function adminSearch(&$language_files, &$include_files, &$settings_search)
	{
		$language_files[] = 'ActivityStream';
		$settings_search[] = array('ActivityStream_Admin::adminSettings', 'area=modsettings;sa=activitystream');
	}

	/**
	 * Old bookmarks to action=admin;area=activitystream go to the new place.
	 */
	public static function redirectOldAdmin()
	{
		redirectexit('action=admin;area=modsettings;sa=activitystream');
	}

	protected static function configVars($boards = array())
	{
		global $txt;

		return array(
			array('check', 'as_enabled'),
			array('check', 'as_show_menu'),
			array('text', 'as_menu_label', 'subtext' => $txt['as_menu_label_desc']),
			'',
			array('check', 'as_type_topics'),
			array('check', 'as_type_replies'),
			array('check', 'as_type_likes', 'subtext' => $txt['as_type_likes_desc']),
			array('check', 'as_type_members', 'subtext' => $txt['as_type_members_desc']),
			'',
			array('int', 'as_per_page', 'min' => 5, 'max' => 100),
			array('int', 'as_popular_days', 'min' => 1, 'max' => 90, 'postinput' => $txt['as_days']),
			array('int', 'as_max_streams', 'min' => 0, 'max' => 50, 'subtext' => $txt['as_max_streams_desc']),
			array('select', 'as_exclude_boards', $boards, 'multiple' => true, 'subtext' => $txt['as_exclude_boards_desc']),
		);
	}

	public static function adminSettings($return_config = false)
	{
		global $context, $txt, $sourcedir, $scripturl, $smcFunc;

		loadLanguage('ActivityStream');

		// The admin search only needs the list of settings.
		if ($return_config)
			return self::configVars();

		isAllowedTo('admin_forum');
		require_once($sourcedir . '/ManageServer.php');

		$boards = array();
		$request = $smcFunc['db_query']('', '
			SELECT b.id_board, b.name, c.name AS cat_name
			FROM {db_prefix}boards AS b
				LEFT JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
			ORDER BY c.cat_order, b.board_order',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$boards[(int) $row['id_board']] = $row['cat_name'] . ' › ' . $row['name'];
		$smcFunc['db_free_result']($request);

		$config_vars = self::configVars($boards);

		$context['page_title'] = $txt['as_title'];
		$context['post_url'] = $scripturl . '?action=admin;area=modsettings;sa=activitystream;save';
		$context['settings_title'] = $txt['as_title'];

		// The description under the Modification Settings tabs.
		if (!empty($context['admin_menu_name']))
			$context[$context['admin_menu_name']]['tab_data']['tabs']['activitystream'] = array('description' => $txt['as_admin_desc']);

		if (isset($_GET['save']))
		{
			checkSession();

			$_POST['as_per_page'] = max(5, min(100, isset($_POST['as_per_page']) ? (int) $_POST['as_per_page'] : 25));
			$_POST['as_popular_days'] = max(1, min(90, isset($_POST['as_popular_days']) ? (int) $_POST['as_popular_days'] : 7));
			$_POST['as_max_streams'] = max(0, min(50, isset($_POST['as_max_streams']) ? (int) $_POST['as_max_streams'] : 10));
			$_POST['as_menu_label'] = $smcFunc['substr'](trim(strip_tags(isset($_POST['as_menu_label']) ? (string) $_POST['as_menu_label'] : '')), 0, 30);
			// Save the board list ourselves, as a JSON array of real board
			// IDs, rather than relying on how SMF stores multiple selects.
			$excluded = array_values(array_intersect(ActivityStream::idList(isset($_POST['as_exclude_boards']) ? (array) $_POST['as_exclude_boards'] : array()), array_keys($boards)));
			unset($_POST['as_exclude_boards']);
			$save_vars = array_values(array_filter($config_vars, function ($v)
			{
				return !is_array($v) || !isset($v[1]) || $v[1] !== 'as_exclude_boards';
			}));
			saveDBSettings($save_vars);
			updateSettings(array('as_exclude_boards' => json_encode($excluded)));
			$_SESSION['adm-save'] = true;
			redirectexit('action=admin;area=modsettings;sa=activitystream');
		}

		prepareDBSettingContext($config_vars);
		// Show the saved selection however it was stored.
		if (isset($context['config_vars']['as_exclude_boards']))
			$context['config_vars']['as_exclude_boards']['value'] = ActivityStream::adminExcludedBoards();
		$context['sub_template'] = 'show_settings';
	}

	public static function loadPermissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups = array(), &$hiddenPermissions = array(), &$relabelPermissions = array())
	{
		loadLanguage('ActivityStream');
		$permissionList['membergroup']['as_view'] = array(false, 'general');
		$permissionList['membergroup']['as_follow'] = array(false, 'general');
	}

	public static function illegalGuestPermissions()
	{
		global $context;

		$context['non_guest_permissions'][] = 'as_follow';
	}

	public static function deleteMembers($users)
	{
		global $smcFunc;

		$users = array_filter(array_map('intval', (array) $users));
		if (empty($users))
			return;

		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}as_follows
			WHERE id_member IN ({array_int:users})
				OR id_followed IN ({array_int:users})',
			array('users' => $users)
		);

		foreach (array('as_streams', 'as_prefs') as $table)
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}' . $table . '
				WHERE id_member IN ({array_int:users})',
				array('users' => $users)
			);
	}

	public static function credits()
	{
		global $context, $txt;

		loadLanguage('ActivityStream');
		$context['copyrights']['mods'][] = sprintf($txt['as_credits'], ActivityStream::VERSION);
	}
}
