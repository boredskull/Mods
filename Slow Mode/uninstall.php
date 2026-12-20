<?php
/** Slow Mode: remove its data. SMF only runs this when "Remove all data" is ticked on uninstall. */
if (!defined('SMF')) die('SMF only');
global $smcFunc;
db_extend('packages');
foreach (array('bsm_rules', 'bsm_slots', 'bsm_history', 'bsm_cooldowns') as $table)
    $smcFunc['db_drop_table']('{db_prefix}' . $table);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:names})',
    array('names' => array('bsm_enabled', 'bsm_exempt_mod', 'bsm_guest_secret', 'bsm_boards', 'bsm_topics')));
updateSettings(array('settings_updated' => time()));
