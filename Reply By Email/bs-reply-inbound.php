<?php
/**
 * Reply by Email 1.2.0 - where email comes in. Kept out of SMF's own pages.
 * Mailgun posts to this file; your own mail server can pipe an email to it.
 * @license ISC
 */
$piped = !isset($_SERVER['REQUEST_METHOD']);
if (!$piped && $_SERVER['REQUEST_METHOD'] !== 'POST')
{
	http_response_code(406);
	exit;
}
if ($piped)
{
	// 25 MB is more than mail servers take. Anything printed here would be mailed back to the sender, so nothing is.
	$raw = (string) stream_get_contents(fopen('php://stdin', 'rb'), 26214400);
	ini_set('display_errors', '0');
	$_SERVER += array('REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => 'localhost', 'HTTP_USER_AGENT' => '', 'REQUEST_URI' => '', 'QUERY_STRING' => '', 'SERVER_NAME' => 'localhost', 'SERVER_PORT' => '80', 'SERVER_PROTOCOL' => 'HTTP/1.1');
	$_SERVER['REQUEST_METHOD'] = 'GET';
}
// Publishing must not be cut short if the other side hangs up.
ignore_user_abort(true);
$ssi_guest_access = true;
$ssi_layers = array();
ob_start();
require_once __DIR__ . '/SSI.php';
ob_end_clean();
require_once $sourcedir . '/BSReplyEmailMail.php';
if ($piped)
	ob_start();
else
{
	header('Content-Type: text/plain; charset=UTF-8');
	header('Cache-Control: no-store');
}
try
{
	list ($status, $message) = $piped ? BSRBE_pipe($raw, BSRBE_config()) : BSRBE_ingest($_POST, BSRBE_config());
}
catch (Throwable $e)
{
	BSRBE_error('Inbound processing failed');
	$status = 503;
	$message = 'retry later';
}
if ($piped)
{
	ob_end_clean();
	// 75 asks the mail server to try again later.
	exit($status === 503 ? 75 : 0);
}
http_response_code($status);
echo $message;
