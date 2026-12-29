<?php
/**
 * Repository Manager Pro 1.1.1 - runs only with "Remove all data". Installed
 * mods and themes are not touched.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc;
db_extend('packages');
foreach (array('repos', 'tracked', 'history', 'reviews') as $rmp_table)
	$smcFunc['db_drop_table']('{db_prefix}rmp_' . $rmp_table);
$smcFunc['db_query']('', '
	DELETE
	FROM {db_prefix}settings
	WHERE variable LIKE {string:mine} ESCAPE {string:e}', array('mine' => 'rmp!_%', 'e' => '!'));
$smcFunc['db_query']('', '
	DELETE
	FROM {db_prefix}user_alerts
	WHERE content_type = {string:mine}', array('mine' => 'rmp'));
updateSettings(array('settings_updated' => time()));
