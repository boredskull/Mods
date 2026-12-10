<?php
if (!defined('SMF'))
	die('No direct access.');

global $txt, $settings;
$txt = array_replace($txt, require $settings['default_theme_dir'] . '/languages/MenuProDefaults.english.php');
