<?php
// SPDX-License-Identifier: ISC
// Runs only when "Remove all data associated with this modification" is ticked.
if (!defined('SMF'))
	exit;
global $smcFunc;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}bsf_legacy_topics');
$smcFunc['db_drop_table']('{db_prefix}bsf_missing');
$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:vars})',
	array('vars' => array('bsf_aliases', 'bsf_legacy_count', 'bsf_resolve', 'bsf_slug_ascii', 'bsf_slug_length', 'bsf_legacy_no_stats', 'bsf_rule_state', 'bsf_rule_hash', 'bsf_rule_created', 'bsf_clean_board', 'bsf_clean_topic', 'bsf_clean_extension', 'bsf_board', 'bsf_topic', 'bsf_extensions',
		'bsf_members', 'bsf_pages', 'bsf_force', 'bsf_feeds', 'bsf_stopwords', 'bsf_legacy_profiles', 'bsf_legacy_numeric', 'bsf_legacy_actions', 'bsf_names', 'bsf_names_old', 'bsf_missing'))
);
updateSettings(array('settings_updated' => time()));
