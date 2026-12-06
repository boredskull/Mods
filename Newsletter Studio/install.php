<?php

/**
 * Newsletter Studio for SMF 2.1 - database install (safe to run again)
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc, $modSettings;

db_extend('packages');

$int = function ($name, $size = 10, $auto = false) {
	return array('name' => $name, 'type' => 'int', 'size' => $size, 'unsigned' => true, 'default' => $auto ? null : 0, 'auto' => $auto, 'null' => false);
};
$tiny = function ($name, $default = 0) {
	return array('name' => $name, 'type' => 'tinyint', 'size' => 4, 'default' => $default, 'null' => false);
};
$str = function ($name, $size = 255) {
	return array('name' => $name, 'type' => 'varchar', 'size' => $size, 'default' => '', 'null' => false);
};
$text = function ($name, $type = 'text') {
	return array('name' => $name, 'type' => $type, 'null' => false);
};

$tables = array(
	'nl_lists' => array(
		array($int('id_list', 10, true), $str('name', 100), $str('description', 255), $tiny('is_public', 1), $tiny('double_optin'), $int('created')),
		array(array('type' => 'primary', 'columns' => array('id_list'))),
	),
	'nl_subscribers' => array(
		array(
			$int('id_subscriber', 10, true), $str('email', 255), $str('name', 80), $int('id_member', 8), $tiny('status'),
			$int('created'), $int('confirmed'), $str('source', 30), $int('id_form'), $int('consent_time'), $str('consent_ip', 45), $str('consent_text', 500),
			array('name' => 'bounces', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0, 'null' => false),
			$int('last_open'), $int('last_click'),
			array('name' => 'since_engaged', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 0, 'null' => false),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_subscriber')),
			array('type' => 'unique', 'name' => 'email', 'columns' => array('email')),
			array('type' => 'index', 'name' => 'id_member', 'columns' => array('id_member')),
			array('type' => 'index', 'name' => 'status', 'columns' => array('status')),
			array('type' => 'index', 'name' => 'consent_ip', 'columns' => array('consent_ip', 'consent_time')),
		),
	),
	'nl_list_subs' => array(
		array($int('id_list'), $int('id_subscriber'), $int('added')),
		array(array('type' => 'primary', 'columns' => array('id_list', 'id_subscriber')), array('type' => 'index', 'name' => 'id_subscriber', 'columns' => array('id_subscriber'))),
	),
	'nl_suppress' => array(
		array($str('email_hash', 64), $str('email', 255), $str('reason', 20), $int('added')),
		array(array('type' => 'primary', 'columns' => array('email_hash')), array('type' => 'index', 'name' => 'added', 'columns' => array('added'))),
	),
	'nl_campaigns' => array(
		array(
			$int('id_campaign', 10, true), $tiny('kind'), $int('id_automation'), $int('delay_hours'), $str('name', 120),
			$str('subject', 200), $str('subject_b', 200), $str('preheader', 200),
			$text('body', 'mediumtext'), $str('body_format', 4), $text('body_html', 'mediumtext'), $text('final_html', 'mediumtext'),
			$str('template', 30), $text('audience'), $tiny('status'), $int('scheduled'), $int('started'), $int('finished'),
			$tiny('track_opens', 1), $tiny('track_clicks', 1), $tiny('is_public'),
			$tiny('ab_percent'), array('name' => 'ab_hours', 'type' => 'smallint', 'size' => 5, 'unsigned' => true, 'default' => 4, 'null' => false),
			$str('ab_metric', 6), $tiny('ab_winner'), $int('ab_decided'), $str('from_name', 80), $str('reply_to', 255),
			$int('created'), $int('updated'), $int('id_member', 8),
			$int('num_total'), $int('num_sent'), $int('num_failed'), $int('num_opens'), $int('num_clicks'), $int('num_unsubs'), $int('num_bounces'),
		),
		array(
			array('type' => 'primary', 'columns' => array('id_campaign')),
			array('type' => 'index', 'name' => 'status', 'columns' => array('kind', 'status', 'scheduled')),
			array('type' => 'index', 'name' => 'id_automation', 'columns' => array('id_automation')),
		),
	),
	'nl_queue' => array(
		array($int('id_campaign'), $int('id_subscriber'), $tiny('status'), $tiny('variant'), $int('due'), $int('sent_time'), $int('opened'), $int('clicked')),
		array(
			array('type' => 'primary', 'columns' => array('id_campaign', 'id_subscriber')),
			array('type' => 'index', 'name' => 'pending', 'columns' => array('status', 'due')),
			array('type' => 'index', 'name' => 'sent_time', 'columns' => array('sent_time')),
			array('type' => 'index', 'name' => 'id_subscriber', 'columns' => array('id_subscriber')),
		),
	),
	'nl_events' => array(
		array($int('id_event', 10, true), $int('id_campaign'), $int('id_subscriber'), $tiny('type'), $int('id_link'), $int('time'), $str('ip', 45), $str('detail', 30)),
		array(
			array('type' => 'primary', 'columns' => array('id_event')),
			array('type' => 'index', 'name' => 'campaign', 'columns' => array('id_campaign', 'type', 'time')),
			array('type' => 'index', 'name' => 'subscriber', 'columns' => array('id_subscriber')),
			array('type' => 'index', 'name' => 'link', 'columns' => array('id_link')),
			array('type' => 'index', 'name' => 'type_time', 'columns' => array('type', 'time')),
		),
	),
	'nl_links' => array(
		array($int('id_link', 10, true), $int('id_campaign'), $text('url'), $int('clicks')),
		array(array('type' => 'primary', 'columns' => array('id_link')), array('type' => 'index', 'name' => 'id_campaign', 'columns' => array('id_campaign'))),
	),
	'nl_templates' => array(
		array($int('id_template', 10, true), $str('name', 100), $text('html', 'mediumtext'), $int('created')),
		array(array('type' => 'primary', 'columns' => array('id_template'))),
	),
	'nl_automations' => array(
		array($int('id_automation', 10, true), $str('name', 120), $str('trigger_type', 20), $int('trigger_value'), $int('id_list'), $tiny('enabled'), $int('created')),
		array(array('type' => 'primary', 'columns' => array('id_automation')), array('type' => 'index', 'name' => 'trigger_type', 'columns' => array('trigger_type', 'enabled'))),
	),
	'nl_auto_enrolled' => array(
		array($int('id_automation'), $int('id_subscriber'), $int('enrolled')),
		array(array('type' => 'primary', 'columns' => array('id_automation', 'id_subscriber')), array('type' => 'index', 'name' => 'id_subscriber', 'columns' => array('id_subscriber'))),
	),
	'nl_forms' => array(
		array(
			$int('id_form', 10, true), $str('name', 100), $str('title', 150), $str('intro', 1000), $str('lists', 255),
			$tiny('ask_name', 1), $tiny('let_choose'), $str('consent_text', 500), $str('button', 60), $str('success', 500), $str('redirect_url', 255),
			$tiny('double_optin', -1), $tiny('enabled', 1), $int('signups'), $int('created'),
		),
		array(array('type' => 'primary', 'columns' => array('id_form'))),
	),
);

foreach ($tables as $name => $def)
	$smcFunc['db_create_table']('{db_prefix}' . $name, $def[0], $def[1], array(), 'ignore');

// Columns added after the first test builds, so reinstalling over one picks them up.
$smcFunc['db_add_column']('{db_prefix}nl_events', $str('detail', 30), array(), 'ignore');

// Settings, only where not already set.
$defaults = array(
	'nl_enabled' => 1,
	'nl_secret' => bin2hex(random_bytes(32)),
	'nl_bounce_key' => bin2hex(random_bytes(20)),
	'nl_from_name' => '',
	'nl_reply_to' => '',
	'nl_postal_address' => '',
	'nl_logo_url' => '',
	'nl_accent' => '#2f6f9f',
	'nl_default_template' => 'classic',
	'nl_name_fallback' => 'there',
	'nl_batch_size' => 100,
	'nl_hourly_cap' => 500,
	'nl_daily_cap' => 0,
	'nl_use_queue' => 0,
	'nl_double_optin' => 1,
	'nl_signup_rate' => 5,
	'nl_allow_embed' => 1,
	'nl_allow_tokenless' => 1,
	'nl_soft_bounce_limit' => 3,
	'nl_unengaged_after' => 10,
	'nl_announce_missing_default' => 1,
	'nl_track_opens' => 1,
	'nl_track_clicks' => 1,
	'nl_store_ip' => 1,
	'nl_ignore_open_secs' => 0,
	'nl_retention_days' => 365,
	'nl_archive_enabled' => 1,
	'nl_archive_guests' => 1,
	'nl_menu_button' => 0,
	'nl_profile_area' => 1,
	'nl_boardindex_box' => 0,
	'nl_boardindex_who' => 'guests',
	'nl_time_budget' => 20,
	'nl_notify_finished' => 1,
	'nl_unsub_survey' => 1,
);
$new = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$new[$k] = $v;
foreach (array('clubs', 'trust', 'gallery', 'qa', 'digest', 'ai', 'activity') as $k)
	if (!isset($modSettings['nl_int_' . $k]))
		$new['nl_int_' . $k] = 1;
if (!empty($new))
	updateSettings($new);

// A starter list and form, the first time only.
$request = $smcFunc['db_query']('', 'SELECT COUNT(*) FROM {db_prefix}nl_lists', array());
list ($lists) = $smcFunc['db_fetch_row']($request);
$smcFunc['db_free_result']($request);
if ((int) $lists === 0)
{
	$id_list = $smcFunc['db_insert']('insert', '{db_prefix}nl_lists',
		array('name' => 'string-100', 'description' => 'string-255', 'is_public' => 'int', 'double_optin' => 'int', 'created' => 'int'),
		array('Newsletter', 'News and highlights from the forum.', 1, 0, time()),
		array('id_list'),
		1
	);
	$id_form = $smcFunc['db_insert']('insert', '{db_prefix}nl_forms',
		array('name' => 'string-100', 'title' => 'string-150', 'intro' => 'string-1000', 'lists' => 'string-255', 'ask_name' => 'int', 'let_choose' => 'int',
			'consent_text' => 'string-500', 'button' => 'string-60', 'success' => 'string-500', 'redirect_url' => 'string-255', 'double_optin' => 'int', 'enabled' => 'int', 'signups' => 'int', 'created' => 'int'),
		array('Main sign-up form', 'Get our newsletter', 'The best of the forum, straight to your inbox. No spam, unsubscribe any time.', (string) $id_list, 1, 0,
			'Yes, I\'d like to receive the newsletter. I can unsubscribe at any time.', 'Subscribe', '', '', -1, 1, 0, time()),
		array('id_form'),
		1
	);
	if (empty($modSettings['nl_boardindex_form']))
		updateSettings(array('nl_boardindex_form' => (int) $id_form, 'nl_archive_form' => (int) $id_form));
}

// The sending task: every five minutes.
$request = $smcFunc['db_query']('', 'SELECT id_task FROM {db_prefix}scheduled_tasks WHERE task = {string:t}', array('t' => 'newsletter_studio'));
$exists = $smcFunc['db_num_rows']($request) > 0;
$smcFunc['db_free_result']($request);
if (!$exists)
	$smcFunc['db_insert']('insert', '{db_prefix}scheduled_tasks',
		array('next_time' => 'int', 'time_offset' => 'int', 'time_regularity' => 'int', 'time_unit' => 'string-1', 'disabled' => 'int', 'task' => 'string-24', 'callable' => 'string-60'),
		array(time() + 60, 0, 5, 'm', 0, 'newsletter_studio', 'Newsletter::task'),
		array('id_task')
	);
else
	$smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET disabled = {int:no}, callable = {string:c} WHERE task = {string:t}', array('no' => 0, 'c' => 'Newsletter::task', 't' => 'newsletter_studio'));

if (function_exists('calculateNextTrigger'))
	calculateNextTrigger('newsletter_studio');

if (SMF == 'SSI')
	echo 'Newsletter Studio database changes are complete.';
