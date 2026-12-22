<?php
/**
 * Blogs Pro - database installer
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
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

// In a function, so that none of these names can clash with SMF's own.
(function ()
{
global $smcFunc, $modSettings, $db_prefix;

db_extend('packages');

// Permissions are only given out once. An upgrade mustn't bring back one that was taken away.
$is_new = !in_array(strtolower(preg_replace('~^.*\.~', '', $db_prefix) . 'bsblogs_blogs'), array_map('strtolower', $smcFunc['db_list_tables']()), true);

// Blogs.
$smcFunc['db_create_table']('{db_prefix}bsblogs_blogs',
	array(
		array('name' => 'id_blog', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'title', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'description', 'type' => 'text'),
		array('name' => 'status', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 1),
		array('name' => 'is_featured', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
		array('name' => 'allow_comments', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 1),
		array('name' => 'created', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'last_entry_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'num_entries', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'num_comments', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'num_followers', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_blog')),
		array('type' => 'index', 'columns' => array('id_member')),
		array('type' => 'index', 'columns' => array('status', 'last_entry_time')),
	),
	array(),
	'ignore'
);

// Per-blog categories.
$smcFunc['db_create_table']('{db_prefix}bsblogs_categories',
	array(
		array('name' => 'id_cat', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'id_blog', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'name', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'cat_order', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_cat')),
		array('type' => 'index', 'columns' => array('id_blog')),
	),
	array(),
	'ignore'
);

// Entries.
$smcFunc['db_create_table']('{db_prefix}bsblogs_entries',
	array(
		array('name' => 'id_entry', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'id_blog', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_cat', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'subject', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'body', 'type' => 'mediumtext'),
		array('name' => 'excerpt', 'type' => 'text'),
		array('name' => 'num_words', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'cover_url', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'status', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
		array('name' => 'is_pinned', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
		array('name' => 'allow_comments', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 1),
		array('name' => 'posted_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'modified_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'num_views', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'num_comments', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'notified', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_entry')),
		array('type' => 'index', 'columns' => array('id_blog', 'status', 'posted_time')),
		array('type' => 'index', 'columns' => array('id_member')),
		array('type' => 'index', 'columns' => array('status', 'notified')),
		array('type' => 'index', 'name' => 'bsb_latest', 'columns' => array('status', 'posted_time')),
	),
	array(),
	'ignore'
);

// Comments.
$smcFunc['db_create_table']('{db_prefix}bsblogs_comments',
	array(
		array('name' => 'id_comment', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'id_entry', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'poster_name', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'body', 'type' => 'mediumtext'),
		array('name' => 'posted_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'modified_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'approved', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 1),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_comment')),
		array('type' => 'index', 'columns' => array('id_entry', 'approved')),
		array('type' => 'index', 'columns' => array('id_member')),
	),
	array(),
	'ignore'
);

// Follows.
$smcFunc['db_create_table']('{db_prefix}bsblogs_follows',
	array(
		array('name' => 'id_blog', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'follow_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_blog', 'id_member')),
		array('type' => 'index', 'columns' => array('id_member')),
	),
	array(),
	'ignore'
);

// Members who can write in a blog as well as its owner.
$smcFunc['db_create_table']('{db_prefix}bsblogs_authors',
	array(
		array('name' => 'id_blog', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_blog', 'id_member')),
		array('type' => 'index', 'columns' => array('id_member')),
	),
	array(),
	'ignore'
);

// Tags.
$smcFunc['db_create_table']('{db_prefix}bsblogs_tags',
	array(
		array('name' => 'id_entry', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'tag', 'type' => 'varchar', 'size' => 100, 'default' => ''),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_entry', 'tag')),
		array('type' => 'index', 'columns' => array('tag')),
	),
	array(),
	'ignore'
);

// Bring tables from before 1.2.0 up to date. Excerpts are filled in the first time an entry is listed.
if (!$is_new)
{
	$columns = $smcFunc['db_list_columns']('{db_prefix}bsblogs_entries', false);
	if (!in_array('excerpt', $columns))
		$smcFunc['db_add_column']('{db_prefix}bsblogs_entries', array('name' => 'excerpt', 'type' => 'text'), array(), 'ignore');
	if (!in_array('num_words', $columns))
		$smcFunc['db_add_column']('{db_prefix}bsblogs_entries', array('name' => 'num_words', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0), array(), 'ignore');
	$smcFunc['db_change_column']('{db_prefix}bsblogs_entries', 'body', array('name' => 'body', 'type' => 'mediumtext'));
	$smcFunc['db_change_column']('{db_prefix}bsblogs_comments', 'body', array('name' => 'body', 'type' => 'mediumtext'));
	$smcFunc['db_change_column']('{db_prefix}bsblogs_categories', 'name', array('name' => 'name', 'type' => 'varchar', 'size' => 255, 'default' => ''));
	$smcFunc['db_add_index']('{db_prefix}bsblogs_entries', array('type' => 'index', 'name' => 'bsb_latest', 'columns' => array('status', 'posted_time')), array(), 'ignore');
}

// Default settings (only those not already set, so upgrades keep admin choices).
$defaults = array(
	'bsblogs_enabled' => 1,
	'bsblogs_entries_per_page' => 12,
	'bsblogs_comments_per_page' => 20,
	'bsblogs_excerpt_length' => 280,
	'bsblogs_allow_cover' => 1,
	'bsblogs_related' => 1,
	'bsblogs_approve_blogs' => 0,
	'bsblogs_comments_enabled' => 1,
	'bsblogs_comment_approval' => 0,
	'bsblogs_comment_approval_posts' => 10,
	'bsblogs_comment_max_length' => 5000,
	'bsblogs_infocenter' => 1,
	'bsblogs_infocenter_count' => 5,
	'bsblogs_rss' => 1,
	'bsblogs_likes' => 1,
	'bsblogs_next_due' => 0,
);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if (!empty($new))
	updateSettings($new);

// Sensible default permissions: guests can read, regular members can read, blog and comment.
$perms = array(
	array(-1, 'bsblog_view', 1),
	array(0, 'bsblog_view', 1),
	array(0, 'bsblog_create', 1),
	array(0, 'bsblog_comment', 1),
);
if ($is_new)
	$smcFunc['db_insert']('ignore',
	'{db_prefix}permissions',
	array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
	$perms,
	array('id_group', 'permission')
);

// Default alert preferences (on-site alerts on, no email).
$smcFunc['db_insert']('ignore',
	'{db_prefix}user_alerts_prefs',
	array('id_member' => 'int', 'alert_pref' => 'string', 'alert_value' => 'int'),
	array(
		array(0, 'bsblog_comment', 1),
		array(0, 'bsblog_entry', 1),
		array(0, 'bsblog_mention', 1),
		array(0, 'bsblog_approved', 1),
	),
	array('id_member', 'alert_pref')
);

})();

if (SMF == 'SSI')
	echo 'Blogs Pro database changes complete.';
