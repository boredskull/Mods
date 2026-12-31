<?php
/**
 * Simple CRM Pro: what everything else is built on.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('No direct access...');

define('BSCR_VERSION', '0.1.0');

/**
 * The things the CRM keeps, and which of their details can be changed.
 *
 * @return array Table, id column and columns by kind
 */
function bscr_items()
{
	return array(
		'contact' => array('bscr_contacts', 'id_contact', array(
			'name' => 'string-255', 'email' => 'string-255', 'phone' => 'string-80', 'id_member' => 'int', 'status' => 'string-10', 'source' => 'string-80', 'id_owner' => 'int',
		)),
	);
}

/**
 * Runs a query and returns every row.
 *
 * @param string $sql The query
 * @param array $values Its values
 * @return array
 */
function bscr_rows($sql, $values = array())
{
	global $smcFunc;

	$rows = array();
	$request = $smcFunc['db_query']('', $sql, $values);
	while ($row = $smcFunc['db_fetch_assoc']($request))
		$rows[] = $row;
	$smcFunc['db_free_result']($request);

	return $rows;
}

/**
 * Runs a query that returns nothing.
 *
 * @param string $sql The query
 * @param array $values Its values
 */
function bscr_run($sql, $values = array())
{
	global $smcFunc;

	$smcFunc['db_query']('', $sql, $values);
}

/**
 * Loads one item.
 *
 * @param string $kind What it is
 * @param int $id Its id
 * @param bool $deleted Whether one in the bin will do
 * @return array|null
 */
function bscr_get($kind, $id, $deleted = false)
{
	list ($table, $key) = bscr_items()[$kind];
	$rows = bscr_rows('
		SELECT *
		FROM {db_prefix}' . $table . '
		WHERE ' . $key . ' = {int:id}' . ($deleted ? '' : '
			AND deleted = {int:no}'),
		array(
			'id' => (int) $id,
			'no' => 0,
		)
	);

	return $rows ? $rows[0] : null;
}

/**
 * Loads one item, or shows an error.
 *
 * @param string $kind What it is
 * @param int $id Its id
 * @return array
 */
function bscr_need($kind, $id)
{
	$row = bscr_get($kind, $id);
	if (!$row)
		fatal_lang_error('bscr_missing', false, array(), 404);

	return $row;
}

/**
 * Adds an item.
 *
 * @param string $kind What it is
 * @param array $data Its details, already escaped
 * @return int Its id
 */
function bscr_add($kind, $data)
{
	global $smcFunc, $user_info;

	list ($table, $key, $columns) = bscr_items()[$kind];
	$types = array_intersect_key($columns, $data) + array('created' => 'int', 'created_by' => 'int', 'updated' => 'int');

	// Text columns can't have a default, so they always need a value.
	foreach ($columns as $name => $type)
		if ($type === 'string' && !isset($data[$name]))
		{
			$types[$name] = $type;
			$data[$name] = '';
		}
	$data += array('created' => time(), 'created_by' => (int) ($user_info['id'] ?? 0), 'updated' => time());
	$values = array();
	foreach ($types as $name => $type)
		$values[] = $type === 'int' ? (int) $data[$name] : (string) $data[$name];

	$smcFunc['db_insert']('insert', '{db_prefix}' . $table, $types, $values, array($key));
	$id = (int) $smcFunc['db_insert_id']('{db_prefix}' . $table, $key);

	return $id;
}

/**
 * Changes an item. Only what's different is saved.
 *
 * @param string $kind What it is
 * @param array $row The item as it is now
 * @param array $data The details to change, already escaped
 * @param bool $quiet Leave it out of the history, for housekeeping
 * @return bool Whether anything was different
 */
function bscr_change($kind, $row, $data, $quiet = false)
{
	list ($table, $key, $columns) = bscr_items()[$kind];
	$set = $values = $changes = array();
	foreach (array_intersect_key($data, $columns) as $name => $value)
	{
		if ((string) $row[$name] === (string) $value)
			continue;
		$set[] = $name . ' = {' . ($columns[$name] === 'int' ? 'int' : 'string') . ':' . $name . '}';
		$values[$name] = $value;
		$changes[$name] = array($row[$name], $value);
	}
	if (!$set)
		return false;

	bscr_run('
		UPDATE {db_prefix}' . $table . '
		SET ' . implode(', ', $set) . ', updated = {int:bscr_now}
		WHERE ' . $key . ' = {int:bscr_id}',
		$values + array(
			'bscr_now' => time(),
			'bscr_id' => (int) $row[$key],
		)
	);

	return true;
}

/**
 * Puts an item in the bin, or takes it out.
 *
 * @param string $kind What it is
 * @param array $row The item
 * @param bool $restore Take it out
 */
function bscr_bin($kind, $row, $restore = false)
{
	list ($table, $key) = bscr_items()[$kind];
	bscr_run('
		UPDATE {db_prefix}' . $table . '
		SET deleted = {int:when}
		WHERE ' . $key . ' = {int:id}',
		array(
			'when' => $restore ? 0 : time(),
			'id' => (int) $row[$key],
		)
	);
}

/**
 * Tidies and escapes a line of text for storing.
 *
 * @param mixed $text What was typed
 * @param int $length The most characters to keep
 * @return string
 */
function bscr_line($text, $length = 100)
{
	global $smcFunc;

	$text = is_scalar($text) ? trim(preg_replace('~\s+~u', ' ', (string) $text)) : '';

	// Escaping makes it longer, and the columns hold 255 characters.
	do
	{
		$safe = $smcFunc['htmlspecialchars'](mb_substr($text, 0, $length, 'UTF-8'), ENT_QUOTES);
		$length = (int) ($length * 0.7);
	}
	while (mb_strlen($safe, 'UTF-8') > 255 && $length > 0);

	return $safe;
}

/**
 * Tidies and escapes longer text.
 *
 * @param mixed $text What was typed
 * @return string
 */
function bscr_block($text)
{
	global $smcFunc;

	$text = is_scalar($text) ? trim(str_replace("\r", '', (string) $text)) : '';

	return $smcFunc['htmlspecialchars'](mb_substr($text, 0, 20000, 'UTF-8'), ENT_QUOTES);
}

/**
 * An email address, or nothing if it isn't one.
 *
 * @param mixed $text What was typed
 * @return string
 */
function bscr_email($text)
{
	$text = is_scalar($text) ? strtolower(trim((string) $text)) : '';

	return strlen($text) <= 250 && filter_var($text, FILTER_VALIDATE_EMAIL) ? $text : '';
}

/**
 * Turns stored text back into plain text.
 *
 * @param string $text Escaped text
 * @return string
 */
function bscr_plain($text)
{
	return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * The stages a contact can be at.
 *
 * @return array Names by key
 */
function bscr_statuses()
{
	global $txt;

	$statuses = array();
	foreach (array('lead', 'customer', 'past', 'other') as $status)
		$statuses[$status] = $txt['bscr_status_' . $status];

	return $statuses;
}

/**
 * Everyone who can use the CRM, for choosing owners.
 *
 * @return array Names by member id
 */
function bscr_staff()
{
	global $sourcedir;
	static $staff = null;

	if ($staff !== null)
		return $staff;

	require_once($sourcedir . '/Subs-Members.php');
	$ids = membersAllowedTo('bscr_view');
	$staff = $ids ? array_column(bscr_rows('
		SELECT id_member, real_name
		FROM {db_prefix}members
		WHERE id_member IN ({array_int:ids})
		ORDER BY real_name',
		array(
			'ids' => $ids,
		)
	), 'real_name', 'id_member') : array();

	return $staff;
}

/**
 * Members' names, whoever they are.
 *
 * @param array $ids Member ids
 * @return array Names by id
 */
function bscr_names($ids)
{
	$ids = array_filter(array_unique(array_map('intval', $ids)));

	return $ids ? array_column(bscr_rows('
		SELECT id_member, real_name
		FROM {db_prefix}members
		WHERE id_member IN ({array_int:ids})',
		array(
			'ids' => $ids,
		)
	), 'real_name', 'id_member') : array();
}

/**
 * The address of a CRM page.
 *
 * @param string $page The page, with anything it needs
 * @return string
 */
function bscr_url($page)
{
	global $scripturl;

	return $scripturl . '?action=crm;sa=' . $page;
}

/**
 * Finds the contact for a member.
 *
 * @param int $member The member
 * @return array|null
 */
function bscr_member_contact($member)
{
	$rows = $member ? bscr_rows('
		SELECT *
		FROM {db_prefix}bscr_contacts
		WHERE id_member = {int:member}
			AND deleted = {int:no}
		LIMIT 1',
		array(
			'member' => (int) $member,
			'no' => 0,
		)
	) : array();

	return $rows ? $rows[0] : null;
}
