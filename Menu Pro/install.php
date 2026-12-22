<?php
/** MenuPro 1.3.0 - install and upgrade. Drafts, the published menu and earlier publications are kept. */
if (!defined('SMF'))
	die('No direct access.');
global $smcFunc, $sourcedir;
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
$smcFunc['db_create_table']('{db_prefix}menupro_history', array(
	array('name' => 'id_history', 'type' => 'int', 'unsigned' => true, 'auto' => true),
	array('name' => 'published_at', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
	array('name' => 'id_member', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
	array('name' => 'menu', 'type' => 'text', 'not_null' => true),
), array(array('type' => 'primary', 'columns' => array('id_history'))), array(), 'ignore');

require_once $sourcedir . '/MenuProStore.php';
$request = $smcFunc['db_query']('', 'SELECT draft, live, previous FROM {db_prefix}menupro WHERE id = 1', array());
$row = $smcFunc['db_fetch_assoc']($request);
$smcFunc['db_free_result']($request);
$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}menupro_history', array());
list ($known) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);
$new = array();
foreach ($row as $name => $json)
{
	$data = json_decode((string) $json, true);
	// A copy that can't be read is left alone.
	if (!is_array($data))
		continue;
	$new[$name] = MenuProStore::normalise($data);
}
if (!$known)
	foreach (array('previous', 'live') as $name)
		if (isset($new[$name]) && MenuProStore::live($new[$name]) !== '')
			MenuProStore::remember(MenuProStore::encode($new[$name]), 0, 0);
$smcFunc['db_query']('', 'UPDATE {db_prefix}menupro SET draft = {string:draft}, live = {string:live}, previous = {string:none} WHERE id = 1',
	array('draft' => isset($new['draft']) ? MenuProStore::encode($new['draft']) : $row['draft'], 'live' => isset($new['live']) ? MenuProStore::encode($new['live']) : $row['live'], 'none' => ''));
// The published menu travels with the settings from now on.
updateSettings(array('mp_live' => isset($new['live']) ? MenuProStore::live($new['live']) : ''));
if (function_exists('cache_put_data'))
	cache_put_data('menupro_live', null);
