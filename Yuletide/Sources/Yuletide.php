<?php
/**
 * Yuletide - a full Christmas package for SMF 2.1
 *
 * Snowfall, twinkling lights, Santa's sleigh, avatar hats, a festive banner
 * with countdown, an Advent calendar, Secret Santa, a present hunt game and
 * a [gift] BBCode.
 *
 * @package Yuletide
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.3
 */

if (!defined('SMF'))
	die('No direct access...');

if (!defined('YULETIDE_VERSION'))
	define('YULETIDE_VERSION', '1.0.3');

/* ------------------------------------------------------------------------
 * Helpers
 * --------------------------------------------------------------------- */

/**
 * Current date/time. Uses the member's time zone unless $forum is true,
 * in which case the forum's default time zone is used.
 */
function yuletide_now($forum = false)
{
	global $user_info, $modSettings;
	static $cache = array();

	$key = $forum ? 'forum' : 'user';
	if (!isset($cache[$key]))
	{
		$tz = '';
		if (!$forum && !empty($user_info['timezone']))
			$tz = $user_info['timezone'];
		if ($tz === '' && !empty($modSettings['default_timezone']))
			$tz = $modSettings['default_timezone'];
		if ($tz === '')
			$tz = date_default_timezone_get();

		try
		{
			$cache[$key] = new DateTime('now', new DateTimeZone($tz));
		}
		catch (Exception $e)
		{
			$cache[$key] = new DateTime('now');
		}
	}

	return clone $cache[$key];
}

function yuletide_md_valid($md)
{
	return is_string($md) && preg_match('~^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$~', $md) === 1;
}

/**
 * Is the Christmas season switched on right now?
 */
function yuletide_active()
{
	global $modSettings;
	static $active = null;

	if ($active !== null)
		return $active;

	$mode = isset($modSettings['yuletide_mode']) ? $modSettings['yuletide_mode'] : 'auto';
	if ($mode === 'on')
		return $active = true;
	if ($mode === 'off')
		return $active = false;

	$start = isset($modSettings['yuletide_season_start']) && yuletide_md_valid($modSettings['yuletide_season_start']) ? $modSettings['yuletide_season_start'] : '12-01';
	$end = isset($modSettings['yuletide_season_end']) && yuletide_md_valid($modSettings['yuletide_season_end']) ? $modSettings['yuletide_season_end'] : '01-06';
	$today = yuletide_now()->format('m-d');

	if ($start <= $end)
		$active = $today >= $start && $today <= $end;
	else
		$active = $today >= $start || $today <= $end;

	return $active;
}

function yuletide_advent_days()
{
	global $modSettings;
	return !empty($modSettings['yuletide_advent_25']) ? 25 : 24;
}

/**
 * Which advent doors can be opened today, and which calendar year they belong to.
 */
function yuletide_advent_state()
{
	$now = yuletide_now();
	$m = (int) $now->format('n');
	$d = (int) $now->format('j');
	$y = (int) $now->format('Y');
	$days = yuletide_advent_days();

	if ($m === 12)
		return array('year' => $y, 'today' => min($d, $days), 'days' => $days, 'is_december' => true);

	// Still in the season after New Year: everything stays open.
	if ($m === 1 && yuletide_active())
		return array('year' => $y - 1, 'today' => $days, 'days' => $days, 'is_december' => false);

	return array('year' => $m === 1 ? $y - 1 : $y, 'today' => 0, 'days' => $days, 'is_december' => false);
}

/**
 * Fixed "scattered" door order, like a real advent calendar.
 */
function yuletide_door_order($days)
{
	$order = array(7, 18, 2, 23, 11, 15, 4, 20, 9, 13, 1, 22, 16, 6, 24, 10, 3, 19, 12, 8, 21, 14, 5, 17);
	// The big Christmas Day door sits in the middle of the calendar.
	if ($days === 25)
		array_splice($order, 10, 0, array(25));
	return $order;
}

function yuletide_days_until_christmas()
{
	$now = yuletide_now();
	$now->setTime(0, 0, 0);
	$year = (int) $now->format('Y');
	$xmas = new DateTime($year . '-12-25', $now->getTimezone());
	if ($now > $xmas)
		$xmas = new DateTime(($year + 1) . '-12-25', $now->getTimezone());
	return (int) $now->diff($xmas)->days;
}

function yuletide_json($data)
{
	global $modSettings;

	while (ob_get_level() > 0)
		@ob_end_clean();
	if (!empty($modSettings['enableCompressedOutput']))
		@ob_start('ob_gzhandler');
	else
		ob_start();

	header('Content-Type: application/json; charset=UTF-8');
	header('Cache-Control: no-store');
	echo json_encode($data);
	obExit(false);
}

function yuletide_month_name($n)
{
	global $txt;
	if (isset($txt['months'][$n]))
		return $txt['months'][$n];
	$dt = DateTime::createFromFormat('!n', (string) $n);
	return $dt ? $dt->format('F') : (string) $n;
}

/**
 * Turn a list of action names (array, or a string split on commas, spaces or
 * new lines) into a clean, unique list. "action=gallery" and "?action=gallery"
 * are accepted too.
 */
function yuletide_clean_actions($list)
{
	if (is_string($list))
		$list = preg_split('~[\s,]+~', $list);
	if (!is_array($list))
		return array();

	$clean = array();
	foreach ($list as $item)
	{
		if (!is_string($item))
			continue;
		$item = preg_replace('~^\??action=~i', '', trim($item));
		if ($item !== '' && strlen($item) <= 64 && preg_match('~^[A-Za-z0-9_.:\-]+$~', $item) && $item !== 'yuletide')
			$clean[$item] = $item;
	}

	return array_values($clean);
}

/**
 * Every page key the admin has exempted from Christmas.
 */
function yuletide_exempt_list()
{
	global $modSettings;
	static $list = null;

	if ($list === null)
		$list = array_flip(array_merge(
			yuletide_clean_actions(isset($modSettings['yuletide_exempt_actions']) ? $modSettings['yuletide_exempt_actions'] : ''),
			yuletide_clean_actions(isset($modSettings['yuletide_exempt_extra']) ? $modSettings['yuletide_exempt_extra'] : '')
		));

	return $list;
}

/**
 * Which page is this? The action name, or _index / _board / _topic for the
 * forum's own pages that have no action.
 */
function yuletide_page_key($action)
{
	global $board, $topic;

	if ($action !== '')
		return $action;
	if (!empty($topic))
		return '_topic';
	if (!empty($board))
		return '_board';
	return '_index';
}

/**
 * Is this page exempt?
 *
 * @return false|string False, or 'all' (no Christmas at all) / 'effects' (keep the banner only).
 */
function yuletide_page_exempt($action)
{
	global $modSettings;

	$list = yuletide_exempt_list();
	if (empty($list) || !isset($list[yuletide_page_key($action)]))
		return false;

	return isset($modSettings['yuletide_exempt_mode']) && $modSettings['yuletide_exempt_mode'] === 'effects' ? 'effects' : 'all';
}

/**
 * Make sure our language strings are loaded. Hooks can run before
 * integrate_load_theme has (e.g. on the request that installs the mod).
 */
function yuletide_lang()
{
	global $txt;

	if (!isset($txt['yuletide_menu']))
		loadLanguage('Yuletide');
}

/* ------------------------------------------------------------------------
 * Hooks
 * --------------------------------------------------------------------- */

/**
 * integrate_load_theme: assets, banner layer, effect config, present spawning.
 */
function yuletide_load_theme()
{
	global $context, $modSettings, $txt, $options, $user_info, $scripturl, $board, $topic, $smcFunc, $settings;

	yuletide_lang();

	if (!yuletide_active() || isset($_REQUEST['xml']) || isset($_REQUEST['json']))
		return;

	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';
	$skip = array('dlattach', 'jsoption', 'printpage', '.xml', 'xmlhttp', 'verificationcode', 'viewsmfile',
		'suggest', 'quotefast', 'jsmodify', 'keepalive', 'helpadmin', 'findmember', 'requestmembers',
		'uploadAttach', 'viewquery', 'loadeditorlocale', 'autocomplete', 'about:unknown', 'restoretopic');
	if (in_array($action, $skip, true))
		return;
	if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']))
		return;
	if (isset($_REQUEST['area']) && is_string($_REQUEST['area']) && in_array($_REQUEST['area'], array('popup', 'alerts_popup'), true))
		return;
	if (empty($context['template_layers']) || !in_array('body', $context['template_layers']))
		return;

	// Always needed while the season is on: it holds the menu button's icon.
	loadCSSFile('yuletide.css', array('minimize' => true), 'smf_yuletide');

	// Has the admin switched Christmas off on this page (a gallery, a blog...)?
	$exempt = yuletide_page_exempt($action);
	if ($exempt === 'all')
		return;

	loadTemplate('Yuletide');
	$context['template_layers'][] = 'yuletide';

	$now = yuletide_now();
	$is_xmas = $now->format('m-d') === '12-25';

	// The banner.
	$where = isset($modSettings['yuletide_banner_where']) ? $modSettings['yuletide_banner_where'] : 'all';
	if (!empty($modSettings['yuletide_banner']) && ($where === 'all' || ($action === '' && empty($board) && empty($topic))))
	{
		$raw = $is_xmas && !empty($modSettings['yuletide_banner_xmas']) ? $modSettings['yuletide_banner_xmas'] : (isset($modSettings['yuletide_banner_text']) ? $modSettings['yuletide_banner_text'] : '');
		$forum_name = isset($context['forum_name_html_safe']) ? $context['forum_name_html_safe'] : $smcFunc['htmlspecialchars']($context['forum_name'], ENT_QUOTES);
		$text = str_replace(array("\r\n", "\n", '{forum_name}'), array('<br>', '<br>', $forum_name), $smcFunc['htmlspecialchars'](trim($raw), ENT_QUOTES));
		$days = yuletide_days_until_christmas();

		$context['yuletide_banner'] = array(
			'text' => parse_bbc($text),
			'christmas' => $is_xmas,
			'countdown' => !empty($modSettings['yuletide_countdown']),
			'countdown_text' => $is_xmas ? $txt['yuletide_cd_xmas'] : sprintf($days === 1 ? $txt['yuletide_cd_fallback_one'] : $txt['yuletide_cd_fallback'], $days),
			'dismiss' => !empty($modSettings['yuletide_banner_dismiss']),
		);
	}

	// Present hunt: maybe hide a present on this page.
	$present = null;
	if ($exempt === false && !empty($modSettings['yuletide_hunt']) && !$user_info['is_guest'] && allowedTo('yuletide_hunt')
		&& !in_array($action, array('admin', 'post', 'post2', 'yuletide'), true))
	{
		$chance = isset($modSettings['yuletide_hunt_chance']) ? (int) $modSettings['yuletide_hunt_chance'] : 8;
		if ($chance > 0 && mt_rand(1, 100) <= $chance)
		{
			$cap = !empty($modSettings['yuletide_hunt_cap']) ? (int) $modSettings['yuletide_hunt_cap'] : 10;
			$day_key = (int) yuletide_now(true)->format('Ymd');
			$today = 0;

			$request = $smcFunc['db_query']('', '
				SELECT day_key, day_count
				FROM {db_prefix}yuletide_hunt
				WHERE id_member = {int:member}',
				array('member' => $user_info['id'])
			);
			if ($row = $smcFunc['db_fetch_assoc']($request))
				$today = (int) $row['day_key'] === $day_key ? (int) $row['day_count'] : 0;
			$smcFunc['db_free_result']($request);

			if ($today < $cap)
			{
				$present = bin2hex(random_bytes(12));
				if (empty($_SESSION['yuletide_presents']) || !is_array($_SESSION['yuletide_presents']))
					$_SESSION['yuletide_presents'] = array();
				$_SESSION['yuletide_presents'][$present] = time();
				// Only keep the last few.
				if (count($_SESSION['yuletide_presents']) > 5)
					$_SESSION['yuletide_presents'] = array_slice($_SESSION['yuletide_presents'], -5, 5, true);
			}
		}
	}

	$cfg = array(
		'snow' => !empty($modSettings['yuletide_snow']),
		'density' => isset($modSettings['yuletide_snow_density']) ? max(10, min(400, (int) $modSettings['yuletide_snow_density'])) : 90,
		'snowStyle' => isset($modSettings['yuletide_snow_style']) ? $modSettings['yuletide_snow_style'] : 'soft',
		'wind' => !empty($modSettings['yuletide_snow_wind']),
		'snowOff' => !empty($options['yuletide_snow_off']),
		'snowBehind' => isset($modSettings['yuletide_snow_layer']) && $modSettings['yuletide_snow_layer'] === 'behind',
		'lights' => !empty($modSettings['yuletide_lights']),
		'lightsStyle' => isset($modSettings['yuletide_lights_style']) ? $modSettings['yuletide_lights_style'] : 'multi',
		'sleigh' => !empty($modSettings['yuletide_sleigh']),
		'sleighInterval' => isset($modSettings['yuletide_sleigh_interval']) ? max(20, (int) $modSettings['yuletide_sleigh_interval']) : 90,
		'sleighTeam' => isset($modSettings['yuletide_sleigh_team']) && (int) $modSettings['yuletide_sleigh_team'] === 2 ? 2 : 4,
		'hats' => !empty($modSettings['yuletide_hats']),
		'caps' => !empty($modSettings['yuletide_caps']),
		'toggle' => !empty($modSettings['yuletide_toggle']),
		'reduced' => !empty($modSettings['yuletide_reduced_motion']),
		'member' => !$user_info['is_guest'],
		'effectsOff' => !empty($options['yuletide_effects_off']),
		'present' => $present,
		'collectUrl' => $scripturl . '?action=yuletide;sa=collect',
		'sessVar' => $context['session_var'],
		'sessId' => $context['session_id'],
		'txt' => array(
			'days' => $txt['yuletide_cd_days'],
			'hours' => $txt['yuletide_cd_hours'],
			'mins' => $txt['yuletide_cd_mins'],
			'secs' => $txt['yuletide_cd_secs'],
			'untilXmas' => $txt['yuletide_cd_until_xmas'],
			'untilNewYear' => $txt['yuletide_cd_until_newyear'],
			'xmas' => $txt['yuletide_cd_xmas'],
			'newYear' => $txt['yuletide_cd_newyear'],
			'season' => $txt['yuletide_cd_season'],
			'toggleOff' => $txt['yuletide_toggle_off'],
			'toggleOffNoSnow' => $txt['yuletide_toggle_off_nosnow'],
			'toggleOn' => $txt['yuletide_toggle_on'],
			'present' => $txt['yuletide_present_title'],
			'presentError' => $txt['yuletide_present_error'],
			'close' => $txt['yuletide_close'],
			'loading' => $txt['yuletide_loading'],
			'doorError' => $txt['yuletide_door_error'],
			'dismiss' => $txt['yuletide_banner_dismiss'],
		),
	);

	// Exempt page that keeps the banner: no moving effects, hats, caps or toggle.
	if ($exempt === 'effects')
		foreach (array('snow', 'lights', 'sleigh', 'hats', 'caps', 'toggle') as $key)
			$cfg[$key] = false;

	$json = json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

	// Runs in <head> so the classes are on <html> before first paint.
	addInlineJavaScript('
	var yuletide = ' . $json . ';
	(function (c) {
		var r = document.documentElement.classList, off = c.effectsOff;
		// Members keep their choice in their profile; only guests use the browser.
		if (!c.member)
			try { if (window.localStorage && localStorage.getItem("yuletide_off") === "1") off = true; } catch (e) {}
		r.add("yt_on");
		if (c.snowBehind) r.add("yt_snow_behind");
		if (c.hats) r.add("yt_hats");
		if (c.caps) r.add("yt_caps");
		if (off) r.add("yt_effects_off");
		if (c.reduced) r.add("yt_reduce_ok");
	})(yuletide);', false);

	loadJavaScriptFile('yuletide.js', array('defer' => true, 'minimize' => true), 'smf_yuletide');
}

/**
 * integrate_theme_options: lets members switch the snow and effects off
 * from Profile > Look and Layout.
 */
function yuletide_theme_options()
{
	global $context, $txt, $modSettings;

	if (empty($modSettings['yuletide_profile_options']) || !isset($context['theme_options']) || !is_array($context['theme_options']))
		return;

	$has_snow = !empty($modSettings['yuletide_snow']);
	$has_other = !empty($modSettings['yuletide_sleigh']) || !empty($modSettings['yuletide_lights']);
	if (!$has_snow && !$has_other)
		return;

	yuletide_lang();

	$context['theme_options'][] = $txt['yuletide_profile_title'];
	if ($has_snow)
		$context['theme_options'][] = array(
			'id' => 'yuletide_snow_off',
			'label' => $txt['yuletide_profile_snow_off'],
			'default' => true,
		);
	$context['theme_options'][] = array(
		'id' => 'yuletide_effects_off',
		'label' => $txt['yuletide_profile_effects_off'],
		'default' => true,
	);
}

/**
 * integrate_actions
 */
function yuletide_actions(&$actionArray)
{
	$actionArray['yuletide'] = array('Yuletide.php', 'yuletide_main');
}

/**
 * integrate_menu_buttons
 */
function yuletide_menu_buttons(&$buttons)
{
	global $txt, $scripturl, $modSettings, $user_info;

	if (!yuletide_active() || empty($modSettings['yuletide_menu']))
		return;

	yuletide_lang();

	$sub = array();
	if (!empty($modSettings['yuletide_advent']))
		$sub['yt_advent'] = array(
			'title' => $txt['yuletide_advent'],
			'href' => $scripturl . '?action=yuletide;sa=advent',
			'show' => true,
		);
	if (!empty($modSettings['yuletide_santa']))
		$sub['yt_santa'] = array(
			'title' => $txt['yuletide_santa'],
			'href' => $scripturl . '?action=yuletide;sa=santa',
			'show' => !$user_info['is_guest'],
		);
	if (!empty($modSettings['yuletide_hunt']))
		$sub['yt_hunt'] = array(
			'title' => $txt['yuletide_hunt'],
			'href' => $scripturl . '?action=yuletide;sa=hunt',
			'show' => true,
		);

	$button = array(
		'yuletide' => array(
			'title' => $txt['yuletide_menu'],
			'href' => $scripturl . '?action=yuletide',
			'icon' => 'yuletide',
			'show' => true,
			'sub_buttons' => $sub,
		),
	);

	// Slot it in after the calendar, or before the member list.
	$after = isset($buttons['calendar']) ? 'calendar' : (isset($buttons['search']) ? 'search' : null);
	if ($after === null)
	{
		$buttons = array_merge($buttons, $button);
		return;
	}

	$new = array();
	foreach ($buttons as $key => $value)
	{
		$new[$key] = $value;
		if ($key === $after)
			$new = array_merge($new, $button);
	}
	$buttons = $new;
}

/**
 * integrate_admin_areas
 */
function yuletide_admin_areas(&$admin_areas)
{
	global $txt;

	yuletide_lang();
	loadCSSFile('yuletide.css', array('minimize' => true), 'smf_yuletide');

	$admin_areas['config']['areas']['yuletide'] = array(
		'label' => $txt['yuletide_admin'],
		'file' => 'Yuletide-Admin.php',
		'function' => 'yuletide_admin',
		'icon' => 'yuletide',
		'permission' => array('admin_forum'),
		'subsections' => array(
			'settings' => array($txt['yuletide_admin_settings']),
			'advent' => array($txt['yuletide_admin_advent']),
			'santa' => array($txt['yuletide_admin_santa']),
			'hunt' => array($txt['yuletide_admin_hunt']),
		),
	);
}

/**
 * integrate_credits
 */
function yuletide_credits()
{
	global $context, $txt;

	yuletide_lang();
	$context['copyrights']['mods'][] = sprintf($txt['yuletide_credits'], $txt['yuletide_credits_by']);
}

/**
 * integrate_load_permissions
 */
function yuletide_load_permissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
{
	yuletide_lang();

	if (isset($permissionGroups['membergroup']) && is_array($permissionGroups['membergroup']) && !in_array('yuletide', $permissionGroups['membergroup']))
		$permissionGroups['membergroup'][] = 'yuletide';

	$permissionList['membergroup']['yuletide_santa'] = array(false, 'yuletide');
	$permissionList['membergroup']['yuletide_hunt'] = array(false, 'yuletide');
}

/**
 * integrate_load_illegal_guest_permissions
 */
function yuletide_illegal_guest_permissions()
{
	global $context;

	$context['non_guest_permissions'] = array_merge(
		isset($context['non_guest_permissions']) ? $context['non_guest_permissions'] : array(),
		array('yuletide_santa', 'yuletide_hunt')
	);
}

/**
 * integrate_bbc_codes: [gift]...[/gift] and [gift=2026-12-25]...[/gift]
 */
function yuletide_bbc_codes(&$codes, &$no_autolink_tags)
{
	$codes[] = array(
		'tag' => 'gift',
		'type' => 'unparsed_equals_content',
		'content' => '$1',
		'validate' => function (&$tag, &$data, $disabled, $params)
		{
			$data[0] = yuletide_render_gift($data[0], $data[1]);
		},
		'block_level' => true,
	);
	$codes[] = array(
		'tag' => 'gift',
		'type' => 'unparsed_content',
		'content' => '$1',
		'validate' => function (&$tag, &$data, $disabled, $params)
		{
			$data = yuletide_render_gift($data, '');
		},
		'block_level' => true,
	);
}

/**
 * Turn the inside of a [gift] tag into a wrapped present.
 */
function yuletide_render_gift($content, $date = '')
{
	global $txt;

	$label_open = isset($txt['yuletide_gift_open']) ? $txt['yuletide_gift_open'] : 'A present for you - click to unwrap!';
	$label_locked = isset($txt['yuletide_gift_locked']) ? $txt['yuletide_gift_locked'] : 'Do not open until %1$s!';

	$date = strtolower(trim(strip_tags(html_entity_decode((string) $date, ENT_QUOTES, 'UTF-8'))));
	$lock = null;
	$year = yuletide_now()->format('Y');

	if ($date !== '')
	{
		if (preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $date, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
			$lock = $date;
		elseif (preg_match('~^(\d{2})-(\d{2})$~', $date, $m) && checkdate((int) $m[1], (int) $m[2], 2024))
			$lock = $year . '-' . $date;
		elseif (in_array($date, array('christmas', 'xmas'), true))
			$lock = $year . '-12-25';
		elseif (in_array($date, array('newyear', 'new year'), true))
			$lock = ($year + 1) . '-01-01';
	}

	if ($lock !== null && yuletide_now()->format('Y-m-d') < $lock)
	{
		list ($ly, $lm, $ld) = explode('-', $lock);
		$when = (int) $ld . ' ' . yuletide_month_name((int) $lm) . ' ' . $ly;

		return '<div class="yt_gift yt_gift_locked"><span class="yt_gift_box" aria-hidden="true"></span><span class="yt_gift_label">' . sprintf($label_locked, $when) . '</span></div>';
	}

	return '<details class="yt_gift"><summary><span class="yt_gift_box" aria-hidden="true"></span><span class="yt_gift_label">' . $label_open . '</span></summary><div class="yt_gift_inner">' . parse_bbc($content) . '</div></details>';
}

/* ------------------------------------------------------------------------
 * The ?action=yuletide pages
 * --------------------------------------------------------------------- */

function yuletide_main()
{
	global $context, $txt, $scripturl;

	yuletide_lang();
	loadTemplate('Yuletide');
	loadCSSFile('yuletide.css', array('minimize' => true), 'smf_yuletide');
	loadJavaScriptFile('yuletide.js', array('defer' => true, 'minimize' => true), 'smf_yuletide');

	$subActions = array(
		'hub' => 'yuletide_hub',
		'advent' => 'yuletide_advent',
		'door' => 'yuletide_door',
		'santa' => 'yuletide_santa',
		'hunt' => 'yuletide_hunt_page',
		'collect' => 'yuletide_collect',
	);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($subActions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'hub';

	if ($sa === 'collect')
		return yuletide_collect();

	$context['yuletide_preview_mode'] = !yuletide_active();
	if (!yuletide_active() && !allowedTo('admin_forum'))
	{
		if (isset($_REQUEST['json']))
			yuletide_json(array('ok' => false, 'error' => $txt['yuletide_closed_short']));

		$context['page_title'] = $txt['yuletide_title'];
		$context['sub_template'] = 'yuletide_closed';
		return;
	}

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=yuletide',
		'name' => $txt['yuletide_title'],
	);

	call_user_func($subActions[$sa]);
}

function yuletide_hub()
{
	global $context, $txt, $modSettings, $user_info, $smcFunc, $scripturl;

	$context['page_title'] = sprintf($txt['yuletide_hub_title'], isset($context['forum_name_html_safe']) ? $context['forum_name_html_safe'] : $context['forum_name']);
	$context['sub_template'] = 'yuletide_hub';

	$hub = array(
		'advent' => !empty($modSettings['yuletide_advent']),
		'santa' => !empty($modSettings['yuletide_santa']),
		'hunt' => !empty($modSettings['yuletide_hunt']),
		'days' => yuletide_days_until_christmas(),
		'is_xmas' => yuletide_now()->format('m-d') === '12-25',
	);

	if ($hub['advent'])
	{
		$state = yuletide_advent_state();
		$hub['advent_state'] = $state;
		$hub['advent_opened'] = 0;
		$hub['advent_today_opened'] = false;

		if (!$user_info['is_guest'])
		{
			$request = $smcFunc['db_query']('', '
				SELECT day
				FROM {db_prefix}yuletide_advent_open
				WHERE id_member = {int:member}
					AND year = {int:year}',
				array('member' => $user_info['id'], 'year' => $state['year'])
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
			{
				$hub['advent_opened']++;
				if ((int) $row['day'] === $state['today'])
					$hub['advent_today_opened'] = true;
			}
			$smcFunc['db_free_result']($request);
		}
	}

	if ($hub['santa'])
	{
		$hub['santa_status'] = isset($modSettings['yuletide_santa_status']) ? $modSettings['yuletide_santa_status'] : 'closed';
		$hub['santa_joined'] = false;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}yuletide_santa',
			array()
		);
		list ($hub['santa_count']) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		if (!$user_info['is_guest'])
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_member
				FROM {db_prefix}yuletide_santa
				WHERE id_member = {int:member}',
				array('member' => $user_info['id'])
			);
			$hub['santa_joined'] = $smcFunc['db_num_rows']($request) > 0;
			$smcFunc['db_free_result']($request);
		}
	}

	if ($hub['hunt'])
	{
		$hub['leaders'] = yuletide_hunt_leaders(10);
		$hub['my_found'] = yuletide_hunt_mine();
	}

	$context['yuletide_hub'] = $hub;
}

function yuletide_hunt_leaders($limit)
{
	global $smcFunc, $scripturl;

	$leaders = array();
	$request = $smcFunc['db_query']('', '
		SELECT h.id_member, h.found, mem.real_name
		FROM {db_prefix}yuletide_hunt AS h
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = h.id_member)
		WHERE h.found > {int:zero}
		ORDER BY h.found DESC, h.last_found ASC
		LIMIT {int:limit}',
		array('zero' => 0, 'limit' => $limit)
	);
	$rank = 0;
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$leaders[] = array(
			'rank' => ++$rank,
			'id' => (int) $row['id_member'],
			'name' => $row['real_name'],
			'link' => '<a href="' . $scripturl . '?action=profile;u=' . $row['id_member'] . '">' . $row['real_name'] . '</a>',
			'found' => (int) $row['found'],
		);
	$smcFunc['db_free_result']($request);

	return $leaders;
}

function yuletide_hunt_mine()
{
	global $smcFunc, $user_info;

	if ($user_info['is_guest'])
		return null;

	$found = 0;
	$request = $smcFunc['db_query']('', '
		SELECT found
		FROM {db_prefix}yuletide_hunt
		WHERE id_member = {int:member}',
		array('member' => $user_info['id'])
	);
	if ($row = $smcFunc['db_fetch_assoc']($request))
		$found = (int) $row['found'];
	$smcFunc['db_free_result']($request);

	return $found;
}

/* ---------------- Advent calendar ---------------- */

function yuletide_advent()
{
	global $context, $txt, $modSettings, $user_info, $smcFunc, $scripturl;

	if (empty($modSettings['yuletide_advent']))
		fatal_lang_error('yuletide_feature_off', false);

	$state = yuletide_advent_state();
	$is_admin = allowedTo('admin_forum');

	$titles = array();
	$request = $smcFunc['db_query']('', '
		SELECT day, title
		FROM {db_prefix}yuletide_advent
		WHERE day <= {int:days}',
		array('days' => $state['days'])
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$titles[(int) $row['day']] = $row['title'];
	$smcFunc['db_free_result']($request);

	$opened = array();
	if (!$user_info['is_guest'])
	{
		$request = $smcFunc['db_query']('', '
			SELECT day
			FROM {db_prefix}yuletide_advent_open
			WHERE id_member = {int:member}
				AND year = {int:year}',
			array('member' => $user_info['id'], 'year' => $state['year'])
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$opened[(int) $row['day']] = true;
		$smcFunc['db_free_result']($request);
	}

	$doors = array();
	foreach (yuletide_door_order($state['days']) as $day)
	{
		$can_open = $day <= $state['today'];
		$doors[] = array(
			'day' => $day,
			'title' => $can_open && isset($titles[$day]) ? $titles[$day] : '',
			'status' => !$can_open ? 'locked' : (isset($opened[$day]) ? 'opened' : 'ready'),
			'today' => $day === $state['today'] && $state['is_december'],
			'href' => $scripturl . '?action=yuletide;sa=door;day=' . $day,
			'preview_href' => $is_admin && !$can_open ? $scripturl . '?action=yuletide;sa=door;day=' . $day . ';preview' : '',
			'big' => $day === 25,
		);
	}

	$context['yuletide_advent'] = array(
		'doors' => $doors,
		'state' => $state,
		'opened' => count($opened),
		'is_guest' => $user_info['is_guest'],
		'is_admin' => $is_admin,
	);

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=yuletide;sa=advent',
		'name' => $txt['yuletide_advent'],
	);
	$context['page_title'] = $txt['yuletide_advent'];
	$context['sub_template'] = 'yuletide_advent';
}

function yuletide_door()
{
	global $context, $txt, $modSettings, $user_info, $smcFunc, $scripturl;

	$json = isset($_REQUEST['json']);
	$fail = function ($key) use ($json, $txt)
	{
		if ($json)
			yuletide_json(array('ok' => false, 'error' => $txt[$key]));
		fatal_lang_error($key, false);
	};

	if (empty($modSettings['yuletide_advent']))
		$fail('yuletide_feature_off');

	$state = yuletide_advent_state();
	$day = isset($_REQUEST['day']) ? (int) $_REQUEST['day'] : 0;
	if ($day < 1 || $day > $state['days'])
		$fail('yuletide_door_missing');

	$preview = isset($_REQUEST['preview']) && allowedTo('admin_forum');
	if ($day > $state['today'] && !$preview)
		$fail('yuletide_door_locked');

	$request = $smcFunc['db_query']('', '
		SELECT title, body
		FROM {db_prefix}yuletide_advent
		WHERE day = {int:day}',
		array('day' => $day)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($row))
		$row = array('title' => sprintf($txt['yuletide_door_n'], $day), 'body' => $txt['yuletide_door_empty']);

	$title = $row['title'] !== '' ? $row['title'] : sprintf($txt['yuletide_door_n'], $day);
	$body = parse_bbc($row['body']);

	// Remember that this member opened it.
	if (!$user_info['is_guest'] && $day <= $state['today'])
		$smcFunc['db_insert']('ignore',
			'{db_prefix}yuletide_advent_open',
			array('id_member' => 'int', 'year' => 'int', 'day' => 'int', 'opened' => 'int'),
			array($user_info['id'], $state['year'], $day, time()),
			array('id_member', 'year', 'day')
		);

	if ($json)
		yuletide_json(array('ok' => true, 'day' => $day, 'title' => $title, 'html' => $body));

	$context['yuletide_door'] = array(
		'day' => $day,
		'title' => $title,
		'body' => $body,
		'preview' => $preview && $day > $state['today'],
	);

	$context['linktree'][] = array(
		'url' => $scripturl . '?action=yuletide;sa=advent',
		'name' => $txt['yuletide_advent'],
	);
	$context['linktree'][] = array(
		'url' => $scripturl . '?action=yuletide;sa=door;day=' . $day,
		'name' => sprintf($txt['yuletide_door_n'], $day),
	);
	$context['page_title'] = $title;
	$context['sub_template'] = 'yuletide_door';
}

/* ---------------- Secret Santa (member side) ---------------- */

function yuletide_santa()
{
	global $context, $txt, $modSettings, $user_info, $smcFunc, $scripturl;

	if (empty($modSettings['yuletide_santa']))
		fatal_lang_error('yuletide_feature_off', false);

	is_not_guest();

	$status = isset($modSettings['yuletide_santa_status']) ? $modSettings['yuletide_santa_status'] : 'closed';
	$can_join = allowedTo('yuletide_santa');

	if (isset($_POST['yt_do']) && is_string($_POST['yt_do']))
	{
		checkSession();
		$do = $_POST['yt_do'];

		$clean = function ($key, $max) use ($smcFunc)
		{
			$value = isset($_POST[$key]) && is_string($_POST[$key]) ? trim($_POST[$key]) : '';
			$value = $smcFunc['substr']($value, 0, $max);
			return $smcFunc['htmlspecialchars']($value, ENT_QUOTES);
		};

		if ($do === 'join' && $status === 'signup')
		{
			isAllowedTo('yuletide_santa');
			$smcFunc['db_insert']('replace',
				'{db_prefix}yuletide_santa',
				array('id_member' => 'int', 'wishlist' => 'string', 'joined' => 'int'),
				array($user_info['id'], $clean('wishlist', 1500), time()),
				array('id_member')
			);
		}
		elseif ($do === 'leave' && $status === 'signup')
		{
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}yuletide_santa
				WHERE id_member = {int:member}',
				array('member' => $user_info['id'])
			);
		}
		elseif ($do === 'sent' && $status === 'drawn')
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}yuletide_santa_pairs
				SET sent = {int:yes}
				WHERE id_giver = {int:member}',
				array('yes' => 1, 'member' => $user_info['id'])
			);
		}
		elseif ($do === 'received' && $status === 'drawn')
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}yuletide_santa_pairs
				SET received = {int:yes}
				WHERE id_receiver = {int:member}',
				array('yes' => 1, 'member' => $user_info['id'])
			);
		}
		elseif ($do === 'santa_note' && $status === 'drawn')
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}yuletide_santa_pairs
				SET santa_note = {string:note}
				WHERE id_giver = {int:member}',
				array('note' => $clean('note', 1000), 'member' => $user_info['id'])
			);
		}
		elseif ($do === 'giftee_note' && $status === 'drawn')
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}yuletide_santa_pairs
				SET giftee_note = {string:note}
				WHERE id_receiver = {int:member}',
				array('note' => $clean('note', 1000), 'member' => $user_info['id'])
			);
		}

		redirectexit('action=yuletide;sa=santa');
	}

	$santa = array(
		'status' => $status,
		'can_join' => $can_join,
		'joined' => false,
		'wishlist' => '',
		'wishlist_raw' => '',
		'count' => 0,
		'budget' => isset($modSettings['yuletide_santa_budget']) ? $smcFunc['htmlspecialchars']($modSettings['yuletide_santa_budget'], ENT_QUOTES) : '',
		'signup_by' => isset($modSettings['yuletide_santa_signup_by']) ? $smcFunc['htmlspecialchars']($modSettings['yuletide_santa_signup_by'], ENT_QUOTES) : '',
		'send_by' => isset($modSettings['yuletide_santa_send_by']) ? $smcFunc['htmlspecialchars']($modSettings['yuletide_santa_send_by'], ENT_QUOTES) : '',
		'giving' => null,
		'getting' => null,
	);

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}yuletide_santa',
		array()
	);
	list ($santa['count']) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$request = $smcFunc['db_query']('', '
		SELECT wishlist
		FROM {db_prefix}yuletide_santa
		WHERE id_member = {int:member}',
		array('member' => $user_info['id'])
	);
	if ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$santa['joined'] = true;
		$santa['wishlist_raw'] = $row['wishlist'];
		$santa['wishlist'] = yuletide_format_text($row['wishlist']);
	}
	$smcFunc['db_free_result']($request);

	if ($status === 'drawn')
	{
		// Who am I buying for?
		$request = $smcFunc['db_query']('', '
			SELECT p.id_receiver, p.sent, p.received, p.santa_note, p.giftee_note, mem.real_name, s.wishlist
			FROM {db_prefix}yuletide_santa_pairs AS p
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_receiver)
				LEFT JOIN {db_prefix}yuletide_santa AS s ON (s.id_member = p.id_receiver)
			WHERE p.id_giver = {int:member}',
			array('member' => $user_info['id'])
		);
		if ($row = $smcFunc['db_fetch_assoc']($request))
			$santa['giving'] = array(
				'id' => (int) $row['id_receiver'],
				'name' => $row['real_name'] !== null ? $row['real_name'] : $txt['guest_title'],
				'link' => $row['real_name'] !== null ? '<a href="' . $scripturl . '?action=profile;u=' . $row['id_receiver'] . '">' . $row['real_name'] . '</a>' : $txt['guest_title'],
				'pm' => $scripturl . '?action=pm;sa=send;u=' . $row['id_receiver'],
				'wishlist' => yuletide_format_text((string) $row['wishlist']),
				'sent' => !empty($row['sent']),
				'received' => !empty($row['received']),
				'my_note_raw' => $row['santa_note'],
				'reply' => yuletide_format_text($row['giftee_note']),
			);
		$smcFunc['db_free_result']($request);

		// And what's happening with my own present?
		$request = $smcFunc['db_query']('', '
			SELECT sent, received, santa_note, giftee_note
			FROM {db_prefix}yuletide_santa_pairs
			WHERE id_receiver = {int:member}',
			array('member' => $user_info['id'])
		);
		if ($row = $smcFunc['db_fetch_assoc']($request))
			$santa['getting'] = array(
				'sent' => !empty($row['sent']),
				'received' => !empty($row['received']),
				'note' => yuletide_format_text($row['santa_note']),
				'my_reply_raw' => $row['giftee_note'],
			);
		$smcFunc['db_free_result']($request);
	}

	$context['yuletide_santa'] = $santa;
	$context['linktree'][] = array(
		'url' => $scripturl . '?action=yuletide;sa=santa',
		'name' => $txt['yuletide_santa'],
	);
	$context['page_title'] = $txt['yuletide_santa'];
	$context['sub_template'] = 'yuletide_santa';
}

/**
 * Member-written text (already escaped) for display: censored, BBCode, no smileys.
 */
function yuletide_format_text($text)
{
	$text = (string) $text;
	if ($text === '')
		return '';
	censorText($text);
	return parse_bbc(str_replace(array("\r\n", "\n"), '<br>', $text), false);
}

/* ---------------- Present hunt ---------------- */

function yuletide_hunt_page()
{
	global $context, $txt, $modSettings, $scripturl;

	if (empty($modSettings['yuletide_hunt']))
		fatal_lang_error('yuletide_feature_off', false);

	$context['yuletide_hunt'] = array(
		'leaders' => yuletide_hunt_leaders(50),
		'mine' => yuletide_hunt_mine(),
		'cap' => !empty($modSettings['yuletide_hunt_cap']) ? (int) $modSettings['yuletide_hunt_cap'] : 10,
		'can_play' => allowedTo('yuletide_hunt'),
	);
	$context['linktree'][] = array(
		'url' => $scripturl . '?action=yuletide;sa=hunt',
		'name' => $txt['yuletide_hunt'],
	);
	$context['page_title'] = $txt['yuletide_hunt'];
	$context['sub_template'] = 'yuletide_hunt';
}

function yuletide_collect()
{
	global $txt, $modSettings, $user_info, $smcFunc;

	if (empty($modSettings['yuletide_hunt']) || !yuletide_active() || $user_info['is_guest'] || !allowedTo('yuletide_hunt'))
		yuletide_json(array('ok' => false, 'error' => $txt['yuletide_present_error']));

	if (checkSession('post', '', false) !== '')
		yuletide_json(array('ok' => false, 'error' => $txt['yuletide_present_session']));

	$token = isset($_POST['token']) && is_string($_POST['token']) ? $_POST['token'] : '';
	$spawned = $token !== '' && isset($_SESSION['yuletide_presents'][$token]) ? (int) $_SESSION['yuletide_presents'][$token] : 0;
	if ($spawned > 0)
		unset($_SESSION['yuletide_presents'][$token]);

	$age = time() - $spawned;
	if ($spawned === 0 || $age < 1 || $age > 1800)
		yuletide_json(array('ok' => false, 'error' => $txt['yuletide_present_gone']));

	$cap = !empty($modSettings['yuletide_hunt_cap']) ? (int) $modSettings['yuletide_hunt_cap'] : 10;
	$day_key = (int) yuletide_now(true)->format('Ymd');

	$request = $smcFunc['db_query']('', '
		SELECT found, day_key, day_count
		FROM {db_prefix}yuletide_hunt
		WHERE id_member = {int:member}',
		array('member' => $user_info['id'])
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	$found = $row ? (int) $row['found'] : 0;
	$today = $row && (int) $row['day_key'] === $day_key ? (int) $row['day_count'] : 0;

	if ($today >= $cap)
		yuletide_json(array('ok' => false, 'error' => sprintf($txt['yuletide_present_capped'], $cap)));

	$found++;
	$today++;

	$smcFunc['db_insert']('replace',
		'{db_prefix}yuletide_hunt',
		array('id_member' => 'int', 'found' => 'int', 'day_key' => 'int', 'day_count' => 'int', 'last_found' => 'int'),
		array($user_info['id'], $found, $day_key, $today, time()),
		array('id_member')
	);

	$lines = isset($txt['yuletide_present_lines']) && is_array($txt['yuletide_present_lines']) ? $txt['yuletide_present_lines'] : array('');
	$line = $lines[array_rand($lines)];

	yuletide_json(array(
		'ok' => true,
		'found' => $found,
		'today' => $today,
		'cap' => $cap,
		'message' => sprintf($txt['yuletide_present_found'], $line, $found, $today, $cap),
	));
}
