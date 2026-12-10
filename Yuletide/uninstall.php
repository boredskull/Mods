<?php
/**
 * Yuletide - remove all data (only runs when "Remove all data" is ticked)
 *
 * @package Yuletide
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.3
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

foreach (array('yuletide_advent', 'yuletide_advent_open', 'yuletide_santa', 'yuletide_santa_pairs', 'yuletide_hunt') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'yuletide\_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission IN ({array_string:perms})',
	array('perms' => array('yuletide_santa', 'yuletide_hunt'))
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}themes
	WHERE variable IN ({array_string:vars})',
	array('vars' => array('yuletide_effects_off', 'yuletide_snow_off'))
);

updateSettings(array('settings_updated' => time()));

if (SMF == 'SSI')
	echo 'Yuletide data has been removed.';
