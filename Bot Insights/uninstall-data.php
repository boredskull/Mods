<?php
/**
 * Bot Insights - runs only when "Remove all data" is ticked on uninstall.
 *
 * @package BotInsights
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.4.1
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

foreach (array('bi_daily', 'bi_totals', 'bi_rate', 'bi_dns', 'bi_usage') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'bi\_%')
);

foreach (array_keys($modSettings) as $key)
	if (strpos($key, 'bi_') === 0)
		unset($modSettings[$key]);
updateSettings(array('settings_updated' => time()));
