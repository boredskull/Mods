<?php
// SPDX-License-Identifier: ISC
if (!defined('SMF'))
	exit;
global $smcFunc, $modSettings, $sourcedir;

// Topic paths imported from Pretty URLs. One row per old slug and topic, so a
// topic that had several historic slugs keeps all of them.
db_extend('packages');
$smcFunc['db_create_table']('{db_prefix}bsf_legacy_topics',
	array(
		array('name' => 'slug', 'type' => 'varchar', 'size' => 191, 'not_null' => true, 'default' => ''),
		array('name' => 'id_topic', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'id_board', 'type' => 'smallint', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'hits', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'last_hit', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('slug', 'id_topic')),
		array('name' => 'idx_bsf_topic', 'type' => 'index', 'columns' => array('id_topic')),
	),
	array(),
	'ignore'
);

// Addresses that led nowhere, so an administrator can point them somewhere.
$smcFunc['db_create_table']('{db_prefix}bsf_missing',
	array(
		array('name' => 'path', 'type' => 'varchar', 'size' => 191, 'not_null' => true, 'default' => ''),
		array('name' => 'hits', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'last_hit', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'referer', 'type' => 'varchar', 'size' => 255, 'not_null' => true, 'default' => ''),
	),
	array(array('type' => 'primary', 'columns' => array('path'))),
	array(),
	'ignore'
);

// Options added since 1.0: only set them when they have never been saved.
$defaults = array();
foreach (array('bsf_resolve' => 1, 'bsf_slug_ascii' => 0, 'bsf_slug_length' => 72, 'bsf_legacy_no_stats' => 0,
	'bsf_members' => 0, 'bsf_pages' => 0, 'bsf_force' => 0, 'bsf_feeds' => 1, 'bsf_stopwords' => '',
	'bsf_legacy_profiles' => 0, 'bsf_legacy_numeric' => 0, 'bsf_legacy_actions' => '[]', 'bsf_missing' => 1) as $key => $value)
	if (!isset($modSettings[$key]))
		$defaults[$key] = $value;
if ($defaults)
	updateSettings($defaults);

$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bsf_legacy_topics', array());
list($legacyCount) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);
updateSettings(array('bsf_legacy_count' => (int) $legacyCount));

if (!function_exists('bsfSyncRewrite'))
	require_once(__DIR__ . '/FriendlyURLsRewrite.php');
updateSettings(array('bsf_rule_state' => bsfSyncRewrite()));
