<?php
/**
 * Salesforce Integration: sending members to Salesforce.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.4.0
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce-Api.php');

/**
 * What members become in Salesforce.
 *
 * @return string 'Contact', 'Lead' or nothing
 */
function bssf_member_object()
{
	global $modSettings;

	$object = $modSettings['bssf_member_object'] ?? '';

	return in_array($object, array('Contact', 'Lead'), true) ? $object : '';
}

/**
 * The membergroups that are sent. None means everyone.
 *
 * @return array
 */
function bssf_member_groups()
{
	global $modSettings;

	$groups = json_decode($modSettings['bssf_member_groups'] ?? '', true);

	return is_array($groups) ? array_map('intval', $groups) : array();
}

/**
 * The part of a query that finds members who can be sent: activated, not
 * banned, and in a chosen group.
 *
 * @param array $values The query's values, which this adds to
 * @return string
 */
function bssf_member_where(&$values)
{
	$values['active'] = 1;
	$where = 'mem.is_activated = {int:active}';

	$groups = bssf_member_groups();
	if ($groups)
	{
		$values['groups'] = $groups;
		$in = array('mem.id_group IN ({array_int:groups})', 'mem.id_post_group IN ({array_int:groups})');
		foreach ($groups as $group)
			$in[] = 'FIND_IN_SET(' . (int) $group . ', mem.additional_groups) != 0';
		$where .= '
				AND (' . implode(' OR ', $in) . ')';
	}

	return $where;
}

/**
 * What a member looks like in Salesforce.
 *
 * @param array $row The member
 * @param string $object Contact or Lead
 * @return array The fields
 */
function bssf_member_record($row, $object)
{
	global $mbname, $modSettings, $scripturl;

	$record = array(
		'LastName' => mb_substr(bssf_plain($row['real_name']), 0, 80, 'UTF-8'),
		'Email' => $row['email_address'],
		'Description' => bssf_plain($mbname) . ' member: ' . $scripturl . '?action=profile;u=' . $row['id_member'],
	);
	if ($object === 'Lead')
		$record['Company'] = trim($modSettings['bssf_company'] ?? '') === '' ? bssf_plain($mbname) : bssf_plain($modSettings['bssf_company']);

	return $record;
}

/**
 * Sends up to 200 members. Someone who's in Salesforce already, going by
 * their email address, is linked to that record.
 *
 * @param array $ids The members
 * @return array For each: ok, or message and retry
 */
function bssf_send_members($ids)
{
	global $modSettings;

	$object = bssf_member_object();
	$results = array_fill_keys($ids, array('ok' => true));
	if ($object === '' || !$ids)
		return $results;

	$values = array('ids' => array_map('intval', $ids));
	$members = array();
	foreach (bssf_rows('
		SELECT mem.*
		FROM {db_prefix}members AS mem
		WHERE mem.id_member IN ({array_int:ids})
			AND ' . bssf_member_where($values),
		$values
	) as $row)
		$members[(int) $row['id_member']] = $row;

	$links = bssf_links('member', array_keys($members));
	$emails = array();
	foreach ($members as $id => $row)
	{
		// Someone deleted it in Salesforce, so leave it deleted.
		if (isset($links[$id]) && $links[$id]['object'] === $object && $links[$id]['state'] == 2)
			unset($members[$id]);
		elseif (empty($links[$id]['sf_id']) || $links[$id]['object'] !== $object)
			$emails[$id] = strtolower($row['email_address']);
	}

	$found = bssf_find_people($object, $emails);
	if (isset($found['error']))
		return array_fill_keys($ids, $found);

	$records = array();
	foreach ($members as $id => $row)
		$records[$id] = bssf_member_record($row, $object);

	$create = $update = array();
	foreach ($records as $id => $record)
	{
		$linked = !isset($emails[$id]);
		$sf_id = $linked ? $links[$id]['sf_id'] : ($found[$emails[$id]] ?? '');
		$hash = sha1(json_encode($record, JSON_INVALID_UTF8_SUBSTITUTE));

		if ($sf_id === '')
		{
			$create[$id] = array('type' => $object) + $record;
			continue;
		}

		if (!$linked)
		{
			bssf_save_link('member', $id, array('object' => $object, 'sf_id' => $sf_id, 'made' => 0, 'synced' => time(), 'state' => 0, 'error' => '', 'hash' => ''), isset($links[$id]));
			$links[$id] = array('sf_id' => $sf_id, 'made' => 0, 'hash' => '', 'object' => $object);
			bssf_log('linked', bssf_plain($members[$id]['real_name']) . ' to ' . $object . ' ' . $sf_id);
		}

		// A record the forum didn't make is only changed if an admin says so.
		if (($links[$id]['made'] || !empty($modSettings['bssf_overwrite'])) && $links[$id]['hash'] !== $hash)
			$update[$id] = array('type' => $object, 'id' => $sf_id) + $record;
	}

	foreach (array('POST' => $create, 'PATCH' => $update) as $method => $batch)
	{
		if (!$batch)
			continue;

		foreach (bssf_save_records($method, $batch) as $id => $saved)
		{
			if (isset($saved['id']))
			{
				bssf_save_link('member', $id, array('synced' => time(), 'state' => 0, 'error' => '', 'hash' => sha1(json_encode($records[$id], JSON_INVALID_UTF8_SUBSTITUTE)))
					+ ($method === 'POST' ? array('object' => $object, 'sf_id' => $saved['id'], 'made' => 1) : array()), isset($links[$id]));
				if ($method === 'POST')
				{
					bssf_log('created', bssf_plain($members[$id]['real_name']) . ' as ' . $object . ' ' . $saved['id']);
				}
				continue;
			}

			$gone = $method === 'PATCH' && bssf_is_gone($saved['error']);
			$results[$id] = $gone ? array('ok' => true) : array('message' => $saved['message'], 'retry' => $saved['retry']);
			if ($gone || !$saved['retry'])
				bssf_save_link('member', $id, array('object' => $object, 'state' => $gone ? 2 : 1, 'error' => bssf_cut($saved['message'], 255)), isset($links[$id]));
		}
	}

	return $results;
}

/**
 * Finds people in Salesforce by email address. If several share one, the
 * oldest record is used.
 *
 * @param string $object Contact or Lead
 * @param array $emails Lower-case addresses
 * @return array Record ids by address, or error, message and retry
 */
function bssf_find_people($object, $emails)
{
	$found = array();

	// Long queries are refused, and an address can be 255 characters.
	foreach (array_chunk(array_values(array_unique($emails)), 40) as $some)
	{
		$answer = bssf_query('SELECT Id, Email FROM ' . $object . ' WHERE Email IN (' . implode(',', array_map('bssf_quote', $some)) . ')' . ($object === 'Lead' ? ' AND IsConverted = false' : '') . ' ORDER BY CreatedDate ASC');
		if (!$answer['ok'])
			return array('error' => $answer['error'], 'message' => trim($answer['error'] . ' ' . $answer['message']), 'retry' => $answer['retry']);

		foreach ($answer['data'] as $record)
			$found += array(strtolower((string) $record['Email']) => (string) $record['Id']);
	}

	return $found;
}

/**
 * How many members can be sent, how many are linked and how many were refused.
 *
 * @return array
 */
function bssf_member_counts()
{
	$values = array('kind' => 'member', 'object' => bssf_member_object(), 'blank' => '');
	list ($counts) = bssf_rows('
		SELECT COUNT(*) AS total,
			SUM(CASE WHEN l.sf_id != {string:blank} AND l.state = 0 THEN 1 ELSE 0 END) AS linked,
			SUM(CASE WHEN l.state = 1 THEN 1 ELSE 0 END) AS refused
		FROM {db_prefix}members AS mem
			LEFT JOIN {db_prefix}bssf_links AS l ON (l.kind = {string:kind} AND l.local_id = mem.id_member AND l.object = {string:object})
		WHERE ' . bssf_member_where($values),
		$values
	);

	return array_map('intval', $counts);
}

/**
 * The next members who haven't been sent.
 *
 * @param int $limit How many
 * @return array Their ids
 */
function bssf_next_members($limit)
{
	$values = array('kind' => 'member', 'object' => bssf_member_object(), 'limit' => $limit);

	return array_map('intval', array_column(bssf_rows('
		SELECT mem.id_member
		FROM {db_prefix}members AS mem
			LEFT JOIN {db_prefix}bssf_links AS l ON (l.kind = {string:kind} AND l.local_id = mem.id_member AND l.object = {string:object})
		WHERE l.local_id IS NULL
			AND ' . bssf_member_where($values) . '
		ORDER BY mem.id_member
		LIMIT {int:limit}',
		$values
	), 'id_member'));
}
