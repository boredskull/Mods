<?php
if (!defined('SMF')) die('No direct access');
// Everything runs inside a function, because the installer shares its variables with SMF.
(function () {
global $smcFunc,$modSettings;
db_extend('packages');
$is_new=!isset($modSettings['bstc_enabled']) && !isset($modSettings['bstc_max_per_run']);
$smcFunc['db_create_table']('{db_prefix}bstc_rules',array(
 array('name'=>'id_rule','type'=>'int','unsigned'=>true,'auto'=>true),
 array('name'=>'root_topic','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'current_topic','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'id_board','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'mode','type'=>'varchar','size'=>12,'not_null'=>true),
 array('name'=>'max_posts','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'title_pattern','type'=>'varchar','size'=>1000,'not_null'=>true),
 array('name'=>'opening','type'=>'text'),
 array('name'=>'first_part','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>1),
 array('name'=>'part_no','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>1),
 array('name'=>'period_key','type'=>'varchar','size'=>16,'not_null'=>true,'default'=>''),
 array('name'=>'enabled','type'=>'tinyint','not_null'=>true,'default'=>1),
 array('name'=>'pending','type'=>'tinyint','not_null'=>true,'default'=>0),
 array('name'=>'processing_until','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'review_required','type'=>'tinyint','not_null'=>true,'default'=>0),
 array('name'=>'review_reason','type'=>'varchar','size'=>32,'not_null'=>true,'default'=>''),
 array('name'=>'last_checked','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0)
),array(
 array('type'=>'primary','columns'=>array('id_rule')),
 array('type'=>'unique','name'=>'bstc_root_topic','columns'=>array('root_topic')),
 array('type'=>'index','name'=>'bstc_current_topic','columns'=>array('current_topic')),
 array('type'=>'index','name'=>'bstc_enabled_processing','columns'=>array('enabled','processing_until'))
),array('engine'=>'InnoDB'),'ignore');
$smcFunc['db_create_table']('{db_prefix}bstc_parts',array(
 array('name'=>'id_rule','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'part_no','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'id_topic','type'=>'int','unsigned'=>true,'not_null'=>true),
 array('name'=>'previous_topic','type'=>'int','unsigned'=>true,'not_null'=>true)
),array(array('type'=>'primary','columns'=>array('id_rule','part_no')),array('type'=>'unique','name'=>'bstc_part_topic','columns'=>array('id_topic'))),array('engine'=>'InnoDB'),'ignore');
// PostgreSQL's add-column helper sets NOT NULL after creating the column;
// backfill old rows before enforcing that constraint. Safe to rerun.
$columns=$smcFunc['db_list_columns']('{db_prefix}bstc_rules',true);
foreach(array('first_part'=>array('type'=>'int','unsigned'=>true,'default'=>1),'review_required'=>array('type'=>'tinyint','default'=>0),'review_reason'=>array('type'=>'varchar','size'=>32,'default'=>''),'last_checked'=>array('type'=>'int','unsigned'=>true,'default'=>0)) as $name=>$spec) {
 $col=array('name'=>$name,'not_null'=>false)+$spec;
 if (!isset($columns[$name])) $smcFunc['db_add_column']('{db_prefix}bstc_rules',$col,array(),'ignore');
 if (!isset($columns[$name]) || empty($columns[$name]['not_null'])) {
  $smcFunc['db_query']('', 'UPDATE {db_prefix}bstc_rules SET '.$name.' = '.(is_int($spec['default'])?'{int:default}':'{string:default}').' WHERE '.$name.' IS NULL',array('default'=>$spec['default']));
  $col['not_null']=true; $smcFunc['db_change_column']('{db_prefix}bstc_rules',$name,$col);
 }
}
if (!isset($columns['opening'])) $smcFunc['db_add_column']('{db_prefix}bstc_rules',array('name'=>'opening','type'=>'text'),array(),'ignore');
// Emoji are stored as codes on MySQL, so titles need more room than the limit on the form.
if (isset($columns['title_pattern']) && (int)$columns['title_pattern']['size']<1000) $smcFunc['db_change_column']('{db_prefix}bstc_rules','title_pattern',array('name'=>'title_pattern','type'=>'varchar','size'=>1000,'not_null'=>true));
// Until 1.2.0 the first part of each rule was not in the list of parts.
$smcFunc['db_query']('', 'INSERT INTO {db_prefix}bstc_parts (id_rule, part_no, id_topic, previous_topic)
 SELECT r.id_rule, 1, r.root_topic, 0 FROM {db_prefix}bstc_rules AS r INNER JOIN {db_prefix}topics AS t ON (t.id_topic=r.root_topic)
 WHERE NOT EXISTS (SELECT 1 FROM {db_prefix}bstc_parts AS p WHERE (p.id_rule=r.id_rule AND p.part_no=r.first_part) OR p.id_topic=r.root_topic)',array());
// Parts whose topics were deleted.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bstc_parts WHERE id_topic NOT IN (SELECT id_topic FROM {db_prefix}topics)',array());

$defaults=array('bstc_lock_old'=>1,'bstc_carry_sticky'=>1,'bstc_skip_quiet'=>0,'bstc_notify'=>0,'bstc_enabled'=>0,'bstc_copy_subscribers'=>$is_new?1:0,'bstc_max_per_run'=>5,'bstc_poster_id'=>0,'bstc_link_reply'=>0,'bstc_forum_timezone'=>0,'bstc_notice_old'=>1);
$changes=array();foreach($defaults as $key=>$value) if(!isset($modSettings[$key])) $changes[$key]=$value;
// Settings that let ordinary pages skip the database.
$watch=array();$has=0;
$q=$smcFunc['db_query']('', 'SELECT current_topic,max_posts,enabled FROM {db_prefix}bstc_rules ORDER BY id_rule',array());
while($row=$smcFunc['db_fetch_assoc']($q)) { $has=1; if($row['enabled'] && (int)$row['max_posts']>=2) $watch[(int)$row['current_topic']]=(int)$row['max_posts']; }
$smcFunc['db_free_result']($q);
$changes+=array('bstc_has_rules'=>$has,'bstc_watch'=>$watch?json_encode($watch):'');
updateSettings($changes);

// Hourly scheduled task (1.1.0), so count-based rules are checked more often than daily maintenance.
$q=$smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task={string:task} LIMIT 1',array('task'=>'bstc_check'));
$task=$smcFunc['db_fetch_assoc']($q);$smcFunc['db_free_result']($q);
if (!$task) {
 // SMF fills this table with fixed numbers, which PostgreSQL's own counter doesn't know about.
 $q=$smcFunc['db_query']('', 'SELECT MAX(id_task) FROM {db_prefix}scheduled_tasks',array());
 list($last)=$smcFunc['db_fetch_row']($q);$smcFunc['db_free_result']($q);
 if ($smcFunc['db_title']===POSTGRE_TITLE) $smcFunc['db_query']('', 'SELECT setval({string:seq}, {int:next})',array('seq'=>$GLOBALS['db_prefix'].'scheduled_tasks_seq','next'=>(int)$last+1,'db_error_skip'=>true));
 $smcFunc['db_insert']('insert','{db_prefix}scheduled_tasks',
  array('id_task'=>'int','next_time'=>'int','time_offset'=>'int','time_regularity'=>'int','time_unit'=>'string-1','disabled'=>'int','task'=>'string-24','callable'=>'string-60'),
  array((int)$last+1,time()+3600,0,1,'h',0,'bstc_check','$sourcedir/BSTopicContinuations.php|BSTC_scheduled'),array('id_task'));
 updateSettings(array('next_task_time'=>min((int)($modSettings['next_task_time']??PHP_INT_MAX),time()+3600)));
}
})();
