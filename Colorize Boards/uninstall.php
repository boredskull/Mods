<?php
/**
 * Colorize Boards - uninstall: removes the stylesheets the mod made. They are
 * only copies of the saved colours, so nothing is lost.
 *
 * @package Colorize Boards
 * @license ISC - Bryan "BoredSkull" Deakin
 */

if (!defined('SMF'))
	die('No direct access...');

global $settings;

foreach ((array) glob($settings['default_theme_dir'] . '/css/colorize_boards_*') as $file)
	if (is_file($file) && is_writable($file))
		unlink($file);
