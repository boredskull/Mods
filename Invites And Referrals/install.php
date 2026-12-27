<?php
/**
 * Invites and Referrals - creates the tables, first settings, permissions and the daily task.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this file in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings, $db_type, $db_prefix;

db_extend('packages');

$bsiv_int = function ($name)
{
	return array('name' => $name, 'type' => 'int', 'unsigned' => true, 'default' => 0);
};
$bsiv_tiny = function ($name)
{
	return array('name' => $name, 'type' => 'tinyint', 'unsigned' => true, 'default' => 0);
};
$bsiv_str = function ($name, $size)
{
	return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'default' => '');
};

// kind: 1 a member's own link, 2 an invite, 3 a staff code.
$smcFunc['db_create_table']('{db_prefix}bsiv_codes', array(
	array('name' => 'id_code', 'type' => 'int', 'unsigned' => true, 'auto' => true),
	$bsiv_int('id_member'), $bsiv_str('code', 24), $bsiv_tiny('kind'), $bsiv_int('max_uses'), $bsiv_int('uses'), $bsiv_int('clicks'),
	$bsiv_int('created'), $bsiv_int('expires'), $bsiv_tiny('revoked'), $bsiv_int('id_group'), $bsiv_str('note', 80), $bsiv_str('email', 255),
	$bsiv_int('ended'), $bsiv_tiny('reminded'),
), array(
	array('type' => 'primary', 'columns' => array('id_code')),
	array('name' => 'bsiv_code', 'type' => 'unique', 'columns' => array('code')),
	array('name' => 'bsiv_owner', 'type' => 'index', 'columns' => array('id_member', 'kind', 'created')),
), array(), 'ignore');

// One row for each new member who came through someone. status: 0 waiting, 1 counted, 2 rejected, 3 held for staff.
$smcFunc['db_create_table']('{db_prefix}bsiv_people', array(
	$bsiv_int('id_member'), $bsiv_int('id_referrer'), $bsiv_int('id_code'), $bsiv_int('joined'), $bsiv_int('counted'), $bsiv_tiny('status'), $bsiv_tiny('same_ip'),
), array(
	array('type' => 'primary', 'columns' => array('id_member')),
	array('name' => 'bsiv_referrer', 'type' => 'index', 'columns' => array('id_referrer', 'status')),
	array('name' => 'bsiv_status', 'type' => 'index', 'columns' => array('status', 'counted')),
), array(), 'ignore');

// 1.1.0: when an invite was cancelled, and whether its owner has had a reminder.
foreach (array($bsiv_int('ended'), $bsiv_tiny('reminded')) as $bsiv_column)
{
	$smcFunc['db_add_column']('{db_prefix}bsiv_codes', $bsiv_column, array(), 'ignore');
	// PostgreSQL leaves the new column empty on rows that are already there.
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsiv_codes SET ' . $bsiv_column['name'] . ' = 0 WHERE ' . $bsiv_column['name'] . ' IS NULL', array());
}

if (!empty($modSettings['bsiv_version']) && version_compare($modSettings['bsiv_version'], '1.1.0', '<'))
{
	// The 30 days before cancelled invites are cleared start now.
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsiv_codes SET ended = {int:now} WHERE revoked = 1 AND ended = 0', array('now' => time()));
	// 1.0.0 marked emailed invites as cancelled after somebody had used them.
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsiv_codes SET revoked = 0, ended = 0 WHERE kind = 2 AND max_uses > 0 AND uses >= max_uses', array());
}

// First install only: later installs leave settings and permissions as the admin set them.
if (empty($modSettings['bsiv_version']))
{
	$bsiv_groups = array(0);
	$request = $smcFunc['db_query']('', '
		SELECT id_group
		FROM {db_prefix}membergroups
		WHERE min_posts = {int:none}
			AND id_parent = {int:not_inherited}
			AND id_group NOT IN ({array_int:skip})',
		array('none' => -1, 'not_inherited' => -2, 'skip' => array(1, 3))
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$bsiv_groups[] = (int) $row['id_group'];
	$smcFunc['db_free_result']($request);

	$bsiv_rows = array();
	foreach ($bsiv_groups as $bsiv_group)
		foreach (array('bsiv_link', 'bsiv_invite', 'bsiv_top') as $bsiv_name)
			$bsiv_rows[] = array($bsiv_group, $bsiv_name, 1);
	$smcFunc['db_insert']('ignore', '{db_prefix}permissions', array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'), $bsiv_rows, array('id_group', 'permission'));
}

$smcFunc['db_insert']('ignore', '{db_prefix}user_alerts_prefs', array('id_member' => 'int', 'alert_pref' => 'string', 'alert_value' => 'int'),
	array(array(0, 'bsiv_joined', 1), array(0, 'bsiv_counted', 1), array(0, 'bsiv_held', 1), array(0, 'bsiv_expiring', 1)), array('id_member', 'alert_pref'));

$request = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'bsiv_daily'));
$bsiv_task = $smcFunc['db_num_rows']($request);
$smcFunc['db_free_result']($request);
if (!$bsiv_task)
{
	// A new forum on PostgreSQL hasn't used its task counter yet, and would hand out a number that's taken.
	if ($db_type === 'postgresql')
		$smcFunc['db_query']('', 'SELECT setval({string:seq}, (SELECT COALESCE(MAX(id_task), 1) FROM {db_prefix}scheduled_tasks))', array('seq' => $db_prefix . 'scheduled_tasks_seq'));
	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
		array(time() + 3600, 0, 1, 'd', 0, 'bsiv_daily', '$sourcedir/Invites-Core.php|bsiv_task_daily'), array('id_task'));
}

$bsiv_new = array_diff_key(array(
	'bsiv_enabled' => 1,
	'bsiv_menu' => 1,
	'bsiv_only' => 0,
	'bsiv_field' => 1,
	'bsiv_names' => 1,
	'bsiv_cookie_days' => 30,
	'bsiv_per_month' => 5,
	'bsiv_max_uses' => 1,
	'bsiv_expire' => 14,
	'bsiv_remind' => 2,
	'bsiv_email' => 0,
	'bsiv_skip_approval' => 0,
	'bsiv_count_posts' => 1,
	'bsiv_count_days' => 0,
	'bsiv_hold_ip' => 1,
), $modSettings);
$bsiv_new['bsiv_version'] = '1.1.1';
updateSettings($bsiv_new);

if (SMF === 'SSI')
	echo 'Invites and Referrals: the database is ready.';
