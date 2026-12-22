<?php
/**
 * Reply by Email 1.2.0: settings, the review queue and the members' own page.
 *
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access');

require_once(__DIR__ . '/BSReplyEmailMail.php');

class BSRBE_AdminException extends RuntimeException {}

/**
 * ?action=bsreplyemail: admins go to the admin page; reviewers get the queue here, because the
 * Moderation Center refuses members who only have "Review emailed replies".
 */
function BSRBE_action()
{
	global $scripturl, $context, $txt;
	isAllowedTo(array('admin_forum', 'bsrbe_review'));
	if (allowedTo('admin_forum'))
		redirectexit('action=admin;area=modsettings;sa=bsreplyemail');
	BSRBE_review_page($scripturl . '?action=bsreplyemail');
	$context['linktree'][] = array('url' => $scripturl . '?action=bsreplyemail', 'name' => $txt['bsrbe_mod_label']);
}

/** Shows a page after an action instead of the action itself, so that reloading can't repeat it. */
function BSRBE_done($notice, $url, $good = true, $address = '')
{
	global $scripturl;
	$_SESSION['bsrbe_done'] = array($notice, $good, $address);
	redirectexit(substr($url, strlen($scripturl) + 1));
}

function BSRBE_opted_out($member)
{
	return (bool) BSRBE_one('SELECT value FROM {db_prefix}themes WHERE id_member = {int:m} AND id_theme = {int:theme} AND variable = {string:v} AND value = {string:on}',
		array('m' => (int) $member, 'theme' => 1, 'v' => 'bsrbe_optout', 'on' => '1'));
}

/** Profile › Modify Profile › Reply by Email: a member's live addresses, recent emailed replies and opt-out. */
function BSRBE_profile($memID)
{
	global $context, $txt, $user_info, $scripturl, $smcFunc;
	$memID = (int) $memID;
	if (!empty($user_info['is_guest']) || ($memID !== (int) $user_info['id'] && !allowedTo('admin_forum')))
		fatal_lang_error('no_access', false);
	BSRBE_page_setup($scripturl . '?action=profile;u=' . $memID . ';area=bsreplyemail', false);
	if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isset($_POST['bsrbe_do']) && is_string($_POST['bsrbe_do']))
	{
		checkSession('post');
		$do = $_POST['bsrbe_do'];
		if ($do === 'revoke' || $do === 'revoke_all')
		{
			$params = array('m' => $memID, 'id' => BSRBE_integer($_POST['route'] ?? null));
			// Only ever the member's own addresses.
			BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_member = {int:m} AND active = 1' . ($do === 'revoke' ? ' AND id_route = {int:id}' : ''), $params);
			$n = (int) $smcFunc['db_affected_rows']();
			BSRBE_log('route_revoked', 'member ' . $memID . ': ' . $n);
			BSRBE_done(sprintf($txt['bsrbe_notice_3'], $n), $context['bsrbe_url']);
		}
		elseif ($do === 'optout')
		{
			$out = !empty($_POST['optout']);
			BSRBE_query('DELETE FROM {db_prefix}themes WHERE id_member = {int:m} AND id_theme = {int:theme} AND variable = {string:v}', array('m' => $memID, 'theme' => 1, 'v' => 'bsrbe_optout'));
			if ($out)
			{
				$smcFunc['db_insert']('replace', '{db_prefix}themes', array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string'),
					array($memID, 1, 'bsrbe_optout', '1'), array('id_member', 'id_theme', 'variable'));
				// Opting out also switches off the notification addresses already sent.
				BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_member = {int:m} AND origin = {string:auto} AND active = 1', array('m' => $memID, 'auto' => 'auto'));
			}
			BSRBE_log('member_optout', 'member ' . $memID . ': ' . ($out ? 'off' : 'on'));
			BSRBE_done($txt['bsrbe_notice_1'], $context['bsrbe_url']);
		}
	}
	$context['bsrbe_member'] = $memID;
	$context['bsrbe_cfg'] = BSRBE_config();
	$context['bsrbe_optout'] = BSRBE_opted_out($memID);
	$context['bsrbe_routes'] = BSRBE_all('SELECT r.id_route, r.id_topic, r.expires_at, r.origin, r.uses, r.last_used, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_routes AS r
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		WHERE r.id_member = {int:m} AND r.active = 1 AND r.expires_at > {int:now}
		ORDER BY r.expires_at DESC LIMIT 100', array('m' => $memID, 'now' => time()));
	$context['bsrbe_recent'] = BSRBE_all('SELECT s.id_submission, s.status, s.created_at, s.id_message, s.note, r.id_topic, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_submissions AS s
			JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		WHERE r.id_member = {int:m} ORDER BY s.id_submission DESC LIMIT 10', array('m' => $memID));
	$context['page_title'] = $txt['bsrbe_name'];
	$context['sub_template'] = 'bsrbe_profile';
}

function BSRBE_page_setup($url, $admin)
{
	global $context, $txt;
	BSRBE_lang();
	loadTemplate('BSReplyEmail');
	loadCSSFile('bsreplyemail.css', array('minimize' => true, 'default_theme' => true), 'smf_bsreplyemail');
	$context['page_title'] = $txt['bsrbe_name'];
	$context['bsrbe_url'] = $url;
	$context['bsrbe_is_admin'] = $admin;
	list ($context['bsrbe_notice'], $context['bsrbe_good'], $context['bsrbe_address']) = $_SESSION['bsrbe_done'] ?? array('', true, '');
	unset($_SESSION['bsrbe_done']);
}

function BSRBE_moderate()
{
	global $scripturl;
	BSRBE_review_page($scripturl . '?action=moderate;area=bsreplyemail');
}

function BSRBE_review_page($url)
{
	global $context;
	isAllowedTo(array('admin_forum', 'bsrbe_review'));
	BSRBE_page_setup($url, false);
	$sa = isset($_POST['bsrbe_do']) && is_string($_POST['bsrbe_do']) ? $_POST['bsrbe_do'] : '';
	if ($sa !== '')
		BSRBE_handle_post($sa, false);
	$context['bsrbe_view'] = 'queue';
	BSRBE_load_queue();
	$context['sub_template'] = 'bsrbe_main';
}

function BSRBE_admin()
{
	global $context, $scripturl, $modSettings, $txt;
	isAllowedTo('admin_forum');
	BSRBE_page_setup($scripturl . '?action=admin;area=modsettings;sa=bsreplyemail', true);
	$sa = isset($_POST['bsrbe_do']) && is_string($_POST['bsrbe_do']) ? $_POST['bsrbe_do'] : '';
	if ($sa !== '')
		BSRBE_handle_post($sa, true);
	$view = isset($_GET['view']) && is_string($_GET['view']) ? $_GET['view'] : '';
	$context['bsrbe_view'] = in_array($view, array('queue', 'routes', 'audit', 'settings'), true) ? $view : (BSRBE_ready(BSRBE_config()) ? 'queue' : 'settings');
	$context['bsrbe_config'] = BSRBE_config();
	unset($context['bsrbe_config']['signing_key']);
	$context['bsrbe_has_key'] = BSRBE_secret() !== '';
	if ($context['bsrbe_view'] === 'queue')
		BSRBE_load_queue();
	elseif ($context['bsrbe_view'] === 'routes')
		BSRBE_load_routes();
	elseif ($context['bsrbe_view'] === 'audit')
		BSRBE_load_audit();
	else
	{
		$context['bsrbe_groups'] = BSRBE_all('SELECT id_group, group_name, min_posts FROM {db_prefix}membergroups WHERE id_group != 3 ORDER BY min_posts, group_name');
		array_unshift($context['bsrbe_groups'], array('id_group' => 0, 'group_name' => $txt['bsrbe_regular'], 'min_posts' => -1));
		$context['bsrbe_last'] = explode('|', (string) ($modSettings['bsrbe_last'] ?? ''), 2);
	}
	$context['sub_template'] = 'bsrbe_main';
}

function BSRBE_handle_post($sa, $admin)
{
	global $context, $txt;
	checkSession('post');
	$url = $context['bsrbe_url'];
	if ($admin)
		$url .= ';view=' . ($sa === 'settings' ? 'settings' : (in_array($sa, array('newroute', 'revoke', 'revoke_member', 'revoke_auto'), true) ? 'routes' : 'queue'));
	$reason = is_string($_POST['reason'] ?? null) ? $_POST['reason'] : '';
	$good = true;
	$address = '';
	try
	{
		if (!$admin && !in_array($sa, array('approve', 'reject', 'bulk_reject', 'bulk_approve'), true))
			throw new BSRBE_AdminException($txt['bsrbe_error_permission']);
		switch ($sa)
		{
			case 'settings': $notice = BSRBE_save_settings(); break;
			case 'newroute': list ($notice, $address) = BSRBE_create_route(); break;
			case 'revoke': $notice = BSRBE_revoke('route'); break;
			case 'revoke_member': $notice = BSRBE_revoke('member'); break;
			case 'revoke_auto': $notice = BSRBE_revoke('auto'); break;
			case 'mark_published':
			case 'mark_failed': $notice = BSRBE_reconcile($sa); break;
			case 'approve':
				$id = BSRBE_integer($_POST['submission'] ?? null);
				$row = BSRBE_one('SELECT auth FROM {db_prefix}bsrbe_submissions WHERE id_submission = {int:id}', array('id' => $id));
				// When the sender checks out there is nothing for anybody to confirm.
				if (($_POST['confirm_sender_risk'] ?? '') !== '1' && !($row && BSRBE_auth_trusted(BSRBE_auth_parse($row['auth']))))
					throw new BSRBE_AdminException($txt['bsrbe_error_17']);
				$result = BSRBE_publish($id, isset($_POST['body']) && is_string($_POST['body']) ? $_POST['body'] : null);
				if (!$result[0])
					throw new BSRBE_AdminException($txt[$result[1]]);
				$notice = $txt['bsrbe_published_notice'];
				break;
			case 'reject':
				if (!BSRBE_reject(BSRBE_integer($_POST['submission'] ?? null), $reason))
					throw new BSRBE_AdminException($txt['bsrbe_error_already']);
				$notice = $txt['bsrbe_notice_5'];
				break;
			case 'bulk_reject':
			case 'bulk_approve':
				$ids = isset($_POST['ids']) && is_array($_POST['ids']) ? array_unique(array_slice(array_filter(array_map('BSRBE_integer', $_POST['ids'])), 0, 200)) : array();
				if (!$ids)
					throw new BSRBE_AdminException($txt['bsrbe_error_none_selected']);
				$done = $left = 0;
				foreach ($ids as $id)
				{
					if ($sa === 'bulk_approve')
					{
						$row = BSRBE_one('SELECT auth FROM {db_prefix}bsrbe_submissions WHERE id_submission = {int:id}', array('id' => $id));
						// The rest needs somebody to look at who sent it.
						$ok = $row && BSRBE_auth_trusted(BSRBE_auth_parse($row['auth'])) && BSRBE_publish($id)[0];
					}
					else
						$ok = BSRBE_reject($id, $reason);
					$ok ? $done++ : $left++;
				}
				$notice = sprintf($txt[$sa === 'bulk_approve' ? 'bsrbe_bulk_published' : 'bsrbe_bulk_notice'], $done) . ($left ? ' ' . sprintf($txt['bsrbe_bulk_left'], $left) : '');
				$good = !$left;
				break;
			default:
				throw new BSRBE_AdminException($txt['bsrbe_error_1']);
		}
	}
	catch (BSRBE_AdminException $e)
	{
		$notice = $e->getMessage();
		$good = false;
	}
	catch (Throwable $e)
	{
		BSRBE_error('administration operation failed');
		$notice = $txt['bsrbe_unexpected_error'];
		$good = false;
	}
	BSRBE_done($notice, $url, $good, $address);
}

function BSRBE_save_settings()
{
	global $txt;
	if (!is_string($_POST['domain'] ?? null) || !is_string($_POST['signing_key'] ?? null))
		throw new BSRBE_AdminException($txt['bsrbe_error_1']);
	$domain = strtolower(trim($_POST['domain']));
	$key = trim($_POST['signing_key']);
	if ($domain !== '' && !BSRBE_valid_domain($domain))
		throw new BSRBE_AdminException($txt['bsrbe_error_2']);
	if ($key !== '' && (strlen($key) < 32 || strlen($key) > 512))
		throw new BSRBE_AdminException($txt['bsrbe_error_3']);
	$source = ($_POST['source'] ?? '') === 'pipe' ? 'pipe' : 'mailgun';
	$local = strtolower(trim(is_string($_POST['local'] ?? null) ? $_POST['local'] : 'reply-'));
	if (!BSRBE_valid_local($local))
		throw new BSRBE_AdminException($txt['bsrbe_error_local']);
	$authserv = strtolower(trim(is_string($_POST['authserv'] ?? null) ? $_POST['authserv'] : ''));
	if ($authserv !== '' && !preg_match('/^[a-z0-9._-]{1,200}$/D', $authserv))
		throw new BSRBE_AdminException($txt['bsrbe_error_authserv']);
	// Without that name nothing ever counts as checked, and every email would be refused.
	if ($source === 'pipe' && $authserv === '' && !empty($_POST['require_auth']))
		throw new BSRBE_AdminException($txt['bsrbe_error_authserv_needed']);
	if (!empty($_POST['enabled']) && (!$domain || ($source === 'mailgun' && strlen($key !== '' ? $key : BSRBE_secret()) < 32)))
		throw new BSRBE_AdminException($txt['bsrbe_error_4']);
	$num = function ($k, $min, $max) use ($txt) {
		$v = $_POST[$k] ?? '';
		if (!is_string($v) || !preg_match('/^[0-9]{1,5}$/D', $v) || (int) $v < $min || (int) $v > $max)
			throw new BSRBE_AdminException(sprintf($txt['bsrbe_error_range'], $txt['bsrbe_set_' . $k], $min, $max));
		return (string) (int) $v;
	};
	$groups = array();
	if (isset($_POST['autopublish_groups']) && is_array($_POST['autopublish_groups']))
		foreach ($_POST['autopublish_groups'] as $g)
			if (is_string($g) && preg_match('/^[0-9]{1,6}$/D', $g) && (int) $g !== 3)
				$groups[] = (int) $g;
	$values = array(
		'bsrbe_enabled' => !empty($_POST['enabled']) ? '1' : '0',
		'bsrbe_domain' => $domain,
		'bsrbe_lifetime' => $num('lifetime', 1, 365),
		'bsrbe_rate' => $num('rate', 1, 200),
		'bsrbe_retention' => $num('retention', 0, 3650),
		'bsrbe_autopublish_groups' => implode(',', array_unique($groups)),
		'bsrbe_source' => $source,
		'bsrbe_local' => $local,
		'bsrbe_authserv' => $authserv,
		'bsrbe_boards' => ($_POST['boards'] ?? '') === '1' ? '1' : '0',
	);
	foreach (array('auto', 'reject_spam', 'require_auth', 'reject_autoreply', 'alert', 'count_posts', 'notify', 'tell', 'alert_staff') as $flag)
		$values['bsrbe_' . $flag] = !empty($_POST[$flag]) ? '1' : '0';
	if ($key !== '')
		$values['bsrbe_signing_encrypted'] = BSRBE_encrypt($key);
	updateSettings($values);
	BSRBE_log('settings', $key !== '' ? 'new signing key' : '');
	return $txt['bsrbe_notice_1'];
}

/** Member by ID, exact username or exact display name (must be unique). */
function BSRBE_find_member($input)
{
	global $smcFunc;
	$input = is_string($input) ? trim($input) : '';
	if ($input === '')
		return 0;
	if ($id = BSRBE_integer($input))
		return $id;
	$rows = BSRBE_all('SELECT id_member FROM {db_prefix}members WHERE member_name = {string:raw} OR real_name = {string:name} LIMIT 2',
		array('raw' => $input, 'name' => $smcFunc['htmlspecialchars']($input, ENT_QUOTES)));
	return count($rows) === 1 ? (int) $rows[0]['id_member'] : 0;
}

/** Topic by ID or by a forum URL containing topic=N. */
function BSRBE_find_topic($input)
{
	$input = is_string($input) ? trim($input) : '';
	if ($id = BSRBE_integer($input))
		return $id;
	return preg_match('/[?;&]topic=([1-9][0-9]{0,9})/', $input, $m) ? (int) $m[1] : 0;
}

function BSRBE_create_route()
{
	global $txt, $smcFunc;
	$cfg = BSRBE_config();
	if (!BSRBE_ready($cfg))
		throw new BSRBE_AdminException($txt['bsrbe_error_5']);
	$member = BSRBE_find_member($_POST['member'] ?? null);
	$topic = BSRBE_find_topic($_POST['for_topic'] ?? null);
	if (!$member)
		throw new BSRBE_AdminException($txt['bsrbe_error_member']);
	$m = BSRBE_member($member);
	$t = BSRBE_topic($topic);
	if (!$m || !BSRBE_email($m['email_address']) || !BSRBE_publication_allowed($m, $t, true))
		throw new BSRBE_AdminException($txt['bsrbe_error_6']);
	$token = bin2hex(random_bytes(24));
	$smcFunc['db_insert']('', '{db_prefix}bsrbe_routes',
		array('id_member' => 'int', 'id_topic' => 'int', 'sender_email' => 'string-254', 'token_hash' => 'string-64', 'expires_at' => 'int', 'active' => 'int', 'created_at' => 'int', 'origin' => 'string-8', 'uses' => 'int', 'last_used' => 'int'),
		array($member, $topic, strtolower($m['email_address']), hash('sha256', $token), time() + $cfg['lifetime'] * 86400, 1, time(), 'manual', 0, 0),
		array('id_route'));
	BSRBE_log('route_created', 'member ' . $member . ', topic ' . $topic);
	return array($txt['bsrbe_notice_2'], $cfg['local'] . $token . '@' . $cfg['domain']);
}

function BSRBE_revoke($scope)
{
	global $txt, $smcFunc;
	if ($scope === 'route')
	{
		$id = BSRBE_integer($_POST['route'] ?? null);
		if (!$id)
			throw new BSRBE_AdminException($txt['bsrbe_error_1']);
		BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_route = {int:id} AND active = 1', array('id' => $id));
		$label = 'address ' . $id;
	}
	elseif ($scope === 'member')
	{
		$id = BSRBE_find_member($_POST['member'] ?? null);
		if (!$id)
			throw new BSRBE_AdminException($txt['bsrbe_error_member']);
		BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE id_member = {int:id} AND active = 1', array('id' => $id));
		$label = 'member ' . $id;
	}
	else
	{
		BSRBE_query('UPDATE {db_prefix}bsrbe_routes SET active = 0 WHERE origin = {string:auto} AND active = 1', array('auto' => 'auto'));
		$label = 'notifications';
	}
	$n = (int) $smcFunc['db_affected_rows']();
	BSRBE_log('route_revoked', $label . ': ' . $n);
	return sprintf($txt['bsrbe_notice_3'], $n);
}

function BSRBE_reconcile($sa)
{
	global $txt, $smcFunc;
	$id = BSRBE_integer($_POST['submission'] ?? null);
	if (($_POST['confirm_recovery'] ?? '') !== '1')
		throw new BSRBE_AdminException($txt['bsrbe_error_7']);
	if (!$smcFunc['db_transaction']('begin'))
		throw new BSRBE_AdminException($txt['bsrbe_error_8']);
	try
	{
		$sub = BSRBE_one('SELECT s.*, r.id_topic, r.id_member FROM {db_prefix}bsrbe_submissions AS s JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route) WHERE s.id_submission = {int:id} FOR UPDATE', array('id' => $id));
		if (!$sub || $sub['status'] !== 'publishing')
			throw new BSRBE_AdminException($txt['bsrbe_error_9']);
		$start = (int) $sub['claimed_at'] ?: (int) $sub['created_at'];
		if (time() - $start < 900)
			throw new BSRBE_AdminException($txt['bsrbe_error_10']);
		$params = array('topic' => (int) $sub['id_topic'], 'member' => (int) $sub['id_member'], 'start' => $start);
		$msg = 0;
		if ($sa === 'mark_published')
		{
			$msg = BSRBE_integer($_POST['message'] ?? null);
			$params['msg'] = $msg;
			$match = BSRBE_one('SELECT id_msg FROM {db_prefix}messages WHERE id_msg = {int:msg} AND id_topic = {int:topic} AND id_member = {int:member} AND poster_time >= {int:start} FOR UPDATE', $params);
			if (!$match || BSRBE_one('SELECT id_submission FROM {db_prefix}bsrbe_submissions WHERE id_message = {int:msg} AND id_submission != {int:id}', array('msg' => $msg, 'id' => $id)))
				throw new BSRBE_AdminException($txt['bsrbe_error_11']);
		}
		elseif (BSRBE_one('SELECT id_msg FROM {db_prefix}messages WHERE id_topic = {int:topic} AND id_member = {int:member} AND poster_time >= {int:start} LIMIT 1', $params))
			throw new BSRBE_AdminException($txt['bsrbe_error_12']);
		$status = $sa === 'mark_published' ? 'published' : 'failed';
		BSRBE_query('UPDATE {db_prefix}bsrbe_submissions SET status = {string:status}, id_message = {int:msg} WHERE id_submission = {int:id} AND status = {string:old}', array('status' => $status, 'msg' => $msg, 'id' => $id, 'old' => 'publishing'));
		if (!$smcFunc['db_affected_rows']())
			throw new BSRBE_AdminException($txt['bsrbe_error_13']);
		BSRBE_log('reconciled_' . $status, '', $id);
		if (!$smcFunc['db_transaction']('commit'))
			throw new BSRBE_AdminException($txt['bsrbe_error_14']);
		return $txt['bsrbe_notice_4'];
	}
	catch (Throwable $e)
	{
		$smcFunc['db_transaction']('rollback');
		throw $e;
	}
}

function BSRBE_load_queue()
{
	global $context;
	$statuses = array('pending', 'publishing', 'published', 'rejected', 'failed');
	$context['bsrbe_counts'] = array_fill_keys($statuses, 0);
	foreach (BSRBE_all('SELECT status, COUNT(*) AS n FROM {db_prefix}bsrbe_submissions GROUP BY status') as $row)
		if (isset($context['bsrbe_counts'][$row['status']]))
			$context['bsrbe_counts'][$row['status']] = (int) $row['n'];
	$status = isset($_GET['status']) && is_string($_GET['status']) ? $_GET['status'] : 'pending';
	$context['bsrbe_status'] = in_array($status, $statuses, true) || $status === 'all' ? $status : 'pending';
	$context['bsrbe_start'] = max(0, min(1000000, (int) ($_GET['start'] ?? 0)));
	$where = $context['bsrbe_status'] === 'all' ? '' : 'WHERE s.status = {string:status}';
	$context['bsrbe_submissions'] = BSRBE_all('SELECT s.id_submission, s.id_route, s.status, s.subject, s.body, s.created_at, s.id_message, s.auth, s.note, s.attachments, s.reviewed_by, s.reviewed_at,
			r.id_topic, r.id_member, r.origin, m.real_name, f.subject AS topic_subject, rv.real_name AS reviewer_name
		FROM {db_prefix}bsrbe_submissions AS s
			JOIN {db_prefix}bsrbe_routes AS r ON (r.id_route = s.id_route)
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_member)
			LEFT JOIN {db_prefix}members AS rv ON (rv.id_member = s.reviewed_by)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		' . $where . '
		ORDER BY s.id_submission DESC LIMIT {int:limit} OFFSET {int:start}', array('status' => $context['bsrbe_status'], 'limit' => 30, 'start' => $context['bsrbe_start']));
	foreach ($context['bsrbe_submissions'] as $k => $row)
		$context['bsrbe_submissions'][$k]['auth_parts'] = BSRBE_auth_parse($row['auth']);
	$context['bsrbe_per_page'] = 30;
}

function BSRBE_load_routes()
{
	global $context;
	$context['bsrbe_start'] = max(0, min(1000000, (int) ($_GET['start'] ?? 0)));
	$context['bsrbe_show_all'] = !empty($_GET['all']);
	$where = $context['bsrbe_show_all'] ? '' : 'WHERE r.active = 1 AND r.expires_at > {int:now}';
	$context['bsrbe_routes'] = BSRBE_all('SELECT r.id_route, r.id_member, r.id_topic, r.sender_email, r.expires_at, r.active, r.origin, r.uses, r.last_used, m.real_name, f.subject AS topic_subject
		FROM {db_prefix}bsrbe_routes AS r
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = r.id_member)
			LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = r.id_topic)
			LEFT JOIN {db_prefix}messages AS f ON (f.id_msg = t.id_first_msg)
		' . $where . '
		ORDER BY r.id_route DESC LIMIT {int:limit} OFFSET {int:start}', array('now' => time(), 'limit' => 40, 'start' => $context['bsrbe_start']));
	$context['bsrbe_per_page'] = 40;
}

function BSRBE_load_audit()
{
	global $context;
	$context['bsrbe_start'] = max(0, min(1000000, (int) ($_GET['start'] ?? 0)));
	$context['bsrbe_audit'] = BSRBE_all('SELECT a.id_audit, a.event, a.details, a.id_submission, a.id_actor, a.created_at, m.real_name
		FROM {db_prefix}bsrbe_audit AS a LEFT JOIN {db_prefix}members AS m ON (m.id_member = a.id_actor)
		ORDER BY a.id_audit DESC LIMIT {int:limit} OFFSET {int:start}', array('limit' => 50, 'start' => $context['bsrbe_start']));
	$context['bsrbe_per_page'] = 50;
}
