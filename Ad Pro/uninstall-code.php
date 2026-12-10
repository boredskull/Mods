<?php
/**
 * AdPro - runs on every uninstall: removes the hourly task. Data is kept unless "Remove all data" is ticked.
 *
 * @package AdPro
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'adp_hourly'));
cache_put_data('adp_campaigns', null);
