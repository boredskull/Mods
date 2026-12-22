<?php
/**
 * Skull SEO - install (safe to run again).
 *
 * @package SkullSEO
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings, $boarddir;

db_extend('packages');

// 1.0.0 kept whole addresses, too long for the index on some databases. What was waiting was at most a day old.
$tables = $smcFunc['db_list_tables'](false, '%skseo_queue');
if (!empty($tables) && in_array('url', $smcFunc['db_list_columns']('{db_prefix}skseo_queue')))
	$smcFunc['db_drop_table']('{db_prefix}skseo_queue');
$smcFunc['db_create_table']('{db_prefix}skseo_queue',
	array(
		array('name' => 'kind', 'type' => 'varchar', 'size' => 5, 'not_null' => true, 'default' => ''),
		array('name' => 'id', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'added', 'type' => 'int', 'unsigned' => true, 'not_null' => true, 'default' => 0),
	),
	array(
		array('type' => 'primary', 'columns' => array('kind', 'id')),
	),
	array(),
	'ignore'
);

$defaults = array(
	'skseo_sitemap' => 1,
	'skseo_sitemap_per' => 5000,
	'skseo_sitemap_boards_off' => '',
	'skseo_titles' => 1,
	'skseo_meta' => 1,
	'skseo_index_desc' => '',
	'skseo_og' => 1,
	'skseo_og_image' => '',
	'skseo_twitter_site' => '',
	'skseo_jsonld' => 1,
	'skseo_jsonld_comments' => 20,
	'skseo_noindex' => 1,
	'skseo_noindex_actions' => 'profile,search,search2,login,login2,signup,signup2,reminder,help,who,printpage,recent,unread,unreadreplies,stats,calendar,mlist,findmember',
	'skseo_noindex_thin' => 0,
	'skseo_lastmod' => 1,
	'skseo_indexnow' => 1,
	'skseo_indexnow_key' => bin2hex(random_bytes(16)),
	'skseo_indexnow_log' => '[]',
	'skseo_verify_google' => '',
	'skseo_verify_bing' => '',
	'skseo_verify_yandex' => '',
);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if (!empty($new))
	updateSettings($new);

// IndexNow key file in the forum folder (covers every forum address).
$key = $modSettings['skseo_indexnow_key'];
if (preg_match('~^[a-f0-9]{32}$~', $key) && !is_file($boarddir . '/' . $key . '.txt'))
	@file_put_contents($boarddir . '/' . $key . '.txt', $key);

// IndexNow sender every 10 minutes.
$request = $smcFunc['db_query']('', '
	SELECT id_task
	FROM {db_prefix}scheduled_tasks
	WHERE task = {string:task}',
	array('task' => 'skseo_indexnow')
);
$exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);
$callable = '$sourcedir/SkullSEO-IndexNow.php|skseo_task';
if ($exists)
	$smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET callable = {string:callable} WHERE task = {string:task}', array('callable' => $callable, 'task' => 'skseo_indexnow'));
else
	$smcFunc['db_insert']('insert',
		'{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string-1', 'disabled' => 'int', 'task' => 'string-24', 'callable' => 'string-60'),
		array(time() + 600, 0, 10, 'm', 0, 'skseo_indexnow', $callable),
		array('id_task')
	);

if (SMF == 'SSI')
	echo 'Skull SEO database changes complete.';
