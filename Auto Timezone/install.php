<?php
/**
 * Auto Timezone - install hooks and default settings.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot install - please verify you put this in the same place as SMF\'s index.php.');

$atz_file = '$sourcedir/AutoTimezone.php';

// Leftovers from the 1.0.0 test build.
$atz_old = array(
	'integrate_profile_areas' => 'atz_profile',
	'integrate_load_theme' => 'atz_theme',
	'integrate_general_mod_settings' => 'atz_admin',
	'integrate_actions' => 'atz_actions',
	'integrate_user_info' => 'atz_user',
);
foreach ($atz_old as $hook => $function)
	remove_integration_function($hook, $function, true, $atz_file);

$atz_hooks = array(
	'integrate_user_info' => 'atz_user',
	'integrate_load_theme' => 'atz_load_theme',
	'integrate_actions' => 'atz_actions',
	'integrate_profile_areas' => 'atz_profile_areas',
	'integrate_register' => 'atz_register',
	'integrate_admin_areas' => 'atz_admin_areas',
	'integrate_modify_modifications' => 'atz_modify_modifications',
	'integrate_credits' => 'atz_credits',
);
foreach ($atz_hooks as $hook => $function)
	add_integration_function($hook, $function, true, $atz_file);

// Defaults, without overwriting anything an admin already chose.
$atz_defaults = array(
	'atz_enabled' => 1,
	'atz_members_default' => 0,
	'atz_notice' => 1,
	'atz_register' => 1,
	'atz_guests' => 0,
);
$atz_new = array();
foreach ($atz_defaults as $key => $value)
	if (!isset($modSettings[$key]))
		$atz_new[$key] = $value;
if (!empty($atz_new))
	updateSettings($atz_new);

if (SMF == 'SSI')
	echo 'Auto Timezone hooks installed.';
