<?php
/**
 * Reply by Email 1.1.0 - Mailgun Routes receiver. Kept out of SMF action routing.
 * @license ISC
 */
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')
{
	http_response_code(406);
	exit;
}
// Optional trusted auto-publish must not be cut short if Mailgun hangs up.
ignore_user_abort(true);
$ssi_guest_access = true;
$ssi_layers = array();
ob_start();
require_once __DIR__ . '/SSI.php';
ob_end_clean();
require_once $sourcedir . '/BSReplyEmail.php';
header('Content-Type: text/plain; charset=UTF-8');
header('Cache-Control: no-store');
try
{
	list($status, $message) = BSRBE_ingest($_POST, BSRBE_config());
}
catch (Throwable $e)
{
	BSRBE_error('Inbound processing failed');
	$status = 503;
	$message = 'retry later';
}
http_response_code($status);
echo $message;
