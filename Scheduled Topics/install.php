<?php
if (!defined('SMF')) exit;
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bst_queue', array(
 array('name'=>'id_schedule','type'=>'int','unsigned'=>true,'auto'=>true,'not_null'=>true),
 array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
 array('name'=>'id_board','type'=>'smallint','unsigned'=>true,'not_null'=>true),
 array('name'=>'subject','type'=>'varchar','size'=>255,'not_null'=>true),
 array('name'=>'body','type'=>'mediumtext','not_null'=>true),
 array('name'=>'publish_at','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'created_at','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'updated_at','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'status','type'=>'varchar','size'=>16,'not_null'=>true,'default'=>'pending'),
 array('name'=>'id_topic','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'error_message','type'=>'varchar','size'=>255,'not_null'=>true,'default'=>''),
 array('name'=>'attempts','type'=>'tinyint','unsigned'=>true,'not_null'=>true,'default'=>0),
), array(
 array('type'=>'primary','columns'=>array('id_schedule')),
 array('name'=>'due','type'=>'index','columns'=>array('status','publish_at')),
 array('name'=>'owner','type'=>'index','columns'=>array('id_member','status')),
), array(), 'ignore');
// The task moves its own next run to when a topic is due; one minute is the retry time if a run is cut short.
// Repeated installation will not duplicate it.
$request = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task} LIMIT 1', array('task'=>'bst_publish'));
$exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);
if (!$exists) $smcFunc['db_insert']('', '{db_prefix}scheduled_tasks', array('next_time'=>'int','time_offset'=>'int','time_regularity'=>'int','time_unit'=>'string-1','disabled'=>'int','task'=>'string-24','callable'=>'string-255'), array(time()+60,0,1,'m',0,'bst_publish','$sourcedir/ScheduledTopicsPublish.php|scheduled_bst_publish'), array('id_task'));
if ($exists) $smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET disabled = CASE WHEN {int:restore} = 1 THEN 0 ELSE disabled END, next_time = {int:next}, time_offset = 0, time_regularity = 1, time_unit = {string:unit}, callable = {string:callable} WHERE task = {string:task}', array('restore'=>!empty($modSettings['bst_restore_task']) ? 1 : 0,'next'=>time()+60,'unit'=>'m','task'=>'bst_publish','callable'=>'$sourcedir/ScheduledTopicsPublish.php|scheduled_bst_publish'));
$defaults = array('bst_enabled'=>1,'bst_members'=>0);
$updates = array();
foreach ($defaults as $key=>$value) if (!isset($modSettings[$key])) $updates[$key]=$value;
if (isset($modSettings['bst_restore_task'])) $updates['bst_restore_task']=0;
if ($updates) updateSettings($updates);

// SMF uses a cached earliest task timestamp to trigger the scheduler.
$r = $smcFunc['db_query']('', 'SELECT MIN(next_time) AS next_run FROM {db_prefix}scheduled_tasks WHERE disabled = 0', array());
$row = $smcFunc['db_fetch_assoc']($r);
$smcFunc['db_free_result']($r);
if (!empty($row['next_run'])) updateSettings(array('next_task_time'=>(int)$row['next_run']));
