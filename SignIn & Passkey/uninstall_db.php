<?php
/**
 * BoredSkull Sign-in & Passkeys: runs only when "Remove all data" is ticked on uninstall.
 * Drops linked accounts, passkeys, fediverse registrations and the log, and the settings. ISC licence.
 */
if (!defined('SMF')) die('No direct access');
global $smcFunc;
db_extend('packages');
foreach (array('bssl_links', 'bssl_passkeys', 'bssl_handles', 'bssl_instances', 'bssl_social_members', 'bssl_log') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:p}', array('p' => 'bssl\\_%'));
updateSettings(array('settings_updated' => time()));
