<?php
/**
 * BoredSkull Custom User Status 1.2.1 - setting, listing, moderating and configuring statuses.
 *
 * @package Custom User Status
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF')) die('No direct access...');
require_once(__DIR__ . '/BoredSkullCustomStatus.php');

/* =========================================================================
 * Text, moods, quick statuses and end times
 * ====================================================================== */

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
/** One emoji or symbol. Families and flags are built from several characters, so up to 10 are allowed. */
function BSCUS_valid_emoji($emoji) {
	if ($emoji === '')
		return true;
	if (strpos($emoji, chr(92)) !== false || !preg_match('//u', $emoji) || preg_match('~[<>\[\]{}/|\x00-\x1F\x7F]~u', $emoji))
		return false;
	return BSCUS_utf8_length($emoji) <= 10 && strlen($emoji) <= 40;
}
function BSCUS_valid_color($color) {
	return is_string($color) && preg_match('~^#[0-9a-f]{6}$~iD', $color) ? strtolower($color) : '';
}
/** Colours offered for the badge. Members can pick any other as well. */
function BSCUS_palette() {
	return array('#d64545', '#e07b39', '#e3b341', '#5a9a4c', '#2f8f83', '#2f7fb8', '#5a63c9', '#8f5fbf', '#c95a94', '#6b7280');
}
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
/** Quick statuses: a list of emoji, text, duration, away. Before 1.2.0 they were lines of "emoji|text|duration|away". */
function BSCUS_presets() {
	global $modSettings;
	$raw = (string) ($modSettings['bscus_presets'] ?? '');
	$list = json_decode($raw, true);
	if (!is_array($list)) {
		$list = array();
		foreach (preg_split('/\R/u', BSCUS_plain($raw)) as $line) {
			$parts = array_map('trim', explode('|', $line));
			if (count($parts) > 1)
				$list[] = array('emoji' => $parts[0], 'text' => $parts[1], 'duration' => strtolower($parts[2] ?? ''), 'away' => strtolower($parts[3] ?? '') === 'away');
		}
	}
	return BSCUS_presets_clean($list);
}
function BSCUS_presets_clean(array $list) {
	$out = array();
	foreach ($list as $p) {
		$get = function ($k) use ($p) { return is_array($p) && isset($p[$k]) && is_string($p[$k]) ? trim($p[$k]) : ''; };
		$emoji = BSCUS_valid_emoji($get('emoji')) ? $get('emoji') : '';
		$text = BSCUS_utf8_length($get('text')) < 0 ? '' : BSCUS_clean_text($get('text'), 140);
		if ($emoji === '' && $text === '')
			continue;
		$out[] = array('emoji' => $emoji, 'text' => $text, 'duration' => in_array($get('duration'), BSCUS_preset_durations(), true) ? $get('duration') : 'never', 'away' => !empty($p['away']));
		if (count($out) >= 12)
			break;
	}
	return $out;
}

/** Saves the moods from the settings page, in the order given. Moods that are gone are taken off members' statuses. */
function BSCUS_moods_save(array $rows) {
	global $smcFunc;
	$old = BSCUS_moods();
	$next = $old ? max(array_keys($old)) : 0;
	$keep = $order = array();
	foreach ($rows as $key => $row) {
		if (!is_array($row) || !empty($row['delete']))
			continue;
		$get = function ($k) use ($row) { return isset($row[$k]) && is_string($row[$k]) && BSCUS_utf8_length($row[$k]) >= 0 ? trim($row[$k]) : ''; };
		$name = BSCUS_clean_text($get('name'), 40);
		$emoji = BSCUS_valid_emoji($get('emoji')) ? $get('emoji') : '';
		if ($name === '' && $emoji === '')
			continue;
		$id = ctype_digit((string) $key) && isset($old[(int) $key]) ? (int) $key : ++$next;
		$keep[$id] = array('id' => $id, 'emoji' => $emoji, 'name' => $name, 'about' => BSCUS_clean_text($get('about'), 120), 'color' => !empty($row['colored']) ? BSCUS_valid_color($get('color')) : '', 'active' => !empty($row['active']) ? 1 : 0);
		$order[$id] = array((int) $get('order'), count($order));
		if (count($keep) >= 60)
			break;
	}
	uksort($keep, function ($a, $b) use ($order) { return $order[$a] <=> $order[$b]; });
	// json_encode writes emoji as plain letters and digits, so any database can hold them.
	updateSettings(array('bscus_moods' => json_encode(array_values($keep))));
	$gone = array_values(array_diff(array_keys($old), array_keys($keep)));
	if ($gone) {
		$smcFunc['db_query']('', 'UPDATE {db_prefix}bscus_status SET mood = {int:none} WHERE mood IN ({array_int:gone})', array('none' => 0, 'gone' => $gone));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE mood = {int:none} AND is_away = {int:none} AND emoji = {string:blank} AND status_text = {string:blank}', array('none' => 0, 'blank' => ''));
	}
	BSCUS_forget_cached();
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
 * Saving
 * ====================================================================== */

/** SMF can keep loaded members for a few minutes at its highest cache level. */
function BSCUS_forget_cached($member = 0) {
	global $cache_enable, $user_profile;
	if ($member) {
		unset($GLOBALS['bscus_request_cache'][$member]);
		if (isset($user_profile[$member]))
			unset($user_profile[$member]['bscus_updated']);
		if (!empty($cache_enable) && $cache_enable >= 3)
			foreach (array('normal', 'profile') as $set)
				cache_put_data('member_data-' . $set . '-' . $member, null, 120);
	}
	elseif (!empty($cache_enable) && $cache_enable >= 3)
		clean_cache();
	cache_put_data('bscus_board_index', null, 300);
}
function BSCUS_delete($member) {
	global $smcFunc;
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bscus_status WHERE id_member = {int:m}', array('m' => (int) $member));
	$gone = (bool) $smcFunc['db_affected_rows']();
	BSCUS_forget_cached((int) $member);
	return $gone;
}

/** Checks and saves a member's status. Returns true, or the name of what's wrong. */
function BSCUS_save($member, $post) {
	global $smcFunc, $modSettings;
	$member = (int) $member;
	// Malformed inputs are invalid, never an empty or coerced status.
	if (!is_array($post) || !isset($post['status_text']))
		return 'invalid_input';
	foreach (array('status_text', 'emoji', 'expires_date', 'is_away', 'clear_after', 'mood', 'color', 'own_color') as $k)
		if (isset($post[$k]) && (!is_string($post[$k]) || BSCUS_utf8_length($post[$k]) < 0))
			return 'invalid_input';
	$text = BSCUS_clean_text($post['status_text'], BSCUS_utf8_length($post['status_text']));
	if (BSCUS_utf8_length($text) > BSCUS_max_chars())
		return 'too_long';
	$emoji = trim($post['emoji'] ?? '');
	if (!BSCUS_valid_emoji($emoji))
		return 'invalid_emoji';
	$away = !empty($modSettings['bscus_allow_away']) && ($post['is_away'] ?? '') === '1' ? 1 : 0;
	$current = BSCUS_record($member);
	$mood = (int) ($post['mood'] ?? 0);
	$moods = BSCUS_moods();
	// A mood that has been switched off can be kept by whoever has it, but not picked.
	if ($mood && (empty($modSettings['bscus_moods_on']) || !isset($moods[$mood]) || (empty($moods[$mood]['active']) && (int) ($current['mood'] ?? 0) !== $mood)))
		return 'invalid_input';
	$color = $post['color'] ?? '';
	if ($color === 'own')
		$color = $post['own_color'] ?? '';
	$color = $mood && !empty($modSettings['bscus_colors']) ? BSCUS_valid_color($color) : '';
	if ($text === '' && $emoji === '' && !$away && !$mood) {
		if (BSCUS_delete($member))
			BSCUS_changed($member, null, $member);
		return true;
	}
	// 1.0.x forms sent only a date; a date with no choice means "until that date".
	$duration = $post['clear_after'] ?? ((($post['expires_date'] ?? '') !== '') ? 'date' : 'never');
	if ($duration === 'keep') {
		// "Keep current": the stored end time, provided it hasn't passed while the form was open.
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
	$row = array('id_member' => $member, 'emoji' => $emoji, 'status_text' => $text, 'expires_at' => $expiry, 'is_away' => $away, 'updated_at' => time(), 'mood' => $mood, 'color' => $color);
	$smcFunc['db_insert']('replace', '{db_prefix}bscus_status',
		array('id_member' => 'int', 'emoji' => 'string', 'status_text' => 'string', 'expires_at' => 'int', 'is_away' => 'int', 'updated_at' => 'int', 'mood' => 'int', 'color' => 'string'),
		array_values($row), array('id_member'));
	BSCUS_forget_cached($member);
	BSCUS_changed($member, $row, $member);
	return true;
}

/** Staff removal: deletes the status and tells the member why. */
function BSCUS_remove($member, $reason) {
	global $smcFunc, $user_info;
	isAllowedTo('bscus_moderate');
	$reason = BSCUS_clean_text($reason, 200);
	if (!BSCUS_delete($member))
		return false;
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
		BSAPI_event('member.status_changed', array('member' => array('id' => (int) $member), 'status' => $row ? array('emoji' => $row['emoji'], 'text' => $row['status_text'], 'mood' => BSCUS_moods()[(int) $row['mood']]['name'] ?? '',
			'away' => (bool) $row['is_away'], 'expires_at' => (int) $row['expires_at']) : null, 'by' => (int) $by));
	if ($row && !empty($row['is_away']) && function_exists('BSAR_emit'))
		BSAR_emit('bscus_away_set', 'bscus:away:' . (int) $member . ':' . (int) $row['updated_at'], array('member' => (int) $member));
	if ($row && !empty($row['mood']) && function_exists('BSAR_emit'))
		BSAR_emit('bscus_mood_set', 'bscus:mood:' . (int) $member . ':' . (int) $row['updated_at'], array('member' => (int) $member, 'value' => (int) $row['mood']));
}
/* =========================================================================
 * Profile area
 * ====================================================================== */

function BSCUS_profile($memID) {
	global $context, $user_info, $txt, $modSettings;
	$memID = (int) $memID;
	$owner = $memID === (int) $user_info['id'];
	if (empty($modSettings['bscus_enabled']) || $user_info['is_guest'] || ($owner && !allowedTo('bscus_set')) || (!$owner && !allowedTo('bscus_moderate')))
		fatal_lang_error('no_access', false);
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	BSCUS_css();
	$context['bscus_member'] = $memID;
	$context['page_title'] = $txt['bscus_title'];
	$posted = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';

	// Staff looking at someone else: see the status and remove it, never edit it.
	if (!$owner) {
		if ($posted && isset($_POST['bscus_remove'])) {
			checkSession('post');
			BSCUS_remove($memID, is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '');
			redirectexit('action=profile;u=' . $memID . ';area=bscus');
		}
		$context['bscus_data'] = BSCUS_record($memID);
		$context['bscus_html'] = BSCUS_status_html($memID);
		$context['sub_template'] = 'bscus_moderate_one';
		return;
	}

	$data = BSCUS_record($memID);
	$submitted = null;
	if ($posted && (isset($_POST['bscus_save']) || isset($_POST['bscus_clear']) || isset($_POST['preset']))) {
		checkSession('post');
		$post = $_POST;
		if (isset($_POST['bscus_clear']))
			$post = array('status_text' => '');
		elseif (isset($_POST['preset'])) {
			$p = is_string($_POST['preset']) ? BSCUS_presets()[(int) $_POST['preset']] ?? null : null;
			if (!$p)
				fatal_lang_error('no_access', false);
			// A quick status changes the message. The mood stays.
			$post = array('status_text' => BSCUS_utf8_slice($p['text'], BSCUS_max_chars()), 'emoji' => $p['emoji'], 'clear_after' => $p['duration'], 'is_away' => $p['away'] ? '1' : '0',
				'mood' => (string) (!empty($modSettings['bscus_moods_on']) && isset(BSCUS_moods()[(int) ($data['mood'] ?? 0)]) ? $data['mood'] : 0), 'color' => (string) ($data['color'] ?? ''));
		}
		$r = BSCUS_save($memID, $post);
		if ($r === true) {
			$_SESSION['bscus_saved'] = true;
			redirectexit('action=profile;u=' . $memID . ';area=bscus');
		}
		$context['bscus_error'] = $txt['bscus_' . $r] ?? $txt['bscus_invalid_input'];
		$submitted = array();
		foreach (array('emoji' => '', 'status_text' => '', 'expires_date' => '', 'clear_after' => 'never', 'mood' => '0', 'color' => '', 'own_color' => '') as $k => $default)
			$submitted[$k] = is_string($post[$k] ?? null) ? $post[$k] : $default;
		if ($submitted['color'] === 'own')
			$submitted['color'] = BSCUS_valid_color($submitted['own_color']);
		$submitted['is_away'] = ($post['is_away'] ?? '') === '1';
	}
	$context['bscus_saved'] = !empty($_SESSION['bscus_saved']);
	unset($_SESSION['bscus_saved']);
	$context['bscus_data'] = ($submitted ?? ($data ?: array())) + array('emoji' => '', 'status_text' => '', 'expires_at' => 0, 'is_away' => 0, 'mood' => 0, 'color' => '');
	// Re-saving a status that already has an end time keeps that time unless the member picks another.
	$context['bscus_current_expiry'] = $data && (int) $data['expires_at'] > 0 ? (int) $data['expires_at'] : 0;
	$context['bscus_presets'] = BSCUS_presets();
	$context['bscus_moods'] = array();
	if (!empty($modSettings['bscus_moods_on']))
		foreach (BSCUS_moods() as $id => $m)
			if (!empty($m['active']) || (int) ($data['mood'] ?? 0) === $id)
				$context['bscus_moods'][$id] = $m;
	$context['bscus_preview'] = BSCUS_status_html($memID);
	$tz = BSCUS_tz();
	$today = new DateTimeImmutable('today', $tz);
	$context['bscus_min_date'] = $today->format('Y-m-d');
	$context['bscus_max_date'] = $today->modify('+' . BSCUS_max_days() . ' days')->format('Y-m-d');
	$context['bscus_tz_name'] = $tz->getName();
	$context['bscus_mention_warning'] = !empty($modSettings['bscus_allow_away']) && BSCUS_mention_warning_supported();
	$context['sub_template'] = 'bscus_editor';
	BSCUS_script(array(
		'max' => BSCUS_max_chars(),
		'label' => !empty($modSettings['bscus_show_label']) ? $txt['bscus_status_label'] : '',
		'away' => $txt['bscus_away'],
		'left' => $txt['bscus_chars_left'],
		'empty' => $txt['bscus_preview_empty'],
	));
}

/** The editor's script: live preview, characters left, emoji chooser. Everything works without it too. */
function BSCUS_script($config = array()) {
	global $txt;
	$config += array('pick' => $txt['bscus_pick'], 'groups' => explode('|', $txt['bscus_emoji_groups']));
	addInlineJavaScript('var bscus_config = ' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ';');
	loadJavaScriptFile('bscus.js', array('minimize' => true, 'defer' => true, 'default_theme' => true), 'bscus_js');
}

/* =========================================================================
 * Everybody's statuses, the board index, and writing to somebody who is away
 * ====================================================================== */

/** How many members have each mood now, and how many are away. */
function BSCUS_counts() {
	global $smcFunc;
	$counts = array('moods' => array(), 'away' => 0, 'all' => 0);
	$r = $smcFunc['db_query']('', 'SELECT s.mood, s.is_away, COUNT(*) FROM {db_prefix}bscus_status AS s INNER JOIN {db_prefix}members AS m ON (m.id_member = s.id_member AND m.is_activated = {int:active})
		WHERE (s.expires_at = {int:zero} OR s.expires_at > {int:now}) GROUP BY s.mood, s.is_away', array('active' => 1, 'zero' => 0, 'now' => time()));
	while (list ($mood, $away, $n) = $smcFunc['db_fetch_row']($r)) {
		$counts['all'] += $n;
		if ($away)
			$counts['away'] += $n;
		if ($mood && isset(BSCUS_moods()[(int) $mood]))
			$counts['moods'][(int) $mood] = ($counts['moods'][(int) $mood] ?? 0) + $n;
	}
	$smcFunc['db_free_result']($r);
	arsort($counts['moods']);
	return $counts;
}

/** action=statuses */
function BSCUS_list() {
	global $context, $smcFunc, $txt, $scripturl, $modSettings;
	BSCUS_load_lang();
	if (!BSCUS_show_in('list'))
		fatal_lang_error('no_access', false);
	isAllowedTo('view_mlist');
	loadTemplate('BoredSkullCustomStatus');
	BSCUS_css();
	$context['bscus_counts'] = BSCUS_counts();
	$mood = (int) ($_GET['mood'] ?? 0);
	$away = !empty($_GET['away']) && !empty($modSettings['bscus_allow_away']);
	$where = '(s.expires_at = {int:zero} OR s.expires_at > {int:now}) AND m.is_activated = {int:active}' . ($mood ? ' AND s.mood = {int:mood}' : '') . ($away ? ' AND s.is_away = {int:active}' : '');
	$params = array('zero' => 0, 'now' => time(), 'active' => 1, 'mood' => $mood, 'limit' => 30);
	$r = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}bscus_status AS s INNER JOIN {db_prefix}members AS m ON (m.id_member = s.id_member) WHERE ' . $where, $params);
	list ($total) = $smcFunc['db_fetch_row']($r);
	$smcFunc['db_free_result']($r);
	$start = (int) ($_REQUEST['start'] ?? 0);
	$url = $scripturl . '?action=statuses' . ($mood ? ';mood=' . $mood : '') . ($away ? ';away=1' : '');
	$context['bscus_page_index'] = constructPageIndex($url, $start, (int) $total, 30);
	$r = $smcFunc['db_query']('', 'SELECT s.*, m.real_name FROM {db_prefix}bscus_status AS s INNER JOIN {db_prefix}members AS m ON (m.id_member = s.id_member)
		WHERE ' . $where . ' ORDER BY s.updated_at DESC, s.id_member DESC LIMIT {int:limit} OFFSET {int:start}', $params + array('start' => $start));
	$context['bscus_rows'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		if (($row['html'] = BSCUS_row_html($row, false)) !== '')
			$context['bscus_rows'][] = $row;
	$smcFunc['db_free_result']($r);
	$context['bscus_mood'] = $mood;
	$context['bscus_away_only'] = $away;
	$context['page_title'] = $txt['bscus_list'];
	$context['robot_no_index'] = true;
	$context['linktree'][] = array('name' => $txt['bscus_list'], 'url' => $scripturl . '?action=statuses');
	$context['sub_template'] = 'bscus_list';
}

/** Board index: how everybody is feeling. Counted again every five minutes at most, if SMF's cache is on. */
function BSCUS_info_center() {
	global $context;
	$counts = cache_get_data('bscus_board_index', 300);
	if (!is_array($counts))
		cache_put_data('bscus_board_index', $counts = BSCUS_counts(), 300);
	if (empty($counts['all']))
		return;
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	BSCUS_css();
	$context['bscus_counts'] = $counts;
	$context['info_center'][] = array('tpl' => 'bscus', 'txt' => 'bscus_list');
}

function BSCUS_pm_notice() {
	global $context, $txt;
	$away = array();
	$to = array();
	foreach (array('to', 'bcc') as $kind)
		foreach ((array) ($context['recipients'][$kind] ?? array()) as $person)
			if (!empty($person['id']))
				$to[(int) $person['id']] = $person['name'];
	BSCUS_preload(array_keys($to));
	foreach ($to as $id => $name)
		if ($info = BSCUS_away_info($id))
			$away[] = array('name' => $name, 'until' => $info['expires_at'], 'html' => BSCUS_status_html($id));
	if (!$away)
		return;
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	BSCUS_css();
	$context['bscus_pm_away'] = $away;
	$context['template_layers'][] = 'bscus_pm';
}

/* =========================================================================
 * Moderation Center: every current status, with removal
 * ====================================================================== */

function BSCUS_mod_list() {
	global $context, $smcFunc, $txt, $scripturl;
	isAllowedTo('bscus_moderate');
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	BSCUS_css();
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
		$moods = array();
		foreach (BSCUS_moods() as $id => $mood)
			if (stripos($mood['name'], $find) !== false)
				$moods[] = $id;
		$where .= ' AND (LOWER(s.status_text) LIKE {string:find} ESCAPE {string:esc} OR LOWER(m.real_name) LIKE {string:name} ESCAPE {string:esc}' . ($moods ? ' OR s.mood IN ({array_int:moods})' : '') . ')';
		$params['moods'] = $moods;
		// Names are stored ready for a page, so an & in one is an &amp;.
		$params['name'] = '%' . strtr($smcFunc['strtolower'](htmlspecialchars($find, ENT_QUOTES, 'UTF-8')), array('!' => '!!', '%' => '!%', '_' => '!_')) . '%';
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
	$r = $smcFunc['db_query']('', 'SELECT s.*, m.real_name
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
 * Settings
 * ====================================================================== */

function BSCUS_admin() {
	global $context, $txt, $scripturl, $sourcedir, $modSettings;
	isAllowedTo('admin_forum');
	BSCUS_load_lang();
	loadTemplate('BoredSkullCustomStatus');
	BSCUS_css();
	$url = $scripturl . '?action=admin;area=modsettings;sa=bscus';
	$tab = in_array($_GET['tab'] ?? '', array('moods', 'quick'), true) ? $_GET['tab'] : 'settings';
	$context['page_title'] = $txt['bscus_title'];
	$context['robot_no_index'] = true;
	$context['bscus_tab'] = $tab;
	$context['bscus_url'] = $url . ($tab !== 'settings' ? ';tab=' . $tab : '');

	if ($tab !== 'settings') {
		if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
			checkSession('post');
			$rows = (array) ($_POST['row'] ?? array());
			if ($tab === 'moods')
				BSCUS_moods_save($rows);
			else {
				uasort($rows, function ($a, $b) { return (int) (((array) $a)['order'] ?? 0) <=> (int) (((array) $b)['order'] ?? 0); });
				updateSettings(array('bscus_presets' => json_encode(BSCUS_presets_clean(array_filter($rows, function ($r) { return is_array($r) && empty($r['delete']); })))));
			}
			$_SESSION['adm-save'] = true;
			redirectexit('action=admin;area=modsettings;sa=bscus;tab=' . $tab);
		}
		$context['bscus_done'] = !empty($_SESSION['adm-save']);
		unset($_SESSION['adm-save']);
		if ($tab === 'moods') {
			$context['bscus_moods'] = BSCUS_moods();
			$context['bscus_counts'] = BSCUS_counts();
		}
		else
			$context['bscus_presets'] = BSCUS_presets();
		$context['sub_template'] = 'bscus_admin_' . $tab;
		BSCUS_script();
		return;
	}

	require_once($sourcedir . '/ManageServer.php');
	$placements = array();
	foreach (BSCUS_placements() as $p)
		$placements[$p] = $txt['bscus_place_' . $p];
	$config = array(
		array('check', 'bscus_enabled'),
		array('check', 'bscus_moods_on'),
		array('check', 'bscus_colors'),
		array('check', 'bscus_allow_away'),
		array('int', 'bscus_max_days', 'min' => 1, 'max' => 365),
		array('int', 'bscus_max_chars', 'min' => 10, 'max' => 140),
		'',
		array('select', 'bscus_placement', $placements),
		array('check', 'bscus_show_label'),
		array('check', 'bscus_show_posts'),
		array('check', 'bscus_show_pm'),
		array('check', 'bscus_show_profile'),
		array('check', 'bscus_show_list', 'subtext' => sprintf($txt['bscus_show_list_help'], $scripturl . '?action=statuses')),
		array('check', 'bscus_board_index'),
		array('check', 'bscus_guests'),
	);
	if (isset($_GET['save'])) {
		checkSession('post');
		$_POST['bscus_max_days'] = max(1, min(365, (int) ($_POST['bscus_max_days'] ?? 30)));
		$_POST['bscus_max_chars'] = max(10, min(140, (int) ($_POST['bscus_max_chars'] ?? 60)));
		if (!in_array($_POST['bscus_placement'] ?? '', BSCUS_placements(), true))
			$_POST['bscus_placement'] = 'below_avatar';
		saveDBSettings($config);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=bscus');
	}
	$context['post_url'] = $url . ';save';
	$context['settings_title'] = $txt['bscus_title'];
	$context['settings_insert_above'] = BSCUS_admin_tabs() . '<div class="information">' . sprintf($txt['bscus_admin_perms'], $scripturl . '?action=admin;area=permissions') . '</div>';
	prepareDBSettingContext($config);
}
function BSCUS_admin_tabs() {
	global $context, $txt, $scripturl;
	$html = '<div class="bscus-tabs">';
	foreach (array('settings', 'moods', 'quick') as $t)
		$html .= '<a class="button' . ($t === $context['bscus_tab'] ? ' active" aria-current="page' : '') . '" href="' . $scripturl . '?action=admin;area=modsettings;sa=bscus' . ($t !== 'settings' ? ';tab=' . $t : '') . '">' . $txt['bscus_tab_' . $t] . '</a> ';
	return $html . '</div>';
}
