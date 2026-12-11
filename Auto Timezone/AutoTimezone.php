<?php
/**
 * Auto Timezone
 *
 * Detects the visitor's browser time zone and, when allowed, uses it for
 * every date and time the forum shows. Hook-based; no core edits.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0
 */

if (!defined('SMF'))
	die('No direct access...');

define('ATZ_VERSION', '1.0.0');

/**
 * Name of the cookie the browser script writes. Prefixed with the forum's
 * own cookie name so two forums on one domain never share it.
 */
function atz_cookie_name()
{
	global $cookiename;

	return (empty($cookiename) ? 'SMFCookie' : preg_replace('~[^A-Za-z0-9_]~', '_', $cookiename)) . '_atz';
}

/**
 * Is this a real, named PHP time zone? Offsets and abbreviations are refused.
 */
function atz_valid($zone)
{
	static $zones = null;

	if (!is_string($zone) || $zone === '' || strlen($zone) > 64 || !preg_match('~^[A-Za-z][A-Za-z0-9_+\-]*(?:/[A-Za-z0-9_+\-]+){0,2}$~', $zone))
		return false;

	if ($zones === null)
		$zones = array_flip(timezone_identifiers_list(DateTimeZone::ALL_WITH_BC));

	return isset($zones[$zone]);
}

/**
 * The zone the browser reported, or '' when there is none or it is invalid.
 */
function atz_detected()
{
	$name = atz_cookie_name();

	if (!isset($_COOKIE[$name]))
		return '';

	$zone = (string) $_COOKIE[$name];

	return atz_valid($zone) ? $zone : '';
}

/**
 * Current UTC offset of a zone in seconds.
 */
function atz_offset($zone)
{
	try
	{
		return (new DateTimeZone($zone))->getOffset(new DateTimeImmutable('now'));
	}
	catch (Exception $e)
	{
		return 0;
	}
}

/**
 * The forum's base time zone.
 */
function atz_forum_zone()
{
	global $modSettings;

	return !empty($modSettings['default_timezone']) && atz_valid($modSettings['default_timezone']) ? $modSettings['default_timezone'] : date_default_timezone_get();
}

/**
 * Map any zone to the identifier SMF lists for the same clock rules
 * (e.g. Australia/Sydney -> Australia/Melbourne), so core profile and
 * registration screens accept it. Falls back to the zone itself.
 */
function atz_canonical($zone)
{
	if (!atz_valid($zone))
		return '';

	$list = smf_list_timezones();
	if (isset($list[$zone]))
		return $zone;

	$now = time();
	$later = strtotime('+1 year', $now);
	$want = serialize(timezone_transitions_get(timezone_open($zone), $now, $later));

	$region = strtok($zone, '/');
	$matches = array();
	foreach ($list as $tzid => $label)
	{
		if (!is_string($tzid) || $tzid === 'UTC' || !atz_valid($tzid))
			continue;

		if (serialize(timezone_transitions_get(timezone_open($tzid), $now, $later)) === $want)
			$matches[] = $tzid;
	}

	// Prefer the same region (Australia/Sydney -> Australia/Melbourne), then anything not in Antarctica.
	foreach ($matches as $tzid)
		if (strtok($tzid, '/') === $region)
			return $tzid;
	foreach ($matches as $tzid)
		if (strpos($tzid, 'Antarctica/') !== 0)
			return $tzid;

	return empty($matches) ? $zone : $matches[0];
}

/**
 * A member's stored mode: 'on', 'off' or 'default' (no choice made yet).
 */
function atz_member_choice($id_member)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT value
		FROM {db_prefix}themes
		WHERE id_member = {int:member}
			AND id_theme = {int:theme}
			AND variable = {string:var}',
		array(
			'member' => (int) $id_member,
			'theme' => 1,
			'var' => 'atz_mode',
		)
	);
	$row = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	if (empty($row))
		return 'default';

	return $row[0] === '1' ? 'on' : 'off';
}

/**
 * Whether automatic mode is in effect for a member, with the choice cached
 * in the session (refreshed every 5 minutes) so normal page views cost no query.
 */
function atz_member_active($id_member)
{
	global $modSettings;

	$id_member = (int) $id_member;
	if (empty($id_member))
		return false;

	if (!isset($_SESSION['atz_mode'][$id_member]) || $_SESSION['atz_mode'][$id_member]['t'] < time() - 300)
		$_SESSION['atz_mode'][$id_member] = array('c' => atz_member_choice($id_member), 't' => time());

	$choice = $_SESSION['atz_mode'][$id_member]['c'];

	return $choice === 'on' || ($choice === 'default' && !empty($modSettings['atz_members_default']));
}

/**
 * Store a member's choice.
 */
function atz_set_choice($id_member, $choice)
{
	global $smcFunc, $user_info;

	$id_member = (int) $id_member;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}themes
		WHERE id_member = {int:member}
			AND id_theme = {int:theme}
			AND variable = {string:var}',
		array(
			'member' => $id_member,
			'theme' => 1,
			'var' => 'atz_mode',
		)
	);

	if ($choice === 'on' || $choice === 'off')
		$smcFunc['db_insert']('replace',
			'{db_prefix}themes',
			array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string-65534'),
			array($id_member, 1, 'atz_mode', $choice === 'on' ? '1' : '0'),
			array('id_member', 'id_theme', 'variable')
		);

	// Our own session sees the change straight away.
	if ($id_member == $user_info['id'])
		$_SESSION['atz_mode'][$id_member] = array('c' => $choice, 't' => time());

	// SMF may hold a copy of this member's settings with the overridden zone in it.
	cache_put_data('user_settings-' . $id_member, null, 60);
	cache_put_data('theme_settings-1:' . $id_member, null, 60);
}

/**
 * integrate_user_info: swap in the browser zone when allowed.
 *
 * Core SMF 2.1 reads the zone for every timeformat() call from
 * $user_settings via getUserTimezone(), so that is where it must go.
 */
function atz_user()
{
	global $user_info, $user_settings, $modSettings;

	if (empty($modSettings['atz_enabled']))
		return;

	$user_info['atz_active'] = false;
	$user_info['atz_profile_timezone'] = isset($user_info['timezone']) ? $user_info['timezone'] : atz_forum_zone();

	$zone = atz_detected();
	if ($zone === '')
		return;

	if (!empty($user_info['is_guest']))
	{
		if (empty($modSettings['atz_guests']) || !empty($user_info['possibly_robot']))
			return;

		// getUserTimezone() only trusts $user_settings when the id matches.
		if (!is_array($user_settings))
			$user_settings = array();
		$user_settings['id_member'] = 0;
	}
	elseif (!atz_member_active($user_info['id']))
		return;

	$offset = (atz_offset($zone) - atz_offset(atz_forum_zone())) / 3600;

	$user_settings['timezone'] = $user_info['timezone'] = $zone;
	$user_settings['time_offset'] = $user_info['time_offset'] = $offset;
	$user_info['atz_active'] = true;
}

/**
 * integrate_load_theme: load the detector script and, when it applies,
 * the "your clock looks different" notice.
 */
function atz_load_theme()
{
	global $modSettings, $user_info, $context, $boardurl;

	if (empty($modSettings['atz_enabled']) || !empty($user_info['possibly_robot']))
		return;

	$action = isset($_REQUEST['action']) ? (string) $_REQUEST['action'] : '';
	$is_reg = in_array($action, array('signup', 'register', 'signup2', 'register2'));

	if (!empty($user_info['is_guest']) && empty($modSettings['atz_guests']) && !($is_reg && !empty($modSettings['atz_register'])))
		return;

	$path = parse_url($boardurl, PHP_URL_PATH);
	$path = empty($path) ? '/' : rtrim($path, '/') . '/';

	addJavaScriptVar('atz_cookie', atz_cookie_name(), true);
	addJavaScriptVar('atz_path', $path, true);
	loadJavaScriptFile('autotimezone.js', array('default_theme' => true, 'defer' => true, 'minimize' => true), 'smf_autotimezone');

	// The notice is for members who have not switched automatic mode on.
	if (!empty($user_info['is_guest']) || !empty($user_info['atz_active']) || empty($modSettings['atz_notice']))
		return;

	if (isset($_REQUEST['xml']) || isset($_REQUEST['api']) || in_array($action, array('autotimezone', 'login', 'login2', 'logout', 'keepalive', 'dlattach', 'printpage', 'jsoption', 'xmlhttp', '.xml')))
		return;

	// Already on the Auto Timezone profile page.
	if ($action === 'profile' && isset($_REQUEST['area']) && $_REQUEST['area'] === 'autotimezone')
		return;

	$zone = atz_detected();
	if ($zone === '')
		return;

	$profile_zone = $user_info['atz_profile_timezone'];
	if (atz_offset($zone) === atz_offset($profile_zone))
		return;

	$dismissed = isset($_COOKIE[atz_cookie_name() . 'd']) ? (string) $_COOKIE[atz_cookie_name() . 'd'] : '';
	if ($dismissed === $zone)
		return;

	if (!isset($context['template_layers']) || !in_array('body', $context['template_layers']))
		return;

	loadLanguage('AutoTimezone');
	loadTemplate('AutoTimezone');
	loadCSSFile('autotimezone.css', array('default_theme' => true, 'minimize' => true), 'smf_autotimezone');

	$context['atz_notice'] = array(
		'detected' => $zone,
		'profile' => $profile_zone,
		'detected_time' => atz_local_time($zone),
		'profile_time' => atz_local_time($profile_zone),
	);
	$context['template_layers'][] = 'atz_notice';
}

/**
 * Wall-clock time in a zone, in the viewer's chosen time format.
 */
function atz_local_time($zone)
{
	return timeformat(time(), false, $zone);
}

/**
 * integrate_actions
 */
function atz_actions(&$actions)
{
	$actions['autotimezone'] = array('AutoTimezone.php', 'atz_action');
}

/**
 * action=autotimezone: one-click buttons from the notice.
 */
function atz_action()
{
	global $modSettings, $user_info, $boardurl, $scripturl;

	is_not_guest();

	if (empty($modSettings['atz_enabled']))
		redirectexit();

	$sa = isset($_GET['sa']) ? (string) $_GET['sa'] : '';

	// Anything without a known sub-action goes to the profile page.
	if (!in_array($sa, array('enable', 'save', 'dismiss')))
		redirectexit('action=profile;area=autotimezone');

	checkSession('get');

	$zone = atz_detected();

	if ($sa === 'enable')
		atz_set_choice($user_info['id'], 'on');
	elseif ($sa === 'save' && $zone !== '' && allowedTo(array('profile_extra_own', 'profile_extra_any')))
	{
		require_once(dirname(__FILE__) . '/Subs-Members.php');
		updateMemberData($user_info['id'], array('timezone' => atz_canonical($zone)));
	}
	elseif ($sa === 'dismiss' && $zone !== '')
	{
		require_once(dirname(__FILE__) . '/Subs-Auth.php');
		$path = parse_url($boardurl, PHP_URL_PATH);
		smf_setcookie(atz_cookie_name() . 'd', $zone, time() + 30 * 86400, empty($path) ? '/' : rtrim($path, '/') . '/');
	}

	// Back to where they were, if that was on this forum.
	$back = isset($_SESSION['old_url']) ? (string) $_SESSION['old_url'] : '';
	if ($back !== '' && strpos($back, $boardurl) === 0 && strpos($back, 'action=autotimezone') === false)
		redirectexit($back);

	redirectexit();
}

/**
 * integrate_profile_areas
 */
function atz_profile_areas(&$profile_areas)
{
	global $txt, $modSettings;

	if (empty($modSettings['atz_enabled']) || !isset($profile_areas['edit_profile']['areas']))
		return;

	loadLanguage('AutoTimezone');

	$new = array(
		'autotimezone' => array(
			'label' => $txt['atz_title'],
			'file' => 'AutoTimezone.php',
			'function' => 'atz_profile_area',
			'icon' => 'time_online',
			'permission' => array(
				'own' => array('profile_extra_any', 'profile_extra_own'),
				'any' => array('profile_extra_any'),
			),
		),
	);

	// Sit right after "Look and Layout", where the core time zone setting lives.
	$areas = $profile_areas['edit_profile']['areas'];
	$pos = array_search('theme', array_keys($areas));
	$profile_areas['edit_profile']['areas'] = $pos === false
		? array_merge($areas, $new)
		: array_merge(array_slice($areas, 0, $pos + 1, true), $new, array_slice($areas, $pos + 1, null, true));
}

/**
 * Profile > Modify Profile > Auto Timezone
 */
function atz_profile_area($memID)
{
	global $context, $txt, $scripturl, $user_info, $user_profile, $modSettings, $smcFunc;

	loadLanguage('AutoTimezone');
	loadTemplate('AutoTimezone');
	loadCSSFile('autotimezone.css', array('default_theme' => true, 'minimize' => true), 'smf_autotimezone');

	$is_owner = $memID == $user_info['id'];

	if (isset($_POST['atz_save']))
	{
		checkSession('post');
		validateToken('atz_profile_' . $memID, 'post');

		$choice = isset($_POST['atz_mode']) && in_array($_POST['atz_mode'], array('on', 'off', 'default'), true) ? $_POST['atz_mode'] : 'default';
		atz_set_choice($memID, $choice);

		if ($is_owner && !empty($_POST['atz_copy']) && atz_detected() !== '')
		{
			require_once(dirname(__FILE__) . '/Subs-Members.php');
			updateMemberData($memID, array('timezone' => atz_canonical(atz_detected())));
		}

		$_SESSION['atz_saved'] = true;
		redirectexit('action=profile;' . ($is_owner ? '' : 'u=' . $memID . ';') . 'area=autotimezone');
	}

	// Saved zone straight from the database: $user_settings may hold the override.
	$request = $smcFunc['db_query']('', '
		SELECT timezone
		FROM {db_prefix}members
		WHERE id_member = {int:member}',
		array('member' => (int) $memID)
	);
	list ($saved) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	if (!atz_valid((string) $saved))
		$saved = atz_forum_zone();

	$choice = atz_member_choice($memID);
	$detected = $is_owner ? atz_detected() : '';
	$active = $choice === 'on' || ($choice === 'default' && !empty($modSettings['atz_members_default']));

	$context['atz'] = array(
		'member' => $memID,
		'is_owner' => $is_owner,
		'name' => isset($user_profile[$memID]['real_name']) ? $user_profile[$memID]['real_name'] : '',
		'choice' => $choice,
		'default_on' => !empty($modSettings['atz_members_default']),
		'active' => $active,
		'saved' => $saved,
		'detected' => $detected,
		'in_use' => $active && $detected !== '' ? $detected : $saved,
		'differs' => $detected !== '' && atz_offset($detected) !== atz_offset($saved),
		'forum' => atz_forum_zone(),
		'saved_ok' => !empty($_SESSION['atz_saved']),
		'url' => $scripturl . '?action=profile;' . ($is_owner ? '' : 'u=' . $memID . ';') . 'area=autotimezone',
		'theme_url' => $scripturl . '?action=profile;' . ($is_owner ? '' : 'u=' . $memID . ';') . 'area=theme',
		'can_copy' => $is_owner,
	);
	unset($_SESSION['atz_saved']);

	createToken('atz_profile_' . $memID, 'post');

	$context['page_desc'] = $txt['atz_profile_desc'];
	$context['sub_template'] = 'atz_profile';
	$context['page_title'] = $txt['profile'] . ' - ' . $txt['atz_title'];
}

/**
 * integrate_register: give new accounts the zone their browser reported.
 */
function atz_register(&$regOptions, &$theme_vars, &$knownInts, &$knownFloats)
{
	global $modSettings;

	if (empty($modSettings['atz_enabled']) || empty($modSettings['atz_register']))
		return;

	// An admin registering someone else: the admin's clock is no guide.
	if (isset($regOptions['interface']) && $regOptions['interface'] === 'admin')
		return;

	// The member picked a zone on the form themselves.
	if (!empty($regOptions['extra_register_vars']['timezone']))
		return;

	$zone = atz_canonical(atz_detected());
	if ($zone === '')
		return;

	$regOptions['register_vars']['timezone'] = $zone;
}

/**
 * integrate_admin_areas
 */
function atz_admin_areas(&$admin_areas)
{
	global $txt;

	loadLanguage('AutoTimezone');
	$admin_areas['config']['areas']['modsettings']['subsections']['autotimezone'] = array($txt['atz_title']);
}

/**
 * integrate_modify_modifications
 */
function atz_modify_modifications(&$subActions)
{
	$subActions['autotimezone'] = 'atz_settings';
}

/**
 * Admin > Configuration > Modification Settings > Auto Timezone
 */
function atz_settings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir, $smcFunc;

	loadLanguage('AutoTimezone');

	$config_vars = array(
		array('check', 'atz_enabled'),
		'',
		array('check', 'atz_members_default', 'subtext' => $txt['atz_members_default_desc']),
		array('check', 'atz_notice', 'subtext' => $txt['atz_notice_desc']),
		array('check', 'atz_register', 'subtext' => $txt['atz_register_desc']),
		'',
		array('check', 'atz_guests', 'subtext' => $txt['atz_guests_desc']),
	);

	if ($return_config)
		return $config_vars;

	require_once($sourcedir . '/ManageServer.php');

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=autotimezone');
	}

	// A small at-a-glance count for the admin.
	$request = $smcFunc['db_query']('', '
		SELECT value, COUNT(*)
		FROM {db_prefix}themes
		WHERE id_theme = {int:theme}
			AND variable = {string:var}
			AND id_member > {int:zero}
		GROUP BY value',
		array('theme' => 1, 'var' => 'atz_mode', 'zero' => 0)
	);
	$counts = array('1' => 0, '0' => 0);
	while ($row = $smcFunc['db_fetch_row']($request))
		$counts[$row[0]] = (int) $row[1];
	$smcFunc['db_free_result']($request);

	$context['settings_insert_above'] = '<div class="information">' . sprintf($txt['atz_admin_stats'], comma_format($counts['1']), comma_format($counts['0']), $smcFunc['htmlspecialchars'](atz_forum_zone())) . '</div>';
	$context['settings_title'] = $txt['atz_title'];
	$context['page_title'] = $txt['atz_title'];
	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=autotimezone';

	prepareDBSettingContext($config_vars);
}

/**
 * integrate_credits
 */
function atz_credits()
{
	global $context, $txt;

	loadLanguage('AutoTimezone');
	$context['copyrights']['mods'][] = sprintf($txt['atz_credits'], ATZ_VERSION);
}
