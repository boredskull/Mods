<?php
/**
 * Mentions Expanded
 *
 * Finding mentions when a post is made or edited, and queueing the
 * notifications.
 *
 * @package MentionsExpanded
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.3.0
 */

if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/MentionsExpanded.php');

/**
 * Remove quoted, code and nobbc content so quoting someone's @everyone doesn't
 * re-fire it.
 */
function mex_clean_body($body)
{
	$body = preg_replace('~\[code(?:=[^\]]*)?\].*?\[/code\]~is', ' ', $body);
	$body = preg_replace('~\[nobbc\].*?\[/nobbc\]~is', ' ', $body);
	$body = preg_replace('~\[member=\d+\].*?\[/member\]~is', ' ', $body);

	// Strip quotes from the inside out to cope with nesting.
	$i = 0;
	do
	{
		$previous = $body;
		$body = preg_replace('~\[quote(?:[\s=][^\]]*)?\](?:(?!\[quote).)*?\[/quote\]~is', ' ', $body);
		$i++;
	}
	while ($body !== null && $body !== $previous && $i < 25);

	return (string) $body;
}

/**
 * Does the (already htmlspecialchar'd) body contain @token as a whole word?
 */
function mex_has_token($body, $token)
{
	return preg_match(mex_token_pattern($token), $body) === 1;
}

/**
 * Regex matching @token as a whole word.
 */
function mex_token_pattern($token)
{
	return '~(?:^|(?<=[\s>\]\(;,]))@' . preg_quote($token, '~') . '(?=$|[\s.,!?;:\)\[\]<&\'"])~iu';
}

/**
 * Work out which expanded targets a post contains.
 *
 * @return string[] Any of 'everyone', 'here', and 'g' plus each group's ID
 */
function mex_find_targets($body)
{
	global $modSettings;

	if (strpos($body, '@') === false || !mex_enabled())
		return array();

	$body = mex_clean_body($body);
	if (!preg_match('~(?:^|[\s>\]\(;,])@\S~', $body))
		return array();

	$targets = array();
	if (!empty($modSettings['mentions_expanded_everyone']) && mex_has_token($body, 'everyone'))
		$targets[] = 'everyone';

	if (!empty($modSettings['mentions_expanded_here']) && mex_has_token($body, 'here'))
		$targets[] = 'here';

	// Groups come longest name first. Blank out each match so "@Senior Staff"
	// can't also count as a mention of a group called "Senior".
	foreach (mex_mentionable_groups() as $id_group => $name)
		if (mex_has_token($body, $name))
		{
			$targets[] = 'g' . $id_group;
			$body = (string) preg_replace(mex_token_pattern($name), ' ', $body);
		}

	return $targets;
}

/**
 * Keep only the targets this member may use in this board.
 */
function mex_allowed_targets($targets, $board_id)
{
	global $board_info;

	// SMF has already loaded the permissions for the board we're in. Asking
	// about a board by its ID would look them up again.
	$board = !empty($board_info['id']) && (int) $board_info['id'] === $board_id ? null : $board_id;

	// @everyone already covers every group.
	if (in_array('everyone', $targets) && allowedTo('mention_everyone', $board))
		return in_array('here', $targets) && allowedTo('mention_here', $board) ? array('everyone', 'here') : array('everyone');

	$allowed = array();
	if (in_array('here', $targets) && allowedTo('mention_here', $board))
		$allowed[] = 'here';

	$groups = array_diff($targets, array('everyone', 'here'));
	if (!empty($groups) && allowedTo('mention_groups', $board))
		$allowed = array_merge($allowed, $groups);

	return $allowed;
}

/**
 * Shared logic for new posts and edits: log new targets and queue the
 * background task.
 */
function mex_process($msg_id, $board_id, $topic_id, $subject, $targets, $poster_id, $poster_name)
{
	global $smcFunc, $modSettings;

	$msg_id = (int) $msg_id;
	$board_id = (int) $board_id;

	if (empty($msg_id) || empty($board_id) || empty($poster_id) || empty($targets))
		return;

	$keys = mex_allowed_targets($targets, $board_id);
	if (empty($keys))
		return;

	// Skip targets already sent for this message (e.g. when a post is edited).
	$request = $smcFunc['db_query']('', '
		SELECT target
		FROM {db_prefix}mentions_expanded_log
		WHERE id_msg = {int:msg}',
		array('msg' => $msg_id)
	);
	$done = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$done[] = $row['target'];
	$smcFunc['db_free_result']($request);

	$keys = array_values(array_diff($keys, $done));
	if (empty($keys))
		return;

	$data = array(
		'msg' => $msg_id,
		'board' => $board_id,
		'topic' => (int) $topic_id,
		'subject' => $subject,
		'poster_id' => (int) $poster_id,
		'poster_name' => $poster_name,
		'everyone' => in_array('everyone', $keys),
		'groups' => array(),
		'here' => array(),
		'last_id' => 0,
	);

	foreach ($keys as $key)
		if ($key[0] === 'g')
			$data['groups'][] = (int) substr($key, 1);

	// Snapshot who is online right now. By the time the task runs that may
	// have changed.
	if (in_array('here', $keys) && !$data['everyone'])
	{
		$minutes = max(1, min(1440, (int) (isset($modSettings['mentions_expanded_here_minutes']) ? $modSettings['mentions_expanded_here_minutes'] : 15)));

		$request = $smcFunc['db_query']('', '
			SELECT id_member
			FROM {db_prefix}log_online
			WHERE id_member > {int:guest}
				AND id_member != {int:poster}
				AND log_time >= {int:since}',
			array(
				'guest' => 0,
				'poster' => (int) $poster_id,
				'since' => time() - $minutes * 60,
			)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$data['here'][] = (int) $row['id_member'];
		$smcFunc['db_free_result']($request);

		$data['here'] = array_values(array_unique($data['here']));
	}

	if (!$data['everyone'] && empty($data['groups']) && empty($data['here']))
		return;

	// Do not mark @here as delivered when there was nobody online to notify.
	$log_keys = array_values(array_filter($keys, function ($key) use ($data)
	{
		return $key !== 'here' || !empty($data['here']);
	}));
	$rows = array();
	foreach ($log_keys as $key)
		$rows[] = array($msg_id, $key, time());

	$smcFunc['db_insert']('ignore',
		'{db_prefix}mentions_expanded_log',
		array('id_msg' => 'int', 'target' => 'string', 'sent_time' => 'int'),
		$rows,
		array('id_msg', 'target')
	);

	$smcFunc['db_insert']('insert',
		'{db_prefix}background_tasks',
		array('task_file' => 'string', 'task_class' => 'string', 'task_data' => 'string', 'claimed_time' => 'int'),
		array('$sourcedir/tasks/MentionsExpanded-Notify.php', 'MentionsExpanded_Notify', $smcFunc['json_encode']($data), 0),
		array('id_task')
	);
}

/**
 * integrate_after_create_post
 */
function mex_after_create_post($msgOptions, $topicOptions, $posterOptions, $message_columns = array(), $message_parameters = array())
{
	// Unapproved posts don't notify anyone.
	if (isset($msgOptions['approved']) && empty($msgOptions['approved']))
		return;

	if (empty($msgOptions['id']) || empty($msgOptions['body']) || empty($posterOptions['id']) || (isset($msgOptions['send_notifications']) && !$msgOptions['send_notifications']))
		return;

	$targets = mex_find_targets($msgOptions['body']);
	if (empty($targets))
		return;

	mex_process(
		$msgOptions['id'],
		isset($topicOptions['board']) ? $topicOptions['board'] : 0,
		isset($topicOptions['id']) ? $topicOptions['id'] : 0,
		isset($msgOptions['subject']) ? $msgOptions['subject'] : '',
		$targets,
		$posterOptions['id'],
		isset($posterOptions['name']) ? $posterOptions['name'] : ''
	);
}

/**
 * integrate_modify_post - notify only targets newly added in an edit.
 */
function mex_modify_post(&$messages_columns, &$update_parameters, &$msgOptions, &$topicOptions, &$posterOptions, &$messageInts)
{
	global $smcFunc, $user_info;

	if (!isset($msgOptions['body']) || empty($msgOptions['id']) || $user_info['is_guest'] || (isset($msgOptions['send_notifications']) && !$msgOptions['send_notifications']) || (isset($msgOptions['approved']) && !$msgOptions['approved']))
		return;

	// Most edits have nothing to do with us.
	$targets = mex_find_targets($msgOptions['body']);
	if (empty($targets))
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_board, id_topic, subject, approved
		FROM {db_prefix}messages
		WHERE id_msg = {int:msg}',
		array('msg' => (int) $msgOptions['id'])
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($row) || empty($row['approved']))
		return;

	mex_process(
		$msgOptions['id'],
		$row['id_board'],
		$row['id_topic'],
		isset($msgOptions['subject']) ? $msgOptions['subject'] : $row['subject'],
		$targets,
		$user_info['id'],
		$user_info['name']
	);
}
