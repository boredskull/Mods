<?php
/**
 * Skull SEO - always run on uninstall: stop the scheduled task.
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array('task' => 'skseo_indexnow')
);

// Sitemaps kept in the cache folder.
global $cachedir;
foreach (glob($cachedir . '/skseo_*.xml*') ?: array() as $file)
	@unlink($file);
