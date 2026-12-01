<?php
if (!defined('SMF')) exit;
global $smcFunc;
// Executed by SMF only when the administrator requests database removal.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task={string:task}', array('task'=>'bst_publish'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys'=>array('bst_enabled','bst_members','bst_last_start','bst_last_finish','bst_restore_task')));
// The package database log handles the queue table, including pre-existing tables.
