<?php
/**
 * Salesforce Integration: tables, settings and the task. Safe to rerun.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('Install this through the Package Manager.');

global $db_prefix, $db_type, $modSettings, $smcFunc;
db_extend('packages');

$bssf_int = function ($name, $type = 'int')
{
	return array('name' => $name, 'type' => $type, 'unsigned' => true, 'not_null' => true, 'default' => 0);
};
$bssf_text = function ($name, $size)
{
	return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'not_null' => true, 'default' => '');
};

$smcFunc['db_create_table']('{db_prefix}bssf_log',
	array(
		array('name' => 'id_log', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'auto' => true),
		$bssf_int('logged'),
		$bssf_text('event', 20),
		$bssf_int('error', 'tinyint'),
		$bssf_int('code', 'smallint'),
		$bssf_text('detail', 255),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_log')),
		array('type' => 'index', 'name' => 'bssf_logged', 'columns' => array('logged')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bssf_links',
	array(
		$bssf_text('kind', 10),
		$bssf_int('local_id'),
		$bssf_text('object', 80),
		$bssf_text('sf_id', 18),
		$bssf_int('made', 'tinyint'),
		$bssf_int('synced'),
		$bssf_int('state', 'tinyint'),
		$bssf_text('error', 255),
		$bssf_text('hash', 40),
	),
	array(
		array('type' => 'primary', 'columns' => array('kind', 'local_id')),
		array('type' => 'index', 'name' => 'bssf_sf_id', 'columns' => array('sf_id')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bssf_queue',
	array(
		$bssf_text('kind', 10),
		$bssf_int('local_id'),
		$bssf_int('added'),
		$bssf_int('next_try'),
		$bssf_int('tries', 'tinyint'),
		$bssf_int('state', 'tinyint'),
		$bssf_text('mark', 16),
		$bssf_text('error', 255),
	),
	array(
		array('type' => 'primary', 'columns' => array('kind', 'local_id')),
		array('type' => 'index', 'name' => 'bssf_due', 'columns' => array('state', 'kind', 'next_try')),
	),
	array(),
	'ignore'
);

// Columns that came later.
$bssf_columns = array(
	array('bssf_queue', array('name' => 'payload', 'type' => 'text')),
	array('bssf_links', array('name' => 'label', 'type' => 'varchar', 'size' => 40, 'default' => '')),
	array('bssf_links', array('name' => 'status', 'type' => 'varchar', 'size' => 80, 'default' => '')),
	array('bssf_links', array('name' => 'checked', 'type' => 'int', 'unsigned' => true, 'default' => 0)),
	array('bssf_links', array('name' => 'extra', 'type' => 'varchar', 'size' => 255, 'default' => '')),
);
foreach ($bssf_columns as $bssf_column)
{
	$smcFunc['db_add_column']('{db_prefix}' . $bssf_column[0], $bssf_column[1], array(), 'ignore');

	// PostgreSQL leaves them empty in rows that are already there.
	if (isset($bssf_column[1]['default']))
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}' . $bssf_column[0] . '
			SET ' . $bssf_column[1]['name'] . ' = {' . ($bssf_column[1]['type'] === 'int' ? 'int' : 'string') . ':value}
			WHERE ' . $bssf_column[1]['name'] . ' IS NULL',
			array(
				'value' => $bssf_column[1]['default'],
			)
		);
}

$smcFunc['db_create_table']('{db_prefix}bssf_details',
	array(
		$bssf_int('id_member'),
		array('name' => 'details', 'type' => 'text', 'not_null' => true),
		$bssf_int('updated'),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_member')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bssf_consent',
	array(
		$bssf_int('id_member'),
		$bssf_int('agreed', 'tinyint'),
		$bssf_int('changed'),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_member')),
	),
	array(),
	'ignore'
);

$bssf_new = array();
foreach (array(
	'bssf_max_calls' => '2000',
	'bssf_max_usage' => '80',
	'bssf_case_minutes' => '15',
) as $bssf_name => $bssf_value)
	if (!isset($modSettings[$bssf_name]))
		$bssf_new[$bssf_name] = $bssf_value;
if ($bssf_new)
	updateSettings($bssf_new);

// SMF won't store a plain 0 through updateSettings().
$smcFunc['db_insert']('ignore', '{db_prefix}settings',
	array('variable' => 'string-255', 'value' => 'string'),
	array('bssf_lock', '0'),
	array('variable')
);

$request = $smcFunc['db_query']('', '
	SELECT id_task
	FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array(
		'task' => 'bssf_sync',
	)
);
$bssf_exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);

if (!$bssf_exists)
{
	// A new forum on PostgreSQL hasn't used its task counter yet, and would
	// hand out a number that's taken.
	if ($db_type === 'postgresql')
		$smcFunc['db_query']('', '
			SELECT setval({string:counter}, (SELECT COALESCE(MAX(id_task), 1) FROM {db_prefix}scheduled_tasks))',
			array(
				'counter' => $db_prefix . 'scheduled_tasks_seq',
			)
		);

	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string-1', 'disabled' => 'int', 'task' => 'string-24', 'callable' => 'string-60'),
		array(time() + 60, 0, 5, 'm', 0, 'bssf_sync', '$sourcedir/Salesforce-Queue.php|bssf_task'),
		array('id_task')
	);

	// SMF remembers when its next task is due.
	if (empty($modSettings['next_task_time']) || $modSettings['next_task_time'] > time() + 60)
		updateSettings(array('next_task_time' => time() + 60));
}
