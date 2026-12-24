<?php
/**
 * Spiders Pro - runs only when "Remove all data" is ticked on uninstall. The spiders themselves always stay.
 *
 * @package SpidersPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('<b>Error:</b> Please uninstall this with SMF\'s package manager.');

global $smcFunc, $modSettings;

db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}spiderspro_unknown');
$smcFunc['db_remove_column']('{db_prefix}spiders', 'spiderspro_type');
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:mine}',
	array('mine' => 'spiderspro\_%')
);
foreach (array_keys($modSettings) as $key)
	if (strpos($key, 'spiderspro_') === 0)
		unset($modSettings[$key]);
updateSettings(array('settings_updated' => time()));
