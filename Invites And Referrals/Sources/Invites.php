<?php
/**
 * Invites and Referrals - the small part that loads on every page. The rest loads when it's needed.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

/** integrate_actions */
function bsiv_actions(&$actions)
{
	$actions['invites'] = array('Invites-Pages.php', 'bsiv_main');
}

/** integrate_load_theme: someone arriving through a link. ?invite=CODE goes to the sign-up page, ;ref=CODE works on any page. */
function bsiv_arrive()
{
	global $modSettings, $sourcedir, $user_info;

	if ((!isset($_GET['invite']) && !isset($_GET['ref'])) || empty($modSettings['bsiv_enabled']) || SMF !== 1)
		return;

	require_once($sourcedir . '/Invites-Core.php');
	if ($user_info['is_guest'])
		bsiv_remember(isset($_GET['invite']) ? $_GET['invite'] : $_GET['ref']);
	if (isset($_GET['invite']))
		redirectexit($user_info['is_guest'] ? 'action=signup' : '');
}

/** integrate_menu_buttons */
function bsiv_menu_buttons(&$buttons)
{
	global $modSettings, $scripturl, $txt, $user_info;

	if (empty($modSettings['bsiv_enabled']) || empty($modSettings['bsiv_menu']) || $user_info['is_guest'])
		return;
	$manage = allowedTo('bsiv_manage');
	$top = allowedTo('bsiv_top');
	if (!$manage && !$top && !allowedTo(array('bsiv_link', 'bsiv_invite')))
		return;

	loadLanguage('InvitesMenu');
	$button = array('invites' => array(
		'title' => $txt['bsiv_invites'],
		'href' => $scripturl . '?action=invites',
		'icon' => 'bsiv',
		'show' => true,
		'sub_buttons' => array(
			'bsiv_top' => array(
				'title' => $txt['bsiv_leaderboard'],
				'href' => $scripturl . '?action=invites;sa=top',
				'show' => $top,
				'is_last' => !$manage,
			),
			'bsiv_manage' => array(
				'title' => $txt['bsiv_manage'],
				'href' => $scripturl . '?action=invites;sa=people',
				'show' => $manage,
				'is_last' => true,
			),
		),
	));

	$at = array_search('mlist', array_keys($buttons), true);
	$at = $at === false ? count($buttons) : $at + 1;
	$buttons = array_slice($buttons, 0, $at, true) + $button + array_slice($buttons, $at, null, true);
	addInlineCss('.main_icons.bsiv::before { background: none; content: "\1F48C"; font-size: 13px; line-height: 16px; }');
}

/** integrate_admin_areas */
function bsiv_admin_areas(&$areas)
{
	global $txt;

	loadLanguage('InvitesMenu');
	$areas['config']['areas']['modsettings']['subsections']['invites'] = array($txt['bsiv_name']);
}

/** integrate_modify_modifications */
function bsiv_modifications(&$subActions)
{
	$subActions['invites'] = 'Invites-Manage.php|bsiv_settings';
}

/** integrate_manage_scheduled_tasks and friends read the task's name from here. */
function bsiv_task_names()
{
	loadLanguage('InvitesMenu');
}

/** integrate_load_permissions */
function bsiv_permissions(&$groups, &$list)
{
	loadLanguage('Invites');
	foreach (array('bsiv_link', 'bsiv_invite', 'bsiv_top', 'bsiv_manage') as $permission)
		$list['membergroup'][$permission] = array(false, 'bsiv');
}

/** integrate_load_illegal_guest_permissions */
function bsiv_guest_permissions()
{
	global $context;

	array_push($context['non_guest_permissions'], 'bsiv_link', 'bsiv_invite', 'bsiv_manage');
}

/** integrate_credits */
function bsiv_credits()
{
	global $context, $txt;

	loadLanguage('InvitesMenu');
	$context['copyrights']['mods'][] = sprintf($txt['bsiv_credits'], '1.1.1');
}

/** integrate_pre_profile_areas */
function bsiv_profile_areas(&$areas)
{
	global $modSettings, $txt;

	if (empty($modSettings['bsiv_enabled']))
		return;

	loadLanguage('InvitesMenu');
	$areas['info']['areas']['invites'] = array(
		'label' => $txt['bsiv_referrals'],
		'file' => 'Invites-Pages.php',
		'function' => 'bsiv_profile',
		'icon' => 'members',
		'permission' => array('own' => array('bsiv_link', 'bsiv_invite', 'bsiv_top', 'bsiv_manage'), 'any' => array('bsiv_top', 'bsiv_manage')),
	);
}

/* ---------------------------------------------------------------------------
 * Signing up
 * ------------------------------------------------------------------------- */

/** integrate_load_custom_profile_fields: puts the code box on the sign-up form. */
function bsiv_signup_field($id_member, $area)
{
	global $modSettings, $sourcedir;

	if ($area !== 'register' || empty($modSettings['bsiv_enabled']))
		return;
	require_once($sourcedir . '/Invites-Core.php');
	bsiv_add_field();
}

/** integrate_register_check */
function bsiv_register_check(&$options, &$errors)
{
	global $modSettings, $sourcedir;

	// Staff making an account for someone don't need a code.
	if (empty($modSettings['bsiv_enabled']) || (isset($options['interface']) && $options['interface'] === 'admin'))
		return;
	require_once($sourcedir . '/Invites-Core.php');
	bsiv_check_signup($options, $errors);
}

/** integrate_register: every check has passed and the account is about to be made. */
function bsiv_register(&$options)
{
	if (!empty($options['bsiv']))
		bsiv_reserve($options);
}

/** integrate_register_after */
function bsiv_register_after($options, $id_member)
{
	if (!empty($options['bsiv']))
		bsiv_joined($options, (int) $id_member);
}

/** integrate_activate */
function bsiv_activated($name)
{
	global $modSettings, $sourcedir;

	if (empty($modSettings['bsiv_enabled']))
		return;
	require_once($sourcedir . '/Invites-Core.php');
	bsiv_check_waiting(array(), 0, $name);
}

/** integrate_after_create_post */
function bsiv_posted($message, $topic, $poster)
{
	global $modSettings, $sourcedir;

	if (empty($modSettings['bsiv_enabled']) || empty($modSettings['bsiv_count_posts']) || empty($poster['id']))
		return;
	require_once($sourcedir . '/Invites-Core.php');
	// SMF adds this post to the member's count just after this hook.
	bsiv_check_waiting(array((int) $poster['id']), !empty($poster['update_post_count']) && !empty($message['approved']) ? 1 : 0);
}

/** integrate_delete_members */
function bsiv_delete_members($members)
{
	global $sourcedir;

	require_once($sourcedir . '/Invites-Core.php');
	bsiv_forget_members($members);
}

/* ---------------------------------------------------------------------------
 * Alerts and other BoredSkull mods
 * ------------------------------------------------------------------------- */

/** integrate_fetch_alerts: SMF builds the text from $txt['alert_invites_*']. */
function bsiv_fetch_alerts(&$alerts)
{
	foreach ($alerts as $alert)
		if ($alert['content_type'] === 'invites')
		{
			loadLanguage('InvitesMenu');
			break;
		}
}

/** integrate_alert_types */
function bsiv_alert_types(&$types)
{
	loadLanguage('InvitesMenu');
	$types['bsiv'] = array(
		'bsiv_joined' => array('alert' => 'yes', 'email' => 'never'),
		'bsiv_counted' => array('alert' => 'yes', 'email' => 'never'),
		'bsiv_expiring' => array('alert' => 'yes', 'email' => 'never', 'permission' => array('name' => 'bsiv_invite', 'is_board' => false)),
		'bsiv_held' => array('alert' => 'yes', 'email' => 'never', 'permission' => array('name' => 'bsiv_manage', 'is_board' => false)),
	);
}

/** integrate_viewModLog: the words for this mod's entries in the moderation log. */
function bsiv_modlog()
{
	loadLanguage('InvitesMenu');
}

/** integrate_whos_online */
function bsiv_whos_online($actions)
{
	global $scripturl, $txt;

	if (!isset($actions['action']) || $actions['action'] !== 'invites')
		return '';
	loadLanguage('InvitesMenu');

	return allowedTo('bsiv_top') ? sprintf($txt['bsiv_who'], $scripturl . '?action=invites;sa=top') : '';
}

/** integrate_bs_achievements_triggers */
function bsiv_achievement_triggers(&$triggers)
{
	global $sourcedir, $txt;

	require_once($sourcedir . '/Invites-Core.php');
	loadLanguage('InvitesMenu');
	$triggers['invites.counted'] = array(
		'label' => $txt['bsiv_trigger'],
		'type' => 'counter',
		'backfill' => 'bsiv_backfill',
		'provider' => $txt['bsiv_name'],
	);
}

/** integrate_bsapi_modules */
function bsiv_api_modules(&$modules)
{
	global $modSettings, $sourcedir, $txt;

	if (empty($modSettings['bsiv_enabled']))
		return;
	require_once($sourcedir . '/Invites-Core.php');
	loadLanguage('InvitesMenu');
	$modules['invites'] = array(
		'name' => $txt['bsiv_name'],
		'version' => '1.1.1',
		'scopes' => array('invites:read' => array('label' => $txt['bsiv_api_scope'], 'member' => true)),
		'routes' => array(array('GET', 'v1/referrals/me', 'bsiv_api_me', 'invites:read')),
		'events' => array('invites.joined' => $txt['bsiv_auto_joined'], 'invites.counted' => $txt['bsiv_auto_counted']),
	);
}

/** integrate_bsar_triggers */
function bsiv_automation_triggers(&$types)
{
	global $txt;

	loadLanguage('InvitesMenu');
	$types['bsiv_joined'] = $txt['bsiv_auto_joined'];
	$types['bsiv_counted'] = $txt['bsiv_auto_counted'];
}
