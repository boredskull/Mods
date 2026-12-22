<?php

/**
 * Topic Peek for SMF 2.1
 *
 * The settings page, the member's own switch and the credits line.
 *
 * @package TopicPeek
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * integrate_theme_options: the member's on/off switch in Profile > Look and Layout.
 */
function topicpeek_theme_options()
{
	global $context, $txt, $modSettings;

	if (empty($modSettings['topicpeek_enabled']))
		return;

	topicpeek_load_language();

	$context['theme_options'][] = $txt['topicpeek_title'];
	$context['theme_options'][] = array(
		'id' => 'topicpeek_disable',
		'label' => $txt['topicpeek_member_disable'],
		'default' => true,
	);
}

/**
 * integrate_admin_areas: adds the Topic Peek tab under Configuration > Modification Settings.
 *
 * @param array $admin_areas
 */
function topicpeek_admin_areas(&$admin_areas)
{
	global $txt;

	topicpeek_load_language();

	$admin_areas['config']['areas']['modsettings']['subsections']['topicpeek'] = array($txt['topicpeek_title']);
}

/**
 * integrate_modify_modifications: the settings page itself.
 *
 * @param array $subActions
 */
function topicpeek_modify_modifications(&$subActions)
{
	$subActions['topicpeek'] = 'topicpeek_settings';
}

/**
 * The settings page.
 *
 * @param bool $return_config
 * @return void|array
 */
function topicpeek_settings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;

	topicpeek_load_language();

	$config_vars = array(
		array('check', 'topicpeek_enabled'),
		array('check', 'topicpeek_guests'),
		'',
		array('select', 'topicpeek_button', array(
			'hover' => $txt['topicpeek_button_hover'],
			'always' => $txt['topicpeek_button_always'],
		)),
		array('select', 'topicpeek_side', array(
			'right' => $txt['topicpeek_side_right'],
			'left' => $txt['topicpeek_side_left'],
			'centre' => $txt['topicpeek_side_centre'],
		)),
		'',
		array('select', 'topicpeek_start', array(
			'first' => $txt['topicpeek_start_first'],
			'unread' => $txt['topicpeek_start_unread'],
		)),
		array('check', 'topicpeek_last'),
		array('check', 'topicpeek_tools'),
		array('check', 'topicpeek_show_attachments'),
		array('check', 'topicpeek_unread'),
		array('boards', 'topicpeek_exclude_boards'),
	);

	if ($return_config)
		return $config_vars;

	require_once($sourcedir . '/ManageServer.php');

	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=topicpeek';
	$context['settings_title'] = $txt['topicpeek_title'];
	$context[$context['admin_menu_name']]['tab_data']['description'] = $txt['topicpeek_admin_desc'];

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=topicpeek');
	}

	prepareDBSettingContext($config_vars);
}

/**
 * integrate_credits: the line on the credits page.
 */
function topicpeek_credits()
{
	global $context, $txt;

	topicpeek_load_language();

	$context['copyrights']['mods'][] = sprintf($txt['topicpeek_credits'], TOPICPEEK_VERSION);
}
