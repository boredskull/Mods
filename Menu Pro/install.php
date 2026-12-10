<?php
if (!defined('SMF'))
	die('No direct access.');
global $smcFunc;
db_extend('packages');
$columns = array(
	array('name' => 'id', 'type' => 'smallint', 'unsigned' => true),
	array('name' => 'revision', 'type' => 'int', 'unsigned' => true),
);
foreach (array('draft', 'live', 'previous') as $name)
	$columns[] = array('name' => $name, 'type' => 'text');
$smcFunc['db_create_table']('{db_prefix}menupro', $columns,
	array(array('type' => 'primary', 'columns' => array('id'))), array(), 'ignore');
$smcFunc['db_insert']('ignore', '{db_prefix}menupro',
	array('id' => 'int', 'revision' => 'int', 'draft' => 'string', 'live' => 'string', 'previous' => 'string'),
	array(1, 1, '{}', '{}', ''), array('id'));
// Drop any menu cached by an earlier installation.
if (function_exists('cache_put_data'))
	cache_put_data('menupro_live', null);
