<?php

/**
 * Topic Peek for SMF 2.1
 *
 * Adds a Peek button to topic lists. It opens the first post (or the latest
 * reply) in a side sheet, without leaving the board. Hook based: no core or
 * theme edits.
 *
 * @package TopicPeek
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.2
 */

if (!defined('SMF'))
	die('No direct access...');

define('TOPICPEEK_VERSION', '1.0.2');

// The mod ships English strings; keep them available even if forum-wide
// language fallback is disabled. A translated file can override them.
function topicpeek_load_language()
{
	static $loaded = false;
	if (!$loaded)
	{
		loadLanguage('TopicPeek', 'english', false);
		loadLanguage('TopicPeek', '', false);
		$loaded = true;
	}
}

/**
 * integrate_actions: registers ?action=topicpeek, the endpoint the sheet reads from.
 *
 * @param array $actionArray
 */
function topicpeek_actions(&$actionArray)
{
	$actionArray['topicpeek'] = array('TopicPeek.php', 'topicpeek_endpoint');
}

/**
 * integrate_pre_log_stats: a peek is not a page view, so it doesn't move the
 * member in Who's Online or count towards the forum's hit stats.
 *
 * @param array $no_stat_actions
 */
function topicpeek_pre_log_stats(&$no_stat_actions)
{
	$no_stat_actions['topicpeek'] = true;
}

/**
 * Is Topic Peek switched on for the current visitor?
 *
 * @return bool
 */
function topicpeek_enabled_for_user()
{
	global $modSettings, $user_info, $options, $settings;

	if (empty($modSettings['topicpeek_enabled']))
		return false;

	if ($user_info['is_guest'] && empty($modSettings['topicpeek_guests']))
		return false;

	// Members can turn it off in Profile > Look and Layout.
	if (!$user_info['is_guest'] && !empty($options['topicpeek_disable']))
		return false;

	// Themes that ship their own topic peek (such as Lattice) keep theirs.
	if (!empty($settings['theme_dir']) && file_exists($settings['theme_dir'] . '/scripts/lattice.js'))
		return false;

	return true;
}

/**
 * Boards the admin excluded from Topic Peek.
 *
 * @return array
 */
function topicpeek_excluded_boards()
{
	global $modSettings;

	if (empty($modSettings['topicpeek_exclude_boards']))
		return array();

	return array_filter(array_map('intval', explode(',', $modSettings['topicpeek_exclude_boards'])));
}

/**
 * integrate_load_theme: loads the CSS, script and sheet template on topic lists.
 */
function topicpeek_load_theme()
{
	global $context, $modSettings, $board, $topic, $txt;

	if (isset($_REQUEST['xml']) || !topicpeek_enabled_for_user())
		return;

	$action = isset($_REQUEST['action']) && is_string($_REQUEST['action']) ? $_REQUEST['action'] : '';

	$on_board = !empty($board) && empty($topic) && $action === '' && !in_array((int) $board, topicpeek_excluded_boards());
	$on_unread = !empty($modSettings['topicpeek_unread']) && in_array($action, array('unread', 'unreadreplies'));

	if (!$on_board && !$on_unread)
		return;

	// Only pages that use the normal html and body layers.
	if (empty($context['template_layers']) || !in_array('body', $context['template_layers']))
		return;

	topicpeek_load_language();
	loadTemplate('TopicPeek');
	loadCSSFile('topicpeek.css', array('minimize' => true), 'topicpeek');
	loadJavaScriptFile('topicpeek.js', array('defer' => true, 'minimize' => true), 'topicpeek');

	$context['template_layers'][] = 'topicpeek';
	$context['topicpeek'] = array(
		'button' => !empty($modSettings['topicpeek_button']) && $modSettings['topicpeek_button'] === 'always' ? 'always' : 'hover',
		'side' => !empty($modSettings['topicpeek_side']) && in_array($modSettings['topicpeek_side'], array('left', 'centre')) ? $modSettings['topicpeek_side'] : 'right',
		'last' => !empty($modSettings['topicpeek_last']),
		'excluded' => topicpeek_excluded_boards(),
		'unread' => $on_unread,
	);
}

/**
 * integrate_theme_options: the member's on/off switch in Profile > Look and Layout.
 */
function topicpeek_theme_options()
{
	global $context, $txt, $modSettings;

	if (empty($modSettings['topicpeek_enabled']))
		return;

	topicpeek_load_language();

	$context['theme_options'][] = $txt['topicpeek_title'];
	$context['theme_options'][] = array(
		'id' => 'topicpeek_disable',
		'label' => $txt['topicpeek_member_disable'],
		'default' => true,
	);
}

/**
 * integrate_admin_areas: adds the Topic Peek tab under Configuration > Modification Settings.
 *
 * @param array $admin_areas
 */
function topicpeek_admin_areas(&$admin_areas)
{
	global $txt;

	topicpeek_load_language();

	$admin_areas['config']['areas']['modsettings']['subsections']['topicpeek'] = array($txt['topicpeek_title']);
}

/**
 * integrate_modify_modifications: the settings page itself.
 *
 * @param array $subActions
 */
function topicpeek_modify_modifications(&$subActions)
{
	$subActions['topicpeek'] = 'topicpeek_settings';
}

/**
 * The settings page.
 *
 * @param bool $return_config
 * @return void|array
 */
function topicpeek_settings($return_config = false)
{
	global $context, $txt, $scripturl, $sourcedir;

	topicpeek_load_language();

	$config_vars = array(
		array('check', 'topicpeek_enabled'),
		array('check', 'topicpeek_guests'),
		'',
		array('select', 'topicpeek_button', array(
			'hover' => $txt['topicpeek_button_hover'],
			'always' => $txt['topicpeek_button_always'],
		)),
		array('select', 'topicpeek_side', array(
			'right' => $txt['topicpeek_side_right'],
			'left' => $txt['topicpeek_side_left'],
			'centre' => $txt['topicpeek_side_centre'],
		)),
		'',
		array('check', 'topicpeek_last'),
		array('check', 'topicpeek_show_attachments'),
		array('check', 'topicpeek_unread'),
		array('boards', 'topicpeek_exclude_boards'),
	);

	if ($return_config)
		return $config_vars;

	require_once($sourcedir . '/ManageServer.php');

	$context['post_url'] = $scripturl . '?action=admin;area=modsettings;save;sa=topicpeek';
	$context['settings_title'] = $txt['topicpeek_title'];
	$context[$context['admin_menu_name']]['tab_data']['description'] = $txt['topicpeek_admin_desc'];

	if (isset($_GET['save']))
	{
		checkSession();
		saveDBSettings($config_vars);
		$_SESSION['adm-save'] = true;
		redirectexit('action=admin;area=modsettings;sa=topicpeek');
	}

	prepareDBSettingContext($config_vars);
}

/**
 * integrate_credits: the line on the credits page.
 */
function topicpeek_credits()
{
	global $context, $txt;

	topicpeek_load_language();

	$context['copyrights']['mods'][] = sprintf($txt['topicpeek_credits'], TOPICPEEK_VERSION);
}

/**
 * Sends a JSON reply and ends the request.
 *
 * @param array $data
 * @param int $status HTTP status code
 */
function topicpeek_json($data, $status = 200)
{
	// Throw away anything already buffered (the theme has not output anything yet, but be safe).
	while (ob_get_level() > 0)
		if (!@ob_end_clean())
			break;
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

// Decode SMF's escaped display strings for use with textContent.
function topicpeek_plain($value)
{
	return html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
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
 * ?action=topicpeek;t=<topic> (or ;m=<message>);which=first|last
 * Returns a message after core board and approval checks.
 */
function topicpeek_endpoint()
{
	global $smcFunc, $user_info, $modSettings, $scripturl, $txt, $memberContext, $context, $options;

	topicpeek_load_language();

	if (!topicpeek_enabled_for_user())
		topicpeek_json(array('error' => 'disabled'), 403);

	// Reject malformed identifiers rather than coercing arrays or partial numbers.
	$id_topic = topicpeek_request_id('t');
	$id_msg = topicpeek_request_id('m');
	if (($id_topic === false || $id_msg === false) || ($id_topic && $id_msg))
		topicpeek_json(array('error' => 'not_found'), 404);
	$which = isset($_GET['which']) && $_GET['which'] === 'last' && !empty($modSettings['topicpeek_last']) ? 'last' : 'first';

	// The topic list gives us the first message's id; find its topic.
	if (empty($id_topic) && !empty($id_msg))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_topic
			FROM {db_prefix}messages
			WHERE id_msg = {int:msg}',
			array('msg' => $id_msg)
		);
		list ($id_topic) = $smcFunc['db_fetch_row']($request) ?: array(0);
		$smcFunc['db_free_result']($request);
		$id_topic = (int) $id_topic;
	}

	if (empty($id_topic))
		topicpeek_json(array('error' => 'not_found'), 404);

	// The topic, only if this member can see its board.
	$request = $smcFunc['db_query']('', '
		SELECT t.id_topic, t.id_board, t.id_first_msg, t.id_last_msg, t.num_replies, t.num_views,
			t.approved, t.id_member_started, t.locked, t.is_sticky, b.name AS board_name
		FROM {db_prefix}topics AS t
			INNER JOIN {db_prefix}boards AS b ON (b.id_board = t.id_board)
		WHERE t.id_topic = {int:topic}
			AND {query_see_board}
		LIMIT 1',
		array('topic' => $id_topic)
	);
	$topic_row = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($topic_row) || in_array((int) $topic_row['id_board'], topicpeek_excluded_boards()))
		topicpeek_json(array('error' => 'not_found'), 404);

	$id_board = (int) $topic_row['id_board'];
	$access = true;
	call_integration_hook('integrate_topicpeek_access', array($id_topic, $id_board, &$access));
	if (!$access)
		topicpeek_json(array('error' => 'not_found'), 404);
	$can_approve = allowedTo('approve_posts', $id_board);

	// Unapproved topics: only their starter and approvers see them.
	if (empty($topic_row['approved']) && !$can_approve && ($user_info['is_guest'] || (int) $topic_row['id_member_started'] !== (int) $user_info['id']))
		topicpeek_json(array('error' => 'not_found'), 404);

	// Which message? The latest reply is the newest one this member may see.
	$first_msg = (int) $topic_row['id_first_msg'];
	$last_msg = (int) $topic_row['id_last_msg'];

	// id_last_msg need not include pending replies, even for moderators.
	if (!empty($modSettings['topicpeek_last']))
	{
		$request = $smcFunc['db_query']('', '
			SELECT MAX(id_msg)
			FROM {db_prefix}messages
			WHERE id_topic = {int:topic}
				' . (!$can_approve ? 'AND (approved = {int:is_approved}' . ($user_info['is_guest'] ? '' : ' OR id_member = {int:current_member}') . ')' : ''),
			array(
				'topic' => $id_topic,
				'is_approved' => 1,
				'current_member' => $user_info['id'],
			)
		);
		$visible_row = $smcFunc['db_fetch_row']($request);
		$visible_last = $visible_row ? $visible_row[0] : 0;
		$smcFunc['db_free_result']($request);
		$last_msg = (int) $visible_last;
	}

	$has_last = !empty($modSettings['topicpeek_last']) && $last_msg > $first_msg;
	$wanted = $which === 'last' && $has_last ? $last_msg : $first_msg;

	$request = $smcFunc['db_query']('', '
		SELECT m.id_msg, m.subject, m.body, m.poster_time, m.id_member, m.poster_name,
			m.smileys_enabled, m.modified_time, m.modified_name, m.approved
		FROM {db_prefix}messages AS m
		WHERE m.id_msg = {int:msg}
			AND m.id_topic = {int:topic}
		LIMIT 1',
		array(
			'msg' => $wanted,
			'topic' => $id_topic,
		)
	);
	$msg = $smcFunc['db_fetch_assoc']($request);
	$smcFunc['db_free_result']($request);

	if (empty($msg))
		topicpeek_json(array('error' => 'not_found'), 404);

	// An unapproved first post in an approved topic follows the same rule as the topic.
	if (empty($msg['approved']) && !$can_approve && ($user_info['is_guest'] || (int) $msg['id_member'] !== (int) $user_info['id']))
		topicpeek_json(array('error' => 'not_found'), 404);

	// The topic's subject always comes from its first post.
	if ((int) $msg['id_msg'] === $first_msg)
		$subject = $msg['subject'];
	else
	{
		$request = $smcFunc['db_query']('', '
			SELECT subject, approved, id_member
			FROM {db_prefix}messages
			WHERE id_msg = {int:msg} AND id_topic = {int:topic}',
			array('msg' => $first_msg, 'topic' => $id_topic)
		);
		$first_row = $smcFunc['db_fetch_row']($request);
		$smcFunc['db_free_result']($request);
		if (!$first_row || (empty($first_row[1]) && !$can_approve && ($user_info['is_guest'] || (int) $first_row[2] !== (int) $user_info['id'])))
			topicpeek_json(array('error' => 'not_found'), 404);
		$subject = $first_row[0];
	}

	censorText($subject);
	censorText($msg['body']);

	$ignored = !$user_info['is_guest'] && !empty($modSettings['enable_buddylist']) && !empty($options['posts_apply_ignore_list']) && !empty($msg['id_member']) && !empty($user_info['ignoreusers']) && in_array((int) $msg['id_member'], array_map('intval', $user_info['ignoreusers']), true);
	$concealed = $ignored && (!isset($_GET['reveal']) || $_GET['reveal'] !== '1');
	$body = $concealed ? '' : parse_bbc($msg['body'], !empty($msg['smileys_enabled']), $msg['id_msg']);

	// The poster.
	$poster = array(
		'name' => $msg['poster_name'],
		'href' => '',
		'avatar' => '',
		'group' => '',
	);

	if (!empty($msg['id_member']) && loadMemberData((int) $msg['id_member']) && loadMemberContext((int) $msg['id_member']))
	{
		$member = $memberContext[(int) $msg['id_member']];
		$poster['name'] = $member['name'];
		$poster['href'] = (allowedTo('profile_view') || (!$user_info['is_guest'] && (int) $msg['id_member'] === (int) $user_info['id'])) ? $member['href'] : '';
		$poster['avatar'] = empty($options['show_no_avatars']) && !empty($member['avatar']['href']) ? $member['avatar']['href'] : '';
		$poster['group'] = !empty($member['group']) ? $member['group'] : (!empty($member['post_group']) ? $member['post_group'] : '');
	}

	// Attachments, if this member may see them.
	$attachments = array();
	if (!$concealed && !empty($modSettings['topicpeek_show_attachments']) && !empty($modSettings['attachmentEnable']) && allowedTo('view_attachments', $id_board))
	{
		$request = $smcFunc['db_query']('', '
			SELECT id_attach, filename, size
			FROM {db_prefix}attachments
			WHERE id_msg = {int:msg}
				AND attachment_type = {int:type}' . (!$can_approve ? '
				AND approved = {int:is_approved}' : '') . '
			ORDER BY id_attach',
			array(
				'msg' => $msg['id_msg'],
				'type' => 0,
				'is_approved' => 1,
			)
		);
		while ($row = $smcFunc['db_fetch_assoc']($request))
			$attachments[] = array(
				// Filenames are stored HTML-escaped; they're decoded to plain text below.
				'name' => $row['filename'],
				'href' => $scripturl . '?action=dlattach;topic=' . $id_topic . '.0;attach=' . $row['id_attach'],
				'size' => ($row['size'] < 1024000 ? round($row['size'] / 1024, 2) . ' ' . $txt['kilobyte'] : round($row['size'] / 1024 / 1024, 2) . ' ' . $txt['megabyte']),
			);
		$smcFunc['db_free_result']($request);
	}

	// Only the parsed BBC body is HTML. Other fields are plain text.
	foreach (array('name', 'group', 'href', 'avatar') as $field)
		$poster[$field] = topicpeek_plain($poster[$field]);
	foreach ($attachments as &$attachment)
		$attachment['name'] = topicpeek_plain($attachment['name']);
	unset($attachment);

	topicpeek_json(array(
		'topic' => $id_topic,
		'msg' => (int) $msg['id_msg'],
		'which' => (int) $msg['id_msg'] === $first_msg ? 'first' : 'last',
		'subject' => topicpeek_plain($subject),
		'board' => topicpeek_plain($topic_row['board_name']),
		'time' => topicpeek_plain(strip_tags(timeformat($msg['poster_time']))),
		'modified' => !$concealed && !empty($msg['modified_time']) ? topicpeek_plain(sprintf($txt['topicpeek_modified'], strip_tags(timeformat($msg['modified_time'])), $msg['modified_name'])) : '',
		'poster' => $poster,
		'ignored' => $concealed,
		'body' => $body,
		'attachments' => $attachments,
		'stats' => topicpeek_plain(sprintf($txt['topicpeek_stats'], comma_format((int) $topic_row['num_replies']), comma_format((int) $topic_row['num_views']))),
		'locked' => !empty($topic_row['locked']),
		'unapproved' => empty($msg['approved']),
		'has_last' => $has_last,
		'href' => $scripturl . '?topic=' . $id_topic . '.0',
		'msg_href' => $scripturl . '?topic=' . $id_topic . '.msg' . $msg['id_msg'] . '#msg' . $msg['id_msg'],
		'last_href' => $has_last ? $scripturl . '?topic=' . $id_topic . '.msg' . $last_msg . '#msg' . $last_msg : '',
	));
}
