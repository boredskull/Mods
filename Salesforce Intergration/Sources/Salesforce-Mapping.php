<?php
/**
 * Salesforce Integration: which forum details go in which Salesforce fields.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce-Api.php');
require_once(__DIR__ . '/Salesforce-Ecosystem.php');

/**
 * What the forum knows about a member that can be sent.
 *
 * @return array Names by key
 */
function bssf_sources()
{
	global $txt;

	$sources = array();
	foreach (array('real_name', 'first_name', 'last_name', 'member_name', 'email', 'website', 'birthdate', 'id', 'profile', 'about', 'posts', 'registered', 'last_login', 'group') as $name)
		$sources[$name] = $txt['bssf_from_' . $name];
	if (bssf_has_mod('clubs'))
		$sources['clubs'] = $txt['bssf_from_clubs'];

	foreach (bssf_rows('
		SELECT col_name, field_name
		FROM {db_prefix}custom_fields
		WHERE active = {int:active}
		ORDER BY field_order',
		array(
			'active' => 1,
		)
	) as $row)
		$sources['field:' . $row['col_name']] = sprintf($txt['bssf_from_field'], tokenTxtReplace($row['field_name']));

	// Other mods can add their own.
	call_integration_hook('integrate_bssf_sources', array(&$sources));

	return $sources;
}

/**
 * The current map for an object, or the usual one if nobody has changed it.
 *
 * @param string $object Contact or Lead
 * @return array Each line's field, source, fixed text, type and length
 */
function bssf_map($object)
{
	global $mbname, $modSettings;

	$map = json_decode($modSettings['bssf_map_' . strtolower($object)] ?? '', true);
	if (is_array($map) && $map)
		return $map;

	$map = array(
		array('field' => 'LastName', 'source' => 'real_name', 'text' => '', 'type' => 'string', 'length' => 80),
		array('field' => 'Email', 'source' => 'email', 'text' => '', 'type' => 'email', 'length' => 80),
		array('field' => 'Description', 'source' => 'about', 'text' => '', 'type' => 'textarea', 'length' => 32000),
	);
	if ($object === 'Lead')
		$map[] = array('field' => 'Company', 'source' => 'text', 'text' => trim($modSettings['bssf_company'] ?? '') === '' ? bssf_plain($mbname) : bssf_plain($modSettings['bssf_company']), 'type' => 'string', 'length' => 255);

	return $map;
}

/**
 * The fields the forum is allowed to fill in, straight from Salesforce.
 *
 * @param string $object Contact or Lead
 * @param bool $all Include the ones that can only be read
 * @return array fields by name, or error and message
 */
function bssf_fields($object, $all = false)
{
	$answer = bssf_call('GET', 'sobjects/' . $object . '/describe');
	if (!$answer['ok'])
		return $answer;

	$fields = array();
	foreach ($answer['data']['fields'] ?? array() as $field)
	{
		if ((!$all && (empty($field['createable']) || empty($field['updateable']))) || in_array($field['type'], array('reference', 'base64', 'address', 'location', 'encryptedstring'), true))
			continue;

		$fields[$field['name']] = array(
			'label' => (string) $field['label'],
			'type' => (string) $field['type'],
			'length' => (int) ($field['length'] ?? 0),
			'required' => empty($field['nillable']) && empty($field['defaultedOnCreate']),
		);
	}

	// A few things about the account are worth having too.
	if ($all && $object === 'Contact')
		foreach (array('Name', 'Type', 'Industry', 'AccountNumber') as $name)
			$fields['Account.' . $name] = array('label' => 'Account: ' . $name, 'type' => 'string', 'length' => 255, 'required' => false);
	unset($fields['Id']);
	uasort($fields, function ($a, $b)
	{
		return strcasecmp($a['label'], $b['label']);
	});

	return array('fields' => $fields);
}

/**
 * Turns members into Salesforce records.
 *
 * @param string $object Contact or Lead
 * @param array $members Rows from the members table, by id
 * @param array $new The ids that aren't in Salesforce yet, as keys
 * @return array The records, by id
 */
function bssf_map_members($object, $members, $new)
{
	$map = bssf_map($object);
	$values = bssf_source_values($members, array_column($map, 'source'));

	$records = array();
	foreach ($members as $id => $row)
	{
		$records[$id] = array();
		foreach ($map as $line)
		{
			$value = bssf_convert($line['source'] === 'text' ? $line['text'] : ($values[$id][$line['source']] ?? ''), $line['type'], (int) $line['length']);

			// Nothing to say about a new record, and never blank out a name.
			if ($value === null && (isset($new[$id]) || in_array($line['field'], array('LastName', 'Company'), true)))
				continue;
			$records[$id][$line['field']] = $value;
		}
	}

	return $records;
}

/**
 * Collects the details the map asks for, and no others.
 *
 * @param array $members Rows from the members table, by id
 * @param array $wanted The sources in use
 * @return array Values by member and source, as plain text or times
 */
function bssf_source_values($members, $wanted)
{
	global $language, $mbname, $scripturl;

	$values = array();
	if (!$members)
		return $values;

	foreach ($members as $id => $row)
	{
		$name = trim(bssf_plain($row['real_name']));
		$words = preg_split('~\s+~u', $name);
		$profile = $scripturl . '?action=profile;u=' . $id;
		$values[$id] = array(
			'real_name' => $name,
			'first_name' => count($words) > 1 ? $words[0] : '',
			'last_name' => count($words) > 1 ? implode(' ', array_slice($words, 1)) : $name,
			'member_name' => bssf_plain($row['member_name']),
			'email' => $row['email_address'],
			'website' => bssf_plain($row['website_url']),
			'birthdate' => $row['birthdate'] > '1004-12-31' ? $row['birthdate'] : '',
			'id' => $id,
			'profile' => $profile,
			'about' => bssf_plain($mbname) . ' member: ' . $profile,
			'posts' => (int) $row['posts'],
			'registered' => bssf_time($row['date_registered']),
			'last_login' => bssf_time($row['last_login']),
		);
	}

	if (in_array('group', $wanted, true))
	{
		$groups = array_column(bssf_rows('
			SELECT id_group, group_name
			FROM {db_prefix}membergroups'
		), 'group_name', 'id_group');
		foreach ($members as $id => $row)
			$values[$id]['group'] = bssf_plain($groups[$row['id_group']] ?? $groups[$row['id_post_group']] ?? '');
	}

	$fields = array();
	foreach ($wanted as $source)
		if (strpos($source, 'field:') === 0)
			$fields[] = substr($source, 6);
	if ($fields)
		foreach (bssf_rows('
			SELECT id_member, variable, value
			FROM {db_prefix}themes
			WHERE id_theme = {int:theme}
				AND id_member IN ({array_int:members})
				AND variable IN ({array_string:fields})',
			array(
				'theme' => 1,
				'members' => array_keys($members),
				'fields' => $fields,
			)
		) as $row)
			$values[(int) $row['id_member']]['field:' . $row['variable']] = tokenTxtReplace(bssf_plain($row['value']));

	if (in_array('clubs', $wanted, true) && bssf_has_mod('clubs'))
		foreach (bssf_member_clubs(array_keys($members)) as $id => $clubs)
			$values[$id]['clubs'] = implode('; ', $clubs);

	// Other mods fill in the ones they added.
	call_integration_hook('integrate_bssf_source_values', array(&$values, $wanted));

	return $values;
}

/**
 * A time from the database, or nothing if there isn't one.
 *
 * @param int $time The time
 * @return DateTime|string
 */
function bssf_time($time)
{
	return $time ? new DateTime('@' . (int) $time) : '';
}

/**
 * Makes a value fit the type of field it's going in.
 *
 * @param mixed $value The value
 * @param string $type Salesforce's name for the field's type
 * @param int $length The most characters it holds, or 0
 * @return mixed The value, or null if there's nothing that fits
 */
function bssf_convert($value, $type, $length)
{
	$is_time = $value instanceof DateTime;

	switch ($type)
	{
		case 'boolean':
			return !in_array(strtolower(trim($is_time ? '1' : (string) $value)), array('', '0', 'no', 'false', 'off'), true);

		case 'date':
		case 'datetime':
			if (!$is_time)
			{
				$value = trim((string) $value) === '' ? false : date_create((string) $value, new DateTimeZone('UTC'));
				if (!$value)
					return null;
			}
			return $value->format($type === 'date' ? 'Y-m-d' : 'Y-m-d\TH:i:s\Z');

		case 'int':
		case 'double':
		case 'currency':
		case 'percent':
			if ($is_time || !is_numeric($value))
				return null;
			return $type === 'int' ? (int) $value : (float) $value;
	}

	$value = trim($is_time ? $value->format('Y-m-d') : (string) $value);
	if ($value === '' || ($type === 'email' && $length && strlen($value) > $length))
		return null;

	return $length ? mb_substr($value, 0, $length, 'UTF-8') : $value;
}
