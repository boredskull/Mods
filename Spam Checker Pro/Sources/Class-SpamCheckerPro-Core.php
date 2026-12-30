<?php

/**
 * Spam Checker Pro: the score, the log, and what staff decide.
 *
 * Other mods can use it after SpamCheckerPro::core():
 * $result = SpamCheckerCore::check(array('kind' => 'mymod', 'ip' => ...,
 * 'email' => ..., 'name' => ..., 'text' => ...));
 * $result['score'] is 0 to 100, and $result['action'] is passed, held or
 * blocked.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

class SpamCheckerCore
{
	/** Services in the order they are shown. */
	public static $services = array('own', 'sfs', 'cleantalk', 'akismet', 'abuseipdb', 'honeypot', 'ai');

	/** Kinds of things with an entry in the log. */
	public static $kinds = array('signup', 'post', 'pm', 'profile', 'blog', 'ad', 'manual', 'scan', 'api');

	public static function setting($key, $default = 0)
	{
		global $modSettings;

		return isset($modSettings['scp_' . $key]) ? $modSettings['scp_' . $key] : $default;
	}

	/**
	 * Is another BoredSkull mod installed? Its hooks are gone the moment it's
	 * uninstalled, even if a file stays behind.
	 */
	public static function installed($mod)
	{
		global $modSettings, $sourcedir;

		$file = array('ai' => 'AIAssistant', 'blog' => 'BSBlogs', 'ad' => 'SkullClassifieds', 'api' => 'BSApi')[$mod];

		return !empty($modSettings['integrate_admin_areas']) && strpos($modSettings['integrate_admin_areas'], $file) !== false && file_exists($sourcedir . '/' . $file . '.php');
	}

	/** Kinds that can turn up on this forum, for the filter. */
	public static function kindsHere()
	{
		return array_values(array_filter(self::$kinds, function ($k)
		{
			return !in_array($k, array('blog', 'ad', 'api'), true) || SpamCheckerCore::installed($k);
		}));
	}

	/** One service's settings: on, weight, key. */
	public static function service($id)
	{
		static $all = null, $raw = null;

		$now = (string) self::setting('services', '{}');
		if ($raw !== $now)
		{
			$raw = $now;
			$all = json_decode($now, true);
			$all = is_array($all) ? $all : array();
		}
		$s = isset($all[$id]) && is_array($all[$id]) ? $all[$id] : array();

		return array(
			'on' => $id === 'own' ? !isset($s['on']) || !empty($s['on']) : !empty($s['on']),
			'weight' => isset($s['weight']) ? max(0, min(100, (int) $s['weight'])) : 100,
			'key' => isset($s['key']) ? (string) $s['key'] : '',
		);
	}

	/* --------------------------------------------------------------------
	 * Checking
	 * ------------------------------------------------------------------ */

	/** Members who aren't checked when they post. */
	public static function exempt()
	{
		global $user_info, $modSettings, $smcFunc, $sourcedir;

		if ($user_info['is_admin'] || allowedTo(array('scp_exempt', 'scp_manage', 'moderate_forum', 'approve_posts')))
			return true;
		if ($user_info['is_guest'])
			return false;
		if ((int) $user_info['posts'] >= max(1, (int) self::setting('first_posts', 5)))
			return true;

		// Trust Levels
		$level = (int) self::setting('trust_level', 0);
		if ($level > 0 && !empty($modSettings['tl_enabled']) && file_exists($sourcedir . '/TrustLevels.php'))
		{
			$request = $smcFunc['db_query']('', '
				SELECT level
				FROM {db_prefix}trust_members
				WHERE id_member = {int:member}',
				array('member' => (int) $user_info['id'], 'db_error_skip' => true)
			);
			$row = $request ? $smcFunc['db_fetch_row']($request) : null;
			if ($request)
				$smcFunc['db_free_result']($request);
			return $row && (int) $row[0] >= $level;
		}

		return false;
	}

	/**
	 * Ask everything that's switched on, and add it up.
	 *
	 * @param array $who kind, name, email, ip, member, subject, text,
	 * new_topic, board, anonymous. All optional but kind.
	 * @param array|null $only Only these services.
	 */
	public static function check(array $who, $only = null)
	{
		global $sourcedir;

		require_once($sourcedir . '/Class-SpamCheckerPro-Services.php');

		$who += array('kind' => 'api', 'name' => '', 'email' => '', 'ip' => '', 'member' => 0, 'subject' => '', 'text' => '', 'new_topic' => false, 'board' => 0, 'topic' => 0, 'msg' => 0, 'anonymous' => false, 'trap' => false, 'edit' => false);
		$who['name'] = un_htmlspecialchars($who['name']);
		$who['email'] = trim(un_htmlspecialchars($who['email']));
		// IPv6 can be written in several ways. The lists use the short one.
		$who['ip'] = filter_var($who['ip'], FILTER_VALIDATE_IP) ? inet_ntop(inet_pton($who['ip'])) : '';
		$who['subject'] = un_htmlspecialchars($who['subject']);
		$who['raw'] = $who['text'];
		$who['text'] = SpamCheckerServices::plain($who['text']);
		$who['hash'] = self::textHash($who['text']);

		// Staff looked at this member before and said it's fine. The same
		// address or email shouldn't hold every post again.
		$who['cleared'] = $who['member'] && in_array($who['kind'], array('post', 'pm', 'profile', 'blog', 'ad'), true)
			&& self::count('l.id_member = {int:member} AND l.status = {string:approved}', array('member' => (int) $who['member'], 'approved' => 'approved')) > 0;

		$listed = self::listed($who);
		if ($listed !== null)
			$found = array('list' => array('risk' => $listed[0] ? 0 : 100, 'why' => array(array($listed[0] ? 'list_allow' : 'list_block', $listed[1]))));
		else
			$found = SpamCheckerServices::ask($who, $only);

		$who['found'] = $found;
		$who['score'] = $listed !== null && $listed[0] ? 0 : self::combine($found);
		$who['action'] = self::decide($who['kind'], $who['score']);

		return $who;
	}

	/**
	 * Several small signs add up, and one certain answer is enough.
	 * Each service only counts for its weight: 80% risk at weight 50 counts as
	 * 40%.
	 */
	public static function combine(array $found)
	{
		$clean = 1.0;
		foreach ($found as $id => $f)
			if (isset($f['risk']))
				$clean *= 1 - max(0, min(100, $f['risk'])) / 100 * ($id === 'list' ? 1 : self::service($id)['weight'] / 100);

		return (int) round(100 * (1 - $clean));
	}

	private static function decide($kind, $score)
	{
		$type = $kind === 'signup' ? 'signup' : 'post';
		if (in_array($kind, array('manual', 'scan', 'api'), true))
			return $score >= ((int) self::setting('signup_hold', 50) ?: 50) ? 'flagged' : 'passed';

		$block = (int) self::setting($type . '_block', 0);
		$hold = (int) self::setting($type . '_hold', 50);
		// These can't wait for approval: from the score where a post would,
		// they're refused.
		if (in_array($kind, array('pm', 'profile'), true))
		{
			$limits = array_filter(array($hold, $block));
			return $limits && $score >= min($limits) ? 'blocked' : 'passed';
		}
		if ($block > 0 && $score >= $block)
			return 'blocked';

		return $hold > 0 && $score >= $hold ? 'held' : 'passed';
	}

	/**
	 * Staff's own list: null, or array(allowed, what matched). "Always allow"
	 * wins.
	 */
	private static function listed(array $who)
	{
		global $smcFunc;

		$values = array();
		if ($who['ip'] !== '')
		{
			$values[] = 'ip:' . $who['ip'];
			// 203.0.113.* covers the whole block.
			if (strpos($who['ip'], '.') !== false && strpos($who['ip'], ':') === false)
				$values[] = 'ip:' . substr($who['ip'], 0, strrpos($who['ip'], '.')) . '.*';
		}
		$email = $smcFunc['strtolower']($who['email']);
		if ($email !== '')
		{
			$values[] = 'email:' . $email;
			if (strpos($email, '@') !== false)
				foreach (self::parents(substr($email, strrpos($email, '@') + 1)) as $domain)
					$values[] = 'domain:' . $domain;
		}
		if ($who['name'] !== '')
			$values[] = 'name:' . $smcFunc['strtolower']($who['name']);
		if (!$values)
			return null;

		$found = null;
		$request = $smcFunc['db_query']('', '
			SELECT item, allowed
			FROM {db_prefix}scp_list
			WHERE item IN ({array_string:items})
			ORDER BY allowed DESC
			LIMIT 1',
			array('items' => $values)
		);
		if ($row = $smcFunc['db_fetch_row']($request))
			$found = array((bool) $row[1], substr($row[0], strpos($row[0], ':') + 1));
		$smcFunc['db_free_result']($request);

		return $found;
	}

	/**
	 * mail.example.co.uk, example.co.uk, co.uk: whoever blocks a domain means
	 * everything below it too.
	 */
	public static function parents($domain)
	{
		$parts = array_slice(explode('.', $domain), -6);
		$all = array();
		for (; count($parts) > 1; array_shift($parts))
			$all[] = implode('.', $parts);

		return $all;
	}

	/**
	 * Did an edit bring in a link, an unwanted word or mostly new text? Fixing
	 * a typo shouldn't ask anybody anything.
	 */
	public static function changed($old, $new)
	{
		global $sourcedir;

		require_once($sourcedir . '/Class-SpamCheckerPro-Services.php');
		$old = SpamCheckerServices::plain($old);
		$new = SpamCheckerServices::plain($new);
		if ($old === $new)
			return false;
		if (array_diff(SpamCheckerServices::hosts($new), SpamCheckerServices::hosts($old)) || array_diff(SpamCheckerServices::unwanted($new), SpamCheckerServices::unwanted($old)))
			return true;

		$words = function ($t)
		{
			return array_unique(preg_split('~[^\p{L}\p{N}]+~u', $GLOBALS['smcFunc']['strtolower']($t), -1, PREG_SPLIT_NO_EMPTY) ?: array());
		};
		$now = $words($new);
		$extra = count(array_diff($now, $words($old)));

		return $extra >= 5 && $extra > count($now) * 0.4;
	}

	/**
	 * The same text with other spaces, capitals or formatting is still the
	 * same text.
	 */
	public static function textHash($text)
	{
		global $smcFunc;

		$text = preg_replace('~[^\p{L}\p{N}]+~u', '', $smcFunc['strtolower']($text));

		return $text !== null && $smcFunc['strlen']($text) >= 20 ? sha1($text) : '';
	}

	/* --------------------------------------------------------------------
	 * The log
	 * ------------------------------------------------------------------ */

	private static function clean($text, $max)
	{
		global $smcFunc;

		$text = $smcFunc['htmlspecialchars'](preg_replace('~[\p{C}\s]+~u', ' ', (string) $text) ?: '', ENT_QUOTES);
		if (empty($smcFunc['db_mb4']))
			$text = preg_replace_callback('~[\x{10000}-\x{10FFFF}]~u', function ($m)
			{
				return '&#' . mb_ord($m[0], 'UTF-8') . ';';
			}, $text);

		return $smcFunc['strlen']($text) > $max ? preg_replace('~&[^;\s]{0,9}$~', '', $smcFunc['substr']($text, 0, $max)) : $text;
	}

	public static function log(array $r)
	{
		global $smcFunc;

		return (int) $smcFunc['db_insert']('insert',
			'{db_prefix}scp_log',
			array(
				'kind' => 'string-10', 'id_member' => 'int', 'id_board' => 'int', 'id_topic' => 'int', 'id_msg' => 'int', 'name' => 'string-255', 'email' => 'string-255', 'ip' => 'inet',
				'title' => 'string-255', 'excerpt' => 'string', 'text_hash' => 'string-40', 'score' => 'int', 'action' => 'string-10', 'found' => 'string', 'log_time' => 'int', 'status' => 'string-10',
			),
			array(
				$r['kind'], (int) $r['member'], (int) $r['board'], (int) $r['topic'], (int) $r['msg'], self::clean($r['name'], 255), self::clean($r['email'], 255), $r['ip'],
				self::clean($r['subject'], 255), self::clean($smcFunc['substr']($r['text'], 0, 600), 900), $r['hash'], $r['score'], $r['action'], $smcFunc['json_encode']($r['found']), time(),
				$r['action'] === 'held' || ($r['action'] === 'flagged' && $r['kind'] === 'post') ? 'open' : '',
			),
			array('id_log'),
			1
		);
	}

	public static function update($id, array $values)
	{
		global $smcFunc;

		$types = array('id_member' => 'int', 'id_topic' => 'int', 'id_msg' => 'int', 'status' => 'string', 'id_staff' => 'int', 'staff_time' => 'int');
		$set = array();
		foreach ($values as $k => $v)
			$set[] = $k . ' = {' . $types[$k] . ':' . $k . '}';
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}scp_log
			SET ' . implode(', ', $set) . '
			WHERE id_log = {int:id_log}',
			$values + array('id_log' => (int) $id)
		);
	}

	/** A post that waits was edited: keep the entry the same as the post. */
	public static function refresh($msg, $subject, $text)
	{
		global $smcFunc;

		$set = array();
		$values = array('msg' => $msg, 'post' => 'post', 'open' => 'open');
		if ($subject !== null)
		{
			$set[] = 'title = {string:title}';
			$values['title'] = self::clean(un_htmlspecialchars($subject), 255);
		}
		if ($text !== null)
		{
			require_once($GLOBALS['sourcedir'] . '/Class-SpamCheckerPro-Services.php');
			$text = SpamCheckerServices::plain($text);
			$set[] = 'excerpt = {string:excerpt}, text_hash = {string:hash}';
			$values += array('excerpt' => self::clean($smcFunc['substr']($text, 0, 600), 900), 'hash' => self::textHash($text));
		}
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}scp_log
			SET ' . implode(', ', $set) . '
			WHERE id_msg = {int:msg}
				AND kind = {string:post}
				AND status = {string:open}',
			$values
		);
	}

	public static function entry($id)
	{
		$rows = self::entries('l.id_log = {int:id}', array('id' => (int) $id), 0, 1);

		return $rows ? reset($rows) : false;
	}

	public static function entries($where, array $params, $start, $limit)
	{
		global $smcFunc;

		$rows = array();
		$request = $smcFunc['db_query']('', '
			SELECT l.*, COALESCE(mem.real_name, l.name) AS real_name, mem.is_activated, mem.posts, s.real_name AS staff_name
			FROM {db_prefix}scp_log AS l
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = l.id_member)
				LEFT JOIN {db_prefix}members AS s ON (s.id_member = l.id_staff)
			WHERE ' . $where . '
			ORDER BY l.id_log DESC
			LIMIT {int:start}, {int:limit}',
			$params + array('start' => (int) $start, 'limit' => (int) $limit)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$row['ip'] = empty($row['ip']) ? '' : (string) inet_dtop($row['ip']);
			$row['found'] = json_decode($row['found'], true) ?: array();
			foreach (array('id_log', 'id_member', 'id_board', 'id_topic', 'id_msg', 'score', 'log_time', 'id_staff', 'staff_time') as $k)
				$row[$k] = (int) $row[$k];
			$rows[$row['id_log']] = $row;
		}
		$smcFunc['db_free_result']($request);

		return $rows;
	}

	public static function count($where, array $params)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}scp_log AS l
			WHERE ' . $where,
			$params
		);
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return (int) $n;
	}

	/** The number in the menu is a setting, so no page needs a query for it. */
	public static function countOpen()
	{
		$n = self::count('l.status = {string:open}', array('open' => 'open'));
		if ($n !== (int) self::setting('open', 0))
			updateSettings(array('scp_open' => $n));

		return $n;
	}

	/** Things that were dealt with somewhere else. */
	public static function settle($kind, array $ids, $status)
	{
		global $smcFunc, $user_info;

		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!$ids)
			return;
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}scp_log
			SET status = {string:status}, id_staff = {int:staff}, staff_time = {int:now}
			WHERE kind = {string:kind}
				AND status = {string:open}
				AND ' . ($kind === 'signup' ? 'id_member' : 'id_msg') . ' IN ({array_int:ids})',
			array('status' => $status, 'staff' => (int) $user_info['id'], 'now' => time(), 'kind' => $kind, 'open' => 'open', 'ids' => $ids)
		);
		self::countOpen();
	}

	/**
	 * Open items whose post or account is gone, or that were dealt with in
	 * another mod.
	 */
	public static function tidy()
	{
		global $smcFunc;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}scp_log
			SET status = {string:gone}
			WHERE status = {string:open}
				AND (
					(kind = {string:post}
						AND NOT EXISTS (
							SELECT m.id_msg
							FROM {db_prefix}messages AS m
							WHERE m.id_msg = {db_prefix}scp_log.id_msg
						))
					OR (kind IN ({array_string:accounts})
						AND NOT EXISTS (
							SELECT mem.id_member
							FROM {db_prefix}members AS mem
							WHERE mem.id_member = {db_prefix}scp_log.id_member
						))
				)',
			array('gone' => 'gone', 'open' => 'open', 'post' => 'post', 'accounts' => array('signup', 'scan'))
		);

		foreach (array('blog' => array('bsblogs_comments', 'id_comment', 'approved', '0', '1'), 'ad' => array('skc_listings', 'id', 'status', 'pending', 'open')) as $kind => $t)
		{
			$open = array();
			foreach (self::entries('l.status = {string:open} AND l.kind = {string:kind}', array('open' => 'open', 'kind' => $kind), 0, 200) as $e)
				$open[$e['id_msg']] = 'gone';
			if (!$open)
				continue;
			$request = $smcFunc['db_query']('', '
				SELECT ' . $t[1] . ', ' . $t[2] . '
				FROM {db_prefix}' . $t[0] . '
				WHERE ' . $t[1] . ' IN ({array_int:ids})',
				array('ids' => array_keys($open), 'db_error_skip' => true)
			);
			// That mod's table is gone.
			if (!$request)
				continue;
			while ($row = $smcFunc['db_fetch_row']($request))
				$open[(int) $row[0]] = (string) $row[1] === $t[3] ? '' : ((string) $row[1] === $t[4] ? 'approved' : 'gone');
			$smcFunc['db_free_result']($request);
			foreach (array('gone', 'approved') as $status)
				if ($ids = array_keys($open, $status, true))
					self::settle($kind, $ids, $status);
		}

		return self::countOpen();
	}

	/**
	 * A deleted member's entries keep only what helps to spot them again, and
	 * only if they were spam.
	 */
	public static function forgetMembers(array $ids)
	{
		global $smcFunc;

		$ids = array_values(array_filter(array_map('intval', $ids)));
		if (!$ids)
			return;
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}scp_log
			WHERE id_member IN ({array_int:ids})
				AND status != {string:spam}',
			array('ids' => $ids, 'spam' => 'spam')
		);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}scp_log
			SET id_member = 0
			WHERE id_member IN ({array_int:ids})',
			array('ids' => $ids)
		);
		self::countOpen();
	}

	public static function prune()
	{
		global $smcFunc;

		$days = max(1, (int) self::setting('days', 30));
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}scp_log
			WHERE status != {string:open}
				AND log_time < {int:old}
				AND (status != {string:spam} OR log_time < {int:older})',
			array('open' => 'open', 'spam' => 'spam', 'old' => time() - $days * 86400, 'older' => time() - max($days, 180) * 86400)
		);
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}scp_cache
			WHERE expires < {int:now}',
			array('now' => time())
		);
		self::tidy();
	}

	/* --------------------------------------------------------------------
	 * Decisions
	 * ------------------------------------------------------------------ */

	/** Not spam: let the post or member in. */
	public static function approve(array $e)
	{
		global $smcFunc, $sourcedir, $scripturl, $language, $modSettings, $user_info;

		self::update($e['id_log'], array('status' => 'approved', 'id_staff' => (int) $user_info['id'], 'staff_time' => time()));

		if ($e['kind'] === 'post' && $e['id_msg'])
		{
			require_once($sourcedir . '/Subs-Post.php');
			approvePosts(array($e['id_msg']));
		}
		elseif ($e['kind'] === 'signup' && $e['id_member'])
		{
			$request = $smcFunc['db_query']('', '
				SELECT member_name, real_name, email_address, lngfile
				FROM {db_prefix}members
				WHERE id_member = {int:member}
					AND is_activated = {int:waiting}',
				array('member' => $e['id_member'], 'waiting' => 3)
			);
			$member = $smcFunc['db_fetch_assoc']($request);
			$smcFunc['db_free_result']($request);
			if ($member)
			{
				updateMemberData($e['id_member'], array('is_activated' => 1, 'validation_code' => ''));
				updateStats('member');
				call_integration_hook('integrate_activate', array($member['member_name']));

				require_once($sourcedir . '/Subs-Post.php');
				loadLanguage('Login');
				$mail = loadEmailTemplate('admin_approve_accept', array(
					'NAME' => $member['real_name'], 'USERNAME' => $member['member_name'],
					'PROFILELINK' => $scripturl . '?action=profile;u=' . $e['id_member'], 'FORGOTPASSWORDLINK' => $scripturl . '?action=reminder',
				), empty($member['lngfile']) || empty($modSettings['userLanguage']) ? $language : $member['lngfile']);
				sendmail($member['email_address'], $mail['subject'], $mail['body'], null, 'accapp' . $e['id_member'], $mail['is_html'], 0);
			}
		}
		elseif (in_array($e['kind'], array('blog', 'ad'), true))
			self::integration('release', array($e));

		self::feedback($e, false);
		self::countOpen();
	}

	/**
	 * It is spam: remove it, and remember it.
	 *
	 * @param bool $account Remove the account and everything it posted as well.
	 */
	public static function spam(array $e, $account)
	{
		global $smcFunc, $sourcedir, $user_info;

		// Report first: afterwards there's nothing left to report.
		self::feedback($e, true);
		self::update($e['id_log'], array('status' => 'spam', 'id_staff' => (int) $user_info['id'], 'staff_time' => time()));
		self::tell('confirmed', array('member' => $e['id_member'], 'topic' => $e['id_topic'], 'board' => $e['id_board'], 'msg' => $e['id_msg'], 'log' => $e['id_log']) + $e);

		if ($e['kind'] === 'post' && $e['id_msg'])
			self::removePosts(array($e['id_msg']));
		elseif (in_array($e['kind'], array('blog', 'ad'), true))
			self::integration('refuse', array($e));

		if ($account && $e['id_member'] && self::removable($e))
		{
			$msgs = array();
			$request = $smcFunc['db_query']('', '
				SELECT id_msg
				FROM {db_prefix}messages
				WHERE id_member = {int:member}',
				array('member' => $e['id_member'])
			);
			while ($row = $smcFunc['db_fetch_row']($request))
				$msgs[] = (int) $row[0];
			$smcFunc['db_free_result']($request);
			self::removePosts($msgs);

			require_once($sourcedir . '/Subs-Members.php');
			deleteMembers(array($e['id_member']), true);
		}
		self::countOpen();
	}

	/**
	 * Only small, ordinary accounts can be deleted from here. Anything else
	 * deserves a proper look first.
	 */
	public static function removable(array $e)
	{
		global $user_info;

		static $staff = null;

		if (!$e['id_member'] || $e['id_member'] === (int) $user_info['id'] || $e['is_activated'] === null || (int) $e['posts'] > 25 || !allowedTo('profile_remove_any'))
			return false;

		if ($staff === null)
		{
			require_once($GLOBALS['sourcedir'] . '/Subs-Members.php');
			$staff = array_map('intval', array_merge(membersAllowedTo('admin_forum'), membersAllowedTo('moderate_forum'), membersAllowedTo('scp_manage')));
		}

		return !in_array($e['id_member'], $staff, true);
	}

	/**
	 * What staff can do with something that waits. The buttons and the code
	 * behind them both go by this.
	 */
	public static function choices(array $e)
	{
		$do = array('ok');
		$removable = self::removable($e);
		if ($e['kind'] === 'signup' ? $removable : $e['kind'] !== 'scan')
			$do[] = 'spam';
		if ($removable && $e['kind'] !== 'signup')
			$do[] = 'account';

		return $do;
	}

	/** May this person delete a post that's already on the forum? */
	public static function deletable(array $e)
	{
		if ($e['kind'] !== 'post')
			return true;
		$boards = boardsAllowedTo('delete_any');

		return in_array(0, $boards) || in_array($e['id_board'], $boards);
	}

	private static function removePosts(array $msgs)
	{
		global $smcFunc, $sourcedir, $user_info, $modSettings;

		if (!$msgs)
			return;
		require_once($sourcedir . '/RemoveTopic.php');

		$topics = $posts = array();
		$request = $smcFunc['db_query']('', '
			SELECT m.id_msg, m.id_topic, t.id_first_msg
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			WHERE m.id_msg IN ({array_int:msgs})',
			array('msgs' => $msgs)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			if ($row['id_msg'] == $row['id_first_msg'])
				$topics[(int) $row['id_topic']] = (int) $row['id_topic'];
			else
				$posts[(int) $row['id_msg']] = (int) $row['id_topic'];
		$smcFunc['db_free_result']($request);

		// The right to handle spam was checked already, and SMF would stop
		// halfway for somebody who can't delete in this board.
		// The recycle bin would only move spam to another place.
		$admin = $user_info['is_admin'];
		$recycle = isset($modSettings['recycle_enable']) ? $modSettings['recycle_enable'] : 0;
		$user_info['is_admin'] = true;
		$modSettings['recycle_enable'] = 0;
		try
		{
			foreach ($posts as $id => $topic)
				if (!isset($topics[$topic]))
					removeMessage($id);
			if ($topics)
				removeTopics(array_values($topics), true, true);
		}
		finally
		{
			$user_info['is_admin'] = $admin;
			$modSettings['recycle_enable'] = $recycle;
		}
	}

	/** Tell the services they were right or wrong, if the admin allows it. */
	private static function feedback(array $e, $spam)
	{
		global $sourcedir;

		if (!self::setting('report', 0))
			return;
		require_once($sourcedir . '/Class-SpamCheckerPro-Services.php');
		try
		{
			SpamCheckerServices::feedback($e, $spam);
		}
		catch (Throwable $x)
		{
			log_error('Spam Checker Pro: ' . $x->getMessage(), 'general');
		}
	}

	/**
	 * Tell other mods: held, blocked or confirmed. A fault in one of them
	 * stops nothing here.
	 */
	public static function tell($event, array $r)
	{
		call_integration_hook('integrate_scp_' . $event, array($r));
		self::integration('tell', array($event, $r));
	}

	private static function integration($method, array $args)
	{
		global $sourcedir;

		require_once($sourcedir . '/Class-SpamCheckerPro-Integrations.php');
		try
		{
			call_user_func_array(array('SpamCheckerIntegrations', $method), $args);
		}
		catch (Throwable $x)
		{
			log_error('Spam Checker Pro: ' . $x->getMessage(), 'general');
		}
	}

	/* ---------- Words for people ---------- */

	/** Why a service didn't answer. Its own words are shown as they are. */
	public static function problem($error)
	{
		global $txt;

		$key = 'scp_error_' . strtolower($error);

		return isset($txt[$key]) ? $txt[$key] : $error;
	}

	public static function why(array $why)
	{
		global $txt, $smcFunc;

		$key = 'scp_why_' . array_shift($why);
		foreach ($why as $i => $v)
			$why[$i] = $smcFunc['htmlspecialchars']((string) $v, ENT_QUOTES);

		return isset($txt[$key]) ? vsprintf($txt[$key], $why) : '';
	}
}
