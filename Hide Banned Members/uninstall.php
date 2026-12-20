<?php
/** Only run if "remove all data" is ticked in the Package Manager. */
if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
    require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
    die('Uninstallation must run from SMF Package Manager.');

global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:settings})',
    array('settings' => array('bshbm_enabled', 'bshbm_public', 'bshbm_admin', 'bshbm_search', 'bshbm_notice', 'bshbm_extra')));
updateSettings(array('settings_updated' => time()));
