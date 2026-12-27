<?php
/**
 * Custom User Status - runs only when "Remove all data" is ticked.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bscus_status');
$keys = array('bscus_enabled', 'bscus_allow_away', 'bscus_max_days', 'bscus_max_chars', 'bscus_placement', 'bscus_show_label', 'bscus_show_posts', 'bscus_show_pm', 'bscus_show_profile', 'bscus_presets', 'bscus_perms_110', 'bscus_moods_on', 'bscus_colors', 'bscus_show_list', 'bscus_board_index', 'bscus_guests', 'bscus_moods');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:keys})', array('keys' => $keys));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission IN ({array_string:p})', array('p' => array('bscus_set', 'bscus_moderate')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:t}', array('t' => 'bscus'));
foreach ($keys as $key)
	unset($modSettings[$key]);
clean_cache();
