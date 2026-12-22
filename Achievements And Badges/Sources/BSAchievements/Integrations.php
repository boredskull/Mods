<?php
/**
 * Achievements and Badges - BoredSkull ecosystem integrations.
 *
 * Every function here is attached to a hook that only fires when the other mod
 * is installed, so these do nothing on forums without it.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Engine.php');

/* ---------------------------------------------------------------------------
 * Instant syncs from the other mods' own hooks
 * ------------------------------------------------------------------------- */

/**
 * integrate_bs_reactions_changed ($id_msg, $member, $old, $new, $id_board, $id_topic)
 */
function bsa_hook_reactions_changed($id_msg, $member = 0, $old = '', $new = '', $board = 0, $topic = 0)
{
	global $smcFunc;

	if (!BSA::enabled())
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}messages
		WHERE id_msg = {int:msg}',
		array('msg' => (int) $id_msg)
	);
	list ($owner) = $smcFunc['db_fetch_row']($request) ?: array(0);
	$smcFunc['db_free_result']($request);

	BSA::syncMembers(array((int) $owner), 'reactions');
	BSA::flush();
}

/**
 * integrate_mg_media_added ($ids, $album)
 */
function bsa_hook_gallery_added($ids = array(), $album = 0)
{
	global $user_info;

	if (BSA::enabled() && empty($user_info['is_guest']))
	{
		BSA::syncMembers(array((int) $user_info['id']), 'gallery');
		BSA::flush();
	}
}

/**
 * integrate_bswiki_edited ($id_msg, $id_editor, $version)
 */
function bsa_hook_wiki_edited($id_msg = 0, $id_editor = 0, $version = 0)
{
	if (BSA::enabled() && !empty($id_editor))
	{
		BSA::syncMembers(array((int) $id_editor), 'wiki');
		BSA::flush();
	}
}

/**
 * integrate_skull_classifieds_changed ($id_listing, $action, $member)
 */
function bsa_hook_classifieds_changed($id = 0, $action = '', $member = 0)
{
	global $smcFunc;

	if (!BSA::enabled())
		return;

	$request = $smcFunc['db_query']('', '
		SELECT owner
		FROM {db_prefix}skc_listings
		WHERE id = {int:id}',
		array(
			'id' => (int) $id,
			'db_error_skip' => true,
		)
	);
	$owner = 0;
	if ($request !== false)
	{
		list ($owner) = $smcFunc['db_fetch_row']($request) ?: array(0);
		$smcFunc['db_free_result']($request);
	}

	BSA::syncMembers(array((int) $owner, (int) $member), 'classifieds');
	BSA::flush();
}

/**
 * integrate_skull_store_order_state ($id_order, $old, $new)
 */
function bsa_hook_store_order_state($id = 0, $old = '', $new = '')
{
	global $smcFunc;

	if (!BSA::enabled())
		return;

	$request = $smcFunc['db_query']('', '
		SELECT buyer
		FROM {db_prefix}skst_orders
		WHERE id = {int:id}',
		array(
			'id' => (int) $id,
			'db_error_skip' => true,
		)
	);
	if ($request === false)
		return;
	list ($buyer) = $smcFunc['db_fetch_row']($request) ?: array(0);
	$smcFunc['db_free_result']($request);

	BSA::syncMembers(array((int) $buyer), 'store');
	BSA::flush();
}

/**
 * integrate_arcade_score ($game, $member, $score): SMF Arcade saved a score for the current member.
 */
function bsa_hook_arcade_score($game = array(), $member = array(), $score = array())
{
	global $user_info;

	if (BSA::enabled() && empty($user_info['is_guest']))
	{
		BSA::syncMembers(array((int) $user_info['id']), 'arcade');
		BSA::flush();
	}
}

/**
 * integrate_quiz_result ($id_quiz, $id_user, ...): SMF Quiz saved a finished quiz.
 */
function bsa_hook_quiz_result($id_quiz = 0, $id_user = 0)
{
	if (BSA::enabled() && !empty($id_user))
	{
		BSA::syncMembers(array((int) $id_user), 'quiz');
		BSA::flush();
	}
}

/**
 * integrate_quiz_league_result ($id_quiz_league, $id_user, ...): a quiz league round finished.
 */
function bsa_hook_quiz_league_result($id_quiz_league = 0, $id_user = 0)
{
	bsa_hook_quiz_result(0, $id_user);
}

/* ---------------------------------------------------------------------------
 * Telling other mods about awards
 * ------------------------------------------------------------------------- */

/**
 * integrate_bs_achievement_awarded: Automation Rules trigger and API webhook event.
 */
function bsa_on_awarded($id_member, $id_badge, $level, $by = 0, $quiet = false)
{
	global $smcFunc, $sourcedir;

	if ($quiet)
		return;

	$request = $smcFunc['db_query']('', '
		SELECT slug, name
		FROM {db_prefix}bsa_badges
		WHERE id_badge = {int:badge}',
		array('badge' => (int) $id_badge)
	);
	$badge = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if (empty($badge))
		return;

	// Automation Rules: "Badge earned" trigger, {value} = badge ID.
	if (!function_exists('BSAR_emit') && file_exists($sourcedir . '/BSAutomationRules.php'))
		require_once($sourcedir . '/BSAutomationRules.php');
	if (function_exists('BSAR_emit'))
		BSAR_emit('bs_badge_earned', 'badge:' . (int) $id_member . ':' . (int) $id_badge . ':' . (int) $level, array(
			'member' => (int) $id_member,
			'value' => (int) $id_badge,
		));

	// API & Webhooks: achievements.badge_earned
	if (function_exists('BSAPI_event'))
		BSAPI_event('achievements.badge_earned', array(
			'member' => (int) $id_member,
			'badge' => $badge['slug'],
			'name' => BSA::badgeLabel($id_badge, $level),
			'level' => (int) $level,
			'manual' => !empty($by),
		));
}

/**
 * integrate_bsar_triggers: label for the "Badge earned" trigger.
 */
function bsa_bsar_triggers(&$types)
{
	global $txt;

	loadLanguage('BSAchievements');
	$types['bs_badge_earned'] = $txt['bsa_bsar_trigger'];
}

/* ---------------------------------------------------------------------------
 * Activity Stream
 * ------------------------------------------------------------------------- */

/**
 * integrate_activity_stream_types
 */
function bsa_stream_types(&$types)
{
	global $txt;

	if (!BSA::enabled())
		return;

	loadLanguage('BSAchievements');
	$types['badges'] = $txt['bsa_stream_type'];
}

/**
 * integrate_activity_stream_fetch: badges earned (Rare or better by default; never retroactive).
 */
function bsa_stream_fetch(&$items, $config, $before, $limit)
{
	global $smcFunc, $scripturl, $txt, $modSettings, $user_info;

	if (!BSA::enabled() || empty($config['types']) || !in_array('badges', $config['types'], true))
		return;

	$where = array('a.is_retro = {int:no}', 'a.awarded_at < {int:before}', 'b.status = {int:active}', 'b.visibility = {string:public}');
	$params = array('no' => 0, 'before' => (int) $before, 'active' => 1, 'public' => 'public', 'limit' => (int) $limit);

	$min = isset($modSettings['bsa_stream_min_rarity']) ? $modSettings['bsa_stream_min_rarity'] : 'rare';
	$max_bp = array('all' => 10001, 'uncommon' => 2500, 'rare' => 1000, 'legendary' => 200);
	if (isset($max_bp[$min]) && $min !== 'all')
	{
		$where[] = 'b.rarity_bp >= {int:zero} AND b.rarity_bp < {int:max_bp}';
		$params['zero'] = 0;
		$params['max_bp'] = $max_bp[$min];
	}

	$me = (int) $user_info['id'];
	$mode = isset($config['members']) ? $config['members'] : 'all';
	if ($mode === 'followed')
	{
		$ids = class_exists('ActivityStream') && $me ? ActivityStream::following($me) : array();
		if (empty($ids))
			return;
		$where[] = 'a.id_member IN ({array_int:followed})';
		$params['followed'] = $ids;
	}
	elseif ($mode === 'me')
	{
		if (!$me)
			return;
		$where[] = 'a.id_member = {int:me}';
		$params['me'] = $me;
	}
	elseif ($mode === 'user')
	{
		$where[] = 'a.id_member = {int:user}';
		$params['user'] = isset($config['user']) ? (int) $config['user'] : 0;
	}
	elseif (isset($config['own']) && !$config['own'] && $me)
	{
		$where[] = 'a.id_member != {int:me}';
		$params['me'] = $me;
	}

	if (!empty($user_info['ignoreusers']))
	{
		$where[] = 'a.id_member NOT IN ({array_int:ignored})';
		$params['ignored'] = array_map('intval', (array) $user_info['ignoreusers']);
	}

	if (!empty($config['days']))
	{
		$where[] = 'a.awarded_at >= {int:since}';
		$params['since'] = time() - (int) $config['days'] * 86400;
	}

	loadLanguage('BSAchievements');
	$request = $smcFunc['db_query']('', '
		SELECT a.id_award, a.id_member, a.level, a.awarded_at, b.id_badge, b.slug, b.name, t.icon, mem.real_name,
			(SELECT COUNT(*) FROM {db_prefix}bsa_tiers AS t2 WHERE t2.id_badge = b.id_badge) AS tier_count
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge)
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = a.id_member)
			LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = a.id_badge AND t.level = a.level)
		WHERE ' . implode(' AND ', $where) . '
		ORDER BY a.awarded_at DESC
		LIMIT {int:limit}',
		$params
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$label = BSA::label($row['slug'], $row['name'], (int) $row['level'], (int) $row['tier_count']);
		$items[] = array(
			'type' => 'badges',
			'time' => (int) $row['awarded_at'],
			'key' => 'bsa' . $row['id_award'] . '.' . $row['level'],
			'actor' => (int) $row['id_member'],
			'html' => sprintf($txt['bsa_stream_line'],
				'<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_member'] . '">' . $smcFunc['htmlspecialchars']($row['real_name']) . '</a>',
				'<img src="' . htmlspecialchars(BSA::iconUrl($row['icon']), ENT_QUOTES, 'UTF-8') . '" alt="" width="18" height="18" class="bsa_inline_icon"> <a href="' . $scripturl . '?action=badges;sa=view;id=' . (int) $row['id_badge'] . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8', false) . '</a>'
			),
		);
	}
	$smcFunc['db_free_result']($request);
}

/* ---------------------------------------------------------------------------
 * Community Digest
 * ------------------------------------------------------------------------- */

/**
 * integrate_community_digest_sections
 */
function bsa_digest_sections(&$builders, &$ctx)
{
	if (BSA::enabled())
		$builders['achievements'] = 'bsa_digest_section';
}

/**
 * Badges the member earned this period, plus Rare-or-better badges earned forum-wide.
 */
function bsa_digest_section(array &$ctx)
{
	global $smcFunc, $txt, $scripturl;

	loadLanguage('BSAchievements');
	$id_member = isset($ctx['member']['id_member']) ? (int) $ctx['member']['id_member'] : 0;
	$until = !empty($ctx['until']) ? (int) $ctx['until'] : time();
	$lines = array();

	$request = $smcFunc['db_query']('', '
		SELECT a.id_badge, a.level, b.slug, b.name,
			(SELECT COUNT(*) FROM {db_prefix}bsa_tiers AS t2 WHERE t2.id_badge = b.id_badge) AS tier_count
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge AND b.status = {int:active})
		WHERE a.id_member = {int:member}
			AND a.is_retro = {int:no}
			AND a.awarded_at >= {int:since}
			AND a.awarded_at <= {int:until}
		ORDER BY a.awarded_at DESC
		LIMIT 5',
		array('member' => $id_member, 'active' => 1, 'no' => 0, 'since' => (int) $ctx['since'], 'until' => $until)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$lines[] = array(
			'text' => sprintf($txt['bsa_digest_you'], BSA::label($row['slug'], $row['name'], (int) $row['level'], (int) $row['tier_count'])),
			'href' => $scripturl . '?action=profile;u=' . $id_member . ';area=bsa',
			'meta' => '',
		);
	$smcFunc['db_free_result']($request);

	$request = $smcFunc['db_query']('', '
		SELECT a.id_member, a.level, b.id_badge, b.slug, b.name, b.rarity_bp, mem.real_name,
			(SELECT COUNT(*) FROM {db_prefix}bsa_tiers AS t2 WHERE t2.id_badge = b.id_badge) AS tier_count
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge AND b.status = {int:active} AND b.visibility = {string:public})
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = a.id_member)
		WHERE a.id_member != {int:member}
			AND a.is_retro = {int:no}
			AND a.awarded_at >= {int:since}
			AND a.awarded_at <= {int:until}
			AND b.rarity_bp >= {int:zero}
			AND b.rarity_bp < {int:rare}
		ORDER BY b.rarity_bp, a.awarded_at DESC
		LIMIT 3',
		array('member' => $id_member, 'active' => 1, 'public' => 'public', 'no' => 0, 'since' => (int) $ctx['since'], 'until' => $until, 'zero' => 0, 'rare' => 1000)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$lines[] = array(
			'text' => sprintf($txt['bsa_digest_others'], $row['real_name'], BSA::label($row['slug'], $row['name'], (int) $row['level'], (int) $row['tier_count'])),
			'href' => $scripturl . '?action=badges;sa=view;id=' . (int) $row['id_badge'],
			'meta' => $txt['bsa_rarity_' . BSA::rarity($row['rarity_bp'] / 100)],
		);
	$smcFunc['db_free_result']($request);

	if (empty($lines))
		return array();

	return array('title' => $txt['bsa_digest_title'], 'lines' => $lines);
}

/* ---------------------------------------------------------------------------
 * API & Webhooks
 * ------------------------------------------------------------------------- */

/**
 * integrate_bsapi_modules
 */
function bsa_api_modules(&$modules)
{
	if (!BSA::enabled())
		return;

	$modules['achievements'] = array(
		'name' => 'Achievements and Badges',
		'version' => BSA::VERSION,
		'scopes' => array(
			'achievements:read' => array('label' => 'Read badges and member badges', 'member' => true),
			'achievements:write' => array('label' => 'Award and revoke badges', 'member' => false),
		),
		'routes' => array(
			array('GET', 'v1/achievements/badges', 'bsa_api_badges', 'achievements:read'),
			// API & Webhooks only matches numbers in an address, so badges go by ID here.
			array('GET', 'v1/achievements/badges/{id}', 'bsa_api_badge', 'achievements:read'),
			array('GET', 'v1/achievements/members/{id}/badges', 'bsa_api_member_badges', 'achievements:read'),
			array('POST', 'v1/achievements/members/{id}/badges', 'bsa_api_award', 'achievements:write'),
			array('DELETE', 'v1/achievements/members/{id}/badges/{badge}', 'bsa_api_revoke', 'achievements:write'),
		),
		'events' => array('achievements.badge_earned' => 'Badge earned'),
	);
}

/**
 * Public badge data for the API.
 */
function bsa_api_badge_rows($where = '1=1', array $params = array())
{
	global $smcFunc;

	$badges = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.slug, b.name, b.description, b.rarity_bp, b.holders, c.slug AS category,
			t.level, t.threshold, t.points, t.icon
		FROM {db_prefix}bsa_badges AS b
			INNER JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = b.id_badge)
			LEFT JOIN {db_prefix}bsa_categories AS c ON (c.id_category = b.id_category)
		WHERE b.status = {int:active}
			AND b.visibility = {string:public}
			AND ' . $where . '
		ORDER BY b.sort_order, t.level',
		array_merge(array('active' => 1, 'public' => 'public'), $params)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if (!isset($badges[$row['slug']]))
			$badges[$row['slug']] = array(
				'id' => (int) $row['id_badge'],
				'slug' => $row['slug'],
				'name' => BSA::label($row['slug'], $row['name'], 1, 1),
				'description' => BSA::description($row['slug'], $row['description']),
				'category' => $row['category'],
				'holders' => (int) $row['holders'],
				'rarity_percent' => (int) $row['rarity_bp'] < 0 ? null : $row['rarity_bp'] / 100,
				'tiers' => array(),
			);
		$badges[$row['slug']]['tiers'][] = array('level' => (int) $row['level'], 'threshold' => (int) $row['threshold'], 'points' => (int) $row['points'], 'icon' => BSA::iconUrl($row['icon']));
	}
	$smcFunc['db_free_result']($request);

	return array_values($badges);
}

function bsa_api_badges($p, $b, $ctx)
{
	loadLanguage('BSAchievements');
	return array(200, array('badges' => bsa_api_badge_rows()));
}

function bsa_api_badge($p, $b, $ctx)
{
	loadLanguage('BSAchievements');
	$rows = bsa_api_badge_rows('b.id_badge = {int:badge}', array('badge' => (int) $p['id']));
	if (empty($rows))
		throw new BSAPI_Error(404, 'not_found', 'No such badge');

	return array(200, array('badge' => $rows[0]));
}

function bsa_api_member_badges($p, $b, $ctx)
{
	global $smcFunc;

	loadLanguage('BSAchievements');
	$id = (int) $p['id'];
	$out = array();
	$request = $smcFunc['db_query']('', '
		SELECT b.id_badge, b.slug, b.name, a.level, a.awarded_at, t.icon,
			(SELECT COUNT(*) FROM {db_prefix}bsa_tiers AS t2 WHERE t2.id_badge = b.id_badge) AS tier_count
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}bsa_badges AS b ON (b.id_badge = a.id_badge AND b.status != {int:disabled} AND b.visibility != {string:staff})
			LEFT JOIN {db_prefix}bsa_tiers AS t ON (t.id_badge = a.id_badge AND t.level = a.level)
		WHERE a.id_member = {int:member}
		ORDER BY a.awarded_at DESC',
		array('member' => $id, 'disabled' => 0, 'staff' => 'staff')
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$out[] = array(
			'id' => (int) $row['id_badge'],
			'slug' => $row['slug'],
			'name' => BSA::label($row['slug'], $row['name'], (int) $row['level'], (int) $row['tier_count']),
			'level' => (int) $row['level'],
			'awarded_at' => (int) $row['awarded_at'],
			'icon' => BSA::iconUrl($row['icon']),
		);
	$smcFunc['db_free_result']($request);

	return array(200, array('member' => $id, 'badges' => $out));
}

/**
 * Find a badge ID by slug, for API writes.
 */
function bsa_api_badge_id($slug)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT id_badge
		FROM {db_prefix}bsa_badges
		WHERE slug = {string:slug}',
		array('slug' => (string) $slug)
	);
	$row = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	if (empty($row))
		throw new BSAPI_Error(404, 'not_found', 'No such badge');

	return (int) $row[0];
}

/**
 * The member an API write is for. Awards for members who don't exist would sit in the tables for good.
 */
function bsa_api_member_id($id)
{
	global $smcFunc;

	$row = array();
	// Anything longer isn't a member, and may not fit the column.
	if (preg_match('~^[1-9]\d{0,8}$~D', (string) $id))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_member
			FROM {db_prefix}members
			WHERE id_member = {int:member}',
			array('member' => (int) $id)
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
	}
	if (empty($row))
		throw new BSAPI_Error(404, 'not_found', 'Member not found');

	return (int) $row[0];
}

function bsa_api_award($p, $b, $ctx)
{
	global $user_info, $smcFunc;

	$id = bsa_api_member_id($p['id']);

	$slug = isset($b['badge']) ? $b['badge'] : (isset($b['slug']) ? $b['slug'] : '');
	if (!is_string($slug) || $slug === '')
		throw new BSAPI_Error(422, 'invalid_badge', 'badge is required (the badge\'s slug)');

	$level = isset($b['level']) ? $b['level'] : 1;
	if (!(is_int($level) || (is_string($level) && ctype_digit($level))) || $level < 1 || $level > 255)
		throw new BSAPI_Error(422, 'invalid_level', 'level must be a whole number from 1');
	$level = (int) $level;

	$reason = isset($b['reason']) ? $b['reason'] : '';
	if (!is_string($reason))
		throw new BSAPI_Error(422, 'invalid_reason', 'reason must be text');
	// Stored the same way as a reason typed on the Award page, without cutting an entity in half.
	$reason = preg_replace('~&[^;\s]{0,9}$~', '', mb_substr($smcFunc['htmlspecialchars'](trim(preg_replace('~[\x00-\x1F\x7F]+~', ' ', $reason)), ENT_QUOTES), 0, 255));

	$id_badge = bsa_api_badge_id($slug);
	$problem = BSA::checkAward($id_badge, $level);
	if ($problem === 'disabled')
		throw new BSAPI_Error(422, 'badge_disabled', 'This badge is switched off');
	if ($problem !== '')
		throw new BSAPI_Error(422, 'invalid_level', 'This badge has no level ' . $level);

	$granted = BSA::grant($id, $id_badge, $level, (int) $user_info['id'], $reason === '' ? 'API' : $reason);
	BSA::flush();

	// If they already had it, say what they have rather than what was asked for.
	if (!$granted)
	{
		$request = $smcFunc['db_query']('', '
			SELECT level
			FROM {db_prefix}bsa_awards
			WHERE id_member = {int:member}
				AND id_badge = {int:badge}',
			array('member' => $id, 'badge' => $id_badge)
		);
		if ($row = $smcFunc['db_fetch_row']($request))
			$level = (int) $row[0];
		$smcFunc['db_free_result']($request);
	}

	return array($granted ? 201 : 200, array('member' => $id, 'badge' => $slug, 'level' => $level, 'awarded' => $granted));
}

function bsa_api_revoke($p, $b, $ctx)
{
	global $user_info, $smcFunc;

	$id = bsa_api_member_id($p['id']);

	$request = $smcFunc['db_query']('', '
		SELECT id_badge, slug
		FROM {db_prefix}bsa_badges
		WHERE id_badge = {int:badge}',
		array('badge' => (int) $p['badge'])
	);
	$badge = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);
	if (empty($badge))
		throw new BSAPI_Error(404, 'not_found', 'No such badge');

	$revoked = BSA::revoke($id, (int) $badge['id_badge'], (int) $user_info['id'], 'API');

	return array(200, array('member' => $id, 'badge' => $badge['slug'], 'revoked' => $revoked));
}
