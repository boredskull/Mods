<?php
/**
 * Reply by Email 1.2.0 - install and upgrade (from 1.0.0 on). Safe to run repeatedly.
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');
global $smcFunc, $modSettings, $db_type;
$upgrade = !empty($modSettings['bsrbe_schema_102']);
db_extend('packages');

$col = function ($name, $type, $size = null, $default = null, $auto = false) {
	$c = array('name' => $name, 'type' => $type, 'null' => false);
	if ($size !== null)
		$c['size'] = $size;
	if ($default !== null)
		$c['default'] = $default;
	if (in_array($type, array('int', 'bigint', 'tinyint'), true))
		$c['unsigned'] = true;
	if ($auto)
		$c['auto'] = true;
	return $c;
};
$idx = function ($type, $columns, $name = null) {
	$i = array('type' => $type, 'columns' => $columns);
	if ($name !== null)
		$i['name'] = $name;
	return $i;
};

$tables = array(
	'bsrbe_routes' => array(
		array(
			$col('id_route', 'int', 10, null, true), $col('id_member', 'int', 10), $col('id_topic', 'int', 10),
			$col('sender_email', 'varchar', 254), $col('token_hash', 'char', 64), $col('expires_at', 'int', 10),
			$col('active', 'tinyint', 1, 1), $col('created_at', 'int', 10),
			$col('origin', 'varchar', 8, 'manual'), $col('uses', 'int', 10, 0), $col('last_used', 'int', 10, 0), $col('told_at', 'int', 10, 0),
		),
		array($idx('primary', array('id_route')), $idx('unique', array('token_hash'), 'unique_hash'), $idx('index', array('id_member', 'id_topic'), 'member_topic')),
	),
	'bsrbe_submissions' => array(
		array(
			$col('id_submission', 'bigint', 20, null, true), $col('id_route', 'int', 10), $col('delivery_hash', 'char', 64),
			$col('subject', 'varchar', 255), $col('body', 'mediumtext'), $col('status', 'varchar', 16), $col('created_at', 'int', 10),
			$col('id_message', 'int', 10, 0), $col('claimed_at', 'int', 10, 0),
			$col('auth', 'varchar', 64, ''), $col('note', 'varchar', 255, ''), $col('reviewed_by', 'int', 10, 0), $col('reviewed_at', 'int', 10, 0),
			$col('webhook_token', 'char', 64, ''), $col('attachments', 'int', 10, 0),
		),
		array($idx('primary', array('id_submission')), $idx('unique', array('delivery_hash'), 'delivery_once'), $idx('index', array('status', 'created_at'), 'status_idx'), $idx('index', array('id_route', 'created_at'), 'route_time'), $idx('index', array('id_message'), 'message_idx'), $idx('index', array('webhook_token'), 'webhook_token')),
	),
	'bsrbe_audit' => array(
		array($col('id_audit', 'bigint', 20, null, true), $col('event', 'varchar', 32), $col('details', 'varchar', 255), $col('id_submission', 'bigint', 20), $col('id_actor', 'int', 10), $col('created_at', 'int', 10)),
		array($idx('primary', array('id_audit'))),
	),
);
foreach ($tables as $name => $schema)
	$smcFunc['db_create_table']('{db_prefix}' . $name, $schema[0], $schema[1], array('engine' => 'InnoDB'), 'ignore');

// 1.0.0 -> 1.0.1: claimed_at
$table = '{db_prefix}bsrbe_submissions';
if (!in_array('claimed_at', $smcFunc['db_list_columns']($table, false), true))
{
	$smcFunc['db_add_column']($table, array('name' => 'claimed_at', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'null' => true, 'default' => 0), array(), 'ignore');
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsrbe_submissions SET claimed_at = 0 WHERE claimed_at IS NULL');
	$smcFunc['db_change_column']($table, 'claimed_at', $col('claimed_at', 'int', 10, 0));
}

// Columns that came later. PostgreSQL can't add one that must be filled while there are rows, so they are filled afterwards.
$add = array(
	'bsrbe_routes' => array($col('origin', 'varchar', 8, 'manual'), $col('uses', 'int', 10, 0), $col('last_used', 'int', 10, 0), $col('told_at', 'int', 10, 0)),
	'bsrbe_submissions' => array($col('auth', 'varchar', 64, ''), $col('note', 'varchar', 255, ''), $col('reviewed_by', 'int', 10, 0), $col('reviewed_at', 'int', 10, 0),
		$col('webhook_token', 'char', 64, ''), $col('attachments', 'int', 10, 0)),
);
foreach ($add as $name => $columns)
{
	$existing = $smcFunc['db_list_columns']('{db_prefix}' . $name, false);
	foreach ($columns as $c)
		if (!in_array($c['name'], $existing, true))
		{
			unset($c['null']);
			$smcFunc['db_add_column']('{db_prefix}' . $name, $c, array(), 'ignore');
			$smcFunc['db_query']('', 'UPDATE {db_prefix}' . $name . ' SET ' . $c['name'] . ' = {' . (is_int($c['default']) ? 'int' : 'string') . ':value} WHERE ' . $c['name'] . ' IS NULL', array('value' => $c['default']));
		}
}

$indexes = array(
	'bsrbe_submissions' => array($idx('index', array('id_route', 'created_at'), 'route_time'), $idx('index', array('id_message'), 'message_idx'), $idx('index', array('webhook_token'), 'webhook_token')),
);
foreach ($indexes as $name => $list)
	foreach ($list as $index)
	{
		// PostgreSQL puts the table's name in front of an index's own, so look at the columns instead.
		$there = false;
		foreach ($smcFunc['db_list_indexes']('{db_prefix}' . $name, true) as $known)
			if (($known['columns'] ?? array()) === $index['columns'])
				$there = true;
		if (!$there)
			$smcFunc['db_add_index']('{db_prefix}' . $name, $index, array(), 'ignore');
	}

// SMF's schema helper follows the forum charset; this bridge accepts UTF-8 mail.
// Explicitly convert only our MySQL tables (including existing installs).
if (empty($modSettings['bsrbe_schema_102']))
{
	if (empty($db_type) || $db_type === 'mysql' || $db_type === 'mysqli')
		foreach (array_keys($tables) as $name)
			if (!$smcFunc['db_query']('', 'ALTER TABLE {db_prefix}' . $name . ' ENGINE=InnoDB, CONVERT TO CHARACTER SET utf8mb4', array()))
				throw new RuntimeException('Reply by Email charset migration failed');
	updateSettings(array('bsrbe_schema_102' => 1));
}

// 1.0.1 stored the signing key in plain text; encrypt it and remove the old row. (The previous version's code may be
// the one in memory during an upgrade, so nothing of the mod itself is used here.)
if (!empty($modSettings['bsrbe_signing_key']))
{
	$iv = random_bytes(12);
	$tag = '';
	$cipher = function_exists('openssl_encrypt') ? openssl_encrypt($modSettings['bsrbe_signing_key'], 'aes-256-gcm', hash_hmac('sha256', 'bsrbe-signing-key-v1', get_auth_secret(), true), OPENSSL_RAW_DATA, $iv, $tag, 'bsrbe-v1') : false;
	updateSettings($cipher !== false ? array('bsrbe_signing_encrypted' => 'g1:' . base64_encode($iv . $tag . $cipher)) : array('bsrbe_enabled' => 0));
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable = {string:old}', array('old' => 'bsrbe_signing_key'));
	unset($modSettings['bsrbe_signing_key']);
}

// Settings that aren't there yet. updateSettings() leaves out a new one that is empty or 0, so these go in directly.
$defaults = array('bsrbe_enabled' => 0, 'bsrbe_lifetime' => 30, 'bsrbe_rate' => 20, 'bsrbe_auto' => 0, 'bsrbe_reject_spam' => 1, 'bsrbe_require_auth' => 0, 'bsrbe_autopublish_groups' => '', 'bsrbe_alert' => 1,
	// Forums that have been running without these keep it that way.
	'bsrbe_count_posts' => $upgrade ? 0 : 1, 'bsrbe_notify' => $upgrade ? 0 : 1,
	'bsrbe_retention' => 0, 'bsrbe_reject_autoreply' => 1, 'bsrbe_source' => 'mailgun', 'bsrbe_local' => 'reply-', 'bsrbe_boards' => 0, 'bsrbe_authserv' => '', 'bsrbe_tell' => 1, 'bsrbe_alert_staff' => 1);
$rows = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$rows[] = array($k, (string) $v);
if ($rows)
	$smcFunc['db_insert']('replace', '{db_prefix}settings', array('variable' => 'string-255', 'value' => 'string-65534'), $rows, array('variable'));
$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bsrbe_submissions WHERE status = {string:p}', array('p' => 'pending'));
list ($pending) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);
// Also makes the forum read its settings again.
updateSettings(array('bsrbe_pending' => (int) $pending, 'settings_updated' => time()));
