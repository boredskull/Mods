<?php
/**
 * BoredSkull Custom User Status 1.2.1 - hooks, and showing statuses. This is all an ordinary page loads.
 * Setting, moderating and configuring statuses is in BoredSkullCustomStatusPages.php.
 *
 * @package Custom User Status
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');

define('BSCUS_VERSION', '1.2.1');

function BSCUS_load_lang() { loadLanguage('BoredSkullCustomStatus'); }
function BSCUS_css() { loadCSSFile('bscus.css', array('minimize' => true, 'default_theme' => true), 'bscus_css'); }
function BSCUS_pages() { require_once(__DIR__ . '/BoredSkullCustomStatusPages.php'); }

/* =========================================================================
 * Reading statuses
 * ====================================================================== */

/** integrate_load_member_data: the status comes along when SMF loads a member, so posts need no query of their own. */
function BSCUS_load_member_data(&$columns, &$tables, &$set) {
	global $modSettings;
	if (empty($modSettings['bscus_enabled']) || $set === 'minimal')
		return;
	$columns .= ', bscus.emoji AS bscus_emoji, bscus.status_text AS bscus_text, bscus.expires_at AS bscus_expires, bscus.is_away AS bscus_is_away, bscus.updated_at AS bscus_updated, bscus.mood AS bscus_mood, bscus.color AS bscus_color';
	$tables .= '
			LEFT JOIN {db_prefix}bscus_status AS bscus ON (bscus.id_member = mem.id_member)';
}

/** A member's current status as a row, or null. */
function BSCUS_record($member) {
	global $modSettings, $user_profile;
	$member = (int) $member;
	if ($member < 1 || empty($modSettings['bscus_enabled']))
		return null;
	$cache = &$GLOBALS['bscus_request_cache'];
	if (!isset($cache) || !array_key_exists($member, $cache)) {
		$p = $user_profile[$member] ?? array();
		if (!array_key_exists('bscus_updated', $p))
			BSCUS_preload(array($member));
		elseif ($p['bscus_updated'] === null)
			$cache[$member] = null;
		else
			$cache[$member] = array('id_member' => $member, 'emoji' => $p['bscus_emoji'], 'status_text' => $p['bscus_text'], 'expires_at' => $p['bscus_expires'], 'is_away' => $p['bscus_is_away'],
				'updated_at' => $p['bscus_updated'], 'mood' => $p['bscus_mood'], 'color' => $p['bscus_color']);
	}
	$row = $cache[$member];
	return $row && (int) $row['expires_at'] !== 0 && (int) $row['expires_at'] <= time() ? null : $row;
}

/** Looks up several members at once. Only needed for members SMF hasn't loaded itself. */
function BSCUS_preload($members) {
	global $smcFunc, $modSettings;
	if (empty($modSettings['bscus_enabled']))
		return;
	$cache = &$GLOBALS['bscus_request_cache'];
	$cache = (array) $cache;
	$ids = array_diff(array_unique(array_filter(array_map('intval', $members))), array_keys($cache));
	if (!$ids)
		return;
	$cache += array_fill_keys($ids, null);
	$r = $smcFunc['db_query']('', 'SELECT id_member, emoji, status_text, expires_at, is_away, updated_at, mood, color FROM {db_prefix}bscus_status WHERE id_member IN ({array_int:ids})', array('ids' => array_values($ids)));
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$cache[(int) $row['id_member']] = $row;
	$smcFunc['db_free_result']($r);
}

/** Every mood the admin has made, by number: emoji, name, about, color, active. */
function BSCUS_moods() {
	global $modSettings;
	static $moods = null, $from = null;
	$raw = $modSettings['bscus_moods'] ?? '';
	if ($from !== $raw) {
		$from = $raw;
		$moods = array();
		foreach ((array) json_decode($raw, true) as $m)
			if (is_array($m) && !empty($m['id']))
				$moods[(int) $m['id']] = $m + array('emoji' => '', 'name' => '', 'about' => '', 'color' => '', 'active' => 1);
	}
	return $moods;
}

/* =========================================================================
 * Showing statuses
 * ====================================================================== */

/** Text for the page. Databases without utf8mb4 hold emoji as codes, so those are left to work. */
function BSCUS_e($s) {
	$s = htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
	return strpos($s, '&amp;#') === false ? $s : preg_replace('~&amp;#(\d{5,7});~', '&#$1;', $s);
}
/** SMF's date text without its markup ("Today" comes in bold). */
function BSCUS_when($time) {
	return html_entity_decode(strip_tags(timeformat((int) $time)), ENT_QUOTES, 'UTF-8');
}
/** Style for a badge in this colour, with dark or light text, whichever reads better. */
function BSCUS_color_style($color) {
	if (!is_string($color) || !preg_match('~^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$~iD', $color, $m))
		return '';
	$l = 0;
	foreach (array(0.2126, 0.7152, 0.0722) as $i => $weight) {
		$c = hexdec($m[$i + 1]) / 255;
		$l += $weight * ($c <= 0.03928 ? $c / 12.92 : pow(($c + 0.055) / 1.055, 2.4));
	}
	return ' style="background:' . $color . ';border-color:' . $color . ';color:' . ($l > 0.179 ? '#000' : '#fff') . '"';
}
function BSCUS_mood_html($id, $color = '') {
	global $modSettings;
	$m = BSCUS_moods()[(int) $id] ?? null;
	if (!$m)
		return '';
	if ($color === '' || empty($modSettings['bscus_colors']))
		$color = $m['color'];
	return '<span class="bscus-mood"' . BSCUS_color_style($color) . ($m['about'] !== '' ? ' title="' . BSCUS_e($m['about']) . '"' : '') . '>' . BSCUS_e(trim($m['emoji'] . ' ' . $m['name'])) . '</span>';
}

function BSCUS_status_html($member) {
	static $done = array();
	$status = BSCUS_record($member);
	if (!$status)
		return '';
	$key = (int) $member . ':' . (int) $status['updated_at'];
	return $done[$key] ?? ($done[$key] = BSCUS_row_html($status));
}
/** The markup for a status row. $label adds "STATUS:" when the settings ask for it. */
function BSCUS_row_html($status, $label = true) {
	global $txt, $modSettings;
	$text = (string) $status['status_text'];
	censorText($text);
	$line = BSCUS_e(trim($status['emoji'] . ' ' . $text));
	$mood = BSCUS_mood_html($status['mood'], (string) $status['color']);
	$away = !empty($modSettings['bscus_allow_away']) && !empty($status['is_away']);
	if ($line === '' && $mood === '' && !$away)
		return '';
	BSCUS_load_lang();
	$ends = (int) $status['expires_at'];
	if ($away)
		$line .= ($line !== '' ? ' ' : '') . '<span class="bscus-away">' . BSCUS_e($ends ? sprintf($txt['bscus_away_until'], BSCUS_when($ends)) : $txt['bscus_away']) . '</span>';
	return '<div class="bscus-status' . ($away ? ' bscus-is-away' : '') . '"' . (!$away && $ends ? ' title="' . BSCUS_e(sprintf($txt['bscus_until'], BSCUS_when($ends))) . '"' : '') . '>'
		. ($label && !empty($modSettings['bscus_show_label']) ? '<strong>' . BSCUS_e($txt['bscus_status_label']) . '</strong>' : '')
		. $mood . ($line !== '' ? '<div class="bscus-status-text">' . $line . '</div>' : '') . '</div>';
}

function BSCUS_placements() {
	return array('below_avatar', 'above_member', 'bottom_poster', 'above_signature', 'below_signature');
}
function BSCUS_placement() {
	global $modSettings;
	$p = $modSettings['bscus_placement'] ?? 'below_avatar';
	return in_array($p, BSCUS_placements(), true) ? $p : 'below_avatar';
}
/** Are statuses shown here, to this visitor? */
function BSCUS_show_in($where) {
	global $modSettings, $user_info;
	return !empty($modSettings['bscus_enabled']) && (!isset($modSettings['bscus_show_' . $where]) || !empty($modSettings['bscus_show_' . $where]))
		&& (empty($user_info['is_guest']) || !isset($modSettings['bscus_guests']) || !empty($modSettings['bscus_guests']));
}
function BSCUS_add_to_output(&$output, $member) {
	$html = BSCUS_status_html((int) $member);
	if ($html !== '')
		$output['custom_fields'][BSCUS_placement()][] = array('col_name' => 'bscus_status', 'value' => $html, 'title' => '', 'placement' => 0);
}
/** integrate_display_message_list: a topic is about to be shown. */
function BSCUS_display_message_list(&$messages, &$posters) {
	if (BSCUS_show_in('posts'))
		BSCUS_css();
}
/** integrate_prepare_display_context (topic posts) */
function BSCUS_display(&$output, &$message, $counter) {
	if (BSCUS_show_in('posts'))
		BSCUS_add_to_output($output, $output['member']['id'] ?? 0);
}
/** integrate_pm_areas: personal messages are about to be shown. */
function BSCUS_pm_areas(&$areas) {
	if (BSCUS_show_in('pm'))
		BSCUS_css();
}
/** integrate_prepare_pm_context (personal messages), same placement as posts */
function BSCUS_pm_display(&$output, &$message, $counter) {
	if (BSCUS_show_in('pm'))
		BSCUS_add_to_output($output, $output['member']['id'] ?? 0);
}
/** Profile summary: after SMF loads profile fields, before summary() groups them. */
function BSCUS_profile_fields($member, $area) {
	global $context;
	if ($area !== 'summary' || !BSCUS_show_in('profile'))
		return;
	$html = BSCUS_status_html($member);
	if ($html === '')
		return;
	BSCUS_css();
	// The summary page has no signature-relative spots worth using, so those fall back to below the avatar.
	$places = $context['cust_profile_fields_placement'] ?? array();
	$placement = in_array(BSCUS_placement(), array('below_avatar', 'above_member', 'bottom_poster'), true) ? array_search(BSCUS_placement(), $places, true) : false;
	if ($placement === false)
		$placement = array_search('below_avatar', $places, true);
	if ($placement !== false)
		$context['custom_fields'][] = array('colname' => 'bscus_status', 'placement' => $placement, 'output_html' => $html);
}

/* =========================================================================
 * Other hooks. The work is in BoredSkullCustomStatusPages.php.
 * ====================================================================== */

function BSCUS_actions(&$actions) {
	$actions['statuses'] = array('BoredSkullCustomStatusPages.php', 'BSCUS_list');
}
/** integrate_admin_areas: so that the right tab is lit up. */
function BSCUS_admin_areas(&$areas) {
	global $txt;
	BSCUS_load_lang();
	$areas['config']['areas']['modsettings']['subsections']['bscus'] = array($txt['bscus_title'], 'admin_forum');
}
function BSCUS_admin_tab(&$subActions) {
	global $context, $txt;
	BSCUS_load_lang();
	BSCUS_pages();
	$subActions['bscus'] = 'BSCUS_admin';
	if (isset($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data']['tabs']['bscus'] = array('label' => $txt['bscus_title'], 'description' => $txt['bscus_admin_desc']);
}
/** integrate_load_permissions */
function BSCUS_permissions(&$permissionGroups, &$permissionList) {
	BSCUS_load_lang();
	$permissionList['membergroup']['bscus_set'] = array(false, 'profile');
	$permissionList['membergroup']['bscus_moderate'] = array(false, 'member_admin');
}
/** integrate_post_ban_permissions: a ban from posting, or a mute, covers statuses too. */
function BSCUS_post_ban_permissions(&$denied_permissions) {
	$denied_permissions = array_merge($denied_permissions, array('bscus_set', 'bscus_moderate'));
}

function BSCUS_profile_areas(&$areas) {
	global $txt, $modSettings, $context, $user_info;
	if (empty($modSettings['bscus_enabled']) || !empty($user_info['is_guest']) || !allowedTo(!empty($context['user']['is_owner']) ? 'bscus_set' : 'bscus_moderate'))
		return;
	BSCUS_load_lang();
	$areas['edit_profile']['areas']['bscus'] = array(
		'label' => $txt['bscus_title'], 'file' => 'BoredSkullCustomStatusPages.php', 'function' => 'BSCUS_profile',
		'icon' => 'profile', 'permission' => array('own' => array('bscus_set'), 'any' => array('bscus_moderate')),
	);
}
/** integrate_profile_popup: "My status" in the menu under your name. */
function BSCUS_profile_popup(&$items) {
	global $txt, $modSettings;
	if (empty($modSettings['bscus_enabled']) || !allowedTo('bscus_set'))
		return;
	BSCUS_load_lang();
	array_unshift($items, array('menu' => 'edit_profile', 'area' => 'bscus', 'title' => $txt['bscus_popup']));
}
function BSCUS_moderate_areas(&$areas) {
	global $txt, $modSettings;
	if (empty($modSettings['bscus_enabled']))
		return;
	BSCUS_load_lang();
	$areas[isset($areas['members']) ? 'members' : 'main']['areas']['bscus'] = array('label' => $txt['bscus_title'], 'file' => 'BoredSkullCustomStatusPages.php', 'function' => 'BSCUS_mod_list', 'icon' => 'members', 'permission' => array('bscus_moderate'));
}
/** integrate_mark_read_button: runs once the board index knows what goes in its info centre. */
function BSCUS_board_index() {
	global $modSettings, $context;
	if (!empty($modSettings['bscus_board_index']) && isset($context['info_center']) && BSCUS_show_in('board_index')) {
		BSCUS_pages();
		BSCUS_info_center();
	}
}
/** integrate_pm_post: writing to somebody who is away? */
function BSCUS_pm_post() {
	if (BSCUS_show_in('pm')) {
		BSCUS_pages();
		BSCUS_pm_notice();
	}
}
function BSCUS_whos_online($actions) {
	global $txt, $scripturl;
	if (($actions['action'] ?? '') !== 'statuses' || !BSCUS_show_in('list') || !allowedTo('view_mlist'))
		return '';
	BSCUS_load_lang();
	return sprintf($txt['bscus_who'], $scripturl . '?action=statuses');
}
function BSCUS_credits() {
	global $context, $txt;
	BSCUS_load_lang();
	$context['credits_modifications'][] = sprintf($txt['bscus_credits'], BSCUS_VERSION);
}
/** integrate_fetch_alerts: link and reason for "a moderator removed your status". */
function BSCUS_fetch_alerts(&$alerts, &$formats) {
	global $scripturl, $txt;
	foreach ($alerts as $id => $a) {
		if (($a['content_type'] ?? '') !== 'bscus')
			continue;
		BSCUS_load_lang();
		$reason = trim((string) ($a['extra']['reason'] ?? ''));
		$alerts[$id]['extra']['content_link'] = $scripturl . '?action=profile;area=bscus';
		$alerts[$id]['extra']['reason'] = $reason !== '' ? sprintf($txt['bscus_alert_reason'], BSCUS_e($reason)) : '';
	}
}
/** integrate_delete_members: deleted accounts leave no statuses behind. */
function BSCUS_delete_members($users) {
	global $smcFunc;
	$users = array_filter(array_map('intval', (array) $users));
	if ($users)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE id_member IN ({array_int:users})', array('users' => array_values($users)));
}
function BSCUS_daily_cleanup() {
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE expires_at > {int:zero} AND expires_at <= {int:now}', array('zero' => 0, 'now' => time()));
}
/** integrate_bsar_triggers (Automation Rules) */
function BSCUS_bsar_triggers(&$types) {
	global $txt;
	BSCUS_load_lang();
	$types += array('bscus_away_set' => $txt['bscus_bsar_away'], 'bscus_mood_set' => $txt['bscus_bsar_mood']);
}

/* =========================================================================
 * For other mods
 * ====================================================================== */

/** The away status of a member, or null. Unchanged since 1.0.8. */
function BSCUS_away_info($member) {
	global $modSettings;
	if (empty($modSettings['bscus_allow_away']))
		return null;
	$status = BSCUS_record($member);
	if (!$status || empty($status['is_away']))
		return null;
	return array('away' => true, 'message' => BSCUS_plain($status['status_text']), 'emoji' => BSCUS_plain($status['emoji']), 'expires_at' => (int) $status['expires_at']);
}
function BSCUS_provide_away_info($member, &$info) {
	$status = BSCUS_away_info($member);
	if ($status !== null)
		$info = $status;
}
function BSCUS_mention_warning_supported() {
	$supported = false;
	call_integration_hook('integrate_bscus_mention_warning_support', array(&$supported));
	return $supported === true;
}
/** Turns stored emoji codes back into emoji. */
function BSCUS_plain($s) {
	return preg_replace_callback('~&#(\d{5,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }, (string) $s);
}
