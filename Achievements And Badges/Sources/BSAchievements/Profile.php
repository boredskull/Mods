<?php
/**
 * Achievements and Badges - profile Achievements tab.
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
 * Show a member's badges, progress towards the rest, and (on your own profile)
 * let you pick which badges are featured beside your posts.
 *
 * @param int $memID
 */
function bsa_profile($memID)
{
	global $context, $smcFunc, $txt, $modSettings, $user_info, $scripturl, $user_profile;

	loadLanguage('BSAchievements');
	loadTemplate('BSAchievements');

	$memID = (int) $memID;
	$is_own = $memID === (int) $user_info['id'];
	$is_admin = allowedTo('admin_forum');
	$cap = isset($modSettings['bsa_sidebar_cap']) ? (int) $modSettings['bsa_sidebar_cap'] : 3;
	$can_feature = $is_own && !empty($modSettings['bsa_show_sidebar']) && $cap > 0;

	// Saving featured badges.
	if ($can_feature && isset($_POST['bsa_feature_save']))
	{
		checkSession();
		bsa_save_featured($memID, isset($_POST['bsa_featured']) ? (array) $_POST['bsa_featured'] : array(), $cap);
		redirectexit('action=profile;u=' . $memID . ';area=bsa;saved');
	}

	// Categories.
	$categories = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_category, slug, name
		FROM {db_prefix}bsa_categories
		ORDER BY sort_order, id_category',
		array()
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$categories[(int) $row['id_category']] = array(
			'name' => isset($txt['bsa_cat_' . $row['slug']]) ? $txt['bsa_cat_' . $row['slug']] : $row['name'],
			'earned' => array(),
			'locked' => array(),
		);
	$smcFunc['db_free_result']($request);
	$categories[0] = array('name' => $txt['bsa_cat_other'], 'earned' => array(), 'locked' => array());

	// The member's awards.
	$awards = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_badge, level, awarded_at, featured_slot
		FROM {db_prefix}bsa_awards
		WHERE id_member = {int:member}',
		array('member' => $memID)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$awards[(int) $row['id_badge']] = $row;
	$smcFunc['db_free_result']($request);

	// The member's counters, for progress bars.
	$counters = array();
	$request = $smcFunc['db_query']('', '
		SELECT trigger_key, value
		FROM {db_prefix}bsa_counters
		WHERE id_member = {int:member}',
		array('member' => $memID)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$counters[$row['trigger_key']] = (int) $row['value'];
	$smcFunc['db_free_result']($request);

	// Every badge with its tiers.
	$badges = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.id_category, b.slug, b.name, b.description, b.condition_type, b.trigger_key,
			b.visibility, b.status, b.rarity_bp, b.holders, t.level, t.threshold, t.points, t.icon
		FROM {db_prefix}bsa_badges AS b
			INNER JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
		WHERE b.status != {int:disabled}
		ORDER BY b.sort_order, b.id_badge, t.level',
		array('disabled' => 0)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$id = (int) $row['id_badge'];
		if (!isset($badges[$id]))
			$badges[$id] = $row + array('tiers' => array());
		$badges[$id]['tiers'][(int) $row['level']] = array(
			'threshold' => (int) $row['threshold'],
			'points' => (int) $row['points'],
			'icon' => $row['icon'],
		);
	}
	$smcFunc['db_free_result']($request);

	$earned_count = 0;
	$total = 0;
	$points = 0;
	$featured_list = array();

	foreach ($badges as $id => $b)
	{
		$held = isset($awards[$id]);

		// Staff-only badges are visible to admins and to the holder; retired ones only to holders.
		if ($b['visibility'] === 'staff' && !$is_admin && !($held && $is_own))
			continue;
		if ((int) $b['status'] === 2 && !$held)
			continue;

		$tier_count = count($b['tiers']);
		$level = $held ? (int) $awards[$id]['level'] : 0;
		$max_level = max(array_keys($b['tiers']));
		$secret = $b['visibility'] === 'secret' && !$held;

		if ((int) $b['status'] === 1)
			$total++;

		$item = array(
			'id' => $id,
			'href' => $secret ? '' : $scripturl . '?action=badges;sa=view;id=' . $id,
			'label' => $secret ? $txt['bsa_secret_name'] : BSA::label($b['slug'], $b['name'], max(1, $level), $held ? $tier_count : 1),
			'description' => $secret ? $txt['bsa_secret_desc'] : BSA::description($b['slug'], $b['description']),
			'icon' => BSA::iconUrl($secret ? '' : $b['tiers'][$held ? $level : min(array_keys($b['tiers']))]['icon']),
			'held' => $held,
			'level' => $level,
			'tier_count' => $tier_count,
			'max_level' => $max_level,
			'awarded_at' => $held ? timeformat((int) $awards[$id]['awarded_at']) : '',
			'featured' => $held && (int) $awards[$id]['featured_slot'] > 0,
			'rarity' => '',
			'rarity_pct' => '',
			'progress' => null,
			'tiers' => array(),
		);

		if ((int) $b['rarity_bp'] >= 0)
		{
			$item['rarity'] = BSA::rarity($b['rarity_bp'] / 100);
			$item['rarity_pct'] = comma_format($b['rarity_bp'] / 100, 1);
		}

		// Tier ladder, e.g. Bronze 50 / Silver 500 / Gold 5,000.
		if ($tier_count > 1 && !$secret)
			foreach ($b['tiers'] as $lvl => $tier)
				$item['tiers'][] = array(
					'name' => isset($txt['bsa_tier_' . $lvl]) ? $txt['bsa_tier_' . $lvl] : $lvl,
					'threshold' => comma_format($tier['threshold']),
					'reached' => $level >= $lvl,
				);

		// Progress towards the next tier, for counter-style badges.
		if (!$secret && $level < $max_level && in_array($b['condition_type'], array('counter', 'distinct', 'streak')))
		{
			$next = $b['tiers'][$level + 1]['threshold'];
			$current = isset($counters[$b['trigger_key']]) ? $counters[$b['trigger_key']] : 0;
			$item['progress'] = array(
				'current' => comma_format(min($current, $next)),
				'target' => comma_format($next),
				'percent' => $next > 0 ? (int) floor(min($current, $next) / $next * 100) : 0,
			);
		}

		if ($held)
		{
			$earned_count++;
			for ($l = 1; $l <= $level; $l++)
				if (isset($b['tiers'][$l]))
					$points += $b['tiers'][$l]['points'];
			if ($item['featured'])
				$featured_list[] = $id;
		}

		$cat = isset($categories[(int) $b['id_category']]) ? (int) $b['id_category'] : 0;
		$categories[$cat][$held ? 'earned' : 'locked'][] = $item;
	}

	// Drop empty categories.
	foreach ($categories as $id => $cat)
		if (empty($cat['earned']) && empty($cat['locked']))
			unset($categories[$id]);

	$context['bsa'] = array(
		'member_name' => isset($user_profile[$memID]['real_name']) ? $user_profile[$memID]['real_name'] : '',
		'categories' => $categories,
		'earned' => $earned_count,
		'total' => $total,
		'points' => !empty($modSettings['bsa_points']) ? comma_format($points) : null,
		'is_own' => $is_own,
		'can_feature' => $can_feature && $earned_count > 0,
		'cap' => $cap,
		'featured' => $featured_list,
		'saved' => isset($_GET['saved']),
		'form_url' => $scripturl . '?action=profile;u=' . $memID . ';area=bsa',
		'award_url' => allowedTo('bsa_award') ? $scripturl . '?action=admin;area=bsa;sa=awards;u=' . $memID : '',
		'directory_url' => $scripturl . '?action=badges',
	);

	$context['page_title'] = $txt['bsa_profile_tab'] . ' - ' . $context['bsa']['member_name'];
	$context['sub_template'] = 'bsa_profile';
}

/**
 * Store a member's featured badges, in the order given, up to the cap.
 */
function bsa_save_featured($memID, array $ids, $cap)
{
	global $smcFunc;

	$ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, $cap);

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsa_awards
		SET featured_slot = {int:none}
		WHERE id_member = {int:member}',
		array(
			'none' => 0,
			'member' => $memID,
		)
	);

	foreach ($ids as $slot => $id_badge)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsa_awards
			SET featured_slot = {int:slot}
			WHERE id_member = {int:member}
				AND id_badge = {int:badge}',
			array(
				'slot' => $slot + 1,
				'member' => $memID,
				'badge' => $id_badge,
			)
		);

	BSA::forgetMember($memID);
}
