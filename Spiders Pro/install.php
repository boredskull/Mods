<?php
/**
 * Spiders Pro - install / upgrade (safe to run again).
 *
 * @package SpidersPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('<b>Error:</b> Please install this with SMF\'s package manager.');

global $smcFunc, $modSettings, $db_type, $sourcedir;

db_extend('packages');

// Each spider's category goes next to it, in a column of its own that SMF leaves alone.
if (!in_array('spiderspro_type', $smcFunc['db_list_columns']('{db_prefix}spiders')))
{
	// SMF can't add a column that has to have a value to a PostgreSQL table with rows in it.
	if ($db_type === 'postgresql')
		$smcFunc['db_query']('', 'ALTER TABLE {db_prefix}spiders ADD COLUMN spiderspro_type varchar(12) NOT NULL DEFAULT {string:empty}', array('empty' => ''));
	else
		$smcFunc['db_add_column']('{db_prefix}spiders', array('name' => 'spiderspro_type', 'type' => 'varchar', 'size' => 12, 'not_null' => true, 'default' => ''));
}

$number = array('type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0);
$smcFunc['db_create_table']('{db_prefix}spiderspro_unknown',
	array(
		array('name' => 'token', 'type' => 'varchar', 'size' => 60, 'not_null' => true, 'default' => ''),
		array('name' => 'name', 'type' => 'varchar', 'size' => 60, 'not_null' => true, 'default' => ''),
		array('name' => 'user_agent', 'type' => 'varchar', 'size' => 255, 'not_null' => true, 'default' => ''),
		array('name' => 'hits') + $number,
		array('name' => 'first_seen') + $number,
		array('name' => 'last_seen') + $number,
		array('name' => 'ignored', 'type' => 'tinyint', 'unsigned' => true, 'not_null' => true, 'default' => 0),
	),
	array(array('type' => 'primary', 'columns' => array('token'))),
	array(),
	'ignore'
);

// 1.0.0 added all of these already. Whichever are missing now were taken out on purpose.
$request = $smcFunc['db_query']('', '
	SELECT id_install
	FROM {db_prefix}log_packages
	WHERE package_id = {string:package}
		AND install_state != 0
	LIMIT 1',
	array('package' => 'BoredSkull:SpidersPro')
);
$upgrade = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);

// From where they have just been installed: SMF loads those later on in this same request.
require_once($sourcedir . '/SpidersPro-Share.php');

if (!$upgrade)
{
	$request = $smcFunc['db_query']('', '
		SELECT user_agent
		FROM {db_prefix}spiders',
		array()
	);
	$have = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$have[strtolower(trim($row['user_agent']))] = true;
	$smcFunc['db_free_result']($request);

	$off = explode(',', $modSettings['spiderspro_off'] ?? '');
	$rows = array();
	foreach (spiderspro_catalog() as $key => $item)
		if (!isset($have[$key]) && $item['group'] && !in_array($item['type'], $off, true))
			$rows[] = array($item['name'], $item['token'], '', $item['type']);
	if ($rows)
	{
		// SMF fills this table with its own numbers, and PostgreSQL's counter doesn't notice.
		if ($db_type === 'postgresql')
			$smcFunc['db_free_result']($smcFunc['db_query']('', '
				SELECT setval({string:counter}, (SELECT MAX(id_spider) + 1 FROM {db_prefix}spiders), false)',
				array('counter' => $GLOBALS['db_prefix'] . 'spiders_seq')
			));
		$smcFunc['db_insert']('insert',
			'{db_prefix}spiders',
			array('spider_name' => 'string-255', 'user_agent' => 'string-255', 'ip_info' => 'string-255', 'spiderspro_type' => 'string-12'),
			$rows,
			array('id_spider')
		);
	}
}

$new = array();
foreach (array('spiderspro_catch' => 1, 'spiderspro_labels' => 1, 'spiderspro_share' => 1, 'spiderspro_keep' => 60, 'spiderspro_off' => '') as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if ($new)
	updateSettings($new);

spiderspro_changed();
