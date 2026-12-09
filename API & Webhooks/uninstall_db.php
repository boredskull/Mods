<?php
/**
 * BoredSkull API & Webhooks: runs only when "Remove all data" is ticked on uninstall.
 * Drops the keys, webhooks, delivery queue and logs, and the settings. ISC licence.
 */
if (!defined('SMF')) die('No direct access');
global $smcFunc;
db_extend('packages');
foreach (array('bsapi_keys', 'bsapi_rate', 'bsapi_hooks', 'bsapi_deliveries', 'bsapi_log', 'bsapi_idem') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'bsapi_deliver'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:p}', array('p' => 'bsapi\\_%'));
updateSettings(array('settings_updated' => time()));
