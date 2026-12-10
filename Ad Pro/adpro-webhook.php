<?php
/**
 * AdPro payment webhooks (no forum login needed).
 *   Stripe: https://example.com/forum/adpro-webhook.php
 *   PayPal: https://example.com/forum/adpro-webhook.php?gateway=paypal
 *
 * @package AdPro
 * @license ISC
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (empty($_SERVER['HTTP_STRIPE_SIGNATURE']) && empty($_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'])))
{
	http_response_code(400);
	exit;
}
$ssi_guest_access = true;
require_once __DIR__ . '/SSI.php';
require_once $sourcedir . '/AdPro.php';
require_once $sourcedir . '/AdProPayments.php';
require_once $sourcedir . '/AdProTasks.php';
adp_webhook();
