<?php
/**
 * Wiki Posts 1.2.0 - install and upgrade. Existing tables, revisions and settings are kept.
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
    array('name'=>'protected','type'=>'tinyint','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'contributors','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'last_editor','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'edited_at','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'editing_by','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'editing_at','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
), array(array('type'=>'primary','columns'=>array('id_msg')), array('type'=>'index','name'=>'latest','columns'=>array('wiki_enabled','edited_at'))), array(), 'ignore');
$smcFunc['db_create_table']('{db_prefix}bswiki_revisions', array(
    array('name'=>'id_revision','type'=>'int','unsigned'=>true,'null'=>false,'auto'=>true),
    array('name'=>'id_msg','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'version','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'id_editor','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'created_at','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'subject','type'=>'varchar','size'=>255,'null'=>false),
    array('name'=>'body','type'=>'mediumtext','null'=>false),
    array('name'=>'edit_summary','type'=>'varchar','size'=>255,'null'=>false,'default'=>''),
    array('name'=>'hidden','type'=>'tinyint','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'hidden_by','type'=>'int','unsigned'=>true,'null'=>false,'default'=>0),
    array('name'=>'minor','type'=>'tinyint','unsigned'=>true,'null'=>false,'default'=>0),
), array(
    array('type'=>'primary','columns'=>array('id_revision')),
    array('type'=>'unique','name'=>'msg_version','columns'=>array('id_msg','version')),
    array('type'=>'index','name'=>'recent','columns'=>array('created_at')),
    array('type'=>'index','name'=>'editor','columns'=>array('id_editor','created_at')),
), array(), 'ignore');
// Upgrades. PostgreSQL can't add a column that must be filled while there are rows, so columns are added first and filled afterwards.
$add = function ($table, $wanted) use ($smcFunc) {
    $have = $smcFunc['db_list_columns']('{db_prefix}' . $table);
    $new = array_values(array_diff($wanted, $have));
    foreach ($new as $name)
        $smcFunc['db_add_column']('{db_prefix}' . $table, array('name'=>$name,'type'=>in_array($name, array('hidden','minor','protected')) ? 'tinyint' : 'int','unsigned'=>true,'default'=>0), array(), 'ignore');
    foreach ($new as $name)
        $smcFunc['db_query']('', 'UPDATE {db_prefix}' . $table . ' SET ' . $name . ' = 0 WHERE ' . $name . ' IS NULL', array());
    return $new;
};
$add('bswiki_revisions', array('hidden', 'hidden_by', 'minor'));
if ($add('bswiki_posts', array('protected', 'contributors', 'last_editor', 'edited_at', 'editing_by', 'editing_at')))
{
    // Room for a summary in which emoji are stored as codes.
    $smcFunc['db_change_column']('{db_prefix}bswiki_revisions', 'edit_summary', array('type'=>'varchar','size'=>255,'null'=>false,'default'=>''));
    // What topic pages used to work out on every view.
    $smcFunc['db_query']('', 'UPDATE {db_prefix}bswiki_posts SET
        contributors = (SELECT COUNT(DISTINCT r.id_editor) FROM {db_prefix}bswiki_revisions AS r WHERE r.id_msg = {db_prefix}bswiki_posts.id_msg),
        last_editor = COALESCE((SELECT MAX(r.id_editor) FROM {db_prefix}bswiki_revisions AS r WHERE r.id_msg = {db_prefix}bswiki_posts.id_msg AND r.version = {db_prefix}bswiki_posts.version), 0),
        edited_at = COALESCE((SELECT MAX(r.created_at) FROM {db_prefix}bswiki_revisions AS r WHERE r.id_msg = {db_prefix}bswiki_posts.id_msg AND r.version = {db_prefix}bswiki_posts.version), updated_at)', array());
}
foreach (array(
    array('bswiki_posts', 'latest', array('wiki_enabled', 'edited_at')),
    array('bswiki_revisions', 'recent', array('created_at')),
    array('bswiki_revisions', 'editor', array('id_editor', 'created_at')),
) as $index)
{
    // PostgreSQL puts the table's name in front of an index's own, so look at the columns instead.
    $there = false;
    foreach ($smcFunc['db_list_indexes']('{db_prefix}' . $index[0], true) as $known)
        if (($known['columns'] ?? array()) === $index[2]) $there = true;
    if (!$there)
        $smcFunc['db_add_index']('{db_prefix}' . $index[0], array('type'=>'index','name'=>$index[1],'columns'=>$index[2]), array(), 'ignore');
}
// 1.1.0: watchers.
$smcFunc['db_create_table']('{db_prefix}bswiki_watch', array(
    array('name'=>'id_msg','type'=>'int','unsigned'=>true,'null'=>false),
    array('name'=>'id_member','type'=>'mediumint','unsigned'=>true,'null'=>false),
), array(array('type'=>'primary','columns'=>array('id_msg','id_member')), array('type'=>'index','name'=>'member','columns'=>array('id_member'))), array(), 'ignore');
$defaults = array('bsw_enabled'=>1,'bsw_creators'=>'1','bsw_editors'=>'1','bsw_notify'=>1,'bsw_keep'=>0,'bsw_autowatch'=>1,'bsw_minor'=>1,'bsw_badge'=>1);
$updates = array();
foreach ($defaults as $key=>$value) if (!isset($modSettings[$key])) $updates[$key]=$value;
if ($updates) updateSettings($updates);
// Everybody starts with alerts for watched wikis, as before; each member can now change that.
$smcFunc['db_insert']('ignore', '{db_prefix}user_alerts_prefs', array('id_member'=>'int','alert_pref'=>'string-32','alert_value'=>'int'), array(array(0, 'bswiki_watch', 1)), array('id_member', 'alert_pref'));
