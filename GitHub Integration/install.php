<?php
if (!defined('SMF')) die('SMF only');
global $smcFunc, $modSettings, $sourcedir, $txt;
require_once($sourcedir . '/GitHubIntegration.php');
// Encrypt legacy secrets before deleting plaintext; never silently discard a configured secret.
if (!empty($modSettings['bsgi_secret']))
{
    try { $encrypted = bsgi_encrypt((string)$modSettings['bsgi_secret']); }
    catch (Throwable $e) { bsgi_lang(); fatal_error($txt['bsgi_crypto_error'], false); }
    updateSettings(array('bsgi_secret_encrypted'=>$encrypted,'bsgi_secret'=>null));
}
elseif (isset($modSettings['bsgi_secret'])) updateSettings(array('bsgi_secret'=>null));
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bsgi_snapshots',array(
    array('name'=>'snapshot_key','type'=>'varchar','size'=>40,'not_null'=>true),
    array('name'=>'payload','type'=>'mediumtext','not_null'=>true),
    array('name'=>'status','type'=>'varchar','size'=>16,'not_null'=>true),
    array('name'=>'attempted','type'=>'int','not_null'=>true,'default'=>0),
    array('name'=>'next_try','type'=>'int','not_null'=>true,'default'=>0),
),array(array('type'=>'primary','columns'=>array('snapshot_key'))),array('engine'=>'InnoDB'),'ignore');
$smcFunc['db_create_table']('{db_prefix}bsgi_gate',array(
    array('name'=>'id_gate','type'=>'int','not_null'=>true),
    array('name'=>'next_run','type'=>'int','not_null'=>true,'default'=>0),
),array(array('type'=>'primary','columns'=>array('id_gate'))),array('engine'=>'InnoDB'),'ignore');
$smcFunc['db_create_table']('{db_prefix}bsgi_deliveries',array(
    array('name'=>'delivery_key','type'=>'varchar','size'=>64,'not_null'=>true),
    array('name'=>'status','type'=>'varchar','size'=>12,'not_null'=>true),
    array('name'=>'touched','type'=>'int','not_null'=>true,'default'=>0),
),array(array('type'=>'primary','columns'=>array('delivery_key')),array('name'=>'touched','type'=>'index','columns'=>array('touched'))),array('engine'=>'InnoDB'),'ignore');
$smcFunc['db_insert']('ignore','{db_prefix}bsgi_gate',array('id_gate'=>'int','next_run'=>'int'),array(1,0),array('id_gate'));
$smcFunc['db_create_table']('{db_prefix}bsgi_posts',array(
    array('name'=>'event_key','type'=>'varchar','size'=>64,'not_null'=>true),
),array(array('type'=>'primary','columns'=>array('event_key'))),array('engine'=>'InnoDB'),'ignore');
// 1.1.1 changed how board-post revisions are keyed. If topics were already published,
// the first refresh of each resource after this point records items without reposting.
if (!isset($modSettings['bsgi_feed_seed_before']))
{
    $q=$smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bsgi_posts',array());
    list($published)=$smcFunc['db_fetch_row']($q); $smcFunc['db_free_result']($q);
    updateSettings(array('bsgi_feed_seed_before'=>$published>0 ? time() : 1));
}
$defaults=array('bsgi_board'=>0,'bsgi_enabled'=>0,'bsgi_show_issues'=>1,'bsgi_show_prs'=>1,'bsgi_repos'=>'[]','bsgi_secret_encrypted'=>'');
$update=array(); foreach($defaults as $key=>$value) if(!isset($modSettings[$key])) $update[$key]=$value;
if($update) updateSettings($update);
$q=$smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}',array('task'=>'bsgi_refresh'));
$exists=$smcFunc['db_num_rows']($q)>0; $smcFunc['db_free_result']($q);
if (!$exists) $smcFunc['db_insert']('', '{db_prefix}scheduled_tasks',array('next_time'=>'int','time_offset'=>'int','time_regularity'=>'int','time_unit'=>'string-1','disabled'=>'int','task'=>'string','callable'=>'string'),array(time()+60,0,10,'m',0,'bsgi_refresh','$sourcedir/GitHubIntegration.php|bsgi_scheduled_task'),array('id_task'));
$q=$smcFunc['db_query']('', 'SELECT MIN(next_time) AS next_run FROM {db_prefix}scheduled_tasks WHERE disabled = 0',array());
$row=$smcFunc['db_fetch_assoc']($q); $smcFunc['db_free_result']($q);
if(!empty($row['next_run'])) updateSettings(array('next_task_time'=>(int)$row['next_run']));
