<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task={string:task}',array('task'=>'bsar_run'));
$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_rules SET enabled={int:no}',array('no'=>0));
updateSettings(array('bsar_live' => '-'));
// Retain rule definitions, pending events and audit logs for deliberate review on reinstall.
