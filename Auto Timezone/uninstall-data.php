<?php
/**
 * Auto Timezone - remove settings and member choices.
 * Runs only when the admin asks for all data to be removed.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:vars})',
	array('vars' => array('atz_enabled', 'atz_members_default', 'atz_notice', 'atz_register', 'atz_guests'))
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}themes
	WHERE variable = {string:var}',
	array('var' => 'atz_mode')
);

updateSettings(array('settings_updated' => time()));
