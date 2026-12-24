<?php
/**
 * Skull Composer - AJAX endpoints (action=skcomposer)
 *
 * @package SkullComposer
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.5
 */

if (!defined('SMF'))
	die('No direct access...');

/**
 * sa=preview (POST): render BBCode exactly as a post would be rendered.
 */
function skc_ajax_preview()
{
	global $smcFunc, $sourcedir, $modSettings, $context;

	if (checkSession('post', '', false) != '')
		skc_json(array('error' => 'session', 'message' => skc_txt('skc_err_session')), 403);

	$message = isset($_POST['message']) && is_string($_POST['message']) ? $_POST['message'] : '';

	$max = !empty($modSettings['max_messageLength']) ? (int) $modSettings['max_messageLength'] : 65534;
	if ($smcFunc['strlen']($message) > $max * 2)
		$message = $smcFunc['substr']($message, 0, $max * 2);

	if (trim($message) === '')
		skc_json(array('html' => ''));

	require_once($sourcedir . '/Subs-Post.php');

	$message = $smcFunc['htmlspecialchars']($message, ENT_QUOTES);
	// Not in "previewing" mode: that skips [html], which SMF only prepares when a
	// post is saved. SMF's own preview does the same for the text it displays.
	preparsecode($message);
	censorText($message);

	// Tell SMF this is a preview, so [attach] tags for files uploaded but not yet
	// posted (still without a message) render instead of erroring.
	$context['preview_message'] = $message;

	skc_json(array('html' => parse_bbc($message, true, '')));
}

/**
 * sa=quote;msgs=1,2,3 (GET): BBCode quotes of posts the user can see.
 */
function skc_ajax_quote()
{
	global $smcFunc, $sourcedir, $modSettings, $user_info;

	$ids = array();
	if (isset($_REQUEST['msgs']) && is_string($_REQUEST['msgs']))
		foreach (explode(',', $_REQUEST['msgs']) as $id)
			if ((int) $id > 0)
				$ids[(int) $id] = (int) $id;
	$ids = array_slice(array_values($ids), 0, 30);

	if (empty($ids))
		skc_json(array('error' => 'none', 'message' => skc_txt('skc_err_quote')), 400);

	require_once($sourcedir . '/Subs-Post.php');

	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_board, m.id_member, m.poster_time, m.body, m.approved,
			COALESCE(mem.real_name, m.poster_name) AS poster_name
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
		WHERE m.id_msg IN ({array_int:ids})',
		array('ids' => $ids)
	);
	$found = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		if (empty($row['approved']) && (int) $row['id_member'] !== (int) $user_info['id'] && !allowedTo('approve_posts', $row['id_board']))
			continue;

		$body = $row['body'];
		censorText($body);
		$body = un_preparsecode($body);

		if (!empty($modSettings['removeNestedQuotes']))
			$body = preg_replace(array('~\n?\[quote.*?\].+?\[/quote\]\n?~is', '~^\n~', '~\[/quote\]~'), '', $body);

		$body = trim(un_htmlspecialchars($body));
		$author = un_htmlspecialchars($row['poster_name']);
		$header = '[quote author=' . $author . ' link=msg=' . (int) $row['id_msg'] . ' date=' . (int) $row['poster_time'] . ']';

		$found[(int) $row['id_msg']] = array(
			'id' => (int) $row['id_msg'],
			'author' => $author,
			'header' => $header,
			'bbc' => $header . "\n" . $body . "\n[/quote]",
		);
	}
	$smcFunc['db_free_result']($request);

	ksort($found);
	skc_json(array('quotes' => array_values($found)));
}

/**
 * sa=newreplies;topic=X;after=Y (GET): replies posted after message Y.
 */
function skc_ajax_newreplies()
{
	global $smcFunc, $scripturl;

	$topic_id = isset($_REQUEST['topic']) ? (int) $_REQUEST['topic'] : 0;
	$after = isset($_REQUEST['after']) ? (int) $_REQUEST['after'] : 0;

	if ($topic_id <= 0 || $after <= 0)
		skc_json(array('count' => 0, 'latest' => $after, 'items' => array()));

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*), MAX(m.id_msg)
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
		WHERE m.id_topic = {int:topic}
			AND m.id_msg > {int:after}
			AND m.approved = {int:approved}',
		array('topic' => $topic_id, 'after' => $after, 'approved' => 1)
	);
	list ($count, $latest) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$items = array();
	if ($count > 0)
	{
		$request = $smcFunc['db_query']('', '
			SELECT m.id_msg, m.poster_time, m.body, m.smileys_enabled,
				COALESCE(mem.real_name, m.poster_name) AS poster_name
			FROM {db_prefix}messages AS m
				INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board AND {query_see_board})
				LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = m.id_member)
			WHERE m.id_topic = {int:topic}
				AND m.id_msg > {int:after}
				AND m.approved = {int:approved}
			ORDER BY m.id_msg DESC
			LIMIT 5',
			array('topic' => $topic_id, 'after' => $after, 'approved' => 1)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
		{
			$body = $row['body'];
			censorText($body);
			$text = trim(preg_replace('~\s+~u', ' ', un_htmlspecialchars(strip_tags(strtr(parse_bbc($body, false, ''), array('<br>' => ' ', '<br />' => ' '))))));
			if ($smcFunc['strlen']($text) > 160)
				$text = rtrim($smcFunc['substr']($text, 0, 157)) . '...';

			$items[] = array(
				'id' => (int) $row['id_msg'],
				'author' => un_htmlspecialchars($row['poster_name']),
				'time' => strip_tags(timeformat($row['poster_time'])),
				'excerpt' => $text,
				'href' => $scripturl . '?topic=' . $topic_id . '.msg' . (int) $row['id_msg'] . '#msg' . (int) $row['id_msg'],
			);
		}
		$smcFunc['db_free_result']($request);
		$items = array_reverse($items);
	}

	skc_json(array('count' => (int) $count, 'latest' => max($after, (int) $latest), 'items' => $items));
}

/**
 * sa=members;q=name (GET): @mention suggestions.
 */
function skc_ajax_members()
{
	global $smcFunc, $modSettings;

	if (empty($modSettings['enable_mentions']) || !allowedTo('mention'))
		skc_json(array('members' => array()));

	$q = isset($_REQUEST['q']) && is_string($_REQUEST['q']) ? trim($_REQUEST['q']) : '';
	if ($q === '' || $smcFunc['strlen']($q) > 40)
		skc_json(array('members' => array()));

	$like = strtr($smcFunc['htmlspecialchars']($q, ENT_QUOTES), array('\\' => '\\\\', '%' => '\%', '_' => '\_')) . '%';

	$request = $smcFunc['db_query']('', '
		SELECT id_member, real_name
		FROM {db_prefix}members
		WHERE {raw:name_col} LIKE {string:like}
			AND is_activated = {int:active}
		ORDER BY real_name
		LIMIT 8',
		array(
			'name_col' => $smcFunc['db_case_sensitive'] ? 'LOWER(real_name)' : 'real_name',
			'like' => $smcFunc['db_case_sensitive'] ? $smcFunc['strtolower']($like) : $like,
			'active' => 1,
		)
	);
	$members = array();
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$members[] = array('id' => (int) $row['id_member'], 'name' => un_htmlspecialchars($row['real_name']));
	$smcFunc['db_free_result']($request);

	call_integration_hook('integrate_skc_mention_search', array(&$members, $q));

	skc_json(array('members' => $members));
}

/**
 * sa=prefer (POST): remember whether a member wants the classic editor.
 */
function skc_ajax_prefer()
{
	global $smcFunc, $user_info;

	if (checkSession('post', '', false) != '')
		skc_json(array('error' => 'session', 'message' => skc_txt('skc_err_session')), 403);

	if (!empty($user_info['is_guest']))
		skc_json(array('ok' => true));

	$classic = !empty($_POST['classic']) ? '1' : '0';

	$smcFunc['db_insert']('replace',
		'{db_prefix}themes',
		array('id_member' => 'int', 'id_theme' => 'int', 'variable' => 'string-255', 'value' => 'string-65534'),
		array((int) $user_info['id'], 1, 'skc_classic', $classic),
		array('id_member', 'id_theme', 'variable')
	);

	cache_put_data('theme_settings-1:' . (int) $user_info['id'], null, 60);
	if (!empty($user_info['theme']))
		cache_put_data('theme_settings-' . (int) $user_info['theme'] . ':' . (int) $user_info['id'], null, 60);

	skc_json(array('ok' => true, 'classic' => $classic === '1'));
}

/**
 * A language string with a fallback.
 *
 * @param string $key
 * @return string
 */
function skc_txt($key)
{
	global $txt;

	return isset($txt[$key]) ? $txt[$key] : $key;
}
