<?php
/**
 * Codeberg Integration: the links above boards and topics, and its entries in the admin area and credits.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

/** The few words used outside the mod's own pages. A translation without the small file uses its full one. */
function bscb_menu_lang()
{
	global $settings, $txt, $user_info;

	if (isset($txt['bscb_title']))
		return;

	$language = $user_info['language'] ?? 'english';
	$file = $settings['default_theme_dir'] . '/languages/Codeberg%s.' . $language . '.php';
	loadLanguage($language !== 'english' && !is_file(sprintf($file, 'Menu')) && is_file(sprintf($file, '')) ? 'Codeberg' : 'CodebergMenu');
}

/** Links to the repositories above a board and its topics. No database queries. */
function bscb_panel()
{
	global $board, $context, $modSettings;

	if (empty($modSettings['bscb_enabled']) || empty($modSettings['bscb_panel']) || isset($_REQUEST['xml']) || empty($context['template_layers']))
		return;
	if (!empty($modSettings['bscb_board']) && (int) $board !== (int) $modSettings['bscb_board'])
		return;

	require_once(__DIR__ . '/Codeberg-Lib.php');
	if (!bscb_repos())
		return;

	bscb_menu_lang();
	loadTemplate('Codeberg');
	loadCSSFile('codeberg.css', array('default_theme' => true, 'minimize' => false, 'seed' => BSCB_VERSION), 'bscb');
	$context['template_layers'][] = 'bscb_panel';
}

function bscb_admin_areas(&$areas)
{
	global $txt;

	if (!isset($areas['config']['areas']['modsettings']))
		return;

	bscb_menu_lang();
	$areas['config']['areas']['modsettings']['subsections']['codeberg'] = array($txt['bscb_title']);
}

function bscb_modify_modifications(&$subActions)
{
	$subActions['codeberg'] = 'bscb_admin';
}

function bscb_admin()
{
	require_once(__DIR__ . '/Codeberg-Admin.php');
	bscb_admin_page();
}

/** The task's name and description on the Scheduled Tasks page. */
function bscb_scheduled_tasks()
{
	bscb_menu_lang();
}

function bscb_credits()
{
	global $context, $txt;

	require_once(__DIR__ . '/Codeberg.php');
	bscb_menu_lang();
	$context['credits_modifications'][] = sprintf($txt['bscb_credits'], BSCB_VERSION);
}
