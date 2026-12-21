<?php

/**
 * Solved Pro - optional data removal ("Remove all data associated with this modification").
 *
 * @package SolvedPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc;

db_extend('packages');

foreach (array('solvedpro_topics', 'solvedpro_boards', 'solvedpro_log', 'solvedpro_reminders') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_remove_column']('{db_prefix}members', 'solvedpro_solutions');

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'solvedpro_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}board_permissions
	WHERE permission LIKE {string:prefix}',
	array('prefix' => 'solvedpro_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission LIKE {string:prefix}',
	array('prefix' => 'solvedpro_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts_prefs
	WHERE alert_pref = {string:pref}',
	array('pref' => 'solvedpro')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts
	WHERE content_action LIKE {string:prefix}',
	array('prefix' => 'solvedpro_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array('task' => 'solvedpro_reminders')
);

cache_put_data('modSettings', null);
cache_put_data('solvedpro_boards', null);
