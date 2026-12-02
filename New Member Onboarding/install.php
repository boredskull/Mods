<?php
if (!defined('SMF')) die;
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bsno_ack', array(
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'acknowledged','type'=>'int','unsigned'=>true,'not_null'=>true,'default'=>0),
), array(array('type'=>'primary','columns'=>array('id_member'))), array(), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsno_state', array(
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'kind','type'=>'varchar','size'=>12,'not_null'=>true),
    array('name'=>'generation','type'=>'varchar','size'=>64,'not_null'=>true,'default'=>''),
), array(array('type'=>'primary','columns'=>array('id_member','kind'))), array(), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bsno_rules_ack', array(
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'not_null'=>true),
    array('name'=>'revision','type'=>'varchar','size'=>64,'not_null'=>true),
), array(array('type'=>'primary','columns'=>array('id_member','revision'))), array(), 'ignore');
$defaults = array('bsno_enabled'=>0,'bsno_avatar'=>1,'bsno_intro'=>1,'bsno_rules'=>1,'bsno_post'=>1,'bsno_intro_board'=>0,'bsno_rules_url'=>'','bsno_rules_updated'=>0,'bsno_installed_at'=>time(),'bsno_include_existing'=>isset($modSettings['bsno_enabled']) ? 1 : 0,'bsno_generation'=>bin2hex(random_bytes(16)));
$update = array(); foreach ($defaults as $key=>$value) if (!isset($modSettings[$key])) $update[$key]=$value;
if ($update) updateSettings($update);
