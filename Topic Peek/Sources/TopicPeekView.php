<?php

/**
 * Topic Peek for SMF 2.1
 *
 * ?action=topicpeek: the preview the sheet shows, and Mark as read.
 *
 * @package TopicPeek
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Sends a JSON reply and ends the request.
 *
 * @param array $data
 * @param int $status HTTP status code
 */
function topicpeek_json($data, $status = 200)
{
	global $modSettings;

	// Throw away anything already buffered (the theme has not output anything yet, but be safe).
	while (ob_get_level() > 0)
		if (!@ob_end_clean())
			break;
	if (!empty($modSettings['enableCompressedOutput']))
		@ob_start('ob_gzhandler');
	else
		ob_start();

	if (!headers_sent())
	{
		if ($status !== 200)
			send_http_status($status);

		header('Content-Type: application/json; charset=UTF-8');
		header('X-Robots-Tag: noindex');
		header('Cache-Control: private, no-store');
	}

	// Invalid UTF-8 must not turn the entire response into an empty body.
	$json = json_encode($data, defined('JSON_INVALID_UTF8_SUBSTITUTE') ? JSON_INVALID_UTF8_SUBSTITUTE : 0);
	if ($json === false)
	{
		if (!headers_sent())
			send_http_status(500);
		$json = '{"error":"encoding"}';
	}
	echo $json;
	// No theme footer, debug HTML or output transformations on JSON responses.
	exit;
}

function topicpeek_request_id($key)
{
	if (!isset($_GET[$key]))
		return 0;
	if (!is_string($_GET[$key]) || !preg_match('/^[1-9][0-9]*$/D', $_GET[$key]))
		return false;
	return filter_var($_GET[$key], FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
}

/**
 * Finds the topic, if this member may read it. One query covers the topic, its
 * board, its first post and how far the member has read. Ends the request with
 * a "not found" reply if anything rules it out.
 *
 * @param bool $with_body Also fetch the text of the first post
 * @return array
 */
function topicpeek_find_topic($with_body)
{
	global $smcFunc, $user_info;

	// Reject malformed identifiers rather than coercing arrays or partial numbers.
	$id_topic = topicpeek_request_id('t');
	$id_msg = topicpeek_request_id('m');
	if ($id_topic === false || $id_msg === false || empty($id_topic) === empty($id_msg))
		topicpeek_json(array('error' => 'not_found'), 404);

	$request = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_first_msg, t.id_last_msg, t.num_replies, t.num_views,
			t.approved AS topic_approved, t.unapproved_posts, t.id_member_started, t.locked, t.id_poll,
			b.name AS board_name, newest.id_msg_modified, m.id_msg, m.subject, m.id_member, m.approved' . ($with_body ? ', m.body,
			m.poster_time, m.poster_name, m.smileys_enabled, m.modified_time, m.modified_name, m.likes' : '') . ',
			' . ($user_info['is_guest'] ? 't.id_last_msg + 1 AS new_from, 0 AS unwatched' : 'COALESCE(lt.id_msg, lmr.id_msg, -1) + 1 AS new_from, COALESCE(lt.unwatched, 0) AS unwatched') . '
		FROM {db_prefix}topics AS t' . ($id_msg ? '
			INNER JOIN {db_prefix}messages AS asked ON (asked.id_topic = t.id_topic AND asked.id_msg = {int:msg})' : '') . '
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			INNER JOIN {db_prefix}messages AS newest ON (newest.id_msg = t.id_last_msg)' . ($user_info['is_guest'] ? '' : '
			LEFT JOIN {db_prefix}log_topics AS lt ON (lt.id_topic = t.id_topic AND lt.id_member = {int:current_member})
			LEFT JOIN {db_prefix}log_mark_read AS lmr ON (lmr.id_board = t.id_board AND lmr.id_member = {int:current_member})') . '
		WHERE ' . ($id_msg ? '' : 't.id_topic = {int:topic}
			AND ') . '{query_see_board}
		LIMIT 1',
		array(
			'topic' => $id_topic,
			'msg' => $id_msg,
			'current_member' => $user_info['id'],
		)
	);
	$topic = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($topic) || in_array((int) $topic['id_board'], topicpeek_excluded_boards(), true))
		topicpeek_json(array('error' => 'not_found'), 404);

	foreach (array('id_topic', 'id_board', 'id_first_msg', 'id_last_msg', 'unapproved_posts', 'id_member_started', 'new_from', 'unwatched') as $field)
		$topic[$field] = (int) $topic[$field];

	// SMF also shows a topic as new when its last post has been edited since.
	$topic['newest'] = max($topic['id_last_msg'], (int) $topic['id_msg_modified']);

	$access = true;
	call_integration_hook('integrate_topicpeek_access', array($topic['id_topic'], $topic['id_board'], &$access));

	// Unapproved topics and first posts: only their author and approvers see them.
	if (!$access
		|| (empty($topic['topic_approved']) && !topicpeek_can_see_pending($topic['id_member_started'], $topic['id_board']))
		|| (empty($topic['approved']) && !topicpeek_can_see_pending($topic['id_member'], $topic['id_board'])))
		topicpeek_json(array('error' => 'not_found'), 404);

	return $topic;
}

/**
 * May this member see something of $id_member's that is awaiting approval?
 *
 * @param int $id_member
 * @param int $id_board
 * @return bool
 */
function topicpeek_can_see_pending($id_member, $id_board)
{
	global $user_info;

	return (!$user_info['is_guest'] && (int) $id_member === (int) $user_info['id']) || allowedTo('approve_posts', $id_board);
}

/**
 * The oldest or newest post this member may see, from a given post onwards.
 *
 * @param array $topic
 * @param int $from
 * @param bool $newest
 * @return int 0 if there isn't one
 */
function topicpeek_find_post($topic, $from, $newest)
{
	global $smcFunc, $user_info;

	$only_approved = $topic['unapproved_posts'] > 0 && !allowedTo('approve_posts', $topic['id_board']);

	$request = $smcFunc['db_query']('', '
		SELECT id_msg
		FROM {db_prefix}messages
		WHERE id_topic = {int:topic}
			AND id_msg >= {int:from}' . ($only_approved ? '
			AND (approved = {int:is_approved}' . ($user_info['is_guest'] ? '' : ' OR id_member = {int:current_member}') . ')' : '') . '
		ORDER BY id_topic' . ($newest ? ' DESC' : '') . ', id_msg' . ($newest ? ' DESC' : '') . '
		LIMIT 1',
		array(
			'topic' => $topic['id_topic'],
			'from' => $from,
			'is_approved' => 1,
			'current_member' => $user_info['id'],
		)
	);
	$row = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	return $row ? (int) $row[0] : 0;
}

/**
 * ?action=topicpeek;t=<topic> (or ;m=<message>);which=first|unread|last
 * Returns a message after core board and approval checks.
 */
function topicpeek_endpoint()
{
	global $smcFunc, $user_info, $modSettings, $scripturl, $txt, $memberContext, $context, $options;

	topicpeek_load_language();

	if (!topicpeek_enabled_for_user())
		topicpeek_json(array('error' => 'disabled'), 403);

	if (isset($_GET['sa']) && $_GET['sa'] === 'read')
		topicpeek_mark_read();

	$which = isset($_GET['which']) && in_array($_GET['which'], array('unread', 'last'), true) ? $_GET['which'] : 'first';
	if ($which === 'last' && empty($modSettings['topicpeek_last']))
		$which = 'first';

	$topic = topicpeek_find_topic($which === 'first');
	$id_topic = $topic['id_topic'];
	$id_board = $topic['id_board'];
	$first_msg = $topic['id_first_msg'];

	// id_last_msg leaves out replies awaiting approval, so only look further when there are any.
	$last_msg = $topic['id_last_msg'];
	if ($topic['unapproved_posts'] > 0)
		$last_msg = max($first_msg, topicpeek_find_post($topic, $first_msg, true));

	$has_last = !empty($modSettings['topicpeek_last']) && $last_msg > $first_msg;
	$is_new = !$user_info['is_guest'] && $topic['new_from'] <= $topic['newest'];
	// A topic nobody has opened yet starts at its first post, so it needs no separate tab.
	$has_unread = $is_new && $topic['new_from'] > $first_msg && $topic['new_from'] <= $topic['id_last_msg'];

	$wanted = $first_msg;
	if ($which === 'last' && $has_last)
		$wanted = $last_msg;
	elseif ($which === 'unread' && $has_unread)
		$wanted = topicpeek_find_post($topic, $topic['new_from'], false) ?: $first_msg;
	if ($wanted === $first_msg)
		$which = 'first';

	$msg = $topic;
	if (!isset($topic['body']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_msg, subject, body, poster_time, id_member, poster_name,
				smileys_enabled, modified_time, modified_name, approved, likes
			FROM {db_prefix}messages
			WHERE id_msg = {int:msg}
				AND id_topic = {int:topic}',
			array(
				'msg' => $wanted,
				'topic' => $id_topic,
			)
		);
		$msg = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);

		if (empty($msg) || (empty($msg['approved']) && !topicpeek_can_see_pending($msg['id_member'], $id_board)))
			topicpeek_json(array('error' => 'not_found'), 404);
	}
	$id_member = (int) $msg['id_member'];

	// The heading is always the topic's subject, not the reply's.
	$subject = $topic['subject'];
	censorText($subject);
	censorText($msg['body']);

	$ignored = !$user_info['is_guest'] && !empty($modSettings['enable_buddylist']) && !empty($options['posts_apply_ignore_list']) && $id_member && !empty($user_info['ignoreusers']) && in_array($id_member, array_map('intval', $user_info['ignoreusers']), true);
	$concealed = $ignored && (!isset($_GET['reveal']) || $_GET['reveal'] !== '1');
	$body = $concealed ? '' : parse_bbc($msg['body'], !empty($msg['smileys_enabled']), $msg['id_msg']);

	// The poster.
	$poster = array(
		'name' => $msg['poster_name'],
		'href' => '',
		'avatar' => '',
		'group' => '',
	);

	if ($id_member && loadMemberData($id_member) && loadMemberContext($id_member))
	{
		$member = $memberContext[$id_member];
		$poster['name'] = $member['name'];
		$poster['href'] = allowedTo('profile_view') || $id_member === (int) $user_info['id'] ? $member['href'] : '';
		$poster['avatar'] = empty($options['show_no_avatars']) && !empty($member['avatar']['href']) ? $member['avatar']['href'] : '';
		$poster['group'] = !empty($member['group']) ? $member['group'] : (!empty($member['post_group']) ? $member['post_group'] : '');
	}

	// Attachments, if this member may see them.
	$attachments = array();
	if (!$concealed && !empty($modSettings['topicpeek_show_attachments']) && !empty($modSettings['attachmentEnable']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_attach, filename, size, approved
			FROM {db_prefix}attachments
			WHERE id_msg = {int:msg}
				AND attachment_type = {int:type}
			ORDER BY id_attach',
			array(
				'msg' => $msg['id_msg'],
				'type' => 0,
			)
		);
		$rows = $smcFunc['db_fetch_all']($request);
		$smcFunc['db_free_result']($request);

		// Permissions cost a query, so only ask when there is something to show.
		if (!empty($rows) && !allowedTo('view_attachments', $id_board))
			$rows = array();

		foreach ($rows as $row)
		{
			if (empty($row['approved']) && !topicpeek_can_see_pending($id_member, $id_board))
				continue;

			// Already shown inside the post, and the forum is set not to repeat those below it.
			if (!empty($modSettings['dont_show_attach_under_post']) && !empty($context['show_attach_under_post'][$row['id_attach']]))
				continue;

			$attachments[] = array(
				// Filenames are stored HTML-escaped.
				'name' => topicpeek_plain($row['filename']),
				'href' => $scripturl . '?action=dlattach;topic=' . $id_topic . '.0;attach=' . $row['id_attach'],
				'size' => ($row['size'] < 1024000 ? round($row['size'] / 1024, 2) . ' ' . $txt['kilobyte'] : round($row['size'] / 1024 / 1024, 2) . ' ' . $txt['megabyte']),
			);
		}
	}

	// Replying, by the same permissions as the topic page. Locked topics have to be opened first.
	$can_reply = false;
	if (!empty($modSettings['topicpeek_tools']) && empty($topic['locked']))
	{
		$permissions = array('post_reply_any');
		if (!$user_info['is_guest'] && $topic['id_member_started'] === (int) $user_info['id'])
			$permissions[] = 'post_reply_own';
		if (!empty($modSettings['postmod_active']))
			foreach ($permissions as $permission)
				$permissions[] = str_replace('post_', 'post_unapproved_replies_', str_replace('reply_', '', $permission));
		$can_reply = allowedTo($permissions, $id_board);
	}

	// Only the parsed BBC body is HTML. Other fields are plain text.
	foreach ($poster as $field => $value)
		$poster[$field] = topicpeek_plain($value);

	topicpeek_json(array(
		'topic' => $id_topic,
		'msg' => (int) $msg['id_msg'],
		'which' => $which,
		'subject' => topicpeek_plain($subject),
		'board' => topicpeek_plain($topic['board_name']),
		'time' => topicpeek_plain(strip_tags(timeformat($msg['poster_time']))),
		'modified' => !$concealed && !empty($msg['modified_time']) ? topicpeek_plain(sprintf($txt['topicpeek_modified'], strip_tags(timeformat($msg['modified_time'])), $msg['modified_name'])) : '',
		'likes' => !$concealed && !empty($modSettings['enable_likes']) && !empty($msg['likes']) ? topicpeek_plain(sprintf($txt['topicpeek_likes'], comma_format((int) $msg['likes']))) : '',
		'poster' => $poster,
		'ignored' => $concealed,
		'body' => $body,
		'attachments' => $attachments,
		'stats' => topicpeek_plain(sprintf($txt['topicpeek_stats'], comma_format((int) $topic['num_replies']), comma_format((int) $topic['num_views']))),
		'locked' => !empty($topic['locked']),
		'poll' => !empty($topic['id_poll']) && !empty($modSettings['pollMode']) && allowedTo('poll_view', $id_board),
		'unapproved' => empty($msg['approved']),
		'has_last' => $has_last,
		'has_unread' => $has_unread,
		'is_new' => $is_new,
		'newest' => $topic['newest'],
		'href' => $scripturl . '?topic=' . $id_topic . '.0',
		'msg_href' => $scripturl . '?topic=' . $id_topic . '.msg' . $msg['id_msg'] . '#msg' . $msg['id_msg'],
		'last_href' => $has_last ? $scripturl . '?topic=' . $id_topic . '.msg' . $last_msg . '#msg' . $last_msg : '',
		'reply_href' => $can_reply ? $scripturl . '?action=post;topic=' . $id_topic . '.0;last_msg=' . $topic['id_last_msg'] : '',
	));
}

/**
 * ?action=topicpeek;sa=read;m=<message>;last=<newest>, sent as a POST: marks the
 * topic read up to the last post there was when the member peeked. A reply that
 * has arrived since stays unread.
 */
function topicpeek_mark_read()
{
	global $smcFunc, $user_info, $modSettings;

	if ($user_info['is_guest'] || empty($modSettings['topicpeek_tools']) || checkSession('post', '', false) !== '')
		topicpeek_json(array('error' => 'session'), 403);

	$topic = topicpeek_find_topic(false);
	$last = topicpeek_request_id('last');
	$read_to = min($last ?: 0, $topic['newest']);

	if ($read_to >= $topic['new_from'] && $read_to > 0)
		$smcFunc['db_insert']('replace',
			'{db_prefix}log_topics',
			array('id_member' => 'int', 'id_topic' => 'int', 'id_msg' => 'int', 'unwatched' => 'int'),
			array($user_info['id'], $topic['id_topic'], $read_to, $topic['unwatched']),
			array('id_member', 'id_topic')
		);

	topicpeek_json(array('read' => $read_to >= $topic['newest']));
}
