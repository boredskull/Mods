<?php
/**
 * Wiki Posts 1.1.1 - install and upgrade. Existing tables, revisions and settings are kept.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bswiki_posts', array(
    array('name'=>'id_msg','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'wiki_enabled','type'=>'tinyint','unsigned'=>true,'null'=>false,'default'=>1),
    array('name'=>'version','type'=>'int','unsigned'=>true,'null'=>false,'default'=>1),
    array('name'=>'created_by','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'updated_at','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
), array(array('type'=>'primary','columns'=>array('id_msg'))), array(), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bswiki_revisions', array(
    array('name'=>'id_revision','type'=>'int','unsigned'=>true,'null'=>false,'auto'=>true),
    array('name'=>'id_msg','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'version','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'id_editor','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'created_at','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'subject','type'=>'varchar','size'=>255,'null'=>false),
    array('name'=>'body','type'=>'mediumtext','null'=>false),
    array('name'=>'edit_summary','type'=>'varchar','size'=>200,'null'=>false,'default'=>''),
    array('name'=>'hidden','type'=>'tinyint','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'hidden_by','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
), array(
    array('type'=>'primary','columns'=>array('id_revision')),
    array('type'=>'unique','name'=>'msg_version','columns'=>array('id_msg','version')),
    array('type'=>'index','name'=>'msg_latest','columns'=>array('id_msg','created_at')),
), array(), 'ignore');
// 1.1.0: hiding revisions (added to tables made by 1.0.x).
$smcFunc['db_add_column']('{db_prefix}bswiki_revisions', array('name'=>'hidden','type'=>'tinyint','unsigned'=>true,'null'=>false,'default'=>0), array(), 'ignore');
$smcFunc['db_add_column']('{db_prefix}bswiki_revisions', array('name'=>'hidden_by','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0), array(), 'ignore');
$smcFunc['db_add_index']('{db_prefix}bswiki_revisions', array('type'=>'index','name'=>'recent','columns'=>array('created_at')), array(), 'ignore');
// 1.1.0: watchers.
$smcFunc['db_create_table']('{db_prefix}bswiki_watch', array(
    array('name'=>'id_msg','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'null'=>false),
), array(array('type'=>'primary','columns'=>array('id_msg','id_member')), array('type'=>'index','name'=>'member','columns'=>array('id_member'))), array(), 'ignore');
$defaults = array('bsw_enabled'=>1,'bsw_creators'=>'1','bsw_editors'=>'1','bsw_notify'=>1,'bsw_keep'=>0,'bsw_autowatch'=>1);
$updates = array();
foreach ($defaults as $key=>$value) if (!isset($modSettings[$key])) $updates[$key]=$value;
if ($updates) updateSettings($updates);
