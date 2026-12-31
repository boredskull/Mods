<?php
/**
 * Simple CRM Pro: only runs when "Remove all data" is ticked.
 *
 * @package SimpleCRMPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 * @version 0.1.0
 */
if (!defined('SMF'))
	die('Uninstall this through the Package Manager.');

global $smcFunc;

db_extend('packages');
foreach (array('contacts') as $bscr_table)
	$smcFunc['db_drop_table']('{db_prefix}bscr_' . $bscr_table);

// Every setting and permission of this mod's starts the same way.
$bscr_request = $smcFunc['db_query']('', '
	SELECT variable
	FROM {db_prefix}settings
	WHERE variable LIKE {string:ours}',
	array(
		'ours' => 'bscr\_%',
	)
);
$bscr_settings = array();
while ($bscr_row = $smcFunc['db_fetch_assoc']($bscr_request))
	$bscr_settings[$bscr_row['variable']] = null;
$smcFunc['db_free_result']($bscr_request);
updateSettings($bscr_settings);

foreach (array('permissions' => 'permission') as $bscr_table => $bscr_column)
	$smcFunc['db_query']('', '
		DELETE FROM {db_prefix}' . $bscr_table . '
		WHERE ' . $bscr_column . ' LIKE {string:ours}',
		array(
			'ours' => 'bscr\_%',
		)
	);
