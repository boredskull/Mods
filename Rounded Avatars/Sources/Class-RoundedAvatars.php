<?php
/**
 * Rounded Avatars for SMF 2.1
 * The rule that rounds the avatars, and the settings page.
 *
 * @package RoundedAvatars
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 *
 * @version 1.0.1
 */

if (!defined('SMF'))
	die('No direct access...');

class RoundedAvatars
{
	const VERSION = '1.0.1';

	/** @var array What each setting is until an admin saves the page. */
	const DEFAULTS = array(
		'rounded_avatars_enabled' => 1,
		'rounded_avatars_unit' => 'px',
		'rounded_avatars_size' => 12,
		'rounded_avatars_square' => 0,
	);

	/**
	 * @var array The largest size for each unit. 50% is already a full circle.
	 */
	const MAX = array('px' => 100, 'percent' => 50);

	/**
	 * integrate_load_theme: one short rule, added to the page itself so there
	 * is no extra file to load.
	 */
	public static function loadTheme()
	{
		self::fillDefaults();

		$css = self::css();

		if ($css !== '')
			addInlineCss($css);
	}

	/**
	 * Fill in the defaults for anything that has not been saved yet.
	 */
	private static function fillDefaults()
	{
		global $modSettings;

		foreach (self::DEFAULTS as $name => $value)
			if (!isset($modSettings[$name]))
				$modSettings[$name] = $value;
	}

	/**
	 * The rule for the current settings.
	 *
	 * @return string The CSS, or an empty string if the mod is switched off.
	 */
	private static function css()
	{
		global $modSettings;

		if (empty($modSettings['rounded_avatars_enabled']))
			return '';

		$unit = self::unit($modSettings['rounded_avatars_unit']);
		$size = self::clamp($modSettings['rounded_avatars_size'], $unit);

		// Themes often round avatars themselves, so this has to win over
		// theirs.
		$css = 'border-radius: ' . $size . ($unit === 'percent' ? '%' : 'px') . ' !important;';

		if (!empty($modSettings['rounded_avatars_square']))
		{
			$css .= ' aspect-ratio: 1; object-fit: cover;';

			// SMF caps the width and height separately. Unequal caps would
			// squash a square, so use the smaller for both.
			$limits = self::limits();

			if (count($limits) == 2 && $limits[0] != $limits[1] && isset($modSettings['avatar_action_too_large']) && $modSettings['avatar_action_too_large'] == 'option_css_resize')
				$css .= ' max-width: ' . min($limits) . 'px !important; max-height: ' . min($limits) . 'px !important;';
		}

		// The class is there twice to outrank SMF's own rule for the caps,
		// which comes later on the page.
		// The second part is the picture shown while choosing an avatar.
		return 'img.avatar.avatar, .edit_avatar_img > img { ' . $css . ' }';
	}

	/**
	 * @return array The largest width and height this forum allows. A limit of
	 * 0, for none, is left out.
	 */
	private static function limits()
	{
		global $modSettings;

		return array_values(array_filter(array(
			(int) ($modSettings['avatar_max_width_external'] ?? 0),
			(int) ($modSettings['avatar_max_height_external'] ?? 0),
		)));
	}

	/**
	 * @param mixed $unit
	 * @return string Either px or percent
	 */
	private static function unit($unit)
	{
		return is_string($unit) && isset(self::MAX[$unit]) ? $unit : 'px';
	}

	/**
	 * @param mixed $size
	 * @param string $unit
	 * @return int The size, kept within what the unit allows
	 */
	private static function clamp($size, $unit)
	{
		return max(0, min(self::MAX[$unit], is_scalar($size) ? (int) $size : 0));
	}

	/**
	 * integrate_admin_areas: a link in the Modification Settings menu.
	 *
	 * @param array $admin_areas
	 */
	public static function adminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('RoundedAvatars');
		$admin_areas['config']['areas']['modsettings']['subsections']['rounded_avatars'] = array($txt['rounded_avatars']);
	}

	/**
	 * integrate_modify_modifications: the settings page.
	 *
	 * @param array $subActions
	 */
	public static function modifications(&$subActions)
	{
		$subActions['rounded_avatars'] = 'RoundedAvatars::settings';
	}

	/**
	 * integrate_admin_search: lets the admin search find the settings.
	 *
	 * @param array $language_files
	 * @param array $include_files
	 * @param array $settings_search
	 */
	public static function adminSearch(&$language_files, &$include_files, &$settings_search)
	{
		$language_files[] = 'RoundedAvatars';
		$settings_search[] = array('RoundedAvatars::settings', 'area=modsettings;sa=rounded_avatars');
	}

	/**
	 * The settings page: Admin > Configuration > Modification Settings >
	 * Rounded Avatars.
	 *
	 * @param bool $return_config Whether to return the settings, for the admin
	 * search
	 * @return void|array
	 */
	public static function settings($return_config = false)
	{
		global $context, $modSettings, $scripturl, $txt;

		loadLanguage('RoundedAvatars');
		self::fillDefaults();

		$unit = self::unit($modSettings['rounded_avatars_unit']);

		$config_vars = array(
			array('check', 'rounded_avatars_enabled'),
			array('select', 'rounded_avatars_unit', array(
				'px' => $txt['rounded_avatars_unit_px'],
				'percent' => $txt['rounded_avatars_unit_percent'],
			), 'subtext' => $txt['rounded_avatars_unit_desc']),
			array('int', 'rounded_avatars_size', 'min' => 0, 'max' => self::MAX[$unit], 'subtext' => $txt['rounded_avatars_size_desc']),
			array('check', 'rounded_avatars_square', 'subtext' => $txt['rounded_avatars_square_desc']),
			array('callback', 'rounded_avatars_preview'),
		);

		if ($return_config)
			return $config_vars;

		$context['page_title'] = $txt['rounded_avatars'];
		$context['settings_title'] = $txt['rounded_avatars'];
		$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=rounded_avatars';

		if (isset($_GET['save']))
		{
			checkSession();

			// The largest size depends on the unit that is being saved, not on
			// the old one.
			$new_unit = self::unit(isset($_POST['rounded_avatars_unit']) ? $_POST['rounded_avatars_unit'] : '');
			$_POST['rounded_avatars_unit'] = $new_unit;
			$_POST['rounded_avatars_size'] = self::clamp(isset($_POST['rounded_avatars_size']) ? $_POST['rounded_avatars_size'] : 0, $new_unit);
			$config_vars[2]['max'] = self::MAX[$new_unit];

			saveDBSettings($config_vars);

			$_SESSION['adm-save'] = true;
			redirectexit('action=admin;area=modsettings;sa=rounded_avatars');
		}

		// The samples are drawn at the size this forum allows, within reason.
		// 0 means no limit.
		$limits = self::limits();
		$context['rounded_avatars'] = array(
			'max' => self::MAX,
			'post_size' => empty($limits) ? 65 : max(32, min(150, min($limits))),
		);

		loadTemplate('RoundedAvatars');
		loadCSSFile('rounded_avatars.css', array('default_theme' => true, 'minimize' => true), 'rounded_avatars');
		loadJavaScriptFile('rounded_avatars.js', array('default_theme' => true, 'defer' => true, 'minimize' => true), 'rounded_avatars');

		prepareDBSettingContext($config_vars);
	}

	/**
	 * integrate_credits
	 */
	public static function credits()
	{
		global $context, $txt;

		loadLanguage('RoundedAvatars');
		$context['copyrights']['mods'][] = sprintf($txt['rounded_avatars_credits'], self::VERSION);
	}
}

?>
