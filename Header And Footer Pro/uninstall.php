<?php
/**
 * Header And Footer Pro - remove data (only runs if "Remove all data" is ticked on uninstall)
 *
 * @package HeaderFooterPro
 * @author BoredSkull https://boredskull.net
 * @copyright 2026 BoredSkull
 * @license ISC
 */

if (file_exists(dirname(__FILE__) . '/SSI.php') && !defined('SMF'))
	require_once(dirname(__FILE__) . '/SSI.php');
elseif (!defined('SMF'))
	die('<b>Error:</b> Cannot uninstall - please verify you put this in the same place as SMF\'s index.php.');

global $smcFunc;

db_extend('packages');

$smcFunc['db_drop_table']('{db_prefix}hfpro_blocks');

$smcFunc['db_query']('', '
	DELETE FROM {db_prefix}settings
	WHERE variable IN ({array_string:vars})',
	array('vars' => array('hfpro_enabled', 'hfpro_cache_ttl', 'hfpro_skip_actions', 'hfpro_forum_width'))
);

cache_put_data('modSettings', null);
cache_put_data('hfpro_blocks', null);
