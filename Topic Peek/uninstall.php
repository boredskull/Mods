<?php

/**
 * Topic Peek for SMF 2.1 - uninstall: removes the mod's settings and the
 * members' on/off choices.
 *
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.1.0
 */

if (!defined('SMF'))
	exit;

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:settings})',
	array('settings' => array('topicpeek_enabled', 'topicpeek_guests', 'topicpeek_button', 'topicpeek_side', 'topicpeek_start', 'topicpeek_last', 'topicpeek_tools', 'topicpeek_show_attachments', 'topicpeek_unread', 'topicpeek_exclude_boards'))
);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}themes
	WHERE variable = {string:option}',
	array('option' => 'topicpeek_disable')
);

// Settings are cached; clear them so the removal shows straight away.
cache_put_data('modSettings', null, 90);
