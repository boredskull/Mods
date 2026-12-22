<?php
if(!defined('SMF'))die('No direct access');
global $smcFunc,$modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bsba_requests', array(
 array('name'=>'id_request','type'=>'int','unsigned'=>true,'auto'=>true),
 array('name'=>'id_member','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_ban_group','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'token_hash','type'=>'char','size'=>64,'not_null'=>true),
 array('name'=>'appeal_text','type'=>'text','not_null'=>true),
 array('name'=>'created_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'expires_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'email_hash','type'=>'char','size'=>64,'not_null'=>true,'default'=>'')
), array(
 array('type'=>'primary','columns'=>array('id_request')),
 array('type'=>'unique','columns'=>array('id_member','id_ban_group'),'name'=>'bsba_requests_1'),
 array('type'=>'unique','columns'=>array('token_hash'),'name'=>'bsba_requests_2')
), array('engine'=>'InnoDB'), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsba_appeals', array(
 array('name'=>'id_appeal','type'=>'int','unsigned'=>true,'auto'=>true),
 array('name'=>'id_member','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_ban_group','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'appeal_text','type'=>'text','not_null'=>true),
 array('name'=>'status','type'=>'varchar','size'=>20,'not_null'=>true),
 array('name'=>'id_reviewer','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'decision_note','type'=>'text','not_null'=>true),
 array('name'=>'created_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'updated_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_assignee','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'waiting','type'=>'smallint','unsigned'=>true,'not_null'=>true,'default'=>0)
), array(
 array('type'=>'primary','columns'=>array('id_appeal')),
 array('type'=>'unique','columns'=>array('id_member','id_ban_group'),'name'=>'bsba_appeals_1'),
 array('type'=>'index','columns'=>array('status','updated_at'),'name'=>'bsba_appeals_2')
), array('engine'=>'InnoDB'), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsba_events', array(
 array('name'=>'id_event','type'=>'int','unsigned'=>true,'auto'=>true),
 array('name'=>'id_actor','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_member','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_ban_group','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'action','type'=>'varchar','size'=>40,'not_null'=>true),
 array('name'=>'details','type'=>'text','not_null'=>true),
 array('name'=>'created_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0)
), array(
 array('type'=>'primary','columns'=>array('id_event')),
 array('type'=>'index','columns'=>array('created_at'),'name'=>'bsba_events_1'),
 array('type'=>'index','columns'=>array('id_member','id_ban_group'),'name'=>'bsba_events_2')
), array('engine'=>'InnoDB'), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsba_notes', array(
 array('name'=>'id_note','type'=>'int','unsigned'=>true,'auto'=>true),
 array('name'=>'id_appeal','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_member','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'id_author','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'kind','type'=>'smallint','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'body','type'=>'text','not_null'=>true),
 array('name'=>'created_at','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0)
), array(
 array('type'=>'primary','columns'=>array('id_note')),
 array('type'=>'index','columns'=>array('id_appeal','created_at'),'name'=>'bsba_notes_1')
), array('engine'=>'InnoDB'), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsba_rate_buckets', array(
 array('name'=>'scope_hash','type'=>'char','size'=>64,'not_null'=>true),
 array('name'=>'window_start','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
 array('name'=>'hits','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0)
), array(
 array('type'=>'primary','columns'=>array('scope_hash','window_start'))
), array('engine'=>'InnoDB'), 'ignore');

// Upgrade older schemas without raw SQL DDL. Backfill before enforcing NOT NULL on PostgreSQL.
foreach (array(
 array('bsba_appeals','id_assignee','int',0),
 array('bsba_requests','email_hash','char',''),
 array('bsba_appeals','waiting','smallint',0),
 array('bsba_notes','kind','smallint',0),
) as $spec) {
 list($table,$field,$type,$default)=$spec;
 $name='{db_prefix}'.$table;
 if (in_array($field,$smcFunc['db_list_columns']($name,false),true)) continue;
 $column=array('name'=>$field,'type'=>$type,'not_null'=>false,'default'=>$default);
 if($type==='char')$column['size']=64;else $column['unsigned']=true;
 $smcFunc['db_add_column']($name,$column,array(),'ignore');
 // Requests from before email binding can't be trusted, so members ask for a new link.
 if($type==='char')$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsba_requests',array());
 else $smcFunc['db_query']('', 'UPDATE '.$name.' SET '.$field.'={int:zero} WHERE '.$field.' IS NULL',array('zero'=>0));
 $column['not_null']=true;
 $smcFunc['db_change_column']($name,$field,$column);
}
// 1.2.0: an index for one case's history.
$smcFunc['db_add_index']('{db_prefix}bsba_events',array('type'=>'index','columns'=>array('id_member','id_ban_group'),'name'=>'bsba_events_2'),array(),'ignore');
// Replaced by bsba_rate_buckets in 1.0.2 and unused since.
$smcFunc['db_drop_table']('{db_prefix}bsba_rate');
$request=$smcFunc['db_query']('','SELECT COUNT(*) FROM {db_prefix}bsba_appeals WHERE status={string:open}',array('open'=>'open'));
list($open)=$smcFunc['db_fetch_row']($request);$smcFunc['db_free_result']($request);
$defaults=array('bsba_enabled'=>0,'bsba_allow_shortening'=>0,'bsba_notify_member'=>1,'bsba_notify_staff'=>0,'bsba_ban_link'=>1,'bsba_reappeal_days'=>0,'bsba_keep_days'=>0);$changes=array('bsba_open'=>(int)$open);
foreach($defaults as $key=>$value)if(!isset($modSettings[$key]))$changes[$key]=$value;
updateSettings($changes);
