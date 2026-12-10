<?php
/**
 * Skull Classifieds - only runs when "remove all associated data" is ticked on uninstall.
 */
if (!defined('SMF')) die('No direct access');

global $smcFunc, $boarddir;
db_extend('packages');

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission IN ({array_string:keys})',
	array('keys' => array('skc_view', 'skc_post', 'skc_moderate')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:prefix}', array('prefix' => 'skc\_%'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:type}', array('type' => 'skc'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts_prefs WHERE alert_pref LIKE {string:prefix}', array('prefix' => 'skc\_%'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'skc_task'));

foreach (array('skc_listings', 'skc_watches', 'skc_offers', 'skc_bids', 'skc_photos', 'skc_categories', 'skc_orders', 'skc_sellers') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

// Photo files.
$dir = $boarddir . '/skc_photos';
if (is_dir($dir))
{
	foreach ((array) glob($dir . '/*') as $file)
		if (is_file($file))
			@unlink($file);
	@unlink($dir . '/.htaccess');
	@rmdir($dir);
}

// Recount alerts so members do not keep a stale badge.
$smcFunc['db_query']('', '
	UPDATE {db_prefix}members AS m
	SET alerts = (SELECT COUNT(*) FROM {db_prefix}user_alerts AS a WHERE a.id_member = m.id_member AND a.is_read = 0)
	WHERE m.alerts > 0');

cache_put_data('skc_categories', null);
cache_put_data('modSettings', null);
