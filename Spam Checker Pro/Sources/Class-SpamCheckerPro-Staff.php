<?php

/**
 * Spam Checker Pro: Moderation Centre > Spam Checker Pro.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

class SpamCheckerStaff
{
	public static function main()
	{
		global $context, $txt, $scripturl;

		isAllowedTo('scp_manage');
		SpamCheckerPro::core();
		loadTemplate('SpamCheckerPro');
		loadCSSFile('spamcheckerpro.css', array('minimize' => true, 'default_theme' => true, 'seed' => SpamCheckerPro::VERSION), 'smf_spamcheckerpro');

		$subs = array('queue', 'log', 'check', 'lists');
		$sa = isset($_REQUEST['sa']) && in_array($_REQUEST['sa'], $subs, true) ? $_REQUEST['sa'] : 'queue';
		$context['sub_action'] = $sa;
		$context['page_title'] = $txt['scp_title'] . ' - ' . $txt['scp_tab_' . $sa];
		$context['scp_url'] = $scripturl . '?action=moderate;area=spamchecker;sa=' . $sa;
		$context['robot_no_index'] = true;
		$tabs = array();
		foreach ($subs as $s)
			$tabs[$s] = array('description' => $txt['scp_desc_' . $s]);
		$context[$context['moderation_menu_name']]['tab_data'] = array('title' => $txt['scp_title'], 'description' => $txt['scp_desc_queue'], 'tabs' => $tabs);

		$context['scp_done'] = '';
		if (!empty($_SESSION['scp_done']))
			$context['scp_done'] = is_array($_SESSION['scp_done']) ? sprintf($txt['scp_done_many'], comma_format($_SESSION['scp_done'][1])) . ($_SESSION['scp_done'][2] ? ' ' . sprintf($txt['scp_done_left'], comma_format($_SESSION['scp_done'][2])) : '') : $txt['scp_done_' . $_SESSION['scp_done']];
		unset($_SESSION['scp_done']);

		self::$sa();
	}

	private static function posted($name)
	{
		checkSession();
		validateToken('scp-' . $name);
	}

	private static function rows(array $rows)
	{
		global $context, $scripturl;

		$boards = array();
		foreach ($rows as $id => $r)
		{
			$rows[$id]['choices'] = SpamCheckerCore::choices($r);
			$rows[$id]['late'] = $r['status'] === '' && in_array($r['action'], array('passed', 'flagged'), true) && in_array($r['kind'], array('signup', 'post'), true) && SpamCheckerCore::deletable($r);
			$href = '';
			if ($r['kind'] === 'post' && $r['id_topic'])
				$href = $scripturl . '?topic=' . $r['id_topic'] . '.msg' . $r['id_msg'] . '#msg' . $r['id_msg'];
			elseif ($r['kind'] === 'blog')
				$href = $scripturl . '?action=blogs;entry=' . $r['id_topic'];
			elseif ($r['kind'] === 'ad')
				$href = $scripturl . '?action=classifieds;sa=view;id=' . $r['id_msg'];
			$rows[$id]['href'] = $href;
		}

		return $rows;
	}

	private static function queue()
	{
		global $context;

		$jobs = array();
		if (isset($_POST['act']) && is_array($_POST['act']))
			$jobs[(int) key($_POST['act'])] = reset($_POST['act']);
		elseif (isset($_POST['many'], $_POST['pick']) && is_array($_POST['pick']))
			foreach (array_slice($_POST['pick'], 0, 50) as $id)
				$jobs[(int) $id] = $_POST['many'];
		if ($jobs || isset($_POST['many']))
		{
			self::posted('queue');
			if (function_exists('set_time_limit'))
				set_time_limit(300);
			$done = 0;
			foreach ($jobs as $id => $act)
			{
				$e = SpamCheckerCore::entry($id);
				// Somebody else may have been quicker, or an account went
				// together with an earlier one.
				if (!$e || $e['status'] !== 'open' || !in_array($act, SpamCheckerCore::choices($e), true))
					continue;
				if ($act === 'ok')
					SpamCheckerCore::approve($e);
				else
					SpamCheckerCore::spam($e, $act === 'account' || $e['kind'] === 'signup');
				$_SESSION['scp_done'] = $act;
				$done++;
			}
			if (isset($_POST['many']))
				$_SESSION['scp_done'] = array('many', $done, count($jobs) - $done);
			redirectexit('action=moderate;area=spamchecker;sa=queue');
		}

		$total = SpamCheckerCore::tidy();
		$start = isset($_REQUEST['start']) ? (int) $_REQUEST['start'] : 0;
		$context['page_index'] = constructPageIndex($context['scp_url'], $start, $total, 15);
		$context['scp_rows'] = $total ? self::rows(SpamCheckerCore::entries('l.status = {string:open}', array('open' => 'open'), $start, 15)) : array();
		createToken('scp-queue');
		$context['sub_template'] = 'scp_queue';
	}

	private static function log()
	{
		global $context, $smcFunc;

		$get = function ($k)
		{
			return isset($_REQUEST[$k]) && is_string($_REQUEST[$k]) ? $_REQUEST[$k] : '';
		};

		// Something slipped through: staff can still call it spam from here.
		if (isset($_POST['late']) && is_array($_POST['late']))
		{
			self::posted('log');
			$e = SpamCheckerCore::entry((int) key($_POST['late']));
			if ($e && $e['status'] === '' && in_array($e['kind'], array('signup', 'post'), true) && in_array($e['action'], array('passed', 'flagged'), true) && SpamCheckerCore::deletable($e))
			{
				SpamCheckerCore::spam($e, false);
				$_SESSION['scp_done'] = 'spam';
			}
			redirectexit('action=moderate;area=spamchecker;sa=log');
		}

		// Somebody was refused by mistake, and wants to try again.
		if (isset($_POST['allow']) && is_array($_POST['allow']))
		{
			self::posted('log');
			$e = SpamCheckerCore::entry((int) key($_POST['allow']));
			if ($e && $e['email'] !== '' && $e['action'] === 'blocked')
			{
				self::listAdd('email', $smcFunc['strtolower'](un_htmlspecialchars($e['email'])), 1);
				$_SESSION['scp_done'] = 'allow';
			}
			redirectexit('action=moderate;area=spamchecker;sa=log');
		}

		$where = '1=1';
		$params = array();
		$context['scp_filter'] = array('kind' => '', 'action' => '', 'q' => '');
		if (in_array($get('kind'), SpamCheckerCore::$kinds, true))
		{
			$context['scp_filter']['kind'] = $params['kind'] = $get('kind');
			$where .= ' AND l.kind = {string:kind}';
		}
		if (in_array($get('result'), array('passed', 'held', 'blocked', 'flagged'), true))
		{
			$context['scp_filter']['action'] = $params['action'] = $get('result');
			$where .= ' AND l.action = {string:action}';
		}
		$q = $smcFunc['substr'](trim(un_htmlspecialchars($get('q'))), 0, 80);
		if ($q !== '')
		{
			$context['scp_filter']['q'] = $smcFunc['htmlspecialchars']($q, ENT_QUOTES);
			if (filter_var($q, FILTER_VALIDATE_IP))
			{
				$where .= ' AND l.ip = {inet:ip}';
				$params['ip'] = $q;
			}
			else
			{
				$low = $smcFunc['db_case_sensitive'] ? array('LOWER(l.name)', 'LOWER(l.email)') : array('l.name', 'l.email');
				$where .= ' AND (' . $low[0] . ' LIKE {string:q} OR ' . $low[1] . ' LIKE {string:q})';
				$params['q'] = '%' . addcslashes($smcFunc['strtolower']($context['scp_filter']['q']), '%_\\') . '%';
			}
		}

		$total = SpamCheckerCore::count($where, $params);
		$start = isset($_REQUEST['start']) ? (int) $_REQUEST['start'] : 0;
		$url = $context['scp_url'] . ($context['scp_filter']['kind'] ? ';kind=' . $context['scp_filter']['kind'] : '') . ($context['scp_filter']['action'] ? ';result=' . $context['scp_filter']['action'] : '') . ($q !== '' ? ';q=' . urlencode($q) : '');
		$context['page_index'] = constructPageIndex($url, $start, $total, 25);
		$context['scp_rows'] = $total ? self::rows(SpamCheckerCore::entries($where, $params, $start, 25)) : array();
		createToken('scp-log');
		$context['sub_template'] = 'scp_log';
	}

	/**
	 * Look somebody up by hand. Opening the page asks nobody anything: that
	 * takes the button.
	 */
	private static function check()
	{
		global $context, $smcFunc;

		$v = array('name' => '', 'email' => '', 'ip' => '', 'text' => '');
		$member = 0;
		if (!empty($_REQUEST['u']))
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_member, real_name, email_address, member_ip
				FROM {db_prefix}members
				WHERE id_member = {int:member}',
				array('member' => (int) $_REQUEST['u'])
			);
			if ($row = $smcFunc['db_fetch_assoc']($request))
			{
				$member = (int) $row['id_member'];
				$v = array('name' => $row['real_name'], 'email' => $row['email_address'], 'ip' => (string) inet_dtop($row['member_ip']), 'text' => '');
			}
			$smcFunc['db_free_result']($request);
		}

		$context['scp_result'] = null;
		if (isset($_POST['go']))
		{
			self::posted('check');
			foreach ($v as $k => $dummy)
				$v[$k] = isset($_POST[$k]) && is_string($_POST[$k]) ? $smcFunc['htmlspecialchars']($smcFunc['substr'](trim(un_htmlspecialchars($_POST[$k])), 0, $k === 'text' ? 20000 : 255), ENT_QUOTES) : '';
			if (array_filter($v))
			{
				$r = SpamCheckerCore::check(array('kind' => 'manual', 'member' => $member) + $v);
				SpamCheckerCore::log($r);
				$context['scp_result'] = $r;
			}
		}
		$context['scp_values'] = $v;
		$context['scp_member'] = $member;
		createToken('scp-check');
		$context['sub_template'] = 'scp_check';
	}

	private static function listAdd($type, $value, $allowed)
	{
		global $smcFunc, $user_info;

		$smcFunc['db_insert']('replace',
			'{db_prefix}scp_list',
			array('item' => 'string-191', 'allowed' => 'int', 'id_staff' => 'int', 'added' => 'int'),
			array($type . ':' . $value, $allowed, (int) $user_info['id'], time()),
			array('item')
		);
	}

	private static function lists()
	{
		global $context, $smcFunc, $txt;

		$context['scp_error'] = '';
		$context['scp_typed'] = '';
		if (isset($_POST['add']))
		{
			self::posted('lists');
			$type = isset($_POST['type']) && in_array($_POST['type'], array('ip', 'email', 'domain', 'name'), true) ? $_POST['type'] : '';
			$value = isset($_POST['value']) && is_string($_POST['value']) ? $smcFunc['strtolower'](trim(un_htmlspecialchars($_POST['value']))) : '';
			if ($type === 'domain')
				$value = ltrim($value, '@');
			$ok = $value !== '' && strlen($value) <= 180 && (
				($type === 'ip' && (filter_var($value, FILTER_VALIDATE_IP) || preg_match('~^(?:\d{1,3}\.){3}\*$~D', $value)))
				|| ($type === 'email' && filter_var($value, FILTER_VALIDATE_EMAIL))
				|| ($type === 'domain' && preg_match('~^[a-z0-9.-]+\.[a-z0-9-]{2,}$~D', $value))
				|| $type === 'name');
			if ($ok)
			{
				if ($type === 'ip' && strpos($value, ':') !== false)
					$value = inet_ntop(inet_pton($value));
				self::listAdd($type, $value, empty($_POST['allowed']) ? 0 : 1);
				redirectexit('action=moderate;area=spamchecker;sa=lists');
			}
			$context['scp_error'] = $txt['scp_list_error'];
			$context['scp_typed'] = $smcFunc['htmlspecialchars']($value, ENT_QUOTES);
		}
		elseif (isset($_POST['remove']) && is_array($_POST['remove']))
		{
			self::posted('lists');
			$smcFunc['db_query']('', '
				DELETE FROM {db_prefix}scp_list
				WHERE id_item = {int:id}',
				array('id' => (int) key($_POST['remove']))
			);
			redirectexit('action=moderate;area=spamchecker;sa=lists');
		}

		$context['scp_items'] = array();
		$request = $smcFunc['db_query']('', '
			SELECT i.id_item, i.item, i.allowed, i.added, mem.real_name
			FROM {db_prefix}scp_list AS i
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = i.id_staff)
			ORDER BY i.allowed DESC, i.item
			LIMIT 1000',
			array()
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			list ($row['type'], $value) = explode(':', $row['item'], 2);
			$row['value'] = $smcFunc['htmlspecialchars']($value, ENT_QUOTES);
			$context['scp_items'][(int) $row['id_item']] = $row;
		}
		$smcFunc['db_free_result']($request);
		createToken('scp-lists');
		$context['sub_template'] = 'scp_lists';
	}
}
