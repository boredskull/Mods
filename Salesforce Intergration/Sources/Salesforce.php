<?php
/**
 * Salesforce Integration: what the rest of the mod is built on.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

define('BSSF_VERSION', '1.0.0 RC1');

// The Salesforce API version. Each one is supported for at least three years.
define('BSSF_API', 'v67.0');

/**
 * What the server needs before the forum can talk to Salesforce.
 *
 * @return array Each requirement's name, and whether the server has it
 */
function bssf_requirements()
{
	global $boardurl;

	return array(
		'curl' => function_exists('curl_init'),
		'openssl' => function_exists('openssl_encrypt') && in_array('aes-256-gcm', openssl_get_cipher_methods(), true),
		'https' => stripos($boardurl, 'https://') === 0,
	);
}

/**
 * Whether the server has everything the integration needs.
 *
 * @return bool
 */
function bssf_supported()
{
	return !in_array(false, bssf_requirements(), true);
}

/**
 * Where the integration stands.
 *
 * @return string 'unsupported', 'off', 'waiting' (not connected), 'paused'
 * (Salesforce asked for a break, or a limit was reached) or 'ready'
 */
function bssf_status()
{
	global $modSettings;

	if (!bssf_supported())
		return 'unsupported';
	if (empty($modSettings['bssf_enabled']))
		return 'off';
	if (empty($modSettings['bssf_connected']))
		return 'waiting';
	if (!empty($modSettings['bssf_pause']) && $modSettings['bssf_pause'] > time())
		return 'paused';

	return 'ready';
}

/**
 * Runs a query and returns every row.
 *
 * @param string $sql The query
 * @param array $values Its values
 * @return array The rows
 */
function bssf_rows($sql, $values = array())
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
 * Shortens plain text, leaving out what MySQL's older tables can't store.
 *
 * @param string $text The text
 * @param int $length The most characters to keep
 * @return string
 */
function bssf_cut($text, $length)
{
	$text = preg_replace('~[\x{10000}-\x{10FFFF}]~u', '', (string) $text);

	return mb_substr(trim((string) $text), 0, $length, 'UTF-8');
}

/**
 * Writes a line in the mod's log.
 *
 * @param string $event What happened: see the bssf_event_ words
 * @param string $detail Plain text
 * @param bool $error Whether something went wrong
 * @param int $code The HTTP status, if there was one
 */
function bssf_log($event, $detail, $error = false, $code = 0)
{
	global $smcFunc;

	$smcFunc['db_insert']('insert', '{db_prefix}bssf_log',
		array('logged' => 'int', 'event' => 'string-20', 'error' => 'int', 'code' => 'int', 'detail' => 'string-255'),
		array(time(), $event, (int) $error, (int) $code, bssf_cut($detail, 255)),
		array('id_log')
	);
}

/**
 * Turns text stored by SMF back into plain text.
 *
 * @param string $text Text with HTML entities
 * @return string
 */
function bssf_plain($text)
{
	return html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Reads what a forum item is linked to in Salesforce.
 *
 * @param string $kind 'member' and so on
 * @param array $ids The forum's ids
 * @return array The links, by forum id
 */
function bssf_links($kind, $ids)
{
	$links = array();
	if ($ids)
		foreach (bssf_rows('
			SELECT *
			FROM {db_prefix}bssf_links
			WHERE kind = {string:kind}
				AND local_id IN ({array_int:ids})',
			array(
				'kind' => $kind,
				'ids' => array_map('intval', $ids),
			)
		) as $row)
			$links[(int) $row['local_id']] = $row;

	return $links;
}

/**
 * Remembers what a forum item is linked to, or why it couldn't be.
 *
 * @param string $kind 'member' and so on
 * @param int $id The forum's id
 * @param array $set What to change
 * @param bool $exists Whether there's a link already
 */
function bssf_save_link($kind, $id, $set, $exists)
{
	global $smcFunc;

	$types = array('object' => 'string-80', 'sf_id' => 'string-18', 'made' => 'int', 'synced' => 'int', 'state' => 'int', 'error' => 'string-255', 'hash' => 'string-40'
		, 'label' => 'string-40', 'status' => 'string-80'
		, 'checked' => 'int', 'extra' => 'string-255'
	);
	$set = array_intersect_key($set, $types);

	if (!$exists)
	{
		$columns = array('kind' => 'string-10', 'local_id' => 'int') + array_intersect_key($types, $set);
		$smcFunc['db_insert']('replace', '{db_prefix}bssf_links', $columns,
			array_merge(array($kind, (int) $id), array_values(array_replace(array_intersect_key($types, $set), $set))),
			array('kind', 'local_id')
		);
		return;
	}

	$changes = array();
	foreach ($set as $name => $value)
		$changes[] = $name . ' = {' . ($types[$name] === 'int' ? 'int' : 'string') . ':' . $name . '}';
	$smcFunc['db_query']('', '
		UPDATE {db_prefix}bssf_links
		SET ' . implode(', ', $changes) . '
		WHERE kind = {string:link_kind}
			AND local_id = {int:link_id}',
		$set + array(
			'link_kind' => $kind,
			'link_id' => (int) $id,
		)
	);
}

/**
 * Puts items in the queue. Something that's waiting already is only sent once.
 *
 * @param string $kind 'member' and so on
 * @param array $ids The forum's ids
 * @param string $payload Anything else that's needed to send them
 */
function bssf_enqueue($kind, $ids, $payload = '')
{
	global $smcFunc;

	$rows = array();
	foreach (array_unique(array_map('intval', (array) $ids)) as $id)
		if ($id > 0)
			$rows[] = array($kind, $id, time(), 0, 0, 0, bin2hex(random_bytes(8)), '', $payload);

	foreach (array_chunk($rows, 200) as $some)
		$smcFunc['db_insert']('replace', '{db_prefix}bssf_queue',
			array('kind' => 'string-10', 'local_id' => 'int', 'added' => 'int', 'next_try' => 'int', 'tries' => 'int', 'state' => 'int', 'mark' => 'string-16', 'error' => 'string-255', 'payload' => 'string'),
			$some,
			array('kind', 'local_id')
		);
}

/**
 * Whether one of the mods this works with is installed.
 *
 * @param string $name 'clubs', 'tickets' or 'store'
 * @return bool
 */
function bssf_has_mod($name)
{
	global $sourcedir;

	$files = array('clubs' => 'Clubs.php', 'tickets' => 'SMFTickets-Core.php', 'store' => 'SkullStoreCore.php');

	return is_file($sourcedir . '/' . $files[$name]);
}

/**
 * Tells Automation Rules that something happened, if it's installed.
 *
 * @param string $trigger The trigger's id
 * @param string $key Something that's only true of this event
 * @param array $payload The member, topic and so on
 */
function bssf_emit($trigger, $key, $payload)
{
	if (function_exists('BSAR_emit'))
		BSAR_emit($trigger, $trigger . ':' . $key, $payload);
}
