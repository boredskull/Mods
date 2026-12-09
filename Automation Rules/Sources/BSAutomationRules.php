<?php
/**
 * BoredSkull Automation Rules 1.1.0
 * ISC licence. SMF 2.1.x, PHP 7.0+.
 *
 * Hook-first automation engine. Events are queued and actions always run from the
 * queue, never inline with the request that raised the event.
 */
if (!defined('SMF')) die('No direct access');

if (!class_exists('BSAR_Failure'))
{
	/** A failure whose message is safe to show administrators in the queue/log. */
	class BSAR_Failure extends RuntimeException {}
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
		'post_created' => 'posts',
		'topic_created' => 'posts',
		'post_edited' => 'posts',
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
	return array('post_created', 'topic_created', 'first_post', 'post_milestone', 'post_edited');
}

/** Triggers whose events normally carry a topic. Ecosystem/custom events may too. */
function BSAR_topic_triggers()
{
	return array_merge(BSAR_message_triggers(), array('stalled_topic', 'topic_locked', 'post_reported'));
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
			log_error('BoredSkull Automation trigger registration: ', 'general');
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
		'keywords' => isset($c['keywords']) ? (string) $c['keywords'] : '',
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
			array('id_queue')
		);
		return true;
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull Automation enqueue error: ', 'general');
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

/** Automation actions never raise further automation events (loop guard). */
function BSAR_executing($set = null)
{
	static $state = false;
	if ($set !== null)
		$state = (bool) $set;
	return $state;
}

/** Extension API for installed ecosystem mods. Actions remain the same audited safe set. */
function BSAR_emit($trigger, $event_key, $payload)
{
	static $emitted = 0, $active = array();
	if (BSAR_executing() || $emitted >= 60 || !is_string($trigger) || !is_string($event_key) || !is_array($payload))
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
	try
	{
		foreach (BSAR_enabled_rules(array($trigger)) as $rule)
		{
			if ($emitted >= 60)
				break;
			if (!empty($clean['board']) && !BSAR_board_prefilter($rule, $clean['board']))
				continue;
			BSAR_enqueue($rule, $event_key, $clean);
			++$emitted;
		}
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull Automation emit error: ', 'general');
	}
	unset($active[$key]);
}

/** integrate_after_create_post */
function BSAR_after_post($msg, $topic, $poster, $columns = null, $params = null)
{
	global $smcFunc;
	if (BSAR_executing() || empty($msg['id']) || empty($poster['id']) || empty($msg['approved']))
		return;
	try
	{
		$rules = BSAR_enabled_rules(array('post_created', 'topic_created', 'first_post', 'post_milestone'));
		if (!$rules)
			return;
		$msg_id = (int) $msg['id'];
		$member = (int) $poster['id'];
		$r = $smcFunc['db_query']('', '
			SELECT m.id_topic, m.id_board, t.id_first_msg, COALESCE(mem.posts, 0) AS posts
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			WHERE m.id_msg = {int:id}
			LIMIT 1',
			array('id' => $msg_id)
		);
		$row = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		if (!$row)
			return;
		$board = (int) $row['id_board'];
		$topic_id = (int) $row['id_topic'];
		$payload = array('member' => $member, 'board' => $board, 'topic' => $topic_id, 'message' => $msg_id);
		$first = null;
		foreach ($rules as $rule)
		{
			if (!BSAR_board_prefilter($rule, $board))
				continue;
			switch ($rule['trigger_type'])
			{
				case 'post_created':
					BSAR_enqueue($rule, 'post:' . $msg_id, $payload);
					break;
				case 'topic_created':
					if ((int) $row['id_first_msg'] === $msg_id)
						BSAR_enqueue($rule, 'topic:' . $topic_id, $payload);
					break;
				case 'first_post':
					if ($first === null)
					{
						$q = $smcFunc['db_query']('', '
							SELECT id_msg
							FROM {db_prefix}messages
							WHERE id_member = {int:member}
								AND id_msg != {int:id}
							LIMIT 1',
							array('member' => $member, 'id' => $msg_id)
						);
						$first = $smcFunc['db_num_rows']($q) == 0;
						$smcFunc['db_free_result']($q);
					}
					if ($first)
						BSAR_enqueue($rule, 'firstpost:' . $member, $payload);
					break;
				case 'post_milestone':
					$n = BSAR_rule_params($rule)['milestone_posts'];
					if ($n > 0 && (int) $row['posts'] === $n)
						BSAR_enqueue($rule, 'milestone:' . $member . ':' . $n, $payload + array('value' => $n));
					break;
			}
		}
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull Automation post event: ', 'general');
	}
}

/** integrate_modify_post */
function BSAR_modify_post(&$columns = null, &$params = null, &$msgOptions = null, &$topicOptions = null, &$posterOptions = null)
{
	global $smcFunc, $user_info;
	if (BSAR_executing() || !is_array($msgOptions) || empty($msgOptions['id']) || (!isset($msgOptions['body']) && !isset($msgOptions['subject'])))
		return;
	try
	{
		$rules = BSAR_enabled_rules(array('post_edited'));
		if (!$rules)
			return;
		$id = (int) $msgOptions['id'];
		$r = $smcFunc['db_query']('', '
			SELECT id_member, id_board, id_topic, approved
			FROM {db_prefix}messages
			WHERE id_msg = {int:id}
			LIMIT 1',
			array('id' => $id)
		);
		$row = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		if (!$row || !(int) $row['approved'] || !(int) $row['id_member'])
			return;
		$payload = array('member' => (int) $row['id_member'], 'board' => (int) $row['id_board'], 'topic' => (int) $row['id_topic'], 'message' => $id, 'editor' => (int) $user_info['id']);
		foreach ($rules as $rule)
			if (BSAR_board_prefilter($rule, (int) $row['id_board']))
				BSAR_enqueue($rule, 'edit:' . $id . ':' . bin2hex(random_bytes(8)), $payload);
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull Automation edit event: ', 'general');
	}
}

/** integrate_register_after */
function BSAR_after_register($options, $member_id)
{
	if (!$member_id || BSAR_executing())
		return;
	try
	{
		foreach (BSAR_enabled_rules(array('registration')) as $rule)
			BSAR_enqueue($rule, 'registration:' . (int) $member_id, array('member' => (int) $member_id));
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull Automation registration event: ', 'general');
	}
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
	foreach (BSAR_enabled_rules(array('stalled_topic', 'topic_locked', 'post_reported', 'warning_issued', 'member_inactive', 'member_anniversary', 'scheduled')) as $rule)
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
				case 'scheduled':
					BSAR_scan_schedule($rule, $now);
					break;
			}
		}
		catch (Throwable $e)
		{
			log_error('Automation Rules: scan failed for rule #' . (int) $rule['id_rule'], 'general');
		}
	}
}

/** Stalled and locked topics: recent events only; no historical locked topics on activation. */
function BSAR_scan_topics($rule, $now)
{
	global $smcFunc;
	$trigger = $rule['trigger_type'];
	$id = (int) $rule['id_rule'];
	$cursor = BSAR_scan_get($id);
	$floor = $trigger === 'topic_locked' ? (int) $rule['topic_floor'] : 0;
	$after = max($floor, $cursor['cursor']);
	$cutoff = $now - ($trigger === 'stalled_topic' ? 3600 * max(1, (int) $rule['delay_hours']) : 0);
	$earliest = max($cutoff - 7 * 86400, (int) $rule['activated_at'] - ($now - $cutoff));
	$sql = '
		SELECT t.id_topic, t.id_board, t.id_member_started, t.id_last_msg
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_last_msg)
		WHERE t.id_topic > {int:after}
			AND t.approved = {int:yes}
			AND m.approved = {int:yes}
			AND t.id_redirect_topic = {int:no}
			AND m.poster_time >= {int:earliest}
			AND m.poster_time <= {int:cutoff}';
	$sql .= $trigger === 'stalled_topic' ? ' AND t.locked = {int:no}' : ' AND t.locked > {int:no}';
	$sql .= ' ORDER BY t.id_topic LIMIT 200';
	$req = $smcFunc['db_query']('', $sql, array('after' => $after, 'yes' => 1, 'no' => 0, 'earliest' => $earliest, 'cutoff' => $cutoff));
	$rows = array();
	while ($x = $smcFunc['db_fetch_assoc']($req))
		$rows[] = $x;
	$smcFunc['db_free_result']($req);
	$last = $after;
	foreach ($rows as $x)
	{
		$last = (int) $x['id_topic'];
		if (!(int) $x['id_member_started'] || !BSAR_board_prefilter($rule, (int) $x['id_board']))
			continue;
		$key = $trigger === 'stalled_topic' ? 'stalled:' . $last . ':' . $x['id_last_msg'] : 'locked:' . $last;
		BSAR_enqueue($rule, $key, array('topic' => $last, 'board' => (int) $x['id_board'], 'member' => (int) $x['id_member_started'], 'last_msg' => (int) $x['id_last_msg']));
	}
	BSAR_scan_set($id, count($rows) === 200 ? $last : $floor);
}

/** New reports since activation. Monotonic cursor. */
function BSAR_scan_reports($rule)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$cursor = BSAR_scan_get($id);
	$req = $smcFunc['db_query']('', '
		SELECT id_report, id_msg, id_topic, id_board, id_member
		FROM {db_prefix}log_reported
		WHERE id_report > {int:after}
			AND time_started >= {int:since}
		ORDER BY id_report
		LIMIT 200',
		array('after' => $cursor['cursor'], 'since' => (int) $rule['activated_at'])
	);
	$last = $cursor['cursor'];
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		$last = (int) $x['id_report'];
		if ((int) $x['id_board'] && !BSAR_board_prefilter($rule, (int) $x['id_board']))
			continue;
		BSAR_enqueue($rule, 'report:' . $last, array('member' => (int) $x['id_member'], 'topic' => (int) $x['id_topic'], 'board' => (int) $x['id_board'], 'message' => (int) $x['id_msg'], 'report' => $last));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $last);
}

/** New warnings since activation. Monotonic cursor. */
function BSAR_scan_warnings($rule)
{
	global $smcFunc;
	$id = (int) $rule['id_rule'];
	$cursor = BSAR_scan_get($id);
	$req = $smcFunc['db_query']('', '
		SELECT id_comment, id_recipient, counter
		FROM {db_prefix}log_comments
		WHERE id_comment > {int:after}
			AND comment_type = {string:warning}
			AND log_time >= {int:since}
		ORDER BY id_comment
		LIMIT 200',
		array('after' => $cursor['cursor'], 'warning' => 'warning', 'since' => (int) $rule['activated_at'])
	);
	$last = $cursor['cursor'];
	while ($x = $smcFunc['db_fetch_assoc']($req))
	{
		$last = (int) $x['id_comment'];
		if ((int) $x['id_recipient'])
			BSAR_enqueue($rule, 'warning:' . $last, array('member' => (int) $x['id_recipient'], 'warning' => $last, 'value' => (int) $x['counter']));
	}
	$smcFunc['db_free_result']($req);
	BSAR_scan_set($id, $last);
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

/** Schedule triggers fire once per due slot; missed slots are not replayed. */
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
		if ($now - $next <= 600)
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

function BSAR_within_limit($rule)
{
	global $smcFunc;
	$req = $smcFunc['db_query']('', '
		SELECT COUNT(*) AS total
		FROM {db_prefix}bsar_queue
		WHERE id_rule = {int:rule}
			AND started_at >= {int:start}
			AND status != {string:pending}',
		array('rule' => (int) $rule, 'pending' => 'pending', 'start' => strtotime('today'))
	);
	$row = $smcFunc['db_fetch_assoc']($req);
	$smcFunc['db_free_result']($req);
	return (int) $row['total'] < 100;
}

/** Serialise claims for each rule, not side effects. Running claims are never retried automatically. */
function BSAR_claim(&$j)
{
	global $smcFunc;
	if (!$smcFunc['db_transaction']('begin'))
		return false;
	try
	{
		$r = $smcFunc['db_query']('', '
			SELECT *
			FROM {db_prefix}bsar_rules
			WHERE id_rule = {int:id}
			FOR UPDATE',
			array('id' => (int) $j['id_rule'])
		);
		$rule = $smcFunc['db_fetch_assoc']($r);
		$smcFunc['db_free_result']($r);
		if (!$rule || !$rule['enabled'])
		{
			$smcFunc['db_transaction']('rollback');
			return false;
		}
		$j = array_merge($j, $rule);
		if (!BSAR_within_limit((int) $j['id_rule']))
		{
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}bsar_queue
				SET available_at = {int:next}
				WHERE id_rule = {int:rule}
					AND status = {string:pending}
					AND available_at < {int:next}',
				array('next' => strtotime('tomorrow'), 'rule' => (int) $j['id_rule'], 'pending' => 'pending')
			);
			$smcFunc['db_transaction']('commit');
			return false;
		}
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsar_queue
			SET status = {string:running}, started_at = {int:now}
			WHERE id_queue = {int:id}
				AND status = {string:pending}
				AND available_at <= {int:now}',
			array('running' => 'running', 'now' => time(), 'id' => (int) $j['id_queue'], 'pending' => 'pending')
		);
		$claimed = (bool) $smcFunc['db_affected_rows']();
		return $smcFunc['db_transaction']('commit') && $claimed;
	}
	catch (Throwable $e)
	{
		$smcFunc['db_transaction']('rollback');
		throw $e;
	}
}

function BSAR_log($rule, $event, $status, $note = '')
{
	global $smcFunc;
	try
	{
		$smcFunc['db_insert']('', '{db_prefix}bsar_log',
			array('id_rule' => 'int', 'event_key' => 'string-120', 'status' => 'string-20', 'note' => 'string-255', 'logged_at' => 'int'),
			array((int) $rule, (string) $event, (string) $status, substr((string) $note, 0, 255), time()),
			array('id_log')
		);
		return true;
	}
	catch (Throwable $e)
	{
		log_error('BoredSkull Automation log failure: ', 'general');
		return false;
	}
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

	foreach ($jobs as $j)
	{
		if (microtime(true) > $deadline)
			break;
		try
		{
			if (!BSAR_claim($j))
				continue;
		}
		catch (Throwable $e)
		{
			log_error('Automation Rules: queue claim failed', 'general');
			continue;
		}
		$status = 'needs_review';
		$note = 'Action outcome not verified';
		try
		{
			$payload = $smcFunc['json_decode']($j['payload'], true);
			if (!is_array($payload))
				throw new BSAR_Failure('Invalid event payload');
			if ($j['trigger_type'] === 'registration' && !empty($payload['member']))
			{
				$member = BSAR_member($payload['member']);
				if ($member && in_array((int) $member['is_activated'], array(0, 3, 4, 5), true) && time() - (int) $j['created_at'] < 7 * 86400)
				{
					$smcFunc['db_query']('', '
						UPDATE {db_prefix}bsar_queue
						SET status = {string:pending}, started_at = {int:zero}, available_at = {int:next}
						WHERE id_queue = {int:id}
							AND status = {string:running}',
						array('pending' => 'pending', 'zero' => 0, 'next' => time() + 3600, 'id' => (int) $j['id_queue'], 'running' => 'running')
					);
					continue;
				}
			}
			list($status, $note) = BSAR_apply($j, $payload);
		}
		catch (BSAR_Failure $e)
		{
			$status = 'needs_review';
			$note = $e->getMessage();
			log_error('Automation Rules: action failed; inspect queue #' . (int) $j['id_queue'], 'general');
		}
		catch (Throwable $e)
		{
			$status = 'needs_review';
			$note = 'Action failed or outcome uncertain';
			log_error('Automation Rules: action failed; inspect queue #' . (int) $j['id_queue'], 'general');
		}
		BSAR_log($j['id_rule'], $j['event_key'], $status, $note);
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}bsar_queue
			SET status = {string:status}
			WHERE id_queue = {int:id}
				AND status = {string:running}',
			array('status' => $status, 'id' => (int) $j['id_queue'], 'running' => 'running')
		);
	}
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
		SELECT t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.id_last_msg, t.locked, t.approved, t.id_redirect_topic, m.subject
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
	if ((int) $id < 1)
		return null;
	$r = $smcFunc['db_query']('', '
		SELECT id_board, name, member_groups, deny_member_groups
		FROM {db_prefix}boards
		WHERE id_board = {int:id}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? $row : null;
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

	if ($trigger === 'stalled_topic' || $trigger === 'topic_locked')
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
			if ($t['locked'] || (int) $t['id_last_msg'] !== (int) (isset($data['last_msg']) ? $data['last_msg'] : 0))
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

function BSAR_regex_match($re, $text)
{
	return BSAR_regex_run($re, $text) === 1;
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
	if ($c['keywords'] !== '' || $c['regex'] !== '')
	{
		$text = BSAR_message_text($ctx);
		if ($c['keywords'] !== '')
		{
			$hit = false;
			foreach (explode(',', $c['keywords']) as $k)
			{
				$k = trim($smcFunc['strtolower']($k));
				if ($k !== '' && strpos($text, $k) !== false)
				{
					$hit = true;
					break;
				}
			}
			$tests['keywords'] = $hit;
		}
		if ($c['regex'] !== '')
			$tests['regex'] = BSAR_regex_match($c['regex'], $text);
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
		$s = un_htmlspecialchars((string) $s);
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
		'{rule_name}' => $clean(isset($rule['rule_name']) ? $rule['rule_name'] : ''),
		'{value}' => (string) (int) (isset($ctx['data']['value']) ? $ctx['data']['value'] : 0),
		'{member_name}' => '', '{member_link}' => '', '{member_url}' => '', '{member_id}' => '',
		'{topic_subject}' => '', '{topic_link}' => '', '{topic_url}' => '',
		'{post_link}' => '', '{post_url}' => '',
		'{board_name}' => '', '{board_link}' => '', '{board_url}' => '',
	);
	if ($ctx['member'])
	{
		$url = $scripturl . '?action=profile;u=' . (int) $ctx['member']['id_member'];
		$name = $clean($ctx['member']['real_name']);
		$map['{member_name}'] = $name;
		$map['{member_url}'] = $url;
		$map['{member_link}'] = $link($url, $name);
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

/** Returns array(status, note). Throws BSAR_Failure on an uncertain/failed action. */
function BSAR_apply($rule, $data)
{
	$ctx = array();
	$why = array();
	if (!BSAR_evaluate($rule, $data, $ctx, $why))
		return array('skipped', $why ? implode('; ', $why) : 'Conditions no longer match');

	$steps = array();
	$did = false;
	BSAR_executing(true);
	try
	{
		foreach (BSAR_rule_actions($rule) as $n => $a)
		{
			try
			{
				$ok = BSAR_do_action($rule, $a, $ctx);
			}
			catch (Throwable $e)
			{
				$msg = $e instanceof BSAR_Failure ? $e->getMessage() : 'outcome uncertain';
				throw new BSAR_Failure('Action ' . ($n + 1) . ' (' . $a['type'] . ') failed: ' . $msg . ($steps ? '. Already done: ' . implode(', ', $steps) : ''));
			}
			$steps[] = ($n + 1) . ' ' . $a['type'] . ($ok ? '' : ' (n/a)');
			$did = $did || $ok;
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
		return false;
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

function BSAR_send_pm($sender, $to, $subject, $body)
{
	global $sourcedir;
	require_once($sourcedir . '/Subs-Post.php');
	$from = array('id' => (int) $sender['id_member'], 'name' => $sender['real_name'], 'username' => $sender['member_name']);
	foreach ($to as $id)
	{
		$m = BSAR_member($id);
		if (!$m || (int) $m['is_activated'] !== 1 || in_array((int) $sender['id_member'], array_map('intval', explode(',', $m['pm_ignore_list'])), true) || (int) $m['pm_receive_from'] === 3 || ((int) $m['pm_receive_from'] === 2 && !in_array((int) $sender['id_member'], array_map('intval', explode(',', $m['buddy_list'])), true)))
			throw new BSAR_Failure('Recipient PM preference');
	}
	$result = sendpm(array('to' => array_values($to), 'bcc' => array()), $subject, $body, false, $from);
	if (!is_array($result) || !empty($result['failed']) || empty($result['sent']))
		throw new BSAR_Failure('PM delivery not confirmed');
}

function BSAR_act_pm($rule, $a, $ctx)
{
	global $smcFunc;
	$member = $ctx['member'];
	$sender = BSAR_sender(isset($a['sender']) ? $a['sender'] : 0);
	if ((int) $sender['id_member'] === (int) $member['id_member'])
		return false;
	// Respect recipient PM settings even when the sender is an administrator.
	$ignore = array_map('intval', explode(',', (string) $member['pm_ignore_list']));
	$buddies = array_map('intval', explode(',', (string) $member['buddy_list']));
	$pref = (int) $member['pm_receive_from'];
	if (in_array((int) $sender['id_member'], $ignore, true) || ($pref === 2 && !in_array((int) $sender['id_member'], $buddies, true)) || $pref === 3)
		throw new BSAR_Failure('Recipient PM preference');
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
		if (!$ids)
			return false;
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
		logAction('membergroup', array('member' => (int) $fresh['id_member'], 'group' => $group), 'admin');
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
		logAction('removed_from_group', array('member' => (int) $fresh['id_member'], 'group' => $group), 'admin');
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
	global $sourcedir, $smcFunc;
	require_once($sourcedir . '/Subs-Post.php');
	$sender = BSAR_sender(isset($a['sender']) ? $a['sender'] : 0);
	if ($reply)
	{
		$topic = $ctx['topic'];
		if (!$topic || !(int) $topic['approved'] || (int) $topic['locked'] || (int) $topic['id_redirect_topic'])
			return false;
		$board = BSAR_board((int) $topic['id_board']);
		$subject = 'Re: ' . un_htmlspecialchars((string) $topic['subject']);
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
	$posterOptions = array('id' => (int) $sender['id_member'], 'name' => $sender['real_name'], 'email' => $sender['email_address'], 'update_post_count' => false);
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
			'rule' => array('id' => (int) $rule['id_rule'], 'name' => (string) $rule['rule_name']),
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
	$headers = array('Content-Type: application/json', 'User-Agent: BoredSkull-Automation-Rules/1.1', 'X-BSAR-Event: ' . $rule['trigger_type']);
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
	curl_close($ch);
	if ($ok === false || $code < 200 || $code >= 300)
		throw new BSAR_Failure('Webhook returned HTTP ' . $code);
	return true;
}

/* ------------------------------------------------------------------------
 * Group safety
 * --------------------------------------------------------------------- */

function BSAR_safe_group($group)
{
	global $smcFunc;
	$group = (int) $group;
	if ($group <= 0 || in_array($group, array(1, 2, 3), true))
		return false;
	$r = $smcFunc['db_query']('', '
		SELECT id_group, min_posts, group_type
		FROM {db_prefix}membergroups
		WHERE id_group = {int:id}
		LIMIT 1',
		array('id' => $group)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row || (int) $row['min_posts'] !== -1 || (int) $row['group_type'] === 1)
		return false;
	// Fail closed: groups with *any* explicitly allowed permission, board access or
	// moderation assignment cannot be assigned through an automated rule.
	foreach (array(
		'SELECT id_group FROM {db_prefix}permissions WHERE id_group = {int:group} AND add_deny = {int:allow} LIMIT 1',
		'SELECT id_group FROM {db_prefix}board_permissions WHERE id_group = {int:group} AND add_deny = {int:allow} LIMIT 1',
		'SELECT id_group FROM {db_prefix}moderator_groups WHERE id_group = {int:group} LIMIT 1',
		'SELECT id_group FROM {db_prefix}board_permissions_view WHERE id_group = {int:group} AND deny = {int:no} LIMIT 1',
	) as $sql)
	{
		$q = $smcFunc['db_query']('', $sql, array('group' => $group, 'allow' => 1, 'no' => 0));
		$privileged = (bool) $smcFunc['db_num_rows']($q);
		$smcFunc['db_free_result']($q);
		if ($privileged)
			return false;
	}
	$q = $smcFunc['db_query']('', 'SELECT member_groups FROM {db_prefix}boards', array());
	$privileged = false;
	while ($row = $smcFunc['db_fetch_assoc']($q))
		if (in_array($group, array_map('intval', explode(',', $row['member_groups'])), true))
		{
			$privileged = true;
			break;
		}
	$smcFunc['db_free_result']($q);
	return !$privileged;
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
 * Scheduled task, maintenance, alerts display, credits
 * --------------------------------------------------------------------- */

function BSAR_scheduled()
{
	BSAR_scan();
	BSAR_run(200);
	return true;
}

function BSAR_maintenance()
{
	global $smcFunc;
	BSAR_recover_expired_claims();
	// Keep compact event tombstones to preserve deduplication; remove payloads.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_queue
		SET payload = {string:empty}, status = {string:archived}
		WHERE status IN ({array_string:statuses})
			AND created_at < {int:cutoff}',
		array('empty' => '', 'archived' => 'archived', 'statuses' => array('done', 'skipped', 'reviewed'), 'cutoff' => time() - 30 * 86400)
	);
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bsar_log
		WHERE logged_at < {int:cutoff}',
		array('cutoff' => time() - 90 * 86400)
	);
}

/** integrate_fetch_alerts: renders Automation Rules alerts. Text is stored raw and escaped here. */
function BSAR_fetch_alerts(&$alerts, &$formats = null)
{
	global $scripturl;
	loadLanguage('BSAutomation');
	if (!is_array($alerts))
		return;
	foreach ($alerts as $id => $alert)
	{
		if (!isset($alert['content_type']) || $alert['content_type'] !== 'bsar')
			continue;
		$extra = BSAR_json(isset($alert['extra']) ? $alert['extra'] : '');
		$alerts[$id]['extra']['bsar_text'] = htmlspecialchars((string) (isset($extra['text']) ? $extra['text'] : ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
		$href = (string) (isset($extra['href']) ? $extra['href'] : '');
		if ($href === $scripturl || strpos($href, $scripturl . '?') === 0)
			$alerts[$id]['extra']['content_link'] = $href;
		$alerts[$id]['icon'] = '<span class="alert_icon main_icons features"></span>';
	}
}

function BSAR_credits()
{
	global $context;
	$context['credits_modifications'][] = 'Automation Rules &copy; 2026 <a href="https://boredskull.net">BoredSkull</a> (ISC)';
}

/* ------------------------------------------------------------------------
 * Admin
 * --------------------------------------------------------------------- */

function BSAR_actions(&$actions)
{
	$actions['bsautomation'] = array('BSAutomationRules.php', 'BSAR_legacy_admin');
}

function BSAR_legacy_admin()
{
	isAllowedTo('admin_forum');
	validateSession();
	redirectexit('action=admin;area=modsettings;sa=bsautomation');
}

function BSAR_admin_areas(&$areas)
{
	global $txt;
	// Also makes the scheduled task name/description available on Admin > Scheduled Tasks.
	loadLanguage('BSAutomation');
	$areas['config']['areas']['modsettings']['subsections']['bsautomation'] = array($txt['bsar_title']);
}

function BSAR_admin_tab(&$subActions)
{
	global $context, $txt;
	loadLanguage('BSAutomation');
	$subActions['bsautomation'] = 'BSAR_admin';
	$context[$context['admin_menu_name']]['tab_data']['tabs']['bsautomation'] = array('label' => $txt['bsar_title'], 'description' => $txt['bsar_help']);
}

/** Preset rules (texts come from the language file). */
function BSAR_presets()
{
	global $txt;
	return array(
		'welcome' => array('trigger_type' => 'registration', 'actions' => array(array('type' => 'send_pm', 'subject' => $txt['bsar_preset_welcome_subject'], 'body' => $txt['bsar_preset_welcome_body']))),
		'nudge' => array('trigger_type' => 'stalled_topic', 'delay_hours' => 72, 'actions' => array(array('type' => 'send_pm', 'subject' => $txt['bsar_preset_nudge_subject'], 'body' => $txt['bsar_preset_nudge_body']))),
		'regular' => array('trigger_type' => 'post_milestone', 'params' => array('milestone_posts' => 50), 'actions' => array(array('type' => 'add_group', 'group' => 0), array('type' => 'send_alert', 'body' => $txt['bsar_preset_regular_body']))),
		'report' => array('trigger_type' => 'post_reported', 'actions' => array(array('type' => 'notify_staff', 'group' => 2, 'method' => 'alert', 'body' => $txt['bsar_preset_report_body']))),
		'anniversary' => array('trigger_type' => 'member_anniversary', 'actions' => array(array('type' => 'send_alert', 'body' => $txt['bsar_preset_anniversary_body']))),
		'weekly' => array('trigger_type' => 'scheduled', 'params' => array('freq' => 'weekly', 'weekday' => 1, 'hour' => 9), 'actions' => array(array('type' => 'post_topic', 'board' => 0, 'subject' => $txt['bsar_preset_weekly_subject'], 'body' => $txt['bsar_preset_weekly_body']))),
		'comeback' => array('trigger_type' => 'member_inactive', 'params' => array('inactive_days' => 90), 'actions' => array(array('type' => 'send_pm', 'subject' => $txt['bsar_preset_comeback_subject'], 'body' => $txt['bsar_preset_comeback_body']))),
	);
}

/**
 * Validates and normalises one action. $strict also checks live state (sender active,
 * group still safe) and is used both when saving and when enabling.
 */
function BSAR_validate_action($a, $trigger)
{
	global $smcFunc;
	$type = isset($a['type']) ? (string) $a['type'] : '';
	if (!in_array($type, BSAR_action_types(), true))
		throw new BSAR_Failure('Unknown action');
	if ($trigger === 'scheduled' && in_array($type, array_merge(BSAR_member_actions(), array('post_reply')), true))
		throw new BSAR_Failure('This action needs a member or topic, which scheduled events do not have');
	if ($type === 'post_reply' && in_array($trigger, array('registration', 'member_inactive', 'member_anniversary', 'warning_issued', 'scheduled'), true))
		throw new BSAR_Failure('Replies need a trigger with a topic');

	$len = function ($s) use ($smcFunc) { return $smcFunc['strlen']((string) $s); };
	$text = function ($k, $max) use ($a, $len)
	{
		$v = trim(str_replace("\r", '', isset($a[$k]) ? (string) $a[$k] : ''));
		if ($v === '' || $len($v) > $max)
			throw new BSAR_Failure('Missing or too long: ' . $k);
		return $v;
	};
	$sender = function () use ($a)
	{
		$m = BSAR_member(isset($a['sender']) ? (int) $a['sender'] : 0);
		if (!$m || (int) $m['is_activated'] !== 1)
			throw new BSAR_Failure('Invalid sender account');
		return (int) $m['id_member'];
	};
	$out = array('type' => $type);
	switch ($type)
	{
		case 'send_pm':
			$out += array('sender' => $sender(), 'subject' => $text('subject', 100), 'body' => $text('body', 4000));
			break;
		case 'send_alert':
			$out['body'] = $text('body', 255);
			break;
		case 'notify_staff':
			$out['group'] = (int) (isset($a['group']) ? $a['group'] : 0);
			$r = $smcFunc['db_query']('', 'SELECT id_group FROM {db_prefix}membergroups WHERE id_group = {int:id} AND min_posts = {int:none}', array('id' => $out['group'], 'none' => -1));
			$ok = $smcFunc['db_num_rows']($r);
			$smcFunc['db_free_result']($r);
			if (!$ok)
				throw new BSAR_Failure('Invalid staff group');
			$out['method'] = isset($a['method']) && $a['method'] === 'pm' ? 'pm' : 'alert';
			$out['body'] = $text('body', $out['method'] === 'pm' ? 4000 : 255);
			if ($out['method'] === 'pm')
				$out += array('sender' => $sender(), 'subject' => $text('subject', 100));
			break;
		case 'add_group':
			$out['group'] = (int) (isset($a['group']) ? $a['group'] : 0);
			if (!BSAR_safe_group($out['group']))
				throw new BSAR_Failure('Unsafe group');
			break;
		case 'remove_group':
			$out['group'] = (int) (isset($a['group']) ? $a['group'] : 0);
			if (!BSAR_removable_group($out['group']))
				throw new BSAR_Failure('Group cannot be removed automatically');
			break;
		case 'post_reply':
			$out += array('sender' => $sender(), 'body' => $text('body', 4000));
			break;
		case 'post_topic':
			$out += array('sender' => $sender(), 'board' => (int) (isset($a['board']) ? $a['board'] : 0), 'subject' => $text('subject', 80), 'body' => $text('body', 4000));
			if (!BSAR_board($out['board']))
				throw new BSAR_Failure('Invalid board');
			break;
		case 'webhook':
			$out['url'] = trim(isset($a['url']) ? (string) $a['url'] : '');
			$p = parse_url($out['url']);
			if (strlen($out['url']) > 255 || !$p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host']) || isset($p['user']) || (isset($p['port']) && (int) $p['port'] !== 443))
				throw new BSAR_Failure('Webhook URL must be https:// on port 443');
			$out['format'] = isset($a['format']) && in_array($a['format'], array('json', 'discord', 'slack'), true) ? $a['format'] : 'json';
			$out['body'] = trim(isset($a['body']) ? (string) $a['body'] : '');
			if ($len($out['body']) > 2000)
				throw new BSAR_Failure('Webhook text too long');
			$secret = trim(isset($a['secret']) ? (string) $a['secret'] : '');
			$out['secret'] = preg_match('/^[A-Za-z0-9_-]{16,64}$/', $secret) ? $secret : bin2hex(random_bytes(16));
			break;
	}
	return $out;
}

/** Builds a rule from the posted form. Throws BSAR_Failure with a readable reason. */
function BSAR_parse_form()
{
	global $smcFunc;
	$name = trim((string) (isset($_POST['rule_name']) ? $_POST['rule_name'] : ''));
	$desc = trim((string) (isset($_POST['rule_desc']) ? $_POST['rule_desc'] : ''));
	if ($name === '' || $smcFunc['strlen']($name) > 80 || $smcFunc['strlen']($desc) > 255)
		throw new BSAR_Failure('A rule name (up to 80 characters) is required');
	$trigger = (string) (isset($_POST['trigger']) ? $_POST['trigger'] : '');
	if (!isset(BSAR_triggers()[$trigger]))
		throw new BSAR_Failure('Unknown trigger');

	$params = array();
	if ($trigger === 'post_milestone')
	{
		$params['milestone_posts'] = max(1, min(1000000, (int) (isset($_POST['milestone_posts']) ? $_POST['milestone_posts'] : 0)));
	}
	elseif ($trigger === 'member_inactive')
	{
		$params['inactive_days'] = max(1, min(3650, (int) (isset($_POST['inactive_days']) ? $_POST['inactive_days'] : 0)));
	}
	elseif ($trigger === 'scheduled')
	{
		$params = array(
			'freq' => in_array(isset($_POST['freq']) ? $_POST['freq'] : '', array('daily', 'weekly', 'monthly'), true) ? $_POST['freq'] : 'weekly',
			'weekday' => max(0, min(6, (int) (isset($_POST['weekday']) ? $_POST['weekday'] : 1))),
			'monthday' => max(1, min(28, (int) (isset($_POST['monthday']) ? $_POST['monthday'] : 1))),
			'hour' => max(0, min(23, (int) (isset($_POST['hour']) ? $_POST['hour'] : 9))),
		);
	}

	$boards = array();
	$r = $smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}boards', array());
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$boards[] = (int) $row['id_board'];
	$smcFunc['db_free_result']($r);
	$groups = array(0);
	$r = $smcFunc['db_query']('', 'SELECT id_group FROM {db_prefix}membergroups', array());
	while ($row = $smcFunc['db_fetch_assoc']($r))
		$groups[] = (int) $row['id_group'];
	$smcFunc['db_free_result']($r);

	$pick = function ($k, $valid)
	{
		return array_values(array_intersect(BSAR_int_list(isset($_POST[$k]) ? (array) $_POST[$k] : array(), 200, in_array(0, $valid, true)), $valid));
	};
	$cond = array(
		'match' => isset($_POST['match']) && $_POST['match'] === 'any' ? 'any' : 'all',
		'boards' => $pick('c_boards', $boards),
		'exclude_boards' => $pick('c_exclude_boards', $boards),
		'groups_any' => $pick('c_groups_any', $groups),
		'groups_none' => $pick('c_groups_none', $groups),
		'min_posts' => max(0, (int) (isset($_POST['c_min_posts']) ? $_POST['c_min_posts'] : 0)),
		'max_posts' => max(0, (int) (isset($_POST['c_max_posts']) ? $_POST['c_max_posts'] : 0)),
		'min_age' => max(0, min(36500, (int) (isset($_POST['c_min_age']) ? $_POST['c_min_age'] : 0))),
		'max_age' => max(0, min(36500, (int) (isset($_POST['c_max_age']) ? $_POST['c_max_age'] : 0))),
		'keywords' => trim((string) (isset($_POST['c_keywords']) ? $_POST['c_keywords'] : '')),
		'regex' => trim((string) (isset($_POST['c_regex']) ? $_POST['c_regex'] : '')),
	);
	if ($smcFunc['strlen']($cond['keywords']) > 500 || strlen($cond['regex']) > 200)
		throw new BSAR_Failure('Keywords or pattern too long');
	if ($cond['regex'] !== '' && BSAR_regex_run($cond['regex'], '') === false)
		throw new BSAR_Failure('Invalid pattern');
	if ($trigger === 'scheduled' && ($cond['boards'] || $cond['exclude_boards'] || $cond['groups_any'] || $cond['groups_none'] || $cond['min_posts'] || $cond['max_posts'] || $cond['min_age'] || $cond['max_age'] || $cond['keywords'] !== '' || $cond['regex'] !== ''))
		throw new BSAR_Failure('Scheduled rules have no member or post to check conditions against');

	$actions = array();
	foreach (isset($_POST['act']) && is_array($_POST['act']) ? array_slice($_POST['act'], 0, 5) : array() as $row)
	{
		if (!is_array($row) || empty($row['type']))
			continue;
		$type = (string) $row['type'];
		if ($type === 'add_group')
			$row['group'] = isset($row['group_add']) ? $row['group_add'] : 0;
		elseif ($type === 'remove_group')
			$row['group'] = isset($row['group_remove']) ? $row['group_remove'] : 0;
		elseif ($type === 'notify_staff')
			$row['group'] = isset($row['group_staff']) ? $row['group_staff'] : 0;
		$actions[] = BSAR_validate_action($row, $trigger);
	}
	if (!$actions)
		throw new BSAR_Failure('Add at least one action');

	return array(
		'rule_name' => $name,
		'rule_desc' => $desc,
		'trigger_type' => $trigger,
		'params' => $smcFunc['json_encode']($params),
		'conditions' => $smcFunc['json_encode']($cond),
		'actions' => $smcFunc['json_encode']($actions),
		'action_delay' => max(0, min(720, (int) (isset($_POST['action_delay']) ? $_POST['action_delay'] : 0))),
		'delay_hours' => max(1, min(8760, (int) (isset($_POST['hours']) ? $_POST['hours'] : 48))),
	);
}

/** Admin test tool: evaluates a rule against a real member/topic/post without acting. */
function BSAR_dry_run($rule)
{
	global $txt;
	$data = array(
		'member' => max(0, (int) (isset($_POST['t_member']) ? $_POST['t_member'] : 0)),
		'topic' => max(0, (int) (isset($_POST['t_topic']) ? $_POST['t_topic'] : 0)),
		'message' => max(0, (int) (isset($_POST['t_message']) ? $_POST['t_message'] : 0)),
		'value' => max(0, (int) (isset($_POST['t_value']) ? $_POST['t_value'] : 0)),
	);
	if ($data['message'] && ($m = BSAR_message($data['message'])))
	{
		$data['topic'] = $data['topic'] ? $data['topic'] : (int) $m['id_topic'];
		$data['member'] = $data['member'] ? $data['member'] : (int) $m['id_member'];
	}
	if ($data['topic'] && ($t = BSAR_topic($data['topic'])))
	{
		$data['board'] = (int) $t['id_board'];
		$data['member'] = $data['member'] ? $data['member'] : (int) $t['id_member_started'];
	}
	$ctx = array();
	$why = array();
	$pass = BSAR_evaluate($rule, $data, $ctx, $why, true);
	$preview = array();
	foreach (BSAR_rule_actions($rule) as $a)
	{
		$item = array('type' => $a['type'], 'subject' => '', 'body' => '', 'note' => '');
		if (in_array($a['type'], BSAR_member_actions(), true) && empty($ctx['member']))
			$item['note'] = $txt['bsar_dry_needs_member'];
		if (isset($a['subject']))
			$item['subject'] = BSAR_render($a['subject'], $rule, $ctx, 'plain');
		if (isset($a['body']))
			$item['body'] = BSAR_render($a['body'], $rule, $ctx, in_array($a['type'], array('send_alert', 'webhook'), true) || (isset($a['method']) && $a['method'] === 'alert') ? 'plain' : 'bbc');
		$preview[] = $item;
	}
	return array('rule' => (int) $rule['id_rule'], 'pass' => $pass, 'why' => $why, 'tests' => isset($ctx['tests']) ? $ctx['tests'] : array(), 'preview' => $preview, 'capped' => !BSAR_within_limit((int) $rule['id_rule']));
}

function BSAR_admin()
{
	global $context, $txt, $smcFunc, $user_info;
	isAllowedTo('admin_forum');
	validateSession();
	loadLanguage('BSAutomation');
	loadTemplate('BSAutomation');
	$context['sub_template'] = 'bsar_admin';
	$context['page_title'] = $txt['bsar_title'];
	$context['bsar_triggers'] = BSAR_triggers();
	$context['bsar_error'] = '';
	$url = 'action=admin;area=modsettings;sa=bsautomation';

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		if (isset($_POST['preview']))
			$context['bsar_preview'] = true;
		elseif (isset($_POST['dryrun']))
		{
			$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsar_rules WHERE id_rule = {int:id}', array('id' => (int) $_POST['dryrun_rule']));
			$rule = $smcFunc['db_fetch_assoc']($r);
			$smcFunc['db_free_result']($r);
			if ($rule)
				$context['bsar_dry'] = BSAR_dry_run($rule);
		}
		else
		{
			if (isset($_POST['run']))
			{
				BSAR_scan();
				BSAR_run(max(1, min(500, (int) (isset($_POST['batch']) ? $_POST['batch'] : 200))));
			}
			if (isset($_POST['review_queue']))
			{
				$id = max(1, (int) $_POST['review_queue']);
				$smcFunc['db_query']('', '
					UPDATE {db_prefix}bsar_queue
					SET status = {string:resolved}
					WHERE id_queue = {int:id}
						AND status = {string:review}',
					array('resolved' => 'reviewed', 'id' => $id, 'review' => 'needs_review')
				);
				if ($smcFunc['db_affected_rows']())
					BSAR_log(0, 'queue:' . $id, 'reviewed', 'Administrator manually acknowledged uncertain outcome');
			}
			$op = isset($_POST['enable']) ? 'enable' : (isset($_POST['disable']) ? 'disable' : (isset($_POST['delete']) ? 'delete' : (isset($_POST['save']) ? 'save' : '')));
			if ($op !== '')
			{
				$id = max(0, (int) $_POST[$op]);
				if (!$smcFunc['db_transaction']('begin'))
					fatal_lang_error('no_access', false);
				try
				{
					$old = null;
					if ($id)
					{
						$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsar_rules WHERE id_rule = {int:id} FOR UPDATE', array('id' => $id));
						$old = $smcFunc['db_fetch_assoc']($r);
						$smcFunc['db_free_result']($r);
						if (!$old)
							throw new BSAR_Failure('Rule not found');
					}
					if ($op === 'delete' && empty($_POST['confirm_delete']))
						throw new BSAR_Failure('Tick the confirmation box to delete');
					if ($op === 'save' || $op === 'delete')
					{
						if ($old && $old['enabled'])
							throw new BSAR_Failure('Disable the rule first');
						if ($id)
						{
							$r = $smcFunc['db_query']('', 'SELECT id_queue FROM {db_prefix}bsar_queue WHERE id_rule = {int:id} AND status IN ({array_string:busy}) LIMIT 1', array('id' => $id, 'busy' => array('running', 'needs_review')));
							$busy = $smcFunc['db_num_rows']($r);
							$smcFunc['db_free_result']($r);
							if ($busy)
								throw new BSAR_Failure('Resolve running or review jobs first');
						}
					}
					if ($op === 'disable')
					{
						$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_rules SET enabled = {int:no} WHERE id_rule = {int:id}', array('no' => 0, 'id' => $id));
						$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_queue SET status = {string:skipped} WHERE id_rule = {int:id} AND status = {string:pending}', array('skipped' => 'skipped', 'id' => $id, 'pending' => 'pending'));
					}
					elseif ($op === 'delete')
					{
						foreach (array('bsar_scan', 'bsar_queue', 'bsar_rules') as $table)
							$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE id_rule = {int:id}', array('id' => $id));
					}
					elseif ($op === 'enable')
					{
						if (!$old || $old['enabled'])
							throw new BSAR_Failure('Rule not found');
						if (!isset(BSAR_triggers()[$old['trigger_type']]))
							throw new BSAR_Failure('Trigger unavailable (companion mod not installed?)');
						$acts = BSAR_rule_actions($old);
						if (!$acts)
							throw new BSAR_Failure('Rule has no actions');
						foreach ($acts as $a)
						{
							if (isset($a['group']) && $a['type'] === 'add_group' && !BSAR_safe_group($a['group']))
								throw new BSAR_Failure('Unsafe group');
							$needs_sender = in_array($a['type'], array('send_pm', 'post_reply', 'post_topic'), true) || ($a['type'] === 'notify_staff' && isset($a['method']) && $a['method'] === 'pm');
							if ($needs_sender)
							{
								$s = BSAR_member(isset($a['sender']) ? $a['sender'] : 0);
								if (!$s || (int) $s['is_activated'] !== 1)
									throw new BSAR_Failure('Invalid sender account');
							}
						}
						$r = $smcFunc['db_query']('', 'SELECT MAX(id_topic) AS max_topic FROM {db_prefix}topics', array());
						$row = $smcFunc['db_fetch_assoc']($r);
						$smcFunc['db_free_result']($r);
						$now = time();
						$next = $old['trigger_type'] === 'scheduled' ? BSAR_next_run(BSAR_rule_params($old), $now) : 0;
						$smcFunc['db_query']('', '
							UPDATE {db_prefix}bsar_rules
							SET enabled = {int:yes}, activated_at = {int:now}, topic_floor = {int:floor}, next_run = {int:next}
							WHERE id_rule = {int:id}',
							array('yes' => 1, 'now' => $now, 'floor' => (int) $row['max_topic'], 'next' => $next, 'id' => $id)
						);
						$smcFunc['db_query']('', 'DELETE FROM {db_prefix}bsar_scan WHERE id_rule = {int:id}', array('id' => $id));
						$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_queue SET status = {string:skipped} WHERE id_rule = {int:id} AND status = {string:pending}', array('skipped' => 'skipped', 'id' => $id, 'pending' => 'pending'));
					}
					else
					{
						$f = BSAR_parse_form();
						$first = BSAR_json($f['actions']);
						$legacy = array('action_type' => $first[0]['type'], 'board_id' => 0, 'target_id' => 0, 'threshold' => 0, 'action_text' => '', 'pm_subject' => '', 'sender_id' => 0);
						if ($id)
						{
							$smcFunc['db_query']('', '
								UPDATE {db_prefix}bsar_rules
								SET rule_name = {string:rule_name}, rule_desc = {string:rule_desc}, trigger_type = {string:trigger_type},
									params = {string:params}, conditions = {string:conditions}, actions = {string:actions},
									action_delay = {int:action_delay}, delay_hours = {int:delay_hours}, next_run = {int:zero},
									action_type = {string:action_type}, board_id = {int:zero}, target_id = {int:zero}, threshold = {int:zero},
									action_text = {string:empty}, pm_subject = {string:empty}, sender_id = {int:zero}
								WHERE id_rule = {int:id}',
								array_merge($f, $legacy, array('id' => $id, 'zero' => 0, 'empty' => ''))
							);
							$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_queue SET status = {string:skipped} WHERE id_rule = {int:id} AND status = {string:pending}', array('skipped' => 'skipped', 'id' => $id, 'pending' => 'pending'));
						}
						else
						{
							$smcFunc['db_insert']('', '{db_prefix}bsar_rules',
								array('rule_name' => 'string-80', 'rule_desc' => 'string-255', 'trigger_type' => 'string-32', 'params' => 'string', 'conditions' => 'string', 'actions' => 'string', 'action_delay' => 'int', 'delay_hours' => 'int',
									'action_type' => 'string-32', 'board_id' => 'int', 'target_id' => 'int', 'threshold' => 'int', 'action_text' => 'string', 'pm_subject' => 'string-100', 'sender_id' => 'int',
									'enabled' => 'int', 'activated_at' => 'int', 'topic_floor' => 'int', 'next_run' => 'int'),
								array($f['rule_name'], $f['rule_desc'], $f['trigger_type'], $f['params'], $f['conditions'], $f['actions'], $f['action_delay'], $f['delay_hours'],
									$legacy['action_type'], 0, 0, 0, '', '', 0, 0, 0, 0, 0),
								array('id_rule')
							);
						}
					}
					if (!$smcFunc['db_transaction']('commit'))
						throw new BSAR_Failure('Commit failed');
				}
				catch (Throwable $e)
				{
					$smcFunc['db_transaction']('rollback');
					$context['bsar_error'] = $e instanceof BSAR_Failure ? $e->getMessage() : $txt['bsar_invalid'];
					if ($op === 'save')
						$context['bsar_edit'] = BSAR_form_echo($id);
				}
				if ($context['bsar_error'] === '')
					redirectexit($url);
			}
			elseif (isset($_POST['run']) || isset($_POST['review_queue']))
				redirectexit($url);
		}
	}

	BSAR_admin_load($user_info);
}

/** Re-shows the posted form after a validation error so nothing typed is lost. */
function BSAR_form_echo($id)
{
	$acts = array();
	foreach (isset($_POST['act']) && is_array($_POST['act']) ? array_slice($_POST['act'], 0, 5) : array() as $row)
		if (is_array($row) && !empty($row['type']))
		{
			$row['group'] = $row['type'] === 'add_group' ? (isset($row['group_add']) ? $row['group_add'] : 0) : ($row['type'] === 'remove_group' ? (isset($row['group_remove']) ? $row['group_remove'] : 0) : (isset($row['group_staff']) ? $row['group_staff'] : 0));
			$acts[] = $row;
		}
	$g = function ($k, $d = '') { return isset($_POST[$k]) ? $_POST[$k] : $d; };
	return array(
		'id_rule' => (int) $id,
		'rule_name' => (string) $g('rule_name'),
		'rule_desc' => (string) $g('rule_desc'),
		'trigger_type' => (string) $g('trigger', 'registration'),
		'delay_hours' => (int) $g('hours', 48),
		'action_delay' => (int) $g('action_delay', 0),
		'params' => array('milestone_posts' => $g('milestone_posts', 0), 'inactive_days' => $g('inactive_days', 0), 'freq' => $g('freq', 'weekly'), 'weekday' => $g('weekday', 1), 'monthday' => $g('monthday', 1), 'hour' => $g('hour', 9)),
		'conditions' => array('match' => $g('match', 'all'), 'boards' => (array) $g('c_boards', array()), 'exclude_boards' => (array) $g('c_exclude_boards', array()), 'groups_any' => (array) $g('c_groups_any', array()), 'groups_none' => (array) $g('c_groups_none', array()),
			'min_posts' => $g('c_min_posts', 0), 'max_posts' => $g('c_max_posts', 0), 'min_age' => $g('c_min_age', 0), 'max_age' => $g('c_max_age', 0), 'keywords' => (string) $g('c_keywords'), 'regex' => (string) $g('c_regex')),
		'actions' => $acts,
	);
}

function BSAR_admin_load($user_info)
{
	global $context, $smcFunc, $txt;

	$req = $smcFunc['db_query']('', '
		SELECT r.*
		FROM {db_prefix}bsar_rules AS r
		ORDER BY r.id_rule DESC
		LIMIT 100',
		array()
	);
	$context['bsar_rules'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
	{
		$r['c'] = BSAR_rule_conditions($r);
		$r['a'] = BSAR_rule_actions($r);
		$r['p'] = BSAR_rule_params($r);
		$context['bsar_rules'][(int) $r['id_rule']] = $r;
	}
	$smcFunc['db_free_result']($req);

	// Edit form: a posted form after an error, an existing disabled rule, or a preset.
	if (empty($context['bsar_edit']))
	{
		$context['bsar_edit'] = array();
		if (!empty($_GET['edit']) && isset($context['bsar_rules'][(int) $_GET['edit']]) && !$context['bsar_rules'][(int) $_GET['edit']]['enabled'])
		{
			$r = $context['bsar_rules'][(int) $_GET['edit']];
			$context['bsar_edit'] = array_merge($r, array('params' => $r['p'], 'conditions' => $r['c'], 'actions' => $r['a']));
		}
		elseif (!empty($_GET['preset']))
		{
			global $txt;
			$presets = BSAR_presets();
			$key = (string) $_GET['preset'];
			if (isset($presets[$key]))
				$context['bsar_edit'] = array_merge(array('id_rule' => 0, 'rule_name' => $txt['bsar_preset_' . $key], 'rule_desc' => $txt['bsar_preset_' . $key . '_desc']), $presets[$key]);
		}
	}

	// Normalise whichever source filled the form.
	if (!empty($context['bsar_edit']))
	{
		$e = $context['bsar_edit'];
		$e['params'] = BSAR_rule_params(array('params' => isset($e['params']) ? $e['params'] : array()));
		$e['conditions'] = BSAR_rule_conditions(array('conditions' => isset($e['conditions']) ? $e['conditions'] : array()));
		$e['actions'] = isset($e['actions']) && is_array($e['actions']) ? array_slice(array_values($e['actions']), 0, 5) : array();
		$context['bsar_edit'] = $e;
	}

	// Seven-day stats from the audit log.
	$context['bsar_stats'] = array();
	$req = $smcFunc['db_query']('', '
		SELECT id_rule, status, COUNT(*) AS total, MAX(logged_at) AS last_time
		FROM {db_prefix}bsar_log
		WHERE logged_at >= {int:since}
		GROUP BY id_rule, status',
		array('since' => time() - 7 * 86400)
	);
	while ($r = $smcFunc['db_fetch_assoc']($req))
	{
		$context['bsar_stats'][(int) $r['id_rule']][$r['status']] = (int) $r['total'];
		if ($r['status'] === 'done')
			$context['bsar_stats'][(int) $r['id_rule']]['last'] = (int) $r['last_time'];
	}
	$smcFunc['db_free_result']($req);

	$req = $smcFunc['db_query']('', 'SELECT id_board, name FROM {db_prefix}boards ORDER BY board_order', array());
	$context['bsar_boards'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
		$context['bsar_boards'][(int) $r['id_board']] = $r['name'];
	$smcFunc['db_free_result']($req);

	$req = $smcFunc['db_query']('', 'SELECT id_group, group_name, min_posts, group_type FROM {db_prefix}membergroups ORDER BY min_posts, group_name', array());
	$context['bsar_all_groups'] = array(0 => $txt['bsar_regular_members']);
	$context['bsar_groups'] = array();
	$context['bsar_removable_groups'] = array();
	$context['bsar_staff_groups'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
	{
		$gid = (int) $r['id_group'];
		$context['bsar_all_groups'][$gid] = $r['group_name'];
		if ((int) $r['min_posts'] === -1)
		{
			$context['bsar_staff_groups'][$gid] = $r['group_name'];
			if ($gid > 3 && (int) $r['group_type'] !== 1)
			{
				$context['bsar_removable_groups'][$gid] = $r['group_name'];
				if (BSAR_safe_group($gid))
					$context['bsar_groups'][$gid] = $r['group_name'];
			}
		}
	}
	$smcFunc['db_free_result']($req);

	$req = $smcFunc['db_query']('', 'SELECT id_log, id_rule, event_key, status, note, logged_at FROM {db_prefix}bsar_log ORDER BY id_log DESC LIMIT 30', array());
	$context['bsar_logs'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
		$context['bsar_logs'][] = $r;
	$smcFunc['db_free_result']($req);

	$req = $smcFunc['db_query']('', 'SELECT status, COUNT(*) AS total FROM {db_prefix}bsar_queue GROUP BY status', array());
	$context['bsar_counts'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
		$context['bsar_counts'][$r['status']] = (int) $r['total'];
	$smcFunc['db_free_result']($req);

	$req = $smcFunc['db_query']('', 'SELECT id_queue, id_rule, event_key, started_at FROM {db_prefix}bsar_queue WHERE status = {string:review} ORDER BY id_queue DESC LIMIT 30', array('review' => 'needs_review'));
	$context['bsar_reviews'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
		$context['bsar_reviews'][] = $r;
	$smcFunc['db_free_result']($req);

	// Latest log note per review job, so admins can see which action failed.
	foreach ($context['bsar_reviews'] as $k => $row)
	{
		$req = $smcFunc['db_query']('', '
			SELECT note
			FROM {db_prefix}bsar_log
			WHERE id_rule = {int:rule}
				AND event_key = {string:event}
			ORDER BY id_log DESC
			LIMIT 1',
			array('rule' => (int) $row['id_rule'], 'event' => $row['event_key'])
		);
		$n = $smcFunc['db_fetch_assoc']($req);
		$smcFunc['db_free_result']($req);
		$context['bsar_reviews'][$k]['note'] = $n ? $n['note'] : '';
	}

	$context['bsar_sender_default'] = (int) $user_info['id'];
}
