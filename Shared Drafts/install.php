<?php
if (!defined('SMF')) die('SMF only');
// In a function, so that none of these names can clash with SMF's own, such as $settings.
(function()
{
 global $smcFunc,$modSettings;
 db_extend('packages');
 $smcFunc['db_create_table']('{db_prefix}bsd_drafts', array(
  array('name'=>'id_draft','type'=>'int','null'=>false,'unsigned'=>true,'auto'=>true),
  array('name'=>'id_creator','type'=>'mediumint','null'=>false,'unsigned'=>true),
  array('name'=>'id_board','type'=>'smallint','null'=>false,'unsigned'=>true),
  array('name'=>'subject','type'=>'varchar','null'=>false,'size'=>255),
  array('name'=>'body','type'=>'mediumtext','null'=>false),
  array('name'=>'version','type'=>'int','null'=>false,'unsigned'=>true,'default'=>1),
  array('name'=>'status','type'=>'varchar','null'=>false,'size'=>16,'default'=>'draft'),
  array('name'=>'publisher','type'=>'mediumint','null'=>false,'unsigned'=>true,'default'=>0),
  array('name'=>'id_topic','type'=>'int','null'=>false,'unsigned'=>true,'default'=>0),
  array('name'=>'created_at','type'=>'int','null'=>false,'unsigned'=>true),
  array('name'=>'updated_at','type'=>'int','null'=>false,'unsigned'=>true),
  array('name'=>'publish_subject','type'=>'varchar','null'=>false,'size'=>255,'default'=>''),
  array('name'=>'editing_member','type'=>'mediumint','null'=>false,'unsigned'=>true,'default'=>0),
  array('name'=>'editing_since','type'=>'int','null'=>false,'unsigned'=>true,'default'=>0),
  array('name'=>'ready_member','type'=>'mediumint','null'=>false,'unsigned'=>true,'default'=>0),
  array('name'=>'num_comments','type'=>'int','null'=>false,'unsigned'=>true,'default'=>0),
 ), array(array('type'=>'primary','columns'=>array('id_draft')),array('type'=>'index','name'=>'draft_status','columns'=>array('status','updated_at'))), array('engine'=>'InnoDB'), 'ignore');
 $smcFunc['db_create_table']('{db_prefix}bsd_revisions', array(
  array('name'=>'id_revision','type'=>'int','null'=>false,'unsigned'=>true,'auto'=>true),
  array('name'=>'id_draft','type'=>'int','null'=>false,'unsigned'=>true),
  array('name'=>'version','type'=>'int','null'=>false,'unsigned'=>true),
  array('name'=>'id_editor','type'=>'mediumint','null'=>false,'unsigned'=>true),
  array('name'=>'subject','type'=>'varchar','null'=>false,'size'=>255),
  array('name'=>'body','type'=>'mediumtext','null'=>false),
  array('name'=>'id_board','type'=>'smallint','null'=>false,'unsigned'=>true),
  array('name'=>'summary','type'=>'varchar','null'=>false,'size'=>255,'default'=>''),
  array('name'=>'edited_at','type'=>'int','null'=>false,'unsigned'=>true),
 ), array(array('type'=>'primary','columns'=>array('id_revision')),array('type'=>'unique','name'=>'draft_version','columns'=>array('id_draft','version'))), array('engine'=>'InnoDB'), 'ignore');
 $smcFunc['db_create_table']('{db_prefix}bsd_comments', array(
  array('name'=>'id_comment','type'=>'int','null'=>false,'unsigned'=>true,'auto'=>true),
  array('name'=>'id_draft','type'=>'int','null'=>false,'unsigned'=>true),
  array('name'=>'id_member','type'=>'mediumint','null'=>false,'unsigned'=>true),
  array('name'=>'body','type'=>'text','null'=>false),
  array('name'=>'posted_at','type'=>'int','null'=>false,'unsigned'=>true),
 ), array(array('type'=>'primary','columns'=>array('id_comment')),array('type'=>'index','name'=>'bsd_comment_draft','columns'=>array('id_draft'))), array('engine'=>'InnoDB'), 'ignore');
 // Columns newer than the tables. PostgreSQL won't add a NOT NULL column to a table with rows, so fill it in first.
 $have=$smcFunc['db_list_columns']('{db_prefix}bsd_drafts',false);
 foreach (array('publish_subject'=>'varchar','editing_member'=>'mediumint','editing_since'=>'int','ready_member'=>'mediumint','num_comments'=>'int') as $field=>$type)
 {
  if (in_array($field,$have,true)) continue;
  $column=array('name'=>$field,'type'=>$type,'not_null'=>false,'default'=>$type==='varchar' ? '' : 0);
  if ($type==='varchar') $column['size']=255; else $column['unsigned']=true;
  $smcFunc['db_add_column']('{db_prefix}bsd_drafts',$column,array(),'ignore');
  $smcFunc['db_query']('', 'UPDATE {db_prefix}bsd_drafts SET '.$field.'='.($type==='varchar' ? '{string:value}' : '{int:value}').' WHERE '.$field.' IS NULL',array('value'=>$column['default']));
  $column['not_null']=true;
  $smcFunc['db_change_column']('{db_prefix}bsd_drafts',$field,$column);
 }
 // Open drafts for each board, for the menu button.
 $open=array();
 $request=$smcFunc['db_query']('', 'SELECT id_board,COUNT(*) FROM {db_prefix}bsd_drafts WHERE status={string:draft} GROUP BY id_board ORDER BY id_board',array('draft'=>'draft'));
 while ($row=$smcFunc['db_fetch_row']($request)) $open[]=$row[0].':'.$row[1];
 $smcFunc['db_free_result']($request);
 $settings=array('bsd_open'=>implode(',',$open));
 foreach (array('bsd_enabled'=>1,'bsd_groups'=>'','bsd_use_editor'=>1,'bsd_menu_button'=>1,'bsd_alerts'=>1,'bsd_keep_days'=>0) as $key=>$value)
  if (!isset($modSettings[$key])) $settings[$key]=$value;
 updateSettings($settings);
})();
