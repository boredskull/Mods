<?php
/** Runs only when SMF's "Remove all data associated with this modification" option is ticked. */
if (!defined('SMF'))
	die('No direct access');
global $smcFunc, $modSettings;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:last}', array('last' => 'fmc_last'));
unset($modSettings['fmc_last']);
updateSettings(array('settings_updated' => time()));
