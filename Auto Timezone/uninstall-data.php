<?php
/**
 * Auto Timezone 1.1.0 - removes settings and members' choices. Runs only when the admin asks for all data to be removed.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:vars})',
	array('vars' => array('atz_enabled', 'atz_members_default', 'atz_notice', 'atz_register', 'atz_guests', 'atz_footer'))
);
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}themes
	WHERE variable = {string:var}',
	array('var' => 'atz_mode')
);
updateSettings(array('settings_updated' => time()));
