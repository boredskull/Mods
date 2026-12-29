<?php
/**
 * Repository Manager Pro 1.1.1 - tables and settings. Safe to run more than
 * once; brings the test build's tables up to date.
 *
 * @package RepositoryManagerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

global $smcFunc, $modSettings;
db_extend('packages');

$rmp_tables = array(
	'repos' => array(array('id_repo' => 'auto', 'source_key' => 64, 'repo_name' => 1000, 'source_json' => 'text', 'trusted' => 'int', 'catalogue' => 'mediumtext', 'tree' => 'mediumtext', 'cached_at' => 'int', 'packages' => 'int', 'main_ref' => 250), array('id_repo'), array('unique' => 'source_key')),
	'tracked' => array(array('track_key' => 64, 'package_id' => 200, 'package_name' => 1000, 'kind' => 10, 'source_json' => 'text', 'files' => 'mediumtext', 'latest_version' => 50, 'latest_commit' => 40, 'checked_at' => 'int', 'status' => 20, 'skip_version' => 50, 'told_version' => 50), array('track_key'), array()),
	'history' => array(array('id_history' => 'auto', 'created_at' => 'int', 'id_member' => 'int', 'operation' => 30, 'package_name' => 1000, 'source_json' => 'text', 'result' => 64, 'commit_sha' => 40), array('id_history'), array('index' => 'created_at')),
	'reviews' => array(array('id_member' => 'int', 'created_at' => 'int', 'review' => 'mediumtext'), array('id_member'), array()),
);
foreach ($rmp_tables as $rmp_name => $rmp_def)
{
	$rmp_table = '{db_prefix}rmp_' . $rmp_name;
	$rmp_cols = array();
	foreach ($rmp_def[0] as $rmp_field => $rmp_type)
	{
		if ($rmp_type === 'auto')
			$rmp_cols[] = array('name' => $rmp_field, 'type' => 'int', 'auto' => true);
		elseif ($rmp_type === 'int')
			$rmp_cols[] = array('name' => $rmp_field, 'type' => 'int', 'default' => 0, 'not_null' => true);
		elseif (is_int($rmp_type))
			$rmp_cols[] = array('name' => $rmp_field, 'type' => 'varchar', 'size' => $rmp_type, 'default' => '', 'not_null' => true);
		else
			$rmp_cols[] = array('name' => $rmp_field, 'type' => $rmp_type);
	}
	$rmp_idx = array(array('type' => 'primary', 'columns' => $rmp_def[1]));
	foreach ($rmp_def[2] as $rmp_kind => $rmp_field)
		$rmp_idx[] = array('type' => $rmp_kind, 'columns' => array($rmp_field), 'name' => $rmp_field);
	$smcFunc['db_create_table']($rmp_table, $rmp_cols, $rmp_idx, array(), 'ignore');
	$rmp_have = $smcFunc['db_list_columns']($rmp_table, true);
	foreach ($rmp_cols as $rmp_col)
		if (!isset($rmp_have[$rmp_col['name']]))
			$smcFunc['db_add_column']($rmp_table, array('not_null' => false) + $rmp_col, array(), 'ignore');
		elseif ($rmp_col['type'] === 'varchar' && (int) ($rmp_have[$rmp_col['name']]['size'] ?? 0) < $rmp_col['size'])
			$smcFunc['db_change_column']($rmp_table, $rmp_col['name'], $rmp_col);
}
// The test build kept two columns that are gone now, and other catalogues.
foreach (array('stage_file', 'theme_id') as $rmp_old)
	if (isset($smcFunc['db_list_columns']('{db_prefix}rmp_tracked', true)[$rmp_old]))
	{
		$smcFunc['db_remove_column']('{db_prefix}rmp_tracked', $rmp_old);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}rmp_repos
			SET cached_at = 0, catalogue = {string:none}', array('none' => '[]'));
	}

// PostgreSQL leaves new columns empty in the rows that were there.
foreach (array('repos' => array('packages' => 0, 'main_ref' => ''), 'tracked' => array('skip_version' => '', 'told_version' => '')) as $rmp_name => $rmp_cols)
	foreach ($rmp_cols as $rmp_col => $rmp_value)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}rmp_' . $rmp_name . '
			SET ' . $rmp_col . ' = {' . (is_int($rmp_value) ? 'int' : 'string') . ':v} WHERE ' . $rmp_col . ' IS NULL', array('v' => $rmp_value));
// New in 1.1.0: kept beside the list, so that nothing has to open it to know
// them.
$rmp_request = $smcFunc['db_query']('', '
	SELECT id_repo, catalogue
	FROM {db_prefix}rmp_repos
	WHERE cached_at > 0
		AND packages = 0', array());
$rmp_rows = array();
while ($rmp_row = $smcFunc['db_fetch_assoc']($rmp_request))
	if (is_array($rmp_data = json_decode((string) $rmp_row['catalogue'], true)))
		$rmp_rows[$rmp_row['id_repo']] = array(count($rmp_data['items'] ?? array()), (string) ($rmp_data['ref'] ?? ''));
$smcFunc['db_free_result']($rmp_request);
foreach ($rmp_rows as $rmp_id => $rmp_row)
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}rmp_repos
		SET packages = {int:n}, main_ref = {string:ref}
		WHERE id_repo = {int:id}', array('n' => $rmp_row[0], 'ref' => $rmp_row[1], 'id' => $rmp_id));

$rmp_new = array();
foreach (array('rmp_github' => '1', 'rmp_codeberg' => '1', 'rmp_themes' => '1', 'rmp_trusted_only' => '0', 'rmp_frequency' => 'daily', 'rmp_size' => '20', 'rmp_cache_hours' => '6', 'rmp_notify' => '1', 'rmp_alert' => '1', 'rmp_updates' => '0') as $rmp_key => $rmp_value)
	if (!isset($modSettings[$rmp_key]))
		$rmp_new[$rmp_key] = $rmp_value;
if ($rmp_new)
	updateSettings($rmp_new);
