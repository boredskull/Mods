<?php
/**
 * Achievements and Badges - retroactive scan.
 *
 * Rebuilds counters from a forum's existing history so members are credited on
 * day one. Runs in batches of members; awards made here are silent and flagged
 * as retroactive. Counters only ever go up here: a live counter that is already
 * higher is kept.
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
 * Process one batch of members.
 *
 * @param int $start Member ID to continue after
 * @param int $batch
 * @return array array('next' => last member ID processed or 0 when done, 'done' => members processed so far this step)
 */
function bsa_retro_step($start, $batch = 200)
{
	global $smcFunc;

	$members = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}members
		WHERE id_member > {int:start}
		ORDER BY id_member
		LIMIT {int:batch}',
		array(
			'start' => (int) $start,
			'batch' => (int) $batch,
		)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$members[] = (int) $row[0];
	$smcFunc['db_free_result']($request);

	if (empty($members))
		return array('next' => 0, 'count' => 0);

	$old = BSA::$mode;
	BSA::$mode = 'retro';
	BSA::clearCache();

	foreach (BSA::triggers() as $key => $def)
	{
		if (empty($def['backfill']) || $def['backfill'] === 'sync' || !BSA::isWatched($key) || !function_exists($def['backfill']))
			continue;

		$values = call_user_func($def['backfill'], $members);
		bsa_retro_apply($key, $values);
	}

	// Ecosystem providers read straight from their own tables.
	BSA::syncMembers($members);

	BSA::$mode = $old;

	return array('next' => end($members), 'count' => count($members));
}

/**
 * Write backfilled values, keeping any higher live value, then evaluate.
 */
function bsa_retro_apply($key, array $values)
{
	global $smcFunc;

	if (empty($values))
		return;

	$current = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_member, value
		FROM {db_prefix}bsa_counters
		WHERE trigger_key = {string:key}
			AND id_member IN ({array_int:members})',
		array(
			'key' => $key,
			'members' => array_keys($values),
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$current[(int) $row['id_member']] = (int) $row['value'];
	$smcFunc['db_free_result']($request);

	foreach ($values as $id => $value)
	{
		$value = (int) $value;
		$old = isset($current[$id]) ? $current[$id] : null;

		// Membership badges follow the current state; everything else only goes up.
		if ($key !== 'core.staff' && $old !== null && $old >= $value)
			$value = $old;
		elseif ($old !== $value && !($old === null && $value === 0))
			BSA::setCounter($key, $id, $value);

		if ($value > 0 || $key === 'core.staff')
			BSA::evaluate($key, $id, $value);
	}
}

/**
 * Run a grouped "id_member, value" query.
 */
function bsa_backfill_query($sql, array $params)
{
	global $smcFunc;

	$values = array();
	$request = $smcFunc['db_query']('', $sql, $params);
	while ($row = $smcFunc['db_fetch_row']($request))
		$values[(int) $row[0]] = (int) $row[1];
	$smcFunc['db_free_result']($request);

	return $values;
}

/**
 * Store distinct items so later live events don't count them twice. Returns counts per member.
 *
 * @param string $key
 * @param array $pairs list of array(id_member, item_key)
 * @return array id_member => count of distinct items now stored
 */
function bsa_backfill_distinct($key, array $pairs, array $members)
{
	global $smcFunc;

	foreach (array_chunk($pairs, 500) as $chunk)
	{
		$rows = array();
		foreach ($chunk as $p)
			$rows[] = array((int) $p[0], $key, substr((string) $p[1], 0, 64), time());

		$smcFunc['db_insert']('ignore',
			'{db_prefix}bsa_distinct',
			array('id_member' => 'int', 'trigger_key' => 'string-64', 'item_key' => 'string-64', 'created' => 'int'),
			$rows,
			array('id_member', 'trigger_key', 'item_key')
		);
	}

	return bsa_backfill_query('
		SELECT id_member, COUNT(*)
		FROM {db_prefix}bsa_distinct
		WHERE trigger_key = {string:key}
			AND id_member IN ({array_int:members})
		GROUP BY id_member',
		array(
			'key' => $key,
			'members' => $members,
		)
	);
}

/** core.posts: SMF's own post count (already excludes boards that don't count posts). */
function bsa_backfill_posts(array $members)
{
	return bsa_backfill_query('
		SELECT id_member, posts
		FROM {db_prefix}members
		WHERE id_member IN ({array_int:members})',
		array('members' => $members)
	);
}

/** core.topics */
function bsa_backfill_topics(array $members)
{
	return bsa_backfill_query('
		SELECT t.id_member_started, COUNT(*)
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board AND b.count_posts = {int:counts})
		WHERE t.id_member_started IN ({array_int:members})
			AND t.approved = {int:yes}
		GROUP BY t.id_member_started',
		array(
			'members' => $members,
			'counts' => 0,
			'yes' => 1,
		)
	);
}

/** core.topic_replies_max */
function bsa_backfill_topic_replies(array $members)
{
	return bsa_backfill_query('
		SELECT id_member_started, MAX(num_replies)
		FROM {db_prefix}topics
		WHERE id_member_started IN ({array_int:members})
			AND approved = {int:yes}
		GROUP BY id_member_started',
		array(
			'members' => $members,
			'yes' => 1,
		)
	);
}

/** core.topic_views_max */
function bsa_backfill_topic_views(array $members)
{
	return bsa_backfill_query('
		SELECT id_member_started, MAX(num_views)
		FROM {db_prefix}topics
		WHERE id_member_started IN ({array_int:members})
			AND approved = {int:yes}
		GROUP BY id_member_started',
		array(
			'members' => $members,
			'yes' => 1,
		)
	);
}

/** core.likes_received: distinct likers per post, own likes excluded. */
function bsa_backfill_likes_received(array $members)
{
	return bsa_backfill_query('
		SELECT m.id_member, COUNT(*)
		FROM {db_prefix}user_likes AS l
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = l.content_id)
		WHERE l.content_type = {string:msg}
			AND m.id_member IN ({array_int:members})
			AND l.id_member != m.id_member
		GROUP BY m.id_member',
		array(
			'members' => $members,
			'msg' => 'msg',
		)
	);
}

/** core.likes_given (distinct: one per message) */
function bsa_backfill_likes_given(array $members)
{
	global $smcFunc;

	$pairs = array();
	$request = $smcFunc['db_query']('', '
		SELECT l.id_member, l.content_id
		FROM {db_prefix}user_likes AS l
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = l.content_id)
		WHERE l.content_type = {string:msg}
			AND l.id_member IN ({array_int:members})
			AND m.id_member != l.id_member',
		array(
			'members' => $members,
			'msg' => 'msg',
		)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$pairs[] = array((int) $row[0], 'msg:' . (int) $row[1]);
	$smcFunc['db_free_result']($request);

	return bsa_backfill_distinct('core.likes_given', $pairs, $members);
}

/** core.years */
function bsa_backfill_years(array $members)
{
	$values = array();
	foreach (bsa_backfill_query('
		SELECT id_member, date_registered
		FROM {db_prefix}members
		WHERE id_member IN ({array_int:members})',
		array('members' => $members)
	) as $id => $registered)
		$values[$id] = (int) floor((time() - $registered) / (365.25 * 86400));

	return $values;
}

/** core.founding */
function bsa_backfill_founding(array $members)
{
	global $smcFunc, $modSettings;

	$limit = isset($modSettings['bsa_founding_count']) ? (int) $modSettings['bsa_founding_count'] : 100;
	if ($limit < 1)
		return array();

	$first = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}members
		ORDER BY id_member
		LIMIT {int:limit}',
		array('limit' => $limit)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$first[(int) $row[0]] = true;
	$smcFunc['db_free_result']($request);

	$values = array();
	foreach ($members as $id)
		if (isset($first[$id]))
			$values[$id] = 1;

	return $values;
}

/** core.profile_complete */
function bsa_backfill_profile(array $members)
{
	global $smcFunc;

	$values = array();
	$request = $smcFunc['db_query']('', '
		SELECT mem.id_member, mem.avatar, mem.signature, mem.personal_text, COALESCE(a.id_attach, 0) AS id_attach
		FROM {db_prefix}members AS mem
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = mem.id_member AND a.attachment_type != {int:not_avatar})
		WHERE mem.id_member IN ({array_int:members})',
		array(
			'members' => $members,
			'not_avatar' => 0,
		)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		if ((trim($row['avatar']) !== '' || !empty($row['id_attach'])) && trim($row['signature']) !== '' && trim($row['personal_text']) !== '')
			$values[(int) $row['id_member']] = 1;
	$smcFunc['db_free_result']($request);

	return $values;
}

/** core.polls_created */
function bsa_backfill_polls_created(array $members)
{
	return bsa_backfill_query('
		SELECT id_member, COUNT(*)
		FROM {db_prefix}polls
		WHERE id_member IN ({array_int:members})
		GROUP BY id_member',
		array('members' => $members)
	);
}

/** core.poll_votes (distinct: one per poll) */
function bsa_backfill_poll_votes(array $members)
{
	global $smcFunc;

	$pairs = array();
	$request = $smcFunc['db_query']('', '
		SELECT DISTINCT id_member, id_poll
		FROM {db_prefix}log_polls
		WHERE id_member IN ({array_int:members})',
		array('members' => $members)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$pairs[] = array((int) $row[0], (int) $row[1]);
	$smcFunc['db_free_result']($request);

	return bsa_backfill_distinct('core.poll_votes', $pairs, $members);
}

/** core.boards_posted (distinct: one per board, counting boards only) */
function bsa_backfill_boards(array $members)
{
	global $smcFunc;

	$pairs = array();
	$request = $smcFunc['db_query']('', '
		SELECT DISTINCT m.id_member, m.id_board
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND b.count_posts = {int:counts})
		WHERE m.id_member IN ({array_int:members})
			AND m.approved = {int:yes}',
		array(
			'members' => $members,
			'counts' => 0,
			'yes' => 1,
		)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$pairs[] = array((int) $row[0], (int) $row[1]);
	$smcFunc['db_free_result']($request);

	return bsa_backfill_distinct('core.boards_posted', $pairs, $members);
}

/** core.welcomes (distinct: one per member whose first topic you replied to) */
function bsa_backfill_welcomes(array $members)
{
	global $smcFunc;

	$pairs = array();
	$request = $smcFunc['db_query']('', '
		SELECT DISTINCT m.id_member, t.id_member_started
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN (
				SELECT id_member_started, MIN(id_topic) AS first_topic
				FROM {db_prefix}topics
				WHERE id_member_started > {int:zero}
				GROUP BY id_member_started
			) AS f ON (f.first_topic = t.id_topic)
		WHERE m.id_member IN ({array_int:members})
			AND m.id_member != t.id_member_started
			AND m.approved = {int:yes}',
		array(
			'members' => $members,
			'zero' => 0,
			'yes' => 1,
		)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$pairs[] = array((int) $row[0], (int) $row[1]);
	$smcFunc['db_free_result']($request);

	return bsa_backfill_distinct('core.welcomes', $pairs, $members);
}

/** core.staff: current membership of the staff groups. */
function bsa_backfill_staff(array $members)
{
	global $smcFunc;

	$staff = BSA::staffGroups();
	$values = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_member, id_group, additional_groups
		FROM {db_prefix}members
		WHERE id_member IN ({array_int:members})',
		array('members' => $members)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$groups = array((int) $row['id_group']);
		if ($row['additional_groups'] !== '')
			$groups = array_merge($groups, array_map('intval', explode(',', $row['additional_groups'])));
		$values[(int) $row['id_member']] = count(array_intersect($staff, $groups)) > 0 ? 1 : 0;
	}
	$smcFunc['db_free_result']($request);

	return $values;
}
