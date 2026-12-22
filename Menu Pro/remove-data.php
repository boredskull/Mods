<?php
/** MenuPro - runs only when "Remove all data" is ticked. */
if (!defined('SMF'))
	die('No direct access.');
global $smcFunc;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}menupro');
$smcFunc['db_drop_table']('{db_prefix}menupro_history');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:live}', array('live' => 'mp_live'));
updateSettings(array('settings_updated' => time()));
