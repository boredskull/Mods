<?php
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');
$tables = array(
'bsmt_log'=>array(array(
    array('name'=>'id_log','type'=>'int','not_null'=>true,'unsigned'=>true,'auto'=>true),
    array('name'=>'id_actor','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'kind','type'=>'varchar','not_null'=>true,'size'=>40),
    array('name'=>'id_object','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'details','type'=>'text','not_null'=>true),
    array('name'=>'created_at','type'=>'int','not_null'=>true,'unsigned'=>true)),array(array('type'=>'primary','columns'=>array('id_log')),array('name'=>'idx_log_date','type'=>'index','columns'=>array('created_at')))),
'bsmt_templates'=>array(array(
    array('name'=>'id_template','type'=>'int','not_null'=>true,'unsigned'=>true,'auto'=>true),
    array('name'=>'title','type'=>'varchar','not_null'=>true,'size'=>255),
    array('name'=>'body','type'=>'text','not_null'=>true),
    array('name'=>'active','type'=>'tinyint','not_null'=>true,'unsigned'=>true,'default'=>1)),array(array('type'=>'primary','columns'=>array('id_template')))),
'bsmt_assignments'=>array(array(
    array('name'=>'id_report','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'id_assignee','type'=>'int','not_null'=>true,'unsigned'=>true,'default'=>0),
    array('name'=>'updated_by','type'=>'int','not_null'=>true,'unsigned'=>true,'default'=>0),
    array('name'=>'updated_at','type'=>'int','not_null'=>true,'unsigned'=>true,'default'=>0)),array(array('type'=>'primary','columns'=>array('id_report')))),
'bsmt_notes'=>array(array(
    array('name'=>'id_note','type'=>'int','not_null'=>true,'unsigned'=>true,'auto'=>true),
    array('name'=>'id_report','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'id_author','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'note','type'=>'text','not_null'=>true),
    array('name'=>'created_at','type'=>'int','not_null'=>true,'unsigned'=>true)),array(array('type'=>'primary','columns'=>array('id_note')),array('name'=>'idx_report','type'=>'index','columns'=>array('id_report')))),
'bsmt_revisions'=>array(array(
    array('name'=>'id_revision','type'=>'int','not_null'=>true,'unsigned'=>true,'auto'=>true),
    array('name'=>'id_msg','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'id_editor','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'subject','type'=>'varchar','not_null'=>true,'size'=>255),
    array('name'=>'body','type'=>'mediumtext','not_null'=>true),
    array('name'=>'created_at','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'summary','type'=>'varchar','not_null'=>true,'size'=>255),
    array('name'=>'after_hash','type'=>'char','not_null'=>true,'size'=>64,'default'=>''),
    array('name'=>'confirmed','type'=>'tinyint','not_null'=>true,'unsigned'=>true,'default'=>0)),array(array('type'=>'primary','columns'=>array('id_revision')),array('name'=>'idx_post_revision','type'=>'index','columns'=>array('id_msg','id_revision')))),
'bsmt_post_restrictions'=>array(array(
    array('name'=>'id_member','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'expires_at','type'=>'int','not_null'=>true,'unsigned'=>true),
    array('name'=>'warning_level','type'=>'smallint','not_null'=>true,'unsigned'=>true,'default'=>0)),array(array('type'=>'primary','columns'=>array('id_member')))),
);
foreach ($tables as $name=>$schema) $smcFunc['db_create_table']('{db_prefix}'.$name,$schema[0],$schema[1],array(),'ignore');
// Add missing columns independently; PostgreSQL requires backfill before NOT NULL.
$table = '{db_prefix}bsmt_revisions';
$columns = $smcFunc['db_list_columns']($table, false);
foreach (array('after_hash'=>array('type'=>'char','size'=>64,'default'=>''), 'confirmed'=>array('type'=>'tinyint','default'=>1)) as $name=>$def) {
    if (!in_array($name,$columns,true)) {
        $smcFunc['db_add_column']($table,array('name'=>$name,'not_null'=>false)+$def,array(),'ignore');
    }
    // Also repairs interrupted previous migrations. Names are fixed constants above.
    $smcFunc['db_query']('', 'UPDATE '.$table.' SET '.$name.' = {'.($name==='confirmed'?'int':'string').':val} WHERE '.$name.' IS NULL',array('val'=>$def['default']));
    if (!in_array($name,$columns,true)) $smcFunc['db_change_column']($table,$name,array('name'=>$name,'not_null'=>true)+$def);
}
$defaults=array('bsmt_history'=>1,'bsmt_history_visibility'=>'moderators','bsmt_warning_ban_enabled'=>0,'bsmt_warning_threshold'=>60,'bsmt_warning_hours'=>24,'bsmt_history_days'=>90);
$missing=array_diff_key($defaults,$modSettings);
if ($missing) updateSettings($missing);

// Seed example private messages only when no templates have ever been created.
// Existing communities keep their templates unchanged, including disabled entries.
$bsmt_template_count = $smcFunc['db_query']('', 'SELECT COUNT(*) AS template_count FROM {db_prefix}bsmt_templates');
$bsmt_existing = $smcFunc['db_fetch_assoc']($bsmt_template_count);
$smcFunc['db_free_result']($bsmt_template_count);
if (empty($bsmt_existing['template_count'])) {
    $bsmt_presets = array(
        array('Report received', "Hello,\n\nThank you for bringing this to the moderation team's attention. We have received your report and will review it against our community rules.\n\nWe may not be able to share the outcome of any action involving another member, but we appreciate you taking the time to flag the concern.\n\nKind regards,\nThe Moderation Team"),
        array('Friendly community reminder', "Hello,\n\nWe're getting in touch with a friendly reminder about our community guidelines. Please take a moment to review the relevant rules before posting again.\n\nWe understand that discussions can become heated, and we appreciate your help in keeping the forum welcoming and constructive.\n\nKind regards,\nThe Moderation Team"),
        array('Moderation warning follow-up', "Hello,\n\nWe're contacting you following a moderation review of recent activity on the forum. Some content has raised concerns under our community rules.\n\nPlease review the rules and avoid repeating the behaviour. Further breaches may result in additional moderation action, in line with forum policy.\n\nIf you have questions about this message, please reply calmly and we'll do our best to clarify.\n\nKind regards,\nThe Moderation Team"),
        array('Report review completed', "Hello,\n\nThank you for your patience. The moderation team has now reviewed the report you submitted. We have assessed it under the forum rules and consider our review complete.\n\nFor privacy reasons, we may not be able to discuss any action relating to other members. If you notice further concerns, please use the report function.\n\nKind regards,\nThe Moderation Team"),
        array('Request to edit a post', "Hello,\n\nCould you please review and edit your recent post so that it follows our community guidelines? In particular, please check the wording and ensure the discussion stays respectful and on topic.\n\nIf you're unsure what needs changing, please reply to this message.\n\nThanks for your cooperation,\nThe Moderation Team")
    );
    foreach ($bsmt_presets as $bsmt_preset) {
        $smcFunc['db_insert']('', '{db_prefix}bsmt_templates', array('title'=>'string-255','body'=>'string-65534','active'=>'int'), array($bsmt_preset[0],$bsmt_preset[1],1), array('id_template'));
    }
}
