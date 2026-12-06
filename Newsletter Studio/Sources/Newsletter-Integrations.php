<?php

/**
 * Newsletter Studio for SMF 2.1 - BoredSkull ecosystem integrations
 *
 * Every integration is optional, detected at runtime and switchable in
 * Admin > Configuration > Newsletter Studio > Integrations. A companion mod
 * that isn't installed (or is switched off) is simply skipped, and every
 * query against another mod's tables uses db_error_skip, so a different
 * schema hides a feature rather than breaking a send.
 *
 *  - Clubs: audiences by club membership
 *  - Trust Levels: audiences by minimum trust level
 *  - Media Gallery: {block:gallery} with the latest public uploads
 *  - Questions & Answers: {block:questions} with open or popular questions
 *  - Community Digest: a "Latest newsletter" digest section
 *  - AI Assistant: subject lines, preheaders and drafting help
 *  - Activity Stream: an integrate_newsletter_sent hook for posting issues
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class NewsletterIntegrations
{
	/**
	 * Names used to talk to companion mods. Adjust here if a build differs.
	 */
	public static $map = array(
		'clubs' => array('class' => 'Clubs', 'file' => 'Clubs.php', 'setting' => 'clubs_enabled', 'table' => 'clubs', 'name_col' => 'name', 'members' => 'club_members'),
		'trust' => array('class' => 'TrustLevels', 'file' => 'TrustLevels.php', 'setting' => 'tl_enabled', 'table' => 'trust_members', 'level_col' => 'level'),
		'gallery' => array('class' => 'MediaGallery', 'file' => 'MediaGallery.php', 'setting' => 'mg_enabled', 'media' => 'mg_media', 'albums' => 'mg_albums', 'thumb' => 'action=media;sa=file;id=%d;size=thumb', 'view' => 'action=media;sa=view;id=%d'),
		'qa' => array('class' => 'QuestionsAnswers', 'file' => 'QuestionsAnswers.php', 'setting' => 'qa_enabled', 'table' => 'qa_topics', 'scores' => 'qa_scores'),
		'digest' => array('class' => 'CommunityDigest', 'file' => 'CommunityDigest.php', 'setting' => 'cd_enabled'),
		'ai' => array('class' => 'AIAssistant', 'file' => 'AIAssistant.php', 'setting' => 'aiassist_enabled'),
		'activity' => array('class' => 'ActivityStream', 'file' => 'ActivityStream.php', 'setting' => 'as_enabled'),
	);

	protected static $status = array();

	/* ------------------------------------------------------------------
	 * Detection
	 * ---------------------------------------------------------------- */

	public static function installed($key)
	{
		global $sourcedir, $modSettings;

		if (isset(self::$status[$key]))
			return self::$status[$key];
		if (!isset(self::$map[$key]))
			return self::$status[$key] = false;

		$m = self::$map[$key];
		$found = class_exists($m['class'], false);
		if (!$found && file_exists($sourcedir . '/' . $m['file']))
		{
			require_once($sourcedir . '/' . $m['file']);
			$found = class_exists($m['class'], false);
		}

		// A companion mod with its own on/off switch must be on.
		if ($found && !empty($m['setting']) && isset($modSettings[$m['setting']]) && empty($modSettings[$m['setting']]))
			$found = false;

		return self::$status[$key] = $found;
	}

	/**
	 * Installed and switched on here.
	 */
	public static function active($key)
	{
		return self::installed($key) && Newsletter::setting('nl_int_' . $key, 1);
	}

	public static function statusList()
	{
		$out = array();
		foreach (array_keys(self::$map) as $k)
			$out[$k] = array('installed' => self::installed($k), 'enabled' => (bool) Newsletter::setting('nl_int_' . $k, 1));
		return $out;
	}

	public static function reset()
	{
		self::$status = array();
	}

	/* ------------------------------------------------------------------
	 * Audiences
	 * ---------------------------------------------------------------- */

	public static function memberConditions(array $a, array &$params)
	{
		$where = array();

		if (!empty($a['clubs']))
		{
			if (self::active('clubs'))
			{
				$m = self::$map['clubs'];
				$where[] = 'mem.id_member IN (SELECT ncm.id_member FROM {db_prefix}' . $m['members'] . ' AS ncm WHERE ncm.id_club IN ({array_int:nl_clubs}))';
				$params['nl_clubs'] = $a['clubs'];
			}
			else
				// The audience asked for clubs we can't check: send to nobody rather than everybody.
				$where[] = '1 = 0';
		}

		if ($a['trust_min'] !== '' && $a['trust_min'] > 0)
		{
			if (self::active('trust'))
			{
				$m = self::$map['trust'];
				$where[] = 'mem.id_member IN (SELECT ntl.id_member FROM {db_prefix}' . $m['table'] . ' AS ntl WHERE ntl.' . $m['level_col'] . ' >= {int:nl_trust})';
				$params['nl_trust'] = $a['trust_min'];
			}
			else
				$where[] = '1 = 0';
		}

		return $where;
	}

	public static function clubs()
	{
		global $smcFunc;

		if (!self::active('clubs'))
			return array();

		$m = self::$map['clubs'];
		$request = $smcFunc['db_query']('', '
			SELECT c.id_club, c.' . $m['name_col'] . ' AS name, (SELECT COUNT(*) FROM {db_prefix}' . $m['members'] . ' AS cm WHERE cm.id_club = c.id_club) AS members
			FROM {db_prefix}' . $m['table'] . ' AS c
			ORDER BY c.' . $m['name_col'],
			array('db_error_skip' => true)
		);
		if ($request === false)
			return array();

		$out = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$out[(int) $row['id_club']] = array('id' => (int) $row['id_club'], 'name' => $row['name'], 'members' => (int) $row['members']);
		$smcFunc['db_free_result']($request);

		return $out;
	}

	public static function trustLevels()
	{
		if (!self::active('trust'))
			return array();

		$names = array();
		if (method_exists('TrustLevels', 'levels'))
		{
			try
			{
				foreach ((array) TrustLevels::levels() as $i => $l)
					$names[(int) $i] = is_array($l) && isset($l['name']) ? $l['name'] : (string) $i;
			}
			catch (Throwable $e)
			{
				$names = array();
			}
		}
		if (empty($names))
			for ($i = 0; $i <= 4; $i++)
				$names[$i] = (string) $i;

		return $names;
	}

	/* ------------------------------------------------------------------
	 * Content blocks
	 * ---------------------------------------------------------------- */

	public static function blocks()
	{
		$blocks = array();
		if (self::active('gallery'))
			$blocks['gallery'] = array(__CLASS__, 'blockGallery');
		if (self::active('qa'))
			$blocks['questions'] = array(__CLASS__, 'blockQuestions');
		return $blocks;
	}

	/**
	 * Latest approved uploads from albums anyone can see (public albums that
	 * aren't club albums and don't sit inside a private parent).
	 */
	public static function blockGallery($n)
	{
		global $smcFunc, $scripturl, $txt;

		if (!Newsletter::setting('allow_guestAccess', 0))
			return '';
		$m = self::$map['gallery'];
		$request = $smcFunc['db_query']('', '
			SELECT md.id_media, md.title
			FROM {db_prefix}' . $m['media'] . ' AS md
				INNER JOIN {db_prefix}' . $m['albums'] . ' AS a ON (a.id_album = md.id_album)
				LEFT JOIN {db_prefix}' . $m['albums'] . ' AS p ON (p.id_album = a.id_parent)
			WHERE md.approved = {int:yes}
				AND a.privacy = {int:public}
				AND a.id_club = {int:zero}
				AND (a.id_parent = {int:zero} OR (p.privacy = {int:public} AND p.id_club = {int:zero} AND p.id_parent = {int:zero}))
			ORDER BY md.id_media DESC
			LIMIT {int:n}',
			array('yes' => 1, 'public' => 0, 'zero' => 0, 'n' => min(12, $n), 'db_error_skip' => true)
		);
		if ($request === false)
			return '';

		$cells = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$href = $scripturl . '?' . sprintf($m['view'], $row['id_media']);
			$img = $scripturl . '?' . sprintf($m['thumb'], $row['id_media']);
			$cells[] = '<td width="33%" valign="top" style="padding:4px;"><a href="' . Newsletter::esc($href) . '" style="text-decoration:none;color:#1f3b52;"><img src="' . Newsletter::esc($img) . '" alt="" width="180" style="display:block;width:100%;max-width:180px;height:auto;border-radius:6px;border:0;"><div style="font-size:12px;margin-top:4px;">' . Newsletter::esc(un_htmlspecialchars($row['title'])) . '</div></a></td>';
		}
		$smcFunc['db_free_result']($request);

		if (empty($cells))
			return '';

		$rows = '';
		foreach (array_chunk($cells, 3) as $chunk)
			$rows .= '<tr>' . implode('', $chunk) . str_repeat('<td width="33%"></td>', 3 - count($chunk)) . '</tr>';

		loadLanguage('Newsletter');
		return NewsletterSender::blockHeading($txt['nl_block_gallery']) . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">' . $rows . '</table>';
	}

	public static function blockQuestions($n)
	{
		global $smcFunc, $scripturl, $txt;

		$boards = NewsletterSender::guestBoards();
		if (empty($boards))
			return '';

		$m = self::$map['qa'];
		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, t.num_replies, m.subject, m.body, q.solved,
				COALESCE((SELECT SUM(sc.score) FROM {db_prefix}' . $m['scores'] . ' AS sc WHERE sc.id_topic = t.id_topic), 0) AS score
			FROM {db_prefix}' . $m['table'] . ' AS q
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = q.id_topic)
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			WHERE t.id_board IN ({array_int:boards})
				AND t.approved = {int:yes}
				AND m.poster_time >= {int:since}
			ORDER BY q.solved ASC, t.num_replies DESC, t.id_topic DESC
			LIMIT {int:n}',
			array('boards' => $boards, 'yes' => 1, 'since' => time() - 30 * 86400, 'n' => $n, 'db_error_skip' => true)
		);
		if ($request === false)
			return '';

		loadLanguage('Newsletter');
		$out = '';
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			if (function_exists('censorText'))
				censorText($row['subject']);
			$out .= NewsletterSender::blockItem(
				$row['subject'] . ' <span style="font-size:11px;font-weight:normal;background:' . ($row['solved'] ? '#e4f4e0;color:#2d6a1f' : '#fff1cc;color:#7a5a00') . ';border-radius:3px;padding:1px 6px;">' . ($row['solved'] ? $txt['nl_qa_solved'] : $txt['nl_qa_open']) . '</span>',
				$scripturl . '?topic=' . $row['id_topic'] . '.0',
				sprintf($txt['nl_qa_meta'], comma_format((int) $row['num_replies']), comma_format((int) $row['score'])),
				NewsletterSender::excerpt($row['body'], 140)
			);
		}
		$smcFunc['db_free_result']($request);

		return $out === '' ? '' : NewsletterSender::blockHeading($txt['nl_block_questions']) . $out;
	}

	/* ------------------------------------------------------------------
	 * Community Digest
	 * ---------------------------------------------------------------- */

	public static function hookDigestSections(&$builders, &$ctx)
	{
		if (!Newsletter::enabled() || !Newsletter::setting('nl_int_digest', 1) || !Newsletter::setting('nl_archive_enabled', 1))
			return;

		$builders['newsletter'] = array(__CLASS__, 'digestSection');
	}

	public static function digestSection(&$ctx)
	{
		global $smcFunc, $scripturl, $txt;

		loadLanguage('Newsletter');
		$since = isset($ctx['since']) ? (int) $ctx['since'] : time() - 7 * 86400;

		$request = $smcFunc['db_query']('', '
			SELECT id_campaign, subject, subject_b, ab_winner, finished
			FROM {db_prefix}nl_campaigns
			WHERE kind = {int:k} AND status = {int:sent} AND is_public = {int:yes} AND finished >= {int:since}
			ORDER BY finished DESC
			LIMIT 3',
			array('k' => Newsletter::KIND_CAMPAIGN, 'sent' => Newsletter::C_SENT, 'yes' => 1, 'since' => $since)
		);
		$lines = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$lines[] = array(
				'text' => Newsletter::esc((int) $row['ab_winner'] === 2 ? $row['subject_b'] : $row['subject']),
				'href' => $scripturl . '?action=newsletters;sa=view;id=' . $row['id_campaign'],
				'meta' => timeformat((int) $row['finished'], false),
			);
		$smcFunc['db_free_result']($request);

		return empty($lines) ? array() : array('title' => $txt['nl_digest_section'], 'lines' => $lines);
	}

	/* ------------------------------------------------------------------
	 * AI Assistant
	 * ---------------------------------------------------------------- */

	public static function aiAvailable()
	{
		return self::active('ai') && method_exists('AIAssistant', 'callAI') && method_exists('AIAssistant', 'resolveProvider');
	}

	/**
	 * @param string $task subjects|preheader|draft|improve
	 * @return array|string array of suggestions, or an error string key
	 */
	public static function aiSuggest($task, $subject, $body, $brief = '')
	{
		global $mbname, $smcFunc;

		if (!self::aiAvailable())
			return 'nl_err_ai_off';

		$plain = trim(preg_replace('~\s+~u', ' ', strip_tags(preg_replace('~\[/?[a-z\*][^\]]*\]|\{[a-z_:0-9]+\}~i', ' ', (string) $body))));
		$plain = $smcFunc['substr']($plain, 0, 4000);
		$forum = un_htmlspecialchars($mbname);

		switch ($task)
		{
			case 'subjects':
				$system = 'You write email subject lines for the newsletter of an online community called "' . $forum . '". Reply with JSON only: {"items": ["...", "...", "...", "...", "..."]}. Five options, each under 60 characters, varied in style (direct, curious, benefit-led, numbers, friendly). No clickbait, no ALL CAPS, at most one emoji across all five.';
				$user = 'Current subject: ' . $subject . "\n\nNewsletter text:\n" . $plain;
				break;
			case 'preheader':
				$system = 'You write the preview text (preheader) shown after the subject line in inboxes. Reply with JSON only: {"items": ["...", "...", "..."]}. Three options, 40 to 90 characters each, that add to the subject rather than repeat it.';
				$user = 'Subject: ' . $subject . "\n\nNewsletter text:\n" . $plain;
				break;
			case 'draft':
				$system = 'You draft community newsletters for "' . $forum . '". Write in a warm, plain, friendly British English tone. Use SMF BBCode only ([b], [i], [url=...], [list][li]...[/li][/list], [size=...]). Keep it under 350 words, with a short greeting using {first_name}, a few short sections, and a sign-off. Reply with JSON only: {"items": ["<the BBCode draft>"]}.';
				$user = 'Brief from the editor:' . "\n" . $smcFunc['substr']((string) $brief, 0, 3000);
				break;
			case 'improve':
				$system = 'You edit community newsletters. Tighten wording, fix spelling and grammar, keep the meaning, keep any {tags} and BBCode exactly as they are. Reply with JSON only: {"items": ["<the improved text>"]}.';
				$user = (string) $body;
				break;
			default:
				return 'nl_err_ai_failed';
		}

		try
		{
			$provider = AIAssistant::resolveProvider('newsletter');
			$result = AIAssistant::callAI('newsletter', $provider, $system, $user);
		}
		catch (Throwable $e)
		{
			return 'nl_err_ai_failed';
		}

		$text = isset($result['text']) ? (string) $result['text'] : '';
		if (!preg_match('~\{.*\}~s', $text, $m) || !is_array($data = json_decode($m[0], true)) || empty($data['items']) || !is_array($data['items']))
			return 'nl_err_ai_failed';

		$items = array();
		foreach ($data['items'] as $item)
			if (is_string($item) && trim($item) !== '')
				$items[] = $task === 'draft' || $task === 'improve' ? $smcFunc['substr'](trim($item), 0, 20000) : $smcFunc['substr'](trim(preg_replace('~[\r\n]+~', ' ', $item)), 0, 150);

		return empty($items) ? 'nl_err_ai_failed' : array_slice($items, 0, 5);
	}

	/* ------------------------------------------------------------------
	 * After a campaign finishes
	 * ---------------------------------------------------------------- */

	public static function campaignSent($c)
	{
		if (!$c || !$c['is_public'])
			return;

		// Activity Stream: if it offers a generic publish call, post the issue.
		if (self::active('activity') && method_exists('ActivityStream', 'publish'))
		{
			global $scripturl;
			try
			{
				ActivityStream::publish(array(
					'type' => 'newsletter',
					'id_member' => (int) $c['id_member'],
					'title' => $c['ab_winner'] === 2 ? $c['subject_b'] : $c['subject'],
					'href' => $scripturl . '?action=newsletters;sa=view;id=' . $c['id_campaign'],
					'time' => time(),
				));
			}
			catch (Throwable $e)
			{
			}
		}
	}
}
