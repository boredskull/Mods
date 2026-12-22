<?php
/** Only runs when "remove all data" is ticked. */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');
foreach (array('bsar_rules', 'bsar_queue', 'bsar_scan', 'bsar_log') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:type}', array('type' => 'bsar'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:names})', array('names' => array('bsar_live', 'bsar_schema_102', 'bsar_schema_110', 'bsar_schema_120')));
foreach (array('bsar_live', 'bsar_schema_102', 'bsar_schema_110', 'bsar_schema_120') as $name)
	unset($modSettings[$name]);
cache_put_data('modSettings', null, 90);
