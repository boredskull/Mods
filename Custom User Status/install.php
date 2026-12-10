<?php
/**
 * Custom User Status 1.1.1 - install and upgrade. Existing statuses and settings are kept.
 *
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');
global $smcFunc, $modSettings;
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bscus_status', array(
	array('name' => 'id_member', 'type' => 'mediumint', 'unsigned' => true, 'null' => false),
	array('name' => 'emoji', 'type' => 'varchar', 'size' => 40, 'default' => '', 'null' => false),
	array('name' => 'status_text', 'type' => 'varchar', 'size' => 500, 'default' => '', 'null' => false),
	array('name' => 'expires_at', 'type' => 'int', 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'is_away', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'updated_at', 'type' => 'int', 'unsigned' => true, 'default' => 0, 'null' => false),
), array(
	array('type' => 'primary', 'columns' => array('id_member')),
	array('name' => 'expiry', 'type' => 'index', 'columns' => array('expires_at')),
), array(), 'ignore');

$defaults = array('bscus_enabled' => 0, 'bscus_allow_away' => 1, 'bscus_max_days' => 30, 'bscus_max_chars' => 60, 'bscus_placement' => 'below_avatar', 'bscus_show_label' => 1,
	'bscus_show_posts' => 1, 'bscus_show_pm' => 1, 'bscus_show_profile' => 1,
	'bscus_presets' => "📅|In a meeting|1h\n🤒|Out sick|today|away\n🌴|On holiday|week|away\n🎮|Gaming|4h\n📚|Studying|4h\n🔕|Busy|today");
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
