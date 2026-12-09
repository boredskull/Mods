<?php
/**
 * Social Media Links - create and migrate dedicated storage.
 * @license ISC
 */

if (!defined('SMF'))
	die;

global $smcFunc;
db_extend('packages');

$smcFunc['db_create_table'](
	'{db_prefix}sociallinks_members',
	array(
		array('name' => 'id_member', 'type' => 'int', 'unsigned' => true,
			'not_null' => true),
		array('name' => 'social_links', 'type' => 'text', 'not_null' => true),
	),
	array(array('type' => 'primary', 'columns' => array('id_member'))),
	array(),
	'ignore'
);

// Import legacy links before removing the obsolete core column.
// Existing dedicated rows take precedence if migration is retried.
if (in_array('social_links', $smcFunc['db_list_columns']('{db_prefix}members'), true))
{
	$smcFunc['db_query']('', '
		INSERT INTO {db_prefix}sociallinks_members (id_member, social_links)
		SELECT mem.id_member, mem.social_links
		FROM {db_prefix}members AS mem
		LEFT JOIN {db_prefix}sociallinks_members AS sl
			ON (sl.id_member = mem.id_member)
		WHERE mem.social_links IS NOT NULL
			AND mem.social_links != {string:empty}
			AND sl.id_member IS NULL',
		array('empty' => '')
	);

	$smcFunc['db_remove_column']('{db_prefix}members', 'social_links');
}
