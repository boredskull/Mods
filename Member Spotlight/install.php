<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc,$modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bsms_history',array(
    array('name'=>'id_history','type'=>'int','unsigned'=>true,'auto'=>true),
    array('name'=>'period_key','type'=>'varchar','size'=>16,'not_null'=>true),
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'selected_at','type'=>'int','unsigned'=>true,'not_null'=>true),
    array('name'=>'method','type'=>'varchar','size'=>16,'not_null'=>true),
),array(array('type'=>'primary','columns'=>array('id_history')),array('type'=>'unique','name'=>'period_key','columns'=>array('period_key')),array('type'=>'index','name'=>'member','columns'=>array('id_member'))),array(),'ignore');
$smcFunc['db_create_table']('{db_prefix}bsms_optouts',array(
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'opted_at','type'=>'int','unsigned'=>true,'not_null'=>true),
),array(array('type'=>'primary','columns'=>array('id_member'))),array(),'ignore');
$defaults=array('bsms_enabled'=>0,'bsms_show_index'=>1,'bsms_period'=>'weekly','bsms_mode'=>'manual','bsms_weekly_enabled'=>1,'bsms_monthly_enabled'=>1,'bsms_mode_weekly'=>'manual','bsms_mode_monthly'=>'manual');
$updates=array();foreach($defaults as $k=>$v) if(!isset($modSettings[$k]))$updates[$k]=$v;
if($updates) updateSettings($updates);

// Append-only selection audit; preserve existing current periods when upgrading.
$smcFunc['db_create_table']('{db_prefix}bsms_selection_audit',array(
    array('name'=>'id_audit','type'=>'int','unsigned'=>true,'auto'=>true),
    array('name'=>'period_key','type'=>'varchar','size'=>16,'not_null'=>true),
    array('name'=>'previous_member','type'=>'mediumint','default'=>0,'unsigned'=>true,'not_null'=>true),
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'selected_at','type'=>'int','unsigned'=>true,'not_null'=>true),
    array('name'=>'method','type'=>'varchar','size'=>16,'not_null'=>true),
),array(array('type'=>'primary','columns'=>array('id_audit')),array('type'=>'index','name'=>'member','columns'=>array('id_member')),array('type'=>'index','name'=>'period','columns'=>array('period_key'))),array(),'ignore');
$smcFunc['db_query']('', 'INSERT INTO {db_prefix}bsms_selection_audit (period_key,previous_member,id_member,selected_at,method) SELECT h.period_key,0,h.id_member,h.selected_at,h.method FROM {db_prefix}bsms_history AS h WHERE NOT EXISTS (SELECT 1 FROM {db_prefix}bsms_selection_audit AS a WHERE a.period_key=h.period_key)',array());

// Optional public recognition message, keyed to the spotlight period.
$smcFunc['db_create_table']('{db_prefix}bsms_reasons',array(
    array('name'=>'period_key','type'=>'varchar','size'=>16,'not_null'=>true),
    array('name'=>'reason','type'=>'varchar','size'=>500,'not_null'=>true),
),array(array('type'=>'primary','columns'=>array('period_key'))),array(),'ignore');

// Trust Levels rewards are recorded once per member per award period.
$smcFunc['db_create_table']('{db_prefix}bsms_trust_awards',array(
    array('name'=>'period_key','type'=>'varchar','size'=>16,'not_null'=>true),
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'awarded_at','type'=>'int','unsigned'=>true,'not_null'=>true),
    array('name'=>'old_level','type'=>'tinyint','unsigned'=>true,'not_null'=>true),
    array('name'=>'new_level','type'=>'tinyint','unsigned'=>true,'not_null'=>true),
),array(array('type'=>'primary','columns'=>array('period_key','id_member'))),array(),'ignore');

// Remember which periods have somebody, so the board index doesn't have to ask.
$bsms_r=$smcFunc['db_query']('', 'SELECT period_key FROM {db_prefix}bsms_history ORDER BY selected_at DESC LIMIT 10',array());
$bsms_keys=array(); while($bsms_row=$smcFunc['db_fetch_assoc']($bsms_r)) $bsms_keys[]=$bsms_row['period_key'];
$smcFunc['db_free_result']($bsms_r);
updateSettings(array('bsms_chosen'=>$bsms_keys ? implode(',',$bsms_keys) : 'none'));
