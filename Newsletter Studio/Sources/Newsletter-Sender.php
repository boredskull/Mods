<?php

/**
 * Newsletter Studio for SMF 2.1 - audiences, rendering, queue and sending
 *
 * Everything here is safe to run from a scheduled task: nothing calls
 * parse_bbc() or needs a theme. A campaign's content is turned into HTML
 * when it is saved, and the rest happens with plain queries.
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

class NewsletterSender
{
	/** Merge tags available in subjects and bodies. */
	public static $mergeTags = array('name', 'first_name', 'email', 'forum_name', 'forum_url', 'date', 'unsubscribe_url', 'preferences_url', 'web_version_url');

	/** Content blocks: {block:name} or {block:name:count}. */
	public static $coreBlocks = array('topics', 'since_last_issue', 'unanswered', 'popular', 'events', 'members', 'stats');

	/* ------------------------------------------------------------------
	 * Campaign loading
	 * ---------------------------------------------------------------- */

	public static function campaign($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}nl_campaigns
			WHERE id_campaign = {int:id}',
			array('id' => (int) $id)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		return $row ? self::castCampaign($row) : null;
	}

	public static function castCampaign(array $row)
	{
		foreach (array('id_campaign', 'kind', 'id_automation', 'delay_hours', 'status', 'scheduled', 'started', 'finished', 'track_opens', 'track_clicks',
			'is_public', 'ab_percent', 'ab_hours', 'ab_winner', 'ab_decided', 'created', 'updated', 'id_member', 'num_total', 'num_sent', 'num_failed',
			'num_opens', 'num_clicks', 'num_unsubs', 'num_bounces') as $k)
			if (isset($row[$k]))
				$row[$k] = (int) $row[$k];

		$row['audience'] = self::decodeAudience(isset($row['audience']) ? $row['audience'] : '');
		return $row;
	}

	public static function defaultAudience()
	{
		return array(
			'lists' => array(),
			'members' => 0,
			'groups' => array(),
			'min_posts' => '',
			'max_posts' => '',
			'registered_days' => '',
			'active_days' => '',
			'inactive_days' => '',
			'language' => '',
			'clubs' => array(),
			'trust_min' => '',
			'respect_announce' => 1,
			'skip_unengaged' => 0,
			// Resend: only people who were sent this campaign and didn't open it.
			'resend_of' => 0,
		);
	}

	public static function decodeAudience($json)
	{
		$a = is_string($json) && $json !== '' ? json_decode($json, true) : array();
		$a = is_array($a) ? $a + self::defaultAudience() : self::defaultAudience();
		foreach (array('lists', 'groups', 'clubs') as $k)
			$a[$k] = array_values(array_unique(array_map('intval', is_array($a[$k]) ? $a[$k] : array())));
		foreach (array('min_posts', 'max_posts', 'registered_days', 'active_days', 'inactive_days', 'trust_min') as $k)
			$a[$k] = $a[$k] === '' || $a[$k] === null ? '' : max(0, (int) $a[$k]);
		$a['members'] = !empty($a['members']) ? 1 : 0;
		$a['respect_announce'] = !empty($a['respect_announce']) ? 1 : 0;
		$a['skip_unengaged'] = !empty($a['skip_unengaged']) ? 1 : 0;
		$a['resend_of'] = max(0, (int) $a['resend_of']);
		$a['language'] = preg_replace('~[^a-z0-9_\-]~i', '', (string) $a['language']);
		return $a;
	}

	/* ------------------------------------------------------------------
	 * Audiences
	 * ---------------------------------------------------------------- */

	/**
	 * Conditions on {db_prefix}members AS mem for the member side of an audience.
	 */
	public static function memberWhere(array $a, array &$params)
	{
		global $smcFunc;

		$where = array('mem.is_activated = {int:nl_activated}', 'mem.email_address != {string:nl_empty}');
		$params['nl_activated'] = 1;
		$params['nl_empty'] = '';

		if (!empty($a['groups']))
		{
			$or = array('mem.id_group IN ({array_int:nl_groups})', 'mem.id_post_group IN ({array_int:nl_groups})');
			foreach ($a['groups'] as $i => $g)
			{
				$or[] = 'FIND_IN_SET({int:nl_g' . $i . '}, mem.additional_groups) != 0';
				$params['nl_g' . $i] = $g;
			}
			$where[] = '(' . implode(' OR ', $or) . ')';
			$params['nl_groups'] = $a['groups'];
		}
		if ($a['min_posts'] !== '')
		{
			$where[] = 'mem.posts >= {int:nl_minp}';
			$params['nl_minp'] = $a['min_posts'];
		}
		if ($a['max_posts'] !== '')
		{
			$where[] = 'mem.posts <= {int:nl_maxp}';
			$params['nl_maxp'] = $a['max_posts'];
		}
		if ($a['registered_days'] !== '')
		{
			$where[] = 'mem.date_registered <= {int:nl_reg}';
			$params['nl_reg'] = time() - $a['registered_days'] * 86400;
		}
		if ($a['active_days'] !== '')
		{
			$where[] = 'mem.last_login >= {int:nl_act}';
			$params['nl_act'] = time() - $a['active_days'] * 86400;
		}
		if ($a['inactive_days'] !== '')
		{
			$where[] = 'mem.last_login < {int:nl_inact}';
			$params['nl_inact'] = time() - $a['inactive_days'] * 86400;
		}
		if ($a['language'] !== '')
		{
			$where[] = '(mem.lngfile = {string:nl_lang}' . ($a['language'] === self::defaultLanguage() ? ' OR mem.lngfile = {string:nl_empty}' : '') . ')';
			$params['nl_lang'] = $a['language'];
		}

		// SMF's own "receive forum newsletters" choice (the announcements alert preference).
		if (!empty($a['respect_announce']))
		{
			if (self::announceDefault())
				$where[] = 'NOT EXISTS (SELECT 1 FROM {db_prefix}user_alerts_prefs AS nlap WHERE nlap.id_member = mem.id_member AND nlap.alert_pref = {string:nl_ann} AND nlap.alert_value = {int:nl_zero})';
			else
				$where[] = 'EXISTS (SELECT 1 FROM {db_prefix}user_alerts_prefs AS nlap WHERE nlap.id_member = mem.id_member AND nlap.alert_pref = {string:nl_ann} AND nlap.alert_value != {int:nl_zero})';
			$params['nl_ann'] = 'announcements';
			$params['nl_zero'] = 0;
		}

		$extra = NewsletterIntegrations::memberConditions($a, $params);
		foreach ($extra as $cond)
			$where[] = $cond;

		return implode(' AND ', $where);
	}

	public static function defaultLanguage()
	{
		global $language;
		return isset($language) ? $language : 'english';
	}

	/**
	 * The forum-wide default for SMF's announcements preference.
	 */
	public static function announceDefault()
	{
		global $smcFunc;
		static $value = null;

		if ($value !== null)
			return $value;

		$request = $smcFunc['db_query']('', '
			SELECT alert_value
			FROM {db_prefix}user_alerts_prefs
			WHERE id_member = {int:zero}
				AND alert_pref = {string:ann}',
			array('zero' => 0, 'ann' => 'announcements')
		);
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		// No forum default stored: SMF treats the option as off, but most
		// forums expect members to get admin newsletters unless they opt out.
		return $value = $row ? !empty($row[0]) : (bool) Newsletter::setting('nl_announce_missing_default', 1);
	}

	/**
	 * How many people an audience would reach right now (each address once).
	 */
	public static function estimate(array $a)
	{
		global $smcFunc;

		$count = function ($sql, $params) use ($smcFunc) {
			$request = $smcFunc['db_query']('', $sql, $params);
			list ($n) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			return (int) $n;
		};

		if ($a['resend_of'] > 0)
			return $count('
				SELECT COUNT(*)
				FROM {db_prefix}nl_queue AS q0
					INNER JOIN {db_prefix}nl_subscribers AS s ON (s.id_subscriber = q0.id_subscriber)
				WHERE ' . self::resendWhere(), array('nl_orig' => $a['resend_of'], 'nl_sent' => Newsletter::Q_SENT, 'nl_zero' => 0, 'nl_active' => Newsletter::SUB_ACTIVE));

		// SMF's query check refuses UNION, so: lists + members - overlap.
		$total = 0;
		$listCond = 'EXISTS (SELECT 1 FROM {db_prefix}nl_list_subs AS ls WHERE ls.id_subscriber = s.id_subscriber AND ls.id_list IN ({array_int:nl_lists}))';

		if (!empty($a['lists']))
		{
			$params = array('nl_active' => Newsletter::SUB_ACTIVE, 'nl_lists' => $a['lists']);
			$total += $count('
				SELECT COUNT(*)
				FROM {db_prefix}nl_subscribers AS s
				WHERE s.status = {int:nl_active}
					AND ' . $listCond . self::engagedCondition($a, $params, 's'), $params);
		}

		if (!empty($a['members']))
		{
			$params = array('nl_active' => Newsletter::SUB_ACTIVE, 'nl_lists' => $a['lists']);
			$where = self::memberWhere($a, $params);
			$excluded = 'NOT EXISTS (SELECT 1 FROM {db_prefix}nl_subscribers AS s2 WHERE s2.email = LOWER(mem.email_address) AND (s2.status != {int:nl_active}' . (!empty($a['skip_unengaged']) ? ' OR s2.since_engaged >= {int:nl_unengaged}' : '') . '))';
			if (!empty($a['skip_unengaged']))
				$params['nl_unengaged'] = max(1, (int) Newsletter::setting('nl_unengaged_after', 10));

			$total += $count('
				SELECT COUNT(DISTINCT LOWER(mem.email_address))
				FROM {db_prefix}members AS mem
				WHERE ' . $where . '
					AND ' . $excluded, $params);

			if (!empty($a['lists']))
				$total -= $count('
					SELECT COUNT(DISTINCT LOWER(mem.email_address))
					FROM {db_prefix}members AS mem
					WHERE ' . $where . '
						AND ' . $excluded . '
						AND EXISTS (SELECT 1 FROM {db_prefix}nl_subscribers AS s WHERE s.email = LOWER(mem.email_address) AND s.status = {int:nl_active} AND ' . $listCond . ')', $params);
		}

		return max(0, $total);
	}

	/**
	 * Conditions on nl_queue AS q0 / nl_subscribers AS s for a resend to non-openers.
	 */
	protected static function resendWhere()
	{
		return 'q0.id_campaign = {int:nl_orig}
					AND q0.status = {int:nl_sent}
					AND q0.opened = {int:nl_zero}
					AND q0.clicked = {int:nl_zero}
					AND s.status = {int:nl_active}';
	}

	protected static function engagedCondition(array $a, array &$params, $alias)
	{
		if (empty($a['skip_unengaged']))
			return '';
		$params['nl_unengaged'] = max(1, (int) Newsletter::setting('nl_unengaged_after', 10));
		return '
					AND ' . $alias . '.since_engaged < {int:nl_unengaged}';
	}

	/**
	 * Make sure every member in the audience has a subscriber row, so links,
	 * tracking and unsubscribes work the same for everyone.
	 *
	 * @return int rows created
	 */
	public static function materialiseMembers(array $a)
	{
		global $smcFunc;

		$params = array();
		$where = self::memberWhere($a, $params);

		// Link existing subscribers (for example from a form) to their account.
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}nl_subscribers
			SET id_member = (SELECT MIN(mem.id_member) FROM {db_prefix}members AS mem WHERE LOWER(mem.email_address) = {db_prefix}nl_subscribers.email)
			WHERE id_member = {int:zero}
				AND EXISTS (SELECT 1 FROM {db_prefix}members AS mem WHERE LOWER(mem.email_address) = {db_prefix}nl_subscribers.email)',
			array('zero' => 0)
		);

		$start = time();
		$before = self::maxSubscriberId();

		$smcFunc['db_query']('', '
			INSERT INTO {db_prefix}nl_subscribers
				(email, name, id_member, status, created, confirmed, source, consent_time)
			SELECT LOWER(mem.email_address), mem.real_name, mem.id_member, {int:nl_active_ins}, {int:nl_now}, {int:nl_now}, {string:nl_src}, {int:nl_now}
			FROM {db_prefix}members AS mem
			WHERE ' . $where . '
				AND NOT EXISTS (SELECT 1 FROM {db_prefix}nl_subscribers AS s WHERE s.email = LOWER(mem.email_address))
				AND mem.id_member = (SELECT MIN(m2.id_member) FROM {db_prefix}members AS m2 WHERE LOWER(m2.email_address) = LOWER(mem.email_address))',
			$params + array('nl_active_ins' => Newsletter::SUB_ACTIVE, 'nl_now' => $start, 'nl_src' => 'member')
		);

		// New rows for addresses that were erased or suppressed stay out.
		$request = $smcFunc['db_query']('', '
			SELECT id_subscriber, email
			FROM {db_prefix}nl_subscribers
			WHERE id_subscriber > {int:before}',
			array('before' => $before)
		);
		$created = 0;
		$block = array();
		$hashes = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$created++;
			$hashes[Newsletter::emailHash($row['email'])] = (int) $row['id_subscriber'];
		}
		$smcFunc['db_free_result']($request);

		foreach (array_chunk(array_keys($hashes), 500) as $chunk)
		{
			$request = $smcFunc['db_query']('', '
				SELECT email_hash, reason
				FROM {db_prefix}nl_suppress
				WHERE email_hash IN ({array_string:h})',
				array('h' => $chunk)
			);
			while ($row = $smcFunc['db_fetch_assoc']($request))
				$block[$row['reason'] === 'bounce' ? Newsletter::SUB_BOUNCED : ($row['reason'] === 'complaint' ? Newsletter::SUB_COMPLAINED : Newsletter::SUB_UNSUBSCRIBED)][] = $hashes[$row['email_hash']];
			$smcFunc['db_free_result']($request);
		}
		foreach ($block as $status => $ids)
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET status = {int:s} WHERE id_subscriber IN ({array_int:ids})', array('s' => $status, 'ids' => $ids));

		return $created;
	}

	protected static function maxSubscriberId()
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT COALESCE(MAX(id_subscriber), 0) FROM {db_prefix}nl_subscribers', array());
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return (int) $n;
	}

	/**
	 * Fill the queue for a campaign. Each address is queued once.
	 */
	public static function buildQueue(array $c)
	{
		global $smcFunc;

		$a = $c['audience'];
		$id = $c['id_campaign'];

		if ($a['resend_of'] > 0)
		{
			$smcFunc['db_query']('', '
				INSERT INTO {db_prefix}nl_queue (id_campaign, id_subscriber, status, variant, due, sent_time, opened, clicked)
				SELECT {int:nl_c}, q0.id_subscriber, {int:nl_pending}, 0, 0, 0, 0, 0
				FROM {db_prefix}nl_queue AS q0
					INNER JOIN {db_prefix}nl_subscribers AS s ON (s.id_subscriber = q0.id_subscriber)
				WHERE ' . self::resendWhere() . '
					AND NOT EXISTS (SELECT 1 FROM {db_prefix}nl_queue AS q WHERE q.id_campaign = {int:nl_c} AND q.id_subscriber = q0.id_subscriber)',
				array('nl_c' => $id, 'nl_pending' => Newsletter::Q_PENDING, 'nl_orig' => $a['resend_of'], 'nl_sent' => Newsletter::Q_SENT, 'nl_zero' => 0, 'nl_active' => Newsletter::SUB_ACTIVE)
			);
			$a['members'] = 0;
			$a['lists'] = array();
		}

		if (!empty($a['members']))
		{
			self::materialiseMembers($a);

			$params = array('nl_c' => $id, 'nl_active' => Newsletter::SUB_ACTIVE, 'nl_pending' => Newsletter::Q_PENDING);
			$where = self::memberWhere($a, $params);
			$smcFunc['db_query']('', '
				INSERT INTO {db_prefix}nl_queue (id_campaign, id_subscriber, status, variant, due, sent_time, opened, clicked)
				SELECT {int:nl_c}, s.id_subscriber, {int:nl_pending}, 0, 0, 0, 0, 0
				FROM {db_prefix}nl_subscribers AS s
					INNER JOIN {db_prefix}members AS mem ON (mem.id_member = s.id_member)
				WHERE s.status = {int:nl_active}
					AND ' . $where . self::engagedCondition($a, $params, 's') . '
					AND NOT EXISTS (SELECT 1 FROM {db_prefix}nl_queue AS q WHERE q.id_campaign = {int:nl_c} AND q.id_subscriber = s.id_subscriber)',
				$params
			);
		}

		if (!empty($a['lists']))
		{
			$params = array('nl_c' => $id, 'nl_active' => Newsletter::SUB_ACTIVE, 'nl_pending' => Newsletter::Q_PENDING, 'nl_lists' => $a['lists']);
			$smcFunc['db_query']('', '
				INSERT INTO {db_prefix}nl_queue (id_campaign, id_subscriber, status, variant, due, sent_time, opened, clicked)
				SELECT {int:nl_c}, s.id_subscriber, {int:nl_pending}, 0, 0, 0, 0, 0
				FROM {db_prefix}nl_subscribers AS s
				WHERE s.status = {int:nl_active}
					AND EXISTS (SELECT 1 FROM {db_prefix}nl_list_subs AS ls WHERE ls.id_subscriber = s.id_subscriber AND ls.id_list IN ({array_int:nl_lists}))' . self::engagedCondition($a, $params, 's') . '
					AND NOT EXISTS (SELECT 1 FROM {db_prefix}nl_queue AS q WHERE q.id_campaign = {int:nl_c} AND q.id_subscriber = s.id_subscriber)',
				$params
			);
		}

		$total = self::countQueue($id);

		// A/B test: a sample gets subject A or B, the rest wait for the winner.
		if ($c['subject_b'] !== '' && $c['ab_percent'] > 0 && $total >= 4)
		{
			$request = $smcFunc['db_query']('', 'SELECT id_subscriber FROM {db_prefix}nl_queue WHERE id_campaign = {int:c}', array('c' => $id));
			$ids = array();
			while ($row = $smcFunc['db_fetch_row']($request))
				$ids[] = (int) $row[0];
			$smcFunc['db_free_result']($request);

			shuffle($ids);
			$sample = max(2, (int) round($total * min(50, $c['ab_percent']) / 100) * 2);
			$sample = min($sample, $total);
			$a1 = array_slice($ids, 0, (int) floor($sample / 2));
			$a2 = array_slice($ids, (int) floor($sample / 2), $sample - (int) floor($sample / 2));

			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_queue SET status = {int:held} WHERE id_campaign = {int:c}', array('held' => Newsletter::Q_HELD, 'c' => $id));
			foreach (array(1 => $a1, 2 => $a2) as $variant => $set)
				foreach (array_chunk($set, 500) as $chunk)
					$smcFunc['db_query']('', '
						UPDATE {db_prefix}nl_queue
						SET status = {int:pending}, variant = {int:v}
						WHERE id_campaign = {int:c}
							AND id_subscriber IN ({array_int:ids})',
						array('pending' => Newsletter::Q_PENDING, 'v' => $variant, 'c' => $id, 'ids' => $chunk)
					);
		}

		$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_total = {int:n} WHERE id_campaign = {int:c}', array('n' => $total, 'c' => $id));
		return $total;
	}

	protected static function countQueue($id)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_queue WHERE id_campaign = {int:c}', array('c' => (int) $id));
		list ($n) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return (int) $n;
	}

	/**
	 * Start sending: render, queue and mark the campaign as sending.
	 */
	public static function start($id)
	{
		global $smcFunc;

		$c = self::campaign($id);
		if (!$c || $c['kind'] !== Newsletter::KIND_CAMPAIGN || !in_array($c['status'], array(Newsletter::C_DRAFT, Newsletter::C_SCHEDULED)))
			return false;

		$smcFunc['db_transaction']('begin');
		try
		{
			// Claim it first so two task runs can't both start it.
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_campaigns
				SET status = {int:sending}, started = {int:now}
				WHERE id_campaign = {int:id}
					AND status IN ({array_int:from})',
				array('sending' => Newsletter::C_SENDING, 'now' => time(), 'id' => $c['id_campaign'], 'from' => array(Newsletter::C_DRAFT, Newsletter::C_SCHEDULED))
			);
			if ($smcFunc['db_affected_rows']() < 1)
			{
				$smcFunc['db_transaction']('rollback');
				return false;
			}

			self::render($c);
			$total = self::buildQueue($c);

			if ($total === 0)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:sent}, finished = {int:now} WHERE id_campaign = {int:id}', array('sent' => Newsletter::C_SENT, 'now' => time(), 'id' => $c['id_campaign']));
			$smcFunc['db_transaction']('commit');
		}
		catch (Throwable $e)
		{
			$smcFunc['db_transaction']('rollback');
			throw $e;
		}

		return $total;
	}

	/* ------------------------------------------------------------------
	 * Rendering
	 * ---------------------------------------------------------------- */

	public static function builtinTemplates()
	{
		global $txt;

		loadLanguage('Newsletter');
		return array(
			'classic' => $txt['nl_tpl_classic'],
			'bold' => $txt['nl_tpl_bold'],
			'minimal' => $txt['nl_tpl_minimal'],
			'plain' => $txt['nl_tpl_plain'],
		);
	}

	/**
	 * Full template HTML with {content}, {preheader} and footer placeholders.
	 */
	public static function templateHtml($key)
	{
		global $smcFunc;

		if (strpos((string) $key, 'custom:') === 0)
		{
			$request = $smcFunc['db_query']('', 'SELECT html FROM {db_prefix}nl_templates WHERE id_template = {int:id}', array('id' => (int) substr($key, 7)));
			$row = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			if ($row && strpos($row[0], '{content}') !== false)
				return $row[0];
			$key = 'classic';
		}

		$head = '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light"><title>{subject}</title>
<style>a{color:{accent};} img{max-width:100%;height:auto;} .nl_c blockquote,.nl_c .bbc_standard_quote,.nl_c .bbc_alternate_quote{border-left:4px solid #dfe5ec;margin:12px 0;padding:6px 14px;color:#555;} .nl_c .codeheader,.nl_c .quoteheader{font-size:12px;color:#888;} .nl_c pre,.nl_c code{background:#f3f5f8;padding:2px 4px;border-radius:3px;font-size:13px;}
@media (max-width:620px){.nl_wrap{width:100% !important;} .nl_pad{padding-left:18px !important;padding-right:18px !important;}}</style></head>';
		$pre = '<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{preheader}</div>';
		$footer = '<tr><td class="nl_pad" style="padding:20px 32px;font-size:12px;line-height:1.6;color:#8a929b;" align="center">{footer}</td></tr>';

		switch ($key)
		{
			case 'bold':
				return $head . '<body style="margin:0;padding:0;background:#eef1f5;">' . $pre . '
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#eef1f5;"><tr><td align="center" style="padding:24px 10px;">
<table role="presentation" class="nl_wrap" width="620" cellpadding="0" cellspacing="0" style="width:620px;max-width:620px;background:#ffffff;border-radius:10px;overflow:hidden;">
<tr><td class="nl_pad" style="background:{accent};padding:34px 32px;color:#ffffff;font-family:Arial,Helvetica,sans-serif;">{logo}<div style="font-size:13px;opacity:.85;letter-spacing:.05em;text-transform:uppercase;">{forum_name}</div><div style="font-size:26px;font-weight:bold;line-height:1.25;margin-top:6px;">{subject}</div></td></tr>
<tr><td class="nl_pad nl_c" style="padding:28px 32px;font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#23292f;">{content}</td></tr>
</table>
<table role="presentation" class="nl_wrap" width="620" cellpadding="0" cellspacing="0" style="width:620px;max-width:620px;font-family:Arial,Helvetica,sans-serif;">' . $footer . '</table>
</td></tr></table></body></html>';

			case 'minimal':
				return $head . '<body style="margin:0;padding:0;background:#ffffff;">' . $pre . '
<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center" style="padding:28px 10px;">
<table role="presentation" class="nl_wrap" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;font-family:Georgia,\'Times New Roman\',serif;">
<tr><td class="nl_pad" style="padding:0 24px 18px;border-bottom:1px solid #e6e6e6;">{logo}<div style="font-size:14px;color:#888;">{forum_name}</div></td></tr>
<tr><td class="nl_pad nl_c" style="padding:24px;font-size:17px;line-height:1.65;color:#222;">{content}</td></tr>
' . $footer . '
</table></td></tr></table></body></html>';

			case 'plain':
				return $head . '<body style="margin:0;padding:20px;background:#ffffff;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#222;">' . $pre . '
<div class="nl_c" style="max-width:640px;">{content}</div>
<div style="max-width:640px;margin-top:28px;padding-top:12px;border-top:1px solid #ddd;font-size:12px;color:#888;">{footer}</div>
</body></html>';

			case 'classic':
			default:
				return $head . '<body style="margin:0;padding:0;background:#f2f4f7;">' . $pre . '
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f2f4f7;"><tr><td align="center" style="padding:24px 10px;">
<table role="presentation" class="nl_wrap" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:8px;overflow:hidden;font-family:Arial,Helvetica,sans-serif;">
<tr><td style="height:5px;background:{accent};font-size:0;line-height:0;">&nbsp;</td></tr>
<tr><td class="nl_pad" style="padding:22px 32px 6px;">{logo}<div style="font-size:15px;font-weight:bold;color:{accent};">{forum_name}</div></td></tr>
<tr><td class="nl_pad nl_c" style="padding:12px 32px 28px;font-size:15px;line-height:1.6;color:#23292f;">{content}</td></tr>
</table>
<table role="presentation" class="nl_wrap" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;font-family:Arial,Helvetica,sans-serif;">' . $footer . '</table>
</td></tr></table></body></html>';
		}
	}

	public static function footerHtml()
	{
		global $txt, $mbname;

		loadLanguage('Newsletter');
		$parts = array(sprintf($txt['nl_footer_why'], Newsletter::esc(un_htmlspecialchars($mbname))));
		$address = trim((string) Newsletter::setting('nl_postal_address', ''));
		if ($address !== '')
			$parts[] = nl2br(Newsletter::esc($address));
		$parts[] = '<a href="{web_version_url}" style="color:#8a929b;">' . $txt['nl_footer_web'] . '</a> &middot; <a href="{preferences_url}" style="color:#8a929b;">' . $txt['nl_footer_prefs'] . '</a> &middot; <a href="{unsubscribe_url}" style="color:#8a929b;">' . $txt['nl_footer_unsub'] . '</a>';
		return implode('<br>', $parts);
	}

	/**
	 * Build the campaign's final HTML (still containing per-recipient
	 * placeholders) and store it. Also used to refresh automation emails.
	 */
	public static function render(array $c, $store = true)
	{
		global $smcFunc, $mbname, $scripturl, $boardurl;

		$content = (string) $c['body_html'];
		$content = self::renderBlocks($content);

		$tpl = self::templateHtml($c['template']);
		$logoUrl = trim((string) Newsletter::setting('nl_logo_url', ''));
		$logo = preg_match('~^https?://~i', $logoUrl) ? '<div style="margin-bottom:10px;"><img src="' . Newsletter::esc($logoUrl) . '" alt="" style="max-height:56px;max-width:240px;border:0;"></div>' : '';

		$footer = self::footerHtml();
		if (strpos($tpl, '{footer}') === false)
		{
			$footerBlock = '<div style="font-size:12px;color:#888;padding:20px;text-align:center;">{footer}</div>';
			$tpl = stripos($tpl, '</body>') === false ? $tpl . $footerBlock : str_ireplace('</body>', $footerBlock . '</body>', $tpl);
		}

		$html = strtr($tpl, array(
			'{content}' => $content,
			'{footer}' => $footer,
			'{preheader}' => Newsletter::esc($c['preheader']) . str_repeat("\u{034F}\u{200C}\u{00A0}", 30),
			'{logo}' => $logo,
			'{accent}' => Newsletter::accent(),
			'{forum_name}' => Newsletter::esc(un_htmlspecialchars($mbname)),
			'{forum_url}' => Newsletter::esc($scripturl),
		));

		$html = self::mailSafe($html);

		// Images and links written relative to the forum need to be absolute in email.
		$html = preg_replace('~(\s(?:src|href)=")/(?!/)~i', '$1' . rtrim(preg_replace('~^(https?://[^/]+).*$~i', '$1', $boardurl), '/') . '/', $html);

		if ($store && !empty($c['track_clicks']))
			$html = self::rewriteLinks($html, $c['id_campaign']);

		if ($store && !empty($c['track_opens']))
			$html = str_replace('</body>', '<img src="' . Newsletter::esc(Newsletter::endpoint('sa=o&c=' . $c['id_campaign'] . '&s={__s}&t={__t}')) . '" width="1" height="1" alt="" style="display:block;width:1px;height:1px;border:0;"></body>', $html);

		if ($store && !empty($c['id_campaign']))
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_campaigns
				SET final_html = {string:html}
				WHERE id_campaign = {int:id}',
				array('html' => $html, 'id' => $c['id_campaign'])
			);

		return $html;
	}

	/**
	 * Make HTML safe for SMF's sendmail(), which builds the plain-text part
	 * with strip_tags(): hide <style> rules inside an HTML comment (CSS
	 * ignores the comment markers) and turn character entities such as
	 * &middot; or &#847; into real characters, so the text part stays clean.
	 * &amp; &lt; &gt; &quot; and apostrophes stay encoded.
	 */
	public static function mailSafe($html)
	{
		$html = preg_replace_callback('~(<style\b[^>]*>)(.*?)(</style>)~is', function ($m) {
			$css = trim($m[2]);
			if ($css === '' || strpos($css, '<!--') === 0)
				return $m[0];
			return $m[1] . '<!--' . "\n" . $css . "\n" . '-->' . $m[3];
		}, (string) $html);

		return preg_replace_callback('~&(#[0-9]{1,7}|#x[0-9a-f]{1,6}|[a-z][a-z0-9]{1,31});~i', function ($m) {
			$name = strtolower($m[1]);
			if (in_array($name, array('amp', 'lt', 'gt', 'quot', 'apos'), true))
				return $m[0];
			$char = html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8');
			if ($char === $m[0] || in_array($char, array('&', '<', '>', '"', "'"), true))
				return $m[0];
			// Keep encoded braces so decoded text can't become a merge tag.
			if ($char === '{' || $char === '}')
				return $m[0];
			return $char;
		}, $html);
	}

	/**
	 * Swap http(s) links for click-tracking links. Our own endpoints,
	 * merge-tag links and mailto: are left as they are.
	 */
	public static function rewriteLinks($html, $id_campaign)
	{
		global $smcFunc;

		$id_campaign = (int) $id_campaign;
		if ($id_campaign <= 0)
			return $html;

		$known = array();
		$request = $smcFunc['db_query']('', 'SELECT id_link, url FROM {db_prefix}nl_links WHERE id_campaign = {int:c}', array('c' => $id_campaign));
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$known[$row['url']] = (int) $row['id_link'];
		$smcFunc['db_free_result']($request);

		return preg_replace_callback('~(<a\s[^>]*?href=")(https?://[^"]+)(")~i', function ($m) use (&$known, $id_campaign, $smcFunc)
		{
			$url = html_entity_decode($m[2], ENT_QUOTES, 'UTF-8');
			if (strpos($url, '{') !== false || strpos($url, '/nl.php?') !== false || strlen($url) > 2000)
				return $m[0];

			if (!isset($known[$url]))
				$known[$url] = (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_links',
					array('id_campaign' => 'int', 'url' => 'string-2000', 'clicks' => 'int'),
					array($id_campaign, $url, 0),
					array('id_link'),
					1
				);

			return $m[1] . Newsletter::esc(Newsletter::endpoint('sa=c&l=' . $known[$url] . '&s={__s}&t={__t}')) . $m[3];
		}, $html);
	}

	/**
	 * {block:name} and {block:name:count}. Content comes only from places a
	 * guest could see, because one rendering goes to everyone.
	 */
	public static function renderBlocks($html)
	{
		if (strpos($html, '{block:') === false)
			return $html;

		$blocks = self::blockRenderers();

		return preg_replace_callback('~\{block:([a-z0-9_]+)(?::(\d{1,2}))?\}~', function ($m) use ($blocks)
		{
			if (!isset($blocks[$m[1]]) || !is_callable($blocks[$m[1]]))
				return '';
			$n = isset($m[2]) && $m[2] !== '' ? max(1, min(20, (int) $m[2])) : 5;
			try
			{
				// Forum content must never be read as merge tags ({email}, {unsubscribe_url}...).
				return strtr((string) call_user_func($blocks[$m[1]], $n), array('{' => '&#123;', '}' => '&#125;'));
			}
			catch (Throwable $e)
			{
				return '';
			}
		}, $html);
	}

	public static function blockRenderers()
	{
		$blocks = array(
			'topics' => array(__CLASS__, 'blockTopics'),
			'since_last_issue' => array(__CLASS__, 'blockSinceLastIssue'),
			'unanswered' => array(__CLASS__, 'blockUnanswered'),
			'popular' => array(__CLASS__, 'blockPopular'),
			'events' => array(__CLASS__, 'blockEvents'),
			'members' => array(__CLASS__, 'blockMembers'),
			'stats' => array(__CLASS__, 'blockStats'),
		);
		$blocks += NewsletterIntegrations::blocks();

		call_integration_hook('integrate_newsletter_blocks', array(&$blocks));
		return $blocks;
	}

	public static function blockList()
	{
		return array_keys(self::blockRenderers());
	}

	/**
	 * Boards a guest can see (and that aren't the recycle bin).
	 */
	public static function guestBoards()
	{
		global $smcFunc, $modSettings;
		static $boards = null;

		if (empty($modSettings['allow_guestAccess']))
			return array();

		if ($boards !== null)
			return $boards;

		$boards = array();
		$request = $smcFunc['db_query']('', 'SELECT id_board, member_groups, deny_member_groups FROM {db_prefix}boards', array());
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			if (!empty($modSettings['recycle_enable']) && (int) $row['id_board'] === (int) $modSettings['recycle_board'])
				continue;
			$allow = array_map('trim', explode(',', (string) $row['member_groups']));
			$deny = array_map('trim', explode(',', (string) $row['deny_member_groups']));
			if (in_array('-1', $allow, true) && !in_array('-1', $deny, true))
				$boards[] = (int) $row['id_board'];
		}
		$smcFunc['db_free_result']($request);

		return $boards;
	}

	public static function blockHeading($text)
	{
		return '<div style="font-size:12px;font-weight:bold;letter-spacing:.06em;text-transform:uppercase;color:' . Newsletter::accent() . ';border-bottom:2px solid #e6ebf0;padding-bottom:6px;margin:22px 0 8px;">' . $text . '</div>';
	}

	public static function blockItem($title, $href, $meta = '', $excerpt = '', $image = '')
	{
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;"><tr>';
		if ($image !== '')
			$out .= '<td width="84" valign="top" style="padding-right:12px;"><a href="' . Newsletter::esc($href) . '"><img src="' . Newsletter::esc($image) . '" width="84" alt="" style="display:block;width:84px;height:auto;border-radius:6px;border:0;"></a></td>';
		$out .= '<td valign="top"><a href="' . Newsletter::esc($href) . '" style="font-size:16px;font-weight:bold;color:#1f3b52;text-decoration:none;">' . $title . '</a>';
		if ($meta !== '')
			$out .= '<div style="font-size:12px;color:#8a929b;margin-top:2px;">' . $meta . '</div>';
		if ($excerpt !== '')
			$out .= '<div style="font-size:14px;color:#4a525a;margin-top:4px;line-height:1.45;">' . $excerpt . '</div>';
		return $out . '</td></tr></table>';
	}

	public static function excerpt($body, $len = 160)
	{
		global $smcFunc;

		$body = preg_replace('~\[(quote|code|spoiler|hide)[^\]]*\].*?\[/\1\]~is', ' ', $body);
		$body = preg_replace('~\[(img|attach|youtube|video|audio)[^\]]*\].*?\[/\1\]~is', ' ', $body);
		$body = preg_replace('~\[/?[a-z\*][^\]]*\]~i', '', $body);
		$body = str_replace(array('<br>', '<br />', '&nbsp;'), ' ', $body);
		$body = trim(preg_replace('~\s+~u', ' ', strip_tags($body)));
		$body = un_htmlspecialchars($body);
		if (function_exists('censorText'))
			censorText($body);

		if ($smcFunc['strlen']($body) > $len)
			$body = rtrim($smcFunc['substr']($body, 0, $len - 1)) . '…';

		return Newsletter::esc($body);
	}

	protected static function topicItems($order, $where, array $params, $n)
	{
		global $smcFunc, $scripturl, $txt;

		$boards = self::guestBoards();
		if (empty($boards))
			return '';

		$request = $smcFunc['db_query']('', '
			SELECT t.id_topic, t.num_replies, m.subject, m.body, m.poster_name, m.poster_time, b.name AS board_name
			FROM {db_prefix}topics AS t
				INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			WHERE t.id_board IN ({array_int:boards})
				AND t.approved = {int:yes} AND m.approved = {int:yes}
				AND t.id_redirect_topic = {int:zero}' . $where . '
			ORDER BY ' . $order . '
			LIMIT {int:n}',
			$params + array('boards' => $boards, 'yes' => 1, 'zero' => 0, 'n' => $n)
		);
		$out = '';
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$subject = $row['subject'];
			if (function_exists('censorText'))
				censorText($subject);
			$out .= self::blockItem(
				$subject,
				$scripturl . '?topic=' . $row['id_topic'] . '.0',
				sprintf($txt['nl_block_meta'], $row['board_name'], Newsletter::esc($row['poster_name']), comma_format((int) $row['num_replies'])),
				self::excerpt($row['body'], 150)
			);
		}
		$smcFunc['db_free_result']($request);

		return $out;
	}

	public static function blockTopics($n)
	{
		global $txt;

		$items = self::topicItems('t.id_topic DESC', '', array(), $n);
		return $items === '' ? '' : self::blockHeading($txt['nl_block_topics']) . $items;
	}

	public static function blockSinceLastIssue($n)
	{
		global $smcFunc, $txt;

		// Use the previous issue's start: topics posted during delivery belong in the next issue.
		$request = $smcFunc['db_query']('', '
			SELECT MAX(started) FROM {db_prefix}nl_campaigns
			WHERE kind = {int:kind} AND status = {int:sent} AND is_public = {int:yes} AND num_sent > 0',
			array('kind' => Newsletter::KIND_CAMPAIGN, 'sent' => Newsletter::C_SENT, 'yes' => 1)
		);
		list ($since) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$items = self::topicItems('t.id_topic DESC', ' AND m.poster_time >= {int:since}', array('since' => (int) $since), $n);
		return $items === '' ? '' : self::blockHeading($txt['nl_block_since_last_issue']) . $items;
	}

	public static function blockUnanswered($n)
	{
		global $txt;

		$items = self::topicItems('t.id_topic DESC', ' AND t.num_replies = {int:zero} AND t.locked = {int:zero}', array(), $n);
		return $items === '' ? '' : self::blockHeading($txt['nl_block_unanswered']) . $items;
	}

	public static function blockPopular($n)
	{
		global $txt;

		$items = self::topicItems('t.num_replies DESC, t.id_topic DESC', '
				AND m.poster_time >= {int:since}', array('since' => time() - 30 * 86400), $n);
		return $items === '' ? '' : self::blockHeading($txt['nl_block_popular']) . $items;
	}

	protected static function guestCan($permission)
	{
		global $modSettings, $sourcedir;

		if (empty($modSettings['allow_guestAccess']))
			return false;
		require_once($sourcedir . '/Subs-Members.php');
		$groups = groupsAllowedTo($permission);
		return in_array(-1, $groups['allowed']);
	}

	public static function blockEvents($n)
	{
		global $smcFunc, $scripturl, $txt, $modSettings;

		if (empty($modSettings['cal_enabled']) || !self::guestCan('calendar_view'))
			return '';

		$boards = self::guestBoards();
		$request = $smcFunc['db_query']('', '
			SELECT cal.id_event, cal.title, cal.start_date, cal.end_date, cal.id_topic, cal.location
			FROM {db_prefix}calendar AS cal
				LEFT JOIN {db_prefix}topics AS t ON (t.id_topic = cal.id_topic)
			WHERE cal.start_date >= {date:today}
				AND ((cal.id_topic = 0 AND cal.id_board = 0)' . ($boards ? '
					OR (t.approved = 1 AND t.id_board IN ({array_int:boards})
						AND (cal.id_board = 0 OR cal.id_board = t.id_board))' : '') . ')
			ORDER BY cal.start_date, cal.id_event
			LIMIT {int:n}',
			array('today' => gmdate('Y-m-d'), 'boards' => $boards, 'n' => $n)
		);
		if ($request === false)
			return '';

		$out = '';
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			list ($y, $mo, $d) = array_map('intval', explode('-', $row['start_date']));
			$href = !empty($row['id_topic']) ? $scripturl . '?topic=' . $row['id_topic'] . '.0' : $scripturl . '?action=calendar;year=' . $y . ';month=' . $mo . ';day=' . $d;
			$when = $row['start_date'] . ($row['end_date'] !== $row['start_date'] && !empty($row['end_date']) ? ' – ' . $row['end_date'] : '');
			$out .= self::blockItem(Newsletter::esc(un_htmlspecialchars($row['title'])), $href, Newsletter::esc($when) . (!empty($row['location']) ? ' &middot; ' . Newsletter::esc(un_htmlspecialchars($row['location'])) : ''));
		}
		$smcFunc['db_free_result']($request);

		return $out === '' ? '' : self::blockHeading($txt['nl_block_events']) . $out;
	}

	public static function blockMembers($n)
	{
		global $smcFunc, $scripturl, $txt;

		if (!self::guestCan('view_mlist'))
			return '';

		$request = $smcFunc['db_query']('', '
			SELECT id_member, real_name
			FROM {db_prefix}members
			WHERE is_activated = {int:yes}
			ORDER BY id_member DESC
			LIMIT {int:n}',
			array('yes' => 1, 'n' => $n)
		);
		$names = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$names[] = '<a href="' . $scripturl . '?action=profile;u=' . $row['id_member'] . '" style="color:#1f3b52;">' . Newsletter::esc($row['real_name']) . '</a>';
		$smcFunc['db_free_result']($request);

		return empty($names) ? '' : self::blockHeading($txt['nl_block_members']) . '<div style="font-size:14px;line-height:1.7;">' . implode(', ', $names) . '</div>';
	}

	public static function blockStats($n)
	{
		global $modSettings, $txt;

		if (!self::guestCan('view_stats'))
			return '';

		$cell = function ($num, $label) {
			return '<td width="33%" align="center" style="padding:12px 6px;background:#f5f7fa;border-radius:6px;"><div style="font-size:22px;font-weight:bold;color:' . Newsletter::accent() . ';">' . comma_format((int) $num) . '</div><div style="font-size:12px;color:#8a929b;">' . $label . '</div></td>';
		};

		return self::blockHeading($txt['nl_block_stats']) . '<table role="presentation" width="100%" cellpadding="0" cellspacing="6"><tr>'
			. $cell(isset($modSettings['totalMembers']) ? $modSettings['totalMembers'] : 0, $txt['nl_stat_members'])
			. $cell(isset($modSettings['totalTopics']) ? $modSettings['totalTopics'] : 0, $txt['nl_stat_topics'])
			. $cell(isset($modSettings['totalMessages']) ? $modSettings['totalMessages'] : 0, $txt['nl_stat_posts'])
			. '</tr></table>';
	}

	/**
	 * Fill in the per-recipient placeholders.
	 */
	public static function personalise($html, array $sub, array $c, $escape = true)
	{
		global $mbname, $scripturl;

		$name = trim((string) $sub['name']);
		$first = $name !== '' ? preg_split('~\s+~u', $name)[0] : '';
		$fallback = Newsletter::setting('nl_name_fallback', 'there');
		$sid = (int) $sub['id_subscriber'];
		$token = $sid > 0 ? Newsletter::token($sid) : '';
		$e = $escape ? array('Newsletter', 'esc') : function ($s) { return preg_replace('~[\r\n]+~', ' ', $s); };

		$map = array(
			'{__s}' => $sid,
			'{__t}' => $token,
			'{name}' => call_user_func($e, $name !== '' ? $name : $fallback),
			'{first_name}' => call_user_func($e, $first !== '' ? $first : $fallback),
			'{email}' => call_user_func($e, $sub['email']),
			'{forum_name}' => call_user_func($e, un_htmlspecialchars($mbname)),
			'{forum_url}' => call_user_func($e, $scripturl),
			'{date}' => call_user_func($e, date('j F Y')),
			'{unsubscribe_url}' => call_user_func($e, $sid > 0 ? Newsletter::subscriberLink('u', $sid, '&c=' . (int) $c['id_campaign']) : '#'),
			'{preferences_url}' => call_user_func($e, $sid > 0 ? Newsletter::subscriberLink('prefs', $sid) : '#'),
			'{web_version_url}' => call_user_func($e, $sid > 0 ? Newsletter::subscriberLink('web', $sid, '&c=' . (int) $c['id_campaign']) : Newsletter::endpoint('sa=archive&c=' . (int) $c['id_campaign'])),
		);

		// Per-tag fallbacks: {first_name|friend}, {name|reader}.
		$withFallback = function ($text, $isSubject) use ($name, $first, $e, $escape) {
			return preg_replace_callback('~\{(name|first_name)\|([^{}\r\n]{0,60})\}~', function ($m) use ($name, $first, $e, $escape, $isSubject) {
				$value = $m[1] === 'name' ? $name : $first;
				if ($value === '')
					return $isSubject && $escape ? html_entity_decode($m[2], ENT_QUOTES, 'UTF-8') : $m[2];
				return $isSubject && $escape ? $value : call_user_func($e, $value);
			}, $text);
		};
		$html = $withFallback($html, false);

		// The subject can hold merge tags too (it appears in some designs' headers).
		$plain = $map;
		foreach ($plain as $k => $v)
			if (!in_array($k, array('{__s}', '{__t}')))
				$plain[$k] = $escape ? html_entity_decode($v, ENT_QUOTES, 'UTF-8') : $v;
		$subject = strtr($withFallback(isset($c['subject_used']) ? $c['subject_used'] : $c['subject'], true), $plain);
		$map['{subject}'] = call_user_func($e, $subject);

		return strtr($html, $map);
	}

	/* ------------------------------------------------------------------
	 * Sending
	 * ---------------------------------------------------------------- */

	public static function subjectFor(array $c, $variant)
	{
		// 1/2 = test sample A/B; 3/4 = the rest, sent the winning A/B after the test.
		if (($variant === 2 || $variant === 4) && $c['subject_b'] !== '')
			return $c['subject_b'];
		return $c['subject'];
	}

	/**
	 * Send one email. Returns true when SMF accepted it.
	 */
	public static function sendOne(array $c, array $sub, $variant = 0, $isTest = false)
	{
		global $sourcedir, $mbname;

		require_once($sourcedir . '/Subs-Post.php');

		$c['subject_used'] = self::subjectFor($c, (int) $variant);
		$subject = self::personalise($c['subject_used'], $sub, $c, false);
		if ($isTest)
			$subject = '[TEST] ' . $subject;
		$html = self::personalise((string) $c['final_html'], $sub, $c);

		$headers = array();
		if ((int) $sub['id_subscriber'] > 0)
		{
			$headers['List-Unsubscribe'] = '<' . Newsletter::subscriberLink('u1', $sub['id_subscriber'], '&c=' . (int) $c['id_campaign']) . '>';
			$headers['List-Unsubscribe-Post'] = 'List-Unsubscribe=One-Click';
			$headers['List-Id'] = '"' . str_replace('"', '', un_htmlspecialchars($mbname)) . '" <newsletter.' . preg_replace('~[^a-z0-9.\-]~i', '', parse_url($GLOBALS['boardurl'], PHP_URL_HOST) ?: 'forum') . '>';
			$headers['Feedback-ID'] = 'c' . (int) $c['id_campaign'] . ':newsletter';
		}
		$replyTo = Newsletter::normEmail($c['reply_to'] !== '' ? $c['reply_to'] : Newsletter::setting('nl_reply_to', ''));
		if ($replyTo !== false)
			$headers['Reply-To'] = $replyTo;

		$fromName = trim($c['from_name'] !== '' ? $c['from_name'] : Newsletter::setting('nl_from_name', ''));
		$fromName = $fromName !== '' ? preg_replace('~[\r\n"]+~', '', $fromName) : null;

		Newsletter::$outgoingHeaders = $headers;
		Newsletter::$customFromName = $fromName !== null;
		$priority = Newsletter::setting('nl_use_queue', 0) ? 3 : 0;
		try
		{
			$ok = sendmail($sub['email'], $subject, $html, $fromName, null, true, $priority);
		}
		catch (Throwable $e)
		{
			$ok = false;
		}
		finally
		{
			Newsletter::$outgoingHeaders = array();
			Newsletter::$customFromName = false;
		}

		return (bool) $ok;
	}

	/**
	 * How many more emails may go out right now under the hourly and daily caps.
	 */
	public static function allowance()
	{
		global $smcFunc;

		$batch = max(1, (int) Newsletter::setting('nl_batch_size', 100));
		$hourly = (int) Newsletter::setting('nl_hourly_cap', 500);
		$daily = (int) Newsletter::setting('nl_daily_cap', 0);

		$request = $smcFunc['db_query']('', '
			SELECT
				(SELECT COUNT(*) FROM {db_prefix}nl_queue WHERE status = {int:sent} AND sent_time > {int:hour}),
				(SELECT COUNT(*) FROM {db_prefix}nl_queue WHERE status = {int:sent} AND sent_time > {int:day})',
			array('sent' => Newsletter::Q_SENT, 'hour' => time() - 3600, 'day' => time() - 86400)
		);
		list ($lastHour, $lastDay) = array_map('intval', $smcFunc['db_fetch_row']($request));
		$smcFunc['db_free_result']($request);

		$allow = $batch;
		if ($hourly > 0)
			$allow = min($allow, $hourly - $lastHour);
		if ($daily > 0)
			$allow = min($allow, $daily - $lastDay);

		return max(0, $allow);
	}

	/**
	 * Send what's due, within the caps and a time budget.
	 *
	 * @return int emails sent
	 */
	public static function sendBatch($limit = null, $only_campaign = 0)
	{
		global $smcFunc;

		$limit = $limit === null ? self::allowance() : min((int) $limit, self::allowance());
		if ($limit <= 0)
			return 0;

		$now = time();
		$request = $smcFunc['db_query']('', '
			SELECT q.id_campaign, q.id_subscriber, q.variant, s.email, s.name, s.id_member, s.status AS sub_status, c.kind,
				mem.is_activated
			FROM {db_prefix}nl_queue AS q
				INNER JOIN {db_prefix}nl_campaigns AS c ON (c.id_campaign = q.id_campaign)
				INNER JOIN {db_prefix}nl_subscribers AS s ON (s.id_subscriber = q.id_subscriber)
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = s.id_member)
			WHERE q.status = {int:pending}
				AND q.due <= {int:now}
				AND c.status = {int:sending}' . ($only_campaign > 0 ? '
				AND q.id_campaign = {int:only}' : '') . '
			ORDER BY q.due, q.id_campaign, q.id_subscriber
			LIMIT {int:limit}',
			array('pending' => Newsletter::Q_PENDING, 'now' => $now, 'sending' => Newsletter::C_SENDING, 'only' => (int) $only_campaign, 'limit' => $limit)
		);
		$rows = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$rows[] = $row;
		$smcFunc['db_free_result']($request);

		$campaigns = array();
		$sent = 0;
		$started = microtime(true);
		$budget = max(5, (int) Newsletter::setting('nl_time_budget', 20));

		foreach ($rows as $row)
		{
			if (microtime(true) - $started > $budget)
				break;

			$cid = (int) $row['id_campaign'];
			$sid = (int) $row['id_subscriber'];
			if (!isset($campaigns[$cid]))
				$campaigns[$cid] = self::campaign($cid);
			$c = $campaigns[$cid];

			$status = Newsletter::Q_SENT;
			$deferTo = 0;

			if ((int) $row['sub_status'] !== Newsletter::SUB_ACTIVE)
				$status = Newsletter::Q_SKIPPED;
			// Welcome emails wait until the account is activated (up to two weeks).
			elseif ((int) $row['kind'] === Newsletter::KIND_AUTOMATION && (int) $row['id_member'] > 0 && $row['is_activated'] !== null && (int) $row['is_activated'] !== 1)
			{
				if ($c && self::enrolledAt($c['id_automation'], $sid) < $now - 14 * 86400)
					$status = Newsletter::Q_SKIPPED;
				else
					$deferTo = $now + 6 * 3600;
			}

			if ($deferTo > 0)
			{
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_queue SET due = {int:due} WHERE id_campaign = {int:c} AND id_subscriber = {int:s}', array('due' => $deferTo, 'c' => $cid, 's' => $sid));
				continue;
			}

			// Claim the row so overlapping runs never double-send.
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_queue
				SET status = {int:claimed}, sent_time = {int:now}
				WHERE id_campaign = {int:c}
					AND id_subscriber = {int:s}
					AND status = {int:pending}
					AND EXISTS (SELECT 1 FROM {db_prefix}nl_campaigns WHERE id_campaign = {int:c} AND status = {int:sending})',
				array('sending' => Newsletter::C_SENDING, 'claimed' => Newsletter::Q_CLAIMED, 'now' => time(), 'c' => $cid, 's' => $sid, 'pending' => Newsletter::Q_PENDING)
			);
			if ($smcFunc['db_affected_rows']() < 1)
				continue;

			if ($status === Newsletter::Q_SENT)
			{
				$sub = Newsletter::subscriber($sid);
				if (!$sub || $sub['status'] !== Newsletter::SUB_ACTIVE || Newsletter::isSuppressed($sub['email']) !== false)
					$status = Newsletter::Q_SKIPPED;
				else
				{
					$ok = $c && $c['final_html'] !== '' && self::sendOne($c, $sub, (int) $row['variant']);
					$status = $ok ? Newsletter::Q_SENT : Newsletter::Q_FAILED;
				}
			}

			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_queue
				SET status = {int:status}, sent_time = {int:now}
				WHERE id_campaign = {int:c}
					AND id_subscriber = {int:s}',
				array('status' => $status, 'now' => time(), 'c' => $cid, 's' => $sid)
			);

			if ($status === Newsletter::Q_SENT)
			{
				$sent++;
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_sent = num_sent + 1 WHERE id_campaign = {int:c}', array('c' => $cid));
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET since_engaged = since_engaged + 1 WHERE id_subscriber = {int:s}', array('s' => $sid));
			}
			elseif ($status === Newsletter::Q_FAILED)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_failed = num_failed + 1 WHERE id_campaign = {int:c}', array('c' => $cid));
		}

		return $sent;
	}

	protected static function enrolledAt($id_automation, $id_subscriber)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT enrolled FROM {db_prefix}nl_auto_enrolled WHERE id_automation = {int:a} AND id_subscriber = {int:s}', array('a' => (int) $id_automation, 's' => (int) $id_subscriber));
		$row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		return $row ? (int) $row[0] : 0;
	}

	public static function sendTest(array $c, $email)
	{
		global $user_info;

		$email = Newsletter::normEmail($email);
		if ($email === false)
			return false;

		$c['final_html'] = self::render($c, false);
		$sub = array('id_subscriber' => 0, 'email' => $email, 'name' => isset($user_info['name']) ? $user_info['name'] : '');

		$ok = true;
		foreach ($c['subject_b'] !== '' && $c['kind'] === Newsletter::KIND_CAMPAIGN ? array(1, 2) : array(0) as $v)
			$ok = self::sendOne($c, $sub, $v, true) && $ok;
		return $ok;
	}

	/* ------------------------------------------------------------------
	 * A/B decisions and finishing
	 * ---------------------------------------------------------------- */

	public static function abResults($id_campaign)
	{
		global $smcFunc;

		$out = array(1 => array('sent' => 0, 'opens' => 0, 'clicks' => 0), 2 => array('sent' => 0, 'opens' => 0, 'clicks' => 0));
		$request = $smcFunc['db_query']('', '
			SELECT variant, COUNT(*) AS sent, SUM(CASE WHEN opened > 0 THEN 1 ELSE 0 END) AS opens, SUM(CASE WHEN clicked > 0 THEN 1 ELSE 0 END) AS clicks
			FROM {db_prefix}nl_queue
			WHERE id_campaign = {int:c}
				AND status = {int:sent}
				AND variant IN (1, 2)
			GROUP BY variant',
			array('c' => (int) $id_campaign, 'sent' => Newsletter::Q_SENT)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$out[(int) $row['variant']] = array('sent' => (int) $row['sent'], 'opens' => (int) $row['opens'], 'clicks' => (int) $row['clicks']);
		$smcFunc['db_free_result']($request);

		return $out;
	}

	public static function pickWinner(array $results, $metric)
	{
		$rate = function ($r) use ($metric) {
			return $r['sent'] > 0 ? $r[$metric === 'clicks' ? 'clicks' : 'opens'] / $r['sent'] : 0;
		};
		return $rate($results[2]) > $rate($results[1]) ? 2 : 1;
	}

	public static function decideTests($force_id = 0)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT id_campaign, started, ab_hours, ab_metric
			FROM {db_prefix}nl_campaigns
			WHERE status = {int:sending}
				AND kind = {int:campaign}
				AND ab_percent > {int:zero}
				AND ab_winner = {int:zero}' . ($force_id > 0 ? '
				AND id_campaign = {int:force}' : ''),
			array('sending' => Newsletter::C_SENDING, 'campaign' => Newsletter::KIND_CAMPAIGN, 'zero' => 0, 'force' => (int) $force_id)
		);
		$list = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$list[] = $row;
		$smcFunc['db_free_result']($request);

		$decided = 0;
		foreach ($list as $row)
		{
			$cid = (int) $row['id_campaign'];
			if ($force_id <= 0 && (int) $row['started'] + max(1, (int) $row['ab_hours']) * 3600 > time())
				continue;

			// Wait until the whole sample has gone out (unless forced).
			$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_queue WHERE id_campaign = {int:c} AND status IN ({array_int:waiting}) AND variant IN (1, 2)', array('c' => $cid, 'waiting' => array(Newsletter::Q_PENDING, Newsletter::Q_CLAIMED)));
			list ($waiting) = $smcFunc['db_fetch_row']($request);
			$smcFunc['db_free_result']($request);
			if ($waiting > 0 && $force_id <= 0)
				continue;

			$winner = self::pickWinner(self::abResults($cid), $row['ab_metric']);
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_queue
				SET status = {int:pending}, variant = {int:w}
				WHERE id_campaign = {int:c}
					AND status = {int:held}',
				array('pending' => Newsletter::Q_PENDING, 'w' => $winner + 2, 'c' => $cid, 'held' => Newsletter::Q_HELD)
			);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET ab_winner = {int:w}, ab_decided = {int:now} WHERE id_campaign = {int:c}', array('w' => $winner, 'now' => time(), 'c' => $cid));
			$decided++;
		}

		return $decided;
	}

	public static function finishCampaigns()
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT c.id_campaign
			FROM {db_prefix}nl_campaigns AS c
			WHERE c.status = {int:sending}
				AND c.kind = {int:campaign}
				AND NOT EXISTS (SELECT 1 FROM {db_prefix}nl_queue AS q WHERE q.id_campaign = c.id_campaign AND q.status IN ({array_int:waiting}))',
			array('sending' => Newsletter::C_SENDING, 'campaign' => Newsletter::KIND_CAMPAIGN, 'waiting' => array(Newsletter::Q_PENDING, Newsletter::Q_HELD, Newsletter::Q_CLAIMED))
		);
		$done = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$done[] = (int) $row[0];
		$smcFunc['db_free_result']($request);

		foreach ($done as $cid)
		{
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET status = {int:sent}, finished = {int:now} WHERE id_campaign = {int:c} AND status = {int:sending}', array('sent' => Newsletter::C_SENT, 'sending' => Newsletter::C_SENDING, 'now' => time(), 'c' => $cid));
			if (!$smcFunc['db_affected_rows']())
				continue;
			$c = self::campaign($cid);
			try
			{
				self::notifyFinished($c);
				NewsletterIntegrations::campaignSent($c);
			}
			catch (Throwable $e)
			{
			}
			call_integration_hook('integrate_newsletter_sent', array($c));
		}

		return count($done);
	}

	/**
	 * Email the campaign's author a short summary when it finishes sending.
	 */
	public static function notifyFinished($c)
	{
		global $smcFunc, $txt, $scripturl, $sourcedir;

		if (!$c || !Newsletter::setting('nl_notify_finished', 1) || $c['num_total'] <= 0 || $c['id_member'] <= 0)
			return false;

		$request = $smcFunc['db_query']('', 'SELECT email_address, real_name FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => $c['id_member']));
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		if (!$row || Newsletter::normEmail($row['email_address']) === false)
			return false;

		loadLanguage('Newsletter');
		require_once($sourcedir . '/Subs-Post.php');

		$report = $scripturl . '?action=admin;area=newsletterstudio;sa=report;id=' . $c['id_campaign'];
		$body = sprintf($txt['nl_finished_mail_body'],
			un_htmlspecialchars($row['real_name']),
			$c['name'],
			comma_format($c['num_sent']),
			comma_format($c['num_failed']),
			$c['num_sent'] ? round($c['num_opens'] / $c['num_sent'] * 100, 1) : 0,
			$c['num_sent'] ? round($c['num_clicks'] / $c['num_sent'] * 100, 1) : 0,
			$report
		);

		return sendmail($row['email_address'], sprintf($txt['nl_finished_mail_subject'], $c['name']), $body, null, null, false, 2);
	}

	/**
	 * Rows claimed by a run that died mid-send (time limit, fatal error) would
	 * otherwise keep their campaign "sending" for ever. After 15 minutes they
	 * are marked failed: we can't know whether the mail left, and sending
	 * twice is worse than not at all.
	 */
	public static function recoverStale()
	{
		global $smcFunc;

		$cutoff = time() - 900;
		$request = $smcFunc['db_query']('', '
			SELECT id_campaign, COUNT(*) AS n
			FROM {db_prefix}nl_queue
			WHERE status = {int:claimed}
				AND sent_time < {int:cutoff}
			GROUP BY id_campaign',
			array('claimed' => Newsletter::Q_CLAIMED, 'cutoff' => $cutoff)
		);
		$stale = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$stale[(int) $row['id_campaign']] = (int) $row['n'];
		$smcFunc['db_free_result']($request);

		foreach ($stale as $cid => $n)
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}nl_queue
				SET status = {int:failed}
				WHERE id_campaign = {int:c}
					AND status = {int:claimed}
					AND sent_time < {int:cutoff}',
				array('failed' => Newsletter::Q_FAILED, 'c' => $cid, 'claimed' => Newsletter::Q_CLAIMED, 'cutoff' => $cutoff)
			);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_failed = num_failed + {int:n} WHERE id_campaign = {int:c}', array('n' => $smcFunc['db_affected_rows'](), 'c' => $cid));
		}

		return array_sum($stale);
	}

	/* ------------------------------------------------------------------
	 * Automations
	 * ---------------------------------------------------------------- */

	public static function automations($trigger = null, $enabledOnly = true)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}nl_automations
			WHERE 1 = 1' . ($trigger !== null ? '
				AND trigger_type = {string:t}' : '') . ($enabledOnly ? '
				AND enabled = {int:yes}' : '') . '
			ORDER BY id_automation',
			array('t' => (string) $trigger, 'yes' => 1)
		);
		$out = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			foreach (array('id_automation', 'trigger_value', 'id_list', 'enabled', 'created') as $k)
				$row[$k] = (int) $row[$k];
			$out[$row['id_automation']] = $row;
		}
		$smcFunc['db_free_result']($request);

		return $out;
	}

	public static function automationSteps($id_automation)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}nl_campaigns
			WHERE kind = {int:auto}
				AND id_automation = {int:a}
			ORDER BY delay_hours, id_campaign',
			array('auto' => Newsletter::KIND_AUTOMATION, 'a' => (int) $id_automation)
		);
		$out = array();
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$out[] = self::castCampaign($row);
		$smcFunc['db_free_result']($request);

		return $out;
	}

	/**
	 * Put a subscriber into an automation once; schedules each step.
	 */
	public static function enroll(array $auto, $id_subscriber, $base = null)
	{
		global $smcFunc;

		$base = $base === null ? time() : (int) $base;
		$sid = (int) $id_subscriber;

		$request = $smcFunc['db_query']('', 'SELECT 1 FROM {db_prefix}nl_auto_enrolled WHERE id_automation = {int:a} AND id_subscriber = {int:s}', array('a' => $auto['id_automation'], 's' => $sid));
		$already = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);
		if ($already)
			return false;

		$smcFunc['db_insert']('ignore', '{db_prefix}nl_auto_enrolled',
			array('id_automation' => 'int', 'id_subscriber' => 'int', 'enrolled' => 'int'),
			array($auto['id_automation'], $sid, $base),
			array('id_automation', 'id_subscriber')
		);

		foreach (self::automationSteps($auto['id_automation']) as $step)
		{
			$smcFunc['db_insert']('ignore', '{db_prefix}nl_queue',
				array('id_campaign' => 'int', 'id_subscriber' => 'int', 'status' => 'int', 'variant' => 'int', 'due' => 'int', 'sent_time' => 'int', 'opened' => 'int', 'clicked' => 'int'),
				array($step['id_campaign'], $sid, Newsletter::Q_PENDING, 0, $base + $step['delay_hours'] * 3600, 0, 0, 0),
				array('id_campaign', 'id_subscriber')
			);
			$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_campaigns SET num_total = num_total + 1 WHERE id_campaign = {int:c}', array('c' => $step['id_campaign']));
		}

		return true;
	}

	public static function triggerSubscribed($id_subscriber, array $lists)
	{
		if (!Newsletter::enabled())
			return 0;

		$n = 0;
		foreach (self::automations('subscribed') as $auto)
			if ($auto['id_list'] === 0 || in_array($auto['id_list'], $lists))
				$n += self::enroll($auto, $id_subscriber) ? 1 : 0;
		return $n;
	}

	public static function triggerRegistered($id_member)
	{
		$autos = self::automations('registered');
		if (empty($autos))
			return 0;

		self::ensureMemberSubscriber($id_member);
		$sub = Newsletter::subscriberByMember($id_member);
		if (!$sub || $sub['status'] !== Newsletter::SUB_ACTIVE)
			return 0;

		$n = 0;
		foreach ($autos as $auto)
			$n += self::enroll($auto, $sub['id_subscriber']) ? 1 : 0;
		return $n;
	}

	/**
	 * Create (or link) the subscriber row for one member, whatever their state.
	 */
	public static function ensureMemberSubscriber($id_member)
	{
		global $smcFunc;

		$request = $smcFunc['db_query']('', 'SELECT email_address, real_name FROM {db_prefix}members WHERE id_member = {int:m}', array('m' => (int) $id_member));
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
		if (!$row || ($email = Newsletter::normEmail($row['email_address'])) === false)
			return 0;

		$sub = Newsletter::subscriberByEmail($email);
		if ($sub)
		{
			if ($sub['id_member'] === 0)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}nl_subscribers SET id_member = {int:m} WHERE id_subscriber = {int:id}', array('m' => (int) $id_member, 'id' => $sub['id_subscriber']));
			return $sub['id_subscriber'];
		}

		$reason = Newsletter::isSuppressed($email);
		$status = $reason === false ? Newsletter::SUB_ACTIVE : ($reason === 'bounce' ? Newsletter::SUB_BOUNCED : ($reason === 'complaint' ? Newsletter::SUB_COMPLAINED : Newsletter::SUB_UNSUBSCRIBED));

		return (int) $smcFunc['db_insert']('insert', '{db_prefix}nl_subscribers',
			array('email' => 'string-255', 'name' => 'string-80', 'id_member' => 'int', 'status' => 'int', 'created' => 'int', 'confirmed' => 'int', 'source' => 'string-30', 'consent_time' => 'int'),
			array($email, $row['real_name'], (int) $id_member, $status, time(), time(), 'member', time()),
			array('id_subscriber'),
			1
		);
	}

	/**
	 * Members who have been away for exactly N days get the win-back series.
	 */
	public static function triggerInactive()
	{
		global $smcFunc;

		$n = 0;
		foreach (self::automations('inactive') as $auto)
		{
			$days = max(7, $auto['trigger_value']);
			$a = self::defaultAudience();
			$a['members'] = 1;
			$params = array('nl_from' => time() - ($days + 1) * 86400, 'nl_to' => time() - $days * 86400);
			$where = self::memberWhere($a, $params);

			$request = $smcFunc['db_query']('', '
				SELECT mem.id_member
				FROM {db_prefix}members AS mem
				WHERE ' . $where . '
					AND mem.last_login >= {int:nl_from}
					AND mem.last_login < {int:nl_to}
				LIMIT 2000',
				$params
			);
			$ids = array();
			while ($row = $smcFunc['db_fetch_row']($request))
				$ids[] = (int) $row[0];
			$smcFunc['db_free_result']($request);

			foreach ($ids as $id_member)
			{
				$sid = self::ensureMemberSubscriber($id_member);
				$sub = $sid ? Newsletter::subscriber($sid) : null;
				if ($sub && $sub['status'] === Newsletter::SUB_ACTIVE)
					$n += self::enroll($auto, $sid) ? 1 : 0;
			}
		}

		return $n;
	}

	/* ------------------------------------------------------------------
	 * Scheduled task
	 * ---------------------------------------------------------------- */

	public static function task()
	{
		global $smcFunc, $sourcedir;

		if (!Newsletter::enabled())
			return true;

		// Don't overlap with a run that's still going. One UPDATE claims the lock,
		// so two runs can never both get it, and the settings cache is left alone.
		$claim = (string) time();
		$smcFunc['db_insert']('ignore', '{db_prefix}settings', array('variable' => 'string-255', 'value' => 'string-65534'), array('nl_task_lock', '0'), array('variable'));
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}settings
			SET value = {string:claim}
			WHERE variable = {string:lock}
				AND (value = {string:free} OR value < {string:stale})',
			array('claim' => $claim, 'lock' => 'nl_task_lock', 'free' => '0', 'stale' => (string) (time() - 120))
		);
		if ($smcFunc['db_affected_rows']() < 1)
			return true;

		try
		{
			self::runTask();
		}
		finally
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}settings
				SET value = {string:free}
				WHERE variable = {string:lock}
					AND value = {string:claim}',
				array('free' => '0', 'lock' => 'nl_task_lock', 'claim' => $claim)
			);
			Newsletter::storeQuiet('nl_last_run', time());
		}
		return true;
	}

	protected static function runTask()
	{
		global $smcFunc, $sourcedir;

		loadLanguage('Newsletter');
		require_once($sourcedir . '/Subs-Post.php');

		self::recoverStale();

		// Scheduled campaigns whose time has come.
		$request = $smcFunc['db_query']('', '
			SELECT id_campaign
			FROM {db_prefix}nl_campaigns
			WHERE status = {int:scheduled}
				AND kind = {int:campaign}
				AND scheduled <= {int:now}
			ORDER BY scheduled
			LIMIT 5',
			array('scheduled' => Newsletter::C_SCHEDULED, 'campaign' => Newsletter::KIND_CAMPAIGN, 'now' => time())
		);
		$due = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$due[] = (int) $row[0];
		$smcFunc['db_free_result']($request);
		foreach ($due as $cid)
			self::start($cid);

		self::decideTests();

		// Once a day: win-back enrolments, refresh automation content, tidy up.
		if ((int) Newsletter::setting('nl_daily_last', 0) < time() - 86400)
		{
			updateSettings(array('nl_daily_last' => time()));
			self::triggerInactive();
			foreach (self::automations() as $auto)
				foreach (self::automationSteps($auto['id_automation']) as $step)
					self::render($step);
			self::prune();
		}

		self::sendBatch();
		self::finishCampaigns();
	}

	public static function prune()
	{
		global $smcFunc;

		$days = (int) Newsletter::setting('nl_retention_days', 365);
		if ($days > 0)
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_events WHERE time < {int:t}', array('t' => time() - $days * 86400));

		// Unconfirmed sign-ups expire after a week.
		$request = $smcFunc['db_query']('', 'SELECT id_subscriber FROM {db_prefix}nl_subscribers WHERE status = {int:pending} AND created < {int:t} AND consent_time < {int:t}', array('pending' => Newsletter::SUB_PENDING, 't' => time() - 7 * 86400));
		$ids = array();
		while ($row = $smcFunc['db_fetch_row']($request))
			$ids[] = (int) $row[0];
		$smcFunc['db_free_result']($request);
		if (!empty($ids))
		{
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_list_subs WHERE id_subscriber IN ({array_int:ids})', array('ids' => $ids));
			$smcFunc['db_query']('', 'DELETE FROM {db_prefix}nl_subscribers WHERE id_subscriber IN ({array_int:ids})', array('ids' => $ids));
		}
	}
}
