<?php
/**
 * Invites and Referrals - codes, sign-ups, counting and rewards.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

const BSIV_LINK = 1;
const BSIV_INVITE = 2;
const BSIV_STAFF = 3;

const BSIV_WAITING = 0;
const BSIV_COUNTED = 1;
const BSIV_REJECTED = 2;
const BSIV_HELD = 3;

function bsiv_query($sql, $params = array())
{
	global $smcFunc;

	return $smcFunc['db_query']('', $sql, $params);
}

function bsiv_rows($sql, $params = array())
{
	global $smcFunc;

	$request = bsiv_query($sql, $params);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$rows[] = $row;
	$smcFunc['db_free_result']($request);

	return $rows;
}

function bsiv_row($sql, $params = array())
{
	$rows = bsiv_rows($sql, $params);

	return $rows ? $rows[0] : array();
}

function bsiv_value($sql, $params = array())
{
	$row = bsiv_row($sql, $params);

	return $row ? reset($row) : 0;
}

/** Inserts one row. Types come from the values: ints are ints, the rest are strings. */
function bsiv_insert($table, $row, $keys, $method = 'insert')
{
	global $smcFunc;

	$types = array();
	foreach ($row as $column => $value)
		$types[$column] = is_int($value) ? 'int' : 'string';

	return $smcFunc['db_insert']($method, '{db_prefix}bsiv_' . $table, $types, array(array_values($row)), $keys, $method === 'insert' && count($keys) === 1 ? 1 : 0);
}

function bsiv_update($table, $row, $key, $id)
{
	$set = array();
	foreach ($row as $column => $value)
		$set[] = $column . ' = {' . (is_int($value) ? 'int' : 'string') . ':' . $column . '}';

	bsiv_query('
		UPDATE {db_prefix}bsiv_' . $table . '
		SET ' . implode(', ', $set) . '
		WHERE ' . $key . ' = {int:the_id}',
		$row + array('the_id' => (int) $id)
	);
}

function bsiv_url($sa = '', $extra = '')
{
	global $scripturl;

	return $scripturl . '?action=invites' . ($sa === '' ? '' : ';sa=' . $sa) . ($extra === '' ? '' : ';' . $extra);
}

/** The search in the address, escaped the same way as stored text. (SMF writes an apostrophe in $_GET differently.) */
function bsiv_search_text($length)
{
	global $smcFunc;

	$text = isset($_GET['q']) && is_string($_GET['q']) ? trim(un_htmlspecialchars($_GET['q'])) : '';

	return $smcFunc['htmlspecialchars']($smcFunc['substr']($text, 0, $length), ENT_QUOTES);
}

/** Lower case, escaped like stored text. SMF's strtolower() rewrites entities, so it goes first. */
function bsiv_lower($text)
{
	global $smcFunc;

	return $smcFunc['htmlspecialchars'](html_entity_decode($smcFunc['strtolower'](un_htmlspecialchars($text)), ENT_QUOTES, 'UTF-8'), ENT_QUOTES);
}

function bsiv_like($text)
{
	return '%' . strtr(bsiv_lower($text), array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%';
}

function bsiv_setting($name)
{
	global $modSettings;

	return isset($modSettings['bsiv_' . $name]) ? (int) $modSettings['bsiv_' . $name] : 0;
}

/* ---------------------------------------------------------------------------
 * Codes
 * ------------------------------------------------------------------------- */

/** Codes are capitals, numbers and dashes. */
function bsiv_clean_code($code)
{
	return is_string($code) ? substr(preg_replace('~[^A-Z0-9-]~', '', strtoupper($code)), 0, 24) : '';
}

/** Letters and numbers that can't be mistaken for each other. */
function bsiv_random_code()
{
	$letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
	do
	{
		$code = '';
		for ($i = 0; $i < 10; $i++)
			$code .= $letters[random_int(0, 31)];
	}
	while (bsiv_value('SELECT id_code FROM {db_prefix}bsiv_codes WHERE code = {string:code}', array('code' => $code)));

	return $code;
}

function bsiv_make_code($id_member, $kind, $more = array())
{
	$code = !empty($more['code']) ? $more['code'] : bsiv_random_code();
	$row = array(
		'id_member' => (int) $id_member,
		'code' => $code,
		'kind' => $kind,
		'max_uses' => isset($more['max_uses']) ? (int) $more['max_uses'] : 0,
		'created' => time(),
		'expires' => isset($more['expires']) ? (int) $more['expires'] : 0,
		'id_group' => isset($more['id_group']) ? (int) $more['id_group'] : 0,
		'note' => isset($more['note']) ? $more['note'] : '',
		'email' => isset($more['email']) ? $more['email'] : '',
	);
	bsiv_insert('codes', $row, array('id_code'));

	return $code;
}

/** A member's own link. It's made the first time it's needed. */
function bsiv_own_link($id_member)
{
	$find = array('member' => (int) $id_member, 'kind' => BSIV_LINK);
	$row = bsiv_row('SELECT * FROM {db_prefix}bsiv_codes WHERE id_member = {int:member} AND kind = {int:kind} ORDER BY id_code LIMIT 1', $find);
	if (!$row)
	{
		bsiv_make_code($id_member, BSIV_LINK);
		$row = bsiv_row('SELECT * FROM {db_prefix}bsiv_codes WHERE id_member = {int:member} AND kind = {int:kind} ORDER BY id_code LIMIT 1', $find);
	}

	return $row;
}

function bsiv_find_code($code)
{
	$code = bsiv_clean_code($code);

	return $code === '' ? array() : bsiv_row('
		SELECT c.*, mem.real_name, mem.is_activated
		FROM {db_prefix}bsiv_codes AS c
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
		WHERE c.code = {string:code}',
		array('code' => $code)
	);
}

/**
 * Why a code can't be used.
 *
 * @return string The end of a $txt['bsiv_bad_*'] key, or '' when it's fine
 */
function bsiv_code_problem($row, $email = null)
{
	if (!$row || !empty($row['revoked']))
		return 'unknown';
	// The member it belongs to has gone, or is banned. Staff codes carry on.
	if ((int) $row['kind'] !== BSIV_STAFF && (int) $row['is_activated'] !== 1)
		return 'unknown';
	if (!empty($row['expires']) && (int) $row['expires'] < time())
		return 'expired';
	if (!empty($row['max_uses']) && (int) $row['uses'] >= (int) $row['max_uses'])
		return 'used';
	if ($email !== null && $row['email'] !== '' && strcasecmp(un_htmlspecialchars($row['email']), $email) !== 0)
		return 'email';

	return '';
}

/* ---------------------------------------------------------------------------
 * Arriving
 * ------------------------------------------------------------------------- */

function bsiv_cookie_name()
{
	global $cookiename;

	return $cookiename . '_ref';
}

/** Keeps the code a guest arrived with until they sign up. */
function bsiv_remember($code)
{
	global $modSettings, $sourcedir, $user_info;

	$row = bsiv_find_code($code);
	if (bsiv_code_problem($row) !== '')
		return;

	// One click for each visitor, and none for search engines.
	$cookie = bsiv_cookie_name();
	if (empty($user_info['possibly_robot']) && (!isset($_COOKIE[$cookie]) || $_COOKIE[$cookie] !== $row['code']))
		bsiv_query('UPDATE {db_prefix}bsiv_codes SET clicks = clicks + 1 WHERE id_code = {int:id}', array('id' => (int) $row['id_code']));

	// A cookie as well as the session, because SMF doesn't keep the session from a guest's first page.
	$_SESSION['bsiv_code'] = $_COOKIE[$cookie] = $row['code'];
	require_once($sourcedir . '/Subs-Auth.php');
	$parts = url_parts(!empty($modSettings['localCookies']), !empty($modSettings['globalCookies']));
	$days = bsiv_setting('cookie_days');
	smf_setcookie($cookie, $row['code'], $days > 0 ? time() + 86400 * $days : 0, $parts[1], $parts[0]);
}

/** The code this guest arrived with, if it still works. */
function bsiv_remembered()
{
	$code = !empty($_SESSION['bsiv_code']) ? $_SESSION['bsiv_code'] : (isset($_COOKIE[bsiv_cookie_name()]) ? $_COOKIE[bsiv_cookie_name()] : '');
	$row = $code === '' ? array() : bsiv_find_code($code);

	return bsiv_code_problem($row) === '' ? $row : array();
}

/** In invite-only mode, members' own links give credit but don't let anyone in. */
function bsiv_lets_in($row)
{
	return !bsiv_setting('only') || (int) $row['kind'] !== BSIV_LINK;
}

/* ---------------------------------------------------------------------------
 * Signing up
 * ------------------------------------------------------------------------- */

function bsiv_add_field()
{
	global $context, $smcFunc, $txt;

	$only = (bool) bsiv_setting('only');
	$known = bsiv_remembered();
	if (!$only && !$known && !bsiv_setting('field'))
		return;

	loadLanguage('Invites');
	$typed = isset($_POST['bsiv_code']) && is_string($_POST['bsiv_code']) ? $smcFunc['htmlspecialchars']($_POST['bsiv_code'], ENT_QUOTES) : null;
	$value = $typed !== null ? $typed : ($known && bsiv_lets_in($known) ? $known['code'] : '');

	$note = $only ? $txt['bsiv_field_only'] : $txt[bsiv_setting('names') ? 'bsiv_field_name' : 'bsiv_field_code'];
	if ($known && (int) $known['kind'] !== BSIV_STAFF)
		$note = sprintf($txt['bsiv_field_from'], $known['real_name']) . ($only && !bsiv_lets_in($known) ? ' ' . $note : '');

	$context['custom_fields'][] = array(
		'name' => $txt[$only || !bsiv_setting('names') ? 'bsiv_f_code' : 'bsiv_f_who'],
		'desc' => $note,
		'type' => 'text',
		'order' => 0,
		'input_html' => '<input type="text" name="bsiv_code" id="bsiv_code" value="' . $value . '" size="30" maxlength="80" autocomplete="off"' . ($only ? ' required' : '') . '>',
		'output_html' => '',
		'placement' => 0,
		'colname' => 'bsiv_code',
		'value' => $value,
		'show_reg' => $only ? 2 : 1,
	);
	if ($only)
		$context['custom_fields_required'] = true;
}

/** Works out who invited this person, or why they can't sign up. */
function bsiv_check_signup(&$options, &$errors)
{
	global $modSettings, $smcFunc, $txt;

	loadLanguage('Invites');
	$only = (bool) bsiv_setting('only');
	$known = bsiv_remembered();
	$asked = isset($_POST['bsiv_code']) && is_string($_POST['bsiv_code']);
	$typed = $asked ? $smcFunc['substr'](trim($_POST['bsiv_code']), 0, 80) : '';
	$row = array();
	unset($options['bsiv']);

	if ($typed !== '')
	{
		$row = preg_match('~^[A-Za-z0-9-]{4,24}$~', $typed) ? bsiv_find_code($typed) : array();
		$problem = bsiv_code_problem($row, $options['email']);

		// Not a code: maybe the name of whoever told them about the forum.
		if (!$row && !$only && bsiv_setting('names'))
		{
			$member = bsiv_find_member($typed);
			if (!$member)
			{
				$errors[] = array('done', $txt['bsiv_bad_name']);
				return;
			}
			$row = bsiv_own_link($member) + array('real_name' => '', 'is_activated' => 1);
			$problem = bsiv_code_problem($row);
		}
		if ($problem !== '')
		{
			$errors[] = array('done', $txt['bsiv_bad_' . $problem]);
			return;
		}
	}
	// A form without the box, such as a social sign-up. The code they arrived with still counts.
	elseif (!$asked && $known && bsiv_code_problem($known, $options['email']) === '')
		$row = $known;

	if ($only && (!$row || !bsiv_lets_in($row)))
	{
		$errors[] = array('done', $txt['bsiv_bad_needed']);
		return;
	}
	if (!$row)
		return;

	// Staff codes aren't anyone's referral, so credit goes to the link they arrived through, if any.
	$credit = (int) $row['kind'] !== BSIV_STAFF ? $row : ($known && (int) $known['kind'] !== BSIV_STAFF ? $known : array());
	$options['bsiv'] = array(
		'code' => (int) $row['id_code'],
		'group' => (int) $row['id_group'],
		'referrer' => $credit ? (int) $credit['id_member'] : 0,
		'ready' => false,
	);

	// Being invited can stand in for approval.
	if (bsiv_setting('skip_approval') && (int) $row['kind'] !== BSIV_LINK && isset($options['require']) && $options['require'] === 'approval')
	{
		$options['require'] = 'nothing';
		$options['bsiv']['ready'] = true;
	}
}

function bsiv_find_member($name)
{
	$name = bsiv_lower(trim($name));

	return (int) bsiv_value('
		SELECT id_member
		FROM {db_prefix}members
		WHERE is_activated = 1
			AND (LOWER(real_name) IN ({array_string:names}) OR LOWER(member_name) IN ({array_string:names}))
		ORDER BY id_member
		LIMIT 1',
		array('names' => array($name, str_replace('&#39;', '&#039;', $name)))
	);
}

/** Takes one use of the code. Two people can't share the last one, however close together they are. */
function bsiv_reserve(&$options)
{
	global $smcFunc;

	bsiv_query('
		UPDATE {db_prefix}bsiv_codes
		SET uses = uses + 1
		WHERE id_code = {int:id}
			AND revoked = 0
			AND (max_uses = 0 OR uses < max_uses)',
		array('id' => $options['bsiv']['code'])
	);
	if ($smcFunc['db_affected_rows']() < 1)
	{
		loadLanguage('Invites');
		fatal_lang_error('bsiv_bad_used', false);
	}
}

function bsiv_joined($options, $id_member)
{
	global $context, $modSettings, $sourcedir, $txt, $user_info;

	$info = $options['bsiv'];
	if ($info['group'] && bsiv_good_group($info['group']))
	{
		require_once($sourcedir . '/Subs-Membergroups.php');
		addMembersToGroup($id_member, $info['group'], 'only_additional', true, true);
	}

	// They're not told to wait for approval when there's no need.
	if ($info['ready'])
	{
		loadLanguage('Invites');
		$txt['approval_after_registration'] = $txt['bsiv_ready'];
	}

	unset($_SESSION['bsiv_code']);
	if (isset($_COOKIE[bsiv_cookie_name()]))
	{
		require_once($sourcedir . '/Subs-Auth.php');
		$parts = url_parts(!empty($modSettings['localCookies']), !empty($modSettings['globalCookies']));
		smf_setcookie(bsiv_cookie_name(), '', time() - 3600, $parts[1], $parts[0]);
	}

	$same = $info['referrer'] ? bsiv_same_ip($info['referrer'], $user_info['ip'], $id_member) : false;
	$held = $same && bsiv_setting('hold_ip');
	bsiv_insert('people', array(
		'id_member' => $id_member,
		'id_referrer' => $info['referrer'],
		'id_code' => $info['code'],
		'joined' => time(),
		// Without a referrer there's nobody to count it for.
		'status' => $held ? BSIV_HELD : BSIV_WAITING,
		'same_ip' => $same ? 1 : 0,
	), array('id_member'), 'ignore');

	if (!$info['referrer'])
		return;
	bsiv_event('joined', $info['referrer'], $id_member);
	if ($held)
	{
		bsiv_alert_staff($id_member, $options['register_vars']['real_name']);
		return;
	}
	bsiv_alert($info['referrer'], 'joined', $id_member, $options['register_vars']['real_name']);
	bsiv_check_waiting(array($id_member));
}

/** Does the new account share an address with whoever invited them, or with someone else they invited? */
function bsiv_same_ip($id_referrer, $ip, $id_member)
{
	return (bool) bsiv_value('
		SELECT mem.id_member
		FROM {db_prefix}members AS mem
			LEFT JOIN {db_prefix}bsiv_people AS p ON (p.id_member = mem.id_member)
		WHERE (mem.member_ip = {inet:ip} OR mem.member_ip2 = {inet:ip})
			AND (mem.id_member = {int:referrer} OR p.id_referrer = {int:referrer})
			AND mem.id_member != {int:new}
		LIMIT 1',
		array('ip' => $ip, 'referrer' => (int) $id_referrer, 'new' => (int) $id_member)
	);
}

/* ---------------------------------------------------------------------------
 * Counting
 * ------------------------------------------------------------------------- */

/**
 * Counts waiting referrals that now meet the rules.
 *
 * @param int[] $members Only these new members, or everyone when empty
 * @param int $extra_posts A post that SMF hasn't added to the total yet
 * @param string $name Or find one member by username
 */
function bsiv_check_waiting($members = array(), $extra_posts = 0, $name = '')
{
	$params = array(
		'waiting' => BSIV_WAITING,
		'posts' => max(0, bsiv_setting('count_posts') - $extra_posts),
		'before' => time() - 86400 * bsiv_setting('count_days'),
		'members' => $members,
		'name' => $name,
	);
	foreach (bsiv_rows('
		SELECT p.id_member, p.id_referrer, mem.real_name
		FROM {db_prefix}bsiv_people AS p
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_member)
		WHERE p.status = {int:waiting}
			AND p.id_referrer > 0
			AND mem.is_activated = 1
			AND mem.posts >= {int:posts}
			AND p.joined <= {int:before}' . ($members ? '
			AND p.id_member IN ({array_int:members})' : '') . ($name !== '' ? '
			AND mem.member_name = {string:name}' : ''), $params) as $row)
		bsiv_count_one($row, BSIV_WAITING);
}

/** Counts one referral, once, and gives any reward it earns. */
function bsiv_count_one($row, $from)
{
	global $smcFunc;

	bsiv_query('
		UPDATE {db_prefix}bsiv_people
		SET status = {int:counted}, counted = {int:now}
		WHERE id_member = {int:member}
			AND status = {int:from}',
		array('counted' => BSIV_COUNTED, 'now' => time(), 'member' => (int) $row['id_member'], 'from' => $from)
	);
	if ($smcFunc['db_affected_rows']() < 1)
		return;

	bsiv_alert((int) $row['id_referrer'], 'counted', (int) $row['id_member'], $row['real_name']);
	bsiv_event('counted', (int) $row['id_referrer'], (int) $row['id_member']);
	bsiv_reward((int) $row['id_referrer']);
}

function bsiv_total($id_member)
{
	return (int) bsiv_value('SELECT COUNT(*) FROM {db_prefix}bsiv_people WHERE id_referrer = {int:member} AND status = {int:counted}',
		array('member' => (int) $id_member, 'counted' => BSIV_COUNTED));
}

/** Rewards as total => group, lowest first. */
function bsiv_rewards()
{
	global $modSettings;

	$rewards = empty($modSettings['bsiv_rewards']) ? array() : json_decode($modSettings['bsiv_rewards'], true);
	$rewards = is_array($rewards) ? $rewards : array();
	ksort($rewards);

	return $rewards;
}

/** Groups with their own limit on making invites, as group => limit. */
function bsiv_limits()
{
	global $modSettings;

	$limits = empty($modSettings['bsiv_limits']) ? array() : json_decode($modSettings['bsiv_limits'], true);

	return is_array($limits) ? array_map('intval', $limits) : array();
}

/** Groups that can be given out: never administrators, board moderators or post-count groups. */
function bsiv_groups()
{
	static $groups = null;

	if ($groups === null)
	{
		$groups = array();
		foreach (bsiv_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE min_posts = -1 AND id_group NOT IN (1, 3) ORDER BY group_name') as $row)
			$groups[(int) $row['id_group']] = $row['group_name'];
	}

	return $groups;
}

function bsiv_good_group($id)
{
	$groups = bsiv_groups();

	return isset($groups[(int) $id]);
}

function bsiv_reward($id_member)
{
	global $sourcedir;

	$rewards = bsiv_rewards();
	if (!$rewards)
		return;
	$total = bsiv_total($id_member);
	$mem = bsiv_row('SELECT id_group, additional_groups FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => (int) $id_member));
	if (!$mem)
		return;
	$has = array_map('intval', explode(',', $mem['id_group'] . ',' . $mem['additional_groups']));
	foreach ($rewards as $need => $group)
		if ($total >= $need && !in_array((int) $group, $has, true) && bsiv_good_group($group))
		{
			require_once($sourcedir . '/Subs-Membergroups.php');
			addMembersToGroup($id_member, (int) $group, 'only_additional', true, true);
			$groups = bsiv_groups();
			bsiv_alert($id_member, 'reward', 0, '', array('reward' => $groups[(int) $group], 'total' => $total));
		}
}

/** The SQL for an invite that was cancelled or ran out before anybody used it. */
function bsiv_dead_sql()
{
	return 'kind = {int:invite}
			AND uses = 0
			AND (revoked = 1 OR (expires > 0 AND expires < {int:now}))';
}

/** Tells members about unused invites that are about to run out, once for each. */
function bsiv_remind()
{
	$days = bsiv_setting('remind');
	if ($days < 1)
		return;

	// An invite that was only ever going to last that long doesn't need one.
	foreach (bsiv_rows('
		SELECT c.id_code, c.id_member, c.code, c.note, c.email
		FROM {db_prefix}bsiv_codes AS c
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member AND mem.is_activated = 1)
		WHERE c.kind = {int:invite}
			AND c.revoked = 0
			AND c.uses = 0
			AND c.reminded = 0
			AND c.expires > {int:now}
			AND c.expires <= {int:soon}
			AND c.expires - c.created > {int:shortest}
		ORDER BY c.id_code
		LIMIT 500',
		array('invite' => BSIV_INVITE, 'now' => time(), 'soon' => time() + 86400 * $days, 'shortest' => 86400 * ($days + 1))) as $row)
	{
		bsiv_query('UPDATE {db_prefix}bsiv_codes SET reminded = 1 WHERE id_code = {int:id}', array('id' => (int) $row['id_code']));
		bsiv_alert((int) $row['id_member'], 'expiring', 0, '', array('invite' => $row['note'] !== '' ? $row['note'] : ($row['email'] !== '' ? $row['email'] : $row['code'])));
	}
}

/** Once a day: referrals whose waiting time is over, reminders, and clearing out what's no longer needed. */
function bsiv_task_daily()
{
	global $modSettings;

	if (empty($modSettings['bsiv_enabled']))
		return true;
	bsiv_check_waiting();
	bsiv_remind();

	// Whoever used an emailed invite is a member now, so its address isn't needed.
	bsiv_query('UPDATE {db_prefix}bsiv_codes SET email = {string:none} WHERE email != {string:none} AND uses > 0', array('none' => ''));

	// Unused ones stay for 30 days, for the limit on making invites and so nobody is emailed again too soon.
	bsiv_query('
		DELETE FROM {db_prefix}bsiv_codes
		WHERE ' . bsiv_dead_sql() . '
			AND created < {int:old}
			AND CASE WHEN revoked = 1 THEN ended ELSE expires END < {int:old}',
		array('invite' => BSIV_INVITE, 'now' => time(), 'old' => time() - 86400 * 30)
	);

	// No address is kept for more than 180 days. Without it the invite would work for anyone, so it stops.
	bsiv_query('
		UPDATE {db_prefix}bsiv_codes
		SET email = {string:none}, revoked = 1, ended = {int:now}
		WHERE email != {string:none}
			AND created < {int:old}',
		array('none' => '', 'now' => time(), 'old' => time() - 86400 * 180)
	);

	return true;
}

function bsiv_forget_members($members)
{
	$members = array_filter(array_map('intval', (array) $members));
	if (!$members)
		return;

	bsiv_query('DELETE FROM {db_prefix}bsiv_people WHERE id_member IN ({array_int:members})', array('members' => $members));
	bsiv_query('UPDATE {db_prefix}bsiv_people SET id_referrer = 0 WHERE id_referrer IN ({array_int:members})', array('members' => $members));
	bsiv_query('DELETE FROM {db_prefix}bsiv_codes WHERE id_member IN ({array_int:members}) AND kind != {int:staff}', array('members' => $members, 'staff' => BSIV_STAFF));
	bsiv_query('UPDATE {db_prefix}bsiv_codes SET id_member = 0 WHERE id_member IN ({array_int:members})', array('members' => $members));
}

/* ---------------------------------------------------------------------------
 * Telling people, and other mods
 * ------------------------------------------------------------------------- */

/** Tells everyone who manages invites that a referral needs checking. */
function bsiv_alert_staff($id_member, $name)
{
	global $sourcedir;

	require_once($sourcedir . '/Subs-Members.php');
	$staff = array_map('intval', membersAllowedTo('bsiv_manage'));
	if (!$staff)
		return;
	foreach (bsiv_rows('SELECT id_member FROM {db_prefix}members WHERE id_member IN ({array_int:staff}) AND is_activated = 1', array('staff' => $staff)) as $row)
		bsiv_alert((int) $row['id_member'], 'held', $id_member, $name, array('content_link' => bsiv_url('people', 'show=held')));
}

/** $action is joined, counted, expiring, held or reward. All but the last follow the member's alert settings. */
function bsiv_alert($to, $action, $from, $from_name, $extra = array())
{
	global $smcFunc, $sourcedir;

	if (empty($to))
		return;
	if ($action !== 'reward')
	{
		require_once($sourcedir . '/Subs-Notify.php');
		$prefs = getNotifyPrefs($to, 'bsiv_' . $action, true);
		if (empty($prefs[$to]['bsiv_' . $action]) || !($prefs[$to]['bsiv_' . $action] & 0x01))
			return;
	}
	$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
		array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string',
			'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
		array(time(), $to, $from, $from_name, 'invites', $from, $action, 0, $smcFunc['json_encode']($extra + array('content_link' => bsiv_url()))),
		array('id_alert')
	);
	updateMemberData($to, array('alerts' => '+'));
}

/** $event is joined or counted. */
function bsiv_event($event, $id_referrer, $id_member)
{
	global $modSettings, $sourcedir;

	call_integration_hook('integrate_invites_' . $event, array($id_referrer, $id_member));

	if (function_exists('BSAPI_event'))
		BSAPI_event('invites.' . $event, array('referrer' => array('id' => $id_referrer), 'member' => array('id' => $id_member)));

	if (function_exists('BSAR_emit'))
		BSAR_emit('bsiv_' . $event, 'bsiv:' . $event . ':' . $id_member, array('member' => $id_referrer, 'value' => $id_member));

	if ($event === 'counted' && !empty($modSettings['bsa_enabled']) && file_exists($sourcedir . '/BSAchievements/Engine.php'))
	{
		require_once($sourcedir . '/BSAchievements/Engine.php');
		BSA::raise('invites.counted', $id_referrer, 'set', bsiv_total($id_referrer));
		BSA::flush();
	}
}

/** Achievements and Badges: totals for referrals made before the badge existed. */
function bsiv_backfill(array $members)
{
	$values = array();
	foreach (bsiv_rows('
		SELECT id_referrer, COUNT(*) AS num
		FROM {db_prefix}bsiv_people
		WHERE status = {int:counted}
			AND id_referrer IN ({array_int:members})
		GROUP BY id_referrer', array('counted' => BSIV_COUNTED, 'members' => $members)) as $row)
		$values[(int) $row['id_referrer']] = (int) $row['num'];

	return $values;
}

/** API: GET v1/referrals/me */
function bsiv_api_me($params, $body, $ctx)
{
	global $user_info;

	if ($user_info['is_guest'] || !allowedTo('bsiv_link'))
		throw new BSAPI_Error(403, 'forbidden', 'You don\'t have a referral link.');
	$link = bsiv_own_link($user_info['id']);

	return array(200, array('link' => bsiv_link($link['code']), 'clicks' => (int) $link['clicks'], 'counted' => bsiv_total($user_info['id'])));
}

function bsiv_link($code)
{
	global $scripturl;

	return $scripturl . '?invite=' . $code;
}
