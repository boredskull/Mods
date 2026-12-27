<?php
/**
 * Invites and Referrals - runs when "Remove all data" is ticked while uninstalling.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('No direct access...');

global $smcFunc, $modSettings;

db_extend('packages');

foreach (array('codes', 'people') as $bsiv_name)
	$smcFunc['db_drop_table']('{db_prefix}bsiv_' . $bsiv_name);

$bsiv_settings = array('bsiv_enabled', 'bsiv_menu', 'bsiv_only', 'bsiv_field', 'bsiv_names', 'bsiv_cookie_days', 'bsiv_per_month', 'bsiv_max_uses',
	'bsiv_expire', 'bsiv_email', 'bsiv_skip_approval', 'bsiv_count_posts', 'bsiv_count_days', 'bsiv_hold_ip', 'bsiv_rewards', 'bsiv_limits', 'bsiv_remind', 'bsiv_version');
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:names})', array('names' => $bsiv_settings));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission IN ({array_string:names})',
	array('names' => array('bsiv_link', 'bsiv_invite', 'bsiv_top', 'bsiv_manage')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts_prefs WHERE alert_pref IN ({array_string:names})', array('names' => array('bsiv_joined', 'bsiv_counted', 'bsiv_held', 'bsiv_expiring')));
foreach ($bsiv_settings as $bsiv_name)
	unset($modSettings[$bsiv_name]);
cache_put_data('modSettings', null, 90);
