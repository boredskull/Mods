<?php
/** Codeberg Integration: only runs when "Remove all data associated with this modification" is ticked. */
if (!defined('SMF'))
	die('Uninstall this through the Package Manager.');

global $smcFunc;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bscb_snapshots');
$smcFunc['db_drop_table']('{db_prefix}bscb_seen');
updateSettings(array_fill_keys(array('bscb_enabled', 'bscb_repos', 'bscb_issues', 'bscb_pulls', 'bscb_panel', 'bscb_board', 'bscb_import', 'bscb_pushes', 'bscb_secret'), null));
