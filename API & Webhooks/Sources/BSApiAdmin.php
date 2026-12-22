<?php
/**
 * BoredSkull API & Webhooks 1.1.0: admin area and member profile page.
 * ISC licence.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSApi.php');

function BSAPI_admin_areas(&$areas)
{
	global $txt;
	loadLanguage('BSApi');
	$areas['config']['areas']['modsettings']['subsections']['bsapi'] = array($txt['bsapi_title']);
}

function BSAPI_admin_tab(&$subActions)
{
	global $context, $txt;
	loadLanguage('BSApi');
	$subActions['bsapi'] = 'BSAPI_admin';
	$context[$context['admin_menu_name']]['tab_data']['tabs']['bsapi'] = array('label' => $txt['bsapi_title'], 'description' => $txt['bsapi_desc']);
}

function BSAPI_profile_areas(&$areas)
{
	global $txt;
	// Runs on every profile page, so do nothing unless this member can have keys.
	if (!BSAPI_member_can_have_keys())
		return;
	loadLanguage('BSApi');
	$areas['edit_profile']['areas']['bsapi_keys'] = array(
		'label' => $txt['bsapi_profile_title'],
		'file' => 'BSApiAdmin.php',
		'function' => 'BSAPI_profile',
		'icon' => 'packages',
		'permission' => array('own' => array('is_not_guest'), 'any' => array()),
	);
}

/** A name as the database will hold it: without utf8mb4, emoji are stored as codes, which take more room. */
function BSAPI_clean_name($name)
{
	global $smcFunc;
	$name = is_string($name) ? trim(preg_replace('~\s+~u', ' ', $name)) : '';
	if (empty($smcFunc['db_mb4']))
		$name = preg_replace_callback('~[\x{10000}-\x{10FFFF}]~u', function ($m) { return '&#' . hexdec(bin2hex(mb_convert_encoding($m[0], 'UTF-32BE', 'UTF-8'))) . ';'; }, $name);
	if ($name === '' || $name === null || mb_strlen($name, 'UTF-8') > 80)
		throw new Exception('bsapi_err_name');
	return $name;
}

/** Checks a key's settings. Member keys only get member-safe scopes. */
function BSAPI_clean_key_input($kind, $name, $scopes, $ip_allow)
{
	global $smcFunc;
	$all = BSAPI_all_scopes();
	$clean = array();
	foreach ((array) $scopes as $s)
		if (is_string($s) && isset($all[$s]) && ($kind === 'app' || $all[$s]['member']))
			$clean[] = $s;
	if (!$clean)
		throw new Exception('bsapi_err_scopes');
	$name = BSAPI_clean_name($name);
	$rules = array();
	foreach (preg_split('/[\s,]+/', (string) $ip_allow) as $rule)
	{
		if ($rule === '')
			continue;
		list($ip, $bits) = array_pad(explode('/', $rule, 2), 2, null);
		if (!filter_var($ip, FILTER_VALIDATE_IP) || ($bits !== null && (!ctype_digit($bits) || (int) $bits > (strpos($ip, ':') === false ? 32 : 128))))
			throw new Exception('bsapi_err_ip');
		$rules[] = $rule;
	}
	$rules = implode(', ', $rules);
	// Cutting the list short would lock somebody out without saying so.
	if (strlen($rules) > 255)
		throw new Exception('bsapi_err_ip_long');
	return array($name, array_values(array_unique($clean)), $rules);
}

/** Creates a key and returns the plain token (shown once, never stored). */
function BSAPI_create_key($member, $name, $kind, $scopes, $days, $ip_allow, $rate)
{
	global $smcFunc;
	list($name, $clean, $ip_allow) = BSAPI_clean_key_input($kind, $name, $scopes, $ip_allow);
	$token = BSAPI_new_token();
	$smcFunc['db_insert']('', '{db_prefix}bsapi_keys',
		array('id_member' => 'int', 'name' => 'string-80', 'token_hash' => 'string-64', 'token_prefix' => 'string-12', 'scopes' => 'string', 'kind' => 'string-8',
			'ip_allow' => 'string-255', 'rate_limit' => 'int', 'expires_at' => 'int', 'created_at' => 'int', 'last_used' => 'int', 'last_ip' => 'string-45', 'revoked' => 'int'),
		array((int) $member, $name, BSAPI_hash($token), substr($token, 0, 12), json_encode(array_values(array_unique($clean))), $kind === 'app' ? 'app' : 'member',
			substr($ip_allow, 0, 255), max(0, min(10000, (int) $rate)), (int) $days > 0 ? time() + min(3650, (int) $days) * 86400 : 0, time(), 0, '', 0),
		array('id_key')
	);
	return $token;
}

/** Admin: change a key's name, scopes, IP allowlist, rate limit and expiry date (YYYY-MM-DD, empty = never). */
function BSAPI_update_key($id, $name, $scopes, $ip_allow, $rate, $expires)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT kind FROM {db_prefix}bsapi_keys WHERE id_key = {int:id} AND revoked = {int:no}', array('id' => (int) $id, 'no' => 0));
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row)
		throw new Exception('bsapi_err_generic');
	list($name, $clean, $ip_allow) = BSAPI_clean_key_input($row['kind'], $name, $scopes, $ip_allow);
	$exp = 0;
	$expires = trim($expires);
	if ($expires !== '')
	{
		if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $expires, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1]))
			throw new Exception('bsapi_err_date');
		$exp = gmmktime(23, 59, 59, (int) $m[2], (int) $m[3], (int) $m[1]);
	}
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_keys
		SET name = {string:name}, scopes = {string:scopes}, ip_allow = {string:ip}, rate_limit = {int:rate}, expires_at = {int:exp}
		WHERE id_key = {int:id}',
		array('name' => $name, 'scopes' => json_encode($clean), 'ip' => $ip_allow, 'rate' => max(0, min(10000, (int) $rate)), 'exp' => $exp, 'id' => (int) $id)
	);
}

/** Admin: replace a key's secret (the old one stops working at once). Returns the new token, shown once. */
function BSAPI_regenerate_key($id)
{
	global $smcFunc;
	$token = BSAPI_new_token();
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsapi_keys
		SET token_hash = {string:hash}, token_prefix = {string:prefix}
		WHERE id_key = {int:id} AND revoked = {int:no}',
		array('hash' => BSAPI_hash($token), 'prefix' => substr($token, 0, 12), 'id' => (int) $id, 'no' => 0)
	);
	if (!$smcFunc['db_affected_rows']())
		throw new Exception('bsapi_err_generic');
	return $token;
}

function BSAPI_admin()
{
	global $context, $txt, $smcFunc, $modSettings, $scripturl, $user_info;
	isAllowedTo('admin_forum');
	require_once(__DIR__ . '/BSApiWebhooks.php');
	loadLanguage('BSApi');
	loadTemplate('BSApi');
	$tabs = array('overview', 'keys', 'webhooks', 'log', 'modules', 'settings');
	$tab = isset($_GET['tab']) && in_array($_GET['tab'], $tabs, true) ? $_GET['tab'] : 'overview';
	$context['bsapi_tab'] = $tab;
	$context['bsapi_tabs'] = $tabs;
	$context['sub_template'] = 'bsapi_admin';
	$context['page_title'] = $txt['bsapi_title'];
	$context['bsapi_url'] = $scripturl . '?action=admin;area=modsettings;sa=bsapi';
	$context['bsapi_base'] = BSAPI_base_url();
	$context['bsapi_error'] = '';
	$context['bsapi_notice'] = '';
	$back = 'action=admin;area=modsettings;sa=bsapi;tab=' . $tab;

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		try
		{
			$redirect = BSAPI_admin_post($tab);
			if ($redirect !== false)
				redirectexit($back . $redirect);
		}
		catch (Exception $e)
		{
			$msg = $e->getMessage();
			$context['bsapi_error'] = isset($txt[$msg]) ? $txt[$msg] : $txt['bsapi_err_generic'];
			// Show the form again as it was filled in.
			$context['bsapi_form'] = $_POST;
		}
	}

	$context['bsapi_groups'] = array();
	$r = $smcFunc['db_query']('', 'SELECT id_group, group_name FROM {db_prefix}membergroups WHERE min_posts = {int:none} ORDER BY group_name', array('none' => -1));
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bsapi_groups'][(int) $row['id_group']] = $row['group_name'];
	$smcFunc['db_free_result']($r);

	call_user_func('BSAPI_admin_load_' . $tab);
}

/** Handles admin POSTs. Returns a query suffix to redirect to, or false to render (e.g. to show a new token once). */
function BSAPI_admin_post($tab)
{
	global $context, $smcFunc, $user_info;
	if ($tab === 'settings')
	{
		$groups = array_filter(array_map('intval', isset($_POST['member_groups']) ? (array) $_POST['member_groups'] : array()));
		$base = trim(isset($_POST['pretty_base']) ? (string) $_POST['pretty_base'] : '');
		if ($base !== '' && !preg_match('~^https?://[^\s"\'<>]+$~i', $base))
			throw new Exception('bsapi_err_base');
		$cors = array();
		foreach (preg_split('/[\s,]+/', isset($_POST['cors']) ? (string) $_POST['cors'] : '') as $o)
		{
			$o = rtrim(trim($o), '/');
			if ($o === '')
				continue;
			if ($o !== '*' && !preg_match('~^https?://[a-z0-9.-]+(:\d{1,5})?$~i', $o))
				throw new Exception('bsapi_err_cors');
			$cors[] = strtolower($o);
		}
		updateSettings(array(
			'bsapi_enabled' => !empty($_POST['enabled']) ? 1 : 0,
			'bsapi_public_read' => !empty($_POST['public_read']) ? 1 : 0,
			'bsapi_webhooks' => !empty($_POST['webhooks']) ? 1 : 0,
			'bsapi_member_keys' => !empty($_POST['member_keys']) ? 1 : 0,
			'bsapi_member_groups' => implode(',', $groups),
			'bsapi_max_keys' => max(1, min(50, (int) (isset($_POST['max_keys']) ? $_POST['max_keys'] : 5))),
			'bsapi_rate_default' => max(1, min(10000, (int) (isset($_POST['rate_default']) ? $_POST['rate_default'] : 60))),
			'bsapi_rate_public' => max(1, min(10000, (int) (isset($_POST['rate_public']) ? $_POST['rate_public'] : 30))),
			'bsapi_pretty_base' => $base,
			'bsapi_cors' => implode("\n", array_slice(array_unique($cors), 0, 50)),
		));
		BSAPI_refresh_listen();
		return ';saved';
	}

	if ($tab === 'modules')
	{
		$off = array();
		foreach (array_keys(BSAPI_modules(true)) as $id)
			if (empty($_POST['mod'][$id]))
				$off[] = $id;
		updateSettings(array('bsapi_disabled_modules' => implode(',', $off)));
		return ';saved';
	}

	if ((isset($_POST['delete']) || isset($_POST['regenerate'])) && empty($_POST['confirm']))
		throw new Exception('bsapi_err_confirm');

	if ($tab === 'keys')
	{
		if (isset($_POST['revoke']))
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_keys SET revoked = {int:yes} WHERE id_key = {int:id}', array('yes' => 1, 'id' => (int) $_POST['revoke']));
			return '';
		}
		if (isset($_POST['delete']) && !empty($_POST['confirm']))
		{
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_keys WHERE id_key = {int:id} AND revoked = {int:yes}', array('yes' => 1, 'id' => (int) $_POST['delete']));
			return '';
		}
		if (isset($_POST['regenerate']) && !empty($_POST['confirm']))
		{
			$context['bsapi_new_token'] = BSAPI_regenerate_key((int) $_POST['regenerate']);
			return false;
		}
		if (isset($_POST['update']))
		{
			BSAPI_update_key((int) $_POST['update'], isset($_POST['name']) ? $_POST['name'] : '', isset($_POST['scopes']) ? (array) $_POST['scopes'] : array(),
				isset($_POST['ip_allow']) ? $_POST['ip_allow'] : '', (int) (isset($_POST['rate']) ? $_POST['rate'] : 0), isset($_POST['expires']) ? (string) $_POST['expires'] : '');
			return ';saved';
		}
		if (isset($_POST['create']))
		{
			$owner = BSAPI_find_owner(isset($_POST['owner']) ? $_POST['owner'] : '');
			$context['bsapi_new_token'] = BSAPI_create_key($owner, isset($_POST['name']) ? $_POST['name'] : '', 'app', isset($_POST['scopes']) ? (array) $_POST['scopes'] : array(),
				(int) (isset($_POST['days']) ? $_POST['days'] : 0), isset($_POST['ip_allow']) ? $_POST['ip_allow'] : '', (int) (isset($_POST['rate']) ? $_POST['rate'] : 0));
			return false;
		}
		return '';
	}

	if ($tab === 'webhooks')
	{
		$id = (int) (isset($_POST['hook']) ? $_POST['hook'] : 0);
		if (isset($_POST['toggle']))
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_hooks SET enabled = 1 - enabled, fail_count = {int:zero} WHERE id_hook = {int:id}', array('zero' => 0, 'id' => (int) $_POST['toggle']));
			BSAPI_refresh_listen();
			return '';
		}
		if (isset($_POST['delete']) && !empty($_POST['confirm']))
		{
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_deliveries WHERE id_hook = {int:id}', array('id' => (int) $_POST['delete']));
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsapi_hooks WHERE id_hook = {int:id}', array('id' => (int) $_POST['delete']));
			BSAPI_refresh_listen();
			return '';
		}
		if (isset($_POST['ping']))
		{
			$hid = (int) $_POST['ping'];
			$payload = json_encode(array('event' => 'ping', 'time' => time(), 'data' => array('message' => 'Test delivery from BoredSkull API')), JSON_UNESCAPED_SLASHES);
			$smcFunc['db_insert']('', '{db_prefix}bsapi_deliveries',
				array('id_hook' => 'int', 'event' => 'string-64', 'payload' => 'string', 'status' => 'string-12', 'attempts' => 'int', 'next_try' => 'int', 'response_code' => 'int', 'created_at' => 'int', 'sent_at' => 'int'),
				array($hid, 'ping', $payload, 'pending', 0, 0, 0, time(), 0), array('id_delivery'));
			$did = $smcFunc['db_insert_id']('{db_prefix}bsapi_deliveries', 'id_delivery');
			BSAPI_deliver(1, $did);
			return ';log=' . $hid;
		}
		if (isset($_POST['redeliver']))
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsapi_deliveries
				SET status = {string:pending}, next_try = {int:now}, attempts = {int:zero}
				WHERE id_delivery = {int:id} AND status IN ({array_string:done})',
				array('pending' => 'pending', 'now' => time(), 'zero' => 0, 'id' => (int) $_POST['redeliver'], 'done' => array('sent', 'failed')));
			BSAPI_deliver(1, (int) $_POST['redeliver']);
			return isset($_GET['log']) ? ';log=' . (int) $_GET['log'] : '';
		}
		if (isset($_POST['save']))
		{
			$name = BSAPI_clean_name(isset($_POST['name']) ? $_POST['name'] : '');
			$url = trim(isset($_POST['url']) ? (string) $_POST['url'] : '');
			$p = parse_url($url);
			if (strlen($url) > 255 || !$p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host']) || isset($p['user']) || (isset($p['port']) && (int) $p['port'] !== 443))
				throw new Exception('bsapi_err_url');
			$known = array();
			foreach (BSAPI_all_events() as $list)
				$known = array_merge($known, array_keys($list));
			$events = array_values(array_intersect(array_filter(isset($_POST['events']) ? (array) $_POST['events'] : array(), 'is_string'), $known));
			if (!$events)
				throw new Exception('bsapi_err_events');
			$boards = implode(',', array_filter(array_map('intval', isset($_POST['boards']) ? (array) $_POST['boards'] : array())));
			$format = isset($_POST['format']) && in_array($_POST['format'], array('json', 'discord', 'slack'), true) ? $_POST['format'] : 'json';
			$private = !empty($_POST['include_private']) ? 1 : 0;
			if ($id)
			{
				$set = 'name = {string:name}, url = {string:url}, format = {string:format}, events = {string:events}, boards = {string:boards}, include_private = {int:private}';
				$params = array('name' => $name, 'url' => $url, 'format' => $format, 'events' => json_encode($events), 'boards' => $boards, 'private' => $private, 'id' => $id);
				if (!empty($_POST['rotate']))
				{
					$set .= ', secret = {string:secret}';
					$params['secret'] = bin2hex(random_bytes(24));
				}
				$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_hooks SET ' . $set . ' WHERE id_hook = {int:id}', $params);
			}
			else
			{
				$smcFunc['db_insert']('', '{db_prefix}bsapi_hooks',
					array('name' => 'string-80', 'url' => 'string-255', 'secret' => 'string-64', 'format' => 'string-10', 'events' => 'string', 'boards' => 'string', 'include_private' => 'int',
						'enabled' => 'int', 'fail_count' => 'int', 'created_at' => 'int', 'last_status' => 'int', 'last_sent' => 'int'),
					array($name, $url, bin2hex(random_bytes(24)), $format, json_encode($events), $boards, $private, 1, 0, time(), 0, 0),
					array('id_hook'));
				$id = $smcFunc['db_insert_id']('{db_prefix}bsapi_hooks', 'id_hook');
			}
			BSAPI_refresh_listen();
			return ';edit=' . (int) $id . ';saved';
		}
	}
	return '';
}

/** The owner of a new app key, by member ID or by name. */
function BSAPI_find_owner($who)
{
	global $smcFunc;
	$who = is_string($who) ? trim($who) : '';
	$found = $who === '' ? array() : BSAPI_rows('
		SELECT id_member
		FROM {db_prefix}members
		WHERE is_activated = {int:one}
			AND ' . (ctype_digit($who) && strlen($who) < 10 ? 'id_member = {int:id}' : '(LOWER(real_name) = {string:name} OR LOWER(member_name) = {string:name})') . '
		LIMIT 2',
		array('one' => 1, 'id' => (int) $who, 'name' => $smcFunc['strtolower']($smcFunc['htmlspecialchars']($who, ENT_QUOTES))));
	if (count($found) !== 1)
		throw new Exception($found ? 'bsapi_err_owner_two' : 'bsapi_err_owner');
	return (int) $found[0]['id_member'];
}

function BSAPI_admin_load_overview()
{
	global $context, $smcFunc;
	$since = time() - 86400;
	$r = $smcFunc['db_query']('', '
		SELECT status, COUNT(*) AS total
		FROM {db_prefix}bsapi_log
		WHERE logged_at >= {int:since}
		GROUP BY status',
		array('since' => $since)
	);
	$s = array('total' => 0, 'ok' => 0, 'client' => 0, 'limited' => 0, 'server' => 0);
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$c = (int) $row['status'];
		$n = (int) $row['total'];
		$s['total'] += $n;
		if ($c < 400)
			$s['ok'] += $n;
		elseif ($c === 429)
			$s['limited'] += $n;
		elseif ($c < 500)
			$s['client'] += $n;
		else
			$s['server'] += $n;
	}
	$smcFunc['db_free_result']($r);
	$context['bsapi_stats'] = $s;

	$count = function ($sql, $params = array()) use ($smcFunc)
	{
		$r = $smcFunc['db_query']('', $sql, $params);
		$row = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		return (int) reset($row);
	};
	$context['bsapi_counts'] = array(
		'keys' => $count('SELECT COUNT(*) AS c FROM {db_prefix}bsapi_keys WHERE revoked = {int:no} AND (expires_at = {int:no} OR expires_at > {int:now})', array('no' => 0, 'now' => time())),
		'hooks' => $count('SELECT COUNT(*) AS c FROM {db_prefix}bsapi_hooks WHERE enabled = {int:yes}', array('yes' => 1)),
		'pending' => $count('SELECT COUNT(*) AS c FROM {db_prefix}bsapi_deliveries WHERE status IN ({array_string:s})', array('s' => array('pending', 'sending'))),
		'failed' => $count('SELECT COUNT(*) AS c FROM {db_prefix}bsapi_deliveries WHERE status = {string:f} AND created_at >= {int:since}', array('f' => 'failed', 'since' => $since)),
	);

	$r = $smcFunc['db_query']('', '
		SELECT l.method, l.route, COUNT(*) AS total
		FROM {db_prefix}bsapi_log AS l
		WHERE l.logged_at >= {int:since}
		GROUP BY l.method, l.route
		ORDER BY total DESC
		LIMIT 8',
		array('since' => $since)
	);
	$context['bsapi_top'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bsapi_top'][] = $row;
	$smcFunc['db_free_result']($r);
	BSAPI_admin_load_modules_info();
}

function BSAPI_admin_load_modules_info()
{
	global $context;
	$context['bsapi_modules'] = BSAPI_modules(true);
	$context['bsapi_federation'] = isset($context['bsapi_modules']['federation']);
	$context['bsapi_automation'] = function_exists('BSAR_emit');
}

function BSAPI_admin_load_keys()
{
	global $context, $smcFunc, $user_info, $modSettings;
	$r = $smcFunc['db_query']('', '
		SELECT k.*, m.real_name
		FROM {db_prefix}bsapi_keys AS k
			LEFT JOIN {db_prefix}members AS m ON (m.id_member = k.id_member)
		ORDER BY k.revoked, k.id_key DESC
		LIMIT 200',
		array()
	);
	$context['bsapi_keys'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$row['scope_list'] = json_decode((string) $row['scopes'], true) ?: array();
		$context['bsapi_keys'][] = $row;
	}
	$smcFunc['db_free_result']($r);
	$context['bsapi_scopes'] = BSAPI_all_scopes();
	$context['bsapi_owner_default'] = (int) $user_info['id'];
	$context['bsapi_member_keys_off'] = empty($modSettings['bsapi_member_keys']);
	$context['bsapi_key_edit'] = null;
	if (isset($_GET['edit']))
		foreach ($context['bsapi_keys'] as $k)
			if ((int) $k['id_key'] === (int) $_GET['edit'] && !(int) $k['revoked'])
				$context['bsapi_key_edit'] = $k;
}

function BSAPI_admin_load_log()
{
	global $context, $smcFunc;
	$filter_key = isset($_GET['key']) ? (int) $_GET['key'] : -1;
	$filter_status = isset($_GET['status']) && in_array($_GET['status'], array('ok', 'client', 'limited', 'server'), true) ? $_GET['status'] : '';
	$where = array('1=1');
	if ($filter_key >= 0)
		$where[] = 'l.id_key = {int:key}';
	if ($filter_status === 'ok')
		$where[] = 'l.status < 400';
	elseif ($filter_status === 'limited')
		$where[] = 'l.status = 429';
	elseif ($filter_status === 'client')
		$where[] = 'l.status >= 400 AND l.status < 500 AND l.status != 429';
	elseif ($filter_status === 'server')
		$where[] = 'l.status >= 500';
	$r = $smcFunc['db_query']('', '
		SELECT l.id_log, l.id_key, l.method, l.route, l.status, l.logged_at, l.ip, k.name AS key_name, k.kind
		FROM {db_prefix}bsapi_log AS l
			LEFT JOIN {db_prefix}bsapi_keys AS k ON (k.id_key = l.id_key)
		WHERE ' . implode(' AND ', $where) . '
		ORDER BY l.id_log DESC
		LIMIT 100',
		array('key' => $filter_key)
	);
	$context['bsapi_log'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bsapi_log'][] = $row;
	$smcFunc['db_free_result']($r);
	$context['bsapi_log_filter'] = array('key' => $filter_key, 'status' => $filter_status);
	$context['bsapi_log_keys'] = array();
	$r = $smcFunc['db_query']('', 'SELECT id_key, name FROM {db_prefix}bsapi_keys ORDER BY id_key DESC LIMIT 200', array());
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bsapi_log_keys'][(int) $row['id_key']] = $row['name'];
	$smcFunc['db_free_result']($r);
}

function BSAPI_admin_load_webhooks()
{
	global $context, $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsapi_hooks ORDER BY id_hook', array());
	$context['bsapi_hooks'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$row['event_list'] = json_decode((string) $row['events'], true) ?: array();
		$context['bsapi_hooks'][(int) $row['id_hook']] = $row;
	}
	$smcFunc['db_free_result']($r);
	$context['bsapi_events'] = BSAPI_all_events();
	$context['bsapi_mod_names'] = array();
	foreach (BSAPI_modules(true) as $id => $m)
		$context['bsapi_mod_names'][$id] = $m['name'];

	$edit = isset($_GET['edit']) ? (int) $_GET['edit'] : -1;
	$context['bsapi_edit'] = $edit === 0 ? array('id_hook' => 0, 'name' => '', 'url' => '', 'format' => 'json', 'event_list' => array('topic.created'), 'boards' => '', 'include_private' => 0, 'secret' => '')
		: (isset($context['bsapi_hooks'][$edit]) ? $context['bsapi_hooks'][$edit] : null);
	// Something was wrong with the form: keep what was typed.
	if (isset($context['bsapi_form']['save']))
	{
		$f = $context['bsapi_form'];
		$id = (int) (isset($f['hook']) ? $f['hook'] : 0);
		$text = function ($k) use ($f) { return isset($f[$k]) && is_string($f[$k]) ? $f[$k] : ''; };
		$context['bsapi_edit'] = array('id_hook' => $id, 'name' => $text('name'), 'url' => $text('url'), 'format' => $text('format'), 'event_list' => isset($f['events']) ? (array) $f['events'] : array(),
			'boards' => implode(',', array_map('intval', isset($f['boards']) ? (array) $f['boards'] : array())), 'include_private' => empty($f['include_private']) ? 0 : 1,
			'secret' => isset($context['bsapi_hooks'][$id]) ? $context['bsapi_hooks'][$id]['secret'] : '');
	}

	$r = $smcFunc['db_query']('', 'SELECT b.id_board, b.name FROM {db_prefix}boards AS b ORDER BY b.board_order', array());
	$context['bsapi_boards'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bsapi_boards'][(int) $row['id_board']] = $row['name'];
	$smcFunc['db_free_result']($r);

	$log = isset($_GET['log']) ? (int) $_GET['log'] : 0;
	$context['bsapi_log_hook'] = $log;
	$r = $smcFunc['db_query']('', '
		SELECT id_delivery, id_hook, event, status, attempts, response_code, response, created_at, sent_at, next_try, payload
		FROM {db_prefix}bsapi_deliveries' . ($log ? '
		WHERE id_hook = {int:hook}' : '') . '
		ORDER BY id_delivery DESC
		LIMIT 50',
		array('hook' => $log)
	);
	$context['bsapi_deliveries'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$context['bsapi_deliveries'][] = $row;
	$smcFunc['db_free_result']($r);
}

function BSAPI_admin_load_modules()
{
	global $context;
	BSAPI_admin_load_modules_info();
	$context['bsapi_core_routes'] = BSAPI_core_routes();
	$context['bsapi_eco_events'] = BSAPI_ecosystem_events();
}

function BSAPI_admin_load_settings()
{
}

/* ------------------------------------------------------------------------
 * Member profile: Apps & API keys (own profile only)
 * --------------------------------------------------------------------- */

function BSAPI_profile($memID)
{
	global $context, $txt, $smcFunc, $user_info, $modSettings, $scripturl;
	require_once(__DIR__ . '/BSApiServer.php');
	loadLanguage('BSApi');
	loadTemplate('BSApi');
	if ((int) $memID !== (int) $user_info['id'] || !BSAPI_member_can_have_keys())
		fatal_lang_error('no_access', false);
	$context['sub_template'] = 'bsapi_profile';
	$context['page_title'] = $txt['bsapi_profile_title'];
	$context['bsapi_error'] = '';
	$context['bsapi_base'] = BSAPI_base_url();
	$context['bsapi_url'] = $scripturl . '?action=profile;area=bsapi_keys';

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		try
		{
			if (isset($_POST['revoke']))
			{
				$smcFunc['db_query']('', 'UPDATE {db_prefix}bsapi_keys SET revoked = {int:yes} WHERE id_key = {int:id} AND id_member = {int:me} AND kind = {string:member}',
					array('yes' => 1, 'id' => (int) $_POST['revoke'], 'me' => (int) $user_info['id'], 'member' => 'member'));
				redirectexit('action=profile;area=bsapi_keys');
			}
			if (isset($_POST['create']))
			{
				$r = $smcFunc['db_query']('', 'SELECT COUNT(*) AS c FROM {db_prefix}bsapi_keys WHERE id_member = {int:me} AND kind = {string:member} AND revoked = {int:no} AND (expires_at = {int:no} OR expires_at > {int:now})',
					array('me' => (int) $user_info['id'], 'member' => 'member', 'no' => 0, 'now' => time()));
				$row = $smcFunc['db_fetch_assoc']($r);
				$smcFunc['db_free_result']($r);
				if ((int) $row['c'] >= max(1, (int) (isset($modSettings['bsapi_max_keys']) ? $modSettings['bsapi_max_keys'] : 5)))
					throw new Exception('bsapi_err_max');
				$days = (int) (isset($_POST['days']) ? $_POST['days'] : 90);
				$context['bsapi_new_token'] = BSAPI_create_key((int) $user_info['id'], isset($_POST['name']) ? $_POST['name'] : '', 'member',
					isset($_POST['scopes']) ? (array) $_POST['scopes'] : array(), in_array($days, array(30, 90, 365, 0), true) ? $days : 90, '', 0);
			}
		}
		catch (Exception $e)
		{
			$msg = $e->getMessage();
			$context['bsapi_error'] = isset($txt[$msg]) ? $txt[$msg] : $txt['bsapi_err_generic'];
			$context['bsapi_form'] = $_POST;
		}
	}

	$r = $smcFunc['db_query']('', '
		SELECT id_key, name, token_prefix, scopes, created_at, last_used, expires_at, revoked
		FROM {db_prefix}bsapi_keys
		WHERE id_member = {int:me} AND kind = {string:member}
		ORDER BY revoked, id_key DESC',
		array('me' => (int) $user_info['id'], 'member' => 'member')
	);
	$context['bsapi_keys'] = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$row['scope_list'] = json_decode((string) $row['scopes'], true) ?: array();
		$context['bsapi_keys'][] = $row;
	}
	$smcFunc['db_free_result']($r);
	$context['bsapi_scopes'] = array_filter(BSAPI_all_scopes(), function ($s) { return $s['member']; });
}
