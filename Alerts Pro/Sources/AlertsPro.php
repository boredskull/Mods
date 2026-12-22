<?php
/**
 * Alerts Pro: the little that every page needs. The rest is in AlertsPro-Centre.php and AlertsPro-Admin.php.
 *
 * @package AlertsPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
// SPDX-License-Identifier: ISC
if (!defined('SMF')) die('No direct access...');

define('ALERTSPRO_VERSION', '1.2.0');

function alertspro_actions(&$actions)
{
	global $modSettings;
	if (!empty($modSettings['alertspro_enabled']))
		$actions['alertspro'] = array('AlertsPro-Centre.php', 'alertspro_main');
}

/**
 * "Anything new?" is asked over and over and the answer is nearly always no. Say so before SMF
 * loads its theme. Anything else goes through SMF's normal route.
 */
function alertspro_pre_load_theme()
{
	global $modSettings, $user_info, $board_info, $maintenance, $smcFunc;
	if (!isset($_GET['action'], $_GET['sa']) || $_GET['action'] !== 'alertspro' || $_GET['sa'] !== 'poll' || SMF === 'SSI' || !empty($maintenance))
		return;
	// SMF can load the theme once before it knows who this is.
	if (!isset($board_info) || empty($user_info['id']) || empty($modSettings['alertspro_enabled']) || empty($modSettings['alertspro_live']))
		return;
	// Bans are SMF's to check when something about them has changed.
	$ban = $_SESSION['ban'] ?? array();
	if (empty($user_info['is_admin']) && (empty($ban['last_checked']) || isset($ban['cannot_access']) || $ban['last_checked'] < (int) ($modSettings['banLastUpdated'] ?? 0)
		|| $ban['id_member'] != $user_info['id'] || $ban['ip'] != $user_info['ip'] || $ban['ip2'] != $user_info['ip2']))
		return;
	$last = isset($_GET['last']) ? (int) $_GET['last'] : 0;
	if ($last < 1)
		return;
	$request = $smcFunc['db_query']('', '
		SELECT id_alert
		FROM {db_prefix}user_alerts
		WHERE id_member = {int:member} AND id_alert > {int:last} AND is_read = {int:no}
		LIMIT 1',
		array('member' => $user_info['id'], 'last' => $last, 'no' => 0));
	$news = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	if (!$news)
		alertspro_json(array('latest' => $last, 'unread' => (int) $user_info['alerts']));
}

/** Requests made by a page that is already open aren't page views, and don't move people around Who's Online. */
function alertspro_pre_log_stats(&$no_stat_actions)
{
	global $modSettings, $user_info, $maintenance, $sourcedir;
	if (empty($modSettings['alertspro_enabled']))
		return;
	$no_stat_actions['alertspro'] = array('sa' => array('poll', 'popup', 'ajax'));

	// The header dropdown. alerts.js asks for the same page with ?counter= and needs SMF's own version.
	if (empty($modSettings['alertspro_dropdown']) || empty($user_info['id']) || !empty($maintenance) || isset($_REQUEST['counter'])
		|| ($_REQUEST['action'] ?? '') !== 'profile' || ($_REQUEST['area'] ?? '') !== 'alerts_popup'
		|| (isset($_REQUEST['u']) && (int) $_REQUEST['u'] !== (int) $user_info['id']))
		return;
	require_once($sourcedir . '/AlertsPro-Centre.php');
	alertspro_popup();
	obExit();
}

function alertspro_theme()
{
	global $user_info, $modSettings, $context, $scripturl;
	if (empty($modSettings['alertspro_enabled']) || empty($user_info['id']))
		return;
	loadCSSFile('alertspro.css', array('default_theme' => true, 'minimize' => true), 'alertspro');
	loadJavaScriptFile('alertspro.js', array('default_theme' => true, 'defer' => true, 'minimize' => true), 'alertspro');
	if (!empty($modSettings['alertspro_accent']) && preg_match('/^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/iD', $modSettings['alertspro_accent']))
		addInlineCss(':root{--ap-accent:' . $modSettings['alertspro_accent'] . '}');
	// Not deferred: SMF holds deferred inline code back until after alertspro.js has run.
	addInlineJavaScript('window.alertsProConfig = ' . json_encode(array(
		'url' => $scripturl . '?action=alertspro',
		'dropdown' => !empty($modSettings['alertspro_dropdown']),
		'live' => !empty($modSettings['alertspro_live']),
		'poll' => max(30, min(300, (int) ($modSettings['alertspro_poll_seconds'] ?? 60))) * 1000,
		'member' => (int) $user_info['id'],
		'sessVar' => $context['session_var'] ?? '',
		'sessId' => $context['session_id'] ?? '',
	), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';', false);
}

function alertspro_json($data, $status = 200)
{
	while (ob_get_level() > 0)
		@ob_end_clean();
	http_response_code($status);
	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: private, no-store');
	header('X-Content-Type-Options: nosniff');
	echo json_encode($data);
	exit;
}
