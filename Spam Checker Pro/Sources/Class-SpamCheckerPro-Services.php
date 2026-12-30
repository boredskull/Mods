<?php

/**
 * Spam Checker Pro: asks the services. Every one of them is optional, and none
 * can stop a member when it doesn't answer.
 *
 * @package SpamCheckerPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.1
 */

if (!defined('SMF'))
	die('No direct access...');

class SpamCheckerServices
{
	/** Seconds for all services together. They are asked at the same time. */
	const SECONDS = 4;

	/** Services that need a key before they do anything. */
	public static $keyed = array('cleantalk', 'akismet', 'abuseipdb', 'honeypot');

	public static function ready($id)
	{
		global $modSettings;

		$s = SpamCheckerCore::service($id);
		if (!$s['on'] || (in_array($id, self::$keyed, true) && $s['key'] === ''))
			return false;
		if ($id === 'ai')
			return !empty($modSettings['aiassist_enabled']) && SpamCheckerCore::installed('ai');

		return true;
	}

	/**
	 * @return array service => array(risk => 0-100, why => array(array(code,
	 * values...)), id) or array(error => text)
	 */
	public static function ask(array $who, $only = null)
	{
		$found = $jobs = $keys = array();
		// Lookups of the address and email say nothing new about somebody
		// staff already let in.
		if (!empty($who['cleared']))
			$only = array_diff($only === null ? SpamCheckerCore::$services : $only, array('sfs', 'abuseipdb', 'honeypot'));
		$type = $who['kind'] === 'signup' ? 'signup' : (in_array($who['kind'], array('post', 'blog', 'ad'), true) ? 'post' : '');
		$certain = $type === '' ? 0 : (int) SpamCheckerCore::setting($type . '_block', 0);
		foreach (SpamCheckerCore::$services as $id)
		{
			if (($only !== null && !in_array($id, $only, true)) || !self::ready($id) || self::paused($id))
				continue;
			// Anonymous posts stay on this server: every outside service would
			// learn who wrote them or from where.
			if ($id === 'own')
			{
				$found[$id] = self::own($who);
				// Refused already: no need to ask, tell or pay anybody.
				if ($certain > 0 && SpamCheckerCore::combine($found) >= $certain)
					return $found;
			}
			elseif ($who['anonymous'] || $id === 'ai')
				continue;
			elseif ($id === 'honeypot')
			{
				if ($r = self::honeypot($who))
					$found[$id] = $r;
			}
			elseif ($job = self::{'ask' . $id}($who))
			{
				// The same question again within a day has the same answer.
				if (!empty($job['cache']))
				{
					$keys[$id] = sha1($id . '|' . $job['cache']);
					if (($r = self::cached($keys[$id])) !== null)
					{
						$found[$id] = $r;
						continue;
					}
				}
				$jobs[$id] = $job;
			}
		}

		foreach (self::fetch($jobs) as $id => $answer)
		{
			$r = is_array($answer) ? self::{'read' . $id}($answer, $who) : array('error' => $answer);
			self::health($id, isset($r['error']) ? $r['error'] : '', !empty($r['refused']));
			unset($r['refused']);
			if (isset($keys[$id]) && !isset($r['error']))
				self::remember($keys[$id], $r);
			$found[$id] = $r;
		}

		// The AI is slow and costs money, so it's asked last, and only while
		// there is still something to decide.
		if (($only === null || in_array('ai', $only, true)) && !$who['anonymous'] && $who['text'] !== '' && self::ready('ai') && !self::paused('ai')
			&& SpamCheckerCore::combine($found) < ((int) SpamCheckerCore::setting('post_hold', 50) ?: 50))
			$found['ai'] = self::ai($who);

		$order = array_flip(SpamCheckerCore::$services);
		uksort($found, function ($a, $b) use ($order)
		{
			return $order[$a] - $order[$b];
		});

		return $found;
	}

	/** BBCode off, links kept. */
	public static function plain($text)
	{
		$text = preg_replace('~\[(?:url|iurl|img|ftp)=?([^\]]*)\]~i', ' $1 ', (string) $text);
		$text = preg_replace('~\[/?[a-z*][^\]]*\]~i', ' ', $text);

		return trim(preg_replace('~[ \t]+~', ' ', un_htmlspecialchars(preg_replace('~<br\s*/?' . '>~i', "\n", $text))));
	}

	/* --------------------------------------------------------------------
	 * Our own checks. They cost nothing and send nothing.
	 * ------------------------------------------------------------------ */

	private static function own(array $who)
	{
		global $smcFunc;

		$why = array();
		$risks = array();
		$add = function ($risk, array $reason) use (&$why, &$risks)
		{
			$risks[] = $risk;
			$why[] = $reason;
		};

		$known = !empty($who['cleared']);
		if (!empty($who['trap']))
			$add(80, array('own_trap'));

		// Staff called it spam before.
		$where = $params = array();
		if ($who['hash'] !== '')
		{
			$where[] = 'text_hash = {string:hash}';
			$params['hash'] = $who['hash'];
		}
		if ($who['email'] !== '' && !$known)
		{
			$where[] = ($smcFunc['db_case_sensitive'] ? 'LOWER(email)' : 'email') . ' = {string:email}';
			$params['email'] = $smcFunc['strtolower']($smcFunc['htmlspecialchars']($who['email'], ENT_QUOTES));
		}
		// Local addresses are usually a proxy in front of the forum, and then
		// everybody has the same one.
		if (!$known && filter_var($who['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
		{
			$where[] = 'ip = {inet:ip}';
			$params['ip'] = $who['ip'];
		}
		if ($where)
		{
			$request = $smcFunc['db_query']('', '
				SELECT text_hash, email
				FROM {db_prefix}scp_log
				WHERE status = {string:spam}
					AND (' . implode(' OR ', $where) . ')
				LIMIT 20',
				$params + array('spam' => 'spam')
			);
			$hit = array();
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$hit[$who['hash'] !== '' && $row['text_hash'] === $who['hash'] ? 'text' : (isset($params['email']) && strcasecmp($row['email'], $params['email']) === 0 ? 'email' : 'ip')] = true;
			$smcFunc['db_free_result']($request);
			if (isset($hit['text']))
				$add(95, array('own_text'));
			if (isset($hit['email']))
				$add(90, array('own_email'));
			if (isset($hit['ip']))
				// Many people can share one address, so this isn't enough on
				// its own.
				$add(40, array('own_ip'));
		}

		if (!$known && $who['email'] !== '' && strpos($who['email'], '@') !== false)
		{
			$domain = $smcFunc['strtolower'](substr($who['email'], strrpos($who['email'], '@') + 1));
			if (array_intersect(SpamCheckerCore::parents($domain), self::throwaway()))
				$add(60, array('own_domain', $domain));
		}

		if ($who['kind'] === 'signup' && filter_var($who['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
		{
			$request = $smcFunc['db_query']('', '
				SELECT COUNT(DISTINCT email)
				FROM {db_prefix}scp_log
				WHERE kind = {string:signup}
					AND ip = {inet:ip}
					AND email != {string:email}
					AND log_time > {int:since}',
				array('signup' => 'signup', 'ip' => $who['ip'], 'email' => $smcFunc['htmlspecialchars']($who['email'], ENT_QUOTES), 'since' => time() - 86400)
			);
			list ($n) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			if ($n >= 2)
				$add(min(70, 15 * $n), array('own_many', (int) $n));
		}

		if ($who['text'] !== '')
		{
			$links = count(self::hosts($who['subject'] . ' ' . $who['text']));
			if ($links)
				$add(min(45, 15 * $links), array('own_links', $links));

			$words = self::unwanted($who['subject'] . ' ' . $who['text']);
			if ($words)
				$add(min(90, 40 + 20 * count($words)), array('own_words', implode(', ', array_slice($words, 0, 5))));
		}

		if (!empty($who['edit']))
			$why[] = array('own_edit');

		$clean = 1.0;
		foreach ($risks as $risk)
			$clean *= 1 - $risk / 100;

		return array('risk' => (int) round(100 * (1 - $clean)), 'why' => $why);
	}

	/** Other sites that a text links to. Links to this forum are fine. */
	public static function hosts($text)
	{
		$bare = function ($host)
		{
			return preg_replace('~^www\.~', '', strtolower($host));
		};
		preg_match_all('~(?:(?:https?|s?ftps?)://(?:www\.)?|\bwww\.|(?<![\w:/])//(?=[^\s/]*\.\w))([^\s/<>"\'\]?#]+)~i', $text, $m);

		return array_values(array_diff(array_unique(array_map($bare, $m[1])), array($bare((string) parse_url($GLOBALS['boardurl'], PHP_URL_HOST)))));
	}

	/** Words from the admin's list that are in a text. */
	public static function unwanted($text)
	{
		$words = array();
		// Invisible characters in the middle of a word would hide it. SMF turns
		// some of them into U+FFFD.
		$hidden = '~[\x{AD}\x{200B}-\x{200F}\x{2060}\x{FEFF}\x{FFFD}]+~u';
		$text = preg_replace($hidden, '', $GLOBALS['smcFunc']['strtolower']($text));
		foreach (array_filter(preg_replace($hidden, '', self::lines('words')), 'strlen') as $word)
			if (preg_match('~(?<![\p{L}\p{N}])' . preg_quote($word, '~') . '(?![\p{L}\p{N}])~u', $text))
				$words[] = $word;

		return $words;
	}

	/** A setting with one thing on each line, in lower case. */
	private static function lines($key)
	{
		global $smcFunc;

		return array_filter(array_map('trim', explode("\n", $smcFunc['strtolower'](un_htmlspecialchars((string) SpamCheckerCore::setting($key, ''))))), 'strlen');
	}

	private static function throwaway()
	{
		return array_merge(array(
			'10minutemail.com', 'dispostable.com', 'fakeinbox.com', 'getnada.com', 'guerrillamail.com', 'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org', 'mailcatch.com',
			'maildrop.cc', 'mailinator.com', 'mailnesia.com', 'mintemail.com', 'mohmal.com', 'sharklasers.com', 'spam4.me', 'temp-mail.org', 'tempail.com', 'tempmail.net', 'throwawaymail.com',
			'trashmail.com', 'yopmail.com', 'yopmail.fr', 'yopmail.net',
		), self::lines('domains'));
	}

	/* --------------------------------------------------------------------
	 * Stop Forum Spam
	 * ------------------------------------------------------------------ */

	private static function askSfs(array $who)
	{
		$q = array();
		if ($who['ip'] !== '')
			$q['ip'] = $who['ip'];
		if ($who['email'] !== '')
			$q[SpamCheckerCore::setting('hash_email', 0) ? 'emailhash' : 'email'] = SpamCheckerCore::setting('hash_email', 0) ? md5(strtolower($who['email'])) : $who['email'];
		if ($who['name'] !== '')
			$q['username'] = $who['name'];
		if (!$q)
			return null;

		return array('url' => 'https://api.stopforumspam.org/api', 'post' => self::query($q + array('json' => '1', 'confidence' => '1')), 'cache' => implode('|', $q));
	}

	private static function readSfs(array $a, array $who)
	{
		$d = json_decode($a['body'], true);
		if (!is_array($d) || empty($d['success']))
			return array('error' => is_array($d) && isset($d['error']) && is_string($d['error']) ? $d['error'] : 'HTTP ' . $a['status']);

		$d = array_change_key_case($d);
		$risk = 0;
		$why = array();
		foreach (array('ip' => 'ip', 'email' => 'email', 'emailhash' => 'email', 'username' => 'name') as $field => $what)
		{
			// One value can come back as a list of one.
			$f = isset($d[$field]) && is_array($d[$field]) ? $d[$field] : array();
			$f = isset($f[0]) && is_array($f[0]) ? $f[0] : $f;
			if (empty($f['appears']))
				continue;
			$sure = isset($f['confidence']) ? (float) $f['confidence'] : 0;
			$times = isset($f['frequency']) ? (int) $f['frequency'] : 0;
			// Plenty of innocent people share a name with a spammer, so on its
			// own that proves little.
			$risk = max($risk, $what === 'name' ? $sure * 0.3 : $sure);
			// 255 is how this service marks an address that's on its blacklist.
			$why[] = $times === 255 ? array('sfs_black_' . $what) : array('sfs_' . $what, $times, round($sure));
		}

		return array('risk' => (int) round($risk), 'why' => $why);
	}

	/* --------------------------------------------------------------------
	 * CleanTalk
	 * ------------------------------------------------------------------ */

	private static function askCleantalk(array $who)
	{
		if ($who['email'] === '' && $who['ip'] === '')
			return null;

		$q = array(
			'method_name' => $who['text'] !== '' ? 'check_message' : 'check_newuser', 'auth_key' => self::key('cleantalk'), 'agent' => 'php-api',
			'sender_email' => $who['email'], 'sender_nickname' => $who['name'], 'sender_ip' => $who['ip'],
			// Their documentation asks for these two values when their own
			// script isn't on the page.
			'js_on' => 1, 'submit_time' => 12,
		);
		if ($who['text'] !== '')
			$q['message'] = mb_substr($who['subject'] . "\n\n" . $who['text'], 0, 20000, 'UTF-8');
		if (self::live($who))
			$q['sender_info'] = json_encode(array('REFFERRER' => self::server('HTTP_REFERER'), 'USER_AGENT' => self::server('HTTP_USER_AGENT')));

		return array('url' => 'https://moderate.cleantalk.org/api2.0', 'post' => json_encode($q, JSON_INVALID_UTF8_SUBSTITUTE), 'headers' => array('Content-Type: application/json'));
	}

	private static function readCleantalk(array $a, array $who)
	{
		$d = json_decode($a['body'], true);
		if (!is_array($d) || !isset($d['allow']))
			return array('error' => 'HTTP ' . $a['status']);

		$codes = isset($d['codes']) && is_string($d['codes']) ? preg_split('~\s+~', trim($d['codes']), -1, PREG_SPLIT_NO_EMPTY) : array();
		// A wrong key or an ended trial also says "allow", which is not the
		// same as "clean".
		if ($bad = array_intersect($codes, array('KEY_NOT_FOUND', 'SERVICE_DISABLED', 'TRIAL_EXPIRED')))
			return array('error' => implode(' ', $bad), 'refused' => true);

		$r = $d['allow'] ? array('risk' => 0, 'why' => array()) : array('risk' => 95, 'why' => array(array('cleantalk', implode(', ', array_slice($codes, 0, 6)))));
		if (isset($d['id']) && is_string($d['id']) && preg_match('~^[a-f0-9]{8,64}$~i', $d['id']))
			$r['id'] = $d['id'];

		return $r;
	}

	/* --------------------------------------------------------------------
	 * Akismet
	 * ------------------------------------------------------------------ */

	private static function askAkismet(array $who)
	{
		if ($who['ip'] === '')
			return null;

		return array('url' => 'https://rest.akismet.com/1.1/comment-check', 'post' => self::query(self::akismetData($who)));
	}

	private static function akismetData(array $who)
	{
		global $boardurl, $context;

		$q = array(
			'api_key' => self::key('akismet'), 'blog' => $boardurl, 'user_ip' => $who['ip'], 'comment_type' => $who['text'] === '' ? 'signup' : (!empty($who['new_topic']) ? 'forum-post' : 'reply'),
			'comment_author' => $who['name'], 'comment_author_email' => $who['email'], 'blog_charset' => empty($context['character_set']) ? 'UTF-8' : $context['character_set'],
		);
		if ($who['text'] !== '')
			$q['comment_content'] = trim($who['subject'] . "\n\n" . $who['text']);
		if (self::live($who))
			$q += array('user_agent' => self::server('HTTP_USER_AGENT'), 'referrer' => self::server('HTTP_REFERER'));

		return $q;
	}

	private static function readAkismet(array $a, array $who)
	{
		$body = trim($a['body']);
		if ($body === 'false')
			return array('risk' => 0, 'why' => array());
		if ($body === 'true')
		{
			$sure = isset($a['headers']['x-akismet-pro-tip']) && $a['headers']['x-akismet-pro-tip'] === 'discard';
			return array('risk' => $sure ? 100 : 90, 'why' => array(array($sure ? 'akismet_sure' : 'akismet')));
		}

		// Errors come with status 200 too, so only the text tells.
		return array('error' => isset($a['headers']['x-akismet-debug-help']) ? $a['headers']['x-akismet-debug-help'] : ($body !== '' && strlen($body) < 100 ? $body : 'HTTP ' . $a['status']), 'refused' => $body === 'invalid');
	}

	/* --------------------------------------------------------------------
	 * AbuseIPDB
	 * ------------------------------------------------------------------ */

	private static function askAbuseipdb(array $who)
	{
		if ($who['ip'] === '' || !filter_var($who['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
			return null;

		return array(
			'url' => 'https://api.abuseipdb.com/api/v2/check?' . self::query(array('ipAddress' => $who['ip'], 'maxAgeInDays' => 90)),
			'headers' => array('Key: ' . self::key('abuseipdb'), 'Accept: application/json'), 'cache' => $who['ip'],
		);
	}

	private static function readAbuseipdb(array $a, array $who)
	{
		$d = json_decode($a['body'], true);
		if ($a['status'] !== 200 || !isset($d['data']['abuseConfidenceScore']))
			return array('error' => isset($d['errors'][0]['detail']) && is_string($d['errors'][0]['detail']) ? $d['errors'][0]['detail'] : 'HTTP ' . $a['status'], 'refused' => in_array($a['status'], array(401, 429), true));

		$d = $d['data'];
		$risk = empty($d['isWhitelisted']) ? (int) $d['abuseConfidenceScore'] : 0;

		return array('risk' => $risk, 'why' => $risk ? array(array('abuseipdb', isset($d['totalReports']) ? (int) $d['totalReports'] : 0, $risk)) : array());
	}

	/* --------------------------------------------------------------------
	 * Project Honey Pot: answers over DNS, and only knows IPv4
	 * ------------------------------------------------------------------ */

	private static function honeypot(array $who)
	{
		$key = self::key('honeypot');
		if (!filter_var($who['ip'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) || !preg_match('~^[a-z]{12}$~D', $key))
			return null;

		$cache = sha1('honeypot|' . $who['ip']);
		if (($r = self::cached($cache)) !== null)
			return $r;

		$start = microtime(true);
		$name = $key . '.' . implode('.', array_reverse(explode('.', $who['ip']))) . '.dnsbl.httpbl.org';
		$answer = gethostbyname($name);
		// PHP can't put a limit on this, so a slow name server gets a rest
		// instead.
		self::health('honeypot', microtime(true) - $start > 3 ? 'DNS' : '');

		$r = array('risk' => 0, 'why' => array());
		if ($answer !== $name)
		{
			$o = array_map('intval', explode('.', $answer));
			if (count($o) !== 4 || $o[0] !== 127)
				return array('error' => 'DNS ' . $answer);
			// Type 0 is a search engine.
			if ($o[3] > 0)
			{
				$risk = min(90, $o[2] + ($o[3] & 4 ? 30 : 0));
				$r = array('risk' => (int) round($o[1] > 90 ? $risk / 2 : $risk), 'why' => array(array($o[3] & 4 ? 'honeypot_spam' : 'honeypot', $o[2], $o[1])));
			}
		}
		self::remember($cache, $r);

		return $r;
	}

	/* --------------------------------------------------------------------
	 * AI Assistant: uses that mod's own provider, rules and daily limit
	 * ------------------------------------------------------------------ */

	private static function ai(array $who)
	{
		global $sourcedir;

		// It already screens new members' posts by itself: don't pay for the
		// same answer twice.
		if (!empty($GLOBALS['modSettings']['aiassist_autoscreen']) && !empty($GLOBALS['modSettings']['postmod_active']) && $who['kind'] === 'post')
			return array('risk' => 0, 'why' => array(array('ai_own')));

		if (!class_exists('AIAssistant', false))
			require_once($sourcedir . '/AIAssistant.php');
		try
		{
			$v = AIAssistant::moderate($who['subject'], $who['text'], 'autoscreen', (int) $who['topic'], 0);
		}
		catch (Throwable $e)
		{
			self::health('ai', $e->getMessage());
			return array('error' => $e->getMessage());
		}
		self::health('ai', '');

		// It judges all of the forum's rules. Being rude is a job for
		// moderators, not for a spam checker.
		$spam = (bool) preg_grep('~spam|scam|advert|promot|phish|fraud~i', $v['categories']);
		if ($v['verdict'] === 'ok' || !$spam)
			return array('risk' => 0, 'why' => array());
		$risk = $v['verdict'] === 'violation' ? $v['confidence'] : (int) round($v['confidence'] / 2);

		return array('risk' => $risk, 'why' => array(array('ai', $v['reason'] !== '' ? $v['reason'] : implode(', ', $v['categories']))));
	}

	/* --------------------------------------------------------------------
	 * Reporting back
	 * ------------------------------------------------------------------ */

	/** What staff decided, to the services that asked to know. */
	public static function feedback(array $e, $spam)
	{
		$name = un_htmlspecialchars($e['name']);
		$email = un_htmlspecialchars($e['email']);
		$jobs = array();

		// Only real people's real details: a report about somebody innocent is
		// hard to take back.
		if ($spam && SpamCheckerCore::service('sfs')['on'] && ($key = self::key('sfs')) !== '' && $e['ip'] !== '' && $email !== '' && $name !== '')
			$jobs['sfs'] = array('url' => 'https://www.stopforumspam.com/add', 'post' => self::query(array(
				'username' => $name, 'ip_addr' => $e['ip'], 'email' => $email, 'evidence' => mb_substr(un_htmlspecialchars($e['excerpt']), 0, 500, 'UTF-8'), 'api_key' => $key,
			)));

		if (self::ready('akismet') && isset($e['found']['akismet']['risk']) && $e['ip'] !== '')
			$jobs['akismet'] = array('url' => 'https://rest.akismet.com/1.1/' . ($spam ? 'submit-spam' : 'submit-ham'), 'post' => self::query(self::akismetData(array(
				'kind' => 'manual', 'ip' => $e['ip'], 'name' => $name, 'email' => $email, 'subject' => un_htmlspecialchars($e['title']), 'text' => un_htmlspecialchars($e['excerpt']), 'new_topic' => false,
			))));

		if (self::ready('cleantalk') && !empty($e['found']['cleantalk']['id']))
			$jobs['cleantalk'] = array('url' => 'https://moderate.cleantalk.org/api3.0/send_feedback', 'headers' => array('Content-Type: application/json'), 'post' => json_encode(array(
				'method_name' => 'send_feedback', 'auth_key' => self::key('cleantalk'), 'feedback' => $e['found']['cleantalk']['id'] . ':' . ($spam ? 0 : 1),
			)));

		self::fetch($jobs);
	}

	/** Is this key any good? Returns '' or what's wrong. */
	public static function test($id)
	{
		global $boardurl;

		if ($id === 'akismet')
		{
			$a = self::fetch(array('t' => array('url' => 'https://rest.akismet.com/1.1/verify-key', 'post' => self::query(array('api_key' => self::key('akismet'), 'blog' => $boardurl)))))['t'];
			$r = !is_array($a) ? array('error' => $a) : (trim($a['body']) === 'valid' ? array() : array('error' => trim(substr($a['body'], 0, 100)) ?: 'HTTP ' . $a['status']));
		}
		elseif ($id === 'honeypot')
		{
			if (!preg_match('~^[a-z]{12}$~D', self::key('honeypot')))
				return 'KEY';
			// Their own test address always answers with itself.
			$r = gethostbyname(self::key('honeypot') . '.1.80.1.127.dnsbl.httpbl.org') === '127.1.80.1' ? array() : array('error' => 'DNS');
		}
		else
		{
			// Addresses set aside for examples: nobody's details are sent.
			$who = array('kind' => 'test', 'ip' => $id === 'abuseipdb' ? '1.1.1.1' : '192.0.2.1', 'email' => 'test@example.com', 'name' => 'test', 'subject' => '', 'text' => '', 'new_topic' => false);
			$job = self::{'ask' . $id}($who);
			$a = self::fetch(array('t' => $job))['t'];
			$r = is_array($a) ? self::{'read' . $id}($a, $who) : array('error' => $a);
		}
		$error = isset($r['error']) ? $r['error'] : '';
		if ($error === '')
			self::health($id, '');

		return $error;
	}

	/* --------------------------------------------------------------------
	 * Plumbing
	 * ------------------------------------------------------------------ */

	/**
	 * Is this about the visitor whose request we're handling? Only then their
	 * browser belongs in it.
	 */
	private static function live(array $who)
	{
		return in_array($who['kind'], array('signup', 'post', 'pm', 'profile', 'blog', 'ad'), true);
	}

	private static function server($key)
	{
		return isset($_SERVER[$key]) ? substr(un_htmlspecialchars((string) $_SERVER[$key]), 0, 500) : '';
	}

	/**
	 * SMF sets PHP's separator to &amp; for its own links, which no service
	 * would understand.
	 */
	private static function query(array $values)
	{
		return http_build_query($values, '', '&');
	}

	/**
	 * Several questions at once. Returns key => array(status, headers, body),
	 * or key => text when it failed.
	 */
	private static function fetch(array $jobs)
	{
		if (!$jobs)
			return array();
		if (!function_exists('curl_multi_init'))
			return array_fill_keys(array_keys($jobs), 'cURL');

		$multi = curl_multi_init();
		$run = $out = array();
		foreach ($jobs as $id => $job)
		{
			$r = new stdClass;
			$r->body = '';
			$r->headers = array();
			$r->curl = curl_init($job['url']);
			$options = array(
				CURLOPT_FOLLOWLOCATION => false, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => self::SECONDS, CURLOPT_SSL_VERIFYPEER => true, CURLOPT_SSL_VERIFYHOST => 2,
				CURLOPT_USERAGENT => 'SMF/2.1 | SpamCheckerPro/' . SpamCheckerPro::VERSION, CURLOPT_HTTPHEADER => isset($job['headers']) ? $job['headers'] : array(),
				CURLOPT_HEADERFUNCTION => function ($c, $line) use ($r)
				{
					if (strpos($line, ':') !== false)
					{
						list ($k, $v) = explode(':', $line, 2);
						$r->headers[strtolower(trim($k))] = trim($v);
					}
					return strlen($line);
				},
				CURLOPT_WRITEFUNCTION => function ($c, $chunk) use ($r)
				{
					$r->body .= $chunk;
					return strlen($r->body) > 262144 ? 0 : strlen($chunk);
				},
			);
			if (defined('CURLPROTO_HTTPS'))
				$options[CURLOPT_PROTOCOLS] = CURLPROTO_HTTPS;
			if (isset($job['post']))
				$options += array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $job['post']);
			curl_setopt_array($r->curl, $options);
			curl_multi_add_handle($multi, $r->curl);
			$run[$id] = $r;
			$out[$id] = 'timeout';
		}

		$end = microtime(true) + self::SECONDS + 1;
		do
		{
			curl_multi_exec($multi, $active);
			while ($info = curl_multi_info_read($multi))
				foreach ($run as $id => $r)
					if ($r->curl === $info['handle'])
						$out[$id] = $info['result'] === CURLE_OK ? array('status' => (int) curl_getinfo($r->curl, CURLINFO_HTTP_CODE), 'headers' => $r->headers, 'body' => $r->body) : (curl_error($r->curl) ?: 'cURL ' . $info['result']);
			if ($active && curl_multi_select($multi, 0.2) === -1)
				usleep(20000);
		}
		while ($active && microtime(true) < $end);

		foreach ($run as $r)
			curl_multi_remove_handle($multi, $r->curl);

		return $out;
	}

	private static function cached($key)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT answer
			FROM {db_prefix}scp_cache
			WHERE cache_key = {string:key}
				AND expires > {int:now}',
			array('key' => $key, 'now' => time())
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$data = $row ? json_decode($row[0], true) : null;

		return is_array($data) ? $data : null;
	}

	private static function remember($key, array $r)
	{
		global $smcFunc;

		$smcFunc['db_insert']('replace',
			'{db_prefix}scp_cache',
			array('cache_key' => 'string-40', 'answer' => 'string', 'expires' => 'int'),
			array($key, $smcFunc['json_encode']($r), time() + 86400),
			array('cache_key')
		);
	}

	/** service => array(failures in a row, paused until, last problem) */
	public static function problems()
	{
		$p = json_decode((string) SpamCheckerCore::setting('problems', '{}'), true);

		return is_array($p) ? $p : array();
	}

	private static function paused($id)
	{
		$p = self::problems();

		return isset($p[$id][1]) && $p[$id][1] > time();
	}

	/**
	 * After three failures in a row, or a refused key, a service gets a rest
	 * so that nobody has to wait for it.
	 */
	private static function health($id, $error, $refused = false)
	{
		$p = self::problems();
		if ($error === '')
		{
			if (!isset($p[$id]))
				return;
			unset($p[$id]);
		}
		else
		{
			$n = (isset($p[$id][0]) ? (int) $p[$id][0] : 0) + 1;
			$p[$id] = array($n, $refused ? time() + 3600 : ($n >= 3 ? time() + 600 : 0), mb_substr($error, 0, 200, 'UTF-8'));
		}
		updateSettings(array('scp_problems' => json_encode($p, JSON_FORCE_OBJECT | JSON_INVALID_UTF8_SUBSTITUTE)));
	}

	/* ---------- Keys: encrypted in the database ---------- */

	private static function key($id)
	{
		return self::unlock(SpamCheckerCore::service($id)['key']);
	}

	public static function lock($plain)
	{
		if ($plain === '' || !function_exists('openssl_encrypt'))
			return '';
		$iv = random_bytes(12);
		$cipher = openssl_encrypt($plain, 'aes-256-gcm', hash('sha256', 'scp|' . get_auth_secret(), true), OPENSSL_RAW_DATA, $iv, $tag);

		return $cipher === false ? '' : base64_encode($iv . $tag . $cipher);
	}

	private static function unlock($stored)
	{
		$raw = base64_decode($stored, true);
		if ($raw === false || strlen($raw) < 29 || !function_exists('openssl_decrypt'))
			return '';

		return (string) openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', 'scp|' . get_auth_secret(), true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
	}
}
