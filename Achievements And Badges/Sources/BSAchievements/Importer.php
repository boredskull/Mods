<?php
/**
 * Achievements and Badges - importers and badge packs.
 *
 * - Member Awards (the long-running SMF awards mod): awards become manual badges,
 *   with their images, categories and every member's award, dates kept.
 * - Badge packs: export badges as JSON and import them on another forum.
 *
 * Only the other mod's database tables are read; none of its code is used.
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
 * Are Member Awards tables here? Returns award count, or false.
 */
function bsa_member_awards_detected()
{
	global $smcFunc;

	$tables = BSA::tables();
	if (!isset($tables['awards'], $tables['awards_members']))
		return false;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}awards',
		array('db_error_skip' => true)
	);
	if ($request === false)
		return false;
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	return (int) $count;
}

/**
 * Import Member Awards. Safe to run again: already-imported awards are skipped.
 *
 * @return array|false badges and awards imported
 */
function bsa_import_member_awards()
{
	global $smcFunc, $modSettings, $boardurl;

	if (bsa_member_awards_detected() === false)
		return false;

	db_extend('packages');
	$award_cols = array_flip($smcFunc['db_list_columns']('{db_prefix}awards'));
	$member_cols = array_flip($smcFunc['db_list_columns']('{db_prefix}awards_members'));
	if (!isset($award_cols['id_award'], $award_cols['award_name'], $member_cols['id_award'], $member_cols['id_member']))
		return false;

	$tables = BSA::tables();
	$dir = !empty($modSettings['awards_dir']) ? trim($modSettings['awards_dir'], '/') : 'awards';
	$image_base = preg_match('~^https?://~', $dir) ? $dir : $boardurl . '/' . $dir;

	// Categories.
	$cat_map = array();
	if (isset($tables['awards_categories']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_category, category_name
			FROM {db_prefix}awards_categories',
			array('db_error_skip' => true)
		);
		if ($request !== false)
		{
			while ($row = $smcFunc['db_fetch_assoc']($request))
			{
				$slug = 'ma_' . (int) $row['id_category'];
				$smcFunc['db_insert']('ignore',
					'{db_prefix}bsa_categories',
					array('slug' => 'string-64', 'name' => 'string-100', 'icon' => 'string-255', 'sort_order' => 'int'),
					array($slug, mb_substr($row['category_name'], 0, 100), '', 60),
					array('id_category')
				);
				$cat_map[(int) $row['id_category']] = BSA::categoryId($slug);
			}
			$smcFunc['db_free_result']($request);
		}
	}
	$default_cat = BSA::categoryId('recognition');

	// Awards -> manual badges.
	$select = array('id_award', 'award_name');
	foreach (array('description', 'filename', 'minifile', 'id_category') as $col)
		if (isset($award_cols[$col]))
			$select[] = $col;

	$badge_map = array();
	$added = 0;
	$request = $smcFunc['db_query']('', '
		SELECT ' . implode(', ', $select) . '
		FROM {db_prefix}awards',
		array()
	);
	$awards = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$awards[] = $row;
	$smcFunc['db_free_result']($request);

	foreach ($awards as $row)
	{
		$slug = 'ma_' . (int) $row['id_award'];
		$file = !empty($row['filename']) ? $row['filename'] : (!empty($row['minifile']) ? $row['minifile'] : '');
		$icon = $file !== '' ? $image_base . '/' . rawurlencode($file) : '';

		$request = $smcFunc['db_query']('', 'SELECT id_badge FROM {db_prefix}bsa_badges WHERE slug = {string:slug}', array('slug' => $slug));
		$existing = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		if (!empty($existing))
		{
			$badge_map[(int) $row['id_award']] = (int) $existing[0];
			continue;
		}

		$id_badge = $smcFunc['db_insert']('insert',
			'{db_prefix}bsa_badges',
			array(
				'id_category' => 'int', 'slug' => 'string-64', 'name' => 'string-100', 'description' => 'string-255',
				'condition_type' => 'string-16', 'trigger_key' => 'string-64', 'visibility' => 'string-16',
				'status' => 'int', 'sort_order' => 'int', 'provider' => 'string-64',
			),
			array(
				isset($row['id_category'], $cat_map[(int) $row['id_category']]) ? $cat_map[(int) $row['id_category']] : $default_cat,
				$slug,
				mb_substr($row['award_name'], 0, 100),
				mb_substr(isset($row['description']) ? strip_tags($row['description']) : '', 0, 255),
				'manual', '', 'public', 1, 5000 + (int) $row['id_award'], 'member_awards',
			),
			array('id_badge'),
			1
		);
		$smcFunc['db_insert']('insert',
			'{db_prefix}bsa_tiers',
			array('id_badge' => 'int', 'level' => 'int', 'threshold' => 'int', 'points' => 'int', 'icon' => 'string-255'),
			array((int) $id_badge, 1, 1, 10, $icon),
			array('id_tier')
		);
		$badge_map[(int) $row['id_award']] = (int) $id_badge;
		$added++;
	}

	// Member awards (group awards are expanded later by staff if wanted).
	$date_col = isset($member_cols['date_received']) ? 'date_received' : null;
	$fav_col = isset($member_cols['favorite']) ? 'favorite' : null;
	$imported = 0;
	$last = 0;
	while (true)
	{
		$request = $smcFunc['db_query']('', '
			SELECT ' . (isset($member_cols['uniq_id']) ? 'uniq_id' : 'id_award * 1000000 + id_member') . ' AS row_key, id_award, id_member'
				. ($date_col ? ', ' . $date_col : '') . ($fav_col ? ', ' . $fav_col : '') . '
			FROM {db_prefix}awards_members
			WHERE id_member > {int:zero}
				AND ' . (isset($member_cols['uniq_id']) ? 'uniq_id' : 'id_award * 1000000 + id_member') . ' > {int:last}
			ORDER BY row_key
			LIMIT 500',
			array('zero' => 0, 'last' => $last)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		if (empty($rows))
			break;

		$insert = array();
		foreach ($rows as $row)
		{
			$last = (int) $row['row_key'];
			if (!isset($badge_map[(int) $row['id_award']]))
				continue;

			$time = $date_col && !empty($row[$date_col]) ? (is_numeric($row[$date_col]) ? (int) $row[$date_col] : (int) strtotime($row[$date_col])) : time();
			$insert[] = array((int) $row['id_member'], $badge_map[(int) $row['id_award']], 1, $time > 0 ? $time : time(), 0, 'Imported from Member Awards', 0, 1);
		}

		if (!empty($insert))
		{
			$smcFunc['db_insert']('ignore',
				'{db_prefix}bsa_awards',
				array('id_member' => 'int', 'id_badge' => 'int', 'level' => 'int', 'awarded_at' => 'int', 'awarded_by' => 'int', 'reason' => 'string-255', 'featured_slot' => 'int', 'is_retro' => 'int'),
				$insert,
				array('id_award')
			);
			$imported += $smcFunc['db_affected_rows']();
		}

		if (count($rows) < 500)
			break;
	}

	BSA::clearCache();

	return array('badges' => $added, 'awards' => $imported);
}

/**
 * Send badges as a JSON pack download. Custom icon files are embedded.
 *
 * @param int[] $ids Badges to export, empty = all
 */
function bsa_export_pack(array $ids)
{
	global $smcFunc, $settings, $context;

	$where = empty($ids) ? '' : 'WHERE b.id_badge IN ({array_int:ids})';
	$badges = array();
	$categories = array();

	$request = $smcFunc['db_query']('', '
		SELECT b.*, c.slug AS cat_slug, c.name AS cat_name
		FROM {db_prefix}bsa_badges AS b
			LEFT JOIN {db_prefix}bsa_categories AS c ON (c.id_category = b.id_category)
		' . $where . '
		ORDER BY b.sort_order',
		array('ids' => $ids)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$badges[(int) $row['id_badge']] = array(
			'slug' => $row['slug'],
			'name' => BSA::label($row['slug'], $row['name'], 1, 1),
			'description' => BSA::description($row['slug'], $row['description']),
			'category' => (string) $row['cat_slug'],
			'condition_type' => $row['condition_type'],
			'trigger_key' => $row['trigger_key'],
			'visibility' => $row['visibility'],
			'revocable' => (int) $row['revocable'],
			'starts_at' => (int) $row['starts_at'],
			'ends_at' => (int) $row['ends_at'],
			'tiers' => array(),
		);
		if ($row['cat_slug'] !== null)
			$categories[$row['cat_slug']] = $row['cat_name'];
	}
	$smcFunc['db_free_result']($request);

	if (!empty($badges))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_badge, level, threshold, points, icon
			FROM {db_prefix}bsa_tiers
			WHERE id_badge IN ({array_int:ids})
			ORDER BY id_badge, level',
			array('ids' => array_keys($badges))
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$tier = array('threshold' => (int) $row['threshold'], 'points' => (int) $row['points'], 'icon' => $row['icon']);
			$path = strpos($row['icon'], 'custom/') === 0 ? BSA::customPath($row['icon']) : false;
			if ($path !== false && is_file($path) && filesize($path) <= 256 * 1024)
				$tier['icon_data'] = base64_encode(file_get_contents($path));
			$badges[(int) $row['id_badge']]['tiers'][] = $tier;
		}
		$smcFunc['db_free_result']($request);
	}

	$pack = array(
		'format' => 'bsa-pack',
		'version' => 1,
		'created' => gmdate('c'),
		'categories' => $categories,
		'badges' => array_values($badges),
	);

	ob_end_clean();
	if (!empty($GLOBALS['modSettings']['enableCompressedOutput']))
		@ob_start('ob_gzhandler');
	else
		ob_start();

	header('Content-Type: application/json; charset=UTF-8');
	header('Content-Disposition: attachment; filename="badge-pack-' . date('Y-m-d') . '.json"');
	echo json_encode($pack, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	obExit(false);
}

/**
 * Import a JSON badge pack. Badges whose slug already exists are skipped.
 *
 * @return array|string Counts, or an error message
 */
function bsa_import_pack($file)
{
	global $smcFunc, $txt, $settings;

	if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name']) || $file['size'] > 4 * 1024 * 1024)
		return $txt['bsa_pack_bad'];

	$pack = json_decode(file_get_contents($file['tmp_name']), true);
	if (!is_array($pack) || ($pack['format'] ?? '') !== 'bsa-pack' || empty($pack['badges']) || !is_array($pack['badges']))
		return $txt['bsa_pack_bad'];

	foreach ((array) ($pack['categories'] ?? array()) as $slug => $name)
		if (is_string($slug) && preg_match('~^[a-z0-9_]{1,64}$~', $slug))
			$smcFunc['db_insert']('ignore',
				'{db_prefix}bsa_categories',
				array('slug' => 'string-64', 'name' => 'string-100', 'icon' => 'string-255', 'sort_order' => 'int'),
				array($slug, mb_substr($smcFunc['htmlspecialchars']((string) $name), 0, 100), '', 70),
				array('id_category')
			);

	$dir = '';
	$added = 0;
	$skipped = 0;
	$triggers = BSA::triggers();

	foreach ($pack['badges'] as $b)
	{
		if (!is_array($b) || empty($b['slug']) || !preg_match('~^[a-z0-9_]{1,64}$~', $b['slug']) || empty($b['tiers']) || !is_array($b['tiers']))
		{
			$skipped++;
			continue;
		}

		$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}bsa_badges WHERE slug = {string:slug}', array('slug' => $b['slug']));
		$exists = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);
		if ($exists)
		{
			$skipped++;
			continue;
		}

		$type = in_array($b['condition_type'] ?? '', array('counter', 'distinct', 'streak', 'oneoff', 'membership', 'manual'), true) ? $b['condition_type'] : 'manual';
		$trigger = $type === 'manual' ? '' : (string) ($b['trigger_key'] ?? '');
		// Badges for triggers this forum doesn't have are imported disabled.
		$status = $type === 'manual' || isset($triggers[$trigger]) ? 1 : 0;

		$id_badge = $smcFunc['db_insert']('insert',
			'{db_prefix}bsa_badges',
			array(
				'id_category' => 'int', 'slug' => 'string-64', 'name' => 'string-100', 'description' => 'string-255',
				'condition_type' => 'string-16', 'trigger_key' => 'string-64', 'visibility' => 'string-16', 'revocable' => 'int',
				'starts_at' => 'int', 'ends_at' => 'int', 'status' => 'int', 'sort_order' => 'int', 'provider' => 'string-64',
			),
			array(
				BSA::categoryId(preg_match('~^[a-z0-9_]{1,64}$~', (string) ($b['category'] ?? '')) ? $b['category'] : 'other'),
				$b['slug'],
				mb_substr($smcFunc['htmlspecialchars']((string) ($b['name'] ?? $b['slug'])), 0, 100),
				mb_substr($smcFunc['htmlspecialchars']((string) ($b['description'] ?? '')), 0, 255),
				$type,
				$trigger,
				in_array($b['visibility'] ?? '', array('public', 'secret', 'staff'), true) ? $b['visibility'] : 'public',
				!empty($b['revocable']) ? 1 : 0,
				max(0, (int) ($b['starts_at'] ?? 0)),
				max(0, (int) ($b['ends_at'] ?? 0)),
				$status,
				8000 + $added,
				'pack',
			),
			array('id_badge'),
			1
		);

		foreach (array_slice(array_values($b['tiers']), 0, 3) as $i => $t)
		{
			$icon = bsa_import_pack_icon($t, $dir);
			$smcFunc['db_insert']('insert',
				'{db_prefix}bsa_tiers',
				array('id_badge' => 'int', 'level' => 'int', 'threshold' => 'int', 'points' => 'int', 'icon' => 'string-255'),
				array((int) $id_badge, $i + 1, max(1, (int) ($t['threshold'] ?? 1)), max(0, (int) ($t['points'] ?? 0)), $icon),
				array('id_tier')
			);
		}
		$added++;
	}

	BSA::clearCache();

	return array('badges' => $added, 'skipped' => $skipped);
}

/**
 * Resolve a pack tier's icon: embedded data (validated), a URL, or a bundled default.
 */
function bsa_import_pack_icon(array $t, $dir)
{
	global $settings;

	$icon = (string) ($t['icon'] ?? '');

	if (preg_match('~^https?://[^\s"\'<>]+$~i', $icon))
		return $icon;

	// Bundled default icons have plain names like contributor_2.svg.
	if (preg_match('~^[a-z0-9_]+_[1-3]\.svg$~', $icon) && is_file($settings['default_theme_dir'] . '/images/bs_achievements/' . $icon))
		return $icon;

	if (empty($t['icon_data']))
		return '';

	$data = base64_decode((string) $t['icon_data'], true);
	if ($data === false || strlen($data) > 256 * 1024)
		return '';

	$ext = '';
	if (strncmp($data, '<svg', 4) === 0)
	{
		// Only plain shapes: no scripts, event handlers, links or embedded content.
		if (preg_match('~<script|<foreignObject|<iframe|<image|\bon[a-z]+\s*=|href|javascript:|data:~i', $data))
			return '';
		$ext = 'svg';
	}
	else
	{
		$info = @getimagesizefromstring($data);
		$types = array(IMAGETYPE_PNG => 'png', IMAGETYPE_GIF => 'gif', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp');
		if (empty($info) || !isset($types[$info[2]]))
			return '';
		$ext = $types[$info[2]];
	}

	$name = 'custom/p_' . substr(sha1($data), 0, 16) . '.' . $ext;
	$path = BSA::customPath($name);
	if ($path === false)
		return '';
	if (!is_file($path) && @file_put_contents($path, $data) === false)
		return '';

	return $name;
}
