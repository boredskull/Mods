<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc;
// Preserve continuation mappings and history. Remove only the scheduled task, which would point to a deleted file.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task={string:task}',array('task'=>'bstc_check'));
