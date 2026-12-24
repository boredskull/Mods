<?php
/**
 * Bot Insights - install / upgrade (safe to run again).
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
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

/** SMF can't add a column that has to have a value to a PostgreSQL table with rows in it, so there it's done directly. */
$add_column = function ($table, $column, $type) use ($smcFunc) {
	if ($GLOBALS['db_type'] === 'postgresql')
		$smcFunc['db_query']('', 'ALTER TABLE {db_prefix}' . $table . ' ADD COLUMN IF NOT EXISTS ' . $column . ' ' . ($type === 'tinyint' ? 'smallint' : $type) . ' NOT NULL DEFAULT 0', array());
	else
		$smcFunc['db_add_column']('{db_prefix}' . $table, array('name' => $column, 'type' => $type, 'unsigned' => true, 'not_null' => true, 'default' => 0), array(), 'ignore');
};

$counter = array('type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0);

$smcFunc['db_create_table']('{db_prefix}bi_daily',
	array(
		array('name' => 'day', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'bot', 'type' => 'varchar', 'size' => 40, 'not_null' => true, 'default' => ''),
		array('name' => 'board', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'topic', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'hits') + $counter,
		array('name' => 'verified') + $counter,
		array('name' => 'failed') + $counter,
		array('name' => 'blocked') + $counter,
		array('name' => 'limited') + $counter,
		array('name' => 'ok') + $counter,
		array('name' => 'unchanged') + $counter,
		array('name' => 'errors') + $counter,
		array('name' => 'wasted') + $counter,
	),
	array(
		array('type' => 'primary', 'columns' => array('day', 'bot', 'board', 'topic')),
		array('name' => 'idx_bot_day', 'type' => 'index', 'columns' => array('bot', 'day')),
	),
	array(),
	'ignore'
);

// Columns added after the 1.0.0 test builds (existing statistics are kept).
foreach (array('verified', 'failed', 'blocked', 'limited', 'ok', 'unchanged', 'errors', 'wasted') as $column)
	$add_column('bi_daily', $column, 'int');
$smcFunc['db_add_index']('{db_prefix}bi_daily', array('name' => 'idx_bot_day', 'type' => 'index', 'columns' => array('bot', 'day')), array(), 'ignore');

// Finished days, added up by the hourly task.
$smcFunc['db_create_table']('{db_prefix}bi_totals',
	array(
		array('name' => 'day', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'bot', 'type' => 'varchar', 'size' => 40, 'not_null' => true, 'default' => ''),
		array('name' => 'hits') + $counter,
		array('name' => 'verified') + $counter,
		array('name' => 'failed') + $counter,
		array('name' => 'blocked') + $counter,
		array('name' => 'limited') + $counter,
		array('name' => 'ok') + $counter,
		array('name' => 'unchanged') + $counter,
		array('name' => 'errors') + $counter,
		array('name' => 'wasted') + $counter,
	),
	array(array('type' => 'primary', 'columns' => array('day', 'bot'))),
	array(),
	'ignore'
);

// 1.3.0: how requests went, and whether they were for anything useful.
foreach (array('ok', 'unchanged', 'errors', 'wasted') as $column)
	$add_column('bi_totals', $column, 'int');

// 1.3.0: time and memory used, from a sample of requests.
$smcFunc['db_create_table']('{db_prefix}bi_usage',
	array(
		array('name' => 'day', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'bot', 'type' => 'varchar', 'size' => 40, 'not_null' => true, 'default' => ''),
		array('name' => 'page', 'type' => 'varchar', 'size' => 10, 'not_null' => true, 'default' => ''),
		array('name' => 'samples') + $counter,
		array('name' => 'ms') + $counter,
		array('name' => 'ms_max') + $counter,
		array('name' => 'kb', 'type' => 'bigint') + $counter,
		array('name' => 'kb_max') + $counter,
	),
	array(array('type' => 'primary', 'columns' => array('day', 'bot', 'page'))),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bi_rate',
	array(
		array('name' => 'bucket', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'identity', 'type' => 'varchar', 'size' => 64, 'not_null' => true, 'default' => ''),
		array('name' => 'hits') + $counter,
	),
	array(array('type' => 'primary', 'columns' => array('bucket', 'identity'))),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bi_dns',
	array(
		array('name' => 'ident', 'type' => 'varchar', 'size' => 64, 'not_null' => true, 'default' => ''),
		array('name' => 'ok', 'type' => 'tinyint', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'expires', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('ident')),
		array('name' => 'idx_expires', 'type' => 'index', 'columns' => array('expires')),
	),
	array(),
	'ignore'
);

// Old rate-limit rows used an unkeyed hash; they expire within minutes anyway.
$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}bi_rate', array());

// Earlier versions kept "failed" for hours even if the name servers just hadn't answered, and trusted some names they shouldn't.
$smcFunc['db_query']('truncate_table', 'TRUNCATE {db_prefix}bi_dns', array());

$defaults = array(
	'bi_disabled' => 0,
	'bi_verify' => 0,
	'bi_block_spoofed' => 0,
	'bi_blocked' => '',
	'bi_limits' => '{}',
	'bi_custom' => '[]',
	'bi_retention' => 90,
	'bi_keep_totals' => 730,
	'bi_limit_together' => 0,
	'bi_dns_later' => 1,
	'bi_dns_max' => 30,
	'bi_sample' => 0,
	'bi_spike' => 3,
	'bi_dismissed' => '{}',
	'bi_rolled' => 0,
	'bi_price' => 0.001,
	'bi_percent' => 0,
	'bi_currency' => '£',
	'bi_paid_types' => 'training',
	'bi_zone' => '',
	'bi_salt' => bin2hex(random_bytes(16)),
);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if (!empty($new))
	updateSettings($new);

// Hourly clean-up task.
$request = $smcFunc['db_query']('', '
	SELECT id_task
	FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array('task' => 'bi_prune')
);
$exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);

$callable = '$sourcedir/BotInsights-Track.php|bi_prune';
if ($exists)
	$smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET callable = {string:callable} WHERE task = {string:task}', array('callable' => $callable, 'task' => 'bi_prune'));
else
{
	// SMF fills this table with its own numbers, and PostgreSQL's counter doesn't notice. The first task a mod adds would then fail.
	if ($GLOBALS['db_type'] === 'postgresql')
		$smcFunc['db_free_result']($smcFunc['db_query']('', '
			SELECT setval({string:counter}, (SELECT MAX(id_task) FROM {db_prefix}scheduled_tasks))',
			array('counter' => $GLOBALS['db_prefix'] . 'scheduled_tasks_seq')
		));
	$smcFunc['db_insert']('insert',
		'{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string-1', 'disabled' => 'int', 'task' => 'string-24', 'callable' => 'string-60'),
		array(time() + 3600, 0, 1, 'h', 0, 'bi_prune', $callable),
		array('id_task')
	);
}

// The 1.0.0 test builds registered a hook SMF doesn't have.
remove_integration_function('integrate_scheduled_tasks', 'bi_tasks');

if (SMF == 'SSI')
	echo 'Bot Insights database changes complete.';
