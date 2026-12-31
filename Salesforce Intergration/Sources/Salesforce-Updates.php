<?php
/**
 * Salesforce Integration: bringing updates back from Salesforce.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce-Api.php');

/**
 * Looks for changes, no more often than an admin has asked for.
 */
function bssf_check_updates()
{
	global $modSettings;

	if (($modSettings['bssf_next_cases'] ?? 0) <= time())
	{
		updateSettings(array('bssf_next_cases' => (string) (time() + 60 * max(5, (int) ($modSettings['bssf_case_minutes'] ?? 15)) - 30)));
		bssf_check_cases();
	}

	if (($modSettings['bssf_next_people'] ?? 0) <= time() && bssf_status() === 'ready')
	{
		updateSettings(array('bssf_next_people' => (string) (time() + 3570)));
		bssf_check_people();
	}
}

/**
 * Checks up to 500 cases, starting with those checked longest ago. A closed
 * case is checked for another 30 days, in case it's opened again.
 */
function bssf_check_cases()
{
	global $modSettings;

	$cases = bssf_rows('
		SELECT l.*, t.id_board, m.subject, t.id_member_started
		FROM {db_prefix}bssf_links AS l
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = l.local_id)
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
		WHERE l.kind = {string:kind}
			AND l.state = {int:fine}
			AND l.sf_id != {string:blank}
			AND (l.extra != {string:closed} OR l.synced > {int:month})
		ORDER BY l.checked
		LIMIT {int:limit}',
		array(
			'kind' => 'case',
			'fine' => 0,
			'blank' => '',
			'closed' => 'closed',
			'month' => time() - 2592000,
			'limit' => 500,
		)
	);

	foreach (array_chunk($cases, 100) as $some)
	{
		$now = time();
		$ids = implode(',', array_map('bssf_quote', array_column($some, 'sf_id')));
		$answer = bssf_query('SELECT Id, CaseNumber, Status, IsClosed FROM Case WHERE Id IN (' . $ids . ')');
		if (!$answer['ok'])
			return;
		$records = array_column($answer['data'], null, 'Id');

		$comments = array();
		if (!empty($modSettings['bssf_post_comments']))
		{
			// A few minutes' overlap, so nothing falls between two checks.
			$since = $now;
			foreach ($some as $case)
				$since = min($since, max((int) $case['checked'], (int) $case['synced']) - 600);

			$answer = bssf_query('SELECT Id, ParentId, CommentBody FROM CaseComment WHERE ParentId IN (' . $ids . ') AND IsPublished = true AND CreatedDate >= ' . gmdate('Y-m-d\TH:i:s\Z', $since) . ' ORDER BY CreatedDate ASC');
			if (!$answer['ok'])
				return;
			$comments = bssf_new_comments($answer['data']);
		}

		foreach ($some as $case)
		{
			$id = (int) $case['local_id'];
			if (!isset($records[$case['sf_id']]))
			{
				bssf_save_link('case', $id, array('state' => 2, 'checked' => $now), true);
				continue;
			}

			foreach ($comments[$case['sf_id']] ?? array() as $comment)
			{
				$msg = bssf_post_reply($case, (string) $comment['CommentBody']);
				if ($msg)
					bssf_save_link('comment', $msg, array('object' => 'CaseComment', 'sf_id' => $comment['Id'], 'synced' => $now), false);
			}

			bssf_case_changed($case, $records[$case['sf_id']], $now);
		}
	}
}

/**
 * Leaves out the comments that came from the forum or are on it already.
 *
 * @param array $comments Records from Salesforce
 * @return array The rest, by case
 */
function bssf_new_comments($comments)
{
	$new = array();
	foreach (array_chunk($comments, 200) as $some)
	{
		$known = array_column(bssf_rows('
			SELECT sf_id
			FROM {db_prefix}bssf_links
			WHERE sf_id IN ({array_string:ids})',
			array(
				'ids' => array_column($some, 'Id'),
			)
		), 'sf_id', 'sf_id');
		foreach ($some as $comment)
			if (!isset($known[$comment['Id']]) && trim((string) $comment['CommentBody']) !== '')
				$new[$comment['ParentId']][] = $comment;
	}

	return $new;
}

/**
 * Acts on a case's new status.
 *
 * @param array $case The link, with its topic
 * @param array $record The case in Salesforce
 * @param int $now When it was read
 */
function bssf_case_changed($case, $record, $now)
{
	global $modSettings, $smcFunc, $txt;

	$topic = (int) $case['local_id'];
	$status = bssf_cut($record['Status'], 80);
	$closed = !empty($record['IsClosed']);
	$was_closed = $case['extra'] === 'closed';

	bssf_save_link('case', $topic, array('label' => (string) $record['CaseNumber'], 'status' => $status, 'checked' => $now, 'extra' => $closed ? 'closed' : '')
		+ ($closed !== $was_closed ? array('synced' => $now) : array()), true);

	if ($status === $case['status'] && $closed === $was_closed)
		return;

	// The first status is only the one it started with.
	if ($case['status'] === '' && !$closed)
		return;

	bssf_log('status', bssf_plain($case['subject']) . ': ' . $status);
	if (!empty($modSettings['bssf_post_status']))
		bssf_post_reply($case, sprintf($txt['bssf_status_reply'], $status));

	if (!empty($modSettings['bssf_lock_closed']) && $closed !== $was_closed)
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}topics
			SET locked = {int:locked}
			WHERE id_topic = {int:topic}
				AND locked = {int:was}',
			array(
				'locked' => $closed ? 1 : 0,
				'topic' => $topic,
				'was' => $closed ? 0 : 1,
			)
		);

	call_integration_hook('integrate_bssf_case_status', array($topic, $status, $closed, $case['status']));
	if ($closed && !$was_closed)
		bssf_emit('bssf_case_closed', $topic . ':' . $now, array('member' => (int) $case['id_member_started'], 'topic' => $topic, 'board' => (int) $case['id_board']));
}

/**
 * Who posts what comes back: a member, or just a name.
 *
 * @return array id, name and email
 */
function bssf_poster()
{
	global $modSettings, $smcFunc, $txt;
	static $poster = null;

	if ($poster !== null)
		return $poster;

	$name = trim($modSettings['bssf_poster'] ?? '');
	$poster = array('id' => 0, 'name' => $name === '' ? $txt['bssf_poster_default'] : $smcFunc['htmlspecialchars'](bssf_plain($name), ENT_QUOTES), 'email' => '');
	if ($name !== '')
		foreach (bssf_rows('
			SELECT id_member, real_name, email_address
			FROM {db_prefix}members
			WHERE member_name = {string:name}
				AND is_activated = {int:active}',
			array(
				'name' => $name,
				'active' => 1,
			)
		) as $row)
			$poster = array('id' => (int) $row['id_member'], 'name' => $row['real_name'], 'email' => $row['email_address']);

	return $poster;
}

/**
 * Posts a reply to a case's topic.
 *
 * @param array $case The link, with its topic
 * @param string $text Plain text
 * @return int The message, or 0
 */
function bssf_post_reply($case, $text)
{
	global $bssf_inbound, $smcFunc, $sourcedir, $user_info;

	// SMF's posting code needs this when a scheduled task is running.
	require_once($sourcedir . '/Logging.php');
	require_once($sourcedir . '/Subs-Post.php');

	// It wants to know who's posting, and a task isn't anyone.
	$poster = bssf_poster();
	$user_info = (array) $user_info + array('name' => $poster['name']);
	$body = $smcFunc['htmlspecialchars']($text, ENT_QUOTES);
	preparsecode($body);

	$message = array('subject' => $smcFunc['substr']('Re: ' . $case['subject'], 0, 100), 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => false, 'approved' => true);
	$topic = array('id' => (int) $case['local_id'], 'board' => (int) $case['id_board'], 'is_approved' => true, 'mark_as_read' => false);
	$author = array('id' => $poster['id'], 'name' => $poster['name'], 'email' => $poster['email'], 'ip' => '127.0.0.1', 'update_post_count' => false);

	// Don't send it straight back.
	$bssf_inbound = true;
	$posted = createPost($message, $topic, $author);
	$bssf_inbound = false;

	return $posted ? (int) $message['id'] : 0;
}

/**
 * The membergroups that can be given out by a rule: no post groups, no
 * protected ones, and nothing with admin or moderating power.
 *
 * @return array Names by id
 */
function bssf_safe_groups()
{
	$groups = array();
	foreach (bssf_rows('
		SELECT mg.id_group, mg.group_name
		FROM {db_prefix}membergroups AS mg
			LEFT JOIN {db_prefix}permissions AS p ON (p.id_group = mg.id_group AND p.add_deny = {int:allowed} AND p.permission IN ({array_string:power}))
		WHERE mg.min_posts = {int:no_posts}
			AND mg.id_group NOT IN ({array_int:never})
			AND mg.group_type != {int:protected}
			AND p.id_group IS NULL
		ORDER BY mg.group_name',
		array(
			'allowed' => 1,
			'power' => array('admin_forum', 'manage_permissions', 'manage_membergroups', 'manage_bans', 'moderate_forum', 'manage_boards', 'bssf_manage'),
			'no_posts' => -1,
			'never' => array(1, 2, 3),
			'protected' => 1,
		)
	) as $row)
		$groups[(int) $row['id_group']] = $row['group_name'];

	return $groups;
}

/**
 * The membergroup rules.
 *
 * @return array Account values, in lower case, each with its groups
 */
function bssf_group_rules()
{
	global $modSettings;

	$rules = array();
	$saved = json_decode($modSettings['bssf_group_rules'] ?? '', true);
	foreach (is_array($saved) ? $saved : array() as $rule)
		$rules[mb_strtolower($rule['value'], 'UTF-8')][] = (int) $rule['group'];

	return $rules;
}

/**
 * The Salesforce details that go on profiles.
 *
 * @param string $object Contact or Lead
 * @return array Lines of field, label and type
 */
function bssf_profile_fields($object)
{
	global $modSettings;

	$saved = json_decode($modSettings['bssf_profile_fields'] ?? '', true);

	return isset($saved['object'], $saved['fields']) && $saved['object'] === $object ? $saved['fields'] : array();
}

/**
 * Reads members' records once an hour. It gives them the groups their accounts
 * call for, takes back the ones it gave that no longer apply, and keeps a copy
 * of the details for their profiles. Other groups are never touched.
 */
function bssf_check_people()
{
	global $modSettings, $smcFunc;

	$object = $modSettings['bssf_member_object'] ?? '';
	$rules = $object === 'Contact' ? bssf_group_rules() : array();
	$shown = bssf_profile_fields($object);
	$safe = bssf_safe_groups();
	$field = $modSettings['bssf_group_field'] ?? 'Type';
	$members = bssf_rows('
		SELECT l.local_id, l.sf_id, l.extra, l.object
		FROM {db_prefix}bssf_links AS l
			INNER JOIN {db_prefix}members AS mem ON (mem.id_member = l.local_id)
		WHERE l.kind = {string:kind}
			AND l.sf_id != {string:blank}
			AND (l.extra != {string:blank}' . ($rules || $shown ? ' OR l.object = {string:object}' : '') . ')
		ORDER BY l.checked
		LIMIT {int:limit}',
		array(
			'kind' => 'member',
			'blank' => '',
			'object' => $object,
			'limit' => 1000,
		)
	);

	$wants = array_column($shown, 'field');
	if ($rules)
		$wants[] = 'Account.' . $field;
	$wants = array_unique(array_merge(array('Id'), $wants));

	foreach (array_chunk($members, 100) as $some)
	{
		$found = array();
		if ($rules || $shown)
		{
			$answer = bssf_query('SELECT ' . implode(', ', $wants) . ' FROM ' . $object . ' WHERE Id IN (' . implode(',', array_map('bssf_quote', array_column($some, 'sf_id'))) . ')');
			if (!$answer['ok'])
				return;
			$found = array_column($answer['data'], null, 'Id');
		}

		$details = $ids = array();
		foreach ($some as $member)
		{
			$id = $ids[] = (int) $member['local_id'];
			$record = $found[$member['sf_id']] ?? array();
			$value = mb_strtolower(trim((string) ($record['Account'][$field] ?? '')), 'UTF-8');
			$wanted = $value === '' ? array() : array_intersect($rules[$value] ?? array(), array_keys($safe));
			$given = array_map('intval', array_filter(explode(',', $member['extra'])));

			$added = bssf_change_groups($id, array_diff($wanted, $given), array_diff($given, $wanted));
			$keep = array_merge(array_intersect($given, $wanted), $added);
			bssf_save_link('member', $id, array('checked' => time(), 'extra' => implode(',', $keep)), true);

			$values = array();
			foreach ($shown as $line)
			{
				$parts = explode('.', $line['field']);
				$one = isset($parts[1]) ? ($record[$parts[0]][$parts[1]] ?? null) : ($record[$parts[0]] ?? null);
				if (is_scalar($one) && $one !== '')
					$values[$line['field']] = is_bool($one) ? (int) $one : bssf_cut($one, 500);
			}
			if ($values)
				$details[] = array($id, json_encode($values), time());
		}

		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_details
			WHERE id_member IN ({array_int:ids})',
			array(
				'ids' => $ids,
			)
		);
		if ($details)
			$smcFunc['db_insert']('insert', '{db_prefix}bssf_details',
				array('id_member' => 'int', 'details' => 'string', 'updated' => 'int'),
				$details,
				array('id_member')
			);
	}
}

/**
 * Adds a member's Salesforce details to their profile.
 *
 * @param int $id The member
 */
function bssf_show_details($id)
{
	global $context, $modSettings, $smcFunc, $txt;

	$fields = bssf_profile_fields($modSettings['bssf_member_object'] ?? '');
	$rows = $fields ? bssf_rows('
		SELECT details
		FROM {db_prefix}bssf_details
		WHERE id_member = {int:member}',
		array(
			'member' => $id,
		)
	) : array();
	if (!$rows)
		return;

	$values = json_decode($rows[0]['details'], true);
	foreach ($fields as $line)
		if (isset($values[$line['field']]))
		{
			$value = (string) $values[$line['field']];
			if ($line['type'] === 'boolean')
				$value = $txt[$value ? 'yes' : 'no'];
			elseif ($line['type'] === 'date' && strtotime($value . ' UTC'))
				$value = timeformat(strtotime($value . ' UTC'), get_date_or_time_format('date'), 'UTC');
			elseif ($line['type'] === 'datetime' && strtotime($value))
				$value = timeformat(strtotime($value));
			else
				$value = nl2br($smcFunc['htmlspecialchars']($value, ENT_QUOTES), false);
			$context['custom_fields'][] = array(
				'name' => $smcFunc['htmlspecialchars']($line['label'], ENT_QUOTES),
				'desc' => '',
				'type' => 'text',
				'input_html' => '',
				'output_html' => $value,
				'placement' => 0,
				'colname' => 'bssf_' . strtolower(str_replace('.', '_', $line['field'])),
				'value' => $value,
				'show_reg' => 0,
			);
		}
}

/**
 * Changes a member's additional groups.
 *
 * @param int $id The member
 * @param array $add Groups to give
 * @param array $remove Groups to take back
 * @return array The groups that were given. Ones they had already aren't
 */
function bssf_change_groups($id, $add, $remove)
{
	if (!$add && !$remove)
		return array();

	$rows = bssf_rows('
		SELECT id_group, additional_groups, real_name
		FROM {db_prefix}members
		WHERE id_member = {int:member}',
		array(
			'member' => $id,
		)
	);
	if (!$rows)
		return array();

	$has = array_map('intval', array_filter(explode(',', $rows[0]['additional_groups'])));
	$added = array_values(array_diff($add, $has, array((int) $rows[0]['id_group'])));
	$now = array_unique(array_merge(array_diff($has, $remove), $added));
	sort($now);
	if (array_diff($now, $has) || array_diff($has, $now))
	{
		updateMemberData($id, array('additional_groups' => implode(',', $now)));
		updateSettings(array('settings_updated' => time()));
		bssf_log('groups', bssf_plain($rows[0]['real_name']) . ': +' . count($added) . ' -' . count(array_diff($has, $now)));
	}

	return $added;
}
