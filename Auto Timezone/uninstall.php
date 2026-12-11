<?php
/**
 * Auto Timezone - remove hooks. Settings and member choices stay unless
 * "Remove all data associated with this modification" is ticked.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

$atz_file = '$sourcedir/AutoTimezone.php';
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
	remove_integration_function($hook, $function, true, $atz_file);

if (SMF == 'SSI')
	echo 'Auto Timezone hooks removed.';
