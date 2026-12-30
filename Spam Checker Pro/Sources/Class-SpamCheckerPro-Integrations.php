<?php

/**
 * Spam Checker Pro: links to other BoredSkull mods. All optional.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

class SpamCheckerIntegrations
{
	/**
	 * held, blocked or confirmed. Email and IP addresses never leave through
	 * here.
	 */
	public static function tell($event, array $r)
	{
		$log = isset($r['log']) ? (int) $r['log'] : 0;
		if (function_exists('BSAPI_event'))
		{
			$data = array(
				'kind' => $r['kind'], 'score' => (int) $r['score'], 'name' => un_htmlspecialchars((string) $r['name']),
				'url' => $GLOBALS['scripturl'] . '?action=moderate;area=spamchecker;sa=' . ($event === 'held' ? 'queue' : 'log'),
			);
			if (!empty($r['board']))
				$data['board'] = (int) $r['board'];
			BSAPI_event('spam.' . $event, $data);
		}
		// Rules need a member, so there's nothing to do for guests and refused
		// sign-ups.
		if (function_exists('BSAR_emit') && !empty($r['member']) && $event !== 'blocked')
			BSAR_emit('scp_' . $event, 'log:' . $log, array_filter(array(
				'member' => (int) $r['member'], 'topic' => (int) $r['topic'], 'board' => (int) $r['board'], 'value' => (int) $r['score'],
				'message' => $r['kind'] === 'post' ? (int) $r['msg'] : 0,
			)));
	}

	/* ---------- Automation Rules ---------- */

	public static function automationTriggers(&$triggers)
	{
		global $txt;

		$triggers['scp_held'] = $txt['scp_rule_held'];
		$triggers['scp_confirmed'] = $txt['scp_rule_confirmed'];
	}

	/* ---------- API & Webhooks ---------- */

	public static function apiModules(&$modules)
	{
		global $txt;

		$modules['spam'] = array(
			'name' => 'Spam Checker Pro',
			'version' => SpamCheckerPro::VERSION,
			'scopes' => array('spam:check' => array('label' => $txt['scp_api_scope'], 'member' => false)),
			'routes' => array(array('POST', 'v1/spam/check', 'SpamCheckerIntegrations::apiCheck', 'spam:check')),
			'events' => array('spam.held' => $txt['scp_api_held'], 'spam.blocked' => $txt['scp_api_blocked'], 'spam.confirmed' => $txt['scp_api_confirmed']),
		);
	}

	/** {"ip": "", "email": "", "name": "", "text": ""} */
	public static function apiCheck($p, $b, $ctx)
	{
		if (!allowedTo('scp_manage'))
			throw new BSAPI_Error(403, 'forbidden', 'The owner of this key can\'t manage spam');

		$who = array('kind' => 'api');
		foreach (array('ip' => 45, 'email' => 255, 'name' => 80, 'text' => 20000) as $k => $max)
			$who[$k] = isset($b[$k]) && is_string($b[$k]) ? $GLOBALS['smcFunc']['htmlspecialchars'](mb_substr($b[$k], 0, $max, 'UTF-8'), ENT_QUOTES) : '';
		if (!array_filter(array_slice($who, 1)))
			throw new BSAPI_Error(422, 'invalid', 'Send at least one of ip, email, name and text');

		$r = SpamCheckerCore::check($who);
		$services = array();
		foreach ($r['found'] as $id => $f)
			$services[$id] = isset($f['error']) ? array('error' => $f['error']) : array('risk' => $f['risk'], 'reasons' => array_map(function ($w)
			{
				return un_htmlspecialchars(SpamCheckerCore::why($w));
			}, $f['why']));

		return array(200, array('score' => $r['score'], 'spam' => $r['action'] === 'flagged', 'services' => $services));
	}

	/* ---------- Community Insights ---------- */

	public static function insights(&$providers, $dates)
	{
		global $smcFunc, $txt;

		if (!isset($dates['start'], $dates['end']))
			return;
		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*),
				SUM(CASE WHEN action = {string:held} THEN 1 ELSE 0 END),
				SUM(CASE WHEN action = {string:blocked} THEN 1 ELSE 0 END),
				SUM(CASE WHEN status = {string:spam} THEN 1 ELSE 0 END)
			FROM {db_prefix}scp_log
			WHERE log_time BETWEEN {int:start} AND {int:end}
				AND kind NOT IN ({array_string:tools})',
			array('held' => 'held', 'blocked' => 'blocked', 'spam' => 'spam', 'start' => (int) $dates['start'], 'end' => (int) $dates['end'], 'tools' => array('manual', 'scan', 'api'))
		);
		$row = array_map('intval', $smcFunc['db_fetch_row']($request));
		$smcFunc['db_free_result']($request);

		$providers[] = array('id' => 'spamchecker', 'title' => $txt['scp_title'], 'permission' => 'scp_manage', 'items' => array(
			$txt['scp_n_checked'] => $row[0], $txt['scp_n_held'] => $row[1], $txt['scp_n_blocked'] => $row[2], $txt['scp_n_spam'] => $row[3],
		));
	}

	/* ---------- Skull Portal ---------- */

	public static function portalBlocks(&$types)
	{
		global $txt;

		$types['spamchecker'] = array(
			'label' => $txt['scp_portal'],
			'render' => array(__CLASS__, 'portalRender'),
			'active' => array('SpamCheckerPro', 'on'),
			'visible' => array(__CLASS__, 'portalVisible'),
		);
	}

	public static function portalVisible()
	{
		return allowedTo('scp_manage');
	}

	public static function portalRender($block)
	{
		global $txt, $scripturl;

		$n = (int) SpamCheckerCore::setting('open', 0);

		return '<p><a href="' . $scripturl . '?action=moderate;area=spamchecker">' . sprintf($n === 1 ? $txt['scp_waiting_one'] : $txt['scp_waiting'], comma_format($n)) . '</a></p>';
	}

	/* ---------- Blogs Pro and Skull Classifieds ----------
	 * Both have approval of their own. A doubtful comment or listing is put
	 * back in it. */

	private static function screen($kind, $id, $parent, $subject, $text)
	{
		global $user_info;

		if (!SpamCheckerPro::on('posts') || SpamCheckerCore::exempt())
			return false;

		try
		{
			$r = SpamCheckerCore::check(array(
				'kind' => $kind, 'member' => (int) $user_info['id'], 'name' => $user_info['name'], 'email' => $user_info['email'], 'ip' => $user_info['ip'],
				'subject' => $subject, 'text' => $text, 'msg' => $id, 'topic' => $parent,
			));
		}
		catch (Throwable $e)
		{
			log_error('Spam Checker Pro: ' . $e->getMessage(), 'general');
			return false;
		}
		// It's saved already, so the most that can happen is that it waits.
		if ($r['action'] === 'blocked')
			$r['action'] = 'held';
		$r['log'] = SpamCheckerCore::log($r);
		if ($r['action'] !== 'held')
			return false;

		SpamCheckerCore::countOpen();
		SpamCheckerCore::tell('held', array('topic' => 0) + $r);

		return true;
	}

	private static function row($sql, array $params)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', $sql, $params + array('db_error_skip' => true));
		$row = $request ? $smcFunc['db_fetch_assoc']($request) : false;
		if ($request)
			$smcFunc['db_free_result']($request);

		return $row;
	}

	public static function blogComment($id, $entry, $new)
	{
		$c = self::row('
			SELECT c.body, c.approved, c.id_member, e.subject
			FROM {db_prefix}bsblogs_comments AS c
				INNER JOIN {db_prefix}bsblogs_entries AS e ON (e.id_entry = c.id_entry)
			WHERE c.id_comment = {int:id}', array('id' => $id));
		if ($c && $c['approved'] && (int) $c['id_member'] === (int) $GLOBALS['user_info']['id'] && self::screen('blog', $id, $entry, $c['subject'], $c['body']))
			self::blogSet($id, 0);
	}

	private static function blogSet($id, $approved)
	{
		global $smcFunc, $sourcedir;

		$c = self::row('
			SELECT c.id_entry, e.id_blog
			FROM {db_prefix}bsblogs_comments AS c
				INNER JOIN {db_prefix}bsblogs_entries AS e ON (e.id_entry = c.id_entry)
			WHERE c.id_comment = {int:id}', array('id' => $id));
		if (!$c)
			return;
		if ($approved === null)
			$smcFunc['db_query']('', '
				DELETE
				FROM {db_prefix}bsblogs_comments
				WHERE id_comment = {int:id}', array('id' => $id));
		else
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsblogs_comments
				SET approved = {int:approved}
				WHERE id_comment = {int:id}', array('id' => $id, 'approved' => $approved));

		if (!function_exists('BSBlogs_RecountEntry') && file_exists($sourcedir . '/BSBlogs-Core.php'))
			require_once($sourcedir . '/BSBlogs-Core.php');
		if (function_exists('BSBlogs_RecountEntry') && function_exists('BSBlogs_RecountBlog'))
		{
			BSBlogs_RecountEntry((int) $c['id_entry']);
			BSBlogs_RecountBlog((int) $c['id_blog']);
		}
	}

	public static function classified($id, $status)
	{
		if ($status !== 'open')
			return;
		$l = self::row('
			SELECT owner, title, description
			FROM {db_prefix}skc_listings
			WHERE id = {int:id}', array('id' => $id));
		if ($l && (int) $l['owner'] === (int) $GLOBALS['user_info']['id'] && self::screen('ad', $id, 0, $l['title'], $l['description']))
			self::adSet($id, 'pending', 'open');
	}

	private static function adSet($id, $to, $from)
	{
		global $smcFunc;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}skc_listings
			SET status = {string:to}, revision = revision + 1
			WHERE id = {int:id}
				AND status = {string:from}',
			array('id' => $id, 'to' => $to, 'from' => $from)
		);
	}

	/** Staff said it's fine. */
	public static function release(array $e)
	{
		if ($e['kind'] === 'blog')
			self::blogSet($e['id_msg'], 1);
		else
			self::adSet($e['id_msg'], 'open', 'pending');
	}

	/**
	 * Staff said it's spam. A listing is hidden rather than deleted, because
	 * bids and photos may hang on it.
	 */
	public static function refuse(array $e)
	{
		if ($e['kind'] === 'blog')
			self::blogSet($e['id_msg'], null);
		else
			self::adSet($e['id_msg'], 'hidden', 'pending');
	}
}
