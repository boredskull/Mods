<?php
/** Topic Timers 1.1.0 installer, for MySQL, MariaDB and PostgreSQL. Existing timers and settings are kept. */
if (!defined('SMF')) die('SMF only');
global $smcFunc,$modSettings;
db_extend('packages');
$btt_int=function($name,$type='int',$default=0) { $c=array('name'=>$name,'type'=>$type,'unsigned'=>true,'not_null'=>true); if ($default!==null) $c['default']=$default; return $c; };
$smcFunc['db_create_table']('{db_prefix}btt_timers',array(
 array('name'=>'id_timer','type'=>'int','unsigned'=>true,'auto'=>true),
 $btt_int('id_topic','int',null),
 $btt_int('id_board','smallint',null),
 $btt_int('id_member','mediumint',null),
 array('name'=>'action','type'=>'varchar','size'=>12,'not_null'=>true),
 $btt_int('target_board','smallint'),
 $btt_int('execute_at','int',null),
 $btt_int('created_at','int',null),
 array('name'=>'status','type'=>'varchar','size'=>12,'not_null'=>true,'default'=>'pending'),
 $btt_int('attempts','tinyint'),
 $btt_int('retry_at'),
 $btt_int('claimed_at'),
 $btt_int('completed_at'),
 array('name'=>'error_message','type'=>'varchar','size'=>255,'not_null'=>true,'default'=>''),
),array(
 array('type'=>'primary','columns'=>array('id_timer')),
 array('type'=>'index','name'=>'due','columns'=>array('status','execute_at')),
 array('type'=>'index','name'=>'topic','columns'=>array('id_topic','status')),
),array(),'ignore');
// 1.0.0 didn't have this column.
$smcFunc['db_add_column']('{db_prefix}btt_timers',$btt_int('retry_at'),array(),'ignore');

$btt_callable='$sourcedir/TopicTimers-Run.php|scheduled_btt_process';
$r=$smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task={string:name} LIMIT 1', array('name'=>'btt_process'));
$exists=$smcFunc['db_num_rows']($r)>0;$smcFunc['db_free_result']($r);
if (!$exists) $smcFunc['db_insert']('', '{db_prefix}scheduled_tasks', array('next_time'=>'int','time_offset'=>'int','time_regularity'=>'int','time_unit'=>'string-1','disabled'=>'int','task'=>'string-24','callable'=>'string-60'), array(time()+60,0,1,'m',0,'btt_process',$btt_callable), array('id_task'));
else $smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET callable={string:callable} WHERE task={string:name}',array('callable'=>$btt_callable,'name'=>'btt_process'));
// Preserve existing admin choices on upgrades/reinstalls.
$initial=array();
foreach(array('btt_enabled'=>1,'btt_delete_enabled'=>0,'btt_recheck_permissions'=>1) as $key=>$value) if (!isset($modSettings[$key])) $initial[$key]=$value;
if ($initial) updateSettings($initial);

// Refresh SMF's global next-task cache. The task runs once now, and from then on when the next timer is due.
$r=$smcFunc['db_query']('', 'SELECT MIN(next_time) AS next_time FROM {db_prefix}scheduled_tasks WHERE disabled={int:enabled}',array('enabled'=>0));
$row=$smcFunc['db_fetch_assoc']($r); $smcFunc['db_free_result']($r);
updateSettings(array('next_task_time'=>!empty($row['next_time'])?(int)$row['next_time']:time()+86400));
