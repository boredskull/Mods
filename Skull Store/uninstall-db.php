<?php
/**
 * Skull Store - runs only when "Remove all data associated with this modification" is ticked.
 * Drops every store table, setting and permission and deletes the stored downloads and images.
 * Membergroups that members bought are left as they are.
 *
 * @package Skull Store
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc, $modSettings, $boarddir;
db_extend('packages');

foreach (array('products', 'variants', 'categories', 'saved', 'files', 'orders', 'lines', 'coupons', 'coupon_uses', 'zones', 'cart', 'reviews', 'grants', 'refunds') as $skst_table)
	$smcFunc['db_drop_table']('{db_prefix}skst_' . $skst_table);

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission IN ({array_string:keys})', array('keys' => array('skst_view', 'skst_buy', 'skst_manage')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'skst_hourly'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:type}', array('type' => 'skst'));

// Only files the store created: random 32-hex names ending in .bin (small copies of images have -s and their type in between), plus its two guard files.
$skst_dir = !empty($modSettings['skst_storage']) ? $modSettings['skst_storage'] : $boarddir . '/skullstore_files';
if (is_dir($skst_dir))
{
	foreach ((array) glob($skst_dir . '/*.bin') as $skst_file)
		if (preg_match('~/[a-f0-9]{32}(-s\.(webp|jpg|png))?\.bin$~', $skst_file))
			@unlink($skst_file);
	@unlink($skst_dir . '/.htaccess');
	@unlink($skst_dir . '/index.php');
	@rmdir($skst_dir);
}

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:prefix} ESCAPE {string:esc}', array('prefix' => 'skst!_%', 'esc' => '!'));
updateSettings(array('settings_updated' => time()));
