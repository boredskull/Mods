<?php

/**
 * Skull Gallery for SMF 2.1 - remove all data
 *
 * Runs only when "Remove all data associated with this modification" is
 * ticked. Uploaded files in the storage folder are NOT deleted, so nothing
 * is lost by accident; delete the folder yourself once you're sure.
 *
 * @package SkullGallery
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

foreach (array('mg_albums', 'mg_media', 'mg_tags', 'mg_media_tags', 'mg_notes', 'mg_comments', 'mg_ratings', 'mg_favorites',
	'mg_collections', 'mg_collection_items', 'mg_seen', 'mg_members', 'mg_follows', 'mg_reports', 'mg_import_map') as $table)
	$smcFunc['db_drop_table']('{db_prefix}' . $table);

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission LIKE {string:p}', array('p' => 'mg\_%'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts_prefs WHERE alert_pref LIKE {string:p}', array('p' => 'mg\_%'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_alerts WHERE content_type IN ({array_string:t})', array('t' => array('mg_media', 'mgm')));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}user_likes WHERE content_type = {string:t}', array('t' => 'mgm'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}mentions WHERE content_type = {string:t}', array('t' => 'mgc'));

// Keep a note of where the files were.
$path = isset($modSettings['mg_path']) ? $modSettings['mg_path'] : '';

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable LIKE {string:p}', array('p' => 'mg\_%'));
cache_put_data('modSettings', null, 0);
cache_put_data('mg_albums', null, 0);
cache_put_data('mg_totals', null, 0);

if (SMF == 'SSI')
	echo 'Skull Gallery data removed. Uploaded files are still in ', htmlspecialchars($path), '.';
