<?php
// Only runs when "Remove all data associated with this modification" is ticked.
if (!defined('SMF')) die('No direct access');
global $smcFunc;
db_extend('packages');
foreach (array('history','optouts','selection_audit','reasons','trust_awards') as $name) $smcFunc['db_drop_table']('{db_prefix}bsms_'.$name);
updateSettings(array_fill_keys(array('bsms_enabled','bsms_show_index','bsms_period','bsms_mode','bsms_weekly_enabled','bsms_monthly_enabled','bsms_mode_weekly','bsms_mode_monthly','bsms_chosen','bsms_clear'),null));
