<?php
/**
 * Salesforce Integration: tables, settings and the task. Safe to rerun.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.5.0
 */
if (!defined('SMF'))
	die('Install this through the Package Manager.');

global $modSettings, $smcFunc;
db_extend('packages');

$bssf_int = function ($name, $type = 'int')
{
	return array('name' => $name, 'type' => $type, 'unsigned' => true, 'not_null' => true, 'default' => 0);
};
$bssf_text = function ($name, $size)
{
	return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'not_null' => true, 'default' => '');
};

$smcFunc['db_create_table']('{db_prefix}bssf_log',
	array(
		array('name' => 'id_log', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'auto' => true),
		$bssf_int('logged'),
		$bssf_text('event', 20),
		$bssf_int('error', 'tinyint'),
		$bssf_int('code', 'smallint'),
		$bssf_text('detail', 255),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_log')),
		array('type' => 'index', 'name' => 'bssf_logged', 'columns' => array('logged')),
	),
	array(),
	'ignore'
);

$smcFunc['db_create_table']('{db_prefix}bssf_links',
	array(
		$bssf_text('kind', 10),
		$bssf_int('local_id'),
		$bssf_text('object', 80),
		$bssf_text('sf_id', 18),
		$bssf_int('made', 'tinyint'),
		$bssf_int('synced'),
		$bssf_int('state', 'tinyint'),
		$bssf_text('error', 255),
		$bssf_text('hash', 40),
	),
	array(
		array('type' => 'primary', 'columns' => array('kind', 'local_id')),
		array('type' => 'index', 'name' => 'bssf_sf_id', 'columns' => array('sf_id')),
	),
	array(),
	'ignore'
);

$bssf_new = array();
foreach (array(
	'bssf_max_calls' => '2000',
	'bssf_max_usage' => '80',
) as $bssf_name => $bssf_value)
	if (!isset($modSettings[$bssf_name]))
		$bssf_new[$bssf_name] = $bssf_value;
if ($bssf_new)
	updateSettings($bssf_new);
