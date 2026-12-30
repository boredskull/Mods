<?php
/**
 * Salesforce Integration: its places in the menus, permissions and credits.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.5.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Adds a Salesforce section to the admin menu.
 *
 * It has a section of its own because the Configuration section is only for
 * full admins, and this can be handed to other groups.
 *
 * @param array $areas The admin menu
 */
function bssf_admin_areas(&$areas)
{
	global $txt;

	loadLanguage('SalesforceMenu');
	$areas['bssf'] = array(
		'title' => $txt['bssf_menu'],
		'permission' => array('bssf_manage'),
		'areas' => array(
			'salesforce' => array(
				'label' => $txt['bssf_title'],
				'file' => 'Salesforce-Admin.php',
				'function' => 'bssf_admin',
				'icon' => 'modifications',
				'permission' => array('bssf_manage'),
				'subsections' => array(
					'overview' => array($txt['bssf_overview']),
					'settings' => array($txt['settings']),
					'connection' => array($txt['bssf_connection'], 'admin_forum'),
					'members' => array($txt['bssf_members']),
					'mapping' => array($txt['bssf_mapping']),
					'log' => array($txt['bssf_log']),
				),
			),
		),
	);
}

/**
 * Shows the Admin button to groups that can only manage this.
 *
 * @param array $buttons The main menu
 */
function bssf_menu_buttons(&$buttons)
{
	if (isset($buttons['admin']) && allowedTo('bssf_manage'))
		$buttons['admin']['show'] = true;
}

/**
 * Adds the permission to the membergroup permissions page.
 *
 * @param array $groups The permission groups
 * @param array $list The permissions
 */
function bssf_load_permissions(&$groups, &$list)
{
	loadLanguage('SalesforceMenu');
	$list['membergroup']['bssf_manage'] = array(false, 'maintenance');
}

/**
 * Only a full admin can hand the permission out.
 */
function bssf_illegal_permissions()
{
	global $context;

	if (!allowedTo('admin_forum'))
		$context['illegal_permissions'][] = 'bssf_manage';
}

/**
 * Guests can never have it.
 */
function bssf_illegal_guest_permissions()
{
	global $context;

	$context['non_guest_permissions'][] = 'bssf_manage';
}

/**
 * Loads the words for the help popups.
 */
function bssf_helpadmin()
{
	loadLanguage('SalesforceMenu');
}

/**
 * Adds the mod to the credits page.
 */
function bssf_credits()
{
	global $context, $sourcedir, $txt;

	require_once($sourcedir . '/Salesforce.php');
	loadLanguage('SalesforceMenu');
	$context['credits_modifications'][] = sprintf($txt['bssf_credits'], BSSF_VERSION);
}

/**
 * Tidies up once a day.
 */
function bssf_daily()
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssf_log
		WHERE logged < {int:month}',
		array(
			'month' => time() - 2592000,
		)
	);
}

/**
 * Forgets members whose accounts are deleted.
 *
 * @param array $users Their ids
 */
function bssf_delete_members($users)
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssf_links
		WHERE kind = {string:kind}
			AND local_id IN ({array_int:members})',
		array(
			'kind' => 'member',
			'members' => $users,
		)
	);
}
