<?php
/**
 * Alerts Pro installer (also run on upgrade; every step is idempotent).
 *
 * @package AlertsPro
 * @author BoredSkull https://boredskull.net
 * @license ISC
 * @version 1.2.0
 */
// SPDX-License-Identifier: ISC
if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify that you put this file in the same place as SMF\'s index.php and SSI.php files.');

global $smcFunc, $modSettings;
db_extend('packages');

$smcFunc['db_create_table']('{db_prefix}alertspro_meta', array(
	array('name' => 'id_member', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	array('name' => 'id_alert', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	array('name' => 'saved', 'type' => 'tinyint', 'size' => 1, 'default' => 0),
	array('name' => 'priority', 'type' => 'tinyint', 'size' => 1, 'default' => 0),
	array('name' => 'snooze_until', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
), array(
	array('type' => 'primary', 'columns' => array('id_member', 'id_alert')),
	array('type' => 'index', 'columns' => array('id_member', 'snooze_until')),
), array(), 'ignore');

$smcFunc['db_create_table']('{db_prefix}alertspro_prefs', array(
	array('name' => 'id_member', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	array('name' => 'group_alerts', 'type' => 'tinyint', 'size' => 1, 'default' => 1),
	array('name' => 'dnd_until', 'type' => 'int', 'size' => 10, 'unsigned' => true, 'default' => 0),
	array('name' => 'quiet_start', 'type' => 'smallint', 'default' => -1),
	array('name' => 'quiet_end', 'type' => 'smallint', 'default' => -1),
	array('name' => 'sound', 'type' => 'tinyint', 'size' => 1, 'default' => 0),
	array('name' => 'desktop', 'type' => 'tinyint', 'size' => 1, 'default' => 0),
	array('name' => 'muted_members', 'type' => 'text'),
	array('name' => 'muted_topics', 'type' => 'text'),
	array('name' => 'start_tab', 'type' => 'tinyint', 'size' => 1, 'default' => 0),
), array(
	array('type' => 'primary', 'columns' => array('id_member')),
), array(), 'ignore');

// New in 1.2.0. Does nothing when it's already there.
$smcFunc['db_add_column']('{db_prefix}alertspro_prefs', array('name' => 'start_tab', 'type' => 'tinyint', 'size' => 1, 'default' => 0), array(), 'ignore');

$defaults = array(
	'alertspro_enabled' => 1,
	'alertspro_dropdown' => 1,
	'alertspro_dropdown_items' => 12,
	'alertspro_grouping' => 1,
	'alertspro_snooze' => 1,
	'alertspro_live' => 0,
	'alertspro_page_size' => 30,
	'alertspro_poll_seconds' => 60,
	'alertspro_accent' => '',
);
$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;
if ($new)
	updateSettings($new);
