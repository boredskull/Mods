<?php
/**
 * Salesforce Integration: what the rest of the mod is built on.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.3.0
 */
if (!defined('SMF'))
	die('No direct access...');

define('BSSF_VERSION', '0.3.0');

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
