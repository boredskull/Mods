<?php
/**
 * BoredSkull API & Webhooks 1.1.1: the endpoints. Each handler returns array(status, data).
 * ISC licence.
 */
if (!defined('SMF')) die('No direct access');

require_once(__DIR__ . '/BSApi.php');

/** Core routes: method, pattern, handler, scope (null = public read allowed). */
function BSAPI_core_routes()
{
	return array(
		array('GET', 'v1', 'BSAPI_r_index', null),
		array('GET', 'v1/openapi.json', 'BSAPI_r_openapi', null),
		array('GET', 'v1/me', 'BSAPI_r_me', 'read'),
		array('GET', 'v1/recent', 'BSAPI_r_recent', 'read'),
		array('GET', 'v1/stats', 'BSAPI_r_stats', 'read'),
		array('GET', 'v1/search', 'BSAPI_r_search', 'read'),
		array('GET', 'v1/boards', 'BSAPI_r_boards', 'read'),
		array('GET', 'v1/boards/{id}', 'BSAPI_r_board', 'read'),
		array('GET', 'v1/boards/{id}/topics', 'BSAPI_r_board_topics', 'read'),
		array('POST', 'v1/boards/{id}/topics', 'BSAPI_r_new_topic', 'write:posts'),
		array('GET', 'v1/topics/{id}', 'BSAPI_r_topic', 'read'),
		array('PATCH', 'v1/topics/{id}', 'BSAPI_r_edit_topic', 'moderate'),
		array('DELETE', 'v1/topics/{id}', 'BSAPI_r_delete_topic', 'moderate'),
		array('GET', 'v1/topics/{id}/poll', 'BSAPI_r_poll', 'read'),
		array('GET', 'v1/topics/{id}/posts', 'BSAPI_r_topic_posts', 'read'),
		array('POST', 'v1/topics/{id}/replies', 'BSAPI_r_reply', 'write:posts'),
		array('GET', 'v1/posts/{id}', 'BSAPI_r_post', 'read'),
		array('PATCH', 'v1/posts/{id}', 'BSAPI_r_edit_post', 'write:posts'),
		array('DELETE', 'v1/posts/{id}', 'BSAPI_r_delete_post', 'write:posts'),
		array('POST', 'v1/posts/{id}/like', 'BSAPI_r_like', 'write:posts'),
		array('DELETE', 'v1/posts/{id}/like', 'BSAPI_r_unlike', 'write:posts'),
		array('GET', 'v1/pending', 'BSAPI_r_pending', 'moderate'),
		array('POST', 'v1/posts/{id}/approve', 'BSAPI_r_approve', 'moderate'),
		array('GET', 'v1/attachments/{id}', 'BSAPI_r_attachment', 'read'),
		array('GET', 'v1/unread', 'BSAPI_r_unread', 'alerts'),
		array('POST', 'v1/topics/{id}/read', 'BSAPI_r_topic_read', 'alerts'),
		array('GET', 'v1/alerts', 'BSAPI_r_alerts', 'alerts'),
		array('POST', 'v1/alerts/read', 'BSAPI_r_alerts_read', 'alerts'),
		array('GET', 'v1/members', 'BSAPI_r_members', 'read:members'),
		array('GET', 'v1/members/{id}/posts', 'BSAPI_r_member_posts', 'read:members'),
		array('GET', 'v1/members/{id}', 'BSAPI_r_member', 'read:members'),
		array('GET', 'v1/pm', 'BSAPI_r_pm_list', 'read:pm'),
		array('POST', 'v1/pm', 'BSAPI_r_pm_send', 'write:pm'),
		array('POST', 'v1/pm/{id}/read', 'BSAPI_r_pm_read', 'read:pm'),
		array('GET', 'v1/federation', 'BSAPI_r_federation', 'federation'),
		array('POST', 'v1/automation/events', 'BSAPI_r_automation', 'automation'),
	);
}

/** Routes that a guest (no key) may call when public read is on. */
function BSAPI_public_routes()
{
	return array('v1', 'v1/openapi.json', 'v1/recent', 'v1/stats', 'v1/search', 'v1/boards', 'v1/boards/{id}', 'v1/boards/{id}/topics', 'v1/topics/{id}', 'v1/topics/{id}/poll', 'v1/topics/{id}/posts', 'v1/posts/{id}', 'v1/attachments/{id}');
}

/** Topics, with their first post and the time of the last one. */
function BSAPI_topics_sql($columns = '', $joins = '')
{
	return '
		SELECT t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.id_last_msg, t.num_replies, t.num_views, t.locked, t.is_sticky, t.id_poll, t.approved, t.unapproved_posts,
			m.subject, m.poster_time, COALESCE(mem.real_name, m.poster_name) AS poster_name, ml.poster_time AS last_time, b.count_posts' . $columns . '
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = t.id_first_msg)
			INNER JOIN {db_prefix}messages AS ml ON (ml.id_msg = t.id_last_msg)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = t.id_member_started)' . $joins . '
		WHERE t.approved = {int:yes}
			AND t.id_redirect_topic = {int:no}';
}

/** Loads a topic the caller may see, or throws 404. */
function BSAPI_visible_topic($id)
{
	$t = BSAPI_row(BSAPI_topics_sql() . '
			AND t.id_topic = {int:id}
			AND {query_see_board}', array('id' => (int) $id, 'yes' => 1, 'no' => 0));
	if (!$t)
		throw new BSAPI_Error(404, 'not_found', 'Topic not found');
	return $t;
}

function BSAPI_topic_out($t)
{
	return array(
		'id' => (int) $t['id_topic'],
		'board' => (int) $t['id_board'],
		'subject' => BSAPI_text($t['subject']),
		'starter' => array('id' => (int) $t['id_member_started'], 'name' => BSAPI_unhtml((string) $t['poster_name'])),
		'created' => (int) $t['poster_time'],
		'last_post' => (int) $t['last_time'],
		'replies' => (int) $t['num_replies'],
		'views' => (int) $t['num_views'],
		'locked' => (bool) $t['locked'],
		'sticky' => (bool) $t['is_sticky'],
		'poll' => !empty($t['id_poll']),
		'url' => BSAPI_url('topic', $t['id_topic']),
	);
}

function BSAPI_r_index($p, $b, $ctx)
{
	global $mbname, $boardurl, $modSettings;
	$routes = array();
	foreach (BSAPI_core_routes() as $r)
		$routes[] = array('method' => $r[0], 'path' => '/' . $r[1], 'scope' => $r[3], 'module' => 'core');
	$mods = array();
	foreach (BSAPI_modules() as $id => $m)
	{
		$mods[] = array('id' => $id, 'name' => $m['name'], 'version' => $m['version'], 'scopes' => array_keys($m['scopes']), 'events' => array_keys($m['events']));
		foreach ($m['routes'] as $r)
			$routes[] = array('method' => $r[0], 'path' => '/' . $r[1], 'scope' => $r[3], 'module' => $id);
	}
	return array(200, array(
		'api' => 'BoredSkull API',
		'version' => BSAPI_VERSION,
		'forum' => array('name' => BSAPI_unhtml($mbname), 'url' => $boardurl),
		'authenticated' => !$ctx['public'],
		'scopes' => $ctx['key'] ? $ctx['key']['scope_list'] : array(),
		'public_read' => !empty($modSettings['bsapi_public_read']),
		'federation' => BSAPI_federation_available(),
		'automation_rules' => function_exists('BSAR_emit'),
		'modules' => $mods,
		'routes' => $ctx['public'] ? array_values(array_filter($routes, function ($r) { return $r['scope'] === null || in_array(ltrim($r['path'], '/'), BSAPI_public_routes(), true); })) : $routes,
	));
}

/** GET /v1/openapi.json: an OpenAPI 3.1 description of every endpoint, including modules, for Postman, Insomnia, code generators… */
function BSAPI_r_openapi($p, $b, $ctx)
{
	global $mbname;
	$summaries = array(
		'GET v1' => 'API information and the routes your key can use',
		'GET v1/openapi.json' => 'This document',
		'GET v1/me' => 'The key and its owner',
		'GET v1/recent' => 'Latest posts across visible boards (?since=post ID&order=asc)',
		'GET v1/boards' => 'Boards you can see',
		'GET v1/boards/{id}/topics' => 'Topics in a board',
		'POST v1/boards/{id}/topics' => 'Start a topic',
		'GET v1/topics/{id}' => 'A topic and its first post',
		'GET v1/topics/{id}/posts' => 'Posts in a topic',
		'POST v1/topics/{id}/replies' => 'Reply to a topic',
		'GET v1/posts/{id}' => 'A post',
		'PATCH v1/posts/{id}' => 'Edit a post',
		'DELETE v1/posts/{id}' => 'Delete a post',
		'GET v1/members/{id}' => 'A public member profile',
		'GET v1/pm' => 'Your personal messages (?unread=1)',
		'POST v1/pm' => 'Send a personal message',
		'GET v1/stats' => 'Forum totals',
		'GET v1/search' => 'Search posts (?q=words&board=&member=&before=)',
		'GET v1/boards/{id}' => 'A board, and what you can do in it',
		'PATCH v1/topics/{id}' => 'Lock, stick, rename or move a topic',
		'DELETE v1/topics/{id}' => 'Remove a topic',
		'GET v1/topics/{id}/poll' => "A topic's poll",
		'POST v1/posts/{id}/like' => 'Like a post',
		'DELETE v1/posts/{id}/like' => 'Take back a like',
		'GET v1/pending' => 'Posts waiting for approval',
		'POST v1/posts/{id}/approve' => 'Approve a post or topic',
		'GET v1/attachments/{id}' => 'Download an attachment',
		'GET v1/unread' => 'Topics you have not read',
		'POST v1/topics/{id}/read' => 'Mark a topic as read',
		'GET v1/alerts' => 'Your alerts (?unread=1)',
		'POST v1/alerts/read' => 'Mark alerts as read',
		'GET v1/members' => 'The member list (?q=name)',
		'GET v1/members/{id}/posts' => "A member's posts, newest first (?before=post ID)",
		'POST v1/pm/{id}/read' => 'Mark a personal message as read',
		'GET v1/federation' => 'Federation status',
		'POST v1/automation/events' => 'Start Automation Rules (app keys)',
	);
	$bodies = array(
		'POST v1/boards/{id}/topics' => array('subject' => 'string', 'body' => 'string', 'federate' => 'boolean'),
		'POST v1/topics/{id}/replies' => array('body' => 'string', 'federate' => 'boolean'),
		'PATCH v1/posts/{id}' => array('subject' => 'string', 'body' => 'string', 'reason' => 'string'),
		'PATCH v1/topics/{id}' => array('locked' => 'boolean', 'sticky' => 'boolean', 'subject' => 'string', 'board' => 'integer'),
		'POST v1/alerts/read' => array('ids' => 'array', 'all' => 'boolean'),
		'POST v1/pm' => array('to' => 'array', 'subject' => 'string', 'body' => 'string'),
		'POST v1/automation/events' => array('event_key' => 'string', 'member' => 'integer', 'topic' => 'integer', 'board' => 'integer', 'message' => 'integer', 'value' => 'integer'),
	);
	$paged = array('v1/recent', 'v1/search', 'v1/boards/{id}/topics', 'v1/topics/{id}/posts', 'v1/pending', 'v1/unread', 'v1/alerts', 'v1/members', 'v1/members/{id}/posts', 'v1/pm');
	$queries = array(
		'v1/recent' => array('since' => 'integer', 'order' => 'string', 'html' => 'integer'),
		'v1/search' => array('q' => 'string', 'board' => 'integer', 'member' => 'integer', 'before' => 'integer', 'html' => 'integer'),
		'v1/topics/{id}' => array('html' => 'integer'),
		'v1/topics/{id}/posts' => array('html' => 'integer'),
		'v1/posts/{id}' => array('html' => 'integer'),
		'v1/pending' => array('html' => 'integer'),
		'v1/alerts' => array('unread' => 'integer'),
		'v1/members' => array('q' => 'string'),
		'v1/members/{id}/posts' => array('before' => 'integer', 'html' => 'integer'),
		'v1/pm' => array('unread' => 'integer', 'html' => 'integer'),
	);
	$routes = array();
	foreach (BSAPI_core_routes() as $r)
		$routes[] = array($r, 'core');
	foreach (BSAPI_modules() as $id => $m)
		foreach ($m['routes'] as $r)
			$routes[] = array($r, $id);
	$paths = array();
	foreach ($routes as $item)
	{
		list($r, $module) = $item;
		$sig = $r[0] . ' ' . $r[1];
		$op = array(
			'summary' => isset($summaries[$sig]) ? $summaries[$sig] : $sig,
			'tags' => array($module),
			'responses' => array('200' => array('description' => 'OK'), '4XX' => array('description' => 'Error: {"error":{"code","message"}}')),
		);
		$op['security'] = $r[3] === null ? array(new stdClass()) : array(array('bearer' => array($r[3])), array('apiKey' => array($r[3])));
		if ($r[3] !== null)
			$op['x-scope'] = $r[3];
		if (preg_match_all('~\{([a-z_]+)\}~', $r[1], $mm))
			foreach ($mm[1] as $name)
				$op['parameters'][] = array('name' => $name, 'in' => 'path', 'required' => true, 'schema' => array('type' => 'integer'));
		if ($r[0] === 'GET')
			foreach (isset($queries[$r[1]]) ? $queries[$r[1]] : array() as $name => $type)
				$op['parameters'][] = array('name' => $name, 'in' => 'query', 'schema' => array('type' => $type)) + ($name === 'q' && $r[1] === 'v1/search' ? array('required' => true) : array());
		if ($r[0] === 'GET' && in_array($r[1], $paged, true))
		{
			if (!isset($queries[$r[1]]['before']))
				$op['parameters'][] = array('name' => 'page', 'in' => 'query', 'schema' => array('type' => 'integer', 'minimum' => 1));
			$op['parameters'][] = array('name' => 'limit', 'in' => 'query', 'schema' => array('type' => 'integer', 'minimum' => 1, 'maximum' => 50));
		}
		if ($r[0] !== 'GET' && $r[0] !== 'DELETE')
		{
			$props = array();
			foreach (isset($bodies[$sig]) ? $bodies[$sig] : array() as $k => $type)
				$props[$k] = $type === 'array' ? array('type' => 'array', 'items' => array('type' => 'integer')) : array('type' => $type);
			$op['requestBody'] = array('content' => array('application/json' => array('schema' => array('type' => 'object', 'properties' => $props ? $props : new stdClass()))));
			$op['parameters'][] = array('name' => 'Idempotency-Key', 'in' => 'header', 'schema' => array('type' => 'string', 'maxLength' => 80));
		}
		$paths['/' . $r[1]][strtolower($r[0])] = $op;
	}
	$scopes = array();
	foreach (BSAPI_all_scopes() as $sc => $info)
		$scopes[$sc] = $info['label'];
	$webhooks = array();
	foreach (BSAPI_all_events() as $list)
		foreach ($list as $ev => $label)
			$webhooks[$ev] = array('post' => array('summary' => $label, 'responses' => array('200' => array('description' => 'Any 2xx marks the delivery as done'))));
	return array(200, array(
		'openapi' => '3.1.0',
		'info' => array('title' => BSAPI_unhtml($mbname) . ' API', 'version' => BSAPI_VERSION, 'description' => 'BoredSkull API & Webhooks. Every key acts as a real member and can never do more than that member is allowed to.'),
		'servers' => array(array('url' => rtrim(BSAPI_base_url(), '/'))),
		'components' => array('securitySchemes' => array(
			'bearer' => array('type' => 'http', 'scheme' => 'bearer', 'bearerFormat' => 'bsk_ + 48 hex'),
			'apiKey' => array('type' => 'apiKey', 'in' => 'header', 'name' => 'X-API-Key'),
		)),
		'x-scopes' => $scopes,
		'paths' => $paths,
		'webhooks' => $webhooks,
	));
}

function BSAPI_r_me($p, $b, $ctx)
{
	global $user_info;
	return array(200, array(
		'id' => (int) $user_info['id'],
		'name' => BSAPI_unhtml($user_info['name']),
		'groups' => array_values(array_map('intval', $user_info['groups'])),
		'posts' => (int) $user_info['posts'],
		'unread' => array('messages' => (int) $user_info['unread_messages'], 'alerts' => (int) $user_info['alerts']),
		'key' => array('id' => (int) $ctx['key']['id_key'], 'name' => BSAPI_unhtml($ctx['key']['name']), 'kind' => $ctx['key']['kind'], 'scopes' => $ctx['key']['scope_list'], 'expires' => (int) $ctx['key']['expires_at']),
		'url' => BSAPI_url('member', $user_info['id']),
	));
}

function BSAPI_r_boards($p, $b, $ctx)
{
	return array(200, array('boards' => array_map('BSAPI_board_out', BSAPI_rows(BSAPI_boards_sql() . '
		ORDER BY c.cat_order, b.board_order'))));
}

function BSAPI_r_board_topics($p, $b, $ctx)
{
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$board = BSAPI_row('SELECT b.id_board, b.num_topics FROM {db_prefix}boards AS b WHERE b.id_board = {int:id} AND {query_see_board}', array('id' => $p['id']));
	if (!$board)
		throw new BSAPI_Error(404, 'not_found', 'Board not found');
	$rows = BSAPI_rows(BSAPI_topics_sql() . '
			AND t.id_board = {int:id}
		ORDER BY t.is_sticky DESC, t.id_last_msg DESC
		LIMIT {int:offset}, {int:limit}',
		array('id' => $p['id'], 'yes' => 1, 'no' => 0, 'offset' => $offset, 'limit' => $limit));
	return array(200, array('board' => $p['id'], 'page' => $page, 'limit' => $limit, 'total' => (int) $board['num_topics'], 'topics' => array_map('BSAPI_topic_out', $rows)));
}

function BSAPI_r_topic($p, $b, $ctx)
{
	$t = BSAPI_visible_topic($p['id']);
	$out = BSAPI_topic_out($t);
	$first = BSAPI_posts_out(BSAPI_rows(BSAPI_posts_sql() . '
		WHERE m.id_msg = {int:id}', array('id' => (int) $t['id_first_msg'])), $ctx);
	$out['first_post'] = $first ? $first[0] : null;
	return array(200, $out);
}

function BSAPI_r_topic_posts($p, $b, $ctx)
{
	$t = BSAPI_visible_topic($p['id']);
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	// Find the page's posts from the index alone, then read just those.
	$ids = array();
	foreach (BSAPI_rows('
		SELECT id_msg
		FROM {db_prefix}messages
		WHERE id_topic = {int:id}' . ((int) $t['unapproved_posts'] ? '
			AND approved = {int:yes}' : '') . '
		ORDER BY id_msg
		LIMIT {int:offset}, {int:limit}',
		array('id' => (int) $t['id_topic'], 'yes' => 1, 'offset' => $offset, 'limit' => $limit)) as $row)
		$ids[] = (int) $row['id_msg'];
	$rows = $ids ? BSAPI_rows(BSAPI_posts_sql() . '
		WHERE m.id_msg IN ({array_int:ids})
			AND m.approved = {int:yes}
		ORDER BY m.id_msg', array('ids' => $ids, 'yes' => 1)) : array();
	return array(200, array('topic' => (int) $t['id_topic'], 'page' => $page, 'limit' => $limit, 'total' => (int) $t['num_replies'] + 1, 'posts' => BSAPI_posts_out($rows, $ctx)));
}

function BSAPI_r_post($p, $b, $ctx)
{
	$rows = BSAPI_rows(BSAPI_posts_sql() . '
		WHERE m.id_msg = {int:id}
			AND m.approved = {int:yes}
			AND t.approved = {int:yes}
			AND {query_see_board}', array('id' => $p['id'], 'yes' => 1));
	if (!$rows)
		throw new BSAPI_Error(404, 'not_found', 'Post not found');
	$out = BSAPI_posts_out($rows, $ctx);
	return array(200, $out[0]);
}

/**
 * Latest posts across every board the caller can see (bots, feeds, dashboards).
 * With since and order=asc, a program that keeps the last ID it saw never misses one.
 */
function BSAPI_r_recent($p, $b, $ctx)
{
	global $modSettings;
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$since = BSAPI_qint($ctx['query'], 'since');
	$asc = isset($ctx['query']['order']) && $ctx['query']['order'] === 'asc';
	$recycle = !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
	$max = isset($modSettings['maxMsgID']) ? (int) $modSettings['maxMsgID'] : 0;
	// Look through a slice of the newest posts first (or the oldest since then), and take a bigger
	// one only if too many turned out to be hidden. Otherwise the database sorts the whole forum.
	$rows = array();
	for ($slice = max(100, ($offset + $limit) * 5); $since < $max; $slice *= 10)
	{
		$from = $asc ? $since : max($since, $max - $slice);
		$to = $asc ? min($max, $since + $slice) : $max;
		$rows = BSAPI_rows(BSAPI_posts_sql() . '
		WHERE m.id_msg > {int:from}
			AND m.id_msg <= {int:to}
			AND m.approved = {int:yes}
			AND t.approved = {int:yes}' . ($recycle ? '
			AND m.id_board != {int:recycle}' : '') . '
			AND {query_see_board}
		ORDER BY m.id_msg' . ($asc ? '' : ' DESC') . '
		LIMIT {int:offset}, {int:limit}',
		array('yes' => 1, 'from' => $from, 'to' => $to, 'recycle' => $recycle, 'offset' => $offset, 'limit' => $limit));
		if (count($rows) === $limit || ($from <= $since && $to >= $max))
			break;
	}
	return array(200, array('page' => $page, 'limit' => $limit, 'since' => $since, 'posts' => BSAPI_posts_out($rows, $ctx)));
}

/** Cleans a BBCode body the way SMF's post form does. */
function BSAPI_clean_body($body)
{
	global $smcFunc, $modSettings, $sourcedir;
	require_once($sourcedir . '/Subs-Post.php');
	$body = trim(str_replace("\r", '', (string) $body));
	if ($body === '')
		throw new BSAPI_Error(422, 'invalid_body', 'body is required');
	if (!empty($modSettings['max_messageLength']) && $smcFunc['strlen']($body) > (int) $modSettings['max_messageLength'])
		throw new BSAPI_Error(422, 'invalid_body', 'body is too long (up to ' . (int) $modSettings['max_messageLength'] . ' characters)');
	$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
	preparsecode($body);
	if (trim(strip_tags(parse_bbc($body, false), '<img><iframe><video><audio>')) === '')
		throw new BSAPI_Error(422, 'invalid_body', 'body is empty after formatting');
	return $body;
}

function BSAPI_clean_subject($subject)
{
	global $smcFunc;
	$subject = trim(strtr((string) $subject, array("\r" => '', "\n" => ' ', "\t" => ' ')));
	if ($subject === '' || $smcFunc['strlen']($subject) > 80)
		throw new BSAPI_Error(422, 'invalid_subject', 'subject is required (up to 80 characters)');
	return $smcFunc['htmlspecialchars']($subject, ENT_QUOTES);
}

/** Validates and creates a post as the key owner, with their own permissions. */
function BSAPI_create($board_id, $topic, $subject, $body, $federate, $ctx = array())
{
	global $smcFunc, $sourcedir, $user_info, $txt;
	require_once($sourcedir . '/Subs-Post.php');

	$r = $smcFunc['db_query']('', '
		SELECT b.id_board, b.count_posts, b.redirect
		FROM {db_prefix}boards AS b
		WHERE b.id_board = {int:id}
			AND {query_see_board}',
		array('id' => (int) $board_id)
	);
	$board = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$board)
		throw new BSAPI_Error(404, 'not_found', 'Board not found');
	if ((string) $board['redirect'] !== '')
		throw new BSAPI_Error(422, 'redirect_board', 'This board is a link to another site and cannot hold posts');

	if ($topic)
	{
		if ($topic['locked'] && !allowedTo('moderate_board', $board_id))
			throw new BSAPI_Error(403, 'topic_locked', 'Topic is locked');
		$own = (int) $topic['id_member_started'] === (int) $user_info['id'];
		$can = allowedTo('post_reply_any', $board_id) || ($own && allowedTo('post_reply_own', $board_id));
		if ($can && !BSAPI_posting_moderated())
			$approved = true;
		elseif ($can || allowedTo('post_unapproved_replies_any', $board_id) || ($own && allowedTo('post_unapproved_replies_own', $board_id)))
			$approved = false;
		else
			throw new BSAPI_Error(403, 'forbidden', 'You cannot reply in this topic');
		$prefix = isset($txt['response_prefix']) ? $txt['response_prefix'] : 'Re: ';
		$subject = $smcFunc['htmlspecialchars']($smcFunc['substr']($prefix . BSAPI_unhtml((string) $topic['subject']), 0, 80 + $smcFunc['strlen']($prefix)), ENT_QUOTES);
	}
	else
	{
		$can = allowedTo('post_new', $board_id);
		if ($can && !BSAPI_posting_moderated())
			$approved = true;
		elseif ($can || allowedTo('post_unapproved_topics', $board_id))
			$approved = false;
		else
			throw new BSAPI_Error(403, 'forbidden', 'You cannot start topics in this board');
		$subject = BSAPI_clean_subject($subject);
	}

	$body = BSAPI_clean_body($body);
	BSAPI_flood('post', $ctx);

	$msgOptions = array('id' => 0, 'subject' => $subject, 'body' => $body, 'icon' => 'xx', 'smileys_enabled' => true, 'approved' => $approved);
	$topicOptions = array('id' => $topic ? (int) $topic['id_topic'] : 0, 'board' => (int) $board_id, 'mark_as_read' => true, 'is_approved' => $topic ? !empty($topic['approved']) : $approved, 'lock_mode' => null, 'sticky_mode' => null, 'poll' => null);
	$posterOptions = array('id' => (int) $user_info['id'], 'name' => $user_info['name'], 'email' => $user_info['email'], 'update_post_count' => !$user_info['is_guest'] && (int) $board['count_posts'] === 0);
	if (!createPost($msgOptions, $topicOptions, $posterOptions) || empty($msgOptions['id']))
		throw new BSAPI_Error(500, 'post_failed', 'The post could not be created');

	// "federate" needs the federation scope too, and only approved posts go out.
	$federated = false;
	if ($federate && $approved && !empty($ctx['key']) && in_array('federation', $ctx['key']['scope_list'], true))
		$federated = BSAPI_federate((int) $msgOptions['id'], (int) $topicOptions['id'], (int) $board_id);

	return array(201, array(
		'id' => (int) $msgOptions['id'],
		'topic' => (int) $topicOptions['id'],
		'board' => (int) $board_id,
		'approved' => $approved,
		'federated' => $federated,
		'url' => BSAPI_url('post', $msgOptions['id']),
	));
}

function BSAPI_r_new_topic($p, $b, $ctx)
{
	return BSAPI_create($p['id'], null, BSAPI_str($b, 'subject'), BSAPI_str($b, 'body'), !empty($b['federate']), $ctx);
}

function BSAPI_r_reply($p, $b, $ctx)
{
	$t = BSAPI_visible_topic($p['id']);
	return BSAPI_create((int) $t['id_board'], $t, '', BSAPI_str($b, 'body'), !empty($b['federate']), $ctx);
}

/** A post the key owner can see, including their own unapproved posts. */
function BSAPI_post_for_change($id)
{
	global $smcFunc, $user_info;
	$r = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.id_member, m.poster_name, m.poster_email, m.poster_time, m.approved, m.subject, m.body,
			t.id_topic, t.id_board, t.id_member_started, t.id_first_msg, t.id_last_msg, t.num_replies, t.locked, t.approved AS topic_approved
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE m.id_msg = {int:id}
			AND {query_see_board}
		LIMIT 1',
		array('id' => (int) $id)
	);
	$row = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$row || (!(int) $row['approved'] && (int) $row['id_member'] !== (int) $user_info['id'] && !allowedTo('approve_posts', $row['id_board'])))
		throw new BSAPI_Error(404, 'not_found', 'Post not found');
	return $row;
}

/** PATCH /v1/posts/{id} {"subject","body","reason"}: same rules as SMF's own edit form. */
function BSAPI_r_edit_post($p, $b, $ctx)
{
	global $smcFunc, $sourcedir, $user_info, $modSettings;
	require_once($sourcedir . '/Subs-Post.php');
	$row = BSAPI_post_for_change($p['id']);
	$bid = (int) $row['id_board'];
	$mine = (int) $row['id_member'] === (int) $user_info['id'] && !$user_info['is_guest'];
	$my_topic = (int) $row['id_member_started'] === (int) $user_info['id'];

	if ($row['locked'] && !allowedTo('moderate_board', $bid))
		throw new BSAPI_Error(403, 'topic_locked', 'Topic is locked');
	if ($mine && !allowedTo('modify_any', $bid))
	{
		if ((empty($modSettings['postmod_active']) || $row['approved']) && !empty($modSettings['edit_disable_time']) && $row['poster_time'] + ($modSettings['edit_disable_time'] + 5) * 60 < time())
			throw new BSAPI_Error(403, 'edit_time_passed', 'The time limit for editing this post has passed');
		BSAPI_need($my_topic ? array('modify_own', 'modify_replies') : array('modify_own'), $bid, 'You cannot edit this post');
	}
	else
		BSAPI_need($my_topic ? array('modify_any', 'modify_replies') : array('modify_any'), $bid, 'You cannot edit this post');

	if (!isset($b['subject']) && !isset($b['body']))
		throw new BSAPI_Error(422, 'nothing_to_change', 'Send subject and/or body');
	$msgOptions = array('id' => (int) $row['id_msg']);
	if (isset($b['subject']))
		$msgOptions['subject'] = BSAPI_clean_subject(BSAPI_str($b, 'subject'));
	if (isset($b['body']))
		$msgOptions['body'] = BSAPI_clean_body(BSAPI_str($b, 'body'));
	// SMF takes a missing body for an empty one, and forgets who the post quotes.
	else
		$msgOptions['body'] = $row['body'];
	$reason = $smcFunc['htmlspecialchars'](strtr(trim(BSAPI_str($b, 'reason')), array("\r" => '', "\n" => ' ', "\t" => ' ')));
	if (time() - $row['poster_time'] > (isset($modSettings['edit_wait_time']) ? (int) $modSettings['edit_wait_time'] : 90) || !$mine)
	{
		$msgOptions['modify_time'] = time();
		$msgOptions['modify_name'] = $user_info['name'];
		$msgOptions['modify_reason'] = $smcFunc['substr']($reason, 0, 100);
		$msgOptions['poster_time'] = (int) $row['poster_time'];
	}
	$topicOptions = array('id' => (int) $row['id_topic'], 'board' => $bid, 'mark_as_read' => true, 'lock_mode' => null, 'sticky_mode' => null, 'poll' => null,
		'is_approved' => (bool) $row['topic_approved'], 'first_msg' => (int) $row['id_first_msg'], 'last_msg' => (int) $row['id_last_msg']);
	$posterOptions = array('id' => (int) $row['id_member'], 'name' => $row['poster_name'], 'email' => $row['poster_email'], 'update_post_count' => false);
	modifyPost($msgOptions, $topicOptions, $posterOptions);
	if (!$mine)
		logAction('modify', array('topic' => (int) $row['id_topic'], 'message' => (int) $row['id_msg'], 'member' => (int) $row['id_member'], 'board' => $bid));

	$out = BSAPI_posts_out(BSAPI_rows(BSAPI_posts_sql() . '
		WHERE m.id_msg = {int:id}', array('id' => (int) $row['id_msg'])), $ctx);
	return array(200, $out[0]);
}

/**
 * DELETE /v1/posts/{id}: delete_own / delete_any / delete_replies like the forum.
 * The first post can only go when it is the only post, and then the topic goes with it
 * (needs remove_own / remove_any). Recycle bin settings are respected.
 */
function BSAPI_r_delete_post($p, $b, $ctx)
{
	global $sourcedir, $user_info, $modSettings, $smcFunc;
	$row = BSAPI_post_for_change($p['id']);
	$bid = (int) $row['id_board'];
	$mine = (int) $row['id_member'] === (int) $user_info['id'] && !$user_info['is_guest'];
	$my_topic = (int) $row['id_member_started'] === (int) $user_info['id'] && !$user_info['is_guest'];
	$first = (int) $row['id_first_msg'] === (int) $row['id_msg'];

	if (!allowedTo('delete_any', $bid))
	{
		if ($mine)
		{
			BSAPI_need($my_topic ? array('delete_own', 'delete_replies') : array('delete_own'), $bid, 'You cannot delete this post');
			if (!($my_topic && allowedTo('delete_replies', $bid)) && !empty($modSettings['edit_disable_time']) && $row['poster_time'] + $modSettings['edit_disable_time'] * 60 < time())
				throw new BSAPI_Error(403, 'edit_time_passed', 'The time limit for deleting this post has passed');
		}
		else
			BSAPI_need($my_topic ? array('delete_replies') : array(), $bid, 'You cannot delete this post');
	}
	if ($first)
	{
		if ((int) $row['num_replies'] > 0)
			throw new BSAPI_Error(409, 'first_post', 'This is the first post of a topic with replies. Delete the replies first, or remove the topic on the forum.');
		BSAPI_need($my_topic ? array('remove_any', 'remove_own') : array('remove_any'), $bid, 'You cannot remove this topic');
	}

	require_once($sourcedir . '/RemoveTopic.php');
	// removeMessage()'s return value doesn't say whether it worked (a removed reply returns false), so look.
	removeMessage((int) $row['id_msg']);
	$r = $smcFunc['db_query']('', 'SELECT id_board FROM {db_prefix}messages WHERE id_msg = {int:id}', array('id' => (int) $row['id_msg']));
	$left = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if ($left && (int) $left['id_board'] === $bid)
		throw new BSAPI_Error(500, 'delete_failed', 'The post could not be deleted');
	if (!$mine)
		logAction('delete', array('topic' => (int) $row['id_topic'], 'subject' => $row['subject'], 'member' => (int) $row['id_member'], 'board' => $bid));
	return array(200, array('deleted' => true, 'id' => (int) $row['id_msg'], 'topic' => (int) $row['id_topic'], 'topic_deleted' => $first, 'recycled' => (bool) $left));
}

function BSAPI_r_member($p, $b, $ctx)
{
	global $smcFunc;
	if (!allowedTo('profile_view'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot view profiles');
	$r = $smcFunc['db_query']('', '
		SELECT mem.id_member, mem.real_name, mem.posts, mem.date_registered, mem.last_login, mem.id_group, mem.id_post_group, mem.is_activated, mem.show_online,
			mg.group_name, pg.group_name AS post_group
		FROM {db_prefix}members AS mem
			LEFT JOIN {db_prefix}membergroups AS mg ON (mg.id_group = mem.id_group)
			LEFT JOIN {db_prefix}membergroups AS pg ON (pg.id_group = mem.id_post_group)
		WHERE mem.id_member = {int:id}
		LIMIT 1',
		array('id' => $p['id'])
	);
	$m = $smcFunc['db_fetch_assoc']($r);
	$smcFunc['db_free_result']($r);
	if (!$m || (int) $m['is_activated'] !== 1)
		throw new BSAPI_Error(404, 'not_found', 'Member not found');
	$out = array(
		'id' => (int) $m['id_member'],
		'name' => BSAPI_unhtml($m['real_name']),
		'posts' => (int) $m['posts'],
		'registered' => (int) $m['date_registered'],
		'group' => BSAPI_unhtml((string) ($m['group_name'] !== null && $m['group_name'] !== '' ? $m['group_name'] : $m['post_group'])),
		'url' => BSAPI_url('member', $m['id_member']),
	);
	// Last active only when the member shows their online status (or the caller moderates).
	if (!empty($m['show_online']) || allowedTo('moderate_forum'))
		$out['last_active'] = (int) $m['last_login'];
	return array(200, $out);
}

function BSAPI_r_pm_list($p, $b, $ctx)
{
	global $smcFunc, $user_info;
	if (!allowedTo('pm_read'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot read personal messages');
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$unread = !empty($ctx['query']['unread']);
	$r = $smcFunc['db_query']('', '
		SELECT pm.id_pm, pm.id_member_from, COALESCE(mem.real_name, pm.from_name) AS from_name, pm.msgtime, pm.subject, pm.body, pm.id_pm_head, pmr.is_read
		FROM {db_prefix}pm_recipients AS pmr
			INNER JOIN {db_prefix}personal_messages AS pm ON (pm.id_pm = pmr.id_pm)
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = pm.id_member_from)
		WHERE pmr.id_member = {int:me}
			AND pmr.deleted = {int:no}' . ($unread ? '
			AND (pmr.is_read & 1) = 0' : '') . '
		ORDER BY pm.id_pm DESC
		LIMIT {int:offset}, {int:limit}',
		array('me' => (int) $user_info['id'], 'no' => 0, 'offset' => $offset, 'limit' => $limit)
	);
	$out = array();
	while ($row = $smcFunc['db_fetch_assoc']($r))
	{
		$body = (string) $row['body'];
		censorText($body);
		$out[] = array('id' => (int) $row['id_pm'], 'conversation' => (int) $row['id_pm_head'], 'from' => array('id' => (int) $row['id_member_from'], 'name' => BSAPI_unhtml($row['from_name'])), 'time' => (int) $row['msgtime'],
			'subject' => BSAPI_text($row['subject']), 'body' => BSAPI_unhtml(str_replace('<br>', "\n", $body)), 'read' => (bool) ((int) $row['is_read'] & 1))
				+ (isset($ctx['query']['html']) && $ctx['query']['html'] === '0' ? array() : array('body_html' => parse_bbc($body, true, 'pm' . (int) $row['id_pm'])));
	}
	$smcFunc['db_free_result']($r);
	return array(200, array('page' => $page, 'limit' => $limit, 'unread_only' => $unread, 'messages' => $out));
}

function BSAPI_r_pm_send($p, $b, $ctx)
{
	global $sourcedir, $smcFunc, $user_info, $modSettings;
	if (!allowedTo('pm_send'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot send personal messages');
	$to = array_values(array_unique(array_filter(array_map('intval', isset($b['to']) && is_array($b['to']) ? array_filter($b['to'], 'is_scalar') : array()))));
	if (count($to) > 10)
		throw new BSAPI_Error(422, 'too_many_recipients', 'Up to 10 members at a time');
	$subject = trim(BSAPI_str($b, 'subject'));
	$body = trim(str_replace("\r", '', BSAPI_str($b, 'body')));
	if (!$to || $subject === '' || $smcFunc['strlen']($subject) > 100 || $body === '' || $smcFunc['strlen']($body) > (!empty($modSettings['max_pm_length']) ? (int) $modSettings['max_pm_length'] : 10000))
		throw new BSAPI_Error(422, 'invalid_pm', 'to (up to 10 member IDs), subject (up to 100) and body are required');

	// Same hourly limit as the forum's PM form (Admin > Personal messages), for personal keys.
	if (!empty($ctx['key']) && $ctx['key']['kind'] !== 'app' && !allowedTo(array('admin_forum', 'moderate_forum', 'send_mail')) && !empty($modSettings['pm_spam_settings']))
	{
		list($max_recipients, , $per_hour) = array_pad(explode(',', $modSettings['pm_spam_settings']), 3, 0);
		if ((int) $max_recipients && count($to) > (int) $max_recipients)
			throw new BSAPI_Error(422, 'too_many_recipients', 'Too many recipients');
		if ((int) $per_hour)
		{
			$r = $smcFunc['db_query']('', '
				SELECT COUNT(pr.id_member) AS c
				FROM {db_prefix}personal_messages AS pm
					INNER JOIN {db_prefix}pm_recipients AS pr ON (pr.id_pm = pm.id_pm)
				WHERE pm.id_member_from = {int:me}
					AND pm.msgtime > {int:since}',
				array('me' => (int) $user_info['id'], 'since' => time() - 3600)
			);
			list($sent_hour) = $smcFunc['db_fetch_row']($r);
			$smcFunc['db_free_result']($r);
			if ((int) $sent_hour + count($to) > (int) $per_hour)
				throw new BSAPI_Error(429, 'pm_hourly_limit', 'You have sent too many personal messages in the last hour');
		}
	}
	BSAPI_flood('pm', $ctx);

	require_once($sourcedir . '/Subs-Post.php');
	// sendpm() escapes and pre-parses the subject and body itself. Keep a copy in the sender's outbox, as the forum does.
	$result = sendpm(array('to' => $to, 'bcc' => array()), $subject, $body, true);
	$sent = is_array($result) && !empty($result['sent']) ? array_values(array_map('intval', array_keys((array) $result['sent']))) : array();
	$failed = array();
	if (is_array($result) && !empty($result['failed']))
		foreach ((array) $result['failed'] as $id => $why)
			$failed[] = array('id' => (int) $id, 'reason' => BSAPI_plain($why));
	return array($sent ? 201 : 422, array('sent' => $sent, 'failed' => $failed));
}

/** True when the Federation mod has registered itself with the API. */
function BSAPI_federation_available()
{
	$m = BSAPI_modules();
	return isset($m['federation']);
}

/**
 * Asks Federation to publish a post. Federation answers through
 * integrate_bsapi_federate(&$done, $msg, $topic, $board, $member).
 */
function BSAPI_federate($msg, $topic, $board)
{
	global $user_info;
	$done = false;
	if (function_exists('call_integration_hook'))
	{
		try
		{
			call_integration_hook('integrate_bsapi_federate', array(&$done, $msg, $topic, $board, (int) $user_info['id']));
		}
		catch (Throwable $e)
		{
			log_error('BoredSkull API: Federation bridge failed for msg ' . (int) $msg, 'general');
			$done = false;
		}
	}
	return (bool) $done;
}

function BSAPI_r_federation($p, $b, $ctx)
{
	$mods = BSAPI_modules();
	$status = array();
	if (function_exists('call_integration_hook'))
		call_integration_hook('integrate_bsapi_federation_status', array(&$status));
	return array(200, array(
		'available' => isset($mods['federation']),
		'version' => isset($mods['federation']) ? $mods['federation']['version'] : null,
		'status' => is_array($status) ? $status : array(),
		'events' => BSAPI_ecosystem_events()['federation'],
	));
}

function BSAPI_r_automation($p, $b, $ctx)
{
	global $user_info;
	if (!function_exists('BSAR_emit'))
		throw new BSAPI_Error(501, 'automation_unavailable', 'Automation Rules is not installed');
	$event = isset($b['event_key']) ? (string) $b['event_key'] : '';
	if (!preg_match('/^[A-Za-z0-9:_-]{1,90}$/', $event))
		throw new BSAPI_Error(422, 'invalid_event_key', 'event_key must be 1-90 characters: letters, numbers, : _ -');
	$payload = array('member' => isset($b['member']) ? (int) $b['member'] : (int) $user_info['id']);
	foreach (array('topic', 'board', 'message', 'value') as $k)
		if (isset($b[$k]))
			$payload[$k] = (int) $b[$k];
	BSAR_emit('bsapi_external', 'api:' . (int) $ctx['key']['id_key'] . ':' . $event, $payload);
	return array(202, array('queued' => true, 'event_key' => $event));
}

/* ------------------------------------------------------------------------
 * New in 1.1.0
 * --------------------------------------------------------------------- */

function BSAPI_board_out($row)
{
	return array('id' => (int) $row['id_board'], 'name' => BSAPI_unhtml($row['name']), 'description' => BSAPI_unhtml($row['description']), 'parent' => (int) $row['id_parent'],
		'category' => array('id' => (int) $row['id_cat'], 'name' => BSAPI_unhtml($row['cat_name'])), 'topics' => (int) $row['num_topics'], 'posts' => (int) $row['num_posts'], 'url' => BSAPI_url('board', $row['id_board']),
		'redirect' => (string) $row['redirect']);
}

function BSAPI_boards_sql()
{
	return '
		SELECT b.id_board, b.name, b.description, b.id_cat, c.name AS cat_name, b.num_topics, b.num_posts, b.id_parent, b.redirect
		FROM {db_prefix}boards AS b
			INNER JOIN {db_prefix}categories AS c ON (c.id_cat = b.id_cat)
		WHERE {query_see_board}';
}

/** GET /v1/boards/{id}: one board, and what the caller may do there. */
function BSAPI_r_board($p, $b, $ctx)
{
	$row = BSAPI_row(BSAPI_boards_sql() . '
			AND b.id_board = {int:id}', array('id' => $p['id']));
	if (!$row)
		throw new BSAPI_Error(404, 'not_found', 'Board not found');
	$out = BSAPI_board_out($row);
	$out['can'] = array(
		'start_topics' => $out['redirect'] === '' && (allowedTo('post_new', $p['id']) || allowedTo('post_unapproved_topics', $p['id'])),
		'reply' => $out['redirect'] === '' && (allowedTo('post_reply_any', $p['id']) || allowedTo('post_unapproved_replies_any', $p['id'])),
		'moderate' => allowedTo('moderate_board', $p['id']),
	);
	return array(200, $out);
}

function BSAPI_r_stats($p, $b, $ctx)
{
	global $modSettings;
	$n = function ($k) use ($modSettings) { return isset($modSettings[$k]) ? (int) $modSettings[$k] : 0; };
	return array(200, array('members' => $n('totalMembers'), 'posts' => $n('totalMessages'), 'topics' => $n('totalTopics'), 'latest_post' => $n('maxMsgID'),
		'newest_member' => array('id' => $n('latestMember'), 'name' => BSAPI_unhtml(isset($modSettings['latestRealName']) ? $modSettings['latestRealName'] : '')), 'most_online' => $n('mostOnline')));
}

/**
 * GET /v1/search?q=words[&board=][&member=][&before=]: newest first. Every word must appear
 * in the subject or the text. Each call looks through up to 20,000 posts, so it stays
 * quick on a big forum; "next_before" in the answer carries on from there.
 */
function BSAPI_r_search($p, $b, $ctx)
{
	global $smcFunc, $modSettings;
	if (!allowedTo('search_posts'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot search');
	$q = isset($ctx['query']['q']) && is_string($ctx['query']['q']) ? trim(BSAPI_unhtml($ctx['query']['q'])) : '';
	$words = array_slice(array_values(array_unique(array_filter(preg_split('~\s+~u', $q) ?: array(), function ($w) { return strlen($w) > 1; }))), 0, 6);
	if (!$words)
		throw new BSAPI_Error(422, 'invalid_search', 'q needs at least one word of two letters or more');
	list($limit) = BSAPI_paging($ctx['query']);
	BSAPI_flood('search', $ctx);

	$max = isset($modSettings['maxMsgID']) ? (int) $modSettings['maxMsgID'] : 0;
	$before = min($max + 1, BSAPI_qint($ctx['query'], 'before', $max + 1) ?: $max + 1);
	$from = max(1, $before - 20000);
	$params = array('before' => $before, 'from' => $from, 'yes' => 1, 'limit' => $limit, 'board' => BSAPI_qint($ctx['query'], 'board'), 'member' => BSAPI_qint($ctx['query'], 'member'),
		'recycle' => !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0);
	$where = '';
	foreach ($words as $i => $w)
	{
		$where .= '
			AND (LOWER(m.subject) LIKE {string:w' . $i . '} OR LOWER(m.body) LIKE {string:w' . $i . '})';
		$params['w' . $i] = '%' . strtr($smcFunc['strtolower'](BSAPI_stored($w)), array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%';
	}
	$rows = BSAPI_rows(BSAPI_posts_sql() . '
		WHERE m.id_msg < {int:before}
			AND m.id_msg >= {int:from}
			AND m.approved = {int:yes}
			AND t.approved = {int:yes}' . $where . ($params['board'] ? '
			AND m.id_board = {int:board}' : '') . ($params['member'] ? '
			AND m.id_member = {int:member}' : '') . ($params['recycle'] ? '
			AND m.id_board != {int:recycle}' : '') . '
			AND {query_see_board}
		ORDER BY m.id_msg DESC
		LIMIT {int:limit}', $params);
	$next = count($rows) === $limit ? (int) $rows[$limit - 1]['id_msg'] : $from;
	return array(200, array('q' => implode(' ', $words), 'limit' => $limit, 'next_before' => $next > 1 ? $next : null, 'posts' => BSAPI_posts_out($rows, $ctx)));
}

/** GET /v1/topics/{id}/poll. Results stay hidden exactly when the forum hides them. */
function BSAPI_r_poll($p, $b, $ctx)
{
	global $user_info, $modSettings;
	$t = BSAPI_visible_topic($p['id']);
	$poll = empty($modSettings['pollMode']) || !allowedTo('poll_view', (int) $t['id_board']) ? null : BSAPI_row('
		SELECT p.id_poll, p.question, p.voting_locked, p.max_votes, p.expire_time, p.hide_results, p.change_vote, p.id_member, p.num_guest_voters
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}polls AS p ON (p.id_poll = t.id_poll)
		WHERE t.id_topic = {int:id}', array('id' => (int) $t['id_topic']));
	if (!$poll)
		throw new BSAPI_Error(404, 'not_found', 'This topic has no poll you can see');
	$mine = array();
	if (!$user_info['is_guest'])
		foreach (BSAPI_rows('SELECT id_choice FROM {db_prefix}log_polls WHERE id_poll = {int:id} AND id_member = {int:me}', array('id' => (int) $poll['id_poll'], 'me' => (int) $user_info['id'])) as $row)
			$mine[] = (int) $row['id_choice'];
	$expired = !empty($poll['expire_time']) && (int) $poll['expire_time'] < time();
	$own = !$user_info['is_guest'] && (int) $t['id_member_started'] === (int) $user_info['id'];
	$results = allowedTo('moderate_board', (int) $t['id_board']) || (int) $poll['hide_results'] === 0 || ((int) $poll['hide_results'] === 1 && $mine) || $expired;
	$options = array();
	foreach (BSAPI_rows('SELECT id_choice, label, votes FROM {db_prefix}poll_choices WHERE id_poll = {int:id} ORDER BY id_choice', array('id' => (int) $poll['id_poll'])) as $row)
		$options[] = array('id' => (int) $row['id_choice'], 'label' => BSAPI_text($row['label']), 'votes' => $results ? (int) $row['votes'] : null, 'mine' => in_array((int) $row['id_choice'], $mine, true));
	$voters = BSAPI_row('SELECT COUNT(DISTINCT id_member) AS c FROM {db_prefix}log_polls WHERE id_poll = {int:id} AND id_member != {int:guest}', array('id' => (int) $poll['id_poll'], 'guest' => 0));
	return array(200, array(
		'topic' => (int) $t['id_topic'],
		'question' => BSAPI_text($poll['question']),
		'options' => $options,
		'voters' => (int) $voters['c'] + (int) $poll['num_guest_voters'],
		'max_votes' => (int) $poll['max_votes'],
		'expires' => (int) $poll['expire_time'],
		'closed' => $expired || !empty($poll['voting_locked']),
		'results_visible' => (bool) $results,
	));
}

/** GET /v1/attachments/{id}: the file itself. */
function BSAPI_r_attachment($p, $b, $ctx)
{
	global $modSettings, $smcFunc;
	$a = empty($modSettings['attachmentEnable']) ? null : BSAPI_row('
		SELECT a.id_attach, a.filename, a.file_hash, a.id_folder, a.mime_type, a.size, a.attachment_type, m.id_board
		FROM {db_prefix}attachments AS a
			INNER JOIN {db_prefix}messages AS m ON (m.id_msg = a.id_msg)
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = m.id_board)
		WHERE a.id_attach = {int:id}
			AND a.approved = {int:yes}
			AND m.approved = {int:yes}
			AND t.approved = {int:yes}
			AND {query_see_board}', array('id' => $p['id'], 'yes' => 1));
	if (!$a || !allowedTo('view_attachments', (int) $a['id_board']))
		throw new BSAPI_Error(404, 'not_found', 'Attachment not found');
	$file = getAttachmentFilename($a['filename'], $a['id_attach'], $a['id_folder'], false, $a['file_hash']);
	if (!is_file($file) || !is_readable($file))
		throw new BSAPI_Error(404, 'not_found', 'The file is missing');
	if ((int) $a['attachment_type'] === 0)
		$smcFunc['db_query']('', 'UPDATE {db_prefix}attachments SET downloads = downloads + 1 WHERE id_attach = {int:id}', array('id' => (int) $a['id_attach']));
	return array(200, new BSAPI_File($file, BSAPI_unhtml($a['filename']), (string) $a['mime_type']));
}

/** GET /v1/members?q=name */
function BSAPI_r_members($p, $b, $ctx)
{
	global $smcFunc;
	if (!allowedTo('view_mlist'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot view the member list');
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$q = isset($ctx['query']['q']) && is_string($ctx['query']['q']) ? trim(BSAPI_unhtml($ctx['query']['q'])) : '';
	$rows = BSAPI_rows('
		SELECT id_member, real_name, posts, date_registered
		FROM {db_prefix}members
		WHERE is_activated = {int:active}' . ($q !== '' ? '
			AND LOWER(real_name) LIKE {string:q}' : '') . '
		ORDER BY id_member
		LIMIT {int:offset}, {int:limit}',
		array('active' => 1, 'offset' => $offset, 'limit' => $limit, 'q' => '%' . strtr($smcFunc['strtolower'](BSAPI_stored($q)), array('\\' => '\\\\', '%' => '\\%', '_' => '\\_')) . '%'));
	$out = array();
	foreach ($rows as $m)
		$out[] = array('id' => (int) $m['id_member'], 'name' => BSAPI_unhtml($m['real_name']), 'posts' => (int) $m['posts'], 'registered' => (int) $m['date_registered'], 'url' => BSAPI_url('member', $m['id_member']));
	return array(200, array('page' => $page, 'limit' => $limit, 'members' => $out));
}

/** GET /v1/members/{id}/posts: newest first. */
function BSAPI_r_member_posts($p, $b, $ctx)
{
	global $modSettings, $user_info;
	if (!allowedTo('profile_view') && $p['id'] !== (int) $user_info['id'])
		throw new BSAPI_Error(403, 'forbidden', 'You cannot view profiles');
	list($limit) = BSAPI_paging($ctx['query']);
	$before = BSAPI_qint($ctx['query'], 'before');
	$recycle = !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
	// Take the member's newest posts from the index, 200 at a time, and keep the ones the caller may see.
	$rows = array();
	$next = null;
	for ($round = 0; $round < 10 && count($rows) < $limit; $round++)
	{
		$ids = array();
		foreach (BSAPI_rows('
			SELECT id_msg
			FROM {db_prefix}messages
			WHERE id_member = {int:id}' . ($before ? '
				AND id_msg < {int:before}' : '') . '
			ORDER BY id_member DESC, id_msg DESC
			LIMIT 200', array('id' => $p['id'], 'before' => $before)) as $row)
			$ids[] = (int) $row['id_msg'];
		if (!$ids)
			break;
		$before = $ids[count($ids) - 1];
		$next = count($ids) === 200 ? $before : null;
		$rows = array_merge($rows, BSAPI_rows(BSAPI_posts_sql() . '
			WHERE m.id_msg IN ({array_int:ids})
				AND m.approved = {int:yes}
				AND t.approved = {int:yes}' . ($recycle ? '
				AND m.id_board != {int:recycle}' : '') . '
				AND {query_see_board}
			ORDER BY m.id_msg DESC
			LIMIT {int:limit}',
			array('ids' => $ids, 'yes' => 1, 'recycle' => $recycle, 'limit' => $limit)));
		if ($next === null)
			break;
	}
	$rows = array_slice($rows, 0, $limit);
	if (count($rows) === $limit)
		$next = (int) $rows[$limit - 1]['id_msg'];
	return array(200, array('member' => $p['id'], 'limit' => $limit, 'next_before' => $next, 'posts' => BSAPI_posts_out($rows, $ctx)));
}

/* ---- Alerts and unread ---- */

function BSAPI_r_alerts($p, $b, $ctx)
{
	global $user_info, $sourcedir;
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$unread = !empty($ctx['query']['unread']);
	require_once($sourcedir . '/Profile-View.php');
	loadLanguage('Alerts');
	$out = array();
	foreach (fetch_alerts((int) $user_info['id'], !$unread, $limit, $offset) as $id => $a)
		$out[] = array(
			'id' => (int) $id,
			'type' => $a['content_type'] . '_' . $a['content_action'],
			'text' => BSAPI_plain(isset($a['text']) ? $a['text'] : ''),
			'from' => array('id' => (int) $a['sender_id'], 'name' => BSAPI_unhtml((string) $a['sender_name'])),
			'time' => (int) $a['alert_time'],
			'read' => (int) $a['is_read'] > 0,
			'url' => isset($a['target_href']) ? (string) $a['target_href'] : '',
		);
	return array(200, array('page' => $page, 'limit' => $limit, 'unread' => (int) $user_info['alerts'], 'alerts' => $out));
}

/** POST /v1/alerts/read {"ids":[1,2]} or {"all":true} */
function BSAPI_r_alerts_read($p, $b, $ctx)
{
	global $user_info, $sourcedir;
	require_once($sourcedir . '/Profile-Modify.php');
	$ids = isset($b['ids']) && is_array($b['ids']) ? array_slice(array_values(array_filter(array_map('intval', array_filter($b['ids'], 'is_scalar')))), 0, 200) : array();
	if (!$ids && empty($b['all']))
		throw new BSAPI_Error(422, 'invalid_alerts', 'Send ids (up to 200) or "all": true');
	if (!$ids)
		foreach (BSAPI_rows('SELECT id_alert FROM {db_prefix}user_alerts WHERE id_member = {int:me} AND is_read = {int:no}', array('me' => (int) $user_info['id'], 'no' => 0)) as $row)
			$ids[] = (int) $row['id_alert'];
	return array(200, array('unread' => $ids ? (int) alert_mark((int) $user_info['id'], $ids, 1) : 0));
}

/** GET /v1/unread: topics with posts the member hasn't read, newest first. */
function BSAPI_r_unread($p, $b, $ctx)
{
	global $user_info, $modSettings;
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$recycle = !empty($modSettings['recycle_enable']) && !empty($modSettings['recycle_board']) ? (int) $modSettings['recycle_board'] : 0;
	$rows = BSAPI_rows(BSAPI_topics_sql(', COALESCE(lt.id_msg, lmr.id_msg, -1) + 1 AS new_from', '
			LEFT JOIN {db_prefix}log_topics AS lt ON (lt.id_topic = t.id_topic AND lt.id_member = {int:me})
			LEFT JOIN {db_prefix}log_mark_read AS lmr ON (lmr.id_board = t.id_board AND lmr.id_member = {int:me})') . '
			AND t.id_last_msg > COALESCE(lt.id_msg, lmr.id_msg, 0)' . ($recycle ? '
			AND t.id_board != {int:recycle}' : '') . '
			AND {query_wanna_see_board}
		ORDER BY t.id_last_msg DESC
		LIMIT {int:offset}, {int:limit}',
		array('yes' => 1, 'no' => 0, 'me' => (int) $user_info['id'], 'recycle' => $recycle, 'offset' => $offset, 'limit' => $limit));
	$out = array();
	foreach ($rows as $row)
		$out[] = BSAPI_topic_out($row) + array('first_unread_url' => BSAPI_url('topic', $row['id_topic']) . '.new#new');
	foreach ($out as $i => $t)
		$out[$i]['first_unread_url'] = substr($t['url'], 0, -2) . '.msg' . max((int) $rows[$i]['new_from'], (int) $rows[$i]['id_first_msg']) . '#new';
	return array(200, array('page' => $page, 'limit' => $limit, 'topics' => $out));
}

/** POST /v1/topics/{id}/read */
function BSAPI_r_topic_read($p, $b, $ctx)
{
	global $user_info, $smcFunc;
	$t = BSAPI_visible_topic($p['id']);
	$row = BSAPI_row('SELECT unwatched, id_msg FROM {db_prefix}log_topics WHERE id_topic = {int:id} AND id_member = {int:me}', array('id' => (int) $t['id_topic'], 'me' => (int) $user_info['id']));
	if (!$row || (int) $row['id_msg'] < (int) $t['id_last_msg'])
		$smcFunc['db_insert']('replace', '{db_prefix}log_topics',
			array('id_member' => 'int', 'id_topic' => 'int', 'id_msg' => 'int', 'unwatched' => 'int'),
			array((int) $user_info['id'], (int) $t['id_topic'], (int) $t['id_last_msg'], $row ? (int) $row['unwatched'] : 0),
			array('id_member', 'id_topic'));
	return array(200, array('topic' => (int) $t['id_topic'], 'read' => true));
}

/** POST /v1/pm/{id}/read */
function BSAPI_r_pm_read($p, $b, $ctx)
{
	global $user_info, $smcFunc;
	if (!allowedTo('pm_read'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot read personal messages');
	$pm = BSAPI_row('SELECT is_read FROM {db_prefix}pm_recipients WHERE id_pm = {int:id} AND id_member = {int:me} AND deleted = {int:no}', array('id' => $p['id'], 'me' => (int) $user_info['id'], 'no' => 0));
	if (!$pm)
		throw new BSAPI_Error(404, 'not_found', 'Message not found');
	if (!((int) $pm['is_read'] & 1))
	{
		// SMF's own markMessages() needs the personal message page's labels, so do the same thing here.
		$smcFunc['db_query']('', 'UPDATE {db_prefix}pm_recipients SET is_read = is_read | 1 WHERE id_pm = {int:id} AND id_member = {int:me} AND NOT (is_read & 1 >= 1)', array('id' => $p['id'], 'me' => (int) $user_info['id']));
		$left = BSAPI_row('SELECT COUNT(*) AS c FROM {db_prefix}pm_recipients WHERE id_member = {int:me} AND NOT (is_read & 1 >= 1) AND deleted = {int:no}', array('me' => (int) $user_info['id'], 'no' => 0));
		cache_put_data('labelCounts:' . (int) $user_info['id'], null);
		updateMemberData((int) $user_info['id'], array('unread_messages' => (int) $left['c']));
	}
	return array(200, array('id' => $p['id'], 'read' => true));
}

/* ---- Likes ---- */

function BSAPI_r_like($p, $b, $ctx)
{
	return BSAPI_set_like($p['id'], true);
}

function BSAPI_r_unlike($p, $b, $ctx)
{
	return BSAPI_set_like($p['id'], false);
}

/** Goes through SMF's own Likes class, so alerts and other mods' like hooks work as usual. */
function BSAPI_set_like($id, $like)
{
	global $sourcedir, $modSettings, $user_info;
	if (empty($modSettings['enable_likes']))
		throw new BSAPI_Error(403, 'likes_off', 'Likes are switched off');
	$row = BSAPI_row(BSAPI_posts_sql() . ' WHERE m.id_msg = {int:id} AND m.approved = {int:yes} AND t.approved = {int:yes} AND {query_see_board}', array('id' => $id, 'yes' => 1));
	if (!$row)
		throw new BSAPI_Error(404, 'not_found', 'Post not found');
	if ((int) $row['id_member'] === (int) $user_info['id'] || !allowedTo('likes_like'))
		throw new BSAPI_Error(403, 'forbidden', 'You cannot like this post');
	$has = (bool) BSAPI_row('SELECT id_member FROM {db_prefix}user_likes WHERE content_id = {int:id} AND content_type = {string:msg} AND id_member = {int:me}', array('id' => $id, 'msg' => 'msg', 'me' => (int) $user_info['id']));
	$likes = (int) $row['likes'];
	if ($has !== $like)
	{
		require_once($sourcedir . '/Likes.php');
		require_once(__DIR__ . '/BSApiLikes.php');
		$likes = BSAPI_Likes::toggle($id);
	}
	return array(200, array('id' => $id, 'liked' => $like, 'likes' => $likes));
}

/* ---- Moderation (scope: moderate). The key's owner still needs the forum's own permissions. ---- */

function BSAPI_bool($b, $field)
{
	if (!is_bool($b[$field]))
		throw new BSAPI_Error(422, 'invalid_field', $field . ' must be true or false');
	return $b[$field];
}

/** PATCH /v1/topics/{id} {"locked","sticky","subject","board"} */
function BSAPI_r_edit_topic($p, $b, $ctx)
{
	global $smcFunc, $sourcedir, $user_info;
	$t = BSAPI_visible_topic($p['id']);
	$id = (int) $t['id_topic'];
	$bid = (int) $t['id_board'];
	$own = !$user_info['is_guest'] && (int) $t['id_member_started'] === (int) $user_info['id'];
	if (!array_intersect_key($b, array('locked' => 1, 'sticky' => 1, 'subject' => 1, 'board' => 1)))
		throw new BSAPI_Error(422, 'nothing_to_change', 'Send locked, sticky, subject and/or board');

	// Check everything first, so a refusal never leaves half the changes made.
	$lock = $sticky = $move = null;
	if (isset($b['locked']) && BSAPI_bool($b, 'locked') !== (bool) $t['locked'])
	{
		BSAPI_need($own ? array('lock_any', 'lock_own') : array('lock_any'), $bid, 'You cannot lock or unlock this topic');
		$any = allowedTo('lock_any', $bid);
		if (!$b['locked'] && (int) $t['locked'] === 1 && !$any)
			throw new BSAPI_Error(403, 'forbidden', 'A moderator locked this topic');
		$lock = $b['locked'] ? ($any ? 1 : 2) : 0;
	}
	if (isset($b['sticky']) && BSAPI_bool($b, 'sticky') !== (bool) $t['is_sticky'])
	{
		BSAPI_need('make_sticky', $bid, 'You cannot make topics sticky');
		$sticky = $b['sticky'] ? 1 : 0;
	}
	if (isset($b['board']))
	{
		if (!is_int($b['board']))
			throw new BSAPI_Error(422, 'invalid_field', 'board must be a board ID');
		if ($b['board'] !== $bid)
		{
			BSAPI_need($own ? array('move_any', 'move_own') : array('move_any'), $bid, 'You cannot move this topic');
			$move = BSAPI_row('SELECT b.id_board, b.count_posts FROM {db_prefix}boards AS b WHERE b.id_board = {int:id} AND b.redirect = {string:none} AND {query_see_board}', array('id' => $b['board'], 'none' => ''));
			if (!$move)
				throw new BSAPI_Error(422, 'invalid_board', 'There is no such board to move it to');
		}
	}
	if (isset($b['subject']))
		BSAPI_clean_subject(BSAPI_str($b, 'subject'));

	require_once($sourcedir . '/Subs-Post.php');
	if (isset($b['subject']))
		BSAPI_r_edit_post(array('id' => (int) $t['id_first_msg']), array('subject' => $b['subject']), $ctx);
	if ($lock !== null)
	{
		$smcFunc['db_query']('', 'UPDATE {db_prefix}topics SET locked = {int:v} WHERE id_topic = {int:id}', array('v' => $lock, 'id' => $id));
		if (allowedTo('lock_any', $bid))
			logAction($lock ? 'lock' : 'unlock', array('topic' => $id, 'board' => $bid));
		sendNotifications($id, $lock ? 'lock' : 'unlock');
	}
	if ($sticky !== null)
	{
		$smcFunc['db_query']('', 'UPDATE {db_prefix}topics SET is_sticky = {int:v} WHERE id_topic = {int:id}', array('v' => $sticky, 'id' => $id));
		logAction($sticky ? 'sticky' : 'unsticky', array('topic' => $id, 'board' => $bid));
		if ($sticky)
			sendNotifications($id, 'sticky');
	}
	if ($move)
	{
		require_once($sourcedir . '/MoveTopic.php');
		// Boards can differ in whether posts count towards a member's total.
		if ((int) $move['count_posts'] !== (int) $t['count_posts'])
			foreach (BSAPI_rows('SELECT id_member, COUNT(*) AS c FROM {db_prefix}messages WHERE id_topic = {int:id} AND approved = {int:yes} AND id_member != {int:guest} GROUP BY id_member', array('id' => $id, 'yes' => 1, 'guest' => 0)) as $row)
				updateMemberData((int) $row['id_member'], array('posts' => 'posts ' . ((int) $t['count_posts'] ? '+ ' : '- ') . (int) $row['c']));
		moveTopics($id, (int) $move['id_board']);
		if (!allowedTo('move_own', $bid) || !$own)
			logAction('move', array('topic' => $id, 'board_from' => $bid, 'board_to' => (int) $move['id_board']));
		sendNotifications($id, 'move');
	}
	return array(200, BSAPI_topic_out(BSAPI_visible_topic($id)));
}

/** DELETE /v1/topics/{id}: the whole topic. The recycle bin is respected. */
function BSAPI_r_delete_topic($p, $b, $ctx)
{
	global $sourcedir, $user_info, $modSettings;
	$t = BSAPI_visible_topic($p['id']);
	$id = (int) $t['id_topic'];
	$bid = (int) $t['id_board'];
	$own = !$user_info['is_guest'] && (int) $t['id_member_started'] === (int) $user_info['id'];
	BSAPI_need($own ? array('remove_any', 'remove_own') : array('remove_any'), $bid, 'You cannot remove this topic');
	if ((int) $t['locked'] && !((int) $t['locked'] === 1 && $own) && !allowedTo('lock_any', $bid))
		throw new BSAPI_Error(403, 'topic_locked', 'Topic is locked');
	require_once($sourcedir . '/Subs-Post.php');
	require_once($sourcedir . '/RemoveTopic.php');
	sendNotifications($id, 'remove');
	removeTopics($id);
	$left = (bool) BSAPI_row('SELECT id_topic FROM {db_prefix}topics WHERE id_topic = {int:id}', array('id' => $id));
	logAction('remove', array(($left ? 'old_topic_id' : 'topic') => $id, 'subject' => $t['subject'], 'member' => (int) $t['id_member_started'], 'board' => $bid));
	return array(200, array('deleted' => true, 'id' => $id, 'recycled' => $left));
}

/** GET /v1/pending: posts waiting for approval, in the boards this member approves for. */
function BSAPI_r_pending($p, $b, $ctx)
{
	list($limit, $offset, $page) = BSAPI_paging($ctx['query']);
	$boards = boardsAllowedTo('approve_posts');
	if (!$boards)
		throw new BSAPI_Error(403, 'forbidden', 'You cannot approve posts');
	$rows = BSAPI_rows(str_replace('AS poster_name', 'AS poster_name, t.id_first_msg', BSAPI_posts_sql()) . '
		WHERE m.approved = {int:no}' . (in_array(0, $boards) ? '' : '
			AND m.id_board IN ({array_int:boards})') . '
			AND {query_see_board}
		ORDER BY m.id_msg
		LIMIT {int:offset}, {int:limit}',
		array('no' => 0, 'boards' => $boards, 'offset' => $offset, 'limit' => $limit));
	$out = BSAPI_posts_out($rows, $ctx);
	foreach ($rows as $i => $row)
		$out[$i]['new_topic'] = (int) $row['id_first_msg'] === (int) $row['id_msg'];
	return array(200, array('page' => $page, 'limit' => $limit, 'posts' => $out));
}

/** POST /v1/posts/{id}/approve: a first post brings its topic with it. */
function BSAPI_r_approve($p, $b, $ctx)
{
	global $sourcedir, $user_info;
	$row = BSAPI_post_for_change($p['id']);
	$bid = (int) $row['id_board'];
	BSAPI_need('approve_posts', $bid, 'You cannot approve posts here');
	if (!(int) $row['approved'])
	{
		require_once($sourcedir . '/Subs-Post.php');
		$first = (int) $row['id_first_msg'] === (int) $row['id_msg'];
		if ($first)
			approveTopics((int) $row['id_topic'], true);
		else
			approvePosts((int) $row['id_msg'], true);
		if ((int) $row['id_member'] !== (int) $user_info['id'])
			logAction($first ? 'approve_topic' : 'approve', array('topic' => (int) $row['id_topic'], 'subject' => $row['subject'], 'member' => (int) $row['id_member'], 'board' => $bid));
	}
	return array(200, array('id' => (int) $row['id_msg'], 'topic' => (int) $row['id_topic'], 'approved' => true));
}
