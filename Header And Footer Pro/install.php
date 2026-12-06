<?php
/**
 * Header And Footer Pro - install
 *
 * @package HeaderFooterPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

$smcFunc['db_create_table']('{db_prefix}hfpro_blocks',
	array(
		array('name' => 'id_block', 'type' => 'int', 'unsigned' => true, 'auto' => true),
		array('name' => 'title', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'content', 'type' => 'mediumtext'),
		array('name' => 'content_type', 'type' => 'varchar', 'size' => 10, 'default' => 'html'),
		array('name' => 'position', 'type' => 'varchar', 'size' => 20, 'default' => 'before_content'),
		array('name' => 'sort_order', 'type' => 'int', 'default' => 0),
		array('name' => 'enabled', 'type' => 'tinyint', 'unsigned' => true, 'default' => 1),
		array('name' => 'box_style', 'type' => 'varchar', 'size' => 20, 'default' => 'none'),
		array('name' => 'css_class', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'dismissible', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
		array('name' => 'device', 'type' => 'varchar', 'size' => 10, 'default' => 'all'),
		array('name' => 'groups_allow', 'type' => 'text'),
		array('name' => 'groups_deny', 'type' => 'text'),
		array('name' => 'pages_include', 'type' => 'text'),
		array('name' => 'pages_exclude', 'type' => 'text'),
		array('name' => 'boards_include', 'type' => 'text'),
		array('name' => 'boards_exclude', 'type' => 'text'),
		array('name' => 'themes', 'type' => 'text'),
		array('name' => 'languages', 'type' => 'text'),
		array('name' => 'start_time', 'type' => 'int', 'unsigned' => true, 'default' => 0),
		array('name' => 'end_time', 'type' => 'int', 'unsigned' => true, 'default' => 0),
		array('name' => 'use_vars', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
		array('name' => 'show_admin', 'type' => 'tinyint', 'unsigned' => true, 'default' => 0),
		array('name' => 'updated', 'type' => 'int', 'unsigned' => true, 'default' => 0),
		array('name' => 'style', 'type' => 'text', 'null' => true),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_block')),
		array('name' => 'idx_enabled', 'type' => 'index', 'columns' => array('enabled', 'sort_order')),
	),
	array(),
	'ignore'
);

// 1.1.0: per-block style options (also runs when upgrading from 1.0.x).
$smcFunc['db_add_column']('{db_prefix}hfpro_blocks',
	array('name' => 'style', 'type' => 'text', 'null' => true),
	array(),
	'ignore'
);

// One disabled example block on a fresh install.
$request = $smcFunc['db_query']('', '
	SELECT COUNT(*)
	FROM {db_prefix}hfpro_blocks',
	array()
);
list ($count) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);

if (empty($count))
{
	$smcFunc['db_insert']('insert',
		'{db_prefix}hfpro_blocks',
		array(
			'title' => 'string-255', 'content' => 'string', 'content_type' => 'string-10', 'position' => 'string-20',
			'sort_order' => 'int', 'enabled' => 'int', 'box_style' => 'string-20', 'css_class' => 'string-255',
			'dismissible' => 'int', 'device' => 'string-10', 'groups_allow' => 'string', 'groups_deny' => 'string',
			'pages_include' => 'string', 'pages_exclude' => 'string', 'boards_include' => 'string', 'boards_exclude' => 'string',
			'themes' => 'string', 'languages' => 'string', 'start_time' => 'int', 'end_time' => 'int',
			'use_vars' => 'int', 'show_admin' => 'int', 'updated' => 'int', 'style' => 'string',
		),
		array(
			'Example: welcome notice for guests',
			'[b]Welcome to {forum_name}![/b] Join our {total_members} members - [url={scripturl}?action=signup]register[/url] to take part in the conversation.',
			'bbc', 'before_content', 10, 0, 'callout', '', 1, 'all', '-1', '',
			'home,board,topic', '', '', '', '', '', 0, 0, 1, 0, time(),
			'{"accent":"#3471ac","icon":"info","anim":"fade"}',
		),
		array('id_block')
	);
}

$defaults = array(
	'hfpro_enabled' => 1,
	'hfpro_cache_ttl' => 300,
	'hfpro_skip_actions' => '',
	'hfpro_forum_width' => 1200,
);
$new = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;
if (!empty($new))
	updateSettings($new);

cache_put_data('hfpro_blocks', null);

if (SMF == 'SSI')
	echo 'Header And Footer Pro database changes are complete.';
