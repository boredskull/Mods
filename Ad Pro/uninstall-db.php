<?php
/**
 * AdPro - runs only with "Remove all data": drops tables, settings, permissions, alerts and stored images.
 *
 * @package AdPro
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc, $modSettings, $boarddir;
db_extend('packages');

foreach (array('places', 'packages', 'campaigns', 'orders', 'refunds', 'stats', 'seen', 'files', 'share', 'hits', 'coupons', 'waitlist', 'advertisers', 'counters') as $adp_table)
	$smcFunc['db_drop_table']('{db_prefix}adp_' . $adp_table);

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission IN ({array_string:keys})', array('keys' => array('adpro_buy', 'adpro_manage', 'adpro_hide')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'adp_hourly'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:type}', array('type' => 'adpro'));

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts_prefs WHERE alert_pref IN ({array_string:keys})', array('keys' => array('adp_order', 'adp_campaign', 'adp_staff')));

$adp_dir = !empty($modSettings['adp_storage']) ? $modSettings['adp_storage'] : $boarddir . '/adpro_files';
if (is_dir($adp_dir))
{
	foreach ((array) glob($adp_dir . '/*.bin') as $adp_file)
		if (preg_match('~/[a-f0-9]{32}\.bin$~', $adp_file))
			@unlink($adp_file);
	@unlink($adp_dir . '/.htaccess');
	@unlink($adp_dir . '/index.php');
	@rmdir($adp_dir);
}

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:prefix} ESCAPE {string:esc}', array('prefix' => 'adp!_%', 'esc' => '!'));
updateSettings(array('settings_updated' => time()));
