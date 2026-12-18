<?php
/**
 * Event Manager 1.3.0 data-preserving upgrade (from 1.0.0 to 1.2.1).
 * @package EventManager
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

// The file comes first, so that SMF loads it to run the task.
$smcFunc['db_query']('', '
	UPDATE {db_prefix}scheduled_tasks
	SET callable = {string:callable}
	WHERE task = {string:task}',
	array('callable' => '$sourcedir/EventManager.php|EM::scheduledTask', 'task' => 'em_reminders')
);
