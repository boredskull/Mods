<?php
/**
 * Repository Manager Pro 1.1.1 - hooks. Loaded in the admin area, by the daily
 * maintenance task and where alerts are listed.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

if (!defined('RMP_VERSION'))
	define('RMP_VERSION', '1.1.1');

/**
 * integrate_admin_areas: Admin > Main, right after SMF's own Package Manager.
 */
function rmp_admin_areas(&$areas)
{
	global $txt, $modSettings, $sourcedir;
	if (empty($areas['forum']['areas']))
		return;
	loadLanguage('RepositoryManagerPro');
	$entry = array('label' => $txt['rmp_title'], 'file' => 'RMPAdmin.php', 'function' => 'rmp_admin', 'permission' => array('admin_forum'), 'icon' => 'packages', 'subsections' => array());
	foreach (array('install', 'repositories', 'updates', 'backups', 'history', 'settings') as $tab)
		$entry['subsections'][$tab] = array($txt['rmp_tab_' . $tab], 'admin_forum');
	// The number of updates is kept in a setting, so the menu needs no query.
	// SMF's package manager just changed something: count again.
	$doing = ($_REQUEST['area'] ?? '') === 'packages' ? ($_REQUEST['sa'] ?? '') : '';
	if ($doing === 'install2' || $doing === 'uninstall2')
		$_SESSION['rmp_recount'] = true;
	elseif (!empty($_SESSION['rmp_recount']))
	{
		unset($_SESSION['rmp_recount']);
		require_once $sourcedir . '/Class-RMPStore.php';
		RMP_Store::count();
	}
	if (!empty($modSettings['rmp_notify']) && !empty($modSettings['rmp_updates']))
		$entry['amt'] = (int) $modSettings['rmp_updates'];
	$new = array();
	foreach ($areas['forum']['areas'] as $id => $area)
	{
		$new[$id] = $area;
		if ($id === 'packages')
			$new['repositorymanagerpro'] = $entry;
	}
	$areas['forum']['areas'] = $new + array('repositorymanagerpro' => $entry);
}

/** integrate_daily_maintenance: looks for updates. Never installs anything. */
function rmp_daily_maintenance()
{
	global $sourcedir;
	require_once $sourcedir . '/Class-RMPStore.php';
	try
	{
		RMP_Store::checkAll(true);
		RMP_Store::prune();
	}
	catch (Throwable $e)
	{
		// The rest of SMF's daily maintenance has to go on.
		log_error('Repository Manager Pro: ' . $e->getMessage(), 'general');
	}
}

/** integrate_fetch_alerts: the words of "there are updates". */
function rmp_fetch_alerts(&$alerts, &$formats)
{
	global $txt, $scripturl;
	$loaded = false;
	foreach ($alerts as $id => $alert)
	{
		if ($alert['content_type'] !== 'rmp')
			continue;
		if (!$loaded)
			$loaded = loadLanguage('RepositoryManagerPro') || true;
		$e = $alert['extra'];
		$names = implode(', ', array_map(function ($n)
		{
			return htmlspecialchars(html_entity_decode((string) $n, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
		}, (array) ($e['names'] ?? array())));
		$link = $scripturl . '?action=admin;area=repositorymanagerpro;sa=updates';
		$alerts[$id]['extra']['content_link'] = $alerts[$id]['target_href'] = $link;
		$alerts[$id]['text'] = sprintf($txt[empty($e['more']) ? 'rmp_alert' : 'rmp_alert_more'], !empty($alert['show_links']) ? '<a href="' . $link . '">' . $names . '</a>' : '<strong>' . $names . '</strong>', (int) ($e['more'] ?? 0));
	}
}

/** integrate_credits */
function rmp_credits()
{
	global $context, $txt;
	loadLanguage('RepositoryManagerPro');
	$context['copyrights']['mods'][] = sprintf($txt['rmp_credits'], RMP_VERSION);
}
