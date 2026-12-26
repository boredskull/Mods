<?php
/** Codeberg Integration: remove the scheduled task. */
if (!defined('SMF'))
	die('Uninstall this through the Package Manager.');

global $smcFunc;
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array(
		'task' => 'bscb_refresh',
	)
);
