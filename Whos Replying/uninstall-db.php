<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if (!defined('SMF')) die('No direct access...');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bswr_presence');
$keys=array('bswr_enabled','bswr_show_viewers','bswr_poll_seconds','bswr_ttl_seconds','bswr_max_users','bswr_full_editor','bswr_allow_always','bswr_profile_links','bswr_show_editors',
    'bswr_presence','bswr_live','bswr_live_mode','bswr_live_counts','bswr_live_poll','bswr_live_guests','bswr_sse','bswr_sse_seconds','bswr_live_background','bswr_boards');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys'=>$keys));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}themes WHERE variable IN ({array_string:vars})', array('vars'=>array('bswr_always','bswr_live_pref')));
foreach($keys as $key) unset($modSettings[$key]);
updateSettings(array('settings_updated'=>time()));
