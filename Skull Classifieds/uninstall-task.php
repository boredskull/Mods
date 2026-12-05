<?php
/**
 * Skull Classifieds - always runs on uninstall: stop the scheduled task, whose code is being removed.
 * Data is untouched unless "remove data" is ticked (see cleanup.php).
 */
if (!defined('SMF')) die('No direct access');

global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'skc_task'));
