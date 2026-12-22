<?php
/**
 * Auto Timezone 1.1.0 - the part every page loads.
 *
 * Reads the time zone the browser reported and, when allowed, uses it for every date and time the forum shows.
 * Hooks only; no core edits and no queries. Pages and settings are in AutoTimezonePages.php.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access...');

if (!defined('ATZ_VERSION'))
	define('ATZ_VERSION', '1.1.0');

/** The cookie the browser script writes. It carries the forum's own cookie name, so two forums on one domain never share it. */
function atz_cookie_name()
{
	global $cookiename;

	return (empty($cookiename) ? 'SMFCookie' : preg_replace('~[^A-Za-z0-9_]~', '_', $cookiename)) . '_atz';
}

/** Is this a real, named time zone that this server knows? */
function atz_valid($zone)
{
	static $known = array();

	if (!is_string($zone) || $zone === '' || strlen($zone) > 64 || !preg_match('~^[A-Za-z][A-Za-z0-9_+\-]*(?:/[A-Za-z0-9_+\-]+){0,2}$~D', $zone))
		return false;
	if (!isset($known[$zone]))
		$known[$zone] = @timezone_open($zone) !== false && in_array($zone, timezone_identifiers_list(DateTimeZone::ALL_WITH_BC), true);
	return $known[$zone];
}

/** The zone the browser reported, or '' when there is none or it makes no sense. */
function atz_detected()
{
	$name = atz_cookie_name();
	$zone = isset($_COOKIE[$name]) && is_string($_COOKIE[$name]) ? $_COOKIE[$name] : '';
	if ($zone === '' || atz_valid($zone))
		return $zone;
	// Browsers learn new names before some servers do.
	$older = array('Europe/Kyiv' => 'Europe/Kiev', 'America/Nuuk' => 'America/Godthab', 'America/Ciudad_Juarez' => 'America/Denver', 'Pacific/Kanton' => 'Pacific/Enderbury',
		'Asia/Qostanay' => 'Asia/Almaty', 'America/Coyhaique' => 'America/Punta_Arenas');
	return isset($older[$zone]) && atz_valid($older[$zone]) ? $older[$zone] : '';
}

/** Seconds a zone is ahead of UTC at this moment. */
function atz_offset($zone)
{
	$tz = @timezone_open($zone);
	return $tz ? $tz->getOffset(new DateTime('now')) : 0;
}

function atz_forum_zone()
{
	global $modSettings;

	return !empty($modSettings['default_timezone']) ? $modSettings['default_timezone'] : date_default_timezone_get();
}

/** Is automatic mode on for this visitor? Members' choices are theme options, which SMF has loaded by now. */
function atz_is_on()
{
	global $modSettings, $user_info, $options;

	if ($user_info['is_guest'])
		return !empty($modSettings['atz_guests']);
	$choice = isset($options['atz_mode']) ? (string) $options['atz_mode'] : '';
	return $choice === '1' || ($choice !== '0' && !empty($modSettings['atz_members_default']));
}

/** integrate_load_theme */
function atz_load_theme()
{
	global $modSettings, $user_info, $user_settings, $context, $boardurl;

	if (empty($modSettings['atz_enabled']) || !empty($user_info['possibly_robot']))
		return;

	$own = $user_info['atz_profile_timezone'] = !empty($user_info['timezone']) ? $user_info['timezone'] : atz_forum_zone();
	$zone = atz_detected();
	$on = atz_is_on();
	$user_info['atz_active'] = $on && $zone !== '';
	if ($user_info['atz_active'])
	{
		// timeformat() asks getUserTimezone(), which remembers its first answer for the rest of the page. Give it the browser's zone,
		// then put $user_settings back: it describes the account, not this device.
		$keep = $user_settings;
		if (!is_array($user_settings))
			$user_settings = array();
		$user_settings['id_member'] = (int) $user_info['id'];
		$user_settings['timezone'] = $zone;
		getUserTimezone();
		$user_settings = $keep;
		$user_info['timezone'] = $zone;
		$user_info['time_offset'] = (atz_offset($zone) - atz_offset(atz_forum_zone())) / 3600;
	}

	// The rest is for full pages.
	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	if (SMF === 'SSI' || isset($_REQUEST['xml']) || isset($_REQUEST['api']) || in_array($action, array('.xml', 'xmlhttp', 'dlattach', 'keepalive', 'jsoption', 'printpage', 'helpadmin', 'autotimezone'), true)
		|| empty($context['template_layers']) || !in_array('body', $context['template_layers'], true))
		return;
	$signup = $user_info['is_guest'] && !empty($modSettings['atz_register']) && in_array($action, array('signup', 'register', 'signup2', 'register2'), true);

	if ($signup || $on || !$user_info['is_guest'])
	{
		$path = (string) parse_url($boardurl, PHP_URL_PATH);
		$get = $_SERVER['REQUEST_METHOD'] === 'GET';
		addJavaScriptVar('atz_data', json_encode(array(
			'cookie' => atz_cookie_name(),
			'path' => rtrim($path, '/') . '/',
			// With automatic mode on: the zone this page was made in. If that turns out wrong, the script loads it once more.
			'shown' => $on && $get ? ($user_info['atz_active'] ? $zone : $own) : '',
			// The registration form, but not when it comes back with an error: then the choice is theirs.
			'signup' => $signup && !isset($_POST['regSubmit']) ? atz_forum_zone() : '',
		), JSON_HEX_TAG | JSON_HEX_AMP));
		loadJavaScriptFile('autotimezone.js', array('default_theme' => true, 'defer' => true, 'minimize' => true), 'smf_autotimezone');
	}

	if (!empty($modSettings['atz_footer']))
	{
		loadLanguage('AutoTimezone');
		$context['atz_footer'] = getUserTimezone();
		$context['template_layers'][] = 'atz_footer';
	}

	// "Your clock looks different", for members who have not switched automatic mode on.
	if ($user_info['is_guest'] || $on || empty($modSettings['atz_notice']) || $zone === '' || atz_offset($zone) === atz_offset($own)
		|| (isset($_COOKIE[atz_cookie_name() . 'd']) && $_COOKIE[atz_cookie_name() . 'd'] === $zone) || in_array($action, array('login', 'login2', 'logout'), true)
		|| ($action === 'profile' && isset($_REQUEST['area']) && $_REQUEST['area'] === 'autotimezone'))
		return;
	loadLanguage('AutoTimezone');
	loadTemplate('AutoTimezone');
	loadCSSFile('autotimezone.css', array('default_theme' => true, 'minimize' => true), 'smf_autotimezone');
	$context['atz_notice'] = array('detected' => $zone, 'profile' => $own, 'can_save' => allowedTo('profile_extra_own'));
	$context['template_layers'][] = 'atz_notice';
}

/** "Times are shown in ..." above the forum's footer (setting). */
function template_atz_footer_above()
{
}
function template_atz_footer_below()
{
	global $context, $txt, $scripturl, $user_info;

	$zone = '<strong>' . atz_name($context['atz_footer']) . '</strong>';
	if (!$user_info['is_guest'] && allowedTo('profile_extra_own'))
		$zone = '<a href="' . $scripturl . '?action=profile;area=autotimezone">' . $zone . '</a>';
	echo '
	<p class="centertext smalltext" id="atz_footer">', sprintf($txt['atz_footer_text'], $zone, date_format(date_create('now', timezone_open($context['atz_footer'])), 'P')), '</p>';
}

/** A zone as people read it: "America/New York". */
function atz_name($zone)
{
	return htmlspecialchars(strtr((string) $zone, '_', ' '), ENT_QUOTES, 'UTF-8');
}

/** integrate_actions */
function atz_actions(&$actions)
{
	$actions['autotimezone'] = array('AutoTimezonePages.php', 'atz_action');
}

/** integrate_profile_areas: right after "Look and Layout", where SMF's own time zone setting lives. */
function atz_profile_areas(&$profile_areas)
{
	global $txt, $modSettings;

	if (empty($modSettings['atz_enabled']) || !isset($profile_areas['edit_profile']['areas']))
		return;
	loadLanguage('AutoTimezone');
	$new = array();
	foreach ($profile_areas['edit_profile']['areas'] + array('' => null) as $id => $area)
	{
		if ($id !== '')
			$new[$id] = $area;
		if (($id === 'theme' || $id === '') && !isset($new['autotimezone']))
			$new['autotimezone'] = array(
				'label' => $txt['atz_title'],
				'file' => 'AutoTimezonePages.php',
				'function' => 'atz_profile_area',
				'icon' => 'time_online',
				'permission' => array('own' => array('profile_extra_any', 'profile_extra_own'), 'any' => array('profile_extra_any')),
			);
	}
	$profile_areas['edit_profile']['areas'] = $new;
}

/** integrate_register: give new accounts the zone their browser reported. */
function atz_register(&$regOptions, &$theme_vars, &$knownInts, &$knownFloats)
{
	global $modSettings, $sourcedir;

	// An admin registering somebody else: the admin's clock is no guide. And a zone chosen on the form always counts.
	if (empty($modSettings['atz_enabled']) || empty($modSettings['atz_register']) || (isset($regOptions['interface']) && $regOptions['interface'] === 'admin')
		|| !empty($regOptions['extra_register_vars']['timezone']) || atz_detected() === '')
		return;
	require_once($sourcedir . '/AutoTimezonePages.php');
	$regOptions['register_vars']['timezone'] = atz_canonical(atz_detected());
}

/** integrate_admin_areas */
function atz_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('AutoTimezone');
	$admin_areas['config']['areas']['modsettings']['subsections']['autotimezone'] = array($txt['atz_title']);
}

/** integrate_modify_modifications */
function atz_modify_modifications(&$subActions)
{
	global $context, $txt, $sourcedir;

	require_once($sourcedir . '/AutoTimezonePages.php');
	$subActions['autotimezone'] = 'atz_settings';
	if (isset($context['admin_menu_name']))
	{
		loadLanguage('AutoTimezone');
		$context[$context['admin_menu_name']]['tab_data']['tabs']['autotimezone'] = array('label' => $txt['atz_title'], 'description' => $txt['atz_admin_desc']);
	}
}

/** integrate_credits */
function atz_credits()
{
	global $context, $txt;

	loadLanguage('AutoTimezone');
	$context['copyrights']['mods'][] = sprintf($txt['atz_credits'], ATZ_VERSION);
}
