<?php

/**
 * Spam Checker Pro: database install. Safe to run again.
 *
 * @package SpamCheckerPro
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

$auto = function ($name)
{
	return array('name' => $name, 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'auto' => true);
};
$int = function ($name)
{
	return array('name' => $name, 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0);
};
$tiny = function ($name)
{
	return array('name' => $name, 'type' => 'tinyint', 'size' => 3, 'unsigned' => true, 'not_null' => true, 'default' => 0);
};
$str = function ($name, $size)
{
	return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'not_null' => true, 'default' => '');
};
$text = function ($name)
{
	return array('name' => $name, 'type' => 'text', 'not_null' => true);
};

$smcFunc['db_create_table']('{db_prefix}scp_log',
	array(
		$auto('id_log'), $str('kind', 10), $int('id_member'), $int('id_board'), $int('id_topic'), $int('id_msg'), $str('name', 255), $str('email', 255),
		array('name' => 'ip', 'type' => 'inet', 'size' => 16), $str('title', 255), $text('excerpt'), $str('text_hash', 40), $tiny('score'), $str('action', 10),
		$text('found'), $int('log_time'), $str('status', 10), $int('id_staff'), $int('staff_time'),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_log')),
		array('type' => 'index', 'name' => 'idx_scp_status', 'columns' => array('status')),
		array('type' => 'index', 'name' => 'idx_scp_time', 'columns' => array('log_time')),
		array('type' => 'index', 'name' => 'idx_scp_member', 'columns' => array('id_member')),
		array('type' => 'index', 'name' => 'idx_scp_ip', 'columns' => array('ip')),
	),
	array(), 'ignore'
);

$smcFunc['db_create_table']('{db_prefix}scp_cache',
	array($str('cache_key', 40), $text('answer'), $int('expires')),
	array(array('type' => 'primary', 'columns' => array('cache_key')), array('type' => 'index', 'name' => 'idx_scp_expires', 'columns' => array('expires'))),
	array(), 'ignore'
);

$smcFunc['db_create_table']('{db_prefix}scp_list',
	array($auto('id_item'), $str('item', 191), $tiny('allowed'), $int('id_staff'), $int('added')),
	array(array('type' => 'primary', 'columns' => array('id_item')), array('type' => 'unique', 'name' => 'idx_scp_item', 'columns' => array('item'))),
	array(), 'ignore'
);

$new = array();
foreach (array(
	'scp_enabled' => '1', 'scp_check_signups' => '1', 'scp_check_posts' => '1', 'scp_check_pms' => '1', 'scp_check_profiles' => '1', 'scp_trap' => '1', 'scp_signup_hold' => '50', 'scp_signup_block' => '90', 'scp_post_hold' => '50', 'scp_post_block' => '0',
	'scp_first_posts' => '5', 'scp_trust_level' => '0', 'scp_days' => '30', 'scp_words' => '', 'scp_domains' => '', 'scp_hash_email' => '0', 'scp_report' => '0', 'scp_open' => '0', 'scp_problems' => '{}',
	'scp_services' => '{"own":{"on":1,"weight":100,"key":""},"sfs":{"on":1,"weight":100,"key":""}}',
) as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;

// Once only, so later changes by the admin stick.
if (empty($modSettings['scp_installed']))
{
	$smcFunc['db_insert']('ignore', '{db_prefix}permissions',
		array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
		array(2, 'scp_manage', 1),
		array('id_group', 'permission')
	);
	$new['scp_installed'] = (string) time();
	// Without SMF's own post moderation, a post that waits for approval stays
	// visible. Turning it on changes nobody's permissions.
	if (empty($modSettings['postmod_active']))
		$new['postmod_active'] = '1';
}

// updateSettings() skips new settings that are zero or empty, so write them
// directly.
if ($new)
{
	$rows = array();
	foreach ($new as $k => $v)
	{
		$rows[] = array($k, $v);
		$modSettings[$k] = $v;
	}
	$smcFunc['db_insert']('replace', '{db_prefix}settings', array('variable' => 'string-255', 'value' => 'string-65534'), $rows, array('variable'));
	cache_put_data('modSettings', null, 90);
}
