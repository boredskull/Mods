<?php

/**
 * Clubs: database install.
 *
 * @package Clubs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings, $sourcedir;

db_extend('packages');

$smcFunc['db_create_table']('{db_prefix}clubs',
	array(
		array('name' => 'id_club', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'name', 'type' => 'varchar', 'size' => 255, 'null' => false, 'default' => ''),
		array('name' => 'description', 'type' => 'text', 'null' => false),
		array('name' => 'type', 'type' => 'varchar', 'size' => 10, 'null' => false, 'default' => 'open'),
		array('name' => 'status', 'type' => 'varchar', 'size' => 10, 'null' => false, 'default' => 'active'),
		array('name' => 'id_owner', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_group', 'type' => 'smallint', 'size' => 5, 'null' => false, 'default' => 0),
		array('name' => 'id_board', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'icon', 'type' => 'varchar', 'size' => 80, 'null' => false, 'default' => ''),
		array('name' => 'color', 'type' => 'varchar', 'size' => 7, 'null' => false, 'default' => '#557ea0'),
		array('name' => 'member_events', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'num_members', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'created', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_profile', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_ban_group', 'type' => 'smallint', 'size' => 5, 'null' => false, 'default' => 0),
		array('name' => 'guests', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 1),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_club')),
		array('name' => 'idx_owner', 'type' => 'index', 'columns' => array('id_owner')),
		array('name' => 'idx_status', 'type' => 'index', 'columns' => array('status', 'type')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}club_members',
	array(
		array('name' => 'id_club', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'role', 'type' => 'varchar', 'size' => 10, 'null' => false, 'default' => 'member'),
		array('name' => 'joined', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'message', 'type' => 'varchar', 'size' => 255, 'null' => false, 'default' => ''),
		array('name' => 'invited_by', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'null' => false, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_club', 'id_member')),
		array('name' => 'idx_member', 'type' => 'index', 'columns' => array('id_member', 'role')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}club_boards',
	array(
		array('name' => 'id_club', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_board', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'null' => false, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_club', 'id_board')),
		array('name' => 'idx_board', 'type' => 'unique', 'columns' => array('id_board')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}club_rsvp',
	array(
		array('name' => 'id_event', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'status', 'type' => 'varchar', 'size' => 6, 'null' => false, 'default' => 'going'),
		array('name' => 'updated', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_event', 'id_member')),
	),
	array(),
	'ignore'
);

// Upgrading from 1.0 (ignored if the columns exist).
$smcFunc['db_add_column']('{db_prefix}clubs', array('name' => 'id_profile', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'null' => false, 'default' => 0), array(), 'ignore');
$smcFunc['db_add_column']('{db_prefix}clubs', array('name' => 'id_ban_group', 'type' => 'smallint', 'size' => 5, 'null' => false, 'default' => 0), array(), 'ignore');

// Upgrading from 1.1.4 or older: existing clubs stay visible to guests, as before.
$smcFunc['db_add_column']('{db_prefix}clubs', array('name' => 'guests', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'null' => false, 'default' => 1), array(), 'ignore');

// Moderator entries Clubs added (others are left alone).
$smcFunc['db_create_table']('{db_prefix}club_moderators',
	array(
		array('name' => 'id_board', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'null' => false, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'null' => false, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_board', 'id_member')),
	),
	array(),
	'ignore'
);

$defaults = array(
	'clubs_enabled' => 1,
	'clubs_show_menu' => 1,
	'clubs_hide_index' => 1,
	'clubs_types' => json_encode(array('open', 'closed', 'private', 'readonly')),
	'clubs_approval' => 0,
	'clubs_max_owned' => 3,
	'clubs_max_boards' => 3,
	'clubs_guests' => 1,
	'clubs_gmods_private' => 1,
	'clubs_events' => 1,
	'clubs_alerts' => 1,
	'clubs_ban_hides' => 1,
);

$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if (!empty($new))
	updateSettings($new);

// Default permissions (first install only).
if (empty($modSettings['clubs_permissions_set']))
{
	$groups = array(0);
	$request = $smcFunc['db_query']('', '
		SELECT id_group
		FROM {db_prefix}membergroups
		WHERE id_group NOT IN ({array_int:skip})',
		array('skip' => array(1, 3))
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$groups[] = (int) $row[0];
	$smcFunc['db_free_result']($request);

	$rows = array(array(-1, 'clubs_view', 1));
	foreach (array_unique($groups) as $g)
		foreach (array('clubs_view', 'clubs_join', 'clubs_create') as $p)
			$rows[] = array($g, $p, 1);

	$smcFunc['db_insert']('ignore',
		'{db_prefix}permissions',
		array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		$rows,
		array('id_group', 'permission')
	);

	updateSettings(array('clubs_permissions_set' => 1));
}

// The Clubs category and the data repairs for upgrades.
// When upgrading, the package manager has already loaded the OLD Clubs.php
// (through integrate_pre_include), so only run them here if the class in
// memory is this version. Otherwise Clubs runs them on the next admin page
// load, which is the page the package manager sends you to after this.
if (!class_exists('Clubs'))
	require_once($sourcedir . '/Clubs.php');
loadLanguage('Clubs');

if (defined('Clubs::VERSION') && Clubs::VERSION === '1.1.5' && method_exists('Clubs', 'runUpgrades'))
	Clubs::runUpgrades();
else
{
	Clubs::category();
	updateSettings(array('clubs_upgraded' => ''));
}

if (SMF == 'SSI')
	echo 'Clubs database changes are complete.';
