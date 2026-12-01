<?php
if (!defined('SMF')) exit;
global $smcFunc;
// Preserve the feature preference and queue. Restore only a previously active task on reinstall.
$r = $smcFunc['db_query']('', 'SELECT disabled FROM {db_prefix}scheduled_tasks WHERE task = {string:task} LIMIT 1', array('task'=>'bst_publish'));
$task = $smcFunc['db_fetch_assoc']($r);
$smcFunc['db_free_result']($r);
updateSettings(array('bst_restore_task'=>!empty($task) && empty($task['disabled']) ? 1 : 0));
$smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET disabled = 1 WHERE task = {string:task}',array('task'=>'bst_publish'));
