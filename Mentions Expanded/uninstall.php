<?php
/**
 * Mentions Expanded - data removal
 *
 * Only runs when "Remove all data" is ticked on uninstall.
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

db_extend('packages');

$smcFunc['db_drop_table']('{db_prefix}mentions_expanded_recipients');
$smcFunc['db_drop_table']('{db_prefix}mentions_expanded_log');

// Setting them to null removes them.
updateSettings(array(
	'mentions_expanded_enabled' => null,
	'mentions_expanded_everyone' => null,
	'mentions_expanded_here' => null,
	'mentions_expanded_here_minutes' => null,
	'mentions_expanded_groups_enabled' => null,
	'mentions_expanded_groups' => null,
	'mentions_expanded_highlight' => null,
	'mentions_expanded_email' => null,
	'mentions_expanded_batch' => null,
));
cache_put_data('modSettings', null, 90);
cache_put_data('mex_groups', null);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}board_permissions
	WHERE permission IN ({array_string:permissions})',
	array(
		'permissions' => array('mention_everyone', 'mention_here', 'mention_groups'),
	)
);
