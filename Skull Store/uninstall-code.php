<?php
/**
 * Skull Store - runs on every uninstall. Removes the hourly task so it never points at missing files.
 * Store data is kept unless "Remove all data" is ticked (see uninstall-db.php).
 *
 * @package Skull Store
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'skst_hourly'));
