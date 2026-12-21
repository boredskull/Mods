<?php
/**
 * AI Assistant - database install
 *
 * @package AIAssistant
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc, $modSettings;

db_extend('packages');

$smcFunc['db_create_table']('{db_prefix}ai_assistant_log',
	array(
		array('name' => 'id_log', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'auto' => true),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'log_time', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'task', 'type' => 'varchar', 'size' => 20, 'default' => ''),
		array('name' => 'provider', 'type' => 'varchar', 'size' => 20, 'default' => ''),
		array('name' => 'model', 'type' => 'varchar', 'size' => 100, 'default' => ''),
		array('name' => 'tokens_in', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'tokens_out', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'status', 'type' => 'varchar', 'size' => 10, 'default' => ''),
		array('name' => 'id_topic', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_msg', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'note', 'type' => 'varchar', 'size' => 255, 'default' => ''),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_log')),
		array('name' => 'idx_member_time', 'type' => 'index', 'columns' => array('id_member', 'log_time')),
		array('name' => 'idx_log_time', 'type' => 'index', 'columns' => array('log_time')),
		array('name' => 'idx_status', 'type' => 'index', 'columns' => array('status')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}ai_assistant_summaries',
	array(
		array('name' => 'id_topic', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'id_last_msg', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
		array('name' => 'summary', 'type' => 'text'),
		array('name' => 'provider', 'type' => 'varchar', 'size' => 20, 'default' => ''),
		array('name' => 'model', 'type' => 'varchar', 'size' => 100, 'default' => ''),
		array('name' => 'id_member', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'default' => 0),
		array('name' => 'created', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_topic')),
	),
	array(),
	'ignore'
);

// Add the fingerprint to existing installs without replacing the table.
$smcFunc['db_add_column']('{db_prefix}ai_assistant_summaries', array('name' => 'source_hash', 'type' => 'varchar', 'size' => 64, 'default' => ''), array(), 'ignore');
// Old summaries were generated without a source fingerprint and may contain removed information.
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}ai_assistant_summaries WHERE source_hash = {string:empty_hash} OR source_hash IS NULL', array('empty_hash' => ''));

// Default settings - never overwrite what an admin already chose (reinstall / upgrade).
$defaults = array(
	'aiassist_enabled' => 1,
	'aiassist_default_provider' => 'openai',
	'aiassist_user_choice' => 0,
	'aiassist_hourly_limit' => 20,
	'aiassist_daily_limit' => 500,
	'aiassist_admin_exempt' => 1,
	'aiassist_max_input' => 8000,
	'aiassist_max_tokens' => 2000,
	'aiassist_temperature' => '0.4',
	'aiassist_timeout' => 45,
	'aiassist_context_posts' => 15,
	'aiassist_summary_posts' => 40,
	'aiassist_context_chars' => 12000,
	'aiassist_summary_min_posts' => 5,
	'aiassist_summary_language' => 'English',
	'aiassist_enable_pm' => 0,
	'aiassist_show_privacy' => 1,
	'aiassist_log_days' => 90,
	'aiassist_autoscreen' => 0,
	'aiassist_autoscreen_limit' => 100,
	'aiassist_autoscreen_timeout' => 8,
	'aiassist_autoscreen_posts' => 10,
	'aiassist_autoscreen_level' => 'violation',
	'aiassist_autoscreen_confidence' => 70,
	'aiassist_custom_base' => 'http://localhost:11434/v1',
);

foreach (array('proofread', 'improve', 'shorten', 'expand', 'tone', 'translate', 'title', 'reply', 'custom', 'summary', 'review') as $task)
	$defaults['aiassist_task_' . $task] = 1;

$fresh = !isset($modSettings['aiassist_enabled']);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;

if (!empty($new))
	updateSettings($new);

// Starter permissions: regular members write + summaries, global moderators also review.
// Nothing is sent anywhere until an admin adds an API key.
if ($fresh)
	$smcFunc['db_insert']('ignore',
	'{db_prefix}permissions',
	array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
	array(
		array(0, 'aiassist_use', 1),
		array(0, 'aiassist_summarize', 1),
		array(2, 'aiassist_use', 1),
		array(2, 'aiassist_summarize', 1),
		array(2, 'aiassist_review', 1),
	),
	array('id_group', 'permission')
);

if (SMF == 'SSI')
	echo 'AI Assistant database changes are complete.';
