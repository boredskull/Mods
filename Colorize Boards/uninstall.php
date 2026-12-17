<?php
/**
 * Colorize Boards - uninstall: removes the stylesheets the mod made. They are only copies
 * of the saved colours, so nothing is lost.
 */

if (!defined('SMF'))
	die('No direct access...');

global $settings;

foreach ((array) glob($settings['default_theme_dir'] . '/css/colorize_boards_*') as $file)
	@unlink($file);
