<?php
/**
 * Mentions Expanded - removes queued tasks
 *
 * Always runs on uninstall.
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}background_tasks
	WHERE task_class = {string:class}',
	array('class' => 'MentionsExpanded_Notify')
);

// Hand our alerts over to SMF, so members who haven't read them yet still can.
$smcFunc['db_query']('', '
	UPDATE {db_prefix}user_alerts
	SET content_action = {literal:mention}
	WHERE content_type = {literal:msg}
		AND content_action = {literal:mex_mention}',
	array()
);
