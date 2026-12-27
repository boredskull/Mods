<?php
/**
 * Blogs Pro for SMF 2.1 - hooks
 *
 * SMF loads this file on every page, so it only holds the hooks. The rest is in
 * BSBlogs-Core.php, BSBlogs-Pages.php and BSBlogs-Admin.php, loaded when needed.
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.1
 */

if (!defined('SMF'))
	die('No direct access...');

if (!defined('BSBLOGS_VERSION'))
	define('BSBLOGS_VERSION', '1.2.1');

function BSBlogs_Actions(&$actionArray)
{
	$actionArray['blogs'] = array('BSBlogs-Pages.php', 'BSBlogs_Main');
}

function BSBlogs_MenuButtons(&$buttons)
{
	global $txt, $scripturl, $modSettings, $user_info;

	if (empty($modSettings['bsblogs_enabled']))
		return;

	loadLanguage('BSBlogs');

	$new = array(
		'blogs' => array(
			'title' => $txt['bsblogs_menu'],
			'href' => $scripturl . '?action=blogs',
			'icon' => 'posts',
			'show' => allowedTo('bsblog_view'),
			'sub_buttons' => array(
				'blogs_latest' => array(
					'title' => $txt['bsblogs_latest'],
					'href' => $scripturl . '?action=blogs',
					'show' => true,
				),
				'blogs_directory' => array(
					'title' => $txt['bsblogs_directory'],
					'href' => $scripturl . '?action=blogs;sa=directory',
					'show' => true,
				),
				'blogs_following' => array(
					'title' => $txt['bsblogs_following'],
					'href' => $scripturl . '?action=blogs;sa=following',
					'show' => !$user_info['is_guest'],
				),
				'blogs_mine' => array(
					'title' => $txt['bsblogs_my_blog'],
					'href' => $scripturl . '?action=blogs;sa=myblog',
					'show' => !$user_info['is_guest'] && allowedTo('bsblog_create'),
				),
			),
		),
	);

	$keys = array_keys($buttons);
	$pos = array_search('home', $keys);
	$pos = $pos === false ? 0 : $pos + 1;

	$buttons = array_slice($buttons, 0, $pos, true) + $new + array_slice($buttons, $pos, null, true);
}

function BSBlogs_AdminAreas(&$admin_areas)
{
	global $txt;

	loadLanguage('BSBlogs');

	$admin_areas['config']['areas']['bsblogs'] = array(
		'label' => $txt['bsblogs_admin'],
		'file' => 'BSBlogs-Admin.php',
		'function' => 'BSBlogs_Admin',
		'icon' => 'posts',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'settings' => array($txt['bsblogs_admin_settings']),
			'blogs' => array($txt['bsblogs_admin_blogs']),
			'comments' => array($txt['bsblogs_admin_comments']),
		),
	);
}

function BSBlogs_Permissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
{
	loadLanguage('BSBlogs');

	if (isset($permissionGroups['membergroup']) && is_array($permissionGroups['membergroup']) && !in_array('bsblogs', $permissionGroups['membergroup']))
		$permissionGroups['membergroup'][] = 'bsblogs';

	$permissionList['membergroup']['bsblog_view'] = array(false, 'bsblogs');
	$permissionList['membergroup']['bsblog_create'] = array(false, 'bsblogs');
	$permissionList['membergroup']['bsblog_comment'] = array(false, 'bsblogs');
	$permissionList['membergroup']['bsblog_moderate'] = array(false, 'bsblogs');
}

function BSBlogs_IllegalGuestPermissions()
{
	global $context;

	if (!isset($context['non_guest_permissions']) || !is_array($context['non_guest_permissions']))
		$context['non_guest_permissions'] = array();

	$context['non_guest_permissions'] = array_merge($context['non_guest_permissions'], array(
		'bsblog_create',
		'bsblog_comment',
		'bsblog_moderate',
	));
}

/** integrate_post_ban_permissions: a ban from posting, or a mute, covers this mod too. */
function BSBlogs_PostBanPermissions(&$denied_permissions)
{
	$denied_permissions = array_merge($denied_permissions, array('bsblog_create', 'bsblog_comment', 'bsblog_moderate'));
}

function BSBlogs_ProfileAreas(&$profile_areas)
{
	global $txt, $modSettings;

	if (empty($modSettings['bsblogs_enabled']))
		return;

	loadLanguage('BSBlogs');

	$profile_areas['info']['areas']['bsblogs'] = array(
		'label' => $txt['bsblogs_profile_tab'],
		'file' => 'BSBlogs-Pages.php',
		'function' => 'BSBlogs_Profile',
		'icon' => 'posts',
		'permission' => array(
			'own' => 'bsblog_view',
			'any' => 'bsblog_view',
		),
	);
}

function BSBlogs_WhosOnline($actions)
{
	global $sourcedir;

	if (!isset($actions['action']) || $actions['action'] !== 'blogs')
		return '';

	require_once($sourcedir . '/BSBlogs-Core.php');
	return BSBlogs_WhosOnlineText($actions);
}

function BSBlogs_Credits()
{
	global $context, $txt;

	loadLanguage('BSBlogs');
	$context['credits_modifications'][] = sprintf($txt['bsblogs_credits'], BSBLOGS_VERSION, $txt['by']);
}

function BSBlogs_AlertTypes(&$alert_types, &$group_options)
{
	loadLanguage('BSBlogs');

	$alert_types['bsblogs'] = array(
		'bsblog_comment' => array('alert' => 'yes', 'email' => 'yes'),
		'bsblog_entry' => array('alert' => 'yes', 'email' => 'yes'),
		'bsblog_mention' => array('alert' => 'yes', 'email' => 'yes'),
		'bsblog_approved' => array('alert' => 'yes', 'email' => 'yes'),
	);
}

function BSBlogs_FetchAlerts(&$alerts, &$formats)
{
	global $sourcedir;

	foreach ($alerts as $alert)
		if (isset($alert['content_type']) && $alert['content_type'] === 'bsblog')
		{
			require_once($sourcedir . '/BSBlogs-Core.php');
			BSBlogs_FormatAlerts($alerts);
			return;
		}
}

/**
 * Adds a "Latest entries" block to the board index info center. Titles only, so none of the
 * other files, the entries themselves or the stylesheet are needed on the board index.
 */
function BSBlogs_InfoCenter()
{
	global $context, $modSettings, $smcFunc, $scripturl, $sourcedir;

	if (empty($modSettings['bsblogs_enabled']) || empty($modSettings['bsblogs_infocenter']))
		return;

	if (!isset($context['info_center']) || !is_array($context['info_center']) || !allowedTo('bsblog_view'))
		return;

	if (!empty($modSettings['bsblogs_next_due']) && $modSettings['bsblogs_next_due'] <= time())
	{
		require_once($sourcedir . '/BSBlogs-Core.php');
		BSBlogs_ProcessDue();
	}

	$request = $smcFunc['db_query']('', '
		SELECT e.id_entry, e.subject, e.posted_time, b.id_blog, b.title
		FROM {db_prefix}bsblogs_entries AS e
			LEFT JOIN {db_prefix}bsblogs_blogs AS b ON (b.id_blog = e.id_blog)
		WHERE e.status = 1
			AND e.posted_time <= {int:now}
			AND NOT EXISTS (SELECT 1 FROM {db_prefix}bsblogs_blogs AS wait WHERE wait.id_blog = e.id_blog AND wait.status = 0)
		ORDER BY e.posted_time DESC
		LIMIT {int:limit}',
		array('now' => time(), 'limit' => max(1, min(20, (int) ($modSettings['bsblogs_infocenter_count'] ?? 5))))
	);
	$entries = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		censorText($row['subject']);
		censorText($row['title']);
		$entries[] = array(
			'subject' => $row['subject'],
			'href' => $scripturl . '?action=blogs;entry=' . $row['id_entry'],
			'time' => timeformat($row['posted_time']),
			'blog' => array('title' => $row['title'], 'href' => $scripturl . '?action=blogs;blog=' . $row['id_blog']),
		);
	}
	$smcFunc['db_free_result']($request);

	if (empty($entries))
		return;

	loadLanguage('BSBlogs');
	loadTemplate('BSBlogsBlock');

	$context['bsblogs_ic_entries'] = $entries;
	$context['info_center'][] = array(
		'tpl' => 'bsblogs',
		'txt' => 'bsblogs_latest',
	);
}

/** SMF Likes for blog entries (content type "bsblog"). */
function BSBlogs_ValidLikes($type, $content, $sa = '', $js = false, $extra = false)
{
	global $sourcedir;

	if ($type !== 'bsblog')
		return false;

	require_once($sourcedir . '/BSBlogs-Core.php');
	return BSBlogs_LikeCheck($content);
}

/** Deleted members stop following and co-writing blogs. */
function BSBlogs_DeleteMembers($users)
{
	global $sourcedir;

	require_once($sourcedir . '/BSBlogs-Core.php');
	BSBlogs_ForgetMembers($users);
}
