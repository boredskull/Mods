<?php
/**
 * Auto Timezone 1.1.0 - default settings. Never changes what an admin already chose, so it is safe to run again.
 *
 * @package AutoTimezone
 * @author BoredSkull https://boredskull.net
 * @license ISC
 */
if (!defined('SMF'))
	die('No direct access...');

global $modSettings;

$atz_new = array();
foreach (array('atz_enabled' => '1', 'atz_members_default' => '0', 'atz_notice' => '1', 'atz_register' => '1', 'atz_guests' => '0', 'atz_footer' => '0') as $atz_key => $atz_value)
	if (!isset($modSettings[$atz_key]))
		$atz_new[$atz_key] = $atz_value;
if ($atz_new)
	updateSettings($atz_new);
