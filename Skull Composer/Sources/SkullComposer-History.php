<?php
/**
 * Skull Composer - edit history with diffs and restore
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.6
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * Load a message the current user can see.
 *
 * @param int $id_msg
 * @return array|null
 */
function skc_history_load_message($id_msg)
{
	global $smcFunc, $user_info;

	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_topic, m.id_board, m.id_member, m.poster_time, m.subject, m.body,
			m.approved, m.modified_name, m.modified_time, b.name AS board_name,
			COALESCE(mem.real_name, m.poster_name) AS poster_name
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE m.id_msg = {int:id_msg}
		LIMIT 1',
		array('id_msg' => (int) $id_msg)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($row))
		return null;

	if (empty($row['approved']) && (int) $row['id_member'] !== (int) $user_info['id'] && !allowedTo('approve_posts', $row['id_board']))
		return null;

	return $row;
}

/**
 * Stored (preparsed, entity-encoded) post text to the raw BBCode a member typed.
 *
 * @param string $body
 * @return string
 */
function skc_history_raw($body)
{
	censorText($body);
	return un_htmlspecialchars(un_preparsecode($body));
}

/**
 * sa=history;msg=X - every recorded version of a post, newest first.
 */
function skc_history_page()
{
	global $context, $txt, $scripturl, $smcFunc, $sourcedir, $settings;

	$id_msg = isset($_REQUEST['msg']) ? (int) $_REQUEST['msg'] : 0;
	$msg = $id_msg > 0 ? skc_history_load_message($id_msg) : null;

	if (empty($msg))
		fatal_lang_error('skc_err_no_msg', false);
	if (!skc_can_view_history($msg['id_member'], (int) $msg['id_board']))
		fatal_lang_error('skc_err_no_history_access', false);

	require_once($sourcedir . '/Subs-Post.php');

	$request = $smcFunc['db_query']('', '
		SELECT id_rev, id_editor, editor_name, rev_time, subject, body
		FROM {db_prefix}skc_history
		WHERE id_msg = {int:id_msg}
		ORDER BY rev_time, id_rev',
		array('id_msg' => $id_msg)
	);
	$rows = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$rows[] = $row;
	$smcFunc['db_free_result']($request);

	// Row k holds the text as it was before the edit made by row k's editor.
	// So state 0 is the earliest kept text, state k was written by row k-1's
	// editor, and the live post was written by the last row's editor.
	$states = array();
	foreach ($rows as $i => $row)
		$states[] = array(
			'rev' => (int) $row['id_rev'],
			'subject' => $row['subject'],
			'body' => $row['body'],
			'by' => $i === 0 ? $msg['poster_name'] : $rows[$i - 1]['editor_name'],
			'time' => $i === 0 ? (int) $msg['poster_time'] : (int) $rows[$i - 1]['rev_time'],
			'current' => false,
		);

	$last = end($rows);
	$states[] = array(
		'rev' => 0,
		'subject' => $msg['subject'],
		'body' => $msg['body'],
		'by' => $last ? $last['editor_name'] : (!empty($msg['modified_name']) ? $msg['modified_name'] : $msg['poster_name']),
		'time' => $last ? (int) $last['rev_time'] : (int) (!empty($msg['modified_time']) ? $msg['modified_time'] : $msg['poster_time']),
		'current' => true,
	);

	$can_restore = !empty(skc_opt('skc_history_restore')) && allowedTo('modify_any', $msg['id_board']);

	$versions = array();
	$previous = null;
	foreach ($states as $n => $state)
	{
		$raw = skc_history_raw($state['body']);
		$subject = un_htmlspecialchars($state['subject']);
		censorText($subject);

		$rendered = $state['body'];
		censorText($rendered);

		$version = array(
			'n' => $n + 1,
			'current' => $state['current'],
			'label' => $state['current'] ? $txt['skc_current_version'] : sprintf($n === 0 ? $txt['skc_version_first'] : $txt['skc_version_n'], $n + 1),
			'by' => $state['by'] !== '' ? $state['by'] : $txt['guest_title'],
			'time' => timeformat($state['time']),
			'diff' => $previous === null ? null : skc_diff_html($previous['raw'], $raw),
			'text_html' => skc_diff_escape($raw),
			'subject_diff' => $previous !== null && $previous['subject'] !== $subject ? skc_diff_html($previous['subject'], $subject) : '',
			'rendered' => parse_bbc($rendered, true, ''),
			'restore_href' => $can_restore && !$state['current'] && $state['rev'] > 0
				? $scripturl . '?action=skcomposer;sa=restore;rev=' . $state['rev'] . ';' . $context['session_var'] . '=' . $context['session_id']
				: '',
		);

		$versions[] = $version;
		$previous = array('raw' => $raw, 'subject' => $subject);
	}

	$subject = un_htmlspecialchars($msg['subject']);
	censorText($subject);

	$context['skc_history'] = array(
		'id' => $id_msg,
		'subject' => $smcFunc['htmlspecialchars']($subject),
		'href' => $scripturl . '?topic=' . $msg['id_topic'] . '.msg' . $id_msg . '#msg' . $id_msg,
		'count' => count($rows),
		'versions' => array_reverse($versions),
		'restored' => isset($_GET['restored']),
	);

	$context['page_title'] = $txt['skc_history_title'] . ' - ' . $context['skc_history']['subject'];
	$context['robot_no_index'] = true;
	$context['linktree'][] = array('url' => $scripturl . '?board=' . $msg['id_board'] . '.0', 'name' => $msg['board_name']);
	$context['linktree'][] = array('url' => $context['skc_history']['href'], 'name' => $context['skc_history']['subject']);
	$context['linktree'][] = array('url' => $scripturl . '?action=skcomposer;sa=history;msg=' . $id_msg, 'name' => $txt['skc_history_title']);

	loadTemplate('SkullComposer');
	loadCSSFile('skull-composer.css', array('minimize' => false), 'skc_css');
	$context['sub_template'] = 'skc_history';
}

/**
 * sa=restore;rev=X - make an earlier version the live post (moderators).
 */
function skc_history_restore()
{
	global $smcFunc, $sourcedir, $user_info, $txt;

	checkSession('get');

	$id_rev = isset($_REQUEST['rev']) ? (int) $_REQUEST['rev'] : 0;

	$request = $smcFunc['db_query']('', '
		SELECT id_msg, subject, body, rev_time
		FROM {db_prefix}skc_history
		WHERE id_rev = {int:id_rev}
		LIMIT 1',
		array('id_rev' => $id_rev)
	);
	$rev = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($rev))
		fatal_lang_error('skc_err_no_rev', false);

	$msg = skc_history_load_message($rev['id_msg']);
	if (empty($msg))
		fatal_lang_error('skc_err_no_msg', false);

	if (empty(skc_opt('skc_history_restore')) || !allowedTo('modify_any', $msg['id_board']))
		fatal_lang_error('skc_err_no_restore', false);

	require_once($sourcedir . '/Subs-Post.php');

	$msgOptions = array(
		'id' => (int) $msg['id_msg'],
		'subject' => $rev['subject'],
		'body' => $rev['body'],
		'modify_time' => time(),
		'modify_name' => $user_info['name'],
		'modify_reason' => $smcFunc['htmlspecialchars'](sprintf($txt['skc_restore_reason'], timeformat($rev['rev_time'], false))),
	);
	$topicOptions = array(
		'id' => (int) $msg['id_topic'],
		'board' => (int) $msg['id_board'],
		'mark_as_read' => true,
	);
	$posterOptions = array(
		'id' => (int) $msg['id_member'],
	);

	modifyPost($msgOptions, $topicOptions, $posterOptions);

	logAction('modify', array('topic' => (int) $msg['id_topic'], 'message' => (int) $msg['id_msg'], 'member' => (int) $msg['id_member'], 'board' => (int) $msg['id_board']));

	redirectexit('action=skcomposer;sa=history;msg=' . (int) $msg['id_msg'] . ';restored');
}

/**
 * Escape text for the diff view.
 *
 * @param string $text
 * @return string
 */
function skc_diff_escape($text)
{
	return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * Split text into words, whitespace runs and punctuation runs.
 *
 * @param string $text
 * @return array
 */
function skc_diff_tokens($text)
{
	$tokens = preg_split('~(\s+|[^\p{L}\p{N}_\s]+)~u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
	if ($tokens === false)
		$tokens = preg_split('~(\s+)~', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY);
	return $tokens === false ? array($text) : $tokens;
}

/**
 * Myers' O(ND) diff on two token lists.
 *
 * @param array $a
 * @param array $b
 * @param int $max_d Give up after this many edits.
 * @return array|null List of array(op, token) with op '=', '-' or '+'; null when too different.
 */
function skc_diff_myers(array $a, array $b, $max_d = 600)
{
	$n = count($a);
	$m = count($b);
	$max = $n + $m;
	$v = array(1 => 0);
	$trace = array();

	for ($d = 0; $d <= $max; $d++)
	{
		if ($d > $max_d)
			return null;

		$trace[] = $v;
		for ($k = -$d; $k <= $d; $k += 2)
		{
			if ($k === -$d || ($k !== $d && $v[$k - 1] < $v[$k + 1]))
				$x = $v[$k + 1];
			else
				$x = $v[$k - 1] + 1;
			$y = $x - $k;

			while ($x < $n && $y < $m && $a[$x] === $b[$y])
			{
				$x++;
				$y++;
			}
			$v[$k] = $x;

			if ($x >= $n && $y >= $m)
				return skc_diff_backtrack($trace, $a, $b);
		}
	}

	return null;
}

/**
 * Walk the Myers trace back into an edit script.
 *
 * @param array $trace
 * @param array $a
 * @param array $b
 * @return array
 */
function skc_diff_backtrack(array $trace, array $a, array $b)
{
	$x = count($a);
	$y = count($b);
	$ops = array();

	for ($d = count($trace) - 1; $d >= 0; $d--)
	{
		$v = $trace[$d];
		$k = $x - $y;

		if ($k === -$d || ($k !== $d && $v[$k - 1] < $v[$k + 1]))
			$prev_k = $k + 1;
		else
			$prev_k = $k - 1;

		$prev_x = $v[$prev_k];
		$prev_y = $prev_x - $prev_k;

		while ($x > $prev_x && $y > $prev_y)
		{
			$ops[] = array('=', $a[$x - 1]);
			$x--;
			$y--;
		}

		if ($d > 0)
		{
			if ($x === $prev_x)
				$ops[] = array('+', $b[$y - 1]);
			else
				$ops[] = array('-', $a[$x - 1]);
		}

		$x = $prev_x;
		$y = $prev_y;
	}

	return array_reverse($ops);
}

/**
 * Word-level diff of two texts as HTML with <del> and <ins>.
 *
 * @param string $old
 * @param string $new
 * @return string
 */
function skc_diff_html($old, $new)
{
	if ($old === $new)
		return skc_diff_escape($new);

	$a = skc_diff_tokens($old);
	$b = skc_diff_tokens($new);

	// Trim the common head and tail so the diff only works on what changed.
	$head = array();
	while (!empty($a) && !empty($b) && $a[0] === $b[0])
	{
		$head[] = array('=', $a[0]);
		array_shift($a);
		array_shift($b);
	}
	$tail = array();
	while (!empty($a) && !empty($b) && end($a) === end($b))
	{
		array_unshift($tail, array('=', array_pop($a)));
		array_pop($b);
	}

	$middle = skc_diff_myers(array_values($a), array_values($b));
	if ($middle === null)
	{
		$middle = array();
		foreach ($a as $token)
			$middle[] = array('-', $token);
		foreach ($b as $token)
			$middle[] = array('+', $token);
	}

	$ops = array_merge($head, $middle, $tail);

	// Group runs of the same operation.
	$html = '';
	$run_op = null;
	$run = '';
	foreach ($ops as $op)
	{
		if ($op[0] !== $run_op)
		{
			$html .= skc_diff_run($run_op, $run);
			$run_op = $op[0];
			$run = '';
		}
		$run .= $op[1];
	}
	$html .= skc_diff_run($run_op, $run);

	return $html;
}

/**
 * One run of the diff.
 *
 * @param string|null $op
 * @param string $text
 * @return string
 */
function skc_diff_run($op, $text)
{
	if ($op === null || $text === '')
		return '';
	if ($op === '-')
		return '<del>' . skc_diff_escape($text) . '</del>';
	if ($op === '+')
		return '<ins>' . skc_diff_escape($text) . '</ins>';
	return skc_diff_escape($text);
}
