<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if(!defined('SMF'))die('No direct access');
global $smcFunc,$modSettings;
db_extend('packages');
foreach(array('bsba_requests','bsba_appeals','bsba_events','bsba_notes','bsba_rate_buckets') as $table)$smcFunc['db_drop_table']('{db_prefix}'.$table);
$keys=array('bsba_enabled','bsba_allow_shortening','bsba_notify_member','bsba_notify_staff','bsba_reappeal_days','bsba_ban_link','bsba_keep_days','bsba_open');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})',array('keys'=>$keys));
foreach($keys as $key)unset($modSettings[$key]);
updateSettings(array('settings_updated'=>time()));
