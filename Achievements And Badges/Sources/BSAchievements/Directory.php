<?php
/**
 * Achievements and Badges - badge directory, badge pages and leaderboard (?action=badges).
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
 * Router.
 */
function bsa_directory()
{
	global $context, $txt, $scripturl, $modSettings;

	if (!BSA::enabled())
		redirectexit();

	// Language first: isAllowedTo() needs $txt['cannot_bsa_view'] to build its error.
	loadLanguage('BSAchievements');
	loadTemplate('BSAchievements');

	$can_directory = allowedTo('bsa_view');
	$can_leaders = !empty($modSettings['bsa_show_leaderboard']) && allowedTo('bsa_view_leaderboard');

	$context['linktree'][] = array('url' => $scripturl . '?action=badges', 'name' => $txt['bsa_badges']);
	$context['bsa_tabs'] = array();
	if ($can_directory)
		$context['bsa_tabs']['directory'] = array('label' => $txt['bsa_directory'], 'url' => $scripturl . '?action=badges');
	if ($can_leaders)
		$context['bsa_tabs']['leaders'] = array('label' => $txt['bsa_leaderboard'], 'url' => $scripturl . '?action=badges;sa=leaders');

	$sa = isset($_GET['sa']) ? $_GET['sa'] : '';

	// Leaderboard only: send people who can't browse badges straight there.
	if ($sa === 'leaders' || ($sa === '' && !$can_directory && $can_leaders))
	{
		if (empty($modSettings['bsa_show_leaderboard']))
			redirectexit('action=badges');
		isAllowedTo('bsa_view_leaderboard');
		return bsa_directory_leaders();
	}

	isAllowedTo('bsa_view');
	if ($sa === 'view')
		return bsa_directory_badge();

	return bsa_directory_list();
}

/**
 * Which badges can the viewer see? Returns a WHERE fragment.
 */
function bsa_directory_visibility()
{
	return allowedTo('admin_forum') ? 'b.status = {int:active}' : 'b.status = {int:active} AND b.visibility != {string:staff}';
}

/**
 * Every badge, grouped by category.
 */
function bsa_directory_list()
{
	global $context, $smcFunc, $txt, $user_info, $scripturl;

	$context['bsa_tab'] = 'directory';
	$context['page_title'] = $txt['bsa_directory'];

	$held = array();
	if (empty($user_info['is_guest']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_badge, level
			FROM {db_prefix}bsa_awards
			WHERE id_member = {int:me}',
			array('me' => (int) $user_info['id'])
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$held[(int) $row['id_badge']] = (int) $row['level'];
		$smcFunc['db_free_result']($request);
	}

	$categories = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_category, slug, name
		FROM {db_prefix}bsa_categories
		ORDER BY sort_order, id_category',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$categories[(int) $row['id_category']] = array('name' => isset($txt['bsa_cat_' . $row['slug']]) ? $txt['bsa_cat_' . $row['slug']] : $row['name'], 'badges' => array());
	$smcFunc['db_free_result']($request);
	$categories[0] = array('name' => $txt['bsa_cat_other'], 'badges' => array());

	$badges = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.id_category, b.slug, b.name, b.description, b.visibility, b.rarity_bp, b.holders,
			t.level, t.threshold, t.icon
		FROM {db_prefix}bsa_badges AS b
			INNER JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
		WHERE ' . bsa_directory_visibility() . '
		ORDER BY b.sort_order, b.id_badge, t.level',
		array('active' => 1, 'staff' => 'staff')
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$id = (int) $row['id_badge'];
		if (!isset($badges[$id]))
			$badges[$id] = $row + array('tiers' => array());
		$badges[$id]['tiers'][(int) $row['level']] = array('threshold' => (int) $row['threshold'], 'icon' => $row['icon']);
	}
	$smcFunc['db_free_result']($request);

	$total = 0;
	foreach ($badges as $id => $b)
	{
		$total++;
		$level = isset($held[$id]) ? $held[$id] : 0;
		$secret = $b['visibility'] === 'secret' && $level === 0;
		$tier_count = count($b['tiers']);
		$show_level = $level > 0 ? $level : max(array_keys($b['tiers']));

		$item = array(
			'id' => $id,
			'href' => $scripturl . '?action=badges;sa=view;id=' . $id,
			'label' => $secret ? $txt['bsa_secret_name'] : BSA::label($b['slug'], $b['name'], 1, 1),
			'description' => $secret ? $txt['bsa_secret_desc'] : BSA::description($b['slug'], $b['description']),
			'icon' => BSA::iconUrl($secret ? '' : $b['tiers'][$show_level]['icon']),
			'held' => $level > 0,
			'level_name' => $level > 0 && $tier_count > 1 ? $txt['bsa_tier_' . $level] : '',
			'holders' => comma_format((int) $b['holders']),
			'rarity' => (int) $b['rarity_bp'] >= 0 ? BSA::rarity($b['rarity_bp'] / 100) : '',
			'rarity_pct' => (int) $b['rarity_bp'] >= 0 ? comma_format($b['rarity_bp'] / 100, 1) : '',
			'tiers' => array(),
			'secret' => $secret,
		);
		if ($tier_count > 1 && !$secret)
			foreach ($b['tiers'] as $lvl => $tier)
				$item['tiers'][] = array('name' => $txt['bsa_tier_' . $lvl], 'threshold' => comma_format($tier['threshold']), 'reached' => $level >= $lvl);

		$cat = isset($categories[(int) $b['id_category']]) ? (int) $b['id_category'] : 0;
		$categories[$cat]['badges'][] = $item;
	}

	foreach ($categories as $id => $cat)
		if (empty($cat['badges']))
			unset($categories[$id]);

	$context['bsa_directory'] = array(
		'categories' => $categories,
		'total' => $total,
		'held' => count($held),
		'is_guest' => !empty($user_info['is_guest']),
	);
	$context['sub_template'] = 'bsa_directory';
}

/**
 * One badge: tiers, holders per tier, first to earn it, recent holders, your progress.
 */
function bsa_directory_badge()
{
	global $context, $smcFunc, $txt, $user_info, $scripturl, $memberContext;

	$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.slug, b.name, b.description, b.visibility, b.rarity_bp, b.holders, b.condition_type,
			b.trigger_key, b.starts_at, b.ends_at, c.slug AS cat_slug, c.name AS cat_name
		FROM {db_prefix}bsa_badges AS b
			LEFT JOIN {db_prefix}bsa_categories AS c ON (c.id_category = b.id_category)
		WHERE b.id_badge = {int:id}
			AND ' . bsa_directory_visibility(),
		array('id' => $id, 'active' => 1, 'staff' => 'staff')
	);
	$badge = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($badge))
		fatal_lang_error('bsa_no_badge', false);

	$my_level = 0;
	if (empty($user_info['is_guest']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT level
			FROM {db_prefix}bsa_awards
			WHERE id_member = {int:me}
				AND id_badge = {int:id}',
			array('me' => (int) $user_info['id'], 'id' => $id)
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$my_level = $row ? (int) $row[0] : 0;
	}

	if ($badge['visibility'] === 'secret' && $my_level === 0 && !allowedTo('admin_forum'))
		fatal_lang_error('bsa_secret_locked', false);

	// Tiers with holders at each level.
	$tiers = array();
	$request = $smcFunc['db_query']('', '
		SELECT t.level, t.threshold, t.points, t.icon,
			(SELECT COUNT(*) FROM {db_prefix}bsa_awards AS a WHERE a.id_badge = t.id_badge AND a.level >= t.level) AS holders
		FROM {db_prefix}bsa_tiers AS t
		WHERE t.id_badge = {int:id}
		ORDER BY t.level',
		array('id' => $id)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$tiers[(int) $row['level']] = $row;
	$smcFunc['db_free_result']($request);
	$tier_count = count($tiers);

	// First to earn it, and the most recent holders.
	$recent = array();
	$first = null;
	$request = $smcFunc['db_query']('', '
		SELECT a.id_member, a.level, a.awarded_at, mem.real_name
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = a.id_member)
		WHERE a.id_badge = {int:id}
		ORDER BY a.awarded_at DESC
		LIMIT 24',
		array('id' => $id)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$recent[] = $row;
	$smcFunc['db_free_result']($request);

	$request = $smcFunc['db_query']('', '
		SELECT a.id_member, a.awarded_at, mem.real_name
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = a.id_member)
		WHERE a.id_badge = {int:id}
			AND a.is_retro = {int:no}
		ORDER BY a.awarded_at, a.id_award
		LIMIT 1',
		array('id' => $id, 'no' => 0)
	);
	$first = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	// Avatars for the holders.
	$ids = array_map(function ($r) { return (int) $r['id_member']; }, $recent);
	if (!empty($first))
		$ids[] = (int) $first['id_member'];
	$ids = array_unique($ids);
	if (!empty($ids))
	{
		// Only the members SMF could load: asking for one that's gone logs an error.
		foreach (loadMemberData($ids) as $m)
			loadMemberContext($m);
	}

	$holder = function ($id_member, $name, $time) use ($scripturl, &$memberContext) {
		return array(
			'id' => (int) $id_member,
			'name' => $name,
			'href' => $scripturl . '?action=profile;u=' . (int) $id_member,
			'avatar' => !empty($memberContext[$id_member]['avatar']['href']) ? $memberContext[$id_member]['avatar']['href'] : '',
			'time' => timeformat((int) $time),
		);
	};

	// Your progress.
	$progress = null;
	if (empty($user_info['is_guest']) && $my_level < $tier_count && in_array($badge['condition_type'], array('counter', 'distinct', 'streak')))
	{
		$request = $smcFunc['db_query']('', '
			SELECT value
			FROM {db_prefix}bsa_counters
			WHERE id_member = {int:me}
				AND trigger_key = {string:key}',
			array('me' => (int) $user_info['id'], 'key' => $badge['trigger_key'])
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$current = $row ? (int) $row[0] : 0;
		$next = (int) $tiers[$my_level + 1]['threshold'];
		$progress = array('current' => comma_format(min($current, $next)), 'target' => comma_format($next), 'percent' => $next > 0 ? (int) floor(min($current, $next) / $next * 100) : 0);
	}

	$label = BSA::label($badge['slug'], $badge['name'], 1, 1);
	$tier_list = array();
	foreach ($tiers as $lvl => $t)
		$tier_list[] = array(
			'name' => $tier_count > 1 ? $txt['bsa_tier_' . $lvl] : $label,
			'icon' => BSA::iconUrl($t['icon']),
			'threshold' => comma_format((int) $t['threshold']),
			'points' => comma_format((int) $t['points']),
			'holders' => comma_format((int) $t['holders']),
			'reached' => $my_level >= $lvl,
		);

	$context['bsa_badge'] = array(
		'label' => $label,
		'description' => BSA::description($badge['slug'], $badge['description']),
		'category' => isset($txt['bsa_cat_' . $badge['cat_slug']]) ? $txt['bsa_cat_' . $badge['cat_slug']] : (string) $badge['cat_name'],
		'icon' => BSA::iconUrl($tiers[$my_level > 0 ? $my_level : max(array_keys($tiers))]['icon']),
		'holders' => comma_format((int) $badge['holders']),
		'rarity' => (int) $badge['rarity_bp'] >= 0 ? BSA::rarity($badge['rarity_bp'] / 100) : '',
		'rarity_pct' => (int) $badge['rarity_bp'] >= 0 ? comma_format($badge['rarity_bp'] / 100, 1) : '',
		'manual' => $badge['condition_type'] === 'manual',
		'show_thresholds' => in_array($badge['condition_type'], array('counter', 'distinct', 'streak')),
		'window' => array(
			'starts' => !empty($badge['starts_at']) ? timeformat((int) $badge['starts_at'], false) : '',
			'ends' => !empty($badge['ends_at']) ? timeformat((int) $badge['ends_at'], false) : '',
		),
		'tiers' => $tier_list,
		'my_level' => $my_level,
		'my_level_name' => $my_level > 0 && $tier_count > 1 ? $txt['bsa_tier_' . $my_level] : '',
		'progress' => $progress,
		'first' => !empty($first) ? $holder($first['id_member'], $first['real_name'], $first['awarded_at']) : null,
		'recent' => array_map(function ($r) use ($holder, $txt, $tier_count) {
			return $holder($r['id_member'], $r['real_name'], $r['awarded_at']) + array('level' => $tier_count > 1 ? $txt['bsa_tier_' . (int) $r['level']] : '');
		}, $recent),
	);

	$context['bsa_tab'] = 'directory';
	$context['page_title'] = $label;
	$context['linktree'][] = array('url' => $scripturl . '?action=badges;sa=view;id=' . $id, 'name' => $label);
	$context['sub_template'] = 'bsa_badge';
}

/**
 * Points leaderboard, all time or this month.
 */
function bsa_directory_leaders()
{
	global $context, $smcFunc, $txt, $scripturl, $memberContext;

	$period = isset($_GET['period']) && $_GET['period'] === 'month' ? 'month' : 'all';
	$since = $period === 'month' ? mktime(0, 0, 0, (int) date('n'), 1) : 0;

	$rows = BSA::leaderboard(50, $since);
	$ids = array_map(function ($r) { return $r['id_member']; }, $rows);
	if (!empty($ids))
	{
		// Only the members SMF could load: asking for one that's gone logs an error.
		foreach (loadMemberData($ids) as $m)
			loadMemberContext($m);
	}

	$leaders = array();
	foreach ($rows as $i => $r)
	{
		if (empty($memberContext[$r['id_member']]))
			continue;
		$leaders[] = array(
			'rank' => $i + 1,
			'name' => $memberContext[$r['id_member']]['name'],
			'href' => $scripturl . '?action=profile;u=' . $r['id_member'] . (allowedTo('bsa_view') ? ';area=bsa' : ''),
			'avatar' => !empty($memberContext[$r['id_member']]['avatar']['href']) ? $memberContext[$r['id_member']]['avatar']['href'] : '',
			'points' => comma_format($r['points']),
			'badges' => comma_format($r['badges']),
		);
	}

	$context['bsa_leaders'] = array(
		'period' => $period,
		'rows' => $leaders,
		'all_url' => $scripturl . '?action=badges;sa=leaders',
		'month_url' => $scripturl . '?action=badges;sa=leaders;period=month',
	);
	$context['bsa_tab'] = 'leaders';
	$context['page_title'] = $txt['bsa_leaderboard'];
	$context['linktree'][] = array('url' => $scripturl . '?action=badges;sa=leaders', 'name' => $txt['bsa_leaderboard']);
	$context['sub_template'] = 'bsa_leaders';
}
