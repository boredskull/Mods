<?php
/**
 * Simple CRM Pro: tables, settings and the task. Safe to rerun.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('Install this through the Package Manager.');

global $modSettings, $smcFunc;
db_extend('packages');

// Everything's inside a function, as the installer shares its variables.
$bscr_install = function () use ($smcFunc)
{
	global $modSettings;

	$int = function ($name, $auto = false)
	{
		return array('name' => $name, 'type' => 'int', 'unsigned' => true, 'not_null' => true) + ($auto ? array('auto' => true) : array('default' => 0));
	};
	$text = function ($name, $size = 255)
	{
		return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'not_null' => true, 'default' => '');
	};
	$long = function ($name, $type = 'text')
	{
		return array('name' => $name, 'type' => $type, 'not_null' => true);
	};
	$kept = array($int('created'), $int('created_by'), $int('updated'), $int('deleted'));

	// Each table's columns and indexes. The first index is the primary key.
	$tables = array(
		'contacts' => array(
			array_merge(array($int('id_contact', true), $text('name'), $text('email'), $text('phone', 80), $int('id_member'), $text('status', 10), $text('source', 80), $int('id_owner')), $kept),
			array(array('id_contact'), array('id_member'), array('id_owner', 'status'), array('deleted', 'updated')),
		),
	);
	foreach ($tables as $name => $about)
	{
		$indexes = array();
		foreach ($about[1] as $number => $columns)
			$indexes[] = array('type' => $number ? 'index' : 'primary', 'columns' => $columns) + ($number ? array('name' => 'bscr_' . $name . '_' . $number) : array());
		$smcFunc['db_create_table']('{db_prefix}bscr_' . $name, $about[0], $indexes, array(), 'ignore');
	}

	$new = array();
	foreach (array(
		'bscr_member_gone' => 'bin',
	) as $name => $value)
		if (!isset($modSettings[$name]))
			$new[$name] = $value;
	if ($new)
		updateSettings($new);
};
$bscr_install();
