<?php
/**
 * Reply by Email 1.1.1 - install and upgrade (1.0.0 - 1.1.0). Safe to run repeatedly.
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');
global $smcFunc, $modSettings, $sourcedir, $db_type;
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
			$col('origin', 'varchar', 8, 'manual'), $col('uses', 'int', 10, 0), $col('last_used', 'int', 10, 0),
		),
		array($idx('primary', array('id_route')), $idx('unique', array('token_hash'), 'unique_hash'), $idx('index', array('id_member', 'id_topic'), 'member_topic')),
	),
	'bsrbe_submissions' => array(
		array(
			$col('id_submission', 'bigint', 20, null, true), $col('id_route', 'int', 10), $col('delivery_hash', 'char', 64),
			$col('subject', 'varchar', 255), $col('body', 'mediumtext'), $col('status', 'varchar', 16), $col('created_at', 'int', 10),
			$col('id_message', 'int', 10, 0), $col('claimed_at', 'int', 10, 0),
			$col('auth', 'varchar', 64, ''), $col('note', 'varchar', 255, ''), $col('reviewed_by', 'int', 10, 0), $col('reviewed_at', 'int', 10, 0),
			$col('webhook_token', 'char', 64, ''),
		),
		array($idx('primary', array('id_submission')), $idx('unique', array('delivery_hash'), 'delivery_once'), $idx('index', array('status', 'created_at'), 'status_idx'), $idx('index', array('id_route', 'created_at'), 'route_time'), $idx('index', array('id_message'), 'message_idx')),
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

// 1.0.x -> 1.1.0: new columns (db_create_table leaves existing tables alone)
$add = array(
	'bsrbe_routes' => array($col('origin', 'varchar', 8, 'manual'), $col('uses', 'int', 10, 0), $col('last_used', 'int', 10, 0)),
	'bsrbe_submissions' => array($col('auth', 'varchar', 64, ''), $col('note', 'varchar', 255, ''), $col('reviewed_by', 'int', 10, 0), $col('reviewed_at', 'int', 10, 0),
		// 1.1.1: webhook token kept separately, because duplicates are now matched by Message-ID.
		$col('webhook_token', 'char', 64, '')),
);
foreach ($add as $name => $columns)
{
	$existing = $smcFunc['db_list_columns']('{db_prefix}' . $name, false);
	foreach ($columns as $c)
		if (!in_array($c['name'], $existing, true))
			$smcFunc['db_add_column']('{db_prefix}' . $name, $c, array(), 'ignore');
}

$indexes = array(
	'bsrbe_submissions' => array($idx('index', array('id_route', 'created_at'), 'route_time'), $idx('index', array('id_message'), 'message_idx'), $idx('index', array('webhook_token'), 'webhook_token')),
	'bsrbe_routes' => array($idx('index', array('id_member', 'id_topic', 'origin'), 'member_topic_origin')),
);
foreach ($indexes as $name => $list)
{
	$have = $smcFunc['db_list_indexes']('{db_prefix}' . $name, false);
	foreach ($list as $index)
		if (!in_array($index['name'], $have, true))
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

require_once($sourcedir . '/BSReplyEmail.php');

// 1.0.1 stored the signing key in plain text; encrypt it and remove the old row.
if (!empty($modSettings['bsrbe_signing_key']))
{
	try
	{
		updateSettings(array('bsrbe_signing_encrypted' => BSRBE_encrypt($modSettings['bsrbe_signing_key'])));
	}
	catch (Throwable $e)
	{
		updateSettings(array('bsrbe_enabled' => 0));
		BSRBE_error('Signing key migration failed; configure a new key');
	}
	BSRBE_drop_settings(array('bsrbe_signing_key'));
}

// Defaults for new settings, without touching anything already configured.
$new = array();
foreach (BSRBE_defaults() as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = (string) $v;
if ($new)
	updateSettings($new);
