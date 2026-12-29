<?php
/**
 * Profile Wall for SMF 2.1.x
 * Main logic: the wall itself, actions, summary preview and admin pages.
 *
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

/* --------------------------------------------------------------------------
 * Helpers
 * ------------------------------------------------------------------------ */

function pw_is_owner($memID)
{
	global $user_info;

	return !$user_info['is_guest'] && (int) $memID === (int) $user_info['id'];
}

function pw_can_moderate()
{
	static $can = null;

	// Asked several times for every comment, so only work it out once.
	if ($can === null)
		$can = allowedTo('profile_wall_moderate') || allowedTo('moderate_forum');

	return $can;
}

/**
 * Display names are stored already escaped by SMF. Make them safe without escaping them twice.
 */
function pw_name($name)
{
	return htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8', false);
}

function pw_wall_url($memID)
{
	global $scripturl;

	return $scripturl . '?action=profile;u=' . (int) $memID . ';area=wall';
}

/**
 * The approval queue or reports page. Administrators use the admin panel,
 * everyone else who moderates walls uses the Moderation Center.
 */
function pw_admin_url($sa)
{
	global $scripturl, $context;

	return $scripturl . '?action=' . (!empty($context['pw_in_modcenter']) ? 'moderate' : 'admin') . ';area=profilewall;sa=' . $sa;
}

/**
 * Load the template and only the files this page really uses.
 *
 * 'minimize' is off on purpose. SMF joins all minimized files into one bundle per
 * combination, so joining in would make visitors download the whole forum
 * stylesheet again just for this page. On their own, these small files are
 * downloaded once and the forum's main bundle stays cached.
 */
function pw_load_assets($with_script = false)
{
	loadTemplate('ProfileWall');
	loadCSSFile('profilewall.css', array('minimize' => false, 'default_theme' => true), 'smf_profilewall');
	if ($with_script)
		loadJavaScriptFile('profilewall.js', array('defer' => true, 'minimize' => false, 'default_theme' => true), 'smf_profilewall');
}

/**
 * Owner's wall settings plus buddy / ignore lists.
 */
function pw_wall_settings($memID)
{
	global $smcFunc, $user_profile, $modSettings;
	static $cache = array();

	$memID = (int) $memID;
	if (isset($cache[$memID]))
		return $cache[$memID];

	$wall = array(
		'privacy' => 0,
		'owner_approval' => 0,
		'buddies' => array(),
		'ignored' => array(),
		'name' => '',
		'exists' => false,
	);

	// On profile pages SMF has already loaded this member, so there is no need to ask again.
	$row = false;
	if (isset($user_profile[$memID]['real_name'], $user_profile[$memID]['buddy_list'], $user_profile[$memID]['pm_ignore_list']))
		$row = $user_profile[$memID];
	else
	{
		$request = $smcFunc['db_query']('', '
			SELECT real_name, buddy_list, pm_ignore_list
			FROM {db_prefix}members
			WHERE id_member = {int:member}
			LIMIT 1',
			array('member' => $memID)
		);
		$row = $smcFunc['db_fetch_assoc']($request);
		$smcFunc['db_free_result']($request);
	}

	if ($row)
	{
		$wall['exists'] = true;
		$wall['name'] = $row['real_name'];
		$wall['buddies'] = array_filter(array_map('intval', explode(',', (string) $row['buddy_list'])));
		$wall['ignored'] = array_filter(array_map('intval', explode(',', (string) $row['pm_ignore_list'])));

		// The saved choices only count while members are allowed to make them.
		if (!empty($modSettings['pw_owner_privacy']))
		{
			$request = $smcFunc['db_query']('', '
				SELECT privacy, owner_approval
				FROM {db_prefix}pw_walls
				WHERE id_member = {int:member}',
				array('member' => $memID)
			);
			if ($saved = $smcFunc['db_fetch_assoc']($request))
			{
				$wall['privacy'] = (int) $saved['privacy'];
				$wall['owner_approval'] = (int) $saved['owner_approval'];
			}
			$smcFunc['db_free_result']($request);
		}
	}

	return $cache[$memID] = $wall;
}

/**
 * The wall owner's name, without loading their wall settings when SMF already knows it.
 */
function pw_wall_name($memID)
{
	global $user_profile;

	return pw_name(isset($user_profile[$memID]['real_name']) ? $user_profile[$memID]['real_name'] : pw_wall_settings($memID)['name']);
}

/**
 * Can the current user post on this wall? Returns true or a reason key.
 */
function pw_post_status($memID, $wall)
{
	global $user_info, $modSettings;

	if ($user_info['is_guest'] || !allowedTo('profile_wall_post'))
		return 'no_permission';
	if (pw_is_owner($memID) || pw_can_moderate())
		return true;
	if (in_array((int) $user_info['id'], $wall['ignored'], true))
		return 'ignored';
	// Disabling this feature globally must also disable previously saved wall restrictions.
	if (!empty($modSettings['pw_owner_privacy']))
	{
		if ($wall['privacy'] === 2)
			return 'closed';
		if ($wall['privacy'] === 1 && !in_array((int) $user_info['id'], $wall['buddies'], true))
			return 'buddies';
	}

	return true;
}

function pw_can_edit($comment, $memID)
{
	global $user_info, $modSettings;

	if (allowedTo('profile_wall_edit_any') || pw_can_moderate())
		return true;

	$own = !$user_info['is_guest'] && (int) $comment['id_poster'] === (int) $user_info['id'];
	if (!$own || !allowedTo('profile_wall_edit_own'))
		return false;

	if (!empty($modSettings['pw_edit_window']) && $comment['created'] + $modSettings['pw_edit_window'] * 60 < time())
		return false;

	// Someone who can't write here now can't use an old comment to do it.
	return pw_post_status($memID, pw_wall_settings($memID)) === true;
}

/**
 * Can the current user approve this comment? Comments held for the moderators
 * can't be let through by the owner of the wall.
 */
function pw_can_approve($comment, $memID)
{
	return pw_can_moderate() || (pw_is_owner($memID) && empty($comment['needs_mod']));
}

/**
 * Who has to approve something the current user writes on this wall?
 */
function pw_approval_needed($memID, $wall)
{
	global $modSettings;

	if (pw_can_moderate())
		return array('moderator' => false, 'owner' => false);

	return array(
		'moderator' => !allowedTo('profile_wall_autoapprove'),
		'owner' => !pw_is_owner($memID) && !empty($modSettings['pw_owner_privacy']) && !empty($wall['owner_approval']),
	);
}

function pw_can_delete($comment, $memID)
{
	global $user_info, $modSettings;

	if (allowedTo('profile_wall_delete_any') || pw_can_moderate())
		return true;
	if (pw_is_owner($memID) && !empty($modSettings['pw_owner_delete']))
		return true;

	$own = !$user_info['is_guest'] && (int) $comment['id_poster'] === (int) $user_info['id'];

	return $own && allowedTo('profile_wall_delete_own');
}

function pw_load_comment($id_comment, $memID = null)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT id_comment, id_profile, id_poster, id_parent, body, created, approved, pinned, needs_mod
		FROM {db_prefix}pw_comments
		WHERE id_comment = {int:id}' . ($memID !== null ? '
			AND id_profile = {int:member}' : '') . '
		LIMIT 1',
		array('id' => (int) $id_comment, 'member' => (int) $memID)
	);
	$row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	return $row ?: false;
}

/**
 * Read, convert and validate a submitted message body. Returns the stored form.
 */
function pw_get_body($field)
{
	global $sourcedir, $smcFunc, $modSettings, $context;

	require_once($sourcedir . '/Subs-Post.php');

	// WYSIWYG mode sends HTML; turn it back into BBC.
	if (!empty($_REQUEST[$field . '_mode']) && isset($_REQUEST[$field]) && is_string($_REQUEST[$field]))
	{
		require_once($sourcedir . '/Subs-Editor.php');
		$_REQUEST[$field] = un_htmlspecialchars(html_to_bbc($_REQUEST[$field]));
		$_POST[$field] = $_REQUEST[$field];
	}

	$body = isset($_POST[$field]) && is_string($_POST[$field]) ? $_POST[$field] : '';
	$body = $smcFunc['htmlspecialchars']($body, ENT_QUOTES);
	preparsecode($body);

	// Pictures and videos count as content, the same as in SMF's own posts.
	$allowed_tags = implode('', $context['allowed_html_tags']) . '<iframe><video><audio><object><embed>';
	if ($smcFunc['htmltrim'](strip_tags(parse_bbc($body, false), $allowed_tags)) === '')
		fatal_lang_error('pw_err_empty', false);

	if (!empty($modSettings['pw_max_length']) && $smcFunc['strlen']($body) > $modSettings['pw_max_length'])
		fatal_lang_error('pw_err_too_long', false, array((int) $modSettings['pw_max_length']));

	return $body;
}

/**
 * Send a native SMF alert (respecting the member's alert preferences).
 */
function pw_notify($to, $action, $id_comment, $memID, $actor = null)
{
	global $smcFunc, $user_info, $sourcedir, $modSettings, $txt, $scripturl;

	// Delayed approval alerts must identify the original comment author, not the moderator.
	$actor = $actor === null ? array(
		'id' => $user_info['id'], 'name' => $user_info['name'], 'username' => $user_info['username'],
	) : $actor;
	$actor_id = (int) ($actor['id'] ?? 0);
	$actor_name = (string) ($actor['name'] ?? '');
	$to = (int) $to;
	if ($to <= 0 || $to === $actor_id)
		return;

	// Nobody hears from people they are ignoring.
	if ($actor_id > 0 && in_array($actor_id, pw_wall_settings($to)['ignored'], true))
		return;

	// The same alert is only sent once, or liking and unliking would flood someone.
	// A comment can need approving again after an edit, so there only unread ones count.
	$request = $smcFunc['db_query']('', '
		SELECT id_alert
		FROM {db_prefix}user_alerts
		WHERE id_member = {int:to}
			AND id_member_started = {int:actor}
			AND content_type = {string:type}
			AND content_id = {int:id}
			AND content_action = {string:action}' . ($action === 'pending' ? '
			AND is_read = {int:unread}' : '') . '
		LIMIT 1',
		array(
			'to' => $to,
			'actor' => $actor_id,
			'type' => 'pwall',
			'id' => (int) $id_comment,
			'action' => $action,
			'unread' => 0,
		)
	);
	$already_sent = $smcFunc['db_num_rows']($request) > 0;
	$smcFunc['db_free_result']($request);
	if ($already_sent)
		return;

	// "pending" alerts always go out; the owner asked to approve comments.
	if ($action !== 'pending')
	{
		require_once($sourcedir . '/Subs-Notify.php');
		$pref = 'pw_' . $action;
		$prefs = getNotifyPrefs($to, $pref, true);
		$enabled = isset($prefs[$to][$pref]) ? (int) $prefs[$to][$pref] : 1;
		if (($enabled & 0x01) === 0)
			return;
	}

	$smcFunc['db_insert']('insert',
		'{db_prefix}user_alerts',
		array(
			'alert_time' => 'int', 'id_member' => 'int', 'id_member_started' => 'int', 'member_name' => 'string',
			'content_type' => 'string', 'content_id' => 'int', 'content_action' => 'string', 'is_read' => 'int', 'extra' => 'string',
		),
		array(
			time(), $to, $actor_id, $actor_name,
			'pwall', (int) $id_comment, $action, 0,
			$smcFunc['json_encode'](array(
				'wall_link' => pw_wall_url($memID) . '#pw' . (int) $id_comment,
				'wall_name' => pw_wall_name($memID),
			)),
		),
		array('id_alert')
	);
	updateMemberData($to, array('alerts' => '+'));

	// Optional old-school PM for brand new comments.
	// Only send PMs on immediate posts. A moderator cannot send a PM impersonating the author.
	if ($action === 'new' && $actor_id > 0 && $actor_id === (int) $user_info['id'] && !empty($modSettings['pw_pm_notify']))
	{
		require_once($sourcedir . '/Subs-Post.php');
		sendpm(
			array('to' => array($to), 'bcc' => array()),
			$txt['pw_pm_subject'],
			sprintf($txt['pw_pm_body'], $actor_name, $scripturl . '?action=profile;u=' . (int) $memID . ';area=wall;comment=' . (int) $id_comment . '#pw' . (int) $id_comment),
			false,
			array('id' => $user_info['id'], 'name' => $user_info['name'], 'username' => $user_info['username'])
		);
	}
}

/**
 * Delete comments, their replies, likes and reports.
 */
function pw_delete_comments(array $ids)
{
	global $smcFunc;

	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	if (empty($ids))
		return;

	$request = $smcFunc['db_query']('', '
		SELECT id_comment
		FROM {db_prefix}pw_comments
		WHERE id_parent IN ({array_int:ids})',
		array('ids' => $ids)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$ids[] = (int) $row['id_comment'];
	$smcFunc['db_free_result']($request);
	$ids = array_values(array_unique($ids));

	pw_delete_alerts($ids);

	foreach (array('pw_likes', 'pw_reports', 'pw_comments') as $table)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}' . $table . '
			WHERE id_comment IN ({array_int:ids})',
			array('ids' => $ids)
		);
}

/**
 * Remove the alerts about these comments. Call this before deleting them.
 */
function pw_delete_alerts(array $ids)
{
	global $smcFunc;

	// Alerts are indexed by member, so work out who could have been sent one.
	$members = array();
	$request = $smcFunc['db_query']('', '
		SELECT c.id_profile, c.id_poster, p.id_poster AS id_parent_poster
		FROM {db_prefix}pw_comments AS c
			LEFT JOIN {db_prefix}pw_comments AS p ON (p.id_comment = c.id_parent)
		WHERE c.id_comment IN ({array_int:ids})',
		array('ids' => $ids)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		foreach ($row as $id_member)
			if (!empty($id_member))
				$members[(int) $id_member] = (int) $id_member;
	$smcFunc['db_free_result']($request);
	if (empty($members))
		return;

	$alerts = array();
	$unread = array();
	$request = $smcFunc['db_query']('', '
		SELECT id_alert, id_member, is_read
		FROM {db_prefix}user_alerts
		WHERE id_member IN ({array_int:members})
			AND content_type = {string:type}
			AND content_id IN ({array_int:ids})',
		array('members' => $members, 'type' => 'pwall', 'ids' => $ids)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$alerts[] = (int) $row['id_alert'];
		if (empty($row['is_read']))
			$unread[(int) $row['id_member']] = 0;
	}
	$smcFunc['db_free_result']($request);
	if (empty($alerts))
		return;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}user_alerts
		WHERE id_alert IN ({array_int:alerts})',
		array('alerts' => $alerts)
	);
	if (empty($unread))
		return;

	// Put the number on each member's alerts button right.
	$request = $smcFunc['db_query']('', '
		SELECT id_member, COUNT(*) AS num
		FROM {db_prefix}user_alerts
		WHERE id_member IN ({array_int:members})
			AND is_read = {int:unread}
		GROUP BY id_member',
		array('members' => array_keys($unread), 'unread' => 0)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$unread[(int) $row['id_member']] = (int) $row['num'];
	$smcFunc['db_free_result']($request);
	foreach ($unread as $id_member => $num)
		updateMemberData($id_member, array('alerts' => $num));
}

function pw_recount_likes(array $ids)
{
	global $smcFunc;

	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	if (empty($ids))
		return;

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}pw_comments
		SET likes = (
			SELECT COUNT(*)
			FROM {db_prefix}pw_likes AS l
			WHERE l.id_comment = {db_prefix}pw_comments.id_comment
		)
		WHERE id_comment IN ({array_int:ids})',
		array('ids' => $ids)
	);
}

/* --------------------------------------------------------------------------
 * Profile area: router
 * ------------------------------------------------------------------------ */

function ProfileWallMain($memID)
{
	global $context, $txt;

	$actions = array(
		'view' => 'pw_view',
		'compose' => 'pw_action_compose',
		'post' => 'pw_action_post',
		'edit' => 'pw_action_edit',
		'delete' => 'pw_action_delete',
		'like' => 'pw_action_like',
		'pin' => 'pw_action_pin',
		'approve' => 'pw_action_approve',
		'report' => 'pw_action_report',
		'settings' => 'pw_action_settings',
	);

	$sa = isset($_REQUEST['sa']) && is_string($_REQUEST['sa']) && isset($actions[$_REQUEST['sa']]) ? $_REQUEST['sa'] : 'view';
	$context['page_title'] = sprintf($txt['pw_title'], pw_wall_name($memID));

	call_user_func($actions[$sa], (int) $memID);
}

/* --------------------------------------------------------------------------
 * The wall
 * ------------------------------------------------------------------------ */

function pw_view($memID)
{
	global $context, $txt, $modSettings, $smcFunc, $user_info, $memberContext;

	$is_owner = pw_is_owner($memID);
	$can_act = $is_owner || pw_can_moderate();
	$per_page = max(1, (int) (!empty($modSettings['pw_per_page']) ? $modSettings['pw_per_page'] : 10));

	$params = array('member' => $memID, 'me' => (int) $user_info['id']);
	if ($can_act)
		$visible = '1=1';
	elseif ($user_info['is_guest'])
		$visible = 'c.approved = 1';
	else
		$visible = '(c.approved = 1 OR c.id_poster = {int:me})';

	// Guests can never post, so don't look up the owner's privacy choices for them.
	$wall = $user_info['is_guest'] ? array('privacy' => 0, 'owner_approval' => 0) : pw_wall_settings($memID);

	$context['pw'] = array(
		'url' => pw_wall_url($memID),
		'member_id' => $memID,
		'title' => sprintf($txt['pw_title'], pw_wall_name($memID)),
		'is_owner' => $is_owner,
		'post_status' => pw_post_status($memID, $wall),
		'show_wall_settings' => $is_owner && !empty($modSettings['pw_owner_privacy']),
		'wall' => $wall,
		'comments' => array(),
		'pending_count' => 0,
		'max_length' => (int) (!empty($modSettings['pw_max_length']) ? $modSettings['pw_max_length'] : 0),
		'replies_enabled' => !empty($modSettings['pw_replies']),
		'likes_enabled' => !empty($modSettings['pw_likes']),
	);

	// The script only does things for members: likes, reply boxes and counters.
	pw_load_assets(!$user_info['is_guest']);

	// Pending count for the people who can act on it.
	if ($can_act)
	{
		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}pw_comments
			WHERE id_profile = {int:member}
				AND approved = {int:no}' . (pw_can_moderate() ? '' : '
				AND needs_mod = {int:no}'),
			array('member' => $memID, 'no' => 0)
		);
		list ($context['pw']['pending_count']) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
	}

	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	// Find the current page even if newer comments or pins have moved the target.
	if (!empty($_GET['comment']))
	{
		// The same content as the page it lands on, so keep it out of search engines.
		$context['robot_no_index'] = true;

		$request = $smcFunc['db_query']('', '
			SELECT COUNT(*)
			FROM {db_prefix}pw_comments AS target
				INNER JOIN {db_prefix}pw_comments AS parent ON (parent.id_comment = CASE
					WHEN target.id_parent = 0 THEN target.id_comment ELSE target.id_parent END)
				INNER JOIN {db_prefix}pw_comments AS c ON (c.id_profile = parent.id_profile AND c.id_parent = 0)
			WHERE target.id_comment = {int:target} AND target.id_profile = {int:member}
				AND parent.id_profile = {int:member}
				AND (c.pinned > parent.pinned OR (c.pinned = parent.pinned AND c.id_comment > parent.id_comment))
				AND ' . $visible . '
				AND ' . str_replace('c.', 'target.', $visible) . '
				AND ' . str_replace('c.', 'parent.', $visible),
			$params + array('target' => (int) $_GET['comment'])
		);
		list ($preceding) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		$start = intdiv((int) $preceding, $per_page) * $per_page;
	}

	// Past the first page we need the total up front, so a bad page number can be corrected.
	$total = null;
	if ($start > 0)
	{
		$total = pw_count_comments($visible, $params);
		$context['pw']['page_index'] = constructPageIndex($context['pw']['url'], $start, $total, $per_page);
	}

	// Top-level comments for this page; pinned first. The inner query finds the page using the index
	// alone, so only the comments being shown are ever read, however far back the page is.
	$columns = 'c.id_comment, c.id_poster, c.poster_name, c.id_parent, c.body, c.created, c.modified, c.modified_name, c.approved, c.pinned, c.likes, c.needs_mod';
	$rows = array();
	$request = $smcFunc['db_query']('', '
		SELECT ' . $columns . '
		FROM (
			SELECT c.id_comment
			FROM {db_prefix}pw_comments AS c
			WHERE c.id_profile = {int:member}
				AND c.id_parent = 0
				AND ' . $visible . '
			ORDER BY c.pinned DESC, c.id_comment DESC
			LIMIT {int:limit} OFFSET {int:start}
		) AS page
			INNER JOIN {db_prefix}pw_comments AS c ON (c.id_comment = page.id_comment)
		ORDER BY c.pinned DESC, c.id_comment DESC',
		$params + array('start' => $start, 'limit' => $per_page)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$rows[(int) $row['id_comment']] = $row;
	$smcFunc['db_free_result']($request);
	$parents = array_keys($rows);

	// If the first page isn't full, that is every comment there is. No need to count them.
	if ($total === null)
	{
		$total = count($rows) < $per_page ? count($rows) : pw_count_comments($visible, $params);
		$context['pw']['page_index'] = constructPageIndex($context['pw']['url'], $start, $total, $per_page);
	}
	$context['pw']['total'] = $total;
	$context['pw']['start'] = $start;

	// Replies for those comments.
	$replies = array();
	if (!empty($parents) && $context['pw']['replies_enabled'])
	{
		$request = $smcFunc['db_query']('', '
			SELECT ' . $columns . '
			FROM {db_prefix}pw_comments AS c
			WHERE c.id_parent IN ({array_int:parents})
				AND ' . $visible . '
			ORDER BY c.id_comment ASC',
			$params + array('parents' => $parents)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$replies[(int) $row['id_comment']] = $row;
		$smcFunc['db_free_result']($request);
	}

	$all = $rows + $replies;

	// Which of these have I liked? Comments nobody has liked don't need checking.
	$my_likes = array();
	$liked = array();
	$posters = array();
	foreach ($all as $id => $row)
	{
		if (!empty($row['likes']))
			$liked[] = $id;
		// Anyone SMF has already prepared (such as the wall's owner) doesn't need loading again.
		if (!empty($row['id_poster']) && !isset($memberContext[(int) $row['id_poster']]))
			$posters[(int) $row['id_poster']] = (int) $row['id_poster'];
	}
	if (!empty($liked) && !$user_info['is_guest'] && $context['pw']['likes_enabled'])
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_comment
			FROM {db_prefix}pw_likes
			WHERE id_member = {int:me}
				AND id_comment IN ({array_int:ids})',
			array('me' => (int) $user_info['id'], 'ids' => $liked)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$my_likes[(int) $row['id_comment']] = true;
		$smcFunc['db_free_result']($request);
	}

	// Poster info boxes.
	if (!empty($posters))
		foreach (loadMemberData($posters) as $id)
			loadMemberContext($id);

	foreach ($rows as $id => $row)
	{
		$comment = pw_format_comment($row, $memID, $my_likes, $memberContext);
		$comment['replies'] = array();
		$comment['can_reply'] = $context['pw']['replies_enabled'] && $context['pw']['post_status'] === true && !$comment['is_pending'];
		$context['pw']['comments'][$id] = $comment;
	}
	foreach ($replies as $row)
		$context['pw']['comments'][(int) $row['id_parent']]['replies'][] = pw_format_comment($row, $memID, $my_likes, $memberContext);

	// The full editor is by far the heaviest thing on this page, so by default it waits until it's wanted.
	$context['pw']['show_editor'] = $context['pw']['post_status'] === true && empty($modSettings['pw_editor_on_demand']);
	if ($context['pw']['show_editor'])
		pw_create_editor($txt['pw_post'], '140px');

	$context['sub_template'] = 'pw_wall';
}

/**
 * How many top-level comments can this person see?
 */
function pw_count_comments($visible, $params)
{
	global $smcFunc;

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}pw_comments AS c
		WHERE c.id_profile = {int:member}
			AND c.id_parent = 0
			AND ' . $visible,
		$params
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	return (int) $total;
}

function pw_create_editor($button, $height, $value = '')
{
	global $context, $sourcedir;

	require_once($sourcedir . '/Subs-Editor.php');
	create_control_richedit(array(
		'id' => 'pw_body',
		'value' => $value,
		'labels' => array('post_button' => $button),
		'height' => $height,
		'width' => '100%',
		'preview_type' => 0,
		'required' => true,
	));
	$context['pw']['editor_id'] = 'pw_body';
}

/**
 * Let the browser leave pictures alone until they are scrolled into view.
 */
function pw_lazy_avatar($image)
{
	return empty($image) || strpos($image, ' loading=') !== false ? (string) $image : str_replace('<img ', '<img loading="lazy" ', $image);
}

function pw_format_comment($row, $memID, $my_likes, $memberContext)
{
	global $context, $user_info, $txt, $modSettings;

	$id = (int) $row['id_comment'];
	$poster_id = (int) $row['id_poster'];
	$own = !$user_info['is_guest'] && $poster_id === (int) $user_info['id'];
	$is_owner = pw_is_owner($memID);
	$session = $context['session_var'] . '=' . $context['session_id'];
	$base = pw_wall_url($memID);
	$can_act = $is_owner || pw_can_moderate();

	if ($poster_id && isset($memberContext[$poster_id]))
	{
		$m = $memberContext[$poster_id];
		$poster = array(
			'id' => $poster_id,
			'name' => $m['name'],
			'link' => $m['link'],
			'avatar' => pw_lazy_avatar(!empty($m['avatar']['image']) ? $m['avatar']['image'] : ''),
			'group' => !empty($m['group']) ? $m['group'] : $m['post_group'],
			'posts' => $m['posts'],
			'is_online' => !empty($m['online']['is_online']),
			'is_wall_owner' => $poster_id === (int) $memID,
		);
	}
	else
		$poster = array(
			'id' => 0,
			'name' => pw_name($row['poster_name']),
			'link' => pw_name($row['poster_name']),
			'avatar' => '',
			'group' => $txt['guest_title'],
			'posts' => '',
			'is_online' => false,
			'is_wall_owner' => false,
		);

	$body = $row['body'];
	censorText($body);

	$is_top = (int) $row['id_parent'] === 0;
	$is_pending = empty($row['approved']);

	return array(
		'id' => $id,
		'href' => $base . (!empty($context['pw']['start']) ? ';start=' . $context['pw']['start'] : '') . '#pw' . $id,
		'poster' => $poster,
		'body' => parse_bbc($body, true, 'pw' . $id),
		'time' => timeformat($row['created']),
		'timestamp' => (int) $row['created'],
		'modified' => !empty($row['modified']) ? array('time' => timeformat($row['modified']), 'name' => pw_name($row['modified_name'])) : false,
		'is_pending' => $is_pending,
		'needs_mod' => $is_pending && !empty($row['needs_mod']),
		'is_pinned' => !empty($row['pinned']),
		'likes' => (int) $row['likes'],
		'liked' => isset($my_likes[$id]),
		'can_like' => !empty($modSettings['pw_likes']) && !$user_info['is_guest'] && empty($user_info['pw_muted']) && !$own && !$is_pending,
		'can_edit' => pw_can_edit($row, $memID),
		'can_delete' => pw_can_delete($row, $memID),
		'can_pin' => $is_top && !$is_pending && $can_act,
		'can_approve' => $is_pending && pw_can_approve($row, $memID),
		'can_report' => !empty($modSettings['pw_reports']) && !$user_info['is_guest'] && !$own && !$is_pending,
		'urls' => array(
			'like' => $base . ';sa=like;cid=' . $id . ';' . $session,
			'edit' => $base . ';sa=edit;cid=' . $id,
			'delete' => $base . ';sa=delete;cid=' . $id . ';' . $session,
			'pin' => $base . ';sa=pin;cid=' . $id . ';' . $session,
			'approve' => $base . ';sa=approve;cid=' . $id . ';' . $session,
			'report' => $base . ';sa=report;cid=' . $id,
		),
	);
}

/* --------------------------------------------------------------------------
 * Actions
 * ------------------------------------------------------------------------ */

/**
 * The full editor on its own page, so people who are only reading never download it.
 */
function pw_action_compose($memID)
{
	global $context, $txt, $modSettings;

	$status = pw_post_status($memID, pw_wall_settings($memID));
	if ($status !== true)
		fatal_lang_error('pw_status_' . $status, false);

	pw_load_assets();
	$context['robot_no_index'] = true;
	$context['pw'] = array(
		'url' => pw_wall_url($memID),
		'title' => sprintf($txt['pw_title'], pw_wall_name($memID)),
		'is_owner' => pw_is_owner($memID),
		'max_length' => (int) (!empty($modSettings['pw_max_length']) ? $modSettings['pw_max_length'] : 0),
	);
	pw_create_editor($txt['pw_post'], '180px');

	$context['sub_template'] = 'pw_compose';
}

function pw_action_post($memID)
{
	global $smcFunc, $user_info, $modSettings;

	checkSession();

	$wall = pw_wall_settings($memID);
	if (!$wall['exists'])
		fatal_lang_error('pw_err_not_found', false);

	$status = pw_post_status($memID, $wall);
	if ($status !== true)
		fatal_lang_error('pw_status_' . $status, false);

	// Reply?
	$parent = isset($_POST['parent']) ? (int) $_POST['parent'] : 0;
	$parent_row = false;
	if ($parent > 0)
	{
		if (empty($modSettings['pw_replies']))
			fatal_lang_error('pw_err_no_permission', false);

		$parent_row = pw_load_comment($parent, $memID);
		if (!$parent_row || (int) $parent_row['id_parent'] !== 0 || empty($parent_row['approved']))
			fatal_lang_error('pw_err_not_found', false);
	}

	// Flood control.
	if (!empty($modSettings['pw_flood_seconds']) && !pw_can_moderate())
	{
		$request = $smcFunc['db_query']('', '
			SELECT MAX(created)
			FROM {db_prefix}pw_comments
			WHERE id_poster = {int:me}',
			array('me' => (int) $user_info['id'])
		);
		list ($last) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		$wait = (int) $last + (int) $modSettings['pw_flood_seconds'] - time();
		if (!empty($last) && $wait > 0)
			fatal_lang_error('pw_err_flood', false, array($wait));
	}

	$body = pw_get_body($parent > 0 ? 'pw_reply_body' : 'pw_body');

	// Moderation: global permission first, then the owner's own choice.
	$needed = pw_approval_needed($memID, $wall);
	$approved = $needed['moderator'] || $needed['owner'] ? 0 : 1;

	$smcFunc['db_insert']('',
		'{db_prefix}pw_comments',
		array(
			'id_profile' => 'int', 'id_poster' => 'int', 'poster_name' => 'string-80', 'id_parent' => 'int',
			'body' => 'string', 'created' => 'int', 'approved' => 'int', 'needs_mod' => 'int',
		),
		array(
			$memID, (int) $user_info['id'], $user_info['name'], $parent,
			$body, time(), $approved, $needed['moderator'] ? 1 : 0,
		),
		array('id_comment')
	);
	$id = (int) $smcFunc['db_insert_id']('{db_prefix}pw_comments', 'id_comment');

	if ($approved)
	{
		pw_notify($memID, 'new', $id, $memID);
		if ($parent_row && (int) $parent_row['id_poster'] !== $memID)
			pw_notify($parent_row['id_poster'], 'reply', $id, $memID);
	}
	// While it is held for the moderators there is nothing the owner can do yet.
	elseif (!$needed['moderator'])
		pw_notify($memID, 'pending', $id, $memID);

	redirectexit('action=profile;u=' . $memID . ';area=wall' . ($parent > 0 ? ';comment=' . $id : '') . ($approved ? '' : ';pending') . '#pw' . $id);
}

function pw_action_edit($memID)
{
	global $context, $txt, $smcFunc, $sourcedir, $user_info, $modSettings;

	$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
	$comment = pw_load_comment($cid, $memID);
	if (!$comment)
		fatal_lang_error('pw_err_not_found', false);
	if (!pw_can_edit($comment, $memID))
		fatal_lang_error('pw_err_no_permission', false);

	$is_reply = (int) $comment['id_parent'] !== 0;
	$field = $is_reply ? 'pw_reply_body' : 'pw_body';

	// Not called just 'save': SMF asks for a password when it sees that on someone else's profile.
	if (isset($_POST['pw_save']))
	{
		checkSession();
		$body = pw_get_body($field);

		// Whatever has to be approved when it is posted has to be approved again
		// when it changes. People trusted to edit any comment are trusted here too.
		$approved = (int) $comment['approved'];
		$needs_mod = (int) $comment['needs_mod'];
		$requeued = false;
		if ($body !== $comment['body'] && !allowedTo('profile_wall_edit_any'))
		{
			$needed = pw_approval_needed($memID, pw_wall_settings($memID));
			if ($needed['moderator'] || $needed['owner'])
			{
				$requeued = $approved === 1;
				$approved = 0;
				if ($needed['moderator'])
					$needs_mod = 1;
			}
		}

		$smcFunc['db_query']('', '
			UPDATE {db_prefix}pw_comments
			SET body = {string:body}, modified = {int:now}, modified_name = {string:name},
				approved = {int:approved}, needs_mod = {int:needs_mod}
			WHERE id_comment = {int:id}',
			array(
				'body' => $body,
				'now' => time(),
				'name' => $smcFunc['substr']($user_info['name'], 0, 80),
				'approved' => $approved,
				'needs_mod' => $needs_mod,
				'id' => $cid,
			)
		);
		if ($requeued && !$needs_mod)
			pw_notify($memID, 'pending', $cid, $memID);

		redirectexit('action=profile;u=' . $memID . ';area=wall;comment=' . $cid . ($requeued ? ';pending' : '') . '#pw' . $cid);
	}

	require_once($sourcedir . '/Subs-Post.php');
	pw_load_assets($is_reply);
	$context['pw'] = array(
		'url' => pw_wall_url($memID),
		'title' => $txt['pw_edit_comment'],
		'cid' => $cid,
		'is_reply' => $is_reply,
		'field' => $field,
		'value' => un_preparsecode($comment['body']),
		'max_length' => (int) (!empty($modSettings['pw_max_length']) ? $modSettings['pw_max_length'] : 0),
	);

	if (!$is_reply)
		pw_create_editor($txt['save'], '180px', $context['pw']['value']);

	$context['sub_template'] = 'pw_edit';
}

function pw_action_delete($memID)
{
	checkSession('get');

	$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
	$comment = pw_load_comment($cid, $memID);
	if (!$comment)
		fatal_lang_error('pw_err_not_found', false);
	if (!pw_can_delete($comment, $memID))
		fatal_lang_error('pw_err_no_permission', false);

	pw_delete_comments(array($cid));

	redirectexit('action=profile;u=' . $memID . ';area=wall' . (!empty($comment['id_parent']) ? ';comment=' . (int) $comment['id_parent'] . '#pw' . (int) $comment['id_parent'] : ''));
}

function pw_action_like($memID)
{
	global $smcFunc, $user_info, $modSettings, $txt;

	checkSession('get');
	is_not_guest();

	if (empty($modSettings['pw_likes']) || !empty($user_info['pw_muted']))
		fatal_lang_error('pw_err_no_permission', false);

	$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
	$comment = pw_load_comment($cid, $memID);
	if (!$comment || empty($comment['approved']))
		fatal_lang_error('pw_err_not_found', false);
	if ((int) $comment['id_poster'] === (int) $user_info['id'])
		fatal_lang_error('pw_err_like_own', false);

	// Take my like away. If there was nothing to take away, I'm adding one.
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}pw_likes
		WHERE id_comment = {int:id}
			AND id_member = {int:me}',
		array('id' => $cid, 'me' => (int) $user_info['id'])
	);
	$liked = $smcFunc['db_affected_rows']() < 1;
	if ($liked)
	{
		$smcFunc['db_insert']('ignore',
			'{db_prefix}pw_likes',
			array('id_comment' => 'int', 'id_member' => 'int', 'like_time' => 'int'),
			array($cid, (int) $user_info['id'], time()),
			array('id_comment', 'id_member')
		);
		if ($smcFunc['db_affected_rows']() > 0)
			pw_notify($comment['id_poster'], 'like', $cid, $memID);
	}

	pw_recount_likes(array($cid));

	// The wall's script only needs the new button, not the whole page again.
	if (isset($_GET['ajax']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT likes
			FROM {db_prefix}pw_comments
			WHERE id_comment = {int:id}',
			array('id' => $cid)
		);
		list ($likes) = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);

		smf_serverResponse($smcFunc['json_encode'](array(
			'liked' => $liked,
			'label' => un_htmlspecialchars($txt[$liked ? 'pw_unlike' : 'pw_like']) . ($likes > 0 ? ' (' . (int) $likes . ')' : ''),
		)));
	}

	redirectexit('action=profile;u=' . $memID . ';area=wall;comment=' . $cid . '#pw' . $cid);
}

function pw_action_pin($memID)
{
	global $smcFunc;

	checkSession('get');

	$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
	$comment = pw_load_comment($cid, $memID);
	if (!$comment || (int) $comment['id_parent'] !== 0 || empty($comment['approved']))
		fatal_lang_error('pw_err_not_found', false);
	if (!pw_is_owner($memID) && !pw_can_moderate())
		fatal_lang_error('pw_err_no_permission', false);

	// One featured comment per wall.
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}pw_comments
		SET pinned = {int:no}
		WHERE id_profile = {int:member}
			AND id_parent = {int:no}
			AND pinned = {int:yes}',
		array('no' => 0, 'yes' => 1, 'member' => $memID)
	);
	if (empty($comment['pinned']))
		$smcFunc['db_query']('', '
			UPDATE {db_prefix}pw_comments
			SET pinned = {int:yes}
			WHERE id_comment = {int:id}',
			array('yes' => 1, 'id' => $cid)
		);

	redirectexit('action=profile;u=' . $memID . ';area=wall#pw' . $cid);
}

function pw_action_approve($memID)
{
	checkSession('get');

	if (!pw_is_owner($memID) && !pw_can_moderate())
		fatal_lang_error('pw_err_no_permission', false);

	$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
	$comment = pw_load_comment($cid, $memID);
	if (!$comment)
		fatal_lang_error('pw_err_not_found', false);
	if (!pw_can_approve($comment, $memID))
		fatal_lang_error('pw_err_needs_mod', false);
	pw_approve_comments(array($cid), $memID);

	redirectexit('action=profile;u=' . $memID . ';area=wall;comment=' . $cid . '#pw' . $cid);
}

/**
 * Approve comments (optionally limited to one wall) and send the delayed alerts.
 */
function pw_approve_comments(array $ids, $memID = null)
{
	global $smcFunc, $user_info;

	$ids = array_values(array_unique(array_filter(array_map('intval', $ids))));
	if (empty($ids))
		return;

	$smcFunc['db_transaction']('begin');
	$rows = array();
	$request = $smcFunc['db_query']('', '
		SELECT c.id_comment, c.id_profile, c.id_poster, c.poster_name, c.id_parent
		FROM {db_prefix}pw_comments AS c
		WHERE c.id_comment IN ({array_int:ids})
				AND c.approved = {int:no}' . ($memID !== null ? '
				AND c.id_profile = {int:member}' : '') . '
		FOR UPDATE',
		array('ids' => $ids, 'no' => 0, 'member' => (int) $memID)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$rows[] = $row;
	$smcFunc['db_free_result']($request);

	if (empty($rows))
	{
		$smcFunc['db_transaction']('commit');
		return;
	}

	$smcFunc['db_query']('', '
		UPDATE {db_prefix}pw_comments
		SET approved = {int:yes}, needs_mod = {int:no}
		WHERE id_comment IN ({array_int:ids})
			AND approved = {int:no}',
		array('yes' => 1, 'no' => 0, 'ids' => array_map(function ($r) { return (int) $r['id_comment']; }, $rows))
	);
	$smcFunc['db_transaction']('commit');

	// Fetch every parent in one query. This comes after approving, as they may have been approved together.
	$parents = array();
	$parent_ids = array_values(array_unique(array_filter(array_map(function ($r) { return (int) $r['id_parent']; }, $rows))));
	if (!empty($parent_ids))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_comment, id_poster
			FROM {db_prefix}pw_comments
			WHERE id_comment IN ({array_int:ids})
				AND approved = {int:yes}',
			array('ids' => $parent_ids, 'yes' => 1)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$parents[(int) $row['id_comment']] = (int) $row['id_poster'];
		$smcFunc['db_free_result']($request);
	}

	// Notifications identify the original author, not whoever approved the comment.
	// The owner already saw the approval request if they are approving on their own wall.
	foreach ($rows as $row)
	{
		$profile_id = (int) $row['id_profile'];
		$actor = array(
			'id' => (int) $row['id_poster'],
			'name' => $row['poster_name'],
		);
		if ($profile_id !== (int) $user_info['id'])
			pw_notify($profile_id, 'new', $row['id_comment'], $profile_id, $actor);

		// Replies held for approval must also notify the original comment's author.
		$parent_poster = $parents[(int) $row['id_parent']] ?? 0;
		if ($parent_poster > 0 && $parent_poster !== $profile_id)
			pw_notify($parent_poster, 'reply', $row['id_comment'], $profile_id, $actor);
	}
}

function pw_action_report($memID)
{
	global $context, $txt, $smcFunc, $user_info, $modSettings;

	is_not_guest();
	if (empty($modSettings['pw_reports']))
		fatal_lang_error('pw_err_no_permission', false);

	$cid = isset($_REQUEST['cid']) ? (int) $_REQUEST['cid'] : 0;
	$comment = pw_load_comment($cid, $memID);
	if (!$comment || empty($comment['approved']))
		fatal_lang_error('pw_err_not_found', false);

	if (isset($_POST['pw_save']))
	{
		checkSession();

		$reason = isset($_POST['reason']) && is_string($_POST['reason']) ? $smcFunc['htmlspecialchars'](trim($_POST['reason']), ENT_QUOTES) : '';
		if ($reason === '')
			fatal_lang_error('pw_err_report_reason', false);
		$reason = $smcFunc['substr']($reason, 0, 250);

		// One open report per member per comment.
		$request = $smcFunc['db_query']('', '
			SELECT 1
			FROM {db_prefix}pw_reports
			WHERE id_comment = {int:id}
				AND id_member = {int:me}
				AND closed = {int:no}',
			array('id' => $cid, 'me' => (int) $user_info['id'], 'no' => 0)
		);
		$exists = $smcFunc['db_num_rows']($request) > 0;
		$smcFunc['db_free_result']($request);

		if (!$exists)
			$smcFunc['db_insert']('',
				'{db_prefix}pw_reports',
				array('id_comment' => 'int', 'id_member' => 'int', 'reason' => 'string-255', 'time_reported' => 'int', 'closed' => 'int'),
				array($cid, (int) $user_info['id'], $reason, time(), 0),
				array('id_report')
			);

		redirectexit('action=profile;u=' . $memID . ';area=wall;comment=' . $cid . ';reported#pw' . $cid);
	}

	pw_load_assets(true);
	$context['pw'] = array(
		'url' => pw_wall_url($memID),
		'title' => $txt['pw_report_comment'],
		'cid' => $cid,
	);
	$context['sub_template'] = 'pw_report';
}

function pw_action_settings($memID)
{
	global $smcFunc, $modSettings;

	checkSession();

	if (!pw_is_owner($memID) || empty($modSettings['pw_owner_privacy']))
		fatal_lang_error('pw_err_no_permission', false);

	$privacy = isset($_POST['privacy']) ? (int) $_POST['privacy'] : 0;
	if (!in_array($privacy, array(0, 1, 2), true))
		$privacy = 0;
	$approval = !empty($_POST['owner_approval']) ? 1 : 0;

	$smcFunc['db_insert']('replace',
		'{db_prefix}pw_walls',
		array('id_member' => 'int', 'privacy' => 'int', 'owner_approval' => 'int'),
		array($memID, $privacy, $approval),
		array('id_member')
	);

	redirectexit('action=profile;u=' . $memID . ';area=wall;saved');
}

/* --------------------------------------------------------------------------
 * Summary page preview
 * ------------------------------------------------------------------------ */

function ProfileWallSummary($memID)
{
	global $sourcedir, $context, $modSettings, $smcFunc, $scripturl, $txt;

	require_once($sourcedir . '/Profile-View.php');
	summary($memID);

	// Render with the stock summary template (not 'ProfileWallSummary').
	$context['sub_template'] = 'summary';

	if (empty($modSettings['pw_enabled']) || empty($modSettings['pw_summary_count']) || !allowedTo('profile_wall_view'))
		return;

	$context['pw_summary'] = array(
		'url' => pw_wall_url($memID),
		'items' => array(),
	);

	// This shows on every profile view, so fetch just the name and avatar along with each
	// comment, instead of loading the complete profile of everyone who posted one.
	$request = $smcFunc['db_query']('', '
		SELECT c.id_comment, c.id_poster, c.poster_name, c.id_parent, c.body, c.created,
			mem.real_name, mem.email_address, mem.avatar, a.filename
		FROM {db_prefix}pw_comments AS c
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_poster)
			LEFT JOIN {db_prefix}attachments AS a ON (a.id_member = c.id_poster AND a.id_member > 0)
		WHERE c.id_profile = {int:member}
			AND c.approved = {int:yes}' . (empty($modSettings['pw_replies']) ? '
			AND c.id_parent = 0' : '') . '
		ORDER BY c.id_comment DESC
		LIMIT {int:limit}',
		array('member' => (int) $memID, 'yes' => 1, 'limit' => min(20, (int) $modSettings['pw_summary_count']))
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$body = $row['body'];
		censorText($body);

		$poster = pw_name($row['poster_name']);
		$avatar = '';
		if (isset($row['real_name']))
		{
			$name = pw_name($row['real_name']);
			$poster = '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_poster'] . '" title="' . sprintf($txt['view_profile_of_username'], $name) . '">' . $name . '</a>';
			$avatar = set_avatar_data(array(
				'avatar' => $row['avatar'],
				'email' => $row['email_address'],
				'filename' => (string) $row['filename'],
			))['image'];
		}

		$context['pw_summary']['items'][] = array(
			// A reply could be on any page of the wall, so those links have to look it up.
			'href' => pw_wall_url($memID) . (!empty($row['id_parent']) ? ';comment=' . (int) $row['id_comment'] : '') . '#pw' . (int) $row['id_comment'],
			'poster' => $poster,
			'avatar' => pw_lazy_avatar($avatar),
			'excerpt' => shorten_subject(trim(strip_tags(parse_bbc($body, false))), 140),
			'time' => timeformat($row['created']),
		);
	}
	$smcFunc['db_free_result']($request);

	pw_load_assets();
	$context['template_layers'][] = 'pw_summary';
}

/* --------------------------------------------------------------------------
 * Admin
 * ------------------------------------------------------------------------ */

function ProfileWallAdmin()
{
	global $context, $txt;

	$subActions = array(
		'settings' => 'pw_admin_settings',
		'queue' => 'pw_admin_queue',
		'reports' => 'pw_admin_reports',
	);

	$default = allowedTo('admin_forum') ? 'settings' : 'queue';
	$sa = isset($_GET['sa']) && is_string($_GET['sa']) && isset($subActions[$_GET['sa']]) ? $_GET['sa'] : $default;
	$context['sub_action'] = $sa;
	// The settings page is drawn by SMF's own template.
	if ($sa !== 'settings')
		pw_load_assets();
	$context['page_title'] = $txt['pw_admin_title'];

	$context[$context['admin_menu_name']]['tab_data'] = array(
		'title' => $txt['pw_admin_title'],
		'description' => $txt['pw_admin_desc'],
		'tabs' => array(
			'settings' => array(),
			'queue' => array(),
			'reports' => array(),
		),
	);

	call_user_func($subActions[$sa]);
}

/**
 * The same approval queue and reports, in the Moderation Center.
 */
function ProfileWallModerate()
{
	global $context, $txt;

	$context['pw_in_modcenter'] = true;
	$sa = isset($_GET['sa']) && $_GET['sa'] === 'reports' ? 'reports' : 'queue';
	$context['sub_action'] = $sa;
	$context['page_title'] = $txt['pw_admin_title'];
	pw_load_assets();

	$context[$context['moderation_menu_name']]['tab_data'] = array(
		'title' => $txt['pw_admin_title'],
		'description' => $txt['pw_mod_desc'],
		'tabs' => array(
			'queue' => array(),
			'reports' => array(),
		),
	);

	call_user_func($sa === 'reports' ? 'pw_admin_reports' : 'pw_admin_queue');
}

function pw_admin_settings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;

	$config_vars = array(
		array('check', 'pw_enabled'),
		'',
		array('int', 'pw_per_page', 'min' => 1, 'max' => 100),
		array('int', 'pw_max_length', 'subtext' => $txt['pw_zero_unlimited']),
		array('int', 'pw_flood_seconds', 'postinput' => $txt['pw_seconds'], 'subtext' => $txt['pw_zero_off']),
		array('int', 'pw_edit_window', 'postinput' => $txt['pw_minutes'], 'subtext' => $txt['pw_zero_unlimited']),
		'',
		array('check', 'pw_replies'),
		array('check', 'pw_likes'),
		array('check', 'pw_reports'),
		array('check', 'pw_owner_delete'),
		array('check', 'pw_owner_privacy', 'subtext' => $txt['pw_owner_privacy_sub']),
		'',
		array('check', 'pw_editor_on_demand', 'subtext' => $txt['pw_editor_on_demand_sub']),
		array('check', 'pw_bbc_toolbar', 'subtext' => $txt['pw_bbc_toolbar_sub']),
		array('check', 'pw_smileys', 'subtext' => $txt['pw_smileys_sub']),
		'',
		array('int', 'pw_summary_count', 'subtext' => $txt['pw_zero_off'], 'min' => 0, 'max' => 20),
		array('check', 'pw_pm_notify', 'subtext' => $txt['pw_pm_notify_sub']),
		'',
		array('permissions', 'profile_wall_view'),
		array('permissions', 'profile_wall_post'),
		array('permissions', 'profile_wall_autoapprove'),
		array('permissions', 'profile_wall_moderate'),
	);

	if ($return_config)
		return $config_vars;

	isAllowedTo('admin_forum');
	require_once($sourcedir . '/ManageServer.php');

	$context['post_url'] = $scripturl . '?action=admin;area=profilewall;sa=settings;save';
	$context['settings_title'] = $txt['pw_admin_settings'];

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=profilewall;sa=settings');
	}

	prepareDBSettingContext($config_vars);
	$context['sub_template'] = 'show_settings';
}

function pw_admin_check_mod()
{
	if (!pw_can_moderate() && !allowedTo('admin_forum'))
		isAllowedTo('profile_wall_moderate');
}

function pw_admin_queue()
{
	global $context, $smcFunc, $scripturl, $txt;

	pw_admin_check_mod();

	if (isset($_POST['items']) && is_array($_POST['items']))
	{
		checkSession();
		$requested = array_values(array_unique(array_filter(array_map('intval', $_POST['items']), function ($id) { return $id > 0; })));
		if (count($requested) > 250)
			fatal_lang_error('pw_err_no_permission', false);

		// Only pending IDs actually shown in the moderation queue are valid here.
		$ids = array();
		if (!empty($requested))
		{
			$check = $smcFunc['db_query']('', '
				SELECT id_comment
				FROM {db_prefix}pw_comments
				WHERE id_comment IN ({array_int:ids})
					AND approved = {int:pending}',
				array('ids' => $requested, 'pending' => 0)
			);
			while ($row = $smcFunc['db_fetch_assoc']($check))
				$ids[] = (int) $row['id_comment'];
			$smcFunc['db_free_result']($check);
		}
		if (!empty($ids) && isset($_POST['do_approve']))
			pw_approve_comments($ids);
		elseif (!empty($ids) && isset($_POST['do_delete']))
			pw_delete_comments($ids);
		redirectexit(pw_admin_url('queue'));
	}

	$request = $smcFunc['db_query']('', '
		SELECT COUNT(*)
		FROM {db_prefix}pw_comments
		WHERE approved = {int:no}',
		array('no' => 0)
	);
	list ($total) = $smcFunc['db_fetch_row']($request);
	$smcFunc['db_free_result']($request);

	$start = isset($_REQUEST['start']) ? max(0, (int) $_REQUEST['start']) : 0;
	$context['pw_admin'] = array(
		'page_index' => constructPageIndex(pw_admin_url('queue'), $start, (int) $total, 30),
		'items' => array(),
	);

	$request = $smcFunc['db_query']('', '
		SELECT c.id_comment, c.id_profile, c.id_poster, c.poster_name, c.body, c.created, c.id_parent,
			owner.real_name AS owner_name
		FROM {db_prefix}pw_comments AS c
			LEFT JOIN {db_prefix}members AS owner ON (owner.id_member = c.id_profile)
		WHERE c.approved = {int:no}
		ORDER BY c.id_comment ASC
		LIMIT {int:start}, {int:limit}',
		array('no' => 0, 'start' => $start, 'limit' => 30)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$context['pw_admin']['items'][] = pw_admin_row($row);
	$smcFunc['db_free_result']($request);

	$context['sub_template'] = 'pw_admin_queue';
}

function pw_admin_reports()
{
	global $context, $smcFunc, $scripturl, $txt;

	pw_admin_check_mod();

	if (isset($_GET['close']) || isset($_GET['remove']))
	{
		checkSession('get');
		$rid = (int) (isset($_GET['close']) ? $_GET['close'] : $_GET['remove']);

		if (isset($_GET['remove']))
		{
			$request = $smcFunc['db_query']('', '
				SELECT id_comment
				FROM {db_prefix}pw_reports
				WHERE id_report = {int:id}',
				array('id' => $rid)
			);
			list ($cid) = $smcFunc['db_fetch_row']($request) ?: array(0);
			$smcFunc['db_free_result']($request);
			if (!empty($cid))
				pw_delete_comments(array($cid));
		}
		else
			$smcFunc['db_query']('', '
				UPDATE {db_prefix}pw_reports
				SET closed = {int:yes}
				WHERE id_report = {int:id}',
				array('yes' => 1, 'id' => $rid)
			);

		redirectexit(pw_admin_url('reports'));
	}

	$context['pw_admin'] = array('items' => array());

	$request = $smcFunc['db_query']('', '
		SELECT r.id_report, r.reason, r.time_reported, r.id_member AS id_reporter, rep.real_name AS reporter_name,
			c.id_comment, c.id_profile, c.id_poster, c.poster_name, c.body, c.created, c.id_parent,
			owner.real_name AS owner_name
		FROM {db_prefix}pw_reports AS r
			INNER JOIN {db_prefix}pw_comments AS c ON (c.id_comment = r.id_comment)
			LEFT JOIN {db_prefix}members AS rep ON (rep.id_member = r.id_member)
			LEFT JOIN {db_prefix}members AS owner ON (owner.id_member = c.id_profile)
		WHERE r.closed = {int:no}
		ORDER BY r.id_report DESC
		LIMIT 100',
		array('no' => 0)
	);
	while ($row = $smcFunc['db_fetch_assoc']($request))
	{
		$item = pw_admin_row($row);
		$item['report_id'] = (int) $row['id_report'];
		$item['reason'] = $row['reason'];
		$item['reported'] = timeformat($row['time_reported']);
		// The reporter's account may have been deleted since.
		$item['reporter'] = isset($row['reporter_name'])
			? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_reporter'] . '">' . pw_name($row['reporter_name']) . '</a>'
			: $txt['guest_title'];
		$context['pw_admin']['items'][] = $item;
	}
	$smcFunc['db_free_result']($request);

	$context['sub_template'] = 'pw_admin_reports';
}

function pw_admin_row($row)
{
	global $scripturl;

	$body = $row['body'];
	censorText($body);

	return array(
		'id' => (int) $row['id_comment'],
		'body' => parse_bbc($body, true, 'pw' . (int) $row['id_comment']),
		'time' => timeformat($row['created']),
		'is_reply' => !empty($row['id_parent']),
		'poster' => !empty($row['id_poster'])
			? '<a href="' . $scripturl . '?action=profile;u=' . (int) $row['id_poster'] . '">' . pw_name($row['poster_name']) . '</a>'
			: pw_name($row['poster_name']),
		'wall' => '<a href="' . pw_wall_url($row['id_profile']) . ';comment=' . (int) $row['id_comment'] . '#pw' . (int) $row['id_comment'] . '">' . pw_name($row['owner_name']) . '</a>',
	);
}
