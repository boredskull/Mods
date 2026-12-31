<?php
/**
 * Salesforce Integration: its places in the menus, permissions and credits.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.6.0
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
					'queue' => array($txt['bssf_queue']),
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

	foreach (array('bssf_links', 'bssf_queue') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE kind = {string:kind}
				AND local_id IN ({array_int:members})',
			array(
				'kind' => 'member',
				'members' => $users,
			)
		);
}

/**
 * Whether changes to members should be queued.
 *
 * @return bool
 */
function bssf_sending_members()
{
	global $modSettings, $sourcedir;

	if (empty($modSettings['bssf_enabled']) || empty($modSettings['bssf_connected']) || !in_array($modSettings['bssf_member_object'] ?? '', array('Contact', 'Lead'), true))
		return false;

	require_once($sourcedir . '/Salesforce.php');
	return true;
}

/**
 * Queues members by their usernames.
 *
 * @param array $names Usernames
 */
function bssf_enqueue_names($names)
{
	bssf_enqueue('member', array_column(bssf_rows('
		SELECT id_member
		FROM {db_prefix}members
		WHERE member_name IN ({array_string:names})',
		array(
			'names' => $names,
		)
	), 'id_member'));
}

/**
 * Queues someone whose account has just been activated.
 *
 * @param string $name Their username
 */
function bssf_activate($name)
{
	if (bssf_sending_members())
		bssf_enqueue_names(array($name));
}

/**
 * Queues members when a detail that might be sent changes.
 *
 * @param array $names Their usernames
 * @param string $what What changed
 */
function bssf_change_member($names, $what)
{
	if ($names && in_array($what, array('member_name', 'real_name', 'email_address', 'id_group', 'birthdate', 'website_url'), true) && bssf_sending_members())
		bssf_enqueue_names($names);
}

/**
 * Queues someone who has saved their profile, for their custom fields.
 *
 * @param array $vars What's being saved
 * @param array $errors What was wrong
 * @param int $id The member
 */
function bssf_profile_save($vars, $errors, $id)
{
	if (empty($errors) && bssf_sending_members())
		bssf_enqueue('member', array($id));
}

/**
 * The scheduled task's name and description.
 */
function bssf_scheduled_tasks()
{
	loadLanguage('SalesforceMenu');
}
