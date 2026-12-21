<?php
/**
 * AI Assistant - remove all data (only runs when "Remove all data" is ticked on uninstall)
 *
 * @package AIAssistant
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc;

db_extend('packages');

$smcFunc['db_drop_table']('{db_prefix}ai_assistant_log');
$smcFunc['db_drop_table']('{db_prefix}ai_assistant_summaries');

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'aiassist\_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission LIKE {string:prefix}',
	array('prefix' => 'aiassist\_%')
);

// Flush the settings cache.
updateSettings(array('settings_updated' => time()));

if (SMF == 'SSI')
	echo 'AI Assistant data has been removed.';
