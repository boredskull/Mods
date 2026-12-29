<?php
/**
 * Repository Manager Pro 1.1.1 - Admin > Main > Repository Manager Pro.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once __DIR__ . '/Class-RMPStore.php';
require_once __DIR__ . '/Class-RMPThemes.php';

function rmp_input($key, $default = '')
{
	return isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : $default;
}
function rmp_base($sa = 'install')
{
	return 'action=admin;area=repositorymanagerpro;sa=' . $sa;
}
/** To another page, with a message for the top of it. */
function rmp_go($sa, $notice = '', array $args = array(), $extra = '')
{
	if ($notice !== '')
		$_SESSION['rmp_notice'] = array($notice, $args);
	redirectexit(rmp_base($sa) . $extra);
}
function rmp_lang_error(RMP_Error $e)
{
	global $txt;
	$key = isset($txt[$e->key]) ? $e->key : 'rmp_unexpected';
	return $e->args ? vsprintf($txt[$key], array_map('rmp_e', $e->args)) : $txt[$key];
}

/**
 * Reads a package and shows it. A link to a folder with several packages opens
 * as a list instead.
 */
function rmp_inspect(array $source, $follow, $identity = '', array $repo = array(), $old = false)
{
	RMP_Store::allowed($source);
	try
	{
		$provider = new RMP_Provider($source, RMP_Store::limit(), 50);
		if ($repo && ($tree = RMP_Store::unpack($repo['tree'])))
			$provider->reuse(RMP_Store::unpack($repo['catalogue'])['pin'], $tree);
		$meta = $provider->inspect();
	}
	catch (RMP_Error $e)
	{
		if ($e->key !== 'rmp_several')
			throw $e;
		list($id, $n) = RMP_Store::addRepository('', $source, null);
		rmp_go('repositories', 'rmp_opened_list', array($n), ';repo=' . $id);
	}
	if ($identity !== '' && $meta['id'] !== $identity)
		throw new RMP_Error('rmp_identity_changed');
	if ($meta['type'] === 'theme' && !RMP_Store::cfg('themes', 1))
		throw new RMP_Error('rmp_themes_disabled');
	$meta['follow'] = $follow;
	RMP_Store::saveReview($meta);
	rmp_go('preview', $old ? 'rmp_old_list' : '');
}

/**
 * Downloads the package that is being looked at and points out the code worth
 * reading. Nothing is written to the disk.
 */
function rmp_scan()
{
	require_once __DIR__ . '/Class-RMPScan.php';
	$review = RMP_Store::review();
	if (!$review || rmp_input('commit') !== $review['pin']['commit'])
		throw new RMP_Error('rmp_preview_expired');
	if (!function_exists('token_get_all'))
		throw new RMP_Error('rmp_no_tokenizer');
	RMP_Store::allowed($review['source']);
	$provider = new RMP_Provider($review['source'], RMP_Store::limit(), 100);
	$review['scan'] = RMP_Scan::run($provider->download($review));
	RMP_Store::saveReview($review);
	rmp_go('preview', '', array(), '#rmp_scan');
}

/**
 * Installs what was looked at. Mods go to SMF's own installer; themes are done
 * here.
 */
function rmp_install()
{
	global $packagesdir;
	$review = RMP_Store::review();
	if (!$review || rmp_input('commit') !== $review['pin']['commit'])
		throw new RMP_Error('rmp_preview_expired');
	if (rmp_input('confirm_trust') !== '1')
		throw new RMP_Error('rmp_confirm_required');
	RMP_Store::allowed($review['source']);
	list($fits) = rmp_standing($review);
	$theme = $review['type'] === 'theme';
	if ($theme && !RMP_Store::cfg('themes', 1))
		throw new RMP_Error('rmp_themes_disabled');
	if ($theme && !$fits)
		throw new RMP_Error('rmp_theme_incompatible');
	// Closing the browser halfway must not leave half a theme.
	ignore_user_abort(true);
	$provider = new RMP_Provider($review['source'], RMP_Store::limit(), 100);
	$contents = $provider->download($review);
	if ($theme)
	{
		if (rmp_input('mode') === 'update')
		{
			list($id, $backup) = RMP_Themes::update($review, $contents);
			$say = array('rmp_theme_updated', array($review['name'], $review['version'], $backup));
		}
		else
		{
			$id = RMP_Themes::install($review, $contents);
			$say = array('rmp_theme_installed', array($review['name'], $review['version']));
		}
		RMP_Store::history(rmp_input('mode') === 'update' ? 'theme_update' : 'theme_install', $review['name'] . ' ' . $review['version'], $review['source'], 'installed', $review['pin']['commit']);
		if (!$review['follow'])
			RMP_Store::untrack(RMP_Store::key('theme', $review['id']));
		RMP_Store::dropReview();
		$_SESSION['rmp_theme'] = $id;
		rmp_go('done', $say[0], $say[1]);
	}
	$file = rmp_zip($review, $contents, $packagesdir);
	if ($review['follow'])
		RMP_Store::track($review);
	RMP_Store::history('stage', $review['name'] . ' ' . $review['version'], $review['source'], 'staged', $review['pin']['commit']);
	RMP_Store::dropReview();
	redirectexit('action=admin;area=packages;sa=install;package=' . rawurlencode($file));
}

/**
 * A normal SMF package in the Packages folder. The same commit always gets the
 * same name, so trying again leaves no copies.
 */
function rmp_zip(array $review, array $contents, $dir)
{
	if (!is_dir($dir) || !is_writable($dir) || !($temp = tempnam($dir, 'rmp')))
		throw new RMP_Error('rmp_packages_unwritable');
	$clean = function ($s, $n)
	{
		return substr(trim(preg_replace('~[^A-Za-z0-9.-]+~', '-', str_replace('..', '.', $s)), '-.'), 0, $n);
	};
	$name = ($clean($review['name'], 50) ?: 'package') . '_' . ($clean($review['version'], 20) ?: '0') . '_' . substr($review['pin']['commit'], 0, 10) . '.zip';
	$zip = new ZipArchive();
	$ok = $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE) === true;
	foreach ($ok ? $contents : array() as $path => $data)
		$ok = $ok && $zip->addFromString((string) $path, $data);
	$ok = $ok && $zip->close();
	if (!$ok || !rename($temp, $dir . '/' . $name))
	{
		if (is_file($temp))
			unlink($temp);
		throw new RMP_Error('rmp_zip');
	}
	chmod($dir . '/' . $name, 0644);
	return $name;
}

function rmp_admin()
{
	global $context, $txt, $scripturl;
	isAllowedTo('admin_forum');
	loadLanguage('RepositoryManagerPro');
	loadTemplate('RepositoryManagerPro');
	loadCSSFile('repositorymanagerpro.css', array('minimize' => true, 'default_theme' => true), 'rmp_css');
	loadJavaScriptFile('repositorymanagerpro.js', array('minimize' => true, 'defer' => true, 'default_theme' => true), 'rmp_js');

	$tabs = array('install', 'repositories', 'updates', 'backups', 'history', 'settings');
	$sa = isset($_GET['sa']) && in_array($_GET['sa'], array_merge($tabs, array('preview', 'done')), true) ? $_GET['sa'] : 'install';
	$context['page_title'] = $txt['rmp_title'];
	$context['sub_template'] = 'rmp_' . $sa;
	$context['rmp_errors'] = array();
	$context['rmp_notice'] = '';
	if (isset($_SESSION['rmp_notice']))
		$context['rmp_notice'] = vsprintf($txt[$_SESSION['rmp_notice'][0]], array_map('rmp_e', $_SESSION['rmp_notice'][1]));
	unset($_SESSION['rmp_notice']);
	$context['rmp_ready'] = function_exists('curl_multi_init') && function_exists('simplexml_load_string') && class_exists('ZipArchive');
	$menu = array('title' => $txt['rmp_title'], 'description' => $txt['rmp_desc_install'], 'tabs' => array());
	foreach ($tabs as $tab)
		$menu['tabs'][$tab] = array('description' => $txt['rmp_desc_' . $tab]);
	if (!empty($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data'] = $menu;

	$op = rmp_input('rmp_op');
	if ($op !== '')
	{
		checkSession('post');
		validateToken('rmp-admin');
		try
		{
			rmp_do($op);
		}
		catch (RMP_Error $e)
		{
			$context['rmp_errors'][] = rmp_lang_error($e);
		}
	}
	try
	{
		rmp_page($sa);
	}
	catch (RMP_Error $e)
	{
		$context['rmp_errors'][] = rmp_lang_error($e);
		$context['sub_template'] = 'rmp_nothing';
	}
	createToken('rmp-admin');
}

/**
 * Everything that changes something or asks a repository. Each one ends on a
 * new page, so reloading never repeats it.
 */
function rmp_do($op)
{
	$id = (int) rmp_input('id');
	if (function_exists('set_time_limit'))
		set_time_limit(180);
	// A large repository's list of files, or a package of 50 MB, is held in
	// memory.
	setMemoryLimit('256M');
	switch ($op)
	{
		case 'inspect':
			rmp_inspect(RMP_Source::parse(rmp_input('url'), rmp_input('ref'), rmp_input('directory')), rmp_input('follow') === '1');
			break;
		case 'install':
			rmp_install();
			break;
		case 'save_repo':
			$source = RMP_Source::parse(rmp_input('url'), rmp_input('ref'), rmp_input('directory'));
			list($id, $n) = RMP_Store::addRepository(rmp_input('label'), $source, rmp_input('trusted') === '1');
			rmp_go('repositories', 'rmp_opened_list', array($n), ';repo=' . $id);
			break;
		case 'remove_repo':
			RMP_Store::removeRepository($id);
			rmp_go('repositories');
			break;
		case 'trust_repo':
			RMP_Store::trust($id, rmp_input('on') === '1');
			rmp_go('repositories');
			break;
		case 'load_repo':
			RMP_Store::catalogue(RMP_Store::repository($id), rmp_input('fresh') === '1');
			rmp_go('repositories', '', array(), ';repo=' . $id);
			break;
		case 'follow_repo':
			rmp_go('repositories', 'rmp_followed', array(RMP_Store::follow(RMP_Store::repository($id))), ';repo=' . $id);
			break;
		case 'inspect_item':
			$repo = RMP_Store::repository($id, true);
			// An old list would install an old version. If it can't be read
			// again now, it is still good for what it says.
			$old = false;
			if (RMP_Store::stale($repo['cached_at']))
				try
				{
					RMP_Store::catalogue($repo);
					$repo = RMP_Store::repository($id, true);
				}
				catch (RMP_Error $e)
				{
					if (!in_array($e->key, array('rmp_rate_limit', 'rmp_rate_limit_until', 'rmp_network', 'rmp_http_status', 'rmp_time_limit'), true))
						throw $e;
					$old = true;
				}
			// Only packages that the forum found there itself.
			foreach (RMP_Store::unpack($repo['catalogue'])['items'] ?? array() as $item)
				if ($item['path'] === rmp_input('path') && $item['type'] === rmp_input('kind'))
					rmp_inspect(array('path' => $item['path']) + RMP_Source::decode($repo['source_json']), true, $item['id'], $repo, $old);
			throw new RMP_Error('rmp_missing_record');
		case 'check_updates':
			list($n, $bad) = RMP_Store::checkAll(false);
			if ($bad)
				throw reset($bad);
			rmp_go('updates', 'rmp_checks_done', array($n));
			break;
		case 'check_one':
			$bad = RMP_Store::check(array(RMP_Store::trackedItem(rmp_input('key'))));
			RMP_Store::count();
			if ($bad)
				throw reset($bad);
			rmp_go('updates', 'rmp_check_done');
			break;
		case 'inspect_update':
			$row = RMP_Store::trackedItem(rmp_input('key'));
			rmp_inspect(RMP_Source::decode($row['source_json']), true, $row['package_id']);
			break;
		case 'scan':
			rmp_scan();
			break;
		case 'skip':
			RMP_Store::skip(rmp_input('key'), rmp_input('on') === '1');
			rmp_go('updates');
			break;
		case 'restore':
			ignore_user_abort(true);
			list($theme, $backup) = RMP_Themes::restore(rmp_input('file'));
			RMP_Store::count();
			$_SESSION['rmp_theme'] = $theme['id'];
			rmp_go('done', 'rmp_restored', array($theme['name'], $theme['version'], $backup));
			break;
		case 'delete_backup':
			RMP_Themes::deleteBackup(rmp_input('file'));
			rmp_go('backups');
			break;
		case 'untrack':
			RMP_Store::untrack(rmp_input('key'));
			rmp_go('updates');
			break;
		case 'settings':
			$save = array('rmp_frequency' => in_array(rmp_input('frequency'), array('daily', 'weekly', 'manual'), true) ? rmp_input('frequency') : 'daily',
				'rmp_size' => max(1, min(50, (int) rmp_input('size', '20'))), 'rmp_cache_hours' => max(1, min(168, (int) rmp_input('cache_hours', '6'))));
			foreach (array('github', 'codeberg', 'themes', 'trusted_only', 'notify', 'alert') as $key)
				$save['rmp_' . $key] = (int) (rmp_input($key) === '1');
			updateSettings($save);
			rmp_go('settings', 'rmp_saved');
			break;
		default:
			throw new RMP_Error('rmp_invalid_action');
	}
}

/**
 * What a page shows. Only what is stored on the forum: opening a page never
 * contacts a repository.
 */
function rmp_page($sa)
{
	global $context, $scripturl, $settings;
	if ($sa === 'preview' && ($m = RMP_Store::review()))
	{
		$context['rmp_review'] = $m;
		list($context['rmp_fits'], $context['rmp_have'], $context['rmp_can']) = rmp_standing($m);
		$context['rmp_plan'] = $m['type'] === 'theme' && $context['rmp_have'] !== '' ? RMP_Themes::compare($m['id'], $m['files']) : array();
		// Another repository can put any id in its package. Say so when this
		// isn't where the installed one gets its updates.
		$home = RMP_Store::home($m['type'], $m['id']);
		$place = function ($s)
		{
			return strtolower($s['provider'] . '/' . $s['owner'] . '/' . $s['repo']);
		};
		$context['rmp_home'] = $home && $place($home) !== $place($m['source']) ? $home : array();
	}
	elseif ($sa === 'done')
	{
		$context['rmp_theme'] = (int) ($_SESSION['rmp_theme'] ?? 0);
	}
	elseif ($sa === 'repositories')
	{
		$id = isset($_GET['repo']) && is_scalar($_GET['repo']) ? (int) $_GET['repo'] : 0;
		if (!$id)
		{
			$context['rmp_repos'] = RMP_Store::repositories();
			return;
		}
		$repo = RMP_Store::repository($id);
		$data = RMP_Store::unpack($repo['catalogue']);
		$followed = array_column(RMP_Store::tracked(), 'track_key', 'track_key');
		$context['rmp_repo'] = $repo;
		$context['rmp_catalogue'] = array();
		$context['rmp_unfollowed'] = 0;
		foreach ($data['items'] ?? array() as $item)
		{
			list($item['fits'], $item['have'], $item['can']) = rmp_standing($item);
			$context['rmp_unfollowed'] += (int) ($item['have'] !== '' && !isset($followed[RMP_Store::key($item['type'], $item['id'])]));
			$context['rmp_catalogue'][] = $item;
		}
		$context['sub_template'] = 'rmp_catalogue';
	}
	elseif ($sa === 'updates')
	{
		$context['rmp_tracked'] = RMP_Store::tracked();
		$context['rmp_update_count'] = RMP_Store::count($context['rmp_tracked']);
		usort($context['rmp_tracked'], function ($a, $b)
		{
			$o = array('update' => 0, 'error' => 1, 'other' => 2, 'skipped' => 3, 'current' => 4, 'missing' => 5);
			return $o[$a['state']] - $o[$b['state']] ?: strcasecmp($a['package_name'], $b['package_name']);
		});
	}
	elseif ($sa === 'backups')
		$context['rmp_backups'] = RMP_Themes::backups();
	elseif ($sa === 'history')
	{
		$total = (int) RMP_Store::rows('
			SELECT COUNT(*) AS n
			FROM {db_prefix}rmp_history')[0]['n'];
		$start = isset($_GET['start']) ? (int) $_GET['start'] : 0;
		$context['rmp_pages'] = $total > 30 ? constructPageIndex($scripturl . '?' . rmp_base('history'), $start, $total, 30) : '';
		$context['rmp_history'] = RMP_Store::historyRows($start, 30);
	}
	elseif ($sa === 'settings')
		foreach (array('github' => 1, 'codeberg' => 1, 'themes' => 1, 'trusted_only' => 0, 'notify' => 1, 'alert' => 1, 'frequency' => 'daily', 'size' => 20, 'cache_hours' => 6) as $key => $default)
			$context['rmp_settings'][$key] = RMP_Store::cfg($key, $default);
}
