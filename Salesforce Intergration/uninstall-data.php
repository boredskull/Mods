<?php
/**
 * Salesforce Integration: only runs when "Remove all data" is ticked.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('Uninstall this through the Package Manager.');

global $smcFunc;

updateSettings(array('bssf_enabled' => null));

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission = {string:manage}',
	array(
		'manage' => 'bssf_manage',
	)
);
