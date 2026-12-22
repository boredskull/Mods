<?php
/**
 * Alerts Pro: settings, credits and housekeeping.
 *
 * @package AlertsPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
// SPDX-License-Identifier: ISC
if (!defined('SMF')) die('No direct access...');

function alertspro_admin_areas(&$areas)
{
	global $txt;
	if (!isset($areas['config']['areas']['modsettings']))
		return;
	loadLanguage('AlertsPro');
	$areas['config']['areas']['modsettings']['subsections']['alertspro'] = array($txt['alertspro_title']);
}

function alertspro_settings_tab(&$actions)
{
	$actions['alertspro'] = 'alertspro_settings';
}

function alertspro_settings()
{
	global $context, $txt, $scripturl, $sourcedir;
	isAllowedTo('admin_forum');
	loadLanguage('AlertsPro+AlertsProAdmin');
	require_once($sourcedir . '/ManageServer.php');
	$limits = array('alertspro_dropdown_items' => array(5, 30, 12), 'alertspro_page_size' => array(10, 100, 30), 'alertspro_poll_seconds' => array(30, 300, 60));
	$vars = array(
		array('check', 'alertspro_enabled'),
		array('text', 'alertspro_accent', 'size' => 9, 'subtext' => $txt['alertspro_accent_sub']),
		array('title', 'alertspro_set_dropdown'),
		array('check', 'alertspro_dropdown', 'subtext' => $txt['alertspro_dropdown_sub']),
		array('int', 'alertspro_dropdown_items', 'min' => 5, 'max' => 30),
		array('title', 'alertspro_set_centre'),
		array('int', 'alertspro_page_size', 'min' => 10, 'max' => 100),
		array('check', 'alertspro_grouping', 'subtext' => $txt['alertspro_grouping_sub']),
		array('check', 'alertspro_snooze'),
		array('title', 'alertspro_set_live'),
		array('check', 'alertspro_live', 'subtext' => $txt['alertspro_live_sub']),
		array('int', 'alertspro_poll_seconds', 'min' => 30, 'max' => 300, 'subtext' => $txt['alertspro_poll_sub']),
	);
	if (!empty($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data']['tabs']['alertspro'] = array('label' => $txt['alertspro_title'], 'description' => $txt['alertspro_admin_desc']);
	$context['page_title'] = $context['settings_title'] = $txt['alertspro_title'];
	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;sa=alertspro;save';
	if (isset($_GET['save']))
	{
		checkSession();
		foreach ($limits as $key => $limit)
			$_POST[$key] = min($limit[1], max($limit[0], (int) ($_POST[$key] ?? $limit[2])));
		$accent = isset($_POST['alertspro_accent']) && is_string($_POST['alertspro_accent']) ? strtolower(trim($_POST['alertspro_accent'])) : '';
		$_POST['alertspro_accent'] = preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/D', $accent) ? $accent : '';
		saveDBSettings($vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=alertspro');
	}
	prepareDBSettingContext($vars);
}

function alertspro_credits()
{
	global $context, $txt;
	loadLanguage('AlertsPro');
	$context['credits_modifications'][] = sprintf($txt['alertspro_credits'], ALERTSPRO_VERSION, $txt['by']);
}

function alertspro_who($actions)
{
	global $txt;
	if (($actions['action'] ?? '') !== 'alertspro')
		return false;
	loadLanguage('AlertsPro');
	return $txt['alertspro_who'];
}

function alertspro_delete_members($members)
{
	global $smcFunc;
	$members = array_values(array_filter(array_map('intval', (array) $members)));
	if (!$members)
		return;
	foreach (array('alertspro_meta', 'alertspro_prefs') as $table)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE id_member IN ({array_int:members})', array('members' => $members));
}

function alertspro_daily()
{
	global $smcFunc, $modSettings;
	// SMF clears out alerts some days after they were read. Keep the ones people saved or flagged out of its reach.
	if (!empty($modSettings['alerts_auto_purge']))
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}user_alerts
			SET is_read = {int:now}
			WHERE is_read > {int:no} AND is_read < {int:yesterday}
				AND id_alert IN (SELECT id_alert FROM {db_prefix}alertspro_meta WHERE saved = {int:yes} OR priority = {int:yes})',
			array('now' => time(), 'no' => 0, 'yes' => 1, 'yesterday' => time() - 43200));
	// Forget about alerts that are gone.
	$request = $smcFunc['db_query']('', '
		SELECT p.id_alert
		FROM {db_prefix}alertspro_meta AS p
			LEFT JOIN {db_prefix}user_alerts AS a ON (a.id_alert = p.id_alert)
		WHERE a.id_alert IS NULL
		LIMIT {int:limit}', array('limit' => 5000));
	$gone = array();
	while ($row = $smcFunc['db_fetch_row']($request))
		$gone[] = (int) $row[0];
	$smcFunc['db_free_result']($request);
	foreach (array_chunk($gone, 500) as $ids)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}alertspro_meta WHERE id_alert IN ({array_int:ids})', array('ids' => $ids));
}
