<?php
/**
 * Achievements and Badges - uninstall.
 *
 * Runs on every uninstall, whether or not the admin keeps the data. It removes only what
 * would go wrong without the mod's files. Badges, awards and settings are kept unless
 * "Remove all data" is ticked (see uninstall_db.php), and a reinstall picks them up again.
 *
 * @package Achievements and Badges
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

// SMF would keep trying to run these, and log an error every hour.
$tasks = array();
$request = $smcFunc['db_query']('', '
	SELECT id_task
	FROM {db_prefix}scheduled_tasks
	WHERE task IN ({array_string:tasks})',
	array('tasks' => array('bsa_daily', 'bsa_hourly'))
);
while ($row = $smcFunc['db_fetch_row']($request))
	$tasks[] = (int) $row[0];
$smcFunc['db_free_result']($request);
if (!empty($tasks))
	foreach (array('scheduled_tasks', 'log_scheduled_tasks') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_task IN ({array_int:tasks})',
			array('tasks' => $tasks)
		);

// Badge alerts have no text without the language file. Members' unread counts go down with them.
$unread = array();
$request = $smcFunc['db_query']('', '
	SELECT id_member, COUNT(*)
	FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}
		AND is_read = {int:unread}
	GROUP BY id_member',
	array('type' => 'bsa', 'unread' => 0)
);
while ($row = $smcFunc['db_fetch_row']($request))
	$unread[(int) $row[1]][] = (int) $row[0];
$smcFunc['db_free_result']($request);
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}',
	array('type' => 'bsa')
);
foreach ($unread as $count => $members)
	foreach (array_chunk($members, 500) as $chunk)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}members
			SET alerts = CASE WHEN alerts > {int:count} THEN alerts - {int:count} ELSE 0 END
			WHERE id_member IN ({array_int:members})',
			array('count' => $count, 'members' => $chunk)
		);

if (function_exists('clean_cache'))
	clean_cache();
