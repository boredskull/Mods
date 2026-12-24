<?php
/**
 * Skull Composer - uninstall: runs only when "Remove all data" is ticked.
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.5
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

db_extend('packages');

$smcFunc['db_drop_table']('{db_prefix}skc_history');

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'skc\_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}themes
	WHERE variable = {string:var}',
	array('var' => 'skc_classic')
);

cache_put_data('modSettings', null, 90);

if (SMF == 'SSI')
	echo 'Skull Composer data removed.';
