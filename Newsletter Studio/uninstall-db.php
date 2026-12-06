<?php

/**
 * Newsletter Studio for SMF 2.1 - runs only when "Remove all data" is ticked.
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

global $smcFunc, $modSettings;

db_extend('packages');

foreach (array('nl_lists', 'nl_subscribers', 'nl_list_subs', 'nl_suppress', 'nl_campaigns', 'nl_queue', 'nl_events', 'nl_links', 'nl_templates', 'nl_automations', 'nl_auto_enrolled', 'nl_forms') as $t)
	$smcFunc['db_drop_table']('{db_prefix}' . $t);

$smcFunc['db_query']('', 'DELETE FROM {db_prefix}scheduled_tasks WHERE task = {string:t}', array('t' => 'newsletter_studio'));
$smcFunc['db_query']('', 'DELETE FROM {db_prefix}permissions WHERE permission IN ({array_string:p})', array('p' => array('newsletter_send', 'newsletter_subscribers')));

$keys = array();
foreach (array_keys($modSettings) as $k)
	if (strpos($k, 'nl_') === 0)
		$keys[] = $k;
if (!empty($keys))
{
	$smcFunc['db_query']('', 'DELETE FROM {db_prefix}settings WHERE variable IN ({array_string:k})', array('k' => $keys));
	updateSettings(array('settings_updated' => time()));
}
