<?php
/**
 * Achievements and Badges - admin centre.
 *
 * Admin > Members > Achievements: Settings, Badges, Categories, Award & revoke,
 * Tools and Triggers.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Engine.php');

/**
 * integrate_admin_areas
 */
function bsa_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('BSAchievements');
	$admin_areas['members']['areas']['bsa'] = array(
		'label' => $txt['bsa_admin_title'],
		'file' => 'BSAchievements/Admin.php',
		'function' => 'bsa_admin',
		'icon' => 'members',
		'permission' => array('bsa_manage', 'bsa_award'),
		'subsections' => array(
			'settings' => array($txt['bsa_admin_settings'], 'bsa_manage'),
			'badges' => array($txt['bsa_admin_badges'], 'bsa_manage'),
			'categories' => array($txt['bsa_admin_categories'], 'bsa_manage'),
			'awards' => array($txt['bsa_admin_awards'], 'bsa_award'),
			'tools' => array($txt['bsa_admin_tools'], 'bsa_manage'),
			'triggers' => array($txt['bsa_admin_triggers'], 'bsa_manage'),
		),
	);
}

/**
 * Admin router.
 */
function bsa_admin()
{
	global $context, $txt, $scripturl;

	loadLanguage('BSAchievements');
	loadTemplate('BSAchievementsAdmin');
	loadCSSFile('bs_achievements.css', array('minimize' => true, 'default_theme' => true), 'smf_bsa');

	$subActions = array(
		'settings' => array('bsa_admin_settings', 'bsa_manage'),
		'badges' => array('bsa_admin_badges', 'bsa_manage'),
		'categories' => array('bsa_admin_categories', 'bsa_manage'),
		'awards' => array('bsa_admin_awards', 'bsa_award'),
		'tools' => array('bsa_admin_tools', 'bsa_manage'),
		'triggers' => array('bsa_admin_triggers', 'bsa_manage'),
	);

	$default = allowedTo('bsa_manage') ? 'settings' : 'awards';
	$sa = isset($_REQUEST['sa'], $subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : $default;
	isAllowedTo($subActions[$sa][1]);

	$context['page_title'] = $txt['bsa_admin_title'];
	$context['sub_action'] = $sa;
	$context['bsa_admin_url'] = $scripturl . '?action=admin;area=bsa';
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['bsa_admin_title'],
		'description' => $txt['bsa_admin_desc'],
		'tabs' => array(
			'settings' => array(),
			'badges' => array(),
			'categories' => array(),
			'awards' => array(),
			'tools' => array(),
			'triggers' => array(),
		),
	);

	call_user_func($subActions[$sa][0]);
}

/* ---------------------------------------------------------------------------
 * Settings
 * ------------------------------------------------------------------------- */

function bsa_admin_settings($return_config = false)
{
	global $txt, $context, $smcFunc, $sourcedir;

	loadLanguage('BSAchievements');
	require_once($sourcedir . '/ManageServer.php');

	$groups = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_group, group_name
		FROM {db_prefix}membergroups
		WHERE min_posts = {int:not_post_group}
			AND id_group != {int:moderator}
		ORDER BY group_name',
		array('not_post_group' => -1, 'moderator' => 3)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$groups[(int) $row['id_group']] = $row['group_name'];
	$smcFunc['db_free_result']($request);

	$config_vars = array(
		array('check', 'bsa_enabled'),
		array('title', 'bsa_settings_display'),
		array('check', 'bsa_show_sidebar'),
		array('int', 'bsa_sidebar_cap', 'min' => 0, 'max' => 5, 'subtext' => $txt['bsa_sidebar_cap_sub']),
		array('select', 'bsa_sidebar_placement', array(
			'bottom_poster' => $txt['bsa_place_bottom_poster'],
			'below_avatar' => $txt['bsa_place_below_avatar'],
			'standard' => $txt['bsa_place_standard'],
			'above_signature' => $txt['bsa_place_above_signature'],
		)),
		array('check', 'bsa_profile_summary'),
		array('check', 'bsa_menu_button'),
		array('check', 'bsa_points'),
		array('check', 'bsa_show_leaderboard'),
		array('title', 'bsa_settings_badges'),
		array('select', 'bsa_staff_groups', $groups, 'multiple' => true, 'subtext' => $txt['bsa_staff_groups_sub']),
		array('int', 'bsa_founding_count', 'min' => 0, 'subtext' => $txt['bsa_founding_count_sub']),
		array('int', 'bsa_active_months', 'min' => 1, 'max' => 120, 'subtext' => $txt['bsa_active_months_sub']),
		array('title', 'bsa_settings_ecosystem'),
		array('select', 'bsa_stream_min_rarity', array(
			'all' => $txt['bsa_stream_all'],
			'uncommon' => $txt['bsa_rarity_uncommon'],
			'rare' => $txt['bsa_rarity_rare'],
			'legendary' => $txt['bsa_rarity_legendary'],
		), 'subtext' => $txt['bsa_stream_min_rarity_sub']),
	);

	if ($return_config)
		return $config_vars;

	$context['post_url'] = $context['bsa_admin_url'] . ';sa=settings;save';
	$context['settings_title'] = $txt['bsa_admin_settings'];

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		BSA::clearCache();
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=bsa;sa=settings');
	}

	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

/* ---------------------------------------------------------------------------
 * Badges
 * ------------------------------------------------------------------------- */

function bsa_admin_badges()
{
	global $context, $smcFunc, $txt;

	if (isset($_REQUEST['edit']) || isset($_REQUEST['new']))
		return bsa_admin_badge_edit();

	// Quick actions.
	foreach (array('duplicate', 'toggle', 'delete', 'up', 'down') as $do)
		if (isset($_GET[$do]))
		{
			checkSession('get');
			call_user_func('bsa_admin_badge_' . $do, (int) $_GET[$do]);
			BSA::clearCache();
			redirectexit('action=admin;area=bsa;sa=badges' . (isset($_GET['cat']) ? ';cat=' . (int) $_GET['cat'] : '') . ($do === 'duplicate' ? ';msg=duplicated' : ($do === 'delete' ? ';msg=deleted' : '')));
		}

	$filter = isset($_GET['cat']) && $_GET['cat'] !== '' ? (int) $_GET['cat'] : null;
	$triggers = BSA::triggers();

	$badges = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.id_category, b.slug, b.name, b.condition_type, b.trigger_key, b.visibility, b.status,
			b.holders, b.provider, t.level, t.threshold, t.icon
		FROM {db_prefix}bsa_badges AS b
			LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
		' . ($filter !== null ? 'WHERE b.id_category = {int:cat}' : '') . '
		ORDER BY b.sort_order, b.id_badge, t.level',
		array('cat' => (int) $filter)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$id = (int) $row['id_badge'];
		if (!isset($badges[$id]))
			$badges[$id] = array(
				'id' => $id,
				'label' => BSA::label($row['slug'], $row['name'], 1, 1),
				'category' => (int) $row['id_category'],
				'trigger' => $row['condition_type'] === 'manual' ? $txt['bsa_manual'] : (isset($triggers[$row['trigger_key']]) ? $triggers[$row['trigger_key']]['label'] : $row['trigger_key']),
				'trigger_missing' => $row['condition_type'] !== 'manual' && !isset($triggers[$row['trigger_key']]),
				'visibility' => $row['visibility'],
				'status' => (int) $row['status'],
				'holders' => comma_format((int) $row['holders']),
				'icon' => BSA::iconUrl($row['icon']),
				'tiers' => array(),
			);
		if ($row['level'] !== null)
			$badges[$id]['tiers'][] = comma_format((int) $row['threshold']);
	}
	$smcFunc['db_free_result']($request);

	$context['bsa_badges'] = $badges;
	$context['bsa_categories'] = bsa_admin_category_list();
	$context['bsa_filter'] = $filter;
	$context['bsa_msg'] = isset($_GET['msg'], $txt['bsa_msg_' . $_GET['msg']]) ? $txt['bsa_msg_' . $_GET['msg']] : '';
	$context['bsa_recheck'] = isset($_GET['recheck'], $triggers[$_GET['recheck']]) ? $_GET['recheck'] : '';
	$context['sub_template'] = 'bsa_admin_badges';
}

/**
 * Categories as id => name.
 */
function bsa_admin_category_list()
{
	global $smcFunc, $txt;

	$cats = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_category, slug, name
		FROM {db_prefix}bsa_categories
		ORDER BY sort_order, id_category',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$cats[(int) $row['id_category']] = $row['name'] !== '' ? $row['name'] : (isset($txt['bsa_cat_' . $row['slug']]) ? $txt['bsa_cat_' . $row['slug']] : $row['slug']);
	$smcFunc['db_free_result']($request);

	return $cats;
}

function bsa_admin_badge_duplicate($id)
{
	global $smcFunc;

	$badge = bsa_admin_badge_load($id);
	if (empty($badge))
		return;

	$new = $smcFunc['db_insert']('insert',
		'{db_prefix}bsa_badges',
		array(
			'id_category' => 'int', 'slug' => 'string-64', 'name' => 'string-100', 'description' => 'string-255',
			'condition_type' => 'string-16', 'trigger_key' => 'string-64', 'visibility' => 'string-16', 'revocable' => 'int',
			'starts_at' => 'int', 'ends_at' => 'int', 'restrict_groups' => 'string-255', 'status' => 'int', 'sort_order' => 'int', 'provider' => 'string-64',
		),
		array(
			(int) $badge['id_category'], bsa_admin_unique_slug($badge['slug'] . '_copy'), mb_substr($badge['label'] . ' (copy)', 0, 100), $badge['description_text'],
			$badge['condition_type'], $badge['trigger_key'], $badge['visibility'], (int) $badge['revocable'],
			(int) $badge['starts_at'], (int) $badge['ends_at'], implode(',', $badge['groups']), 0, (int) $badge['sort_order'] + 1, 'custom',
		),
		array('id_badge'),
		1
	);
	foreach ($badge['tiers'] as $lvl => $t)
		$smcFunc['db_insert']('insert',
			'{db_prefix}bsa_tiers',
			array('id_badge' => 'int', 'level' => 'int', 'threshold' => 'int', 'points' => 'int', 'icon' => 'string-255'),
			array((int) $new, $lvl, $t['threshold'], $t['points'], $t['icon']),
			array('id_tier')
		);
}

function bsa_admin_badge_toggle($id)
{
	global $smcFunc;

	// Active <-> disabled. Retired badges come back as active.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsa_badges
		SET status = CASE WHEN status = {int:active} THEN {int:disabled} ELSE {int:active} END
		WHERE id_badge = {int:id}',
		array('id' => $id, 'active' => 1, 'disabled' => 0)
	);
}

function bsa_admin_badge_delete($id)
{
	global $smcFunc;

	foreach (array('bsa_awards', 'bsa_tiers', 'bsa_badges') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_badge = {int:id}',
			array('id' => $id)
		);
}

function bsa_admin_badge_up($id)
{
	bsa_admin_badge_move($id, -1);
}

function bsa_admin_badge_down($id)
{
	bsa_admin_badge_move($id, 1);
}

/**
 * Swap a badge with its neighbour, then renumber everything in steps of 10.
 */
function bsa_admin_badge_move($id, $dir)
{
	global $smcFunc;

	$ids = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_badge
		FROM {db_prefix}bsa_badges
		ORDER BY sort_order, id_badge',
		array()
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$ids[] = (int) $row[0];
	$smcFunc['db_free_result']($request);

	$pos = array_search($id, $ids, true);
	if ($pos === false || !isset($ids[$pos + $dir]))
		return;

	$ids[$pos] = $ids[$pos + $dir];
	$ids[$pos + $dir] = $id;

	foreach ($ids as $i => $badge)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsa_badges
			SET sort_order = {int:order}
			WHERE id_badge = {int:id}',
			array('order' => ($i + 1) * 10, 'id' => $badge)
		);
}

/**
 * Load one badge with tiers for editing.
 */
function bsa_admin_badge_load($id)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT *
		FROM {db_prefix}bsa_badges
		WHERE id_badge = {int:id}',
		array('id' => (int) $id)
	);
	$badge = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($badge))
		return null;

	$badge['label'] = BSA::label($badge['slug'], $badge['name'], 1, 1);
	$badge['description_text'] = BSA::description($badge['slug'], $badge['description']);
	$badge['groups'] = $badge['restrict_groups'] === '' ? array() : array_map('intval', explode(',', $badge['restrict_groups']));
	$badge['tiers'] = array();

	$request = $smcFunc['db_query']('', '
		SELECT level, threshold, points, icon
		FROM {db_prefix}bsa_tiers
		WHERE id_badge = {int:id}
		ORDER BY level',
		array('id' => (int) $id)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$badge['tiers'][(int) $row['level']] = array('threshold' => (int) $row['threshold'], 'points' => (int) $row['points'], 'icon' => $row['icon']);
	$smcFunc['db_free_result']($request);

	return $badge;
}

/**
 * A slug that isn't taken yet.
 */
function bsa_admin_unique_slug($base, $except = 0)
{
	global $smcFunc;

	$base = trim(preg_replace('~[^a-z0-9]+~', '_', strtolower($base)), '_');
	if ($base === '')
		$base = 'badge';
	$base = substr($base, 0, 56);

	$slug = $base;
	for ($i = 2; $i < 1000; $i++)
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_badge
			FROM {db_prefix}bsa_badges
			WHERE slug = {string:slug}
				AND id_badge != {int:except}',
			array('slug' => $slug, 'except' => (int) $except)
		);
		$taken = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);
		if (!$taken)
			return $slug;
		$slug = $base . '_' . $i;
	}

	return $base . '_' . time();
}

/**
 * Create or edit a badge.
 */
function bsa_admin_badge_edit()
{
	global $context, $smcFunc, $txt, $settings;

	require_once(__DIR__ . '/Glyphs.php');

	$id = isset($_REQUEST['edit']) ? (int) $_REQUEST['edit'] : 0;
	$badge = $id ? bsa_admin_badge_load($id) : null;
	if ($id && empty($badge))
		fatal_lang_error('bsa_no_badge', false);

	$errors = array();

	if (isset($_POST['save_badge']))
	{
		checkSession();
		validateToken('admin-bsa-badge');

		$data = bsa_admin_badge_from_post($badge, $errors);
		if (empty($errors))
		{
			$changed = bsa_admin_badge_save($id, $data, $badge);
			BSA::clearCache();

			$trigger = $data['condition_type'] === 'manual' ? '' : $data['trigger_key'];
			redirectexit('action=admin;area=bsa;sa=badges;msg=saved' . ($changed && $trigger !== '' ? ';recheck=' . urlencode($trigger) : ''));
		}

		// Show the form again with what was entered.
		$badge = array_merge((array) $badge, $data, array('label' => $data['name'], 'description_text' => $data['description']));
		if (empty($badge['id_badge']))
			$badge['id_badge'] = 0;
	}

	if (empty($badge))
		$badge = array(
			'id_badge' => 0, 'slug' => '', 'label' => '', 'description_text' => '', 'id_category' => 0,
			'condition_type' => 'counter', 'trigger_key' => 'core.posts', 'visibility' => 'public', 'revocable' => 0,
			'starts_at' => 0, 'ends_at' => 0, 'groups' => array(), 'status' => 1,
			'tiers' => array(1 => array('threshold' => 10, 'points' => 10, 'icon' => '')),
		);

	// Triggers grouped by provider for the select. * = history can't be rebuilt.
	$grouped = array();
	foreach (BSA::triggers() as $key => $def)
		$grouped[$def['provider'] === 'core' ? $txt['bsa_provider_core'] : $def['provider']][$key] = $def['label'] . ($def['backfill'] === null ? ' *' : '');

	$groups = array(0 => $txt['bsa_regular_members']);
	$request = $smcFunc['db_query']('', '
		SELECT id_group, group_name, min_posts
		FROM {db_prefix}membergroups
		WHERE id_group != {int:moderator}
		ORDER BY min_posts, group_name',
		array('moderator' => 3)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$groups[(int) $row['id_group']] = $row['group_name'];
	$smcFunc['db_free_result']($request);

	$context['bsa_edit'] = array(
		'badge' => $badge,
		'is_new' => empty($badge['id_badge']),
		'errors' => $errors,
		'categories' => bsa_admin_category_list(),
		'triggers' => $grouped,
		'groups' => $groups,
		'glyph_data' => bsa_glyphs(),
		'palettes' => BSA::$palettes,
		'icon_url' => function ($icon) { return BSA::iconUrl($icon); },
	);

	createToken('admin-bsa-badge');
	$context['page_title'] = $context['bsa_edit']['is_new'] ? $txt['bsa_new_badge'] : $txt['bsa_edit_badge'];
	$context['sub_template'] = 'bsa_admin_badge_edit';
}

/**
 * Read and validate the edit form.
 */
function bsa_admin_badge_from_post($badge, &$errors)
{
	global $smcFunc, $txt;

	$triggers = BSA::triggers();
	$data = array(
		'name' => mb_substr(trim($smcFunc['htmlspecialchars']((string) ($_POST['name'] ?? ''))), 0, 100),
		'description' => mb_substr(trim($smcFunc['htmlspecialchars']((string) ($_POST['description'] ?? ''))), 0, 255),
		'id_category' => (int) ($_POST['id_category'] ?? 0),
		'condition_type' => ($_POST['condition'] ?? '') === 'manual' ? 'manual' : 'auto',
		'trigger_key' => (string) ($_POST['trigger_key'] ?? ''),
		'visibility' => in_array($_POST['visibility'] ?? '', array('public', 'secret', 'staff'), true) ? $_POST['visibility'] : 'public',
		'revocable' => !empty($_POST['revocable']) ? 1 : 0,
		'status' => in_array((int) ($_POST['status'] ?? 1), array(0, 1, 2), true) ? (int) $_POST['status'] : 1,
		'starts_at' => bsa_admin_date($_POST['starts_at'] ?? ''),
		'ends_at' => bsa_admin_date($_POST['ends_at'] ?? '', true),
		'groups' => isset($_POST['groups']) ? array_values(array_unique(array_map('intval', (array) $_POST['groups']))) : array(),
		'tiers' => array(),
	);

	if ($data['name'] === '')
		$errors[] = $txt['bsa_err_name'];

	if ($data['condition_type'] === 'auto')
	{
		if (!isset($triggers[$data['trigger_key']]))
			$errors[] = $txt['bsa_err_trigger'];
		else
			$data['condition_type'] = $triggers[$data['trigger_key']]['type'];
	}
	else
		$data['trigger_key'] = '';

	if (!empty($data['starts_at']) && !empty($data['ends_at']) && $data['ends_at'] <= $data['starts_at'])
		$errors[] = $txt['bsa_err_dates'];

	$count = $data['condition_type'] === 'manual' ? 1 : max(1, min(3, (int) ($_POST['tier_count'] ?? 1)));
	$last = 0;
	for ($lvl = 1; $lvl <= $count; $lvl++)
	{
		$threshold = $data['condition_type'] === 'manual' ? 1 : (int) ($_POST['threshold'][$lvl] ?? 0);
		if ($threshold < 1 || $threshold <= $last)
			$errors[] = sprintf($txt['bsa_err_threshold'], $lvl);
		$last = $threshold;

		$current = isset($badge['tiers'][$lvl]['icon']) ? $badge['tiers'][$lvl]['icon'] : '';
		$data['tiers'][$lvl] = array(
			'threshold' => $threshold,
			'points' => max(0, (int) ($_POST['points'][$lvl] ?? 0)),
			'icon' => bsa_admin_tier_icon($lvl, $current, $count, $errors),
		);
	}

	return $data;
}

/**
 * Work out a tier's icon from the form: keep, build from a glyph, upload, or URL.
 */
function bsa_admin_tier_icon($lvl, $current, $count, &$errors)
{
	global $txt, $settings;

	$mode = $_POST['icon_mode'][$lvl] ?? ($current !== '' ? 'keep' : 'build');

	if ($mode === 'keep' && $current !== '')
		return $current;

	if ($mode === 'build' || ($mode === 'keep' && $current === ''))
	{
		$defaults = array(1 => 'bronze', 2 => 'silver', 3 => 'gold');
		$glyph = (string) ($_POST['glyph'][$lvl] ?? 'award');
		$palette = (string) ($_POST['palette'][$lvl] ?? ($count > 1 ? $defaults[$lvl] : 'blue'));
		$icon = BSA::buildIcon($glyph, $palette);
		if ($icon === false)
		{
			$errors[] = $txt['bsa_err_icon_write'];
			return $current;
		}
		return $icon;
	}

	if ($mode === 'url')
	{
		$url = trim((string) ($_POST['icon_url'][$lvl] ?? ''));
		if (!preg_match('~^https?://[^\s"\'<>]+$~i', $url))
		{
			$errors[] = sprintf($txt['bsa_err_icon_url'], $lvl);
			return $current;
		}
		return $url;
	}

	if ($mode === 'upload')
	{
		$file = $_FILES['icon_upload_' . $lvl] ?? null;
		if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']))
		{
			$errors[] = sprintf($txt['bsa_err_icon_upload'], $lvl);
			return $current;
		}
		if ($file['size'] > 256 * 1024)
		{
			$errors[] = sprintf($txt['bsa_err_icon_size'], $lvl);
			return $current;
		}

		// Raster images only: SVG uploads could carry script.
		$info = @getimagesize($file['tmp_name']);
		$types = array(IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp');
		if (empty($info) || !isset($types[$info[2]]))
		{
			$errors[] = sprintf($txt['bsa_err_icon_type'], $lvl);
			return $current;
		}

		$name = 'custom/u_' . bin2hex(random_bytes(8)) . '.' . $types[$info[2]];
		$path = BSA::customPath($name);
		if ($path === false || !@move_uploaded_file($file['tmp_name'], $path))
		{
			$errors[] = $txt['bsa_err_icon_write'];
			return $current;
		}
		@chmod($path, 0644);

		return $name;
	}

	return $current;
}

/**
 * yyyy-mm-dd to a timestamp (start or end of that day).
 */
function bsa_admin_date($value, $end = false)
{
	if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', (string) $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
		return 0;

	return $end ? mktime(23, 59, 59, (int) $m[2], (int) $m[3], (int) $m[1]) : mktime(0, 0, 0, (int) $m[2], (int) $m[3], (int) $m[1]);
}

/**
 * Save a badge. Returns true if thresholds or the trigger changed (so a recheck makes sense).
 */
function bsa_admin_badge_save($id, array $data, $old)
{
	global $smcFunc;

	$changed = true;
	if (!empty($old))
	{
		$changed = $old['trigger_key'] !== $data['trigger_key'] || count($old['tiers']) !== count($data['tiers']);
		foreach ($data['tiers'] as $lvl => $t)
			if (!isset($old['tiers'][$lvl]) || $old['tiers'][$lvl]['threshold'] !== $t['threshold'])
				$changed = true;
	}

	$fields = array(
		'id_category' => $data['id_category'],
		'name' => $data['name'],
		'description' => $data['description'],
		'condition_type' => $data['condition_type'],
		'trigger_key' => $data['trigger_key'],
		'visibility' => $data['visibility'],
		'revocable' => $data['revocable'],
		'starts_at' => $data['starts_at'],
		'ends_at' => $data['ends_at'],
		'restrict_groups' => implode(',', $data['groups']),
		'status' => $data['status'],
	);

	if (empty($id))
	{
		$request = $smcFunc['db_query']('', 'SELECT MAX(sort_order) FROM {db_prefix}bsa_badges', array());
		list ($max) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$id = $smcFunc['db_insert']('insert',
			'{db_prefix}bsa_badges',
			array(
				'id_category' => 'int', 'name' => 'string-100', 'description' => 'string-255', 'condition_type' => 'string-16',
				'trigger_key' => 'string-64', 'visibility' => 'string-16', 'revocable' => 'int', 'starts_at' => 'int', 'ends_at' => 'int',
				'restrict_groups' => 'string-255', 'status' => 'int', 'slug' => 'string-64', 'sort_order' => 'int', 'provider' => 'string-64',
			),
			array_merge(array_values($fields), array(bsa_admin_unique_slug($data['name']), (int) $max + 10, 'custom')),
			array('id_badge'),
			1
		);
	}
	else
	{
		$sets = array();
		foreach ($fields as $col => $value)
			$sets[] = $col . ' = {' . (is_int($value) ? 'int' : 'string') . ':' . $col . '}';

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsa_badges
			SET ' . implode(', ', $sets) . '
			WHERE id_badge = {int:id}',
			array_merge($fields, array('id' => (int) $id))
		);

		// A renamed or re-described default badge should show the new text, not the language string.
		if ($data['name'] !== $old['label'] || $data['description'] !== $old['description_text'])
			bsa_admin_detach_language($id, $old['slug']);
	}

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsa_tiers
		WHERE id_badge = {int:id}
			AND level > {int:count}',
		array('id' => (int) $id, 'count' => count($data['tiers']))
	);
	foreach ($data['tiers'] as $lvl => $t)
		$smcFunc['db_insert']('replace',
			'{db_prefix}bsa_tiers',
			array('id_badge' => 'int', 'level' => 'int', 'threshold' => 'int', 'points' => 'int', 'icon' => 'string-255'),
			array((int) $id, $lvl, $t['threshold'], $t['points'], $t['icon']),
			array('id_badge', 'level')
		);

	// Members holding a tier that no longer exists drop to the top remaining one.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsa_awards
		SET level = {int:count}
		WHERE id_badge = {int:id}
			AND level > {int:count}',
		array('id' => (int) $id, 'count' => count($data['tiers']))
	);

	return $changed;
}

/**
 * Give a default badge its own slug so its stored name and description are used
 * instead of the language file's.
 */
function bsa_admin_detach_language($id, $slug)
{
	global $smcFunc, $txt;

	if (!isset($txt['bsa_badge_' . $slug]))
		return;

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsa_badges
		SET slug = {string:slug}
		WHERE id_badge = {int:id}',
		array('slug' => bsa_admin_unique_slug('c_' . $slug, $id), 'id' => (int) $id)
	);
}

/* ---------------------------------------------------------------------------
 * Categories
 * ------------------------------------------------------------------------- */

function bsa_admin_categories()
{
	global $context, $smcFunc, $txt;

	if (isset($_POST['save_categories']))
	{
		checkSession();

		foreach ((array) ($_POST['cat_name'] ?? array()) as $id => $name)
		{
			$id = (int) $id;
			if (!empty($_POST['cat_delete'][$id]))
			{
				$smcFunc['db_query']('', 'UPDATE {db_prefix}bsa_badges SET id_category = {int:none} WHERE id_category = {int:id}', array('none' => 0, 'id' => $id));
				$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsa_categories WHERE id_category = {int:id}', array('id' => $id));
				continue;
			}

			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsa_categories
				SET name = {string:name}, sort_order = {int:order}
				WHERE id_category = {int:id}',
				array(
					'name' => mb_substr(trim($smcFunc['htmlspecialchars']((string) $name)), 0, 100),
					'order' => (int) ($_POST['cat_order'][$id] ?? 0),
					'id' => $id,
				)
			);
		}

		$new = trim($smcFunc['htmlspecialchars']((string) ($_POST['new_category'] ?? '')));
		if ($new !== '')
		{
			$slug = trim(preg_replace('~[^a-z0-9]+~', '_', strtolower($new)), '_');
			$smcFunc['db_insert']('ignore',
				'{db_prefix}bsa_categories',
				array('slug' => 'string-64', 'name' => 'string-100', 'icon' => 'string-255', 'sort_order' => 'int'),
				array(substr(($slug !== '' ? $slug : 'category') . '_' . substr(md5($new . microtime()), 0, 4), 0, 64), mb_substr($new, 0, 100), '', (int) ($_POST['new_order'] ?? 100)),
				array('id_category')
			);
		}

		redirectexit('action=admin;area=bsa;sa=categories;saved');
	}

	$cats = array();
	$request = $smcFunc['db_query']('', '
		SELECT c.id_category, c.slug, c.name, c.sort_order, COUNT(b.id_badge) AS badges
		FROM {db_prefix}bsa_categories AS c
			LEFT JOIN {db_prefix}bsa_badges AS b ON (b.id_category = c.id_category)
		GROUP BY c.id_category, c.slug, c.name, c.sort_order
		ORDER BY c.sort_order, c.id_category',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$cats[] = $row;
	$smcFunc['db_free_result']($request);

	$context['bsa_cats'] = $cats;
	$context['bsa_saved'] = isset($_GET['saved']);
	$context['sub_template'] = 'bsa_admin_categories';
}

/* ---------------------------------------------------------------------------
 * Award & revoke, with the audit log
 * ------------------------------------------------------------------------- */

function bsa_admin_awards()
{
	global $context, $smcFunc, $txt, $sourcedir, $user_info, $scripturl;

	$context['bsa_result'] = '';

	if (isset($_POST['do_award']) || isset($_POST['do_revoke']))
	{
		checkSession();
		validateToken('admin-bsa-award');

		$awarding = isset($_POST['do_award']);
		$id_badge = (int) ($_POST['id_badge'] ?? 0);
		$level = max(1, (int) ($_POST['level'] ?? 1));
		$reason = mb_substr(trim($smcFunc['htmlspecialchars']((string) ($_POST['reason'] ?? ''))), 0, 255);
		$members = array();

		$names = trim((string) ($_POST['members'] ?? ''));
		if ($names !== '')
		{
			require_once($sourcedir . '/Subs-Auth.php');
			foreach (findMembers(array_filter(array_map('trim', explode(',', $names)))) as $m)
				$members[] = (int) $m['id'];
		}

		// A whole group (primary or additional), awarding only.
		$group = isset($_POST['id_group']) && $_POST['id_group'] !== '' ? (int) $_POST['id_group'] : null;
		if ($group !== null && $awarding)
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_member, id_group, additional_groups
				FROM {db_prefix}members
				WHERE id_group = {int:group}
					OR additional_groups != {string:empty}',
				array('group' => $group, 'empty' => '')
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				if ((int) $row['id_group'] === $group || in_array($group, array_map('intval', explode(',', $row['additional_groups'])), true))
					$members[] = (int) $row['id_member'];
			$smcFunc['db_free_result']($request);
		}

		// The page only offers levels a badge has, but only with JavaScript on.
		$problem = $awarding ? BSA::checkAward($id_badge, $level) : '';
		if ($problem !== '')
			$members = array();

		$members = array_unique($members);
		$done = 0;
		foreach ($members as $id_member)
			if ($awarding ? BSA::grant($id_member, $id_badge, $level, (int) $user_info['id'], $reason) : BSA::revoke($id_member, $id_badge, (int) $user_info['id'], $reason))
				$done++;

		BSA::flush();
		$context['bsa_result'] = $problem !== '' ? $txt[$problem === 'level' ? 'bsa_award_no_level' : 'bsa_award_no_badge'] : sprintf($awarding ? $txt['bsa_awarded_n'] : $txt['bsa_revoked_n'], $done, count($members));
	}

	$badges = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.slug, b.name, b.condition_type, b.sort_order, COUNT(t.id_tier) AS tiers
		FROM {db_prefix}bsa_badges AS b
			LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
		WHERE b.status != {int:disabled}
		GROUP BY b.id_badge, b.slug, b.name, b.condition_type, b.sort_order
		ORDER BY b.sort_order',
		array('disabled' => 0)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$badges[(int) $row['id_badge']] = array(
			'label' => BSA::label($row['slug'], $row['name'], 1, 1),
			'manual' => $row['condition_type'] === 'manual',
			'tiers' => (int) $row['tiers'],
		);
	$smcFunc['db_free_result']($request);

	$groups = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_group, group_name
		FROM {db_prefix}membergroups
		WHERE min_posts = {int:not_post}
			AND id_group NOT IN ({array_int:skip})
		ORDER BY group_name',
		array('not_post' => -1, 'skip' => array(0, 3))
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$groups[(int) $row['id_group']] = $row['group_name'];
	$smcFunc['db_free_result']($request);

	// Audit log, 30 per page.
	$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bsa_log', array());
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$start = isset($_GET['start']) ? max(0, (int) $_GET['start']) : 0;
	$page_index = constructPageIndex($scripturl . '?action=admin;area=bsa;sa=awards', $start, (int) $total, 30);

	$log = array();
	$request = $smcFunc['db_query']('', '
		SELECT l.id_member, l.id_badge, l.level, l.action, l.id_actor, l.reason, l.log_time,
			mem.real_name AS member_name, act.real_name AS actor_name, b.slug, b.name,
			(SELECT COUNT(*) FROM {db_prefix}bsa_tiers AS t WHERE t.id_badge = l.id_badge) AS tier_count
		FROM {db_prefix}bsa_log AS l
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = l.id_member)
			LEFT JOIN {db_prefix}members AS act ON (act.id_member = l.id_actor)
			LEFT JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = l.id_badge)
		ORDER BY l.id_log DESC
		LIMIT {int:start}, {int:per_page}',
		array('start' => $start, 'per_page' => 30)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$log[] = array(
			'member' => $row['member_name'] !== null ? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . ';area=bsa">' . $row['member_name'] . '</a>' : '#' . (int) $row['id_member'],
			'badge' => $row['slug'] !== null ? BSA::label($row['slug'], $row['name'], max(1, (int) $row['level']), (int) $row['tier_count']) : '#' . (int) $row['id_badge'],
			'action' => isset($txt['bsa_log_' . $row['action']]) ? $txt['bsa_log_' . $row['action']] : $row['action'],
			'action_key' => $row['action'],
			'by' => empty($row['id_actor']) ? $txt['bsa_log_automatic'] : ($row['actor_name'] !== null ? $row['actor_name'] : '#' . (int) $row['id_actor']),
			'reason' => $row['reason'],
			'time' => timeformat((int) $row['log_time']),
		);
	$smcFunc['db_free_result']($request);

	$context['bsa_awards'] = array(
		'badges' => $badges,
		'groups' => $groups,
		'log' => $log,
		'page_index' => $page_index,
		'prefill' => isset($_GET['u']) ? bsa_admin_member_name((int) $_GET['u']) : '',
		'prefill_badge' => isset($_GET['badge']) ? (int) $_GET['badge'] : 0,
	);

	createToken('admin-bsa-award');
	$context['sub_template'] = 'bsa_admin_awards';
}

function bsa_admin_member_name($id)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', 'SELECT real_name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => $id));
	$row = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	return $row ? $row[0] : '';
}

/* ---------------------------------------------------------------------------
 * Tools
 * ------------------------------------------------------------------------- */

function bsa_admin_tools()
{
	global $context, $txt, $sourcedir;

	require_once(__DIR__ . '/Importer.php');
	$context['bsa_tool_msg'] = '';
	$do = isset($_REQUEST['do']) ? $_REQUEST['do'] : '';

	// Batched jobs: the retroactive scan and recheck.
	if ($do === 'retro' || $do === 'recheck')
	{
		checkSession('request');
		if (bsa_admin_tools_step($do))
			return;
	}
	elseif ($do !== '')
	{
		checkSession();

		switch ($do)
		{
			case 'rarity':
				require_once(__DIR__ . '/Scheduled.php');
				bsa_rebuild_rarity();
				$context['bsa_tool_msg'] = $txt['bsa_tool_rarity_done'];
				break;

			case 'member':
				require_once($sourcedir . '/Subs-Auth.php');
				$found = findMembers(array(trim((string) ($_POST['member'] ?? ''))));
				$m = reset($found);
				if (empty($m))
				{
					$context['bsa_tool_msg'] = $txt['bsa_tool_no_member'];
					break;
				}
				require_once(__DIR__ . '/Backfill.php');
				bsa_admin_recount_member((int) $m['id']);
				$context['bsa_tool_msg'] = sprintf($txt['bsa_tool_member_done'], $m['name']);
				break;

			case 'providers':
				$context['bsa_tool_msg'] = sprintf($txt['bsa_tool_providers_done'], BSA::installProviderBadges());
				break;

			case 'import_awards':
				$result = bsa_import_member_awards();
				$context['bsa_tool_msg'] = $result === false ? $txt['bsa_import_none'] : sprintf($txt['bsa_import_done'], $result['badges'], $result['awards']);
				break;

			case 'export':
				bsa_export_pack(isset($_POST['export_ids']) ? array_map('intval', (array) $_POST['export_ids']) : array());
				break;

			case 'import_pack':
				$result = bsa_import_pack(isset($_FILES['pack']) ? $_FILES['pack'] : null);
				$context['bsa_tool_msg'] = is_string($result) ? $result : sprintf($txt['bsa_pack_imported'], $result['badges'], $result['skipped']);
				break;
		}
		BSA::clearCache();
	}

	$context['bsa_tools'] = array(
		'providers' => array_map(function ($p) { return $p['label']; }, BSA::providers()),
		'member_awards' => bsa_member_awards_detected(),
		'triggers' => array_map(function ($t) { return $t['label']; }, BSA::triggers()),
		'badges' => bsa_admin_badge_options(),
	);
	$context['sub_template'] = 'bsa_admin_tools';
}

function bsa_admin_badge_options()
{
	global $smcFunc;

	$out = array();
	$request = $smcFunc['db_query']('', 'SELECT id_badge, slug, name FROM {db_prefix}bsa_badges ORDER BY sort_order', array());
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$out[(int) $row['id_badge']] = BSA::label($row['slug'], $row['name'], 1, 1);
	$smcFunc['db_free_result']($request);

	return $out;
}

/**
 * Re-run the retroactive scan for one member, then their ecosystem syncs.
 */
function bsa_admin_recount_member($id_member)
{
	$old = BSA::$mode;
	BSA::$mode = 'retro';
	foreach (BSA::triggers() as $key => $def)
		if (!empty($def['backfill']) && $def['backfill'] !== 'sync' && BSA::isWatched($key) && function_exists($def['backfill']))
			bsa_retro_apply($key, call_user_func($def['backfill'], array($id_member)));
	BSA::syncMembers(array($id_member));
	BSA::$mode = $old;
}

/**
 * One step of a batched job. Returns true if another step is needed (the template
 * then continues automatically), false when finished.
 */
function bsa_admin_tools_step($job)
{
	global $context, $txt, $scripturl, $smcFunc;

	@set_time_limit(300);
	$start = isset($_GET['start']) ? (int) $_GET['start'] : 0;
	$extra = '';

	if ($job === 'retro')
	{
		require_once(__DIR__ . '/Backfill.php');

		$request = $smcFunc['db_query']('', 'SELECT MAX(id_member) FROM {db_prefix}members', array());
		list ($max_id) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$result = bsa_retro_step($start, 200);
		$done = $result['next'] === 0;
		$next_start = (int) $result['next'];
		$percent = $max_id > 0 ? min(100, (int) round($next_start / $max_id * 100)) : 100;
	}
	else
	{
		$trigger = (string) ($_GET['trigger'] ?? 'all');
		$keys = $trigger === 'all' ? array_keys(BSA::triggers()) : array($trigger);
		$index = (int) ($_GET['t'] ?? 0);

		if (isset($keys[$index]))
		{
			$offset = BSA::recheckTrigger($keys[$index], $start, 500);
			if ($offset === 0)
			{
				$index++;
				$next_start = 0;
			}
			else
				$next_start = $offset;
		}
		$done = !isset($keys[$index]);
		$percent = count($keys) > 0 ? min(100, (int) round($index / count($keys) * 100)) : 100;
		$extra = ';trigger=' . urlencode($trigger) . ';t=' . $index;
	}

	BSA::flush();

	if ($done)
	{
		require_once(__DIR__ . '/Scheduled.php');
		bsa_prune_deleted_members();
		bsa_rebuild_rarity();
		$context['bsa_tool_msg'] = $job === 'retro' ? $txt['bsa_tool_retro_done'] : $txt['bsa_tool_recheck_done'];
		return false;
	}

	$context['bsa_step'] = array(
		'title' => $job === 'retro' ? $txt['bsa_tool_retro'] : $txt['bsa_tool_recheck'],
		'percent' => $percent,
		'continue_url' => $scripturl . '?action=admin;area=bsa;sa=tools;do=' . $job . ';start=' . (int) $next_start . $extra . ';' . $context['session_var'] . '=' . $context['session_id'],
	);
	$context['sub_template'] = 'bsa_admin_step';

	return true;
}

/* ---------------------------------------------------------------------------
 * Triggers
 * ------------------------------------------------------------------------- */

function bsa_admin_triggers()
{
	global $context, $smcFunc, $txt;

	$used = array();
	$request = $smcFunc['db_query']('', '
		SELECT trigger_key, COUNT(*) AS n
		FROM {db_prefix}bsa_badges
		WHERE trigger_key != {string:empty}
		GROUP BY trigger_key',
		array('empty' => '')
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$used[$row['trigger_key']] = (int) $row['n'];
	$smcFunc['db_free_result']($request);

	$rows = array();
	foreach (BSA::triggers() as $key => $def)
		$rows[] = array(
			'key' => $key,
			'label' => $def['label'],
			'provider' => $def['provider'] === 'core' ? $txt['bsa_provider_core'] : $def['provider'],
			'type' => isset($txt['bsa_type_' . $def['type']]) ? $txt['bsa_type_' . $def['type']] : $def['type'],
			'backfill' => !empty($def['backfill']),
			'badges' => isset($used[$key]) ? $used[$key] : 0,
		);

	$active = BSA::providers();
	require_once(__DIR__ . '/Providers.php');
	$missing = array();
	foreach (bsa_provider_definitions() as $name => $def)
		if (!isset($active[$name]))
			$missing[] = $def['label'];

	$context['bsa_triggers'] = $rows;
	$context['bsa_missing_providers'] = $missing;
	$context['sub_template'] = 'bsa_admin_triggers';
}
