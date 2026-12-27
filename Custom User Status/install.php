<?php
/**
 * Custom User Status 1.2.1 - install and upgrade. Existing statuses and settings are kept.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bscus_status', array(
	array('name' => 'id_member', 'type' => 'mediumint', 'unsigned' => true, 'null' => false),
	array('name' => 'emoji', 'type' => 'varchar', 'size' => 120, 'default' => '', 'null' => false),
	array('name' => 'status_text', 'type' => 'varchar', 'size' => 1300, 'default' => '', 'null' => false),
	array('name' => 'expires_at', 'type' => 'int', 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'is_away', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'updated_at', 'type' => 'int', 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'mood', 'type' => 'int', 'default' => 0, 'null' => false),
	array('name' => 'color', 'type' => 'varchar', 'size' => 7, 'default' => '', 'null' => false),
), array(
	array('type' => 'primary', 'columns' => array('id_member')),
	array('name' => 'expiry', 'type' => 'index', 'columns' => array('expires_at')),
), array(), 'ignore');

// Upgrades. A database without utf8mb4 stores an emoji as a code of 9 characters, so both text columns needed more room.
$columns = $smcFunc['db_list_columns']('{db_prefix}bscus_status');
if (!in_array('mood', $columns, true)) {
	$smcFunc['db_change_column']('{db_prefix}bscus_status', 'emoji', array('type' => 'varchar', 'size' => 120, 'default' => '', 'null' => false));
	$smcFunc['db_change_column']('{db_prefix}bscus_status', 'status_text', array('type' => 'varchar', 'size' => 1300, 'default' => '', 'null' => false));
	// PostgreSQL can't add a column that must be filled while there are rows, so these are filled afterwards.
	$smcFunc['db_add_column']('{db_prefix}bscus_status', array('name' => 'mood', 'type' => 'int', 'default' => 0), array(), 'ignore');
	$smcFunc['db_add_column']('{db_prefix}bscus_status', array('name' => 'color', 'type' => 'varchar', 'size' => 7, 'default' => ''), array(), 'ignore');
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bscus_status SET mood = {int:none}, color = {string:blank} WHERE mood IS NULL', array('none' => 0, 'blank' => ''));
}

$defaults = array('bscus_enabled' => 0, 'bscus_allow_away' => 1, 'bscus_max_days' => 30, 'bscus_max_chars' => 60, 'bscus_placement' => 'below_avatar', 'bscus_show_label' => 1,
	'bscus_show_posts' => 1, 'bscus_show_pm' => 1, 'bscus_show_profile' => 1,
	'bscus_moods_on' => 1, 'bscus_colors' => 1, 'bscus_show_list' => 1, 'bscus_board_index' => 0, 'bscus_guests' => 1,
	// json_encode writes emoji as plain letters and digits, so any database can hold them.
	'bscus_presets' => json_encode(array(
		array('emoji' => '📅', 'text' => 'In a meeting', 'duration' => '1h', 'away' => false),
		array('emoji' => '🤒', 'text' => 'Out sick', 'duration' => 'today', 'away' => true),
		array('emoji' => '🌴', 'text' => 'On holiday', 'duration' => 'week', 'away' => true),
		array('emoji' => '🎮', 'text' => 'Gaming', 'duration' => '4h', 'away' => false),
		array('emoji' => '📚', 'text' => 'Studying', 'duration' => '4h', 'away' => false),
		array('emoji' => '🔕', 'text' => 'Busy', 'duration' => 'today', 'away' => false),
	)),
	'bscus_moods' => json_encode(array(
		array('id' => 1, 'emoji' => '😊', 'name' => 'Cheerful', 'about' => 'All is well', 'color' => '#e3b341', 'active' => 1),
		array('id' => 2, 'emoji' => '🥳', 'name' => 'Celebrating', 'about' => 'Something good happened', 'color' => '#c95a94', 'active' => 1),
		array('id' => 3, 'emoji' => '🤩', 'name' => 'Inspired', 'about' => 'Full of ideas', 'color' => '#e07b39', 'active' => 1),
		array('id' => 4, 'emoji' => '😌', 'name' => 'Calm', 'about' => 'Nothing to rush for', 'color' => '#2f8f83', 'active' => 1),
		array('id' => 5, 'emoji' => '🥰', 'name' => 'Grateful', 'about' => 'Thankful for the good things', 'color' => '#c95a94', 'active' => 1),
		array('id' => 6, 'emoji' => '🧐', 'name' => 'Curious', 'about' => 'Looking into something', 'color' => '#5a63c9', 'active' => 1),
		array('id' => 7, 'emoji' => '🤓', 'name' => 'Focused', 'about' => 'Getting things done', 'color' => '#2f7fb8', 'active' => 1),
		array('id' => 8, 'emoji' => '😴', 'name' => 'Tired', 'about' => 'Could do with a nap', 'color' => '#6b7280', 'active' => 1),
		array('id' => 9, 'emoji' => '🤒', 'name' => 'Poorly', 'about' => 'Under the weather', 'color' => '#5a9a4c', 'active' => 1),
		array('id' => 10, 'emoji' => '😕', 'name' => 'Puzzled', 'about' => 'Not sure what is going on', 'color' => '#8f5fbf', 'active' => 1),
		array('id' => 11, 'emoji' => '😔', 'name' => 'Low', 'about' => 'Could do with a kind word', 'color' => '#5a63c9', 'active' => 1),
		array('id' => 12, 'emoji' => '😤', 'name' => 'Grumpy', 'about' => 'Handle with care', 'color' => '#d64545', 'active' => 1),
	)));
$updates = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$updates[$k] = $v;

// 1.1.0 adds the "Set a custom status" permission. Everyone who could set one before still can:
// regular members and every non-post-count group (admins have every permission anyway).
if (empty($modSettings['bscus_perms_110'])) {
	$rows = array(array(0, 'bscus_set', 1));
	$r = $smcFunc['db_query']('', 'SELECT id_group FROM {db_prefix}membergroups WHERE min_posts = {int:no} AND id_group != {int:admin}', array('no' => -1, 'admin' => 1));
	while ($g = $smcFunc['db_fetch_assoc']($r))
		$rows[] = array((int) $g['id_group'], 'bscus_set', 1);
	$smcFunc['db_free_result']($r);
	// Global Moderators can remove statuses out of the box; adjust in Permissions.
	$rows[] = array(2, 'bscus_moderate', 1);
	$smcFunc['db_insert']('ignore', '{db_prefix}permissions', array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'), $rows, array('id_group', 'permission'));
	$updates['bscus_perms_110'] = 1;
}
if ($updates)
	updateSettings($updates);

// Loaded members are kept for a few minutes at the highest cache level, without the new columns.
clean_cache();
