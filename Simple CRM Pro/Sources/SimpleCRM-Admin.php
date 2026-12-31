<?php
/**
 * Simple CRM Pro: the settings page.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Shows and saves the settings.
 */
function bscr_admin()
{
	global $context, $modSettings, $scripturl, $sourcedir, $txt;

	isAllowedTo('admin_forum');
	require_once($sourcedir . '/SimpleCRM.php');
	require_once($sourcedir . '/ManageServer.php');
	loadLanguage('SimpleCRM+ManageSettings');

	$config_vars = array(
		array('select', 'bscr_member_gone', array('bin' => $txt['bscr_gone_bin'], 'keep' => $txt['bscr_gone_keep'])),
	);

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=simplecrm');
	}

	$context['page_title'] = $txt['bscr_title'];
	$context['post_url'] = $scripturl . '?action=admin;area=simplecrm;save';
	$context['settings_title'] = $txt['bscr_title'];
	$context['settings_message'] = sprintf($txt['bscr_admin_help'], $scripturl . '?action=crm', $scripturl . '?action=admin;area=permissions');
	$context['sub_template'] = 'show_settings';
	prepareDBSettingContext($config_vars);
}
