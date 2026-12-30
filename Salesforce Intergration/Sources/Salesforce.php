<?php
/**
 * Salesforce Integration: what the rest of the mod is built on.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.2.0
 */
if (!defined('SMF'))
	die('No direct access...');

define('BSSF_VERSION', '0.2.0');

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
 * @return string 'unsupported', 'off', 'waiting' (not connected) or 'ready'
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

	return 'ready';
}
