<?php
/**
 * Board Rules - data removal
 *
 * Only runs when "Remove all data" is ticked. The alerts are removed by
 * uninstall-alerts.php, which always runs.
 *
 * @package BoardRules
 * @author BoredSkull <https://boredskull.net>
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc;

db_extend('packages');

foreach (array('boardrules_categories', 'boardrules_rules', 'boardrules_log', 'boardrules_accept') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts_prefs
	WHERE alert_pref = {string:pref}',
	array('pref' => 'boardrules_updated')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'boardrules\_%')
);

cache_put_data('modSettings', null, 90);

if (SMF == 'SSI')
	echo 'Board Rules data removed.';
