<?php
/**
 * Profile Wall for SMF 2.1.x
 * Only runs if "remove all data" is ticked when uninstalling. SMF removes the
 * tables itself, so this clears what is kept in SMF's own tables.
 *
 * @license ISC
 */

if (!defined('SMF'))
	die('No direct access...');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission LIKE {string:mine}',
	array('mine' => 'profile\\_wall\\_%')
);
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts_prefs
	WHERE alert_pref IN ({array_string:prefs})',
	array('prefs' => array('pw_new', 'pw_reply', 'pw_like'))
);
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}user_alerts
	WHERE content_type = {string:type}',
	array('type' => 'pwall')
);
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:settings})',
	array(
		'settings' => array(
			'pw_enabled', 'pw_per_page', 'pw_max_length', 'pw_flood_seconds',
			'pw_edit_window', 'pw_replies', 'pw_likes', 'pw_reports',
			'pw_owner_delete', 'pw_owner_privacy', 'pw_summary_count',
			'pw_pm_notify', 'pw_editor_on_demand', 'pw_bbc_toolbar', 'pw_smileys',
		),
	)
);

// Refresh the cached copy of the settings.
updateSettings(array('settings_updated' => time()));
