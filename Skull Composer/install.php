<?php
/**
 * Skull Composer - install: history table and default settings.
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.5
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

$smcFunc['db_create_table']('{db_prefix}skc_history',
	array(
		array('name' => 'id_rev', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'id_msg', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_topic', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_board', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_editor', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'editor_name', 'type' => 'varchar', 'size' => 80, 'default' => ''),
		array('name' => 'rev_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'subject', 'type' => 'varchar', 'size' => 255, 'default' => ''),
		array('name' => 'body', 'type' => 'mediumtext', 'null' => false),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_rev')),
		array('name' => 'idx_msg', 'type' => 'index', 'columns' => array('id_msg', 'rev_time')),
		array('name' => 'idx_time', 'type' => 'index', 'columns' => array('rev_time')),
	),
	array(),
	'ignore'
);

$defaults = array(
	'skc_enabled' => 1,
	'skc_scope_topics' => 1,
	'skc_scope_quickedit' => 1,
	'skc_scope_pm' => 1,
	'skc_scope_tp' => 1,
	'skc_scope_other' => 0,
	'skc_boards_off' => '',
	'skc_allow_classic' => 1,
	'skc_preview' => 'tab',
	'skc_preview_button' => 'buttons',
	'skc_modern_layout' => 1,
	'skc_smiley_row' => 1,
	'skc_sceditor_update' => 1,
	'skc_markdown' => 1,
	'skc_slash' => 1,
	'skc_mentions' => 1,
	'skc_emoji' => 1,
	'skc_paste_upload' => 1,
	'skc_autosave' => 1,
	'skc_autosave_days' => 7,
	'skc_dock' => 1,
	'skc_selquote' => 1,
	'skc_multiquote' => 1,
	'skc_newreplies' => 1,
	'skc_newreplies_interval' => 30,
	'skc_history' => 1,
	'skc_history_view' => 'authors',
	'skc_history_restore' => 1,
	'skc_history_max' => 50,
	'skc_history_days' => 0,
);

$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;

if (!empty($new))
	updateSettings($new);

if (SMF == 'SSI')
	echo 'Skull Composer database changes complete.';
