<?php
/** BoredSkull Automation Rules 1.2.0 installer / upgrader. ISC licence. */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');

function BSAR_install_col($name, $type, $size = null, $default = null, $auto = false)
{
	$c = array('name' => $name, 'type' => $type, 'not_null' => true);
	if ($size !== null)
		$c['size'] = $size;
	if (in_array($type, array('int', 'bigint', 'tinyint'), true))
		$c['unsigned'] = true;
	if ($default !== null)
		$c['default'] = $default;
	if ($auto)
		$c['auto'] = true;
	return $c;
}
function BSAR_install_table($name, $cols, $indexes)
{
	global $smcFunc;
	$smcFunc['db_create_table']('{db_prefix}' . $name, $cols, $indexes, array('engine' => 'InnoDB'), 'ignore');
}
function BSAR_install_idx($type, $cols, $name = '')
{
	return array('type' => $type, 'columns' => $cols, 'name' => $name);
}
$c = 'BSAR_install_col';
$i = 'BSAR_install_idx';

// Columns added after 1.0.0; text columns are backfilled with '' (no SQL default allowed).
$rule_extra = array(
	$c('activated_at', 'int', 10, 0), $c('topic_floor', 'int', 10, 0), $c('pm_subject', 'varchar', 100, 'Community notification'), $c('sender_id', 'int', 10, 0),
	$c('rule_name', 'varchar', 80, ''), $c('rule_desc', 'varchar', 255, ''), $c('params', 'text'), $c('conditions', 'text'), $c('actions', 'text'),
	$c('action_delay', 'int', 10, 0), $c('next_run', 'int', 10, 0),
);
$queue_extra = array($c('available_at', 'int', 10, 0));
$scan_extra = array($c('cursor_extra', 'int', 10, 0));

BSAR_install_table('bsar_rules', array_merge(array($c('id_rule', 'int', 10, null, true), $c('trigger_type', 'varchar', 32), $c('action_type', 'varchar', 32), $c('board_id', 'int', 10, 0), $c('target_id', 'int', 10, 0), $c('threshold', 'int', 10, 0), $c('delay_hours', 'int', 10, 24), $c('action_text', 'text'), $c('enabled', 'tinyint', 3, 0)), $rule_extra), array($i('primary', array('id_rule')), $i('index', array('trigger_type', 'enabled'), 'trigger_idx')));
BSAR_install_table('bsar_queue', array_merge(array($c('id_queue', 'bigint', 20, null, true), $c('id_rule', 'int', 10), $c('event_key', 'varchar', 120), $c('payload', 'text'), $c('status', 'varchar', 16), $c('created_at', 'int', 10), $c('started_at', 'int', 10, 0)), $queue_extra), array($i('primary', array('id_queue')), $i('unique', array('id_rule', 'event_key'), 'event_once'), $i('index', array('status', 'id_queue'), 'pending_idx')));
BSAR_install_table('bsar_scan', array_merge(array($c('id_rule', 'int', 10), $c('cursor_topic', 'int', 10, 0)), $scan_extra), array($i('primary', array('id_rule'))));
BSAR_install_table('bsar_log', array($c('id_log', 'bigint', 20, null, true), $c('id_rule', 'int', 10), $c('event_key', 'varchar', 120), $c('status', 'varchar', 20), $c('note', 'varchar', 255), $c('logged_at', 'int', 10)), array($i('primary', array('id_log')), $i('index', array('id_rule', 'logged_at'), 'rule_log')));

foreach (array('bsar_rules' => $rule_extra, 'bsar_queue' => $queue_extra, 'bsar_scan' => $scan_extra) as $table => $cols)
{
	$existing = $smcFunc['db_list_columns']('{db_prefix}' . $table, false);
	foreach ($cols as $col)
	{
		if (!in_array($col['name'], $existing, true))
		{
			$nullable = $col;
			$nullable['not_null'] = false;
			unset($nullable['default']);
			if ($col['type'] !== 'text' && isset($col['default']))
				$nullable['default'] = $col['default'];
			$smcFunc['db_add_column']('{db_prefix}' . $table, $nullable, array(), 'ignore');
		}
		// PostgreSQL adds the column before setting its default, so backfill first.
		$value = isset($col['default']) ? $col['default'] : '';
		$placeholder = in_array($col['type'], array('varchar', 'text'), true) ? '{string:value}' : '{int:value}';
		$smcFunc['db_query']('', 'UPDATE {db_prefix}' . $table . ' SET ' . $col['name'] . ' = ' . $placeholder . ' WHERE ' . $col['name'] . ' IS NULL', array('value' => $value));
	}
}

if (empty($modSettings['bsar_schema_102']))
{
	// 1.0.1 upgrades: existing rules require explicit administrator review, particularly historical scan jobs.
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_rules SET enabled = {int:no}', array('no' => 0));
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_queue SET status = {string:skipped} WHERE status = {string:pending} AND id_rule IN (SELECT id_rule FROM {db_prefix}bsar_rules WHERE trigger_type IN ({array_string:triggers}))', array('skipped' => 'skipped', 'pending' => 'pending', 'triggers' => array('stalled_topic', 'topic_locked')));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsar_scan', array());
	updateSettings(array('bsar_schema_102' => 1));
}

if (empty($modSettings['bsar_schema_110']))
{
	// 1.0.x rules: convert the single board / minimum posts / action columns to the 1.1 JSON format.
	// Behaviour is identical, so enabled rules stay enabled.
	$r = $smcFunc['db_query']('', 'SELECT id_rule, action_type, board_id, target_id, threshold, action_text, pm_subject, sender_id, rule_name, actions FROM {db_prefix}bsar_rules', array());
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$rows[] = $row;
	$smcFunc['db_free_result']($r);
	foreach ($rows as $row)
	{
		if ((string) $row['actions'] !== '')
			continue;
		$cond = array('match' => 'all', 'boards' => (int) $row['board_id'] ? array((int) $row['board_id']) : array(), 'exclude_boards' => array(), 'groups_any' => array(), 'groups_none' => array(), 'min_posts' => (int) $row['threshold'], 'max_posts' => 0, 'min_age' => 0, 'max_age' => 0, 'keywords' => '', 'regex' => '');
		if ($row['action_type'] === 'add_group')
			$actions = array(array('type' => 'add_group', 'group' => (int) $row['target_id']));
		else
			$actions = array(array('type' => 'send_pm', 'sender' => (int) $row['sender_id'], 'subject' => (string) $row['pm_subject'], 'body' => (string) $row['action_text']));
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsar_rules
			SET conditions = {string:cond}, actions = {string:actions}, params = {string:params}, rule_name = {string:name}
			WHERE id_rule = {int:id}',
			array('cond' => $smcFunc['json_encode']($cond), 'actions' => $smcFunc['json_encode']($actions), 'params' => '{}', 'name' => (string) $row['rule_name'] !== '' ? $row['rule_name'] : 'Rule #' . (int) $row['id_rule'], 'id' => (int) $row['id_rule'])
		);
	}
	updateSettings(array('bsar_schema_110' => 1));
}

// 1.2.0: an index for counting a rule's runs today, and scans that go by the last post instead of the topic.
if (empty($modSettings['bsar_schema_120']))
{
	$smcFunc['db_add_index']('{db_prefix}bsar_queue', array('name' => 'rule_state', 'type' => 'index', 'columns' => array('id_rule', 'status', 'started_at')), array(), 'ignore');
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsar_scan WHERE id_rule IN (SELECT id_rule FROM {db_prefix}bsar_rules WHERE trigger_type IN ({array_string:triggers}))', array('triggers' => array('stalled_topic', 'topic_locked')));
	updateSettings(array('bsar_schema_120' => 1));
}

// The triggers in use, so that ordinary posts don't have to look. SMF doesn't store a new setting that is empty.
$r = $smcFunc['db_query']('', 'SELECT DISTINCT trigger_type FROM {db_prefix}bsar_rules WHERE enabled = {int:one}', array('one' => 1));
$live = array();
while ($row = $smcFunc['db_fetch_assoc']($r))
	$live[] = $row['trigger_type'];
$smcFunc['db_free_result']($r);
updateSettings(array('bsar_live' => $live ? implode(',', $live) : '-'));

// PostgreSQL: fresh SMF 2.1 installs start scheduled_tasks_seq on an ID that is already taken, so move it past the highest ID first.
global $db_type, $db_prefix;
if ($db_type === 'postgresql')
	$smcFunc['db_query']('', 'SELECT setval({string:seq}, (SELECT COALESCE(MAX(id_task), 1) FROM {db_prefix}scheduled_tasks))', array('seq' => $db_prefix . 'scheduled_tasks_seq'));

$r = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'bsar_run'));
$exists = $smcFunc['db_num_rows']($r);
$smcFunc['db_free_result']($r);
if (!$exists)
	$smcFunc['db_insert']('', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
		array(time() + 600, 0, 10, 'm', 0, 'bsar_run', '$sourcedir/BSAutomationRules.php|BSAR_scheduled'),
		array('id_task')
	);
