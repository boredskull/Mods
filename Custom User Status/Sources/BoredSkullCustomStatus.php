<?php
/**
 * BoredSkull Custom User Status 1.1.1
 *
 * @package Custom User Status
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');

define('BSCUS_VERSION', '1.1.1');

function BSCUS_load_lang() { loadLanguage('BoredSkullCustomStatus'); }

/* =========================================================================
 * Settings
 * ====================================================================== */

function BSCUS_admin_tab(&$subActions) {
	global $context, $txt;
	BSCUS_load_lang();
	$subActions['bscus'] = 'BSCUS_admin';
	if (isset($context['admin_menu_name']))
		$context[$context['admin_menu_name']]['tab_data']['tabs']['bscus'] = array('label' => $txt['bscus_title'], 'description' => $txt['bscus_admin_desc']);
}

function BSCUS_placements() {
	return array('below_avatar', 'above_member', 'bottom_poster', 'above_signature', 'below_signature');
}

function BSCUS_admin() {
	global $context, $txt, $scripturl, $sourcedir;
	isAllowedTo('admin_forum');
	BSCUS_load_lang();
	require_once($sourcedir . '/ManageServer.php');
	$placements = array();
	foreach (BSCUS_placements() as $p)
		$placements[$p] = $txt['bscus_place_' . $p];
	$config = array(
		array('check', 'bscus_enabled'),
		array('check', 'bscus_allow_away'),
		array('int', 'bscus_max_days'),
		array('int', 'bscus_max_chars'),
		array('select', 'bscus_placement', $placements),
		array('check', 'bscus_show_label'),
		'',
		array('check', 'bscus_show_posts'),
		array('check', 'bscus_show_pm'),
		array('check', 'bscus_show_profile'),
		'',
		array('large_text', 'bscus_presets', 'subtext' => $txt['bscus_presets_help']),
	);
	if (isset($_GET['save'])) {
		checkSession('post');
		$_POST['bscus_max_days'] = max(1, min(365, (int) ($_POST['bscus_max_days'] ?? 30)));
		$_POST['bscus_max_chars'] = max(10, min(140, (int) ($_POST['bscus_max_chars'] ?? 60)));
		if (!in_array($_POST['bscus_placement'] ?? '', BSCUS_placements(), true))
			$_POST['bscus_placement'] = 'below_avatar';
		$_POST['bscus_presets'] = BSCUS_presets_normalise((string) ($_POST['bscus_presets'] ?? ''));
		saveDBSettings($config);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=bscus');
	}
	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;sa=bscus;save';
	$context['settings_title'] = $txt['bscus_title'];
	$context['page_title'] = $txt['bscus_title'];
	$context['robot_no_index'] = true;
	$context['settings_insert_above'] = '<div class="information">' . sprintf($txt['bscus_admin_perms'], $scripturl . '?action=admin;area=permissions') . '</div>';
	prepareDBSettingContext($config);
}

/** integrate_load_permissions */
function BSCUS_permissions(&$permissionGroups, &$permissionList) {
	BSCUS_load_lang();
	$permissionList['membergroup']['bscus_set'] = array(false, 'profile');
	$permissionList['membergroup']['bscus_moderate'] = array(false, 'member_admin');
}

/* =========================================================================
 * Presets and durations
 * ====================================================================== */

function BSCUS_durations() {
	return array('never', '30m', '1h', '4h', 'today', 'week', 'date');
}
/** Durations a preset may use: everything except a chosen date. */
function BSCUS_preset_durations() {
	return array_values(array_diff(BSCUS_durations(), array('date')));
}
function BSCUS_max_chars() {
	global $modSettings;
	return max(10, min(140, (int) ($modSettings['bscus_max_chars'] ?? 60)));
}
function BSCUS_max_days() {
	global $modSettings;
	return max(1, min(365, (int) ($modSettings['bscus_max_days'] ?? 30)));
}

/** Admin text "emoji|text|duration|away", one per line, to a clean list (max 12). */
function BSCUS_presets_parse($raw) {
	$out = array();
	foreach (preg_split('/\R/u', (string) $raw) as $line) {
		$parts = array_map('trim', explode('|', $line));
		if (count($parts) < 2 || ($parts[0] === '' && $parts[1] === ''))
			continue;
		$emoji = BSCUS_valid_emoji($parts[0]) ? $parts[0] : '';
		$text = BSCUS_clean_text($parts[1], 140);
		$dur = in_array(strtolower($parts[2] ?? ''), BSCUS_preset_durations(), true) ? strtolower($parts[2]) : 'never';
		$out[] = array('emoji' => $emoji, 'text' => $text, 'duration' => $dur, 'away' => strtolower($parts[3] ?? '') === 'away');
		if (count($out) >= 12)
			break;
	}
	return $out;
}
function BSCUS_presets_normalise($raw) {
	$lines = array();
	foreach (BSCUS_presets_parse($raw) as $p)
		$lines[] = $p['emoji'] . '|' . $p['text'] . '|' . $p['duration'] . ($p['away'] ? '|away' : '');
	return implode("\n", $lines);
}
function BSCUS_presets() {
	global $modSettings;
	return BSCUS_presets_parse($modSettings['bscus_presets'] ?? '');
}

/** The member's own time zone (SMF 2.1 profile setting), else the forum's. */
function BSCUS_tz() {
	global $user_info;
	$tz = $user_info['timezone'] ?? '';
	if (!is_string($tz) || $tz === '' || !in_array($tz, timezone_identifiers_list(), true))
		$tz = date_default_timezone_get();
	return new DateTimeZone($tz);
}

/**
 * Expiry timestamp for a duration. 'today' and 'date' end at 23:59:59 in the member's time zone,
 * 'week' at the end of Sunday. Returns 0 for never, or a string error key.
 */
function BSCUS_expiry($duration, $date, $maxDays, $now = null) {
	$now = $now ?? time();
	$tz = BSCUS_tz();
	$local = (new DateTimeImmutable('@' . $now))->setTimezone($tz);
	switch ($duration) {
		case 'never': return 0;
		case '30m': $ts = $now + 1800; break;
		case '1h': $ts = $now + 3600; break;
		case '4h': $ts = $now + 14400; break;
		case 'today': $ts = $local->setTime(23, 59, 59)->getTimestamp(); break;
		case 'week': $ts = $local->modify('sunday this week')->setTime(23, 59, 59)->getTimestamp(); break;
		case 'date':
			if (!is_string($date) || !preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D', $date))
				return 'invalid_date';
			$dt = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $tz);
			if (!$dt || $dt->format('Y-m-d') !== $date)
				return 'invalid_date';
			$ts = $dt->setTime(23, 59, 59)->getTimestamp();
			break;
		default: return 'invalid_input';
	}
	$limit = $local->modify('+' . $maxDays . ' days')->setTime(23, 59, 59)->getTimestamp();
	// A quick duration ("this week" with a 3-day limit) is cut to the limit; only a chosen date is refused.
	if ($duration !== 'date')
		$ts = min($ts, $limit);
	if ($ts <= $now || $ts > $limit)
		return 'invalid_date';
	return $ts;
}

/* =========================================================================
 * Profile area
 * ====================================================================== */

function BSCUS_profile_areas(&$areas) {
	global $txt, $modSettings, $context, $user_info;
	if (empty($modSettings['bscus_enabled']) || !empty($user_info['is_guest']))
		return;
	$owner = !empty($context['user']['is_owner']);
	if (($owner && !allowedTo('bscus_set')) || (!$owner && !allowedTo('bscus_moderate')))
		return;
	BSCUS_load_lang();
	$areas['edit_profile']['areas']['bscus'] = array(
		'label' => $txt['bscus_title'], 'file' => 'BoredSkullCustomStatus.php', 'function' => 'BSCUS_profile',
		'icon' => 'profile', 'permission' => array('own' => array('bscus_set'), 'any' => array('bscus_moderate')),
	);
}

function BSCUS_profile($memID) {
	global $context, $user_info, $txt, $modSettings;
	$memID = (int) $memID;
	$owner = $memID === (int) $user_info['id'];
	if (empty($modSettings['bscus_enabled']) || $user_info['is_guest'] || ($owner && !allowedTo('bscus_set')) || (!$owner && !allowedTo('bscus_moderate')))
		fatal_lang_error('no_access', false);
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	$context['bscus_member'] = $memID;
	$context['page_title'] = $txt['bscus_title'];

	// Staff looking at someone else: see the status and remove it, never edit it.
	if (!$owner) {
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['bscus_remove'])) {
			checkSession('post');
			BSCUS_remove($memID, is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '');
			redirectexit('action=profile;u=' . $memID . ';area=bscus');
		}
		$context['bscus_data'] = BSCUS_record($memID);
		$context['bscus_html'] = BSCUS_status_html($memID);
		$context['sub_template'] = 'bscus_moderate_one';
		return;
	}

	$submitted = null;
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && (isset($_POST['bscus_save']) || isset($_POST['bscus_clear']) || isset($_POST['preset']))) {
		checkSession('post');
		$post = $_POST;
		if (isset($_POST['bscus_clear']))
			$post = array('status_text' => '', 'emoji' => '', 'is_away' => '0');
		elseif (isset($_POST['preset'])) {
			$presets = BSCUS_presets();
			$i = is_string($_POST['preset']) && ctype_digit($_POST['preset']) ? (int) $_POST['preset'] : -1;
			if (!isset($presets[$i]))
				fatal_lang_error('no_access', false);
			$p = $presets[$i];
			$post = array('status_text' => BSCUS_utf8_slice($p['text'], BSCUS_max_chars()), 'emoji' => $p['emoji'], 'clear_after' => $p['duration'], 'is_away' => $p['away'] ? '1' : '0');
		}
		$r = BSCUS_save($memID, $post);
		if ($r === true)
			redirectexit('action=profile;u=' . $memID . ';area=bscus');
		$context['bscus_error'] = $txt['bscus_' . $r] ?? $txt['bscus_invalid_input'];
		$submitted = array(
			'emoji' => is_string($post['emoji'] ?? null) ? $post['emoji'] : '',
			'status_text' => is_string($post['status_text'] ?? null) ? $post['status_text'] : '',
			'expires_date' => is_string($post['expires_date'] ?? null) ? $post['expires_date'] : '',
			'clear_after' => is_string($post['clear_after'] ?? null) ? $post['clear_after'] : 'never',
			'is_away' => ($post['is_away'] ?? '') === '1',
		);
	}
	$data = BSCUS_record($memID);
	$context['bscus_data'] = $submitted ?? ($data ?: array('emoji' => '', 'status_text' => '', 'expires_at' => 0, 'is_away' => 0));
	// Re-saving a status that already has an end time keeps that time unless the member picks another.
	$context['bscus_current_expiry'] = $data && (int) $data['expires_at'] > 0 ? (int) $data['expires_at'] : 0;
	$context['bscus_presets'] = BSCUS_presets();
	$context['bscus_preview'] = BSCUS_status_html($memID);
	$tz = BSCUS_tz();
	$today = new DateTimeImmutable('today', $tz);
	$context['bscus_min_date'] = $today->format('Y-m-d');
	$context['bscus_max_date'] = $today->modify('+' . BSCUS_max_days() . ' days')->format('Y-m-d');
	$context['bscus_tz_name'] = $tz->getName();
	$context['bscus_mention_warning'] = !empty($modSettings['bscus_allow_away']) && BSCUS_mention_warning_supported();
	$context['sub_template'] = 'bscus_editor';
	BSCUS_editor_js();
}

/** Progressive enhancement for the editor: live preview, character counter, date box only for "On a date". */
function BSCUS_editor_js() {
	global $txt, $modSettings;
	$cfg = array(
		'max' => BSCUS_max_chars(),
		'label' => !empty($modSettings['bscus_show_label']) ? $txt['bscus_status_label'] : '',
		'away' => $txt['bscus_away'],
		'left' => $txt['bscus_chars_left'],
		'empty' => $txt['bscus_preview_empty'],
	);
	addInlineJavaScript('
	(function () {
		var c = ' . json_encode($cfg, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) . ';
		var f = document.getElementById("bscus_form");
		if (!f) return;
		var $ = function (id) { return document.getElementById(id); };
		var emoji = $("bscus_emoji"), text = $("bscus_text"), clear = $("bscus_clear_after"), date = $("bscus_date"), away = $("bscus_away"), count = $("bscus_count"), prev = $("bscus_preview");
		var len = function (s) { return Array.from(s.trim().replace(/\s+/g, " ")).length; };
		function update() {
			var n = len(text.value), left = c.max - n;
			count.textContent = c.left.replace("%d", left);
			count.className = left < 0 ? "bscus-count bscus-over" : "bscus-count";
			date.hidden = clear.value !== "date";
			date.required = clear.value === "date";
			var line = (emoji.value.trim() + " " + text.value.trim()).trim(), isAway = away && away.checked;
			prev.textContent = "";
			if (line === "" && !isAway) { var e = document.createElement("em"); e.textContent = c.empty; prev.appendChild(e); return; }
			var box = document.createElement("div"); box.className = "bscus-status" + (isAway ? " bscus-is-away" : "");
			if (c.label) { var s = document.createElement("strong"); s.textContent = c.label; box.appendChild(s); }
			var t = document.createElement("div"); t.className = "bscus-status-text"; t.textContent = line;
			if (isAway) { var a = document.createElement("span"); a.className = "bscus-away"; a.textContent = c.away; if (line !== "") t.appendChild(document.createTextNode(" ")); t.appendChild(a); }
			box.appendChild(t); prev.appendChild(box);
		}
		["input", "change"].forEach(function (ev) { f.addEventListener(ev, update); });
		update();
	})();', true);
}

/* =========================================================================
 * Records
 * ====================================================================== */

/** Batch all uncached members in a single query, including negative cache entries. */
function BSCUS_preload($members) {
	global $smcFunc, $modSettings;
	if (empty($modSettings['bscus_enabled']))
		return;
	if (!isset($GLOBALS['bscus_request_cache']) || !is_array($GLOBALS['bscus_request_cache']))
		$GLOBALS['bscus_request_cache'] = array();
	$cache = &$GLOBALS['bscus_request_cache'];
	$ids = array();
	foreach ($members as $member) {
		$member = (int) $member;
		if ($member > 0 && !array_key_exists($member, $cache))
			$ids[$member] = $member;
	}
	if (!$ids)
		return;
	foreach ($ids as $id)
		$cache[$id] = null;
	$r = $smcFunc['db_query']('', 'SELECT id_member, emoji, status_text, expires_at, is_away, updated_at FROM {db_prefix}bscus_status WHERE id_member IN ({array_int:ids}) AND (expires_at = {int:zero} OR expires_at > {int:now})',
		array('ids' => array_values($ids), 'zero' => 0, 'now' => time()));
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$cache[(int) $row['id_member']] = $row;
	$smcFunc['db_free_result']($r);
}
function BSCUS_display_message_list(&$messages, &$posters) {
	BSCUS_preload($posters);
}
function BSCUS_record($member) {
	global $modSettings;
	$member = (int) $member;
	if ($member < 1 || empty($modSettings['bscus_enabled']))
		return null;
	BSCUS_preload(array($member));
	$cache = &$GLOBALS['bscus_request_cache'];
	$row = $cache[$member] ?? null;
	if ($row && (int) $row['expires_at'] !== 0 && (int) $row['expires_at'] <= time())
		return $cache[$member] = null;
	return $row;
}
function BSCUS_invalidate_record($member) {
	unset($GLOBALS['bscus_request_cache'][(int) $member]);
}

function BSCUS_utf8_length($value) {
	if (!preg_match('//u', $value))
		return -1;
	return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
}
function BSCUS_utf8_slice($value, $limit) {
	if (function_exists('mb_substr'))
		return mb_substr($value, 0, $limit, 'UTF-8');
	preg_match_all('/./us', $value, $chars);
	return implode('', array_slice($chars[0], 0, $limit));
}
function BSCUS_clean_text($value, $max) {
	$value = trim($value);
	$value = preg_replace('/[\x00-\x1F\x7F]/u', ' ', $value);
	$value = trim(preg_replace('/\s+/u', ' ', $value));
	return BSCUS_utf8_slice($value, $max);
}
function BSCUS_valid_emoji($emoji) {
	if ($emoji === '')
		return true;
	if (strpos($emoji, chr(92)) !== false || !preg_match('//u', $emoji) || preg_match('~[<>\[\]{}/\x00-\x1F\x7F]~u', $emoji))
		return false;
	return BSCUS_utf8_length($emoji) <= 8 && strlen($emoji) <= 40;
}

function BSCUS_save($member, $post) {
	global $smcFunc, $modSettings;
	// Malformed inputs are invalid, never an empty or coerced status.
	if (!is_array($post) || !isset($post['status_text']) || !is_string($post['status_text']))
		return 'invalid_input';
	foreach (array('emoji', 'expires_date', 'is_away', 'clear_after') as $k)
		if (isset($post[$k]) && !is_string($post[$k]))
			return 'invalid_input';
	if (BSCUS_utf8_length($post['status_text']) < 0 || (isset($post['emoji']) && BSCUS_utf8_length($post['emoji']) < 0))
		return 'invalid_input';
	$max = BSCUS_max_chars();
	$text = BSCUS_clean_text($post['status_text'], BSCUS_utf8_length($post['status_text']));
	if (BSCUS_utf8_length($text) > $max)
		return 'too_long';
	$emoji = trim($post['emoji'] ?? '');
	if (!BSCUS_valid_emoji($emoji))
		return 'invalid_emoji';
	$away = !empty($modSettings['bscus_allow_away']) && (($post['is_away'] ?? '') === '1') ? 1 : 0;
	if ($text === '' && $emoji === '' && !$away) {
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE id_member = {int:id_member}', array('id_member' => (int) $member));
		BSCUS_invalidate_record($member);
		BSCUS_changed($member, null, (int) $member);
		return true;
	}
	// 1.0.x forms sent only a date; a date with no choice means "until that date".
	$duration = $post['clear_after'] ?? ((($post['expires_date'] ?? '') !== '') ? 'date' : 'never');
	if ($duration === 'keep') {
		// "Keep current": the stored end time, provided it hasn't passed while the form was open.
		$current = BSCUS_record($member);
		if (!$current)
			return 'invalid_date';
		$expiry = (int) $current['expires_at'];
	} else {
		if (!in_array($duration, BSCUS_durations(), true))
			return 'invalid_input';
		$expiry = BSCUS_expiry($duration, $post['expires_date'] ?? '', BSCUS_max_days());
		if (is_string($expiry))
			return $expiry;
	}
	$row = array('id_member' => (int) $member, 'emoji' => $emoji, 'status_text' => $text, 'expires_at' => $expiry, 'is_away' => $away, 'updated_at' => time());
	$smcFunc['db_insert']('replace', '{db_prefix}bscus_status',
		array('id_member' => 'int', 'emoji' => 'string', 'status_text' => 'string', 'expires_at' => 'int', 'is_away' => 'int', 'updated_at' => 'int'),
		array_values($row), array('id_member'));
	BSCUS_invalidate_record($member);
	BSCUS_changed($member, $row, (int) $member);
	return true;
}

/** Staff removal: deletes the status and tells the member why. */
function BSCUS_remove($member, $reason) {
	global $smcFunc, $user_info;
	isAllowedTo('bscus_moderate');
	$reason = BSCUS_clean_text($reason, 200);
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE id_member = {int:m}', array('m' => (int) $member));
	if (!$smcFunc['db_affected_rows']())
		return false;
	BSCUS_invalidate_record($member);
	if ((int) $member !== (int) $user_info['id']) {
		$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
			array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
			array(time(), (int) $member, 0, '', 'bscus', (int) $member, 'removed', 0, json_encode(array('reason' => $reason))), array('id_alert'));
		updateMemberData((int) $member, array('alerts' => '+'));
	}
	BSCUS_changed($member, null, (int) $user_info['id']);
	return true;
}

/** Tells other mods a status changed. $row is null when it was cleared or removed. */
function BSCUS_changed($member, $row, $by) {
	call_integration_hook('integrate_bscus_status_changed', array((int) $member, $row, (int) $by));
	if (function_exists('BSAPI_event'))
		BSAPI_event('member.status_changed', array('member' => array('id' => (int) $member), 'status' => $row ? array('emoji' => $row['emoji'], 'text' => $row['status_text'],
			'away' => (bool) $row['is_away'], 'expires_at' => (int) $row['expires_at']) : null, 'by' => (int) $by));
	if ($row && !empty($row['is_away']) && function_exists('BSAR_emit'))
		BSAR_emit('bscus_away_set', 'bscus:away:' . (int) $member . ':' . (int) $row['updated_at'], array('member' => (int) $member));
}

/* =========================================================================
 * Display
 * ====================================================================== */

function BSCUS_status_html($member) {
	global $txt, $modSettings;
	$status = BSCUS_record($member);
	if (!$status)
		return '';
	BSCUS_load_lang();
	$text = $status['status_text'];
	censorText($text);
	$label = trim($status['emoji'] . ' ' . $text);
	$away = !empty($modSettings['bscus_allow_away']) && !empty($status['is_away']);
	if ($label === '' && !$away)
		return '';
	$esc = static function ($s) { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); };
	$line = $esc($label);
	if ($away) {
		$awayText = (int) $status['expires_at'] ? sprintf($txt['bscus_away_until'], timeformat((int) $status['expires_at'])) : $txt['bscus_away'];
		$line .= ($line !== '' ? ' ' : '') . '<span class="bscus-away">' . $esc($awayText) . '</span>';
	}
	$title = !$away && (int) $status['expires_at'] ? ' title="' . $esc(sprintf($txt['bscus_until'], timeformat((int) $status['expires_at']))) . '"' : '';
	return '<div class="bscus-status' . ($away ? ' bscus-is-away' : '') . '"' . $title . '>' . (!empty($modSettings['bscus_show_label']) ? '<strong>' . $esc($txt['bscus_status_label']) . '</strong>' : '')
		. '<div class="bscus-status-text">' . $line . '</div></div>';
}
function BSCUS_placement() {
	global $modSettings;
	$p = $modSettings['bscus_placement'] ?? 'below_avatar';
	return in_array($p, BSCUS_placements(), true) ? $p : 'below_avatar';
}
function BSCUS_show_in($where) {
	global $modSettings;
	// Settings that predate 1.1.1 don't exist yet: treat them as on.
	return !isset($modSettings['bscus_show_' . $where]) || !empty($modSettings['bscus_show_' . $where]);
}
function BSCUS_add_to_output(&$output, $member) {
	$html = BSCUS_status_html((int) $member);
	if ($html !== '')
		$output['custom_fields'][BSCUS_placement()][] = array('col_name' => 'bscus_status', 'value' => $html, 'title' => '', 'placement' => 0);
}
/** integrate_prepare_display_context (topic posts) */
function BSCUS_display(&$output, &$message, $counter) {
	if (BSCUS_show_in('posts'))
		BSCUS_add_to_output($output, $output['member']['id'] ?? 0);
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
	// The summary page has no signature-relative spots worth using, so those fall back to below the avatar.
	$wanted = in_array(BSCUS_placement(), array('below_avatar', 'above_member', 'bottom_poster'), true) ? BSCUS_placement() : 'below_avatar';
	$placement = array_search($wanted, $context['cust_profile_fields_placement'] ?? array(), true);
	if ($placement === false)
		$placement = array_search('below_avatar', $context['cust_profile_fields_placement'] ?? array(), true);
	if ($placement === false)
		return;
	$html = BSCUS_status_html($member);
	if ($html !== '')
		$context['custom_fields'][] = array('colname' => 'bscus_status', 'placement' => $placement, 'output_html' => $html);
}
function BSCUS_load_theme() {
	global $modSettings;
	if (!empty($modSettings['bscus_enabled']))
		loadCSSFile('bscus.css', array('minimize' => true, 'default_theme' => true), 'bscus_css');
}
function BSCUS_credits() {
	global $context, $txt;
	BSCUS_load_lang();
	$context['credits_modifications'][] = sprintf($txt['bscus_credits'], BSCUS_VERSION);
}

/** integrate_fetch_alerts: link and reason for "a moderator removed your status". */
function BSCUS_fetch_alerts(&$alerts, &$formats) {
	global $scripturl, $txt;
	$loaded = false;
	foreach ($alerts as $id => $a) {
		if (($a['content_type'] ?? '') !== 'bscus')
			continue;
		if (!$loaded) {
			BSCUS_load_lang();
			$loaded = true;
		}
		$reason = trim((string) ($a['extra']['reason'] ?? ''));
		$alerts[$id]['extra']['content_link'] = $scripturl . '?action=profile;area=bscus';
		$alerts[$id]['extra']['reason'] = $reason !== '' ? sprintf($txt['bscus_alert_reason'], htmlspecialchars($reason, ENT_QUOTES, 'UTF-8')) : '';
	}
}

/** integrate_delete_members: deleted accounts leave no orphaned statuses behind. */
function BSCUS_delete_members($users) {
	global $smcFunc;
	$users = array_filter(array_map('intval', (array) $users));
	if ($users)
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE id_member IN ({array_int:users})', array('users' => array_values($users)));
}

/** integrate_bsar_triggers (Automation Rules) */
function BSCUS_bsar_triggers(&$types) {
	global $txt;
	BSCUS_load_lang();
	if (!isset($types['bscus_away_set']))
		$types['bscus_away_set'] = $txt['bscus_bsar_away'];
}

/* =========================================================================
 * Moderation Center: every current status, with removal
 * ====================================================================== */

function BSCUS_moderate_areas(&$areas) {
	global $txt, $modSettings;
	if (empty($modSettings['bscus_enabled']))
		return;
	BSCUS_load_lang();
	$section = isset($areas['members']) ? 'members' : 'main';
	$areas[$section]['areas']['bscus'] = array('label' => $txt['bscus_title'], 'file' => 'BoredSkullCustomStatus.php', 'function' => 'BSCUS_mod_list', 'icon' => 'members', 'permission' => array('bscus_moderate'));
}

function BSCUS_mod_list() {
	global $context, $smcFunc, $txt, $scripturl;
	isAllowedTo('bscus_moderate');
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['member'])) {
		checkSession('post');
		BSCUS_remove((int) $_POST['member'], is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '');
		$_SESSION['bscus_removed'] = true;
		redirectexit('action=moderate;area=bscus');
	}
	$find = isset($_GET['find']) && is_string($_GET['find']) ? trim(html_entity_decode($_GET['find'], ENT_QUOTES, 'UTF-8')) : '';
	$awayOnly = !empty($_GET['away']);
	$perPage = 50;
	$where = '(s.expires_at = {int:zero} OR s.expires_at > {int:now})';
	$params = array('zero' => 0, 'now' => time(), 'esc' => '!', 'limit' => $perPage);
	if ($find !== '') {
		$where .= ' AND (LOWER(s.status_text) LIKE {string:find} ESCAPE {string:esc} OR LOWER(m.real_name) LIKE {string:find} ESCAPE {string:esc})';
		$params['find'] = '%' . strtr($smcFunc['strtolower']($find), array('!' => '!!', '%' => '!%', '_' => '!_')) . '%';
	}
	if ($awayOnly) {
		$where .= ' AND s.is_away = {int:one}';
		$params['one'] = 1;
	}
	$r = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bscus_status AS s LEFT JOIN {db_prefix}members AS m ON (m.id_member = s.id_member) WHERE ' . $where, $params);
	list ($total) = $smcFunc['db_fetch_row']($r);
	$smcFunc['db_free_result']($r);
	$total = (int) $total;
	$start = max(0, (int) ($_GET['start'] ?? 0));
	if ($start >= $total)
		$start = max(0, $total - 1 - (($total - 1) % $perPage));
	$params['start'] = $start - ($start % $perPage);
	$r = $smcFunc['db_query']('', 'SELECT s.id_member, s.emoji, s.status_text, s.expires_at, s.is_away, s.updated_at, m.real_name
		FROM {db_prefix}bscus_status AS s LEFT JOIN {db_prefix}members AS m ON (m.id_member = s.id_member)
		WHERE ' . $where . ' ORDER BY s.updated_at DESC LIMIT {int:limit} OFFSET {int:start}', $params);
	$context['bscus_rows'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bscus_rows'][] = $row;
	$smcFunc['db_free_result']($r);
	$base = $scripturl . '?action=moderate;area=bscus' . ($find !== '' ? ';find=' . urlencode($find) : '') . ($awayOnly ? ';away=1' : '');
	$context['bscus_page_index'] = constructPageIndex($base, $params['start'], $total, $perPage);
	$context['bscus_total'] = $total;
	$context['bscus_away_only'] = $awayOnly;
	$context['bscus_find'] = $find;
	$context['bscus_start'] = $params['start'];
	$context['bscus_removed'] = !empty($_SESSION['bscus_removed']);
	unset($_SESSION['bscus_removed']);
	$context['page_title'] = $txt['bscus_title'];
	$context['sub_template'] = 'bscus_mod_list';
}

/* =========================================================================
 * Public read-only API (unchanged since 1.0.8)
 * ====================================================================== */

function BSCUS_away_info($member) {
	global $modSettings;
	if (empty($modSettings['bscus_allow_away']))
		return null;
	$status = BSCUS_record($member);
	if (!$status || empty($status['is_away']))
		return null;
	return array('away' => true, 'message' => $status['status_text'], 'emoji' => $status['emoji'], 'expires_at' => (int) $status['expires_at']);
}
function BSCUS_mention_warning_supported() {
	$supported = false;
	call_integration_hook('integrate_bscus_mention_warning_support', array(&$supported));
	return $supported === true;
}
function BSCUS_provide_away_info($member, &$info) {
	$status = BSCUS_away_info($member);
	if ($status !== null)
		$info = $status;
}
function BSCUS_daily_cleanup() {
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE expires_at > {int:zero} AND expires_at <= {int:now}', array('zero' => 0, 'now' => time()));
}
