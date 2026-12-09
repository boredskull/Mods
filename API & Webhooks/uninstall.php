<?php
/** BoredSkull API & Webhooks: uninstall. Keys, webhooks and logs are kept for a reinstall; the API is switched off. */
if (!defined('SMF')) die('No direct access');
global $smcFunc;
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:task}', array('task' => 'bsapi_deliver'));
updateSettings(array('bsapi_enabled' => 0, 'bsapi_webhooks' => 0));
