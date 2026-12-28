<?php
/**
 * Board Rules - removes the mod's alerts
 *
 * Always runs on uninstall, whether or not "Remove all data" is ticked.
 * Nothing is left to give these alerts their text, so members would see blank
 * ones.
 *
 * @package BoardRules
 * @author BoredSkull <https://boredskull.net>
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc;

// Members with unread alerts from this mod need their counters corrected.
$unread = array();
$request = $smcFunc['db_query']('', '
	SELECT DISTINCT id_member
	FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}
		AND is_read = {int:unread}',
	array('type' => 'boardrules', 'unread' => 0)
);
while ($row = $smcFunc['db_fetch_assoc']($request))
	$unread[(int) $row['id_member']] = 0;
$smcFunc['db_free_result']($request);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}',
	array('type' => 'boardrules')
);

// How many unread alerts do they have left?
foreach (array_chunk(array_keys($unread), 500) as $chunk)
{
	$request = $smcFunc['db_query']('', '
		SELECT id_member, COUNT(*) AS num_unread
		FROM {db_prefix}user_alerts
		WHERE is_read = {int:unread}
			AND id_member IN ({array_int:members})
		GROUP BY id_member',
		array('unread' => 0, 'members' => $chunk)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$unread[(int) $row['id_member']] = (int) $row['num_unread'];
	$smcFunc['db_free_result']($request);
}

// Everyone with the same number left can be updated together.
$counts = array();
foreach ($unread as $id_member => $num_unread)
	$counts[$num_unread][] = $id_member;

foreach ($counts as $num_unread => $members)
	foreach (array_chunk($members, 500) as $chunk)
		updateMemberData($chunk, array('alerts' => $num_unread));

if (SMF == 'SSI')
	echo 'Board Rules alerts removed.';
