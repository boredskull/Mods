<?php
if (!defined('SMF'))
	die('No direct access.');
global $smcFunc;
db_extend('packages');
$smcFunc['db_drop_table']('{db_prefix}menupro');
if (function_exists('cache_put_data'))
	cache_put_data('menupro_live', null);
