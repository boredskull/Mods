<?php
/**
 * Social Media Links - install script.
 * @license ISC
 */

if (!defined('SMF'))
	die;

global $smcFunc, $modSettings;

db_extend('packages');

// Sensible default permissions: regular members can add their own links and
// everyone (including guests) can see them. Change in Admin > Permissions.
$rows = array(
	array(0, 'social_links_edit_own', 1),
	array(0, 'social_links_view', 1),
	array(-1, 'social_links_view', 1),
	array(2, 'social_links_edit_own', 1),
	array(2, 'social_links_edit_any', 1),
	array(2, 'social_links_view', 1),
);

$smcFunc['db_insert']('ignore',
	'{db_prefix}permissions',
	array('id_group' => 'int', 'permission' => 'string', 'add_deny' => 'int'),
	$rows,
	array('id_group', 'permission')
);

// Default settings (only if not already set from a previous install).
$defaults = array(
	'social_links_enabled' => 1,
	'social_links_fa_url' => 'https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css',
	'social_links_new_tab' => 1,
	'social_links_brand_colours' => 0,
	'social_links_show_labels' => 0,
	'social_links_separator' => 'none',
);

$set = array();
foreach ($defaults as $k => $v)
	if (!isset($modSettings[$k]))
		$set[$k] = $v;

if (!empty($set))
	updateSettings($set);

cache_put_data('sociallinks_groups', null);

