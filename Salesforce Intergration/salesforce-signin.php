<?php
/**
 * Salesforce Integration: the address Salesforce sends people back to. It
 * passes the answer on to the forum and nothing else.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!is_file(__DIR__ . '/Settings.php'))
	exit;

require(__DIR__ . '/Settings.php');

$pass = array();
foreach (array('code', 'state', 'error') as $key)
	if (isset($_GET[$key]) && is_string($_GET[$key]) && strlen($_GET[$key]) < 4000)
		$pass[$key] = $_GET[$key];

// Where it goes comes from Settings.php, never from the request.
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Location: ' . rtrim($boardurl, '/') . '/index.php?action=login&bssf=back&' . http_build_query($pass, '', '&', PHP_QUERY_RFC3986), true, 302);
