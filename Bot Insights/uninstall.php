<?php
/**
 * Bot Insights - always run on uninstall: stop the scheduled task.
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array('task' => 'bi_prune')
);

remove_integration_function('integrate_scheduled_tasks', 'bi_tasks');

// Refused requests that were still being added up.
if (is_file($GLOBALS['cachedir'] . '/bi_refused.php'))
	@unlink($GLOBALS['cachedir'] . '/bi_refused.php');
