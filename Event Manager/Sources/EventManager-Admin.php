<?php

/**
 * Event Manager: settings page, permissions and credits.
 *
 * @package EventManager
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/EventManager-Hooks.php');

class EM_Admin
{
	public static function adminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('EventManager');

		$admin_areas['config']['areas']['eventmanager'] = array(
			'label' => $txt['em_title'],
			'file' => 'EventManager-Admin.php',
			'function' => 'EM_Admin::admin',
			'icon' => 'calendar',
			'permission' => array('admin_forum'),
		);
	}

	public static function loadPermissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups = array(), &$hiddenPermissions = array(), &$relabelPermissions = array())
	{
		loadLanguage('EventManager');
		$permissionList['membergroup']['em_register'] = array(false, 'calendar');
		$permissionList['membergroup']['em_manage_any'] = array(false, 'calendar');
	}

	public static function illegalGuestPermissions()
	{
		global $context;

		$context['non_guest_permissions'][] = 'em_register';
		$context['non_guest_permissions'][] = 'em_manage_any';
	}

	public static function credits()
	{
		global $context, $txt;

		loadLanguage('EventManager');
		$context['copyrights']['mods'][] = sprintf($txt['em_credits'], EM_Hooks::VERSION);
	}

	public static function admin()
	{
		global $context, $txt, $sourcedir, $scripturl;

		isAllowedTo('admin_forum');
		require_once($sourcedir . '/ManageServer.php');
		loadLanguage('EventManager');

		$visibility = array();
		foreach (EM::$visibility as $v)
			$visibility[$v] = $txt['em_visibility_' . $v];

		$config_vars = array(
			array('check', 'em_enabled', 'subtext' => $txt['em_enabled_desc']),
			array('check', 'em_show_menu'),
			array('check', 'em_topic_panel', 'subtext' => $txt['em_topic_panel_desc']),
			array('check', 'em_feeds', 'subtext' => $txt['em_feeds_desc']),
			'',
			array('title', 'em_defaults_title'),
			array('check', 'em_default_enabled', 'subtext' => $txt['em_default_enabled_desc']),
			array('int', 'em_default_capacity', 'min' => 0, 'subtext' => $txt['em_default_capacity_desc']),
			array('check', 'em_default_waitlist'),
			array('check', 'em_default_maybe'),
			array('select', 'em_default_visibility', $visibility),
			array('text', 'em_default_reminders', 'subtext' => $txt['em_default_reminders_desc']),
			'',
			array('title', 'em_notify_title'),
			array('check', 'em_alerts'),
			array('check', 'em_reminder_email'),
			array('check', 'em_reminder_maybe'),
		);

		$context['page_title'] = $txt['em_title'];
		$context['post_url'] = $scripturl . '?action=admin;area=eventmanager;save';
		$context['settings_title'] = $txt['em_title'];
		$context['settings_message'] = empty($GLOBALS['modSettings']['cal_enabled']) ? '<div class="errorbox">' . $txt['em_calendar_off'] . '</div>' : $txt['em_admin_desc'];

		if (isset($_GET['save']))
		{
			checkSession();
			$_POST['em_default_capacity'] = max(0, (int) ($_POST['em_default_capacity'] ?? 0));
			$_POST['em_default_reminders'] = EM::cleanReminders($_POST['em_default_reminders'] ?? '');
			saveDBSettings($config_vars);
			$_SESSION['adm-save'] = true;
			redirectexit('action=admin;area=eventmanager');
		}

		prepareDBSettingContext($config_vars);
		$context['sub_template'] = 'show_settings';
	}
}
