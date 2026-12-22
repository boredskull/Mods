<?php
/**
 * MenuPro 1.3.0 for SMF 2.1: the part that runs on every page.
 * The published menu comes along with the forum's settings, so visitors cost no query and need no cache.
 * MenuProMenu.php builds the menu and is only loaded when there is one; the rest is for the admin page.
 *
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access.');

class MenuPro
{
	const VERSION = '1.3.0';

	/** integrate_modify_modifications */
	public static function modSettings(&$actions)
	{
		global $context, $txt, $sourcedir;
		require_once $sourcedir . '/MenuProAdmin.php';
		loadLanguage('MenuPro', 'english', false);
		loadLanguage('MenuPro', '', false);
		$actions['menupro'] = 'menuProAdmin';
		if (isset($context['admin_menu_name']))
			$context[$context['admin_menu_name']]['tab_data']['tabs']['menupro'] = array('label' => $txt['mp_name'], 'description' => $txt['mp_intro']);
	}

	/** integrate_admin_areas */
	public static function adminTab(&$areas)
	{
		global $txt;
		loadLanguage('MenuPro', 'english', false);
		loadLanguage('MenuPro', '', false);
		if (isset($areas['config']['areas']['modsettings']))
			$areas['config']['areas']['modsettings']['subsections']['menupro'] = array($txt['mp_name']);
	}

	public static function credits()
	{
		global $context, $txt;
		loadLanguage('MenuPro', 'english', false);
		loadLanguage('MenuPro', '', false);
		$context['credits_modifications'][] = sprintf($txt['menupro_credits'], self::VERSION);
	}

	/** integrate_menu_buttons: only the admin page needs to know every button that SMF and other mods have registered. */
	public static function captureButtons(&$buttons)
	{
		global $context;
		if (!empty($context['mp_page']))
			// Keep the reference until all menu-button callbacks have finished.
			$context['mp_registered_buttons'] = &$buttons;
	}

	/** An administrator looking at the draft on the forum. */
	public static function previewing()
	{
		return !empty($_SESSION['mp_preview']) && allowedTo('admin_forum');
	}

	/** integrate_theme_context: SMF has its menu ready for this visitor. */
	public static function themeContext()
	{
		global $context, $modSettings, $scripturl, $user_info, $txt, $sourcedir;
		if (!isset($context['menu_buttons']) || !is_array($context['menu_buttons']))
			return;
		if (!empty($context['mp_page']))
			menuProCapture();
		$preview = self::previewing();
		if (!$preview && empty($modSettings['mp_live']))
			return;
		require_once $sourcedir . '/MenuProMenu.php';
		if ($preview)
		{
			require_once $sourcedir . '/MenuProStore.php';
			$menu = MenuProStore::compile(MenuProStore::draft());
		}
		else
			$menu = json_decode($modSettings['mp_live'], true);
		if (is_array($menu))
			MenuProMenu::show($context['menu_buttons'], $menu);

		// While previewing, a first tab says so and leads back out.
		if ($preview)
		{
			loadLanguage('MenuPro', 'english', false);
			loadLanguage('MenuPro', '', false);
			$context['menu_buttons'] = array('mp_preview' => array('title' => $txt['mp_preview_exit'],
				'href' => $scripturl . '?action=admin;area=modsettings;sa=menupro;mp_preview=0;' . $context['session_var'] . '=' . $context['session_id'],
				'icon' => '<span class="main_icons warning"></span>', 'show' => true, 'active_button' => false, 'sub_buttons' => array())) + $context['menu_buttons'];
		}
	}
}
