<?php

/**
 * Newsletter Studio for SMF 2.1 - always runs on uninstall: stop the task.
 *
 * @package NewsletterStudio
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

$smcFunc['db_query']('', 'UPDATE {db_prefix}scheduled_tasks SET disabled = {int:yes} WHERE task = {string:t}', array('yes' => 1, 't' => 'newsletter_studio'));
