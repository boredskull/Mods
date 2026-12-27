<?php
/**
 * Invites and Referrals - staff pages and the admin settings.
 *
 * @package Invites and Referrals
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Invites-Core.php');

function bsiv_manage_main($sa)
{
	global $context, $txt;

	isAllowedTo('bsiv_manage');
	require_once(__DIR__ . '/Invites-Pages.php');
	$context['linktree'][] = array('url' => bsiv_url('people'), 'name' => $txt['bsiv_manage']);
	if ($sa === 'staff')
		return bsiv_staff_do();
	if ($sa === 'csv')
		return bsiv_csv();
	if ($sa === 'rewards' || $sa === 'limits')
		isAllowedTo('admin_forum');

	loadTemplate('InvitesManage');
	$function = 'bsiv_page_' . $sa;
	$function();
	$context['bsiv_tab'] = $sa === 'newcodes' ? 'codes' : $sa;
	$context['page_title'] = $txt['bsiv_manage'];
	$context['sub_template'] = 'bsiv_' . $sa;
	$context['template_layers'][] = 'bsiv_manage';
}

function bsiv_start()
{
	return isset($_REQUEST['start']) ? (int) $_REQUEST['start'] : 0;
}

function bsiv_page_people()
{
	global $context;

	$filters = array('all' => null, 'held' => BSIV_HELD, 'waiting' => BSIV_WAITING, 'counted' => BSIV_COUNTED, 'rejected' => BSIV_REJECTED);
	$show = isset($_GET['show']) && is_string($_GET['show']) && array_key_exists($_GET['show'], $filters) ? $_GET['show'] : 'all';
	$q = bsiv_search_text(60);

	$where = array('1=1');
	$params = array();
	if ($show !== 'all')
	{
		$where[] = 'p.status = {int:status}';
		$params['status'] = $filters[$show];
	}
	if ($q !== '')
	{
		$where[] = '(LOWER(mem.real_name) LIKE {string:q} OR LOWER(ref.real_name) LIKE {string:q})';
		$params['q'] = bsiv_like($q);
	}
	$from = '
		FROM {db_prefix}bsiv_people AS p
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_member)
			LEFT JOIN {db_prefix}members AS ref ON (ref.id_member = p.id_referrer)
			LEFT JOIN {db_prefix}bsiv_codes AS c ON (c.id_code = p.id_code)
		WHERE ' . implode(' AND ', $where);

	$total = (int) bsiv_value('SELECT COUNT(*)' . $from, $params);
	$start = bsiv_start();
	$context['page_index'] = constructPageIndex(bsiv_url('people', 'show=' . $show . ($q === '' ? '' : ';q=' . rawurlencode(un_htmlspecialchars($q)))), $start, $total, 30);
	$context['bsiv_rows'] = bsiv_rows('
		SELECT p.*, mem.real_name, mem.posts, mem.is_activated, ref.real_name AS referrer, c.code, c.kind, c.note' . $from . '
		ORDER BY p.joined DESC, p.id_member DESC
		LIMIT {int:start}, 30', $params + array('start' => $start));
	$context['bsiv_show'] = $show;
	$context['bsiv_q'] = $q;

	$month = array('since' => time() - 86400 * 30, 'held' => BSIV_HELD, 'counted' => BSIV_COUNTED);
	$context['bsiv_stats'] = bsiv_row('
		SELECT COUNT(*) AS joined,
			COALESCE(SUM(CASE WHEN status = {int:counted} THEN 1 ELSE 0 END), 0) AS counted
		FROM {db_prefix}bsiv_people
		WHERE joined > {int:since}', $month);
	$context['bsiv_stats']['held'] = (int) bsiv_value('SELECT COUNT(*) FROM {db_prefix}bsiv_people WHERE status = {int:held}', $month);
	$context['bsiv_stats']['signups'] = (int) bsiv_value('SELECT COUNT(*) FROM {db_prefix}members WHERE date_registered > {int:since}', $month);
}

function bsiv_page_codes()
{
	global $context;

	$total = (int) bsiv_value('SELECT COUNT(*) FROM {db_prefix}bsiv_codes');
	$start = bsiv_start();
	$context['page_index'] = constructPageIndex(bsiv_url('codes'), $start, $total, 50);
	$context['bsiv_rows'] = bsiv_rows('
		SELECT c.*, mem.real_name, mem.is_activated
		FROM {db_prefix}bsiv_codes AS c
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
		ORDER BY c.id_code DESC
		LIMIT {int:start}, 50', array('start' => $start));

	$context['bsiv_dead'] = (int) bsiv_value('SELECT COUNT(*) FROM {db_prefix}bsiv_codes WHERE ' . bsiv_dead_sql(), array('invite' => BSIV_INVITE, 'now' => time()));
	$context['bsiv_cleared'] = isset($_GET['cleared']);

	// The batch that was just made, ready to copy.
	$context['bsiv_batch'] = array();
	if (!empty($_SESSION['bsiv_batch']))
	{
		$context['bsiv_batch'] = $_SESSION['bsiv_batch'];
		unset($_SESSION['bsiv_batch']);
	}
}

function bsiv_page_newcodes()
{
	global $context;

	// Codes that put people in a group are for administrators, like group settings in general.
	$context['bsiv_groups'] = allowedTo('admin_forum') ? bsiv_groups() : array();
}

function bsiv_page_rewards()
{
	global $context;

	$context['bsiv_groups'] = bsiv_groups();
	$context['bsiv_rewards'] = bsiv_rewards();
}

/** Every group that can hold a limit: regular members, ordinary groups and post-count groups. */
function bsiv_limit_groups()
{
	global $txt;

	$groups = array(0 => $txt['bsiv_regular']);
	foreach (bsiv_rows('SELECT id_group, group_name FROM {db_prefix}membergroups WHERE id_group NOT IN (1, 3) ORDER BY min_posts, group_name') as $row)
		$groups[(int) $row['id_group']] = $row['group_name'];

	return $groups;
}

function bsiv_page_limits()
{
	global $context;

	$context['bsiv_groups'] = bsiv_limit_groups();
	$context['bsiv_limits'] = bsiv_limits();
}

/** Adds an entry to the moderation log. */
function bsiv_log($action, $extra)
{
	logAction('bsiv_' . $action, $extra, 'moderate');
}

function bsiv_name_of($id)
{
	return (string) bsiv_value('SELECT real_name FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => (int) $id));
}

function bsiv_csv()
{
	global $txt;

	$text = function ($value)
	{
		$value = un_htmlspecialchars((string) $value);
		// Text that starts like a formula mustn't run as one in a spreadsheet.
		return preg_match('~^[=+\-@\t]~', $value) ? "'" . $value : $value;
	};
	while (ob_get_level() > 0)
		ob_end_clean();
	header('Content-Type: text/csv; charset=UTF-8');
	header('Content-Disposition: attachment; filename="invite-codes.csv"');
	header('Cache-Control: private, no-store');
	$out = fopen('php://output', 'w');
	fwrite($out, "\xEF\xBB\xBF");
	fputcsv($out, array($txt['bsiv_code'], $txt['bsiv_type'], $txt['bsiv_owner'], $txt['bsiv_note'], $txt['bsiv_clicks'], $txt['bsiv_uses'], $txt['bsiv_uses_allowed'], $txt['bsiv_expires'], $txt['bsiv_state']), ',', '"', '\\');
	foreach (bsiv_rows('
		SELECT c.*, mem.real_name, mem.is_activated
		FROM {db_prefix}bsiv_codes AS c
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member)
		WHERE c.kind != {int:link}
		ORDER BY c.id_code DESC', array('link' => BSIV_LINK)) as $row)
		fputcsv($out, array($row['code'], $txt['bsiv_kind_' . $row['kind']], $text($row['real_name']), $text($row['note']), $row['clicks'], $row['uses'],
			$row['max_uses'] ?: $txt['bsiv_no_limit'], $row['expires'] ? gmdate('Y-m-d', $row['expires']) : '', $txt['bsiv_state_' . (bsiv_code_problem($row) ?: 'ok')]), ',', '"', '\\');
	fclose($out);
	obExit(false);
}

/* ---------------------------------------------------------------------------
 * Changes
 * ------------------------------------------------------------------------- */

function bsiv_staff_do()
{
	global $smcFunc, $txt, $user_info;

	checkSession();
	$what = isset($_POST['what']) && is_string($_POST['what']) ? $_POST['what'] : '';
	$id = bsiv_post_int('id');

	switch ($what)
	{
		case 'revoke':
			$undo = !empty($_POST['undo']);
			$row = bsiv_row('SELECT code FROM {db_prefix}bsiv_codes WHERE id_code = {int:id} AND revoked = {int:revoked}', array('id' => $id, 'revoked' => $undo ? 1 : 0));
			if ($row)
			{
				bsiv_query('UPDATE {db_prefix}bsiv_codes SET revoked = {int:revoked}, ended = {int:ended} WHERE id_code = {int:id}', array('revoked' => $undo ? 0 : 1, 'ended' => $undo ? 0 : time(), 'id' => $id));
				bsiv_log($undo ? 'restore' : 'cancel', array('code' => $row['code']));
			}
			redirectexit(bsiv_url('codes'));

		case 'revokeall':
			// Every invite and the link of one member.
			bsiv_query('UPDATE {db_prefix}bsiv_codes SET revoked = 1, ended = {int:now} WHERE id_member = {int:id} AND kind != {int:staff} AND revoked = 0', array('now' => time(), 'id' => $id, 'staff' => BSIV_STAFF));
			if ($smcFunc['db_affected_rows']() > 0)
				bsiv_log('cancel_all', array('member' => $id));
			redirectexit(bsiv_url('codes'));

		case 'clear':
			// Invites that somebody used always stay, because they show who joined through them.
			bsiv_query('DELETE FROM {db_prefix}bsiv_codes WHERE ' . bsiv_dead_sql(), array('invite' => BSIV_INVITE, 'now' => time()));
			$gone = $smcFunc['db_affected_rows']();
			if ($gone > 0)
				bsiv_log('clear', array('num' => (int) $gone));
			redirectexit(bsiv_url('codes', 'cleared'));

		case 'count':
			$row = bsiv_row('SELECT p.*, mem.real_name FROM {db_prefix}bsiv_people AS p INNER JOIN {db_prefix}members AS mem ON (mem.id_member = p.id_member) WHERE p.id_member = {int:id}', array('id' => $id));
			if ($row && (int) $row['id_referrer'] && (int) $row['status'] !== BSIV_COUNTED)
			{
				bsiv_count_one($row, (int) $row['status']);
				bsiv_log('count', array('member' => $id, 'referrer' => bsiv_name_of($row['id_referrer'])));
			}
			break;

		case 'reject':
			$row = bsiv_row('SELECT id_referrer FROM {db_prefix}bsiv_people WHERE id_member = {int:id} AND status != {int:rejected}', array('rejected' => BSIV_REJECTED, 'id' => $id));
			if ($row)
			{
				bsiv_query('UPDATE {db_prefix}bsiv_people SET status = {int:rejected}, counted = 0 WHERE id_member = {int:id}', array('rejected' => BSIV_REJECTED, 'id' => $id));
				bsiv_log('reject', array('member' => $id, 'referrer' => bsiv_name_of($row['id_referrer'])));
			}
			break;

		case 'credit':
			bsiv_staff_credit();
			break;

		case 'codes':
			bsiv_staff_codes();
			redirectexit(bsiv_url('codes'));

		case 'rewards':
			isAllowedTo('admin_forum');
			$rewards = array();
			foreach (isset($_POST['need']) && is_array($_POST['need']) ? $_POST['need'] : array() as $n => $need)
			{
				$group = isset($_POST['group'][$n]) && is_scalar($_POST['group'][$n]) ? (int) $_POST['group'][$n] : 0;
				if (is_scalar($need) && (int) $need > 0 && bsiv_good_group($group) && count($rewards) < 20)
					$rewards[min(100000, (int) $need)] = $group;
			}
			ksort($rewards);
			updateSettings(array('bsiv_rewards' => json_encode((object) $rewards)));
			redirectexit(bsiv_url('rewards', 'saved'));

		case 'limits':
			isAllowedTo('admin_forum');
			$limits = array();
			foreach (bsiv_limit_groups() as $group => $name)
				// Empty means the forum's usual limit, which isn't the same as 0.
				if (isset($_POST['limit'][$group]) && is_string($_POST['limit'][$group]) && ctype_digit(trim($_POST['limit'][$group])))
					$limits[$group] = min(10000, (int) $_POST['limit'][$group]);
			updateSettings(array('bsiv_limits' => $limits ? json_encode((object) $limits) : ''));
			redirectexit(bsiv_url('limits', 'saved'));
	}
	redirectexit(bsiv_url('people'));
}

/** Sets or corrects who gets the credit for a member, including people who signed up without a link. */
function bsiv_staff_credit()
{
	$member = bsiv_find_member(isset($_POST['member']) && is_string($_POST['member']) ? $_POST['member'] : '');
	$referrer = bsiv_find_member(isset($_POST['referrer']) && is_string($_POST['referrer']) ? $_POST['referrer'] : '');
	if (!$member || !$referrer)
		fatal_lang_error('bsiv_bad_member', false);

	// Nobody can be behind their own invite, however long the chain.
	for ($at = $referrer, $seen = array(); $at && !isset($seen[$at]); )
	{
		if ($at === $member)
			fatal_lang_error('bsiv_bad_loop', false);
		$seen[$at] = true;
		$at = (int) bsiv_value('SELECT id_referrer FROM {db_prefix}bsiv_people WHERE id_member = {int:id}', array('id' => $at));
	}

	$row = array('id_member' => $member, 'id_referrer' => $referrer, 'joined' => (int) bsiv_value('SELECT date_registered FROM {db_prefix}members WHERE id_member = {int:id}', array('id' => $member)));
	bsiv_insert('people', $row, array('id_member'), 'ignore');
	bsiv_query('UPDATE {db_prefix}bsiv_people SET id_referrer = {int:referrer}, status = {int:waiting}, counted = 0 WHERE id_member = {int:member}',
		array('referrer' => $referrer, 'waiting' => BSIV_WAITING, 'member' => $member));
	bsiv_log('credit', array('member' => $member, 'referrer' => bsiv_name_of($referrer)));
	bsiv_check_waiting(array($member));
}

function bsiv_staff_codes()
{
	global $user_info;

	$own = bsiv_clean_code(isset($_POST['code']) ? $_POST['code'] : '');
	$amount = $own !== '' ? 1 : bsiv_post_int('amount', 1, 200);
	if ($own !== '' && strlen($own) < 4)
		fatal_lang_error('bsiv_bad_short', false);
	if ($own !== '' && bsiv_value('SELECT id_code FROM {db_prefix}bsiv_codes WHERE code = {string:code}', array('code' => $own)))
		fatal_lang_error('bsiv_bad_taken', false);

	$days = bsiv_post_int('days', 0, 3650);
	$group = bsiv_post_int('id_group');
	$more = array(
		'code' => $own,
		'max_uses' => bsiv_post_int('uses', 0, 1000000),
		'expires' => $days ? time() + 86400 * $days : 0,
		'note' => bsiv_post_line('note', 80),
		'id_group' => $group && allowedTo('admin_forum') && bsiv_good_group($group) ? $group : 0,
	);
	$_SESSION['bsiv_batch'] = array();
	for ($i = 0; $i < $amount; $i++)
		$_SESSION['bsiv_batch'][] = bsiv_make_code($user_info['id'], BSIV_STAFF, $more);
}

/* ---------------------------------------------------------------------------
 * Admin > Configuration > Modification Settings > Invites and Referrals
 * ------------------------------------------------------------------------- */

function bsiv_settings($return_config = false)
{
	global $context, $modSettings, $scripturl, $txt;

	loadLanguage('InvitesMenu+Invites');
	$config_vars = array(
		array('check', 'bsiv_enabled'),
		array('check', 'bsiv_menu'),
		array('title', 'bsiv_t_signup'),
		array('check', 'bsiv_only', 'subtext' => $txt['bsiv_only_help']),
		array('check', 'bsiv_field', 'subtext' => $txt['bsiv_field_help']),
		array('check', 'bsiv_names', 'subtext' => $txt['bsiv_names_help']),
		array('check', 'bsiv_skip_approval', 'subtext' => $txt['bsiv_skip_approval_help']),
		array('int', 'bsiv_cookie_days', 'min' => 0, 'max' => 365, 'postinput' => $txt['bsiv_days'], 'subtext' => $txt['bsiv_cookie_days_help']),
		array('title', 'bsiv_t_invites'),
		array('int', 'bsiv_per_month', 'min' => 0, 'max' => 10000, 'subtext' => $txt['bsiv_zero'] . ' <a href="' . bsiv_url('limits') . '">' . $txt['bsiv_limits_link'] . '</a>'),
		array('int', 'bsiv_max_uses', 'min' => 1, 'max' => 10000),
		array('int', 'bsiv_expire', 'min' => 0, 'max' => 3650, 'postinput' => $txt['bsiv_days'], 'subtext' => $txt['bsiv_expire_help']),
		array('int', 'bsiv_remind', 'min' => 0, 'max' => 60, 'postinput' => $txt['bsiv_days'], 'subtext' => $txt['bsiv_remind_help']),
		array('check', 'bsiv_email', 'subtext' => $txt['bsiv_email_help']),
		array('title', 'bsiv_t_counting'),
		array('int', 'bsiv_count_posts', 'min' => 0, 'max' => 10000),
		array('int', 'bsiv_count_days', 'min' => 0, 'max' => 365, 'postinput' => $txt['bsiv_days']),
		array('check', 'bsiv_hold_ip', 'subtext' => $txt['bsiv_hold_ip_help']),
		array('title', 'bsiv_t_permissions'),
		array('permissions', 'bsiv_link', 'text_label' => $txt['permissionname_bsiv_link']),
		array('permissions', 'bsiv_invite', 'text_label' => $txt['permissionname_bsiv_invite']),
		array('permissions', 'bsiv_top', 'text_label' => $txt['permissionname_bsiv_top']),
		array('permissions', 'bsiv_manage', 'text_label' => $txt['permissionname_bsiv_manage']),
	);
	if ($return_config)
		return $config_vars;

	$context['page_title'] = $context['settings_title'] = $txt['bsiv_name'];
	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=invites';
	$buttons = array('people' => 'bsiv_manage', 'newcodes' => 'bsiv_new_codes', 'rewards' => 'bsiv_rewards', 'limits' => 'bsiv_tab_limits');
	foreach ($buttons as $sa => $label)
		$buttons[$sa] = '<a class="button" href="' . bsiv_url($sa) . '">' . $txt[$label] . '</a>';
	loadCSSFile('invites.css', array('minimize' => true, 'default_theme' => true), 'bsiv');
	$context['settings_message'] = '<div class="bsiv_tabs">' . implode('', $buttons) . '</div>'
		. (!empty($modSettings['registration_method']) && (int) $modSettings['registration_method'] === 3 ? '<strong>' . $txt['bsiv_reg_off'] . '</strong>' : '');
	foreach (array('bsiv_link', 'bsiv_invite', 'bsiv_manage') as $permission)
		$context['permissions_excluded'][$permission] = array(-1);

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=invites');
	}
	prepareDBSettingContext($config_vars);
}
