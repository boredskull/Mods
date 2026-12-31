<?php
/**
 * Salesforce Integration: talking to the Salesforce API.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('No direct access...');

require_once(__DIR__ . '/Salesforce.php');
require_once(__DIR__ . '/Salesforce-Connection.php');

/**
 * How many calls the forum has made today.
 *
 * @return int
 */
function bssf_calls_today()
{
	global $modSettings;

	$saved = explode('|', $modSettings['bssf_calls'] ?? '');

	return isset($saved[1]) && $saved[0] === gmdate('Ymd') ? (int) $saved[1] : 0;
}

/**
 * How much of the org's daily allowance has gone, from its last answer.
 *
 * @return array used and total, or an empty array if it isn't known
 */
function bssf_org_usage()
{
	global $modSettings;

	return preg_match('~^(\d+)/(\d+)$~', $modSettings['bssf_usage'] ?? '', $found) ? array((int) $found[1], (int) $found[2]) : array();
}

/**
 * Stops for a while.
 *
 * @param int $seconds How long for
 * @param string $why For the log
 */
function bssf_pause($seconds, $why)
{
	updateSettings(array('bssf_pause' => (string) (time() + $seconds)));
	bssf_log('pause', $why, true);
}

/**
 * Makes one API call. It signs in again if the token has run out, keeps count,
 * and stops at the limits.
 *
 * @param string $method GET, POST, PATCH or DELETE
 * @param string $path What comes after /services/data/v67.0/
 * @param array $body What to send, if anything
 * @return array ok, code, data, error, message, and retry (worth trying later)
 */
function bssf_call($method, $path, $body = null)
{
	global $modSettings;

	$failed = array('ok' => false, 'code' => 0, 'data' => array(), 'error' => '', 'message' => '', 'retry' => true);

	if (!empty($modSettings['bssf_pause']) && $modSettings['bssf_pause'] > time())
		return array('error' => 'paused') + $failed;

	// Leave enough of the allowance for everything else that uses the org.
	$most = max(0, (int) ($modSettings['bssf_max_calls'] ?? 2000));
	$calls = bssf_calls_today();
	if ($most && $calls >= $most)
	{
		bssf_pause(strtotime('tomorrow UTC') - time(), 'Reached the forum\'s limit of ' . $most . ' calls a day');
		return array('error' => 'paused') + $failed;
	}

	for ($try = 0; $try < 2; $try++)
	{
		$token = bssf_sign_in($try > 0);
		if (isset($token['error']))
		{
			bssf_log('signin', trim($token['error'] . ' ' . $token['message']), true);
			return array('error' => $token['error'], 'message' => $token['message']) + $failed;
		}

		$url = 'https://' . $token['url'] . (strpos($path, '/') === 0 ? $path : '/services/data/' . BSSF_API . '/' . $path);
		$answer = bssf_request($method, $url,
			array('Authorization: Bearer ' . $token['token'], 'Accept: application/json', 'Content-Type: application/json; charset=UTF-8'),
			$body === null ? '' : json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE)
		);

		// The token has run out, so get another.
		if ($answer['code'] !== 401)
			break;
	}

	$set = array('bssf_calls' => gmdate('Ymd') . '|' . ($calls + $try + ($try < 2 ? 1 : 0)));
	if (preg_match('~api-usage=(\d+/\d+)~', $answer['headers']['sforce-limit-info'] ?? '', $found))
		$set['bssf_usage'] = $found[1];
	updateSettings($set);

	if (!empty($modSettings['bssf_log_calls']))
		bssf_log('call', $method . ' ' . preg_replace('~\?.*~', '', $path), false, $answer['code']);

	$usage = bssf_org_usage();
	$share = min(100, max(1, (int) ($modSettings['bssf_max_usage'] ?? 80)));
	if ($usage && $usage[1] && $usage[0] * 100 >= $usage[1] * $share)
		bssf_pause(3600, 'The org has used ' . $usage[0] . ' of its ' . $usage[1] . ' calls');

	$data = json_decode($answer['body'], true);
	if ($answer['code'] >= 200 && $answer['code'] < 300)
		return array('ok' => true, 'code' => $answer['code'], 'data' => is_array($data) ? $data : array(), 'error' => '', 'message' => '', 'retry' => false);

	$error = $data[0]['errorCode'] ?? ($answer['code'] ? 'http_' . $answer['code'] : 'network');
	$message = $data[0]['message'] ?? ($answer['code'] ? '' : $answer['body']);
	if ($error === 'REQUEST_LIMIT_EXCEEDED')
		bssf_pause(3600, 'Salesforce says the org has no calls left');
	bssf_log('error', trim($method . ' ' . preg_replace('~\?.*~', '', $path) . ': ' . $error . ' ' . $message), true, $answer['code']);

	return array(
		'ok' => false,
		'code' => $answer['code'],
		'data' => array(),
		'error' => $error,
		'message' => $message,
		'retry' => bssf_worth_retrying($error, $answer['code']),
	);
}

/**
 * Whether an error is likely to go away by itself.
 *
 * @param string $error Salesforce's error code
 * @param int $code The HTTP status
 * @return bool
 */
function bssf_worth_retrying($error, $code = 200)
{
	return $code === 0 || $code === 401 || $code === 429 || $code >= 500 || in_array($error, array('REQUEST_LIMIT_EXCEEDED', 'UNABLE_TO_LOCK_ROW', 'SERVER_UNAVAILABLE', 'QUERY_TIMEOUT'), true);
}

/**
 * Runs a SOQL query and collects every page of the answer.
 *
 * @param string $soql The query. Put values through bssf_quote() first
 * @return array The same as bssf_call(), with the records as data
 */
function bssf_query($soql)
{
	$records = array();
	$path = 'query?q=' . rawurlencode($soql);
	for ($page = 0; $page < 10; $page++)
	{
		$answer = bssf_call('GET', $path);
		if (!$answer['ok'])
			return $answer;

		$records = array_merge($records, $answer['data']['records'] ?? array());
		if (!empty($answer['data']['done']) || empty($answer['data']['nextRecordsUrl']))
			break;
		$path = $answer['data']['nextRecordsUrl'];
	}

	return array('data' => $records) + $answer;
}

/**
 * Makes a value safe to use in a SOQL query.
 *
 * @param string $text The value
 * @return string The value with quotes round it
 */
function bssf_quote($text)
{
	return '\'' . strtr((string) $text, array('\\' => '\\\\', '\'' => '\\\'', "\n" => '\\n', "\r" => '\\r', '"' => '\\"')) . '\'';
}

/**
 * Makes or changes up to 200 records with one call. Each stands alone, so one
 * that's refused doesn't stop the others.
 *
 * @param string $method POST to make them, PATCH to change them
 * @param array $records The records, each with its object as 'type'
 * @return array Each record's id, or error, message and retry
 */
function bssf_save_records($method, $records)
{
	$sent = array();
	foreach ($records as $record)
	{
		$type = $record['type'];
		unset($record['type']);
		$sent[] = array('attributes' => array('type' => $type)) + $record;
	}

	$answer = bssf_call($method, 'composite/sobjects', array('allOrNone' => false, 'records' => $sent));
	$results = array();
	foreach (array_keys($records) as $position => $key)
	{
		$one = $answer['data'][$position] ?? array();
		if (!empty($one['success']))
			$results[$key] = array('id' => (string) $one['id']);
		else
		{
			$error = $one['errors'][0]['statusCode'] ?? ($answer['ok'] ? 'no_answer' : $answer['error']);
			$results[$key] = array(
				'error' => $error,
				'message' => trim($error . ' ' . ($one['errors'][0]['message'] ?? $answer['message'])),
				'retry' => $answer['ok'] ? bssf_worth_retrying($error) : $answer['retry'],
			);
		}
	}

	return $results;
}

/**
 * Whether an error means the record has gone from Salesforce.
 *
 * @param string $error Salesforce's error code
 * @return bool
 */
function bssf_is_gone($error)
{
	return in_array($error, array('ENTITY_IS_DELETED', 'INVALID_CROSS_REFERENCE_KEY', 'NOT_FOUND'), true);
}
