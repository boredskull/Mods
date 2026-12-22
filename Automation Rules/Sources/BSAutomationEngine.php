<?php
/** BoredSkull Automation Rules 1.2.0: takes in events and runs the queue. ISC licence. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSAutomationRules.php');

if (!class_exists('BSAR_Failure'))
{
	/** A failure whose message is safe to show administrators in the queue/log. */
	class BSAR_Failure extends RuntimeException
	{
		/** Which action failed, counting from 0, so an administrator can carry on from there. */
		public $step = null;
	}
}

/* ------------------------------------------------------------------------
 * Registry
 * --------------------------------------------------------------------- */

/** Native triggers => admin UI group. */
function BSAR_native_triggers()
{
	return array(
		'registration' => 'members',
		'first_post' => 'members',
		'post_milestone' => 'members',
		'member_inactive' => 'members',
		'member_anniversary' => 'members',
		'member_birthday' => 'members',
		'post_created' => 'posts',
		'topic_created' => 'posts',
		'reply_created' => 'posts',
		'topic_replies' => 'posts',
		'post_edited' => 'posts',
		'post_liked' => 'posts',
		'stalled_topic' => 'posts',
		'topic_locked' => 'posts',
		'post_reported' => 'moderation',
		'warning_issued' => 'moderation',
		'scheduled' => 'schedule',
	);
}

/** Ecosystem triggers, emitted by BoredSkull companion mods through BSAR_emit(). */
function BSAR_ecosystem_triggers()
{
	return array('bs_qa_answer_accepted', 'bs_topic_solved', 'bs_trust_level_changed', 'bs_club_joined', 'bs_event_rsvp', 'bs_reactions_received', 'bs_topic_form_submitted');
}

function BSAR_action_types()
{
	return array('send_pm', 'send_alert', 'notify_staff', 'add_group', 'remove_group', 'post_reply', 'post_topic', 'webhook');
}

/** Triggers whose events always carry a post. */
function BSAR_message_triggers()
{
	return array('post_created', 'topic_created', 'reply_created', 'first_post', 'post_milestone', 'post_edited', 'post_liked');
}

/** Triggers whose events normally carry a topic. Ecosystem/custom events may too. */
function BSAR_topic_triggers()
{
	return array_merge(BSAR_message_triggers(), array('stalled_topic', 'topic_locked', 'topic_replies', 'post_reported'));
}

/** Events without a member: scheduled always, reports on guest posts sometimes. */
function BSAR_trigger_needs_member($trigger)
{
	return !in_array($trigger, array('scheduled', 'post_reported'), true);
}

/** Actions that need a member to act on. */
function BSAR_member_actions()
{
	return array('send_pm', 'send_alert', 'add_group', 'remove_group');
}

/** Registered event types, including those added by installed mods. */
function BSAR_triggers()
{
	global $txt;
	loadLanguage('BSAutomation');
	$reserved = array();
	foreach (BSAR_native_triggers() as $id => $group)
		$reserved[$id] = $txt['bsar_t_' . $id];
	foreach (BSAR_ecosystem_triggers() as $id)
		$reserved[$id] = $txt['bsar_t_' . $id];

	$types = $reserved;
	if (function_exists('call_integration_hook'))
	{
		try
		{
			call_integration_hook('integrate_bsar_triggers', array(&$types));
		}
		catch (Throwable $e)
		{
			log_error('Automation Rules: trigger registration: ' . $e->getMessage(), 'general');
		}
	}
	if (!is_array($types))
		$types = array();
	// Integrations may add triggers but never relabel or remove reserved ones.
	$types = array_merge($types, $reserved);
	foreach ($types as $id => $label)
		if (!is_string($id) || !preg_match('/^[a-z][a-z0-9_]{0,31}$/', $id) || !is_string($label) || strlen($label) > 100)
			unset($types[$id]);
	return $types;
}

function BSAR_trigger_group($trigger)
{
	$native = BSAR_native_triggers();
	if (isset($native[$trigger]))
		return $native[$trigger];
	return in_array($trigger, BSAR_ecosystem_triggers(), true) ? 'ecosystem' : 'custom';
}

/* ------------------------------------------------------------------------
 * Small helpers
 * --------------------------------------------------------------------- */

function BSAR_json($s)
{
	global $smcFunc;
	if (is_array($s))
		return $s;
	if (!is_string($s) || $s === '')
		return array();
	$d = $smcFunc['json_decode']($s, true);
	return is_array($d) ? $d : array();
}

/** A stored name as plain text. SMF turns emoji into codes when the database can't hold them. */
function BSAR_plain($s)
{
	return preg_replace_callback('~&#(\d{5,7});~', function ($m) { return html_entity_decode($m[0], ENT_QUOTES | ENT_HTML5, 'UTF-8'); }, (string) $s);
}

function BSAR_int_list($v, $max = 200, $allow_zero = false)
{
	if (!is_array($v))
		$v = $v === '' || $v === null ? array() : explode(',', (string) $v);
	$out = array();
	foreach ($v as $x)
		if (is_scalar($x) && preg_match('/^\d+$/D', (string) $x) && ((int) $x > 0 || $allow_zero))
			$out[(int) $x] = (int) $x;
	return array_slice(array_values($out), 0, $max);
}

function BSAR_rule_params($rule)
{
	$p = BSAR_json(isset($rule['params']) ? $rule['params'] : '');
	return array(
		'milestone_posts' => max(0, min(1000000, (int) (isset($p['milestone_posts']) ? $p['milestone_posts'] : 0))),
		'reply_count' => max(1, min(100000, (int) (isset($p['reply_count']) ? $p['reply_count'] : 25))),
		'like_count' => max(1, min(100000, (int) (isset($p['like_count']) ? $p['like_count'] : 10))),
		'no_replies' => !empty($p['no_replies']) ? 1 : 0,
		'daily_limit' => max(1, min(5000, (int) (isset($p['daily_limit']) ? $p['daily_limit'] : 100))),
		'inactive_days' => max(0, min(3650, (int) (isset($p['inactive_days']) ? $p['inactive_days'] : 0))),
		'freq' => isset($p['freq']) && in_array($p['freq'], array('daily', 'weekly', 'monthly'), true) ? $p['freq'] : 'weekly',
		'weekday' => max(0, min(6, (int) (isset($p['weekday']) ? $p['weekday'] : 1))),
		'monthday' => max(1, min(28, (int) (isset($p['monthday']) ? $p['monthday'] : 1))),
		'hour' => max(0, min(23, (int) (isset($p['hour']) ? $p['hour'] : 9))),
	);
}

function BSAR_rule_conditions($rule)
{
	$raw = isset($rule['conditions']) ? $rule['conditions'] : '';
	$c = BSAR_json($raw);
	$out = array(
		'match' => isset($c['match']) && $c['match'] === 'any' ? 'any' : 'all',
		'boards' => BSAR_int_list(isset($c['boards']) ? $c['boards'] : array()),
		'exclude_boards' => BSAR_int_list(isset($c['exclude_boards']) ? $c['exclude_boards'] : array()),
		'groups_any' => BSAR_int_list(isset($c['groups_any']) ? $c['groups_any'] : array(), 200, true),
		'groups_none' => BSAR_int_list(isset($c['groups_none']) ? $c['groups_none'] : array(), 200, true),
		'min_posts' => max(0, (int) (isset($c['min_posts']) ? $c['min_posts'] : 0)),
		'max_posts' => max(0, (int) (isset($c['max_posts']) ? $c['max_posts'] : 0)),
		'min_age' => max(0, (int) (isset($c['min_age']) ? $c['min_age'] : 0)),
		'max_age' => max(0, (int) (isset($c['max_age']) ? $c['max_age'] : 0)),
		'has_link' => !empty($c['has_link']) ? 1 : 0,
		'keywords' => isset($c['keywords']) ? (string) $c['keywords'] : '',
		'whole_words' => !empty($c['whole_words']) ? 1 : 0,
		'regex' => isset($c['regex']) ? (string) $c['regex'] : '',
	);
	// 1.0.x rules stored a single board and minimum post count in legacy columns.
	if ($raw === '' || $raw === null)
	{
		if (!empty($rule['board_id']))
			$out['boards'] = array((int) $rule['board_id']);
		if (!empty($rule['threshold']))
			$out['min_posts'] = (int) $rule['threshold'];
	}
	return $out;
}

function BSAR_rule_actions($rule)
{
	$list = BSAR_json(isset($rule['actions']) ? $rule['actions'] : '');
	if (!$list && !empty($rule['action_type']))
	{
		if ($rule['action_type'] === 'send_pm')
			$list = array(array('type' => 'send_pm', 'sender' => (int) $rule['sender_id'], 'subject' => (string) $rule['pm_subject'], 'body' => (string) $rule['action_text']));
		elseif ($rule['action_type'] === 'add_group')
			$list = array(array('type' => 'add_group', 'group' => (int) $rule['target_id']));
	}
	$out = array();
	foreach ($list as $a)
		if (is_array($a) && isset($a['type']) && in_array($a['type'], BSAR_action_types(), true))
			$out[] = $a;
	return array_slice($out, 0, 5);
}

/* ------------------------------------------------------------------------
 * Event intake
 * --------------------------------------------------------------------- */

function BSAR_enabled_rules($triggers)
{
	global $smcFunc;
	$triggers = array_values((array) $triggers);
	if (!$triggers)
		return array();
	$r = $smcFunc['db_query']('', '
		SELECT *
		FROM {db_prefix}bsar_rules
		WHERE enabled = {int:one}
			AND trigger_type IN ({array_string:triggers})
		ORDER BY id_rule',
		array('one' => 1, 'triggers' => $triggers)
	);
	$list = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$list[] = $row;
	$smcFunc['db_free_result']($r);
	return $list;
}

/** Atomic unique event insert; a unique (rule, event) key stops re-enqueueing. */
function BSAR_enqueue($rule, $event_key, $payload)
{
	global $smcFunc;
	$id = (int) (is_array($rule) ? $rule['id_rule'] : $rule);
	$delay = is_array($rule) ? max(0, min(720, (int) (isset($rule['action_delay']) ? $rule['action_delay'] : 0))) : 0;
	if ($id < 1 || !is_string($event_key) || !preg_match('/^[A-Za-z0-9:_-]{1,120}$/', $event_key) || !is_array($payload))
		return false;
	try
	{
		$smcFunc['db_insert']('ignore', '{db_prefix}bsar_queue',
			array('id_rule' => 'int', 'event_key' => 'string-120', 'payload' => 'string', 'status' => 'string-16', 'created_at' => 'int', 'started_at' => 'int', 'available_at' => 'int'),
			array($id, $event_key, $smcFunc['json_encode']($payload), 'pending', time(), 0, $delay ? time() + $delay * 3600 : 0),
			array('id_rule', 'event_key')
		);
		return true;
	}
	catch (Throwable $e)
	{
		log_error('Automation Rules: could not queue an event: ' . $e->getMessage(), 'general');
		return false;
	}
}

/** Cheap board filter at intake so excluded boards never fill the queue. */
function BSAR_board_prefilter($rule, $board)
{
	$c = BSAR_rule_conditions($rule);
	if ($board && in_array((int) $board, $c['exclude_boards'], true))
		return false;
	if ($c['match'] === 'all' && $c['boards'] && !in_array((int) $board, $c['boards'], true))
		return false;
	return true;
}

/** An event from another mod, through BSAR_emit(). */
function BSAR_take_event($trigger, $event_key, $payload)
{
	static $emitted = 0, $active = array();
	if ($emitted >= 60)
		return;
	$native = BSAR_native_triggers();
	if (isset($native[$trigger]) || !preg_match('/^[a-zA-Z0-9:_-]{1,110}$/', $event_key))
		return;
	$types = BSAR_triggers();
	if (!isset($types[$trigger]))
		return;
	$clean = array();
	foreach (array('member', 'topic', 'board', 'message', 'value') as $k)
		if (isset($payload[$k]))
			$clean[$k] = (int) $payload[$k];
	if (empty($clean['member']) || $clean['member'] < 1 || count($active) >= 5)
		return;
	$key = $trigger . ':' . $event_key;
	if (isset($active[$key]))
		return;
	$active[$key] = true;
	foreach (BSAR_enabled_rules(array($trigger)) as $rule)
	{
		if ($emitted >= 60)
			break;
		if (!empty($clean['board']) && !BSAR_board_prefilter($rule, $clean['board']))
			continue;
		BSAR_enqueue($rule, $event_key, $clean);
		++$emitted;
	}
	unset($active[$key]);
}

/**
 * A new approved post. $counted: does it add to the author's post count? $reply: is it a reply?
 * SMF calls us before it raises the post count and the number of replies, so add them here.
 */
function BSAR_take_post($msg_id, $counted, $reply)
{
	$rules = BSAR_enabled_rules(BSAR_post_triggers());
	if (!$rules)
		return;
	$row = BSAR_post_row($msg_id);
	if ($row)
		BSAR_queue_post($rules, $row, (int) $row['posts'] + $counted, $counted, (int) $row['num_replies'] + $reply, $reply);
}

/** Posts a moderator has just approved. By now the counts are up to date. */
function BSAR_take_approved($msgs, $topics, $members)
{
	$rules = BSAR_enabled_rules(BSAR_post_triggers());
	if (!$rules)
		return;
	$seen = $msgs = array_map('intval', (array) $msgs);
	sort($msgs);
	foreach ($msgs as $id)
	{
		$row = BSAR_post_row($id);
		if (!$row || !(int) $row['approved'])
			continue;
		$member = (int) $row['id_member'];
		$topic = (int) $row['id_topic'];
		// Several can be approved at once, so check the whole step the counts have made.
		$added = isset($members[$member]) ? (int) $members[$member] : 0;
		$replies = isset($topics[$topic]['replies']) ? (int) $topics[$topic]['replies'] : 0;
		BSAR_queue_post($rules, $row, (int) $row['posts'], $added, (int) $row['num_replies'], $replies, $seen);
	}
}

function BSAR_post_row($msg_id)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.approved, t.id_first_msg, t.id_member_started, t.num_replies, COALESCE(mem.posts, 0) AS posts
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE m.id_msg = {int:id}
		LIMIT 1',
		array('id' => (int) $msg_id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? $row : null;
}

/** $posts and $replies are the new totals, $posts_added and $replies_added how much of them is new. */
function BSAR_queue_post($rules, $row, $posts, $posts_added, $replies, $replies_added, $with = array())
{
	global $smcFunc;
	$msg_id = (int) $row['id_msg'];
	$member = (int) $row['id_member'];
	$board = (int) $row['id_board'];
	$topic_id = (int) $row['id_topic'];
	$starts = (int) $row['id_first_msg'] === $msg_id;
	$payload = array('member' => $member, 'board' => $board, 'topic' => $topic_id, 'message' => $msg_id);
	$first = null;
	foreach ($rules as $rule)
	{
		if (!BSAR_board_prefilter($rule, $board))
			continue;
		$params = BSAR_rule_params($rule);
		if ($rule['trigger_type'] === 'topic_replies')
		{
			$n = $params['reply_count'];
			if (!$starts && $n > 0 && $replies >= $n && $replies - $replies_added < $n && (int) $row['id_member_started'])
				BSAR_enqueue($rule, 'replies:' . $topic_id . ':' . $n, array('member' => (int) $row['id_member_started'], 'board' => $board, 'topic' => $topic_id, 'value' => $n));
			continue;
		}
		if (!$member)
			continue;
		switch ($rule['trigger_type'])
		{
			case 'post_created':
				BSAR_enqueue($rule, 'post:' . $msg_id, $payload);
				break;
			case 'topic_created':
				if ($starts)
					BSAR_enqueue($rule, 'topic:' . $topic_id, $payload);
				break;
			case 'reply_created':
				if (!$starts)
					BSAR_enqueue($rule, 'reply:' . $msg_id, $payload);
				break;
			case 'first_post':
				if ($first === null)
				{
					$q = $smcFunc['db_query']('', '
						SELECT id_msg
						FROM {db_prefix}messages
						WHERE id_member = {int:member}
							AND approved = {int:yes}
							AND id_msg NOT IN ({array_int:new})
						LIMIT 1',
						array('member' => $member, 'yes' => 1, 'new' => $with ? $with : array($msg_id))
					);
					$first = $smcFunc['db_num_rows']($q) == 0;
					$smcFunc['db_free_result']($q);
				}
				if ($first)
					BSAR_enqueue($rule, 'firstpost:' . $member, $payload);
				break;
			case 'post_milestone':
				$n = $params['milestone_posts'];
				if ($n > 0 && $posts_added > 0 && $posts >= $n && $posts - $posts_added < $n)
					BSAR_enqueue($rule, 'milestone:' . $member . ':' . $n, $payload + array('value' => $n));
				break;
		}
	}
}

function BSAR_take_edit($id)
{
	global $user_info;
	$rules = BSAR_enabled_rules(array('post_edited'));
	$row = $rules ? BSAR_message($id) : null;
	if (!$row || !(int) $row['approved'] || !(int) $row['id_member'])
		return;
	$payload = array('member' => (int) $row['id_member'], 'board' => (int) $row['id_board'], 'topic' => (int) $row['id_topic'], 'message' => (int) $id, 'editor' => (int) $user_info['id']);
	foreach ($rules as $rule)
		if (BSAR_board_prefilter($rule, (int) $row['id_board']))
			BSAR_enqueue($rule, 'edit:' . (int) $id . ':' . bin2hex(random_bytes(8)), $payload);
}

function BSAR_take_like($id)
{
	global $smcFunc;
	$rules = BSAR_enabled_rules(array('post_liked'));
	if (!$rules)
		return;
	$r = $smcFunc['db_query']('', '
		SELECT id_member, id_board, id_topic, approved, likes
		FROM {db_prefix}messages
		WHERE id_msg = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row || !(int) $row['approved'] || !(int) $row['id_member'])
		return;
	foreach ($rules as $rule)
	{
		$n = BSAR_rule_params($rule)['like_count'];
		if ((int) $row['likes'] === $n && BSAR_board_prefilter($rule, (int) $row['id_board']))
			BSAR_enqueue($rule, 'likes:' . (int) $id . ':' . $n, array('member' => (int) $row['id_member'], 'board' => (int) $row['id_board'], 'topic' => (int) $row['id_topic'], 'message' => (int) $id, 'value' => $n));
	}
}

function BSAR_take_member($id)
{
	foreach (BSAR_enabled_rules(array('registration')) as $rule)
		BSAR_enqueue($rule, 'registration:' . (int) $id, array('member' => (int) $id));
}

/** Keeps the list of triggers in use that BSAR_live() reads. */
function BSAR_refresh_live()
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT DISTINCT trigger_type FROM {db_prefix}bsar_rules WHERE enabled = {int:one}', array('one' => 1));
	$list = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$list[] = $row['trigger_type'];
	$smcFunc['db_free_result']($r);
	sort($list);
	// SMF doesn't store a new setting that is empty.
	updateSettings(array('bsar_live' => $list ? implode(',', $list) : '-'));
}

/* ------------------------------------------------------------------------
 * Scans (run by the scheduled task)
 * --------------------------------------------------------------------- */

function BSAR_scan_get($id)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', '
		SELECT cursor_topic, cursor_extra
		FROM {db_prefix}bsar_scan
		WHERE id_rule = {int:rule}',
		array('rule' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return array('cursor' => (int) (isset($row['cursor_topic']) ? $row['cursor_topic'] : 0), 'extra' => (int) (isset($row['cursor_extra']) ? $row['cursor_extra'] : 0));
}

function BSAR_scan_set($id, $cursor, $extra = 0)
{
	global $smcFunc;
	$smcFunc['db_insert']('replace', '{db_prefix}bsar_scan',
		array('id_rule' => 'int', 'cursor_topic' => 'int', 'cursor_extra' => 'int'),
		array((int) $id, (int) $cursor, (int) $extra),
		array('id_rule')
	);
}

function BSAR_scan()
{
	$now = time();
	if (!BSAR_live(array('stalled_topic', 'topic_locked', 'post_reported', 'warning_issued', 'member_inactive', 'member_anniversary', 'member_birthday', 'scheduled')))
		return;
	foreach (BSAR_enabled_rules(array('stalled_topic', 'topic_locked', 'post_reported', 'warning_issued', 'member_inactive', 'member_anniversary', 'member_birthday', 'scheduled')) as $rule)
	{
		try
		{
			switch ($rule['trigger_type'])
			{
				case 'stalled_topic':
				case 'topic_locked':
					BSAR_scan_topics($rule, $now);
					break;
				case 'post_reported':
					BSAR_scan_reports($rule);
					break;
				case 'warning_issued':
					BSAR_scan_warnings($rule);
					break;
				case 'member_inactive':
					BSAR_scan_inactive($rule, $now);
					break;
				case 'member_anniversary':
					BSAR_scan_anniversaries($rule, $now);
					break;
				case 'member_birthday':
					BSAR_scan_birthdays($rule, $now);
					break;
				case 'scheduled':
					BSAR_scan_schedule($rule, $now);
					break;
			}
		}
		catch (Throwable $e)
		{
			log_error('Automation Rules: scan failed for rule #' . (int) $rule['id_rule'] . ': ' . $e->getMessage(), 'general');
		}
	}
}

/** The oldest post made at or after this time. Post IDs go up with time, and SMF has no index on the time alone. */
function BSAR_msg_at($time)
{
	global $smcFunc, $modSettings;
	$lo = 1;
	$hi = isset($modSettings['maxMsgID']) ? (int) $modSettings['maxMsgID'] + 1 : 1;
	while ($lo < $hi)
	{
		$mid = (int) floor(($lo + $hi) / 2);
		$r = $smcFunc['db_query']('', 'SELECT id_msg, poster_time FROM {db_prefix}messages WHERE id_msg >= {int:id} ORDER BY id_msg LIMIT 1', array('id' => $mid));
		$row = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		if (!$row || (int) $row['poster_time'] >= $time)
			$hi = $mid;
		else
			$lo = (int) $row['id_msg'] + 1;
	}
	return $lo;
}

function BSAR_recycle_board()
{
	global $modSettings;
	return !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
}

/**
 * Stalled and locked topics, in the order of their last post. Stalled topics only ever
 * need the ones that have come due since the last scan, plus a full look once a day.
 */
function BSAR_scan_topics($rule, $now)
{
	global $smcFunc;
	$trigger = $rule['trigger_type'];
	$stalled = $trigger === 'stalled_topic';
	$id = (int) $rule['id_rule'];
	$params = BSAR_rule_params($rule);
	$today = (int) date('Ymd', $now);
	$scan = BSAR_scan_get($id);
	$cutoff = $now - ($stalled ? 3600 * max(1, (int) $rule['delay_hours']) : 0);
	$earliest = max($cutoff - 7 * 86400, (int) $rule['activated_at'] - ($now - $cutoff));
	$after = $scan['extra'] === $today ? $scan['cursor'] : 0;
	if (!$after)
		$after = BSAR_msg_at($earliest) - 1;
	$req = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_member_started, t.id_last_msg
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_last_msg)
		WHERE t.id_last_msg > {int:after}
			AND t.approved = {int:yes}
			AND m.approved = {int:yes}
			AND t.id_redirect_topic = {int:no}
			AND t.id_board != {int:recycle}
			AND m.poster_time >= {int:earliest}
			AND m.poster_time <= {int:cutoff}
			AND ' . ($stalled ? 't.locked = {int:no}' : 't.locked != {int:no} AND t.id_topic > {int:floor}') . ($params['no_replies'] ? '
			AND t.num_replies = {int:no}' : '') . '
		ORDER BY t.id_last_msg
		LIMIT 200',
		array('after' => $after, 'yes' => 1, 'no' => 0, 'recycle' => BSAR_recycle_board() ?: -1, 'earliest' => $earliest, 'cutoff' => $cutoff, 'floor' => (int) $rule['topic_floor'])
	);
	$rows = array();
	while ($x = $smcFunc['db_fetch_assoc']($req))
		$rows[] = $x;
	$smcFunc['db_free_result']($req);
	$last = $after;
	foreach ($rows as $x)
	{
		$last = (int) $x['id_last_msg'];
		if (!(int) $x['id_member_started'] || !BSAR_board_prefilter($rule, (int) $x['id_board']))
			continue;
		BSAR_enqueue($rule, $stalled ? 'stalled:' . (int) $x['id_topic'] . ':' . $last : 'locked:' . (int) $x['id_topic'], array('topic' => (int) $x['id_topic'], 'board' => (int) $x['id_board'], 'member' => (int) $x['id_member_started'], 'last_msg' => $last));
	}
	// A topic can be locked long after its last post, so those start again each time.
	BSAR_scan_set($id, $stalled || count($rows) === 200 ? $last : 0, $today);
}

/** The highest ID in a log, to start or finish a scan at. */
function BSAR_log_top($table, $col)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT MAX(' . $col . ') AS top FROM {db_prefix}' . $table, array());
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return (int) $row['top'];
}

/** New reports since the rule was turned on. */
function BSAR_scan_reports($rule)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$cursor = BSAR_scan_get($id)['cursor'];
	$top = BSAR_log_top('log_reported', 'id_report');
	if ($top <= $cursor)
		return;
	$req = $smcFunc['db_query']('', '
		SELECT id_report, id_msg, id_topic, id_board, id_member
		FROM {db_prefix}log_reported
		WHERE id_report > {int:after}
			AND id_report <= {int:top}
			AND time_started >= {int:since}
		ORDER BY id_report
		LIMIT 200',
		array('after' => $cursor, 'top' => $top, 'since' => (int) $rule['activated_at'])
	);
	$n = 0;
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		++$n;
		$cursor = (int) $x['id_report'];
		if ((int) $x['id_board'] && !BSAR_board_prefilter($rule, (int) $x['id_board']))
			continue;
		BSAR_enqueue($rule, 'report:' . $cursor, array('member' => (int) $x['id_member'], 'topic' => (int) $x['id_topic'], 'board' => (int) $x['id_board'], 'message' => (int) $x['id_msg'], 'report' => $cursor));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $n === 200 ? $cursor : $top);
}

/** New warnings since the rule was turned on. */
function BSAR_scan_warnings($rule)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$cursor = BSAR_scan_get($id)['cursor'];
	$top = BSAR_log_top('log_comments', 'id_comment');
	if ($top <= $cursor)
		return;
	$req = $smcFunc['db_query']('', '
		SELECT id_comment, id_recipient, counter
		FROM {db_prefix}log_comments
		WHERE id_comment > {int:after}
			AND id_comment <= {int:top}
			AND comment_type = {string:warning}
			AND log_time >= {int:since}
		ORDER BY id_comment
		LIMIT 200',
		array('after' => $cursor, 'top' => $top, 'warning' => 'warning', 'since' => (int) $rule['activated_at'])
	);
	$n = 0;
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		++$n;
		$cursor = (int) $x['id_comment'];
		if ((int) $x['id_recipient'])
			BSAR_enqueue($rule, 'warning:' . $cursor, array('member' => (int) $x['id_recipient'], 'warning' => $cursor, 'value' => (int) $x['counter']));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $n === 200 ? $cursor : $top);
}

/** Birthdays, once a day. SMF stores 1004 as the year when a member keeps it to themselves, and 1 January 1004 when there is none. */
function BSAR_scan_birthdays($rule, $now)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$today = (int) date('Ymd', $now);
	$cursor = BSAR_scan_get($id);
	if ($cursor['extra'] === $today && $cursor['cursor'] === 0)
		return;
	$req = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}members
		WHERE id_member > {int:after}
			AND is_activated = {int:one}
			AND birthdate != {date:none}
			AND EXTRACT(MONTH FROM birthdate) = {int:month}
			AND EXTRACT(DAY FROM birthdate) = {int:day}
		ORDER BY id_member
		LIMIT 500',
		array('after' => $cursor['extra'] === $today ? $cursor['cursor'] : 0, 'one' => 1, 'none' => '1004-01-01', 'month' => (int) date('n', $now), 'day' => (int) date('j', $now))
	);
	$n = 0;
	$last = 0;
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		++$n;
		$last = (int) $x['id_member'];
		BSAR_enqueue($rule, 'birthday:' . $last . ':' . date('Y', $now), array('member' => $last));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $n === 500 ? $last : 0, $today);
}

/** Members whose last visit crosses the inactivity threshold after activation, within a rolling seven-day window. */
function BSAR_scan_inactive($rule, $now)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$days = max(1, BSAR_rule_params($rule)['inactive_days']);
	$cursor = BSAR_scan_get($id);
	$cut = $now - $days * 86400;
	$earliest = max($cut - 7 * 86400, (int) $rule['activated_at'] - $days * 86400);
	$req = $smcFunc['db_query']('', '
		SELECT id_member, last_login
		FROM {db_prefix}members
		WHERE id_member > {int:after}
			AND is_activated = {int:one}
			AND last_login > {int:zero}
			AND last_login >= {int:earliest}
			AND last_login <= {int:cut}
		ORDER BY id_member
		LIMIT 200',
		array('after' => $cursor['cursor'], 'one' => 1, 'zero' => 0, 'earliest' => $earliest, 'cut' => $cut)
	);
	$n = 0;
	$last = 0;
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		++$n;
		$last = (int) $x['id_member'];
		BSAR_enqueue($rule, 'inactive:' . $last . ':' . (int) $x['last_login'], array('member' => $last, 'last_login' => (int) $x['last_login']));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $n === 200 ? $last : 0);
}

/** Registration anniversaries, once per calendar day (server time). */
function BSAR_scan_anniversaries($rule, $now)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$today = (int) date('Ymd', $now);
	$cursor = BSAR_scan_get($id);
	if ($cursor['extra'] === $today && $cursor['cursor'] === 0)
		return;
	$after = $cursor['extra'] === $today ? $cursor['cursor'] : 0;
	$m = (int) date('n', $now);
	$d = (int) date('j', $now);
	$y = (int) date('Y', $now);
	$ranges = array();
	$params = array('after' => $after, 'one' => 1);
	for ($i = 1; $i <= 40; $i++)
	{
		if (!checkdate($m, $d, $y - $i))
			continue;
		$start = mktime(0, 0, 0, $m, $d, $y - $i);
		$params['s' . $i] = $start;
		$params['e' . $i] = mktime(0, 0, 0, $m, $d + 1, $y - $i);
		$ranges[] = '(date_registered >= {int:s' . $i . '} AND date_registered < {int:e' . $i . '})';
	}
	$req = $smcFunc['db_query']('', '
		SELECT id_member, date_registered
		FROM {db_prefix}members
		WHERE id_member > {int:after}
			AND is_activated = {int:one}
			AND (' . implode(' OR ', $ranges) . ')
		ORDER BY id_member
		LIMIT 500',
		$params
	);
	$n = 0;
	$last = 0;
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		++$n;
		$last = (int) $x['id_member'];
		$years = $y - (int) date('Y', (int) $x['date_registered']);
		BSAR_enqueue($rule, 'anniv:' . $last . ':' . $y, array('member' => $last, 'value' => $years));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $n === 500 ? $last : 0, $today);
}

/** Scheduled rules fire once for each due time. SMF runs its tasks when somebody visits, so a quiet forum may be up to 12 hours late. */
function BSAR_scan_schedule($rule, $now)
{
	global $smcFunc;
	$next = (int) $rule['next_run'];
	$params = BSAR_rule_params($rule);
	if ($next < 1)
	{
		$next = BSAR_next_run($params, $now);
	}
	elseif ($now >= $next)
	{
		if ($now - $next <= 43200)
			BSAR_enqueue($rule, 'schedule:' . $next, array('member' => 0, 'value' => $next));
		$next = BSAR_next_run($params, $now);
	}
	else
		return;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_rules
		SET next_run = {int:next}
		WHERE id_rule = {int:id}',
		array('next' => $next, 'id' => (int) $rule['id_rule'])
	);
}

/** Next due time in the forum's default time zone. */
function BSAR_next_run($p, $now)
{
	global $modSettings;
	$name = !empty($modSettings['default_timezone']) ? $modSettings['default_timezone'] : date_default_timezone_get();
	try
	{
		$tz = new DateTimeZone($name);
	}
	catch (Exception $e)
	{
		$tz = new DateTimeZone('UTC');
	}
	$base = new DateTime('@' . $now);
	$base->setTimezone($tz);
	for ($i = 0; $i <= 62; $i++)
	{
		$c = clone $base;
		if ($i)
			$c->modify('+' . $i . ' day');
		$c->setTime($p['hour'], 0, 0);
		if ($c->getTimestamp() <= $now)
			continue;
		if ($p['freq'] === 'weekly' && (int) $c->format('w') !== $p['weekday'])
			continue;
		if ($p['freq'] === 'monthly' && (int) $c->format('j') !== $p['monthday'])
			continue;
		return $c->getTimestamp();
	}
	return $now + 86400;
}

/* ------------------------------------------------------------------------
 * Queue
 * --------------------------------------------------------------------- */

function BSAR_recover_expired_claims()
{
	global $smcFunc;
	// Mark interrupted execution as needing human review, never silently resend.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_queue
		SET status = {string:review}
		WHERE status = {string:running}
			AND started_at < {int:cutoff}',
		array('review' => 'needs_review', 'running' => 'running', 'cutoff' => time() - 900)
	);
}

/** How many times a rule has run today. Events that were skipped don't count. */
function BSAR_used_today($rule)
{
	global $smcFunc;
	$req = $smcFunc['db_query']('', '
		SELECT COUNT(*) AS total
		FROM {db_prefix}bsar_queue
		WHERE id_rule = {int:rule}
			AND status IN ({array_string:ran})
			AND started_at >= {int:start}',
		array('rule' => (int) $rule, 'ran' => array('done', 'running', 'needs_review', 'reviewed'), 'start' => strtotime('today'))
	);
	$row = $smcFunc['db_fetch_assoc']($req);
	$smcFunc['db_free_result']($req);
	return (int) $row['total'];
}

/** Today's limit is used up: the rest wait for tomorrow. */
function BSAR_put_off($rule)
{
	global $smcFunc;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_queue
		SET available_at = {int:next}
		WHERE id_rule = {int:rule}
			AND status = {string:pending}
			AND available_at < {int:next}',
		array('next' => strtotime('tomorrow'), 'rule' => (int) $rule, 'pending' => 'pending')
	);
}

/**
 * Takes one job. The update only works for the first to try, and the rule has to be on
 * at that moment. A job that was being run is never taken again by itself.
 */
function BSAR_claim(&$j)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsar_rules WHERE id_rule = {int:id} AND enabled = {int:yes}', array('id' => (int) $j['id_rule'], 'yes' => 1));
	$rule = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$rule)
		return false;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_queue
		SET status = {string:running}, started_at = {int:now}
		WHERE id_queue = {int:id}
			AND status = {string:pending}
			AND available_at <= {int:now}',
		array('running' => 'running', 'now' => time(), 'id' => (int) $j['id_queue'], 'pending' => 'pending')
	);
	if (!$smcFunc['db_affected_rows']())
		return false;
	$j = array_merge($j, $rule);
	return true;
}

function BSAR_log($rule, $event, $status, $note = '')
{
	global $smcFunc;
	try
	{
		$smcFunc['db_insert']('', '{db_prefix}bsar_log',
			array('id_rule' => 'int', 'event_key' => 'string-120', 'status' => 'string-20', 'note' => 'string-255', 'logged_at' => 'int'),
			array((int) $rule, (string) $event, (string) $status, $smcFunc['substr']((string) $note, 0, 250), time()),
			array('id_log')
		);
		return true;
	}
	catch (Throwable $e)
	{
		log_error('Automation Rules: could not write to the log: ' . $e->getMessage(), 'general');
		return false;
	}
}

/** cron.php loads no user and not every file that the actions need. */
function BSAR_prepare()
{
	global $user_info, $sourcedir, $language;
	require_once($sourcedir . '/Logging.php');
	$user_info = (is_array($user_info) ? $user_info : array()) + array('id' => 0, 'name' => '', 'username' => '', 'ip' => '127.0.0.1', 'ip2' => '127.0.0.1', 'language' => $language, 'is_guest' => true, 'is_admin' => false, 'is_mod' => false, 'permissions' => array(), 'groups' => array(-1), 'ignoreusers' => array(), 'buddies' => array(), 'smiley_set' => '', 'time_format' => '', 'posts' => 0);
	loadLanguage('index');
	loadLanguage('BSAutomation');
}

function BSAR_run($batch = 100)
{
	global $smcFunc;
	$batch = max(1, min(500, (int) $batch));
	$deadline = microtime(true) + 15;
	BSAR_recover_expired_claims();
	$req = $smcFunc['db_query']('', '
		SELECT q.id_queue, q.id_rule, q.event_key, q.payload, q.created_at
		FROM {db_prefix}bsar_queue AS q
			INNER JOIN {db_prefix}bsar_rules AS r ON (r.id_rule = q.id_rule)
		WHERE q.status = {string:pending}
			AND q.available_at <= {int:now}
			AND r.enabled = {int:yes}
		ORDER BY q.id_queue
		LIMIT {int:batch}',
		array('pending' => 'pending', 'yes' => 1, 'now' => time(), 'batch' => $batch)
	);
	$jobs = array();
	while ($row = $smcFunc['db_fetch_assoc']($req))
		$jobs[] = $row;
	$smcFunc['db_free_result']($req);
	if (!$jobs)
		return;

	BSAR_prepare();
	$used = array();
	foreach ($jobs as $j)
	{
		if (microtime(true) > $deadline)
			break;
		$id = (int) $j['id_rule'];
		if (isset($used[$id]) && $used[$id] === false)
			continue;
		try
		{
			if (!BSAR_claim($j))
				continue;
		}
		catch (Throwable $e)
		{
			log_error('Automation Rules: could not start a job: ' . $e->getMessage(), 'general');
			continue;
		}
		$limit = BSAR_rule_params($j)['daily_limit'];
		if (!isset($used[$id]))
			$used[$id] = BSAR_used_today($id) - 1;
		if ($used[$id] >= $limit)
		{
			BSAR_finish($j, 'pending');
			BSAR_put_off($id);
			$used[$id] = false;
			continue;
		}
		$status = 'needs_review';
		$note = 'Action outcome not verified';
		$payload = array();
		try
		{
			$payload = $smcFunc['json_decode']($j['payload'], true);
			if (!is_array($payload))
				throw new BSAR_Failure('Invalid event payload');
			// An account that isn't active yet: look again in an hour, for up to a week.
			if ($j['trigger_type'] === 'registration' && !empty($payload['member']) && time() - (int) $j['created_at'] < 7 * 86400)
			{
				$member = BSAR_member($payload['member']);
				if ($member && in_array((int) $member['is_activated'], array(0, 3, 4, 5), true))
				{
					BSAR_finish($j, 'pending', time() + 3600);
					continue;
				}
			}
			list($status, $note) = BSAR_apply($j, $payload);
		}
		catch (Throwable $e)
		{
			$status = 'needs_review';
			$note = $e->getMessage();
			// Remember where it stopped, in case an administrator wants to try again.
			if ($e instanceof BSAR_Failure && $e->step !== null)
				$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_queue SET payload = {string:payload} WHERE id_queue = {int:id}', array('payload' => $smcFunc['json_encode'](array('from' => $e->step) + $payload), 'id' => (int) $j['id_queue']));
			log_error('Automation Rules: rule #' . $id . ' needs a look (queue #' . (int) $j['id_queue'] . '): ' . $note, 'general');
		}
		if ($status !== 'skipped')
			++$used[$id];
		BSAR_log($id, $j['event_key'], $status, $note);
		BSAR_finish($j, $status);
	}
}

/** Ends a job, or puts it back in the queue. */
function BSAR_finish($j, $status, $later = 0)
{
	global $smcFunc;
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_queue
		SET status = {string:status}' . ($status === 'pending' ? ', started_at = {int:zero}, available_at = {int:later}' : '') . '
		WHERE id_queue = {int:id}
			AND status = {string:running}',
		array('status' => $status, 'zero' => 0, 'later' => $later, 'id' => (int) $j['id_queue'], 'running' => 'running')
	);
}

/* ------------------------------------------------------------------------
 * Loading
 * --------------------------------------------------------------------- */

function BSAR_member($id)
{
	global $smcFunc;
	if ((int) $id < 1)
		return null;
	$r = $smcFunc['db_query']('', '
		SELECT id_member, posts, additional_groups, id_group, id_post_group, is_activated, real_name, member_name,
			date_registered, last_login, pm_ignore_list, pm_receive_from, buddy_list
		FROM {db_prefix}members
		WHERE id_member = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? $row : null;
}

function BSAR_member_groups($m)
{
	if (!$m)
		return array();
	$ids = array((int) $m['id_group'], (int) $m['id_post_group']);
	foreach (explode(',', (string) $m['additional_groups']) as $g)
		$ids[] = (int) $g;
	return array_values(array_unique(array_merge(array((int) $m['id_group']), array_filter($ids))));
}

function BSAR_topic($id)
{
	global $smcFunc;
	if ((int) $id < 1)
		return null;
	$r = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.id_last_msg, t.num_replies, t.locked, t.approved, t.id_redirect_topic, m.subject
		FROM {db_prefix}topics AS t
			LEFT JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
		WHERE t.id_topic = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? $row : null;
}

function BSAR_message($id)
{
	global $smcFunc;
	if ((int) $id < 1)
		return null;
	$r = $smcFunc['db_query']('', '
		SELECT id_msg, id_topic, id_board, id_member, approved, subject, body, poster_time
		FROM {db_prefix}messages
		WHERE id_msg = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? $row : null;
}

function BSAR_board($id)
{
	global $smcFunc;
	static $known = array();
	$id = (int) $id;
	if ($id < 1)
		return null;
	if (isset($known[$id]))
		return $known[$id];
	$r = $smcFunc['db_query']('', '
		SELECT id_board, name, member_groups, deny_member_groups
		FROM {db_prefix}boards
		WHERE id_board = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? $known[$id] = $row : null;
}

/* ------------------------------------------------------------------------
 * Evaluation
 * --------------------------------------------------------------------- */

/**
 * Loads the event context and checks it. $why receives readable reasons for failures.
 * $dry skips event-state revalidation (used by the admin test tool).
 */
function BSAR_evaluate($rule, $data, &$ctx, &$why, $dry = false)
{
	global $txt;
	loadLanguage('BSAutomation');
	$why = array();
	$ctx = array('member' => null, 'topic' => null, 'board' => null, 'message' => null, 'data' => $data, 'tests' => array());
	$trigger = $rule['trigger_type'];

	$mid = (int) (isset($data['member']) ? $data['member'] : 0);
	if ($mid)
	{
		$ctx['member'] = BSAR_member($mid);
		if (!$ctx['member'])
		{
			$why[] = $txt['bsar_why_member_missing'];
			return false;
		}
		if ((int) $ctx['member']['is_activated'] !== 1)
		{
			$why[] = $txt['bsar_why_member_inactive'];
			return false;
		}
	}
	elseif (BSAR_trigger_needs_member($trigger) && (isset(BSAR_native_triggers()[$trigger]) || !$dry))
	{
		$why[] = $txt['bsar_why_no_member'];
		return false;
	}

	if (!empty($data['message']))
		$ctx['message'] = BSAR_message($data['message']);
	if (!$ctx['message'] && in_array($trigger, BSAR_message_triggers(), true))
	{
		$why[] = $txt['bsar_why_post_missing'];
		return false;
	}
	$tid = !empty($data['topic']) ? (int) $data['topic'] : ($ctx['message'] ? (int) $ctx['message']['id_topic'] : 0);
	if ($tid)
		$ctx['topic'] = BSAR_topic($tid);
	$bid = $ctx['topic'] ? (int) $ctx['topic']['id_board'] : (!empty($data['board']) ? (int) $data['board'] : 0);
	if (!$dry && (($ctx['message'] && (!$ctx['topic'] || (int) $ctx['message']['id_topic'] !== (int) $ctx['topic']['id_topic'])) || (!empty($data['board']) && $bid !== (int) $data['board'])))
	{
		$why[] = $txt['bsar_why_post_changed'];
		return false;
	}
	if ($bid)
		$ctx['board'] = BSAR_board($bid);

	if (!$dry && !BSAR_revalidate($rule, $data, $ctx, $why))
		return false;
	if (!BSAR_check_conditions($rule, $ctx, $why))
		return false;

	$allowed = true;
	if (function_exists('call_integration_hook'))
	{
		try
		{
			call_integration_hook('integrate_bsar_conditions', array(&$allowed, $rule, $data));
		}
		catch (Throwable $e)
		{
			$allowed = false;
		}
	}
	if (!$allowed)
	{
		$why[] = $txt['bsar_why_vetoed'];
		return false;
	}
	return true;
}

/** Native events are rechecked at execution time: things may have changed since queueing. */
function BSAR_revalidate($rule, $data, &$ctx, &$why)
{
	global $smcFunc, $txt;
	$trigger = $rule['trigger_type'];
	$m = $ctx['member'];
	$t = $ctx['topic'];
	$p = $ctx['message'];

	// Nobody wants a message about something in the recycle bin.
	if ($t && (int) $t['id_board'] === BSAR_recycle_board() && $trigger !== 'post_reported')
	{
		$why[] = $txt['bsar_why_recycled'];
		return false;
	}

	if (in_array($trigger, BSAR_message_triggers(), true))
	{
		if (!$p || !(int) $p['approved'] || !$t || !(int) $t['approved'] || (int) $t['id_redirect_topic']
			|| !$m || (int) $p['id_member'] !== (int) $m['id_member'] || (int) $p['id_board'] !== (int) (isset($data['board']) ? $data['board'] : 0))
		{
			$why[] = $txt['bsar_why_post_changed'];
			return false;
		}
		if ($trigger === 'topic_created' && (int) $t['id_first_msg'] !== (int) $p['id_msg'])
		{
			$why[] = $txt['bsar_why_post_changed'];
			return false;
		}
		return true;
	}

	if ($trigger === 'stalled_topic' || $trigger === 'topic_locked' || $trigger === 'topic_replies')
	{
		if (!$t || !$t['approved'] || $t['id_redirect_topic'] || !$m || (int) $t['id_member_started'] !== (int) $m['id_member'])
		{
			$why[] = $txt['bsar_why_topic_changed'];
			return false;
		}
		if ($trigger === 'topic_locked' && (!$t['locked'] || (int) $t['id_topic'] <= (int) $rule['topic_floor']))
		{
			$why[] = $txt['bsar_why_topic_changed'];
			return false;
		}
		if ($trigger === 'stalled_topic')
		{
			$hours = max(1, (int) $rule['delay_hours']);
			if ($t['locked'] || (BSAR_rule_params($rule)['no_replies'] && (int) $t['num_replies']) || (int) $t['id_last_msg'] !== (int) (isset($data['last_msg']) ? $data['last_msg'] : 0))
			{
				$why[] = $txt['bsar_why_topic_changed'];
				return false;
			}
			$r = $smcFunc['db_query']('', '
				SELECT poster_time
				FROM {db_prefix}messages
				WHERE id_msg = {int:id}',
				array('id' => (int) $t['id_last_msg'])
			);
			$lm = $smcFunc['db_fetch_assoc']($r);
			$smcFunc['db_free_result']($r);
			if (!$lm || (int) $lm['poster_time'] > time() - 3600 * $hours || (int) $lm['poster_time'] + 3600 * $hours < (int) $rule['activated_at'])
			{
				$why[] = $txt['bsar_why_topic_changed'];
				return false;
			}
		}
		return true;
	}

	if ($trigger === 'post_reported')
	{
		$r = $smcFunc['db_query']('', '
			SELECT closed
			FROM {db_prefix}log_reported
			WHERE id_report = {int:id}',
			array('id' => (int) (isset($data['report']) ? $data['report'] : 0))
		);
		$rep = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		if (!$rep || (int) $rep['closed'])
		{
			$why[] = $txt['bsar_why_report_closed'];
			return false;
		}
		return true;
	}

	if ($trigger === 'member_inactive' && (!$m || (int) $m['last_login'] !== (int) (isset($data['last_login']) ? $data['last_login'] : -1)))
	{
		$why[] = $txt['bsar_why_member_returned'];
		return false;
	}
	return true;
}

/** Plain-text version of the event's post for keyword and pattern conditions. */
function BSAR_message_text($ctx)
{
	global $smcFunc;
	$subject = $ctx['message'] ? $ctx['message']['subject'] : ($ctx['topic'] ? (string) $ctx['topic']['subject'] : '');
	$body = $ctx['message'] ? $ctx['message']['body'] : '';
	$body = preg_replace('~\[[^\]\[]{1,100}\]~', ' ', (string) $body);
	$text = un_htmlspecialchars($subject . "\n" . str_replace('<br>', "\n", $body));
	return $smcFunc['strtolower']($text);
}

/** The start of the post without BBCode or quotes, for {post_excerpt}. */
function BSAR_excerpt($ctx)
{
	global $smcFunc;
	if (!$ctx['message'])
		return '';
	$body = (string) $ctx['message']['body'];
	for ($i = 0; $i < 5 && stripos($body, '[quote') !== false; $i++)
		$body = preg_replace('~\[quote[^\]]*\](?:(?!\[quote).)*?\[/quote\]~is', ' ', $body);
	$body = preg_replace(array('~<br ?/?>~i', '~\[[^\]\[]{1,200}\]~', '~\s+~u'), array(' ', '', ' '), $body);
	$body = trim(un_htmlspecialchars((string) $body));
	return $smcFunc['strlen']($body) > 200 ? rtrim($smcFunc['substr']($body, 0, 199)) . '…' : $body;
}

function BSAR_keyword_hit($keywords, $text, $whole)
{
	global $smcFunc;
	foreach (explode(',', $keywords) as $k)
	{
		$k = trim($smcFunc['strtolower'](un_htmlspecialchars($k)));
		if ($k === '')
			continue;
		if ($whole ? preg_match('~(?<![\p{L}\p{N}_])' . preg_quote($k, '~') . '(?![\p{L}\p{N}_])~u', $text) === 1 : strpos($text, $k) !== false)
			return true;
	}
	return false;
}

function BSAR_regex_pattern($re)
{
	return '~' . str_replace('~', '\\~', $re) . '~iu';
}

/** Runs a pattern quietly: a bad pattern returns false instead of filling the SMF error log. */
function BSAR_regex_run($re, $text)
{
	$old = ini_get('pcre.backtrack_limit');
	@ini_set('pcre.backtrack_limit', '100000');
	set_error_handler(function () { return true; });
	try
	{
		$r = preg_match(BSAR_regex_pattern($re), $text);
	}
	finally
	{
		restore_error_handler();
		@ini_set('pcre.backtrack_limit', $old);
	}
	return $r;
}

/** Today's date in the forum time zone, with localised month names. */
function BSAR_date()
{
	global $modSettings, $txt;
	try
	{
		$d = new DateTime('now', new DateTimeZone(!empty($modSettings['default_timezone']) ? $modSettings['default_timezone'] : date_default_timezone_get()));
	}
	catch (Exception $e)
	{
		$d = new DateTime('now');
	}
	$n = (int) $d->format('n');
	return $d->format('j') . ' ' . (isset($txt['months'][$n]) ? $txt['months'][$n] : $d->format('F')) . ' ' . $d->format('Y');
}

/**
 * Exclusions (boards / groups) always apply. The remaining conditions are combined
 * with the rule's match mode: all of them, or any one of them.
 */
function BSAR_check_conditions($rule, &$ctx, &$why)
{
	global $txt, $smcFunc;
	$c = BSAR_rule_conditions($rule);
	$m = $ctx['member'];
	$board = $ctx['board'] ? (int) $ctx['board']['id_board'] : 0;
	$groups = BSAR_member_groups($m);

	if ($board && $c['exclude_boards'] && in_array($board, $c['exclude_boards'], true))
	{
		$why[] = $txt['bsar_why_excluded_board'];
		$ctx['tests']['exclude_boards'] = false;
		return false;
	}
	if ($c['groups_none'] && array_intersect($groups, $c['groups_none']))
	{
		$why[] = $txt['bsar_why_excluded_group'];
		$ctx['tests']['groups_none'] = false;
		return false;
	}

	$tests = array();
	if ($c['boards'])
		$tests['boards'] = $board && in_array($board, $c['boards'], true);
	if ($c['groups_any'])
		$tests['groups_any'] = (bool) array_intersect($groups, $c['groups_any']);
	if ($c['min_posts'])
		$tests['min_posts'] = $m && (int) $m['posts'] >= $c['min_posts'];
	if ($c['max_posts'])
		$tests['max_posts'] = $m && (int) $m['posts'] <= $c['max_posts'];
	if ($c['min_age'])
		$tests['min_age'] = $m && time() - (int) $m['date_registered'] >= $c['min_age'] * 86400;
	if ($c['max_age'])
		$tests['max_age'] = $m && time() - (int) $m['date_registered'] <= $c['max_age'] * 86400;
	if ($c['has_link'])
		$tests['has_link'] = $ctx['message'] && preg_match('~\[(?:url|iurl|ftp)\b|https?://|\bwww\.[a-z0-9-]+\.~i', $ctx['message']['body']) === 1;
	if ($c['keywords'] !== '' || $c['regex'] !== '')
	{
		$text = BSAR_message_text($ctx);
		if ($c['keywords'] !== '')
		{
			$tests['keywords'] = BSAR_keyword_hit($c['keywords'], $text, $c['whole_words']);
		}
		if ($c['regex'] !== '')
			$tests['regex'] = BSAR_regex_run($c['regex'], $text) === 1;
	}
	$ctx['tests'] = $tests;
	if (!$tests)
		return true;
	$passed = count(array_filter($tests));
	$ok = $c['match'] === 'any' ? $passed > 0 : $passed === count($tests);
	if (!$ok)
		foreach ($tests as $k => $v)
			if (!$v)
				$why[] = sprintf($txt['bsar_why_condition'], $txt['bsar_cond_' . $k]);
	return $ok;
}

/* ------------------------------------------------------------------------
 * Placeholders
 * --------------------------------------------------------------------- */

/** $fmt: 'bbc' (PMs, posts) or 'plain' (subjects, alerts, webhooks). */
function BSAR_placeholders($rule, $ctx, $fmt)
{
	global $scripturl, $mbname, $boardurl;
	$clean = function ($s) use ($fmt)
	{
		$s = BSAR_plain(un_htmlspecialchars((string) $s));
		return $fmt === 'bbc' ? str_replace(array('[', ']'), array('(', ')'), $s) : $s;
	};
	$link = function ($url, $label) use ($fmt)
	{
		return $fmt === 'bbc' ? '[url=' . $url . ']' . $label . '[/url]' : $url;
	};
	$map = array(
		'{forum_name}' => $clean($mbname),
		'{forum_url}' => $boardurl,
		'{date}' => BSAR_date(),
		'{rule_name}' => $clean(BSAR_plain(isset($rule['rule_name']) ? $rule['rule_name'] : '')),
		'{value}' => (string) (int) (isset($ctx['data']['value']) ? $ctx['data']['value'] : 0),
		'{member_name}' => '', '{member_link}' => '', '{member_url}' => '', '{member_id}' => '', '{member_posts}' => '',
		'{topic_subject}' => '', '{topic_link}' => '', '{topic_url}' => '',
		'{post_link}' => '', '{post_url}' => '', '{post_excerpt}' => '',
		'{board_name}' => '', '{board_link}' => '', '{board_url}' => '',
	);
	if ($ctx['member'])
	{
		$url = $scripturl . '?action=profile;u=' . (int) $ctx['member']['id_member'];
		$name = $clean($ctx['member']['real_name']);
		$map['{member_name}'] = $name;
		$map['{member_url}'] = $url;
		$map['{member_link}'] = $link($url, $name);
		$map['{member_posts}'] = (string) (int) $ctx['member']['posts'];
		$map['{member_id}'] = (string) (int) $ctx['member']['id_member'];
	}
	if ($ctx['topic'])
	{
		$url = $scripturl . '?topic=' . (int) $ctx['topic']['id_topic'] . '.0';
		$subject = $clean($ctx['topic']['subject']);
		$map['{topic_subject}'] = $subject;
		$map['{topic_url}'] = $url;
		$map['{topic_link}'] = $link($url, $subject);
	}
	if ($ctx['message'])
	{
		$url = $scripturl . '?msg=' . (int) $ctx['message']['id_msg'];
		$map['{post_url}'] = $url;
		$map['{post_excerpt}'] = $fmt === 'bbc' ? str_replace(array('[', ']'), array('(', ')'), BSAR_excerpt($ctx)) : BSAR_excerpt($ctx);
		$map['{post_link}'] = $link($url, $clean($ctx['message']['subject']));
	}
	if ($ctx['board'])
	{
		$url = $scripturl . '?board=' . (int) $ctx['board']['id_board'] . '.0';
		$name = $clean($ctx['board']['name']);
		$map['{board_name}'] = $name;
		$map['{board_url}'] = $url;
		$map['{board_link}'] = $link($url, $name);
	}
	return $map;
}

function BSAR_render($text, $rule, $ctx, $fmt)
{
	return strtr((string) $text, BSAR_placeholders($rule, $ctx, $fmt));
}

/** Best link for an alert or webhook: the post, else topic, else member profile. */
function BSAR_event_href($ctx)
{
	global $scripturl;
	if ($ctx['message'])
		return $scripturl . '?msg=' . (int) $ctx['message']['id_msg'];
	if ($ctx['topic'])
		return $scripturl . '?topic=' . (int) $ctx['topic']['id_topic'] . '.0';
	if ($ctx['member'])
		return $scripturl . '?action=profile;u=' . (int) $ctx['member']['id_member'];
	return $scripturl;
}

/* ------------------------------------------------------------------------
 * Execution
 * --------------------------------------------------------------------- */

/** Returns array(status, note). Throws BSAR_Failure when an action failed or may have. */
function BSAR_apply($rule, $data)
{
	$ctx = array();
	$why = array();
	if (!BSAR_evaluate($rule, $data, $ctx, $why))
		return array('skipped', $why ? implode(' ', $why) : 'Conditions no longer match');

	$steps = array();
	$did = false;
	$from = isset($data['from']) ? (int) $data['from'] : 0;
	BSAR_executing(true);
	try
	{
		foreach (BSAR_rule_actions($rule) as $n => $a)
		{
			if ($n < $from)
			{
				$steps[] = ($n + 1) . ' ' . $a['type'] . ' (earlier)';
				continue;
			}
			try
			{
				$ok = BSAR_do_action($rule, $a, $ctx);
			}
			catch (Throwable $e)
			{
				$fail = new BSAR_Failure('Action ' . ($n + 1) . ' (' . $a['type'] . ') failed: ' . ($e instanceof BSAR_Failure ? '' : 'outcome uncertain: ') . $e->getMessage() . ($steps ? '. Already done: ' . implode(', ', $steps) : ''));
				$fail->step = $n;
				throw $fail;
			}
			// True when done, or why there was nothing to do.
			$steps[] = ($n + 1) . ' ' . $a['type'] . ($ok === true ? '' : ' (' . (is_string($ok) ? $ok : 'nothing to do') . ')');
			$did = $did || $ok === true;
		}
	}
	finally
	{
		BSAR_executing(false);
	}
	return $did ? array('done', 'Done: ' . implode(', ', $steps)) : array('skipped', 'No action applied: ' . implode(', ', $steps));
}

function BSAR_do_action($rule, $a, $ctx)
{
	if (in_array($a['type'], BSAR_member_actions(), true) && !$ctx['member'])
		return 'no member';
	switch ($a['type'])
	{
		case 'send_pm':
			return BSAR_act_pm($rule, $a, $ctx);
		case 'send_alert':
			BSAR_insert_alert((int) $ctx['member']['id_member'], $rule, BSAR_render($a['body'], $rule, $ctx, 'plain'), BSAR_event_href($ctx));
			return true;
		case 'notify_staff':
			return BSAR_act_staff($rule, $a, $ctx);
		case 'add_group':
			return BSAR_act_add_group($a, $ctx);
		case 'remove_group':
			return BSAR_act_remove_group($a, $ctx);
		case 'post_reply':
			return BSAR_act_post($rule, $a, $ctx, true);
		case 'post_topic':
			return BSAR_act_post($rule, $a, $ctx, false);
		case 'webhook':
			return BSAR_act_webhook($rule, $a, $ctx);
	}
	return false;
}

function BSAR_sender($id)
{
	global $smcFunc;
	$m = BSAR_member($id);
	if (!$m || (int) $m['is_activated'] !== 1)
		throw new BSAR_Failure('Invalid sender account');
	$r = $smcFunc['db_query']('', '
		SELECT email_address
		FROM {db_prefix}members
		WHERE id_member = {int:id}',
		array('id' => (int) $m['id_member'])
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	$m['email_address'] = $row ? $row['email_address'] : '';
	return $m;
}

/** Would this member accept a PM from the sender? The same rules as SMF's own PM form. */
function BSAR_takes_pm($member, $sender)
{
	global $modSettings;
	if (!$member || (int) $member['is_activated'] !== 1)
		return false;
	$from = (int) $sender['id_member'];
	$pref = (int) $member['pm_receive_from'];
	if ($pref === 3)
		return in_array(1, BSAR_member_groups($sender), true);
	if (in_array($from, array_map('intval', explode(',', (string) $member['pm_ignore_list'])), true))
		return false;
	return $pref !== 2 || empty($modSettings['enable_buddylist']) || in_array($from, array_map('intval', explode(',', (string) $member['buddy_list'])), true);
}

function BSAR_send_pm($sender, $to, $subject, $body)
{
	global $sourcedir, $user_info;
	require_once($sourcedir . '/Subs-Post.php');
	$from = array('id' => (int) $sender['id_member'], 'name' => $sender['real_name'], 'username' => $sender['member_name']);
	// SMF asks whether the current visitor may message them. Here that is the sender, not whoever set off the task.
	$was = $user_info;
	$user_info['is_admin'] = in_array(1, BSAR_member_groups($sender), true);
	$user_info['permissions'] = array();
	try
	{
		$result = sendpm(array('to' => array_values($to), 'bcc' => array()), $subject, $body, false, $from);
	}
	finally
	{
		$user_info = $was;
	}
	if (!is_array($result) || empty($result['sent']))
		throw new BSAR_Failure('PM not sent' . (!empty($result['failed']) ? ': ' . strip_tags(implode(' ', (array) $result['failed'])) : ''));
}

function BSAR_act_pm($rule, $a, $ctx)
{
	global $smcFunc;
	$member = $ctx['member'];
	$sender = BSAR_sender(isset($a['sender']) ? $a['sender'] : 0);
	if ((int) $sender['id_member'] === (int) $member['id_member'])
		return 'sender and member are the same';
	// Their choice, not a fault, so it isn't something to review.
	if (!BSAR_takes_pm($member, $sender))
		return 'member does not accept PMs from this sender';
	$subject = $smcFunc['substr'](BSAR_render($a['subject'], $rule, $ctx, 'plain'), 0, 100);
	BSAR_send_pm($sender, array((int) $member['id_member']), $subject, BSAR_render($a['body'], $rule, $ctx, 'bbc'));
	return true;
}

function BSAR_insert_alert($to, $rule, $text, $href)
{
	global $smcFunc;
	$smcFunc['db_insert']('insert', '{db_prefix}user_alerts',
		array('alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string', 'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string'),
		array(time(), (int) $to, 0, '', 'bsar', (int) $rule['id_rule'], 'notice', 0, $smcFunc['json_encode'](array('text' => $smcFunc['substr']($text, 0, 255), 'href' => $href))),
		array('id_alert')
	);
	updateMemberData((int) $to, array('alerts' => '+'));
}

function BSAR_act_staff($rule, $a, $ctx)
{
	global $smcFunc;
	$group = (int) (isset($a['group']) ? $a['group'] : 0);
	if ($group < 1)
		return false;
	$check = $smcFunc['db_query']('', 'SELECT id_group FROM {db_prefix}membergroups WHERE id_group = {int:group} AND min_posts = {int:nonpost}', array('group' => $group, 'nonpost' => -1));
	$valid = $smcFunc['db_num_rows']($check);
	$smcFunc['db_free_result']($check);
	if (!$valid)
		return false;
	$r = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}members
		WHERE is_activated = {int:one}
			AND (id_group = {int:group} OR FIND_IN_SET({int:group}, additional_groups) != 0)
		ORDER BY id_member
		LIMIT 50',
		array('one' => 1, 'group' => $group)
	);
	$ids = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$ids[] = (int) $row['id_member'];
	$smcFunc['db_free_result']($r);
	if (!$ids)
		return false;
	if ((isset($a['method']) ? $a['method'] : 'alert') === 'pm')
	{
		$sender = BSAR_sender(isset($a['sender']) ? $a['sender'] : 0);
		$ids = array_values(array_diff($ids, array((int) $sender['id_member'])));
		// One of them not taking messages is no reason for the others to miss it.
		foreach ($ids as $k => $to)
			if (!BSAR_takes_pm(BSAR_member($to), $sender))
				unset($ids[$k]);
		if (!$ids)
			return 'nobody in the group accepts PMs from this sender';
		$subject = $smcFunc['substr'](BSAR_render($a['subject'], $rule, $ctx, 'plain'), 0, 100);
		BSAR_send_pm($sender, $ids, $subject, BSAR_render($a['body'], $rule, $ctx, 'bbc'));
		return true;
	}
	$text = BSAR_render($a['body'], $rule, $ctx, 'plain');
	$href = BSAR_event_href($ctx);
	foreach ($ids as $id)
		BSAR_insert_alert($id, $rule, $text, $href);
	return true;
}

/** Administration log. The change itself is already made, so a problem here isn't a failed action. */
function BSAR_log_group($action, $member, $group)
{
	global $smcFunc;
	try
	{
		$r = $smcFunc['db_query']('', 'SELECT group_name FROM {db_prefix}membergroups WHERE id_group = {int:id}', array('id' => (int) $group));
		$row = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		logAction($action, array('member' => (int) $member, 'group' => $row ? $row['group_name'] : '#' . (int) $group), 'admin');
	}
	catch (Throwable $e)
	{
		log_error('Automation Rules: could not write to the administration log: ' . $e->getMessage(), 'general');
	}
}

function BSAR_act_add_group($a, $ctx)
{
	global $smcFunc;
	$group = (int) (isset($a['group']) ? $a['group'] : 0);
	if (!$smcFunc['db_transaction']('begin'))
		throw new BSAR_Failure('Group change transaction failed');
	try
	{
		$r = $smcFunc['db_query']('', '
			SELECT id_member, id_group, additional_groups
			FROM {db_prefix}members
			WHERE id_member = {int:id}
			FOR UPDATE',
			array('id' => (int) $ctx['member']['id_member'])
		);
		$fresh = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		if (!$fresh || !BSAR_safe_group($group))
		{
			$smcFunc['db_transaction']('rollback');
			return false;
		}
		$ids = array_values(array_filter(array_map('intval', explode(',', (string) $fresh['additional_groups']))));
		if (in_array($group, $ids, true) || (int) $fresh['id_group'] === $group)
		{
			$smcFunc['db_transaction']('rollback');
			return false;
		}
		$ids[] = $group;
		updateMemberData((int) $fresh['id_member'], array('additional_groups' => implode(',', array_unique($ids))));
		if (!$smcFunc['db_transaction']('commit'))
			throw new BSAR_Failure('Group change commit failed');
		cache_put_data('user_settings-' . (int) $fresh['id_member'], null, 0);
		BSAR_log_group('added_to_group', $fresh['id_member'], $group);
		return true;
	}
	catch (Throwable $e)
	{
		$smcFunc['db_transaction']('rollback');
		throw $e;
	}
}

function BSAR_act_remove_group($a, $ctx)
{
	global $smcFunc;
	$group = (int) (isset($a['group']) ? $a['group'] : 0);
	if (!BSAR_removable_group($group))
		return false;
	if (!$smcFunc['db_transaction']('begin'))
		throw new BSAR_Failure('Group change transaction failed');
	try
	{
		$r = $smcFunc['db_query']('', '
			SELECT id_member, additional_groups
			FROM {db_prefix}members
			WHERE id_member = {int:id}
			FOR UPDATE',
			array('id' => (int) $ctx['member']['id_member'])
		);
		$fresh = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		$ids = $fresh ? array_values(array_filter(array_map('intval', explode(',', (string) $fresh['additional_groups'])))) : array();
		if (!$fresh || !in_array($group, $ids, true))
		{
			$smcFunc['db_transaction']('rollback');
			return false;
		}
		updateMemberData((int) $fresh['id_member'], array('additional_groups' => implode(',', array_diff($ids, array($group)))));
		if (!$smcFunc['db_transaction']('commit'))
			throw new BSAR_Failure('Group change commit failed');
		cache_put_data('user_settings-' . (int) $fresh['id_member'], null, 0);
		BSAR_log_group('removed_from_group', $fresh['id_member'], $group);
		return true;
	}
	catch (Throwable $e)
	{
		$smcFunc['db_transaction']('rollback');
		throw $e;
	}
}

function BSAR_sender_can_see($sender, $board)
{
	$groups = BSAR_member_groups($sender);
	if (in_array(1, $groups, true))
		return true;
	$allowed = $board['member_groups'] !== '' ? array_map('intval', explode(',', (string) $board['member_groups'])) : array();
	$denied = isset($board['deny_member_groups']) && $board['deny_member_groups'] !== '' ? array_map('intval', explode(',', $board['deny_member_groups'])) : array();
	return array_intersect($groups, $allowed) && !array_intersect($groups, $denied);
}

/** Replies to the event topic, or starts a topic in the action's board. Never edits or deletes. */
function BSAR_act_post($rule, $a, $ctx, $reply)
{
	global $sourcedir, $smcFunc, $txt;
	require_once($sourcedir . '/Subs-Post.php');
	$sender = BSAR_sender(isset($a['sender']) ? $a['sender'] : 0);
	if ($reply)
	{
		$topic = $ctx['topic'];
		if (!$topic || !(int) $topic['approved'] || (int) $topic['locked'] || (int) $topic['id_redirect_topic'])
			return false;
		$board = BSAR_board((int) $topic['id_board']);
		$subject = (isset($txt['response_prefix']) ? $txt['response_prefix'] : 'Re: ') . un_htmlspecialchars((string) $topic['subject']);
	}
	else
	{
		$board = BSAR_board((int) (isset($a['board']) ? $a['board'] : 0));
		$subject = BSAR_render($a['subject'], $rule, $ctx, 'plain');
	}
	if (!$board)
		return false;
	if (!BSAR_sender_can_see($sender, $board))
		throw new BSAR_Failure('Sender cannot see the board');

	$subject = $smcFunc['htmlspecialchars']($smcFunc['substr'](trim($subject), 0, 80), ENT_QUOTES);
	$body = $smcFunc['htmlspecialchars'](BSAR_render($a['body'], $rule, $ctx, 'bbc'), ENT_QUOTES);
	preparsecode($body);
	if (trim($subject) === '' || trim($body) === '')
		return false;

	$msgOptions = array('id' => 0, 'subject' => $subject, 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => true);
	$topicOptions = array('id' => $reply ? (int) $ctx['topic']['id_topic'] : 0, 'board' => (int) $board['id_board'], 'mark_as_read' => false, 'is_approved' => true, 'lock_mode' => null, 'sticky_mode' => null, 'poll' => null);
	$posterOptions = array('id' => (int) $sender['id_member'], 'name' => $sender['real_name'], 'email' => $sender['email_address'], 'ip' => '127.0.0.1', 'update_post_count' => false);
	if (!createPost($msgOptions, $topicOptions, $posterOptions) || empty($msgOptions['id']))
		throw new BSAR_Failure('Post not confirmed');
	return true;
}

/** Validates a webhook URL and returns a public IPv4 address to pin the request to. */
function BSAR_public_ipv4($ip)
{
	if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE))
		return false;
	if (defined('FILTER_FLAG_GLOBAL_RANGE') && !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE))
		return false;
	$a = array_map('intval', explode('.', $ip));
	return !($a[0] === 0 || $a[0] >= 224 || ($a[0] === 100 && $a[1] >= 64 && $a[1] <= 127)
		|| ($a[0] === 192 && $a[1] === 0 && ($a[2] === 0 || $a[2] === 2))
		|| ($a[0] === 198 && ($a[1] === 18 || $a[1] === 19 || ($a[1] === 51 && $a[2] === 100)))
		|| ($a[0] === 203 && $a[1] === 0 && $a[2] === 113));
}

function BSAR_webhook_target($url)
{
	$p = parse_url($url);
	if (!$p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['pass']) || (isset($p['port']) && (int) $p['port'] !== 443))
		return false;
	$host = strtolower($p['host']);
	if (!preg_match('/^[a-z0-9](?:[a-z0-9.-]*[a-z0-9])?$/D', $host) || strpos($url, '\\') !== false || preg_match('/[\x00-\x20\x7f]/', $url))
		return false;
	$ips = filter_var($host, FILTER_VALIDATE_IP) ? array($host) : @gethostbynamel($host);
	if (!$ips)
		return false;
	foreach ($ips as $ip)
		if (!BSAR_public_ipv4($ip))
			return false;
	return array('host' => $host, 'ip' => $ips[0]);
}

function BSAR_act_webhook($rule, $a, $ctx)
{
	global $smcFunc, $mbname, $boardurl, $scripturl;
	if (!function_exists('curl_init'))
		throw new BSAR_Failure('cURL is not available');
	$url = (string) (isset($a['url']) ? $a['url'] : '');
	$target = BSAR_webhook_target($url);
	if (!$target)
		throw new BSAR_Failure('Webhook URL refused (HTTPS public hosts only)');

	$text = BSAR_render(isset($a['body']) && $a['body'] !== '' ? $a['body'] : '{rule_name}: {member_name} {topic_url}', $rule, $ctx, 'plain');
	$format = isset($a['format']) ? $a['format'] : 'json';
	if ($format === 'discord')
		$data = array('content' => $smcFunc['substr']($text, 0, 1900), 'allowed_mentions' => array('parse' => array()));
	elseif ($format === 'slack')
		$data = array('text' => $smcFunc['substr']($text, 0, 3000));
	else
	{
		$data = array(
			'event' => $rule['trigger_type'],
			'rule' => array('id' => (int) $rule['id_rule'], 'name' => BSAR_plain($rule['rule_name'])),
			'time' => time(),
			'forum' => array('name' => un_htmlspecialchars($mbname), 'url' => $boardurl),
			'text' => $text,
			'member' => $ctx['member'] ? array('id' => (int) $ctx['member']['id_member'], 'name' => un_htmlspecialchars($ctx['member']['real_name']), 'url' => $scripturl . '?action=profile;u=' . (int) $ctx['member']['id_member']) : null,
			'topic' => $ctx['topic'] ? array('id' => (int) $ctx['topic']['id_topic'], 'subject' => un_htmlspecialchars($ctx['topic']['subject']), 'url' => $scripturl . '?topic=' . (int) $ctx['topic']['id_topic'] . '.0') : null,
			'board' => $ctx['board'] ? array('id' => (int) $ctx['board']['id_board'], 'name' => un_htmlspecialchars($ctx['board']['name'])) : null,
			'post' => $ctx['message'] ? array('id' => (int) $ctx['message']['id_msg'], 'url' => $scripturl . '?msg=' . (int) $ctx['message']['id_msg']) : null,
			'value' => (int) (isset($ctx['data']['value']) ? $ctx['data']['value'] : 0),
		);
	}
	$body = $smcFunc['json_encode']($data);
	$headers = array('Content-Type: application/json', 'User-Agent: BoredSkull-Automation-Rules/' . BSAR_VERSION, 'X-BSAR-Event: ' . $rule['trigger_type']);
	if (!empty($a['secret']))
		$headers[] = 'X-BSAR-Signature: sha256=' . hash_hmac('sha256', $body, (string) $a['secret']);

	$ch = curl_init($url);
	curl_setopt_array($ch, array(
		CURLOPT_POST => true,
		CURLOPT_POSTFIELDS => $body,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_RETURNTRANSFER => false,
		CURLOPT_WRITEFUNCTION => function ($ch, $data) { return strlen($data); },
		CURLOPT_PROXY => '',
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_CONNECTTIMEOUT => 3,
		CURLOPT_TIMEOUT => 5,
		CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
		CURLOPT_RESOLVE => array($target['host'] . ':443:' . $target['ip']),
	));
	if (defined('CURLOPT_PROTOCOLS_STR'))
		curl_setopt($ch, CURLOPT_PROTOCOLS_STR, 'HTTPS');
	elseif (defined('CURLOPT_PROTOCOLS'))
		curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTPS);
	$ok = curl_exec($ch);
	$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
	$why = $ok === false ? curl_error($ch) : '';
	// Not needed since PHP 8.0, and deprecated in 8.5.
	if (PHP_VERSION_ID < 80000)
		curl_close($ch);
	if ($ok === false || $code < 200 || $code >= 300)
		throw new BSAR_Failure($why !== '' ? 'webhook: ' . $why : 'webhook returned HTTP ' . $code);
	return true;
}

/* ------------------------------------------------------------------------
 * Group safety
 * --------------------------------------------------------------------- */

/**
 * Which of these groups may a rule hand out? Fails closed: a group with any allowed
 * permission, board access or board moderation can't be, nor can protected, post count
 * or built-in ones.
 */
function BSAR_safe_groups($groups)
{
	global $smcFunc;
	$groups = array_values(array_diff(array_filter(array_map('intval', (array) $groups), function ($g) { return $g > 0; }), array(1, 2, 3)));
	if (!$groups)
		return array();
	$safe = array();
	$r = $smcFunc['db_query']('', '
		SELECT id_group
		FROM {db_prefix}membergroups
		WHERE id_group IN ({array_int:ids}) AND min_posts = {int:none} AND group_type != {int:protected}',
		array('ids' => $groups, 'none' => -1, 'protected' => 1)
	);
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$safe[(int) $row['id_group']] = (int) $row['id_group'];
	$smcFunc['db_free_result']($r);
	foreach (array(
		'permissions WHERE add_deny = {int:one} AND',
		'board_permissions WHERE add_deny = {int:one} AND',
		'moderator_groups WHERE',
		'board_permissions_view WHERE deny = {int:zero} AND',
	) as $where)
	{
		if (!$safe)
			return array();
		$r = $smcFunc['db_query']('', 'SELECT DISTINCT id_group FROM {db_prefix}' . $where . ' id_group IN ({array_int:ids})', array('one' => 1, 'zero' => 0, 'ids' => array_values($safe)));
		while ($row = $smcFunc['db_fetch_assoc']($r))
			unset($safe[(int) $row['id_group']]);
		$smcFunc['db_free_result']($r);
	}
	if (!$safe)
		return array();
	$r = $smcFunc['db_query']('', 'SELECT member_groups FROM {db_prefix}boards', array());
	while ($row = $smcFunc['db_fetch_assoc']($r))
		foreach (explode(',', (string) $row['member_groups']) as $g)
			unset($safe[(int) $g]);
	$smcFunc['db_free_result']($r);
	return array_values($safe);
}

function BSAR_safe_group($group)
{
	return (bool) BSAR_safe_groups(array((int) $group));
}

/** Removal never grants anything, but administrators, global and board moderators are off limits. */
function BSAR_removable_group($group)
{
	global $smcFunc;
	$group = (int) $group;
	if ($group <= 3)
		return false;
	$r = $smcFunc['db_query']('', '
		SELECT min_posts, group_type
		FROM {db_prefix}membergroups
		WHERE id_group = {int:id}
		LIMIT 1',
		array('id' => $group)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row && (int) $row['min_posts'] === -1 && (int) $row['group_type'] !== 1;
}

/* ------------------------------------------------------------------------
 * Daily tidy-up
 * --------------------------------------------------------------------- */

function BSAR_tidy()
{
	global $smcFunc;
	BSAR_recover_expired_claims();
	$month = time() - 30 * 86400;
	// Most events can't come round again, so nothing needs to remember them. Skipped ones go after a week.
	foreach (array('post', 'topic', 'reply', 'edit', 'report', 'warning', 'schedule', 'stalled', 'inactive', 'registration') as $kind)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bsar_queue
			WHERE event_key LIKE {string:kind}
				AND ((status = {string:skipped} AND created_at < {int:week}) OR (status IN ({array_string:over}) AND created_at < {int:month}))',
			array('kind' => $kind . ':%', 'skipped' => 'skipped', 'week' => time() - 8 * 86400, 'over' => array('done', 'reviewed', 'archived'), 'month' => $month)
		);
	// Keep a bare marker for the once-only ones, such as a member's first post.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_queue
		SET payload = {string:empty}, status = {string:archived}
		WHERE status IN ({array_string:statuses})
			AND created_at < {int:month}',
		array('empty' => '', 'archived' => 'archived', 'statuses' => array('done', 'skipped', 'reviewed'), 'month' => $month)
	);
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsar_log
		WHERE logged_at < {int:old}
			OR (status = {string:skipped} AND logged_at < {int:week})',
		array('old' => time() - 90 * 86400, 'skipped' => 'skipped', 'week' => time() - 8 * 86400)
	);
}
