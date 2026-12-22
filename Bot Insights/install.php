<?php
/**
 * Bot Insights - install / upgrade (safe to run again).
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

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
	),
	array(
		array('type' => 'primary', 'columns' => array('day', 'bot', 'board', 'topic')),
		array('name' => 'idx_bot_day', 'type' => 'index', 'columns' => array('bot', 'day')),
	),
	array(),
	'ignore'
);

// Columns added after the 1.0.0 test builds (existing statistics are kept).
foreach (array('verified', 'failed', 'blocked', 'limited') as $column)
	$smcFunc['db_add_column']('{db_prefix}bi_daily', array('name' => $column) + $counter, array(), 'ignore');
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
	),
	array(array('type' => 'primary', 'columns' => array('day', 'bot'))),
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
	$smcFunc['db_insert']('insert',
		'{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string-1', 'disabled' => 'int', 'task' => 'string-24', 'callable' => 'string-60'),
		array(time() + 3600, 0, 1, 'h', 0, 'bi_prune', $callable),
		array('id_task')
	);

// The 1.0.0 test builds registered a hook SMF doesn't have.
remove_integration_function('integrate_scheduled_tasks', 'bi_tasks');

if (SMF == 'SSI')
	echo 'Bot Insights database changes complete.';
