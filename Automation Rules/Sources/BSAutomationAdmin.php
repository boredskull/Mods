<?php
/** BoredSkull Automation Rules 1.2.0: the admin page. ISC licence. */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSAutomationEngine.php');

function BSAR_legacy_admin()
{
	isAllowedTo('admin_forum');
	validateSession();
	redirectexit('action=admin;area=modsettings;sa=bsautomation');
}

/** A text field from the form (or an imported file). Anything that isn't text counts as empty. */
function BSAR_in($in, $k, $default = '')
{
	return isset($in[$k]) && is_scalar($in[$k]) ? (string) $in[$k] : (string) $default;
}

/** A member from an ID or a name. */
function BSAR_find_member($who)
{
	global $smcFunc;
	$who = trim((string) $who);
	if (preg_match('/^#?(\d{1,9})$/', $who, $m) && ($found = BSAR_member((int) $m[1])))
		return $found;
	if ($who === '')
		return null;
	$r = $smcFunc['db_query']('', '
		SELECT id_member
		FROM {db_prefix}members
		WHERE LOWER(real_name) = {string:name} OR LOWER(member_name) = {string:name}
		ORDER BY CASE WHEN LOWER(member_name) = {string:name} THEN 0 ELSE 1 END, id_member
		LIMIT 1',
		array('name' => $smcFunc['strtolower']($smcFunc['htmlspecialchars'](un_htmlspecialchars($who), ENT_QUOTES)))
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $row ? BSAR_member((int) $row['id_member']) : null;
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
		'links' => array('trigger_type' => 'post_created', 'conditions' => array('max_posts' => 5, 'has_link' => 1), 'actions' => array(array('type' => 'notify_staff', 'group' => 2, 'method' => 'alert', 'body' => $txt['bsar_preset_links_body']))),
		'birthday' => array('trigger_type' => 'member_birthday', 'actions' => array(array('type' => 'send_alert', 'body' => $txt['bsar_preset_birthday_body']))),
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
	$type = BSAR_in($a, 'type');
	if (!in_array($type, BSAR_action_types(), true))
		throw new BSAR_Failure('unknown action');
	if ($trigger === 'scheduled' && in_array($type, array_merge(BSAR_member_actions(), array('post_reply')), true))
		throw new BSAR_Failure('needs a member or topic, which scheduled events do not have');
	if ($type === 'post_reply' && in_array($trigger, array('registration', 'member_inactive', 'member_anniversary', 'member_birthday', 'warning_issued', 'scheduled'), true))
		throw new BSAR_Failure('replies need a trigger with a topic');

	$len = function ($s) use ($smcFunc) { return $smcFunc['strlen']((string) $s); };
	$text = function ($k, $max) use ($a, $len)
	{
		$v = BSAR_plain(trim(str_replace("\r", '', BSAR_in($a, $k))));
		if ($v === '' || $len($v) > $max)
			throw new BSAR_Failure($v === '' ? 'the ' . ($k === 'body' ? 'message' : $k) . ' is empty' : 'the ' . ($k === 'body' ? 'message' : $k) . ' is too long (up to ' . $max . ' characters)');
		return $v;
	};
	$sender = function () use ($a)
	{
		$m = BSAR_find_member(BSAR_in($a, 'sender'));
		if (!$m || (int) $m['is_activated'] !== 1)
			throw new BSAR_Failure('no active member called "' . BSAR_in($a, 'sender') . '" to send as');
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
			$out['group'] = (int) (isset($a['group']) && is_scalar($a['group']) ? $a['group'] : 0);
			$r = $smcFunc['db_query']('', 'SELECT id_group FROM {db_prefix}membergroups WHERE id_group = {int:id} AND min_posts = {int:none}', array('id' => $out['group'], 'none' => -1));
			$ok = $smcFunc['db_num_rows']($r);
			$smcFunc['db_free_result']($r);
			if (!$ok)
				throw new BSAR_Failure('choose a group to notify');
			$out['method'] = isset($a['method']) && $a['method'] === 'pm' ? 'pm' : 'alert';
			$out['body'] = $text('body', $out['method'] === 'pm' ? 4000 : 255);
			if ($out['method'] === 'pm')
				$out += array('sender' => $sender(), 'subject' => $text('subject', 100));
			break;
		case 'add_group':
			$out['group'] = (int) (isset($a['group']) && is_scalar($a['group']) ? $a['group'] : 0);
			if (!BSAR_safe_group($out['group']))
				throw new BSAR_Failure($out['group'] ? 'that group has permissions, board access or moderators, so a rule can\'t hand it out' : 'choose a group');
			break;
		case 'remove_group':
			$out['group'] = (int) (isset($a['group']) && is_scalar($a['group']) ? $a['group'] : 0);
			if (!BSAR_removable_group($out['group']))
				throw new BSAR_Failure('choose a group to remove');
			break;
		case 'post_reply':
			$out += array('sender' => $sender(), 'body' => $text('body', 4000));
			break;
		case 'post_topic':
			$out += array('sender' => $sender(), 'board' => (int) (isset($a['board']) && is_scalar($a['board']) ? $a['board'] : 0), 'subject' => $text('subject', 80), 'body' => $text('body', 4000));
			if (!BSAR_board($out['board']))
				throw new BSAR_Failure('choose a board');
			break;
		case 'webhook':
			$out['url'] = trim(BSAR_in($a, 'url'));
			$p = parse_url($out['url']);
			if (strlen($out['url']) > 255 || !$p || strtolower(isset($p['scheme']) ? $p['scheme'] : '') !== 'https' || empty($p['host']) || isset($p['user']) || (isset($p['port']) && (int) $p['port'] !== 443))
				throw new BSAR_Failure('the address must be https:// on port 443');
			$out['format'] = isset($a['format']) && in_array($a['format'], array('json', 'discord', 'slack'), true) ? $a['format'] : 'json';
			$out['body'] = trim(BSAR_plain(BSAR_in($a, 'body')));
			if ($len($out['body']) > 2000)
				throw new BSAR_Failure('the message is too long (up to 2000 characters)');
			$secret = trim(BSAR_in($a, 'secret'));
			$out['secret'] = preg_match('/^[A-Za-z0-9_-]{16,64}$/', $secret) ? $secret : bin2hex(random_bytes(16));
			break;
	}
	return $out;
}

/** Builds a rule from the form or an imported file. Throws BSAR_Failure with a readable reason. */
function BSAR_build_rule($in)
{
	global $smcFunc;
	// SMF turns emoji into codes when the database can't hold them, and those are longer.
	$as_stored = function ($s) use ($smcFunc) { return trim(un_htmlspecialchars($smcFunc['htmlspecialchars']($s))); };
	$name = $as_stored(BSAR_in($in, 'rule_name'));
	$desc = $as_stored(BSAR_in($in, 'rule_desc'));
	if ($name === '' || $smcFunc['strlen']($name) > 80 || $smcFunc['strlen']($desc) > 255)
		throw new BSAR_Failure($name === '' ? 'Give the rule a name' : 'The name can be up to 80 characters and the description up to 255');
	$trigger = BSAR_in($in, 'trigger');
	if (!isset(BSAR_triggers()[$trigger]))
		throw new BSAR_Failure('Unknown trigger');

	$params = array();
	if ($trigger === 'topic_replies')
		$params['reply_count'] = max(1, min(100000, (int) BSAR_in($in, 'reply_count', 25)));
	elseif ($trigger === 'post_liked')
		$params['like_count'] = max(1, min(100000, (int) BSAR_in($in, 'like_count', 10)));
	elseif ($trigger === 'stalled_topic' && BSAR_in($in, 'no_replies'))
		$params['no_replies'] = 1;
	if ($trigger === 'post_milestone')
	{
		$params['milestone_posts'] = max(1, min(1000000, (int) BSAR_in($in, 'milestone_posts', 0)));
	}
	elseif ($trigger === 'member_inactive')
	{
		$params['inactive_days'] = max(1, min(3650, (int) BSAR_in($in, 'inactive_days', 0)));
	}
	elseif ($trigger === 'scheduled')
	{
		$params = array(
			'freq' => in_array(BSAR_in($in, 'freq'), array('daily', 'weekly', 'monthly'), true) ? $in['freq'] : 'weekly',
			'weekday' => max(0, min(6, (int) BSAR_in($in, 'weekday', 1))),
			'monthday' => max(1, min(28, (int) BSAR_in($in, 'monthday', 1))),
			'hour' => max(0, min(23, (int) BSAR_in($in, 'hour', 9))),
		);
	}

	$params['daily_limit'] = max(1, min(5000, (int) BSAR_in($in, 'daily_limit', 100)));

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

	$pick = function ($k, $valid) use ($in)
	{
		return array_values(array_intersect(BSAR_int_list(isset($in[$k]) ? (array) $in[$k] : array(), 200, in_array(0, $valid, true)), $valid));
	};
	// Without this, a list of boards or groups that don't exist would turn into 'everywhere'.
	foreach (array('c_boards' => $boards, 'c_exclude_boards' => $boards, 'c_groups_any' => $groups, 'c_groups_none' => $groups) as $k => $valid)
		if (!empty($in[$k]) && !$pick($k, $valid))
			throw new BSAR_Failure('None of the ' . (strpos($k, 'boards') ? 'boards' : 'groups') . ' in its conditions exist here');
	$cond = array(
		'match' => BSAR_in($in, 'match') === 'any' ? 'any' : 'all',
		'boards' => $pick('c_boards', $boards),
		'exclude_boards' => $pick('c_exclude_boards', $boards),
		'groups_any' => $pick('c_groups_any', $groups),
		'groups_none' => $pick('c_groups_none', $groups),
		'min_posts' => max(0, (int) BSAR_in($in, 'c_min_posts', 0)),
		'max_posts' => max(0, (int) BSAR_in($in, 'c_max_posts', 0)),
		'min_age' => max(0, min(36500, (int) BSAR_in($in, 'c_min_age', 0))),
		'max_age' => max(0, min(36500, (int) BSAR_in($in, 'c_max_age', 0))),
		'has_link' => BSAR_in($in, 'c_has_link') ? 1 : 0,
		'whole_words' => BSAR_in($in, 'c_whole_words') ? 1 : 0,
		'keywords' => trim(BSAR_in($in, 'c_keywords')),
		'regex' => trim(BSAR_in($in, 'c_regex')),
	);
	if ($smcFunc['strlen']($cond['keywords']) > 500 || strlen($cond['regex']) > 200)
		throw new BSAR_Failure('Keywords or pattern too long');
	if ($cond['regex'] !== '' && BSAR_regex_run($cond['regex'], '') === false)
		throw new BSAR_Failure('Invalid pattern');
	if ($trigger === 'scheduled' && ($cond['boards'] || $cond['exclude_boards'] || $cond['groups_any'] || $cond['groups_none'] || $cond['min_posts'] || $cond['max_posts'] || $cond['min_age'] || $cond['max_age'] || $cond['has_link'] || $cond['keywords'] !== '' || $cond['regex'] !== ''))
		throw new BSAR_Failure('Scheduled rules have no member or post to check conditions against');

	if (($cond['max_posts'] && $cond['max_posts'] < $cond['min_posts']) || ($cond['max_age'] && $cond['max_age'] < $cond['min_age']))
		if ($cond['match'] === 'all')
			throw new BSAR_Failure('A maximum is lower than its minimum, so the rule could never run');

	$actions = array();
	foreach (isset($in['act']) && is_array($in['act']) ? array_slice(array_values($in['act']), 0, 5) : array() as $n => $row)
	{
		if (!is_array($row) || empty($row['type']) || !is_string($row['type']))
			continue;
		$type = (string) $row['type'];
		if ($type === 'add_group')
			$row['group'] = isset($row['group_add']) ? $row['group_add'] : 0;
		elseif ($type === 'remove_group')
			$row['group'] = isset($row['group_remove']) ? $row['group_remove'] : 0;
		elseif ($type === 'notify_staff')
			$row['group'] = isset($row['group_staff']) ? $row['group_staff'] : 0;
		try
		{
			$actions[] = BSAR_validate_action($row, $trigger);
		}
		catch (BSAR_Failure $e)
		{
			throw new BSAR_Failure('Action ' . ($n + 1) . ': ' . $e->getMessage());
		}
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
		'action_delay' => max(0, min(720, (int) BSAR_in($in, 'action_delay', 0))),
		'delay_hours' => max(1, min(8760, (int) BSAR_in($in, 'hours', 48))),
	);
}

/** Admin test tool: evaluates a rule against a real member/topic/post without acting. */
function BSAR_dry_run($rule, $send = false)
{
	global $txt;
	$data = array(
		'member' => 0,
		'topic' => max(0, (int) BSAR_in($_POST, 't_topic', 0)),
		'message' => max(0, (int) BSAR_in($_POST, 't_message', 0)),
		'value' => max(0, (int) BSAR_in($_POST, 't_value', 0)),
	);
	if (($who = BSAR_find_member(BSAR_in($_POST, 't_member'))))
		$data['member'] = (int) $who['id_member'];
	elseif (trim(BSAR_in($_POST, 't_member')) !== '')
		throw new BSAR_Failure('No member called "' . BSAR_in($_POST, 't_member') . '"');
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
	return array('rule' => (int) $rule['id_rule'], 'pass' => $pass, 'why' => $why, 'tests' => isset($ctx['tests']) ? $ctx['tests'] : array(), 'preview' => $preview, 'hooks' => $send ? BSAR_test_webhooks($rule, $ctx) : array(), 'has_hook' => in_array('webhook', array_column($preview, 'type'), true), 'capped' => BSAR_used_today((int) $rule['id_rule']) >= BSAR_rule_params($rule)['daily_limit']);
}

/** Re-shows the posted form after a validation error so nothing typed is lost. */
function BSAR_form_echo($id)
{
	$acts = array();
	foreach (isset($_POST['act']) && is_array($_POST['act']) ? array_slice($_POST['act'], 0, 5) : array() as $row)
		if (is_array($row) && !empty($row['type']) && is_string($row['type']))
		{
			$row = array_filter($row, 'is_scalar');
			$row['group'] = $row['type'] === 'add_group' ? (isset($row['group_add']) ? $row['group_add'] : 0) : ($row['type'] === 'remove_group' ? (isset($row['group_remove']) ? $row['group_remove'] : 0) : (isset($row['group_staff']) ? $row['group_staff'] : 0));
			$acts[] = $row;
		}
	$g = function ($k, $d = '') { return isset($_POST[$k]) && (is_scalar($_POST[$k]) || is_array($d)) ? $_POST[$k] : $d; };
	return array(
		'id_rule' => (int) $id,
		'rule_name' => (string) $g('rule_name'),
		'rule_desc' => (string) $g('rule_desc'),
		'trigger_type' => (string) $g('trigger', 'registration'),
		'delay_hours' => (int) $g('hours', 48),
		'action_delay' => (int) $g('action_delay', 0),
		'params' => array('daily_limit' => $g('daily_limit', 100), 'reply_count' => $g('reply_count', 25), 'like_count' => $g('like_count', 10), 'no_replies' => $g('no_replies', 0), 'milestone_posts' => $g('milestone_posts', 0), 'inactive_days' => $g('inactive_days', 0), 'freq' => $g('freq', 'weekly'), 'weekday' => $g('weekday', 1), 'monthday' => $g('monthday', 1), 'hour' => $g('hour', 9)),
		'conditions' => array('match' => $g('match', 'all'), 'boards' => (array) $g('c_boards', array()), 'exclude_boards' => (array) $g('c_exclude_boards', array()), 'groups_any' => (array) $g('c_groups_any', array()), 'groups_none' => (array) $g('c_groups_none', array()),
			'min_posts' => $g('c_min_posts', 0), 'max_posts' => $g('c_max_posts', 0), 'min_age' => $g('c_min_age', 0), 'max_age' => $g('c_max_age', 0), 'has_link' => $g('c_has_link', 0), 'whole_words' => $g('c_whole_words', 0), 'keywords' => (string) $g('c_keywords'), 'regex' => (string) $g('c_regex')),
		'actions' => $acts,
	);
}

/** One rule, or null. */
function BSAR_rule($id)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsar_rules WHERE id_rule = {int:id}', array('id' => (int) $id));
	$rule = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	return $rule ? $rule : null;
}

/** Adds a rule, switched off, and returns its ID. */
function BSAR_insert_rule($f)
{
	global $smcFunc;
	$first = BSAR_json($f['actions']);
	return (int) $smcFunc['db_insert']('', '{db_prefix}bsar_rules',
		array('rule_name' => 'string-80', 'rule_desc' => 'string-255', 'trigger_type' => 'string-32', 'params' => 'string', 'conditions' => 'string', 'actions' => 'string', 'action_delay' => 'int', 'delay_hours' => 'int',
			'action_type' => 'string-32', 'board_id' => 'int', 'target_id' => 'int', 'threshold' => 'int', 'action_text' => 'string', 'pm_subject' => 'string-100', 'sender_id' => 'int',
			'enabled' => 'int', 'activated_at' => 'int', 'topic_floor' => 'int', 'next_run' => 'int'),
		array($f['rule_name'], $f['rule_desc'], $f['trigger_type'], $f['params'], $f['conditions'], $f['actions'], (int) $f['action_delay'], (int) $f['delay_hours'],
			$first[0]['type'], 0, 0, 0, '', '', 0, 0, 0, 0, 0),
		array('id_rule'), 1);
}

/** Events that are still waiting belong to the rule as it was. */
function BSAR_drop_pending($id)
{
	global $smcFunc;
	$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_queue SET status = {string:skipped} WHERE id_rule = {int:id} AND status = {string:pending}', array('skipped' => 'skipped', 'id' => (int) $id, 'pending' => 'pending'));
}

function BSAR_check_idle($id)
{
	global $smcFunc;
	$r = $smcFunc['db_query']('', 'SELECT id_queue FROM {db_prefix}bsar_queue WHERE id_rule = {int:id} AND status IN ({array_string:busy}) LIMIT 1', array('id' => (int) $id, 'busy' => array('running', 'needs_review')));
	$busy = $smcFunc['db_num_rows']($r);
	$smcFunc['db_free_result']($r);
	if ($busy)
		throw new BSAR_Failure('This rule has jobs waiting for you on the Activity tab. Deal with those first');
}

/** Turns a rule on, from this moment. Checks senders and groups again first. */
function BSAR_enable($id)
{
	global $smcFunc;
	$old = BSAR_rule($id);
	if (!$old)
		throw new BSAR_Failure('Rule not found');
	if ($old['enabled'])
		return;
	if (!isset(BSAR_triggers()[$old['trigger_type']]))
		throw new BSAR_Failure('Trigger unavailable (companion mod not installed?)');
	$acts = BSAR_rule_actions($old);
	if (!$acts)
		throw new BSAR_Failure('Rule has no actions');
	foreach ($acts as $n => $a)
		BSAR_check_action($a, $n + 1);
	$now = time();
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bsar_rules
		SET enabled = {int:yes}, activated_at = {int:now}, topic_floor = {int:floor}, next_run = {int:next}
		WHERE id_rule = {int:id}',
		array('yes' => 1, 'now' => $now, 'floor' => BSAR_log_top('topics', 'id_topic'), 'next' => $old['trigger_type'] === 'scheduled' ? BSAR_next_run(BSAR_rule_params($old), $now) : 0, 'id' => (int) $id)
	);
	BSAR_drop_pending($id);
	// Reports and warnings are read in order: start from now rather than from the beginning of the log.
	$start = $old['trigger_type'] === 'post_reported' ? BSAR_log_top('log_reported', 'id_report') : ($old['trigger_type'] === 'warning_issued' ? BSAR_log_top('log_comments', 'id_comment') : 0);
	BSAR_scan_set($id, $start);
}

/** Live checks on a stored action: its sender still has an active account, its group is still safe. */
function BSAR_check_action($a, $n)
{
	if ($a['type'] === 'add_group' && !BSAR_safe_group($a['group']))
		throw new BSAR_Failure('Action ' . $n . ': that group has permissions, board access or moderators, so a rule can\'t hand it out');
	if (in_array($a['type'], array('send_pm', 'post_reply', 'post_topic'), true) || ($a['type'] === 'notify_staff' && isset($a['method']) && $a['method'] === 'pm'))
	{
		$s = BSAR_member(isset($a['sender']) ? $a['sender'] : 0);
		if (!$s || (int) $s['is_activated'] !== 1)
			throw new BSAR_Failure('Action ' . $n . ': the sender doesn\'t have an active account');
	}
}

/** Rules as a file. Webhook secrets stay here. */
function BSAR_export($ids)
{
	global $smcFunc, $mbname;
	$r = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsar_rules' . ($ids ? ' WHERE id_rule IN ({array_int:ids})' : '') . ' ORDER BY id_rule', array('ids' => $ids));
	$out = array('format' => 'boredskull-automation-rules', 'version' => BSAR_VERSION, 'rules' => array());
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$acts = BSAR_rule_actions($row);
		foreach ($acts as $k => $a)
			unset($acts[$k]['secret']);
		$out['rules'][] = array('name' => BSAR_plain($row['rule_name']), 'description' => BSAR_plain($row['rule_desc']), 'trigger' => $row['trigger_type'], 'params' => BSAR_rule_params($row), 'conditions' => BSAR_rule_conditions($row), 'actions' => $acts, 'delay' => (int) $row['action_delay'], 'hours' => (int) $row['delay_hours']);
	}
	$smcFunc['db_free_result']($r);
	while (ob_get_level() > 0)
		@ob_end_clean();
	header('Content-Type: application/json; charset=UTF-8');
	header('X-Content-Type-Options: nosniff');
	header('Content-Disposition: attachment; filename="automation-rules-' . date('Y-m-d') . '.json"');
	echo json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	exit;
}

/** Adds the rules in a file, all switched off. Returns how many. Each goes through the same checks as the form. */
function BSAR_import($json)
{
	global $user_info;
	$j = json_decode((string) $json, true);
	if (!is_array($j) || !isset($j['format'], $j['rules']) || $j['format'] !== 'boredskull-automation-rules' || !is_array($j['rules']))
		throw new BSAR_Failure('That isn\'t a file of Automation Rules');
	if (count($j['rules']) > 100)
		throw new BSAR_Failure('Up to 100 rules at a time');
	$ready = array();
	foreach (array_values($j['rules']) as $n => $rule)
	{
		$rule = is_array($rule) ? $rule : array();
		$c = isset($rule['conditions']) && is_array($rule['conditions']) ? $rule['conditions'] : array();
		$in = (isset($rule['params']) && is_array($rule['params']) ? $rule['params'] : array())
			+ array('rule_name' => BSAR_in($rule, 'name'), 'rule_desc' => BSAR_in($rule, 'description'), 'trigger' => BSAR_in($rule, 'trigger'), 'action_delay' => BSAR_in($rule, 'delay', 0), 'hours' => BSAR_in($rule, 'hours', 48), 'match' => BSAR_in($c, 'match'), 'act' => array());
		foreach (array('boards', 'exclude_boards', 'groups_any', 'groups_none', 'min_posts', 'max_posts', 'min_age', 'max_age', 'keywords', 'whole_words', 'has_link', 'regex') as $k)
			if (isset($c[$k]))
				$in['c_' . $k] = $c[$k];
		foreach (isset($rule['actions']) && is_array($rule['actions']) ? $rule['actions'] : array() as $a)
			if (is_array($a))
			{
				$g = BSAR_in($a, 'group', 0);
				// A sender who doesn't exist on this forum becomes the administrator who is importing.
				if (isset($a['sender']) && !BSAR_find_member(BSAR_in($a, 'sender')))
					$a['sender'] = $user_info['id'];
				$in['act'][] = array('group_add' => $g, 'group_remove' => $g, 'group_staff' => $g) + $a;
			}
		try
		{
			$ready[] = BSAR_build_rule($in);
		}
		catch (BSAR_Failure $e)
		{
			throw new BSAR_Failure('Rule ' . ($n + 1) . ' in the file (' . $in['rule_name'] . '): ' . $e->getMessage());
		}
	}
	if (!$ready)
		throw new BSAR_Failure('There are no rules in that file');
	foreach ($ready as $f)
		BSAR_insert_rule($f);
	return count($ready);
}

/** Sends only the webhooks of a rule, for the member, topic or post being tested. */
function BSAR_test_webhooks($rule, $ctx)
{
	$out = array();
	foreach (BSAR_rule_actions($rule) as $n => $a)
		if ($a['type'] === 'webhook')
		{
			try
			{
				BSAR_act_webhook($rule, $a, $ctx);
				$out[$n + 1] = true;
			}
			catch (Throwable $e)
			{
				$out[$n + 1] = $e->getMessage();
			}
		}
	return $out;
}

function BSAR_admin_page()
{
	global $context, $txt, $smcFunc, $user_info;
	isAllowedTo('admin_forum');
	validateSession();
	loadLanguage('BSAutomation');
	loadTemplate('BSAutomation');
	$tabs = array('rules', 'edit', 'test', 'activity');
	$tab = isset($_GET['tab']) && in_array($_GET['tab'], $tabs, true) ? $_GET['tab'] : (!empty($_GET['edit']) || !empty($_GET['preset']) ? 'edit' : 'rules');
	$context['bsar_tab'] = $tab;
	$context['bsar_tabs'] = $tabs;
	$context['sub_template'] = 'bsar_admin';
	$context['page_title'] = $txt['bsar_title'];
	$context['bsar_error'] = '';
	$context['bsar_edit'] = array();
	$context['bsar_triggers'] = BSAR_triggers();
	loadCSSFile('bsautomation.css', array('default_theme' => true, 'minimize' => false), 'bsar_css');
	$url = 'action=admin;area=modsettings;sa=bsautomation';

	if ($_SERVER['REQUEST_METHOD'] === 'POST')
	{
		checkSession('post');
		$op = '';
		foreach (array('save_on', 'save', 'enable', 'disable', 'delete', 'copy', 'export', 'import', 'run', 'review_queue', 'retry_queue', 'dryrun', 'send_hooks') as $k)
			if (isset($_POST[$k]))
			{
				$op = $k;
				break;
			}
		$id = max(0, (int) BSAR_in($_POST, $op, 0));
		$done = $tab === 'edit' ? 'rules' : $tab;
		$said = 'saved';
		try
		{
			switch ($op)
			{
				case 'save':
				case 'save_on':
					$f = BSAR_build_rule($_POST);
					if ($id)
					{
						if (!BSAR_rule($id))
							throw new BSAR_Failure('Rule not found');
						BSAR_check_idle($id);
						$first = BSAR_json($f['actions']);
						$smcFunc['db_query']('', '
							UPDATE {db_prefix}bsar_rules
							SET rule_name = {string:rule_name}, rule_desc = {string:rule_desc}, trigger_type = {string:trigger_type},
								params = {string:params}, conditions = {string:conditions}, actions = {string:actions},
								action_delay = {int:action_delay}, delay_hours = {int:delay_hours}, next_run = {int:zero}, enabled = {int:zero},
								action_type = {string:action_type}, board_id = {int:zero}, target_id = {int:zero}, threshold = {int:zero},
								action_text = {string:empty}, pm_subject = {string:empty}, sender_id = {int:zero}
							WHERE id_rule = {int:id}',
							$f + array('action_type' => $first[0]['type'], 'id' => $id, 'zero' => 0, 'empty' => '')
						);
						BSAR_drop_pending($id);
					}
					else
						$id = BSAR_insert_rule($f);
					if ($op === 'save_on')
						BSAR_enable($id);
					$said = $op === 'save_on' ? 'on' : 'off';
					break;
				case 'enable':
					BSAR_enable($id);
					$said = 'on';
					break;
				case 'disable':
					$smcFunc['db_query']('', 'UPDATE {db_prefix}bsar_rules SET enabled = {int:no} WHERE id_rule = {int:id}', array('no' => 0, 'id' => $id));
					BSAR_drop_pending($id);
					$said = 'off';
					break;
				case 'delete':
					BSAR_check_idle($id);
					foreach (array('bsar_scan', 'bsar_queue', 'bsar_rules') as $table)
						$smcFunc['db_query']('', 'DELETE FROM {db_prefix}' . $table . ' WHERE id_rule = {int:id}', array('id' => $id));
					$said = 'deleted';
					break;
				case 'copy':
					$old = BSAR_rule($id);
					if (!$old)
						throw new BSAR_Failure('Rule not found');
					$new = $old;
					$new['rule_name'] = $smcFunc['substr']($old['rule_name'], 0, 70) . ' ' . $txt['bsar_copy_suffix'];
					$new['conditions'] = $smcFunc['json_encode'](BSAR_rule_conditions($old));
					$new['actions'] = $smcFunc['json_encode'](BSAR_rule_actions($old));
					redirectexit($url . ';edit=' . BSAR_insert_rule($new) . ';done=copied');
					break;
				case 'export':
					BSAR_export($id ? array($id) : array());
					break;
				case 'import':
					$file = isset($_FILES['rules_file']['tmp_name']) && is_string($_FILES['rules_file']['tmp_name']) && is_uploaded_file($_FILES['rules_file']['tmp_name']) ? (string) file_get_contents($_FILES['rules_file']['tmp_name'], false, null, 0, 1048576) : '';
					BSAR_import($file);
					$said = 'imported';
					break;
				case 'run':
					BSAR_scan();
					BSAR_run(200);
					$said = 'ran';
					break;
				case 'review_queue':
				case 'retry_queue':
					$r = $smcFunc['db_query']('', 'SELECT q.*, r.enabled FROM {db_prefix}bsar_queue AS q INNER JOIN {db_prefix}bsar_rules AS r ON (r.id_rule = q.id_rule) WHERE q.id_queue = {int:id} AND q.status = {string:review}', array('id' => $id, 'review' => 'needs_review'));
					$job = $smcFunc['db_fetch_assoc']($r);
					$smcFunc['db_free_result']($r);
					if (!$job)
						throw new BSAR_Failure('That job is no longer waiting');
					$again = $op === 'retry_queue';
					if ($again && !$job['enabled'])
						throw new BSAR_Failure('Turn the rule on first');
					if ($again && !isset(BSAR_json($job['payload'])['from']))
						throw new BSAR_Failure('This job was interrupted, so nobody knows how far it got');
					$smcFunc['db_query']('', '
						UPDATE {db_prefix}bsar_queue
						SET status = {string:to}' . ($again ? ', started_at = {int:zero}, available_at = {int:zero}' : '') . '
						WHERE id_queue = {int:id}
							AND status = {string:review}',
						array('to' => $again ? 'pending' : 'reviewed', 'zero' => 0, 'id' => $id, 'review' => 'needs_review')
					);
					BSAR_log($job['id_rule'], $job['event_key'], $again ? 'pending' : 'reviewed', ($again ? 'Try again: ' : 'Marked as dealt with: ') . BSAR_plain(un_htmlspecialchars($user_info['name'])));
					$said = $again ? 'retry' : 'reviewed';
					break;
				case 'dryrun':
				case 'send_hooks':
					$tab = $context['bsar_tab'] = 'test';
					$rule = BSAR_rule((int) BSAR_in($_POST, 'dryrun_rule', 0));
					if (!$rule)
						throw new BSAR_Failure('Rule not found');
					$context['bsar_dry'] = BSAR_dry_run($rule, $op === 'send_hooks');
					break;
			}
			if ($op !== '' && $op !== 'dryrun' && $op !== 'send_hooks')
			{
				BSAR_refresh_live();
				redirectexit($url . ';tab=' . $done . ';done=' . $said);
			}
		}
		catch (Throwable $e)
		{
			$context['bsar_error'] = $e instanceof BSAR_Failure ? $e->getMessage() : $txt['bsar_invalid'];
			if (!($e instanceof BSAR_Failure))
				log_error('Automation Rules: ' . $e->getMessage(), 'general', $e->getFile(), $e->getLine());
			if ($op === 'save' || $op === 'save_on')
			{
				$tab = $context['bsar_tab'] = 'edit';
				$context['bsar_edit'] = BSAR_form_echo($id);
			}
			BSAR_refresh_live();
		}
	}
	BSAR_admin_load($tab);
}

function BSAR_load_boards()
{
	global $context, $smcFunc;
	$req = $smcFunc['db_query']('', 'SELECT id_board, name FROM {db_prefix}boards ORDER BY board_order', array());
	$context['bsar_boards'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
		$context['bsar_boards'][(int) $r['id_board']] = $r['name'];
	$smcFunc['db_free_result']($req);
}

function BSAR_load_groups($choices)
{
	global $context, $smcFunc, $txt;
	$req = $smcFunc['db_query']('', 'SELECT id_group, group_name, min_posts, group_type FROM {db_prefix}membergroups ORDER BY min_posts, group_name', array());
	$context['bsar_all_groups'] = array(0 => $txt['bsar_regular_members']);
	$context['bsar_groups'] = $context['bsar_removable_groups'] = $context['bsar_staff_groups'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
	{
		$gid = (int) $r['id_group'];
		$context['bsar_all_groups'][$gid] = $r['group_name'];
		if ((int) $r['min_posts'] !== -1)
			continue;
		$context['bsar_staff_groups'][$gid] = $r['group_name'];
		if ($gid > 3 && (int) $r['group_type'] !== 1)
			$context['bsar_removable_groups'][$gid] = $r['group_name'];
	}
	$smcFunc['db_free_result']($req);
	if ($choices)
		$context['bsar_groups'] = array_intersect_key($context['bsar_removable_groups'], array_flip(BSAR_safe_groups(array_keys($context['bsar_removable_groups']))));
}

/** Loads what the open tab shows. */
function BSAR_admin_load($tab)
{
	global $context, $smcFunc, $txt, $user_info;

	$req = $smcFunc['db_query']('', 'SELECT * FROM {db_prefix}bsar_rules ORDER BY enabled DESC, id_rule DESC LIMIT 500', array());
	$context['bsar_rules'] = array();
	while ($r = $smcFunc['db_fetch_assoc']($req))
	{
		$r['c'] = BSAR_rule_conditions($r);
		$r['a'] = BSAR_rule_actions($r);
		$r['p'] = BSAR_rule_params($r);
		$context['bsar_rules'][(int) $r['id_rule']] = $r;
	}
	$smcFunc['db_free_result']($req);

	// How many jobs need somebody to look at them. Shown on every tab.
	$req = $smcFunc['db_query']('', 'SELECT COUNT(*) AS total FROM {db_prefix}bsar_queue WHERE status = {string:review}', array('review' => 'needs_review'));
	$context['bsar_waiting'] = (int) $smcFunc['db_fetch_assoc']($req)['total'];
	$smcFunc['db_free_result']($req);

	if ($tab === 'rules')
	{
		BSAR_load_boards();
		BSAR_load_groups(false);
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
	}
	elseif ($tab === 'edit')
	{
		BSAR_load_boards();
		BSAR_load_groups(true);
		$e = $context['bsar_edit'];
		if (!$e && !empty($_GET['edit']) && isset($context['bsar_rules'][(int) $_GET['edit']]))
		{
			$r = $context['bsar_rules'][(int) $_GET['edit']];
			$e = array_merge($r, array('params' => $r['p'], 'conditions' => $r['c'], 'actions' => $r['a']));
		}
		elseif (!$e && !empty($_GET['preset']) && is_string($_GET['preset']))
		{
			$presets = BSAR_presets();
			$key = $_GET['preset'];
			if (isset($presets[$key]))
				$e = array_merge(array('id_rule' => 0, 'rule_name' => $txt['bsar_preset_' . $key], 'rule_desc' => $txt['bsar_preset_' . $key . '_desc']), $presets[$key]);
		}
		if ($e)
		{
			$e['params'] = BSAR_rule_params(array('params' => isset($e['params']) ? $e['params'] : array()));
			$e['conditions'] = BSAR_rule_conditions(array('conditions' => isset($e['conditions']) ? $e['conditions'] : array()));
			$e['actions'] = isset($e['actions']) && is_array($e['actions']) ? array_slice(array_values($e['actions']), 0, 5) : array();
		}
		$context['bsar_edit'] = $e;
		// Senders are stored by ID and shown by name.
		$context['bsar_sender_default'] = un_htmlspecialchars($user_info['name']);
		$ids = array();
		foreach ($e ? $e['actions'] : array() as $a)
			if (isset($a['sender']) && is_scalar($a['sender']) && ctype_digit((string) $a['sender']))
				$ids[] = (int) $a['sender'];
		$context['bsar_senders'] = array();
		if ($ids)
		{
			$req = $smcFunc['db_query']('', 'SELECT id_member, real_name FROM {db_prefix}members WHERE id_member IN ({array_int:ids})', array('ids' => array_unique($ids)));
			while ($r = $smcFunc['db_fetch_assoc']($req))
				$context['bsar_senders'][(int) $r['id_member']] = un_htmlspecialchars($r['real_name']);
			$smcFunc['db_free_result']($req);
		}
	}
	elseif ($tab === 'activity')
	{
		$only = isset($_GET['rule']) ? (int) $_GET['rule'] : 0;
		$context['bsar_only'] = $only;
		$req = $smcFunc['db_query']('', 'SELECT id_rule, event_key, status, note, logged_at FROM {db_prefix}bsar_log' . ($only ? ' WHERE id_rule = {int:rule}' : '') . ' ORDER BY ' . ($only ? 'logged_at DESC, id_log DESC' : 'id_log DESC') . ' LIMIT 50', array('rule' => $only));
		$context['bsar_logs'] = array();
		while ($r = $smcFunc['db_fetch_assoc']($req))
			$context['bsar_logs'][] = $r;
		$smcFunc['db_free_result']($req);

		$req = $smcFunc['db_query']('', 'SELECT status, COUNT(*) AS total FROM {db_prefix}bsar_queue GROUP BY status', array());
		$context['bsar_counts'] = array();
		while ($r = $smcFunc['db_fetch_assoc']($req))
			$context['bsar_counts'][$r['status']] = (int) $r['total'];
		$smcFunc['db_free_result']($req);

		$req = $smcFunc['db_query']('', 'SELECT id_queue, id_rule, event_key, payload FROM {db_prefix}bsar_queue WHERE status = {string:review} ORDER BY id_queue DESC LIMIT 30', array('review' => 'needs_review'));
		$context['bsar_reviews'] = array();
		while ($r = $smcFunc['db_fetch_assoc']($req))
		{
			$p = BSAR_json($r['payload']);
			$r['from'] = isset($p['from']) ? (int) $p['from'] + 1 : 0;
			$r['note'] = '';
			$context['bsar_reviews'][$r['id_rule'] . '|' . $r['event_key']] = $r;
		}
		$smcFunc['db_free_result']($req);
		// What the log said about each of them.
		if ($context['bsar_reviews'])
		{
			$req = $smcFunc['db_query']('', 'SELECT id_rule, event_key, note FROM {db_prefix}bsar_log WHERE id_rule IN ({array_int:rules}) AND event_key IN ({array_string:keys}) AND status = {string:review} ORDER BY id_log', array('rules' => array_column($context['bsar_reviews'], 'id_rule'), 'keys' => array_column($context['bsar_reviews'], 'event_key'), 'review' => 'needs_review'));
			while ($r = $smcFunc['db_fetch_assoc']($req))
				if (isset($context['bsar_reviews'][$r['id_rule'] . '|' . $r['event_key']]))
					$context['bsar_reviews'][$r['id_rule'] . '|' . $r['event_key']]['note'] = $r['note'];
			$smcFunc['db_free_result']($req);
		}
	}
}
