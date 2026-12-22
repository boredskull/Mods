<?php
/**
 * AdPro - runs on every uninstall: removes the hourly task. Data is kept unless "Remove all data" is ticked.
 *
 * @package AdPro
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc, $settings;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'adp_hourly'));
cache_put_data('adp_campaigns', null);

/* The public copies of banner images. The originals stay in the private folder. */
$adp_pub = $settings['default_theme_dir'] . '/images/adpro';
if (is_dir($adp_pub))
{
	foreach ((array) glob($adp_pub . '/*.*') as $adp_file)
		if (preg_match('~/(?:[a-f0-9]{32}\.(?:png|jpg|gif|webp)|index\.php)$~D', (string) $adp_file))
			@unlink($adp_file);
	@rmdir($adp_pub);
}
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:live}', array('live' => 'adp_live'));
cache_put_data('modSettings', null, 90);
