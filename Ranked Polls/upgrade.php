<?php
/** Ranked Polls upgrade (1.0.x and 1.1.x to 1.2.0): widen ballot rankings without deleting votes,
 * make room for saved results, and repair the scheduled task. */
if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('No direct access...');

global $smcFunc;
db_extend('packages');

// SMF's package API safely handles both MySQL and PostgreSQL.
$smcFunc['db_change_column']('{db_prefix}rp_ballots', 'ranking', array(
	'name' => 'ranking', 'type' => 'varchar', 'size' => 2048,
	'null' => false, 'default' => '',
));


// The counted result. It's filled in when each poll is next looked at or voted in.
$smcFunc['db_add_column']('{db_prefix}rp_polls', array('name' => 'result', 'type' => 'mediumtext', 'null' => true), array(), 'ignore');

// The file comes first, so that SMF loads it to run the task.
$smcFunc['db_query']('', '
    UPDATE {db_prefix}scheduled_tasks
    SET callable = {string:callable}
    WHERE task = {string:task}',
    array('callable' => '$sourcedir/RankedPolls.php|RankedPolls::scheduledTask', 'task' => 'rp_tasks')
);
