<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if (!defined('SMF')) die('No direct access');
global $smcFunc,$modSettings;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bsec_claims');
$smcFunc['db_drop_table']('{db_prefix}bsec_pages');
$smcFunc['db_drop_table']('{db_prefix}bsec_queue');
$keys=array('bsec_domains','bsec_publish_enabled','bsec_publish_board','bsec_publish_member','bsec_publish_secret','bsec_publish_secret_encrypted','bsec_strip_tracking','bsec_auto','bsec_avatars');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})',array('keys'=>$keys));
foreach($keys as $key) unset($modSettings[$key]);
updateSettings(array('settings_updated'=>time()));
