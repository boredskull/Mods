<?php
// Pages and settings are kept, so that nothing is lost if the mod is installed again.
if (!defined('SMF')) die('No direct access');
global $smcFunc;
// A task left in the queue would point to a file that is gone.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}background_tasks WHERE task_class={string:class}',array('class'=>'BSEC_Page_Task'));
