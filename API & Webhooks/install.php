<?php
/** BoredSkull API & Webhooks 1.1.0 installer. ISC licence. Safe to run again (upgrades from test builds). */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');

function BSAPI_col($name, $type, $size = null, $default = null, $auto = false)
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
function BSAPI_idx($type, $cols, $name = '')
{
	return array('type' => $type, 'columns' => $cols, 'name' => $name);
}
function BSAPI_table($name, $cols, $idx)
{
	global $smcFunc;
	$smcFunc['db_create_table']('{db_prefix}' . $name, $cols, $idx, array('engine' => 'InnoDB'), 'ignore');
}
$c = 'BSAPI_col';
$i = 'BSAPI_idx';

BSAPI_table('bsapi_keys', array(
	$c('id_key', 'int', 10, null, true), $c('id_member', 'int', 10, 0), $c('name', 'varchar', 80, ''), $c('token_hash', 'varchar', 64, ''), $c('token_prefix', 'varchar', 12, ''),
	$c('scopes', 'text'), $c('kind', 'varchar', 8, 'member'), $c('ip_allow', 'varchar', 255, ''), $c('rate_limit', 'int', 10, 0), $c('expires_at', 'int', 10, 0),
	$c('created_at', 'int', 10, 0), $c('last_used', 'int', 10, 0), $c('last_ip', 'varchar', 45, ''), $c('revoked', 'tinyint', 3, 0),
), array($i('primary', array('id_key')), $i('unique', array('token_hash'), 'token_hash'), $i('index', array('id_member', 'kind'), 'member_kind')));

BSAPI_table('bsapi_rate', array($c('rkey', 'varchar', 64, ''), $c('win', 'int', 10, 0), $c('hits', 'int', 10, 0)), array($i('primary', array('rkey'))));

BSAPI_table('bsapi_hooks', array(
	$c('id_hook', 'int', 10, null, true), $c('name', 'varchar', 80, ''), $c('url', 'varchar', 255, ''), $c('secret', 'varchar', 64, ''), $c('format', 'varchar', 10, 'json'),
	$c('events', 'text'), $c('boards', 'text'), $c('include_private', 'tinyint', 3, 0), $c('enabled', 'tinyint', 3, 1), $c('fail_count', 'int', 10, 0),
	$c('created_at', 'int', 10, 0), $c('last_status', 'int', 10, 0), $c('last_sent', 'int', 10, 0),
), array($i('primary', array('id_hook'))));

BSAPI_table('bsapi_deliveries', array(
	$c('id_delivery', 'bigint', 20, null, true), $c('id_hook', 'int', 10, 0), $c('event', 'varchar', 64, ''), $c('payload', 'text'), $c('status', 'varchar', 12, 'pending'),
	$c('attempts', 'int', 10, 0), $c('next_try', 'int', 10, 0), $c('response_code', 'int', 10, 0), $c('response', 'varchar', 255, ''), $c('created_at', 'int', 10, 0), $c('sent_at', 'int', 10, 0),
), array($i('primary', array('id_delivery')), $i('index', array('status', 'next_try'), 'due'), $i('index', array('id_hook', 'id_delivery'), 'hook_log')));

BSAPI_table('bsapi_log', array(
	$c('id_log', 'bigint', 20, null, true), $c('id_key', 'int', 10, 0), $c('method', 'varchar', 8, ''), $c('route', 'varchar', 120, ''), $c('status', 'int', 10, 0),
	$c('logged_at', 'int', 10, 0), $c('ip', 'varchar', 45, ''),
), array($i('primary', array('id_log')), $i('index', array('logged_at'), 'logged')));

BSAPI_table('bsapi_idem', array(
	$c('id_key', 'int', 10, 0), $c('ikey', 'varchar', 64, ''), $c('fingerprint', 'varchar', 64, ''), $c('status', 'int', 10, 0), $c('response', 'text'), $c('created_at', 'int', 10, 0),
), array($i('primary', array('id_key', 'ikey')), $i('index', array('created_at'), 'created')));

// 1.1.0: what the other side answered, for the delivery log. Does nothing if the column is there already.
$smcFunc['db_add_column']('{db_prefix}bsapi_deliveries', $c('response', 'varchar', 255, ''), array(), 'ignore');

$defaults = array('bsapi_enabled' => 0, 'bsapi_webhooks' => 0, 'bsapi_public_read' => 0, 'bsapi_rate_default' => 60, 'bsapi_rate_public' => 30, 'bsapi_member_keys' => 0, 'bsapi_member_groups' => '', 'bsapi_max_keys' => 5, 'bsapi_disabled_modules' => '', 'bsapi_pretty_base' => '', 'bsapi_cors' => '');
$new = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;

// The events the switched-on webhooks want, so nothing else costs a query (see BSAPI_listening).
$listen = array();
$r = $smcFunc['db_query']('', 'SELECT events FROM {db_prefix}bsapi_hooks WHERE enabled = {int:yes}', array('yes' => 1));
while ($row = $smcFunc['db_fetch_assoc']($r))
	foreach (json_decode((string) $row['events'], true) ?: array() as $e)
		$listen[(string) $e] = true;
$smcFunc['db_free_result']($r);
$new['bsapi_listen'] = $listen ? implode(',', array_keys($listen)) : '-';
updateSettings($new);

// PostgreSQL: fresh SMF 2.1 installs start scheduled_tasks_seq on an ID that is already taken, so move it past the highest ID first.
global $db_type, $db_prefix;
if ($db_type === 'postgresql')
	$smcFunc['db_query']('', 'SELECT setval({string:seq}, (SELECT COALESCE(MAX(id_task), 1) FROM {db_prefix}scheduled_tasks))', array('seq' => $db_prefix . 'scheduled_tasks_seq'));

$r = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'bsapi_deliver'));
$exists = $smcFunc['db_num_rows']($r);
$smcFunc['db_free_result']($r);
if (!$exists)
	$smcFunc['db_insert']('', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string', 'disabled' => 'int', 'task' => 'string', 'callable' => 'string'),
		array(time() + 120, 0, 2, 'm', 0, 'bsapi_deliver', '$sourcedir/BSApi.php|BSAPI_scheduled'),
		array('id_task'));
