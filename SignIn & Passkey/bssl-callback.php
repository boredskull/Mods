<?php
/**
 * BoredSkull Sign-in & Passkeys: clean return address for providers that refuse query strings
 * (Microsoft, TikTok and others). Passes the provider's answer on to the forum and nothing else.
 */

// Only Settings.php is loaded: the forum itself is not started here.
$settings = __DIR__ . '/Settings.php';
if (!is_file($settings))
{
	http_response_code(500);
	exit('Settings.php not found.');
}
require $settings;

$pass = array();
foreach (array('code', 'state', 'error', 'error_description') as $key)
	if (isset($_GET[$key]) && is_string($_GET[$key]) && strlen($_GET[$key]) <= 6000)
		$pass[$key] = $_GET[$key];

// The target is fixed: it comes from Settings.php, never from the request.
$url = rtrim($boardurl, '/') . '/index.php?action=sociallogin&cb=auto';
if ($pass)
	$url .= '&' . http_build_query($pass, '', '&', PHP_QUERY_RFC3986);

header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('Location: ' . $url, true, 302);
exit;
