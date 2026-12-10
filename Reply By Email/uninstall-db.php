<?php
/**
 * Reply by Email - runs only when "Remove all data" is ticked on uninstall.
 * Drops the reply address, queue and audit tables, settings and alerts.
 * Forum posts that were already published are never touched.
 *
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');
global $smcFunc;
db_extend('packages');
foreach (array('bsrbe_routes', 'bsrbe_submissions', 'bsrbe_audit') as $t)
	$smcFunc['db_drop_table']('{db_prefix}' . $t);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:prefix} ESCAPE {string:esc}', array('prefix' => 'bsrbe!_%', 'esc' => '!'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:t}', array('t' => 'bsrbe'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission = {string:p}', array('p' => 'bsrbe_review'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}themes WHERE variable = {string:v}', array('v' => 'bsrbe_optout'));
updateSettings(array('settings_updated' => time()));
