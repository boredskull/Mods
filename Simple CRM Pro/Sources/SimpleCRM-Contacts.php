<?php
/**
 * Simple CRM Pro: contacts, and finding them.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * Builds the part of a query that picks contacts.
 *
 * @param array $filter What to look for
 * @param array $values The query's values, which this adds to
 * @return string
 */
function bscr_contact_where($filter, &$values)
{
	global $smcFunc, $user_info;

	$values['no'] = 0;
	$where = array('c.deleted = {int:no}');

	if (($filter['q'] ?? '') !== '')
	{
		$values['q'] = '%' . strtr(mb_strtolower($filter['q']), array('\\' => '\\\\', '%' => '\%', '_' => '\_')) . '%';
		$where[] = '(LOWER(c.name) LIKE {string:q} OR LOWER(c.email) LIKE {string:q} OR c.phone LIKE {string:q})';
	}
	if (($filter['status'] ?? '') !== '')
	{
		$values['status'] = $filter['status'];
		$where[] = 'c.status = {string:status}';
	}
	if (($filter['owner'] ?? '') !== '')
	{
		$values['owner'] = $filter['owner'] === 'me' ? (int) $user_info['id'] : (int) $filter['owner'];
		$where[] = 'c.id_owner = {int:owner}';
	}

	return implode('
			AND ', $where);
}

/**
 * The tables that go with bscr_contact_where().
 *
 * @return string
 */
function bscr_contact_from()
{
	return '
		FROM {db_prefix}bscr_contacts AS c
			LEFT JOIN {db_prefix}members AS mem ON (mem.id_member = c.id_member AND c.id_member > 0)';
}

/**
 * Counts contacts.
 *
 * @param array $filter What to look for
 * @return int
 */
function bscr_count_contacts($filter)
{
	$values = array();
	$where = bscr_contact_where($filter, $values);

	return (int) bscr_rows('
		SELECT COUNT(*) AS total' . bscr_contact_from() . '
		WHERE ' . $where,
		$values
	)[0]['total'];
}

/**
 * Finds contacts.
 *
 * @param array $filter What to look for
 * @param int $start How many to skip
 * @param int $limit The most to return
 * @return array
 */
function bscr_find_contacts($filter, $start, $limit)
{
	$values = array('start' => (int) $start, 'limit' => (int) $limit);
	$where = bscr_contact_where($filter, $values);

	return bscr_rows('
		SELECT c.*, mem.real_name, mem.last_login, own.real_name AS owner_name' . bscr_contact_from() . '
			LEFT JOIN {db_prefix}members AS own ON (own.id_member = c.id_owner AND c.id_owner > 0)
		WHERE ' . $where . '
		ORDER BY c.updated DESC, c.id_contact DESC
		LIMIT {int:start}, {int:limit}',
		$values
	);
}

/**
 * Reads the list's filter from the address.
 *
 * @return array
 */
function bscr_read_filter()
{
	$filter = array();
	if (isset($_GET['q']) && is_string($_GET['q']))
		$filter['q'] = bscr_line(un_htmlspecialchars($_GET['q']));
	if (isset($_GET['status']) && isset(bscr_statuses()[$_GET['status']]))
		$filter['status'] = $_GET['status'];
	if (isset($_GET['owner']) && ($_GET['owner'] === 'me' || ctype_digit($_GET['owner'])))
		$filter['owner'] = $_GET['owner'];

	return array_filter($filter, 'strlen');
}

/**
 * The list of contacts.
 */
function bscr_page_contacts()
{
	global $context, $txt;

	$filter = bscr_read_filter();
	$query = '';
	foreach ($filter as $name => $value)
		$query .= ';' . $name . '=' . rawurlencode(bscr_plain($value));

	$options = array('' => $txt['bscr_owner_any'], 'me' => $txt['bscr_owner_me'], '0' => $txt['bscr_owner_none']);
	$context['bscr_filters'] = array(
		array('name' => 'q', 'label' => $txt['bscr_search'], 'type' => 'text', 'value' => $filter['q'] ?? ''),
		array('name' => 'status', 'label' => $txt['bscr_status'], 'type' => 'select', 'value' => $filter['status'] ?? '', 'options' => array('' => $txt['bscr_status_any']) + bscr_statuses()),
		array('name' => 'owner', 'label' => $txt['bscr_owner'], 'type' => 'select', 'value' => $filter['owner'] ?? '', 'options' => $options + bscr_staff()),
	);
	$context['bscr_buttons'] = allowedTo('bscr_edit') ? array(array(bscr_url('edit'), $txt['bscr_add_contact'])) : array();
	bscr_contact_list($filter, 'contacts' . $query, $txt['bscr_none_contacts']);
	$context['page_title'] = $txt['bscr_contacts'];
}

/**
 * Fills in a page of contacts.
 *
 * @param array $filter What to look for
 * @param string $page The page it's on, for its links
 * @param string $none What to say if there are none
 */
function bscr_contact_list($filter, $page, $none)
{
	global $txt;

	$total = bscr_count_contacts($filter);
	$rows = array();
	foreach (bscr_find_contacts($filter, bscr_start($total), 30) as $row)
		$rows[] = array(
			bscr_contact_link($row),
			bscr_statuses()[$row['status']] ?? '',
			$row['owner_name'] ?? '<em>' . $txt['bscr_nobody'] . '</em>',
			$row['last_login'] ? timeformat($row['last_login']) : '',
		);
	bscr_list(array($txt['bscr_name'], $txt['bscr_status'], $txt['bscr_owner'], $txt['bscr_last_visit']), $rows, $none, $total, $page);
}

/**
 * A link to a contact.
 *
 * @param array $row The contact
 * @return string
 */
function bscr_contact_link($row)
{
	return '<a href="' . bscr_url('contact;id=' . $row['id_contact']) . '">' . ($row['name'] === '' ? '#' . $row['id_contact'] : $row['name']) . '</a>';
}

/**
 * Adds or edits a contact.
 */
function bscr_page_edit()
{
	global $context, $txt, $user_info;

	$id = (int) ($_REQUEST['id'] ?? 0);
	$contact = $id ? bscr_need('contact', $id) : array('id_contact' => 0, 'name' => '', 'email' => '', 'phone' => '', 'id_member' => 0, 'status' => 'lead', 'source' => '', 'id_owner' => (int) $user_info['id']);

	// Coming from a member's post or profile.
	if (!$id && !empty($_GET['member']))
	{
		$member = bscr_member_row((int) $_GET['member']);
		if ($member)
		{
			$there = bscr_member_contact($member['id_member']);
			if ($there)
				redirectexit('action=crm;sa=contact;id=' . $there['id_contact']);
			$contact = array('name' => $member['real_name'], 'email' => $member['email_address'], 'id_member' => $member['id_member'], 'source' => $txt['bscr_source_forum']) + $contact;
		}
	}
	$login = $contact['id_member'] ? (bscr_member_row($contact['id_member'])['member_name'] ?? '') : '';

	if (isset($_POST['save']))
	{
		checkSession();
		$login = bscr_line($_POST['login'] ?? '', 80);
		$member = $login === '' ? null : bscr_member_row($login);
		$data = array(
			'name' => bscr_line($_POST['name'] ?? ''),
			'email' => bscr_email($_POST['email'] ?? ''),
			'phone' => bscr_line($_POST['phone'] ?? '', 40),
			'id_member' => (int) ($member['id_member'] ?? 0),
			'status' => isset(bscr_statuses()[$_POST['status'] ?? '']) ? $_POST['status'] : 'lead',
			'source' => bscr_line($_POST['source'] ?? '', 40),
			'id_owner' => isset(bscr_staff()[(int) ($_POST['id_owner'] ?? 0)]) ? (int) $_POST['id_owner'] : 0,
		);

		if ($data['name'] === '')
			$context['bscr_error'] = $txt['bscr_need_name'];
		elseif (trim($_POST['email'] ?? '') !== '' && $data['email'] === '')
			$context['bscr_error'] = $txt['bscr_bad_email'];
		elseif ($login !== '' && !$member)
			$context['bscr_error'] = $txt['bscr_bad_member'];
		else
		{
			$there = bscr_member_contact($data['id_member']);
			if ($there && (int) $there['id_contact'] !== $id)
				$context['bscr_error'] = sprintf($txt['bscr_member_taken'], bscr_contact_link($there));
		}

		if (empty($context['bscr_error']))
		{
			if ($id)
				bscr_change('contact', $contact, $data);
			else
				$id = bscr_add('contact', $data);
			bscr_done('contact;id=' . $id, 'saved');
		}
		$contact = $data + $contact;
		$contact['email'] = bscr_line($_POST['email'] ?? '');
	}

	$context['page_title'] = $id ? $contact['name'] : $txt['bscr_add_contact'];
	bscr_form('edit' . ($id ? ';id=' . $id : ''), $context['page_title'], array_merge(array(
		array('name' => 'name', 'label' => $txt['bscr_name'], 'value' => $contact['name'], 'required' => true),
		array('name' => 'email', 'label' => $txt['bscr_email'], 'value' => $contact['email'], 'type' => 'email'),
		array('name' => 'phone', 'label' => $txt['bscr_phone'], 'value' => $contact['phone']),
		array('name' => 'login', 'label' => $txt['bscr_member'], 'value' => $login, 'help' => $txt['bscr_member_help']),
		array('name' => 'status', 'label' => $txt['bscr_status'], 'value' => $contact['status'], 'type' => 'select', 'options' => bscr_statuses()),
		array('name' => 'id_owner', 'label' => $txt['bscr_owner'], 'value' => $contact['id_owner'], 'type' => 'select', 'options' => array(0 => $txt['bscr_nobody']) + bscr_staff()),
		array('name' => 'source', 'label' => $txt['bscr_source'], 'value' => $contact['source'], 'help' => $txt['bscr_source_help']),
	)));
}

/**
 * Finds a member by id or username.
 *
 * @param int|string $who The id, or an escaped username or display name
 * @return array|null
 */
function bscr_member_row($who)
{
	$rows = bscr_rows('
		SELECT id_member, member_name, real_name, email_address, date_registered, last_login, posts
		FROM {db_prefix}members
		WHERE ' . (is_int($who) || ctype_digit((string) $who) ? 'id_member = {int:id}' : 'member_name = {string:name} OR real_name = {string:name}') . '
		ORDER BY id_member
		LIMIT 1',
		array(
			'id' => (int) $who,
			'name' => (string) $who,
		)
	);

	return $rows ? $rows[0] : null;
}

/**
 * One contact.
 */
function bscr_page_contact()
{
	global $context, $scripturl, $txt;

	$contact = bscr_need('contact', (int) ($_GET['id'] ?? 0));
	if (isset($_POST['delete']) && allowedTo('bscr_edit'))
	{
		checkSession();
		bscr_bin('contact', $contact);
		bscr_done('contacts', 'deleted');
	}

	$context['page_title'] = $contact['name'];
	$context['bscr_contact'] = $contact;
	$context['bscr_facts'] = bscr_facts($contact);
	$context['sub_template'] = 'bscr_contact';
}

/**
 * A contact's main details, ready to show.
 *
 * @param array $contact The contact
 * @return array Values by label
 */
function bscr_facts($contact)
{
	global $scripturl, $txt;

	$member = $contact['id_member'] ? bscr_member_row((int) $contact['id_member']) : null;
	$owner = bscr_names(array($contact['id_owner']));
	$facts = array(
		$txt['bscr_status'] => bscr_statuses()[$contact['status']] ?? '',
		$txt['bscr_email'] => $contact['email'] === '' ? '' : '<a href="mailto:' . $contact['email'] . '">' . $contact['email'] . '</a>',
		$txt['bscr_phone'] => $contact['phone'] === '' ? '' : '<a href="tel:' . preg_replace('~[^\d+]~', '', $contact['phone']) . '">' . $contact['phone'] . '</a>',
		$txt['bscr_member'] => $member ? '<a href="' . $scripturl . '?action=profile;u=' . $member['id_member'] . '">' . $member['real_name'] . '</a>' : '',
		$txt['bscr_last_visit'] => $member && $member['last_login'] ? timeformat($member['last_login']) : '',
		$txt['bscr_owner'] => $owner ? reset($owner) : '<em>' . $txt['bscr_nobody'] . '</em>',
		$txt['bscr_source'] => $contact['source'],
		$txt['bscr_added'] => timeformat($contact['created']),
	);

	return array_filter($facts, 'strlen');
}
