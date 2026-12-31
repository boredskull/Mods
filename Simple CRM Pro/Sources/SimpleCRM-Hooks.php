<?php
/**
 * Simple CRM Pro: its places in the rest of the forum.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Adds the CRM's own pages.
 *
 * @param array $actions The forum's actions
 */
function bscr_actions(&$actions)
{
	$actions['crm'] = array('SimpleCRM-Pages.php', 'bscr_main');
}

/**
 * Adds a menu button for staff.
 *
 * @param array $buttons The main menu
 */
function bscr_menu_buttons(&$buttons)
{
	global $scripturl, $txt;

	if (!allowedTo('bscr_view'))
		return;

	loadLanguage('SimpleCRMMenu');
	$button = array('crm' => array('title' => $txt['bscr_menu'], 'href' => $scripturl . '?action=crm', 'show' => true, 'icon' => 'members', 'sub_buttons' => array()));
	$place = array_search('search', array_keys($buttons), true);
	$place = $place === false ? count($buttons) : $place + 1;
	$buttons = array_slice($buttons, 0, $place, true) + $button + array_slice($buttons, $place, null, true);
}

/**
 * Adds the settings page to the admin menu.
 *
 * @param array $areas The admin menu
 */
function bscr_admin_areas(&$areas)
{
	global $txt;

	loadLanguage('SimpleCRMMenu');
	$areas['config']['areas']['simplecrm'] = array(
		'label' => $txt['bscr_title'],
		'file' => 'SimpleCRM-Admin.php',
		'function' => 'bscr_admin',
		'icon' => 'members',
		'permission' => array('admin_forum'),
	);
}

/**
 * Adds the permissions.
 *
 * @param array $groups The permission groups
 * @param array $list The permissions
 */
function bscr_load_permissions(&$groups, &$list)
{
	loadLanguage('SimpleCRMMenu');
	foreach (array('bscr_view', 'bscr_edit', 'bscr_manage') as $permission)
		$list['membergroup'][$permission] = array(false, 'maintenance');
}

/**
 * They open people's personal details, so only a full admin can hand them out.
 */
function bscr_illegal_permissions()
{
	global $context;

	if (!allowedTo('admin_forum'))
		array_push($context['illegal_permissions'], 'bscr_view', 'bscr_edit', 'bscr_manage');
}

/**
 * Guests can never have them.
 */
function bscr_illegal_guest_permissions()
{
	global $context;

	array_push($context['non_guest_permissions'], 'bscr_view', 'bscr_edit', 'bscr_manage');
}

/**
 * Loads the words for the help popups.
 */
function bscr_helpadmin()
{
	loadLanguage('SimpleCRMMenu');
}

/**
 * Adds the mod to the credits page.
 */
function bscr_credits()
{
	global $context, $sourcedir, $txt;

	require_once($sourcedir . '/SimpleCRM.php');
	loadLanguage('SimpleCRMMenu');
	$context['credits_modifications'][] = sprintf($txt['bscr_credits'], BSCR_VERSION);
}

/**
 * Deals with the contacts of members whose accounts are deleted.
 *
 * @param array $users Their ids
 */
function bscr_delete_members($users)
{
	global $modSettings, $sourcedir;

	require_once($sourcedir . '/SimpleCRM.php');
	$keep = $modSettings['bscr_member_gone'] ?? 'bin';
	foreach (bscr_rows('
		SELECT *
		FROM {db_prefix}bscr_contacts
		WHERE id_member IN ({array_int:users})',
		array(
			'users' => array_map('intval', $users),
		)
	) as $contact)
	{
		bscr_change('contact', $contact, array('id_member' => 0), true);
		if ($keep !== 'keep' && !$contact['deleted'])
			bscr_bin('contact', $contact);
	}
}
