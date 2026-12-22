<?php
/**
 * AdPro 1.2.0 - the part every page loads: hooks only. Ads are in AdProDisplay.php, pages in AdProCore.php.
 *
 * @package AdPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('ADP_VERSION'))
	define('ADP_VERSION', '1.2.0');

/** integrate_actions */
function adp_actions(&$actions)
{
	$actions['adpro'] = array('AdPro.php', 'adp_main');
}

/** action=adpro. Links, images and view counts need far less code than the pages. */
function adp_main()
{
	global $sourcedir;
	$sa = isset($_GET['sa']) && is_string($_GET['sa']) ? $_GET['sa'] : '';
	if (in_array($sa, array('go', 'img', 'embed', 'seen'), true))
	{
		require_once $sourcedir . '/AdProCount.php';
		return adp_endpoint($sa);
	}
	require_once $sourcedir . '/AdProCore.php';
	adp_pages();
}

/** integrate_load_theme: gets the ads ready, if there are any and this visitor sees them. */
function adp_load_theme()
{
	global $sourcedir, $modSettings;
	// "-" = nothing is running anywhere. The setting is rebuilt whenever a campaign, place or package changes.
	if (empty($modSettings['adp_enabled']) || ($modSettings['adp_live'] ?? '') === '-')
		return;
	require_once $sourcedir . '/AdProDisplay.php';
	adp_start_page();
}

/** integrate_prepare_display_context */
function adp_display_context(&$output, &$message, $counter)
{
	if (!empty($GLOBALS['context']['adp_active']))
		adp_show_post($output);
}

/** integrate_buffer */
function adp_buffer($buffer)
{
	return empty($GLOBALS['context']['adp_active']) ? $buffer : adp_show_buffer($buffer);
}

/** For SSI pages and themes: adp_ssi('my_custom_place'); */
function adp_ssi($slug, $output_method = 'echo')
{
	global $sourcedir, $context;
	require_once $sourcedir . '/AdProDisplay.php';
	loadLanguage('AdProAds');
	$context['adp_active'] = true;
	$html = adp_place_html((string) $slug);
	if ($output_method === 'echo')
		echo $html;
	return $html;
}

/** integrate_menu_buttons: "Advertise" after the member list, for members who can buy. */
function adp_buttons(&$buttons)
{
	global $txt, $scripturl, $modSettings;
	if (empty($modSettings['adp_menu']) || !allowedTo('adpro_buy'))
		return;
	// The menu is still drawn once after the package manager has removed the language files.
	loadLanguage('AdProAds', '', false);
	$button = array('title' => $txt['adp_advertise'] ?? 'Advertise', 'href' => $scripturl . '?action=adpro', 'show' => true, 'sub_buttons' => array(), 'icon' => 'stats');
	$after = isset($buttons['mlist']) ? 'mlist' : 'calendar';
	$new = array();
	foreach ($buttons as $k => $v)
	{
		$new[$k] = $v;
		if ($k === $after)
			$new['adpro'] = $button;
	}
	$buttons = $new + array('adpro' => $button);
}

/** integrate_load_permissions */
function adp_permissions(&$permissionGroups, &$permissionList)
{
	loadLanguage('AdPro');
	$permissionGroups['membergroup'][] = 'adpro';
	foreach (array('buy', 'manage', 'hide') as $p)
		$permissionList['membergroup']['adpro_' . $p] = array(false, 'adpro');
}

/** integrate_load_illegal_guest_permissions: guests can't buy, manage or go ad-free. */
function adp_illegal_guest_permissions()
{
	global $context;
	$context['non_guest_permissions'] = array_merge((array) ($context['non_guest_permissions'] ?? array()), array('adpro_buy', 'adpro_manage', 'adpro_hide'));
}

/** integrate_admin_areas */
function adp_admin_areas(&$admin_areas)
{
	global $txt;
	loadLanguage('AdPro');
	$subs = array();
	foreach (array('overview', 'campaigns', 'orders', 'packages', 'coupons', 'places', 'reports', 'share', 'import', 'settings') as $s)
		$subs[$s] = array($txt['adp_admin_' . $s], $s === 'import' || $s === 'settings' ? 'admin_forum' : 'adpro_manage');
	$admin_areas['config']['areas']['adpro'] = array('label' => $txt['adp_name'], 'file' => 'AdProAdmin.php', 'function' => 'adp_admin', 'icon' => 'stats',
		'permission' => array('admin_forum', 'adpro_manage'), 'subsections' => $subs);
}

/** integrate_credits */
function adp_credits()
{
	global $context, $txt;
	loadLanguage('AdPro');
	$context['copyrights']['mods'][] = sprintf($txt['adp_credits'], ADP_VERSION);
}

/** integrate_whos_online */
function adp_whos_online($actions)
{
	global $txt, $scripturl;
	if (($actions['action'] ?? '') !== 'adpro')
		return '';
	loadLanguage('AdPro');
	return sprintf($txt['adp_who'], $scripturl . '?action=adpro');
}

/** integrate_fetch_alerts */
function adp_fetch_alerts(&$alerts, &$formats)
{
	global $sourcedir;
	foreach ($alerts as $a)
		if (($a['content_type'] ?? '') === 'adpro')
		{
			require_once $sourcedir . '/AdProTasks.php';
			adp_show_alerts($alerts);
			return;
		}
}

/** integrate_alert_types: what members can switch off under Profile > Notifications. */
function adp_alert_types(&$types, &$options)
{
	loadLanguage('AdPro');
	foreach (array('order' => 'adpro_buy', 'campaign' => 'adpro_buy', 'staff' => 'adpro_manage') as $t => $permission)
		$types['adpro']['adp_' . $t] = array('alert' => 'yes', 'email' => 'never', 'permission' => array('name' => $permission, 'is_board' => false));
}

/** integrate_delete_members */
function adp_delete_members($users)
{
	global $sourcedir;
	require_once $sourcedir . '/AdProTasks.php';
	adp_forget_members((array) $users);
}

/** integrate_bsar_triggers (Automation Rules) */
function adp_bsar_triggers(&$types)
{
	global $txt;
	loadLanguage('AdPro');
	foreach (array('adp_order_paid', 'adp_campaign_approved', 'adp_campaign_expired') as $t)
		if (!isset($types[$t]))
			$types[$t] = $txt['adp_bsar_' . $t];
}
