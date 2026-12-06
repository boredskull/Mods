<?php
if (!defined('SMF')) die('SMF only');
global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}',array('task'=>'bsgi_refresh'));
