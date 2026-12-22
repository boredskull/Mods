<?php
/**
 * Achievements and Badges - remove all data.
 *
 * SMF only runs this when the admin ticks "Remove all data associated with this
 * modification" while uninstalling. Without the tick, badges are kept. What has to go
 * either way is in uninstall.php, which runs first.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $settings, $sourcedir;

db_extend('packages');

foreach (array('bsa_categories', 'bsa_badges', 'bsa_tiers', 'bsa_awards', 'bsa_counters', 'bsa_distinct', 'bsa_log') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'bsa\_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission LIKE {string:prefix}',
	array('prefix' => 'bsa\_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts_prefs
	WHERE alert_pref = {string:pref}',
	array('pref' => 'bsa_badge')
);

// Icons made with the icon builder or uploaded. Nothing uses them once the badges are gone.
if (!empty($settings['default_theme_dir']) && is_dir($settings['default_theme_dir'] . '/images/bs_achievements_custom'))
{
	require_once($sourcedir . '/Subs-Package.php');
	deltree($settings['default_theme_dir'] . '/images/bs_achievements_custom');
}

updateSettings(array('settings_updated' => time()));
if (function_exists('clean_cache'))
	clean_cache();
