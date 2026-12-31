<?php
/**
 * Salesforce Integration: only runs when "Remove all data" is ticked.
 *
 * @package SalesforceIntegration
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 1.0.0 RC1
 */
if (!defined('SMF'))
	die('Uninstall this through the Package Manager.');

global $smcFunc;

db_extend('packages');
foreach (array('bssf_log', 'bssf_links', 'bssf_queue', 'bssf_details', 'bssf_consent') as $bssf_table)
	$smcFunc['db_drop_table']('{db_prefix}' . $bssf_table);

// Every setting and permission of this mod's starts the same way.
$request = $smcFunc['db_query']('', '
	SELECT variable
	FROM {db_prefix}settings
	WHERE variable LIKE {string:ours}',
	array(
		'ours' => 'bssf\_%',
	)
);
$bssf_settings = array();
while ($row = $smcFunc['db_fetch_assoc']($request))
	$bssf_settings[$row['variable']] = null;
$smcFunc['db_free_result']($request);
updateSettings($bssf_settings);

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}permissions
	WHERE permission LIKE {string:ours}',
	array(
		'ours' => 'bssf\_%',
	)
);
