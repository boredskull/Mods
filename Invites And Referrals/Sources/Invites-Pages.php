<?php
/**
 * Invites and Referrals - members' own pages.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Invites-Core.php');

/** ?action=invites */
function bsiv_main()
{
	global $context, $modSettings, $txt;

	loadLanguage('InvitesMenu+Invites');
	if (empty($modSettings['bsiv_enabled']))
		fatal_lang_error('bsiv_off', false);
	is_not_guest($txt['bsiv_login']);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) ? $_REQUEST['sa'] : 'mine';
	$context['linktree'][] = array('url' => bsiv_url(), 'name' => $txt['bsiv_invites']);
	$context['robot_no_index'] = true;
	bsiv_assets();

	if (in_array($sa, array('people', 'codes', 'newcodes', 'rewards', 'limits', 'csv', 'staff'), true))
	{
		require_once(__DIR__ . '/Invites-Manage.php');
		return bsiv_manage_main($sa);
	}
	if ($sa === 'top')
		return bsiv_top();
	if ($sa === 'act')
		return bsiv_act();
	bsiv_mine();
}

function bsiv_assets()
{
	loadTemplate('Invites');
	loadCSSFile('invites.css', array('minimize' => true, 'default_theme' => true), 'bsiv');
	loadJavaScriptFile('invites.js', array('defer' => true, 'minimize' => true, 'default_theme' => true), 'bsiv');
}

/** How many invites this member can make in 30 days, 0 for no limit. The most generous of their groups' own limits wins. */
function bsiv_limit()
{
	global $user_info;

	$own = array_intersect_key(bsiv_limits(), array_flip(array_map('intval', $user_info['groups'])));
	if (!$own)
		return max(0, bsiv_setting('per_month'));

	return in_array(0, $own, true) ? 0 : max($own);
}

/** How many more invites this member can make: -1 for no limit. Limits run over the last 30 days. */
function bsiv_left($id_member)
{
	$limit = bsiv_limit();
	if (allowedTo('bsiv_manage') || $limit < 1)
		return -1;

	return max(0, $limit - (int) bsiv_value('
		SELECT COUNT(*)
		FROM {db_prefix}bsiv_codes
		WHERE id_member = {int:member}
			AND kind = {int:invite}
			AND created > {int:since}',
		array('member' => (int) $id_member, 'invite' => BSIV_INVITE, 'since' => time() - 86400 * 30)
	));
}

function bsiv_people_of($id_member, $only_counted = false, $limit = 100)
{
	return bsiv_rows('
		SELECT p.id_member, p.joined, p.counted, p.status, mem.real_name, mem.posts, mem.is_activated, c.note
		FROM {db_prefix}bsiv_people AS p
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_member)
			LEFT JOIN {db_prefix}bsiv_codes AS c ON (c.id_code = p.id_code AND c.kind = {int:invite} AND c.id_member = p.id_referrer)
		WHERE p.id_referrer = {int:member}' . ($only_counted ? '
			AND p.status = {int:counted}' : '') . '
		ORDER BY p.joined DESC
		LIMIT {int:limit}',
		array('member' => (int) $id_member, 'counted' => BSIV_COUNTED, 'invite' => BSIV_INVITE, 'limit' => $limit)
	);
}

function bsiv_mine()
{
	global $context, $txt, $user_info;

	$me = (int) $user_info['id'];
	$context['bsiv_can_link'] = allowedTo('bsiv_link');
	$context['bsiv_can_invite'] = allowedTo('bsiv_invite');
	if (!$context['bsiv_can_link'] && !$context['bsiv_can_invite'])
	{
		if (allowedTo('bsiv_manage'))
			redirectexit(bsiv_url('people'));
		isAllowedTo('bsiv_top');
		redirectexit(bsiv_url('top'));
	}

	$context['bsiv_link'] = $context['bsiv_can_link'] ? bsiv_own_link($me) : array();
	$find = array('member' => $me, 'invite' => BSIV_INVITE, 'now' => time());
	$context['bsiv_codes'] = $context['bsiv_can_invite'] ? bsiv_rows('
		SELECT *
		FROM {db_prefix}bsiv_codes
		WHERE id_member = {int:member}
			AND kind = {int:invite}
			AND NOT (' . bsiv_dead_sql() . ')
		ORDER BY id_code DESC
		LIMIT 50', $find) : array();
	// Invites that ended without being used are only counted.
	$context['bsiv_ended'] = $context['bsiv_can_invite'] ? bsiv_row('
		SELECT COALESCE(SUM(CASE WHEN revoked = 1 THEN 1 ELSE 0 END), 0) AS cancelled,
			COALESCE(SUM(CASE WHEN revoked = 1 THEN 0 ELSE 1 END), 0) AS expired
		FROM {db_prefix}bsiv_codes
		WHERE id_member = {int:member}
			AND ' . bsiv_dead_sql(), $find) : array('cancelled' => 0, 'expired' => 0);
	$context['bsiv_limit'] = bsiv_limit();
	$context['bsiv_left'] = $context['bsiv_can_invite'] ? bsiv_left($me) : 0;
	$context['bsiv_people'] = bsiv_people_of($me);
	$context['bsiv_total'] = bsiv_total($me);
	$context['bsiv_joined'] = (int) bsiv_value('SELECT COUNT(*) FROM {db_prefix}bsiv_people WHERE id_referrer = {int:member}', array('member' => $me));

	$context['bsiv_next'] = array();
	foreach (bsiv_rewards() as $need => $group)
		if ($need > $context['bsiv_total'] && bsiv_good_group($group))
		{
			$groups = bsiv_groups();
			$context['bsiv_next'] = array('need' => $need - $context['bsiv_total'], 'group' => $groups[(int) $group]);
			break;
		}

	$context['bsiv_sent'] = isset($_GET['sent']);
	$context['page_title'] = $txt['bsiv_invites'];
	$context['sub_template'] = 'bsiv_mine';
}

function bsiv_top()
{
	global $context, $txt;

	isAllowedTo('bsiv_top');
	$periods = array('all' => 0, 'year' => 365, 'month' => 30);
	$period = isset($_GET['period']) && is_string($_GET['period']) && isset($periods[$_GET['period']]) ? $_GET['period'] : 'all';
	$context['bsiv_top'] = bsiv_rows('
		SELECT p.id_referrer, COUNT(*) AS num, MAX(mem.real_name) AS real_name
		FROM {db_prefix}bsiv_people AS p
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_referrer AND mem.is_activated = 1)
		WHERE p.status = {int:counted}
			AND p.counted > {int:since}
		GROUP BY p.id_referrer
		ORDER BY num DESC, p.id_referrer
		LIMIT 50',
		array('counted' => BSIV_COUNTED, 'since' => $periods[$period] ? time() - 86400 * $periods[$period] : 0)
	);
	$context['bsiv_period'] = $period;
	$context['page_title'] = $txt['bsiv_leaderboard'];
	$context['linktree'][] = array('url' => bsiv_url('top'), 'name' => $txt['bsiv_leaderboard']);
	$context['sub_template'] = 'bsiv_top';
}

/** Profile > Referrals. Who invited someone is only shown to them and to managers. */
function bsiv_profile($memID)
{
	global $context, $txt, $user_info;

	loadLanguage('InvitesMenu+Invites');
	bsiv_assets();
	$full = (int) $memID === (int) $user_info['id'] || allowedTo('bsiv_manage');
	$context['bsiv_full'] = $full;
	$context['bsiv_total'] = bsiv_total($memID);
	$context['bsiv_people'] = $full ? bsiv_people_of($memID) : array();

	// Back up the tree, for managers. Members only see the person who invited them.
	$context['bsiv_chain'] = array();
	if ($full)
	{
		$at = (int) $memID;
		$seen = array();
		for ($i = allowedTo('bsiv_manage') ? 10 : 1; $i > 0 && $at && !isset($seen[$at]); $i--)
		{
			$seen[$at] = true;
			$row = bsiv_row('
				SELECT p.id_referrer, mem.real_name
				FROM {db_prefix}bsiv_people AS p
					INNER JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_referrer)
				WHERE p.id_member = {int:member}', array('member' => $at));
			if (!$row)
				break;
			$context['bsiv_chain'][] = $row;
			$at = (int) $row['id_referrer'];
		}
	}
	$context['page_title'] = $txt['bsiv_referrals'];
	$context['sub_template'] = 'bsiv_profile';
}

/* ---------------------------------------------------------------------------
 * Changes: always a form with the session check
 * ------------------------------------------------------------------------- */

function bsiv_act()
{
	global $context, $smcFunc, $sourcedir, $txt, $user_info;

	checkSession();
	isAllowedTo('bsiv_invite');
	$me = (int) $user_info['id'];
	$what = isset($_POST['what']) && is_string($_POST['what']) ? $_POST['what'] : '';

	if ($what === 'revoke')
	{
		bsiv_query('
			UPDATE {db_prefix}bsiv_codes
			SET revoked = 1, ended = {int:now}
			WHERE id_code = {int:id}
				AND id_member = {int:member}
				AND kind = {int:invite}
				AND revoked = 0',
			array('now' => time(), 'id' => bsiv_post_int('code'), 'member' => $me, 'invite' => BSIV_INVITE)
		);
		redirectexit(bsiv_url());
	}

	if ($what !== 'make' && $what !== 'email')
		redirectexit(bsiv_url());
	if (bsiv_left($me) === 0)
		fatal_lang_error('bsiv_none_left', false);

	// "Never" is only offered when the admin allows it.
	$most = bsiv_setting('expire');
	$days = $most ? bsiv_post_int('days', 1, $most) : bsiv_post_int('days', 0, 3650);
	$more = array(
		'max_uses' => 1,
		'expires' => $days ? time() + 86400 * $days : 0,
		'note' => bsiv_post_line('note', 80),
	);

	if ($what === 'make')
	{
		$more['max_uses'] = bsiv_post_int('uses', 1, max(1, bsiv_setting('max_uses')));
		bsiv_make_code($me, BSIV_INVITE, $more);
		redirectexit(bsiv_url());
	}

	// By email: one person, one use, and a fixed message, so it's no use for spam.
	if (!bsiv_setting('email'))
		redirectexit(bsiv_url());
	$email = isset($_POST['email']) && is_string($_POST['email']) ? trim($_POST['email']) : '';
	if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 200)
		fatal_lang_error('bsiv_bad_address', false);
	$stored = $smcFunc['htmlspecialchars']($email, ENT_QUOTES);
	// Nobody gets a second email within 30 days, whoever sends it. Existing members don't get one at all.
	$skip = bsiv_value('SELECT id_code FROM {db_prefix}bsiv_codes WHERE LOWER(email) = {string:email} AND created > {int:since} LIMIT 1',
			array('email' => bsiv_lower($email), 'since' => time() - 86400 * 30))
		|| bsiv_value('SELECT id_member FROM {db_prefix}members WHERE LOWER(email_address) = {string:email} LIMIT 1', array('email' => bsiv_lower($email)));
	$code = bsiv_make_code($me, BSIV_INVITE, array('email' => $stored) + $more);
	if (!$skip)
	{
		require_once($sourcedir . '/Subs-Post.php');
		$forum = un_htmlspecialchars($context['forum_name_html_safe']);
		$name = un_htmlspecialchars($user_info['name']);
		sendmail($email, sprintf($txt['bsiv_mail_subject'], $name, $forum),
			sprintf($txt['bsiv_mail_body'], $name, $forum, bsiv_link($code), $code, $more['expires'] ? sprintf($txt['bsiv_mail_until'], strip_tags(timeformat($more['expires'], '%d %B %Y'))) : ''),
			null, 'bsiv' . $code, false, 3);
	}
	redirectexit(bsiv_url('', 'sent'));
}

function bsiv_post_int($name, $min = 0, $max = 4294967295)
{
	return isset($_POST[$name]) && is_scalar($_POST[$name]) ? (int) max($min, min($max, (int) $_POST[$name])) : $min;
}

/** One line of posted text, escaped the way SMF stores subjects, and never cut in the middle of an entity. */
function bsiv_post_line($name, $length)
{
	global $smcFunc;

	$text = isset($_POST[$name]) && is_string($_POST[$name]) ? trim(preg_replace('~\s+~u', ' ', $_POST[$name])) : '';
	$text = $smcFunc['htmlspecialchars']($smcFunc['substr']($text, 0, $length), ENT_QUOTES);

	return $smcFunc['strlen']($text) <= $length ? $text : preg_replace('~&[^;\s]*$~', '', $smcFunc['substr']($text, 0, $length));
}
