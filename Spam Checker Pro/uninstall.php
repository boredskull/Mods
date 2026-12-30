<?php

/**
 * Spam Checker Pro: only run when "Remove all data" is ticked. Posts and
 * members are never touched.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

db_extend('packages');

foreach (array('scp_log', 'scp_cache', 'scp_list') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

foreach (array('settings' => 'variable', 'permissions' => 'permission') as $table => $column)
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}' . $table . '
		WHERE ' . $column . ' LIKE {string:prefix}',
		array('prefix' => 'scp\_%')
	);

cache_put_data('modSettings', null, 90);
