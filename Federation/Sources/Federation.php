<?php
/**
 * Federation 1.1.0. Independent ActivityPub module for SMF 2.1.x.
 * The small part that SMF loads on every page. The rest loads when there is something to do.
 * Copyright (c) 2026 BoredSkull. ISC licence.
 */
if (!defined('SMF')) die('No direct access');

if (!defined('FEDERATION_VERSION')) define('FEDERATION_VERSION', '1.1.0');

function federation_actions(&$actions)
{
    $actions['federation'] = array('Federation-Endpoints.php', 'federation_dispatch');
}
/** Other servers reading the public documents aren't visitors: leave them out of Who's Online and the page count. */
function federation_log_stats(&$no_stat_actions)
{
    $no_stat_actions['federation'] = array('sa' => array('webfinger', 'nodeinfo', 'nodeinfo_document', 'actor', 'outbox', 'followers', 'object', 'inbox'));
}
