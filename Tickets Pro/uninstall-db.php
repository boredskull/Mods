<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');
foreach (array('bst_posts','bst_tickets','bst_departments') as $table) $smcFunc['db_drop_table']('{db_prefix}' . $table);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts_prefs WHERE alert_pref IN ({array_string:prefs})', array('prefs'=>array('bst_staff_reply','bst_staff_activity')));
$keys = array('bst_autoclose_days','bst_member_reopen','bst_max_open','bst_staff_map');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys'=>$keys));
foreach ($keys as $key) unset($modSettings[$key]);
updateSettings(array('settings_updated'=>time()));
