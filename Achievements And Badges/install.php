<?php
/**
 * Achievements and Badges - database install.
 *
 * Safe to run again: tables are created only if missing, default badges and
 * settings are added only where they don't already exist.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings, $sourcedir, $txt, $db_prefix;

db_extend('packages');

$tables = array(
	'bsa_categories' => array(
		'columns' => array(
			array('name' => 'id_category', 'type' => 'int', 'unsigned' => true, 'auto' => true),
			array('name' => 'slug', 'type' => 'varchar', 'size' => 64, 'default' => ''),
			array('name' => 'name', 'type' => 'varchar', 'size' => 100, 'default' => ''),
			array('name' => 'icon', 'type' => 'varchar', 'size' => 255, 'default' => ''),
			array('name' => 'sort_order', 'type' => 'int', 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_category')),
			array('type' => 'unique', 'columns' => array('slug')),
		),
	),
	'bsa_badges' => array(
		'columns' => array(
			array('name' => 'id_badge', 'type' => 'int', 'unsigned' => true, 'auto' => true),
			array('name' => 'id_category', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'slug', 'type' => 'varchar', 'size' => 64, 'default' => ''),
			array('name' => 'name', 'type' => 'varchar', 'size' => 100, 'default' => ''),
			array('name' => 'description', 'type' => 'varchar', 'size' => 255, 'default' => ''),
			array('name' => 'condition_type', 'type' => 'varchar', 'size' => 16, 'default' => 'counter'),
			array('name' => 'trigger_key', 'type' => 'varchar', 'size' => 64, 'default' => ''),
			array('name' => 'visibility', 'type' => 'varchar', 'size' => 16, 'default' => 'public'),
			array('name' => 'repeatable', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
			array('name' => 'revocable', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
			array('name' => 'starts_at', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'ends_at', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'restrict_groups', 'type' => 'varchar', 'size' => 255, 'default' => ''),
			array('name' => 'restrict_boards', 'type' => 'varchar', 'size' => 255, 'default' => ''),
			array('name' => 'rarity_bp', 'type' => 'int', 'default' => -1),
			array('name' => 'holders', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'status', 'type' => 'tinyint', 'unsigned' => true, 'default' => 1),
			array('name' => 'sort_order', 'type' => 'int', 'default' => 0),
			array('name' => 'provider', 'type' => 'varchar', 'size' => 64, 'default' => 'core'),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_badge')),
			array('type' => 'unique', 'columns' => array('slug')),
			array('type' => 'index', 'columns' => array('trigger_key')),
		),
	),
	'bsa_tiers' => array(
		'columns' => array(
			array('name' => 'id_tier', 'type' => 'int', 'unsigned' => true, 'auto' => true),
			array('name' => 'id_badge', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'level', 'type' => 'tinyint', 'unsigned' => true, 'default' => 1),
			array('name' => 'threshold', 'type' => 'int', 'unsigned' => true, 'default' => 1),
			array('name' => 'points', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'icon', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_tier')),
			array('type' => 'unique', 'columns' => array('id_badge', 'level')),
		),
	),
	'bsa_awards' => array(
		'columns' => array(
			array('name' => 'id_award', 'type' => 'int', 'unsigned' => true, 'auto' => true),
			array('name' => 'id_member', 'type' => 'mediumint', 'unsigned' => true, 'default' => 0),
			array('name' => 'id_badge', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'level', 'type' => 'tinyint', 'unsigned' => true, 'default' => 1),
			array('name' => 'awarded_at', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'awarded_by', 'type' => 'mediumint', 'unsigned' => true, 'default' => 0),
			array('name' => 'reason', 'type' => 'varchar', 'size' => 255, 'default' => ''),
			array('name' => 'featured_slot', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
			array('name' => 'is_retro', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_award')),
			array('type' => 'unique', 'columns' => array('id_member', 'id_badge')),
			array('type' => 'index', 'columns' => array('id_badge', 'awarded_at')),
		),
	),
	'bsa_counters' => array(
		'columns' => array(
			array('name' => 'id_member', 'type' => 'mediumint', 'unsigned' => true, 'default' => 0),
			array('name' => 'trigger_key', 'type' => 'varchar', 'size' => 64, 'default' => ''),
			array('name' => 'value', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'last_day', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'updated_at', 'type' => 'int', 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_member', 'trigger_key')),
		),
	),
	'bsa_distinct' => array(
		'columns' => array(
			array('name' => 'id_member', 'type' => 'mediumint', 'unsigned' => true, 'default' => 0),
			array('name' => 'trigger_key', 'type' => 'varchar', 'size' => 64, 'default' => ''),
			array('name' => 'item_key', 'type' => 'varchar', 'size' => 64, 'default' => ''),
			array('name' => 'created', 'type' => 'int', 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_member', 'trigger_key', 'item_key')),
			array('type' => 'index', 'columns' => array('trigger_key', 'created')),
		),
	),
	'bsa_log' => array(
		'columns' => array(
			array('name' => 'id_log', 'type' => 'int', 'unsigned' => true, 'auto' => true),
			array('name' => 'id_member', 'type' => 'mediumint', 'unsigned' => true, 'default' => 0),
			array('name' => 'id_badge', 'type' => 'int', 'unsigned' => true, 'default' => 0),
			array('name' => 'level', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
			array('name' => 'action', 'type' => 'varchar', 'size' => 16, 'default' => ''),
			array('name' => 'id_actor', 'type' => 'mediumint', 'unsigned' => true, 'default' => 0),
			array('name' => 'reason', 'type' => 'varchar', 'size' => 255, 'default' => ''),
			array('name' => 'log_time', 'type' => 'int', 'unsigned' => true, 'default' => 0),
		),
		'indexes' => array(
			array('type' => 'primary', 'columns' => array('id_log')),
			array('type' => 'index', 'columns' => array('id_member')),
			array('type' => 'index', 'columns' => array('log_time')),
		),
	),
);

foreach ($tables as $name => $table)
	$smcFunc['db_create_table']('{db_prefix}' . $name, $table['columns'], $table['indexes'], array(), 'ignore');

// Default categories and badges.
// Load from the extracted package, not $sourcedir: SMF's package manager creates the
// new files empty and only writes their contents after this script has run.
if (!function_exists('bsa_default_badges'))
{
	if (file_exists(__DIR__ . '/Sources/BSAchievements/Defaults.php'))
		require_once(__DIR__ . '/Sources/BSAchievements/Defaults.php');
	if (!function_exists('bsa_default_badges') && file_exists($sourcedir . '/BSAchievements/Defaults.php'))
		require_once($sourcedir . '/BSAchievements/Defaults.php');
}
if (!function_exists('bsa_default_badges'))
	fatal_error('Achievements and Badges: could not load Sources/BSAchievements/Defaults.php from the package.', false);

// English names for the default badges, from the package's own language file.
if (file_exists(__DIR__ . '/Themes/default/languages/BSAchievements.english.php'))
	include(__DIR__ . '/Themes/default/languages/BSAchievements.english.php');

$category_ids = array();
foreach (bsa_default_categories() as $slug => $order)
{
	$smcFunc['db_insert']('ignore',
		'{db_prefix}bsa_categories',
		array('slug' => 'string-64', 'name' => 'string-100', 'icon' => 'string-255', 'sort_order' => 'int'),
		array($slug, isset($txt['bsa_cat_' . $slug]) ? $txt['bsa_cat_' . $slug] : ucwords(str_replace('_', ' ', $slug)), '', $order),
		array('id_category')
	);
}
$request = $smcFunc['db_query']('', '
	SELECT id_category, slug
	FROM {db_prefix}bsa_categories',
	array()
);
while ($row = $smcFunc['db_fetch_assoc']($request))
	$category_ids[$row['slug']] = (int) $row['id_category'];
$smcFunc['db_free_result']($request);

$order = 0;
foreach (bsa_default_badges() as $badge)
{
	$order += 10;
	$smcFunc['db_insert']('ignore',
		'{db_prefix}bsa_badges',
		array(
			'id_category' => 'int', 'slug' => 'string-64', 'name' => 'string-100', 'description' => 'string-255',
			'condition_type' => 'string-16', 'trigger_key' => 'string-64', 'visibility' => 'string-16',
			'revocable' => 'int', 'status' => 'int', 'sort_order' => 'int', 'provider' => 'string-64',
		),
		array(
			isset($category_ids[$badge['category']]) ? $category_ids[$badge['category']] : 0,
			$badge['slug'],
			isset($txt['bsa_badge_' . $badge['slug']]) ? $txt['bsa_badge_' . $badge['slug']] : ucwords(str_replace('_', ' ', $badge['slug'])),
			isset($txt['bsa_badge_' . $badge['slug'] . '_desc']) ? $txt['bsa_badge_' . $badge['slug'] . '_desc'] : '',
			$badge['condition_type'],
			$badge['trigger_key'],
			isset($badge['visibility']) ? $badge['visibility'] : 'public',
			!empty($badge['revocable']) ? 1 : 0,
			1,
			$order,
			'core',
		),
		array('id_badge')
	);

	$request = $smcFunc['db_query']('', '
		SELECT id_badge
		FROM {db_prefix}bsa_badges
		WHERE slug = {string:slug}',
		array('slug' => $badge['slug'])
	);
	list ($id_badge) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	foreach ($badge['tiers'] as $i => $tier)
		$smcFunc['db_insert']('ignore',
			'{db_prefix}bsa_tiers',
			array('id_badge' => 'int', 'level' => 'int', 'threshold' => 'int', 'points' => 'int', 'icon' => 'string-255'),
			array((int) $id_badge, $i + 1, $tier[0], $tier[1], $badge['glyph'] . '_' . ($i + 1) . '.svg'),
			array('id_tier')
		);
}

// Badges for supported mods already installed on this forum (BoredSkull mods, SMF Arcade, SMF Quiz).
// The provider list is read from this package: during an upgrade the old Engine may already be loaded.
if (!class_exists('BSA', false) && file_exists(__DIR__ . '/Sources/BSAchievements/Engine.php'))
	require_once(__DIR__ . '/Sources/BSAchievements/Engine.php');
if (class_exists('BSA', false) && file_exists(__DIR__ . '/Sources/BSAchievements/ProviderData.php'))
{
	$bsa_prefix = preg_replace('~^`[^`]+`\.~', '', $db_prefix);
	$bsa_tables = array();
	foreach ((array) $smcFunc['db_list_tables'](false, $bsa_prefix . '%') as $bsa_table)
		$bsa_tables[substr($bsa_table, strlen($bsa_prefix))] = true;

	foreach ((array) include(__DIR__ . '/Sources/BSAchievements/ProviderData.php') as $bsa_name => $bsa_provider)
	{
		foreach ($bsa_provider['tables'] as $bsa_table)
			if (!isset($bsa_tables[$bsa_table]))
				continue 2;
		foreach ($bsa_provider['badges'] as $bsa_badge)
			BSA::insertBadge($bsa_badge + array('provider' => $bsa_name, 'condition_type' => 'counter'));
	}
	cache_put_data('bsa_tables', null);
	BSA::clearCache();
}

// A first install, or one where all data was removed? Read before the settings below are added.
$bsa_fresh = !isset($modSettings['bsa_enabled']);

// Settings: only set what isn't there yet, so a reinstall keeps the admin's choices.
$defaults = array(
	'bsa_enabled' => 1,
	'bsa_show_sidebar' => 1,
	'bsa_sidebar_cap' => 3,
	'bsa_sidebar_placement' => 'bottom_poster',
	'bsa_points' => 1,
	'bsa_staff_groups' => '[1,2]',
	'bsa_founding_count' => 100,
	'bsa_active_months' => 12,
	'bsa_profile_summary' => 1,
	'bsa_menu_button' => 1,
	'bsa_show_leaderboard' => 1,
	'bsa_stream_min_rarity' => 'rare',
);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if (!empty($new))
	updateSettings($new);

// Permissions belong to the admin once the mod is installed, so an upgrade never gives back
// anything they have taken away.
$grants = array();
if ($bsa_fresh)
{
	// Guests, regular members and global moderators can see badges; global moderators can award them.
	foreach (array(-1, 0, 2) as $group)
		foreach (array('bsa_view', 'bsa_view_post_badges', 'bsa_view_leaderboard') as $perm)
			$grants[] = array($group, $perm, 1);
	$grants[] = array(2, 'bsa_award', 1);
}
else
{
	// 1.0.2 split viewing into three. Coming from an older version, each group's choice for
	// bsa_view (allowed or denied) is copied to the two new permissions, once.
	$request = $smcFunc['db_query']('', '
		SELECT version
		FROM {db_prefix}log_packages
		WHERE package_id = {string:package}
		ORDER BY id_install DESC
		LIMIT 1',
		array('package' => 'BoredSkull:AchievementsBadges')
	);
	$row = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$bsa_split = !empty($row) && version_compare($row[0], '1.0.2', '>=');

	$rows = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_group, permission, add_deny
		FROM {db_prefix}permissions
		WHERE permission IN ({array_string:perms})',
		array('perms' => array('bsa_view', 'bsa_view_post_badges', 'bsa_view_leaderboard'))
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if ($row['permission'] === 'bsa_view')
			$rows[(int) $row['id_group']] = (int) $row['add_deny'];
		else
			$bsa_split = true;
	}
	$smcFunc['db_free_result']($request);

	if (!$bsa_split)
		foreach ($rows as $group => $add_deny)
			foreach (array('bsa_view_post_badges', 'bsa_view_leaderboard') as $perm)
				$grants[] = array($group, $perm, $add_deny);
}

foreach ($grants as $perm)
	$smcFunc['db_insert']('ignore',
		'{db_prefix}permissions',
		array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		$perm,
		array('id_group', 'permission')
	);

// SMF caches each member group's permissions; make sure the new grants are seen straight away.
updateSettings(array('settings_updated' => time()));
if (function_exists('clean_cache'))
	clean_cache();

// Scheduled tasks: daily (rarity, Well Read, new mod badges, pruning) and hourly (BoredSkull mod sync).
foreach (array(
	array('bsa_daily', 7200, 'd', 'bsa_scheduled_daily'),
	array('bsa_hourly', 300, 'h', 'bsa_scheduled_hourly'),
) as $task)
{
	$request = $smcFunc['db_query']('', '
		SELECT id_task
		FROM {db_prefix}scheduled_tasks
		WHERE task = {string:task}',
		array('task' => $task[0])
	);
	$exists = $smcFunc['db_num_rows']($request) > 0;
	$smcFunc['db_free_result']($request);

	if (!$exists)
		$smcFunc['db_insert']('insert',
			'{db_prefix}scheduled_tasks',
			array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
			array(0, $task[1], 1, $task[2], 0, $task[0], '$sourcedir/BSAchievements/Scheduled.php|' . $task[3]),
			array('id_task')
		);
}

// Before 1.0.4, deleting a member left their badges and counters behind.
foreach (array('bsa_awards', 'bsa_counters', 'bsa_distinct') as $table)
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}' . $table . '
		WHERE id_member NOT IN (SELECT id_member FROM {db_prefix}members)',
		array()
	);

// Start with a clean badge cache.
cache_put_data('bsa_trigger_map', null);

if (SMF == 'SSI')
	echo 'Achievements and Badges database changes complete.';
