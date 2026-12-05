<?php
/**
 * Skull Classifieds - Stripe webhook endpoint.
 * Point Stripe at https://your-forum/skc_stripe_webhook.php
 * It runs through SSI so it works even when guest access is off.
 *
 * @package Skull Classifieds
 * @copyright 2026 BoredSkull
 * @license ISC
 */
$ssi_guest_access = true;
require_once(__DIR__ . '/SSI.php');

if (!defined('SMF'))
	die;

require_once($sourcedir . '/SkullClassifieds-Stripe.php');
skc_stripe_webhook();
