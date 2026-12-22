<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if (!defined('SMF')) die('No direct access');
global $smcFunc,$modSettings;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bstc_parts');
$smcFunc['db_drop_table']('{db_prefix}bstc_rules');
$keys=array('bstc_enabled','bstc_copy_subscribers','bstc_max_per_run','bstc_has_rules','bstc_poster_id','bstc_link_reply','bstc_forum_timezone','bstc_notice_old','bstc_lock_old','bstc_carry_sticky','bstc_skip_quiet','bstc_notify','bstc_watch');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})',array('keys'=>$keys));
foreach($keys as $key) unset($modSettings[$key]);
updateSettings(array('settings_updated'=>time()));
