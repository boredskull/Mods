<?php

/**
 * Newsletter Studio for SMF 2.1 - public endpoint
 *
 * Open/click tracking, unsubscribe, preferences, sign-up forms and the
 * bounce webhook. Runs through SSI so it works on members-only forums and
 * during maintenance, without loading the forum theme.
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

$ssi_guest_access = true;
$ssi_maintenance_off = true;

require_once(dirname(__FILE__) . '/SSI.php');

if (!class_exists('Newsletter', false))
	require_once($sourcedir . '/Newsletter.php');

NewsletterPublic::endpoint();
