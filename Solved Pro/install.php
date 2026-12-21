<?php

/**
 * Solved Pro - database install
 *
 * @package SolvedPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc, $modSettings;

db_extend('packages');

$tables = array(
	'solvedpro_topics' => array(
		'columns' => array(
			array('name' => 'id_topic', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
			array('name' => 'id_msg', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
			array('name' => 'id_member_solution', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
			array('name' => 'id_member_solved', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
			array('name' => 'solved_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
			array('name' => 'auto_locked', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
			array('name' => 'moved_from', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_topic')),
			array('type' => 'index', 'name' => 'idx_solution_member', 'columns' => array('id_member_solution')),
			array('type' => 'index', 'name' => 'idx_solved_time', 'columns' => array('solved_time')),
		),
	),
	'solvedpro_boards' => array(
		'columns' => array(
			array('name' => 'id_board', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0),
			array('name' => 'enabled', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
			array('name' => 'starter_can', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 1),
			array('name' => 'require_post', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
			array('name' => 'starter_unsolve', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 1),
			array('name' => 'auto_lock', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
			array('name' => 'move_to', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0),
			array('name' => 'reminder_days', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0),
			array('name' => 'color', 'type' => 'varchar', 'size' => 7, 'default' => ''),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_board')),
		),
	),
	'solvedpro_log' => array(
		'columns' => array(
			array('name' => 'id_log', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
			array('name' => 'id_topic', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
			array('name' => 'id_msg', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
			array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
			array('name' => 'action', 'type' => 'varchar', 'size' => 20, 'default' => ''),
			array('name' => 'log_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_log')),
			array('type' => 'index', 'name' => 'idx_topic', 'columns' => array('id_topic')),
		),
	),
	'solvedpro_reminders' => array(
		'columns' => array(
			array('name' => 'id_topic', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
			array('name' => 'sent_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_topic')),
		),
	),
);

foreach ($tables as $name => $table)
	$smcFunc['db_create_table']('{db_prefix}' . $name, $table['columns'], $table['indexes'], array(), 'ignore');

// Per-member accepted solution count (for the poster area and profile).
$smcFunc['db_add_column'](
	'{db_prefix}members',
	array('name' => 'solvedpro_solutions', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
	array(),
	'ignore'
);

// Default settings (existing values are kept on reinstall/upgrade).
$defaults = array(
	'solvedpro_enabled' => 1,
	'solvedpro_default_new_boards' => 0,
	'solvedpro_allow_first_post' => 0,
	'solvedpro_allow_own_post' => 0,
	'solvedpro_index_style' => 'both',
	'solvedpro_prefix' => 'Solved',
	'solvedpro_color' => '#2e8b57',
	'solvedpro_index_highlight' => 1,
	'solvedpro_show_banner' => 1,
	'solvedpro_excerpt_length' => 300,
	'solvedpro_poster_count' => 1,
	'solvedpro_menu_button' => 0,
	'solvedpro_alerts' => 1,
);
$new = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;

// First install only: sensible default permissions in every permission profile.
if (!isset($modSettings['solvedpro_installed']))
{
	$profiles = array();
	$request = $smcFunc['db_query']('', 'SELECT id_profile FROM {db_prefix}permission_profiles', array());
	while ($row = $smcFunc['db_fetch_row']($request))
		$profiles[] = (int) $row[0];
	$smcFunc['db_free_result']($request);
	if (empty($profiles))
		$profiles = array(1);

	$rows = array();
	foreach ($profiles as $p)
	{
		// Regular members: own topics. Global moderators (2) and board moderators (3): any topic.
		$rows[] = array(0, $p, 'solvedpro_mark_own', 1);
		$rows[] = array(2, $p, 'solvedpro_mark_any', 1);
		$rows[] = array(3, $p, 'solvedpro_mark_any', 1);
	}
	$smcFunc['db_insert']('ignore',
		'{db_prefix}board_permissions',
		array('id_group' => 'int', 'id_profile' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		$rows,
		array('id_group', 'id_profile', 'permission')
	);

	$new['solvedpro_installed'] = time();
}

// Membergroup permission for the Unsolved topics / Top solvers pages: regular members and global moderators.
// Guests are left off; give them access in Admin > Permissions if wanted. Added once, so later changes stick.
if (!isset($modSettings['solvedpro_perm_lists']))
{
	$smcFunc['db_insert']('ignore',
		'{db_prefix}permissions',
		array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		array(
			array(0, 'solvedpro_view_lists', 1),
			array(2, 'solvedpro_view_lists', 1),
		),
		array('id_group', 'permission')
	);

	$new['solvedpro_perm_lists'] = time();
}

if (!empty($new))
	updateSettings($new);

// Alerts are on by default for everyone (members can turn them off).
$smcFunc['db_insert']('ignore',
	'{db_prefix}user_alerts_prefs',
	array('id_member' => 'int', 'alert_pref' => 'string', 'alert_value' => 'int'),
	array(0, 'solvedpro', 1),
	array('id_member', 'alert_pref')
);

// Daily reminder task.
$request = $smcFunc['db_query']('', '
	SELECT id_task
	FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array('task' => 'solvedpro_reminders')
);
$exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);

if (!$exists)
	$smcFunc['db_insert']('insert',
		'{db_prefix}scheduled_tasks',
		array(
			'next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int',
			'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string',
		),
		array(time() + 3600, 32400, 1, 'd', 0, 'solvedpro_reminders', 'SolvedPro::scheduledReminders'),
		array('id_task')
	);

cache_put_data('solvedpro_boards', null);
