<?php
/**
 * Mentions Expanded
 *
 * Permissions, settings and upkeep.
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * integrate_load_permissions
 */
function mex_load_permissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
{
	loadLanguage('MentionsExpanded');

	$permissionList['board']['mention_everyone'] = array(false, 'post');
	$permissionList['board']['mention_here'] = array(false, 'post');
	$permissionList['board']['mention_groups'] = array(false, 'post');
}

/**
 * integrate_load_illegal_guest_permissions
 */
function mex_illegal_guest_permissions()
{
	global $context;

	if (!isset($context['non_guest_permissions']))
		$context['non_guest_permissions'] = array();

	$context['non_guest_permissions'] = array_merge($context['non_guest_permissions'], array('mention_everyone', 'mention_here', 'mention_groups'));
}

/**
 * integrate_admin_areas
 */
function mex_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('MentionsExpanded');

	$admin_areas['config']['areas']['modsettings']['subsections']['mentionsexpanded'] = array($txt['mentions_expanded_title']);
}

/**
 * integrate_modify_modifications
 */
function mex_modify_modifications(&$sub_actions)
{
	$sub_actions['mentionsexpanded'] = 'mex_settings';
}

/**
 * Admin settings page.
 */
function mex_settings($return_config = false)
{
	global $txt, $scripturl, $context, $modSettings, $smcFunc;

	loadLanguage('MentionsExpanded');
	loadTemplate('MentionsExpanded');

	$config_vars = array(
		array('check', 'mentions_expanded_enabled'),
		'',
		array('check', 'mentions_expanded_everyone', 'subtext' => $txt['mentions_expanded_everyone_desc']),
		array('check', 'mentions_expanded_here', 'subtext' => $txt['mentions_expanded_here_desc']),
		array('int', 'mentions_expanded_here_minutes', 'subtext' => $txt['mentions_expanded_here_minutes_desc'], 'postinput' => $txt['minutes']),
		array('check', 'mentions_expanded_groups_enabled', 'subtext' => $txt['mentions_expanded_groups_enabled_desc']),
		array('callback', 'mentions_expanded_groups'),
		'',
		array('check', 'mentions_expanded_highlight'),
		array('check', 'mentions_expanded_email', 'subtext' => $txt['mentions_expanded_email_desc']),
		array('int', 'mentions_expanded_batch', 'subtext' => $txt['mentions_expanded_batch_desc']),
	);

	if ($return_config)
		return $config_vars;

	$context['page_title'] = $txt['mentions_expanded_title'];
	$context['settings_title'] = $txt['mentions_expanded_title'];
	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=mentionsexpanded';

	if (empty($modSettings['enable_mentions']))
		$context['settings_message'] = array('label' => $txt['mentions_expanded_core_off'], 'tag' => 'div', 'class' => 'errorbox');

	if (isset($_GET['save']))
	{
		checkSession();

		// Only allow valid, non-post-count groups. This is not just a UI
		// restriction.
		$groups = array();
		if (!empty($_POST['mentions_expanded_groups']) && is_array($_POST['mentions_expanded_groups']))
		{
			$requested = array_unique(array_filter(array_map('intval', $_POST['mentions_expanded_groups']), function ($id)
			{
				return $id > 0 && $id !== 3;
			}));
			if (!empty($requested))
			{
				$request = $smcFunc['db_query']('', '
					SELECT id_group
					FROM {db_prefix}membergroups
					WHERE id_group IN ({array_int:groups})
						AND min_posts = {int:no_posts}',
					array('groups' => array_values($requested), 'no_posts' => -1)
				);
				while ($row = $smcFunc['db_fetch_assoc']($request))
					$groups[] = (int) $row['id_group'];
				$smcFunc['db_free_result']($request);
			}
		}

		$_POST['mentions_expanded_here_minutes'] = max(1, min(1440, (int) (isset($_POST['mentions_expanded_here_minutes']) ? $_POST['mentions_expanded_here_minutes'] : 15)));
		$_POST['mentions_expanded_batch'] = max(50, min(2000, (int) (isset($_POST['mentions_expanded_batch']) ? $_POST['mentions_expanded_batch'] : 500)));

		saveDBSettings($config_vars);
		updateSettings(array('mentions_expanded_groups' => implode(',', array_unique($groups))));
		cache_put_data('mex_groups', null);

		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=mentionsexpanded');
	}

	// Groups for the checkbox list, without post-count groups and local
	// moderators.
	$selected = array_filter(array_map('intval', explode(',', isset($modSettings['mentions_expanded_groups']) ? $modSettings['mentions_expanded_groups'] : '')));
	$context['mex_all_groups'] = array();

	$request = $smcFunc['db_query']('', '
		SELECT id_group, group_name
		FROM {db_prefix}membergroups
		WHERE min_posts = {int:no_posts}
			AND id_group != {int:moderators}
		ORDER BY group_name',
		array(
			'no_posts' => -1,
			'moderators' => 3,
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$context['mex_all_groups'][] = array(
			'id' => (int) $row['id_group'],
			'name' => $row['group_name'],
			'checked' => in_array((int) $row['id_group'], $selected),
		);
	$smcFunc['db_free_result']($request);

	prepareDBSettingContext($config_vars);
}

/**
 * integrate_credits
 */
function mex_credits()
{
	global $context, $txt;

	loadLanguage('MentionsExpanded');

	$context['copyrights']['mods'][] = sprintf($txt['mentions_expanded_credits'], $txt['mentions_expanded_by']);
}

/**
 * integrate_weekly_maintenance
 *
 * The list of who was notified is only there to stop anybody being told twice
 * about the same post. @everyone adds a row for every member each time, so
 * don't keep them forever.
 */
function mex_weekly_maintenance()
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}mentions_expanded_recipients
		WHERE processed_time < {int:old}',
		array(
			'old' => time() - 30 * 86400,
		)
	);
}
