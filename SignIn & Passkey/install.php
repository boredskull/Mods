<?php
/** BoredSkull Sign-in & Passkeys 1.1.0 installer. ISC licence. Safe to run again (upgrades from test builds). */
if (!defined('SMF')) die('No direct access');
global $smcFunc, $modSettings;
db_extend('packages');

function BSSL_col($name, $type, $size = null, $default = null, $auto = false)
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
function BSSL_idx($type, $cols, $name = '')
{
	return array('type' => $type, 'columns' => $cols, 'name' => $name);
}
function BSSL_table($name, $cols, $idx)
{
	global $smcFunc;
	$smcFunc['db_create_table']('{db_prefix}' . $name, $cols, $idx, array('engine' => 'InnoDB'), 'ignore');
}
$c = 'BSSL_col';
$i = 'BSSL_idx';

BSSL_table('bssl_links', array(
	$c('id_link', 'int', 10, null, true), $c('id_member', 'int', 10, 0), $c('provider', 'varchar', 20, ''), $c('provider_uid', 'varchar', 190, ''),
	$c('display_name', 'varchar', 100, ''), $c('linked_at', 'int', 10, 0), $c('last_login', 'int', 10, 0),
), array($i('primary', array('id_link')), $i('unique', array('provider', 'provider_uid'), 'identity'), $i('unique', array('id_member', 'provider'), 'member_provider')));

BSSL_table('bssl_passkeys', array(
	$c('id_passkey', 'int', 10, null, true), $c('id_member', 'int', 10, 0), $c('credential_id', 'varchar', 255, ''), $c('public_key', 'text'), array('name' => 'alg', 'type' => 'int', 'size' => 10, 'not_null' => true, 'default' => 0, 'unsigned' => false),
	$c('sign_count', 'bigint', 20, 0), $c('transports', 'varchar', 100, ''), $c('name', 'varchar', 60, ''), $c('aaguid', 'varchar', 36, ''), $c('created_at', 'int', 10, 0), $c('last_used', 'int', 10, 0),
), array($i('primary', array('id_passkey')), $i('unique', array('credential_id'), 'credential'), $i('index', array('id_member'), 'member')));

BSSL_table('bssl_handles', array($c('id_member', 'int', 10, 0), $c('user_handle', 'varchar', 64, '')),
	array($i('primary', array('id_member')), $i('unique', array('user_handle'), 'handle')));

BSSL_table('bssl_instances', array($c('domain', 'varchar', 190, ''), $c('client_id', 'varchar', 255, ''), $c('client_secret', 'varchar', 255, ''), $c('callback', 'varchar', 255, ''), $c('created_at', 'int', 10, 0)),
	array($i('primary', array('domain'))));

BSSL_table('bssl_social_members', array($c('id_member', 'int', 10, 0), $c('provider', 'varchar', 20, ''), $c('created_at', 'int', 10, 0)),
	array($i('primary', array('id_member'))));

BSSL_table('bssl_log', array(
	$c('id_log', 'bigint', 20, null, true), $c('id_member', 'int', 10, 0), $c('event', 'varchar', 30, ''), $c('detail', 'varchar', 255, ''), $c('ip', 'varchar', 45, ''), $c('logged_at', 'int', 10, 0),
), array($i('primary', array('id_log')), $i('index', array('logged_at'), 'logged')));

// 1.1.0: the address each fediverse server knows this forum by. Does nothing if the column is there already.
$smcFunc['db_add_column']('{db_prefix}bssl_instances', $c('callback', 'varchar', 255, ''), array(), 'ignore');

$defaults = array('bssl_enabled' => 0, 'bssl_signup' => 0, 'bssl_signup_approval' => 0, 'bssl_lock_email' => 1, 'bssl_passkeys' => 1, 'bssl_autofill' => 1, 'bssl_notify' => 1, 'bssl_max_passkeys' => 10, 'bssl_rp_id' => '', 'bssl_mastodon_allow' => '');
$new = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;
if ($new)
	updateSettings($new);
