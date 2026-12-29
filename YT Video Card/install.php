<?php
/**
 * Copyright 2026 Bryan "BoredSkull" Deakin
 * SPDX-License-Identifier: ISC
 * Licensed under the ISC License; see license.txt for the full terms.
 */

/**
 * YouTube Video Card - database install script (SMF 2.1)
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	exit;

global $smcFunc, $modSettings;

db_extend('packages');

$columns = array(
	array('name' => 'id_video', 'type' => 'varchar', 'size' => 16, 'default' => '', 'null' => false),
	array('name' => 'fetched', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'is_error', 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'default' => 0, 'null' => false),
	array('name' => 'data', 'type' => 'mediumtext', 'null' => false),
);

$indexes = array(
	array('type' => 'primary', 'columns' => array('id_video')),
	array('type' => 'index', 'columns' => array('fetched')),
);

$smcFunc['db_create_table']('{db_prefix}ytcard_cache', $columns, $indexes, array(), 'ignore');

$smcFunc['db_create_table']('{db_prefix}ytcard_memberprefs', array(
	array('name' => 'id_member', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => false),
	array('name' => 'preferences', 'type' => 'text', 'null' => false),
), array(array('type' => 'primary', 'columns' => array('id_member'))), array(), 'ignore');

// Version 1.2.1 saves videos under a different key, so older rows are no use to it.
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}ytcard_cache',
	array()
);

// Default settings, only where nothing is set yet.
$defaults = array(
	'ytcard_enabled' => 1,
	'ytcard_click_to_play' => 1,
	'ytcard_show_description' => 1,
	'ytcard_show_comments' => 0,
	'ytcard_comments_on_demand' => 1,
	'ytcard_member_customise' => 0,
	'ytcard_show_avatars' => 1,
	'ytcard_comment_count' => 20,
	'ytcard_comment_order' => 'relevance',
	'ytcard_cache_hours' => 24,
	'ytcard_secret' => bin2hex(function_exists('random_bytes') ? random_bytes(16) : md5(uniqid(mt_rand(), true), true)),
);

$updates = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$updates[$key] = $value;

if (!empty($updates))
	updateSettings($updates);

