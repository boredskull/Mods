<?php
if (!defined('SMF')) die('No direct access...');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bswr_presence', array(
    array('name'=>'id_topic','type'=>'int','size'=>10,'unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'id_member','type'=>'mediumint','size'=>8,'unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'state','type'=>'varchar','size'=>12,'null'=>false,'default'=>'viewing'),
    array('name'=>'updated_at','type'=>'int','size'=>10,'unsigned'=>true,'null'=>false,'default'=>0),
), array(
    array('type'=>'primary','columns'=>array('id_topic','id_member')),
    array('type'=>'index','name'=>'updated_at','columns'=>array('updated_at')),
), array('engine'=>'InnoDB'), 'ignore');
$defaults=array('bswr_enabled'=>0,'bswr_show_viewers'=>1,'bswr_poll_seconds'=>20,'bswr_ttl_seconds'=>75,'bswr_max_users'=>8,'bswr_full_editor'=>1,'bswr_allow_always'=>1,'bswr_profile_links'=>1,
    // Live topics and presence on; the stream, guests and background tabs off.
    'bswr_presence'=>1,'bswr_live'=>1,'bswr_live_mode'=>'bar','bswr_live_counts'=>1,'bswr_live_poll'=>20,'bswr_live_guests'=>0,'bswr_sse'=>0,'bswr_sse_seconds'=>25,'bswr_live_background'=>0,'bswr_boards'=>'');
$updates=array();foreach($defaults as $key=>$value)if(!isset($modSettings[$key]))$updates[$key]=$value;
// updateSettings() cannot delete a setting, so remove the retired 1.0.1 option directly.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:key}', array('key'=>'bswr_show_editors'));
unset($modSettings['bswr_show_editors']);
$updates['settings_updated']=time();
updateSettings($updates);
