<?php

/**
 * Topic Peek for SMF 2.1 - install: sets the default settings once.
 *
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	exit;

global $modSettings;

$defaults = array(
	'topicpeek_enabled' => 1,
	'topicpeek_guests' => 1,
	'topicpeek_button' => 'hover',
	'topicpeek_side' => 'right',
	'topicpeek_start' => 'first',
	'topicpeek_last' => 1,
	'topicpeek_tools' => 1,
	'topicpeek_show_attachments' => 1,
	'topicpeek_unread' => 1,
	'topicpeek_exclude_boards' => '',
);

$new = array();
foreach ($defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$new[$key] = $value;

if (!empty($new))
	updateSettings($new);
