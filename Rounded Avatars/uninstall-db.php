<?php
/**
 * Rounded Avatars for SMF 2.1
 * Removes the settings. SMF only runs this if the admin ticks "remove all
 * data".
 *
 * @package RoundedAvatars
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC (see license.txt)
 *
 * @version 1.0.1
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this file in the same place as SMF\'s SSI.php.');

global $smcFunc;

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:names})',
	array(
		'names' => array('rounded_avatars_enabled', 'rounded_avatars_unit', 'rounded_avatars_size', 'rounded_avatars_square'),
	)
);

// SMF keeps a cached copy of its settings.
updateSettings(array('settings_updated' => time()));

?>