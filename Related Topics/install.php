<?php

/**
 * Related Topics - install and upgrade: adds the table for matches, and
 * default settings without touching existing ones.
 *
 * @license ISC (see license.txt)
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $modSettings, $sourcedir, $smcFunc;

db_extend('packages');

// Which topics have a similar subject, best first.
$smcFunc['db_create_table']('{db_prefix}related_topics',
	array(
		array('name' => 'id_topic', 'type' => 'mediumint', 'size' => 8, 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'hash', 'type' => 'varchar', 'size' => 32, 'not_null' => true, 'default' => ''),
		array('name' => 'updated', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'not_null' => true, 'default' => 0),
		array('name' => 'matches', 'type' => 'text', 'not_null' => true),
	),
	array(
		array('type' => 'primary', 'columns' => array('id_topic')),
	),
	array(),
	'ignore'
);

require_once($sourcedir . '/RelatedTopics.php');

$new_settings = array();
// During an upgrade SMF may still have the old list in memory, so name the new
// one here.
foreach (rtopics_defaults() + array('rtopics_refresh' => 7) as $key => $value)
{
	if (!isset($modSettings[$key]))
		$new_settings[$key] = $value;
}

if (!empty($new_settings))
	updateSettings($new_settings);
