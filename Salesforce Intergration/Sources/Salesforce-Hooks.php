<?php
/**
 * Salesforce Integration: its places in the menus, permissions and credits.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Adds a Salesforce section to the admin menu.
 *
 * It has a section of its own because the Configuration section is only for
 * full admins, and this can be handed to other groups.
 *
 * @param array $areas The admin menu
 */
function bssf_admin_areas(&$areas)
{
	global $sourcedir, $txt;

	loadLanguage('SalesforceMenu');
	$areas['bssf'] = array(
		'title' => $txt['bssf_menu'],
		'permission' => array('bssf_manage'),
		'areas' => array(
			'salesforce' => array(
				'label' => $txt['bssf_title'],
				'file' => 'Salesforce-Admin.php',
				'function' => 'bssf_admin',
				'icon' => 'modifications',
				'permission' => array('bssf_manage'),
				'subsections' => array(
					'overview' => array($txt['bssf_overview']),
					'settings' => array($txt['settings']),
					'connection' => array($txt['bssf_connection'], 'admin_forum'),
					'members' => array($txt['bssf_members']),
					'mapping' => array($txt['bssf_mapping']),
					'forms' => array($txt['bssf_forms'], 'enabled' => is_file($sourcedir . '/TopicForms-Shared.php')),
					'people' => array($txt['bssf_people'], 'admin_forum'),
					'queue' => array($txt['bssf_queue']),
					'log' => array($txt['bssf_log']),
				),
			),
		),
	);
}

/**
 * Shows the Admin button to groups that can only manage this.
 *
 * @param array $buttons The main menu
 */
function bssf_menu_buttons(&$buttons)
{
	if (isset($buttons['admin']) && allowedTo('bssf_manage'))
		$buttons['admin']['show'] = true;
}

/**
 * Adds the permission to the membergroup permissions page.
 *
 * @param array $groups The permission groups
 * @param array $list The permissions
 */
function bssf_load_permissions(&$groups, &$list)
{
	loadLanguage('SalesforceMenu');
	$list['membergroup']['bssf_manage'] = array(false, 'maintenance');
	$list['membergroup']['bssf_send'] = array(false, 'maintenance');
	$list['membergroup']['bssf_view'] = array(true, 'profile');
}

/**
 * Only a full admin can hand the permissions out.
 */
function bssf_illegal_permissions()
{
	global $context;

	if (!allowedTo('admin_forum'))
		array_push($context['illegal_permissions'], 'bssf_manage', 'bssf_send', 'bssf_view_own', 'bssf_view_any');
}

/**
 * Guests can never have them.
 */
function bssf_illegal_guest_permissions()
{
	global $context;

	array_push($context['non_guest_permissions'], 'bssf_manage', 'bssf_send', 'bssf_view_own', 'bssf_view_any');
}

/**
 * Loads the words for the help popups.
 */
function bssf_helpadmin()
{
	loadLanguage('SalesforceMenu');
}

/**
 * Adds the mod to the credits page.
 */
function bssf_credits()
{
	global $context, $sourcedir, $txt;

	require_once($sourcedir . '/Salesforce.php');
	loadLanguage('SalesforceMenu');
	$context['credits_modifications'][] = sprintf($txt['bssf_credits'], BSSF_VERSION);
}

/**
 * Tidies up once a day.
 */
function bssf_daily()
{
	global $smcFunc;

	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}bssf_log
		WHERE logged < {int:month}',
		array(
			'month' => time() - 2592000,
		)
	);

	// Topics and posts that have been deleted don't need their links.
	foreach (array('topics' => array('id_topic', array('case', 'lead')), 'messages' => array('id_msg', array('reply', 'comment'))) as $table => $what)
		$smcFunc['db_query']('', '
			DELETE FROM {db_prefix}bssf_links
			WHERE kind IN ({array_string:kinds})
				AND local_id NOT IN (
					SELECT ' . $what[0] . '
					FROM {db_prefix}' . $table . '
				)',
			array(
				'kinds' => $what[1],
			)
		);
}

/**
 * Forgets members whose accounts are deleted.
 *
 * @param array $users Their ids
 */
function bssf_delete_members($users)
{
	global $sourcedir;

	require_once($sourcedir . '/Salesforce-Privacy.php');
	bssf_forget_members($users, true);
}

/**
 * Whether changes to members should be queued.
 *
 * @return bool
 */
function bssf_sending_members()
{
	global $modSettings, $sourcedir;

	if (empty($modSettings['bssf_enabled']) || empty($modSettings['bssf_connected']) || !in_array($modSettings['bssf_member_object'] ?? '', array('Contact', 'Lead'), true))
		return false;

	require_once($sourcedir . '/Salesforce.php');
	return true;
}

/**
 * Queues members by their usernames.
 *
 * @param array $names Usernames
 */
function bssf_enqueue_names($names)
{
	bssf_enqueue('member', array_column(bssf_rows('
		SELECT id_member
		FROM {db_prefix}members
		WHERE member_name IN ({array_string:names})',
		array(
			'names' => $names,
		)
	), 'id_member'));
}

/**
 * Queues someone whose account has just been activated.
 *
 * @param string $name Their username
 */
function bssf_activate($name)
{
	if (bssf_sending_members())
		bssf_enqueue_names(array($name));
}

/**
 * Queues members when a detail that might be sent changes.
 *
 * @param array $names Their usernames
 * @param string $what What changed
 */
function bssf_change_member($names, $what)
{
	if ($names && in_array($what, array('member_name', 'real_name', 'email_address', 'id_group', 'birthdate', 'website_url'), true) && bssf_sending_members())
		bssf_enqueue_names($names);
}

/**
 * Queues someone who has saved their profile, for their custom fields.
 *
 * @param array $vars What's being saved
 * @param array $errors What was wrong
 * @param int $id The member
 */
function bssf_profile_save($vars, $errors, $id)
{
	if (empty($errors) && bssf_sending_members())
		bssf_enqueue('member', array($id));
}

/**
 * The scheduled task's name and description.
 */
function bssf_scheduled_tasks()
{
	loadLanguage('SalesforceMenu');
}

/**
 * Whether topics in a board become cases by themselves.
 *
 * @param int $board The board
 * @return bool
 */
function bssf_case_board($board)
{
	global $modSettings;

	return !empty($modSettings['bssf_case_boards']) && in_array((string) $board, explode(',', $modSettings['bssf_case_boards']), true);
}

/**
 * Queues new topics.
 *
 * @param array $message The first post
 * @param array $topic The topic
 */
function bssf_create_topic($message, $topic)
{
	global $context, $modSettings, $sourcedir;

	if (empty($modSettings['bssf_enabled']))
		return;

	require_once($sourcedir . '/Salesforce.php');
	if (bssf_case_board($topic['board']))
		bssf_enqueue('case', array($topic['id']));

	if (isset($context['bssf_form']) && $context['bssf_form']['board'] === (int) $topic['board'])
		bssf_enqueue('lead', array($topic['id']), json_encode($context['bssf_form'], JSON_INVALID_UTF8_SUBSTITUTE));
}

/**
 * Queues replies, if they all go to Salesforce.
 *
 * @param array $message The reply
 * @param array $topic The topic, with no id if it's a new one
 */
function bssf_create_post($message, $topic)
{
	global $bssf_inbound, $modSettings, $sourcedir;

	if (empty($modSettings['bssf_enabled']) || empty($topic['id']) || !empty($bssf_inbound) || ($modSettings['bssf_case_replies'] ?? '') !== 'all')
		return;

	require_once($sourcedir . '/Salesforce.php');
	if (bssf_case_board($topic['board'] ?? 0) || bssf_links('case', array($topic['id'])))
		bssf_enqueue('reply', array($message['id']));
}

/**
 * Queues posts when a moderator approves them.
 *
 * @param bool $approve Whether they were approved or not
 * @param array $msgs The posts
 */
function bssf_approve_posts($approve, $msgs)
{
	global $modSettings, $sourcedir;

	if (!$approve || !$msgs || empty($modSettings['bssf_enabled']))
		return;

	require_once($sourcedir . '/Salesforce.php');
	$items = array('case' => array(), 'reply' => array());
	foreach (bssf_rows('
		SELECT m.id_msg, m.id_topic, m.id_board, t.id_first_msg, l.local_id
		FROM {db_prefix}messages AS m
			INNER JOIN {db_prefix}topics AS t ON (t.id_topic = m.id_topic)
			LEFT JOIN {db_prefix}bssf_links AS l ON (l.kind = {string:case} AND l.local_id = m.id_topic)
		WHERE m.id_msg IN ({array_int:msgs})',
		array(
			'case' => 'case',
			'msgs' => $msgs,
		)
	) as $row)
		if (bssf_case_board($row['id_board']) || $row['local_id'])
		{
			if ($row['id_msg'] == $row['id_first_msg'])
				$items['case'][] = $row['id_topic'];
			elseif (($modSettings['bssf_case_replies'] ?? '') === 'all')
				$items['reply'][] = $row['id_msg'];
		}
	foreach ($items as $kind => $ids)
		bssf_enqueue($kind, $ids);
}

/**
 * Topic Forms: keeps the answers until the topic has been made.
 *
 * @param array $answers The answers, by field
 * @param array $form The form
 * @param int $board The board
 */
function bssf_form_answers($answers, $form, $board)
{
	global $context, $modSettings;

	$forms = json_decode($modSettings['bssf_lead_forms'] ?? '', true);
	if (empty($modSettings['bssf_enabled']) || !isset($forms[$board]))
		return;

	$context['bssf_form'] = array('board' => (int) $board, 'answers' => array());
	foreach ($form['fields'] as $field)
		$context['bssf_form']['answers'][$field['key']] = array('label' => $field['label'], 'value' => $answers[$field['key']] ?? '');
}

/**
 * Adds the page behind the buttons.
 *
 * @param array $actions The forum's actions
 */
function bssf_actions(&$actions)
{
	$actions['bssfcase'] = array('Salesforce-Cases.php', 'bssf_send_topic');

	// Signing in uses the login action, so it works on private forums too.
	if (isset($_GET['action']) && $_GET['action'] === 'login')
	{
		if (isset($_GET['bssf']))
			$actions['login'] = array('Salesforce-SignIn.php', 'bssf_login_action');
		else
			bssf_login_button();
	}
}

/**
 * Adds a button to topics, or shows which case they are.
 *
 * @param array $buttons The moderation buttons
 */
function bssf_topic_button(&$buttons)
{
	global $context, $modSettings, $scripturl, $sourcedir, $txt;

	if (empty($modSettings['bssf_enabled']) || empty($modSettings['bssf_connected']) || !allowedTo('bssf_send'))
		return;

	require_once($sourcedir . '/Salesforce.php');
	loadLanguage('SalesforceMenu');
	$topic = (int) $context['current_topic'];
	$link = bssf_links('case', array($topic))[$topic] ?? null;

	if (!empty($link['sf_id']))
	{
		$txt['bssf_case_button'] = sprintf($txt['bssf_case_is'], $link['label']) . ($link['status'] === '' ? '' : ' (' . htmlspecialchars($link['status'], ENT_QUOTES, 'UTF-8') . ')');
		$buttons['salesforce'] = array('text' => 'bssf_case_button', 'url' => 'https://' . $modSettings['bssf_domain'] . '/' . $link['sf_id'], 'custom' => 'target="_blank" rel="noopener"');
	}
	elseif (bssf_rows('
		SELECT local_id
		FROM {db_prefix}bssf_queue
		WHERE kind = {string:case}
			AND local_id = {int:topic}
			AND state = {int:waiting}',
		array(
			'case' => 'case',
			'topic' => $topic,
			'waiting' => 0,
		)
	))
		$buttons['salesforce'] = array('text' => 'bssf_case_waiting', 'url' => $scripturl . '?topic=' . $topic . '.0');
	else
		$buttons['salesforce'] = array('text' => 'bssf_case_send', 'url' => $scripturl . '?action=bssfcase;topic=' . $topic . '.0;' . $context['session_var'] . '=' . $context['session_id']);
}

/**
 * Adds a button to replies, for picking the ones that go on the case.
 *
 * @param array $output The post
 */
function bssf_reply_button(&$output)
{
	global $context, $modSettings, $scripturl, $sourcedir, $txt;
	static $sent = null;

	if ($sent === false)
		return;

	if ($sent === null)
	{
		$sent = false;
		if (empty($modSettings['bssf_enabled']) || ($modSettings['bssf_case_replies'] ?? '') !== 'chosen' || !allowedTo('bssf_send'))
			return;

		require_once($sourcedir . '/Salesforce.php');
		if (empty(bssf_links('case', array($context['current_topic']))[(int) $context['current_topic']]['sf_id']))
			return;

		loadLanguage('SalesforceMenu');
		$sent = array();
		foreach (array('bssf_links', 'bssf_queue') as $table)
			$sent += array_column(bssf_rows('
				SELECT x.local_id
				FROM {db_prefix}' . $table . ' AS x
					INNER JOIN {db_prefix}messages AS m ON (m.id_msg = x.local_id AND m.id_topic = {int:topic})
				WHERE x.kind IN ({array_string:kinds})',
				array(
					'topic' => (int) $context['current_topic'],
					'kinds' => array('reply', 'comment'),
				)
			), 'local_id', 'local_id');
	}

	if ($output['id'] != $context['topic_first_message'] && !isset($sent[$output['id']]) && isset($output['quickbuttons']['more']))
		$output['quickbuttons']['more']['bssf_reply'] = array(
			'label' => $txt['bssf_reply_send'],
			'href' => $scripturl . '?action=bssfcase;topic=' . $context['current_topic'] . '.0;msg=' . $output['id'] . ';' . $context['session_var'] . '=' . $context['session_id'],
			'icon' => 'replies',
			'show' => true,
		);
}

/**
 * Shows Salesforce details on profiles, to whoever is allowed to see them.
 *
 * @param int $id The member
 * @param string $area The part of the profile
 */
function bssf_profile_details($id, $area)
{
	global $modSettings, $sourcedir, $user_info;

	if ($area !== 'summary' || empty($modSettings['bssf_enabled']) || empty($modSettings['bssf_profile_fields']))
		return;

	if (allowedTo('bssf_view_any') || ((int) $id === (int) $user_info['id'] && allowedTo('bssf_view_own')))
	{
		require_once($sourcedir . '/Salesforce-Updates.php');
		bssf_show_details((int) $id);
	}
}

/**
 * Adds a sign-in button to the login page and popup.
 */
function bssf_login_button()
{
	global $context, $scripturl, $sourcedir, $txt, $user_info;

	require_once($sourcedir . '/Salesforce-SignIn.php');
	if (!$user_info['is_guest'] || !bssf_sso_on())
		return;

	loadLanguage('SalesforceMenu');
	$context['description'] = '<a class="button floatnone" href="' . $scripturl . '?action=login;bssf=go">' . $txt['bssf_sso_button'] . '</a>';
}

/**
 * Adds the page where members choose what's shared, and link their account.
 *
 * @param array $areas The profile menu
 */
function bssf_profile_areas(&$areas)
{
	global $modSettings, $txt;

	if (empty($modSettings['bssf_enabled']))
		return;

	loadLanguage('SalesforceMenu');
	$areas['edit_profile']['areas']['salesforce'] = array(
		'label' => $txt['bssf_menu'],
		'file' => 'Salesforce-Privacy.php',
		'function' => 'bssf_profile',
		'icon' => 'members',
		'permission' => array(
			'own' => array('is_not_guest'),
			'any' => array(),
		),
	);
}

/**
 * Automation Rules: adds triggers that rules can use.
 *
 * @param array $types The triggers
 */
function bssf_triggers(&$types)
{
	global $txt;

	loadLanguage('SalesforceMenu');
	foreach (array('bssf_member_linked', 'bssf_case_closed') as $trigger)
		$types[$trigger] = $txt['bssf_trigger_' . $trigger];
}

/**
 * Skull Store: an order has been paid for.
 *
 * @param array $order The order
 */
function bssf_order_paid($order)
{
	global $sourcedir;

	require_once($sourcedir . '/Salesforce-Ecosystem.php');
	bssf_store_order_paid($order);
}
