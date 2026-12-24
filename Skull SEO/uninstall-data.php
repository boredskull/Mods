<?php
/**
 * Skull SEO - runs only when "Remove all data" is ticked on uninstall.
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings, $boarddir;

db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}skseo_queue');
$smcFunc['db_drop_table']('{db_prefix}skseo_edits');

if (!empty($modSettings['skseo_indexnow_key']) && preg_match('~^[a-f0-9]{32}$~', $modSettings['skseo_indexnow_key']))
	@unlink($boarddir . '/' . $modSettings['skseo_indexnow_key'] . '.txt');

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'skseo\_%')
);
foreach (array_keys($modSettings) as $key)
	if (strpos($key, 'skseo_') === 0)
		unset($modSettings[$key]);
updateSettings(array('settings_updated' => time()));
