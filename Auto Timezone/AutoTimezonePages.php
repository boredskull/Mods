<?php
/**
 * Auto Timezone 1.1.0 - the profile page, the buttons of the notice and the settings.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * The name SMF lists for the same clock rules (Australia/Sydney -> Australia/Melbourne), so that SMF's own profile and
 * registration pages accept it. Falls back to the zone itself.
 */
function atz_canonical($zone)
{
	if (!atz_valid($zone))
		return '';
	$list = smf_list_timezones();
	if (isset($list[$zone]))
		return $zone;

	$now = time();
	$rules = function ($tzid) use ($now)
	{
		return serialize(timezone_transitions_get(timezone_open($tzid), $now, $now + 366 * 86400));
	};
	$want = $rules($zone);
	$region = strtok($zone, '/');
	$found = '';
	foreach ($list as $tzid => $label)
	{
		if (!is_string($tzid) || $tzid === 'UTC' || !atz_valid($tzid) || $rules($tzid) !== $want)
			continue;
		// The same region is best, and nobody expects to be in Antarctica.
		if (strpos($tzid, $region . '/') === 0)
			return $tzid;
		if ($found === '' || strpos($found, 'Antarctica/') === 0)
			$found = $tzid;
	}
	return $found !== '' ? $found : $zone;
}

/** A member's stored mode: 'on', 'off' or 'default' (no choice made yet). */
function atz_member_choice($id_member)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT value
		FROM {db_prefix}themes
		WHERE id_member = {int:member}
			AND id_theme = {int:theme}
			AND variable = {string:var}',
		array('member' => (int) $id_member, 'theme' => 1, 'var' => 'atz_mode')
	);
	$row = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);
	return empty($row) ? 'default' : ($row[0] === '1' ? 'on' : 'off');
}

function atz_set_choice($id_member, $choice)
{
	global $smcFunc, $modSettings;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}themes
		WHERE id_member = {int:member}
			AND variable = {string:var}',
		array('member' => (int) $id_member, 'var' => 'atz_mode')
	);
	if ($choice === 'on' || $choice === 'off')
		$smcFunc['db_insert']('replace',
			'{db_prefix}themes',
			array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string-65534'),
			array((int) $id_member, 1, 'atz_mode', $choice === 'on' ? '1' : '0'),
			array('id_member', 'id_theme', 'variable')
		);

	// SMF can keep a member's options in the cache, once for each theme.
	foreach (array_unique(array_merge(array(1), array_map('intval', explode(',', isset($modSettings['knownThemes']) ? $modSettings['knownThemes'] : '')))) as $theme)
		cache_put_data('theme_settings-' . $theme . ':' . (int) $id_member, null, 60);
}

/** Saves a zone as a member's profile time zone. */
function atz_save_zone($id_member, $zone)
{
	global $sourcedir;

	require_once($sourcedir . '/Subs-Members.php');
	updateMemberData($id_member, array('timezone' => atz_canonical($zone)));
}

/** action=autotimezone: the buttons of the notice. */
function atz_action()
{
	global $modSettings, $user_info, $boardurl;

	is_not_guest();
	$sa = isset($_GET['sa']) && is_string($_GET['sa']) ? $_GET['sa'] : '';
	if (empty($modSettings['atz_enabled']) || !in_array($sa, array('enable', 'save', 'dismiss'), true))
		redirectexit(empty($modSettings['atz_enabled']) ? '' : 'action=profile;area=autotimezone');
	checkSession('get');

	$zone = atz_detected();
	if ($sa === 'enable')
		atz_set_choice($user_info['id'], 'on');
	elseif ($sa === 'save')
	{
		isAllowedTo('profile_extra_own');
		if ($zone !== '')
			atz_save_zone($user_info['id'], $zone);
	}
	// Without JavaScript only; the script does this by itself.
	elseif ($zone !== '')
		setcookie(atz_cookie_name() . 'd', $zone, time() + 30 * 86400, rtrim((string) parse_url($boardurl, PHP_URL_PATH), '/') . '/');

	// Back to where they were, if that was on this forum.
	$back = isset($_SESSION['old_url']) ? (string) $_SESSION['old_url'] : '';
	redirectexit(strpos($back, $boardurl . '/') === 0 && strpos($back, 'action=autotimezone') === false ? $back : '');
}

/** Profile > Modify Profile > Auto Timezone */
function atz_profile_area($memID)
{
	global $context, $txt, $scripturl, $user_info, $user_profile, $modSettings;

	loadTemplate('AutoTimezone');
	loadCSSFile('autotimezone.css', array('default_theme' => true, 'minimize' => true), 'smf_autotimezone');

	$is_owner = $memID == $user_info['id'];
	$base = 'action=profile;' . ($is_owner ? '' : 'u=' . $memID . ';') . 'area=';

	if (isset($_POST['atz_save']))
	{
		checkSession('post');
		validateToken('atz_profile_' . $memID, 'post');
		atz_set_choice($memID, isset($_POST['atz_mode']) && in_array($_POST['atz_mode'], array('on', 'off'), true) ? $_POST['atz_mode'] : 'default');
		if ($is_owner && !empty($_POST['atz_copy']) && atz_detected() !== '')
			atz_save_zone($memID, atz_detected());
		$_SESSION['atz_saved'] = true;
		redirectexit($base . 'autotimezone');
	}

	$saved = isset($user_profile[$memID]['timezone']) && atz_valid($user_profile[$memID]['timezone']) ? $user_profile[$memID]['timezone'] : atz_forum_zone();
	$choice = atz_member_choice($memID);
	$detected = $is_owner ? atz_detected() : '';
	$context['atz'] = array(
		'member' => $memID,
		'is_owner' => $is_owner,
		'name' => isset($user_profile[$memID]['real_name']) ? $user_profile[$memID]['real_name'] : '',
		'choice' => $choice,
		'default_on' => !empty($modSettings['atz_members_default']),
		'active' => $choice === 'on' || ($choice === 'default' && !empty($modSettings['atz_members_default'])),
		'saved' => $saved,
		'detected' => $detected,
		'differs' => $detected !== '' && atz_offset($detected) !== atz_offset($saved),
		'done' => !empty($_SESSION['atz_saved']),
		'url' => $scripturl . '?' . $base . 'autotimezone',
		'theme_url' => $scripturl . '?' . $base . 'theme',
	);
	unset($_SESSION['atz_saved']);
	createToken('atz_profile_' . $memID, 'post');
	$context['sub_template'] = 'atz_profile';
	$context['page_title'] = $txt['profile'] . ' - ' . $txt['atz_title'];
}

/** Admin > Configuration > Modification Settings > Auto Timezone */
function atz_settings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir, $smcFunc, $modSettings;

	loadLanguage('AutoTimezone');
	$config_vars = array(
		array('check', 'atz_enabled'),
		'',
		array('check', 'atz_members_default', 'subtext' => $txt['atz_members_default_desc']),
		array('check', 'atz_guests', 'subtext' => $txt['atz_guests_desc']),
		array('check', 'atz_register', 'subtext' => $txt['atz_register_desc']),
		'',
		array('check', 'atz_notice', 'subtext' => $txt['atz_notice_desc']),
		array('check', 'atz_footer', 'subtext' => $txt['atz_footer_desc']),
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
	if (isset($_GET['reset']))
	{
		checkSession('get');
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}themes WHERE variable = {string:var} AND id_member > 0', array('var' => 'atz_mode'));
		clean_cache('data');
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=autotimezone');
	}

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

	// Where the members of the last three months are, by their saved zone.
	$request = $smcFunc['db_query']('', '
		SELECT timezone, COUNT(*) AS members
		FROM {db_prefix}members
		WHERE last_login > {int:since}
		GROUP BY timezone
		ORDER BY members DESC, timezone
		LIMIT 6',
		array('since' => time() - 90 * 86400)
	);
	$zones = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$zones[] = atz_name($row['timezone'] != '' ? $row['timezone'] : atz_forum_zone()) . ' <strong>' . comma_format($row['members']) . '</strong>';
	$smcFunc['db_free_result']($request);

	$context['settings_insert_above'] = '<div class="information">' . sprintf($txt['atz_admin_stats'], comma_format($counts['1']), comma_format($counts['0']), atz_name(atz_forum_zone()))
		. ($zones ? '<br>' . $txt['atz_admin_zones'] . ' ' . implode(' &middot; ', $zones) : '')
		. ($counts['1'] + $counts['0'] ? '<br><a href="' . $scripturl . '?action=admin;area=modsettings;sa=autotimezone;reset;' . $context['session_var'] . '=' . $context['session_id'] . '" class="you_sure" data-confirm="'
			. $txt['atz_reset_sure'] . '">' . $txt['atz_reset'] . '</a>' : '') . '</div>';
	$context['settings_title'] = $context['page_title'] = $txt['atz_title'];
	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=autotimezone';
	prepareDBSettingContext($config_vars);
}
