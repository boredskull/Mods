<?php

/**
 * Newsletter Studio for SMF 2.1 - core, hooks and shared helpers
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

spl_autoload_register(function ($class)
{
	global $sourcedir;

	static $files = array(
		'NewsletterSender' => 'Newsletter-Sender.php',
		'NewsletterAdmin' => 'Newsletter-Admin.php',
		'NewsletterPublic' => 'Newsletter-Public.php',
		'NewsletterIntegrations' => 'Newsletter-Integrations.php',
	);

	if (isset($files[$class]) && file_exists($sourcedir . '/' . $files[$class]))
		require_once($sourcedir . '/' . $files[$class]);
});

class Newsletter
{
	const VERSION = '1.1.0';

	// Queue rows claimed by a send that is in progress.
	const Q_CLAIMED = 7;

	// Subscriber status
	const SUB_PENDING = 0;
	const SUB_ACTIVE = 1;
	const SUB_UNSUBSCRIBED = 2;
	const SUB_BOUNCED = 3;
	const SUB_COMPLAINED = 4;

	// Campaign status
	const C_DRAFT = 0;
	const C_SCHEDULED = 1;
	const C_SENDING = 2;
	const C_SENT = 3;
	const C_PAUSED = 4;
	const C_CANCELLED = 5;

	// Campaign kind
	const KIND_CAMPAIGN = 0;
	const KIND_AUTOMATION = 1;

	// Queue status
	const Q_PENDING = 0;
	const Q_SENT = 1;
	const Q_FAILED = 2;
	const Q_SKIPPED = 3;
	const Q_HELD = 9;

	// Event types
	const EV_OPEN = 1;
	const EV_CLICK = 2;
	const EV_UNSUB = 3;
	const EV_BOUNCE = 4;
	const EV_COMPLAINT = 5;

	/** Set by the sender while a newsletter email is going out; read by hookOutgoingEmail(). */
	public static $outgoingHeaders = array();
	public static $customFromName = false;

	protected static $lists = null;
	protected static $listIds = null;

	/* ------------------------------------------------------------------
	 * Settings and small helpers
	 * ---------------------------------------------------------------- */

	public static function setting($key, $default = null)
	{
		global $modSettings;

		return isset($modSettings[$key]) && $modSettings[$key] !== '' ? $modSettings[$key] : $default;
	}

	public static function enabled()
	{
		return (bool) self::setting('nl_enabled', 0);
	}

	/**
	 * Store a bookkeeping value (task times and the like) without updateSettings(),
	 * which clears the forum-wide settings cache on every call. Readers may see
	 * the old value until that cache next refreshes on its own.
	 */
	public static function storeQuiet($variable, $value)
	{
		global $smcFunc, $modSettings;

		$smcFunc['db_insert']('replace', '{db_prefix}settings',
			array('variable' => 'string-255', 'value' => 'string-65534'),
			array($variable, (string) $value),
			array('variable')
		);
		$modSettings[$variable] = (string) $value;
	}

	public static function esc($s)
	{
		return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
	}

	public static function secret()
	{
		$secret = self::setting('nl_secret', '');
		if (strlen($secret) < 32)
		{
			$secret = bin2hex(random_bytes(32));
			updateSettings(array('nl_secret' => $secret));
		}
		return $secret;
	}

	/**
	 * A subscriber's token authorises their unsubscribe, preferences, web
	 * version and tracking links. It is derived, so nothing needs storing,
	 * and changing the forum's newsletter secret invalidates every link.
	 */
	public static function token($id_subscriber)
	{
		return substr(hash_hmac('sha256', 'sub:' . (int) $id_subscriber, self::secret()), 0, 32);
	}

	public static function checkToken($id_subscriber, $token)
	{
		return (int) $id_subscriber > 0 && is_string($token) && strlen($token) === 32 && hash_equals(self::token($id_subscriber), $token);
	}

	/**
	 * Address of the standalone endpoint (nl.php). It runs through SSI with
	 * guest access and maintenance bypass, so tracking and unsubscribe keep
	 * working even on a members-only forum.
	 */
	public static function endpoint($params)
	{
		global $boardurl;

		return $boardurl . '/nl.php?' . $params;
	}

	public static function subscriberLink($sa, $id_subscriber, $extra = '')
	{
		return self::endpoint('sa=' . $sa . '&s=' . (int) $id_subscriber . '&t=' . self::token($id_subscriber) . $extra);
	}

	public static function normEmail($email)
	{
		$email = strtolower(trim((string) $email));
		if ($email === '' || strlen($email) > 255 || !filter_var($email, FILTER_VALIDATE_EMAIL) || preg_match('~[\r\n]~', $email))
			return false;
		return $email;
	}

	public static function emailHash($email)
	{
		return hash('sha256', strtolower(trim((string) $email)));
	}

	public static function ip()
	{
		global $user_info;

		$mode = (int) self::setting('nl_store_ip', 1);
		$ip = !empty($user_info['ip']) ? $user_info['ip'] : (isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '');
		if ($mode === 0 || $ip === '')
			return '';
		if ($mode === 2)
			return $ip;

		// Anonymise: zero the last octet (IPv4) or the last 80 bits (IPv6).
		if (strpos($ip, ':') !== false)
		{
			$packed = @inet_pton($ip);
			if ($packed === false)
				return '';
			return inet_ntop(substr($packed, 0, 6) . str_repeat("\0", 10));
		}
		return preg_replace('~\.\d+$~', '.0', $ip);
	}

	public static function accent()
	{
		$c = self::setting('nl_accent', '#2f6f9f');
		return preg_match('~^#[0-9a-fA-F]{6}$~', $c) ? $c : '#2f6f9f';
	}

	public static function canSend()
	{
		return allowedTo('newsletter_send') || allowedTo('admin_forum');
	}

	public static function canManageSubscribers()
	{
		return allowedTo('newsletter_subscribers') || allowedTo('admin_forum');
	}

	/* ------------------------------------------------------------------
	 * Lists
	 * ---------------------------------------------------------------- */

	public static function lists($refresh = false)
	{
		global $smcFunc;

		if (self::$lists !== null && !$refresh)
			return self::$lists;

		self::$lists = array();
		$request = $smcFunc['db_query']('', '
			SELECT l.id_list, l.name, l.description, l.is_public, l.double_optin, l.created,
				(SELECT COUNT(*) FROM {db_prefix}nl_list_subs AS ls INNER JOIN {db_prefix}nl_subscribers AS s ON (s.id_subscriber = ls.id_subscriber) WHERE ls.id_list = l.id_list AND s.status = {int:active}) AS members
			FROM {db_prefix}nl_lists AS l
			ORDER BY l.name',
			array('active' => self::SUB_ACTIVE)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			self::$lists[(int) $row['id_list']] = array(
				'id' => (int) $row['id_list'],
				'name' => $row['name'],
				'description' => $row['description'],
				'is_public' => (bool) $row['is_public'],
				'double_optin' => (int) $row['double_optin'],
				'created' => (int) $row['created'],
				'members' => (int) $row['members'],
			);
		$smcFunc['db_free_result']($request);
		self::$listIds = array_keys(self::$lists);

		return self::$lists;
	}

	/**
	 * Just the list IDs. Cheap and not reset by every subscribe, so large
	 * imports don't recount every list for each row.
	 */
	public static function listIds()
	{
		if (self::$listIds === null)
			self::lists(true);
		return self::$listIds;
	}

	public static function publicLists()
	{
		return array_filter(self::lists(), function ($l) { return $l['is_public']; });
	}

	/* ------------------------------------------------------------------
	 * Subscribers
	 * ---------------------------------------------------------------- */

	public static function subscriber($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}nl_subscribers
			WHERE id_subscriber = {int:id}',
			array('id' => (int) $id)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		return $row ? self::castSubscriber($row) : null;
	}

	public static function subscriberByEmail($email)
	{
		global $smcFunc;

		$email = self::normEmail($email);
		if ($email === false)
			return null;

		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}nl_subscribers
			WHERE email = {string:email}',
			array('email' => $email)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		return $row ? self::castSubscriber($row) : null;
	}

	public static function subscriberByMember($id_member)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}nl_subscribers
			WHERE id_member = {int:m}
			ORDER BY id_subscriber
			LIMIT 1',
			array('m' => (int) $id_member)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		return $row ? self::castSubscriber($row) : null;
	}

	protected static function castSubscriber(array $row)
	{
		foreach (array('id_subscriber', 'id_member', 'status', 'created', 'confirmed', 'bounces', 'last_open', 'last_click', 'since_engaged', 'id_form') as $k)
			if (isset($row[$k]))
				$row[$k] = (int) $row[$k];
		return $row;
	}

	public static function subscriberLists($id_subscriber)
	{
		global $smcFunc;

		$lists = array();
		$request = $smcFunc['db_query']('', '
			SELECT id_list
			FROM {db_prefix}nl_list_subs
			WHERE id_subscriber = {int:id}',
			array('id' => (int) $id_subscriber)
		);
		while ($row = $smcFunc['db_fetch_row']($request))
			$lists[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		return $lists;
	}

	public static function isSuppressed($email)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT reason
			FROM {db_prefix}nl_suppress
			WHERE email_hash = {string:h}',
			array('h' => self::emailHash($email))
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		return $row ? $row[0] : false;
	}

	/**
	 * Put an address on the suppression list. "erased" keeps only the hash.
	 */
	public static function suppress($email, $reason = 'manual')
	{
		global $smcFunc;

		$email = strtolower(trim($email));
		if ($email === '')
			return;

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_suppress WHERE email_hash = {string:h}', array('h' => self::emailHash($email)));
		$smcFunc['db_insert']('insert', '{db_prefix}nl_suppress',
			array('email_hash' => 'string-64', 'email' => 'string-255', 'reason' => 'string-20', 'added' => 'int'),
			array(self::emailHash($email), $reason === 'erased' ? '' : $email, $reason, time()),
			array('email_hash')
		);

		$status = $reason === 'complaint' ? self::SUB_COMPLAINED : ($reason === 'bounce' ? self::SUB_BOUNCED : self::SUB_UNSUBSCRIBED);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_subscribers
			SET status = {int:status}
			WHERE email = {string:email}',
			array('status' => $status, 'email' => $email)
		);
	}

	public static function unsuppress($hash)
	{
		global $smcFunc;

		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_suppress WHERE email_hash = {string:h}', array('h' => (string) $hash));
	}

	/**
	 * The one way in for every subscription: forms, imports, profiles, admin.
	 *
	 * @param array $opt source, confirmed (skip double opt-in), double_optin,
	 *                   consent, ip, id_member, id_form, override (ignore suppression), quiet
	 * @return array status: subscribed|pending|already|suppressed|invalid|blocked, id
	 */
	public static function subscribe($email, $name, array $lists, array $opt = array())
	{
		global $smcFunc;

		$email = self::normEmail($email);
		if ($email === false)
			return array('status' => 'invalid', 'id' => 0);

		$name = trim(preg_replace('~[\x00-\x1F\x7F]~u', '', (string) $name));
		$name = $smcFunc['substr']($name, 0, 80);
		$lists = array_values(array_intersect(array_map('intval', $lists), self::listIds()));
		$opt += array('source' => 'admin', 'confirmed' => false, 'double_optin' => (bool) self::setting('nl_double_optin', 1), 'consent' => '', 'ip' => self::ip(), 'id_member' => 0, 'id_form' => 0, 'override' => false, 'quiet' => false, 'automations' => true);

		if (empty($opt['override']) && self::isSuppressed($email) !== false)
			return array('status' => 'suppressed', 'id' => 0);

		$needsConfirm = empty($opt['confirmed']) && !empty($opt['double_optin']);
		$existing = self::subscriberByEmail($email);
		$now = time();

		if ($existing)
		{
			$id = $existing['id_subscriber'];

			if (in_array($existing['status'], array(self::SUB_BOUNCED, self::SUB_COMPLAINED)) && empty($opt['override']))
				return array('status' => 'blocked', 'id' => $id);

			$newLists = array_diff($lists, self::subscriberLists($id));
			if ($existing['status'] === self::SUB_ACTIVE && $needsConfirm)
			{
				if (!$newLists)
					return array('status' => 'already', 'id' => $id);
				if (empty($opt['quiet']))
					self::sendConfirmation($id, $newLists);
				return array('status' => 'pending', 'id' => $id);
			}
			$status = $existing['status'];
			$result = 'already';

			if ($status !== self::SUB_ACTIVE)
			{
				$status = $needsConfirm ? self::SUB_PENDING : self::SUB_ACTIVE;
				$result = $needsConfirm ? 'pending' : 'subscribed';
			}
			elseif (!empty($newLists))
				$result = 'subscribed';

			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_subscribers
				SET status = {int:status}, name = CASE WHEN name = {string:empty} THEN {string:name} ELSE name END,
					id_member = CASE WHEN id_member = 0 THEN {int:member} ELSE id_member END,
					confirmed = {int:confirmed}, bounces = {int:zero}' . ($status !== $existing['status'] || $status === self::SUB_PENDING ? ',
					consent_time = {int:now}, consent_ip = {string:ip}, consent_text = {string:consent}, source = {string:source}' : '') . '
				WHERE id_subscriber = {int:id}',
				array(
					'status' => $status, 'empty' => '', 'name' => $name, 'member' => (int) $opt['id_member'],
					'confirmed' => $status === self::SUB_ACTIVE ? ($existing['confirmed'] ?: $now) : 0, 'zero' => 0,
					'now' => $now, 'ip' => $opt['ip'], 'consent' => $smcFunc['substr']((string) $opt['consent'], 0, 500),
					'source' => $opt['source'], 'id' => $id,
				)
			);
		}
		else
		{
			$status = $needsConfirm ? self::SUB_PENDING : self::SUB_ACTIVE;
			$result = $needsConfirm ? 'pending' : 'subscribed';
			$newLists = $lists;

			$id = $smcFunc['db_insert']('insert', '{db_prefix}nl_subscribers',
				array(
					'email' => 'string-255', 'name' => 'string-80', 'id_member' => 'int', 'status' => 'int', 'created' => 'int', 'confirmed' => 'int',
					'source' => 'string-30', 'id_form' => 'int', 'consent_time' => 'int', 'consent_ip' => 'string-45', 'consent_text' => 'string-500',
				),
				array(
					$email, $name, (int) $opt['id_member'], $status, $now, $status === self::SUB_ACTIVE ? $now : 0,
					$opt['source'], (int) $opt['id_form'], $now, $opt['ip'], $smcFunc['substr']((string) $opt['consent'], 0, 500),
				),
				array('id_subscriber'),
				1
			);
		}

		if (!empty($newLists))
		{
			$rows = array();
			foreach ($newLists as $l)
				$rows[] = array($l, $id, $now);
			$smcFunc['db_insert']('ignore', '{db_prefix}nl_list_subs',
				array('id_list' => 'int', 'id_subscriber' => 'int', 'added' => 'int'),
				$rows,
				array('id_list', 'id_subscriber')
			);
		}
		self::$lists = null;

		if ($status === self::SUB_PENDING && empty($opt['quiet']))
			self::sendConfirmation($id);
		elseif ($status === self::SUB_ACTIVE && $result === 'subscribed' && !empty($opt['automations']))
			NewsletterSender::triggerSubscribed($id, $existing && $existing['status'] === self::SUB_ACTIVE ? $newLists : self::subscriberLists($id));

		return array('status' => $result, 'id' => (int) $id);
	}

	public static function confirm($id_subscriber)
	{
		global $smcFunc;

		$sub = self::subscriber($id_subscriber);
		if (!$sub)
			return false;
		if ($sub['status'] === self::SUB_ACTIVE)
			return true;
		if ($sub['status'] !== self::SUB_PENDING)
			return false;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_subscribers
			SET status = {int:active}, confirmed = {int:now}
			WHERE id_subscriber = {int:id} AND status = {int:pending}',
			array('pending' => self::SUB_PENDING, 'active' => self::SUB_ACTIVE, 'now' => time(), 'id' => $sub['id_subscriber'])
		);

		if (!$smcFunc['db_affected_rows']())
			return false;

		NewsletterSender::triggerSubscribed($sub['id_subscriber'], self::subscriberLists($sub['id_subscriber']));
		return true;
	}

	public static function listConfirmationSignature(array $sub, $ids, $expires)
	{
		return hash_hmac('sha256', implode('|', array('lists', $sub['id_subscriber'], $sub['email'], $ids, $expires)), self::secret());
	}

	public static function sendConfirmation($id_subscriber, array $lists = array())
	{
		global $txt, $mbname, $sourcedir;

		$sub = self::subscriber($id_subscriber);
		if (!$sub)
			return false;

		loadLanguage('Newsletter');
		require_once($sourcedir . '/Subs-Post.php');

		$url = self::subscriberLink('confirm', $sub['id_subscriber']);
		$body = $txt['nl_confirm_mail_body'];
		if ($lists)
		{
			$ids = implode(',', array_map('intval', $lists));
			$expires = time() + 7 * 86400;
			$url .= '&lists=' . $ids . '&expires=' . $expires . '&sig=' . self::listConfirmationSignature($sub, $ids, $expires);
			$names = array();
			$available = self::lists();
			foreach ($lists as $list)
				if (isset($available[$list]))
					$names[] = self::esc($available[$list]['name']);
			$body = sprintf($txt['nl_confirm_lists_body'], implode(', ', $names));
		}
		$accent = self::accent();
		$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f2f4f7;font-family:Arial,Helvetica,sans-serif;color:#222;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;width:100%;background:#ffffff;border-radius:8px;">
<tr><td style="padding:28px;">
<div style="font-size:20px;font-weight:bold;margin-bottom:12px;">' . self::esc(sprintf($txt['nl_confirm_mail_heading'], un_htmlspecialchars($mbname))) . '</div>
<div style="font-size:15px;line-height:1.55;">' . $body . '</div>
<div style="padding:22px 0;"><a href="' . self::esc($url) . '" style="display:inline-block;background:' . $accent . ';color:#ffffff;text-decoration:none;font-weight:bold;padding:12px 24px;border-radius:5px;">' . $txt['nl_confirm_mail_button'] . '</a></div>
<div style="font-size:12px;color:#777;line-height:1.5;">' . $txt['nl_confirm_mail_ignore'] . '</div>
</td></tr></table></td></tr></table></body></html>';

		return sendmail($sub['email'], sprintf($txt['nl_confirm_mail_subject'], un_htmlspecialchars($mbname)), $html, null, null, true, 1);
	}

	/**
	 * @param array|null $lists null = unsubscribe from everything
	 */
	public static function unsubscribe($id_subscriber, $id_campaign = 0, $lists = null)
	{
		global $smcFunc;

		$sub = self::subscriber($id_subscriber);
		if (!$sub)
			return false;

		if ($lists !== null)
		{
			$lists = array_map('intval', (array) $lists);
			if (!empty($lists))
				$smcFunc['db_query']('', '
					DELETE FROM {db_prefix}nl_list_subs
					WHERE id_subscriber = {int:id}
						AND id_list IN ({array_int:lists})',
					array('id' => $sub['id_subscriber'], 'lists' => $lists)
				);
			self::$lists = null;
			return true;
		}

		if ($sub['status'] === self::SUB_UNSUBSCRIBED)
			return true;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_subscribers
			SET status = {int:unsub}
			WHERE id_subscriber = {int:id}
				AND status IN ({array_int:from})',
			array('unsub' => self::SUB_UNSUBSCRIBED, 'id' => $sub['id_subscriber'], 'from' => array(self::SUB_PENDING, self::SUB_ACTIVE))
		);

		// Nothing more goes to them from automations either.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_queue
			SET status = {int:skipped}
			WHERE id_subscriber = {int:id}
				AND status IN ({array_int:waiting})',
			array('skipped' => self::Q_SKIPPED, 'id' => $sub['id_subscriber'], 'waiting' => array(self::Q_PENDING, self::Q_HELD))
		);

		if ($id_campaign > 0)
		{
			self::logEvent($id_campaign, $sub['id_subscriber'], self::EV_UNSUB);
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_campaigns
				SET num_unsubs = num_unsubs + 1
				WHERE id_campaign = {int:c}',
				array('c' => (int) $id_campaign)
			);
		}

		self::$lists = null;
		return true;
	}

	/**
	 * "Delete my data": removes the subscriber and their activity, keeping
	 * only a hash so an import can't quietly add them back.
	 */
	public static function erase($id_subscriber)
	{
		global $smcFunc;

		$sub = self::subscriber($id_subscriber);
		if (!$sub)
			return false;

		foreach (array('nl_list_subs', 'nl_queue', 'nl_events', 'nl_auto_enrolled') as $t)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $t . ' WHERE id_subscriber = {int:id}', array('id' => $sub['id_subscriber']));
		$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_subscribers WHERE id_subscriber = {int:id}', array('id' => $sub['id_subscriber']));

		self::suppress($sub['email'], 'erased');
		self::$lists = null;
		return true;
	}

	/**
	 * Bounce or complaint for an address, from a webhook or manual entry.
	 *
	 * @param string $type hard|soft|complaint
	 */
	public static function bounce($email, $type)
	{
		global $smcFunc;

		$sub = self::subscriberByEmail($email);
		$limit = max(1, (int) self::setting('nl_soft_bounce_limit', 3));

		// Find the most recent newsletter they were sent, to credit the report.
		$id_campaign = 0;
		if ($sub)
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_campaign
				FROM {db_prefix}nl_queue
				WHERE id_subscriber = {int:id}
					AND status = {int:sent}
					AND sent_time > {int:since}
				ORDER BY sent_time DESC
				LIMIT 1',
				array('id' => $sub['id_subscriber'], 'sent' => self::Q_SENT, 'since' => time() - 14 * 86400)
			);
			if ($row = $smcFunc['db_fetch_row']($request))
				$id_campaign = (int) $row[0];
			$smcFunc['db_free_result']($request);
		}

		if ($type === 'complaint')
		{
			self::suppress($email, 'complaint');
			if ($sub)
				self::logEvent($id_campaign, $sub['id_subscriber'], self::EV_COMPLAINT);
			return 'complaint';
		}

		$hard = $type === 'hard';
		if (!$hard && $sub)
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET bounces = bounces + 1 WHERE id_subscriber = {int:id}', array('id' => $sub['id_subscriber']));
			$hard = $sub['bounces'] + 1 >= $limit;
		}

		if ($sub)
		{
			self::logEvent($id_campaign, $sub['id_subscriber'], self::EV_BOUNCE);
			if ($id_campaign > 0)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_bounces = num_bounces + 1 WHERE id_campaign = {int:c}', array('c' => $id_campaign));
		}

		if ($hard)
			self::suppress($email, 'bounce');

		return $hard ? 'hard' : 'soft';
	}

	public static function logEvent($id_campaign, $id_subscriber, $type, $id_link = 0)
	{
		global $smcFunc;

		$smcFunc['db_insert']('insert', '{db_prefix}nl_events',
			array('id_campaign' => 'int', 'id_subscriber' => 'int', 'type' => 'int', 'id_link' => 'int', 'time' => 'int', 'ip' => 'string-45'),
			array((int) $id_campaign, (int) $id_subscriber, (int) $type, (int) $id_link, time(), $type === self::EV_OPEN || $type === self::EV_CLICK ? self::ip() : ''),
			array('id_event')
		);
	}

	/** Answers offered on the "why did you unsubscribe?" question. */
	public static $unsubReasons = array('too_many', 'not_relevant', 'never_signed', 'other');

	/**
	 * Attach an optional reason to someone's latest unsubscribe from a campaign.
	 */
	public static function unsubscribeReason($id_campaign, $id_subscriber, $reason)
	{
		global $smcFunc;

		if (!in_array($reason, self::$unsubReasons, true) || (int) $id_campaign <= 0)
			return false;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_events
			SET detail = {string:r}
			WHERE id_campaign = {int:c}
				AND id_subscriber = {int:s}
				AND type = {int:unsub}
				AND detail = {string:empty}
				AND time > {int:recent}',
			array('r' => $reason, 'c' => (int) $id_campaign, 's' => (int) $id_subscriber, 'unsub' => self::EV_UNSUB, 'empty' => '', 'recent' => time() - 86400)
		);
		return $smcFunc['db_affected_rows']() > 0;
	}

	/* ------------------------------------------------------------------
	 * Hooks
	 * ---------------------------------------------------------------- */

	public static function hookActions(&$actionArray)
	{
		$actionArray['newsletters'] = array('Newsletter-Public.php', 'NewsletterPublic::forumPage');
	}

	public static function hookAdminAreas(&$admin_areas)
	{
		global $txt;

		loadLanguage('Newsletter');

		$admin_areas['config']['areas']['newsletterstudio'] = array(
			'label' => $txt['nl_admin_title'],
			'file' => 'Newsletter-Admin.php',
			'function' => 'NewsletterAdmin::main',
			'icon' => 'mail',
			'permission' => array('admin_forum', 'newsletter_send', 'newsletter_subscribers'),
			'subsections' => array(
				'dashboard' => array($txt['nl_tab_dashboard']),
				'campaigns' => array($txt['nl_tab_campaigns'], array('admin_forum', 'newsletter_send')),
				'automations' => array($txt['nl_tab_automations'], array('admin_forum', 'newsletter_send')),
				'subscribers' => array($txt['nl_tab_subscribers'], array('admin_forum', 'newsletter_subscribers')),
				'lists' => array($txt['nl_tab_lists'], array('admin_forum', 'newsletter_subscribers')),
				'forms' => array($txt['nl_tab_forms'], array('admin_forum', 'newsletter_subscribers')),
				'templates' => array($txt['nl_tab_templates'], array('admin_forum', 'newsletter_send')),
				'suppression' => array($txt['nl_tab_suppression'], array('admin_forum', 'newsletter_subscribers')),
				'settings' => array($txt['nl_tab_settings'], array('admin_forum')),
				'integrations' => array($txt['nl_tab_integrations'], array('admin_forum')),
			),
		);
	}

	public static function hookAdminSearch(&$language_files, &$include_files, &$settings_search)
	{
		$language_files[] = 'Newsletter';
		$include_files[] = 'Newsletter-Admin';
		$settings_search[] = array('NewsletterAdmin::settingsVars', 'area=newsletterstudio;sa=settings');
	}

	public static function hookPermissions(&$permissionGroups, &$permissionList, &$leftPermissionGroups, &$hiddenPermissions, &$relabelPermissions)
	{
		loadLanguage('Newsletter');

		$permissionList['membergroup']['newsletter_send'] = array(false, 'maintenance');
		$permissionList['membergroup']['newsletter_subscribers'] = array(false, 'maintenance');
	}

	public static function hookIllegalGuestPermissions()
	{
		global $context;

		$context['non_guest_permissions'] = array_merge(
			isset($context['non_guest_permissions']) ? $context['non_guest_permissions'] : array(),
			array('newsletter_send', 'newsletter_subscribers')
		);
	}

	public static function hookProfileAreas(&$profile_areas)
	{
		global $txt;

		if (!self::enabled() || !self::setting('nl_profile_area', 1))
			return;

		loadLanguage('Newsletter');

		$profile_areas['edit_profile']['areas']['newsletters'] = array(
			'label' => $txt['nl_profile_area'],
			'file' => 'Newsletter-Public.php',
			'function' => 'NewsletterPublic::profile',
			'icon' => 'mail',
			'permission' => array(
				'own' => array('is_not_guest'),
				'any' => array('admin_forum', 'newsletter_subscribers'),
			),
		);
	}

	public static function hookMenuButtons(&$buttons)
	{
		global $txt, $scripturl, $context;

		if (!self::enabled() || !self::setting('nl_archive_enabled', 1) || !self::setting('nl_menu_button', 0))
			return;
		if ($context['user']['is_guest'] && !self::setting('nl_archive_guests', 1))
			return;

		loadLanguage('Newsletter');

		$new = array();
		foreach ($buttons as $k => $b)
		{
			$new[$k] = $b;
			if ($k === 'search')
				$new['newsletters'] = array(
					'title' => $txt['nl_archive_title'],
					'href' => $scripturl . '?action=newsletters',
					'show' => true,
					'icon' => 'mail',
					'is_selected' => isset($context['current_action']) && $context['current_action'] === 'newsletters',
					'sub_buttons' => array(),
				);
		}
		if (!isset($new['newsletters']))
			$new['newsletters'] = array('title' => $txt['nl_archive_title'], 'href' => $scripturl . '?action=newsletters', 'show' => true, 'icon' => 'mail', 'sub_buttons' => array());
		$buttons = $new;
	}

	public static function hookCredits()
	{
		global $context, $txt;

		loadLanguage('Newsletter');
		$context['credits_modifications'][] = sprintf($txt['nl_credits'], self::VERSION);
	}

	/**
	 * Adds List-Unsubscribe (RFC 8058 one-click) and Reply-To to newsletter
	 * mail. Everything else SMF sends is left alone.
	 */
	public static function hookOutgoingEmail(&$subject, &$message, &$headers, &$to_array)
	{
		if (empty(self::$outgoingHeaders) && !self::$customFromName)
			return;

		// SMF builds a Reply-To from the display name when a custom From is passed.
		$eol = strpos($headers, "\r\n") !== false ? "\r\n" : "\n";
		if (self::$customFromName || isset(self::$outgoingHeaders['Reply-To']))
			$headers = preg_replace('~^Reply-To:[^\r\n]*(?:\r?\n|$)~mi', '', $headers);
		$headers = rtrim($headers, "\r\n") . $eol;
		foreach (self::$outgoingHeaders as $name => $value)
		{
			$value = preg_replace('~[\r\n]+~', ' ', $value);
			if ($value !== '')
				$headers .= $name . ': ' . $value . $eol;
		}
	}

	/**
	 * Keep a member's subscriber address in step with their account.
	 */
	public static function hookChangeMemberData($member_names, $var, &$data, &$knownInts, &$knownFloats)
	{
		global $smcFunc;

		if ($var !== 'email_address' || empty($member_names))
			return;

		$email = self::normEmail($data);
		if ($email === false)
			return;

		$request = $smcFunc['db_query']('', '
			SELECT id_member
			FROM {db_prefix}members
			WHERE member_name IN ({array_string:names})',
			array('names' => (array) $member_names)
		);
		$ids = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		if (count($ids) !== 1)
			return;

		// Another subscriber row already holds the new address: merge into it.
		$other = self::subscriberByEmail($email);
		$mine = self::subscriberByMember($ids[0]);
		if (!$mine)
			return;
		if ($other && $other['id_subscriber'] !== $mine['id_subscriber'])
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET id_member = {int:m} WHERE id_subscriber = {int:id}', array('m' => $ids[0], 'id' => $other['id_subscriber']));
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET id_member = {int:zero} WHERE id_subscriber = {int:id}', array('zero' => 0, 'id' => $mine['id_subscriber']));
			return;
		}

		$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET email = {string:e}, bounces = {int:zero} WHERE id_subscriber = {int:id}', array('e' => $email, 'zero' => 0, 'id' => $mine['id_subscriber']));
	}

	public static function hookDeleteMembers($users)
	{
		global $smcFunc;

		$users = array_map('intval', (array) $users);
		if (empty($users))
			return;

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_queue
			SET status = {int:skipped}
			WHERE status IN ({array_int:waiting})
				AND id_subscriber IN (SELECT id_subscriber FROM {db_prefix}nl_subscribers WHERE id_member IN ({array_int:users}))',
			array('skipped' => self::Q_SKIPPED, 'waiting' => array(self::Q_PENDING, self::Q_HELD), 'users' => $users)
		);

		// Someone who deleted their account wants the mail to stop, unless they
		// also signed up separately through a form (they keep that).
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_subscribers
			SET status = CASE WHEN source = {string:member} THEN {int:unsub} ELSE status END, id_member = {int:zero}
			WHERE id_member IN ({array_int:users})',
			array('member' => 'member', 'unsub' => self::SUB_UNSUBSCRIBED, 'zero' => 0, 'users' => $users)
		);
	}

	public static function hookRegisterAfter($regOptions, $memberID)
	{
		if (!self::enabled() || empty($memberID))
			return;

		NewsletterSender::triggerRegistered((int) $memberID);
	}

	/**
	 * Optional sign-up box on the board index.
	 */
	public static function hookLoadTheme()
	{
		global $context;

		if (!self::enabled() || !self::setting('nl_boardindex_box', 0) || (int) self::setting('nl_boardindex_form', 0) <= 0)
			return;
		// SSI pages (including nl.php) and background tasks never show the box.
		if (SMF === 'SSI' || SMF === 'BACKGROUND')
			return;
		if (!empty($_REQUEST['action']) || !empty($_REQUEST['board']) || !empty($_REQUEST['topic']))
			return;
		if (isset($_REQUEST['xml']) || isset($_REQUEST['api']))
			return;

		$who = self::setting('nl_boardindex_who', 'guests');
		if ($who === 'guests' && !$context['user']['is_guest'])
			return;
		if (!$context['user']['is_guest'] && $who === 'unsubscribed')
		{
			$sub = self::subscriberByMember($context['user']['id']);
			if ($sub && $sub['status'] === self::SUB_ACTIVE)
				return;
		}

		loadLanguage('Newsletter');
		loadTemplate('Newsletter');
		loadCSSFile('newsletter.css', array('minimize' => true), 'smf_newsletter');
		$context['nl_box_form'] = NewsletterPublic::loadForm((int) self::setting('nl_boardindex_form', 0));
		if (!empty($context['nl_box_form']))
			$context['template_layers'][] = 'nl_signup_box';
	}

	/**
	 * Gives the scheduled task a home in the admin task list.
	 */
	public static function task()
	{
		return NewsletterSender::task();
	}
}
