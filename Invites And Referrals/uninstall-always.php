<?php
/**
 * Invites and Referrals - runs on every uninstall. Removes this mod's alerts, which can't be shown without it.
 *
 * @package Invites and Referrals
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

$members = array();
$request = $smcFunc['db_query']('', '
	SELECT id_member, COUNT(*) AS unread
	FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}
		AND is_read = 0
	GROUP BY id_member',
	array('type' => 'invites')
);
while ($row = $smcFunc['db_fetch_assoc']($request))
	$members[(int) $row['unread']][] = (int) $row['id_member'];
$smcFunc['db_free_result']($request);

foreach ($members as $unread => $ids)
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}members
		SET alerts = CASE WHEN alerts > {int:unread} THEN alerts - {int:unread} ELSE 0 END
		WHERE id_member IN ({array_int:ids})',
		array('unread' => $unread, 'ids' => $ids)
	);
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type = {string:type}', array('type' => 'invites'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'bsiv_daily'));
