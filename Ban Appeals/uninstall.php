<?php
if(!defined('SMF'))die('No direct access');
global $smcFunc;
// Preserve appeals and settings; remove undelivered encrypted work.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}background_tasks WHERE task_class={string:class}',array('class'=>'BSBA_Verify_Background'));
