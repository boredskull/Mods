<?php
/**
 * Wiki Posts - runs only when "Remove all data" is ticked: drops wiki tables, settings and alerts.
 * Post content itself is never touched.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access');
global $smcFunc;
db_extend('packages');
foreach (array('bswiki_posts', 'bswiki_revisions', 'bswiki_watch') as $t)
    $smcFunc['db_drop_table']('{db_prefix}' . $t);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:k})', array('k' => array('bsw_enabled', 'bsw_creators', 'bsw_editors', 'bsw_notify', 'bsw_keep', 'bsw_autowatch', 'bsw_minor', 'bsw_badge', 'bsw_boards')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:t}', array('t' => 'bswiki'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts_prefs WHERE alert_pref = {string:p}', array('p' => 'bswiki_watch'));
updateSettings(array('settings_updated' => time()));
