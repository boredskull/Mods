<?php
/**
 * Blogs Pro - optional data removal (runs only when "remove all data" is ticked)
 *
 * @package BoredSkull:Blogs
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

db_extend('packages');

foreach (array('bsblogs_blogs', 'bsblogs_categories', 'bsblogs_entries', 'bsblogs_comments', 'bsblogs_follows', 'bsblogs_authors', 'bsblogs_tags') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable LIKE {string:prefix}',
	array('prefix' => 'bsblogs\_%')
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission IN ({array_string:perms})',
	array('perms' => array('bsblog_view', 'bsblog_create', 'bsblog_comment', 'bsblog_moderate'))
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts_prefs
	WHERE alert_pref IN ({array_string:prefs})',
	array('prefs' => array('bsblog_comment', 'bsblog_entry', 'bsblog_mention', 'bsblog_approved'))
);

// Remove Blogs alerts and likes, then recount the unread alert counter of everyone affected.
$members = array();
$request = $smcFunc['db_query']('', '
	SELECT DISTINCT id_member
	FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}
		AND is_read = 0',
	array('type' => 'bsblog')
);
while ($row = $smcFunc['db_fetch_assoc']($request))
	$members[] = (int) $row['id_member'];
$smcFunc['db_free_result']($request);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}',
	array('type' => 'bsblog')
);
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_likes
	WHERE content_type = {string:type}',
	array('type' => 'bsblog')
);

foreach ($members as $id_member)
{
	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}user_alerts
		WHERE id_member = {int:member}
			AND is_read = 0',
		array('member' => $id_member)
	);
	list ($count) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	updateMemberData($id_member, array('alerts' => (int) $count));
}

updateSettings(array('settings_updated' => time()));
