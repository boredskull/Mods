<?php
/**
 * Salesforce Integration: the admin pages.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Picks the admin page to show.
 */
function bssf_admin()
{
	global $context, $sourcedir, $txt;

	isAllowedTo('bssf_manage');
	require_once($sourcedir . '/Salesforce.php');
	loadLanguage('Salesforce');

	$pages = array(
		'overview' => 'bssf_admin_overview',
		'settings' => 'bssf_admin_settings',
	);
	$page = isset($_REQUEST['sa'], $pages[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'overview';

	$context['page_title'] = $txt['bssf_title'];
	$context['sub_action'] = $page;
	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['bssf_title'],
		'description' => $txt['bssf_' . $page . '_desc'],
	);

	$pages[$page]();
}

/**
 * Shows where the integration stands and what the server is missing.
 */
function bssf_admin_overview()
{
	global $context;

	$context['bssf_status'] = bssf_status();
	$context['bssf_requirements'] = bssf_requirements();

	loadTemplate('SalesforceAdmin');
	loadCSSFile('salesforce.css', array('default_theme' => true, 'minimize' => false, 'seed' => BSSF_VERSION), 'bssf');
	$context['sub_template'] = 'bssf_overview';
}

/**
 * Shows and saves the settings.
 */
function bssf_admin_settings()
{
	global $context, $scripturl, $sourcedir, $txt;

	require_once($sourcedir . '/ManageServer.php');

	// Without what it needs, it can be switched off but not on.
	$supported = bssf_supported();
	$config_vars = array(
		array('check', 'bssf_enabled', 'subtext' => $txt['bssf_enabled_help'], 'disabled' => !$supported),
	);

	if (isset($_GET['save']))
	{
		checkSession();
		if (!$supported)
			unset($_POST['bssf_enabled']);

		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=salesforce;sa=settings');
	}

	$context['post_url'] = $scripturl . '?action=admin;area=salesforce;sa=settings;save';
	$context['settings_title'] = $txt['settings'];
	if (!$supported)
		$context['settings_message'] = array('label' => $txt['bssf_status_unsupported_help'], 'tag' => 'div', 'class' => 'errorbox');
	$context['sub_template'] = 'show_settings';
	prepareDBSettingContext($config_vars);
}
