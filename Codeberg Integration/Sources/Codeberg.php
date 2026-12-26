<?php
/**
 * Codeberg Integration 1.0.0 for SMF 2.1.x: the addresses of its pages. Everything else loads when it's used.
 * Copyright (c) 2026 BoredSkull, https://boredskull.net. ISC licence.
 */
if (!defined('SMF'))
	die('No direct access...');

define('BSCB_VERSION', '1.0.0');

function bscb_actions(&$actions)
{
	$actions['codeberg'] = array('Codeberg-Page.php', 'bscb_page');
	$actions['codeberghook'] = array('Codeberg-Webhook.php', 'bscb_webhook');
}

/**
 * Webhook deliveries aren't visitors: leave them out of Who's Online and the page count.
 * SMF calls this just before it shows guests the login page on a members-only forum. Answer the delivery first:
 * its signature is what lets it in. In maintenance mode SMF still turns it away with a 503.
 */
function bscb_log_stats(&$no_stat_actions)
{
	global $maintenance, $modSettings;

	$no_stat_actions['codeberghook'] = true;

	if (isset($_REQUEST['action']) && $_REQUEST['action'] === 'codeberghook' && empty($maintenance) && empty($modSettings['allow_guestAccess']))
	{
		require_once(__DIR__ . '/Codeberg-Webhook.php');
		bscb_webhook();
	}
}
