<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if (!defined('SMF')) die('SMF only');
global $smcFunc,$modSettings;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bsd_comments');
$smcFunc['db_drop_table']('{db_prefix}bsd_revisions');
$smcFunc['db_drop_table']('{db_prefix}bsd_drafts');
$keys=array('bsd_enabled','bsd_groups','bsd_use_editor','bsd_menu_button','bsd_alerts','bsd_keep_days','bsd_open');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type={string:type}',array('type'=>'bsd'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})',array('keys'=>$keys));
foreach ($keys as $key) unset($modSettings[$key]);
updateSettings(array('settings_updated'=>time()));
