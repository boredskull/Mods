<?php
/**
 * Skull Store payment webhooks. Called by the gateways without a forum login, including on members-only forums.
 *   Stripe: https://example.com/forum/skull-store-webhook.php
 *   PayPal: https://example.com/forum/skull-store-webhook.php?gateway=paypal
 *
 * @package Skull Store
 * @license ISC
 */
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || (empty($_SERVER['HTTP_STRIPE_SIGNATURE']) && empty($_SERVER['HTTP_PAYPAL_TRANSMISSION_ID'])))
{
	http_response_code(400);
	exit;
}
$ssi_guest_access = true;
require_once __DIR__ . '/SSI.php';
require_once $sourcedir . '/SkullStoreCore.php';
require_once $sourcedir . '/SkullStorePayments.php';
require_once $sourcedir . '/SkullStoreTasks.php';
skst_webhook();
