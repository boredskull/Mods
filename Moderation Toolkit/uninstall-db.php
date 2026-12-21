<?php
/**
 * BoredSkull Moderation Toolkit 1.2.0 - optional data removal.
 * Runs only when "Remove all data associated with this modification" is ticked.
 */
if (!defined('SMF')) die('No direct access');
global $smcFunc;
db_extend('packages');
foreach (array('bsmt_log','bsmt_templates','bsmt_assignments','bsmt_notes','bsmt_revisions','bsmt_post_restrictions') as $bsmt_table)
    $smcFunc['db_drop_table']('{db_prefix}' . $bsmt_table);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:vars})', array('vars' => array('bsmt_history','bsmt_history_visibility','bsmt_warning_ban_enabled','bsmt_warning_threshold','bsmt_warning_hours','bsmt_history_days')));
updateSettings(array('settings_updated' => time()));
