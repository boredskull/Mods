<?php
/**
 * Alerts Pro: the dropdown, the alert centre and what they do.
 *
 * @package AlertsPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.2.0
 */
// SPDX-License-Identifier: ISC
if (!defined('SMF')) die('No direct access...');

/* ------------------------------------------------------------------ *
 * Helpers
 * ------------------------------------------------------------------ */

function alertspro_e($v)
{
	return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function alertspro_ids($value, $limit = 100)
{
	if (!is_array($value))
		$value = preg_split('/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY);
	return array_slice(array_values(array_unique(array_filter(array_map(function ($v) {
		return is_scalar($v) && ctype_digit((string) $v) ? (int) $v : 0;
	}, $value), function ($v) {
		return $v > 0;
	}))), 0, $limit);
}

function alertspro_plain($html)
{
	return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) $html), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
}

/** Escape plain alert text and embolden the first occurrence of the sender's name. */
function alertspro_highlight($plain, $name)
{
	$html = alertspro_e($plain);
	$name = trim((string) $name);
	if ($name === '')
		return $html;
	$n = alertspro_e($name);
	$pos = strpos($html, $n);
	return $pos === false ? $html : substr_replace($html, '<strong>' . $n . '</strong>', $pos, strlen($n));
}

function alertspro_category($a)
{
	$action = strtolower((string) ($a['content_action'] ?? ''));
	$type = strtolower((string) ($a['content_type'] ?? ''));
	if (strpos($action, 'mention') !== false || strpos($type, 'mention') !== false)
		return 'mentions';
	if (preg_match('/like|react|thank/', $action . ' ' . $type))
		return 'reactions';
	if (preg_match('/reply|comment|quote/', $action))
		return 'replies';
	if (preg_match('/event|calendar|birthday/', $type . ' ' . $action))
		return 'events';
	if (in_array($type, array('msg', 'topic', 'board'), true))
		return 'forum';
	if (preg_match('/profile|member|buddy|group|register/', $type . ' ' . $action))
		return 'members';
	return 'other';
}

function alertspro_topic($a)
{
	if (isset($a['extra']['topic']))
		return (int) $a['extra']['topic'];
	return ($a['content_type'] ?? '') === 'topic' ? (int) $a['content_id'] : 0;
}

/** Moderation, administration and system alerts are never muted by inference. */
function alertspro_mutable($a)
{
	$cat = alertspro_category($a);
	return in_array($cat, array('mentions', 'reactions', 'replies', 'forum'), true)
		&& !preg_match('/report|unapproved|moder|approve|warn|ban|lock|move|remove|delete/i', (string) ($a['content_action'] ?? ''));
}

function alertspro_muted($a, $p)
{
	if (!alertspro_mutable($a))
		return false;
	$topic = alertspro_topic($a);
	return in_array((int) ($a['sender_id'] ?? 0), alertspro_ids($p['muted_members'], 200), true)
		|| ($topic && in_array($topic, alertspro_ids($p['muted_topics'], 200), true));
}

function alertspro_quiet($p, $minute, $now)
{
	if ((int) $p['dnd_until'] > $now)
		return true;
	$s = (int) $p['quiet_start'];
	$e = (int) $p['quiet_end'];
	return $s >= 0 && $e >= 0 && $s !== $e && ($s < $e ? ($minute >= $s && $minute < $e) : ($minute >= $s || $minute < $e));
}

/** Compact relative time: returns array(key, number) for the language layer. */
function alertspro_ago_parts($ts, $now)
{
	$d = max(0, (int) $now - (int) $ts);
	if ($d < 60) return array('now', 0);
	if ($d < 3600) return array('m', intdiv($d, 60));
	if ($d < 86400) return array('h', intdiv($d, 3600));
	if ($d < 604800) return array('d', intdiv($d, 86400));
	if ($d < 31536000) return array('w', intdiv($d, 604800));
	return array('y', intdiv($d, 31536000));
}

function alertspro_ago($ts, $now)
{
	global $txt;
	list($k, $n) = alertspro_ago_parts($ts, $now);
	$key = 'alertspro_ago_' . $k;
	return isset($txt[$key]) ? sprintf($txt[$key], $n) : ($k === 'now' ? 'now' : $n . $k);
}

/** today | yesterday | week | older, evaluated in the member's time zone. */
function alertspro_bucket($ts, $now, $tz = 'UTC')
{
	try { $zone = new DateTimeZone($tz ?: 'UTC'); } catch (Exception $e) { $zone = new DateTimeZone('UTC'); }
	$day = (new DateTime('@' . (int) $ts))->setTimezone($zone)->format('Y-m-d');
	$today = (new DateTime('@' . (int) $now))->setTimezone($zone);
	if ($day === $today->format('Y-m-d'))
		return 'today';
	if ($day === $today->modify('-1 day')->format('Y-m-d'))
		return 'yesterday';
	return ((int) $now - (int) $ts) < 604800 ? 'week' : 'older';
}

function alertspro_group($rows, $enabled)
{
	$groups = array();
	$seen = array();
	foreach ($rows as $id => $a)
	{
		$key = '';
		if ($enabled && in_array($a['category'], array('reactions', 'replies'), true) && (int) $a['content_id'] > 0 && empty($a['meta']['saved']) && empty($a['meta']['priority']) && empty($a['meta']['snooze_until']))
			$key = $a['content_type'] . ':' . $a['content_action'] . ':' . $a['content_id'] . ':' . (empty($a['is_read']) ? '0' : '1');
		if ($key !== '' && isset($seen[$key]) && abs((int) $groups[$seen[$key]]['first']['alert_time'] - (int) $a['alert_time']) <= 3600)
		{
			$groups[$seen[$key]]['items'][$id] = $a;
			continue;
		}
		$groups[$id] = array('first' => $a, 'items' => array($id => $a));
		if ($key !== '')
			$seen[$key] = $id;
	}
	return $groups;
}

function alertspro_snooze_ops()
{
	return array('snooze60' => 3600, 'snooze180' => 10800, 'snooze1440' => 86400, 'snooze10080' => 604800);
}

/** Tomorrow means eight in the morning where the member is, not this time tomorrow. */
function alertspro_snooze_until($op)
{
	global $user_info;
	$ops = alertspro_snooze_ops();
	if ($op !== 'snooze1440')
		return time() + $ops[$op];
	try { $zone = new DateTimeZone(!empty($user_info['timezone']) ? $user_info['timezone'] : date_default_timezone_get()); } catch (Exception $e) { $zone = new DateTimeZone('UTC'); }
	return (new DateTime('tomorrow 08:00', $zone))->getTimestamp();
}

/* ------------------------------------------------------------------ *
 * Data access
 * ------------------------------------------------------------------ */

function alertspro_core()
{
	global $sourcedir;
	require_once($sourcedir . '/Profile-View.php');
	require_once($sourcedir . '/Profile-Modify.php');
}

function alertspro_prefs($member)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}alertspro_prefs WHERE id_member={int:m}', array('m' => $member));
	$p = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return ($p ?: array()) + array('group_alerts' => 1, 'dnd_until' => 0, 'quiet_start' => -1, 'quiet_end' => -1, 'sound' => 0, 'desktop' => 0, 'muted_members' => '', 'muted_topics' => '', 'start_tab' => 0);
}

function alertspro_save_prefs($member, $p)
{
	global $smcFunc;
	$smcFunc['db_insert']('replace', '{db_prefix}alertspro_prefs',
		array('id_member' => 'int', 'group_alerts' => 'int', 'dnd_until' => 'int', 'quiet_start' => 'int', 'quiet_end' => 'int', 'sound' => 'int', 'desktop' => 'int', 'muted_members' => 'string', 'muted_topics' => 'string', 'start_tab' => 'int'),
		array($member, empty($p['group_alerts']) ? 0 : 1, (int) $p['dnd_until'], (int) $p['quiet_start'], (int) $p['quiet_end'], empty($p['sound']) ? 0 : 1, empty($p['desktop']) ? 0 : 1, implode(',', alertspro_ids($p['muted_members'], 200)), implode(',', alertspro_ids($p['muted_topics'], 200)), empty($p['start_tab']) ? 0 : 1),
		array('id_member'));
}

function alertspro_visible($member, $ids, $avatars = false)
{
	if (!$ids)
		return array();
	alertspro_core();
	return fetch_alerts($member, $ids, count($ids), 0, $avatars, false);
}

function alertspro_meta($member, $ids)
{
	global $smcFunc;
	if (!$ids)
		return array();
	$r = $smcFunc['db_query']('', 'SELECT id_alert, saved, priority, snooze_until FROM {db_prefix}alertspro_meta WHERE id_member={int:m} AND id_alert IN ({array_int:ids})', array('m' => $member, 'ids' => $ids));
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$out[$row['id_alert']] = $row;
	$smcFunc['db_free_result']($r);
	return $out;
}

/** The same sorting as alertspro_category(), for the database to do. */
function alertspro_category_sql()
{
	$has = function ($words, $columns) {
		$out = array();
		foreach ($columns as $column)
			foreach ($words as $word)
				$out[] = 'LOWER(a.' . $column . ') LIKE \'%' . $word . '%\'';
		return implode(' OR ', $out);
	};
	$both = array('content_action', 'content_type');
	return '(CASE
		WHEN ' . $has(array('mention'), $both) . ' THEN \'mentions\'
		WHEN ' . $has(array('like', 'react', 'thank'), $both) . ' THEN \'reactions\'
		WHEN ' . $has(array('reply', 'comment', 'quote'), array('content_action')) . ' THEN \'replies\'
		WHEN ' . $has(array('event', 'calendar', 'birthday'), $both) . ' THEN \'events\'
		WHEN LOWER(a.content_type) IN (\'msg\', \'topic\', \'board\') THEN \'forum\'
		WHEN ' . $has(array('profile', 'member', 'buddy', 'group', 'register'), $both) . ' THEN \'members\'
		ELSE \'other\' END)';
}

/** IDs for a view, newest first. $before carries on below an alert already looked at. */
function alertspro_query_ids($member, $filter, $limit, $offset = 0, $before = 0)
{
	global $smcFunc;
	$where = 'a.id_member = {int:m}' . ($before ? ' AND a.id_alert < {int:before}' : '');
	// Saved, flagged and snoozed alerts are few, so start from those.
	$kept = array('saved' => 'p.saved = 1', 'priority' => 'p.priority = 1', 'snoozed' => 'p.snooze_until > {int:now}');
	if (isset($kept[$filter]))
		$where .= ' AND p.id_member = {int:m} AND ' . $kept[$filter];
	else
	{
		$where .= ' AND (p.snooze_until IS NULL OR p.snooze_until <= {int:now})';
		if ($filter === 'unread')
			$where .= ' AND a.is_read = 0';
		elseif (!in_array($filter, array('all', 'muted'), true))
			$where .= ' AND ' . alertspro_category_sql() . ' = {string:filter}';
	}
	$r = $smcFunc['db_query']('', '
		SELECT a.id_alert
		FROM {db_prefix}user_alerts AS a
			' . (isset($kept[$filter]) ? 'INNER' : 'LEFT') . ' JOIN {db_prefix}alertspro_meta AS p ON (p.id_alert = a.id_alert AND p.id_member = a.id_member)
		WHERE ' . $where . '
		ORDER BY a.id_alert DESC
		LIMIT {int:limit} OFFSET {int:offset}',
		array('m' => $member, 'now' => time(), 'limit' => (int) $limit, 'offset' => (int) $offset, 'before' => (int) $before, 'filter' => $filter));
	$ids = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$ids[] = (int) $row['id_alert'];
	$smcFunc['db_free_result']($r);
	return $ids;
}

/**
 * One page of a view: array(alerts, whether there are more).
 * Searching and muting depend on what an alert says, so those look through the history a piece at a time.
 */
function alertspro_page($member, $p, $filter, $search, $size, $page)
{
	if ($search === '' && $filter !== 'muted' && $p['muted_members'] === '' && $p['muted_topics'] === '')
	{
		$ids = alertspro_query_ids($member, $filter, $size + 1, $page * $size);
		return array(alertspro_build($member, array_slice($ids, 0, $size), $p, $filter, ''), count($ids) > $size);
	}
	$found = array();
	$skip = $page * $size;
	$before = 0;
	for ($looked = 0; $looked < 5000 && count($found) <= $size; $looked += count($ids))
	{
		$ids = alertspro_query_ids($member, $filter, $search === '' && $filter !== 'muted' ? $size * 2 : 250, 0, $before);
		if (!$ids)
			break;
		foreach (alertspro_build($member, $ids, $p, $filter, $search, false) as $id => $a)
			if ($skip > 0)
				$skip--;
			else
				$found[] = $id;
		$before = min($ids);
	}
	return array(alertspro_build($member, array_slice($found, 0, $size), $p, $filter, $search), count($found) > $size);
}

/**
 * Numbers for the menus. SMF already keeps the unread count, and the rest are few,
 * so nobody's whole history has to be added up.
 */
function alertspro_counts($member, $unread)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT p.saved, p.priority, p.snooze_until, a.is_read
		FROM {db_prefix}alertspro_meta AS p
			INNER JOIN {db_prefix}user_alerts AS a ON (a.id_alert = p.id_alert AND a.id_member = p.id_member)
		WHERE p.id_member = {int:m} AND (p.saved = 1 OR p.priority = 1 OR p.snooze_until > {int:now})',
		array('m' => $member, 'now' => time()));
	$out = array('unread' => (int) $unread, 'saved' => 0, 'priority' => 0, 'snoozed' => 0);
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$out['saved'] += (int) $row['saved'];
		$out['priority'] += (int) $row['priority'];
		if ($row['snooze_until'] > time())
		{
			$out['snoozed']++;
			if (empty($row['is_read']))
				$out['unread']--;
		}
	}
	$smcFunc['db_free_result']($r);
	$out['unread'] = max(0, $out['unread']);
	return $out;
}

function alertspro_avatar($a)
{
	$s = isset($a['sender']) && is_array($a['sender']) ? $a['sender'] : array();
	if (!empty($s['avatar']['href']))
		return (string) $s['avatar']['href'];
	if (!empty($s['avatar']['url']))
		return (string) $s['avatar']['url'];
	if (!empty($s['avatar']['image']) && preg_match('/src="([^"]+)"/', (string) $s['avatar']['image'], $m))
		return html_entity_decode($m[1], ENT_QUOTES, 'UTF-8');
	return '';
}

function alertspro_decorate($a, $meta, $now, $tz)
{
	global $txt;
	$a['category'] = alertspro_category($a);
	$a['meta'] = $meta ?: array('saved' => 0, 'priority' => 0, 'snooze_until' => 0);
	$a['plain'] = !empty($a['text']) ? alertspro_plain($a['text']) : $txt['alertspro_generic'];
	$a['sender_label'] = alertspro_plain($a['sender']['name'] ?? ($a['sender_name'] ?? ''));
	$a['html'] = alertspro_highlight($a['plain'], $a['sender_label']);
	$a['avatar'] = empty($a['sender_id']) ? '' : alertspro_avatar($a);
	$a['initial'] = $a['sender_label'] !== '' ? mb_strtoupper(mb_substr($a['sender_label'], 0, 1, 'UTF-8'), 'UTF-8') : '';
	$a['ago'] = alertspro_ago($a['alert_time'], $now);
	$a['when'] = !empty($a['time']) ? alertspro_plain($a['time']) : '';
	$a['bucket'] = alertspro_bucket($a['alert_time'], $now, $tz);
	$a['topic_id'] = alertspro_topic($a);
	$a['mutable'] = alertspro_mutable($a);
	return $a;
}

/** Fetch, permission-check, decorate and filter alerts, preserving newest-first order. */
function alertspro_build($member, $ids, $p, $filter, $search, $avatars = true)
{
	global $user_info;
	if (!$ids)
		return array();
	$rows = alertspro_visible($member, $ids, $avatars);
	$meta = alertspro_meta($member, $ids);
	$now = time();
	$tz = !empty($user_info['timezone']) ? $user_info['timezone'] : date_default_timezone_get();
	$out = $quiet = array();
	foreach ($ids as $id)
	{
		if (!isset($rows[$id]))
			continue;
		$a = alertspro_decorate($rows[$id], $meta[$id] ?? null, $now, $tz);
		if ($search !== '' && mb_stripos($a['plain'] . ' ' . $a['sender_label'], $search, 0, 'UTF-8') === false)
			continue;
		$muted = alertspro_muted($a, $p);
		if ($muted && empty($a['is_read']))
			$quiet[] = (int) $id;
		if ($filter === 'muted' && !$muted)
			continue;
		if ($filter !== 'muted' && $muted && !in_array($filter, array('saved', 'priority', 'snoozed'), true))
			continue;
		$out[$id] = $a;
	}
	// Muted alerts shouldn't keep the number in the menu up.
	if ($quiet)
		$user_info['alerts'] = (int) alert_mark($member, $quiet, 1);
	return $out;
}

function alertspro_muted_names($p)
{
	global $smcFunc;
	$out = array('members' => array(), 'topics' => array());
	$members = alertspro_ids($p['muted_members'], 200);
	$topics = alertspro_ids($p['muted_topics'], 200);
	foreach ($members as $id) $out['members'][$id] = '#' . $id;
	foreach ($topics as $id) $out['topics'][$id] = '#' . $id;
	if ($members)
	{
		$r = $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE id_member IN ({array_int:ids})', array('ids' => $members));
		while ($row = $smcFunc['db_fetch_assoc']($r))
			$out['members'][(int) $row['id_member']] = alertspro_plain($row['real_name']);
		$smcFunc['db_free_result']($r);
	}
	if ($topics)
	{
		$r = $smcFunc['db_query']('', '
			SELECT t.id_topic, m.subject
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE t.id_topic IN ({array_int:ids})
				AND {query_see_board}',
			array('ids' => $topics));
		while ($row = $smcFunc['db_fetch_assoc']($r))
		{
			censorText($row['subject']);
			$out['topics'][(int) $row['id_topic']] = alertspro_plain($row['subject']);
		}
		$smcFunc['db_free_result']($r);
	}
	return $out;
}

/* ------------------------------------------------------------------ *
 * Actions
 * ------------------------------------------------------------------ */

/**
 * Apply an operation for the current member, to that member's own alerts only.
 * Returns true when the alert(s) should disappear from the current view.
 */
function alertspro_apply($member, $op, $ids, &$p, $target = 0)
{
	global $smcFunc, $modSettings, $user_info;
	alertspro_core();

	if ($op === 'readall')
	{
		// Snoozed alerts come back unread, as promised.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}user_alerts
			SET is_read = {int:now}
			WHERE id_member = {int:m} AND is_read = 0
				AND id_alert NOT IN (SELECT id_alert FROM {db_prefix}alertspro_meta WHERE id_member = {int:m} AND snooze_until > {int:now})',
			array('m' => $member, 'now' => time()));
		$user_info['alerts'] = (int) alert_count($member, true);
		updateMemberData($member, array('alerts' => $user_info['alerts']));
		return false;
	}
	if ($op === 'tidy')
	{
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}user_alerts
			WHERE id_member = {int:m} AND is_read > 0
				AND id_alert NOT IN (SELECT id_alert FROM {db_prefix}alertspro_meta WHERE id_member = {int:m} AND (saved = 1 OR priority = 1 OR snooze_until > {int:now}))',
			array('m' => $member, 'now' => time()));
		return true;
	}
	if ($op === 'unmute_member' || $op === 'unmute_topic')
	{
		$key = $op === 'unmute_member' ? 'muted_members' : 'muted_topics';
		$p[$key] = implode(',', array_diff(alertspro_ids($p[$key], 200), array((int) $target)));
		alertspro_save_prefs($member, $p);
		return true;
	}

	// Grouped rows submit "12,11,10" as one value; flatten before validating.
	if (is_array($ids))
		$ids = implode(',', array_filter($ids, 'is_scalar'));
	$ids = alertspro_own($member, alertspro_ids($ids, 500));
	if (!$ids)
		return false;

	if ($op === 'read' || $op === 'unread')
	{
		$user_info['alerts'] = (int) alert_mark($member, $ids, $op === 'read' ? 1 : 0);
		return false;
	}
	if ($op === 'delete')
	{
		$user_info['alerts'] = (int) alert_delete($ids, $member);
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}alertspro_meta WHERE id_member={int:m} AND id_alert IN ({array_int:ids})', array('m' => $member, 'ids' => $ids));
		return true;
	}
	if ($op === 'mute_member' || $op === 'mute_topic')
	{
		$key = $op === 'mute_member' ? 'muted_members' : 'muted_topics';
		$add = array();
		foreach (alertspro_visible($member, $ids) as $a)
		{
			if (!alertspro_mutable($a))
				continue;
			$v = $op === 'mute_member' ? (int) ($a['sender_id'] ?? 0) : alertspro_topic($a);
			if ($v > 0 && !($op === 'mute_member' && $v === $member))
				$add[] = $v;
		}
		if (!$add)
			return false;
		$p[$key] = implode(',', array_unique(array_merge(alertspro_ids($p[$key], 200), $add)));
		alertspro_save_prefs($member, $p);
		return true;
	}

	$snoozes = alertspro_snooze_ops();
	$map = array('save' => array('saved', 1), 'unsave' => array('saved', 0), 'priority' => array('priority', 1), 'unpriority' => array('priority', 0), 'unsnooze' => array('snooze_until', 0));
	if (isset($snoozes[$op]))
	{
		if (empty($modSettings['alertspro_snooze']))
			return false;
		$map[$op] = array('snooze_until', alertspro_snooze_until($op));
	}
	if (!isset($map[$op]))
		return false;

	list($column, $value) = $map[$op];
	$insert = array();
	foreach ($ids as $id)
		$insert[] = array($member, $id, 0, 0, 0);
	$smcFunc['db_insert']('ignore', '{db_prefix}alertspro_meta', array('id_member' => 'int', 'id_alert' => 'int', 'saved' => 'int', 'priority' => 'int', 'snooze_until' => 'int'), $insert, array('id_member', 'id_alert'));
	$smcFunc['db_query']('', 'UPDATE {db_prefix}alertspro_meta SET ' . $column . '={int:v} WHERE id_member={int:m} AND id_alert IN ({array_int:ids})', array('m' => $member, 'ids' => $ids, 'v' => $value));
	return isset($snoozes[$op]) || $op === 'unsnooze';
}

/** Which of these alerts are this member's. */
function alertspro_own($member, $ids)
{
	global $smcFunc;
	if (!$ids)
		return array();
	$r = $smcFunc['db_query']('', 'SELECT id_alert FROM {db_prefix}user_alerts WHERE id_member = {int:m} AND id_alert IN ({array_int:ids})', array('m' => $member, 'ids' => $ids));
	$own = array();
	while ($row = $smcFunc['db_fetch_row']($r))
		$own[] = (int) $row[0];
	$smcFunc['db_free_result']($r);
	return $own;
}

/** Text the page's script needs, sent along with whatever it is needed for. */
function alertspro_labels()
{
	global $txt;
	return array('confirm' => $txt['alertspro_confirm_delete'], 'tidy' => $txt['alertspro_confirm_tidy'], 'error' => $txt['alertspro_error'], 'selected' => $txt['alertspro_selected'],
		'markRead' => $txt['alertspro_op_read'], 'markUnread' => $txt['alertspro_op_unread'], 'save' => $txt['alertspro_op_save'], 'unsave' => $txt['alertspro_op_unsave'], 'retry' => $txt['alertspro_retry']);
}

function alertspro_popup_data($member, $filter)
{
	global $modSettings, $user_info;
	$tabs = array('all', 'unread', 'mentions', 'replies', 'reactions', 'saved');
	$limit = max(5, min(30, (int) ($modSettings['alertspro_dropdown_items'] ?? 12)));
	$p = alertspro_prefs($member);
	if (!in_array($filter, $tabs, true))
		$filter = $p['start_tab'] ? 'unread' : 'all';
	list($rows) = alertspro_page($member, $p, $filter, '', $limit, 0);
	return array(
		'filter' => $filter,
		'tabs' => $tabs,
		'groups' => alertspro_group($rows, !empty($modSettings['alertspro_grouping']) && !empty($p['group_alerts'])),
		'counts' => alertspro_counts($member, $user_info['alerts']),
		'snooze' => !empty($modSettings['alertspro_snooze']),
	);
}

/** The header dropdown, in place of SMF's. Reached from alertspro_pre_log_stats(). */
function alertspro_popup()
{
	global $context, $db_show_debug, $user_info;
	alertspro_core();
	loadLanguage('Alerts+AlertsPro');
	$db_show_debug = false;
	$context['template_layers'] = array();
	$context['alertspro_popup'] = alertspro_popup_data((int) $user_info['id'], '');
	loadTemplate('AlertsPro');
	$context['sub_template'] = 'alertspro_popup';
}

function alertspro_main()
{
	global $context, $txt, $user_info, $modSettings, $smcFunc, $scripturl, $db_show_debug;
	is_not_guest();
	loadLanguage('AlertsPro');
	alertspro_core();
	$member = (int) $user_info['id'];
	$p = alertspro_prefs($member);
	$sa = isset($_GET['sa']) && is_string($_GET['sa']) ? $_GET['sa'] : '';

	if ($sa === 'poll')
	{
		// No alert text goes out here, only that there is something new.
		if (empty($modSettings['alertspro_live']))
			alertspro_json(array('error' => 'disabled'), 403);
		$latest = isset($_GET['last']) ? max(0, (int) $_GET['last']) : 0;
		// The first check in a browser only needs somewhere to start from.
		if (!$latest)
			$latest = max(1, (int) (alertspro_query_ids($member, 'all', 1)[0] ?? 0));
		else
			foreach (alertspro_build($member, alertspro_query_ids($member, 'unread', 20), $p, 'unread', '', false) as $id => $a)
				$latest = max($latest, (int) $id);
		alertspro_json(array('latest' => $latest, 'unread' => (int) $user_info['alerts'], 'sound' => !empty($p['sound']), 'desktop' => !empty($p['desktop']), 'dnd' => (int) $p['dnd_until'], 'start' => (int) $p['quiet_start'], 'end' => (int) $p['quiet_end'],
			'labels' => array('centre' => $txt['alertspro_title'], 'new' => $txt['alertspro_new'], 'newOne' => $txt['alertspro_new_toast'], 'view' => $txt['alertspro_view'], 'close' => $txt['alertspro_close'])));
	}

	if ($sa === 'popup')
	{
		$filter = isset($_GET['filter']) && is_string($_GET['filter']) ? $_GET['filter'] : 'all';
		loadLanguage('Alerts');
		$db_show_debug = false;
		$context['template_layers'] = array();
		$context['alertspro_popup'] = alertspro_popup_data($member, $filter);
		loadTemplate('AlertsPro');
		$context['sub_template'] = 'alertspro_popup_list';
		return;
	}

	if ($sa === 'ajax')
	{
		if ($_SERVER['REQUEST_METHOD'] !== 'POST' || checkSession('post', '', false) !== '')
			alertspro_json(array('ok' => false, 'csrf' => array($_SESSION['session_var'], $_SESSION['session_value'])), 403);
		$op = isset($_POST['op']) && is_string($_POST['op']) ? $_POST['op'] : '';
		$ids = isset($_POST['ids']) ? (is_array($_POST['ids']) ? $_POST['ids'] : (string) $_POST['ids']) : array();
		$removed = alertspro_apply($member, $op, $ids, $p, isset($_POST['target']) ? (int) $_POST['target'] : 0);
		alertspro_json(array('ok' => true, 'removed' => $removed, 'unread' => (int) $user_info['alerts'], 'counts' => alertspro_counts($member, $user_info['alerts'])));
	}

	$filters = array('all', 'unread', 'priority', 'saved', 'snoozed', 'mentions', 'replies', 'reactions', 'forum', 'events', 'members', 'other', 'muted');
	$filter = isset($_REQUEST['filter']) && is_string($_REQUEST['filter']) && in_array($_REQUEST['filter'], $filters, true) ? $_REQUEST['filter'] : 'all';
	$search = isset($_REQUEST['q']) && is_string($_REQUEST['q']) ? trim($smcFunc['substr']($_REQUEST['q'], 0, 200)) : '';
	$page = isset($_REQUEST['page']) ? max(0, min(10000, (int) $_REQUEST['page'])) : 0;
	$size = max(10, min(100, (int) ($modSettings['alertspro_page_size'] ?? 30)));
	$back = 'action=alertspro;filter=' . $filter . ($search !== '' ? ';q=' . rawurlencode($search) : '') . ($page ? ';page=' . $page : '');

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		$op = isset($_POST['op']) && is_string($_POST['op']) ? $_POST['op'] : '';
		if ($op === 'preferences')
		{
			$dnd = isset($_POST['dnd']) ? (int) $_POST['dnd'] : -1;
			$minutes = function ($s) {
				$s = (string) $s;
				return preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/D', $s) ? (int) substr($s, 0, 2) * 60 + (int) substr($s, 3, 2) : -1;
			};
			$p['group_alerts'] = !empty($_POST['group_alerts']);
			$p['start_tab'] = !empty($_POST['start_tab']);
			$p['sound'] = !empty($_POST['sound']);
			$p['desktop'] = !empty($_POST['desktop']);
			if (in_array($dnd, array(0, 60, 480, 1440), true))
				$p['dnd_until'] = $dnd ? time() + 60 * $dnd : 0;
			$p['quiet_start'] = $minutes($_POST['quiet_start'] ?? '');
			$p['quiet_end'] = $minutes($_POST['quiet_end'] ?? '');
			$p['muted_members'] = implode(',', alertspro_ids($_POST['muted_members'] ?? '', 200));
			$p['muted_topics'] = implode(',', alertspro_ids($_POST['muted_topics'] ?? '', 200));
			alertspro_save_prefs($member, $p);
			redirectexit($back . '#ap-preferences');
		}
		alertspro_apply($member, $op, isset($_POST['ids']) ? (array) $_POST['ids'] : array(), $p);
		redirectexit($back);
	}

	list($rows, $more) = alertspro_page($member, $p, $filter, $search, $size, $page);

	$context['alertspro'] = array(
		'groups' => alertspro_group($rows, !empty($modSettings['alertspro_grouping']) && !empty($p['group_alerts'])),
		'filter' => $filter,
		'filters' => $filters,
		'q' => $search,
		'page' => $page,
		'more' => $more,
		'prefs' => $p,
		'muted' => alertspro_muted_names($p),
		'counts' => alertspro_counts($member, $user_info['alerts']),
		'snooze' => !empty($modSettings['alertspro_snooze']),
		'url' => $scripturl . '?action=alertspro',
		'back' => $scripturl . '?' . $back,
	);
	$context['page_title'] = $txt['alertspro_title'];
	$context['linktree'][] = array('url' => $scripturl . '?action=alertspro', 'name' => $txt['alertspro_title']);
	$context['sub_template'] = 'alertspro_main';
	loadTemplate('AlertsPro');
}
