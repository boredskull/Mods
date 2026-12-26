<?php
/** Codeberg Integration: tables, settings and the scheduled task. Safe to run again. */
if (!defined('SMF'))
	die('Install this through the Package Manager.');

global $modSettings, $smcFunc;
db_extend('packages');

$bscb_int = function ($name, $type = 'int')
{
	return array('name' => $name, 'type' => $type, 'unsigned' => true, 'not_null' => true, 'default' => 0);
};

$smcFunc['db_create_table']('{db_prefix}bscb_snapshots',
	array(
		array('name' => 'repo_key', 'type' => 'varchar', 'size' => 32, 'not_null' => true),
		array('name' => 'resource', 'type' => 'varchar', 'size' => 8, 'not_null' => true),
		array('name' => 'host', 'type' => 'varchar', 'size' => 190, 'not_null' => true, 'default' => ''),
		array('name' => 'payload', 'type' => 'mediumtext', 'not_null' => true),
		$bscb_int('fetched'),
		$bscb_int('attempted'),
		$bscb_int('next_try'),
		$bscb_int('http', 'smallint'),
		$bscb_int('fails', 'tinyint'),
		$bscb_int('since'),
	),
	array(
		array('type' => 'primary', 'columns' => array('repo_key', 'resource')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bscb_seen',
	array(
		array('name' => 'seen_key', 'type' => 'varchar', 'size' => 64, 'not_null' => true),
		array('name' => 'kind', 'type' => 'varchar', 'size' => 1, 'not_null' => true, 'default' => ''),
		$bscb_int('id_topic', 'mediumint'),
		$bscb_int('added'),
	),
	array(
		array('type' => 'primary', 'columns' => array('seen_key')),
		array('type' => 'index', 'name' => 'bscb_kind', 'columns' => array('kind', 'added')),
	),
	array(),
	'ignore'
);

$bscb_settings = array();
foreach (array('bscb_issues' => '1', 'bscb_pulls' => '1', 'bscb_panel' => '1', 'bscb_repos' => '[]') as $name => $value)
	if (!isset($modSettings[$name]))
		$bscb_settings[$name] = $value;
if ($bscb_settings)
	updateSettings($bscb_settings);

$request = $smcFunc['db_query']('', '
	SELECT id_task
	FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array(
		'task' => 'bscb_refresh',
	)
);
$bscb_exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);

if (!$bscb_exists)
{
	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string-1', 'disabled' => 'int', 'task' => 'string-24', 'callable' => 'string-60'),
		array(time() + 60, 0, 10, 'm', 0, 'bscb_refresh', '$sourcedir/Codeberg-Task.php|bscb_task'),
		array('id_task')
	);

	// SMF remembers when its next task is due.
	if (empty($modSettings['next_task_time']) || $modSettings['next_task_time'] > time() + 60)
		updateSettings(array('next_task_time' => time() + 60));
}
