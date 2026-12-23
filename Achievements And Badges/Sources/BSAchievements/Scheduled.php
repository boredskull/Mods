<?php
/**
 * Achievements and Badges - daily scheduled task.
 *
 * Rebuilds rarity and holder counts, checks topic views for Well Read, and
 * prunes short-lived bookkeeping rows. Heavy work lives here, never on page loads.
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
 * Entry point, registered as the "bsa_daily" scheduled task.
 *
 * @return bool
 */
function bsa_scheduled_daily()
{
	if (!BSA::enabled())
		return true;

	// Newly installed BoredSkull mods get their default badges.
	BSA::installProviderBadges();

	bsa_rebuild_rarity();
	bsa_check_topic_views();
	bsa_prune();
	BSA::flush();

	return true;
}

/**
 * Rarity = share of active members (logged in within N months) who hold each badge,
 * stored in basis points (1% = 100) so it works on every database.
 */
function bsa_rebuild_rarity()
{
	global $smcFunc, $modSettings;

	$months = !empty($modSettings['bsa_active_months']) ? (int) $modSettings['bsa_active_months'] : 12;
	$since = time() - $months * 30 * 86400;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}members
		WHERE last_login > {int:since}',
		array('since' => $since)
	);
	list ($active) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	$active = max(1, (int) $active);

	$stats = array();
	$request = $smcFunc['db_query']('', '
		SELECT a.id_badge, COUNT(*) AS holders,
			SUM(CASE WHEN m.last_login > {int:since} THEN 1 ELSE 0 END) AS active_holders
		FROM {db_prefix}bsa_awards AS a
			INNER JOIN {db_prefix}members AS m ON (m.id_member = a.id_member)
		GROUP BY a.id_badge',
		array('since' => $since)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$stats[(int) $row['id_badge']] = array((int) $row['holders'], (int) $row['active_holders']);
	$smcFunc['db_free_result']($request);

	// Reset everything first. Badges nobody holds have no rarity (rather than showing as Legendary).
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsa_badges
		SET holders = {int:zero}, rarity_bp = {int:unknown}',
		array(
			'zero' => 0,
			'unknown' => -1,
		)
	);

	foreach ($stats as $id_badge => $s)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsa_badges
			SET holders = {int:holders}, rarity_bp = {int:bp}
			WHERE id_badge = {int:badge}',
			array(
				'holders' => $s[0],
				'bp' => (int) min(10000, round($s[1] * 10000 / $active)),
				'badge' => $id_badge,
			)
		);

	BSA::clearCache();
}

/**
 * Well Read: a member's most-viewed topic. Only members whose best topic has grown
 * since the last run are touched, at most 2,000 per day.
 */
function bsa_check_topic_views()
{
	global $smcFunc;

	if (!BSA::isWatched('core.topic_views_max'))
		return;

	$request = $smcFunc['db_query']('', '
		SELECT t.id_member_started, MAX(t.num_views) AS best
		FROM {db_prefix}topics AS t
			LEFT JOIN {db_prefix}bsa_counters AS c ON (c.id_member = t.id_member_started AND c.trigger_key = {string:key})
		WHERE t.id_member_started > {int:zero}
		GROUP BY t.id_member_started, c.value
		HAVING MAX(t.num_views) > COALESCE(c.value, 0)
		LIMIT 2000',
		array(
			'key' => 'core.topic_views_max',
			'zero' => 0,
		)
	);
	$updates = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$updates[(int) $row['id_member_started']] = (int) $row['best'];
	$smcFunc['db_free_result']($request);

	foreach ($updates as $id_member => $best)
		BSA::raise('core.topic_views_max', $id_member, 'max', $best);
}

/**
 * Remove bookkeeping rows that are no longer needed.
 */
function bsa_prune()
{
	global $smcFunc;

	bsa_prune_deleted_members();

	// Like pairs only matter for the day they were made.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsa_distinct
		WHERE trigger_key = {string:pairs}
			AND created < {int:cutoff}',
		array(
			'pairs' => 'core.like_pair',
			'cutoff' => time() - 3 * 86400,
		)
	);

	// A year-later reply has a year to get its like.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsa_distinct
		WHERE trigger_key = {string:revive}
			AND created < {int:cutoff}',
		array(
			'revive' => 'core.revive_candidate',
			'cutoff' => time() - 365 * 86400,
		)
	);
}

/**
 * Remove badges and counters left behind by members who no longer exist. Deleting a member
 * normally does this straight away (bsa_delete_members); this catches any removed another way.
 */
function bsa_prune_deleted_members()
{
	global $smcFunc;

	foreach (array('bsa_awards', 'bsa_counters', 'bsa_distinct') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_member NOT IN (SELECT id_member FROM {db_prefix}members)',
			array()
		);
}

/**
 * Entry point, registered as the "bsa_hourly" scheduled task: sync BoredSkull mod
 * badges for members active in the last hour.
 *
 * @return bool
 */
function bsa_scheduled_hourly()
{
	global $smcFunc;

	if (!BSA::enabled() || empty(BSA::providers()))
		return true;

	$members = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}members
		WHERE last_login >= {int:since}
		ORDER BY last_login DESC
		LIMIT 2000',
		array('since' => time() - 3900)
	);
	while ($row = $smcFunc['db_fetch_row']($request))
		$members[] = (int) $row[0];
	$smcFunc['db_free_result']($request);

	foreach (array_chunk($members, 250) as $chunk)
		BSA::syncMembers($chunk);

	BSA::flush();

	return true;
}
