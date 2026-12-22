<?php
/** Alerts Pro: runs only when SMF's option to remove all data is ticked. */
if (!defined('SMF'))
	die('No direct access...');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}alertspro_meta');
$smcFunc['db_drop_table']('{db_prefix}alertspro_prefs');
$keys = array('alertspro_enabled', 'alertspro_dropdown', 'alertspro_dropdown_items', 'alertspro_grouping', 'alertspro_snooze', 'alertspro_live', 'alertspro_page_size', 'alertspro_poll_seconds', 'alertspro_accent');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys' => $keys));
foreach ($keys as $key)
	unset($modSettings[$key]);
updateSettings(array('settings_updated' => time()));
