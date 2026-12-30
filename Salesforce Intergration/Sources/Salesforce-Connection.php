<?php
/**
 * Salesforce Integration: signing in to Salesforce.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

/**
 * The key for what's stored encrypted. It never goes in the database, so a
 * copy of the database doesn't give the connection away.
 *
 * @return string
 */
function bssf_key()
{
	return hash('sha256', 'bssf|' . get_auth_secret(), true);
}

/**
 * Encrypts text for the settings table.
 *
 * @param string $plain The text
 * @return string
 */
function bssf_encrypt($plain)
{
	$iv = random_bytes(12);
	$tag = '';
	$cipher = openssl_encrypt($plain, 'aes-256-gcm', bssf_key(), OPENSSL_RAW_DATA, $iv, $tag);

	return base64_encode($iv . $tag . $cipher);
}

/**
 * Reads what bssf_encrypt() made.
 *
 * @param string $stored The encrypted text
 * @return string The text, or nothing if it can't be read
 */
function bssf_decrypt($stored)
{
	$raw = base64_decode((string) $stored, true);
	if ($raw === false || strlen($raw) < 29)
		return '';

	return (string) openssl_decrypt(substr($raw, 28), 'aes-256-gcm', bssf_key(), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
}

/**
 * Tidies a My Domain address. Only Salesforce's own addresses are accepted,
 * so the connection details can't be sent anywhere else.
 *
 * @param string $text What was typed, such as a link copied from Salesforce
 * @return string The host name, or nothing if it isn't one
 */
function bssf_clean_domain($text)
{
	$host = strtolower(trim((string) $text));
	$host = preg_replace('~^https?://|[/?#].*$~', '', $host);
	$host = preg_replace('~\.(?:lightning\.force|my\.salesforce-setup)\.com$~', '.my.salesforce.com', $host);

	return preg_match('~^[a-z0-9][a-z0-9-]*(?:\.[a-z0-9-]+)?\.my\.salesforce\.com$~', $host) ? $host : '';
}

/**
 * Which kind of org an address belongs to. Salesforce puts it in the address.
 *
 * @param string $host The My Domain host name
 * @return string 'sandbox', 'develop' or 'live'
 */
function bssf_domain_kind($host)
{
	if (preg_match('~\.(?:sandbox|scratch)\.my\.~', $host))
		return 'sandbox';

	return strpos($host, '.develop.my.') !== false ? 'develop' : 'live';
}

/**
 * Makes one request.
 *
 * @param string $method GET, POST, PATCH or DELETE
 * @param string $url The full address
 * @param array $headers Lines to add to the request
 * @param string $body What to send
 * @return array code (0 if there was no answer), headers and body
 */
function bssf_request($method, $url, $headers = array(), $body = '')
{
	$received = array();
	$curl = curl_init($url);
	curl_setopt_array($curl, array(
		CURLOPT_CUSTOMREQUEST => $method,
		CURLOPT_RETURNTRANSFER => true,
		CURLOPT_FOLLOWLOCATION => false,
		CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
		CURLOPT_SSL_VERIFYPEER => true,
		CURLOPT_SSL_VERIFYHOST => 2,
		CURLOPT_CONNECTTIMEOUT => 8,
		CURLOPT_TIMEOUT => 25,
		CURLOPT_ENCODING => '',
		CURLOPT_USERAGENT => 'SMF Salesforce Integration/' . BSSF_VERSION,
		CURLOPT_HTTPHEADER => $headers,
		CURLOPT_HEADERFUNCTION => function ($curl, $line) use (&$received)
		{
			$parts = explode(':', $line, 2);
			if (isset($parts[1]))
				$received[strtolower(trim($parts[0]))] = trim($parts[1]);

			return strlen($line);
		},
	));
	if ($body !== '')
		curl_setopt($curl, CURLOPT_POSTFIELDS, $body);

	$answer = curl_exec($curl);

	return array(
		'code' => $answer === false ? 0 : (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE),
		'headers' => $received,
		'body' => $answer === false ? curl_error($curl) : $answer,
	);
}

/**
 * Signs in with the client credentials flow, or returns the current sign-in.
 *
 * @param bool $again Sign in again, even if there's a token already
 * @return array token and url, or error and message
 */
function bssf_sign_in($again = false)
{
	global $modSettings;

	$host = bssf_clean_domain($modSettings['bssf_domain'] ?? '');
	$secret = bssf_decrypt($modSettings['bssf_secret'] ?? '');
	if ($host === '' || $secret === '' || empty($modSettings['bssf_client']))
		return array('error' => 'no_details', 'message' => '');

	if (!$again && !empty($modSettings['bssf_token']))
	{
		$token = json_decode(bssf_decrypt($modSettings['bssf_token']), true);
		if (is_array($token) && !empty($token['token']) && !empty($token['url']))
			return $token;
	}

	$answer = bssf_request('POST', 'https://' . $host . '/services/oauth2/token',
		array('Content-Type: application/x-www-form-urlencoded', 'Accept: application/json'),
		http_build_query(array(
			'grant_type' => 'client_credentials',
			'client_id' => $modSettings['bssf_client'],
			'client_secret' => $secret,
		), '', '&')
	);
	$data = json_decode($answer['body'], true);

	if ($answer['code'] === 0)
		return array('error' => 'network', 'message' => $answer['body']);
	if ($answer['code'] !== 200 || empty($data['access_token']) || !is_string($data['access_token']))
		return array(
			'error' => isset($data['error']) && is_string($data['error']) ? $data['error'] : 'http_' . $answer['code'],
			'message' => isset($data['error_description']) && is_string($data['error_description']) ? $data['error_description'] : '',
		);

	// Salesforce says which address to use from here on.
	$url = bssf_clean_domain($data['instance_url'] ?? '');
	$token = array('token' => $data['access_token'], 'url' => $url === '' ? $host : $url);
	updateSettings(array('bssf_token' => bssf_encrypt(json_encode($token))));

	return $token;
}

/**
 * Signs in and asks for the org's name.
 *
 * @return array name, or error and message
 */
function bssf_test()
{
	$token = bssf_sign_in(true);
	if (isset($token['error']))
		return $token;

	$answer = bssf_request('GET', 'https://' . $token['url'] . '/services/data/' . BSSF_API . '/query?q=' . rawurlencode('SELECT Name FROM Organization LIMIT 1'),
		array('Authorization: Bearer ' . $token['token'], 'Accept: application/json')
	);
	$data = json_decode($answer['body'], true);
	if ($answer['code'] !== 200)
		return array(
			'error' => $data[0]['errorCode'] ?? 'http_' . $answer['code'],
			'message' => $data[0]['message'] ?? '',
		);

	return array('name' => (string) ($data['records'][0]['Name'] ?? $token['url']));
}
